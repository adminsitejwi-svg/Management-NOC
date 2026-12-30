<?php

namespace App\Services;

use App\Models\DataCenter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Sinkron satu arah dev.jwi.id -> Management NOC: Data Rak DC, Data Center & Interkoneksi, dan Topologi.
 * Network Monitoring, NetMon ZTE, dan Analisis Trafik tidak ikut: perangkatnya diisi dan di-polling di sini.
 *
 * Data portal memakai id yang sama di sini (selalu di bawah BATAS); data yang dibuat di sini mulai dari BATAS dan tidak disentuh.
 * Baru di portal = ditambah, berubah = diperbarui, dihapus = ikut dihapus. Data lokal yang kuncinya sama (kode rak, kode interkoneksi, ...)
 * digabung ke data portal, bukan dobel.
 */
class Sinkron
{
    public const BATAS = 500_000_000;

    /** Batas satu kali jalan (detik); sisanya dilanjutkan sinkron berikutnya. */
    private const BATAS_DETIK = 240;

    /** Data Rak DC, dari induk ke anak: nama di API => [tabel, kolom unik, [tabel anak, kolom]]. Kolom unik terakhir adalah kodenya. */
    private const RAK = [
        'dc' => ['md_data_center_dc', ['kode_dc'], ['md_data_rak', 'data_center_id']],
        'rak' => ['md_data_rak', ['data_center_id', 'kode_rak'], ['md_data_perangkat', 'data_rak_id']],
        'perangkat' => ['md_data_perangkat', ['kode_perangkat'], null],
    ];

    /** Data Center & Interkoneksi, susunannya sama. Data Center-nya tanpa kode, jadi dikenali dari nama dan lokasi raknya. */
    private const INTERKONEKSI = [
        'lokasi_dc' => ['md_data_center', ['nama_dc', 'lokasi_rak'], ['d_interkoneksi', 'data_center_id']],
        'interkoneksi' => ['d_interkoneksi', ['kode_interkoneksi'], null],
    ];

    private float $selesai;

    /** Bentuk alamat portal yang terakhir menjawab. */
    private ?string $dasar = null;

    // ================= STATUS =================

    /** Alamat dan kuncinya terisi, dan tidak dimatikan lewat SINKRON_AKTIF=false. */
    public static function diatur(): bool
    {
        return config('sinkron.aktif') && config('sinkron.url') !== '' && strlen(config('sinkron.kunci')) >= 32;
    }

    /** Data portal sudah mulai masuk; sebelum itu semua halaman bekerja seperti biasa. */
    public static function aktif(): bool
    {
        return self::diatur() && DB::table('sinkron')->whereIn('kunci', ['aktif', 'berhasil'])->exists();
    }

    /** Data ini milik portal: diubah di dev.jwi.id, bukan di sini. */
    public static function milikPortal(int $id): bool
    {
        return $id > 0 && $id < self::BATAS && self::aktif();
    }

    /** id terkecil data yang dibuat di sini. */
    public static function idLokal(): int
    {
        return self::aktif() ? self::BATAS : 0;
    }

    public static function portal(): string
    {
        return (string) parse_url(config('sinkron.url'), PHP_URL_HOST);
    }

    public static function catatan(string $kunci): ?string
    {
        return DB::table('sinkron')->where('kunci', $kunci)->value('nilai');
    }

    private static function catat(string $kunci, string|int|null $nilai): void
    {
        DB::table('sinkron')->updateOrInsert(['kunci' => $kunci], ['nilai' => $nilai]);
    }

    private static function peta(string $kunci): array
    {
        return json_decode(self::catatan($kunci) ?? '[]', true) ?: [];
    }

    // ================= PROSES =================

    private static function kunci(): string
    {
        return 'sinkron_'.DB::getDatabaseName();
    }

    public static function ambilGiliran(): bool
    {
        return (int) DB::scalar('SELECT GET_LOCK(?, 0)', [self::kunci()]) === 1;
    }

    public static function lepasGiliran(): void
    {
        DB::scalar('SELECT RELEASE_LOCK(?)', [self::kunci()]);
    }

