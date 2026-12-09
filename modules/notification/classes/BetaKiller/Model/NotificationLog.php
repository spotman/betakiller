<?php

declare(strict_types=1);

namespace BetaKiller\Model;

use BetaKiller\Notification\Message\MessageInterface;
use BetaKiller\Notification\MessageTargetInterface;
use BetaKiller\Notification\TransportInterface;
use DateTimeImmutable;

class NotificationLog extends \ORM implements NotificationLogInterface
{
    public const DB_GROUP = 'notifications';

    public const COL_ID           = 'id';
    public const COL_HASH         = 'hash';
    public const COL_USER_ID      = 'user_id';
    public const COL_MESSAGE_NAME = 'name';
    public const COL_TARGET       = 'target';
    public const COL_PROCESSED_AT = 'processed_at';
    public const COL_STATUS       = 'status';
    public const COL_TRANSPORT    = 'transport';
    public const COL_LANG         = 'lang';
    public const COL_SUBJ         = 'subject';
    public const COL_BODY         = 'body';
    public const COL_ACTION_URL   = 'action_url';
    public const COL_RESULT       = 'result';
    public const COL_READ_AT      = 'read_at';

    public const STATUS_PENDING   = 'pending';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_FAILED    = 'failed';

    public const MAX_LENGTH_CODENAME = 64;

    /**
     * Custom configuration (set table name, configure relations, load_with(), etc)
     */
    protected function configure(): void
    {
        $this->_db_group   = self::DB_GROUP;
        $this->_table_name = 'notification_log';
    }

    public static function createFrom(
        TransportInterface $transport,
        MessageTargetInterface $target,
        MessageInterface $message,
        string $body
    ): NotificationLogInterface {
        $entity = (new self())
            ->setHash($message::calculateHashFor($target))
            ->setProcessedAt(new DateTimeImmutable())
            ->setMessageName($message::getCodename())
            ->setTarget($target)
            ->setBody($body)
            ->setTransport($transport)
            ->setLanguageIsoCode($target->getLanguageIsoCode())
            ->markAsPending();

        $subject = $message->getSubject();

        if ($subject) {
            $entity->setSubject($subject);
        }

        if ($message->hasActionUrl()) {
            $entity->setActionUrl($message->getActionUrl());
        }

        return $entity;
    }

    /**
     * @inheritDoc
     */
    public function isCachingAllowed(): bool
    {
        // Too much garbage in the cache
        return false;
    }

    public function setProcessedAt(DateTimeImmutable $value): NotificationLogInterface
    {
        $this->set_datetime_column_value(self::COL_PROCESSED_AT, $value);

        return $this;
    }

    public function setMessageName(string $messageName): NotificationLogInterface
    {
        $this->set(self::COL_MESSAGE_NAME, $messageName);

        return $this;
    }

    public function setTarget(MessageTargetInterface $target): NotificationLogInterface
    {
        $this->set(self::COL_TARGET, $target->getMessageIdentity());

        if ($target instanceof UserInterface) {
            $this->set(self::COL_USER_ID, $target->getID());
        }

        return $this;
    }

    /**
     * Returns linked user ID if exists
     *
     * @return string|null
     */
    public function getTargetUserId(): ?string
    {
        $raw = $this->get(self::COL_USER_ID);

        // PK is numeric, so DB driver returns int here
        return $raw
            ? (string)$raw
            : null;
    }

    public function setTransport(TransportInterface $transport): NotificationLogInterface
    {
        $this->set(self::COL_TRANSPORT, $transport::getName());

        return $this;
    }

    public function setSubject(string $subj): NotificationLogInterface
    {
        $this->set(self::COL_SUBJ, $subj);

        return $this;
    }

    /**
     * @return string
     */
    public function getSubject(): ?string
    {
        return $this->get(self::COL_SUBJ);
    }

    public function setBody(string $body): NotificationLogInterface
    {
        $this->set(self::COL_BODY, $body);

        return $this;
    }

    private function markAsPending(): NotificationLogInterface
    {
        return $this->setStatus(self::STATUS_PENDING);
    }

