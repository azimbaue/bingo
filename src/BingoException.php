<?php
declare(strict_types=1);

namespace Bingo;

final class BingoException extends \RuntimeException
{
    private int $httpStatus;
    private string $errorCode;
    /** @var array<string, mixed> */
    private array $extra;

    /**
     * @param array<string, mixed> $extra
     */
    public function __construct(
        string $message,
        int $httpStatus = 400,
        string $errorCode = 'BAD_REQUEST',
        array $extra = []
    ) {
        parent::__construct($message, $httpStatus);
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
        $this->extra = $extra;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getExtra(): array
    {
        return $this->extra;
    }
}
