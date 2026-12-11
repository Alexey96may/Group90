<?php

declare(strict_types=1);

namespace Group90\Handlers;

use Group90\Logger;
use Group90\VkClient;
use Throwable;

final class GroupLeaveHandler
{
    public function __construct(
        private readonly VkClient $vk,
        private readonly Logger $logger,
        private readonly string $lastIdFilePath
    ) {}

    public function handle(object $data): void
    {
        $userId = (int) ($data->object->user_id ?? 0);
        if ($userId <= 0 || !is_file($this->lastIdFilePath)) {
            return;
        }

        $lastId = trim((string) file_get_contents($this->lastIdFilePath));
        if ($lastId !== (string) $userId) {
            return;
        }

        $defaultCoverPath = dirname(__DIR__, 2) . '/images/mainNone.png';
        if (!is_file($defaultCoverPath)) {
            $this->logger->write("Default cover not found: {$defaultCoverPath}");
            return;
        }

        try {
            $this->vk->updateCover($defaultCoverPath);
        } catch (Throwable $e) {
            $this->logger->write($e->getMessage());
        }
    }
}
