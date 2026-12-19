<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class HalamanTerbukaTest extends TestCase
{
    use RefreshDatabase;

    private function buka(string $alamat = '/dashboard', bool $baru = false): string
    {
        $isi = $this->get($alamat)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/data-id="(\w{12})"( data-baru)?/', preg_replace('/\s+/', ' ', $isi), $m));
        $this->assertSame($baru, isset($m[2]));

        return $m[1];
    }

    private function masuk(): string
    {
        $this->actingAs(User::factory()->administrator()->create());

        return $this->buka(baru: true);
    }

    private function tutup(string $id): void
    {
        $this->post('/halaman/tutup', ['id' => $id])->assertNoContent();
    }

    public function test_tab_terakhir_ditutup_harus_login_lagi(): void
    {
        $a = $this->masuk();
        $b = $this->buka('/profile');
        $this->tutup($a);
        $c = $this->buka(); // tab lain masih terbuka
        $this->tutup($b);
        $this->tutup($c);
        $this->get('/profile')->assertRedirect('/login')->assertSessionHas('info');
        $this->assertGuest();
        $this->get('/login')->assertOk()->assertSee('halaman sudah ditutup');
    }

    public function test_pindah_dan_muat_ulang_tidak_mengeluarkan(): void
    {
        $id = $this->masuk();
        for ($i = 0; $i < 4; $i++) {
            $lama = $id;
            $id = $this->buka(); // yang baru dikirim dulu, baru yang lama melapor
            $this->tutup($lama);
        }
        $this->getJson('/network-monitoring/status')->assertOk();
    }

    public function test_halaman_error_dan_permintaan_berkala(): void
    {
        $id = $this->masuk();
        $this->get('/tidak-ada')->assertNotFound();
        $this->tutup($id);
        $id = $this->buka();
        // Penyegaran halaman Alert tiap menit bukan halaman baru.
        $this->getJson('/traffic-analytics/alert')->assertOk();
        $this->tutup($id);
        $this->getJson('/network-monitoring/status')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_tombol_kembali(): void
    {
        $id = $this->masuk();
        $this->tutup($id);
        $this->travel(30)->seconds();
        $this->postJson('/halaman/buka', ['id' => $id])->assertNoContent();
        $this->buka();
        $this->postJson('/halaman/tutup', ['semua' => true])->assertNoContent();
        $this->travel(61)->seconds();
        $this->postJson('/halaman/buka', ['id' => $id])->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_ingat_saya_tetap_harus_login(): void
    {
        config(['session.diam' => 0]);
        $user = User::factory()->administrator()->create();
        $ingat = [Auth::guard()->getRecallerName() => $user->id.'|'.$user->remember_token.'|'.Auth::guard()->hashPasswordForCookie($user->password)];
        $this->withCookies($ingat)->get('/dashboard')->assertRedirect('/login')->assertCookieExpired(Auth::guard()->getRecallerName());
    }
}
