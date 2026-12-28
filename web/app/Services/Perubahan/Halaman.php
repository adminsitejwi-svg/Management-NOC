<?php

namespace App\Services\Perubahan;

/**
 * Keempat halaman Manajemen Perubahan (pengembangan skill karyawan). Arti isinya dijelaskan di HalamanDataController.
 */
class Halaman
{
    public const LEVEL = ['Beginner', 'Intermediate', 'Advanced', 'Expert'];

    /** Warna lencana untuk nilai yang dipilih dari daftar. */
    public const WARNA = [
        'Active' => 'hijau', 'Completed' => 'hijau',
        'In Progress' => 'kuning', 'Ongoing' => 'kuning', 'On Hold' => 'kuning',
        'Cancelled' => 'merah',
    ];

    /** Data yang dipilih di form: [tabel, halaman untuk menambahnya]. Karyawan = akun di Data Akun User. */
    public const RELASI = [
        'employee_id' => ['users', null],
        'skill_id' => ['employee_skills', 'skill'],
        'training_id' => ['employee_training', 'pelatihan'],
        'change_management_id' => ['employee_change_management', 'pengembangan'],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function semua(): array
    {
        $level = ['jenis' => 'pilih', 'pilihan' => self::LEVEL];

        return [
            'pengembangan' => [
                'judul' => 'Pengembangan Skill', 'keterangan' => 'Data pengembangan skill karyawan', 'ikon' => 'tren-naik', 'tabel' => 'employee_change_management',
                'bulan' => 'start_date', 'info' => 'Pilihan karyawan diambil dari Data Akun User.',
                'kolom' => [
                    'employee_id' => ['label' => 'Karyawan', 'jenis' => 'relasi', 'saring' => true],
                    'skill_id' => ['label' => 'Skill', 'jenis' => 'relasi', 'saring' => true],
                    'training_id' => ['label' => 'Pelatihan', 'jenis' => 'relasi', 'kosong' => true, 'penuh' => true],
                    'current_level' => ['label' => 'Level Saat Ini'] + $level,
                    'target_level' => ['label' => 'Target Level'] + $level,
                    'mentor' => ['label' => 'Mentor', 'jenis' => 'teks', 'maks' => 150, 'kosong' => true],
                    'progress' => ['label' => 'Progress', 'jenis' => 'angka', 'maks' => 100, 'satuan' => '%'],
                    'start_date' => ['label' => 'Tanggal Mulai', 'jenis' => 'tanggal'],
                    'target_date' => ['label' => 'Target Selesai', 'jenis' => 'tanggal', 'setelah' => 'start_date'],
                    'status' => ['label' => 'Status', 'jenis' => 'pilih', 'pilihan' => ['Planned', 'In Progress', 'On Hold', 'Completed', 'Cancelled'], 'saring' => true, 'penuh' => true],
                    'change_reason' => ['label' => 'Alasan Perubahan', 'jenis' => 'area'],
                    'notes' => ['label' => 'Catatan', 'jenis' => 'area', 'kosong' => true],
                ],
            ],
            'skill' => [
                'judul' => 'Master Skill', 'keterangan' => 'Master data skill karyawan', 'ikon' => 'permata', 'tabel' => 'employee_skills',
                'kolom' => [
                    'skill_name' => ['label' => 'Nama Skill', 'jenis' => 'teks', 'maks' => 150, 'unik' => true],
                    'category' => ['label' => 'Kategori', 'jenis' => 'teks', 'maks' => 100, 'saring' => true],
                    'status' => ['label' => 'Status', 'jenis' => 'pilih', 'pilihan' => ['Active', 'Inactive'], 'saring' => true, 'penuh' => true],
                    'description' => ['label' => 'Deskripsi', 'jenis' => 'area', 'kosong' => true],
                ],
            ],
            'pelatihan' => [
                'judul' => 'Pelatihan', 'keterangan' => 'Data program pelatihan karyawan', 'ikon' => 'buku', 'tabel' => 'employee_training', 'bulan' => 'start_date',
                'kolom' => [
                    'training_name' => ['label' => 'Nama Pelatihan', 'jenis' => 'teks', 'maks' => 200, 'penuh' => true],
                    'training_type' => ['label' => 'Jenis Pelatihan', 'jenis' => 'pilih', 'pilihan' => ['Internal', 'External', 'Online', 'Certification'], 'saring' => true],
                    'trainer' => ['label' => 'Trainer', 'jenis' => 'teks', 'maks' => 150],
                    'start_date' => ['label' => 'Tanggal Mulai', 'jenis' => 'tanggal'],
                    'end_date' => ['label' => 'Tanggal Selesai', 'jenis' => 'tanggal', 'setelah' => 'start_date'],
                    'training_status' => ['label' => 'Status Pelatihan', 'jenis' => 'pilih', 'pilihan' => ['Planned', 'Ongoing', 'Completed', 'Cancelled'], 'saring' => true, 'penuh' => true],
                    'description' => ['label' => 'Deskripsi', 'jenis' => 'area', 'kosong' => true],
                ],
            ],
            'evaluasi' => [
                'judul' => 'Evaluasi Skill', 'keterangan' => 'Data hasil evaluasi skill karyawan', 'ikon' => 'centang-bulat', 'tabel' => 'employee_skill_evaluations', 'diperbarui' => null, 'bulan' => 'evaluation_date',
                'kolom' => [
                    'change_management_id' => ['label' => 'Pengembangan Skill', 'jenis' => 'relasi', 'saring' => true, 'penuh' => true],
                    'evaluation_type' => ['label' => 'Jenis Evaluasi', 'jenis' => 'pilih', 'pilihan' => ['Pre-Assessment', 'Mid Evaluation', 'Final Evaluation'], 'saring' => true],
                    'skill_level' => ['label' => 'Level Skill', 'saring' => true] + $level,
                    'score' => ['label' => 'Nilai', 'jenis' => 'desimal'],
                    'evaluation_date' => ['label' => 'Tanggal Evaluasi', 'jenis' => 'tanggal'],
                    'evaluator' => ['label' => 'Evaluator', 'jenis' => 'teks', 'maks' => 150, 'penuh' => true],
                    'evaluation_notes' => ['label' => 'Catatan Evaluasi', 'jenis' => 'area', 'kosong' => true],
                    'recommendation' => ['label' => 'Rekomendasi', 'jenis' => 'area', 'kosong' => true],
                ],
            ],
        ];
    }
}
