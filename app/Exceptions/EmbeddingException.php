<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The local Model2Vec embedding service could not be reached or returned
 * vectors that do not match the configured model.
 */
class EmbeddingException extends RuntimeException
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
        return new self(self::UNAVAILABLE, 'The author embedding service is unavailable.');
    }

    public static function invalidResponse(): self
    {
        return new self(self::INVALID_RESPONSE, 'The author embedding service returned an invalid response.');
    }
}
