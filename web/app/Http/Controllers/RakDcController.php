<?php

namespace App\Http\Controllers;

use App\Models\DataCenter;
use App\Models\PerangkatRak;
use App\Models\Rak;
use App\Services\Sinkron;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Infrastructure > Data Rak DC, mengikuti halaman DataRakDC di portal dev.jwi.id. Saringan dan gambar raknya dikerjakan js/rak-dc.js. */
class RakDcController extends Controller
{
    private const WARNA = ['#a9dfd8', '#fcb859', '#6cc5f7', '#f2c8ed', '#c4b5fd', '#86efac', '#fda4af', '#cbd5e1'];

    private const ANGKA_U = 'regex:/^\d{1,3}(\.\d{1,2})?$/';

    private const ANGKA_CM = 'regex:/^\d{1,6}(\.\d{1,2})?$/';

    public function index(): View
    {
        $dc = DataCenter::orderBy('id')->get();
        $rak = Rak::with('perangkat')->get();
        $perangkat = $rak->flatMap->perangkat;

        $jenis = $perangkat->pluck('jenis_perangkat')->unique()->all();
        natcasesort($jenis);

        return view('infrastruktur.rak-dc', [
            'dc' => $dc->map(fn (DataCenter $d) => ['created_at' => $d->created_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i')] + $d->toArray()),
            'rak' => $rak->map(fn (Rak $r) => $this->angka($r->withoutRelations(), ['ukuran_u', 'tinggi_cm', 'lebar_cm', 'kedalaman_cm']))->values(),
            'perangkat' => $perangkat->map(fn (PerangkatRak $p) => $this->angka($p, ['ukuran_u', 'posisi_u']))->values(),
            'warna' => collect(array_values($jenis))->map(fn (string $nama, int $i) => [$nama, self::WARNA[$i % count(self::WARNA)]]),
            'palet' => self::WARNA,
            'portal' => Sinkron::idLokal(),
            'kodeBaru' => DataCenter::kodeBerikutnya(),
        ]);
    }

    /** Kode DC selalu otomatis; kiriman kode dari form diabaikan. */
    public function simpanDc(Request $request, ?DataCenter $dc = null): RedirectResponse
    {
        $isi = $this->isian($request, ['nama_dc', 'alamat', 'gedung', 'lantai', 'pic', 'kontak', 'status', 'keterangan']);
        $salah = $this->periksa($isi, [
            'nama_dc' => ['required', 'max:150'],
            'alamat' => ['nullable', 'max:5000'],
            'gedung' => ['nullable', 'max:100'],
            'lantai' => ['nullable', 'max:50'],
            'pic' => ['nullable', 'max:150'],
            'kontak' => ['nullable', 'max:30'],
        ]);
        if ($salah) {
            return $this->gagal('dc', $isi, $dc, $salah);
        }

        if ($dc) {
            $dc->update($isi);

            return $this->selesai(__('Data Center berhasil diperbarui.'));
        }
        $baru = DataCenter::create(['kode_dc' => DataCenter::kodeBerikutnya()] + $isi);

        return $this->selesai(__('Data Center :kode berhasil ditambahkan.', ['kode' => $baru->kode_dc]));
    }

    public function hapusDc(DataCenter $dc): RedirectResponse
    {
        if ($n = $dc->rak()->count()) {
            return to_route('infrastruktur')->with('gagal', __('Data Center masih memiliki :n rak. Hapus atau pindahkan raknya lebih dulu.', ['n' => $n]));
        }
        $dc->delete();

        return $this->selesai(__('Data Center berhasil dihapus.'));
    }

    public function simpanRak(Request $request, ?Rak $rak = null): RedirectResponse
    {
        $isi = $this->isian($request, ['data_center_id', 'kode_rak', 'nama_rak', 'ukuran_u', 'tinggi_cm', 'lebar_cm', 'kedalaman_cm', 'lokasi_rak', 'kapasitas_listrik', 'status', 'keterangan']);
        $salah = $this->periksa($isi, [
            'data_center_id' => ['required', Rule::exists('md_data_center_dc', 'id')],
            'kode_rak' => ['required', 'max:50', Rule::unique('md_data_rak')->where('data_center_id', $isi['data_center_id'])->ignore($rak)],
            'nama_rak' => ['required', 'max:100'],
            'ukuran_u' => ['required', self::ANGKA_U, 'numeric', 'min:1'],
            'tinggi_cm' => ['nullable', self::ANGKA_CM],
            'lebar_cm' => ['nullable', self::ANGKA_CM],
            'kedalaman_cm' => ['nullable', self::ANGKA_CM],
            'lokasi_rak' => ['nullable', 'max:150'],
            'kapasitas_listrik' => ['nullable', 'max:50'],
        ]);

        // Rak tidak boleh lebih kecil dari posisi perangkat yang sudah terpasang.
        if (! $salah && $rak) {
            $batas = PerangkatRak::seratus($isi['ukuran_u']) + 100;
            $lewat = $rak->perangkat()->whereNotNull('posisi_u')->get()->first(fn (PerangkatRak $p) => $p->rentang()[1] > $batas);
            if ($lewat) {
                $salah = __('Ukuran rak terlalu kecil: perangkat :kode terpasang di :posisi.', ['kode' => $lewat->kode_perangkat, 'posisi' => $lewat->labelU()]);
            }
        }
        if ($salah) {
            return $this->gagal('rak', $isi, $rak, $salah);
        }
        $rak ? $rak->update($isi) : Rak::create($isi);

        return $this->selesai($rak ? __('Data Rak berhasil diperbarui.') : __('Data Rak berhasil ditambahkan.'));
    }

    public function hapusRak(Rak $rak): RedirectResponse
    {
        if ($n = $rak->perangkat()->count()) {
            return to_route('infrastruktur')->with('gagal', __('Rak masih berisi :n perangkat. Hapus atau pindahkan perangkatnya lebih dulu.', ['n' => $n]));
        }
        $rak->delete();

        return $this->selesai(__('Data Rak berhasil dihapus.'));
    }

    public function simpanPerangkat(Request $request, ?PerangkatRak $perangkat = null): RedirectResponse
    {
        $isi = $this->isian($request, ['data_rak_id', 'kode_perangkat', 'nama_perangkat', 'jenis_perangkat', 'merk', 'model', 'serial_number', 'ukuran_u', 'posisi_u', 'ip_address', 'mac_address', 'tanggal_pasang', 'status', 'keterangan']);
        $salah = $this->periksa($isi, [
            'data_rak_id' => ['required', Rule::exists('md_data_rak', 'id')],
            'kode_perangkat' => ['required', 'max:50', Rule::unique('md_data_perangkat')->ignore($perangkat)],
            'nama_perangkat' => ['required', 'max:150'],
            'jenis_perangkat' => ['required', 'max:100'],
            'merk' => ['nullable', 'max:100'],
            'model' => ['nullable', 'max:100'],
            'serial_number' => ['nullable', 'max:150'],
            'ukuran_u' => ['required', self::ANGKA_U, 'numeric', 'gt:0'],
            'posisi_u' => ['nullable', self::ANGKA_U, 'numeric', 'min:1'],
            'ip_address' => ['nullable', 'ip'],
            'mac_address' => ['nullable', 'regex:/^([0-9A-Fa-f]{2}[:-]){5}[0-9A-Fa-f]{2}$/'],
            'tanggal_pasang' => ['nullable', 'date_format:Y-m-d'],
        ]) ?? $this->cekPosisi($isi, $perangkat);
        if ($salah) {
            return $this->gagal('perangkat', $isi, $perangkat, $salah);
        }
        $perangkat ? $perangkat->update($isi) : PerangkatRak::create($isi);

        return $this->selesai($perangkat ? __('Data Perangkat berhasil diperbarui.') : __('Data Perangkat berhasil ditambahkan.'));
    }

    public function hapusPerangkat(PerangkatRak $perangkat): RedirectResponse
    {
        $perangkat->delete();

        return $this->selesai(__('Data Perangkat berhasil dihapus.'));
    }

    /** Perangkat harus muat di raknya dan tidak menimpa perangkat lain. */
    private function cekPosisi(array $isi, ?PerangkatRak $sendiri): ?string
    {
        if ($isi['posisi_u'] === null) {
            return null;
        }
        $rak = Rak::findOrFail($isi['data_rak_id']);
        [$awal, $akhir] = (new PerangkatRak($isi))->rentang();

        if ($akhir > PerangkatRak::seratus($rak->ukuran_u) + 100) {
            return __('Perangkat melebihi tinggi rak :kode (:u).', ['kode' => $rak->kode_rak, 'u' => (float) $rak->ukuran_u.'U']);
        }
        $bentrok = $rak->perangkat()->whereNotNull('posisi_u')->whereKeyNot($sendiri?->id)->get()
            ->first(fn (PerangkatRak $p) => $awal < $p->rentang()[1] && $p->rentang()[0] < $akhir);

        return $bentrok ? __('Posisi bentrok dengan perangkat :kode di :posisi.', ['kode' => $bentrok->kode_perangkat, 'posisi' => $bentrok->labelU()]) : null;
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
            'data_center_id' => 'Data Center', 'data_rak_id' => 'Rak', 'nama_dc' => 'Nama DC', 'alamat' => 'Alamat', 'gedung' => 'Gedung', 'lantai' => 'Lantai', 'pic' => 'PIC',
            'kontak' => 'Kontak', 'kode_rak' => 'Kode Rak', 'nama_rak' => 'Nama Rak', 'ukuran_u' => 'Ukuran (U)', 'tinggi_cm' => 'Tinggi (cm)', 'lebar_cm' => 'Lebar (cm)',
            'kedalaman_cm' => 'Kedalaman (cm)', 'lokasi_rak' => 'Lokasi Rak', 'kapasitas_listrik' => 'Kapasitas Listrik', 'kode_perangkat' => 'Kode Perangkat',
            'nama_perangkat' => 'Nama Perangkat', 'jenis_perangkat' => 'Jenis Perangkat', 'merk' => 'Merk', 'model' => 'Model', 'serial_number' => 'Serial Number',
            'posisi_u' => 'Posisi U', 'ip_address' => 'IP Address', 'mac_address' => 'MAC Address', 'tanggal_pasang' => 'Tanggal Pasang', 'status' => 'Status', 'keterangan' => 'Keterangan',
        ];
        $aturan += ['status' => ['required', 'in:0,1'], 'keterangan' => ['nullable', 'max:5000']];
        $angka = __(':Attribute harus berupa angka dengan maksimal 2 desimal.');

        $galat = Validator::make($isi, array_map(fn (array $a) => ['bail', ...$a], $aturan), [
            'regex' => $angka,
            'numeric' => $angka,
            'min' => __(':Attribute minimal :min.'),
            'gt' => __(':Attribute harus lebih dari 0.'),
            'max' => __(':Attribute maksimal :max karakter.'),
            'date_format' => __(':Attribute tidak benar.'),
            'kode_rak.unique' => __('Kode Rak sudah dipakai di Data Center ini.'),
            'kode_perangkat.unique' => __('Kode Perangkat sudah dipakai.'),
            'mac_address.regex' => __('Format MAC Address tidak valid, contoh AA:BB:CC:DD:EE:FF.'),
        ], array_map(fn (string $n) => __($n), $nama))->errors()->all();

        return $galat ? implode(' ', $galat) : null;
    }

    /** Pop up dibuka lagi berisi isian terakhir dan pesan salahnya. */
    private function gagal(string $form, array $isi, ?Model $data, string $pesan): RedirectResponse
    {
        return to_route('infrastruktur')->with('form_lama', ['form' => $form, 'pesan' => $pesan, 'isi' => ['id' => $data?->getKey()] + $isi]);
    }

    private function selesai(string $pesan): RedirectResponse
    {
        return to_route('infrastruktur')->with('sukses', $pesan);
    }

    private function angka(Model $data, array $kolom): array
    {
        $isi = $data->toArray();
        foreach ($kolom as $k) {
            $isi[$k] = $isi[$k] === null ? null : (float) $isi[$k];
        }

        return $isi;
    }
}
