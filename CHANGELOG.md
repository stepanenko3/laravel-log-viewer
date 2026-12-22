# Changelog

All notable changes to `laravel-log-viewer` will be documented in this file

## 2.1.0

- Server logs are read, not only listed: nginx's error log (`2026/12/22 16:07:40 [error] …`), php-fpm's log
  (`[22-Dec-2026 16:07:40] WARNING: …`) and PHP's `error_log` (`[22-Dec-2026 16:07:40 UTC] PHP Warning: …`).
  Their levels map to the usual ones (nginx `warn`/`crit`/`emerg`, PHP `Fatal error` -> critical, `Deprecated` -> notice),
  the source (`nginx`, `php-fpm`, `php`) is shown as the environment, and the time zone in PHP's lines is used.
  Laravel lines are read as before. (stepanenko3/nova-logs-tool#38)

## 2.0.0 (unreleased)

- Requires PHP 8.2+ and Laravel 12 or 13 (#9, #10). `stepanenko3/laravel-helpers` is no longer needed.
- `Helpers\LogFile` has a `sizeFormatted` property, so setting it is no longer a dynamic-property deprecation (#4, #11).
- Absolute paths in `include_files` / `exclude_files` (e.g. `/var/log/nginx/*.log`).
- `LogFile::get()` no longer reuses the previous call's search query, order or selected entry, and picks up lines
  appended since the last scan (both broke in long-running processes and on repeated calls).
- Microseconds in log timestamps are kept (they were reset to 0).
- `LogFile::get()` also returns `queryError` for an invalid regular expression.
- Added a PHPUnit suite and CI for PHP 8.2–8.5 and Laravel 12/13.