    public static function jatuhTempo(): bool
    {
        return self::diatur() && (int) self::catatan('mulai') + config('sinkron.menit') * 60 <= time();
    }

    /** Jalankan sebagai proses terpisah kalau sudah waktunya dan belum ada yang berjalan. */
    public static function bangunkan(bool $paksa = false): void
    {
        $php = config('pemantauan.php');
        if (! self::diatur() || DB::getDriverName() !== 'mysql' || PHP_OS_FAMILY !== 'Windows' || ! is_file($php)
            || ! ($paksa || self::jatuhTempo()) || (int) DB::scalar('SELECT IS_FREE_LOCK(?)', [self::kunci()]) !== 1) {
            return;
        }
        pclose(popen(sprintf('start "" /B "%s" "%s" sinkron:portal --paksa > NUL 2>&1', $php, base_path('artisan')), 'r'));
    }

    /** @param callable(string): void $tulis */
    public function jalankan(callable $tulis): bool
    {
        self::catat('mulai', time());
        $this->selesai = microtime(true) + self::BATAS_DETIK;

        try {
            $utama = $this->minta('utama');
            if (! isset($utama['dc'], $utama['topologi'])) {
                throw new RuntimeException('Jawaban portal tidak dikenali.');
            }
        } catch (Throwable $e) {
            $pesan = $e instanceof ConnectionException ? self::portal().' tidak bisa dihubungi. Periksa koneksi internet.' : Str::limit($e->getMessage(), 300);
            self::catat('galat', $pesan);
            $tulis('GAGAL: '.$pesan);

            return false;
        }

        self::catat('aktif', 1);

        $langkah = [
            'Data Rak DC' => fn () => $this->rak($utama),
            'Interkoneksi' => fn () => $this->interkoneksi($utama),
            'Topologi' => fn () => $this->topologi($utama['topologi']),
        ];
        $galat = [];
        foreach ($langkah as $nama => $jalankan) {
            try {
                $tulis($nama.': '.$jalankan());
            } catch (Throwable $e) {
                Log::error("Sinkron {$nama}: {$e->getMessage()}");
                $galat[] = $nama.': '.Str::limit($e->getMessage(), 160);
                $tulis("{$nama}: GAGAL {$e->getMessage()}");
            }
        }
        self::catat('berhasil', time());
        self::catat('galat', $galat ? implode(' | ', $galat) : null);

        return $galat === [];
    }

    private function habis(): bool
    {
        return microtime(true) >= $this->selesai;
    }

    private function kirim(string $bagian, array $isi = []): Response
    {
        // Pembaruan portal bisa mengubah bentuk alamatnya (dengan atau tanpa index.php), jadi 404 dicoba lagi dengan bentuk satunya.
        $dasar = $this->dasar ?? config('sinkron.url');
        foreach ([$dasar, self::bentukLain($dasar)] as $alamat) {
            $r = Http::withHeaders(['X-Sinkron-Kunci' => config('sinkron.kunci')])->connectTimeout(10)->timeout(60)->withoutRedirecting()
                ->retry(2, 1000, fn ($e) => ! $e instanceof RequestException || $e->response->status() !== 404, throw: false)
                ->get($alamat.'/sinkron-data/'.$bagian, $isi);
            if ($r->status() !== 404) {
                $this->dasar = $alamat;
                break;
            }
        }
        if (! $r->ok()) {
            throw new RuntimeException($r->status() === 404 ? 'API di portal belum terpasang atau kuncinya berbeda (404).' : "Portal menjawab HTTP {$r->status()}.");
        }

        return $r;
    }

    private static function bentukLain(string $alamat): string
    {
        return str_ends_with($alamat, '/index.php') ? substr($alamat, 0, -10) : $alamat.'/index.php';
    }

    private function minta(string $bagian, array $isi = []): array
    {
        return $this->kirim($bagian, $isi)->json() ?? throw new RuntimeException('Jawaban portal bukan JSON.');
    }

