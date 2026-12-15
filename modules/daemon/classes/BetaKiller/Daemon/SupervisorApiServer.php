<?php

declare(strict_types=1);

namespace BetaKiller\Daemon;

use BetaKiller\Daemon\Supervisor\DaemonController;
use BetaKiller\Env\AppEnvInterface;
use Fig\Http\Message\StatusCodeInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use React\EventLoop\LoopInterface;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Promise\PromiseInterface;
use React\Socket\SocketServer;
use Throwable;
use function hash_equals;
use function json_encode;
use function preg_match;
use function rawurldecode;

final class SupervisorApiServer
{
    private ?HttpServer $httpServer = null;
    private ?SocketServer $socket = null;
    private readonly string $token;
    private readonly int $port;

    public function __construct(
        private readonly LoopInterface $loop,
        private readonly DaemonController $controller,
        AppEnvInterface $appEnv
    ) {
        $this->port = (int)$appEnv->getEnvVariable('DAEMON_API_PORT', true);
        $this->token = $appEnv->getEnvVariable('DAEMON_API_TOKEN', true);

        if ($this->port < 1 || $this->port > 65535 || $this->token === '') {
            throw new DaemonException('Invalid Supervisor API port or token configuration');
        }
    }

    public function start(): void
    {
        if ($this->socket !== null) {
            return;
        }

        $this->httpServer = new HttpServer($this->loop, function (ServerRequestInterface $request) {
            return $this->handleRequest($request);
        });

        $uri = '0.0.0.0:'.$this->port;
        $this->socket = new SocketServer($uri, [], $this->loop);
        $this->httpServer->listen($this->socket);
    }

    public function stop(): void
    {
        $this->socket?->close();
        $this->httpServer = null;
        $this->socket = null;
    }

    private function handleRequest(ServerRequestInterface $request): ResponseInterface|PromiseInterface
    {
        if (!hash_equals($this->token, $this->getBearerToken($request))) {
            return $this->jsonResponse(StatusCodeInterface::STATUS_UNAUTHORIZED, ['error' => 'Unauthorized']);
        }

        $path = $request->getUri()->getPath();
        $method = $request->getMethod();

        if ($method === 'GET' && $path === '/status') {
            return $this->jsonResponse(StatusCodeInterface::STATUS_OK, ['daemons' => $this->controller->getStatus()]);
        }

        if ($method !== 'POST' || !preg_match('#^/([^/]+)/(start|stop|restart)$#', $path, $matches)) {
            return $this->jsonResponse(StatusCodeInterface::STATUS_NOT_FOUND, ['error' => 'Not found']);
        }

        $name = rawurldecode($matches[1]);
        $action = $matches[2];

        try {
            $promise = match ($action) {
                'start'   => $this->controller->start($name),
                'stop'    => $this->controller->stop($name),
                'restart' => $this->controller->restart($name),
            };
        } catch (Throwable $e) {
            return $this->jsonResponse(StatusCodeInterface::STATUS_CONFLICT, ['error' => $e->getMessage()]);
        }

        return $promise->then(
            fn() => $this->jsonResponse(StatusCodeInterface::STATUS_OK, ['name' => $name, 'action' => $action, 'status' => 'accepted']),
            fn(Throwable $e) => $this->jsonResponse(StatusCodeInterface::STATUS_CONFLICT, ['error' => $e->getMessage()])
        );
    }

    private function getBearerToken(ServerRequestInterface $request): string
    {
        $authorization = $request->getHeaderLine('Authorization');

        if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
            return trim($matches[1]);
        }

        return '';
    }

    private function jsonResponse(int $status, array $data): ResponseInterface
    {
        return new Response(
            $status,
            ['Content-Type' => 'application/json'],
            json_encode($data, JSON_THROW_ON_ERROR)
        );
    }
}
