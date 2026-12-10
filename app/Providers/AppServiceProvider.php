<?php

namespace App\Providers;

use App\Services\Contracts\SampleContracts;
use App\Services\Docx\DocxReader;
use App\Services\Mapping\Catalog;
use App\Services\Mapping\KnowledgeBase;
use App\Services\Mapping\OpenAiClient;
use App\Services\Ready\PreparedContracts;
use App\Services\Revision\ReviewerList;
use App\Services\Templates\TemplateRepository;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Storage;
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
        $this->app->singleton(Catalog::class, fn () => Catalog::fromFile(config('contracts.catalog_path')));
        $this->app->bind(TemplateRepository::class, fn () => new TemplateRepository(Storage::disk('local')));
        $this->app->bind(PreparedContracts::class, fn () => new PreparedContracts(Storage::disk('local')));
        $this->app->bind(ReviewerList::class, fn () => new ReviewerList(Storage::disk('local')));
        $this->app->singleton(KnowledgeBase::class, fn () => KnowledgeBase::fromFile(config('contracts.conditions_path')));
        $this->app->bind(OpenAiClient::class, fn ($app) => new OpenAiClient(
            $app->make(Http::class),
            config('services.openai.key'),
            config('services.openai.model'),
            config('services.openai.url'),
            config('services.openai.timeout'),
        ));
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
