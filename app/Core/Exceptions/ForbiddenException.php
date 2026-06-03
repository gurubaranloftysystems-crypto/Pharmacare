<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

class ForbiddenException extends HttpException
{
    public function __construct(string $message = 'Access denied.', ?\Throwable $previous = null)
    {
        parent::__construct($message, 403, $previous);
    }
}