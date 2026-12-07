<?php

namespace Database\Seeders;

use App\Models\Page;
use App\Models\Property;
use App\Models\SiteSetting;
use App\Models\Testimonial;
use Illuminate\Database\Seeder;

class SiteContentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('site.defaults', []) as $key => $value) {
            SiteSetting::firstOrCreate(
                ['key' => $key],
                ['value' => $value === '' ? null : (string) $value],
            );
        }

        SiteSetting::flush();

        foreach (config('site.pages', []) as $slug => $page) {
            Page::firstOrCreate(
                ['slug' => $slug],
                [
                    'title' => $page['title'],
                    'content' => trim($page['content']),
                    'meta_description' => null,
                    'is_published' => true,
                    'show_in_footer' => true,
                    'sort_order' => $page['sort_order'] ?? 0,
                ],
            );
        }

        if (Testimonial::query()->exists()) {
            return;
        }

        $propertyName = Property::query()->value('name') ?: 'properti kami';

        $testimonials = [
            [
                'name' => 'Nadia Putri',
                'role' => 'Penghuni '.$propertyName,
                'quote' => 'Kamar bersih, fasilitas lengkap, dan proses booking-nya cepat. Seminggu setelah survei saya sudah bisa langsung pindah.',
                'rating' => 5,
                'sort_order' => 10,
            ],
            [
                'name' => 'Rizky Pratama',
                'role' => 'Penghuni '.$propertyName,
                'quote' => 'Pembayaran bulanan lewat portal sangat praktis. Tagihan jelas, tidak perlu tanya-tanya lagi ke pengelola.',
                'rating' => 5,
                'sort_order' => 20,
            ],
            [
                'name' => 'Salsabila Rahma',
                'role' => 'Penghuni '.$propertyName,
                'quote' => 'Lokasinya strategis dan keamanannya nyaman. Laporan kerusakan juga cepat ditindaklanjuti oleh tim.',
                'rating' => 5,
                'sort_order' => 30,
            ],
        ];

        foreach ($testimonials as $testimonial) {
            Testimonial::create($testimonial + ['is_published' => true]);
        }
    }
}
