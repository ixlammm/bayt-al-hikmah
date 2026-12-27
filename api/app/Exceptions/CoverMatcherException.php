<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The internal cover matching service could not be reached or returned an
 * invalid response. Matching is optional, so the import falls back to the
 * Telegram photo when this happens.
 */
class CoverMatcherException extends RuntimeException
{
    public const UNAVAILABLE = 'unavailable';

    public const INVALID_RESPONSE = 'invalid_response';

    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function unavailable(): self
    {
        return new self(self::UNAVAILABLE, 'The cover matching service is unavailable.');
    }

    public static function invalidResponse(): self
    {
        return new self(self::INVALID_RESPONSE, 'The cover matching service returned an invalid response.');
    }
}
