<?php

namespace Stepanenko3\LaravelLogViewer\Helpers;

use Stepanenko3\LaravelLogViewer\Events\LogFileDeleted;

class LogFile
{
    public function __construct(
        public string $name,
        public string $path,
        public ?string $sizeFormatted = null
    ) {}

    public static function fromPath(string $filePath): self
    {
        return new self(
            self::relativePath(storage_path('logs'), $filePath),
            $filePath,
        );
    }

    public static function relativePath($from, $to, $separator = \DIRECTORY_SEPARATOR)
    {
        $from = str_replace(['/', '\\'], $separator, $from);
        $to = str_replace(['/', '\\'], $separator, $to);

        $arFrom = explode($separator, rtrim($from, $separator));
        $arTo = explode($separator, rtrim($to, $separator));

        while (count($arFrom) && count($arTo) && ($arFrom[0] == $arTo[0])) {
            array_shift($arFrom);
            array_shift($arTo);
        }

        return str_pad('', count($arFrom) * 3, '..' . $separator) . implode($separator, $arTo);
    }

    public function logs(): LogReader
    {
        return LogReader::instance($this);
    }

    public function size(): int
    {
        // PHP caches stat() results; without this a growing log is not rescanned in long-running processes.
        clearstatcache(true, $this->path);

        return (int) filesize($this->path);
    }

    public function lastModified(): int
    {
        clearstatcache(true, $this->path);

        return (int) filemtime($this->path);
    }

    public function sizeFormatted(): string
    {
        $size = $this->size();

        if ($size > ($gb = 1024 * 1024 * 1024)) {
            return number_format($size / $gb, 2) . ' GB';
        }
        if ($size > ($mb = 1024 * 1024)) {
            return number_format($size / $mb, 2) . ' MB';
        }
        if ($size > ($kb = 1024)) {
            return number_format($size / $kb, 2) . ' KB';
        }

        return $size . ' bytes';
    }

    public function download()
    {
        return response()->download($this->path);
    }

    public function clearIndexCache(): void
    {
        $this->logs()->clearIndexCache();
    }

    public function delete(): void
    {
        unlink($this->path);
        $this->clearIndexCache();
        LogFileDeleted::dispatch($this);
    }
}
