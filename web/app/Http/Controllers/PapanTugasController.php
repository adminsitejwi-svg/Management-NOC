<?php

namespace App\Http\Controllers;

use App\Models\Papan;
use App\Models\PapanDaftar;
use App\Models\PapanLampiran;
use App\Models\PapanTugas;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * To-Do List, mengikuti tasksboard.com. Tampilannya digambar js/papan-tugas.js dari isi().
 * Semua akun yang bisa membuka halaman ini melihat tugas semua akun. Yang bisa menambah, mengubah, menyelesaikan, memindah,
 * dan menghapus hanya pemilik papannya, yaitu pembuat tugasnya; berlaku untuk semua role, termasuk Administrator.
 */
class PapanTugasController extends Controller
{
    private const AKSI = [
        'papan.tambah' => 'tambahPapan', 'papan.ubah' => 'ubahPapan', 'papan.hapus' => 'hapusPapan', 'papan.riwayat' => 'riwayatPapan', 'papan.impor' => 'impor',
        'daftar.tambah' => 'tambahDaftar', 'daftar.ubah' => 'ubahDaftar', 'daftar.salin' => 'salinDaftar', 'daftar.hapus' => 'hapusDaftar',
        'daftar.urut' => 'urutDaftar', 'daftar.bersihkan' => 'bersihkan', 'daftar.terhapus' => 'terhapus',
        'tugas.tambah' => 'tambahTugas', 'tugas.ubah' => 'ubahTugas', 'tugas.selesai' => 'selesaikan', 'tugas.pindah' => 'pindahTugas', 'tugas.salin' => 'salinTugas',
        'tugas.hapus' => 'hapusTugas', 'tugas.pulih' => 'pulihkan', 'tugas.riwayat' => 'riwayatTugas', 'lampiran.hapus' => 'hapusLampiran',
    ];

    /** Tugas selesai yang ikut dikirim ke halaman; yang lebih lama tetap tersimpan. */
    private const MAKS_SELESAI = 1000;

    private const MAKS_IMPOR = 500;

    private Request $minta;

    private User $akun;

    public function index(Request $request): View
    {
        $this->akun = $request->user();

        return view('papan-tugas', ['isi' => $this->isi()]);
    }

    public function data(Request $request): JsonResponse
    {
        $this->akun = $request->user();

        return response()->json(['ok' => true, 'isi' => $this->isi()]);
    }

    public function aksi(Request $request): JsonResponse
    {
        $this->minta = $request;
        $this->akun = $request->user();
        $nama = $request->input('aksi');
        abort_unless(is_string($nama) && isset(self::AKSI[$nama]), 404);
        $hasil = DB::transaction(fn () => $this->{self::AKSI[$nama]}()) ?? [];

        return response()->json(['ok' => true] + $hasil + ['isi' => $this->isi()]);
    }

    public function unggah(Request $request, int $tugas): JsonResponse
    {
        $this->akun = $request->user();
        $t = $this->tugas($tugas);
        $jenis = __('Berkas harus PDF, gambar, Word, Excel, CSV, atau TXT.');
        $cek = Validator::make($request->all(), ['berkas' => ['bail', 'required', 'file', 'max:10240', 'extensions:pdf,png,jpg,jpeg,docx,xlsx,csv,txt', 'mimes:pdf,png,jpg,docx,xlsx,csv,txt']], [
            'berkas.max' => __('Berkas maksimal 10 MB.'), 'berkas.extensions' => $jenis, 'berkas.mimes' => $jenis, 'berkas.uploaded' => __('Berkas gagal diunggah.'),
        ]);
        if ($cek->fails()) {
            return response()->json(['message' => $cek->errors()->first()], 422);
        }
        $f = $request->file('berkas');
        $simpan = $f->storeAs('papan-tugas', Str::lower(Str::ulid()).'.'.Str::lower($f->getClientOriginalExtension()), 'local');
        abort_unless($simpan, 500);
        $t->lampiran()->create(['nama' => Str::limit($f->getClientOriginalName(), 250, ''), 'berkas' => $simpan, 'ukuran' => $f->getSize()]);
        $this->catat($t->daftar->papan_id, 'attached a file to', $t);

        return response()->json(['ok' => true, 'isi' => $this->isi()]);
    }