    public function markAsSucceeded(): NotificationLogInterface
    {
        return $this->setStatus(self::STATUS_SUCCEEDED);
    }

    /**
     * @inheritDoc
     */
    public function markAsRejected(): NotificationLogInterface
    {
        return $this->setStatus(self::STATUS_REJECTED);
    }

    public function markAsFailed(string $result = null): NotificationLogInterface
    {
        if ($result) {
            $this->set(self::COL_RESULT, $result);
        }

        return $this->setStatus(self::STATUS_FAILED);
    }

    public function getFailureReason(): ?string
    {
        return $this->get(self::COL_RESULT);
    }

    /**
     * @return \DateTimeImmutable
     */
    public function getProcessedAt(): DateTimeImmutable
    {
        return $this->get_datetime_column_value(self::COL_PROCESSED_AT);
    }

    /**
     * @return string
     */
    public function getMessageName(): string
    {
        return (string)$this->get(self::COL_MESSAGE_NAME);
    }

    /**
     * @return string
     * @throws \Kohana_Exception
     */
    public function getTargetIdentity(): string
    {
        return (string)$this->get(self::COL_TARGET);
    }

    /**
     * @return string
     */
    public function getTransportName(): string
    {
        return (string)$this->get(self::COL_TRANSPORT);
    }

    /**
     * @return string
     */
    public function getBody(): string
    {
        return (string)$this->get(self::COL_BODY);
    }

    /**
     * @inheritDoc
     */
    public function getStatus(): string
    {
        return (string)$this->get(self::COL_STATUS);
    }

    /**
     * @inheritDoc
     */
    public function isPending(): bool
    {
        return $this->getStatus() === self::STATUS_PENDING;
    }

    /**
     * @inheritDoc
     */
    public function isSucceeded(): bool
    {
        return $this->getStatus() === self::STATUS_SUCCEEDED;
    }

    /**
     * @inheritDoc
     */
    public function isFailed(): bool
    {
        return $this->getStatus() === self::STATUS_FAILED;
    }

    /**
     * @inheritDoc
     */
    public function isRejected(): bool
    {
        return $this->getStatus() === self::STATUS_REJECTED;
    }

    private function setStatus(string $value): NotificationLogInterface
    {
        $this->set(self::COL_STATUS, $value);

        return $this;
    }

    /**
     * @return string
     */
    public function getHash(): string
    {
        return (string)$this->get(self::COL_HASH);
    }

    /**
     * @inheritDoc
     */
    public function setHash(string $value): NotificationLogInterface
    {
        $this->set(self::COL_HASH, $value);

        return $this;
    }

    /**
     * @param string $isoCode
     *
     * @return \BetaKiller\Model\NotificationLogInterface
     */
    public function setLanguageIsoCode(string $isoCode): NotificationLogInterface
    {
        $this->set(self::COL_LANG, $isoCode);

        return $this;
    }

    /**
     * @return string
     */
    public function getLanguageIsoCode(): string
    {
        return (string)$this->get(self::COL_LANG);
    }

    /**
     * @inheritDoc
     */
    public function markAsRead(): void
    {
        $this->set_datetime_column_value(self::COL_READ_AT, new DateTimeImmutable("now"));
    }

    /**
     * @inheritDoc
     */
    public function isRead(): bool
    {
        return $this->get(self::COL_READ_AT) !== null;
    }

    /**
     * @inheritDoc
     */
    public function getReadAt(): DateTimeImmutable
    {
        return $this->get_datetime_column_value(self::COL_READ_AT);
    }

    /**
     * @inheritDoc
     */
    public function isRetryAvailable(): bool
    {
        return !$this->isSucceeded() && $this->getBody();
    }

    /**
     * @inheritDoc
     */
    public function setActionUrl(string $url): NotificationLogInterface
    {
        $this->set(self::COL_ACTION_URL, $url);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function hasActionUrl(): bool
    {
        return !empty($this->get(self::COL_ACTION_URL));
    }

    /**
     * @inheritDoc
     */
    public function getActionUrl(): string
    {
        return $this->get(self::COL_ACTION_URL);
    }
}
