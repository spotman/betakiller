<?php

declare(strict_types=1);

namespace BetaKiller\MessageBus;

use BetaKiller\Env\AppEnvInterface;
use BetaKiller\Helper\LoggerHelper;
use Clue\React\Redis\Client;
use Clue\React\Redis\Factory;
use Psr\Log\LoggerInterface;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;
use React\Promise\PromiseInterface;

use function React\Promise\all;
use function React\Promise\reject;

abstract class AbstractEsbTransport implements EventTransportInterface
{
    /**
     * @var \Clue\React\Redis\Client|null
     */
    private ?Client $pubClient = null;

    /**
     * @var \Clue\React\Redis\Client|null
     */
    private ?Client $subClient = null;

    /**
     * @var bool
     */
    private bool $isConsuming = false;

    /**
     * @var callable[][]
     */
    private array $singleHandlers = [];

    /**
     * @var callable[]
     */
    private array $patternHandlers = [];

    /**
     * AbstractEsbTransport constructor.
     *
     * @param \BetaKiller\Env\AppEnvInterface                 $appEnv
     * @param \BetaKiller\MessageBus\EventSerializerInterface $serializer
     * @param \Psr\Log\LoggerInterface                        $logger
     */
    public function __construct(
        private AppEnvInterface $appEnv,
        private EventSerializerInterface $serializer,
        private LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function startConsuming(): void
    {
        if ($this->isConsuming) {
            throw new \LogicException('ESB events consuming is already started');
        }

        $client = $this->getSubClient();

        // Start consuming
        foreach ($this->singleHandlers as $channel => $handlers) {
            $client->subscribe($channel);
        }

        foreach ($this->patternHandlers as $pattern => $handler) {
            $client->psubscribe($pattern);
        }

        $this->isConsuming = true;
    }

    /**
     * @inheritDoc
     */
    public function stopConsuming(): void
    {
        if (!$this->isConsuming) {
            throw new \LogicException('ESB events consuming was not started');
        }

        if ($this->subClient) {
            // Unsubscribe from everything
            foreach ($this->singleHandlers as $channel => $handlers) {
                $this->subClient->unsubscribe($channel);
            }

            foreach ($this->patternHandlers as $pattern => $handler) {
                $this->subClient->punsubscribe($pattern);
            }

//            // A graceful stop
//            $this->client->end();
        }

        $this->isConsuming = false;
    }

    protected function processSingleMessage(string $channel, string $payload): PromiseInterface
    {
        $handlers = $this->singleHandlers[$channel] ?? [];

        if (!$handlers) {
            throw new \LogicException(sprintf('Missing handlers for channel "%s"', $channel));
        }

        $event = $this->serializer->decode($payload);

        $results = [];

        foreach ($handlers as $handler) {
            $results[] = $this->processEvent($event, $channel, $handler);
        }

        return all($results);
    }

    protected function processPatternMessage(string $pattern, string $payload): PromiseInterface
    {
        $handler = $this->patternHandlers[$pattern] ?? null;

        if (!$handler) {
            throw new \LogicException(sprintf('Missing handler for pattern "%s"', $pattern));
        }

        $event = $this->serializer->decode($payload);

        return $this->processEvent($event, $pattern, $handler);
    }

    protected function processEvent(EventMessageInterface $event, string $channel, callable $handler): PromiseInterface
    {
        try {
            $result = $handler($event, $channel);

            if (!$result instanceof PromiseInterface) {
                throw new \LogicException(sprintf('Handler must return a Promise for event "%s"', get_class($event)));
            }

            return $result;
        } catch (\Throwable $e) {
            LoggerHelper::logRawException($this->logger, $e);

            return reject();
        }
    }

    abstract protected function getTopicName(): string;

    private function getPubClient(): Client
    {
        if (!$this->pubClient) {
            // Keep this connection alive for 100ms only - this will prevent web requests` stalling
            $this->pubClient = $this->createClient(0.1);

            // Unset client after successful closure
            $this->pubClient->on('close', fn() => $this->pubClient = null);

        }

        return $this->pubClient;
    }

    private function getSubClient(): Client
    {
        if (!$this->subClient) {
            $this->subClient = $this->createClient();

            // Add event handlers only once
            $this->subClient->on('message', function ($channel, $payload) {
                try {
                    $this->processSingleMessage($channel, $payload);
                } catch (\Throwable $e) {
                    LoggerHelper::logRawException($this->logger, $e);
                }
            });

            $this->subClient->on('pmessage', function ($pattern, $channel, $payload) {
                try {
                    $this->processPatternMessage($pattern, $payload);
                } catch (\Throwable $e) {
                    LoggerHelper::logRawException($this->logger, $e);
                }
            });

            // Unset client after successful closure
            $this->subClient->on('close', fn() => $this->subClient = null);
        }

        return $this->subClient;
    }

    /**
     * @param float|null $ttl Connection lifetime in seconds ("null" means "forever")
     *
     * @return \Clue\React\Redis\Client
     */
    private function createClient(float $ttl = null): Client
    {
        $host = $this->appEnv->getEnvVariable('REDIS_HOST');
        $port = $this->appEnv->getEnvVariable('REDIS_PORT');

        $uri = sprintf('redis://%s:%d?timeout=5', $host, $port);

        // Lazy instantiation of the LoopInterface instead of DI call upon startup
        $loop = Loop::get();

        $factory = new Factory($loop);

        $client = $factory->createLazyClient($uri);

        $client->on('error', function (\Throwable $e) {
            LoggerHelper::logRawException($this->logger, $e);
        });

        if ($ttl) {
            $loop->addTimer($ttl, function() use ($client) {
                $client->end();
            });
        }

        return $client;
    }

    protected function publishEvent(ExternalEventMessageInterface $event): void
    {
        $channel = $this->makeChannelName($event::getExternalName());
        $message = $this->serializer->encode($event);

        // Send and close connection
        $client = $this->getPubClient();

        $client->publish($channel, $message)->otherwise(function (\Throwable $e) {
            LoggerHelper::logRawException($this->logger, $e);
        });
    }

    protected function subscribeSingle(string $eventName, callable $handler): void
    {
        $channel = $this->makeChannelName($eventName);

        $this->singleHandlers[$channel] = $this->singleHandlers[$channel] ?? [];

        $this->singleHandlers[$channel][] = $handler;
    }

    protected function subscribePattern(string $eventPattern, callable $handler): void
    {
        $channel = $this->makeChannelName($eventPattern);

        if (isset($this->patternHandlers[$channel])) {
            throw new \LogicException(sprintf('Already subscribed to event pattern "%s"', $channel));
        }

        $this->patternHandlers[$channel] = $handler;
    }

    private function makeChannelName(string $eventName): string
    {
        // Prefix with app name and environment
        return implode('.', [
//            $this->appEnv->getAppCodename(),
//            $this->appEnv->getModeName(),
            $this->getTopicName(),
            $eventName,
        ]);
    }
}
