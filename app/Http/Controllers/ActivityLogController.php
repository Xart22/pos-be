<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        abort_if(Auth::user()?->role !== 'admin', 403, 'Anda tidak memiliki akses.');

        $query = ActivityLog::orderByDesc('id');

        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->input('to'));
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->input('user_id'));
        }

        $logs = $query->limit(1000)->get()->map(fn (ActivityLog $log) => [
            'id' => $log->id,
            'tanggal' => $log->created_at?->format('Y-m-d H:i:s'),
            'user_id' => $log->user_id,
            'user' => $log->user_name ?? '-',
            'action' => $log->action,
            'subject' => $log->subject_type
                ? class_basename($log->subject_type) . ($log->subject_id ? ' #' . $log->subject_id : '')
                : '-',
            'description' => $log->description,
            'changes' => $log->changes,
            'ip_address' => $log->ip_address,
        ]);

        return Inertia::render('activity-logs/page', [
            'logs' => $logs,
            'filters' => $request->only(['action', 'from', 'to', 'user_id']),
        ]);
    }
}
