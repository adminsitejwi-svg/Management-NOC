<?php

namespace App\Http\Controllers;

use App\Models\MonthlyReport;
use App\Services\Laporan\AnalitikGangguan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Report Management > Monthly Report: tampilan dan fiturnya sama dengan Downtime Corporate, datanya sendiri. */
class MonthlyReportController extends DowntimeCorporateController
{
    protected const RUTE = 'monthly-report';

    protected const JUDUL = 'Monthly Report';

    protected const KETERANGAN = 'Laporan bulanan gangguan pelanggan per vendor: durasi, problem, action, solver, dan pemakaian backup';

    protected const IKON = 'kalender';

    protected const ANALITIK = true;

    protected const JUDUL_ANALITIK = 'Laporan Analitik Bulanan';

    /** Export PDF berisi grafik. Isinya mengikuti yang tampil di tabel: periode, jenis layanan, dan kata pencariannya. */
    public function analitik(Request $request): Response
    {
        $dipilih = $this->periode($request);
        $jenis = $request->string('jenis')->toString();
        $cari = $request->string('cari')->squish()->limit(200, '')->toString();
        $kata = array_filter(explode(' ', mb_strtolower($cari)), filled(...));

        // Pencariannya sama dengan js/sla.js: semua kata harus ada di salah satu kolom tabel.
        $data = $this->daftar($dipilih)
            ->when($jenis !== '', fn ($c) => $c->where('jenis_layanan', $jenis))
            ->when($kata, fn ($c) => $c->filter(fn (MonthlyReport $d) => Str::containsAll(mb_strtolower(implode(' ', array_column($d->barisTabel()['isi'], 't'))), $kata)))
            ->values();
        $periode = $dipilih === 'semua' ? __(static::SEMUA) : $this->namaPeriode($dipilih);
        $judul = __(static::JUDUL_ANALITIK);
        $nama = Str::slug("{$judul} {$periode}").'.pdf';

        return response(AnalitikGangguan::pdf($data, static::SATUAN, $dipilih, $judul, $periode, array_filter([__('Jenis Layanan') => $jenis, __('Pencarian') => $cari], filled(...))), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$nama}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    protected function data(): Builder
    {
        return MonthlyReport::query();
    }

    protected function baru(): MonthlyReport
    {
        return new MonthlyReport;
    }
}
