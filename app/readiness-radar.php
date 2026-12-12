<?php
declare(strict_types=1);

/** @param list<array{yes:int, partial:int, unknown:int, no:int}> $topics */
function readinessRadarPng(array $topics): string {
    return (new ReadinessRadar())->render($topics);
}

final class ReadinessRadar {
    private const SIZE = 640;
    private const CENTER = self::SIZE / 2;
    private const RADIUS = 232;
    private const ACCENT = [178, 2, 108];
    private const WEB = [198, 129, 169];
    private const WHITE = [255, 255, 255];

    // Draw the small axis numbers as strokes so the server needs no installed fonts.
    private const DIGITS = [
        0 => [[[3, 0], [8, 0], [11, 3], [11, 15], [8, 18], [3, 18], [0, 15], [0, 3], [3, 0]]],
        1 => [[[1, 4], [6, 0], [6, 18]], [[1, 18], [11, 18]]],
        2 => [[[0, 4], [3, 0], [8, 0], [11, 3], [11, 6], [0, 18], [11, 18]]],
        3 => [[[0, 2], [3, 0], [8, 0], [11, 3], [11, 6], [8, 9], [4, 9]], [[8, 9], [11, 12], [11, 15], [8, 18], [3, 18], [0, 16]]],
        4 => [[[9, 18], [9, 0], [0, 12], [12, 12]]],
        5 => [[[11, 0], [1, 0], [0, 8], [7, 8], [11, 11], [11, 15], [8, 18], [3, 18], [0, 16]]],
        6 => [[[10, 1], [6, 0], [2, 2], [0, 6], [0, 15], [3, 18], [8, 18], [11, 15], [11, 11], [8, 8], [3, 8], [0, 11]]],
        7 => [[[0, 0], [11, 0], [3, 18]]],
        8 => [[[3, 9], [0, 6], [0, 3], [3, 0], [8, 0], [11, 3], [11, 6], [8, 9], [3, 9], [0, 12], [0, 15], [3, 18], [8, 18], [11, 15], [11, 12], [8, 9]]],
        9 => [[[1, 17], [5, 18], [9, 16], [11, 12], [11, 3], [8, 0], [3, 0], [0, 3], [0, 7], [3, 10], [8, 10], [11, 7]]],
    ];

    /** @var list<string> Rows of packed RGB pixels. */
    private array $rows;

