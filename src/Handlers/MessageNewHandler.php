<?php

declare(strict_types=1);

namespace Group90\Handlers;

use Group90\Logger;
use Group90\VkClient;
use Throwable;

final class MessageNewHandler
{
    public function __construct(
        private readonly VkClient $vk,
        private readonly Logger $logger,
        private readonly string $videoAlbumId,
        private readonly string $audioPlaylist
    ) {}

    public function handle(object $data): void
    {
        $messageObj = $data->object->message ?? null;
        if (!is_object($messageObj)) {
            return;
        }

        $userId = (int) ($messageObj->from_id ?? 0);
        $userText = (string) ($messageObj->text ?? '');
        if ($userId === 0) {
            return;
        }

        $userName = '';
        try {
            $userInfo = $this->vk->getUser($userId);
            $userName = (string) ($userInfo->first_name ?? '');
            $russVideos = $this->vk->getVideoAlbum($this->videoAlbumId);
            $this->logger->write($russVideos);
        } catch (Throwable $e) {
            $this->logger->write($e->getMessage());
        }

        $attachment = '';

        if ($userText === 'Начать' || preg_match('/([Пп]ривет.*)|([Зз]дравству).+/u', $userText) === 1) {
            $reply = "Привет, {$userName}! Это бот 90-х. Пока что я умею только советовать музыку. Посоветовать что-то из дискотеки 90-х?";
        } elseif (preg_match('/([Пп]осовет.+)|([Дд]а)|([Хх]орошо)/u', $userText) === 1) {
            $reply = 'Лови!';
            $attachment = $this->audioPlaylist;
        } elseif (preg_match('/тест/ui', $userText) === 1) {
            $reply = 'Ок!';
        } else {
            $this->logger->write($data);
            $reply = 'Я тебя не понимаю! Пожалуйста, переформулируй своё предложение. Пока что я умею только советовать музыку. Посоветовать что-то из дискотеки 90-х?';
        }

        try {
            $this->vk->sendMessage($userId, $reply, $attachment);
        } catch (Throwable $e) {
            $this->logger->write($e->getMessage());
        }
    }
}