    /**
     * Baris dari API, hanya kolom yang juga ada di tabel lokal. null = tabelnya belum ada di portal.
     *
     * @return list<array<string, mixed>>|null
     */
    private function baris(array $isi, string $tabel): ?array
    {
        if ($isi['kolom'] === null) {
            return null;
        }
        $ada = array_flip(Schema::getColumnListing($tabel));

        return array_map(fn ($b) => array_intersect_key(array_combine($isi['kolom'], $b), $ada), $isi['baris']);
    }

    /** Portal tiba-tiba kosong lebih mungkin gangguan daripada semua datanya memang dihapus. */
    private function pastikanWajar(string $tabel, array $baru): void
    {
        if (! $baru && DB::table($tabel)->where('id', '<', self::BATAS)->count() > 3) {
            throw new RuntimeException("{$tabel} di portal kosong; data di sini tidak dihapus.");
        }
    }

    /**
     * Tambah yang baru dan ubah yang berbeda saja.
     *
     * @return array{0: int, 1: int} [ditambah, diubah]
     */
    private function simpan(string $tabel, array $baru): array
    {
        $lama = DB::table($tabel)->where('id', '<', self::BATAS)->get()->keyBy('id');
        $tambah = [];
        $ubah = 0;
        foreach ($baru as $b) {
            if (! $l = $lama[$b['id']] ?? null) {
                $tambah[] = $b;

                continue;
            }
            $beda = array_filter($b, fn ($v, $k) => ($v === null) !== ($l->$k === null) || (string) $v !== (string) $l->$k, ARRAY_FILTER_USE_BOTH);
            if ($beda) {
                DB::table($tabel)->where('id', $b['id'])->update($beda);
                $ubah++;
            }
        }
        foreach (array_chunk($tambah, 200) as $isi) {
            DB::table($tabel)->insert($isi);
        }

        return [count($tambah), $ubah];
    }

    // ================= LINK GDOC =================

    /** Link GDOC punya saklar sendiri, jadi tetap jalan walau SINKRON_AKTIF=false. */
    public static function gdocDiatur(): bool
    {
        return config('sinkron.link_gdoc') && config('sinkron.url') !== '' && strlen(config('sinkron.kunci')) >= 32;
    }

    public static function bangunkanGdoc(bool $paksa = false): void
    {
        $php = config('pemantauan.php');
        if (! self::gdocDiatur() || DB::getDriverName() !== 'mysql' || PHP_OS_FAMILY !== 'Windows' || ! is_file($php)
            || (! $paksa && (int) self::catatan('gdoc_mulai') + config('sinkron.menit') * 60 > time())) {
            return;
        }
        self::catat('gdoc_mulai', time());
        pclose(popen(sprintf('start "" /B "%s" "%s" sinkron:link-gdoc > NUL 2>&1', $php, base_path('artisan')), 'r'));
    }

    /** @param callable(string): void $tulis */
    public function linkGdoc(callable $tulis): bool
    {
        self::catat('gdoc_mulai', time());
        try {
            $hasil = $this->samakanGdoc($this->minta('link-gdoc'));
        } catch (Throwable $e) {
            $pesan = $e instanceof ConnectionException ? self::portal().' tidak bisa dihubungi. Periksa koneksi internet.' : Str::limit($e->getMessage(), 300);
            self::catat('gdoc_galat', $pesan);
            $tulis('Link GDOC: GAGAL '.$pesan);

            return false;
        }
        self::catat('gdoc_berhasil', time());
        self::catat('gdoc_galat', null);
        $tulis('Link GDOC: '.$hasil);

        return true;
    }

