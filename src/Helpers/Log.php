<?php

namespace Stepanenko3\LaravelLogViewer\Helpers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Log
{
    public const LOG_CONTENT_PATTERN = '/^\[(\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(\.\d{6}[\+-]\d\d:\d\d)?)\](?:.*?(\w+)\.|.*?)';

    public const LOG_CONTENT_PATTERN_2 = ': (.*?)( in .*?:[0-9]+)?$/is';

    public int $index;

    public Carbon $time;

    public Level $level;

    public string $environment;

    public string $text;

    public string $fullText;

    public string $fileName;

    public int $filePosition;

    public function __construct(
        int $index,
        string $level,
        string $text,
        string $fileName,
        int $filePosition,
    ) {
        [$firstLine, $theRestOfIt] = explode("\n", $text, 2) + [1 => ''];
        $server = LineFormat::parseServerLine($firstLine);

        if ($server !== null) {
            // nginx, php-fpm or PHP's error_log: their time is in the server's zone unless the line names one.
            $time = Carbon::parse($server['time'], $server['timezone'] ?? config('app.timezone', 'UTC'));
            $micros = $server['micros'] !== null ? (int) str_pad(substr($server['micros'], 1, 6), 6, '0') : null;
            $environment = $server['environment'];
            $text = rtrim($server['text']) . "\n" . $theRestOfIt;
        } else {
            $matches = [];
            preg_match(self::LOG_CONTENT_PATTERN . $level . self::LOG_CONTENT_PATTERN_2, $firstLine, $matches);

            if (empty($matches)) {
                return;
            }

            $time = Carbon::parse($matches[1]);
            // we got microseconds!
            $micros = ! empty($matches[2]) ? (int) substr($matches[2], 1, 6) : null;
            $environment = $matches[3] ?? '';
            $text = $matches[4] . "\n" . $theRestOfIt;
        }

        $this->index = $index;
        $this->level = Level::from(strtolower($level));
        $this->fileName = $fileName;
        $this->filePosition = $filePosition;

        $this->environment = $environment;
        $this->time = $time->tz(config('app.timezone', 'UTC'));

        if ($micros !== null) {
            $this->time = $this->time->micros($micros);
        }

        $this->text = mb_convert_encoding(explode("\n", $text, 2)[0], 'UTF-8', 'UTF-8');

        if (session()->get('log-viewer:shorter-stack-traces', false)) {
            $excludes = config('log-viewer.shorter_stack_trace_excludes', []);
            $emptyLineCharacter = '    ...';
            $lines = explode("\n", $text);
            $filteredLines = [];
            foreach ($lines as $line) {
                $shouldExclude = false;
                foreach ($excludes as $excludePattern) {
                    if (str_contains($line, $excludePattern)) {
                        $shouldExclude = true;

                        break;
                    }
                }

                if ($shouldExclude && end($filteredLines) !== $emptyLineCharacter) {
                    $filteredLines[] = $emptyLineCharacter;
                } elseif (! $shouldExclude) {
                    $filteredLines[] = $line;
                }
            }
            $text = implode("\n", $filteredLines);
        }

        $this->fullText = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }

    public function fullTextMatches(?string $query = null): bool
    {
        if (empty($query)) {
            return true;
        }

        if (! Str::endsWith($query, '/i')) {
            $query = '/' . $query . '/i';
        }

        return (bool) preg_match($query, $this->fullText);
    }

    public function url(): string
    {
        return route(
            'blv.index',
            [
                'file' => $this->fileName,
                'query' => 'log-index:' . $this->index,
            ]
        );
    }
}
