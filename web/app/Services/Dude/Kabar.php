<?php

namespace App\Services\Dude;

use App\Services\Pemantauan\Waktu;
use App\Services\Telegram;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Mengabarkan device yang down dan yang pulih ke Telegram. Yang sudah dikabarkan dicatat di telegram.json. */
class Kabar
{
    /** Device per pesan; batas Telegram 4096 huruf. */
    private const BANYAK = 25;

    /** Server The Dude dikabarkan putus setelah selama ini (detik). */
    private const PUTUS = 300;

    /** Setelah pengiriman gagal, dicoba lagi setelah selama ini (detik). */
    private const ULANG = 10;

    /** Pesan untuk tujuan yang gagal dibuang setelah selama ini (detik). */
    private const BASI = 3600;

    /** @var array<int, array{k: string, sejak: int, pulih: int, n: string, ip: string, peta: string}>|null */
    private ?array $keadaan = null;

    private int $cobaLagi = 0;

    private int $antreanLagi = 0;

    /** Dipanggil tiap putaran; $berubah = salinan datanya baru saja diperbarui. */
    public function periksa(bool $berubah): void
    {
        if (! Telegram::aktif()) {
            return;
        }
        $this->antrean();
        if ($berubah || $this->keadaan === null) {
            $this->keadaan = self::keadaan(Simpanan::data('struktur.json'), Simpanan::data('status.json'));
        }
        // Salinan kosong bukan berarti semua device pulih.
        if ($this->keadaan === [] || self::kini() < $this->cobaLagi) {
            return;
        }
        $this->aman(function () {
            $catatan = Simpanan::data('telegram.json');
            if (! isset($catatan['down'])) {
                $this->mulai();

                return;
            }
            if ($catatan['putus'] ?? null) {
                if ($catatan['putusTerkirim'] ?? false) {
                    $this->kirim("🟢 <b>SERVER THE DUDE TERHUBUNG LAGI</b>\nTerputus selama ".self::lama(self::kini() - $catatan['putus']));
                }
                $catatan['putus'] = null;
                $catatan['putusTerkirim'] = false;
                self::catat($catatan);
            }
            $this->kabarkan($catatan);
        });
    }

    /** Dipanggil saat server The Dude tidak bisa dibaca: tanpa kabar ini, bot yang diam terlihat seperti semua device normal. */
    public function putus(): void
    {
        if (! Telegram::aktif() || self::kini() < $this->cobaLagi) {
            return;
        }
        $this->aman(function () {
            $catatan = Simpanan::data('telegram.json');
            $catatan['putus'] ??= self::kini();
            if (! ($catatan['putusTerkirim'] ?? false) && self::kini() - $catatan['putus'] >= self::PUTUS) {
                $this->kirim("⚠️ <b>SERVER THE DUDE TIDAK BISA DIHUBUNGI</b>\nSejak : ".self::jam($catatan['putus'])
                    ."\nSelama ini device yang down tidak bisa dikabarkan.");
                $catatan['putusTerkirim'] = true;
            }
            self::catat($catatan);
        });
    }

    /** Pertama kali: yang sudah down cukup dihitung, tidak dikirim satu per satu. */
    private function mulai(): void
    {
        $down = array_filter($this->keadaan, fn ($d) => $d['k'] === 'down');
        $this->kirim("✅ <b>NOTIFIKASI THE DUDE AKTIF</b>\nDipantau : ".count($this->keadaan).' device'
            ."\nSedang down : ".count($down).' device'
            ."\nMulai sekarang, device yang down atau pulih dikabarkan di sini.");
        self::catat(['down' => array_map(fn ($d) => $d['sejak'], $down)]);
    }

