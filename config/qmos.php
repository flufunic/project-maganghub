<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Koneksi API QMOS
    |--------------------------------------------------------------------------
    */
    'url'         => env('QMOS_URL'),
    'token'       => env('QMOS_TOKEN'),
    'auth_header' => env('QMOS_AUTH_HEADER', 'Authorization'),
    'auth_prefix' => env('QMOS_AUTH_PREFIX', 'Bearer '),
    'timeout'     => (int) env('QMOS_TIMEOUT', 60),

    // Kalau response JSON berbentuk {"data": [...]}, isi "data". Kosongkan kalau response langsung berupa array.
    'data_key'    => env('QMOS_DATA_KEY'),

    // Key berisi URL halaman berikutnya (pagination ala Laravel). Kosongkan kalau tidak ada pagination.
    'next_key'    => env('QMOS_NEXT_KEY', 'next_page_url'),

    // Dipakai kalau data QMOS tidak punya kolom Plant
    'plant'       => env('QMOS_PLANT', ''),

    /*
    |--------------------------------------------------------------------------
    | Pemetaan field QMOS -> field internal
    |--------------------------------------------------------------------------
    | Nama kolom dicocokkan setelah huruf kecil & tanpa spasi/simbol:
    | "No Mesin" -> nomesin, "No. Asset" -> noasset, "Urutan asset" -> urutanasset, "No." -> no
    */
    'fields' => [
        'qmos_no'    => ['no', 'nomor'],
        'plant'      => ['plant'],
        'divisi'     => ['divisi', 'division'],
        'kategori'   => ['kategori', 'category'],
        'no_asset'   => ['noasset', 'assetno', 'assetnumber', 'assetid'],
        'urutan'     => ['urutanasset', 'urutan', 'sequence'],
        'no_mesin'   => ['nomesin', 'nomormesin', 'machineno', 'machinenumber'],
        'nama_mesin' => ['namamesin', 'machinename'],
        'barcode'    => ['barcode', 'qrcode', 'kodebarcode'],
    ],
];