    private function samakanGdoc(array $isi): string
    {
        $tabel = ['judul' => 'md_link_gdoc_judul', 'subjudul' => 'md_link_gdoc_subjudul', 'link' => 'd_link_gdoc'];
        $baru = [];
        foreach ($tabel as $nama => $t) {
            $baru[$nama] = isset($isi[$nama]) ? $this->baris($isi[$nama], $t) : null;
            if ($baru[$nama] === null) {
                throw new RuntimeException('Tabel Link GDOC belum ada di portal.');
            }
            $this->pastikanWajar($t, $baru[$nama]);
        }
        $baru['link'] = array_filter($baru['link'], fn ($b) => preg_match('#^https?://#i', (string) $b['link']) === 1);

        return DB::transaction(function () use ($tabel, $baru) {
            $jumlah = [0, 0, 0];
            foreach ($tabel as $nama => $t) {
                [$tambah, $ubah] = $this->simpan($t, $baru[$nama]);
                $hapus = DB::table($t)->where('id', '<', self::BATAS)->pluck('id')->diff(array_column($baru[$nama], 'id'));
                foreach ($hapus->chunk(500) as $id) {
                    DB::table($t)->whereIn('id', $id)->delete();
                }
                $jumlah = [$jumlah[0] + $tambah, $jumlah[1] + $ubah, $jumlah[2] + $hapus->count()];
            }

            return vsprintf('%d ditambah, %d diubah, %d dihapus', $jumlah);
        });
    }

    // ================= DATA RAK DC =================

    private function rak(array $utama): string
    {
        return DB::transaction(function () use ($utama) {
            $hasil = $this->pohon(self::RAK, $utama);
            $this->kodeDcBaru();

            return $hasil;
        });
    }

    /** Samakan tabel induk dan anaknya dengan isi portal. $lewati = kolom yang diurus pemanggilnya. */
    private function pohon(array $daftar, array $utama, array $lewati = []): string
    {
        $baru = [];
        foreach ($daftar as $nama => [$tabel]) {
            $baru[$nama] = $this->baris($utama[$nama], $tabel);
            if ($baru[$nama] === null) {
                return 'belum ada di portal';
            }
            $this->pastikanWajar($tabel, $baru[$nama]);
            $baru[$nama] = array_map(fn ($b) => array_diff_key($b, array_flip($lewati)), $baru[$nama]);
        }

        return DB::transaction(function () use ($daftar, $baru) {
            $ganti = $hapus = $induk = [];
            foreach ($daftar as $nama => [$tabel, $unik, $anak]) {
                [$ganti[$nama], $hapus[$nama]] = $this->lepasKode($tabel, $unik, $anak, $baru[$nama], $induk);
                $induk = $anak ? [$anak[1], $ganti[$nama]] : [];
            }
            $tambah = $ubah = 0;
            foreach ($daftar as $nama => [$tabel, , $anak]) {
                [$a, $b] = $this->simpan($tabel, $baru[$nama]);
                $tambah += $a;
                $ubah += $b;
                foreach ($ganti[$nama] as $lokal => $portal) {
                    if ($anak) {
                        DB::table($anak[0])->where($anak[1], $lokal)->update([$anak[1] => $portal]);
                    }
                    $hapus[$nama][] = $lokal;
                }
            }
            foreach (array_reverse($daftar) as $nama => [$tabel]) {
                DB::table($tabel)->whereIn('id', $hapus[$nama])->delete();
            }

            return "{$tambah} ditambah, {$ubah} diubah, ".count(array_merge(...array_values($hapus))).' dihapus';
        });
    }

