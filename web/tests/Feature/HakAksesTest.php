<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\MenuSamping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HakAksesTest extends TestCase
{
    use RefreshDatabase;

    private function punyaHalaman(?array $halaman): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->forceFill(['halaman' => $halaman])->save());
    }

    public function test_hanya_administrator_yang_bisa_mengatur(): void
    {
        $this->get('/hak-akses')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get('/dashboard')->assertDontSee('href="'.route('hak-akses').'"', false);
        $this->get('/hak-akses')->assertRedirect('/dashboard')->assertSessionHas('gagal');
        $this->post('/hak-akses/role', ['nama' => 'X'])->assertForbidden();
        $this->put('/hak-akses/role/2', ['nama' => 'X'])->assertForbidden();
        $this->delete('/hak-akses/role/2')->assertForbidden();
        $this->put("/hak-akses/akun/{$user->id}", ['role_id' => 1])->assertForbidden();
        $this->assertFalse($user->fresh()->isAdmin());

        // Kunci yang dititipkan ke data akun pun tidak membuka halaman khusus admin.
        $this->actingAs($this->punyaHalaman(['dashboard', 'access-rights']))->get('/hak-akses')->assertRedirect('/dashboard');

        $this->actingAs(User::factory()->administrator()->create());
        $this->get('/dashboard')->assertSee('href="'.route('hak-akses').'"', false);
        $this->get('/hak-akses')->assertOk()->assertSee('Hak Akses')->assertSee($user->email)->assertDontSee('value="access-rights"', false);
        $this->withCookie('bahasa', 'en')->get('/hak-akses')->assertSee('Access Rights')->assertDontSee('Halaman')->assertDontSee('Atur');
    }

    public function test_akses_khusus_membatasi_sidebar_dan_alamat(): void
    {
        $this->actingAs($this->punyaHalaman(['trouble-ticket', 'device-delivery']));

        $this->get('/menu/trouble-ticket')->assertOk()
            ->assertSee('/menu/device-delivery"', false)
            ->assertDontSee('/downtime-all-customer/retail"', false)
            ->assertDontSee('/menu/daily-report"', false)
            ->assertDontSee('href="'.route('pengguna').'"', false)
            ->assertDontSee('href="'.route('profil').'"', false);
        $this->get('/menu/daily-report')->assertRedirect('/menu/trouble-ticket')->assertSessionHas('gagal');
        $this->get('/pengguna')->assertRedirect('/menu/trouble-ticket');
        $this->get('/profile')->assertRedirect('/menu/trouble-ticket');
        $this->put('/profile/password')->assertForbidden();
        $this->getJson('/menu/daily-report')->assertForbidden();
        $this->get('/menu/tidak-ada')->assertNotFound();
    }

    public function test_modul_pembelajaran_ada_di_manajemen(): void
    {
        $this->actingAs($this->punyaHalaman(['modul-pembelajaran']))->get('/learning-modules')->assertOk()->assertSee('Modul Pembelajaran</h1>', false);
        $this->get('/menu/modul-pembelajaran')->assertRedirect('/learning-modules');
        $this->actingAs($this->punyaHalaman(['trouble-ticket']))->get('/learning-modules')->assertRedirect('/menu/trouble-ticket');
        $this->actingAs(User::factory()->administrator()->create())->get('/hak-akses')->assertSee('value="modul-pembelajaran"', false);
    }

    public function test_data_teknis_berisi_lima_kartu_coming_soon(): void
    {
        $this->actingAs($this->punyaHalaman(['data-teknis']));
        $isi = $this->get('/technical-data')->assertOk()->assertSeeInOrder(['NetMon', 'Data IP Address', 'Data VLAN', 'FTP Client', 'Data Topologi'])->getContent();
        $this->assertSame(5, substr_count($isi, 'class="dt-status">Coming soon<'));
        $this->get('/menu/data-teknis')->assertRedirect('/technical-data');

        $this->actingAs($this->punyaHalaman(['profile', 'trouble-ticket']))->get('/technical-data')->assertRedirect();
    }

    public function test_infrastruktur_menjadi_dropdown(): void
    {
        $nyala = fn (string $alamat) => preg_match_all('~<a href="([^"]+)"\s+aria-current="page"~', $this->get($alamat)->assertOk()->getContent(), $m) ? $m[1] : [];
        $this->actingAs($this->punyaHalaman(['infrastruktur-rak-dc', 'fttx']));

        // Satu centang membuka dua halaman, dan hanya menu yang sedang dibuka yang menyala.
        $this->assertSame([route('infrastruktur')], $nyala('/infrastructure'));
        $this->assertSame([route('infrastruktur.interkoneksi')], $nyala('/infrastructure/interkoneksi'));
        $this->assertSame([route('segera-hadir', 'fttx')], $nyala('/menu/fttx'));
        $this->get('/menu/jartup')->assertRedirect('/infrastructure');

        $this->actingAs(User::factory()->administrator()->create());
        $this->get('/dashboard')->assertSeeInOrder(['Data Rak DC', 'Data Center &amp; Interkoneksi', 'Jalur Backbone', 'FTTX', 'Jartaplok', 'Jartup', 'Pelaporan Komdigi'], false);
        foreach (['jalur-backbone', 'fttx', 'jartaplok', 'jartup', 'pelaporan-komdigi'] as $slug) {
            $this->get("/menu/{$slug}")->assertOk()->assertSee('Coming soon');
        }
        $this->get('/hak-akses')->assertOk()->assertSee('Infrastruktur - Data Rak DC, Data Center &amp; Interkoneksi', false);
    }

    public function test_analisis_trafik_menjadi_dropdown(): void
    {
        $this->actingAs($this->punyaHalaman(['analisis-trafik']));

        // Satu centang membuka keempat halaman, dan hanya menu yang sedang dibuka yang menyala.
        foreach (['trafik', 'trafik.nms', 'trafik.layar', 'trafik.alert'] as $rute) {
            $isi = $this->get(route($rute))->assertOk()->assertDontSee('class="nav-halaman"', false)
                ->assertSeeInOrder(['Analisis Trafik', 'Traffic Monitoring', 'NMS Management', 'Screen', 'Alert'])->getContent();
            preg_match_all('~<a href="([^"]+)"\s+aria-current="page"~', strstr($isi, '</aside>', true), $m);
            $this->assertSame([route($rute)], $m[1]);
        }

        $this->actingAs(User::factory()->administrator()->create());
        $this->get('/hak-akses')->assertOk()->assertSee('Analisis Trafik - Traffic Monitoring, NMS Management, Screen, Alert');
    }

    public function test_pengiriman_perangkat_dan_technical_support_report_segera_hadir(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $this->get('/dashboard')->assertSeeInOrder(['Operasional', 'Pengiriman Perangkat', 'Manajemen Laporan', 'Technical Support Report', 'Survey Report', 'Installation Report', 'Troubleshoot Report', 'Preventive Maintenance', 'Data Master']);
        foreach (['device-delivery' => 'Pengiriman Perangkat'] as $slug => $nama) {
            $this->get("/menu/{$slug}")->assertOk()->assertSee($nama.'</h1>', false)->assertSee('Coming soon');
        }
    }

    public function test_masuk_tanpa_dashboard_dan_tanpa_halaman(): void
    {
        $user = $this->punyaHalaman(['users']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/pengguna')->assertSessionMissing('gagal');
        $this->get('/pengguna')->assertOk()->assertSee('Anda berhasil masuk.');

        $user->forceFill(['halaman' => []])->save();
        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect('/login')->assertSessionHas('gagal');
        $this->assertGuest();
    }

    public function test_role_dibuat_diubah_dan_dihapus(): void
    {
        $this->actingAs(User::factory()->administrator()->create());

        $this->post('/hak-akses/role', ['nama' => 'Support', 'halaman' => ['dashboard', 'access-rights', 'ngawur'], 'admin' => 1])
            ->assertRedirect(route('hak-akses').'#role')->assertSessionHas('sukses');
        $role = Role::firstWhere('nama', 'Support');
        $this->assertSame(['dashboard'], $role->halaman);
        $this->assertFalse($role->admin);

        $this->from('/hak-akses')->post('/hak-akses/role', ['nama' => 'Support'])->assertSessionHasErrors('nama', null, 'role');
        $this->followingRedirects()->from('/hak-akses')->post('/hak-akses/role', ['nama' => 'Support'])->assertSee('Nama role ini sudah dipakai.');
        $this->assertSame(1, Role::where('nama', 'Support')->count());
        $this->put("/hak-akses/role/{$role->id}", ['nama' => 'Support', 'keterangan' => 'Tim', 'halaman' => ['users', 'dashboard']])->assertSessionHasNoErrors();
        $this->assertSame(['dashboard', 'users'], $role->refresh()->halaman);

        $user = User::factory()->create(['role_id' => $role->id]);
        $this->delete("/hak-akses/role/{$role->id}")->assertSessionHas('gagal');
        $user->delete();
        $this->delete("/hak-akses/role/{$role->id}")->assertSessionHas('sukses');
        $this->assertModelMissing($role);

        foreach (Role::all() as $bawaan) {
            $this->delete("/hak-akses/role/{$bawaan->id}")->assertSessionHas('gagal');
            $this->assertModelExists($bawaan);
        }
    }

    public function test_role_akun_diubah_tapi_selalu_tersisa_satu_administrator(): void
    {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create();
        [$roleAdmin, $roleUser] = [$admin->role_id, $user->role_id];
        $this->actingAs($admin);

        $this->put("/hak-akses/akun/{$user->id}", ['role_id' => $roleUser, 'khusus' => 1, 'halaman' => ['daily-report']])->assertSessionHas('sukses');
        $this->assertSame(['daily-report'], $user->refresh()->halaman);
        $this->put("/hak-akses/akun/{$user->id}", ['role_id' => $roleUser, 'halaman' => ['dashboard']]);
        $this->assertNull($user->refresh()->halaman);
        $this->assertSame(app(MenuSamping::class)->kunci(), $user->halamanBoleh());
        $this->put("/hak-akses/akun/{$user->id}", ['role_id' => 999])->assertSessionHasErrors('role_id', null, 'akun');

        $this->put("/hak-akses/akun/{$admin->id}", ['role_id' => $roleUser])->assertSessionHas('gagal');
        $this->delete('/profile', ['current_password' => 'password'])->assertSessionHas('gagal');
        $this->assertTrue($admin->fresh()->isAdmin());

        $this->put("/hak-akses/akun/{$user->id}", ['role_id' => $roleAdmin]);
        $this->assertTrue($user->fresh()->isAdmin());
        $this->put("/hak-akses/akun/{$admin->id}", ['role_id' => $roleUser])->assertRedirect('/dashboard');
        $this->assertFalse($admin->fresh()->isAdmin());
    }
}
