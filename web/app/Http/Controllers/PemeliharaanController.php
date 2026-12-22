<?php

namespace App\Http\Controllers;

use App\Models\JadwalPemeliharaan;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Jadwal Pemeliharaan (menu Maintenance Schedule). Tampilan dan tabelnya memakai gaya halaman SLA / Insiden (js/sla.js). */
class PemeliharaanController extends Controller
{
    /** Judul kolom tabel, urut sesuai isi sel di index(). */
    public const KOLOM = ['Nama Kegiatan', 'Jenis Pemeliharaan', 'Perangkat', 'Lokasi', 'Tanggal', 'Jam Mulai', 'Jam Selesai', 'Teknisi', 'Status', 'Deskripsi Pekerjaan', 'Catatan'];

    public function index(Request $request): View
    {
        $semua = JadwalPemeliharaan::orderByDesc('scheduled_date')->orderByDesc('start_time')->orderByDesc('id')->get();
        $saring = collect(JadwalPemeliharaan::STATUS)->mapWithKeys(fn (string $s) => [Str::slug($s) => ['status', $s]])->all();
        $pilihan = $request->query('tampil');
        $tampil = is_string($pilihan) && isset($saring[$pilihan]) ? $pilihan : '';

        $baris = ($tampil ? $semua->where(...$saring[$tampil]) : $semua)->values()->map(fn (JadwalPemeliharaan $j) => [
            'id' => $j->id,
            'isi' => [
                $this->sel($j->maintenance_name),
                $this->sel($j->maintenance_type),
                $this->sel($j->device_name),
                $this->sel($j->location),
                ['t' => $this->tanggal($j->scheduled_date), 'u' => $j->scheduled_date],
                $this->sel(JadwalPemeliharaan::jam($j->start_time)),
                ['t' => JadwalPemeliharaan::jam($j->end_time).($j->lewatTengahMalam() ? ' '.__('(+1 hari)') : ''), 'u' => JadwalPemeliharaan::jam($j->end_time)],
                $this->sel($j->technician),
                ['t' => $j->status, 'u' => $j->status, 'w' => JadwalPemeliharaan::WARNA[$j->status]],
                $this->sel($j->description),
                $this->sel($j->notes),
            ],
            'dibuat' => $this->waktu($j->created_at),
            'diperbarui' => $this->waktu($j->updated_at),
        ]);

        return view('pemeliharaan.index', [
            'baris' => $baris,
            'tampil' => $tampil,
            'jumlah' => ['' => $semua->count()] + array_map(fn (array $s) => $semua->where(...$s)->count(), $saring),
        ]);
    }

    public function form(?JadwalPemeliharaan $jadwal = null): View
    {
        return view('pemeliharaan.form', [
            'j' => $jadwal,
            'data' => $jadwal ? [
                'start_time' => JadwalPemeliharaan::jam($jadwal->start_time),
                'end_time' => JadwalPemeliharaan::jam($jadwal->end_time),
            ] + $jadwal->only($jadwal->getFillable()) : [
                'scheduled_date' => CarbonImmutable::now(JadwalPemeliharaan::ZONA)->format('Y-m-d'),
                'status' => 'Scheduled',
            ],
        ]);
    }

    public function simpan(Request $request, ?JadwalPemeliharaan $jadwal = null): RedirectResponse
    {
        $isi = $request->validate([
            'maintenance_name' => ['required', 'string', 'max:150'],
            'maintenance_type' => ['required', Rule::in(JadwalPemeliharaan::JENIS)],
            'device_name' => ['required', Rule::in(JadwalPemeliharaan::PERANGKAT)],
            'location' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'technician' => ['required', 'string', 'max:100'],
            'status' => ['required', Rule::in(JadwalPemeliharaan::STATUS)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'end_time.different' => __('Jam Selesai tidak boleh sama dengan Jam Mulai.'),
        ], [
            'maintenance_name' => __('Nama Kegiatan'), 'maintenance_type' => __('Jenis Pemeliharaan'), 'device_name' => __('Perangkat'),
            'location' => __('Lokasi'), 'description' => __('Deskripsi Pekerjaan'), 'scheduled_date' => __('Tanggal'),
            'start_time' => __('Jam Mulai'), 'end_time' => __('Jam Selesai'), 'technician' => __('Teknisi'), 'status' => __('Status'), 'notes' => __('Catatan'),
        ]);

        $jadwal ? $jadwal->update($isi) : $jadwal = JadwalPemeliharaan::create($isi);

        return to_route('pemeliharaan')->with('sukses', __($jadwal->wasRecentlyCreated ? 'Jadwal :x berhasil ditambahkan.' : 'Jadwal :x berhasil diperbarui.', ['x' => $jadwal->maintenance_name]));
    }

    public function hapus(JadwalPemeliharaan $jadwal): RedirectResponse
    {
        $jadwal->delete();

        return to_route('pemeliharaan')->with('sukses', __('Jadwal :x berhasil dihapus.', ['x' => $jadwal->maintenance_name]));
    }

    /** Satu sel tabel untuk js/sla.js: t = teks, u = nilai pengurut. */
    private function sel(?string $teks): array
    {
        return $teks === null || $teks === '' ? ['t' => '-', 'u' => ''] : ['t' => $teks, 'u' => $teks];
    }

    private function tanggal(string $tanggal): string
    {
        return CarbonImmutable::parse($tanggal)->locale(app()->getLocale())->translatedFormat('l, j F Y');
    }

    private function waktu(?\DateTimeInterface $w): string
    {
        return $w ? CarbonImmutable::instance($w)->setTimezone(JadwalPemeliharaan::ZONA)->locale(app()->getLocale())->translatedFormat('j F Y H:i') : '-';
    }
}
