<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AuditLogger
{
    /**
     * Record an auditable event. The authenticated user is used as actor when available;
     * webhook and scheduled events are stored without an actor.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public static function record(
        string $event,
        ?Model $auditable,
        string $description,
        array $oldValues = [],
        array $newValues = [],
    ): AuditLog {
        $request = app()->bound('request') ? request() : null;

        return AuditLog::create([
            'user_id' => auth()->id(),
            'event' => $event,
            'description' => $description,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'old_values' => self::normalize($oldValues),
            'new_values' => self::normalize($newValues),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() ? Str::limit($request->userAgent(), 500) : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>|null
     */
    private static function normalize(array $values): ?array
    {
        if ($values === []) {
            return null;
        }

        return collect($values)
            ->map(function (mixed $value) {
                if ($value instanceof \DateTimeInterface) {
                    return $value->format('Y-m-d H:i:s');
                }

                return is_scalar($value) || $value === null ? $value : (string) $value;
            })
            ->all();
    }
}
