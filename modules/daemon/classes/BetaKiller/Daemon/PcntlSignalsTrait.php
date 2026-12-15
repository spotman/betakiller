<?php

declare(strict_types=1);

namespace BetaKiller\Daemon;

use React\EventLoop\LoopInterface;

trait PcntlSignalsTrait
{
    private array $signalHandlers = [];

    private function addSignalHandler(int $name, callable $handler): void
    {
        $this->signalHandlers[$name] = $handler;
    }

    private function bindSignalHandlers(LoopInterface $loop): void
    {
        pcntl_async_signals(true);

        // Batch registration for all previously registered signal handlers
        foreach ($this->signalHandlers as $signalName => $signalHandler) {
            $loop->addSignal($signalName, $signalHandler);
        }
    }

    private function unbindSignalHandlers(LoopInterface $loop): void
    {
        // Batch removal of all previously registered signal handlers
        foreach ($this->signalHandlers as $signalName => $signalHandler) {
            $loop->removeSignal($signalName, $signalHandler);
        }
    }
}
