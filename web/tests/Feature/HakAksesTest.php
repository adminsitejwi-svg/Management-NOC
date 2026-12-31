<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\MenuSamping;
use App\Services\Pemantauan\Judul;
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
        $this->actingAs($this->punyaHalaman(['trouble-ticket', 'escalation-matrix']));

        $this->get('/menu/escalation-matrix')->assertOk()
            ->assertSee('/menu/escalation-matrix"', false)
            ->assertDontSee('/downtime-all-customer/retail"', false)
            ->assertDontSee('/menu/team-performance"', false)
            ->assertDontSee('href="'.route('pengguna').'"', false)
            ->assertDontSee('href="'.route('profil').'"', false);
        $this->get('/menu/team-performance')->assertRedirect('/menu/escalation-matrix')->assertSessionHas('gagal');
        $this->get('/pengguna')->assertRedirect('/menu/escalation-matrix');
        $this->get('/profile')->assertRedirect('/menu/escalation-matrix');
        $this->put('/profile/password')->assertForbidden();
        $this->getJson('/menu/team-performance')->assertForbidden();
        $this->get('/menu/tidak-ada')->assertNotFound();
        $this->get('/menu/trouble-ticket')->assertNotFound(); // menunya sudah dihapus, centang lamanya diabaikan
    }

    public function test_weekly_report_dan_manajemen_perubahan_sudah_dihapus(): void
    {
        $this->actingAs(User::factory()->administrator()->create())->get('/hak-akses')->assertOk()
            ->assertDontSee('Laporan Mingguan')->assertDontSee('Manajemen Perubahan')->assertSee('Laporan Bulanan');
        foreach (['/weekly-report', '/change-management', '/menu/weekly-report', '/menu/change-management'] as $alamat) {
            $this->get($alamat)->assertNotFound();
        }
    }

    public function test_modul_pembelajaran_ada_di_manajemen(): void
    {
        $this->actingAs($this->punyaHalaman(['modul-pembelajaran']))->get('/learning-modules')->assertOk()->assertSee('Modul Pembelajaran</h1>', false);
        $this->get('/menu/modul-pembelajaran')->assertRedirect('/learning-modules');
        $this->actingAs($this->punyaHalaman(['escalation-matrix']))->get('/learning-modules')->assertRedirect('/menu/escalation-matrix');
        $this->actingAs(User::factory()->administrator()->create())->get('/hak-akses')->assertSee('value="modul-pembelajaran"', false);
    }

    public function test_data_teknis_berisi_kartu_dan_topologi(): void
    {
        $this->actingAs($this->punyaHalaman(['data-teknis']));
        $isi = $this->get('/technical-data')->assertOk()->assertDontSee('FTP Client')->assertDontSee('Data IP Address')->assertDontSee('Data VLAN')->assertDontSee('Data Topologi')->assertDontSee('NetMon')->getContent();
        $this->assertSame(0, substr_count($isi, 'class="dt-status">Coming soon<'));
        $this->get('/menu/data-teknis')->assertRedirect('/technical-data');

        $this->actingAs($this->punyaHalaman(['profile', 'escalation-matrix']))->get('/technical-data')->assertRedirect();

        // Topologi dibuka dari kartunya: menu Data Teknis yang menyala, dan izinnya tetap sendiri.
        $menu = fn (string $url) => '~<a href="'.preg_quote($url, '~').'"[^>]*aria-current="page"~';
        $this->actingAs($this->punyaHalaman(['data-teknis', 'topologi-jaringan']));
        $this->get('/technical-data')->assertSee('href="'.route('topologi').'"', false)->assertSee('Data Topologi');
        $this->assertMatchesRegularExpression($menu(route('data-teknis')), $this->get('/network-topology')->assertOk()->assertDontSee('Topologi Jaringan')->getContent());
        $this->actingAs($this->punyaHalaman(['topologi-jaringan']));
        $this->assertMatchesRegularExpression($menu(route('topologi')), $this->get('/network-topology')->assertOk()->getContent());
        $this->actingAs(User::factory()->administrator()->create())->get('/hak-akses')->assertSee('Data Teknis - Topologi Jaringan')->assertDontSee('Data Teknis - Data Teknis');
    }

    public function test_technical_support_report_menjadi_kartu(): void
    {
        $menu = route('kartu-laporan-teknis');
        $this->actingAs($this->punyaHalaman(['survey-report', 'preventive-maintenance']));
        $this->get($menu)->assertOk()->assertSee('href="'.route('survei').'"', false)->assertSee('href="'.route('preventif').'"', false)
            ->assertDontSee('Installation Report')->assertDontSee('Troubleshoot Report');
        foreach ([$menu, '/survey-report', '/preventive-maintenance'] as $alamat) {
            $this->assertMatchesRegularExpression('~<a href="'.preg_quote($menu, '~').'"[^>]*aria-current="page"~', $this->get($alamat)->assertOk()->getContent());
        }
        $this->actingAs($this->punyaHalaman(['escalation-matrix']))->get($menu)->assertRedirect('/menu/escalation-matrix');

        $this->actingAs(User::factory()->administrator()->create())->get($menu)
            ->assertSeeInOrder(['Survey Report', 'Installation Report', 'Troubleshoot Report', 'Preventive Maintenance']);
    }

    public function test_downtime_pelanggan_menjadi_kartu(): void
    {
        $menu = route('kartu-downtime');
        $this->actingAs($this->punyaHalaman(['downtime-corporate', 'laporan-bulanan']));
        $this->get($menu)->assertOk()->assertSee('href="'.route('downtime-corporate').'"', false)->assertDontSee('href="'.route('downtime-retail').'"', false);
        $isi = $this->get('/downtime-all-customer/corporate')->assertOk()->assertSee('rak-kembali')->getContent();
        $this->assertMatchesRegularExpression('~<a href="'.preg_quote($menu, '~').'"[^>]*aria-current="page"~', $isi);
        $this->get('/monthly-report')->assertOk()->assertDontSee('rak-kembali');
        $this->actingAs($this->punyaHalaman(['escalation-matrix']))->get($menu)->assertRedirect('/menu/escalation-matrix');
        $this->actingAs(User::factory()->administrator()->create())->get($menu)->assertSeeInOrder(['Retail', 'Corporate']);
    }

    public function test_data_pelanggan_menjadi_kartu(): void
    {
        $menu = route('kartu-pelanggan');
        $this->actingAs($this->punyaHalaman(['data-pelanggan-tif-2', 'data-pelanggan-vendor-lainnya']));
        $isi = $this->get($menu)->assertOk()->assertSee('TIF 2')->assertSee('Vendor Lainnya')->assertDontSee('TIF 3')->assertDontSee('Indibiz')->getContent();
        $this->assertMatchesRegularExpression('~<a href="'.preg_quote($menu, '~').'"[^>]*aria-current="page"~', $isi);
        $this->actingAs($this->punyaHalaman(['escalation-matrix']))->get($menu)->assertRedirect('/menu/escalation-matrix');

        $this->actingAs(User::factory()->administrator()->create())->get('/menu/data-pelanggan')->assertRedirect('/customer-data');
        $isi = $this->get($menu)->assertSeeInOrder(['Retail', 'Corporate', 'Indibiz', 'TIF 2', 'TIF 3', 'TIF 4', 'Vendor Lainnya'])->getContent();
        $this->assertSame(7, substr_count($isi, 'class="dt-status">Coming soon<'));
        $this->get('/hak-akses')->assertSee('Data Pelanggan - Indibiz');
        $this->assertMatchesRegularExpression('~title="Data Pelanggan".*?</span>\s*<span class="menu-baru menu-segera">Coming soon</span>\s*</a>~s', $isi);
    }

    public function test_data_toko_menjadi_kartu(): void
    {
        $menu = route('kartu-toko');
        $this->actingAs($this->punyaHalaman(['lawson'])); // centang lama tetap berlaku
        $isi = $this->get($menu)->assertOk()->assertSee('img/lawson.png')->assertDontSee('Alfamidi')->getContent();
        $this->assertMatchesRegularExpression('~<a href="'.preg_quote($menu, '~').'"[^>]*aria-current="page"~', $isi);
        $this->actingAs($this->punyaHalaman(['escalation-matrix']))->get($menu)->assertRedirect('/menu/escalation-matrix');
        $isi = $this->actingAs(User::factory()->administrator()->create())->get($menu)->assertSeeInOrder(['Alfamidi', 'Lawson', 'Data AP'])->getContent();
        $this->assertSame(0, substr_count($isi, 'class="dt-status">Coming soon<'));
    }

    public function test_infrastruktur_menjadi_kartu(): void
    {
        $nyala = fn (string $alamat) => preg_match_all('~<a href="([^"]+)"[^>]*aria-current="page"~', $this->get($alamat)->assertOk()->getContent(), $m) ? $m[1] : [];
        $menu = route('kartu-infrastruktur');
        $this->actingAs($this->punyaHalaman(['infrastruktur-rak-dc', 'fttx']));

        // Satu menu di sidebar; kartunya hanya halaman yang dicentang.
        foreach (['/infrastructure/menu', '/infrastructure', '/infrastructure/interkoneksi', '/menu/fttx'] as $alamat) {
            $this->assertSame([$menu], $nyala($alamat));
        }
        $isi = $this->get($menu)->assertSee('href="'.route('infrastruktur').'"', false)->assertSee('href="'.route('infrastruktur.interkoneksi').'"', false)
            ->assertDontSee('Jartup')->getContent();
        $this->assertSame(1, substr_count($isi, 'class="dt-status">Coming soon<'));
        $this->get('/menu/jartup')->assertRedirect('/infrastructure');
        $this->actingAs($this->punyaHalaman(['escalation-matrix']))->get($menu)->assertRedirect('/menu/escalation-matrix');
        $this->get('/menu/escalation-matrix')->assertDontSee($menu);

        $this->actingAs(User::factory()->administrator()->create());
        $this->get('/dashboard')->assertSee($menu)->assertDontSee('Jartaplok');
        $this->get($menu)->assertSeeInOrder(['Data Rak DC', 'Data Center &amp; Interkoneksi', 'Jalur Backbone', 'FTTX', 'Jartaplok', 'Jartup', 'Pelaporan Komdigi'], false);
        foreach (['jalur-backbone', 'fttx', 'jartaplok', 'jartup', 'pelaporan-komdigi'] as $slug) {
            $this->get("/menu/{$slug}")->assertOk()->assertSee('Coming soon');
        }
        $this->get('/hak-akses')->assertOk()->assertSee('Infrastruktur - Data Rak DC, Data Center &amp; Interkoneksi', false);
    }

    public function test_analisis_trafik_satu_menu_dengan_dropdown_di_navbar(): void
    {
        $sisi = function (string $isi) {
            preg_match_all('~<a href="([^"]+)"[^>]*\saria-current="page"~', strstr($isi, '</aside>', true), $m);

            return $m[1];
        };
        $halaman = ['trafik', 'trafik.nms', 'trafik.layar', 'trafik.alert'];

        // Hanya izin trafik: menunya membuka Traffic Monitoring, dan navbar tidak menampilkan PT.
        $this->actingAs($this->punyaHalaman(['analisis-trafik']));
        foreach ($halaman as $rute) {
            $isi = $this->get(route($rute))->assertOk()->assertDontSee('class="nav-halaman"', false)->assertDontSee('<summary title="Analisis Trafik"', false)
                ->assertSeeInOrder(['title="Analisis Trafik"', 'id="nav-trafik"', 'Pemantauan Jaringan', 'Traffic Monitoring', 'NMS Management', 'Screen', 'Alert'], false)->getContent();
            $this->assertSame([route('trafik')], $sisi($isi));
            preg_match_all('~<a href="([^"]+)"\s+aria-current="page"~', strstr(strstr($isi, 'id="nav-trafik"'), '</details>', true), $m);
            $this->assertSame([route($rute)], $m[1]);
        }
        $this->get('/network-monitoring')->assertRedirect(route('trafik'));

        // Hanya izin Pemantauan Jaringan: tanpa dropdown.
        $this->actingAs($this->punyaHalaman(['pemantauan-jaringan']));
        $isi = $this->get('/network-monitoring/pt/'.array_key_first(Judul::PT))->assertOk()->assertSee('class="nav-halaman"', false)->assertDontSee('id="nav-trafik"', false)->getContent();
        $this->assertSame([route('pemantauan')], $sisi($isi));
        $this->get('/traffic-analytics')->assertRedirect(route('pemantauan'));

        // Keduanya: PT dan dropdown ada di semua halaman, sidebar tetap satu menu yang sama.
        $this->actingAs(User::factory()->administrator()->create());
        foreach ([...array_map(route(...), $halaman), '/network-monitoring/pt/'.array_key_first(Judul::PT)] as $alamat) {
            $isi = $this->get($alamat)->assertOk()->assertSeeInOrder(['class="nav-halaman"', ...array_values(Judul::PT), 'id="nav-trafik"'], false)->getContent();
            $this->assertSame([route('pemantauan')], $sisi($isi));
        }
        $this->get('/hak-akses')->assertOk()->assertSeeInOrder(['Analisis Trafik - Pemantauan Jaringan', 'Analisis Trafik - Traffic Monitoring, NMS Management, Screen, Alert']);
    }

    public function test_pengiriman_perangkat_dan_technical_support_report_ada_di_sidebar(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $this->get('/dashboard')->assertSeeInOrder(['Operasional', 'Pengiriman Perangkat', 'Manajemen Laporan', 'Technical Support Report', 'Data Master'])->assertDontSee('Survey Report');
        $this->get('/menu/device-delivery')->assertRedirect('/device-delivery');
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

        $this->put("/hak-akses/akun/{$user->id}", ['role_id' => $roleUser, 'khusus' => 1, 'halaman' => ['team-performance']])->assertSessionHas('sukses');
        $this->assertSame(['team-performance'], $user->refresh()->halaman);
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
