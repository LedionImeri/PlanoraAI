<?php
declare(strict_types=1);

/**
 * Error raised by GrokClient. $userMessage is safe to show in the UI.
 */
final class GrokException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly string $userMessage = 'The AI service is unavailable right now. Please try again.',
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $httpStatus);
    }
}
