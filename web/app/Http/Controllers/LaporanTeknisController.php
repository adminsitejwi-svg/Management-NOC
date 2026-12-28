<?php

namespace App\Http\Controllers;

use App\Models\LaporanTeknis;
use App\Services\DaftarEmail;
use App\Services\Survei\Dokumen;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\ComponentAttributeBag;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Dasar halaman Technical Support Report: daftar, form, dokumen, dan PDF seperti di portal dev.jwi.id, tanpa kirim email. */
abstract class LaporanTeknisController extends Controller
{
    public const MAKS_FOTO = 10;

    /** Kelas LaporanTeknis yang dikerjakan. */
    protected const MODEL = '';

    /** Isian yang boleh lebih dari satu baris. */
    protected const BANYAK_BARIS = ['alamat', 'catatan'];

    /** Isian yang memberi saran dari laporan sebelumnya. */
    protected const SARAN = ['layanan', 'pelaksana'];

    protected const TELEPON = ['nullable', 'string', 'max:50', 'regex:~^[0-9+()\-\s/]+$~'];

    /** Kolom setelah Jenis Layanan di daftar. */
    protected const RINGKAS = 'layanan';

    public function index(Request $request): View
    {
        $semua = static::MODEL::latest('id')->get();
        $bulanIni = $semua->filter(fn (LaporanTeknis $l) => str_starts_with($l->tanggal_pelaksanaan, now(LaporanTeknis::ZONA)->format('Y-m')));
        // Kartu yang diklik; selain pilihan yang ada berarti semua data.
        $tampil = $request->query('tampil') === 'bulan-ini' ? 'bulan-ini' : '';
        $sel = fn (?string $teks) => ['t' => $teks ?? '-', 'u' => $teks ?? ''];

        return view(static::MODEL::RUTE.'.index', [
            'tampil' => $tampil,
            'jumlah' => ['' => $semua->count(), 'bulan-ini' => $bulanIni->count()],
            'baris' => ($tampil ? $bulanIni : $semua)->values()->map(fn (LaporanTeknis $l) => [
                'id' => $l->id,
                'isi' => [
                    $sel($l->nomor()) + ['a' => route(static::MODEL::RUTE.'.lihat', $l)],
                    $sel($l->perusahaan),
                    $sel($l->nama_pelanggan),
                    $sel($l->tipe_bisnis),
                    ['t' => now()->parse($l->tanggal_pelaksanaan)->locale(app()->getLocale())->translatedFormat('j F Y'), 'u' => $l->tanggal_pelaksanaan],
                    $sel($l->pelaksana),
                    $sel($l->jenis_layanan),
                    $sel($l->{static::RINGKAS}),
                    $sel($l->alamat),
                    ['t' => __(':n foto', ['n' => count($l->lampiran ?? [])]), 'u' => count($l->lampiran ?? [])],
                ],
            ]),
        ]);
    }

    public function form(?int $id = null): View
    {
        $model = static::MODEL;
        $l = $id ? $model::findOrFail($id) : null;
        $galat = view()->shared('errors');
        $teks = fn (string $k, string $bawaan = '') => is_string($v = old($k, $l?->$k ?? $bawaan)) ? $v : '';

        // Nilai di luar pilihan yang ada = "Dll" dengan isian bebasnya.
        $pilihan = [];
        foreach (['tipe_bisnis' => $model::TIPE_BISNIS, 'jenis_layanan' => $model::JENIS_LAYANAN] as $k => $opsi) {
            $nilai = $teks($k);
            $lain = $nilai !== '' && ! in_array($nilai, $opsi, true);
            $pilihan[$k] = ['opsi' => [...$opsi, 'Dll'], 'nilai' => $lain ? 'Dll' : $nilai, 'lain' => $nilai === 'Dll' ? $teks("{$k}_lain") : ($lain ? $nilai : '')];
        }

        return view($model::RUTE.'.form', [
            's' => $l,
            'nomor' => $l?->nomor() ?? $model::nomorBaru(),
            'rute' => $model::RUTE,
            'maks' => self::MAKS_FOTO,
            'teks' => $teks,
            // Atribut satu isian, termasuk tanda kalau isinya salah.
            'isian' => fn (string $nama) => new ComponentAttributeBag(array_filter([
                'id' => $nama, 'name' => $nama,
                'aria-invalid' => $galat?->has($nama) ? 'true' : null, 'aria-describedby' => $galat?->has($nama) ? "galat-{$nama}" : null,
            ])),
            'pilihan' => $pilihan,
            'saran' => collect(static::SARAN)->mapWithKeys(fn (string $k) => [$k => $model::whereNotNull($k)->distinct()->orderBy($k)->pluck($k)]),
        ]);
    }

