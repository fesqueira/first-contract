<?php

namespace App\Providers;

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\DocxReader;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SampleContracts::class, fn () => new SampleContracts(config('contracts.samples_path')));
        $this->app->singleton(DocxReader::class, fn () => new DocxReader(maxFileBytes: config('contracts.max_file_bytes')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // No database and a sync queue: `composer dev` needs no queue worker.
        DevCommands::except('queue');
    }
}
