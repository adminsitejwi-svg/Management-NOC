<?php

namespace App\Services\Dude;

use Closure;
use UnexpectedValueException;

/**
 * Membaca tabel SQLite halaman demi halaman, jadi dude.db (160 MB lebih) tidak perlu disalin utuh.
 * Hanya tabel biasa dengan kunci integer; indeks dan WAL tidak dibaca (The Dude memindahkan WAL-nya tiap ±20 detik).
 */
class Basisdata
{
    private int $ukuran;

    /** @var array<string, int> nama tabel => halaman akar */
    private array $akar = [];

    /** @param Closure(list<int>, int): array<int, string> $ambil nomor halaman (mulai 1) dan ukurannya => isi */
    public function __construct(private Closure $ambil)
    {
        $kepala = ($this->ambil)([1], 512)[1] ?? '';
        if (! str_starts_with($kepala, "SQLite format 3\0")) {
            throw new UnexpectedValueException('dude.db bukan database SQLite.');
        }
        $ukuran = unpack('n', $kepala, 16)[1];
        $this->ukuran = $ukuran === 1 ? 65536 : $ukuran;
        foreach ($this->pohon(1, null) as [, $kolom]) {
            if ($kolom[0] === 'table') {
                $this->akar[$kolom[1]] = (int) $kolom[3];
            }
        }
    }

    /**
     * @param  list<array{int, int}>|null  $rentang  hanya kunci di dalam salah satu rentang ini; null = semua
     * @return iterable<array{int, list<mixed>}> [kunci, isi kolom]
     */
    public function baris(string $tabel, ?array $rentang = null): iterable
    {
        if (! isset($this->akar[$tabel])) {
            throw new UnexpectedValueException("Tabel {$tabel} tidak ada di dude.db.");
        }

        return $this->pohon($this->akar[$tabel], $rentang);
    }

    private function pohon(int $akar, ?array $rentang): iterable
    {
        if ($rentang !== null) {
            sort($rentang);
        }
        $lapis = [[$akar, PHP_INT_MIN, PHP_INT_MAX]];
        for ($dalam = 0; $lapis !== []; $dalam++) {
            if ($dalam > 20) {
                throw new UnexpectedValueException('Susunan dude.db rusak.');
            }
            $isi = $this->halaman(array_column($lapis, 0));
            $berikut = [];
            foreach ($lapis as [$no, $bawah, $atas]) {
                $b = $isi[$no];
                $o = $no === 1 ? 100 : 0;
                $jumlah = unpack('n', $b, $o + 3)[1];
                $jenis = ord($b[$o]);
                if ($jenis === 0x05) {
                    foreach ($jumlah ? unpack("n{$jumlah}", $b, $o + 12) : [] as $p) {
                        $anak = unpack('N', $b, $p)[1];
                        $p += 4;
                        $kunci = self::varint($b, $p);
                        if (self::kena($rentang, $bawah, $kunci)) {
                            $berikut[] = [$anak, $bawah, $kunci];
                        }
                        $bawah = $kunci;
                    }
                    if (self::kena($rentang, $bawah, $atas)) {
                        $berikut[] = [unpack('N', $b, $o + 8)[1], $bawah, $atas];
                    }
                } elseif ($jenis === 0x0D) {
                    foreach ($jumlah ? unpack("n{$jumlah}", $b, $o + 8) : [] as $p) {
                        $panjang = self::varint($b, $p);
                        $kunci = self::varint($b, $p);
                        if (self::kena($rentang, $kunci, $kunci)) {
                            yield [$kunci, self::kolom($this->muatan($b, $p, $panjang))];
                        }
                    }
                } else {
                    // Halaman sedang ditulis server saat dibaca; pemanggil mengulang.
                    throw new UnexpectedValueException('Halaman dude.db tidak terduga.');
                }
            }
            $lapis = $berikut;
        }
    }

    /** @param list<int> $nomor */
    private function halaman(array $nomor): array
    {
        $isi = ($this->ambil)($nomor, $this->ukuran);
        foreach ($nomor as $n) {
            if (strlen($isi[$n] ?? '') !== $this->ukuran) {
                throw new UnexpectedValueException('Halaman dude.db tidak terbaca utuh.');
            }
        }

        return $isi;
    }

    /** Isi baris yang panjang bersambung ke halaman lain. */
    private function muatan(string $b, int $p, int $panjang): string
    {
        $maks = $this->ukuran - 35;
        if ($panjang <= $maks) {
            return substr($b, $p, $panjang);
        }
        $min = intdiv(($this->ukuran - 12) * 32, 255) - 23;
        $sini = $min + ($panjang - $min) % ($this->ukuran - 4);
        $sini = $sini <= $maks ? $sini : $min;
        $isi = substr($b, $p, $sini);
        $lanjut = unpack('N', $b, $p + $sini)[1];
        while ($lanjut !== 0 && strlen($isi) < $panjang) {
            $h = $this->halaman([$lanjut])[$lanjut];
            $isi .= substr($h, 4, $panjang - strlen($isi));
            $lanjut = unpack('N', $h)[1];
        }

        return $isi;
    }

    /** @return list<mixed> */
    private static function kolom(string $m): array
    {
        $p = 0;
        $kepala = self::varint($m, $p);
        $jenis = [];
        while ($p < $kepala) {
            $jenis[] = self::varint($m, $p);
        }
        $p = $kepala;
        $hasil = [];
        foreach ($jenis as $j) {
            $l = match (true) {
                $j === 0, $j === 8, $j === 9 => 0,
                $j <= 4 => $j,
                $j === 5 => 6,
                $j === 6, $j === 7 => 8,
                default => intdiv($j - 12, 2),
            };
            $x = substr($m, $p, $l);
            if (strlen($x) !== $l) {
                throw new UnexpectedValueException('Baris dude.db terpotong.');
            }
            $p += $l;
            $hasil[] = match (true) {
                $j === 0 => null,
                $j === 8, $j === 9 => $j - 8,
                $j === 7 => unpack('E', $x)[1],
                $j <= 6 => self::bilangan($x),
                default => $x,
            };
        }

        return $hasil;
    }

    private static function bilangan(string $x): int
    {
        return unpack('J', str_pad($x, 8, ord($x[0]) & 0x80 ? "\xFF" : "\0", STR_PAD_LEFT))[1];
    }

    private static function varint(string $b, int &$p): int
    {
        $v = 0;
        for ($i = 0; $i < 9; $i++) {
            if (! isset($b[$p])) {
                throw new UnexpectedValueException('Halaman dude.db rusak.');
            }
            $x = ord($b[$p++]);
            if ($i === 8) {
                return ($v << 8) | $x;
            }
            $v = ($v << 7) | ($x & 0x7F);
            if ($x < 0x80) {
                break;
            }
        }

        return $v;
    }

    private static function kena(?array $rentang, int $dari, int $sampai): bool
    {
        if ($rentang === null) {
            return true;
        }
        // Rentang sudah urut; cari yang pertama berakhir di $dari atau sesudahnya.
        $a = 0;
        $z = count($rentang);
        while ($a < $z) {
            $t = ($a + $z) >> 1;
            $rentang[$t][1] < $dari ? $a = $t + 1 : $z = $t;
        }

        return isset($rentang[$a]) && $rentang[$a][0] <= $sampai;
    }
}