    public function simpan(Request $request, ?int $id = null): RedirectResponse
    {
        $model = static::MODEL;
        $l = $id ? $model::findOrFail($id) : null;
        [$isi, $foto, $dibuang] = $this->periksa($request, $l);

        $disk = Storage::disk('local');
        $baru = [];
        try {
            foreach ($foto as [$berkas, $ket]) {
                $nama = Str::lower(Str::ulid()).'.'.Str::lower($berkas->getClientOriginalExtension());
                if (! $berkas->storeAs($model::RUTE, $nama, 'local')) {
                    throw ValidationException::withMessages(['lampiran' => __('Foto gagal disimpan.')]);
                }
                $baru[] = ['file' => $nama, 'ket' => $ket];
            }
            $isi['lampiran'] = [...$isi['lampiran'], ...$baru] ?: null;

            $pesan = $l ? ':nama :x berhasil diperbarui.' : ':nama :x berhasil ditambahkan.';
            // Dua orang yang menyimpan bersamaan bisa mendapat nomor yang sama; coba lagi dengan nomor berikutnya.
            $l
                ? $l->update($isi)
                : $l = retry(3, fn () => $model::create($isi + [$model::KOLOM_NOMOR => $model::nomorBaru()]), 50, fn ($e) => $e instanceof UniqueConstraintViolationException);
        } catch (Throwable $e) {
            $disk->delete($this->berkas($baru));
            throw $e;
        }
        $disk->delete($this->berkas($dibuang));

        return to_route($model::RUTE)->with('sukses', __($pesan, ['nama' => $model::NAMA, 'x' => $l->nomor()]));
    }

    public function hapus(int $id): RedirectResponse
    {
        $l = static::MODEL::findOrFail($id);
        $l->delete();
        Storage::disk('local')->delete($this->berkas($l->lampiran ?? []));

        return to_route($l::RUTE)->with('sukses', __(':nama :x berhasil dihapus.', ['nama' => $l::NAMA, 'x' => $l->nomor()]));
    }

    public function lihat(int $id): View
    {
        $l = static::MODEL::findOrFail($id);

        return view('survei.lihat', ['s' => $l, 'dokumen' => Dokumen::html($l)]);
    }

