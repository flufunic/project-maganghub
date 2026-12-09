<?php

return [
    'url'         => env('QMOS_URL'),
    'token'       => env('QMOS_TOKEN'),
    'auth_header' => env('QMOS_AUTH_HEADER', 'Authorization'),
    'auth_prefix' => env('QMOS_AUTH_PREFIX', 'Bearer '),
    'timeout'     => (int) env('QMOS_TIMEOUT', 60),

    // Response {"status":..,"total":..,"data":[..]} -> "data"
    'data_key'    => env('QMOS_DATA_KEY', 'data'),

    // Pagination: (1) URL halaman berikutnya di response, atau (2) parameter ?page=N
    'next_key'        => env('QMOS_NEXT_KEY', 'next_page_url'),
    'page_param'      => env('QMOS_PAGE_PARAM', 'page'),
    'per_page_param'  => env('QMOS_PER_PAGE_PARAM'),
    'per_page'        => env('QMOS_PER_PAGE'),

    'plant'       => env('QMOS_PLANT', ''),

    /*
    | Nama kolom dicocokkan setelah huruf kecil & tanpa spasi/simbol:
    | "machine_no" -> machineno, "asset_sequence" -> assetsequence, dst.
    | Kandidat CSV lama tetap dipertahankan, jadi Import CSV tetap jalan.
    */
    'fields' => [
        'qmos_no'     => ['no', 'nomor'],
        'qmos_id'     => ['qmosmachineid'],
        'plant'       => ['plant'],
        'divisi'      => ['divisi', 'division'],
        'divisi_kode' => ['divisioncode', 'kodedivisi'],
        'kategori'    => ['kategori', 'category'],
        'no_asset'    => ['noasset', 'assetno', 'assetnumber', 'assetid'],
        'urutan'      => ['urutanasset', 'urutan', 'assetsequence', 'sequence'],
        'no_mesin'    => ['nomesin', 'nomormesin', 'machineno', 'machinenumber'],
        'nama_mesin'  => ['namamesin', 'machinename', 'name'],
        'tipe_mesin'  => ['tipemesin', 'machinetype'],
        'brand'       => ['brand', 'merk'],
        'post_no'     => ['postno'],
        'line'        => ['line'],
        'placement'   => ['placementstatus'],
        'barcode'     => ['qrcontent', 'barcode', 'qrcode', 'kodebarcode'],
    ],
];