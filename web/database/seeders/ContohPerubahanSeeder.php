<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Contoh data Manajemen Perubahan; tanggalnya dihitung dari hari ini dan karyawannya diambil bergiliran dari akun yang ada.
 * Dilewati kalau sudah ada isinya. php artisan db:seed --class=ContohPerubahanSeeder
 */
class ContohPerubahanSeeder extends Seeder
{
    public function run(): void
    {
        $akun = DB::table('users')->orderBy('id')->pluck('id');
        if ($akun->isEmpty() || DB::table('employee_skills')->exists() || DB::table('employee_training')->exists()) {
            $this->command?->warn('Belum ada akun, atau Manajemen Perubahan sudah berisi data; contoh tidak ditambahkan.');

            return;
        }

        DB::transaction(function () use ($akun) {
            $hari = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
            $tgl = fn (int $selisih) => $hari->addDays($selisih)->format('Y-m-d');
            $waktu = ['created_at' => now(), 'updated_at' => now()];

            $skill = [];
            foreach ([
                ['MikroTik Routing & Switching', 'Jaringan', 'Konfigurasi routing, VLAN, firewall, dan queue di RouterOS.'],
                ['Konfigurasi OLT & ONU', 'Fiber Optik', 'Provisioning ONU, profil layanan, dan pembacaan redaman di OLT.'],
                ['Splicing Fiber Optik', 'Fiber Optik', 'Penyambungan core, penggunaan OTDR, dan pengukuran redaman.'],
                ['Administrasi Server Linux', 'Server', 'Instalasi, layanan, backup, dan pemantauan server Linux.'],
                ['Keamanan Jaringan', 'Keamanan', 'Pengerasan perangkat, aturan firewall, dan penanganan insiden keamanan.'],
                ['Komunikasi Pelanggan', 'Soft Skill', 'Menyampaikan gangguan dan perkembangan penanganan kepada pelanggan.'],
            ] as [$nama, $kategori, $deskripsi]) {
                $skill[] = DB::table('employee_skills')->insertGetId(['skill_name' => $nama, 'category' => $kategori, 'description' => $deskripsi, 'status' => 'Active'] + $waktu);
            }

            $latih = [];
            foreach ([
                ['Pelatihan MikroTik MTCNA', 'Certification', 'Contoh Trainer A', 'Dasar RouterOS sampai ujian sertifikasi.', -60, -56, 'Completed'],
                ['Workshop Konfigurasi OLT', 'Internal', 'Contoh Trainer B', 'Praktik provisioning ONU dan membaca redaman.', -10, 4, 'Ongoing'],
                ['Praktik Splicing dan OTDR', 'External', 'Contoh Trainer C', 'Praktik penyambungan dan pengukuran di lapangan.', 14, 16, 'Planned'],
                ['Kelas Online Linux Server', 'Online', 'Contoh Trainer D', 'Materi mandiri administrasi server Linux.', -20, 25, 'Ongoing'],
            ] as [$nama, $jenis, $trainer, $deskripsi, $mulai, $selesai, $status]) {
                $latih[] = DB::table('employee_training')->insertGetId(['training_name' => $nama, 'training_type' => $jenis, 'trainer' => $trainer, 'description' => $deskripsi,
                    'start_date' => $tgl($mulai), 'end_date' => $tgl($selesai), 'training_status' => $status] + $waktu);
            }

            $kembang = [];
            foreach ([
                [0, 0, 'Beginner', 'Intermediate', 'Dibutuhkan untuk menangani gangguan routing tanpa eskalasi.', -60, -5, 100, 'Completed', 'Target tercapai.'],
                [1, 1, 'Beginner', 'Intermediate', 'Jumlah pelanggan fiber bertambah.', -10, 30, 45, 'In Progress', null],
                [2, 2, 'Beginner', 'Intermediate', 'Mempercepat perbaikan kabel putus di lapangan.', 14, 60, 0, 'Planned', 'Menunggu jadwal pelatihan.'],
                [3, 3, 'Intermediate', 'Advanced', 'Persiapan mengelola server monitoring.', -20, 40, 60, 'In Progress', null],
                [4, null, 'Beginner', 'Intermediate', 'Mengurangi risiko akses tidak sah ke perangkat.', -30, 45, 20, 'On Hold', 'Ditunda sampai pelatihan tersedia.'],
                [5, null, 'Intermediate', 'Advanced', 'Meningkatkan mutu informasi gangguan ke pelanggan.', -15, 20, 70, 'In Progress', null],
            ] as $n => [$s, $l, $kini, $target, $alasan, $mulai, $selesai, $progress, $status, $catatan]) {
                $kembang[] = DB::table('employee_change_management')->insertGetId(['employee_id' => $akun[$n % $akun->count()], 'skill_id' => $skill[$s], 'training_id' => $l === null ? null : $latih[$l],
                    'current_level' => $kini, 'target_level' => $target, 'change_reason' => $alasan, 'mentor' => 'Contoh Mentor', 'start_date' => $tgl($mulai), 'target_date' => $tgl($selesai),
                    'progress' => $progress, 'status' => $status, 'notes' => $catatan] + $waktu);
            }

            foreach ([
                [0, 'Pre-Assessment', 'Beginner', 55, -60, 'Memahami dasar IP, belum terbiasa dengan routing dinamis.', 'Ikuti pelatihan MTCNA.'],
                [0, 'Final Evaluation', 'Intermediate', 86.5, -5, 'Mampu mengonfigurasi OSPF dan firewall sendiri.', 'Lanjut ke materi BGP.'],
                [1, 'Pre-Assessment', 'Beginner', 60, -10, 'Baru mengenal menu OLT.', 'Perbanyak praktik provisioning.'],
                [3, 'Mid Evaluation', 'Intermediate', 74.25, -2, 'Backup dan pemantauan sudah lancar.', 'Dalami pengamanan server.'],
                [5, 'Mid Evaluation', 'Intermediate', 80, -1, 'Laporan ke pelanggan jelas dan tepat waktu.', null],
            ] as [$k, $jenis, $level, $nilai, $selisih, $catatan, $saran]) {
                DB::table('employee_skill_evaluations')->insert(['change_management_id' => $kembang[$k], 'evaluation_type' => $jenis, 'skill_level' => $level, 'score' => $nilai,
                    'evaluation_date' => $tgl($selisih), 'evaluator' => 'Contoh Evaluator', 'evaluation_notes' => $catatan, 'recommendation' => $saran, 'created_at' => now()]);
            }
        });
    }
}
