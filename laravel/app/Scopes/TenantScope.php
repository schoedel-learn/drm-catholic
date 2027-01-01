<?php

namespace App\Scopes;

use App\Models\Activity;
use App\Models\CalendarEvent;
use App\Models\CalendarEventAttendee;
use App\Models\Contact;
use App\Models\ContactCertification;
use App\Models\CustomField;
use App\Models\EntityType;
use App\Models\Form;
use App\Models\FormationEnrollment;
use App\Models\FormationProgram;
use App\Models\FormationSession;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Organization;
use App\Models\SavedView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

class TenantScope implements Scope
{
    /**
     * Explicit model -> tenant column map (avoids Schema::hasColumn() on every query).
     *
     * @var array<class-string<Model>, string>
     */
    public const TENANT_COLUMNS = [
        Contact::class => 'owner_jurisdiction_id',
        ContactCertification::class => 'jurisdiction_id',
        Organization::class => 'jurisdiction_id',
        CalendarEvent::class => 'jurisdiction_id',
        CalendarEventAttendee::class => 'jurisdiction_id',
        CustomField::class => 'jurisdiction_id',
        EntityType::class => 'jurisdiction_id',
        Form::class => 'jurisdiction_id',
        FormationProgram::class => 'jurisdiction_id',
        FormationSession::class => 'jurisdiction_id',
        FormationEnrollment::class => 'jurisdiction_id',
        Group::class => 'jurisdiction_id',
        Activity::class => 'jurisdiction_id',
        ImportBatch::class => 'jurisdiction_id',
        ImportRow::class => 'jurisdiction_id',
        SavedView::class => 'jurisdiction_id',
    ];

    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::hasUser()) {
            return;
        }

        $column = self::TENANT_COLUMNS[$model::class] ?? null;
        if (! $column) {
            return;
        }

        $jurisdictionId = Auth::user()->currentTeam?->jurisdiction_id;

        // Fail closed: an authenticated user without a bound diocese sees no tenant records.
        if (! $jurisdictionId) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->getTable().'.'.$column, $jurisdictionId);
    }
}
