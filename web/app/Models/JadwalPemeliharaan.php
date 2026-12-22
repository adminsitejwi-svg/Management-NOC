<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu jadwal pemeliharaan jaringan (Maintenance Schedule). Tanggal dan jam dalam WIB. */
class JadwalPemeliharaan extends Model
{
    public const JENIS = ['Preventive Maintenance', 'Corrective Maintenance', 'Inspection', 'Upgrade Maintenance', 'Emergency Maintenance'];

    public const STATUS = ['Scheduled', 'In Progress', 'Completed', 'Delayed', 'Cancelled'];

    public const PERANGKAT = ['Router', 'Switch', 'OLT', 'ONT', 'Firewall', 'Access Point', 'Server', 'UPS', 'Radio Wireless'];

    /** Warna lencana status. */
    public const WARNA = ['Scheduled' => 'biru', 'In Progress' => 'kuning', 'Completed' => 'hijau', 'Delayed' => 'merah', 'Cancelled' => 'biasa'];

    public const ZONA = 'Asia/Jakarta';

    protected $table = 'network_maintenance';

    protected $fillable = ['maintenance_name', 'maintenance_type', 'device_name', 'location', 'description', 'scheduled_date', 'start_time', 'end_time', 'technician', 'status', 'notes'];

    /** Jam tanpa detik: "08:00". */
    public static function jam(?string $nilai): string
    {
        return $nilai ? substr($nilai, 0, 5) : '';
    }

    /** Jam selesai lebih awal dari jam mulai = pekerjaan malam yang selesai hari berikutnya. */
    public function lewatTengahMalam(): bool
    {
        return self::jam($this->end_time) < self::jam($this->start_time);
    }
}
