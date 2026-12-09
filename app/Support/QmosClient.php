<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Ambil SEMUA data mesin dari API QMOS.
 * Mendukung: response dibungkus "data", pagination via next_page_url, atau ?page=N.
 * Baris dobel (API mengabaikan ?page) otomatis dideteksi dan loop dihentikan.
 */
class QmosClient
{
    /** Total baris menurut API (null kalau API tidak mengirim "total"). Diisi setiap fetch(). */
    public static ?int $lastTotal = null;

    public static function fetch(): array
    {
        $base = config('qmos.url');

        if (!$base) {
            throw new RuntimeException('QMOS_URL belum diisi di .env. Untuk sementara gunakan Import CSV QMOS.');
        }

        $http = Http::timeout((int) config('qmos.timeout', 60))->acceptJson();

        if ($token = config('qmos.token')) {
            $http = $http->withHeaders([
                config('qmos.auth_header', 'Authorization') => config('qmos.auth_prefix', 'Bearer ') . $token,
            ]);
        }

        $dataKey   = config('qmos.data_key');
        $nextKey   = config('qmos.next_key');
        $pageParam = config('qmos.page_param');

        $first = [];
        if (config('qmos.per_page_param') && config('qmos.per_page')) {
            $first[config('qmos.per_page_param')] = config('qmos.per_page');
        }

        self::$lastTotal = null;

        $url   = self::withQuery($base, $first);
        $page  = 1;
        $total = null;
        $rows  = [];
        $seen  = [];

        for ($i = 0; $i < 200; $i++) {
            $json = $http->get($url)->throw()->json();

            $list = $dataKey ? data_get($json, $dataKey) : $json;

            if (!is_array($list)) {
                throw new RuntimeException('Format response QMOS tidak dikenali (cek QMOS_DATA_KEY di .env).');
            }

            $total ??= data_get($json, 'total') ?? data_get($json, 'meta.total');

            $added = 0;
            foreach ($list as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = $row['id'] ?? $row['machine_no'] ?? md5(json_encode($row));
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $rows[]    = $row;
                $added++;
            }

            if ($added === 0) {
                break; // halaman kosong atau isinya sama semua
            }

            $next = ($nextKey && is_array($json)) ? data_get($json, $nextKey) : null;

            if ($next) {
                $url = $next;
                continue;
            }

            if ($pageParam && $total && count($rows) < (int) $total) {
                $page++;
                $url = self::withQuery($base, $first + [$pageParam => $page]);
                continue;
            }

            break;
        }

        self::$lastTotal = $total ? (int) $total : null;

        if ($total && count($rows) < (int) $total) {
            Log::warning("QMOS: data diterima " . count($rows) . " dari total {$total}. Cek pagination (QMOS_PAGE_PARAM / QMOS_PER_PAGE).");
        }

        return $rows;
    }

    private static function withQuery(string $url, array $params): string
    {
        if (!$params) {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
    }
}