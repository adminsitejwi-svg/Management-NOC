<?php

namespace App\Services\Dude;

/**
 * Mengubah objek mentah dude.db menjadi data untuk halaman The Dude.
 * Arti kunci mengikuti urutan nama kolom di program The Dude 7.25.
 * Username, password, community SNMP, dan custom field device sengaja tidak ikut disalin.
 */
class Susunan
{
    private const JENIS = 0xFF0001;

    private const NAMA = 0xFE0010;

    private const KOSONG = 0xFFFFFFFF;

    /** @var array<int, array<int, array<int, mixed>>> jenis => id => objek */
    private array $o = [];

    /** @param array<int, array<int, mixed>> $objek */
    public function __construct(array $objek)
    {
        foreach ($objek as $id => $x) {
            $this->o[$x[self::JENIS][0] ?? 0][$id] = $x;
        }
    }

    /** Susunan yang jarang berubah: peta, device, layanan, dan daftar di Contents. */
    public function struktur(): array
    {
        $server = array_values($this->o[3] ?? [])[0] ?? [];
        $gambar = array_map(fn ($x) => $this->teks($x), $this->o[5] ?? []);

        return [
            'atur' => [
                'jeda' => $server[0x100FAC] ?? 30, 'batas' => $server[0x100FAD] ?? 10, 'gagal' => $server[0x100FAE] ?? 5,
                'garis' => $server[0x100FE2] ?? 4,
            ],
            'peta' => $this->petakan(10, fn ($x) => [
                'n' => $this->teks($x),
                'latar' => self::warna($x[0x1061D3]),
                'gambar' => $gambar[$x[0x1061AA]] ?? null,
                'ubin' => $x[0x1061AC],
                'w' => array_map(fn ($k) => self::warna($x[$k]), ['up' => 0x1061D4, 'sebagian' => 0x1061D5, 'down' => 0x1061D6, 'tak' => 0x1061D7, 'ack' => 0x1061D8,
                    'jaringan' => 0x1061D9, 'garis' => 0x1061E0, 'labelGaris' => 0x1061E1]),
                'label' => $this->teks($x, 0x1061E4), 'labelJaringan' => $this->teks($x, 0x1061E7), 'labelPeta' => $this->teks($x, 0x1061EA),
                'bentuk' => [$x[0x1061E5], $x[0x1061E8], $x[0x1061EB], $x[0x1061ED]],
            ]),
            'item' => $this->item($gambar),
            'device' => $this->petakan(15, fn ($x) => array_filter([
                'n' => $this->teks($x),
                'ip' => array_map(fn ($a) => implode('.', unpack('C4', pack('V', $a))), $x[0x101F40]),
                'dns' => array_map(self::utf8(...), $x[0x101F41]),
                'mac' => array_map(fn ($m) => strtoupper(implode(':', str_split(bin2hex($m), 2))), $x[0x101F44] === '' ? [] : str_split($x[0x101F44], 6)),
                'j' => $x[0x101F4C] === self::KOSONG ? null : $x[0x101F4C],
                'snmp' => $x[0x101F4E] === self::KOSONG ? null : $x[0x101F4E],
                'ros' => $x[0x101F4A],
                'mati' => ! $x[0x101F51],
                'induk' => $x[0x101F57],
            ])),
            'jenis' => $this->petakan(14, fn ($x) => ['n' => $this->teks($x), 'ikon' => $gambar[$x[0x102713]] ?? null, 'skala' => $x[0x102714]]),
            // [device, probe, aktif]
            'layanan' => $this->petakan(17, fn ($x) => [$x[0x102EE1], $x[0x102EE3], $x[0x102EE0] ? 1 : 0]),
            'probe' => $this->petakan(13, fn ($x) => [$this->teks($x), $x[0x1036B0], $x[0x1036B2]]),
            'jaringan' => $this->petakan(16, fn ($x) => [$this->teks($x), array_map(self::utf8(...), array_map(strval(...), $x[0x102AF8])), $x[0x102AF9]]),
            // [peta, tipe]
            'tautan' => $this->petakan(31, fn ($x) => [$x[0x1055F4], $x[0x1055F6]]),
            'tipeTautan' => $this->petakan(34, fn ($x) => [$this->teks($x), $x[0x1059D8], $x[0x1059D9], $x[0x1059DA], $x[0x1059DB]]),
            'notifikasi' => $this->petakan(24, fn ($x) => [$this->teks($x), $x[0x103E81], $x[0x103E80] ? 1 : 0]),
            'fungsi' => $this->petakan(57, fn ($x) => [$this->teks($x), $this->teks($x, 0x10CB21), $this->teks($x, 0x10CB22)]),
            'alat' => $this->petakan(4, fn ($x) => [$this->teks($x)]),
            'berkas' => $this->petakan(5, fn ($x) => [$this->teks($x), $x[0x10697A]]),
            'panel' => $this->petakan(59, fn ($x) => [$this->teks($x)]),
            'snmp' => $this->petakan(58, fn ($x) => [$this->teks($x), $x[0x113C68], $x[0x113C6A]]),
            'catatan' => $this->catatan(),
        ];
    }

