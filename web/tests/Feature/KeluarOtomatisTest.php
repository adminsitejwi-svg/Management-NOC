<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class KeluarOtomatisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.diam' => 15]);
        $this->freezeTime();
    }

    private function masuk(): void
    {
        $this->actingAs(User::factory()->administrator()->create())->get('/dashboard')->assertOk()->assertSee('data-batas="900"', false);
    }

    public function test_tanpa_aktivitas_diarahkan_ke_login(): void
    {
        $this->masuk();
        $this->travel(17)->minutes();
        $this->get('/dashboard')->assertRedirect('/login')->assertSessionHas('info');
        $this->assertGuest();
        $this->get('/login')->assertOk()->assertSee('tidak ada aktivitas selama 15 menit');
    }

    public function test_membuka_halaman_dan_kabar_aktivitas_memperpanjang(): void
    {
        $this->masuk();
        foreach (['get' => '/dashboard', 'postJson' => '/aktivitas'] as $cara => $alamat) {
            $this->travel(14)->minutes();
            $this->$cara($alamat)->assertSuccessful();
        }
        $this->travel(14)->minutes();
        $this->get('/dashboard')->assertOk();
    }

    public function test_permintaan_berkala_bukan_aktivitas(): void
    {
        $this->masuk();
        for ($i = 0; $i < 3; $i++) {
            $this->travel(5)->minutes();
            $this->getJson('/network-monitoring/status')->assertOk();
        }
        $this->travel(2)->minutes();
        $this->getJson('/network-monitoring/status')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_logout_dari_browser_memberi_pesan(): void
    {
        $this->masuk();
        $this->postJson('/logout', ['diam' => 1])->assertNoContent();
        $this->assertGuest();
        $this->get('/login')->assertSee('tidak ada aktivitas selama 15 menit');
    }

    public function test_ingat_saya_tidak_melewati_batas(): void
    {
        $user = User::factory()->administrator()->create();
        $ingat = [Auth::guard()->getRecallerName() => $user->id.'|'.$user->remember_token.'|'.Auth::guard()->hashPasswordForCookie($user->password)];
        $this->withCookies($ingat)->get('/dashboard')->assertRedirect('/login')->assertCookieExpired(Auth::guard()->getRecallerName());
    }

    public function test_nol_menit_mematikan_fitur(): void
    {
        config(['session.diam' => 0]);
        $this->actingAs(User::factory()->administrator()->create())->get('/dashboard')->assertOk()->assertDontSee('keluar-otomatis.js');
        $this->travel(60)->minutes();
        $this->get('/dashboard')->assertOk();
    }
}
