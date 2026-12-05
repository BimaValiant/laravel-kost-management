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
     * Build a normalized audit snapshot from the given model attributes.
     *
     * @param  array<int, string>  $attributes
     * @return array<string, mixed>
     */
    public static function snapshot(Model $model, array $attributes): array
    {
        $snapshot = [];

        foreach ($attributes as $attribute) {
            $value = $model->getAttribute($attribute);

            if ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            }

            $snapshot[$attribute] = $value;
        }

        return $snapshot;
    }

    /**
     * Compare two snapshots and return only the values that changed.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{old: array<string, mixed>, new: array<string, mixed>}
     */
    public static function diff(array $before, array $after): array
    {
        $old = [];
        $new = [];

        foreach ($after as $key => $value) {
            $previous = $before[$key] ?? null;

            if ($previous != $value) {
                $old[$key] = $previous;
                $new[$key] = $value;
            }
        }

        return ['old' => $old, 'new' => $new];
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

                if (is_array($value)) {
                    return $value;
                }

                return is_scalar($value) || $value === null ? $value : (string) $value;
            })
            ->all();
    }
}