    /** @param array{down: array<int, int>, pulih?: array<int, int>} $catatan  waktu down yang sudah dikabarkan, dan waktu pulih yang belum */
    private function kabarkan(array $catatan): void
    {
        $down = $masih = $up = [];
        $pulih = $catatan['pulih'] ?? [];
        $ingat = (int) config('telegram.ingat', 0);
        $ingatLama = $catatan['ingat'] ?? null;
        // Pertama kali fitur ini aktif: device yang down sejak sebelum hari ini tidak diingatkan sama sekali,
        // dan yang down hari ini mulai diingatkan di jam penuh berikutnya, supaya tidak terkirim sekaligus.
        $awal = $ingat > 0 && $ingatLama === null;
        $hariIni = (int) Waktu::detik(Waktu::format('Y-m-d', self::kini()));
        if ($ingat > 0) {
            $catatan['ingat'] ??= [];
        }
        foreach ($this->keadaan as $id => $d) {
            $dikabarkan = $catatan['down'][$id] ?? null;
            // Setelah pulih, device bisa sempat unstable; yang dipakai adalah saat pertama kali tidak down lagi.
            if ($dikabarkan !== null && $d['k'] !== 'down' && $d['pulih'] > $dikabarkan) {
                $catatan['pulih'][$id] ??= $d['pulih'];
            } else {
                unset($catatan['pulih'][$id]);
            }
            if ($d['k'] === 'down' && $dikabarkan === null && self::kini() - $d['sejak'] >= config('telegram.tunda')) {
                $down[$d['peta']][$id] = $d;
            } elseif ($d['k'] === 'down' && $dikabarkan !== null && $ingat > 0) {
                $ke = intdiv(max(0, self::kini() - $d['sejak']), $ingat);
                $sudah = self::sudahDiingatkan($catatan['ingat'][$id] ?? null, $dikabarkan);
                if ($awal) {
                    $catatan['ingat'][$id] = [$dikabarkan, $d['sejak'] < $hariIni ? -1 : $ke];
                } elseif ($sudah !== -1 && $ke >= 1 && $ke > $sudah) {
                    $masih[$ke][$d['peta']][$id] = $d;
                }
            } elseif ($d['k'] === 'up' && $dikabarkan !== null) {
                $up[$d['peta']][$id] = ['down' => $dikabarkan, 'up' => $catatan['pulih'][$id] ?? max($d['sejak'], $dikabarkan)] + $d;
            }
        }
        // Device yang dihapus atau dimatikan di The Dude dilupakan tanpa kabar.
        $hilang = array_diff_key($catatan['down'], $this->keadaan);
        $catatan['down'] = array_diff_key($catatan['down'], $hilang);
        $catatan['pulih'] = array_diff_key($catatan['pulih'] ?? [], $hilang);
        if (isset($catatan['ingat'])) {
            // Hanya untuk device yang masih tercatat down.
            $catatan['ingat'] = array_intersect_key($catatan['ingat'], $catatan['down']);
        }
        if ($hilang || $catatan['pulih'] !== $pulih || ($catatan['ingat'] ?? null) !== $ingatLama) {
            self::catat($catatan);
        }

        $kelompok = [];
        foreach ($down as $peta => $semua) {
            $kelompok[] = ['down', $peta, $semua, 0];
        }
        ksort($masih);
        foreach ($masih as $ke => $perPeta) {
            foreach ($perPeta as $peta => $semua) {
                $kelompok[] = ['masih', $peta, $semua, $ke];
            }
        }
        foreach ($up as $peta => $semua) {
            $kelompok[] = ['up', $peta, $semua, 0];
        }
        foreach ($kelompok as [$jenis, $peta, $semua, $ke]) {
            // Satu toko bisa tercatat beberapa kali di satu map The Dude (nama dan IP sama): ditulis sekali saja, yang paling awal down.
            $kembar = [];
            uasort($semua, fn ($a, $b) => $a['sejak'] <=> $b['sejak']);
            foreach ($semua as $id => $d) {
                $kembar[mb_strtolower(trim($d['n'])).'|'.$d['ip']][$id] = $d;
            }
            foreach (array_chunk($kembar, self::BANYAK, true) as $potong) {
                $isi = array_replace(...array_values($potong));
                $tampil = array_map(fn ($sama) => reset($sama), $potong);
                $this->kirim(self::pesan((string) $peta, $tampil, $jenis, $ke * $ingat));
                // Dicatat per pesan, jadi kalau pesan berikutnya gagal, yang ini tidak terkirim ulang.
                foreach ($isi as $id => $d) {
                    if ($jenis === 'down') {
                        $catatan['down'][$id] = $d['sejak'];
                        // DOWN yang baru terkirim setelah lewat 1 jam sudah menyebut lamanya; pengingat berikutnya di jam penuh berikutnya.
                        if ($ingat > 0) {
                            $catatan['ingat'][$id] = [$d['sejak'], intdiv(max(0, self::kini() - $d['sejak']), $ingat)];
                        }
                    } elseif ($jenis === 'masih') {
                        $catatan['ingat'][$id] = [$catatan['down'][$id], $ke];
                    } else {
                        unset($catatan['down'][$id], $catatan['pulih'][$id], $catatan['ingat'][$id]);
                    }
                }
                self::catat($catatan);
            }
        }
    }

    /**
     * @param  array{0: int, 1: int}|int|null  $catatan  [waktu down yang dikabarkan, jam ke berapa sudah diingatkan]; -1 = tidak diingatkan
     */
    private static function sudahDiingatkan(mixed $catatan, int $dikabarkan): int
    {
        if (is_int($catatan)) {
            // Bentuk lama (sekali di 1 jam).
            return $catatan === $dikabarkan ? 1 : 0;
        }

        return is_array($catatan) && ($catatan[0] ?? null) === $dikabarkan ? (int) ($catatan[1] ?? 0) : 0;
    }

