<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * OI-11 (Phase 11) — admin browsing of the append-only audit trail.
 *
 * Read-only: the audit log is immutable (see `AuditLog` model hooks), so the
 * controller only exposes a filtered, paginated listing. Supported filters:
 *
 *     action        partial match, e.g. ?action=user (user.created, user.updated, …)
 *     user_id       exact actor id
 *     subject_type  exact morph class of the changed entity
 *     subject_id    exact entity id
 *     from / to     inclusive date range on created_at (yyyy-mm-dd)
 *     per_page      page size (default 25, max 100)
 */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['nullable', 'string', 'max:120'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'subject_type' => ['nullable', 'string', 'max:255'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = AuditLog::query()->with('user:id,name,email');

        if (! empty($validated['action'])) {
            $query->where('action', 'like', '%'.$validated['action'].'%');
        }

        if (! empty($validated['user_id'])) {
            $query->where('user_id', (int) $validated['user_id']);
        }

        if (! empty($validated['subject_type'])) {
            $query->where('subject_type', $validated['subject_type']);
        }

        if (! empty($validated['subject_id'])) {
            $query->where('subject_id', (int) $validated['subject_id']);
        }

        if (! empty($validated['from'])) {
            $query->whereDate('created_at', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('created_at', '<=', $validated['to']);
        }

        $entries = $query
            ->orderByDesc('id')
            ->paginate(min(max((int) ($validated['per_page'] ?? 25), 1), 100));

        return response()->json(['success' => true, 'data' => $entries]);
    }
}