<?php

namespace App\Http\Controllers;

use App\Models\PengirimanPerangkat;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Pengiriman Perangkat (menu Device Delivery). Tampilan dan fiturnya mengikuti Jadwal Pemeliharaan, ditambah berkas bukti. */
class PengirimanController extends Controller
{
    /** Judul kolom tabel, urut sesuai isi sel di index(). */
    public const KOLOM = ['Nomor Resi', 'Tanggal Kirim', 'Pengirim', 'Penerima', 'Asal', 'Tujuan', 'Perangkat', 'Ekspedisi', 'Status', 'Keterangan', 'Bukti Foto', 'Bukti Tanda Terima'];

    /** ekstensi => jenis berkas yang dikirim ke browser */
    private const JENIS = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function index(Request $request): View
    {
        $semua = PengirimanPerangkat::orderByDesc('tanggal_kirim')->orderByDesc('id')->get();
        $saring = collect(PengirimanPerangkat::STATUS)->mapWithKeys(fn (string $s) => [Str::slug($s) => ['status', $s]])->all();
        $pilihan = $request->query('tampil');
        $tampil = is_string($pilihan) && isset($saring[$pilihan]) ? $pilihan : '';

        $baris = ($tampil ? $semua->where(...$saring[$tampil]) : $semua)->values()->map(fn (PengirimanPerangkat $p) => [
            'id' => $p->id,
            'isi' => [
                $this->sel($p->nomor_resi),
                ['t' => CarbonImmutable::parse($p->tanggal_kirim)->locale(app()->getLocale())->translatedFormat('l, j F Y'), 'u' => $p->tanggal_kirim],
                $this->sel($p->pengirim),
                $this->sel($p->penerima),
                $this->sel($p->asal),
                $this->sel($p->tujuan),
                $this->sel($p->perangkat),
                $this->sel(__($p->ekspedisi)),
                ['t' => __($p->status), 'u' => __($p->status), 'w' => PengirimanPerangkat::WARNA[$p->status] ?? 'biasa'],
                $this->sel($p->keterangan),
                $this->selBukti($p, 'foto'),
                $this->selBukti($p, 'tanda_terima'),
            ],
            'dibuat' => $this->waktu($p->created_at),
            'diperbarui' => $this->waktu($p->updated_at),
        ]);

        return view('pengiriman.index', [
            'baris' => $baris,
            'tampil' => $tampil,
            'jumlah' => ['' => $semua->count()] + array_map(fn (array $s) => $semua->where(...$s)->count(), $saring),
        ]);
    }

    public function form(?PengirimanPerangkat $pengiriman = null): View
    {
        return view('pengiriman.form', [
            'p' => $pengiriman,
            'data' => $pengiriman ? $pengiriman->only($pengiriman->getFillable()) : [
                'tanggal_kirim' => CarbonImmutable::now(PengirimanPerangkat::ZONA)->format('Y-m-d'),
                'status' => 'Proses',
            ],
        ]);
    }

