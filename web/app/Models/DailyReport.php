<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Laporan kegiatan harian satu karyawan. Jam dalam WIB, "HH:MM". */
class DailyReport extends Model
{
    public const ZONA = 'Asia/Jakarta';

    /** Judul isian, sama persis dengan berkas Excel acuannya. */
    public const LABEL = [
        'nama' => 'Employee Name', 'departemen' => 'Department / Team', 'jabatan' => 'Position / Role', 'manager' => 'Manager', 'tanggal' => 'Date',
        'shift_mulai' => 'Shift Start', 'shift_selesai' => 'Shift End', 'lokasi' => 'Location / Site / Job No.', 'kontak' => 'Contact (Phone / Email',
        'kegiatan' => 'Activity / Task', 'mulai' => 'Start Time', 'selesai' => 'End Time', 'catatan' => 'Description / Notes',
        'ringkasan' => 'End-of-Day Summary', 'tanda_tangan' => 'Employee Signature',
    ];

    /** Yang diisikan otomatis dari laporan terakhir akun itu. */
    public const TETAP = ['nama', 'departemen', 'jabatan', 'manager', 'shift_mulai', 'shift_selesai', 'lokasi', 'kontak'];

    protected $table = 'd_daily_report';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kegiatan' => 'array', 'lampiran' => 'array'];
    }

    /** Lama dalam jam; selesai lebih awal dari mulai = lewat tengah malam. */
    public static function jam(string $mulai, string $selesai): float
    {
        $menit = fn (string $j) => (int) substr($j, 0, 2) * 60 + (int) substr($j, 3, 2);

        return (($menit($selesai) - $menit($mulai) + 1440) % 1440) / 60;
    }

    /** "08:00" => "8:00 AM", seperti di Excel. */
    public static function pukul(string $jam): string
    {
        return CarbonImmutable::createFromFormat('H:i', $jam)->format('g:i A');
    }

    /** "09 Maret 2026", selalu bahasa Indonesia seperti di Excel. */
    public function tanggalTeks(): string
    {
        return CarbonImmutable::parse($this->tanggal)->locale('id')->translatedFormat('d F Y');
    }

    public function judulLampiran(): string
    {
        return 'MONITORING '.Str::upper($this->tanggalTeks());
    }

    /** "Daily Report Fahri 09 Maret 2026.xlsx" */
    public function namaFile(): string
    {
        return Str::squish('Daily Report '.preg_replace('/[\\\\\/:*?"<>|%\x00-\x1F]+/u', ' ', Str::before($this->nama, ' ')).' '.$this->tanggalTeks()).'.xlsx';
    }
}
