<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menu yang terdiri dari beberapa halaman data (tabel, form, pop up lihat) dengan tampilan views/sla.
 * Dasar untuk menu baru; saat ini belum ada yang memakainya (dulu Manajemen Perubahan); kolomnya diatur di Services\...\Halaman masing-masing.
 *
 * Halaman: judul, keterangan, ikon, tabel, kolom, dan pilihan: bulan (saringan bulan), urut (kolom urutan awal), info,
 * dibuat / diperbarui (nama kolom waktunya, null = tidak ada).
 * Kolom: nama => [label, jenis, ...]. Jenis: teks, area, angka, desimal, pilih, relasi, tanggal, waktu, berkas.
 * 'kosong' = boleh tidak diisi; 'saring' = punya saringan di atas tabel; 'penuh' = selebar form; 'unik' = tidak boleh kembar;
 * 'otomatis' = akun yang menambahkan, tidak ada di form.
 */
abstract class HalamanDataController extends Controller
{
    /** Warna lencana per nilai. */
    protected const WARNA = [];

    protected const ZONA = 'Asia/Jakarta';

    /** rute = awalan nama rute, menu = nama menunya, folder = tempat berkas unggahan di storage/app/private. */
    protected const KERANGKA = ['rute' => '', 'menu' => '', 'folder' => ''];

    /** [kolom => [tabel induk, halaman untuk menambahnya atau null]] */
    protected const RELASI = [];

