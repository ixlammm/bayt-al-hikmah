<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A failure while asking the internal scraper service for a channel. The code
 * is mapped to a seller-facing message by the import controller.
 */
class TelegramScraperException extends RuntimeException
{
    public const CHANNEL_NOT_FOUND = 'channel_not_found';

    public const INVALID_CHANNEL = 'invalid_channel';

    public const UNAVAILABLE = 'unavailable';

    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function channelNotFound(): self
    {
        return new self(self::CHANNEL_NOT_FOUND, 'That Telegram channel could not be found or has no public preview.');
    }

    public static function invalidChannel(): self
    {
        return new self(self::INVALID_CHANNEL, 'Enter a public Telegram channel username or link.');
    }

    public static function unavailable(): self
    {
        return new self(self::UNAVAILABLE, 'The Telegram scraper is unavailable right now.');
    }
}
