<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Administrator 2FA enforcement
    |--------------------------------------------------------------------------
    |
    | When enabled, admin accounts that have not enrolled a TOTP authenticator
    | are redirected to the setup screen. Owner and staff accounts can opt in
    | from their account page. Set TWO_FACTOR_ENFORCE_ADMIN=false to allow
    | administrators to sign in without a second factor (not recommended).
    |
    */
    'enforce_admin_two_factor' => (bool) env('TWO_FACTOR_ENFORCE_ADMIN', true),

    /*
    |--------------------------------------------------------------------------
    | Backup retention
    |--------------------------------------------------------------------------
    */
    'backup_keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
];
