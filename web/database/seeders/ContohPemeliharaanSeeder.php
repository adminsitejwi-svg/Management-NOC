<?php

namespace Database\Seeders;

use App\Models\JadwalPemeliharaan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/** Contoh data Jadwal Pemeliharaan; tanggalnya dihitung dari hari ini. Dilewati kalau sudah ada isinya. php artisan db:seed --class=ContohPemeliharaanSeeder */
class ContohPemeliharaanSeeder extends Seeder
{
    public function run(): void
    {
        if (JadwalPemeliharaan::exists()) {
            $this->command?->warn('Jadwal Pemeliharaan sudah berisi data; contoh tidak ditambahkan.');

            return;
        }

        $hari = CarbonImmutable::now(JadwalPemeliharaan::ZONA)->startOfDay();
        // [selisih hari, nama, jenis, perangkat, lokasi, deskripsi, mulai, selesai, teknisi, status, catatan]
        $contoh = [
            [-14, 'Pembersihan dan cek suhu OLT', 'Preventive Maintenance', 'OLT', 'POP Cirebon - Rak 2', 'Membersihkan debu kipas dan filter, mengecek suhu kartu GPON, serta merapikan patch cord.', '09:00', '11:00', 'Andi Saputra', 'Completed', 'Suhu kartu normal 41 °C. Satu kipas diganti.'],
            [-10, 'Penggantian SFP uplink yang rusak', 'Corrective Maintenance', 'Switch', 'Data Center Jakarta - Rak A3', 'Mengganti modul SFP 10G uplink ke core yang sering flapping, lalu memantau link selama 30 menit.', '22:00', '23:30', 'Budi Santoso', 'Completed', 'Link stabil setelah SFP diganti.'],
            [-7, 'Inspeksi baterai UPS', 'Inspection', 'UPS', 'POP Kuningan', 'Mengukur tegangan tiap baterai, uji beban 10 menit, dan mencatat hasilnya.', '10:00', '12:00', 'Rizky Pratama', 'Completed', '2 dari 16 baterai di bawah standar, diusulkan diganti.'],
            [-5, 'Upgrade firmware router core', 'Upgrade Maintenance', 'Router', 'Data Center Jakarta - Rak A1', 'Upgrade RouterOS ke versi stabil terbaru, backup konfigurasi sebelum dan sesudah, uji failover BGP.', '23:00', '02:00', 'Budi Santoso', 'Delayed', 'Ditunda menunggu jendela maintenance dari upstream.'],
            [-3, 'Perbaikan radio link BTS putus', 'Emergency Maintenance', 'Radio Wireless', 'BTS Majalengka', 'Penyelarasan ulang antena dan penggantian kabel RF yang terkena petir.', '14:00', '17:30', 'Dedi Kurniawan', 'Completed', 'Sinyal kembali -58 dBm.'],
            [-2, 'Pengecekan rule firewall', 'Inspection', 'Firewall', 'NOC Cirebon', 'Audit rule yang tidak terpakai dan memastikan log terkirim ke server syslog.', '13:00', '15:00', 'Siti Rahmawati', 'Cancelled', 'Dibatalkan, diganti jadwal audit bulan depan.'],
            [0, 'Penggantian access point lantai 2', 'Corrective Maintenance', 'Access Point', 'Kantor Pusat - Lantai 2', 'Mengganti access point yang sering hang dan mengatur ulang SSID serta channel.', '08:00', '10:00', 'Rizky Pratama', 'In Progress', null],
            [0, 'Patch keamanan server monitoring', 'Upgrade Maintenance', 'Server', 'Data Center Jakarta - Rak B2', 'Memasang pembaruan keamanan sistem operasi dan restart layanan monitoring di luar jam sibuk.', '21:00', '22:30', 'Siti Rahmawati', 'Scheduled', 'Informasikan ke tim NOC sebelum restart.'],
            [2, 'Penggantian ONT pelanggan corporate', 'Corrective Maintenance', 'ONT', 'PT Sumber Makmur - Cirebon', 'Mengganti ONT yang redamannya tinggi dan memverifikasi redaman di bawah -25 dBm.', '10:00', '11:30', 'Andi Saputra', 'Scheduled', 'Konfirmasi jadwal dengan PIC pelanggan.'],
            [4, 'Preventive maintenance switch distribusi', 'Preventive Maintenance', 'Switch', 'POP Indramayu', 'Cek log error port, update deskripsi port, dan backup konfigurasi.', '09:00', '11:00', 'Dedi Kurniawan', 'Scheduled', null],
            [7, 'Inspeksi rutin router BTS', 'Inspection', 'Router', 'BTS Cirebon', 'Cek CPU, memori, suhu, dan masa berlaku lisensi router BTS.', '13:00', '14:00', 'Budi Santoso', 'Scheduled', null],
            [10, 'Upgrade kapasitas UPS', 'Upgrade Maintenance', 'UPS', 'NOC Cirebon', 'Mengganti UPS 3 kVA dengan 6 kVA dan menata ulang jalur listrik rak.', '22:00', '01:00', 'Rizky Pratama', 'Scheduled', 'Butuh pemadaman listrik rak sekitar 15 menit.'],
        ];

        foreach ($contoh as [$selisih, $nama, $jenis, $perangkat, $lokasi, $deskripsi, $mulai, $selesai, $teknisi, $status, $catatan]) {
            JadwalPemeliharaan::create([
                'maintenance_name' => $nama, 'maintenance_type' => $jenis, 'device_name' => $perangkat, 'location' => $lokasi,
                'description' => $deskripsi, 'scheduled_date' => $hari->addDays($selisih)->format('Y-m-d'),
                'start_time' => $mulai, 'end_time' => $selesai, 'technician' => $teknisi, 'status' => $status, 'notes' => $catatan,
            ]);
        }
    }
}
