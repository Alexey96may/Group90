<?php

declare(strict_types=1);

use Group90\CoverGenerator;
use Group90\Handlers\GroupJoinHandler;
use Group90\Handlers\GroupLeaveHandler;
use Group90\Handlers\MessageNewHandler;
use Group90\Logger;
use Group90\VkClient;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Group90\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativePath = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = __DIR__ . '/src/' . $relativePath . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

function loadEnvFile(string $envPath): void
{
    if (!is_file($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $parts = explode('=', $trimmed, 2);
        if (count($parts) !== 2) {
            continue;
        }

        $key = trim($parts[0]);
        $value = trim($parts[1]);

        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }

        if (getenv($key) === false) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
        }
    }
}

function envValue(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val === false || $val === '') {
        return $default;
    }

    return $val;
}

loadEnvFile(__DIR__ . '/.env');

$rawInput = file_get_contents('php://input');
if ($rawInput === false || $rawInput === '') {
    http_response_code(200);
    echo 'ok';
    return;
}

$data = json_decode($rawInput);
if (!is_object($data) || !isset($data->type)) {
    http_response_code(200);
    echo 'ok';
    return;
}

$confirmationToken = envValue('VK_CONFIRMATION_TOKEN');
$token = envValue('VK_GROUP_TOKEN');
$groupId = (int) envValue('VK_GROUP_ID', '226121937');
$videoAlbumId = envValue('VK_VIDEO_ALBUM_ID', '226121937_1');
$audioPlaylist = envValue('VK_AUDIO_PLAYLIST', 'audio_playlist-226121937_2');

$logger = new Logger(__DIR__ . '/message.txt');
$vk = new VkClient($token, $groupId);
$coverGenerator = new CoverGenerator(__DIR__, __DIR__ . '/Comic_CAT.otf');

switch ($data->type) {
    case 'confirmation':
        echo $confirmationToken;
        break;

    case 'group_leave':
        (new GroupLeaveHandler($vk, $logger, __DIR__ . '/lastID.txt'))->handle($data);
        echo 'ok';
        break;

    case 'group_join':
        (new GroupJoinHandler($vk, $coverGenerator, $logger, __DIR__ . '/lastID.txt'))->handle($data);
        echo 'ok';
        break;

    case 'message_new':
        (new MessageNewHandler($vk, $logger, $videoAlbumId, $audioPlaylist))->handle($data);
        echo 'ok';
        break;

    default:
        $coverGenerator->renderPreviewResponse();
        break;
}
