<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\KirimKodeVerifikasi;
use App\Services\MenuSamping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const DATA = [
        'name' => 'Uji', 'email' => 'uji@example.com',
        'password' => 'sandi-uji-1', 'password_confirmation' => 'sandi-uji-1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['database' => true])]);
        Notification::fake();
    }

    #[TestWith([false, 'Administrator'])]
    #[TestWith([true, 'User'])]
    public function test_daftar_lalu_verifikasi_email(bool $sudahAdaAdmin, string $role): void
    {
        if ($sudahAdaAdmin) {
            User::factory()->administrator()->create();
        }
        $this->get('/register')->assertOk()->assertDontSee('name="role"', false);
        // Role yang dikirim sendiri diabaikan.
        $this->post('/register', ['role' => 'administrator', 'role_id' => 1, 'email' => 'Uji@Example.com'] + self::DATA)
            ->assertRedirect('/email/verify');

        $user = User::firstWhere('email', 'uji@example.com');
        $this->assertSame('uji@example.com', $user->email);
        $this->assertSame($role, $user->role->nama);
        $this->assertTrue(Hash::check('sandi-uji-1', $user->password));
        $this->get('/dashboard')->assertRedirect('/email/verify');
        $this->get('/email/verify')->assertOk()->assertSee('uji@example.com')->assertViewHas('sisa', 120);

        $this->post('/email/verify', ['kode' => $this->kodeTerakhir($user)])
            ->assertRedirect('/login')->assertSessionHas('sukses');
        $this->assertGuest();
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->get('/login')->assertSee('value="uji@example.com"', false);
        $this->post('/login', ['email' => 'uji@example.com', 'password' => 'sandi-uji-1'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
        $this->get('/email/verify')->assertRedirect('/dashboard');
    }

    private function kodeTerakhir(User $user): string
    {
        return Notification::sent($user, KirimKodeVerifikasi::class)->last()->kode;
    }

    private function penggunaBaru(): User
    {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->get('/email/verify')->assertOk();

        return $user;
    }

    public function test_kode_kedaluwarsa_setelah_dua_menit(): void
    {
        $this->freezeTime();
        $user = $this->penggunaBaru();
        $kode = $this->kodeTerakhir($user);

        $this->travel(136)->seconds();
        $this->post('/email/verify', ['kode' => $kode])
            ->assertRedirect('/email/verify')
            ->assertSessionHasErrors(['kode' => 'Kode sudah kedaluwarsa. Minta kode baru.']);
        $this->get('/email/verify')->assertViewHas('sisa', 0);
        Notification::assertSentToTimes($user, KirimKodeVerifikasi::class, 1);

        // Keluar lalu kembali: kode baru, waktu penuh lagi.
        $this->get('/email/verify')->assertViewHas('sisa', 120);
        Notification::assertSentToTimes($user, KirimKodeVerifikasi::class, 2);
        $this->post('/email/verify', ['kode' => $this->kodeTerakhir($user)])->assertRedirect('/login');
    }

    public function test_waktu_kembali_penuh_hanya_saat_halaman_dibuka_lagi(): void
    {
        $this->freezeTime();
        $user = $this->penggunaBaru();
        $kode = $this->kodeTerakhir($user);
        $salah = $kode === '000000' ? '111111' : '000000';

        $this->travel(50)->seconds();
        $this->post('/email/verify', ['kode' => $salah])->assertSessionHasErrors(['kode' => 'Kode salah. Sisa percobaan: 4.']);
        $this->get('/email/verify')->assertViewHas('sisa', 70);

        $this->get('/email/verify')->assertViewHas('sisa', 120);
        $this->travel(100)->seconds();
        Notification::assertSentToTimes($user, KirimKodeVerifikasi::class, 1);
        $this->post('/email/verify', ['kode' => substr($kode, 0, 3).' '.substr($kode, 3)])->assertRedirect('/login');
    }

    public function test_percobaan_dan_pengiriman_kode_dibatasi(): void
    {
        $user = $this->penggunaBaru();
        $kode = $this->kodeTerakhir($user);
        $salah = $kode === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $_) {
            $this->post('/email/verify', ['kode' => $salah])->assertSessionHasErrors('kode');
        }
        $this->post('/email/verify', ['kode' => $kode])->assertSessionHasErrors(['kode' => 'Terlalu banyak kode salah. Minta kode baru.']);
        $this->assertFalse($user->refresh()->hasVerifiedEmail());

        foreach (range(1, 4) as $_) {
            $this->post('/email/kode-baru')->assertSessionHas('sukses');
        }
        $this->post('/email/kode-baru')->assertSessionHas('gagal');
        Notification::assertSentToTimes($user, KirimKodeVerifikasi::class, 5);
        $this->post('/email/verify', ['kode' => $this->kodeTerakhir($user)])->assertRedirect('/login');
    }

    public function test_pendaftaran_yang_salah_ditolak(): void
    {
        User::factory()->create(['email' => 'uji@example.com']);

        $this->post('/register', self::DATA)->assertSessionHasErrors('email');
        $this->post('/register', ['password' => 'pendek', 'email' => 'a@b.co'] + self::DATA)->assertSessionHasErrors('password');
        $this->assertSame(1, User::count());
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

    public function test_halaman_akun_dan_email_ikut_bahasa(): void
    {
        $this->get('/login')->assertSee('Masuk ke akun Anda')->assertSee('Switch to English');
        $this->from('/login')->post('/bahasa', ['bahasa' => 'en'])->assertRedirect('/login')->assertCookie('bahasa', 'en');

        $this->withCookie('bahasa', 'en');
        $this->get('/login')->assertSee('Sign in to your account')->assertDontSee('Masuk');
        $this->get('/register')->assertSee('Create an account')->assertDontSee('Kata sandi');
        $this->get('/tidak-ada')->assertNotFound()->assertSee('Not Found');
        $this->post('/register', [])->assertSessionHasErrors(['name' => 'The name field is required.']);
        $this->post('/login', ['email' => 'a@b.co', 'password' => 'salah'])->assertSessionHasErrors(['email' => 'Wrong email or password.']);

        $user = $this->penggunaBaru();
        $this->assertStringEndsWith('is your verification code', Notification::sent($user, KirimKodeVerifikasi::class)->last()->toMail($user)->subject);
    }
}
