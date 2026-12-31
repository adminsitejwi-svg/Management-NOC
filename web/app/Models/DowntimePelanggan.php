<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** Satu gangguan pelanggan (Downtime All Customer). Waktu disimpan apa adanya dalam WIB. */
class DowntimePelanggan extends Model
{
    public const ZONA = 'Asia/Jakarta';

    protected $table = 'd_downtime_pelanggan';

    protected $fillable = ['segmen', 'client', 'vendor', 'start_time', 'finish_time', 'jenis_layanan', 'problem', 'action', 'note', 'solver', 'backup_start', 'backup_finish'];

    /** Durasi selalu mengikuti waktu mulai dan selesai, tidak pernah diisi tangan. */
    protected static function booted(): void
    {
        static::saving(function (self $d) {
            $d->durasi_menit = self::menit($d->start_time, $d->finish_time);
            $d->backup_durasi_menit = self::menit($d->backup_start, $d->backup_finish);
        });
    }

    private static function menit(?string $mulai, ?string $selesai): ?int
    {
        return $mulai && $selesai ? (int) CarbonImmutable::parse($mulai)->diffInMinutes(CarbonImmutable::parse($selesai)) : null;
    }

    /** Hanya Corporate yang punya kolom Vendor. */
    protected function pakaiVendor(): bool
    {
        return $this->segmen === 'corporate';
    }

    /** Isi satu baris tabel, urut seperti kolom di downtime/index.blade.php: t = tulisan, u = nilai untuk mengurutkan. */
    public function barisTabel(): array
    {
        $teks = fn (?string $s) => ['t' => $s ?: '-', 'u' => (string) $s];
        $waktu = fn (?string $w) => ['t' => $w ? CarbonImmutable::parse($w)->format('d/m/Y H:i') : '-', 'u' => (string) $w];
        $angka = fn (int $n) => ['t' => (string) $n, 'u' => $n];

        return [
            'id' => $this->id,
            'isi' => [
                $teks($this->client), ...($this->pakaiVendor() ? [$teks($this->vendor)] : []), $waktu($this->start_time), $waktu($this->finish_time), $angka(intdiv($this->durasi_menit, 60)), $angka($this->durasi_menit % 60),
                $teks($this->jenis_layanan), $teks($this->problem), $teks($this->action), $teks($this->note), $teks($this->solver),
                $waktu($this->backup_start), $waktu($this->backup_finish), ['t' => $this->durasiBackup(), 'u' => $this->backup_durasi_menit ?? ''],
            ],
            'dibuat' => $this->created_at?->timezone(self::ZONA)->format('d/m/Y H:i'),
        ];
    }

    /** Lama gangguan ini, lihat lama(). */
    public function durasi(): string
    {
        return self::lama($this->durasi_menit);
    }

    /** Untuk Dashboard dan laporan analitik: "28 menit", "2 jam 15 menit", "3 hari 4 jam". */
    public static function lama(int $total): string
    {
        [$hari, $jam, $menit] = [intdiv($total, 1440), intdiv($total % 1440, 60), $total % 60];
        $bagian = $hari ? ['hari' => $hari, 'jam' => $jam] : ['jam' => $jam, 'menit' => $menit];

        return collect($bagian)->filter()->map(fn (int $n, string $satuan) => "{$n} ".__($satuan))->implode(' ') ?: '0 '.__('menit');
    }

    /** "2 jam 15 menit"; tanpa backup = "-". */
    public function durasiBackup(): string
    {
        return $this->backup_durasi_menit === null ? '-' : __(':j jam :m menit', ['j' => intdiv($this->backup_durasi_menit, 60), 'm' => $this->backup_durasi_menit % 60]);
    }
}
