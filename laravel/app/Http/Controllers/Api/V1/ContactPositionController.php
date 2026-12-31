<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactPosition;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactPositionController extends Controller
{
    public function index(Contact $contact): JsonResponse
    {
        $positions = $contact->positions()
            ->with(['organization:id,name', 'roleDefinition:id,slug,common_name,scope,category'])
            ->orderByDesc('is_primary')
            ->orderByDesc('start_date')
            ->get()
            ->map(fn (ContactPosition $position) => $this->serialize($position))
            ->all();

        return response()->json([
            'contact_id' => (string) $contact->id,
            'count' => count($positions),
            'results' => $positions,
        ]);
    }

    public function store(Request $request, Contact $contact): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => ['required', 'uuid', 'exists:organizations,id'],
            'role_definition_id' => ['nullable', 'uuid', 'exists:role_definitions,id'],
            'local_title' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_primary' => ['sometimes', 'boolean'],
            'is_liaison' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,pending,completed,revoked'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $organization = Organization::query()->findOrFail($validated['organization_id']);

        $position = $contact->positions()->create([
            'organization_id' => $organization->id,
            'role_definition_id' => $validated['role_definition_id'] ?? null,
            'local_title' => $validated['local_title'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'is_primary' => (bool) ($validated['is_primary'] ?? false),
            'is_liaison' => (bool) ($validated['is_liaison'] ?? false),
            'status' => $validated['status'] ?? ContactPosition::STATUS_ACTIVE,
            'notes' => $validated['notes'] ?? null,
        ]);

        $position->load(['organization:id,name', 'roleDefinition:id,slug,common_name,scope,category']);

        return response()->json($this->serialize($position), 201);
    }

    public function update(Request $request, ContactPosition $position): JsonResponse
    {
        // Ensure contact belongs to the authenticated user's current tenant scope
        Contact::query()->findOrFail($position->contact_id);

        $validated = $request->validate([
            'role_definition_id' => ['sometimes', 'nullable', 'uuid', 'exists:role_definitions,id'],
            'local_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date'],
            'is_primary' => ['sometimes', 'boolean'],
            'is_liaison' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,pending,completed,revoked'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $position->update($validated);
        $position->load(['organization:id,name', 'roleDefinition:id,slug,common_name,scope,category']);

        return response()->json($this->serialize($position));
    }

    public function destroy(ContactPosition $position): JsonResponse
    {
        Contact::query()->findOrFail($position->contact_id);

        $position->delete();

        return response()->json(null, 204);
    }

    private function serialize(ContactPosition $position): array
    {
        return [
            'id' => (string) $position->id,
            'contact_id' => (string) $position->contact_id,
            'organization_id' => (string) $position->organization_id,
            'organization_name' => $position->organization?->name,
            'role_definition_id' => $position->role_definition_id ? (string) $position->role_definition_id : null,
            'role_slug' => $position->roleDefinition?->slug,
            'common_name' => $position->roleDefinition?->common_name,
            'local_title' => $position->local_title,
            'display_title' => $position->display_title,
            'scope' => $position->roleDefinition?->scope,
            'start_date' => $position->start_date?->toDateString(),
            'end_date' => $position->end_date?->toDateString(),
            'is_primary' => (bool) $position->is_primary,
            'is_liaison' => (bool) $position->is_liaison,
            'status' => $position->status,
            'notes' => $position->notes,
        ];
    }
}
