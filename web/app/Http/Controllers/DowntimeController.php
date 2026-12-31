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

/** Downtime All Customer > Retail: daftar gangguan per bulan. Corporate mewarisinya (DowntimeCorporateController), begitu juga Monthly Report dan Weekly Report. */
class DowntimeController extends Controller
{
    protected const SEGMEN = 'retail';

    /** Awalan nama rute. */
    protected const RUTE = 'downtime-retail';

    protected const JUDUL = 'Downtime Retail';

    protected const KETERANGAN = 'Rekap gangguan pelanggan retail per bulan: durasi, problem, action, solver, dan pemakaian backup';

    protected const IKON = 'jam';

    /** Punya tombol Export PDF berisi laporan analitik (rute RUTE.analitik). */
    protected const ANALITIK = false;

    /** Periode daftarnya, juga nama parameternya di alamat: "bulan" atau "minggu". */
    protected const SATUAN = 'bulan';

    protected const SEMUA = 'Semua Bulan';

    /** Pilihan vendor; null = segmen ini tidak memakai vendor. */
    protected function vendor(): ?Collection
    {
        return null;
    }

    public function index(Request $request): View
    {
        $dipilih = $this->periode($request);

        $daftarPeriode = $this->data()->selectRaw('distinct substr(start_time, 1, 10) as tanggal')->pluck('tanggal')
            ->map(fn (string $t) => $this->kunci(CarbonImmutable::parse($t)))
            ->push($this->periodeIni(), ...($dipilih === 'semua' ? [] : [$dipilih]))->unique()->sortDesc()
            ->mapWithKeys(fn (string $p) => [$p => $this->namaPeriode($p)]);

        return view('downtime.index', [
            'judul' => static::JUDUL,
            'keterangan' => static::KETERANGAN,
            'ikonHalaman' => static::IKON,
            'rute' => static::RUTE,
            'daftarVendor' => $this->vendor(),
            'baris' => $this->daftar($dipilih)->map->barisTabel(),
            'analitik' => static::ANALITIK,
            'satuan' => static::SATUAN,
            'semua' => __(static::SEMUA),
            'dipilih' => $dipilih,
            'daftarPeriode' => $daftarPeriode,
            'periode' => $daftarPeriode[$dipilih] ?? __(static::SEMUA),
        ]);
    }

    public function form(?int $id = null): View
    {
        $d = $id ? $this->data()->findOrFail($id) : null;

        return view('downtime.form', [
            'rute' => static::RUTE,
            'daftarVendor' => $this->vendor(),
            'd' => $d,
            'kembali' => $this->alamat($d),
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
            'vendor.in' => __('Pilih vendor dari Data Vendor.'),
            '*.after_or_equal' => __('Finish Time tidak boleh sebelum Start Time.'),
            '*.required_with' => __('Isi Start Time dan Finish Time backup, atau kosongkan keduanya.'),
        ], [
            'client' => 'Client', 'vendor' => 'Vendor', 'jenis_layanan' => __('Jenis Layanan'), 'solver' => 'Solver', 'start_time' => 'Start Time', 'finish_time' => 'Finish Time',
            'problem' => 'Problem', 'action' => 'Action', 'note' => 'Note', 'backup_start' => 'Start Time', 'backup_finish' => 'Finish Time',
        ]);
        foreach (['start_time', 'finish_time', 'backup_start', 'backup_finish'] as $k) {
            $isi[$k] = isset($isi[$k]) ? str_replace('T', ' ', $isi[$k]).':00' : null;
        }

        $d = $id ? $this->data()->findOrFail($id) : $this->baru();
        $d->fill($isi)->save();

        return redirect($this->alamat($d))
            ->with('sukses', __($id ? 'Data gangguan :x berhasil diperbarui.' : 'Data gangguan :x berhasil ditambahkan.', ['x' => $d->client]));
    }

    public function hapus(int $id): RedirectResponse
    {
        $d = $this->data()->findOrFail($id);
        $d->delete();

        return redirect($this->alamat($d))->with('sukses', __('Data gangguan :x berhasil dihapus.', ['x' => $d->client]));
    }

    protected function periodeIni(): string
    {
        return $this->kunci(CarbonImmutable::now(DowntimePelanggan::ZONA));
    }

    /** Periode di alamat atau "semua"; yang tidak dikenal = periode sekarang. */
    protected function periode(Request $request): string
    {
        $periode = $request->query(static::SATUAN);

        return $periode === 'semua' ? $periode : (is_string($periode) ? $this->sah($periode) : null) ?? $this->periodeIni();
    }

    /** Periode tempat waktu itu berada: "2026-12". */
    protected function kunci(CarbonImmutable $waktu): string
    {
        return $waktu->format('Y-m');
    }

    /** Periode dari alamat yang sudah diperiksa; null = salah tulis. */
    protected function sah(string $periode): ?string
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode) ? $periode : null;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} awal periode itu dan awal periode berikutnya */
    protected function rentang(string $periode): array
    {
        $awal = CarbonImmutable::parse("{$periode}-01");

        return [$awal, $awal->addMonth()];
    }

    protected function namaPeriode(string $periode): string
    {
        return CarbonImmutable::parse("{$periode}-01")->locale(app()->getLocale())->translatedFormat('F Y');
    }

    /** @return Collection<int, DowntimePelanggan> gangguan pada periode itu, terbaru dulu */
    protected function daftar(string $periode): Collection
    {
        return $this->data()
            ->when($periode !== 'semua', function (Builder $q) use ($periode) {
                [$awal, $akhir] = $this->rentang($periode);
                $q->where('start_time', '>=', $awal->format('Y-m-d H:i:s'))->where('start_time', '<', $akhir->format('Y-m-d H:i:s'));
            })
            ->orderByDesc('start_time')->orderByDesc('id')->get();
    }

    protected function data(): Builder
    {
        return DowntimePelanggan::where('segmen', static::SEGMEN);
    }

    protected function baru(): DowntimePelanggan
    {
        return new DowntimePelanggan(['segmen' => static::SEGMEN]);
    }

    /** Daftar pada periode gangguannya. */
    private function alamat(?DowntimePelanggan $d): string
    {
        return route(static::RUTE, $d ? [static::SATUAN => $this->kunci(CarbonImmutable::parse($d->start_time))] : []);
    }
}
