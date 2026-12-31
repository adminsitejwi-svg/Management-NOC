<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Satu pengiriman perangkat (Device Delivery). Tanggal dalam WIB. */
class PengirimanPerangkat extends Model
{
    public const PERANGKAT = ['Router', 'ONT', 'Switch', 'SFP'];

    /** Dikirim sendiri, jadi boleh tanpa nomor resi. */
    public const INTERNAL = 'Kurir Internal';

    public const EKSPEDISI = ['JNE', 'J&T', self::INTERNAL];

    public const STATUS = ['Proses', 'Diterima', 'Pending'];

    /** Warna lencana status. */
    public const WARNA = ['Proses' => 'kuning', 'Diterima' => 'hijau', 'Pending' => 'merah'];

    /** Berkas bukti: kolom => [judul, ekstensi yang diterima]. */
    public const BUKTI = [
        'foto' => ['Bukti Foto', ['jpg', 'jpeg', 'png', 'webp']],
        'tanda_terima' => ['Bukti Tanda Terima', ['pdf', 'jpg', 'jpeg', 'png', 'webp']],
    ];

    public const ZONA = 'Asia/Jakarta';

    protected $table = 'd_pengiriman_perangkat';

    protected $fillable = ['nomor_resi', 'tanggal_kirim', 'pengirim', 'penerima', 'asal', 'tujuan', 'perangkat', 'ekspedisi', 'status', 'keterangan', 'foto', 'tanda_terima'];

    /**
     * Banyaknya pengiriman per bulan (Tanggal Kirim) dan status, untuk Dashboard.
     *
     * @return array<string, array<string, int>> ['2026-12' => ['Proses' => 3]], bulan terbaru dulu
     */
    public static function statusPerBulan(): array
    {
        $hasil = [];
        foreach (self::selectRaw('SUBSTR(tanggal_kirim, 1, 7) AS bulan, status, COUNT(*) AS jumlah')->groupBy('bulan', 'status')->orderByDesc('bulan')->toBase()->get() as $b) {
            $hasil[$b->bulan][$b->status] = (int) $b->jumlah;
        }

        return $hasil;
    }

    /**
     * Banyaknya pengiriman per jam selama 7 hari terakhir, untuk Dashboard. Memakai waktu datanya dicatat (WIB),
     * karena Tanggal Kirim tidak punya jam.
     *
     * @return list<array{hari: string, jam: list<int|null>}> null = jamnya belum berjalan
     */
    public static function perJam(): array
    {
        $kini = CarbonImmutable::now(self::ZONA);
        $awal = $kini->startOfDay()->subDays(6);
        $jumlah = self::where('created_at', '>=', $awal->setTimezone(config('app.timezone')))->get(['created_at'])
            ->countBy(fn (self $p) => $p->created_at->setTimezone(self::ZONA)->format('Y-m-d G'));

        return array_map(fn (int $h) => [
            'hari' => $awal->addDays($h)->locale(app()->getLocale())->translatedFormat('D j'),
            'jam' => array_map(fn (int $j) => $h === 6 && $j > $kini->hour ? null : $jumlah->get($awal->addDays($h)->format('Y-m-d')." {$j}", 0), range(0, 23)),
        ], range(0, 6));
    }

    /**
     * Semua pengiriman per tujuan, terbanyak dulu. Tujuan diketik manual, jadi beda huruf besar/kecil dan spasi dianggap sama;
     * selebihnya digabung menjadi "Lainnya" supaya grafiknya tetap terbaca.
     *
     * @return array<array-key, int>
     */
    public static function perTujuan(int $batas = 5): array
    {
        $semua = self::orderBy('id')->pluck('tujuan')->groupBy(fn (string $t) => Str::lower(Str::squish($t)))
            ->sortByDesc(fn ($g) => $g->count())->mapWithKeys(fn ($g) => [Str::squish($g->first()) => $g->count()]);
        $sisa = $semua->slice($batas)->sum();

        return $semua->take($batas)->all() + ($sisa ? [__('Lainnya') => $sisa] : []);
    }

    /** Sebutan di pesan: nomor resi, atau perangkat dan penerimanya kalau tanpa resi. */
    public function sebutan(): string
    {
        return $this->nomor_resi ?? "{$this->perangkat} - {$this->penerima}";
    }
}
