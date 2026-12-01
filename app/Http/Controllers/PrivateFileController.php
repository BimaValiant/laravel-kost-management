<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\Contract;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrivateFileController extends Controller
{
    /**
     * Serve KTP and complaint photos from the private disk.
     * Only an admin or the file owner is allowed to view them.
     */
    public function show(string $type, string $filename): StreamedResponse
    {
        if (! in_array($type, ['ktp', 'complaints'], true)
            || ! preg_match('/^[A-Za-z0-9_.-]+\.(jpe?g|png|webp)$/i', $filename)) {
            abort(404);
        }

        $path = $type.'/'.$filename;

        if (! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        $user = auth()->user();

        if (! $user->isAdmin()) {
            $isOwner = $type === 'ktp'
                ? Contract::where('ktp_photo_path', $path)->where('user_id', $user->id)->exists()
                : Complaint::where('photo_path', $path)->where('user_id', $user->id)->exists();

            abort_unless($isOwner, 403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return Storage::disk('local')->response($path, $filename);
    }
}
