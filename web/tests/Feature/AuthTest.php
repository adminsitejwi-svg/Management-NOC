<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MenuSamping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['database' => true])]);
    }

    public function test_pendaftaran_dan_kode_email_sudah_dihapus(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('/register', false)->assertDontSee('Daftar');
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'Uji', 'email' => 'uji@example.com', 'password' => 'sandi-uji-1', 'password_confirmation' => 'sandi-uji-1'])->assertStatus(405);
        $this->get('/email/verify')->assertNotFound();
        $this->assertSame(0, User::count());
    }

    public function test_perintah_membuat_administrator_pertama(): void
    {
        $tanya = fn (string $email, string $ulang) => $this->artisan('akun:admin')
            ->expectsQuestion('Nama', 'Admin')->expectsQuestion('Email', $email)
            ->expectsQuestion('Kata sandi (minimal 8 karakter, tidak terlihat saat diketik)', 'sandi-uji-1')
            ->expectsQuestion('Ulangi kata sandi', $ulang);

        $tanya('admin@example.com', 'beda')->assertFailed();
        $this->assertSame(0, User::count());
        $tanya('Admin@Example.com', 'sandi-uji-1')->assertSuccessful();
        $this->assertTrue(User::firstWhere('email', 'admin@example.com')->isAdmin());
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'sandi-uji-1'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
    }

    public function test_login_logout_dan_batas_percobaan(): void
    {
        $user = User::factory()->create(['password' => 'sandi-uji-1']);

        $this->post('/login', ['email' => $user->email, 'password' => 'sandi-uji-1'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertSee('pesan-kotak pesan-sukses', false)->assertSee('Anda berhasil masuk.');
        $this->get('/dashboard')->assertDontSee('pesan-kotak', false);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        foreach (range(1, 5) as $_) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah'])
                ->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'sandi-uji-1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_lupa_password_sudah_dihapus(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('Lupa password');
        $this->get('/lupa-password')->assertNotFound();
        $this->get('/reset-password/token')->assertNotFound();
    }

    public function test_halaman_setelah_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/menu/trouble-ticket')->assertRedirect('/login');

        foreach ([User::factory()->create(), User::factory()->administrator()->create()] as $user) {
            $this->actingAs($user);
            $this->get('/dashboard')->assertOk()->assertSee('masih contoh')->assertSee('Pemantauan Jaringan');
        }
        $this->get('/hosts')->assertRedirect('/dashboard');

        // Semua menu di sidebar selain Dashboard membuka halaman "Segera hadir".
        foreach (app(MenuSamping::class)->semua()->whereNull('route') as $menu) {
            $this->get($menu['url'])->assertOk()->assertSee('Coming soon')->assertSee(__($menu['nama']));
        }
        $this->get('/menu/tidak-ada')->assertNotFound();
        $this->get('/menu/accessibility')->assertNotFound();
        $this->get('/menu/help-center')->assertNotFound();

        $this->from('/dashboard')->post('/bahasa', ['bahasa' => 'en'])->assertRedirect('/dashboard')->assertCookie('bahasa', 'en');
        $this->withCookie('bahasa', 'en')->get('/dashboard')->assertSee('sample data')->assertSee('No notifications yet.')->assertSee('Network Monitoring')->assertSee('Store Data')->assertDontSee('masih contoh');
        $this->post('/bahasa', ['bahasa' => 'xx'])->assertSessionHasErrors('bahasa');
    }

    public function test_halaman_login_ikut_bahasa(): void
    {
        $this->get('/login')->assertSee('Masuk ke akun Anda')->assertSee('Switch to English');
        $this->from('/login')->post('/bahasa', ['bahasa' => 'en'])->assertRedirect('/login')->assertCookie('bahasa', 'en');

        $this->withCookie('bahasa', 'en');
        $this->get('/login')->assertSee('Sign in to your account')->assertDontSee('Masuk');
        $this->get('/tidak-ada')->assertNotFound()->assertSee('Not Found');
        $this->post('/login', ['email' => 'a@b.co', 'password' => 'salah'])->assertSessionHasErrors(['email' => 'Wrong email or password.']);
    }
}
