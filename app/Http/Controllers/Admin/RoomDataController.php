<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Property;
use App\Models\Room;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RoomDataController extends Controller
{
    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        $visiblePropertyIds = $user->accessiblePropertyIds();

        $rooms = Room::query()
            ->with('property')
            ->when($visiblePropertyIds !== null, fn ($query) => $query->whereIn('property_id', $visiblePropertyIds))
            ->when($request->integer('property_id'), fn ($query, $propertyId) => $query->where('property_id', $propertyId))
            ->orderBy('property_id')
            ->orderBy('room_number')
            ->get();

        AuditLogger::record(
            AuditLog::EVENT_DATA_EXPORTED,
            null,
            "Data {$rooms->count()} kamar diekspor ke CSV.",
            [],
            ['type' => 'rooms', 'count' => $rooms->count()],
        );

        return response()->streamDownload(function () use ($rooms) {
            echo "\xEF\xBB\xBF";
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['property_id', 'properti', 'nomor_kamar', 'tipe', 'harga_bulanan', 'fasilitas', 'status']);

            foreach ($rooms as $room) {
                fputcsv($handle, [
                    $room->property_id,
                    $room->property?->name,
                    $room->room_number,
                    $room->type,
                    (float) $room->price_monthly,
                    implode('|', $room->facilities ?? []),
                    $room->status,
                ]);
            }

            fclose($handle);
        }, 'kamar-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "\xEF\xBB\xBF";
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['property_id', 'properti', 'nomor_kamar', 'tipe', 'harga_bulanan', 'fasilitas', 'status']);
            fputcsv($handle, ['', 'Kost Melati', 'B-01', 'Standar', '1500000', 'WiFi|AC|Lemari', 'available']);

            fclose($handle);
        }, 'template-import-kamar.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $user = $request->user();
        $handle = fopen($request->file('file')->getRealPath(), 'r');

        if ($handle === false) {
            return back()->with('error', 'File tidak dapat dibaca.');
        }

        $header = $this->readHeader($handle);
        $created = 0;
        $updated = 0;
        $errors = [];
        $line = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $line++;

            if ($this->isEmptyRow($row)) {
                continue;
            }

            $data = $this->combine($header, $row);
            $property = $this->resolveProperty($user, $data);

            if (! $property) {
                $errors[] = "Baris {$line}: properti tidak ditemukan atau bukan akses Anda.";

                continue;
            }

            $validated = Validator::make($data, [
                'nomor_kamar' => ['required', 'string', 'max:20'],
                'tipe' => ['required', 'string', 'max:50'],
                'harga_bulanan' => ['required', 'numeric', 'min:0'],
                'fasilitas' => ['nullable', 'string', 'max:1000'],
                'status' => ['nullable', Rule::in(Room::STATUSES)],
            ])->errors()->all();

            if ($validated !== []) {
                $errors[] = "Baris {$line}: ".implode(' ', $validated);

                continue;
            }

            DB::transaction(function () use ($property, $data, &$created, &$updated) {
                $room = Room::where('property_id', $property->id)
                    ->where('room_number', trim((string) $data['nomor_kamar']))
                    ->lockForUpdate()
                    ->first();

                $facilities = collect(preg_split('/[|;,]+/', (string) ($data['fasilitas'] ?? '')))
                    ->map(fn ($item) => trim($item))
                    ->filter()
                    ->values()
                    ->all();

                $status = $data['status'] ?: Room::STATUS_AVAILABLE;

                if ($room?->contracts()->where('status', Contract::STATUS_ACTIVE)->exists()) {
                    $status = Room::STATUS_OCCUPIED;
                }

                $attributes = [
                    'type' => trim((string) $data['tipe']),
                    'price_monthly' => (float) $data['harga_bulanan'],
                    'facilities' => $facilities,
                    'status' => $status,
                ];

                if ($room) {
                    $room->update($attributes);
                    $updated++;
                } else {
                    $property->rooms()->create($attributes + [
                        'room_number' => trim((string) $data['nomor_kamar']),
                    ]);
                    $created++;
                }
            });
        }

        fclose($handle);

        AuditLogger::record(
            AuditLog::EVENT_ROOMS_IMPORTED,
            null,
            "Impor kamar selesai: {$created} dibuat, {$updated} diperbarui, ".count($errors).' gagal.',
            [],
            ['created' => $created, 'updated' => $updated, 'failed' => count($errors)],
        );

        return back()
            ->with('success', "Impor kamar selesai: {$created} dibuat, {$updated} diperbarui.")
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
