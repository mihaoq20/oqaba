<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\RateVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * OI-3 — admin CRUD over the versioned rate sets.
 *
 * Creating a new version with `is_active = true` atomically deactivates the
 * previous active version (guaranteed in the `RateVersion` model's static
 * booted hook), so there is at most one active version at any time.
 */
class RateVersionController extends Controller
{
    /**
     * List all rate versions (newest first).
     */
    public function index(): JsonResponse
    {
        $versions = RateVersion::query()->orderByDesc('version')->get();

        return response()->json(['success' => true, 'data' => $versions]);
    }

    /**
     * Create a new rate version and (optionally) activate it.
     *
     * `effective_from` is NOT NULL in the schema and is required here — the
     * endpoint used to omit it and 500 on every create (fixed in Phase 11).
     * The `label` / `notes` / `created_by` fields validated previously do not
     * exist on the table and were silently dropped; they are removed now.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'version' => ['required', 'string', 'max:32', 'unique:rate_versions,version'],
            'effective_from' => ['required', 'date'],
            'rates' => ['required', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $version = RateVersion::create([
            'version' => $validated['version'],
            'effective_from' => $validated['effective_from'],
            'rates' => $validated['rates'],
            'is_active' => (bool) ($validated['is_active'] ?? false),
        ]);

        // OI-11 (Phase 11): financial rule changes are a top-priority audit event.
        AuditLog::log(
            action: 'rate.created',
            user: $request->user(),
            subject: $version,
            newValues: [
                'version' => $version->version,
                'effective_from' => $version->effective_from?->toDateTimeString(),
                'is_active' => (bool) $version->is_active,
                'rates' => $version->rates,
            ],
        );

        return response()->json(['success' => true, 'data' => $version->fresh()], 201);
    }

    /**
     * Show a single rate version.
     */
    public function show(string $version): JsonResponse
    {
        $record = RateVersion::where('version', $version)->firstOrFail();

        return response()->json(['success' => true, 'data' => $record]);
    }

    /**
     * Update a rate version (rates, label, notes).
     */
    public function update(Request $request, string $version): JsonResponse
    {
        $record = RateVersion::where('version', $version)->firstOrFail();

        $validated = $request->validate([
            'effective_from' => ['nullable', 'date'],
            'rates' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // OI-11 (Phase 11): capture the pre-update snapshot BEFORE the change.
        $old = [
            'effective_from' => $record->effective_from?->toDateTimeString(),
            'rates' => $record->rates,
            'is_active' => (bool) $record->is_active,
        ];

        $record->update(array_filter([
            'effective_from' => $validated['effective_from'] ?? null,
            'rates' => $validated['rates'] ?? null,
            'is_active' => $validated['is_active'] ?? null,
        ], fn ($value) => $value !== null));

        $fresh = $record->fresh();
        AuditLog::log(
            action: 'rate.updated',
            user: $request->user(),
            subject: $record,
            oldValues: $old,
            newValues: [
                'effective_from' => $fresh->effective_from?->toDateTimeString(),
                'rates' => $fresh->rates,
                'is_active' => (bool) $fresh->is_active,
            ],
        );

        return response()->json(['success' => true, 'data' => $fresh]);
    }

    /**
     * Deactivate a rate version (it can never be deleted while it is the
     * active version — an audit trail must always be resolvable).
     */
    public function destroy(Request $request, string $version): JsonResponse
    {
        $record = RateVersion::where('version', $version)->firstOrFail();

        if ($record->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'The active rate version cannot be deleted.',
            ], 422);
        }

        $record->delete();

        // OI-11 (Phase 11): record the deactivation (snapshot before removal).
        AuditLog::log(
            action: 'rate.deactivated',
            user: $request->user(),
            subject: $record,
            oldValues: [
                'version' => $record->version,
                'effective_from' => $record->effective_from?->toDateTimeString(),
                'is_active' => (bool) $record->is_active,
                'rates' => $record->rates,
            ],
        );

        return response()->json(['success' => true]);
    }
}