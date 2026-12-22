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
