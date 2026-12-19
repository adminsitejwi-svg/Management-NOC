<?php

namespace App\Http\Controllers;

use App\Models\Interkoneksi;
use App\Models\LokasiDc;
use App\Services\Sinkron;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Infrastructure > Data Center & Interkoneksi, mengikuti halaman Interkoneksi di portal dev.jwi.id. Saringan dan tabelnya dikerjakan js/interkoneksi.js. */
class InterkoneksiController extends Controller
{
    private const SUMBER = ['PT. Juragan Wifi Indonesia', 'PT. Genezis Mitra Technology', 'PT. Norlec Technologi Indonesia'];

    private const STATUS = ['Active', 'Terminate'];

    /** ekstensi => jenis berkas yang dikirim ke browser */
    private const JENIS = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];

    public function index(): View
    {
        return view('infrastruktur.interkoneksi', [
            'dc' => LokasiDc::orderBy('nama_dc')->orderBy('id')->get(['id', 'nama_dc', 'lokasi_rak', 'alamat_dc']),
            'interkoneksi' => Interkoneksi::orderBy('kode_interkoneksi')->get()->map(fn (Interkoneksi $i) => [
                'file_dokumen' => $i->file_dokumen !== null,
                'created_at' => $i->created_at?->timezone('Asia/Jakarta')->translatedFormat('j F Y H:i'),
            ] + $i->toArray()),
            'sumber' => self::SUMBER,
            'status' => self::STATUS,
            'portal' => Sinkron::idLokal(),
        ]);
    }

    public function simpanDc(Request $request, ?LokasiDc $lokasi = null): RedirectResponse
    {
        $isi = $this->isian($request, ['nama_dc', 'alamat_dc', 'lokasi_rak']);
        $salah = $this->periksa($isi, [
            'nama_dc' => ['required', 'max:255'],
            'alamat_dc' => ['required', 'max:5000'],
            'lokasi_rak' => ['required', 'max:255'],
        ]);
        if ($salah) {
            return $this->gagal('dc', $isi, $lokasi, $salah);
        }
        $lokasi ? $lokasi->update($isi) : LokasiDc::create($isi);

        return $this->selesai($lokasi ? __('Data Center berhasil diperbarui.') : __('Data Center berhasil ditambahkan.'));
    }

    public function hapusDc(LokasiDc $lokasi): RedirectResponse
    {
        if ($n = $lokasi->interkoneksi()->count()) {
            return to_route('infrastruktur.interkoneksi')
                ->with('gagal', __('Data Center masih dipakai :n data interkoneksi. Pindahkan atau hapus data interkoneksinya dulu.', ['n' => $n]));
        }
        $lokasi->delete();

        return $this->selesai(__('Data Center berhasil dihapus.'));
    }

    public function simpan(Request $request, ?Interkoneksi $interkoneksi = null): RedirectResponse
    {
        $isi = $this->isian($request, ['kode_interkoneksi', 'customer', 'data_center_id', 'sumber', 'tujuan', 'label_kabel', 'status', 'note']);
        $salah = $this->periksa($isi + ['file_dokumen' => $request->file('file_dokumen')], [
            'kode_interkoneksi' => ['required', 'max:100', Rule::unique('d_interkoneksi')->ignore($interkoneksi)],
            'customer' => ['required', 'max:255'],
            'data_center_id' => ['required', Rule::exists('md_data_center', 'id')],
            'sumber' => ['required', Rule::in(self::SUMBER)],
            'tujuan' => ['required', 'max:255'],
            'label_kabel' => ['nullable', 'max:255'],
            'status' => ['nullable', Rule::in(self::STATUS)],
            'note' => ['nullable', 'max:5000'],
            'file_dokumen' => ['nullable', 'file', 'extensions:pdf,png,jpg,jpeg', 'mimes:pdf,png,jpg', 'max:10240'],
        ]);
        if ($salah) {
            return $this->gagal('ik', $isi, $interkoneksi, $salah);
        }

        $lama = $interkoneksi?->file_dokumen;
        if ($berkas = $request->file('file_dokumen')) {
            $nama = $berkas->storeAs('interkoneksi', Str::lower(Str::ulid()).'.'.Str::lower($berkas->getClientOriginalExtension()), 'local');
            if (! $nama) {
                return $this->gagal('ik', $isi, $interkoneksi, __('File Dokumen gagal disimpan.'));
            }
            $isi += ['file_dokumen' => $nama, 'file_dokumen_asli' => Str::limit($berkas->getClientOriginalName(), 250, '')];
        } elseif ($request->boolean('hapus_dokumen')) {
            $isi += ['file_dokumen' => null, 'file_dokumen_asli' => null];
        }
        $interkoneksi ? $interkoneksi->update($isi) : Interkoneksi::create($isi);
        if ($lama !== null && array_key_exists('file_dokumen', $isi)) {
            Storage::disk('local')->delete($lama);
        }

        return $this->selesai($interkoneksi ? __('Data Interkoneksi berhasil diperbarui.') : __('Data Interkoneksi berhasil ditambahkan.'));
    }

    public function hapus(Interkoneksi $interkoneksi): RedirectResponse
    {
        $interkoneksi->delete();
        if ($interkoneksi->file_dokumen !== null) {
            Storage::disk('local')->delete($interkoneksi->file_dokumen);
        }

        return $this->selesai(__('Data Interkoneksi berhasil dihapus.'));
    }

    /** Dokumen dibuka di tab baru. */
    public function dokumen(Interkoneksi $interkoneksi): Response
    {
        $berkas = $interkoneksi->file_dokumen;
        abort_unless($berkas !== null && Storage::disk('local')->exists($berkas), 404);
        $nama = str_replace(['/', '\\', '%'], '-', $interkoneksi->file_dokumen_asli ?: basename($berkas));

        return Storage::disk('local')->response($berkas, $nama, [
            'Content-Type' => self::JENIS[Str::lower(pathinfo($berkas, PATHINFO_EXTENSION))] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Isian kosong disimpan null. */
    private function isian(Request $request, array $kolom): array
    {
        return collect($kolom)->mapWithKeys(function (string $k) use ($request) {
            $nilai = $request->input($k);
            $nilai = is_scalar($nilai) ? trim((string) $nilai) : '';

            return [$k => $nilai === '' ? null : $nilai];
        })->all();
    }

    private function periksa(array $isi, array $aturan): ?string
    {
        $nama = [
            'nama_dc' => 'Nama Data Center', 'alamat_dc' => 'Lokasi Data Center (Alamat)', 'lokasi_rak' => 'Lokasi Rak', 'kode_interkoneksi' => 'Kode Interkoneksi', 'customer' => 'Customer',
            'data_center_id' => 'Data Center', 'sumber' => 'Sumber', 'tujuan' => 'Tujuan', 'label_kabel' => 'Label Kabel', 'status' => 'Status', 'note' => 'Note', 'file_dokumen' => 'Dokumen',
        ];
        $jenis = __('File Dokumen harus PDF, PNG, atau JPG.');

        $galat = Validator::make($isi, array_map(fn (array $a) => ['bail', ...$a], $aturan), [
            'max' => __(':Attribute maksimal :max karakter.'),
            'kode_interkoneksi.unique' => __('Kode Interkoneksi sudah dipakai.'),
            'file_dokumen.extensions' => $jenis,
            'file_dokumen.mimes' => $jenis,
            'file_dokumen.max' => __('File Dokumen maksimal 10 MB.'),
            'file_dokumen.uploaded' => __('File Dokumen gagal diunggah.'),
        ], array_map(fn (string $n) => __($n), $nama))->errors()->all();

        return $galat ? implode(' ', $galat) : null;
    }

    /** Pop up dibuka lagi berisi isian terakhir dan pesan salahnya. */
    private function gagal(string $form, array $isi, ?Model $data, string $pesan): RedirectResponse
    {
        return to_route('infrastruktur.interkoneksi')->with('form_lama', ['form' => $form, 'pesan' => $pesan, 'isi' => ['id' => $data?->getKey()] + $isi]);
    }

    private function selesai(string $pesan): RedirectResponse
    {
        return to_route('infrastruktur.interkoneksi')->with('sukses', $pesan);
    }
}
