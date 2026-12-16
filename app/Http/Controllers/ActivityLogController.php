<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $search = $this->tableTerm($request, 'search');
        $filter = $this->tableTerm($request, 'filter');
        $logs = ActivityLog::with('user')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('action', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('subject_type', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($m) => $m->where('name', 'like', "%{$search}%"))))
            ->when($filter !== '', fn ($q) => $q->where('action', $filter))
            ->latest()->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('audit/logs', [
            'logs' => $logs,
            'filterOptions' => ActivityLog::query()->distinct()->orderBy('action')->pluck('action'),
            'tableFilters' => ['search' => $search, 'filter' => $filter],
        ]);
    }
}
