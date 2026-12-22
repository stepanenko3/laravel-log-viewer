# Laravel Log Viewer

[![Latest Version on Packagist](https://img.shields.io/packagist/v/stepanenko3/laravel-log-viewer.svg?style=flat-square)](https://packagist.org/packages/stepanenko3/laravel-log-viewer)
[![Total Downloads](https://img.shields.io/packagist/dt/stepanenko3/laravel-log-viewer.svg?style=flat-square)](https://packagist.org/packages/stepanenko3/laravel-log-viewer)
[![License](https://poser.pugx.org/stepanenko3/laravel-log-viewer/license)](https://packagist.org/packages/stepanenko3/laravel-log-viewer)

## Description

[Log Viewer](https://github.com/opcodesio/log-viewer) version without UI and with some modifications

## Features

- Without UI (Without frontend)
- Support subfolders
- Files sorting by name, size, modification time
- Using [custom pagination](https://github.com/stepanenko3/laravel-pagination)

## Requirements

- `php: ^8.2`
- `laravel/framework: ^12.0|^13.0`

## Installation

```bash
composer require stepanenko3/laravel-log-viewer
```

## Usage

``` php
use Stepanenko3\LaravelLogViewer\Facades\LogViewer;
use Stepanenko3\LaravelLogViewer\LogFile;

// Getting all log files
LogViewer::getFiles();

// Get specific log file by name
LogViewer::getFile('laravel.log');

// Clear cache of all files
LogViewer::clearCacheAll();

// Download specific log file by name
LogFile::download('laravel.log');

// Delete specific log file by name
LogFile::deleteFile('laravel.log');

// Clear cache for specific log file by name
LogFile::clearCache('laravel.log');

// Query logs
LogFile::get(
    selectedFileName: 'laravel.log', // File name
    query: 'exception[0-9]+', // Filter logs by regex query string
    selectedLevels: ['warning', 'alert'], // Filter logs by level
    page: 2, // Page
    perPage: 25, // Logs per page
    direction: LogFile::NEWEST_FIRST, // Logs order. NEWEST_FIRST::OLDEST_FIRST,
);
```

`LogFile::get()` returns `file`, `levels`, `logs` (a paginator), `memoryUsage`, `requestTime` and `queryError`
(the message when `query` is not a valid regular expression).

## Configuration

Publish the config with `php artisan vendor:publish --tag=log-viewer-config`. Patterns in `include_files` and
`exclude_files` are relative to `storage/logs` and also match files in its sub-directories. Absolute patterns are
used as they are:

```php
'include_files' => [
    '*.log',
    '/var/log/php-fpm/*.log',
],
```

These formats are parsed into entries:

| Log | First line of an entry | Shown as environment |
| --- | --- | --- |
| Laravel | `[2026-12-22 16:07:40] local.ERROR: message` | `local` |
| nginx error log | `2026/12/22 16:07:40 [error] 12#12: *5 message` | `nginx` |
| php-fpm log | `[22-Dec-2026 16:07:40] WARNING: [pool www] message` | `php-fpm` |
| PHP `error_log` | `[22-Dec-2026 16:07:40 UTC] PHP Warning:  message` | `php` |

Lines that follow (stack traces) belong to the entry above them. Other formats (e.g. nginx's access log) are listed but
show no entries. The web server user needs read access to files outside `storage/logs`.

## Testing

```bash
composer test
```

## Credits

- [Artem Stepanenko](https://github.com/stepanenko3)
- [Arunas Skirius](https://github.com/arukompas)

## Contributing

Thank you for considering contributing to this package! Please create a pull request with your contributions with detailed explanation of the changes you are proposing.

## License

This package is open-sourced software licensed under the [MIT license](LICENSE.md).
