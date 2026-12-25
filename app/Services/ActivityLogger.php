<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogger
{
    public static function log(
        string $action,
        ?Model $subject = null,
        ?string $description = null,
        ?array $changes = null,
        ?int $userId = null,
        ?string $userName = null
    ): ActivityLog {
        $user = null;
        if (app()->bound('auth') && Auth::check()) {
            $user = Auth::user();
        }

        if (!$user && $userId) {
            $user = User::find($userId);
        }
        if (!$user && $subject && $subject->getAttribute('user_id')) {
            $user = User::find($subject->getAttribute('user_id'));
        }

        $request = app()->bound('request') ? request() : null;

        return ActivityLog::create([
            'user_id' => $userId ?? $user?->id,
            'user_name' => $userName ?? $user?->name,
            'action' => $action,
            'subject_type' => $subject ? get_class($subject) : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'changes' => $changes,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }
}
