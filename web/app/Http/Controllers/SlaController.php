<?php

namespace App\Http\Controllers;

use App\Services\Sla\Halaman;
use App\Services\Sla\Hitung;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Manajemen SLA: tujuh halaman dengan susunan yang sama, mengikuti halaman ReportSat di portal dev.jwi.id. Isinya diatur di Services\Sla\Halaman. */
class SlaController extends Controller
{
    /** ekstensi => jenis berkas yang dikirim ke browser */
    private const BERKAS = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];

    public function index(string $halaman = 'master'): View
    {
        Hitung::segarkan();
        $h = $this->halaman($halaman);
        $relasi = $this->relasi($h);
        $eskalasi = $halaman === 'insiden' ? Hitung::eskalasi() : [];
        $bulan = $h['bulan'] ?? null;

        // Yang punya bulan: terbaru di atas. Lainnya menurut urutan dibuat.
        $baris = DB::table($h['tabel'])->when($bulan, fn ($q) => $q->orderByDesc($bulan)->orderByDesc('id'), fn ($q) => $q->orderBy('id'))->get()
            ->map(function (object $b) use ($h, $relasi, $eskalasi, $bulan) {
                $b->eskalasi = $eskalasi[$b->id] ?? null;
                $waktu = $bulan ? $this->waktu($b->$bulan, $h['kolom'][$bulan]['jenis']) : null;

                return [
                    'id' => $b->id,
                    'isi' => array_map(fn (array $k, string $nama) => $this->sel($b->$nama, $k, $relasi[$nama] ?? []), $h['kolom'], array_keys($h['kolom'])),
                    'bulan' => $waktu?->format('Y-m'),
                    'namaBulan' => $waktu?->translatedFormat('F Y'),
                    'dibuat' => $this->teksWaktu($b->created_at),
                    'diperbarui' => $this->teksWaktu($b->updated_at),
                ];
            });

        return view('sla.index', compact('halaman', 'h', 'baris'));
    }

    public function form(string $halaman, ?int $id = null): View
    {
        Hitung::segarkan();
        $h = $this->halaman($halaman);
        $data = $id ? (array) $this->cari($h, $id) : $this->awal($halaman, $h);
        if ($id) {
            foreach ($h['kolom'] as $nama => $k) {
                if (isset($data[$nama]) && in_array($k['jenis'], ['tanggal', 'waktu'], true)) {
                    $data[$nama] = $this->waktu($data[$nama], $k['jenis'])->format($k['jenis'] === 'waktu' ? 'Y-m-d\TH:i' : 'Y-m-d');
                }
            }
        }

        return view('sla.form', ['relasi' => $this->relasi($h)] + compact('halaman', 'h', 'id', 'data'));
    }

    public function simpan(Request $request, string $halaman, ?int $id = null): RedirectResponse
    {
        $h = $this->halaman($halaman);
        $lama = $id ? $this->cari($h, $id) : null;
        $isi = $request->validate(...$this->aturan($request, $halaman, $h, $id));

        $berkasLama = null;
        foreach ($h['kolom'] as $nama => $k) {
            if ($k['jenis'] === 'waktu' && $isi[$nama] !== null) {
                $isi[$nama] = CarbonImmutable::parse($isi[$nama], Hitung::ZONA)->utc()->toDateTimeString();
            } elseif ($k['jenis'] === 'berkas') {
                unset($isi[$nama]);
                if ($berkas = $request->file($nama)) {
                    $isi[$nama] = $berkas->storeAs('sla-kontrak', Str::lower(Str::ulid()).'.'.Str::lower($berkas->getClientOriginalExtension()), 'local');
                    abort_unless($isi[$nama], 500, __('Dokumen gagal disimpan.'));
                } elseif ($request->boolean("hapus_{$nama}")) {
                    $isi[$nama] = null;
                }
                $berkasLama = array_key_exists($nama, $isi) ? $lama?->$nama : null;
            }
        }
        if ($halaman === 'insiden') {
            $isi = Hitung::tiket($isi) + $isi;
        } elseif ($halaman === 'laporan') {
            $isi['compliance_percentage'] = Hitung::kepatuhan((int) $isi['total_ticket'], (int) $isi['ticket_breached']);
        }

        $isi['updated_at'] = now();
        $id ? DB::table($h['tabel'])->where('id', $id)->update($isi) : DB::table($h['tabel'])->insert($isi + ['created_at' => now()]);
        if ($berkasLama) {
            Storage::disk('local')->delete($berkasLama);
        }

        return to_route('sla.halaman', $halaman)->with('sukses', __($id ? 'Data :x berhasil diperbarui.' : 'Data :x berhasil ditambahkan.', ['x' => __($h['judul'])]));
    }

    public function hapus(string $halaman, int $id): RedirectResponse
    {
        $h = $this->halaman($halaman);
        $data = $this->cari($h, $id);
        foreach (Halaman::pemakai($h['tabel']) as $judul => [$tabel, $kolom]) {
            if ($n = DB::table($tabel)->where($kolom, $id)->count()) {
                return to_route('sla.halaman', $halaman)->with('gagal', __('Data ini masih dipakai :n data di :x. Hapus atau pindahkan dulu.', ['n' => $n, 'x' => __($judul)]));
            }
        }
        DB::table($h['tabel'])->delete($id);
        if ($data->dokumen_kontrak ?? null) {
            Storage::disk('local')->delete($data->dokumen_kontrak);
        }

        return to_route('sla.halaman', $halaman)->with('sukses', __('Data :x berhasil dihapus.', ['x' => __($h['judul'])]));
    }

    /** Tombol "Hitung dari tiket" di form laporan. */
    public function hitung(Request $request): JsonResponse
    {
        $d = $request->validate([
            'contract_id' => ['required', 'integer', Rule::exists('sla_contracts', 'id')],
            'periode_mulai' => ['required', 'date_format:Y-m-d'],
            'periode_akhir' => ['required', 'date_format:Y-m-d', 'after_or_equal:periode_mulai'],
        ], [], $this->label($this->halaman('laporan')));

        return response()->json(Hitung::laporan((int) $d['contract_id'], $d['periode_mulai'], $d['periode_akhir']));
    }

    /** Dokumen kontrak dibuka di tab baru. */
    public function dokumen(int $id): Response
    {
        $k = DB::table('sla_contracts')->find($id);
        abort_unless($k?->dokumen_kontrak && Storage::disk('local')->exists($k->dokumen_kontrak), 404);
        $jenis = pathinfo($k->dokumen_kontrak, PATHINFO_EXTENSION);

        return Storage::disk('local')->response($k->dokumen_kontrak, str_replace(['/', '\\', '%'], '-', $k->kode_kontrak).'.'.$jenis, [
            'Content-Type' => self::BERKAS[$jenis] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function halaman(string $nama): array
    {
        return Halaman::semua()[$nama] ?? abort(404);
    }

    private function cari(array $h, int $id): object
    {
        return DB::table($h['tabel'])->find($id) ?? abort(404);
    }

    /** @return array<string, string> */
    private function label(array $h): array
    {
        return array_map(fn (array $k) => __($k['label']), $h['kolom']);
    }

    /** @return array<string, array<int, string>> [kolom => [id => teks]] */
    private function relasi(array $h): array
    {
        return collect(Halaman::RELASI)->intersectByKeys($h['kolom'])->map(fn (array $r) => DB::table($r[0])->orderBy($r[1][0])->get()
            ->mapWithKeys(fn (object $b) => [$b->id => $b->{$r[1][0]}.' - '.$b->{$r[1][1]}])->all())->all();
    }

    /** Isian awal form tambah: nomor kode berikutnya, waktu sekarang, dan bulan ini. */
    private function awal(string $halaman, array $h): array
    {
        $kini = CarbonImmutable::now(Hitung::ZONA);
        $awal = [
            'insiden' => ['waktu_laporan' => $kini->format('Y-m-d\TH:i'), 'status_ticket' => 'Open'],
            'laporan' => ['periode_mulai' => $kini->startOfMonth()->format('Y-m-d'), 'periode_akhir' => $kini->endOfMonth()->format('Y-m-d')],
            'kontrak' => ['tanggal_mulai' => $kini->format('Y-m-d'), 'jenis_kontrak' => 'Customer', 'status' => 'Active'],
            'eskalasi' => ['notifikasi' => 1, 'status' => 'Active'],
        ][$halaman] ?? ['status' => 'Active'];

        if (isset($h['kode'])) {
            [$kolom, $awalan] = $h['kode'];
            $pola = '/^'.preg_quote($awalan, '/').'(\d{1,9})$/';
            $nomor = DB::table($h['tabel'])->pluck($kolom)->map(fn (string $k) => preg_match($pola, $k, $m) ? (int) $m[1] : 0)->max() + 1;
            $awal[$kolom] = $awalan.($halaman === 'prioritas' ? $nomor : str_pad((string) $nomor, 3, '0', STR_PAD_LEFT));
        }

        return $awal;
    }

    /** @return array{0: array, 1: array, 2: array} aturan, pesan, dan nama isian */
    private function aturan(Request $request, string $halaman, array $h, ?int $id): array
    {
        $aturan = [];
        foreach ($h['kolom'] as $nama => $k) {
            if ($k['jenis'] === 'hitung') {
                continue;
            }
            $aturan[$nama] = ['bail', ($k['kosong'] ?? false) ? 'nullable' : 'required', ...match ($k['jenis']) {
                'teks' => ['string', 'max:'.$k['maks']],
                'area' => ['string', 'max:5000'],
                'angka' => ['integer', 'between:'.($k['min'] ?? 0).',9999999'],
                'desimal' => ['numeric', 'between:0,100'],
                'uang' => ['numeric', 'between:0,9999999999999'],
                'pilih' => [Rule::in(array_is_list($k['pilihan']) ? $k['pilihan'] : array_keys($k['pilihan']))],
                'relasi' => ['integer', Rule::exists(Halaman::RELASI[$nama][0], 'id')],
                'tanggal' => ['date_format:Y-m-d'],
                'waktu' => ['date_format:Y-m-d\TH:i'],
                'berkas' => ['file', 'extensions:pdf,png,jpg,jpeg', 'mimes:pdf,png,jpg', 'max:10240'],
            }];
            if (isset($k['setelah'])) {
                $aturan[$nama][] = 'after_or_equal:'.$k['setelah'];
            }
            if (isset($k['sampai'])) {
                $aturan[$nama][] = 'lte:'.$k['sampai'];
            }
        }

        $unik = fn () => Rule::unique($h['tabel'])->ignore($id);
        $pesan = [];
        if (isset($h['kode'])) {
            $aturan[$h['kode'][0]][] = $unik();
        }
        if ($halaman === 'target') {
            $aturan['sla_id'][] = $unik();
            $pesan['sla_id.unique'] = __('SLA ini sudah punya target. Ubah data yang sudah ada.');
        } elseif ($halaman === 'kontrak') {
            $pesan['dokumen_kontrak.extensions'] = $pesan['dokumen_kontrak.mimes'] = __('Dokumen harus PDF, PNG, atau JPG.');
            $pesan['dokumen_kontrak.max'] = __('Dokumen maksimal 10 MB.');
            $pesan['dokumen_kontrak.uploaded'] = __('Dokumen gagal diunggah.');
        } elseif ($halaman === 'eskalasi') {
            $aturan['level'][] = $unik()->where('priority_id', $request->integer('priority_id'));
            $pesan['level.unique'] = __('Level ini sudah ada di prioritas tersebut.');
        } elseif ($halaman === 'laporan') {
            $aturan['periode_akhir'][] = $unik()->where('contract_id', $request->integer('contract_id'))->where('periode_mulai', $request->string('periode_mulai')->value());
            $pesan['periode_akhir.unique'] = __('Laporan kontrak ini untuk periode tersebut sudah ada.');
        } elseif ($halaman === 'insiden') {
            array_unshift($aturan['waktu_respons'], 'required_with:waktu_penyelesaian');
            array_unshift($aturan['waktu_penyelesaian'], 'required_if:status_ticket,Resolved,Closed');
            if ($request->filled('waktu_penyelesaian')) {
                $aturan['status_ticket'][] = Rule::in(['Resolved', 'Closed']);
                $pesan['status_ticket.in'] = __('Waktu Penyelesaian sudah diisi, jadi Status Tiket harus Resolved atau Closed.');
            }
            $pesan['waktu_respons.required_with'] = __('Isi Waktu Respons dulu sebelum Waktu Penyelesaian.');
            $pesan['waktu_penyelesaian.required_if'] = __('Tiket Resolved atau Closed harus punya Waktu Penyelesaian.');
        }

        return [$aturan, $pesan, $this->label($h)];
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
        if (isset($k['pilihan']) || isset($k['lencana'])) {
            $asli = isset($k['pilihan']) && ! array_is_list($k['pilihan']) ? $k['pilihan'][(int) $nilai] : $nilai;
            $teks = $asli === $nilai ? $nilai : __($asli);

            return ['t' => $teks, 'u' => $teks, 'w' => Halaman::WARNA[$asli] ?? 'biasa'];
        }
        if (in_array($k['jenis'], ['angka', 'desimal', 'uang'], true) || isset($k['satuan'])) {
            $angka = $this->angka((float) $nilai);

            return ['t' => match ($k['satuan'] ?? null) {
                null => $angka,
                '%' => "{$angka}%",
                'Rp' => "Rp {$angka}",
                default => $angka.' '.__($k['satuan']),
            }, 'u' => (float) $nilai];
        }
        $teks = match ($k['jenis']) {
            'relasi' => $relasi[$nilai] ?? '-',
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

        return ($jenis === 'waktu' ? $w->setTimezone(Hitung::ZONA) : $w)->locale(app()->getLocale());
    }

    private function teksWaktu(?string $nilai): string
    {
        return $nilai ? $this->waktu($nilai, 'waktu')->translatedFormat('j F Y H:i') : '-';
    }
}
