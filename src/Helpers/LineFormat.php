<?php

namespace Stepanenko3\LaravelLogViewer\Helpers;

/**
 * Where a log entry starts, its level, time and text: Laravel's own lines, plus the logs a server keeps
 * next to them (nginx error log, php-fpm log, PHP's error_log), so absolute include_files paths show entries.
 */
final class LineFormat
{
    /** [2026-12-22 16:07:40] local.ERROR: message (also with .123456+00:00); unanchored, as before */
    public const LARAVEL = LogReader::LOG_MATCH_PATTERN;

    /** 2026/12/22 16:07:40 [error] 123#123: *5 message */
    public const NGINX = '/^(\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}:\d{2}) \[(debug|info|notice|warn|error|crit|alert|emerg)\] (?:\d+#\d+: )?(.*)$/s';

    /** [22-Dec-2026 16:07:40] WARNING: [pool www] message (php-fpm's own log) */
    public const PHP_FPM = '/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2})(\.\d{1,6})?\] (DEBUG|NOTICE|WARNING|ERROR|ALERT): (.*)$/s';

    /** [22-Dec-2026 16:07:40 UTC] PHP Warning:  message in /file.php on line 3 (PHP's error_log) */
    public const PHP_ERROR = '/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2})(?: ([A-Za-z0-9_\/+\-]+))?\] PHP ([A-Za-z ]+?):\s+(.*)$/s';

    private const NGINX_LEVELS = ['warn' => 'warning', 'crit' => 'critical', 'emerg' => 'emergency'];

    private const PHP_LEVELS = [
        'fatal error' => 'critical',
        'parse error' => 'critical',
        'recoverable fatal error' => 'error',
        'warning' => 'warning',
        'notice' => 'notice',
        'deprecated' => 'notice',
        'strict standards' => 'notice',
    ];

    public static function startsEntry(string $line): bool
    {
        foreach ([self::LARAVEL, self::NGINX, self::PHP_FPM, self::PHP_ERROR] as $pattern) {
            if (preg_match($pattern, $line) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The level of the line that starts an entry, or '' when it has none.
     *
     * @param array<int, string> $levels
     */
    public static function level(string $line, array $levels): string
    {
        if (preg_match(self::NGINX, $line, $m) === 1) {
            return self::NGINX_LEVELS[$m[2]] ?? $m[2];
        }

        if (preg_match(self::PHP_FPM, $line, $m) === 1) {
            return strtolower($m[3]);
        }

        if (preg_match(self::PHP_ERROR, $line, $m) === 1) {
            return self::PHP_LEVELS[strtolower($m[3])] ?? 'error';
        }

        $lowercaseLine = strtolower($line);

        foreach ($levels as $level) {
            if (strpos($lowercaseLine, '.' . $level) || strpos($lowercaseLine, $level . ':')) {
                return $level;
            }
        }

        return '';
    }

    /**
     * Time, micro-seconds, time zone, "environment" (the source for server logs) and text of a server log's
     * first line; null for Laravel lines and anything else.
     *
     * @return null|array{time: string, micros: null|string, timezone: null|string, environment: string, text: string}
     */
    public static function parseServerLine(string $line): ?array
    {
        if (preg_match(self::NGINX, $line, $m) === 1) {
            return ['time' => $m[1], 'micros' => null, 'timezone' => null, 'environment' => 'nginx', 'text' => $m[3]];
        }

        if (preg_match(self::PHP_FPM, $line, $m) === 1) {
            return ['time' => $m[1], 'micros' => $m[2] ?: null, 'timezone' => null, 'environment' => 'php-fpm', 'text' => $m[4]];
        }

        if (preg_match(self::PHP_ERROR, $line, $m) === 1) {
            return ['time' => $m[1], 'micros' => null, 'timezone' => $m[2] ?: null, 'environment' => 'php', 'text' => 'PHP ' . $m[3] . ': ' . $m[4]];
        }

        return null;
    }
}
