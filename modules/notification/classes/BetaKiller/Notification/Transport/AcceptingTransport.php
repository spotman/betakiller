<?php

namespace BetaKiller\Notification\Transport;

use BetaKiller\Notification\EnvelopeInterface;
use BetaKiller\Notification\Message\MessageInterface;
use BetaKiller\Notification\MessageTargetInterface;

final readonly class AcceptingTransport extends AbstractTransport
{
    public static function getName(): string
    {
        return 'accepting';
    }

    /**
     * @inheritDoc
     */
    public function isSubjectRequired(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function isEnabledFor(MessageTargetInterface $target): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function canHandle(EnvelopeInterface $envelope): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function send(
        MessageInterface $message,
        MessageTargetInterface $target,
        string $body
    ): bool {
        return true;
    }
}
