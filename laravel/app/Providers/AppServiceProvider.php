<?php

namespace App\Providers;

use App\Contracts\AiJsonClient;
use App\Contracts\WebsiteExtractorInterface;
use App\Models\CalendarEvent;
use App\Models\Clergy;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\EntityType;
use App\Models\Form;
use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\Team;
use App\Models\VerificationFlag;
use App\Policies\CalendarEventPolicy;
use App\Policies\ClergyPolicy;
use App\Policies\ContactPolicy;
use App\Policies\CustomFieldPolicy;
use App\Policies\EntityTypePolicy;
use App\Policies\FormPolicy;
use App\Policies\ImportBatchPolicy;
use App\Policies\OrganizationPolicy;
use App\Policies\VerificationFlagPolicy;
use App\Services\Ai\GeminiJsonClient;
use App\Services\Ai\NullAiJsonClient;
use App\Services\Ai\OllamaJsonClient;
use App\Services\Extractors\GeminiWebsiteExtractor;
use App\Services\Extractors\NullWebsiteExtractor;
use App\Services\Extractors\OllamaWebsiteExtractor;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Cashier\Cashier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AiJsonClient::class, function () {
            // Public demo deployments never call AI, even if a key were configured:
            // the demo is open to the internet, so there is nothing to spend.
            if ((bool) config('demo.enabled')) {
                return new NullAiJsonClient;
            }

            $driver = config('ai_verification.driver', 'ollama');

            return match ($driver) {
                'ollama' => new OllamaJsonClient(
                    baseUrl: (string) config('ai_verification.ollama.base_url', 'https://ollama.com'),
                    apiKey: config('ai_verification.ollama.api_key'),
                    model: (string) config('ai_verification.ollama.model', 'gemma4:31b'),
                    timeout: (int) config('ai_verification.ollama.timeout', 60),
                    maxTokens: (int) config('ai_verification.ollama.max_tokens', 1024),
                ),
                'gemini' => new GeminiJsonClient(
                    apiKey: config('ai_verification.gemini.api_key'),
                    model: (string) config('ai_verification.gemini.model', 'gemini-4-hydrogen'),
                    baseUrl: (string) config('ai_verification.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'),
                    timeout: (int) config('ai_verification.http_timeout', 25),
                ),
                default => new NullAiJsonClient,
            };
        });

        $this->app->bind(WebsiteExtractorInterface::class, function () {
            if ((bool) config('demo.enabled')) {
                return new NullWebsiteExtractor;
            }

            $driver = config('ai_verification.driver', 'ollama');

            return match ($driver) {
                'ollama' => new OllamaWebsiteExtractor($this->app->make(AiJsonClient::class)),
                'gemini' => new GeminiWebsiteExtractor(
                    apiKey: config('ai_verification.gemini.api_key'),
                    model: (string) config('ai_verification.gemini.model', 'gemini-4-hydrogen'),
                    baseUrl: (string) config('ai_verification.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'),
                    timeout: (int) config('ai_verification.http_timeout', 20),
                    apiMode: (string) config('ai_verification.gemini.api_mode', 'interactions'),
                ),
                default => new NullWebsiteExtractor,
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(CalendarEvent::class, CalendarEventPolicy::class);
        Gate::policy(Clergy::class, ClergyPolicy::class);
        Gate::policy(Contact::class, ContactPolicy::class);
        Gate::policy(CustomField::class, CustomFieldPolicy::class);
        Gate::policy(EntityType::class, EntityTypePolicy::class);
        Gate::policy(Form::class, FormPolicy::class);
        Gate::policy(ImportBatch::class, ImportBatchPolicy::class);
        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(VerificationFlag::class, VerificationFlagPolicy::class);

        Cashier::useCustomerModel(Team::class);
    }
}
