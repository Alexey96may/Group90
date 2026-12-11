<?php

declare(strict_types=1);

namespace Group90;

use CURLFile;
use RuntimeException;

final class VkClient
{
    private const API_VERSION = '5.199';
    private const BASE_URL = 'https://api.vk.com/method/';

    public function __construct(
        private readonly string $token,
        private readonly int $groupId
    ) {}

    public function getUser(int $userId, string $fields = ''): ?object
    {
        $query = [
            'user_ids' => $userId,
            'access_token' => $this->token,
            'v' => self::API_VERSION,
        ];

        if ($fields !== '') {
            $query['fields'] = $fields;
        }

        $response = $this->getJson('users.get', $query);

        return $response->response[0] ?? null;
    }

    public function getGroupMembersCount(): int
    {
        $response = $this->getJson('groups.getById', [
            'group_id' => $this->groupId,
            'fields' => 'members_count',
            'access_token' => $this->token,
            'v' => self::API_VERSION,
        ]);

        if (isset($response->response->groups[0]->members_count)) {
            return (int) $response->response->groups[0]->members_count;
        }

        if (isset($response->response[0]->members_count)) {
            return (int) $response->response[0]->members_count;
        }

        throw new RuntimeException('Failed to fetch members_count from VK API');
    }

    public function getVideoAlbum(string $albumId): ?object
    {
        return $this->getJson('video.get', [
            'album_id' => $albumId,
            'access_token' => $this->token,
            'v' => self::API_VERSION,
        ]);
    }

    public function sendMessage(int $peerId, string $message, string $attachment = ''): void
    {
        $params = [
            'message' => $message,
            'peer_id' => $peerId,
            'access_token' => $this->token,
            'v' => self::API_VERSION,
            'random_id' => random_int(1, PHP_INT_MAX),
        ];

        if ($attachment !== '') {
            $params['attachment'] = $attachment;
        }

        $this->getJson('messages.send', $params);
    }

    public function updateCover(string $imagePath): void
    {
        $serverInfo = $this->getJson('photos.getOwnerCoverPhotoUploadServer', [
            'access_token' => $this->token,
            'group_id' => $this->groupId,
            'crop_x' => 0,
            'crop_y' => 0,
            'crop_x2' => 1200,
            'crop_y2' => 477,
            'v' => self::API_VERSION,
        ]);

        $uploadUrl = $serverInfo->response->upload_url ?? null;
        if (!is_string($uploadUrl) || $uploadUrl === '') {
            throw new RuntimeException('Invalid cover upload URL');
        }

        $ch = curl_init($uploadUrl);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => [
                'photo' => new CURLFile($imagePath, 'image/png', basename($imagePath)),
            ],
        ]);

        $rawResult = curl_exec($ch);
        if ($rawResult === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('cURL cover upload error: ' . $error);
        }
        curl_close($ch);

        $uploadData = json_decode($rawResult, true);
        if (!is_array($uploadData) || empty($uploadData['hash']) || empty($uploadData['photo'])) {
            throw new RuntimeException('Unexpected cover upload response: ' . $rawResult);
        }

        $this->getJson('photos.saveOwnerCoverPhoto', [
            'hash' => (string) $uploadData['hash'],
            'photo' => (string) $uploadData['photo'],
            'access_token' => $this->token,
            'v' => self::API_VERSION,
        ]);
    }

    /**
     * @param array<string, int|string> $params
     */
    private function getJson(string $method, array $params): object
    {
        $url = self::BASE_URL . $method . '?' . http_build_query($params);
        $raw = file_get_contents($url);
        if ($raw === false) {
            throw new RuntimeException("VK API request failed for method {$method}");
        }

        $decoded = json_decode($raw);
        if (!is_object($decoded)) {
            throw new RuntimeException("Invalid JSON response for method {$method}");
        }

        if (isset($decoded->error)) {
            $msg = $decoded->error->error_msg ?? 'Unknown VK API error';
            throw new RuntimeException("VK API error in {$method}: {$msg}");
        }

        return $decoded;
    }
}
