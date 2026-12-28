<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Perubahan\Halaman;
use Database\Seeders\ContohPerubahanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PerubahanTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/change-management';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 05:00:00'); // 12.00 WIB
        config(['session.diam' => 0]);
    }

    private function admin(): User
    {
        $this->actingAs($user = User::factory()->administrator()->create(['name' => 'Rina']));

        return $user;
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard', 'change-management']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get(self::ALAMAT.'/skill')->assertRedirect('/dashboard');
        $this->post(self::ALAMAT.'/skill', [])->assertForbidden();

        $role->update(['halaman' => ['manajemen-perubahan']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT.'/skill')->assertOk();
        $this->get('/menu/change-management')->assertRedirect(self::ALAMAT);
    }

    public function test_sla_kembali_coming_soon(): void
    {
        $this->admin();
        $this->get('/menu/sla-management')->assertOk()->assertSee('Coming soon');
        $this->get('/sla-management')->assertRedirect('/menu/sla-management');
        $this->get('/sla-management/kontrak/tambah')->assertRedirect('/menu/sla-management');
        $this->post('/sla-management/master', [])->assertRedirect('/menu/sla-management');
    }

    public function test_semua_halaman_kosong_dan_berisi_contoh(): void
    {
        $this->admin();
        foreach (Halaman::semua() as $kunci => $h) {
            $this->get(self::ALAMAT."/{$kunci}")->assertOk()->assertSee('belum tersedia');
            $this->get(self::ALAMAT."/{$kunci}/tambah")->assertOk()->assertSee('Tambah '.$h['judul']);
        }

        $this->seed(ContohPerubahanSeeder::class);
        $this->seed(ContohPerubahanSeeder::class); // tidak menggandakan
        $jumlah = ['pengembangan' => 6, 'skill' => 6, 'pelatihan' => 4, 'evaluasi' => 5];
        foreach (Halaman::semua() as $kunci => $h) {
            $this->get(self::ALAMAT."/{$kunci}")->assertOk()->assertViewHas('baris', fn ($b) => $b->count() === $jumlah[$kunci]);
            $id = DB::table($h['tabel'])->value('id');
            $this->get(self::ALAMAT."/{$kunci}/{$id}/ubah")->assertOk()->assertSee('Edit '.$h['judul']);
            $this->get(self::ALAMAT."/{$kunci}/99999/ubah")->assertNotFound();
            $this->withCookie('bahasa', 'en')->get(self::ALAMAT."/{$kunci}")->assertOk()->assertDontSee('Semua')->assertDontSee('Pengembangan')->assertDontSee('Pelatihan "');
            $this->withCookie('bahasa', 'en')->get(self::ALAMAT."/{$kunci}/tambah")->assertOk()->assertDontSee('Pilih')->assertDontSee('Karyawan')->assertDontSee('Tanggal');
            $this->withCookie('bahasa', 'id');
        }
        $this->get(self::ALAMAT.'/ngawur')->assertNotFound();
        $this->assertSame('Rina - Komunikasi Pelanggan', $this->get(self::ALAMAT.'/evaluasi')->viewData('baris')[0]['isi'][0]['t']);
    }

    public function test_tambah_ubah_hapus(): void
    {
        $user = $this->admin();
        $this->post(self::ALAMAT.'/skill', ['skill_name' => '<b>BGP</b>', 'category' => 'Jaringan', 'status' => 'Active'])->assertRedirect(self::ALAMAT.'/skill')->assertSessionHas('sukses');
        $this->get(self::ALAMAT.'/skill')->assertDontSee('<b>BGP</b>', false);
        $this->post(self::ALAMAT.'/skill', ['skill_name' => '<b>BGP</b>', 'category' => 'X', 'status' => 'Active'])->assertSessionHasErrors('skill_name');
        $skill = DB::table('employee_skills')->value('id');

        $isi = ['employee_id' => $user->id, 'skill_id' => $skill, 'training_id' => '', 'current_level' => 'Beginner', 'target_level' => 'Expert', 'change_reason' => 'Perlu',
            'mentor' => '', 'start_date' => '2026-12-24', 'target_date' => '2027-01-24', 'progress' => 40, 'status' => 'In Progress', 'notes' => ''];
        $this->post(self::ALAMAT.'/pengembangan', ['employee_id' => 999, 'training_id' => 9, 'progress' => 101, 'target_date' => '2026-12-01', 'current_level' => 'X'] + $isi)
            ->assertSessionHasErrors(['employee_id', 'training_id', 'progress', 'target_date', 'current_level']);
        $this->post(self::ALAMAT.'/pengembangan', $isi)->assertSessionHasNoErrors();
        $p = DB::table('employee_change_management')->first();
        $this->assertNull($p->training_id);
        $this->put(self::ALAMAT."/pengembangan/{$p->id}", ['progress' => 100, 'status' => 'Completed'] + $isi)->assertSessionHasNoErrors();
        $this->assertSame([100, 'Completed'], [(int) DB::table('employee_change_management')->value('progress'), DB::table('employee_change_management')->value('status')]);

        $this->get(self::ALAMAT.'/evaluasi/tambah')->assertSee('value="Rina"', false);
        $this->post(self::ALAMAT.'/evaluasi', ['change_management_id' => $p->id, 'evaluation_type' => 'Final Evaluation', 'skill_level' => 'Expert', 'score' => '92.75', 'evaluation_date' => '2026-12-24', 'evaluator' => 'Budi'])->assertSessionHasNoErrors();
        $this->get(self::ALAMAT.'/evaluasi')->assertSee('92,75');
        $evaluasi = DB::table('employee_skill_evaluations')->value('id');
        $this->put(self::ALAMAT."/evaluasi/{$evaluasi}", ['change_management_id' => $p->id, 'evaluation_type' => 'Final Evaluation', 'skill_level' => 'Expert', 'score' => '100.5', 'evaluation_date' => '2026-12-24', 'evaluator' => 'Budi'])->assertSessionHasErrors('score');

        $this->delete(self::ALAMAT."/skill/{$skill}")->assertSessionHas('gagal');
        $this->delete(self::ALAMAT."/pengembangan/{$p->id}")->assertSessionHas('gagal');
        $this->delete(self::ALAMAT."/evaluasi/{$evaluasi}")->assertSessionHas('sukses');
        $this->delete(self::ALAMAT."/pengembangan/{$p->id}")->assertSessionHas('sukses');
        $this->delete(self::ALAMAT."/skill/{$skill}")->assertSessionHas('sukses');
        $this->assertSame(0, DB::table('employee_skills')->count());
    }
}
