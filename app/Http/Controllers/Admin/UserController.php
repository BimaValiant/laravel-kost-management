<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Property;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));

        $users = User::query()
            ->whereIn('role', User::ADMIN_ROLES)
            ->with('properties')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'properties' => Property::orderBy('name')->get(['id', 'name']),
            'roles' => [
                User::ROLE_ADMIN => 'Administrator',
                User::ROLE_OWNER => 'Owner (hanya lihat)',
                User::ROLE_STAFF => 'Staff (operasional)',
            ],
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_OWNER, User::ROLE_STAFF])],
            'password' => ['required', 'string', Password::min(8)],
            'property_ids' => ['nullable', 'array'],
            'property_ids.*' => ['integer', 'exists:properties,id'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'role' => $data['role'],
            'password' => Hash::make($data['password']),
            'email_verified_at' => now(),
        ]);

        if ($data['role'] !== User::ROLE_ADMIN) {
            $user->properties()->sync($data['property_ids'] ?? []);
        }

        AuditLogger::record(
            AuditLog::EVENT_USER_ROLE_UPDATED,
            $user,
            "Akun {$user->roleLabel()} {$user->email} dibuat.",
            [],
            [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'property_ids' => $data['property_ids'] ?? [],
            ],
        );

        return back()->with('success', 'Akun pengguna berhasil dibuat.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, User::ADMIN_ROLES, true), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_OWNER, User::ROLE_STAFF])],
            'password' => ['nullable', 'string', Password::min(8)],
            'property_ids' => ['nullable', 'array'],
            'property_ids.*' => ['integer', 'exists:properties,id'],
        ]);

        if ($request->user()->is($user) && $data['role'] !== User::ROLE_ADMIN) {
            return back()->with('error', 'Anda tidak dapat menurunkan role akun yang sedang dipakai.');
        }

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'property_ids' => $user->properties()->pluck('properties.id')->all(),
        ];

        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->phone = $data['phone'] ?? null;
        $user->role = $data['role'];

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        $user->properties()->sync($data['role'] === User::ROLE_ADMIN ? [] : ($data['property_ids'] ?? []));

        $after = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'property_ids' => $user->properties()->pluck('properties.id')->all(),
        ];

        $changes = AuditLogger::diff($before, $after);
        $passwordChanged = ! empty($data['password']);

        if ($passwordChanged) {
            $changes['old']['password'] = null;
            $changes['new']['password'] = 'diubah';
        }

        if ($changes['new'] !== []) {
            $roleChanged = $before['role'] !== $after['role'];
            $event = $roleChanged
                ? AuditLog::EVENT_USER_ROLE_UPDATED
                : AuditLog::EVENT_USER_PROPERTY_ACCESS_UPDATED;

            AuditLogger::record(
                $event,
                $user,
                $roleChanged
                    ? "Role akun {$user->email} diubah menjadi {$user->roleLabel()}."
                    : "Akses properti akun {$user->email} diperbarui.",
                $changes['old'],
                $changes['new'],
            );
        }

        return back()->with('success', 'Akun pengguna berhasil diperbarui.');
    }
}
