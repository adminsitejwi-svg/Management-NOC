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

        return [
            'ringkasan' => [
                ['ikon' => 'orang', 'nilai' => '1.284', 'nama' => 'Pelanggan aktif'],
                ['ikon' => 'tiket', 'nilai' => '8', 'nama' => 'Tiket hari ini'],
            ],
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
