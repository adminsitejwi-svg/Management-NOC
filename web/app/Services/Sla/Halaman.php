<?php

namespace App\Services\Sla;

/**
 * Ketujuh halaman Manajemen SLA. Tabel, form, pop up lihat, dan aturan isiannya dibuat dari daftar kolom di sini.
 *
 * Kolom: nama => [label, jenis, ...]. Jenis: teks, area, angka, desimal, uang, pilih, relasi, tanggal, waktu, berkas, hitung.
 * 'kosong' = boleh tidak diisi; 'saring' = punya saringan di atas tabel; 'hitung' = diisi otomatis, tidak ada di form.
 */
class Halaman
{
    public const STATUS = ['Active', 'Inactive'];

    /** Warna lencana untuk nilai yang dipilih dari daftar. */
    public const WARNA = [
        'Active' => 'hijau', 'Within SLA' => 'hijau', 'Resolved' => 'hijau', 'Closed' => 'hijau', 'Aktif' => 'hijau',
        'Breached' => 'merah', 'Expired' => 'merah', 'Cancelled' => 'merah', 'Open' => 'merah', 'Critical' => 'merah',
        'Progress' => 'kuning', 'Draft' => 'kuning', 'High' => 'kuning',
    ];

    /** Data induk yang dipilih di form: [tabel, kolom teksnya, halamannya]. */
    public const RELASI = [
        'sla_id' => ['sla_master', ['kode_sla', 'nama_sla'], 'master'],
        'contract_id' => ['sla_contracts', ['kode_kontrak', 'nama_pelanggan'], 'kontrak'],
        'priority_id' => ['sla_priorities', ['kode_prioritas', 'nama_prioritas'], 'prioritas'],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function semua(): array
    {
        $status = ['label' => 'Status', 'jenis' => 'pilih', 'pilihan' => self::STATUS, 'saring' => true];
        $menit = ['jenis' => 'angka', 'satuan' => 'menit'];

        return [
            'master' => [
                'judul' => 'Master SLA', 'keterangan' => 'Data utama setiap layanan SLA', 'ikon' => 'perisai', 'tabel' => 'sla_master', 'kode' => ['kode_sla', 'SLA-'],
                'kolom' => [
                    'kode_sla' => ['label' => 'Kode SLA', 'jenis' => 'teks', 'maks' => 50],
                    'nama_sla' => ['label' => 'Nama SLA', 'jenis' => 'teks', 'maks' => 150],
                    'jenis_layanan' => ['label' => 'Jenis Layanan', 'jenis' => 'pilih', 'pilihan' => ['Internet', 'Server', 'Network'], 'saring' => true],
                    'status' => $status,
                    'deskripsi' => ['label' => 'Deskripsi', 'jenis' => 'area', 'kosong' => true],
                ],
            ],
            'target' => [
                'judul' => 'Target SLA', 'keterangan' => 'Standar target layanan yang harus dicapai', 'ikon' => 'meteran', 'tabel' => 'sla_targets',
                'kolom' => [
                    'sla_id' => ['label' => 'SLA', 'jenis' => 'relasi', 'saring' => true, 'penuh' => true],
                    'target_uptime' => ['label' => 'Target Uptime', 'jenis' => 'desimal', 'satuan' => '%'],
                    'response_time' => ['label' => 'Waktu Respons'] + $menit,
                    'resolution_time' => ['label' => 'Waktu Penyelesaian'] + $menit,
                    'max_latency' => ['label' => 'Maks. Latency', 'jenis' => 'angka', 'satuan' => 'ms', 'kosong' => true],
                    'max_packet_loss' => ['label' => 'Maks. Packet Loss', 'jenis' => 'desimal', 'satuan' => '%', 'kosong' => true],
                    'max_jitter' => ['label' => 'Maks. Jitter', 'jenis' => 'angka', 'satuan' => 'ms', 'kosong' => true],
                ],
            ],
            'kontrak' => [
                'judul' => 'Kontrak SLA', 'keterangan' => 'Kontrak kerja sama dengan pelanggan atau vendor', 'ikon' => 'dokumen', 'tabel' => 'sla_contracts',
                'kode' => ['kode_kontrak', 'KON-SLA-'], 'bulan' => 'tanggal_mulai', 'info' => 'Kontrak Active yang lewat tanggal berakhir otomatis menjadi Expired.',
                'kolom' => [
                    'kode_kontrak' => ['label' => 'Kode Kontrak', 'jenis' => 'teks', 'maks' => 100],
                    'nama_pelanggan' => ['label' => 'Nama Pelanggan', 'jenis' => 'teks', 'maks' => 150],
                    'sla_id' => ['label' => 'SLA', 'jenis' => 'relasi', 'saring' => true],
                    'jenis_kontrak' => ['label' => 'Jenis Kontrak', 'jenis' => 'pilih', 'pilihan' => ['Customer', 'Vendor', 'Internal'], 'saring' => true],
                    'tanggal_mulai' => ['label' => 'Tanggal Mulai', 'jenis' => 'tanggal'],
                    'tanggal_berakhir' => ['label' => 'Tanggal Berakhir', 'jenis' => 'tanggal', 'setelah' => 'tanggal_mulai'],
                    'nilai_kontrak' => ['label' => 'Nilai Kontrak', 'jenis' => 'uang', 'satuan' => 'Rp', 'kosong' => true],
                    'status' => ['pilihan' => ['Draft', 'Active', 'Expired', 'Cancelled']] + $status,
                    'dokumen_kontrak' => ['label' => 'Dokumen Kontrak', 'jenis' => 'berkas', 'kosong' => true],
                ],
            ],
            'prioritas' => [
                'judul' => 'Prioritas', 'keterangan' => 'Tingkat prioritas dan batas waktu penanganan gangguan', 'ikon' => 'segitiga', 'tabel' => 'sla_priorities', 'kode' => ['kode_prioritas', 'P'],
                'kolom' => [
                    'kode_prioritas' => ['label' => 'Kode Prioritas', 'jenis' => 'teks', 'maks' => 20],
                    'nama_prioritas' => ['label' => 'Nama Prioritas', 'jenis' => 'teks', 'maks' => 50, 'lencana' => true],
                    'response_time' => ['label' => 'Target Respons'] + $menit,
                    'resolution_time' => ['label' => 'Target Penyelesaian'] + $menit,
                    'status' => $status,
                    'deskripsi' => ['label' => 'Deskripsi', 'jenis' => 'area', 'kosong' => true],
                ],
            ],
            'insiden' => [
                'judul' => 'Gangguan & Tiket', 'keterangan' => 'Laporan gangguan yang dihitung pencapaian SLA-nya', 'ikon' => 'tiket', 'tabel' => 'sla_incidents',
                'kode' => ['kode_ticket', 'TCK-'], 'bulan' => 'waktu_laporan', 'info' => 'Durasi dan Status SLA dihitung otomatis dari waktu di atas dan batas waktu prioritasnya.',
                'kolom' => [
                    'kode_ticket' => ['label' => 'Kode Tiket', 'jenis' => 'teks', 'maks' => 50],
                    'nama_gangguan' => ['label' => 'Nama Gangguan', 'jenis' => 'teks', 'maks' => 150],
                    'contract_id' => ['label' => 'Kontrak', 'jenis' => 'relasi', 'saring' => true],
                    'priority_id' => ['label' => 'Prioritas', 'jenis' => 'relasi', 'saring' => true],
                    'waktu_laporan' => ['label' => 'Waktu Laporan', 'jenis' => 'waktu'],
                    'waktu_respons' => ['label' => 'Waktu Respons', 'jenis' => 'waktu', 'kosong' => true, 'setelah' => 'waktu_laporan'],
                    'waktu_penyelesaian' => ['label' => 'Waktu Penyelesaian', 'jenis' => 'waktu', 'kosong' => true, 'setelah' => 'waktu_respons'],
                    'response_duration' => ['label' => 'Durasi Respons', 'jenis' => 'hitung', 'satuan' => 'menit'],
                    'resolution_duration' => ['label' => 'Durasi Penyelesaian', 'jenis' => 'hitung', 'satuan' => 'menit'],
                    'status_sla' => ['label' => 'Status SLA', 'jenis' => 'hitung', 'pilihan' => ['Within SLA', 'Breached'], 'saring' => true],
                    'status_ticket' => ['label' => 'Status Tiket', 'jenis' => 'pilih', 'pilihan' => ['Open', 'Progress', 'Resolved', 'Closed'], 'saring' => true],
                    // Bukan kolom tabel: level yang sudah tercapai oleh tiket yang belum selesai.
                    'eskalasi' => ['label' => 'Eskalasi', 'jenis' => 'hitung'],
                    'deskripsi' => ['label' => 'Deskripsi', 'jenis' => 'area', 'kosong' => true],
                ],
            ],
            'eskalasi' => [
                'judul' => 'Eskalasi', 'keterangan' => 'Tahapan eskalasi ketika gangguan belum diselesaikan', 'ikon' => 'tren-naik', 'tabel' => 'sla_escalations',
                'kolom' => [
                    'priority_id' => ['label' => 'Prioritas', 'jenis' => 'relasi', 'saring' => true],
                    'level' => ['label' => 'Level', 'jenis' => 'angka', 'min' => 1],
                    'nama_level' => ['label' => 'Nama Level', 'jenis' => 'teks', 'maks' => 100],
                    'penanggung_jawab' => ['label' => 'Penanggung Jawab', 'jenis' => 'teks', 'maks' => 150],
                    'batas_waktu' => ['label' => 'Batas Waktu'] + $menit,
                    'notifikasi' => ['label' => 'Notifikasi', 'jenis' => 'pilih', 'pilihan' => [1 => 'Aktif', 0 => 'Tidak aktif']],
                    'status' => $status,
                ],
            ],
            'laporan' => [
                'judul' => 'Laporan SLA', 'keterangan' => 'Rekapitulasi pencapaian SLA per periode', 'ikon' => 'grafik', 'tabel' => 'sla_reports', 'bulan' => 'periode_mulai',
                'info' => 'Kepatuhan SLA dihitung otomatis: (total tiket - tiket melanggar) / total tiket.',
                'kolom' => [
                    'contract_id' => ['label' => 'Kontrak', 'jenis' => 'relasi', 'saring' => true, 'penuh' => true],
                    'periode_mulai' => ['label' => 'Periode Mulai', 'jenis' => 'tanggal'],
                    'periode_akhir' => ['label' => 'Periode Akhir', 'jenis' => 'tanggal', 'setelah' => 'periode_mulai'],
                    'total_ticket' => ['label' => 'Total Tiket', 'jenis' => 'angka'],
                    'ticket_selesai' => ['label' => 'Tiket Selesai', 'jenis' => 'angka', 'sampai' => 'total_ticket'],
                    'ticket_breached' => ['label' => 'Tiket Melanggar SLA', 'jenis' => 'angka', 'sampai' => 'total_ticket'],
                    'uptime_percentage' => ['label' => 'Uptime', 'jenis' => 'desimal', 'satuan' => '%', 'kosong' => true],
                    'compliance_percentage' => ['label' => 'Kepatuhan SLA', 'jenis' => 'hitung', 'satuan' => '%'],
                    'rata_response_time' => ['label' => 'Rata-rata Respons', 'kosong' => true] + $menit,
                    'rata_resolution_time' => ['label' => 'Rata-rata Penyelesaian', 'kosong' => true] + $menit,
                    'catatan' => ['label' => 'Catatan', 'jenis' => 'area', 'kosong' => true],
                ],
            ],
        ];
    }

    /** Halaman lain yang memakai data dari tabel ini: [judul => [tabel, kolom]]. */
    public static function pemakai(string $tabel): array
    {
        $hasil = [];
        foreach (self::semua() as $h) {
            foreach (self::RELASI as $kolom => [$induk]) {
                if ($induk === $tabel && isset($h['kolom'][$kolom])) {
                    $hasil[$h['judul']] = [$h['tabel'], $kolom];
                }
            }
        }

        return $hasil;
    }
}