    /**
     * Kosongkan dulu kode (unik) yang akan dipakai data portal, supaya urutan penyimpanan tidak menabrak.
     *
     * @param  array{0?: string, 1?: array<int, int>}  $induk  [kolom induk, id induk lokal => id portal penggantinya]
     * @return array{0: array<int, int>, 1: list<int>} [id lokal => id portal penggantinya, id yang dihapus]
     */
    private function lepasKode(string $tabel, array $unik, ?array $anak, array $baru, array $induk): array
    {
        $kode = end($unik);
        $sidik = fn ($b) => mb_strtolower(implode("\0", array_map(fn ($k) => trim((string) data_get($b, $k)), $unik)));
        $portal = collect($baru)->keyBy('id');
        $pemakai = $portal->mapWithKeys(fn ($b) => [$sidik($b) => $b['id']]);
        $lepas = fn (int $id) => DB::table($tabel)->where('id', $id)->update([$kode => '~'.$id]);

        $ganti = $hapus = [];
        foreach (DB::table($tabel)->get() as $l) {
            $id = (int) $l->id;
            if ($induk) {
                $l->{$induk[0]} = $induk[1][$l->{$induk[0]}] ?? $l->{$induk[0]};
            }
            if ($id >= self::BATAS) {
                if ($sama = $pemakai[$sidik($l)] ?? null) {
                    $lepas($id);
                    // Kode DC dibuat otomatis, jadi kode yang sama belum tentu Data Center yang sama: dicocokkan juga namanya.
                    if ($tabel !== 'md_data_center_dc' || Str::lower(trim($l->nama_dc)) === Str::lower(trim($portal[$sama]['nama_dc']))) {
                        $ganti[$id] = (int) $sama;
                    }
                }
            } elseif (! isset($portal[$id])) {
                $lepas($id);
                // Dihapus di portal, tetapi masih dipakai data yang dibuat di sini: dipertahankan sebagai data lokal.
                if ($anak && DB::table($anak[0])->where($anak[1], $id)->where('id', '>=', self::BATAS)->exists()) {
                    $salinan = max(self::BATAS, (int) DB::table($tabel)->max('id') + 1);
                    DB::table($tabel)->insert(['id' => $salinan, $kode => isset($pemakai[$sidik($l)]) ? '~'.$salinan : $l->$kode] + (array) $l);
                    DB::table($anak[0])->where($anak[1], $id)->where('id', '>=', self::BATAS)->update([$anak[1] => $salinan]);
                }
                $hapus[] = $id;
            } elseif ($sidik($l) !== $sidik($portal[$id])) {
                $lepas($id);
            }
        }

        return [$ganti, $hapus];
    }

    /** Data Center buatan sini yang kodenya terpakai portal mendapat kode berikutnya. */
    private function kodeDcBaru(): void
    {
        foreach (DB::table('md_data_center_dc')->where('kode_dc', 'like', '~%')->pluck('id') as $id) {
            DB::table('md_data_center_dc')->where('id', $id)->update(['kode_dc' => DataCenter::kodeBerikutnya()]);
        }
    }

    // ================= DATA CENTER & INTERKONEKSI =================

    private function interkoneksi(array $utama): string
    {
        if (! isset($utama['lokasi_dc'], $utama['interkoneksi'])) {
            return 'SinkronApi.php di portal masih versi lama';
        }
        $tabel = 'd_interkoneksi';
        $dokumen = fn () => DB::table($tabel)->whereNotNull('file_dokumen')->get(['id', 'kode_interkoneksi', 'file_dokumen', 'file_dokumen_asli'])->keyBy('id');
        $lama = $dokumen();
        $hasil = $this->pohon(self::INTERKONEKSI, $utama, ['file_dokumen', 'file_dokumen_asli']);

        // Dokumen data lokal yang baru digabung ikut pindah ke data portalnya; sisanya dibuang bersama datanya.
        foreach ($lama->diffKeys($dokumen()) as $id => $d) {
            $pindah = $id >= self::BATAS && DB::table($tabel)->whereRaw('LOWER(kode_interkoneksi) = ?', [mb_strtolower(trim($d->kode_interkoneksi))])->whereNull('file_dokumen')
                ->update(['file_dokumen' => $d->file_dokumen, 'file_dokumen_asli' => $d->file_dokumen_asli]);
            if (! $pindah) {
                $this->buang($d->file_dokumen);
            }
        }

        // Nama berkas di portal acak dan baru setiap kali diganti, jadi cukup namanya yang dibandingkan.
        $baru = array_column($this->baris($utama['interkoneksi'], $tabel) ?? [], null, 'id');
        $sudah = array_intersect_key(self::peta('interkoneksi'), $baru);
        $galat = [];
        foreach ($baru as $id => $b) {
            $berkas = (string) ($b['file_dokumen'] ?? '');
            if (($sudah[$id] ?? '') === $berkas || $this->habis()) {
                continue;
            }
            try {
                $this->dokumen((int) $id, $berkas, $b['file_dokumen_asli'] ?? null);
                $sudah[$id] = $berkas;
                self::catat('interkoneksi', json_encode($sudah));
            } catch (Throwable $e) {
                $galat[] = "dokumen {$b['kode_interkoneksi']}: {$e->getMessage()}";
            }
        }
        if ($galat) {
            throw new RuntimeException(implode('; ', $galat));
        }

        return $hasil;
    }

