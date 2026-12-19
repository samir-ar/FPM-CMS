<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

// A small "are you a person" picture check for the public Apply For Membership form (2026-12-19). No outside service and no
// PHP image extension: the picture is a PNG written by hand (digits from a 5x7 bitmap font, each one shifted and tinted at
// random, over noise dots and lines). The answer lives only in the server cache, for 10 minutes, and is used ONCE (a wrong
// answer also burns it), so a script cannot try many guesses on one picture.
class SimpleCaptcha
{
    private const TTL = 600;
    private const LENGTH = 5;
    private const SCALE = 4;

    private const FONT = [
        '0' => ['01110', '10001', '10011', '10101', '11001', '10001', '01110'],
        '1' => ['00100', '01100', '00100', '00100', '00100', '00100', '01110'],
        '2' => ['01110', '10001', '00001', '00010', '00100', '01000', '11111'],
        '3' => ['11110', '00001', '00001', '01110', '00001', '00001', '11110'],
        '4' => ['00010', '00110', '01010', '10010', '11111', '00010', '00010'],
        '5' => ['11111', '10000', '11110', '00001', '00001', '10001', '01110'],
        '6' => ['00110', '01000', '10000', '11110', '10001', '10001', '01110'],
        '7' => ['11111', '00001', '00010', '00100', '01000', '01000', '01000'],
        '8' => ['01110', '10001', '10001', '01110', '10001', '10001', '01110'],
        '9' => ['01110', '10001', '10001', '01111', '00001', '00010', '01100'],
    ];

    // new picture: ['token' => ..., 'image' => base64 PNG]
    public static function make(): array
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= (string) random_int(1, 9);
        }
        $token = bin2hex(random_bytes(16));
        Cache::put('membership-captcha:' . $token, $code, self::TTL);

        return ['token' => $token, 'image' => base64_encode(self::png($code))];
    }

    // true only for the right answer, once
    public static function check($token, $answer): bool
    {
        $token = (string) $token;
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return false;
        }
        $code = Cache::pull('membership-captcha:' . $token);
        $answer = strtr(trim((string) $answer), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);

        return $code !== null && $answer !== '' && hash_equals((string) $code, $answer);
    }

    public static function png(string $code): string
    {
        $w = 190;
        $h = 64;
        $px = array_fill(0, $w * $h, [244, 246, 250]);

        $set = function (int $x, int $y, array $c) use (&$px, $w, $h) {
            if ($x >= 0 && $y >= 0 && $x < $w && $y < $h) {
                $px[$y * $w + $x] = $c;
            }
        };

        // noise dots
        for ($i = 0; $i < 420; $i++) {
            $v = random_int(150, 215);
            $set(random_int(0, $w - 1), random_int(0, $h - 1), [$v, $v, random_int(150, 230)]);
        }

        // digits: each one a little higher/lower and tinted differently
        $cell = 5 * self::SCALE;
        $x0 = 14;
        foreach (str_split($code) as $i => $ch) {
            $y0 = random_int(10, 22);
            $color = [random_int(20, 120), random_int(20, 110), random_int(60, 170)];
            foreach (self::FONT[$ch] as $row => $bits) {
                foreach (str_split($bits) as $col => $bit) {
                    if ($bit !== '1') {
                        continue;
                    }
                    for ($dy = 0; $dy < self::SCALE; $dy++) {
                        for ($dx = 0; $dx < self::SCALE; $dx++) {
                            $set($x0 + $i * ($cell + 8) + $col * self::SCALE + $dx, $y0 + $row * self::SCALE + $dy, $color);
                        }
                    }
                }
            }
        }

        // lines across the digits
        for ($n = 0; $n < 4; $n++) {
            $xa = random_int(0, $w - 1);
            $ya = random_int(0, $h - 1);
            $xb = random_int(0, $w - 1);
            $yb = random_int(0, $h - 1);
            $c = [random_int(60, 160), random_int(60, 160), random_int(100, 200)];
            $steps = max(abs($xb - $xa), abs($yb - $ya), 1);
            for ($s = 0; $s <= $steps; $s++) {
                $x = (int) round($xa + ($xb - $xa) * $s / $steps);
                $y = (int) round($ya + ($yb - $ya) * $s / $steps);
                $set($x, $y, $c);
                $set($x, $y + 1, $c);
            }
        }

        $raw = '';
        for ($y = 0; $y < $h; $y++) {
            $raw .= "\0";
            for ($x = 0; $x < $w; $x++) {
                [$r, $g, $b] = $px[$y * $w + $x];
                $raw .= chr($r) . chr($g) . chr($b);
            }
        }

        $chunk = fn (string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0))
            . $chunk('IDAT', gzcompress($raw, 6))
            . $chunk('IEND', '');
    }
}
