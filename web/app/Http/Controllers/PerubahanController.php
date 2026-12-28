<?php

namespace App\Http\Controllers;

use App\Services\Perubahan\Halaman;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Manajemen Perubahan: pengembangan skill karyawan. */
class PerubahanController extends HalamanDataController
{
    protected const WARNA = Halaman::WARNA;

    protected const RELASI = Halaman::RELASI;

    protected const KERANGKA = ['rute' => 'perubahan', 'menu' => 'Change Management'];

    protected function semua(): array
    {
        return Halaman::semua();
    }

    protected function awal(Request $request, string $halaman): array
    {
        $hariIni = CarbonImmutable::now(self::ZONA)->format('Y-m-d');

        return match ($halaman) {
            'pengembangan' => ['start_date' => $hariIni, 'progress' => 0, 'status' => 'Planned'],
            'skill' => ['status' => 'Active'],
            'pelatihan' => ['start_date' => $hariIni, 'training_status' => 'Planned'],
            'evaluasi' => ['evaluation_date' => $hariIni, 'evaluator' => $request->user()->name],
        };
    }

    protected function sumber(): array
    {
        $karyawan = fn () => DB::table('users')->orderBy('name')->pluck('name', 'id');
        $skill = fn () => DB::table('employee_skills')->orderBy('skill_name')->pluck('skill_name', 'id');

        return [
            'employee_id' => $karyawan,
            'skill_id' => $skill,
            'training_id' => fn () => DB::table('employee_training')->orderBy('training_name')->pluck('training_name', 'id'),
            'change_management_id' => function () use ($karyawan, $skill) {
                [$nama, $keahlian] = [$karyawan(), $skill()];

                return DB::table('employee_change_management')->orderByDesc('id')->get()
                    ->mapWithKeys(fn (object $p) => [$p->id => ($nama[$p->employee_id] ?? "#{$p->employee_id}").' - '.$keahlian[$p->skill_id]]);
            },
        ];
    }
}
