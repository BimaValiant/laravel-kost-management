<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Denda Keterlambatan Otomatis
    |--------------------------------------------------------------------------
    |
    | Diterapkan sekali saat tagihan berubah status dari unpaid ke overdue.
    | late_fee_type: 'fixed' (nominal rupiah) atau 'percent' (persentase dari base_amount).
    |
    */
    'late_fee_amount' => (float) env('INVOICE_LATE_FEE_AMOUNT', 0),
    'late_fee_type' => env('INVOICE_LATE_FEE_TYPE', 'fixed'),
];
