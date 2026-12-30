<?php

namespace App\Services;

use App\Models\MtcRepair;
use App\Support\RrfNotifier;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MtcRepairSyncer
{
    /** Penanda baris yang berasal dari API QMOS. Baris impor Excel memakai 'excel' dan tidak pernah dihapus. */
    private const SUMBER_QMOS = 'qmos';

    public function __construct(private MtcRepairClient $client)
    {
    }

    /**
     * @param bool $izinkanKosong Kalau true, respons API kosong akan menghapus SEMUA data QMOS
     *                            (data impor Excel tetap aman). Default false supaya error/gangguan
     *                            API tidak mengosongkan tabel.
     * @return array{total_api:int, baru:int, diperbarui:int, dilewati:int, dihapus:int, tidak_ada_di_api:array}
     */
    public function jalankan(bool $izinkanKosong = false): array
    {
        $response = $this->client->repairs(fresh: true);
        $data     = $response['data'];

        $baru = $diperbarui = $dilewati = 0;
        $idDariApi = [];
        $repairBaru = [];

        $lama = MtcRepair::whereIn('qmos_repair_id', collect($data)->pluck('qmos_repair_id')->filter())
            ->get()
            ->keyBy('qmos_repair_id');

        DB::transaction(function () use ($data, $lama, &$baru, &$diperbarui, &$dilewati, &$idDariApi, &$repairBaru) {
            foreach ($data as $item) {
                if (!is_array($item) || (int) ($item['qmos_repair_id'] ?? 0) <= 0) {
                    $dilewati++;
                    continue;
                }

                $id = (int) $item['qmos_repair_id'];

                $schedule    = $item['req_schedule'] ?? [];
                $production  = $item['for_production_use'] ?? [];
                $maintenance = $item['maintenance_result'] ?? [];

                $existing = $lama->get($id);

                // Jangan menimpa baris impor Excel kalau ID-nya kebetulan bentrok
                if ($existing && $existing->sumber !== self::SUMBER_QMOS) {
                    Log::warning('ID QMOS bentrok dengan baris impor Excel, dilewati', ['qmos_repair_id' => $id]);
                    $dilewati++;
                    continue;
                }

                $idDariApi[] = $id;
                if ($existing && $existing->raw_payload == $item) {
                    continue; // tidak berubah, tidak usah ditulis ulang
                }

                // Status lokal jangan tertimpa kalau hasil sudah terkirim ke QMOS
                $status = ($existing && $existing->callback_status === 'sent')
                    ? $existing->status
                    : ($item['status'] ?? null);

                // rrf_status, callback_* dan sumber sengaja tidak ditimpa (milik aplikasi ini)
                $repair = MtcRepair::updateOrCreate(
                    ['qmos_repair_id' => $id],
                    [
                        'location' => $item['location'] ?? null,
                        'machine' => $item['machine'] ?? null,
                        'machine_no' => $item['machine_no'] ?? null,
                        'asset_no' => $item['asset_no'] ?? null,
                        'jenis_no_post' => $item['jenis_no_post'] ?? null,
                        'division_pelapor' => $item['division_pelapor'] ?? null,
                        'jenis_permintaan' => $item['jenis_permintaan'] ?? null,
                        'machine_class' => $item['machine_class'] ?? null,
                        'machine_class_description' => $item['machine_class_description'] ?? null,
                        'repair_date' => $this->tanggal($schedule['repair_date'] ?? null),
                        'req_start_at' => $this->tanggal($schedule['req_start_at'] ?? null),
                        'req_finish_at' => $this->tanggal($schedule['req_finish_at'] ?? null),
                        'req_duration_minutes' => isset($schedule['req_duration_minutes'])
                            ? (int) $schedule['req_duration_minutes'] : null,
                        'problem' => $item['problem'] ?? null,
                        'request_activity' => $item['request_activity'] ?? null,
                        'counter_measure' => $item['counter_measure'] ?? null,
                        'part_name' => $item['part_name'] ?? null,
                        'part_model_type' => $item['part_model_type'] ?? null,
                        'requested_by' => $production['requested_by'] ?? null,
                        'submitted_by_frm' => $production['submitted_by_frm'] ?? null,
                        'supervisor' => $production['supervisor'] ?? null,
                        'mtc_name' => $maintenance['mtc_name'] ?? null,
                        'analisa' => $maintenance['analisa'] ?? null,
                        'perbaikan' => $maintenance['perbaikan'] ?? null,
                        'judge' => $maintenance['judge'] ?? null,
                        'repaired_at' => $this->tanggal($maintenance['repaired_at'] ?? null),
                        'status' => $status,
                        'rrf_submitted_at' => $this->tanggal($item['rrf_submitted_at'] ?? null),
                        'source_created_at' => $this->tanggal($item['created_at'] ?? null),
                        'source_updated_at' => $this->tanggal($item['updated_at'] ?? null),
                        'synced_at' => now(),
                        'raw_payload' => $item,
                    ]
                );

                if ($repair->wasRecentlyCreated) {
                    $baru++;
                    $repairBaru[] = $repair;

                    if (!$repair->rrf_status) {
                        $repair->update(['rrf_status' => 'belum_dibuat']);
                    }
                } else {
                    $diperbarui++;
                }
            }
        });

        // Notifikasi ke Admin untuk setiap data yang baru masuk (di luar transaksi)
        foreach ($repairBaru as $repair) {
            try {
                RrfNotifier::keAdminRepairBaru(
                    $repair,
                    'Data Repair Baru dari QMOS',
                    "QMOS-{$repair->qmos_repair_id} ({$repair->machine}) masuk dan menunggu dibuatkan RRF. Masalah: "
                        . ($repair->problem ?: '-')
                );
            } catch (Throwable $e) {
                Log::warning('Notifikasi repair baru gagal', [
                    'qmos_repair_id' => $repair->qmos_repair_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Hapus hanya kalau respons API lengkap (bukan sebagian karena paginasi/filter/timeout)
        $total   = (int) ($response['total'] ?? 0);
        $lengkap = $response['total_dari_api'] && $response['complete'];
        

        if (!$lengkap) {
            Log::warning('Respons API QMOS tidak lengkap, penghapusan dilewati', [
                'diterima' => count($data),
                'total'    => $total,
            ]);
        }

        $dihapus = $lengkap ? $this->hapusYangTidakAdaDiApi($idDariApi) : 0;

        return [
            'total_api'        => $total,
            'baru'             => $baru,
            'diperbarui'       => $diperbarui,
            'dilewati'         => $dilewati,
            'dihapus'          => $dihapus,
            'tidak_ada_di_api' => [],
        ];
    }

    /**
     * Hapus data QMOS yang sudah tidak ada di API, beserta RRF dan turunannya
     * (parts, foto, approval, log). Baris dengan sumber selain 'qmos' tidak pernah disentuh.
     */
    private function hapusYangTidakAdaDiApi(array $idDariApi, bool $izinkanKosong = false): int
    {
        // Respons kosong hanya boleh menghapus data kalau diizinkan eksplisit
        if (count($idDariApi) === 0 && !$izinkanKosong) {
            return 0;
        }

        $dihapus   = 0;
        $hapusFile = [];

        $query = MtcRepair::with('rrf.photos')
            ->where('sumber', self::SUMBER_QMOS);

        if (count($idDariApi) > 0) {
            $query->whereNotIn('qmos_repair_id', $idDariApi);
        }

        $yangHilang = $query->get();

        DB::transaction(function () use ($yangHilang, &$dihapus, &$hapusFile) {
            foreach ($yangHilang as $repair) {
                $rrf = $repair->rrf;

                if ($rrf) {
                    foreach ($rrf->photos as $foto) {
                        $hapusFile[] = $foto->file_path;
                    }

                    $rrf->photos()->delete();
                    $rrf->parts()->delete();
                    $rrf->approvals()->delete();
                    $rrf->statusLogs()->delete();
                    $rrf->delete();
                }

                $repair->delete();
                $dihapus++;
            }
        });

        // File fisik dihapus setelah transaksi sukses
        if ($hapusFile) {
            Storage::disk('public')->delete($hapusFile);
        }

        return $dihapus;
    }

    private function tanggal($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }
}