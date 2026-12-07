<?php

/**
 * Konfigurasi laporan Maintenance PER PLANT (tiap server punya file ini sendiri).
 * Ganti isinya saja untuk plant lain, kode tidak perlu diubah.
 * Setelah diubah jalankan: php artisan config:clear
 */
return [
    'plant' => 'SC-2',

    // Zona => nama divisi. Urutan di sini = urutan tampil di laporan.
    'zona_divisi' => [
        '1'     => 'Headrest',
        '2'     => 'Saidan',
        '3 & 4' => 'Sewing',
        '5'     => 'Utility',
    ],

    // Zona gabungan yang dipecah per sub-zona. Pembagiannya MENGIKUTI menu Zona & Mesin:
    // baris schedule_zonas dengan zona "3" = zona 3 (D52, D14, D74), zona "4" = zona 4 (D55, D26, Line Stock, Training).
    // Kosongkan array ini kalau plant tidak punya pecahan.
    'zona_sub' => [
        '3 & 4' => ['3', '4'],
    ],

    // Cadangan kalau nama mesin tidak cocok dengan nama_line: kata di divisi pelapor / nama mesin => zona
    'divisi_kata' => [
        'headrest' => '1',
        'saidan'   => '2',
        'shima'    => '2',
        'entangki' => '2',
        'sewing'   => '3 & 4',
        'utility'  => '5',
    ],

    // Lantai => zona yang dihitung + nilai awal pengaturan weekly.
    'lantai' => [
        1 => ['label' => 'Lantai 1', 'zona' => ['1', '2', '5'], 'mesin' => 33,  'normal' => 920],
        2 => ['label' => 'Lantai 2', 'zona' => ['3 & 4'],       'mesin' => 480, 'normal' => 460],
    ],
];