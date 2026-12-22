<?php

namespace Stepanenko3\LaravelLogViewer\Tests;

use Illuminate\Support\Facades\File;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Stepanenko3\LaravelLogViewer\Facades\LogViewer as LogViewerFacade;
use Stepanenko3\LaravelLogViewer\Helpers\LogReader;
use Stepanenko3\LaravelLogViewer\LogFile;
use Stepanenko3\LaravelLogViewer\LogViewer;
use Stepanenko3\LaravelLogViewer\LogViewerServiceProvider;

class LogViewerTest extends TestCase
{
    private string $logs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logs = storage_path('logs');
        File::cleanDirectory($this->logs);
        LogViewer::clearFileCache();
        LogReader::$_instances = [];

        File::put($this->logs . '/laravel.log', implode('', [
            "[2026-12-20 10:00:00] local.INFO: First message {\"user\":1}\n",
            "[2026-12-20 10:05:00] local.ERROR: Something broke {\"exception\":\"[object] (RuntimeException(code: 0): Something broke at /app/x.php:10)\n",
            "[stacktrace]\n#0 /app/vendor/laravel/framework/src/Foo.php(1): bar()\n#1 {main}\n\"}\n",
            "[2026-12-20 10:10:00.123456+00:00] production.WARNING: Disk almost full\n",
        ]));
        File::ensureDirectoryExists($this->logs . '/nested');
        File::put($this->logs . '/nested/worker.log', "[2026-12-21 09:00:00] local.DEBUG: Nested file\n");
        File::put($this->logs . '/secret.log', "[2026-12-21 09:00:00] local.INFO: Hidden\n");
        touch($this->logs . '/laravel.log', time() + 10);
    }

    protected function tearDown(): void
    {
        File::cleanDirectory($this->logs);

        parent::tearDown();
    }

    #[Test]
    public function it_lists_files_including_sub_directories_and_honours_excludes(): void
    {
        config(['log-viewer.exclude_files' => ['secret.log']]);

        $names = LogViewerFacade::getFiles()->pluck('name')->all();

        $this->assertSame('laravel.log', $names[0], 'newest first');
        $this->assertEqualsCanonicalizing(['laravel.log', 'nested' . \DIRECTORY_SEPARATOR . 'worker.log'], $names);
    }

    #[Test]
    public function absolute_patterns_are_not_prefixed_with_storage_logs(): void
    {
        $outside = sys_get_temp_dir() . '/log-viewer-test-' . getmypid();
        File::ensureDirectoryExists($outside);
        File::put($outside . '/nginx-error.log', "[2026-12-21 09:00:00] local.ERROR: From outside\n");

        config(['log-viewer.include_files' => ['*.log', $outside . '/*.log']]);

        $file = LogViewerFacade::getFiles()->firstWhere('path', $outside . '/nginx-error.log');
        $this->assertNotNull($file);

        $result = LogFile::get($file->name);
        $this->assertSame('From outside', $result['logs']->items()[0]->text);

        File::deleteDirectory($outside);
    }

    #[Test]
    public function it_parses_levels_text_time_and_environment(): void
    {
        $result = LogFile::get('laravel.log');

        $this->assertSame(3, $result['logs']->total());
        $levels = collect($result['levels'])->mapWithKeys(fn ($count) => [$count->level->value => $count->count])->filter()->all();
        $this->assertEqualsCanonicalizing(['warning' => 1, 'error' => 1, 'info' => 1], array_intersect_key($levels, ['warning' => 0, 'error' => 0, 'info' => 0]));

        [$warning, $error, $info] = $result['logs']->items();
        $this->assertSame('Disk almost full', $warning->text);
        $this->assertSame('production', $warning->environment);
        $this->assertSame(123456, $warning->time->micro);
        $this->assertSame('error', $error->level->value);
        $this->assertStringContainsString('[stacktrace]', $error->fullText);
        $this->assertSame('2026-12-20 10:00:00', $info->time->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function server_logs_nginx_php_fpm_and_php_error_log_are_read(): void
    {
        // #38 in nova-logs-tool: these files listed fine but showed no entries.
        config(['app.timezone' => 'UTC']);
        File::put($this->logs . '/nginx-error.log', implode('', [
            "2026/12/22 16:07:40 [error] 1234#1234: *5 open() \"/srv/public/x.png\" failed (2: No such file or directory), client: 127.0.0.1\n",
            "2026/12/22 16:08:00 [warn] 1234#1234: *7 an upstream response is buffered to a temporary file\n",
            "2026/12/22 16:09:00 [crit] 1234#1234: connect() to unix:/run/php.sock failed (13: Permission denied)\n",
        ]));
        File::put($this->logs . '/php-fpm.log', implode('', [
            "[22-Dec-2026 16:00:00] NOTICE: fpm is running, pid 1\n",
            "[22-Dec-2026 16:01:00] WARNING: [pool www] child 12 said into stderr: \"boom\"\n",
            "[22-Dec-2026 16:02:00.250000] ERROR: unable to bind listening socket\n",
        ]));
        File::put($this->logs . '/php_errors.log', implode('', [
            "[22-Dec-2026 16:10:00 UTC] PHP Warning:  Undefined variable \$x in /srv/a.php on line 3\n",
            "[22-Dec-2026 16:11:00 Europe/Kyiv] PHP Fatal error:  Uncaught Exception: no in /srv/b.php:4\n",
            "Stack trace:\n#0 {main}\n  thrown in /srv/b.php on line 4\n",
            "[22-Dec-2026 16:12:00 UTC] PHP Deprecated:  strlen(): Passing null in /srv/c.php on line 9\n",
        ]));

        $nginx = LogFile::get('nginx-error.log', direction: LogFile::OLDEST_FIRST)['logs']->items();
        $this->assertCount(3, $nginx);
        $this->assertSame(['error', 'warning', 'critical'], array_map(fn ($log) => $log->level->value, $nginx));
        $this->assertSame('nginx', $nginx[0]->environment);
        $this->assertStringStartsWith('*5 open() "/srv/public/x.png" failed', $nginx[0]->text);
        $this->assertSame('2026-12-22 16:07:40', $nginx[0]->time->format('Y-m-d H:i:s'));

        $fpm = LogFile::get('php-fpm.log', direction: LogFile::OLDEST_FIRST)['logs']->items();
        $this->assertSame(['notice', 'warning', 'error'], array_map(fn ($log) => $log->level->value, $fpm));
        $this->assertSame('[pool www] child 12 said into stderr: "boom"', $fpm[1]->text);
        $this->assertSame(250000, $fpm[2]->time->micro);
        $this->assertSame('php-fpm', $fpm[2]->environment);

        $php = LogFile::get('php_errors.log', direction: LogFile::OLDEST_FIRST)['logs']->items();
        $this->assertSame(['warning', 'critical', 'notice'], array_map(fn ($log) => $log->level->value, $php));
        $this->assertSame('PHP Warning: Undefined variable $x in /srv/a.php on line 3', $php[0]->text);
        $this->assertStringContainsString('Stack trace:', $php[1]->fullText, 'continuation lines stay with their entry');
        $this->assertSame('2026-12-22 14:11:00', $php[1]->time->format('Y-m-d H:i:s'), 'the zone in the line is used');

        $this->assertSame(1, LogFile::get('php_errors.log', selectedLevels: ['critical'])['logs']->total());
        $this->assertSame(1, LogFile::get('nginx-error.log', query: 'Permission denied')['logs']->total());

        // Laravel lines are read exactly as before.
        $this->assertSame(3, LogFile::get('laravel.log')['logs']->total());
    }

    #[Test]
    public function it_filters_by_level_and_query_and_paginates(): void
    {
        $this->assertSame(1, LogFile::get('laravel.log', selectedLevels: ['error'])['logs']->total());
        $this->assertSame(1, LogFile::get('laravel.log', query: 'disk')['logs']->total());

        $page = LogFile::get('laravel.log', page: 2, perPage: 2, direction: LogFile::OLDEST_FIRST)['logs'];
        $this->assertSame(2, $page->lastPage());
        $this->assertSame('Disk almost full', $page->items()[0]->text);
    }

    #[Test]
    public function new_lines_are_picked_up_after_the_file_grows(): void
    {
        $this->assertSame(3, LogFile::get('laravel.log')['logs']->total());

        File::append($this->logs . '/laravel.log', "[2026-12-20 11:00:00] local.CRITICAL: Later\n");

        $this->assertSame(4, LogFile::get('laravel.log')['logs']->total());
    }

    #[Test]
    public function the_index_cache_works_with_a_serializing_store(): void
    {
        // Laravel 13 apps refuse to unserialize objects from the cache by default.
        config(['cache.default' => 'file', 'cache.serializable_classes' => false]);

        $this->assertSame(3, LogFile::get('laravel.log')['logs']->total());

        LogReader::$_instances = [];
        LogViewer::clearFileCache();

        $this->assertSame(3, LogFile::get('laravel.log')['logs']->total());
        LogFile::clearCache('laravel.log');
    }

    #[Test]
    public function size_can_be_attached_for_api_responses(): void
    {
        $file = LogViewerFacade::getFile('laravel.log');

        // nova-logs-tool sets this; it must not be a deprecated dynamic property.
        $file->sizeFormatted = $file->sizeFormatted();

        $this->assertMatchesRegularExpression('/^\d+ bytes$/', $file->sizeFormatted);
    }

    #[Test]
    public function deleting_a_file_removes_it_from_the_list(): void
    {
        LogFile::deleteFile('secret.log');

        $this->assertFileDoesNotExist($this->logs . '/secret.log');
        $this->assertNull(LogViewerFacade::getFile('secret.log'));
    }

    protected function getPackageProviders($app): array
    {
        return [LogViewerServiceProvider::class];
    }
}
