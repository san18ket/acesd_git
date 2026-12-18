<?php
declare(strict_types=1);

/**
 * Pure-PHP ISO/IEC 18004 Byte-Mode QR Code Generator (Versions 1..10, EC Level M).
 * Zero external API or third-party package dependencies; produces crisp SVG paths
 * preserving quiet zone (4 modules) and exact A4 print contrast.
 */
final class LocalQrEncoder
{
    private const GF_PP = 0x11D;

    /**
     * Error Correction Level M capacities and Reed-Solomon block definitions for Versions 1..10.
     * Each entry: [totalDataBytes, ecBytesPerBlock, numGroup1Blocks, dataBytesGroup1, numGroup2Blocks, dataBytesGroup2]
     */
    private const VERSION_SPEC_M = [
        1  => [16,  10, 1, 16, 0, 0],
        2  => [28,  16, 1, 28, 0, 0],
        3  => [44,  26, 1, 44, 0, 0],
        4  => [64,  18, 2, 32, 0, 0],
        5  => [86,  24, 2, 43, 0, 0],
        6  => [108, 16, 4, 27, 0, 0],
        7  => [124, 18, 4, 31, 0, 0],
        8  => [154, 22, 2, 38, 2, 39],
        9  => [182, 22, 3, 36, 2, 37],
        10 => [216, 26, 4, 43, 1, 44],
    ];

    /** Alignment pattern center coordinates per version */
    private const ALIGNMENT_POS = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /** Version information (18 bits BCH) for versions >= 7 */
    private const VERSION_INFO_BITS = [
        7  => 0x07C94,
        8  => 0x085BC,
        9  => 0x09A99,
        10 => 0x0A4D3,
    ];

    /** Format info strings for EC Level M (00) + mask 0..7, precomputed with 0x5412 XOR mask */
    private const FORMAT_INFO_M = [
        0 => 0x5412,
        1 => 0x5125,
        2 => 0x5E7C,
        3 => 0x5B4B,
        4 => 0x45F9,
        5 => 0x40CE,
        6 => 0x4F97,
        7 => 0x4AA0,
    ];

    /** @var int[] */
    private static array $gfExp = [];
    /** @var int[] */
    private static array $gfLog = [];

    private static function initGf(): void
    {
        if (!empty(self::$gfExp)) {
            return;
        }
        self::$gfExp = array_fill(0, 512, 0);
        self::$gfLog = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$gfExp[$i] = $x;
            self::$gfLog[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= self::GF_PP;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            self::$gfExp[$i] = self::$gfExp[$i - 255];
        }
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$gfExp[self::$gfLog[$a] + self::$gfLog[$b]];
    }

