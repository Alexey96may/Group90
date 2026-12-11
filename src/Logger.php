<?php

declare(strict_types=1);

namespace Group90;

final class Logger
{
    public function __construct(
        private readonly string $logFilePath
    ) {}

    public function write(mixed $payload, bool $clear = false): void
    {
        $now = date('Y-m-d H:i:s');
        $formatted = $now . ' ' . print_r($payload, true) . "\r\n";
        $flags = $clear ? 0 : FILE_APPEND;

        file_put_contents($this->logFilePath, $formatted, $flags);
    }
}