    public function unduh(PapanLampiran $lampiran): Response
    {
        PapanTugas::findOrFail($lampiran->tugas_id); // berkas milik tugas yang sudah dihapus tidak bisa diunduh
        abort_unless(Storage::disk('local')->exists($lampiran->berkas), 404);

        return Storage::disk('local')->download($lampiran->berkas, str_replace(['/', '\\', '%'], '-', $lampiran->nama), [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    // ---------- Papan ----------

    private function tambahPapan(): array
    {
        $papan = Papan::create($this->periksa(['nama' => 'required|string|max:100']) + ['user_id' => $this->akun->id]);
        $this->catat($papan->id, 'created board', null, $papan->nama);

        return ['baru' => $papan->id];
    }

    private function ubahPapan(): void
    {
        $isi = $this->periksa(['nama' => 'sometimes|required|string|max:100', 'latar' => ['sometimes', 'nullable', Rule::in(Papan::WARNA)]]);
        $papan = $this->papan();
        $papan->update($isi);
        if ($papan->wasChanged('nama')) {
            $this->catat($papan->id, 'renamed board', null, $papan->nama);
        }
    }

    private function hapusPapan(): void
    {
        $papan = $this->papan();
        $this->tolakBila($papan->utama, __('Papan utama tidak bisa dihapus.'));
        $this->hapusBerkas(PapanTugas::withTrashed()->whereIn('daftar_id', $papan->daftar()->select('id')));
        $papan->delete();
    }

    private function riwayatPapan(): array
    {
        return ['riwayat' => $this->riwayat('papan_id', Papan::findOrFail((int) $this->minta->input('papan_id'))->id)];
    }

    /** Baris CSV sudah diurai di browser: judul, detail, tanggal, daftar. Daftar yang belum ada dibuat. */
    private function impor(): array
    {
        $papan = $this->papan();
        $baris = $this->periksa([
            'baris' => 'required|array|max:'.self::MAKS_IMPOR, 'baris.*.judul' => 'required|string|max:500', 'baris.*.detail' => 'nullable|string|max:5000',
            'baris.*.tanggal' => 'nullable|date_format:Y-m-d', 'baris.*.daftar' => 'nullable|string|max:100',
        ])['baris'];
        $ada = $papan->daftar()->orderBy('urutan')->orderBy('id')->get();
        $tujuan = [];
        foreach ($baris as $i => $b) {
            $nama = $b['daftar'] ?? null;
            $d = $nama === null ? $ada->first() : $ada->first(fn (PapanDaftar $d) => mb_strtolower($d->nama) === mb_strtolower($nama));
            if ($d === null) {
                $d = $papan->daftar()->create(['nama' => $nama ?? __('Tugas Saya'), 'urutan' => ($ada->max('urutan') ?? 0) + 1]);
                $ada->push($d);
            }
            $tujuan[$i] = $d;
        }
        // Dari bawah, karena setiap tugas baru ditaruh paling atas.
        foreach (array_reverse($baris, true) as $i => $b) {
            $d = $tujuan[$i];
            $d->tugas()->create(['judul' => $b['judul'], 'detail' => $b['detail'] ?? null, 'tanggal' => $b['tanggal'] ?? null, 'urutan' => $this->teratas($d->id)]);
        }
        $this->catat($papan->id, 'imported tasks', null, (string) count($baris));

        return ['jumlah' => count($baris)];
    }

    // ---------- Daftar ----------

    private function tambahDaftar(): void
    {
        $papan = $this->papan();
        $d = $papan->daftar()->create($this->periksa(['nama' => 'required|string|max:100']) + ['urutan' => ($papan->daftar()->max('urutan') ?? 0) + 1]);
        $this->catat($papan->id, 'created list', null, $d->nama);
    }

    private function ubahDaftar(): void
    {
        $isi = $this->periksa([
            'nama' => 'sometimes|required|string|max:100', 'warna' => ['sometimes', 'nullable', Rule::in(Papan::WARNA)], 'sortir' => ['sometimes', 'required', Rule::in(PapanDaftar::SORTIR)],
        ]);
        $d = $this->daftar();
        $d->update($isi);
        if ($d->wasChanged('nama')) {
            $this->catat($d->papan_id, 'renamed list', null, $d->nama);
        }
    }

    private function salinDaftar(): void
    {
        $asal = $this->daftar();
        $baru = $asal->replicate(['utama'])->fill(['nama' => Str::limit($asal->nama, 90, '').' ('.__('salinan').')', 'urutan' => $asal->urutan + 1]);
        PapanDaftar::where('papan_id', $asal->papan_id)->where('urutan', '>', $asal->urutan)->increment('urutan');
        $baru->save();
        foreach ($asal->tugas()->whereNull('induk_id')->whereNull('selesai_pada')->get() as $t) {
            $this->tiru($t, ['daftar_id' => $baru->id]);
        }
        $this->catat($asal->papan_id, 'created list', null, $baru->nama);
    }

    private function hapusDaftar(): void
    {
        $d = $this->daftar();
        $this->tolakBila($d->utama, __('Daftar bawaan tidak bisa dihapus. Pakai "Pilih tugas" untuk mengosongkannya.'));
        $this->hapusBerkas(PapanTugas::withTrashed()->where('daftar_id', $d->id));
        $d->delete();
        $this->catat($d->papan_id, 'deleted list', null, $d->nama);
    }

    private function urutDaftar(): void
    {
        $papan = $this->papan();
        foreach ($this->ids() as $i => $id) {
            $papan->daftar()->whereKey($id)->update(['urutan' => $i]);
        }
    }

    private function bersihkan(): void
    {
        $d = $this->daftar();
        $n = $d->tugas()->whereNotNull('selesai_pada')->count();
        $id = $d->tugas()->whereNotNull('selesai_pada')->pluck('id');
        PapanTugas::whereIn('id', $id)->orWhereIn('induk_id', $id)->delete();
        $this->catat($d->papan_id, 'deleted completed tasks', null, "{$d->nama} ({$n})");
    }

    private function terhapus(): array
    {
        return ['tugas' => PapanTugas::onlyTrashed()->where('daftar_id', $this->daftar()->id)->latest('dihapus_pada')->limit(200)->get()
            ->map(fn (PapanTugas $t) => ['id' => $t->id, 'judul' => $t->judul, 'waktu' => $t->dihapus_pada->toIso8601String()])];
    }

    // ---------- Tugas ----------

    private function tambahTugas(): array
    {
        $d = $this->daftar();
        $isi = $this->isianTugas(true);
        $induk = $this->minta->input('induk_id');
        if ($induk !== null) {
            $induk = $this->tugas((int) $induk);
            abort_unless($induk->daftar_id === $d->id && $induk->induk_id === null, 422);
        }
        $urutan = $induk ? ($induk->anak()->max('urutan') ?? 0) + 1 : $this->teratas($d->id);
        $t = $d->tugas()->create($isi + ['induk_id' => $induk?->id, 'urutan' => $urutan]);
        $this->catat($d->papan_id, 'created task', $t);

        return ['baru' => $t->id];
    }

    private function ubahTugas(): void
    {
        $t = $this->tugas((int) $this->minta->input('id'));
        $isi = $this->isianTugas(false);
        if (array_key_exists('petugas_id', $isi) && $isi['petugas_id'] !== null) {
            abort_unless($isi['petugas_id'] === $this->akun->id || $this->akunLain()->has($isi['petugas_id']), 422);
        }
        $t->fill($isi);
        if ($t->tanggal === null) {
            $t->fill(['jam' => null, 'ulangi' => null]);
        }
        if ($t->isDirty()) {
            $t->save();
            $this->catat($t->daftar->papan_id, 'updated task', $t);
        }
    }

    private function selesaikan(): void
    {
        $selesai = $this->minta->boolean('selesai');
        foreach ($this->banyakTugas() as $t) {
            if (($t->selesai_pada !== null) === $selesai) {
                continue;
            }
            if ($selesai && $t->ulangi !== null && $t->tanggal !== null) {
                $berikut = $this->berikutnya($t->tanggal, $t->ulangi);
                $geser = $t->tanggal->diffInDays($berikut);
                $this->tiru($t, ['tanggal' => $berikut->toDateString(), 'tenggat' => $t->tenggat?->copy()->addDays((int) $geser)->toDateString()]);
                $t->ulangi = null; // pengulangan diteruskan oleh salinannya
            }
            $t->fill(['selesai_pada' => $selesai ? now() : null])->save();
            if ($selesai) {
                $t->anak()->whereNull('selesai_pada')->update(['selesai_pada' => now()]);
            }
            $this->catat($t->daftar->papan_id, $selesai ? 'completed task' : 'reopened task', $t);
        }
    }

    /** Pindah tempat: ke daftar lain, menjadi (atau berhenti menjadi) sub tugas, dan urutan barunya. Tanpa urutan = paling atas. */
    private function pindahTugas(): void
    {
        $d = $this->daftar();
        $induk = $this->minta->input('induk_id');
        if ($induk !== null) {
            $induk = $this->tugas((int) $induk);
            abort_unless($induk->daftar_id === $d->id && $induk->induk_id === null, 422);
        }
        $pindah = $this->banyakTugas();
        foreach ($pindah->reverse() as $t) {
            abort_if($induk && ($t->id === $induk->id || $t->anak()->exists()), 422);
            // Sub tugas yang ikut terpilih bersama induknya tetap menempel pada induknya.
            if ($induk === null && $t->induk_id !== null && $pindah->contains('id', $t->induk_id)) {
                continue;
            }
            $asal = $t->daftar_id;
            $t->update(['daftar_id' => $d->id, 'induk_id' => $induk?->id, 'urutan' => $this->teratas($d->id)]);
            if ($asal !== $d->id) {
                PapanTugas::withTrashed()->where('induk_id', $t->id)->update(['daftar_id' => $d->id]);
                $this->catat($d->papan_id, 'moved task', $t);
            }
        }
        if ($this->minta->has('urutan')) {
            foreach ($this->ids('urutan') as $i => $id) {
                PapanTugas::whereKey($id)->where('daftar_id', $d->id)->toBase()->update(['urutan' => $i]);
            }
        }
    }

    private function salinTugas(): void
    {
        $t = $this->tugas((int) $this->minta->input('id'));
        $baru = $this->tiru($t, ['urutan' => $t->urutan]);
        $this->catat($t->daftar->papan_id, 'created task', $baru);
    }

    private function hapusTugas(): void
    {
        foreach ($this->banyakTugas() as $t) {
            $t->anak()->delete();
            $t->delete();
            $this->catat($t->daftar->papan_id, 'deleted task', $t);
        }
    }

    private function pulihkan(): void
    {
        foreach (PapanTugas::onlyTrashed()->with('daftar.papan')->whereIn('id', $this->ids())->get() as $t) {
            $this->harusPemilik($t->daftar->papan);
            if ($t->induk_id !== null && PapanTugas::whereKey($t->induk_id)->doesntExist()) {
                $t->induk_id = null;
            }
            $t->restore();
            PapanTugas::onlyTrashed()->where('induk_id', $t->id)->restore();
            $this->catat($t->daftar->papan_id, 'restored task', $t);
        }
    }

    private function riwayatTugas(): array
    {
        return ['riwayat' => $this->riwayat('tugas_id', PapanTugas::findOrFail((int) $this->minta->input('id'))->id)];
    }

    private function hapusLampiran(): void
    {
        $l = PapanLampiran::findOrFail((int) $this->minta->input('id'));
        $t = $this->tugas($l->tugas_id);
        $l->delete();
        DB::afterCommit(fn () => Storage::disk('local')->delete($l->berkas));
        $this->catat($t->daftar->papan_id, 'removed a file from', $t);
    }

    // ---------- Pembantu ----------

    private function isianTugas(bool $baru): array
    {
        $isi = $this->periksa([
            'judul' => [$baru ? 'required' : 'sometimes', 'required', 'string', 'max:500'],
            'detail' => 'sometimes|nullable|string|max:5000',
            'tanggal' => 'sometimes|nullable|date_format:Y-m-d',
            'jam' => 'sometimes|nullable|date_format:H:i',
            'tenggat' => 'sometimes|nullable|date_format:Y-m-d',
            'ulangi' => ['sometimes', 'nullable', Rule::in(PapanTugas::ULANGI)],
            'prioritas' => 'sometimes|required|integer|between:0,3',
            'label' => 'sometimes|nullable|array|max:10',
            'label.*' => 'required|string|max:30|distinct:ignore_case',
            'petugas_id' => 'sometimes|nullable|integer',
        ]);
        if ($baru) {
            unset($isi['petugas_id']);
        }

        return $isi;
    }

    private function periksa(array $aturan): array
    {
        return Validator::make($this->minta->all(), $aturan, [
            'required' => __('Isian ini wajib diisi.'), 'max.string' => __('Maksimal :max karakter.'), 'baris.max' => __('Maksimal :max tugas sekali impor.'), 'label.max' => __('Maksimal :max label.'),
        ])->validate();
    }

    /** @return list<int> */
    private function ids(string $kunci = 'ids'): array
    {
        return array_map(intval(...), $this->periksa([$kunci => 'present|array|max:2000', "{$kunci}.*" => 'integer'])[$kunci]);
    }

    private function banyakTugas(): Collection
    {
        $ids = $this->ids();
        $t = PapanTugas::with('daftar.papan')->whereIn('id', $ids)->get();
        $t->each(fn (PapanTugas $x) => $this->harusPemilik($x->daftar->papan));

        return $t->sortBy(fn (PapanTugas $x) => array_search($x->id, $ids, true))->values();
    }

    /** Papan yang akan diubah: hanya milik sendiri. */
    private function papan(): Papan
    {
        $papan = Papan::findOrFail((int) $this->minta->input('papan_id'));
        $this->harusPemilik($papan);

        return $papan;
    }

    /** Daftar yang akan diubah: hanya milik sendiri. */
    private function daftar(): PapanDaftar
    {
        $d = PapanDaftar::with('papan')->findOrFail((int) $this->minta->input('daftar_id'));
        $this->harusPemilik($d->papan);

        return $d;
    }

    /** Tugas yang akan diubah: hanya milik sendiri. */
    private function tugas(int $id): PapanTugas
    {
        $t = PapanTugas::with('daftar.papan')->findOrFail($id);
        $this->harusPemilik($t->daftar->papan);

        return $t;
    }

    private function harusPemilik(Papan $papan): void
    {
        $this->tolakBila($papan->user_id !== $this->akun->id, __('Tugas akun lain hanya bisa dilihat. Yang bisa mengubahnya hanya pembuatnya.'));
    }

    /** Akun lain yang boleh membuka halaman ini: [id => nama]. */
    private function akunLain(): Collection
    {
        return User::with('role')->whereKeyNot($this->akun->id)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->bisaMembuka(['slug' => 'main-board']))->pluck('name', 'id');
    }

    private function teratas(int $daftar): int
    {
        return (PapanTugas::where('daftar_id', $daftar)->whereNull('induk_id')->min('urutan') ?? 1) - 1;
    }

    /** Salinan tugas beserta sub tugasnya, belum selesai. Lampiran tidak ikut. */
    private function tiru(PapanTugas $t, array $ganti): PapanTugas
    {
        $baru = $t->replicate(['selesai_pada', 'daftar'])->fill($ganti);
        $baru->save();
        foreach ($t->anak()->orderBy('urutan')->get() as $a) {
            $this->tiru($a, ['daftar_id' => $baru->daftar_id, 'induk_id' => $baru->id]);
        }

        return $baru;
    }

    /** Tanggal pengulangan berikutnya yang belum lewat. */
    private function berikutnya(Carbon $dari, string $ulangi): Carbon
    {
        $hariIni = Carbon::now('Asia/Jakarta')->toDateString();
        for ($n = 1; ; $n++) {
            $t = match ($ulangi) {
                'harian' => $dari->copy()->addDays($n),
                'mingguan' => $dari->copy()->addWeeks($n),
                'bulanan' => $dari->copy()->addMonthsNoOverflow($n),
                default => $dari->copy()->addYearsNoOverflow($n),
            };
            if ($t->toDateString() >= $hariIni) {
                return $t;
            }
        }
    }

    private function hapusBerkas($tugas): void
    {
        $berkas = PapanLampiran::whereIn('tugas_id', $tugas->select('id'))->pluck('berkas')->all();
        DB::afterCommit(fn () => Storage::disk('local')->delete($berkas));
    }

    private function catat(int $papan, string $kegiatan, ?PapanTugas $t, ?string $rincian = null): void
    {
        DB::table('d_papan_riwayat')->insert([
            'papan_id' => $papan, 'tugas_id' => $t?->id, 'user_id' => $this->akun->id, 'kegiatan' => $kegiatan, 'rincian' => $rincian ?? $t?->judul, 'created_at' => now(),
        ]);
    }

    private function riwayat(string $kolom, int $id): Collection
    {
        return DB::table('d_papan_riwayat as r')->leftJoin('users as u', 'u.id', '=', 'r.user_id')->where("r.{$kolom}", $id)->orderByDesc('r.id')->limit(100)
            ->get(['u.name as oleh', 'r.kegiatan', 'r.rincian', 'r.created_at'])
            ->map(fn (object $r) => ['oleh' => $r->oleh ?? '-', 'kegiatan' => __($r->kegiatan), 'rincian' => $r->rincian, 'waktu' => Carbon::parse($r->created_at, 'UTC')->toIso8601String()]);
    }

    private function tolakBila(bool $salah, string $pesan): void
    {
        if ($salah) {
            abort(response()->json(['message' => $pesan], 422));
        }
    }

    /** Papan utama dan satu daftar dibuat saat halaman pertama kali dibuka. */
    private function siapkan(): void
    {
        if (Papan::where('user_id', $this->akun->id)->where('utama', true)->exists()) {
            return;
        }
        DB::transaction(function () {
            User::whereKey($this->akun->id)->lockForUpdate()->first(); // dua tab yang dibuka bersamaan tidak membuat dua papan
            if (Papan::where('user_id', $this->akun->id)->where('utama', true)->doesntExist()) {
                Papan::create(['user_id' => $this->akun->id, 'nama' => Papan::NAMA_UTAMA, 'utama' => true])
                    ->daftar()->create(['nama' => __('Tugas Saya'), 'utama' => true]);
            }
        });
    }

    /** Papan milik sendiri, ditambah tugas semua akun lain yang hanya bisa dilihat. */
    private function isi(): array
    {
        $this->siapkan();
        $saya = $this->akun->id;
        $semua = PapanDaftar::with('papan')->orderBy('urutan')->orderBy('id')->get();
        $punyaku = $semua->filter(fn (PapanDaftar $d) => $d->papan->user_id === $saya)->modelKeys();
        $lain = $semua->except($punyaku)->modelKeys();
        // Dibatasi terpisah, supaya tugas selesai akun lain tidak menggeser milik sendiri.
        $selesai = collect([$punyaku, $lain])->flatMap(fn (array $id) => PapanTugas::whereIn('daftar_id', $id)->whereNotNull('selesai_pada')->latest('selesai_pada')->limit(self::MAKS_SELESAI)->pluck('id'));
        $tugas = PapanTugas::with('lampiran')->where(fn ($q) => $q->whereNull('selesai_pada')->orWhereIn('id', $selesai))
            ->orderBy('urutan')->orderByDesc('id')->get();
        $terisi = $tugas->pluck('daftar_id')->flip();
        $nama = User::whereIn('id', Papan::pluck('user_id')->merge($tugas->pluck('petugas_id'))->filter()->unique())->pluck('name', 'id');
        // Papan utama akun lain tidak menjadi papan tersendiri: daftarnya tampil di papan utama saya, sesudah daftar sendiri.
        $papan = Papan::where('user_id', $saya)->orWhere('utama', false)->orderByDesc('utama')->orderBy('id')->get()
            ->sortBy(fn (Papan $p) => $p->user_id === $saya ? 0 : 1)->values();
        $utama = $papan->first()->id;
        $daftar = $semua->filter(fn (PapanDaftar $d) => $d->papan->user_id === $saya || $terisi->has($d->id))
            ->sortBy(fn (PapanDaftar $d) => $d->papan->user_id === $saya ? '' : '1'.mb_strtolower($nama[$d->papan->user_id]).' '.$d->papan->user_id)->values();
        $bawaan = [trans('Tugas Saya', locale: 'id'), trans('Tugas Saya', locale: 'en')];

        return [
            'saya' => $saya,
            'akun' => (object) $this->akunLain()->all(),
            'nama' => (object) $nama->all(),
            'papan' => $papan->map(fn (Papan $p) => ['id' => $p->id, 'nama' => $p->nama === Papan::NAMA_UTAMA ? __(Papan::NAMA_UTAMA) : $p->nama, 'latar' => $p->latar, 'utama' => $p->utama, 'pemilik' => $p->user_id]),
            'daftar' => $daftar->map(fn (PapanDaftar $d) => [
                'id' => $d->id, 'papan' => $d->papan->utama ? $utama : $d->papan_id,
                // "Tugas Saya" milik akun lain bukan tugas saya.
                'nama' => $d->papan->user_id !== $saya && $d->utama && in_array($d->nama, $bawaan, true) ? __('Tugas :nama', ['nama' => $nama[$d->papan->user_id]]) : $d->nama,
                'warna' => $d->warna, 'sortir' => $d->sortir, 'utama' => $d->utama, 'pemilik' => $d->papan->user_id,
            ]),
            'tugas' => $tugas->map(fn (PapanTugas $t) => [
                'id' => $t->id, 'daftar' => $t->daftar_id, 'induk' => $t->induk_id, 'judul' => $t->judul, 'detail' => (string) $t->detail,
                'tanggal' => $t->tanggal?->toDateString(), 'jam' => $t->jam, 'tenggat' => $t->tenggat?->toDateString(), 'ulangi' => $t->ulangi,
                'prioritas' => $t->prioritas, 'label' => $t->label ?? [], 'petugas' => $t->petugas_id,
                'dibuat' => $t->created_at->toIso8601String(), 'selesai' => $t->selesai_pada?->toIso8601String(), 'diperbarui' => $t->updated_at->toIso8601String(),
                'lampiran' => $t->lampiran->map(fn (PapanLampiran $l) => ['id' => $l->id, 'nama' => $l->nama, 'url' => route('papan-tugas.lampiran', $l)]),
            ]),
        ];
    }
}
