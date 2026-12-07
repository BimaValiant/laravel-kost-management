<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default site content
    |--------------------------------------------------------------------------
    |
    | Every value below can be overridden from the admin panel. The defaults
    | are used when a setting has not been stored in the database yet, so the
    | public site keeps working before the first migration/seed run.
    |
    */

    'defaults' => [
        'brand.name' => env('APP_NAME', 'Kos/Kontrakan'),
        'brand.tagline' => 'Hunian Modern',
        'brand.description' => 'Hunian kost dan kontrakan modern yang bersih, aman, dan dikelola secara profesional untuk kenyamanan setiap penghuni.',
        'seo.meta_description' => 'Temukan kamar kost dan kontrakan modern siap huni dengan fasilitas lengkap, harga transparan, dan booking langsung via WhatsApp.',

        'contact.whatsapp' => env('WHATSAPP_BOOKING_NUMBER', '6281234567890'),
        'contact.phone' => env('WHATSAPP_BOOKING_NUMBER', '6281234567890'),
        'contact.email' => 'halo@hunianmodern.id',
        'contact.address' => 'Jl. Melati No. 12, Bandung, Jawa Barat',
        'contact.hours' => 'Senin – Minggu, 24 Jam',
        'contact.maps_url' => '',

        'social.instagram' => '',
        'social.facebook' => '',
        'social.tiktok' => '',
        'social.youtube' => '',
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin form definition
    |--------------------------------------------------------------------------
    |
    | Grouping is only for the admin UI. Each field points at a key inside
    | "defaults" and stores its value in the site_settings table.
    |
    */

    'groups' => [
        'brand' => [
            'label' => 'Identitas & SEO',
            'description' => 'Nama, tagline, dan deskripsi yang tampil pada halaman publik.',
            'fields' => [
                'brand.name' => ['label' => 'Nama brand', 'type' => 'text', 'max' => 80],
                'brand.tagline' => ['label' => 'Tagline', 'type' => 'text', 'max' => 80],
                'brand.description' => ['label' => 'Deskripsi singkat', 'type' => 'textarea', 'max' => 500],
                'seo.meta_description' => ['label' => 'Meta deskripsi halaman utama', 'type' => 'textarea', 'max' => 300],
            ],
        ],
        'contact' => [
            'label' => 'Kontak',
            'description' => 'Informasi kontak yang tampil di footer dan tombol WhatsApp.',
            'fields' => [
                'contact.whatsapp' => ['label' => 'Nomor WhatsApp (format 62…)', 'type' => 'text', 'max' => 30],
                'contact.phone' => ['label' => 'Nomor telepon', 'type' => 'text', 'max' => 30],
                'contact.email' => ['label' => 'Email', 'type' => 'email', 'max' => 150],
                'contact.address' => ['label' => 'Alamat kantor', 'type' => 'textarea', 'max' => 300],
                'contact.hours' => ['label' => 'Jam operasional', 'type' => 'text', 'max' => 120],
                'contact.maps_url' => ['label' => 'URL Google Maps (opsional)', 'type' => 'url', 'max' => 500],
            ],
        ],
        'social' => [
            'label' => 'Sosial Media',
            'description' => 'Kosongkan tautan yang tidak digunakan agar ikon tidak tampil.',
            'fields' => [
                'social.instagram' => ['label' => 'Instagram', 'type' => 'url', 'max' => 500],
                'social.facebook' => ['label' => 'Facebook', 'type' => 'url', 'max' => 500],
                'social.tiktok' => ['label' => 'TikTok', 'type' => 'url', 'max' => 500],
                'social.youtube' => ['label' => 'YouTube', 'type' => 'url', 'max' => 500],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Legal & informational pages
    |--------------------------------------------------------------------------
    |
    | Seeded into the pages table. They can then be edited from the admin
    | panel without touching code.
    |
    */

    'pages' => [
        'tentang-kami' => [
            'title' => 'Tentang Kami',
            'sort_order' => 10,
            'content' => <<<'TEXT'
Kami percaya hunian yang baik bukan hanya soal lokasi dan harga. Setiap properti dikelola langsung oleh tim kami, mulai dari proses survei, kontrak sewa, pembayaran bulanan, hingga penanganan laporan kerusakan.

Kamar kami hadir dengan fasilitas yang terawat, jadwal kebersihan rutin, dan pengelolaan yang transparan agar Anda bisa fokus pada hal-hal yang lebih penting.

Visi kami sederhana: menghadirkan tempat tinggal yang nyaman, aman, dan terasa seperti rumah bagi setiap penghuni.
TEXT,
        ],
        'kebijakan-privasi' => [
            'title' => 'Kebijakan Privasi',
            'sort_order' => 20,
            'content' => <<<'TEXT'
Kami menghargai privasi Anda. Halaman ini menjelaskan data apa yang kami kumpulkan dan bagaimana data tersebut digunakan.

Data yang dikumpulkan
Kami dapat menyimpan nama, email, nomor telepon, dan informasi lain yang Anda kirimkan melalui formulir booking atau kanal kontak resmi.

Penggunaan data
Data tersebut digunakan untuk memproses pengajuan booking, menghubungi Anda terkait survei atau kontrak, serta mengelola layanan penghuni seperti tagihan dan laporan kerusakan.

Penyimpanan dan keamanan
Data disimpan pada sistem yang kami kelola dan hanya diakses oleh petugas yang berwenang. Dokumen pribadi seperti foto KTP disimpan secara privat dan tidak dipublikasikan.

Pihak ketiga
Kami dapat menggunakan penyedia layanan pembayaran dan pengiriman pesan untuk memproses transaksi serta notifikasi. Data hanya dibagikan seperlunya untuk keperluan tersebut.

Hubungi kami
Jika Anda ingin mengakses, memperbaiki, atau menghapus data pribadi Anda, silakan hubungi tim kami melalui kontak yang tertera di situs ini.
TEXT,
        ],
        'syarat-ketentuan' => [
            'title' => 'Syarat & Ketentuan',
            'sort_order' => 30,
            'content' => <<<'TEXT'
Dengan menggunakan situs dan layanan kami, Anda menyetujui syarat dan ketentuan berikut.

Pengajuan booking
Pengajuan booking melalui situs bersifat sementara dan belum menjadi kontrak sewa. Ketersediaan kamar dapat berubah hingga konfirmasi dari pengelola.

Kontrak sewa
Sewa berlaku setelah kontrak disepakati dan ditandatangani. Jangka waktu, harga sewa, serta ketentuan pembayaran mengikuti isi kontrak masing-masing penghuni.

Pembayaran
Tagihan bulanan wajib dibayar sesuai tanggal jatuh tempo yang tercantum pada tagihan. Keterlambatan pembayaran dapat dikenakan sanksi sesuai kesepakatan kontrak.

Penggunaan kamar
Penghuni wajib menjaga kebersihan, ketertiban, dan keamanan lingkungan serta mematuhi aturan yang berlaku di masing-masing properti.

Perubahan ketentuan
Kami dapat memperbarui syarat dan ketentuan ini dari waktu ke waktu. Versi terbaru akan selalu ditampilkan pada halaman ini.
TEXT,
        ],
    ],

];