    /**
     * @param  array<int, array<string, mixed>>  $isi
     * @param  'down'|'masih'|'up'  $jenis
     * @param  int  $lewat  untuk "masih": sudah berapa lama (detik, kelipatan batas pengingat), ditulis di judul
     */
    private static function pesan(string $peta, array $isi, string $jenis, int $lewat = 0): string
    {
        $down = $jenis !== 'up';
        // Pesan down selalu merah; banyaknya 🔴 = jam down (permintaan user): 1 jam 1, 2 jam 2, 3 jam atau lebih 3.
        $lama = $jenis === 'masih' && count($isi) > 1 ? $lewat : max(array_map(fn ($d) => self::kini() - $d['sejak'], $isi) ?: [0]);
        $merah = str_repeat('🔴', max(1, min(3, intdiv(max(0, $lama), 3600))));
        $judul = ['down' => [$merah, 'DOWN'], 'masih' => [$merah, 'MASIH DOWN '.mb_strtoupper(self::jamSaja($lewat))], 'up' => ['🟢', 'UP KEMBALI']][$jenis];
        $peta = e(mb_strimwidth($peta, 0, 80, '…'));
        $nama = fn (array $d) => e(mb_strimwidth($d['n'], 0, 80, '…'));
        if (count($isi) === 1) {
            $d = reset($isi);
            // Satu device: judul memakai lama down sebenarnya ("MASIH DOWN 3 JAM 24 MENIT"), bukan jam bulat.
            if ($jenis === 'masih') {
                $judul[1] = 'MASIH DOWN '.mb_strtoupper(self::durasi(self::kini() - $d['sejak']));
            }

            return implode("\n", [
                "{$judul[0]} <b>{$judul[1]}</b>",
                'Device : <b>'.$nama($d).'</b>',
                'IP : '.e($d['ip'] ?: '-'),
                'Map : '.$peta,
                ...($down ? ['Down : '.self::jam($d['sejak']), 'Durasi down : '.self::durasi(self::kini() - $d['sejak'])]
                    : ['Down : '.self::jam($d['down']), 'Up : '.self::jam($d['up']), 'Lama down : '.self::durasi($d['up'] - $d['down'])]),
            ]);
        }
        $baris = array_map(fn ($d) => '• <b>'.$nama($d).'</b>'.($d['ip'] ? ' ('.e($d['ip']).')' : '')
            .' - '.($down ? 'down '.self::singkat($d['sejak']).' ('.self::durasi(self::kini() - $d['sejak']).')'
                : 'down '.self::singkat($d['down']).', up '.self::singkat($d['up']).' ('.self::durasi($d['up'] - $d['down']).')'), $isi);

        return "{$judul[0]} <b>".count($isi)." DEVICE {$judul[1]}</b>\nMap : ".$peta."\n\n".implode("\n", $baris);
    }

    /**
     * Aturannya sama dengan halaman The Dude (dude-data.js): down kalau semua layanannya down.
     *
     * @return array<int, array{k: string, sejak: int, pulih: int, n: string, ip: string, peta: string}> hanya device yang ada di peta
     */
    public static function keadaan(array $struktur, array $status): array
    {
        $peta = $layanan = $hasil = [];
        // Map yang tidak dikabarkan ke Telegram (permintaan user: ALFAMART-THC). Device yang juga ada di map lain tetap dikabarkan untuk map itu.
        $kecuali = array_filter(array_map(fn ($n) => mb_strtolower(trim($n)), explode(',', (string) config('telegram.kecuali_map', ''))));
        foreach ($struktur['item'] ?? [] as $p => $isi) {
            $namaPeta = $struktur['peta'][$p]['n'] ?? '-';
            if (in_array(mb_strtolower(trim($namaPeta)), $kecuali, true)) {
                continue;
            }
            foreach ($isi as $i) {
                if ($i['t'] === 0 && isset($i['o'])) {
                    $peta[$i['o']][$namaPeta] = true;
                }
            }
        }
        foreach ($struktur['layanan'] ?? [] as $id => [$device, , $aktif]) {
            if ($aktif && ($status[$id][0] ?? 0) !== 0) {
                $layanan[$device][] = $status[$id];
            }
        }
        foreach ($struktur['device'] ?? [] as $id => $d) {
            if (! isset($peta[$id]) || ($d['mati'] ?? false)) {
                continue;
            }
            $kode = array_column($layanan[$id] ?? [], 0);
            $waktu = array_column($layanan[$id] ?? [], 1);
            $k = match (array_unique($kode)) {
                [] => 'tak', [2] => 'down', [1] => 'up', default => 'lain',
            };
            $hasil[$id] = [
                'k' => $k, 'sejak' => $waktu ? max($waktu) : 0,
                // Kapan layanan pertama yang tidak down berubah keadaan.
                'pulih' => min(array_map(fn ($s) => $s[1], array_filter($layanan[$id] ?? [], fn ($s) => $s[0] !== 2)) ?: [0]),
                'n' => trim($d['n'] ?? '') ?: '(tanpa nama)',
                'ip' => implode(', ', array_slice($d['ip'] ?? [], 0, 3)), 'peta' => implode(', ', array_keys($peta[$id])),
            ];
        }

        return $hasil;
    }

