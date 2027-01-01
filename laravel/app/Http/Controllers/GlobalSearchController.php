<?php

namespace App\Http\Controllers;

use App\Models\Clergy;
use App\Models\Contact;
use App\Models\FormationProgram;
use App\Models\Group;
use App\Models\Organization;
use App\Models\RoleDefinition;
use App\Scopes\TenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $type = $request->query('type');

        if ($type === 'contacts') {
            $contactQuery = Contact::query()->with('organization:id,name');

            if ($request->query('exclude') === 'clergy') {
                $contactQuery->doesntHave('clergy');
            }

            if ($q !== '') {
                $pattern = '%'.mb_strtolower($q).'%';
                $contactQuery->where(function ($sub) use ($pattern) {
                    $sub->whereRaw('LOWER(first_name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(first_name, \'\') || \' \' || COALESCE(last_name, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(role, \'\')) LIKE ?', [$pattern]);
                });
            }

            $items = $contactQuery
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->limit($q === '' ? 10 : 15)
                ->get()
                ->map(fn (Contact $c) => [
                    'id' => $c->id,
                    'title' => trim(($c->title ? "{$c->title} " : '')."{$c->first_name} {$c->last_name}"),
                    'subtitle' => collect([$c->role, $c->organization?->name])->filter()->implode(' · ') ?: ($c->email ?: 'Contact'),
                    'url' => route('contacts.show', $c->id),
                ])
                ->values();

            return response()->json(['items' => $items]);
        }

        if ($type === 'organizations') {
            $orgQuery = Organization::query()->with('entityType:id,name');

            if ($q !== '') {
                $pattern = '%'.mb_strtolower($q).'%';
                $orgQuery->where(function ($sub) use ($pattern) {
                    $sub->whereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern]);
                });
            }

            $items = $orgQuery
                ->orderBy('name')
                ->limit($q === '' ? 10 : 15)
                ->get()
                ->map(function (Organization $o) {
                    $location = collect([$o->address['city'] ?? null, $o->address['state'] ?? null])->filter()->implode(', ');

                    return [
                        'id' => $o->id,
                        'title' => $o->name,
                        'subtitle' => collect([$o->entityType?->name, $location])->filter()->implode(' · ') ?: 'Organization',
                        'url' => route('organizations.show', $o->id),
                    ];
                })
                ->values();

            return response()->json(['items' => $items]);
        }

        if ($type === 'clergy') {
            $clergyQuery = Clergy::query()
                ->whereHas('contact')
                ->with('contact:id,title,first_name,last_name,email');

            if ($q !== '') {
                $pattern = '%'.mb_strtolower($q).'%';
                $clergyQuery->whereHas('contact', function ($cq) use ($pattern) {
                    $cq->where(function ($sub) use ($pattern) {
                        $sub->whereRaw('LOWER(first_name) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(last_name) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(COALESCE(first_name, \'\') || \' \' || COALESCE(last_name, \'\')) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern]);
                    });
                });
            }

            $items = $clergyQuery
                ->limit($q === '' ? 10 : 15)
                ->get()
                ->map(fn (Clergy $cl) => [
                    'id' => $cl->id,
                    'title' => trim(($cl->contact?->title ? "{$cl->contact->title} " : '')."{$cl->contact?->first_name} {$cl->contact?->last_name}"),
                    'subtitle' => collect([str_replace('_', ' ', ucfirst((string) $cl->ordination_type)), ucfirst((string) $cl->status)])->filter()->implode(' · '),
                    'url' => route('clergy.show', $cl->id),
                ])
                ->values();

            return response()->json(['items' => $items]);
        }

        if (mb_strlen($q) < 2) {
            return response()->json(['groups' => []]);
        }

        $pattern = '%'.mb_strtolower($q).'%';
        $tenantId = $request->user()->currentTeam?->jurisdiction_id;
        $groups = [];

        $contacts = Contact::query()
            ->with('organization:id,name')
            ->where(function ($sub) use ($pattern) {
                $sub->whereRaw('LOWER(first_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(first_name, \'\') || \' \' || COALESCE(last_name, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(role, \'\')) LIKE ?', [$pattern]);
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(5)
            ->get();

        if ($contacts->isNotEmpty()) {
            $groups[] = [
                'key' => 'contacts',
                'label' => 'Contacts',
                'items' => $contacts->map(fn (Contact $c) => [
                    'id' => $c->id,
                    'title' => trim(($c->title ? "{$c->title} " : '')."{$c->first_name} {$c->last_name}"),
                    'subtitle' => collect([$c->role, $c->organization?->name])->filter()->implode(' · ') ?: ($c->email ?: 'Contact'),
                    'url' => route('contacts.show', $c->id),
                ])->values(),
            ];
        }

        $organizations = Organization::query()
            ->with('entityType:id,name')
            ->where(function ($sub) use ($pattern) {
                $sub->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern]);
            })
            ->orderBy('name')
            ->limit(5)
            ->get();

        if ($organizations->isNotEmpty()) {
            $groups[] = [
                'key' => 'organizations',
                'label' => 'Organizations',
                'items' => $organizations->map(function (Organization $o) {
                    $location = collect([$o->address['city'] ?? null, $o->address['state'] ?? null])->filter()->implode(', ');

                    return [
                        'id' => $o->id,
                        'title' => $o->name,
                        'subtitle' => collect([$o->entityType?->name, $location])->filter()->implode(' · ') ?: 'Organization',
                        'url' => route('organizations.show', $o->id),
                    ];
                })->values(),
            ];
        }

        $clergy = Clergy::query()
            ->whereHas('contact', function ($cq) use ($pattern) {
                $cq->where(function ($sub) use ($pattern) {
                    $sub->whereRaw('LOWER(first_name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern]);
                });
            })
            ->with('contact:id,title,first_name,last_name')
            ->limit(5)
            ->get();

        if ($clergy->isNotEmpty()) {
            $groups[] = [
                'key' => 'clergy',
                'label' => 'Clergy',
                'items' => $clergy->map(fn (Clergy $cl) => [
                    'id' => $cl->id,
                    'title' => trim(($cl->contact?->title ? "{$cl->contact->title} " : '')."{$cl->contact?->first_name} {$cl->contact?->last_name}"),
                    'subtitle' => collect([str_replace('_', ' ', ucfirst((string) $cl->ordination_type)), ucfirst((string) $cl->status)])->filter()->implode(' · '),
                    'url' => route('clergy.show', $cl->id),
                ])->values(),
            ];
        }

        $drmGroups = Group::query()
            ->withCount('memberships')
            ->where(function ($sub) use ($pattern) {
                $sub->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(description, \'\')) LIKE ?', [$pattern]);
            })
            ->orderBy('name')
            ->limit(5)
            ->get();

        if ($drmGroups->isNotEmpty()) {
            $groups[] = [
                'key' => 'groups',
                'label' => 'Groups & Councils',
                'items' => $drmGroups->map(fn (Group $g) => [
                    'id' => $g->id,
                    'title' => $g->name,
                    'subtitle' => "{$g->type_label} · {$g->memberships_count} member".($g->memberships_count === 1 ? '' : 's'),
                    'url' => route('groups.show', $g->id),
                ])->values(),
            ];
        }

        $roles = RoleDefinition::query()
            ->forJurisdiction($tenantId)
            ->active()
            ->where(function ($sub) use ($pattern) {
                $sub->whereRaw('LOWER(common_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(canonical_name, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(parent_office, \'\')) LIKE ?', [$pattern]);
            })
            ->ordered()
            ->limit(5)
            ->get(['id', 'common_name', 'category', 'parent_office']);

        if ($roles->isNotEmpty()) {
            $groups[] = [
                'key' => 'roles',
                'label' => 'Canonical Roles',
                'items' => $roles->map(fn (RoleDefinition $r) => [
                    'id' => $r->id,
                    'title' => $r->common_name,
                    'subtitle' => collect([$r->parent_office, str_replace('_', ' ', ucfirst((string) $r->category))])->filter()->implode(' · '),
                    'url' => route('roles.index', ['search' => $r->common_name]),
                ])->values(),
            ];
        }

        $holySee = Organization::withoutGlobalScope(TenantScope::class)
            ->whereHas('jurisdiction', fn ($jq) => $jq->where('type', 'holy_see')->where('is_external', true))
            ->where(function ($sub) use ($pattern) {
                $sub->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(CAST(custom_data AS TEXT), \'\')) LIKE ?', [$pattern]);
            })
            ->orderBy('name')
            ->limit(5)
            ->get(['id', 'name', 'custom_data']);

        if ($holySee->isNotEmpty()) {
            $groups[] = [
                'key' => 'holy_see',
                'label' => 'Holy See & Curia',
                'items' => $holySee->map(fn (Organization $hs) => [
                    'id' => $hs->id,
                    'title' => $hs->name,
                    'subtitle' => collect([$hs->custom_data['leader_name'] ?? null, $hs->custom_data['leader_title'] ?? null])->filter()->implode(' · ') ?: 'Roman Curia',
                    'url' => route('holy-see.show', $hs->id),
                ])->values(),
            ];
        }

        $programs = FormationProgram::query()
            ->where(function ($sub) use ($pattern) {
                $sub->whereRaw('LOWER(title) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(code, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(category, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(grants_certification_name, \'\')) LIKE ?', [$pattern]);
            })
            ->orderBy('title')
            ->limit(5)
            ->get(['id', 'title', 'code', 'type', 'credit_hours']);

        if ($programs->isNotEmpty()) {
            $groups[] = [
                'key' => 'formation_programs',
                'label' => 'Formation & Courses',
                'items' => $programs->map(fn (FormationProgram $p) => [
                    'id' => $p->id,
                    'title' => $p->title,
                    'subtitle' => collect([$p->code, $p->type_label, $p->credit_hours ? "{$p->credit_hours} hrs" : null])->filter()->implode(' · '),
                    'url' => route('formation.show', $p->id),
                ])->values(),
            ];
        }

        return response()->json(['groups' => $groups]);
    }
}
