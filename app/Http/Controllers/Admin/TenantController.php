<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\View\View;

class TenantController extends Controller
{
    public function index(): View
    {
        return view('admin.tenants.index', [
            'tenants' => User::where('role', User::ROLE_TENANT)
                ->withCount(['contracts' => fn ($query) => $query->where('status', 'active')])
                ->latest()
                ->paginate(20),
        ]);
    }
}
