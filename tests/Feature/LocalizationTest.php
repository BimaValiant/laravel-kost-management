<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    public function test_application_uses_asia_jakarta_timezone_and_indonesian_locale(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Asia/Jakarta', date_default_timezone_get());
        $this->assertSame('id', config('app.locale'));
        $this->assertSame('id', Carbon::getLocale());
    }

    public function test_carbon_formats_month_names_in_indonesian(): void
    {
        $date = Carbon::create(2026, 12, 2, 19, 0, 0, 'Asia/Jakarta');

        $this->assertSame('Desember 2026', $date->translatedFormat('F Y'));
        $this->assertSame('Rabu, 02 Desember 2026', $date->translatedFormat('l, d F Y'));
    }

    public function test_indonesian_language_files_are_loaded(): void
    {
        $this->assertSame('Email atau kata sandi tidak sesuai dengan data kami.', __('auth.failed'));
        $this->assertSame('Kata sandi Anda telah diatur ulang.', __('passwords.reset'));
        $this->assertSame('&laquo; Sebelumnya', __('pagination.previous'));
        $this->assertSame('Email wajib diisi.', __('validation.required', ['attribute' => 'email']));
    }
}
