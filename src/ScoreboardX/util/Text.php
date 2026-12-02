<?php

declare(strict_types=1);

namespace ScoreboardX\util;

use pocketmine\utils\TextFormat as TF;

/**
 * Small, dependency-free text helpers used across ScoreboardX.
 */
final class Text {

    private function __construct() {
        // Static helper class.
    }

    /**
     * Translates '&' colour codes to the Bedrock section sign format.
     */
    public static function colorize(string $text): string {
        return TF::colorize($text, "&");
    }

    /**
     * Removes line breaks so a single config line can never break a scoreboard.
     */
    public static function oneLine(string $text): string {
        return str_replace(["\r\n", "\r", "\n"], " ", $text);
    }

    /**
     * Truncates text without cutting a colour code in half.
     *
     * The limit is based on visible UTF-8 characters, not bytes. A reset code
     * is appended when something was actually removed.
     */
    public static function truncate(string $text, int $maxVisible): string {
        if ($maxVisible <= 0) {
            return $text;
        }

        $length = strlen($text);
        $output = "";
        $visible = 0;

        for ($i = 0; $i < $length; $i++) {
            // "§" is two bytes in UTF-8 (C2 A7); a colour code adds a third.
            if ($i + 2 < $length && $text[$i] === "\xC2" && $text[$i + 1] === "\xA7") {
                $output .= substr($text, $i, 3);
                $i += 2;
                continue;
            }

            if ($visible >= $maxVisible) {
                return $output . TF::RESET;
            }

            $byte = ord($text[$i]);
            $charLength = 1;
            if (($byte & 0xE0) === 0xC0) {
                $charLength = 2;
            } elseif (($byte & 0xF0) === 0xE0) {
                $charLength = 3;
            } elseif (($byte & 0xF8) === 0xF0) {
                $charLength = 4;
            }

            if ($i + $charLength > $length) {
                $charLength = 1;
            }

            $output .= substr($text, $i, $charLength);
            $i += $charLength - 1;
            $visible++;
        }

        return $output;
    }

    /**
     * Builds a simple progress bar such as [|||||||   ].
     */
    public static function bar(float $current, float $max, int $length, string $filled = "§a|", string $empty = "§7|"): string {
        $length = max(1, min(64, $length));
        $ratio = $max > 0.0 ? max(0.0, min(1.0, $current / $max)) : 0.0;
        $filledCount = (int) round($ratio * $length);

        return str_repeat($filled, $filledCount) . str_repeat($empty, $length - $filledCount);
    }

    public static function formatBytes(int|float $bytes): string {
        $units = ["B", "KB", "MB", "GB", "TB"];
        $value = max(0.0, (float) $bytes);
        $unit = 0;

        while ($value >= 1024.0 && $unit < count($units) - 1) {
            $value /= 1024.0;
            $unit++;
        }

        return ($unit === 0 ? (string) (int) $value : number_format($value, 1)) . $units[$unit];
    }

    public static function formatDuration(int $seconds): string {
        $seconds = max(0, $seconds);
        $days = intdiv($seconds, 86400);
        $seconds %= 86400;
        $hours = intdiv($seconds, 3600);
        $seconds %= 3600;
        $minutes = intdiv($seconds, 60);
        $seconds %= 60;

        $parts = [];
        if ($days > 0) {
            $parts[] = $days . "d";
        }
        if ($hours > 0) {
            $parts[] = $hours . "h";
        }
        if ($minutes > 0) {
            $parts[] = $minutes . "m";
        }
        $parts[] = $seconds . "s";

        return implode(" ", $parts);
    }

    public static function yesNo(bool $value): string {
        return $value ? "yes" : "no";
    }
}
