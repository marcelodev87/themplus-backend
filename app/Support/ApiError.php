<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApiError
{
    public const GENERIC_MESSAGE = 'Ocorreu um erro interno. Tente novamente em instantes.';

    /**
     * Returns a message that is safe to show to the API client.
     *
     * Messages of exceptions that the application throws on purpose (a plain
     * \Exception, validation and HTTP exceptions) are meant for the user and are kept.
     * Any other exception (QueryException, PDOException, TypeError, ...) may expose SQL,
     * file paths or other internals, so it is replaced by a generic message.
     * The caller is expected to log the original message.
     */
    public static function message(Throwable $e): string
    {
        if ($e::class === \Exception::class
            || $e::class === \InvalidArgumentException::class
            || $e instanceof ValidationException
            || $e instanceof HttpExceptionInterface) {
            return $e->getMessage();
        }

        return self::GENERIC_MESSAGE;
    }
}