    private function dokumen(int $id, string $berkas, ?string $asli): void
    {
        $baru = null;
        if ($berkas !== '') {
            $ekstensi = Str::lower(pathinfo($berkas, PATHINFO_EXTENSION));
            if (! in_array($ekstensi, ['pdf', 'png', 'jpg', 'jpeg'], true)) {
                throw new RuntimeException('bukan PDF, PNG, atau JPG.');
            }
            $baru = "interkoneksi/{$id}_".Str::lower(Str::ulid()).".{$ekstensi}";
            if (! Storage::disk('local')->put($baru, $this->kirim("interkoneksi-dokumen/{$id}")->body())) {
                throw new RuntimeException('gagal disimpan.');
            }
        }
        $lama = DB::table('d_interkoneksi')->where('id', $id)->value('file_dokumen');
        DB::table('d_interkoneksi')->where('id', $id)->update(['file_dokumen' => $baru, 'file_dokumen_asli' => $baru === null ? null : $asli]);
        $this->buang($lama);
    }

    // ================= TOPOLOGI =================

    private function topologi(array $isi): string
    {
        $tabel = 'd_topologi';
        if ($isi['kolom'] === null) {
            return 'belum ada di portal';
        }
        $sidik = array_column(array_map(fn ($b) => array_combine($isi['kolom'], $b), $isi['baris']), 'sidik', 'id');
        $baru = $this->baris($isi, $tabel);
        $this->pastikanWajar($tabel, $baru);

        $sudah = array_intersect_key(self::peta('topologi'), $sidik);
        [$tambah, $ubah] = $this->simpan($tabel, $baru);
        $galat = [];
        foreach ($sidik as $id => $s) {
            if (($sudah[$id] ?? '') === (string) $s || $this->habis()) {
                continue;
            }
            try {
                $this->diagram((int) $id);
                $sudah[$id] = (string) $s;
                self::catat('topologi', json_encode($sudah));
            } catch (Throwable $e) {
                $galat[] = "topologi {$id}: {$e->getMessage()}";
            }
        }
        $hilang = DB::table($tabel)->where('id', '<', self::BATAS)->whereNotIn('id', array_keys($sidik))->get(['id', 'gambar']);
        foreach ($hilang as $t) {
            DB::table($tabel)->delete($t->id);
            $this->buang($t->gambar);
        }
        if ($galat) {
            throw new RuntimeException(implode('; ', $galat));
        }

        return "{$tambah} ditambah, {$ubah} diubah, ".count($hilang).' dihapus';
    }

    private function diagram(int $id): void
    {
        $isi = $this->minta("topologi/{$id}");
        $lama = DB::table('d_topologi')->where('id', $id)->value('gambar');
        $gambar = null;
        if ($isi['ada_gambar']) {
            $data = $this->kirim("topologi-gambar/{$id}")->body();
            $ekstensi = match (@getimagesizefromstring($data)[2] ?? null) {
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_JPEG => 'jpg',
                default => throw new RuntimeException('gambarnya bukan PNG atau JPG.'),
            };
            $gambar = "topologi/{$id}_".Str::lower(Str::ulid()).".{$ekstensi}";
            if (! Storage::disk('local')->put($gambar, $data)) {
                throw new RuntimeException('gambarnya gagal disimpan.');
            }
        }
        try {
            DB::table('d_topologi')->where('id', $id)->update(['xml' => $isi['xml'], 'gambar' => $gambar]);
        } catch (Throwable $e) {
            $this->buang($gambar);
            throw new RuntimeException(Str::contains($e->getMessage(), 'max_allowed_packet') ? 'diagramnya lebih besar dari max_allowed_packet MySQL.' : 'diagramnya gagal disimpan.', previous: $e);
        }
        $this->buang($lama);
    }

    private function buang(?string $berkas): void
    {
        if ($berkas !== null) {
            Storage::disk('local')->delete($berkas);
        }
    }
}
