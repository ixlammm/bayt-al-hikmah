<?php

namespace App\Exceptions;

use RuntimeException;

/** A Firebase ID token that is missing, malformed, expired or not signed for this project. */
class InvalidFirebaseToken extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self('Invalid Firebase ID token: '.$reason);
    }
}
