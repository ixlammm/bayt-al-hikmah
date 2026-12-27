<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The AI provider could not answer, returned unusable JSON, or blocked the
 * content. The message is safe for the seller; the original body is not kept.
 */
class AiException extends RuntimeException
{
    public const UNAVAILABLE = 'unavailable';

    public const INVALID_RESPONSE = 'invalid_response';

    public const BLOCKED = 'blocked';

    public const INVALID_KEY = 'invalid_key';

    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function unavailable(): self
    {
        return new self(self::UNAVAILABLE, 'The AI provider is unavailable right now.');
    }

    public static function invalidResponse(): self
    {
        return new self(self::INVALID_RESPONSE, 'The AI provider returned an invalid response.');
    }

    public static function blocked(): self
    {
        return new self(self::BLOCKED, 'The AI provider refused to read one of the posts.');
    }

    public static function invalidKey(): self
    {
        return new self(self::INVALID_KEY, 'The AI provider rejected its API key.');
    }
}
