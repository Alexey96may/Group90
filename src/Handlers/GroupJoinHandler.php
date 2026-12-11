<?php

declare(strict_types=1);

namespace Group90\Handlers;

use Group90\CoverGenerator;
use Group90\Logger;
use Group90\VkClient;
use Throwable;

final class GroupJoinHandler
{
    public function __construct(
        private readonly VkClient $vk,
        private readonly CoverGenerator $coverGenerator,
        private readonly Logger $logger,
        private readonly string $lastIdFilePath
    ) {}

    public function handle(object $data): void
    {
        $userId = (int) ($data->object->user_id ?? 0);
        if ($userId <= 0) {
            return;
        }

        file_put_contents($this->lastIdFilePath, (string) $userId);

        $userInfo = null;
        try {
            $userInfo = $this->vk->getUser($userId, 'photo_200');
            if ($userInfo === null) {
                return;
            }

            $memberCount = $this->vk->getGroupMembersCount();
            $firstName = (string) ($userInfo->first_name ?? '');
            $lastName = (string) ($userInfo->last_name ?? '');
            $photoUrl = (string) ($userInfo->photo_200 ?? '');

            $coverPath = $this->coverGenerator->generateJoinCover(
                $memberCount,
                $firstName,
                $lastName,
                $photoUrl
            );

            $this->vk->updateCover($coverPath);
            $this->logger->write("#{$memberCount} {$firstName} {$lastName}");
        } catch (Throwable $e) {
            $this->logger->write($userInfo ?? $e->getMessage());
        }
    }
}
