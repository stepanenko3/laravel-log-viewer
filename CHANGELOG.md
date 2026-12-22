# Changelog

All notable changes to `laravel-log-viewer` will be documented in this file

## 2.0.0 (unreleased)

- Requires PHP 8.2+ and Laravel 12 or 13 (#9, #10). `stepanenko3/laravel-helpers` is no longer needed.
- `Helpers\LogFile` has a `sizeFormatted` property, so setting it is no longer a dynamic-property deprecation (#4, #11).
- Absolute paths in `include_files` / `exclude_files` (e.g. `/var/log/nginx/*.log`).
- `LogFile::get()` no longer reuses the previous call's search query, order or selected entry, and picks up lines
  appended since the last scan (both broke in long-running processes and on repeated calls).
- Microseconds in log timestamps are kept (they were reset to 0).
- `LogFile::get()` also returns `queryError` for an invalid regular expression.
- Added a PHPUnit suite and CI for PHP 8.2–8.5 and Laravel 12/13.
