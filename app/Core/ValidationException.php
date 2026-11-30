<?php
declare(strict_types=1);

namespace App\Core;

/** Thrown by services when business validation fails. Carries field-level errors. */
final class ValidationException extends \RuntimeException
{
    /** @param array<string,string> $errors */
    public function __construct(public array $errors, string $message = 'Some fields need attention.')
    {
        parent::__construct($message);
    }

    public static function one(string $field, string $message): self
    {
        return new self([$field => $message], $message);
    }
}