    /** ekstensi => jenis berkas yang dikirim ke browser. Selain PDF dan gambar selalu diunduh. */
    private const BERKAS = [
        'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /** @return array<string, array<string, mixed>> semua halaman; yang pertama dibuka lebih dulu */
    abstract protected function semua(): array;

    /** @return array<string, callable(): Collection> [kolom relasi => pengambil [id => teks]] */
    abstract protected function sumber(): array;

    /** Isian awal form tambah. */
    abstract protected function awal(Request $request, string $halaman): array;

    /** Aturan yang tidak bisa ditulis di daftar kolom: [aturan, pesan]. */
    protected function aturanKhusus(Request $request, string $halaman, array $aturan, ?int $id): array
    {
        return [$aturan, []];
    }

    public function index(?string $halaman = null): View
    {
        $halaman ??= array_key_first($this->semua());
        $h = $this->halaman($halaman);
        $relasi = $this->relasi($h);
        $bulan = $h['bulan'] ?? null;

        // Yang punya bulan: terbaru di atas. Lainnya menurut 'urut', atau urutan dibuat.
        $q = DB::table($h['tabel']);
        $bulan ? $q->orderByDesc($bulan)->orderByDesc('id') : collect([...$h['urut'] ?? [], 'id'])->each(fn (string $k) => $q->orderBy($k));
        $baris = $q->get()->map(function (object $b) use ($h, $relasi, $bulan) {
            $waktu = $bulan ? $this->waktu($b->$bulan, $h['kolom'][$bulan]['jenis']) : null;
            [$dibuat, $diperbarui] = $this->kolomWaktu($h);

            return [
                'id' => $b->id,
                'isi' => array_map(fn (array $k, string $nama) => $this->sel($b->$nama, $k, $relasi[$nama] ?? []), $h['kolom'], array_keys($h['kolom'])),
                'bulan' => $waktu?->format('Y-m'),
                'namaBulan' => $waktu?->translatedFormat('F Y'),
                'dibuat' => $dibuat ? $this->teksWaktu($b->$dibuat) : null,
                'diperbarui' => $diperbarui ? $this->teksWaktu($b->$diperbarui) : null,
            ];
        });

        return view('sla.index', static::KERANGKA + ['semua' => $this->semua()] + compact('halaman', 'h', 'baris'));
    }

    public function form(Request $request, string $halaman, ?int $id = null): View
    {
        $h = $this->halaman($halaman);
        $data = $id ? (array) $this->cari($h, $id) : $this->awal($request, $halaman);
        foreach ($id ? $h['kolom'] : [] as $nama => $k) {
            if ($k['jenis'] === 'waktu' && $data[$nama]) {
                $data[$nama] = $this->waktu($data[$nama], 'waktu')->format('Y-m-d\TH:i');
            }
        }

        return view('sla.form', static::KERANGKA + [
            'semua' => $this->semua(),
            'relasi' => $this->relasi($h),
            'induk' => array_map(fn (array $r) => $r[1], static::RELASI),
        ] + compact('halaman', 'h', 'id', 'data'));
    }

    public function simpan(Request $request, string $halaman, ?int $id = null): RedirectResponse
    {
        $h = $this->halaman($halaman);
        $lama = $id ? $this->cari($h, $id) : null;
        [$aturan, $pesan] = $this->aturanKhusus($request, $halaman, $this->aturanKolom($h, $lama), $id);
        $isi = $request->validate($aturan, $pesan + [
            '*.extensions' => __('Dokumen harus PDF, PNG, JPG, DOCX, atau XLSX.'), '*.mimes' => __('Dokumen harus PDF, PNG, JPG, DOCX, atau XLSX.'),
            '*.max.file' => __('Dokumen maksimal 10 MB.'), '*.uploaded' => __('Dokumen gagal diunggah.'),
        ], $this->label($h));

        $berkasLama = [];
        foreach ($h['kolom'] as $nama => $k) {
            if ($k['otomatis'] ?? false) {
                $isi += $id ? [] : [$nama => $request->user()->id];
            } elseif ($k['jenis'] === 'waktu' && $isi[$nama] !== null) {
                $isi[$nama] = CarbonImmutable::parse($isi[$nama], static::ZONA)->utc()->toDateTimeString();
            } elseif ($k['jenis'] === 'berkas') {
                unset($isi[$nama]);
                if ($berkas = $request->file($nama)) {
                    $isi[$nama] = $berkas->storeAs(static::KERANGKA['folder'], Str::lower(Str::ulid()).'.'.Str::lower($berkas->getClientOriginalExtension()), 'local');
                    abort_unless($isi[$nama], 500, __('Dokumen gagal disimpan.'));
                    $berkasLama[] = $lama?->$nama;
                }
            }
        }

        [$dibuat, $diperbarui] = $this->kolomWaktu($h);
        $isi += $diperbarui ? [$diperbarui => now()] : [];
        $isi += $dibuat && ! $id ? [$dibuat => now()] : [];
        $id ? DB::table($h['tabel'])->where('id', $id)->update($isi) : DB::table($h['tabel'])->insert($isi);
        Storage::disk('local')->delete(array_filter($berkasLama));

        return to_route(static::KERANGKA['rute'].'.halaman', $halaman)->with('sukses', __($id ? 'Data :x berhasil diperbarui.' : 'Data :x berhasil ditambahkan.', ['x' => __($h['judul'])]));
    }

    public function hapus(string $halaman, int $id): RedirectResponse
    {
        $h = $this->halaman($halaman);
        $data = $this->cari($h, $id);
        $kembali = to_route(static::KERANGKA['rute'].'.halaman', $halaman);
        foreach ($this->semua() as $lain) {
            foreach (static::RELASI as $kolom => [$induk]) {
                if ($induk === $h['tabel'] && isset($lain['kolom'][$kolom]) && ($n = DB::table($lain['tabel'])->where($kolom, $id)->count())) {
                    return $kembali->with('gagal', __('Data ini masih dipakai :n data di :x. Hapus atau pindahkan dulu.', ['n' => $n, 'x' => __($lain['judul'])]));
                }
            }
        }
        DB::table($h['tabel'])->delete($id);
        foreach ($h['kolom'] as $nama => $k) {
            if ($k['jenis'] === 'berkas' && $data->$nama) {
                Storage::disk('local')->delete($data->$nama);
            }
        }

        return $kembali->with('sukses', __('Data :x berhasil dihapus.', ['x' => __($h['judul'])]));
    }

    /** Berkas unggahan: PDF dan gambar dibuka di tab baru, lainnya diunduh. */
    protected function kirimBerkas(?string $berkas, string $nama): Response
    {
        abort_unless($berkas && Storage::disk('local')->exists($berkas), 404);
        $jenis = pathinfo($berkas, PATHINFO_EXTENSION);

        return Storage::disk('local')->response($berkas, str_replace(['/', '\\', '%'], '-', $nama).'.'.$jenis, [
            'Content-Type' => self::BERKAS[$jenis] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], in_array($jenis, ['pdf', 'png', 'jpg', 'jpeg'], true) ? 'inline' : 'attachment');
    }

    protected function halaman(string $nama): array
    {
        return $this->semua()[$nama] ?? abort(404);
    }

    protected function cari(array $h, int $id): object
    {
        return DB::table($h['tabel'])->find($id) ?? abort(404);
    }

    /** @return array{0: ?string, 1: ?string} */
    private function kolomWaktu(array $h): array
    {
        return [array_key_exists('dibuat', $h) ? $h['dibuat'] : 'created_at', array_key_exists('diperbarui', $h) ? $h['diperbarui'] : 'updated_at'];
    }

    /** @return array<string, array<int, string>> [kolom => [id => teks]] */
    private function relasi(array $h): array
    {
        return array_map(fn (callable $ambil) => $ambil()->all(), array_intersect_key($this->sumber(), $h['kolom']));
    }

    /** @return array<string, string> */
    private function label(array $h): array
    {
        return array_map(fn (array $k) => __($k['label']), $h['kolom']);
    }

    /** @return array<string, array> */
    private function aturanKolom(array $h, ?object $lama): array
    {
        $aturan = [];
        foreach ($h['kolom'] as $nama => $k) {
            if ($k['otomatis'] ?? false) {
                continue;
            }
            // Berkas yang sudah ada tidak perlu dipilih lagi saat mengubah data.
            $boleh = ($k['kosong'] ?? false) || ($k['jenis'] === 'berkas' && $lama?->$nama);
            $aturan[$nama] = ['bail', $boleh ? 'nullable' : 'required', ...match ($k['jenis']) {
                'teks' => ['string', 'max:'.$k['maks']],
                'area' => ['string', 'max:5000'],
                'angka' => ['integer', 'between:'.($k['min'] ?? 0).','.($k['maks'] ?? 9999999)],
                'desimal' => ['numeric', 'between:0,100'],
                'pilih' => [Rule::in(array_is_list($k['pilihan']) ? $k['pilihan'] : array_keys($k['pilihan']))],
                'relasi' => ['integer', Rule::exists(static::RELASI[$nama][0], 'id')],
                'tanggal' => ['date_format:Y-m-d'],
                'waktu' => ['date_format:Y-m-d\TH:i'],
                // DOCX dan XLSX sering terbaca sebagai zip.
                'berkas' => ['file', 'extensions:'.implode(',', array_keys(self::BERKAS)), 'mimes:pdf,png,jpg,docx,xlsx,zip', 'max:10240'],
            }];
            if (isset($k['setelah'])) {
                $aturan[$nama][] = 'after_or_equal:'.$k['setelah'];
            }
            if ($k['unik'] ?? false) {
                $aturan[$nama][] = Rule::unique($h['tabel'])->ignore($lama?->id);
            }
        }

        return $aturan;
    }

    /** Satu sel tabel: t = teks, u = nilai untuk mengurutkan, w = warna lencana. */
    private function sel(mixed $nilai, array $k, array $relasi): array
    {
        if ($nilai === null || $nilai === '') {
            return ['t' => '-', 'u' => ''];
        }
        if (in_array($k['jenis'], ['tanggal', 'waktu'], true)) {
            return ['t' => $this->waktu($nilai, $k['jenis'])->translatedFormat($k['jenis'] === 'waktu' ? 'j F Y H:i' : 'j F Y'), 'u' => (string) $nilai];
        }
        if (isset($k['pilihan'])) {
            // Daftar biasa ditampilkan apa adanya; [nilai => teks] ikut diterjemahkan.
            $teks = array_is_list($k['pilihan']) ? $nilai : __($k['pilihan'][$nilai] ?? $nilai);

            return ['t' => $teks, 'u' => $teks, 'w' => static::WARNA[$nilai] ?? 'biasa'];
        }
        if (in_array($k['jenis'], ['angka', 'desimal'], true) || isset($k['satuan'])) {
            $angka = $this->angka((float) $nilai);

            return ['t' => match ($k['satuan'] ?? null) {
                null => $angka,
                '%' => "{$angka}%",
                default => $angka.' '.__($k['satuan']),
            }, 'u' => (float) $nilai];
        }
        $teks = match ($k['jenis']) {
            'relasi' => $relasi[$nilai] ?? "#{$nilai}",
            'berkas' => __('Lihat'),
            default => (string) $nilai,
        };

        return ['t' => $teks, 'u' => $teks];
    }

    /** 1500.5 => "1.500,5" (Indonesia) atau "1,500.5" (Inggris). */
    private function angka(float $n): string
    {
        [$koma, $titik] = app()->isLocale('en') ? ['.', ','] : [',', '.'];
        $teks = number_format($n, 2, $koma, $titik);

        return rtrim(rtrim($teks, '0'), $koma);
    }

    /** Tanggal apa adanya; waktu disimpan UTC dan ditampilkan WIB. */
    private function waktu(string $nilai, string $jenis): CarbonImmutable
    {
        $w = CarbonImmutable::parse($nilai, 'UTC');

        return ($jenis === 'waktu' ? $w->setTimezone(static::ZONA) : $w)->locale(app()->getLocale());
    }

    private function teksWaktu(?string $nilai): string
    {
        return $nilai ? $this->waktu($nilai, 'waktu')->translatedFormat('j F Y H:i') : '-';
    }
}