    /**
     * Yang sering berubah: id layanan => [status, sejak kapan]. Status: 0 unknown, 1 up, 2 down, 3 acked, 4 unstable.
     *
     * @return array<int, array{int, int}>
     */
    public function status(): array
    {
        return array_map(fn ($x) => [$x[0x102EED], $x[0x102EEF]], $this->o[17] ?? []);
    }

    /** @return array<int, int> id layanan => sumber data grafiknya */
    public function sumberGrafik(): array
    {
        return array_map(fn ($x) => $x[0x102EEC], $this->o[17] ?? []);
    }

    /**
     * @param  array<int, string>  $gambar
     * @return array<int, list<array<string, mixed>>> id peta => isinya; t: 0 device, 1 jaringan, 2 sub peta, 3 teks, 4 garis
     */
    private function item(array $gambar): array
    {
        $hasil = [];
        foreach ($this->o[74] ?? [] as $id => $x) {
            if ($x[0x105DC2] === 1) {
                $isi = ['i' => $id, 't' => 4, 'a' => $x[0x105DDB], 'b' => $x[0x105DDC], 'l' => $x[0x105DDD], 'tebal' => $x[0x105DDE] ? $x[0x105DDF] : null];
            } else {
                $huruf = str_pad($x[0x105DD8], 60, "\0");
                $isi = [
                    'i' => $id, 't' => $x[0x105DC3],
                    'x' => self::tanda($x[0x105DC5]), 'y' => self::tanda($x[0x105DC6]),
                    'o' => $x[0x105DC4] === self::KOSONG ? null : $x[0x105DC4],
                    // Teks bebas selalu memakai labelnya sendiri; yang lain mengikuti peta kecuali diatur khusus.
                    'n' => $x[0x105DCD] || $x[0x105DC3] === 3 ? $this->teks($x) : null,
                    'bentuk' => $x[0x105DCE] ? $x[0x105DD7] : null,
                    'ikon' => $x[0x105DD0] ? ($gambar[$x[0x105DD9]] ?? null) : null,
                    'skala' => $x[0x105DD1] ? $x[0x105DDA] : null,
                    // [tinggi, tebal, miring]
                    'huruf' => $x[0x105DCF] ? [abs(self::tanda(unpack('V', $huruf)[1])), unpack('V', $huruf, 16)[1] >= 600 ? 1 : 0, ord($huruf[20]) ? 1 : 0] : null,
                    'w' => array_filter([
                        'up' => $x[0x105DC8] ? self::warna($x[0x105DD2]) : null, 'sebagian' => $x[0x105DC9] ? self::warna($x[0x105DD3]) : null,
                        'down' => $x[0x105DCA] ? self::warna($x[0x105DD4]) : null, 'tak' => $x[0x105DCB] ? self::warna($x[0x105DD5]) : null,
                        'ack' => $x[0x105DCC] ? self::warna($x[0x105DD6]) : null,
                    ]),
                ];
            }
            $hasil[$x[0x105DC0]][] = array_filter($isi, fn ($v) => $v !== null && $v !== []);
        }

        return $hasil;
    }

    /** @return array<int, list<array{int, string}>> id objek => catatan [waktu, isi] */
    private function catatan(): array
    {
        $hasil = [];
        foreach ($this->o[9] ?? [] as $x) {
            $hasil[$x[0x105208]][] = [$x[0x105209], $this->teks($x)];
        }

        return $hasil;
    }

    /** @param callable(array<int, mixed>): array<mixed> $ubah */
    private function petakan(int $jenis, callable $ubah): array
    {
        return array_map($ubah, $this->o[$jenis] ?? []);
    }

    /** @param array<int, mixed> $x */
    private function teks(array $x, int $kunci = self::NAMA): string
    {
        return self::utf8((string) ($x[$kunci] ?? ''));
    }

    private static function utf8(string $s): string
    {
        return str_replace("\r", '', mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252'));
    }

    /** Warna Windows disimpan terbalik: biru, hijau, merah. */
    private static function warna(int $w): string
    {
        return sprintf('#%02x%02x%02x', $w & 255, ($w >> 8) & 255, ($w >> 16) & 255);
    }

    private static function tanda(int $n): int
    {
        return $n >= 0x80000000 ? $n - 0x100000000 : $n;
    }
}
