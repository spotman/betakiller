<?php
declare(strict_types=1);

namespace BetaKiller\MessageBus;

use React\EventLoop\LoopInterface;

/**
 * Interface EventTransportInterface
 *
 * @package BetaKiller\MessageBus
 */
interface EventTransportInterface
{
    /**
     * Start consuming loop
     *
     */
    public function startConsuming(): void;

    /**
     * Stop consuming loop
     *
     */
    public function stopConsuming(): void;
}
