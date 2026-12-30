<?php

namespace App\Providers;

use App\Models\CalendarEvent;
use App\Models\Clergy;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\EntityType;
use App\Models\Form;
use App\Models\Organization;
use App\Policies\CalendarEventPolicy;
use App\Policies\ClergyPolicy;
use App\Policies\ContactPolicy;
use App\Policies\CustomFieldPolicy;
use App\Policies\EntityTypePolicy;
use App\Policies\FormPolicy;
use App\Policies\OrganizationPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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
        Gate::policy(Organization::class, OrganizationPolicy::class);
    }
}
