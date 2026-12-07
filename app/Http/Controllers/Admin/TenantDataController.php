<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantDataController extends Controller
{
    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        $visiblePropertyIds = $user->accessiblePropertyIds();

        $tenants = User::query()
            ->where('role', User::ROLE_TENANT)
            ->with(['activeContract.room.property'])
            ->when($visiblePropertyIds !== null, function ($query) use ($visiblePropertyIds) {
                $query->whereHas('contracts.room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $visiblePropertyIds));
            })
            ->when($request->integer('property_id'), function ($query, $propertyId) {
                $query->whereHas('contracts.room', fn ($roomQuery) => $roomQuery->where('property_id', $propertyId));
            })
            ->orderBy('name')
            ->get();

        AuditLogger::record(
            AuditLog::EVENT_DATA_EXPORTED,
            null,
            "Data {$tenants->count()} penghuni diekspor ke CSV.",
            [],
            ['type' => 'tenants', 'count' => $tenants->count()],
        );

        return response()->streamDownload(function () use ($tenants) {
            echo "\xEF\xBB\xBF";
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'nama', 'email', 'telepon', 'password',
                'property_id', 'properti', 'nomor_kamar',
                'tanggal_mulai', 'tanggal_selesai', 'jatuh_tempo', 'harga_sewa', 'status',
            ]);

            foreach ($tenants as $tenant) {
                $contract = $tenant->activeContract;

                fputcsv($handle, [
                    $tenant->name,
                    $tenant->email,
                    $tenant->phone,
                    '',
                    $contract?->room?->property_id,
                    $contract?->room?->property?->name,
                    $contract?->room?->room_number,
                    $contract?->start_date?->toDateString(),
                    $contract?->end_date?->toDateString(),
                    $contract?->due_day,
                    $contract ? (float) $contract->rent() : '',
                    $contract?->status ?? '',
                ]);
            }

            fclose($handle);
        }, 'penghuni-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "\xEF\xBB\xBF";
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'nama', 'email', 'telepon', 'password',
                'property_id', 'properti', 'nomor_kamar',
                'tanggal_mulai', 'tanggal_selesai', 'jatuh_tempo', 'harga_sewa', 'status',
            ]);
            fputcsv($handle, [
                'Budi Santoso', 'budi@example.com', '081234567890', 'PasswordKuat123',
                '', 'Kost Melati', 'B-02', now()->toDateString(), now()->addYear()->toDateString(), '5', '1500000', 'active',
            ]);

            fclose($handle);
        }, 'template-import-penghuni.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $admin = $request->user();
        $handle = fopen($request->file('file')->getRealPath(), 'r');

        if ($handle === false) {
            return back()->with('error', 'File tidak dapat dibaca.');
        }

        $header = $this->readHeader($handle);
        $created = 0;
        $updated = 0;
        $contracts = 0;
        $errors = [];
        $line = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $line++;

            if ($this->isEmptyRow($row)) {
                continue;
            }

            $data = $this->combine($header, $row);
            $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
            $existing = $email !== '' ? User::where('email', $email)->first() : null;

            $rules = [
                'nama' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'telepon' => ['nullable', 'string', 'max:30'],
                'password' => [$existing ? 'nullable' : 'required', 'string', 'min:8'],
                'tanggal_mulai' => ['nullable', 'date'],
                'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
                'jatuh_tempo' => ['nullable', 'integer', 'min:1', 'max:28'],
                'harga_sewa' => ['nullable', 'numeric', 'min:0'],
                'status' => ['nullable', Rule::in(Contract::STATUSES)],
            ];

            $validationErrors = Validator::make($data, $rules)->errors()->all();

            if ($validationErrors !== []) {
                $errors[] = "Baris {$line}: ".implode(' ', $validationErrors);

                continue;
            }

            if ($existing && ! $existing->isTenant()) {
                $errors[] = "Baris {$line}: email {$email} sudah dipakai akun non-penghuni.";

                continue;
            }

            try {
                DB::transaction(function () use ($data, $admin, $existing, &$created, &$updated, &$contracts, &$errors, $line) {
                    $user = $existing ?: new User();
                    $isNew = ! $user->exists;

                    $user->name = trim((string) $data['nama']);
                    $user->email = mb_strtolower(trim((string) $data['email']));
                    $user->phone = trim((string) ($data['telepon'] ?? '')) ?: null;
                    $user->role = User::ROLE_TENANT;
                    $user->email_verified_at = $user->email_verified_at ?? now();

                    if (! empty($data['password'])) {
                        $user->password = Hash::make((string) $data['password']);
                    }

                    $user->save();
                    $isNew ? $created++ : $updated++;

                    $property = $this->resolveProperty($admin, $data);
                    $roomNumber = trim((string) ($data['nomor_kamar'] ?? ''));

                    if (! $property || $roomNumber === '') {
                        return;
                    }

                    $room = Room::where('property_id', $property->id)
                        ->where('room_number', $roomNumber)
                        ->lockForUpdate()
                        ->first();

                    if (! $room) {
                        $errors[] = "Baris {$line}: kamar {$roomNumber} tidak ditemukan di {$property->name}.";

                        return;
                    }

                    if ($room->contracts()->where('status', Contract::STATUS_ACTIVE)->where('user_id', '!=', $user->id)->exists()) {
                        $errors[] = "Baris {$line}: kamar {$roomNumber} sedang dihuni penghuni lain.";

                        return;
                    }

                    if ($user->contracts()->where('status', Contract::STATUS_ACTIVE)->exists()) {
                        $errors[] = "Baris {$line}: {$user->name} masih memiliki kontrak aktif.";

                        return;
                    }

                    $status = $data['status'] ?: Contract::STATUS_ACTIVE;

                    if ($status !== Contract::STATUS_ACTIVE) {
                        return;
                    }

                    $start = ! empty($data['tanggal_mulai'])
                        ? Carbon::parse((string) $data['tanggal_mulai'])->startOfDay()
                        : now()->startOfDay();
                    $end = ! empty($data['tanggal_selesai'])
                        ? Carbon::parse((string) $data['tanggal_selesai'])->startOfDay()
                        : $start->copy()->addYear();

                    Contract::create([
                        'user_id' => $user->id,
                        'room_id' => $room->id,
                        'rent_amount' => (float) ($data['harga_sewa'] ?: $room->price_monthly),
                        'monthly_rent' => (float) ($data['harga_sewa'] ?: $room->price_monthly),
                        'start_date' => $start->toDateString(),
                        'end_date' => $end->toDateString(),
                        'due_day' => (int) ($data['jatuh_tempo'] ?: 5),
                        'emergency_contact' => $user->phone,
                        'status' => Contract::STATUS_ACTIVE,
                    ]);

                    $room->update(['status' => Room::STATUS_OCCUPIED]);
                    $contracts++;
                });
            } catch (\Throwable $exception) {
                report($exception);
                $errors[] = "Baris {$line}: ".$exception->getMessage();
            }
        }

        fclose($handle);

        AuditLogger::record(
            AuditLog::EVENT_TENANTS_IMPORTED,
            null,
            "Impor penghuni selesai: {$created} akun baru, {$updated} diperbarui, {$contracts} kontrak aktif, ".count($errors).' gagal.',
            [],
            [
                'created' => $created,
                'updated' => $updated,
                'contracts' => $contracts,
                'failed' => count($errors),
            ],
        );

        return back()
            ->with('success', "Impor penghuni selesai: {$created} akun baru, {$updated} diperbarui, {$contracts} kontrak dibuat.")
            ->with('import_errors', array_slice($errors, 0, 20));
    }

    /**
     * @param  resource  $handle
     * @return list<string>
     */
    private function readHeader($handle): array
    {
        $header = fgetcsv($handle) ?: [];

        return collect($header)
            ->map(fn ($value) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $value))))
            ->all();
    }

    /**
     * @param  list<string>  $header
     * @param  array<int, string|null>  $row
     * @return array<string, string|null>
     */
    private function combine(array $header, array $row): array
    {
        $data = [];

        foreach ($header as $index => $key) {
            $data[$key] = $row[$index] ?? null;
        }

        return $data;
    }

    private function isEmptyRow(array $row): bool
    {
        return collect($row)->every(fn ($value) => trim((string) $value) === '');
    }

    private function resolveProperty($user, array $data): ?Property
    {
        $query = Property::query()->visibleTo($user);

        if (! empty($data['property_id']) && ctype_digit((string) $data['property_id'])) {
            return (clone $query)->whereKey((int) $data['property_id'])->first();
        }

        $name = trim((string) ($data['properti'] ?? ''));

        return $name !== '' ? (clone $query)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first() : null;
    }
}
