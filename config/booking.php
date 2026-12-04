<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Batas Waktu Booking
    |--------------------------------------------------------------------------
    |
    | Booking yang masih pending akan dibatalkan otomatis setelah melewati
    | batas ini agar kamar tidak terkunci selamanya ketika calon penghuni
    | tidak pernah mengonfirmasi.
    |
    */
    'pending_ttl_hours' => (int) env('BOOKING_PENDING_TTL_HOURS', 48),

    /*
    |--------------------------------------------------------------------------
    | Tenggang Setelah Rencana Masuk
    |--------------------------------------------------------------------------
    |
    | Setelah admin menyetujui booking, kamar ditahan sampai tanggal masuk
    | ditambah tenggang ini. Jika kontrak belum dibuat sampai batas tersebut,
    | booking dibatalkan otomatis dan kamar kembali tersedia.
    |
    */
    'move_in_grace_days' => (int) env('BOOKING_MOVE_IN_GRACE_DAYS', 3),
];
