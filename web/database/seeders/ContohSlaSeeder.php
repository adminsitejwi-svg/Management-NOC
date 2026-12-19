<?php

namespace Database\Seeders;

use App\Services\Sla\Hitung;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Contoh data Manajemen SLA. Dilewati kalau sudah ada isinya. php artisan db:seed --class=ContohSlaSeeder */
class ContohSlaSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('sla_master')->exists() || DB::table('sla_priorities')->exists()) {
            $this->command?->warn('Manajemen SLA sudah berisi data; contoh tidak ditambahkan.');

            return;
        }

        DB::transaction(function () {
            $waktu = ['created_at' => now(), 'updated_at' => now()];
            $buat = fn (string $tabel, array $isi) => DB::table($tabel)->insertGetId($isi + $waktu);

            $sla = [];
            foreach ([['SLA-001', 'Internet Dedicated', 'Internet', 99.9, 15, 240, 50], ['SLA-002', 'Server Management', 'Server', 99.5, 30, 480, null], ['SLA-003', 'Network Infrastructure', 'Network', 99.9, 15, 240, 50]] as [$kode, $nama, $jenis, $uptime, $respons, $selesai, $latency]) {
                $sla[$kode] = $buat('sla_master', ['kode_sla' => $kode, 'nama_sla' => $nama, 'jenis_layanan' => $jenis, 'status' => 'Active']);
                $buat('sla_targets', ['sla_id' => $sla[$kode], 'target_uptime' => $uptime, 'response_time' => $respons, 'resolution_time' => $selesai, 'max_latency' => $latency]);
            }

            $kontrak = [];
            foreach ([['KON-SLA-001', 'PT JWI Group', 'SLA-001'], ['KON-SLA-002', 'PT ABC', 'SLA-002']] as [$kode, $nama, $s]) {
                $kontrak[] = $buat('sla_contracts', ['sla_id' => $sla[$s], 'kode_kontrak' => $kode, 'nama_pelanggan' => $nama, 'jenis_kontrak' => 'Customer', 'tanggal_mulai' => '2026-01-01', 'tanggal_berakhir' => '2027-12-31', 'status' => 'Active']);
            }

            $prioritas = [];
            foreach ([['P1', 'Critical', 15, 240], ['P2', 'High', 30, 480], ['P3', 'Medium', 60, 1440], ['P4', 'Low', 240, 4320]] as [$kode, $nama, $respons, $selesai]) {
                $prioritas[] = $buat('sla_priorities', ['kode_prioritas' => $kode, 'nama_prioritas' => $nama, 'response_time' => $respons, 'resolution_time' => $selesai, 'status' => 'Active']);
            }

            // Jam laporannya karangan; yang diketahui hanya lama responsnya.
            foreach ([['TCK-001', 'Internet Down', 0, '2026-12-01 08:00', 10, 120], ['TCK-002', 'Server Down', 1, '2026-12-02 09:00', 45, 180]] as [$kode, $nama, $i, $lapor, $respons, $selesai]) {
                $mulai = CarbonImmutable::parse($lapor, Hitung::ZONA)->utc();
                $isi = [
                    'kode_ticket' => $kode, 'contract_id' => $kontrak[$i], 'priority_id' => $prioritas[$i], 'nama_gangguan' => $nama, 'status_ticket' => 'Resolved',
                    'waktu_laporan' => $mulai->toDateTimeString(), 'waktu_respons' => $mulai->addMinutes($respons)->toDateTimeString(), 'waktu_penyelesaian' => $mulai->addMinutes($selesai)->toDateTimeString(),
                ];
                $buat('sla_incidents', $isi + Hitung::tiket($isi));
            }

            foreach ([['Helpdesk / NOC', 15], ['Network Engineer', 30], ['Supervisor', 60], ['Manager', 120]] as $i => [$pic, $batas]) {
                $buat('sla_escalations', ['priority_id' => $prioritas[0], 'level' => $i + 1, 'nama_level' => 'Level '.($i + 1), 'penanggung_jawab' => $pic, 'batas_waktu' => $batas, 'notifikasi' => true, 'status' => 'Active']);
            }

            foreach ([['2026-11-01', '2026-11-30', 120, 115, 5], ['2026-12-01', '2026-12-31', 100, 98, 2]] as [$mulai, $akhir, $total, $selesai, $langgar]) {
                $buat('sla_reports', ['contract_id' => $kontrak[0], 'periode_mulai' => $mulai, 'periode_akhir' => $akhir, 'total_ticket' => $total, 'ticket_selesai' => $selesai, 'ticket_breached' => $langgar, 'compliance_percentage' => Hitung::kepatuhan($total, $langgar)]);
            }
        });
    }
}
