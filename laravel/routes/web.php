<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CalendarEventController;
use App\Http\Controllers\ClergyController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomFieldController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoLoginController;
use App\Http\Controllers\EntityTypeController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\FormationController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\HolySeeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\JurisdictionController;
use App\Http\Controllers\LiturgicalCalendarController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\PublicFormController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SavedViewController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TeamAiSettingsController;
use App\Http\Controllers\TeamLogoController;
use App\Http\Controllers\VerificationFlagController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Landing page - Vue/Inertia
Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

// Public demo one-click sign-in (only active when DEMO_MODE=true)
Route::post('/demo-login', DemoLoginController::class)
    ->middleware(['guest', 'throttle:20,1'])
    ->name('demo.login');

// Public form routes (no auth required)
Route::get('/forms/{token}', [PublicFormController::class, 'show'])->name('public-form.show');
Route::post('/forms/{token}', [PublicFormController::class, 'submit'])->name('public-form.submit');

// Authenticated application routes
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Legacy admin URLs redirect to the live Inertia screens.
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::redirect('/contacts', '/contacts')->name('contacts');
        Route::redirect('/organizations', '/organizations')->name('organizations');
    });

    Route::get('/api/search', GlobalSearchController::class)->name('global-search');
    Route::post('/saved-views', [SavedViewController::class, 'store'])->name('saved-views.store');
    Route::delete('/saved-views/{savedView}', [SavedViewController::class, 'destroy'])->name('saved-views.destroy');
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');

    Route::get('/contacts/export', [ContactController::class, 'export'])->name('contacts.export');
    Route::post('/contacts/bulk-action', [ContactController::class, 'bulkAction'])->name('contacts.bulk-action');
    Route::resource('contacts', ContactController::class);
    Route::post('/contacts/{contact}/positions', [ContactController::class, 'storePosition'])->name('contacts.positions.store');
    Route::delete('/contacts/{contact}/positions/{position}', [ContactController::class, 'destroyPosition'])->name('contacts.positions.destroy');

    Route::get('/jurisdictions', [JurisdictionController::class, 'index'])->name('jurisdictions.index');
    Route::put('/jurisdictions/{jurisdiction}', [JurisdictionController::class, 'update'])->name('jurisdictions.update');

    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

    Route::get('/verifications', [VerificationFlagController::class, 'index'])->name('verifications.index');
    Route::post('/verifications/{flag}/approve', [VerificationFlagController::class, 'approve'])->name('verifications.approve');
    Route::post('/verifications/{flag}/dismiss', [VerificationFlagController::class, 'dismiss'])->name('verifications.dismiss');

    Route::get('/organizations/export', [OrganizationController::class, 'export'])->name('organizations.export');
    Route::resource('organizations', OrganizationController::class);
    Route::resource('custom-fields', CustomFieldController::class)->only(['index', 'store', 'destroy']);

    // Form builder routes
    Route::resource('form-builder', FormController::class)
        ->parameters(['form-builder' => 'form'])
        ->except(['edit', 'update']);
    Route::post('/form-builder/{form}/toggle', [FormController::class, 'toggleActive'])->name('form-builder.toggle');
    Route::post('/form-builder/{form}/toggle-review', [FormController::class, 'toggleReview'])->name('form-builder.toggle-review');
    Route::get('/form-builder/{form}/export', [FormController::class, 'export'])->name('form-builder.export');

    // Entity types
    Route::resource('entity-types', EntityTypeController::class)->except(['create', 'show', 'edit']);

    // Clergy
    Route::get('/clergy/export', [ClergyController::class, 'export'])->name('clergy.export');
    Route::resource('clergy', ClergyController::class);
    Route::post('/clergy/{clergy}/assignments', [ClergyController::class, 'storeAssignment'])->name('clergy.assignments.store');
    Route::delete('/clergy/{clergy}/assignments/{assignment}', [ClergyController::class, 'destroyAssignment'])->name('clergy.assignments.destroy');

    // Groups, Councils, Committees, Boards & Cohorts
    Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
    Route::post('/groups', [GroupController::class, 'store'])->name('groups.store');
    Route::get('/groups/{group}', [GroupController::class, 'show'])->name('groups.show');
    Route::put('/groups/{group}', [GroupController::class, 'update'])->name('groups.update');
    Route::delete('/groups/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
    Route::get('/groups/{group}/export', [GroupController::class, 'export'])->name('groups.export');
    Route::post('/groups/{group}/members', [GroupController::class, 'storeMember'])->name('groups.members.store');
    Route::delete('/groups/{group}/members/{membership}', [GroupController::class, 'destroyMember'])->name('groups.members.destroy');

    // Formation Courses, Programs, Sessions & Certifications
    Route::get('/formation', [FormationController::class, 'index'])->name('formation.index');
    Route::post('/formation', [FormationController::class, 'store'])->name('formation.store');
    Route::get('/formation/certifications/export', [FormationController::class, 'exportCertifications'])->name('formation.certifications.export');
    Route::post('/formation/certifications', [FormationController::class, 'storeCertification'])->name('formation.certifications.store');
    Route::patch('/formation/certifications/{certification}', [FormationController::class, 'updateCertification'])->name('formation.certifications.update');
    Route::delete('/formation/certifications/{certification}', [FormationController::class, 'destroyCertification'])->name('formation.certifications.destroy');
    Route::get('/formation/{program}', [FormationController::class, 'show'])->name('formation.show');
    Route::put('/formation/{program}', [FormationController::class, 'update'])->name('formation.update');
    Route::delete('/formation/{program}', [FormationController::class, 'destroy'])->name('formation.destroy');
    Route::get('/formation/{program}/export', [FormationController::class, 'exportProgram'])->name('formation.export');
    Route::post('/formation/{program}/sessions', [FormationController::class, 'storeSession'])->name('formation.sessions.store');
    Route::delete('/formation/{program}/sessions/{session}', [FormationController::class, 'destroySession'])->name('formation.sessions.destroy');
    Route::post('/formation/{program}/enrollments/bulk', [FormationController::class, 'bulkEnroll'])->name('formation.enrollments.bulk');
    Route::post('/formation/{program}/enrollments/bulk-status', [FormationController::class, 'bulkUpdateEnrollments'])->name('formation.enrollments.bulk-status');
    Route::post('/formation/{program}/enrollments', [FormationController::class, 'storeEnrollment'])->name('formation.enrollments.store');
    Route::patch('/formation/{program}/enrollments/{enrollment}', [FormationController::class, 'updateEnrollment'])->name('formation.enrollments.update');
    Route::delete('/formation/{program}/enrollments/{enrollment}', [FormationController::class, 'destroyEnrollment'])->name('formation.enrollments.destroy');

    // Calendar & Liturgical
    Route::get('/calendar', [LiturgicalCalendarController::class, 'index'])->name('calendar');
    Route::get('/api/liturgical-calendar/events', [LiturgicalCalendarController::class, 'events'])->name('liturgical.events');
    Route::get('/api/liturgical-calendar/today', [LiturgicalCalendarController::class, 'today'])->name('liturgical.today');

    // Diocesan/Parish Calendar Events (CRUD + Attendance)
    Route::get('/api/calendar/events/{event}/attendees/export', [CalendarEventController::class, 'exportAttendees'])->name('calendar.events.attendees.export');
    Route::post('/api/calendar/events/{event}/attendees/bulk-checkin', [CalendarEventController::class, 'bulkCheckIn'])->name('calendar.events.attendees.bulk-checkin');
    Route::get('/api/calendar/events/{event}/attendees', [CalendarEventController::class, 'attendees'])->name('calendar.events.attendees.index');
    Route::post('/api/calendar/events/{event}/attendees', [CalendarEventController::class, 'storeAttendees'])->name('calendar.events.attendees.store');
    Route::patch('/api/calendar/events/{event}/attendees/{attendee}', [CalendarEventController::class, 'updateAttendee'])->name('calendar.events.attendees.update');
    Route::delete('/api/calendar/events/{event}/attendees/{attendee}', [CalendarEventController::class, 'destroyAttendee'])->name('calendar.events.attendees.destroy');
    Route::apiResource('api/calendar/events', CalendarEventController::class)
        ->parameters(['events' => 'event']);

    // Per-tenant Diocesan Logo & Optional AI Settings
    Route::post('/teams/{team}/logo', [TeamLogoController::class, 'update'])->name('teams.logo.update');
    Route::delete('/teams/{team}/logo', [TeamLogoController::class, 'destroy'])->name('teams.logo.destroy');
    Route::put('/teams/{team}/ai-settings', [TeamAiSettingsController::class, 'update'])->name('teams.ai-settings.update');

    // Team-level Stripe Billing & Subscriptions (Admin / Team Owners only)
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
    Route::post('/billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
    Route::post('/billing/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
    Route::post('/billing/resume', [BillingController::class, 'resume'])->name('billing.resume');

    // Constituent Activity Timeline & Follow-Up Tasks
    Route::post('/activities', [ActivityController::class, 'store'])->name('activities.store');
    Route::patch('/activities/{activity}', [ActivityController::class, 'update'])->name('activities.update');
    Route::delete('/activities/{activity}', [ActivityController::class, 'destroy'])->name('activities.destroy');

    // Universal Church: The Holy See, Roman Curia & Cardinals (read-only reference + private tenant correspondence)
    Route::get('/holy-see', [HolySeeController::class, 'index'])->name('holy-see.index');
    Route::get('/holy-see/institutions/{organizationId}', [HolySeeController::class, 'show'])->name('holy-see.show');

    // Staged Diocesan Data Imports (CSV / AI Paste -> Review -> Commit)
    Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
    Route::post('/imports', [ImportController::class, 'store'])->name('imports.store');
    Route::get('/imports/{batch}', [ImportController::class, 'show'])->name('imports.show');
    Route::patch('/imports/{batch}/rows/{row}', [ImportController::class, 'updateRow'])->name('imports.rows.update');
    Route::post('/imports/{batch}/commit', [ImportController::class, 'commit'])->name('imports.commit');
    Route::delete('/imports/{batch}', [ImportController::class, 'destroy'])->name('imports.destroy');
});
