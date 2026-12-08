<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminAuditLogger
{
    public function record(
        Request $request,
        string $action,
        string $outcome,
        string $description,
        ?Model $subject = null,
        array $changes = [],
        ?string $actorName = null
    ): AdminAuditLog {
        return AdminAuditLog::create([
            'actor_id' => $request->user()?->id,
            'actor_name' => $actorName ?? $request->user()?->name,
            'action' => $action,
            'outcome' => $outcome,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'description' => $description,
            'changes' => $changes ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent()
                ? Str::limit($request->userAgent(), 1000, '')
                : null,
            'created_at' => now(),
        ]);
    }
}
