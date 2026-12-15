<?php

declare(strict_types=1);

namespace BetaKiller\Event;

use BetaKiller\MessageBus\BoundedEventMessageInterface;

final class WebLoginEvent extends AbstractWebAuthRequestedEvent implements BoundedEventMessageInterface
{
    public static function getExternalName(): string
    {
        return 'web.login';
    }
}
