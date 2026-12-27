<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\ActivityRecorder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** Settings → Activity log. Admins only; read only. */
class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'user' => 'nullable|integer', 'subject' => 'nullable|string|max:40', 'action' => 'nullable|string|max:20',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'q' => 'nullable|string|max:80', 'client' => 'nullable|integer',
        ]) + array_fill_keys(['user', 'subject', 'action', 'from', 'to', 'q', 'client'], null);

        if (!Schema::hasTable('activity_logs')) {
            return view('activity_log.index', ['ready' => false, 'f' => $f]);
        }

        $logs = ActivityLog::with('client')
            ->when($f['user'], fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['subject'], fn ($q, $v) => $q->where('subject', $v))
            ->when($f['action'], fn ($q, $v) => $q->where('action', $v))
            ->when($f['client'], fn ($q, $v) => $q->where('client_id', $v))
            ->when($f['from'], fn ($q, $v) => $q->where('created_at', '>=', $v . ' 00:00:00'))
            ->when($f['to'], fn ($q, $v) => $q->where('created_at', '<=', $v . ' 23:59:59'))
            ->when(trim((string) $f['q']), function ($q, $v) {
                $like = '%' . addcslashes($v, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like)
                    ->orWhere('username', 'like', $like)->orWhere('contact', 'like', $like)));
            })
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('activity_log.index', [
            'ready'    => true,
            'f'        => $f,
            'logs'     => $logs,
            'days'     => $logs->getCollection()->groupBy(fn ($l) => $l->created_at->toDateString()),
            'users'    => ActivityLog::whereNotNull('user_id')->selectRaw('user_id, MAX(user_name) as name')->groupBy('user_id')->orderBy('name')->pluck('name', 'user_id'),
            'subjects' => ActivityRecorder::subjects(),
            'since'    => ActivityLog::min('created_at') ? Carbon::parse(ActivityLog::min('created_at')) : null,
            'filtered' => (bool) array_filter($f),
        ]);
    }
}
