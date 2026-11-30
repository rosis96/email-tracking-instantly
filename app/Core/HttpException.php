<?php
declare(strict_types=1);

namespace App\Core;

final class HttpException extends \RuntimeException
{
    public function __construct(public int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : match ($status) {
            403 => 'You do not have permission to do that.',
            404 => 'The page or record you asked for does not exist.',
            419 => 'Your form expired. Refresh the page and try again.',
            422 => 'Some fields need attention.',
            429 => 'Too many attempts. Please wait and try again.',
            default => 'Something went wrong.',
        }, $status);
    }
}
