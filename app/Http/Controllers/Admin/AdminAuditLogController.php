<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAuditLog;
use App\Support\AdminDateFilter;
use Illuminate\Http\Request;

class AdminAuditLogController extends AdminController
{
    public function __construct()
    {
        $this->shareNotifications();
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:100'],
            'outcome' => ['nullable', 'in:success,blocked,failed,uncertain,no_change'],
        ]);
        $dateFilter = new AdminDateFilter($request);
        $filters = array_merge($dateFilter->values(), $filters);

        $query = AdminAuditLog::with('actor');
        $dateFilter->apply($query, 'created_at');

        if (! empty($filters['action'])) {
            $query->where('action', 'like', '%'.$filters['action'].'%');
        }

        if (! empty($filters['outcome'])) {
            $query->where('outcome', $filters['outcome']);
        }

        if (! empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(function ($searchQuery) use ($term) {
                $searchQuery->where('description', 'like', '%'.$term.'%')
                    ->orWhere('actor_name', 'like', '%'.$term.'%')
                    ->orWhere('subject_type', 'like', '%'.$term.'%')
                    ->orWhere('subject_id', 'like', '%'.$term.'%')
                    ->orWhere('ip_address', 'like', '%'.$term.'%')
                    ->orWhereHas('actor', fn ($actorQuery) => $actorQuery->where('name', 'like', '%'.$term.'%'));
            });
        }

        $auditLogs = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.audit-logs.index', compact('auditLogs', 'filters'));
    }
}