    public function simpan(Request $request, ?PengirimanPerangkat $pengiriman = null): RedirectResponse
    {
        $aturan = [
            'nomor_resi' => ['nullable', 'required_unless:ekspedisi,'.PengirimanPerangkat::INTERNAL, 'string', 'max:100'],
            'tanggal_kirim' => ['required', 'date_format:Y-m-d'],
            'pengirim' => ['required', 'string', 'max:100'],
            'penerima' => ['required', 'string', 'max:100'],
            'asal' => ['required', 'string', 'max:50'],
            'tujuan' => ['required', 'string', 'max:50'],
            'perangkat' => ['required', Rule::in(PengirimanPerangkat::PERANGKAT)],
            'ekspedisi' => ['required', Rule::in(PengirimanPerangkat::EKSPEDISI)],
            'status' => ['required', Rule::in(PengirimanPerangkat::STATUS)],
            'keterangan' => ['nullable', 'string', 'max:5000'],
        ];
        $pesan = ['nomor_resi.required_unless' => __('Nomor Resi wajib diisi, kecuali untuk Kurir Internal.')];
        $label = [
            'nomor_resi' => __('Nomor Resi'), 'tanggal_kirim' => __('Tanggal Kirim'), 'pengirim' => __('Pengirim'), 'penerima' => __('Penerima'),
            'asal' => __('Asal'), 'tujuan' => __('Tujuan'), 'perangkat' => __('Perangkat'), 'ekspedisi' => __('Ekspedisi'), 'status' => __('Status'),
            'keterangan' => __('Keterangan'),
        ];
        foreach (PengirimanPerangkat::BUKTI as $kolom => [$judul, $ekstensi]) {
            $jenis = implode(',', $ekstensi);
            $aturan[$kolom] = ['bail', 'nullable', 'file', "extensions:{$jenis}", "mimes:{$jenis}", 'max:10240'];
            $x = ['x' => __($judul)];
            $pesan["{$kolom}.extensions"] = $pesan["{$kolom}.mimes"] = __(':x harus :jenis.', $x + ['jenis' => $this->daftarJenis($ekstensi)]);
            $pesan["{$kolom}.max"] = __(':x maksimal 10 MB.', $x);
            $pesan["{$kolom}.file"] = $pesan["{$kolom}.uploaded"] = __(':x gagal diunggah.', $x);
        }
        $isi = array_diff_key($request->validate($aturan, $pesan, $label), PengirimanPerangkat::BUKTI);
        $isi += ['nomor_resi' => null];

        $baru = [];
        $buang = [];
        foreach (PengirimanPerangkat::BUKTI as $kolom => [$judul]) {
            if ($berkas = $request->file($kolom)) {
                $nama = $berkas->storeAs('pengiriman', Str::lower(Str::ulid()).'.'.Str::lower($berkas->getClientOriginalExtension()), 'local');
                if (! $nama) {
                    Storage::disk('local')->delete($baru);
                    throw ValidationException::withMessages([$kolom => __(':x gagal diunggah.', ['x' => __($judul)])]);
                }
                $isi[$kolom] = $baru[] = $nama;
            } elseif ($request->boolean("hapus_{$kolom}")) {
                $isi[$kolom] = null;
            }
            if (array_key_exists($kolom, $isi)) {
                $buang[] = $pengiriman?->$kolom;
            }
        }

        $pengiriman ? $pengiriman->update($isi) : $pengiriman = PengirimanPerangkat::create($isi);
        Storage::disk('local')->delete(array_filter($buang));

        return to_route('pengiriman')->with('sukses', __($pengiriman->wasRecentlyCreated ? 'Pengiriman :x berhasil ditambahkan.' : 'Pengiriman :x berhasil diperbarui.', ['x' => $pengiriman->sebutan()]));
    }

    public function hapus(PengirimanPerangkat $pengiriman): RedirectResponse
    {
        $pengiriman->delete();
        Storage::disk('local')->delete(array_filter([$pengiriman->foto, $pengiriman->tanda_terima]));

        return to_route('pengiriman')->with('sukses', __('Pengiriman :x berhasil dihapus.', ['x' => $pengiriman->sebutan()]));
    }

    /** Foto atau tanda terima, dibuka di tab baru. */
    public function bukti(PengirimanPerangkat $pengiriman, string $jenis): Response
    {
        $berkas = $pengiriman->$jenis; // nama kolomnya dibatasi di routes/web.php
        abort_unless($berkas !== null && Storage::disk('local')->exists($berkas), 404);

        return Storage::disk('local')->response($berkas, null, [
            'Content-Type' => self::JENIS[pathinfo($berkas, PATHINFO_EXTENSION)] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** ['jpg', 'jpeg', 'png'] => "JPG, PNG" */
    public static function daftarJenis(array $ekstensi): string
    {
        return Str::upper(implode(', ', array_diff($ekstensi, ['jpeg'])));
    }

    /** Satu sel tabel untuk js/sla.js: t = teks, u = nilai pengurut. */
    private function sel(?string $teks): array
    {
        return $teks === null || $teks === '' ? ['t' => '-', 'u' => ''] : ['t' => $teks, 'u' => $teks];
    }

    /** Tautan ke berkas buktinya, dibuka di tab baru (b). */
    private function selBukti(PengirimanPerangkat $p, string $kolom): array
    {
        return $p->$kolom === null ? $this->sel(null) : $this->sel(__('Lihat')) + ['a' => route('pengiriman.bukti', [$p, $kolom]), 'b' => true];
    }

    private function waktu(?\DateTimeInterface $w): string
    {
        return $w ? CarbonImmutable::instance($w)->setTimezone(PengirimanPerangkat::ZONA)->locale(app()->getLocale())->translatedFormat('j F Y H:i') : '-';
    }
}
