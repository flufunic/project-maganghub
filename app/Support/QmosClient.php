<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Ambil semua data mesin dari API QMOS (selalu SEMUA baris, bukan hanya yang baru,
 * supaya baris yang sebelumnya kosong ikut ter-update begitu QMOS melengkapinya).
 */
class QmosClient
{
    public static function fetch(): array
    {
        $url = config('qmos.url');

        if (!$url) {
            throw new RuntimeException('QMOS_URL belum diisi di .env. Untuk sementara gunakan Import CSV QMOS.');
        }

        $http = Http::timeout((int) config('qmos.timeout', 60))->acceptJson();

        if ($token = config('qmos.token')) {
            $http = $http->withHeaders([
                config('qmos.auth_header', 'Authorization') => config('qmos.auth_prefix', 'Bearer ') . $token,
            ]);
        }

        $rows  = [];
        $pages = 0;

        while ($url && $pages < 200) {
            $json = $http->get($url)->throw()->json();

            $key  = config('qmos.data_key');
            $list = $key ? data_get($json, $key) : $json;

            if (!is_array($list)) {
                throw new RuntimeException('Format response QMOS tidak dikenali (cek QMOS_DATA_KEY di .env).');
            }

            array_push($rows, ...array_values($list));

            $next = config('qmos.next_key');
            $url  = ($next && is_array($json)) ? (data_get($json, $next) ?: null) : null;
            $pages++;
        }

        return $rows;
    }
}