    public function render(array $topics): string {
        if (count($topics) !== 10) throw new InvalidArgumentException('A readiness profile needs 10 topics.');

        $this->rows = array_fill(0, self::SIZE, str_repeat("\xff\xfd\xfb", self::SIZE));
        $center = [self::CENTER, self::CENTER];
        $this->disc($center, 274, [245, 229, 238]);
        $this->disc($center, 272.5, self::WHITE);
        $this->disc($center, 270, [255, 252, 253], [245, 224, 236]);

        $axes = $verified = $possible = $markers = [];
        $hasUnknown = $markedCenter = false;
        $singleStatement = true;
        foreach (array_values($topics) as $index => $topic) {
            $angle = 2 * M_PI * $index / 10 - M_PI / 2;
            $direction = [cos($angle), sin($angle)];
            $total = $topic['yes'] + $topic['partial'] + $topic['no'] + $topic['unknown'];
            if ($total < 1) throw new InvalidArgumentException('A readiness topic needs at least one statement.');
            $singleStatement = $singleStatement && $total === 1;
            $progress = ($topic['yes'] + 0.5 * $topic['partial']) / $total;
            $point = $this->radial($direction, self::RADIUS * $progress);
            $unknown = $topic['unknown'];
            $hasUnknown = $hasUnknown || $unknown > 0;
            $axes[] = $direction;
            $verified[] = $point;
            $possible[] = $this->radial($direction, self::RADIUS * ($progress + $unknown / $total));
            if ($unknown < $total && ($progress > 0 || !$markedCenter)) {
                $markers[] = $point;
                $markedCenter = $markedCenter || $progress === 0.0;
            }
        }

        // The inner rings mark partial progress for one statement or one/two established statements for three.
        foreach ($singleStatement ? [0.5, 1] : [1 / 3, 2 / 3, 1] as $radius) {
            $ring = array_map(fn(array $axis) => $this->radial($axis, self::RADIUS * $radius), $axes);
            $this->outline($ring, $radius === 1 ? 2 : 1.5, self::WEB, $radius === 1 ? 0.52 : 0.37);
        }
        foreach ($axes as $axis) {
            $this->line($center, $this->radial($axis, self::RADIUS), 1.5, self::WEB, 0.38);
        }

        $this->fillProfile($verified);
        if ($hasUnknown) $this->outline($possible, 2.8, self::ACCENT, 0.52, true);
        $this->outline($verified, 4.2, self::ACCENT);
        foreach ($markers as $point) {
            $this->disc($point, 8.5, self::WHITE);
            $this->disc($point, 5.6, self::ACCENT);
        }
        foreach ($axes as $index => $axis) {
            $this->number($index + 1, $this->radial($axis, 298));
        }

        $pixels = "\0".implode("\0", $this->rows);
        $compressed = gzcompress($pixels, 6);
        if ($compressed === false) throw new RuntimeException('Could not encode the readiness profile.');
        return "\x89PNG\r\n\x1a\n"
            .$this->chunk('IHDR', pack('NNCCCCC', self::SIZE, self::SIZE, 8, 2, 0, 0, 0))
            .$this->chunk('IDAT', $compressed)
            .$this->chunk('IEND', '');
    }

    private function radial(array $direction, float $radius): array {
        return [self::CENTER + $direction[0] * $radius, self::CENTER + $direction[1] * $radius];
    }

    private function chunk(string $type, string $data): string {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }

    private function number(int $number, array $point): void {
        [$x, $y] = [$point[0] - 14, $point[1] - 9];
        foreach ([intdiv($number, 10), $number % 10] as $digit) {
            foreach (self::DIGITS[$digit] as $stroke) {
                for ($i = 1; $i < count($stroke); $i++) {
                    [$x0, $y0] = $stroke[$i - 1];
                    [$x1, $y1] = $stroke[$i];
                    $this->line([$x + $x0, $y + $y0], [$x + $x1, $y + $y1], 2.3, [113, 41, 81]);
                }
            }
            $x += 17;
        }
    }

    private function outline(array $points, float $width, array $color, float $opacity = 1, bool $dashed = false): void {
        $distance = 0.0;
        foreach ($points as $i => $start) {
            $end = $points[($i + 1) % count($points)];
            if (!$dashed) {
                $this->line($start, $end, $width, $color, $opacity);
                continue;
            }
            $dx = $end[0] - $start[0];
            $dy = $end[1] - $start[1];
            $length = hypot($dx, $dy);
            // Carry the 8px dash and 8px gap across polygon corners.
            for ($offset = -fmod($distance, 16); $offset < $length; $offset += 16) {
                $from = max(0, $offset);
                $to = min($length, $offset + 8);
                if ($to <= $from) continue;
                $a = [$start[0] + $dx * $from / $length, $start[1] + $dy * $from / $length];
                $b = [$start[0] + $dx * $to / $length, $start[1] + $dy * $to / $length];
                $this->line($a, $b, $width, $color, $opacity);
            }
            $distance += $length;
        }
    }

    private function disc(array $point, float $radius, array $top, ?array $bottom = null): void {
        [$cx, $cy] = $point;
        for ($y = (int)floor($cy - $radius); $y < $cy + $radius; $y++) {
            $dy = $y + 0.5 - $cy;
            if (abs($dy) >= $radius) continue;
            $half = sqrt($radius * $radius - $dy * $dy);
            $color = $bottom === null ? $top : $this->mix($top, $bottom, ($dy + $radius) / (2 * $radius));
            $this->span($y, $cx - $half, $cx + $half, $color, 1);
        }
    }

