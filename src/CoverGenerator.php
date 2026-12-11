<?php

declare(strict_types=1);

namespace Group90;

use GdImage;
use RuntimeException;

final class CoverGenerator
{
    private const AVATAR_X = 768;
    private const AVATAR_Y = 170;
    private const AVATAR_SIZE = 240;

    private const TEXT_MIN_X = 780;
    private const TEXT_MAX_X = 1000;
    private const TEXT_CLIP_TOP = 400;
    private const TEXT_CLIP_BOTTOM = 460;
    private const TEXT_BASELINE_Y = 440;
    private const FONT_SIZE = 13;

    public function __construct(
        private readonly string $baseDir,
        private readonly string $fontPath
    ) {}

    public function generateJoinCover(
        int $memberNumber,
        string $firstName,
        string $lastName,
        string $avatarUrl
    ): string {
        $avatarRaw = file_get_contents($avatarUrl);
        if ($avatarRaw === false) {
            throw new RuntimeException('Failed to download user avatar');
        }

        $sourceAvatar = imagecreatefromstring($avatarRaw);
        if (!$sourceAvatar instanceof GdImage) {
            throw new RuntimeException('Failed to decode user avatar image');
        }

        $backgroundPath = $this->baseDir . '/images/main' . random_int(1, 3) . '.png';
        $canvas = $this->buildCoverCanvas($backgroundPath, $sourceAvatar, $memberNumber, $firstName, $lastName);
        imagedestroy($sourceAvatar);

        $resultPath = $this->baseDir . '/images/result.png';
        imagepng($canvas, $resultPath);
        imagedestroy($canvas);

        return $resultPath;
    }

    public function renderPreviewResponse(): void
    {
        $fallbackAvatarPath = $this->baseDir . '/avatar.png';
        $sourceAvatar = is_file($fallbackAvatarPath)
            ? imagecreatefrompng($fallbackAvatarPath)
            : null;

        if (!$sourceAvatar instanceof GdImage) {
            $sourceAvatar = imagecreatetruecolor(self::AVATAR_SIZE, self::AVATAR_SIZE);
            $bg = imagecolorallocate($sourceAvatar, 120, 144, 156);
            imagefill($sourceAvatar, 0, 0, $bg);
        }

        $backgroundPath = $this->baseDir . '/images/main' . random_int(1, 3) . '.png';
        $canvas = $this->buildCoverCanvas(
            $backgroundPath,
            $sourceAvatar,
            535,
            'ВинокурчанЕККККККККККККККККККККККККовский',
            'Винокурчановский'
        );
        imagedestroy($sourceAvatar);

        header('Content-Type: image/png');
        imagepng($canvas);
        imagedestroy($canvas);
    }

    private function buildCoverCanvas(
        string $backgroundPath,
        GdImage $sourceAvatar,
        int $memberNumber,
        string $firstName,
        string $lastName
    ): GdImage {
        $canvas = imagecreatefrompng($backgroundPath);
        if (!$canvas instanceof GdImage) {
            throw new RuntimeException("Failed to load background image: {$backgroundPath}");
        }

        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);

        $circularAvatar = $this->applyCircularMask($sourceAvatar, self::AVATAR_SIZE);
        imagecopy(
            $canvas,
            $circularAvatar,
            self::AVATAR_X,
            self::AVATAR_Y,
            0,
            0,
            self::AVATAR_SIZE,
            self::AVATAR_SIZE
        );
        imagedestroy($circularAvatar);

        $textColor = imagecolorallocate($canvas, 0, 0, 0);
        $fullName = trim($firstName . ' ' . $lastName);
        $labelText = '#' . $memberNumber . ' ' . $fullName;

        $maxWidth = self::TEXT_MAX_X - self::TEXT_MIN_X;
        $centerX = self::TEXT_MIN_X + ($maxWidth / 2.0);
        $textWidth = $this->measureTextWidth(self::FONT_SIZE, $labelText);
        $posX = $centerX - ($textWidth / 2.0);

        if ($textWidth > $maxWidth) {
            $lastNameInitial = mb_substr($lastName, 0, 1);
            $labelText = '#' . $memberNumber . ' ' . $firstName . ($lastNameInitial !== '' ? ' ' . $lastNameInitial . '.' : '');
            $textWidth = $this->measureTextWidth(self::FONT_SIZE, $labelText);
            $posX = $textWidth > $maxWidth
                ? (float) self::TEXT_MIN_X
                : $centerX - ($textWidth / 2.0);
        }

        imagesetclip($canvas, self::TEXT_MIN_X, self::TEXT_CLIP_TOP, self::TEXT_MAX_X, self::TEXT_CLIP_BOTTOM);
        imagettftext(
            $canvas,
            self::FONT_SIZE,
            0,
            (int) round($posX),
            self::TEXT_BASELINE_Y,
            $textColor,
            $this->fontPath,
            $labelText
        );
        imagesetclip($canvas, 0, 0, imagesx($canvas), imagesy($canvas));

        return $canvas;
    }

    private function applyCircularMask(GdImage $source, int $size): GdImage
    {
        $resized = imagecreatetruecolor($size, $size);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);

        $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
        imagefilledrectangle($resized, 0, 0, $size, $size, $transparent);

        imagecopyresampled(
            $resized,
            $source,
            0,
            0,
            0,
            0,
            $size,
            $size,
            imagesx($source),
            imagesy($source)
        );

        $radius = $size / 2.0;
        $center = ($size - 1) / 2.0;
        $feather = 1.2;

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $dx = $x - $center;
                $dy = $y - $center;
                $distance = sqrt(($dx * $dx) + ($dy * $dy));

                if ($distance <= $radius - $feather) {
                    continue;
                }

                if ($distance >= $radius + $feather) {
                    imagesetpixel($resized, $x, $y, $transparent);
                    continue;
                }

                $rgba = imagecolorat($resized, $x, $y);
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                $origAlpha = ($rgba >> 24) & 0x7F;

                $t = ($distance - ($radius - $feather)) / (2.0 * $feather);
                $edgeAlpha = (int) round($t * 127);
                $finalAlpha = max($origAlpha, min(127, $edgeAlpha));

                $colorWithAlpha = imagecolorallocatealpha($resized, $r, $g, $b, $finalAlpha);
                imagesetpixel($resized, $x, $y, $colorWithAlpha);
            }
        }

        return $resized;
    }

    private function measureTextWidth(float $fontSize, string $text): float
    {
        $box = imagettfbbox($fontSize, 0, $this->fontPath, $text);
        if ($box === false) {
            return 0.0;
        }

        return (float) ($box[2] - $box[0]);
    }
}
