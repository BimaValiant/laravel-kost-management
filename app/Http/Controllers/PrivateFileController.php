<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Expense;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrivateFileController extends Controller
{
    /**
     * Serve private uploads from the local disk. Only administrators, staff or
     * owners assigned to the related property, and the file owner may view them.
     */
    public function show(string $type, string $filename): StreamedResponse
    {
        $allowedExtensions = $type === 'expenses' ? 'pdf|jpe?g|png|webp' : 'jpe?g|png|webp';

        if (! in_array($type, ['ktp', 'complaints', 'expenses'], true)
            || ! preg_match('/^[A-Za-z0-9_.-]+\.('.$allowedExtensions.')$/i', $filename)) {
            abort(404);
        }

        $path = $type.'/'.$filename;

        if (! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        $user = auth()->user();

        abort_unless($user !== null, 403);

        if (! $user->isAdmin()) {
            $authorized = match ($type) {
                'ktp' => Contract::where('ktp_photo_path', $path)
                    ->where(function ($query) use ($user) {
                        $query->where('user_id', $user->id);

                        if ($user->canAccessAdmin()) {
                            $query->orWhereHas('room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $user->accessiblePropertyIds() ?? []));
                        }
                    })
                    ->exists(),
                'complaints' => Complaint::where('photo_path', $path)
                    ->where(function ($query) use ($user) {
                        $query->where('user_id', $user->id);

                        if ($user->canAccessAdmin()) {
                            $query->orWhereHas('room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $user->accessiblePropertyIds() ?? []));
                        }
                    })
                    ->exists(),
                'expenses' => ($expense = Expense::where('receipt_path', $path)->first()) !== null
                    && $user->canAccessAdmin()
                    && $user->canAccessProperty($expense->property_id),
                default => false,
            };

            abort_unless($authorized, 403, 'Anda tidak memiliki akses ke file ini.');
        }

        return Storage::disk('local')->response($path, $filename);
    }
}
