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
        '3'     => 'Sewing',
        '4'     => 'Sewing',
        '5'     => 'Utility',
    ],


    // Cadangan kalau nama mesin tidak cocok dengan nama_line: kata di divisi pelapor / nama mesin => zona
    'divisi_kata' => [
        'headrest' => '1',
        'saidan'   => '2',
        'shima'    => '2',
        'entangki' => '2',
        'utility'  => '5',
    ],

    // Lantai => zona yang dihitung + nilai awal pengaturan weekly.
    'lantai' => [
        1 => ['label' => 'Lantai 1', 'zona' => ['1', '2', '5'], 'mesin' => 33,  'normal' => 920],
        2 => ['label' => 'Lantai 2', 'zona' => ['3', '4'],       'mesin' => 480, 'normal' => 460],
    ],

    'target_default_hari' => 10,   // menit per hari per zona bila belum diisi di Target Repair
];