<?php
declare(strict_types=1);

require __DIR__.'/../app/readiness-radar.php';

function radarCheck(bool $valid, string $message): void {
    if (!$valid) throw new RuntimeException($message);
}

function radarPixels(array $topics): string {
    $png = readinessRadarPng($topics);
    radarCheck(substr($png, 0, 8) === "\x89PNG\r\n\x1a\n", 'The chart is a PNG');
    radarCheck(strlen($png) < 100_000, 'The chart fits in a small mail attachment');
    $size = getimagesizefromstring($png);
    radarCheck($size !== false && $size[0] === 640 && $size[1] === 640 && $size[2] === IMAGETYPE_PNG && $size['bits'] === 8,
        'The chart is a 640-pixel square PNG');

    $data = '';
    for ($position = 8; $position < strlen($png); $position += 12 + $length) {
        $length = unpack('N', substr($png, $position, 4))[1];
        $type = substr($png, $position + 4, 4);
        $chunk = substr($png, $position + 8, $length);
        radarCheck(pack('N', crc32($type.$chunk)) === substr($png, $position + 8 + $length, 4), 'The PNG chunk passes CRC');
        if ($type === 'IDAT') $data .= $chunk;
    }
    $pixels = gzuncompress($data);
    radarCheck(is_string($pixels) && strlen($pixels) === 640 * (1 + 640 * 3), 'The PNG contains complete RGB scanlines');
    return $pixels;
}

function radarPixel(string $pixels, int $x, int $y): string {
    return substr($pixels, $y * (1 + 640 * 3) + 1 + $x * 3, 3);
}

function radarTopic(int $yes, int $partial, int $unknown): array {
    return ['yes' => $yes, 'partial' => $partial, 'unknown' => $unknown, 'no' => 3 - $yes - $partial - $unknown];
}

$mixed = [
    radarTopic(3, 0, 0), radarTopic(0, 2, 1), radarTopic(2, 1, 0), radarTopic(1, 1, 1), radarTopic(0, 3, 0),
    radarTopic(0, 0, 3), radarTopic(1, 0, 0), radarTopic(2, 0, 1), radarTopic(0, 1, 0), radarTopic(1, 2, 0),
];
$accent = "\xb2\x02\x6c";
$pixels = radarPixels($mixed);
$progress = [1, 1 / 3, 5 / 6, 1 / 2, 1 / 2, 0, 1 / 3, 2 / 3, 1 / 6, 2 / 3];
foreach ($progress as $index => $value) {
    if (!$value) continue;
    $angle = M_PI * $index / 5;
    $x = (int)floor(320 + sin($angle) * 232 * $value);
    $y = (int)floor(320 - cos($angle) * 232 * $value);
    radarCheck(radarPixel($pixels, $x, $y) === $accent, 'Verified progress has a marker on axis '.($index + 1));
}
radarCheck(radarPixel($pixels, 320, 95) === "\xff\xff\xff", 'The verified marker has a white edge');
radarCheck(radarPixel($pixels, 327, 320) !== "\xff\xff\xff", 'An unknown topic has no zero-progress marker');

$unknown = radarPixels(array_fill(0, 10, radarTopic(0, 0, 3)));
$notYet = radarPixels(array_fill(0, 10, radarTopic(0, 0, 0)));
radarCheck(!str_contains($unknown, $accent), 'All unknown answers leave the verified outline and markers empty');
radarCheck(radarPixel($notYet, 320, 320) === $accent, 'All known negative answers mark verified zero progress');
radarCheck(radarPixel($unknown, 323, 89) !== radarPixel($notYet, 323, 89)
    && radarPixel($unknown, 331, 91) === radarPixel($notYet, 331, 91),
    'Unknown answers extend the possible outline to the outer ring with a dashed line');

echo "Readiness radar PNG, verified positions, and unknown bounds checks passed.\n";
