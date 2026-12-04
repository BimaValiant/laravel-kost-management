<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $category = $request->string('category')->toString();
        $actor = $request->string('actor')->toString();

        $logs = AuditLog::with(['user', 'auditable'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('description', 'like', "%{$search}%")
                        ->orWhere('event', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($userQuery) => $userQuery->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(array_key_exists($category, AuditLog::CATEGORIES), fn ($query) => $query->where('event', 'like', "{$category}.%"))
            ->when($actor === 'system', fn ($query) => $query->whereNull('user_id'))
            ->when($actor !== '' && $actor !== 'system' && ctype_digit($actor), fn ($query) => $query->where('user_id', (int) $actor))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return view('admin.audit-logs.index', [
            'logs' => $logs,
            'search' => $search,
            'category' => $category,
            'actor' => $actor,
            'categories' => AuditLog::CATEGORIES,
            'users' => User::orderBy('name')->get(['id', 'name', 'role']),
        ]);
    }
}
