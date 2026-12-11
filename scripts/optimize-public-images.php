<?php

declare(strict_types=1);

$imageDirectory = dirname(__DIR__) . '/public/images';
$sources = glob($imageDirectory . '/*.png') ?: [];
$maxWidth = 1920;
$quality = 82;

foreach ($sources as $sourcePath) {
    $source = @imagecreatefrompng($sourcePath);
    if ($source === false) {
        fwrite(STDERR, "Could not read {$sourcePath}\n");
        continue;
    }

    $width = imagesx($source);
    $height = imagesy($source);
    $scale = min(1, $maxWidth / $width);
    $targetWidth = max(1, (int) round($width * $scale));
    $targetHeight = max(1, (int) round($height * $scale));

    $target = imagecreatetruecolor($targetWidth, $targetHeight);
    imagealphablending($target, false);
    imagesavealpha($target, true);
    $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
    imagefilledrectangle($target, 0, 0, $targetWidth, $targetHeight, $transparent);
    imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

    $name = pathinfo($sourcePath, PATHINFO_FILENAME);
    $version = substr(hash_file('sha256', $sourcePath), 0, 12);
    $targetPath = "{$imageDirectory}/{$name}-{$version}.webp";

    if (! imagewebp($target, $targetPath, $quality)) {
        fwrite(STDERR, "Could not write {$targetPath}\n");
    } else {
        printf("%s: %dx%d -> %dx%d, %s bytes\n", basename($sourcePath), $width, $height, $targetWidth, $targetHeight, filesize($targetPath));
    }

    imagedestroy($source);
    imagedestroy($target);
}