    private function fillProfile(array $points): void {
        $ys = array_column($points, 1);
        for ($y = (int)floor(min($ys)); $y < max($ys); $y++) {
            $sample = $y + 0.5;
            $xs = [];
            foreach ($points as $i => [$x0, $y0]) {
                [$x1, $y1] = $points[($i + 1) % count($points)];
                if (($y0 <= $sample) !== ($y1 <= $sample)) {
                    $xs[] = $x0 + ($x1 - $x0) * ($sample - $y0) / ($y1 - $y0);
                }
            }
            sort($xs, SORT_NUMERIC);
            $color = $this->mix([248, 165, 207], self::ACCENT, ($sample - self::CENTER + self::RADIUS) / (2 * self::RADIUS));
            for ($i = 0; $i + 1 < count($xs); $i += 2) {
                $this->span($y, $xs[$i], $xs[$i + 1], $color, 0.39);
            }
        }
    }

    // Horizontal pixel coverage at span edges keeps the chart smooth when scaled down.
    private function span(int $y, float $left, float $right, array $color, float $opacity): void {
        $first = (int)floor($left);
        $last = (int)floor($right);
        if ($first === $last) {
            $this->pixel($first, $y, $color, ($right - $left) * $opacity);
            return;
        }
        $this->pixel($first, $y, $color, ($first + 1 - $left) * $opacity);
        if ($opacity === 1.0) {
            $length = $last - $first - 1;
            $rgb = chr($color[0]).chr($color[1]).chr($color[2]);
            $this->rows[$y] = substr_replace($this->rows[$y], str_repeat($rgb, $length), ($first + 1) * 3, $length * 3);
        } else {
            for ($x = $first + 1; $x < $last; $x++) $this->pixel($x, $y, $color, $opacity);
        }
        $this->pixel($last, $y, $color, ($right - $last) * $opacity);
    }

    private function line(array $start, array $end, float $width, array $color, float $opacity = 1): void {
        [$x0, $y0] = $start;
        [$x1, $y1] = $end;
        $dx = $x1 - $x0;
        $dy = $y1 - $y0;
        $length = $dx * $dx + $dy * $dy;
        if ($length === 0.0) return;
        $edge = $width / 2 + 0.5;
        $left = (int)floor(min($x0, $x1) - $edge);
        $right = (int)ceil(max($x0, $x1) + $edge);
        for ($y = (int)floor(min($y0, $y1) - $edge); $y < max($y0, $y1) + $edge; $y++) {
            for ($x = $left; $x < $right; $x++) {
                $u = $x + 0.5 - $x0;
                $v = $y + 0.5 - $y0;
                $position = max(0, min(1, ($u * $dx + $v * $dy) / $length));
                $nx = $u - $dx * $position;
                $ny = $v - $dy * $position;
                $distance = $nx * $nx + $ny * $ny;
                if ($distance < $edge * $edge) {
                    $this->pixel($x, $y, $color, min(1, $edge - sqrt($distance)) * $opacity);
                }
            }
        }
    }

    private function mix(array $a, array $b, float $ratio): array {
        return [
            (int)round($a[0] + ($b[0] - $a[0]) * $ratio),
            (int)round($a[1] + ($b[1] - $a[1]) * $ratio),
            (int)round($a[2] + ($b[2] - $a[2]) * $ratio),
        ];
    }

    private function pixel(int $x, int $y, array $color, float $opacity): void {
        for ($channel = 0; $channel < 3; $channel++) {
            $offset = $x * 3 + $channel;
            $previous = ord($this->rows[$y][$offset]);
            $this->rows[$y][$offset] = chr((int)round($previous + ($color[$channel] - $previous) * $opacity));
        }
    }
}