    /** Tujuan yang gagal masuk antrean, supaya tujuan lain tidak menerima pesan yang sama dua kali. */
    private function kirim(string $isi): void
    {
        $gagal = Telegram::kirim($isi);
        if ($gagal) {
            $antrean = Simpanan::data('telegram-antrean.json');
            foreach ($gagal as $chat) {
                $antrean[] = [$chat, $isi, self::kini()];
            }
            self::simpanAntrean($antrean);
        }
    }

    private function antrean(): void
    {
        if (self::kini() < $this->antreanLagi || ! $antrean = Simpanan::data('telegram-antrean.json')) {
            return;
        }
        $sisa = $macet = [];
        foreach ($antrean as [$chat, $isi, $waktu]) {
            if (self::kini() - $waktu > self::BASI || ! in_array($chat, Telegram::tujuan(), true)) {
                continue;
            }
            // Satu gagal, sisanya untuk tujuan itu menunggu, supaya urutannya tetap.
            if (isset($macet[$chat])) {
                $sisa[] = [$chat, $isi, $waktu];

                continue;
            }
            try {
                Telegram::kirim($isi, [$chat]);
            } catch (Throwable) {
                $macet[$chat] = true;
                $sisa[] = [$chat, $isi, $waktu];
            }
        }
        self::simpanAntrean($sisa);
        $this->antreanLagi = self::kini() + self::ULANG;
    }

    private static function simpanAntrean(array $antrean): void
    {
        Simpanan::tulis('telegram-antrean.json', Simpanan::json($antrean));
    }

    /** Telegram yang gagal tidak boleh menghentikan salinan data untuk halaman web. */
    private function aman(callable $kerja): void
    {
        try {
            $kerja();
        } catch (Throwable $e) {
            $this->cobaLagi = self::kini() + self::ULANG;
            Log::warning('Notifikasi The Dude: '.$e->getMessage());
        }
    }

    private static function catat(array $catatan): void
    {
        Simpanan::tulis('telegram.json', Simpanan::json($catatan));
    }

    private static function kini(): int
    {
        return now()->getTimestamp();
    }

    private static function jam(int $detik): string
    {
        return Waktu::format('d/m/Y H:i:s', $detik).' WIB';
    }

    /** Tanggal hanya ditulis kalau bukan hari ini. */
    private static function singkat(int $detik): string
    {
        return Waktu::format(Waktu::format('Ymd', $detik) === Waktu::format('Ymd', self::kini()) ? 'H:i:s' : 'd/m H:i:s', $detik);
    }

    /** Jam penuh untuk judul "MASIH DOWN 2 JAM". */
    private static function jamSaja(int $detik): string
    {
        $jam = intdiv(max(0, $detik), 3600);

        return $jam > 0 ? "{$jam} jam" : 'kurang dari 1 jam';
    }

    /** Durasi device di pesan: "1 jam 23 menit 1 detik" (jam tidak dipecah ke hari); di bawah 1 jam "23 menit 1 detik", di bawah 1 menit "8 detik". */
    private static function durasi(int $detik): string
    {
        $detik = max(0, $detik);
        $jam = intdiv($detik, 3600);

        if ($detik < 60) {
            return "{$detik} detik";
        }

        return ($jam > 0 ? "{$jam} jam " : '').intdiv($detik % 3600, 60).' menit '.($detik % 60).' detik';
    }

    private static function lama(int $detik): string
    {
        $bagian = array_filter(['hari' => intdiv($detik, 86400), 'jam' => intdiv($detik % 86400, 3600), 'menit' => intdiv($detik % 3600, 60), 'detik' => $detik % 60]);

        return $bagian ? implode(' ', array_map(fn ($n, $s) => "{$n} {$s}", $bagian, array_keys($bagian))) : '0 detik';
    }
}
