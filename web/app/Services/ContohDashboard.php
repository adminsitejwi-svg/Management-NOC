<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Angka CONTOH untuk dashboard, supaya tampilannya bisa dinilai sebelum modul aslinya ada.
 * Nanti ganti isi setiap kunci dengan data asli; bentuk datanya sudah sesuai dengan view.
 */
class ContohDashboard
{
    /** @return array<string, mixed> */
    public function data(): array
    {
        $jam = CarbonImmutable::now('Asia/Jakarta')->startOfHour();
        // Pola naik-turun harian: ramai malam hari, sepi dini hari.
        $trafik = fn (CarbonImmutable $t, int $benih) => round(5.2 + 2.6 * sin(($t->hour - 13) / 24 * 2 * M_PI) + 0.5 * sin($t->day * 3 + $t->hour * $benih), 2);
        $deret = function (int $banyak, int $lebar, string $format, callable $nilai) use ($jam) {
            $waktu = collect(range($banyak - 1, 0))->map(fn ($i) => $jam->subHours($i * $lebar));

            return [
                'label' => $waktu->map(fn ($t) => $t->translatedFormat($format))->all(),
                'kini' => $waktu->map(fn ($t) => $nilai($t, 5))->all(),
                'lalu' => $waktu->map(fn ($t) => $nilai($t->subHours($banyak * $lebar), 7))->all(),
            ];
        };
        $uptime = fn (CarbonImmutable $t) => match (($t->hour + $t->day) % 11) { 3 => 99.2, 4 => 99.6, default => 99.98 };

        return [
            'ringkasan' => [
                ['ikon' => 'orang', 'nilai' => '1.284', 'nama' => 'Pelanggan aktif'],
                ['ikon' => 'segitiga', 'nilai' => '3', 'nama' => 'Insiden terbuka'],
                ['ikon' => 'tiket', 'nilai' => '8', 'nama' => 'Tiket hari ini'],
            ],
            'tiket' => [
                ['judul' => 'Link FO putus', 'info' => 'Kantor cabang Bandung', 'status' => 'kritis'],
                ['judul' => 'Redaman tinggi', 'info' => 'Perumahan Melati, Bekasi', 'status' => 'proses'],
                ['judul' => 'Ganti modem', 'info' => 'Toko retail Cikarang', 'status' => 'proses'],
                ['judul' => 'Bandwidth tidak sesuai', 'info' => 'Gudang Karawang', 'status' => 'menunggu'],
                ['judul' => 'Aktivasi pelanggan baru', 'info' => 'Ruko Depok', 'status' => 'menunggu'],
                ['judul' => 'Pindah titik akses', 'info' => 'Kantor pusat lantai 3', 'status' => 'selesai'],
                ['judul' => 'Cek kabel UTP', 'info' => 'Toko retail Bogor', 'status' => 'selesai'],
            ],
            'uptime' => ['nilai' => '99,94%', 'beda' => '+0,12 poin', 'baik' => true, 'deret' => $deret(24, 1, 'H:i', $uptime)],
            'trafik' => ['nilai' => '7,4 Gbps', 'beda' => '+4,3%', 'baik' => true, 'deret' => $deret(12, 2, 'H:i', $trafik)],
            'grafik' => ['24' => $deret(24, 1, 'H:i', $trafik), '72' => $deret(24, 3, 'j M H:i', $trafik)],
            'gangguan' => [
                ['Kantor cabang Bandung', 'Corporate', 'Jawa Barat', 'Kabel FO putus', '2 jam 15 menit', 46, 'kritis'],
                ['Perumahan Melati', 'Retail', 'Bekasi', 'Redaman tinggi', '1 jam 40 menit', 32, 'proses'],
                ['Toko retail Cikarang', 'Corporate', 'Bekasi', 'Modem rusak', '55 menit', 1, 'proses'],
                ['Gudang Karawang', 'Corporate', 'Karawang', 'Listrik padam', '50 menit', 4, 'menunggu'],
                ['Cluster Anggrek', 'Retail', 'Depok', 'Gangguan OLT', '35 menit', 64, 'menunggu'],
                ['Toko retail Bogor', 'Corporate', 'Bogor', 'Kabel UTP lepas', '28 menit', 1, 'selesai'],
                ['Perumahan Kenanga', 'Retail', 'Tangerang', 'Kabel FO putus', '3 jam 5 menit', 88, 'selesai'],
                ['Kantor pusat lantai 3', 'Corporate', 'Jakarta', 'Salah konfigurasi', '12 menit', 20, 'selesai'],
                ['Ruko Margonda', 'Retail', 'Depok', 'Listrik padam', '1 jam 10 menit', 15, 'selesai'],
            ],
            'statusTiket' => ['selesai' => 24, 'proses' => 9, 'menunggu' => 6, 'kritis' => 3],
            'penyebab' => $this->bagian(['Kabel FO putus' => 18, 'Perangkat rusak' => 11, 'Listrik padam' => 8, 'Konfigurasi' => 5]),
            'aktivitas' => [
                ['segitiga', 'bahaya', 'insiden', 'Link FO Bandung putus', 'Sebanyak 46 pelanggan corporate terdampak, tim sudah menuju lokasi.', '12 menit yang lalu'],
                ['tiket', '', 'tiket', 'Tiket baru dari Gudang Karawang', 'Pelanggan melaporkan bandwidth lebih rendah dari paketnya.', '38 menit yang lalu'],
                ['centang', 'baik', 'selesai', 'Gangguan Perumahan Kenanga selesai', 'Sambungan kabel sudah diperbaiki dan redaman kembali normal.', '1 jam yang lalu'],
                ['kalender-jam', '', 'tiket', 'Maintenance core router dijadwalkan', 'Pengerjaan malam hari, perkiraan selesai dalam dua jam.', '3 jam yang lalu'],
                ['segitiga', 'bahaya', 'insiden', 'Gangguan OLT Cluster Anggrek', 'Port uplink tidak stabil, sedang dipantau.', '4 jam yang lalu'],
                ['centang', 'baik', 'selesai', 'Konfigurasi VLAN diperbaiki', 'Akses kantor pusat lantai 3 sudah normal.', '6 jam yang lalu'],
            ],
            'peta' => collect(range(6, 0))->map(fn ($h) => [
                'hari' => $jam->subDays($h)->translatedFormat('D j'),
                'jam' => collect(range(0, 23))->map(fn ($j) => $h === 0 && $j > $jam->hour
                    ? null : [0, 0, 0, 1, 0, 0, 2, 0, 0, 0, 1, 0, 0, 5, 0, 0, 0][($h * 24 + $j * 7) % 17])->all(),
            ])->all(),
            'wilayah' => [
                'label' => ['Bekasi', 'Depok', 'Bandung', 'Bogor', 'Tangerang', 'Jakarta', 'Karawang', 'Cikarang'],
                'kini' => [44, 41, 38, 27, 19, 13, 11, 7],
            ],
        ];
    }

    /**
     * Menghitung letak setiap bagian di grafik donat (satu putaran = 100).
     *
     * @param  array<string, int>  $jumlah
     */
    private function bagian(array $jumlah): array
    {
        $total = max(1, array_sum($jumlah));
        $awal = 0;
        $hasil = [];

        foreach ($jumlah as $label => $n) {
            $persen = $n / $total * 100;
            // Ada celah kecil antarbagian.
            $hasil[] = ['label' => $label, 'jumlah' => $n, 'persen' => $persen, 'panjang' => round(max($persen - 1, 0.5), 2), 'awal' => round($awal, 2)];
            $awal += $persen;
        }

        return $hasil;
    }
}