    /**
     * @return int[]
     */
    private static function rsGeneratorPoly(int $degree): array
    {
        self::initGf();
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $root = self::$gfExp[$i];
            for ($j = 0; $j < count($poly); $j++) {
                $next[$j]     ^= $poly[$j];
                $next[$j + 1] ^= self::gfMul($poly[$j], $root);
            }
            $poly = $next;
        }
        return $poly;
    }

    /**
     * @param int[] $data
     * @return int[]
     */
    private static function rsRemainder(array $data, int $ecLen): array
    {
        $gen = self::rsGeneratorPoly($ecLen);
        $res = array_merge($data, array_fill(0, $ecLen, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $coef = $res[$i];
            if ($coef !== 0) {
                for ($j = 1; $j <= $ecLen; $j++) {
                    $res[$i + $j] ^= self::gfMul($gen[$j], $coef);
                }
            }
        }
        return array_slice($res, $dataLen);
    }

    /**
     * Encode text into a 2D boolean matrix (true = dark module) without quiet zone.
     *
     * @return array<int, array<int, bool>>
     */
    public static function encodeMatrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len   = count($bytes);

        $version = 0;
        foreach (self::VERSION_SPEC_M as $v => $spec) {
            $ccBits = $v >= 10 ? 16 : 8;
            $neededBits = 4 + $ccBits + ($len * 8);
            if ($neededBits <= ($spec[0] * 8)) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            throw new InvalidArgumentException('QR payload exceeds supported version 10 capacity (' . $len . ' bytes).');
        }

        [$totalDataBytes, $ecPerBlock, $g1Count, $g1DataLen, $g2Count, $g2DataLen] = self::VERSION_SPEC_M[$version];
        $ccBits = $version >= 10 ? 16 : 8;

        // Build bitstream: Mode 0100 (Byte), Char count, Payload bytes, Terminator, Padding
        $bits = [];
        $pushBits = static function (int $val, int $width) use (&$bits): void {
            for ($i = $width - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };

        $pushBits(0b0100, 4);
        $pushBits($len, $ccBits);
        foreach ($bytes as $b) {
            $pushBits($b, 8);
        }

        $totalBits = $totalDataBytes * 8;
        $termLen = min(4, $totalBits - count($bits));
        if ($termLen > 0) {
            $pushBits(0, $termLen);
        }
        while ((count($bits) % 8) !== 0) {
            $bits[] = 0;
        }
        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($bits) < $totalBits) {
            $pushBits($padBytes[$padIdx % 2], 8);
            $padIdx++;
        }

        $dataCodewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $byte;
        }

        // Split into RS blocks & interleave
        $blocksData = [];
        $blocksEc   = [];
        $offset     = 0;
        for ($b = 0; $b < $g1Count; $b++) {
            $slice = array_slice($dataCodewords, $offset, $g1DataLen);
            $offset += $g1DataLen;
            $blocksData[] = $slice;
            $blocksEc[]   = self::rsRemainder($slice, $ecPerBlock);
        }
        for ($b = 0; $b < $g2Count; $b++) {
            $slice = array_slice($dataCodewords, $offset, $g2DataLen);
            $offset += $g2DataLen;
            $blocksData[] = $slice;
            $blocksEc[]   = self::rsRemainder($slice, $ecPerBlock);
        }

        $finalStream = [];
        $maxDataLen = max($g1DataLen, $g2DataLen);
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($blocksData as $blk) {
                if (isset($blk[$i])) {
                    $finalStream[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($blocksEc as $ecBlk) {
                $finalStream[] = $ecBlk[$i];
            }
        }

        $size = 17 + ($version * 4);
        $grid = array_fill(0, $size, array_fill(0, $size, false));
        $func = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        self::placeFinder($grid, $func, $size, 0, 0);
        self::placeFinder($grid, $func, $size, $size - 7, 0);
        self::placeFinder($grid, $func, $size, 0, $size - 7);

        // Alignment patterns
        $aligns = self::ALIGNMENT_POS[$version];
        foreach ($aligns as $ay) {
            foreach ($aligns as $ax) {
                if ($func[$ay][$ax]) {
                    continue;
                }
                self::placeAlignment($grid, $func, $ax, $ay);
            }
        }

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            if (!$func[6][$i]) {
                $grid[6][$i] = ($i % 2) === 0;
                $func[6][$i] = true;
            }
            if (!$func[$i][6]) {
                $grid[$i][6] = ($i % 2) === 0;
                $func[$i][6] = true;
            }
        }

        // Dark module
        $grid[$size - 8][8] = true;
        $func[$size - 8][8] = true;

        // Reserve format info areas
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $func[8][$i] = true;
                $func[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $func[8][$i] = true;
            $func[$i][8] = true;
        }

        // Reserve version info areas if version >= 7
        if ($version >= 7) {
            $vBits = self::VERSION_INFO_BITS[$version];
            for ($i = 0; $i < 18; $i++) {
                $bit = (($vBits >> $i) & 1) === 1;
                $r   = intdiv($i, 3);
                $c   = $size - 11 + ($i % 3);
                $grid[$r][$c] = $bit;
                $func[$r][$c] = true;
                $grid[$c][$r] = $bit;
                $func[$c][$r] = true;
            }
        }

        // Place data bits in zig-zag order
        $streamBits = [];
        foreach ($finalStream as $cw) {
            for ($b = 7; $b >= 0; $b--) {
                $streamBits[] = (($cw >> $b) & 1) === 1;
            }
        }
        $bitIdx = 0;
        $bitTotal = count($streamBits);
        $col = $size - 1;
        $up = true;
        while ($col > 0) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $up ? ($size - 1 - $step) : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if (!$func[$row][$c]) {
                        $grid[$row][$c] = $bitIdx < $bitTotal ? $streamBits[$bitIdx++] : false;
                    }
                }
            }
            $col -= 2;
            $up = !$up;
        }

        // Select best mask (0..7)
        $bestMask = 0;
        $bestScore = PHP_INT_MAX;
        $bestGrid = $grid;
        for ($mask = 0; $mask < 8; $mask++) {
            $cand = self::applyMask($grid, $func, $size, $mask);
            self::writeFormatBits($cand, $size, self::FORMAT_INFO_M[$mask]);
            $score = self::scorePenalty($cand, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMask = $mask;
                $bestGrid = $cand;
            }
        }

        return $bestGrid;
    }

    /**
     * Generate inline <svg> markup matching original certificate.html style (white background + single crisp dark <path>).
     */
    public static function renderSvg(
        string $payload,
        string $x = '24',
        string $y = '222',
        string $width = '31',
        string $height = '31',
        int $quietZone = 4,
        string $darkColor = '#111111',
        string $bgColor = '#ffffff'
    ): string {
        $matrix = self::encodeMatrix($payload);
        $n = count($matrix);
        $viewSize = $n + ($quietZone * 2);

        $d = '';
        for ($r = 0; $r < $n; $r++) {
            $c = 0;
            while ($c < $n) {
                if (!$matrix[$r][$c]) {
                    $c++;
                    continue;
                }
                $runStart = $c;
                while ($c < $n && $matrix[$r][$c]) {
                    $c++;
                }
                $runLen = $c - $runStart;
                $px = $runStart + $quietZone;
                $py = $r + $quietZone;
                $d .= "M{$px} {$py}h{$runLen}v1h-{$runLen}z";
            }
        }

        $safeX   = htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
        $safeY   = htmlspecialchars($y, ENT_QUOTES, 'UTF-8');
        $safeW   = htmlspecialchars($width, ENT_QUOTES, 'UTF-8');
        $safeH   = htmlspecialchars($height, ENT_QUOTES, 'UTF-8');
        $safeBg  = htmlspecialchars($bgColor, ENT_QUOTES, 'UTF-8');
        $safeFg  = htmlspecialchars($darkColor, ENT_QUOTES, 'UTF-8');

        return '<svg x="' . $safeX . '" y="' . $safeY . '" width="' . $safeW . '" height="' . $safeH . '" viewBox="0 0 ' . $viewSize . ' ' . $viewSize . '">'
            . '<rect width="' . $viewSize . '" height="' . $viewSize . '" fill="' . $safeBg . '"/>'
            . '<path d="' . $d . '" fill="' . $safeFg . '" shape-rendering="crispEdges"/>'
            . '</svg>';
    }

    private static function placeFinder(array &$grid, array &$func, int $size, int $cx, int $cy): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                    continue;
                }
                $isDark = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6) && (
                    $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6
                    || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                );
                $grid[$y][$x] = $isDark;
                $func[$y][$x] = true;
            }
        }
    }

    private static function placeAlignment(array &$grid, array &$func, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                $grid[$y][$x] = (max(abs($dx), abs($dy)) !== 1);
                $func[$y][$x] = true;
            }
        }
    }

    private static function applyMask(array $grid, array $func, int $size, int $mask): array
    {
        $out = $grid;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($func[$r][$c]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($r + $c) % 2) === 0,
                    1 => ($r % 2) === 0,
                    2 => ($c % 3) === 0,
                    3 => (($r + $c) % 3) === 0,
                    4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                    5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
                    6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                };
                if ($invert) {
                    $out[$r][$c] = !$out[$r][$c];
                }
            }
        }
        return $out;
    }

    private static function writeFormatBits(array &$grid, int $size, int $formatBits): void
    {
        // Copy 1 (top-left vertical col 8 top->bottom = bits 0..7, then top-left horizontal row 8 right->left = bits 7..14)
        for ($i = 0; $i < 15; $i++) {
            $bit = (($formatBits >> $i) & 1) === 1;
            if ($i < 6) {
                $grid[$i][8] = $bit;
            } elseif ($i < 8) {
                $grid[$i + 1][8] = $bit;
            } elseif ($i === 8) {
                $grid[8][7] = $bit;
            } else {
                $grid[8][14 - $i] = $bit;
            }

            // Copy 2 (top-right horizontal row 8 right->left = bits 0..7, bottom-left vertical col 8 top->bottom = bits 8..14)
            if ($i < 8) {
                $grid[8][$size - 1 - $i] = $bit;
            } else {
                $grid[$size - 15 + $i][8] = $bit;
            }
        }
    }

    private static function scorePenalty(array $grid, int $size): int
    {
        $penalty = 0;
        // N1: 5+ consecutive same-color modules in row or column
        for ($r = 0; $r < $size; $r++) {
            $runH = 1;
            $runV = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($grid[$r][$c] === $grid[$r][$c - 1]) {
                    $runH++;
                } else {
                    if ($runH >= 5) {
                        $penalty += 3 + ($runH - 5);
                    }
                    $runH = 1;
                }
                if ($grid[$c][$r] === $grid[$c - 1][$r]) {
                    $runV++;
                } else {
                    if ($runV >= 5) {
                        $penalty += 3 + ($runV - 5);
                    }
                    $runV = 1;
                }
            }
            if ($runH >= 5) {
                $penalty += 3 + ($runH - 5);
            }
            if ($runV >= 5) {
                $penalty += 3 + ($runV - 5);
            }
        }

        // N2: 2x2 blocks of same color
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $grid[$r][$c];
                if ($v === $grid[$r][$c + 1] && $v === $grid[$r + 1][$c] && $v === $grid[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }

        // N3: 1:1:3:1:1 patterns (dark-light-dark-dark-dark-light-dark with 4 light either side)
        $pat1 = [true, false, true, true, true, false, true, false, false, false, false];
        $pat2 = [false, false, false, false, true, false, true, true, true, false, true];
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c <= $size - 11; $c++) {
                $m1h = $m2h = $m1v = $m2v = true;
                for ($k = 0; $k < 11; $k++) {
                    if ($grid[$r][$c + $k] !== $pat1[$k]) $m1h = false;
                    if ($grid[$r][$c + $k] !== $pat2[$k]) $m2h = false;
                    if ($grid[$c + $k][$r] !== $pat1[$k]) $m1v = false;
                    if ($grid[$c + $k][$r] !== $pat2[$k]) $m2v = false;
                }
                if ($m1h) $penalty += 40;
                if ($m2h) $penalty += 40;
                if ($m1v) $penalty += 40;
                if ($m2v) $penalty += 40;
            }
        }

        // N4: dark ratio deviation from 50%
        $dark = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($grid[$r][$c]) {
                    $dark++;
                }
            }
        }
        $total = $size * $size;
        $pct   = ($dark * 100) / $total;
        $prev5 = (int)(floor($pct / 5) * 5);
        $next5 = (int)(ceil($pct / 5) * 5);
        $penalty += (int)(min(abs($prev5 - 50), abs($next5 - 50)) / 5) * 10;

        return $penalty;
    }
}

/**
 * Convenience helper to generate a local verification QR SVG for a certificate verification URL or ID.
 */
function renderLocalCertificateQrSvg(
    string $payload,
    string $x = '24',
    string $y = '222',
    string $width = '31',
    string $height = '31',
    string $darkColor = '#111111',
    string $bgColor = '#ffffff'
): string {
    return LocalQrEncoder::renderSvg($payload, $x, $y, $width, $height, 4, $darkColor, $bgColor);
}
