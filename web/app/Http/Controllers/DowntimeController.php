<?php

namespace App\Http\Controllers;

use App\Models\DowntimePelanggan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Downtime All Customer > Retail: daftar gangguan per bulan. Corporate mewarisinya (DowntimeCorporateController). */
class DowntimeController extends Controller
{
    protected const SEGMEN = 'retail';

    /** Pilihan vendor; null = segmen ini tidak memakai vendor. */
    protected function vendor(): ?Collection
    {
        return null;
    }

    public function index(Request $request): View
    {
        $sekarang = CarbonImmutable::now(DowntimePelanggan::ZONA)->format('Y-m');
        $bulan = $request->query('bulan');
        $bulan = is_string($bulan) && ($bulan === 'semua' || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) ? $bulan : $sekarang;

        $daftarBulan = $this->data()->selectRaw('distinct substr(start_time, 1, 7) as bulan')->pluck('bulan')
            ->push($sekarang, ...($bulan === 'semua' ? [] : [$bulan]))->unique()->sortDesc()
            ->mapWithKeys(fn (string $b) => [$b => $this->namaBulan($b)]);

        $daftarVendor = $this->vendor();
        // Vendor yang tidak dikenal = semua vendor.
        $vendor = $daftarVendor?->contains($request->query('vendor')) ? $request->query('vendor') : '';

        $baris = $this->data()
            ->when($vendor !== '', fn (Builder $q) => $q->where('vendor', $vendor))
            ->when($bulan !== 'semua', fn (Builder $q) => $q->where('start_time', '>=', "{$bulan}-01 00:00:00")
                ->where('start_time', '<', CarbonImmutable::parse("{$bulan}-01")->addMonth()->format('Y-m-d H:i:s')))
            ->orderByDesc('start_time')->orderByDesc('id')->get()->map->barisTabel();

        return view('downtime.index', [
            'segmen' => static::SEGMEN,
            'rute' => $this->rute(),
            'daftarVendor' => $daftarVendor,
            'vendor' => $vendor,
            'baris' => $baris,
            'bulan' => $bulan,
            'daftarBulan' => $daftarBulan,
            'periode' => $bulan === 'semua' ? __('Semua Bulan') : $daftarBulan[$bulan],
        ]);
    }

    public function form(Request $request, ?int $id = null): View
    {
        return view('downtime.form', [
            'rute' => $this->rute(),
            'daftarVendor' => $this->vendor(),
            'vendor' => $request->query('vendor'),
            'd' => $id ? $this->data()->findOrFail($id) : null,
            'saran' => collect(['client', 'jenis_layanan', 'solver'])
                ->mapWithKeys(fn (string $k) => [$k => $this->data()->distinct()->orderBy($k)->pluck($k)]),
        ]);
    }

    public function simpan(Request $request, ?int $id = null): RedirectResponse
    {
        $waktu = 'date_format:Y-m-d\TH:i';
        $vendor = $this->vendor();
        $isi = $request->validate([
            'client' => ['required', 'string', 'max:150'],
            ...($vendor ? ['vendor' => ['required', 'string', Rule::in($vendor)]] : []),
            'jenis_layanan' => ['required', 'string', 'max:100'],
            'solver' => ['required', 'string', 'max:150'],
            'start_time' => ['required', $waktu],
            'finish_time' => ['required', $waktu, 'after_or_equal:start_time'],
            'problem' => ['required', 'string', 'max:5000'],
            'action' => ['required', 'string', 'max:5000'],
            'note' => ['nullable', 'string', 'max:5000'],
            'backup_start' => ['nullable', 'required_with:backup_finish', $waktu],
            'backup_finish' => ['nullable', 'required_with:backup_start', $waktu, 'after_or_equal:backup_start'],
        ], [
            'vendor.in' => __('Pilih vendor dari Data Pelanggan.'),
            '*.after_or_equal' => __('Finish Time tidak boleh sebelum Start Time.'),
            '*.required_with' => __('Isi Start Time dan Finish Time backup, atau kosongkan keduanya.'),
        ], [
            'client' => 'Client', 'vendor' => 'Vendor', 'jenis_layanan' => __('Jenis Layanan'), 'solver' => 'Solver', 'start_time' => 'Start Time', 'finish_time' => 'Finish Time',
            'problem' => 'Problem', 'action' => 'Action', 'note' => 'Note', 'backup_start' => 'Start Time', 'backup_finish' => 'Finish Time',
        ]);
        foreach (['start_time', 'finish_time', 'backup_start', 'backup_finish'] as $k) {
            $isi[$k] = isset($isi[$k]) ? str_replace('T', ' ', $isi[$k]).':00' : null;
        }

        $d = $id ? $this->data()->findOrFail($id) : new DowntimePelanggan(['segmen' => static::SEGMEN]);
        $d->fill($isi)->save();

        return $this->kembali($d)
            ->with('sukses', __($id ? 'Data gangguan :x berhasil diperbarui.' : 'Data gangguan :x berhasil ditambahkan.', ['x' => $d->client]));
    }

    public function hapus(int $id): RedirectResponse
    {
        $d = $this->data()->findOrFail($id);
        $d->delete();

        return $this->kembali($d)->with('sukses', __('Data gangguan :x berhasil dihapus.', ['x' => $d->client]));
    }

    private function data(): Builder
    {
        return DowntimePelanggan::where('segmen', static::SEGMEN);
    }

    /** Halaman bulan gangguannya; di Corporate juga vendornya. */
    private function kembali(DowntimePelanggan $d): RedirectResponse
    {
        return to_route($this->rute(), array_filter(['vendor' => $d->vendor, 'bulan' => substr($d->start_time, 0, 7)]));
    }

    private function rute(): string
    {
        return 'downtime-'.static::SEGMEN;
    }

    private function namaBulan(string $bulan): string
    {
        return CarbonImmutable::parse("{$bulan}-01")->locale(app()->getLocale())->translatedFormat('F Y');
    }
}