    public function pdf(int $id): Response
    {
        $l = static::MODEL::findOrFail($id);

        return response(Dokumen::pdf($l), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Dokumen::namaFile($l).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Hanya foto milik laporan itu. */
    public function foto(int $id, string $nama): Response
    {
        $l = static::MODEL::findOrFail($id);
        $berkas = $l::RUTE.'/'.$nama;
        abort_unless(in_array($nama, array_column($l->lampiran ?? [], 'file'), true) && Storage::disk('local')->exists($berkas), 404);

        return Storage::disk('local')->response($berkas, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * Isian form: kolom => [label, aturan]. Laporan menambah atau mengganti sesuai form-nya.
     *
     * @return array<string, array{string, array}>
     */
    protected function isian(): array
    {
        return [
            'perusahaan' => [__('Perusahaan'), ['required', Rule::in(array_keys(Dokumen::PERUSAHAAN))]],
            'nama_pelanggan' => [__('Nama Pelanggan'), ['required', 'string', 'max:200']],
            'tipe_bisnis' => [__('Tipe Bisnis'), ['required', Rule::in([...LaporanTeknis::TIPE_BISNIS, 'Dll'])]],
            'tipe_bisnis_lain' => [__('Tipe Bisnis'), ['nullable', 'required_if:tipe_bisnis,Dll', 'string', 'max:100']],
            'alamat' => [__('Alamat'), ['required', 'string', 'max:5000']],
            'email_pelanggan' => ['Email', ['nullable', 'string', 'max:255', function (string $kolom, mixed $isi, callable $gagal) {
                $email = DaftarEmail::urai(is_string($isi) ? $isi : '');
                if ($email['salah'] || ! $email['valid']) {
                    $gagal(__('Email pelanggan tidak valid. Gunakan format nama@domain.com (lebih dari satu dipisah koma).'));
                }
            }]],
            'tgl_spk' => [__('Tgl SPK'), ['nullable', 'date_format:Y-m-d']],
            'no_spk' => [__('No. SPK'), ['nullable', 'string', 'max:100']],
            'tanggal_pelaksanaan' => [__('Tanggal Pelaksanaan'), ['required', 'date_format:Y-m-d']],
            'jenis_layanan' => [__('Jenis Layanan'), ['required', Rule::in([...LaporanTeknis::JENIS_LAYANAN, 'Dll'])]],
            'jenis_layanan_lain' => [__('Jenis Layanan'), ['nullable', 'required_if:jenis_layanan,Dll', 'string', 'max:100']],
            'layanan' => [__('Layanan'), ['required', 'string', 'max:200']],
            'catatan' => [__('Catatan'), ['nullable', 'string', 'max:10000']],
        ];
    }

    /** Tempat laporan mengolah isian khususnya sebelum disimpan. */
    protected function olah(array $isi): array
    {
        return $isi;
    }

    /** Ganti baris disamakan, spasi di ujung dibuang. */
    protected function rapi(?string $teks): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", (string) $teks));
    }

    /** @return array{0: array<string, mixed>, 1: list<array{UploadedFile, string}>, 2: list<array{file: string, ket: string}>} isian, foto baru, foto yang dibuang */
    private function periksa(Request $request, ?LaporanTeknis $l): array
    {
        $isian = $this->isian();
        // Isian satu baris: spasi ganda dan ganti baris dirapikan.
        foreach (array_diff(array_keys($isian), static::BANYAK_BARIS) as $k) {
            if (is_string($request->input($k))) {
                $request->merge([$k => Str::squish($request->input($k)) ?: null]);
            }
        }
        $dibuang = array_filter((array) $request->input('hapus_foto'), 'is_string');
        [$buang, $tetap] = collect($l->lampiran ?? [])->partition(fn (array $f) => in_array($f['file'], $dibuang, true));

        $isi = $request->validate(array_map(fn (array $i) => $i[1], $isian) + [
            'lampiran' => ['nullable', 'array', 'max:'.(self::MAKS_FOTO - $tetap->count())],
            'lampiran.*' => ['file', 'extensions:jpg,jpeg,png,webp', 'mimes:jpg,png,webp', 'max:5120', 'dimensions:max_width=9000,max_height=9000'],
        ], [
            'telepon.regex' => __('Telepon/HP hanya boleh berisi angka, spasi, +, -, ( ) dan /.'),
            'lampiran.max' => __('Foto lampiran maksimal :n foto per laporan.', ['n' => self::MAKS_FOTO]),
            'lampiran.*.extensions' => __('Lampiran harus foto JPG, PNG, atau WEBP.'),
            'lampiran.*.mimes' => __('Lampiran harus foto JPG, PNG, atau WEBP.'),
            'lampiran.*.max' => __('Foto lampiran maksimal 5 MB per foto.'),
            'lampiran.*.uploaded' => __('Foto gagal diunggah.'),
            'lampiran.*.dimensions' => __('Ukuran foto maksimal 9000 x 9000 piksel.'),
        ], array_map(fn (array $i) => $i[0], $isian));

        foreach (['tipe_bisnis', 'jenis_layanan'] as $k) {
            $isi[$k] = $isi[$k] === 'Dll' ? $isi["{$k}_lain"] : $isi[$k];
        }
        foreach (static::BANYAK_BARIS as $k) {
            $isi[$k] = $this->rapi($isi[$k] ?? '') ?: null;
        }

        // Keterangan foto lama memakai nama berkasnya, foto baru memakai urutan pilihannya.
        $ket = fn (mixed $teks) => mb_substr(Str::squish(is_string($teks) ? $teks : ''), 0, 255);
        [$ketLama, $ketBaru] = [(array) $request->input('ket_lama'), (array) $request->input('ket_baru')];
        $foto = [];
        foreach ($isi['lampiran'] ?? [] as $i => $berkas) {
            $foto[] = [$berkas, $ket($ketBaru[$i] ?? '')];
        }
        unset($isi['tipe_bisnis_lain'], $isi['jenis_layanan_lain']);
        $isi['lampiran'] = $tetap->map(fn (array $f) => ['file' => $f['file'], 'ket' => array_key_exists($f['file'], $ketLama) ? $ket($ketLama[$f['file']]) : $f['ket']])->values()->all();

        return [$this->olah($isi), $foto, $buang->values()->all()];
    }

    private function berkas(array $lampiran): array
    {
        return array_map(fn (array $f) => static::MODEL::RUTE.'/'.$f['file'], $lampiran);
    }
}
