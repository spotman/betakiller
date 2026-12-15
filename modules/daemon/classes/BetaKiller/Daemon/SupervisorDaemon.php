<?php
declare(strict_types=1);

namespace BetaKiller\Daemon;

use BetaKiller\Daemon\Supervisor\DaemonController;
use BetaKiller\Env\AppEnvInterface;
use Psr\Log\LoggerInterface;
use React\EventLoop\LoopInterface;
use React\Promise\PromiseInterface;
use function React\Promise\resolve;
use const SIGUSR1;
use const SIGUSR2;

final class SupervisorDaemon extends AbstractDaemon
{
    public const CODENAME = 'Supervisor';

    public const SIGNAL_RELOAD  = SIGUSR1;
    public const SIGNAL_RESTART = SIGUSR2;

    /**
     * @var \BetaKiller\Daemon\Supervisor\DaemonController
     */
    private DaemonController $controller;

    /**
     * @var \Psr\Log\LoggerInterface
     */
    private LoggerInterface $logger;

    private ?SupervisorApiServer $apiServer = null;

    private AppEnvInterface $appEnv;

    /**
     * Supervisor constructor.
     *
     * @param \BetaKiller\Daemon\Supervisor\DaemonController $controller
     * @param \Psr\Log\LoggerInterface                       $logger
     * @param \BetaKiller\Env\AppEnvInterface                 $appEnv
     */
    public function __construct(
        DaemonController $controller,
        LoggerInterface  $logger,
        AppEnvInterface $appEnv
    ) {
        $this->logger     = $logger;
        $this->controller = $controller;
        $this->appEnv     = $appEnv;
    }

    public function startDaemon(LoopInterface $loop): PromiseInterface
    {
        $this->controller->bindLoop();

        // Do not wait and allow Runner to start the loop (run loop-based event handlers)
        $this->controller->startAll()->done(function () {
            $this->logger->info('Supervisor is started');
        });

        $this->apiServer = new SupervisorApiServer($loop, $this->controller, $this->appEnv);
        $this->apiServer->start();

        return resolve();
    }

    public function stopDaemon(LoopInterface $loop): PromiseInterface
    {
        // Stop all system timers
        $this->controller->unbindLoop();

        // Wait for all sub-processes
        $stopPromise = $this->controller->stopAll();

        // Prevent failed promise exception
        $stopPromise->then(
            fn() => $this->logger->info('Supervisor is shutting down'),
            fn() => $this->logger->warning('Some daemons have not been stopped, kill forced'),
        );

        $this->apiServer?->stop();
        $this->apiServer = null;

        return $stopPromise;
    }

    /**
     * @inheritDoc
     */
    public function isRestartOnFsChangesAllowed(): bool
    {
        // Keep Supervisor running, restart manually if required
        return false;
    }

    /**
     * @inheritDoc
     */
    public function isShutdownOnSigTermAllowed(): bool
    {
        // Supervisor will react to system reboot and shut down all daemons
        return true;
    }

    public function getStartupTimeout(): int
    {
        // Wait for all child processes to be started
        return AbstractDaemon::STARTUP_TIMEOUT * 2;
    }

    public function getShutdownTimeout(): int
    {
        // Wait for all child processes to be terminated
        return AbstractDaemon::SHUTDOWN_TIMEOUT * 2;
    }
}
