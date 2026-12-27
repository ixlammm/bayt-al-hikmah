<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a store does not have enough points for an operation. The
 * message is safe to show to the store owner.
 */
class InsufficientPoints extends RuntimeException
{
    public function __construct(
        public readonly int $required,
        public readonly int $available,
    ) {
        parent::__construct('This store does not have enough points.');
    }

    /** @return array{required: int, available: int} */
    public function context(): array
    {
        return [
            'required' => $this->required,
            'available' => $this->available,
        ];
    }
}
