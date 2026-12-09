<?php

declare(strict_types=1);

use BetaKiller\Config\NotificationConfig;
use BetaKiller\Helper\NotificationHelper;
use BetaKiller\Model\RoleInterface;
use BetaKiller\Notification\Message\DeveloperTestAcceptingMessage;
use BetaKiller\Notification\Message\DeveloperTestBroadcastMessage;
use BetaKiller\Notification\Message\DeveloperTestDirectMessage;
use BetaKiller\Notification\Message\DeveloperTestFailingMessage;
use BetaKiller\Notification\Message\DeveloperTestRejectingMessage;
use BetaKiller\Notification\Transport\AcceptingTransport;
use BetaKiller\Notification\Transport\EmailTransport;
use BetaKiller\Notification\Transport\FailingTransport;
use BetaKiller\Notification\Transport\RejectingTransport;

return [
    NotificationConfig::ROOT_TRANSPORTS => [
        EmailTransport::getName(),

        // Test transports are below
        AcceptingTransport::getName(),
        RejectingTransport::getName(),
        FailingTransport::getName(),
    ],

    /**
     * Notification groups and relation to ACL roles
     *
     * [
     *   groupCodename1 => [role_codename1, role_codename2, ...],
     *   groupCodename2 => [...],
     *   ...
     * ]
     */
    NotificationConfig::ROOT_GROUPS     => [
        NotificationHelper::TEST_NOTIFICATIONS_GROUP => [
            NotificationConfig::ROLES => [
                RoleInterface::LOGIN,
            ],
        ],
    ],

    /**
     * Messages options
     *
     * [
     *   messageCodename1 => [
     *     'group' => groupCodename,
     *   ],
     *   messageCodename2 => [...],
     *   ...
     * ]
     */
    NotificationConfig::ROOT_MESSAGES   => [
        DeveloperTestDirectMessage::getCodename() => [
            NotificationConfig::FQCN      => DeveloperTestDirectMessage::class,
            NotificationConfig::GROUP     => NotificationHelper::TEST_NOTIFICATIONS_GROUP,
            NotificationConfig::TRANSPORT => EmailTransport::getName(),
        ],

        DeveloperTestBroadcastMessage::getCodename() => [
            NotificationConfig::FQCN      => DeveloperTestBroadcastMessage::class,
            NotificationConfig::GROUP     => NotificationHelper::TEST_NOTIFICATIONS_GROUP,
            NotificationConfig::TRANSPORT => EmailTransport::getName(),
        ],

        DeveloperTestAcceptingMessage::getCodename() => [
            NotificationConfig::FQCN      => DeveloperTestAcceptingMessage::class,
            NotificationConfig::GROUP     => NotificationHelper::TEST_NOTIFICATIONS_GROUP,
            NotificationConfig::TRANSPORT => AcceptingTransport::getName(),
        ],

        DeveloperTestRejectingMessage::getCodename() => [
            NotificationConfig::FQCN      => DeveloperTestRejectingMessage::class,
            NotificationConfig::GROUP     => NotificationHelper::TEST_NOTIFICATIONS_GROUP,
            NotificationConfig::TRANSPORT => RejectingTransport::getName(),
        ],

        DeveloperTestFailingMessage::getCodename() => [
            NotificationConfig::FQCN      => DeveloperTestFailingMessage::class,
            NotificationConfig::GROUP     => NotificationHelper::TEST_NOTIFICATIONS_GROUP,
            NotificationConfig::TRANSPORT => FailingTransport::getName(),
        ],
    ],
];
