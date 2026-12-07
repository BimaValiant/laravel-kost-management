<?php

namespace App\Http\Middleware;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\TenantRequest;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePropertyAccess
{
    /**
     * Restrict owner/staff accounts to their assigned properties and make
     * owner accounts read-only. Administrators bypass every check.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canAccessAdmin()) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        if (! $user->canManage() && ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            abort(403, 'Akun owner hanya dapat melihat data. Hubungi administrator untuk melakukan perubahan.');
        }

        if ($user->isAdmin()) {
            return $next($request);
        }

        foreach (['property', 'room', 'contract', 'invoice', 'expense', 'booking', 'complaint', 'tenantRequest', 'tenant'] as $parameter) {
            $value = $request->route($parameter);

            if ($value instanceof Model && ! $this->canAccessModel($user, $value)) {
                abort(403, 'Anda tidak memiliki akses ke data properti ini.');
            }
        }

        return $next($request);
    }

    private function canAccessModel(User $user, Model $model): bool
    {
        if ($model instanceof User) {
            return $this->tenantBelongsToAccessibleProperty($user, $model);
        }

        $propertyId = $this->propertyId($model);

        return $propertyId !== null && $user->canAccessProperty($propertyId);
    }

    private function propertyId(Model $model): ?int
    {
        return match (true) {
            $model instanceof \App\Models\Property => $model->getKey(),
            $model instanceof Room => $model->property_id,
            $model instanceof Contract => $model->room?->property_id,
            $model instanceof Invoice => $model->contract?->room?->property_id,
            $model instanceof Expense => $model->property_id,
            $model instanceof Booking => $model->room?->property_id,
            $model instanceof Complaint => $model->room?->property_id,
            $model instanceof TenantRequest => $model->contract?->room?->property_id
                ?? $model->preferredRoom?->property_id,
            default => null,
        };
    }

    private function tenantBelongsToAccessibleProperty(User $user, User $tenant): bool
    {
        if (! $tenant->isTenant()) {
            return false;
        }

        return $tenant->contracts()
            ->whereHas('room', fn ($query) => $query->whereIn('property_id', $user->accessiblePropertyIds() ?? []))
            ->exists();
    }
}
