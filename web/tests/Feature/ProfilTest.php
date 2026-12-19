<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfilTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->create(['email' => 'uji@example.com', 'password' => 'sandi-uji-1']);
    }

    public function test_halaman_hanya_untuk_yang_sudah_masuk(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->put('/profile/password')->assertRedirect('/login');
        $this->delete('/profile')->assertRedirect('/login');

        $this->actingAs($this->user);
        $this->get('/profile')->assertOk()->assertSee('Pengaturan Akun')->assertSee('Informasi akun')->assertSee('uji@example.com');
        $this->get('/menu/account-settings')->assertRedirect('/profile');
        $this->withCookie('bahasa', 'en')->get('/profile')->assertSee('Account information')->assertSee('Old password')->assertDontSee('Kata sandi');
    }

    public function test_nama_dan_email_tidak_bisa_diubah(): void
    {
        $this->actingAs($this->user);

        $this->get('/profile')->assertSee($this->user->name)->assertDontSee('name="name"', false);
        $this->put('/profile', ['name' => 'Nama Baru', 'email' => 'baru@example.com'])->assertStatus(405);
        $this->assertSame('uji@example.com', $this->user->refresh()->email);
    }

    public function test_ganti_kata_sandi(): void
    {
        $this->actingAs($this->user);
        $data = [
            'email' => 'uji@example.com', 'current_password' => 'sandi-uji-1',
            'password' => 'sandi-baru-2', 'password_confirmation' => 'sandi-baru-2',
        ];

        $this->put('/profile/password', ['email' => 'lain@example.com'] + $data)->assertSessionHasErrorsIn('sandi', 'email');
        $this->put('/profile/password', ['current_password' => 'salah'] + $data)->assertSessionHasErrorsIn('sandi', 'current_password');
        $this->put('/profile/password', ['password_confirmation' => 'beda-sekali'] + $data)->assertSessionHasErrorsIn('sandi', 'password');
        $this->put('/profile/password', ['password' => 'sandi-uji-1', 'password_confirmation' => 'sandi-uji-1'] + $data)
            ->assertSessionHasErrorsIn('sandi', 'password');
        $this->assertTrue(Hash::check('sandi-uji-1', $this->user->refresh()->password));

        $this->put('/profile/password', $data)->assertRedirect('/profile')->assertSessionHas('sukses');
        $this->assertTrue(Hash::check('sandi-baru-2', $this->user->refresh()->password));
        $this->assertNotNull($this->user->password_changed_at);
        $this->assertAuthenticatedAs($this->user);
        Notification::assertNothingSent();
    }

    public function test_hapus_akun_perlu_kata_sandi(): void
    {
        $lain = User::factory()->create();
        $this->actingAs($this->user);

        $this->delete('/profile', ['current_password' => 'salah'])->assertSessionHasErrorsIn('hapus', 'current_password');
        $this->assertModelExists($this->user);

        $this->delete('/profile', ['current_password' => 'sandi-uji-1'])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertModelMissing($this->user);
        $this->assertModelExists($lain);
    }

    public function test_administrator_terakhir_tidak_bisa_menghapus_akunnya(): void
    {
        // Tanpa pendaftaran, tidak ada lagi yang bisa membuat akun setelahnya.
        User::query()->delete();
        $admin = User::factory()->administrator()->create(['password' => 'sandi-uji-1']);
        $this->actingAs($admin)->delete('/profile', ['current_password' => 'sandi-uji-1'])->assertRedirect('/profile')->assertSessionHas('gagal');
        $this->assertModelExists($admin);
    }
}
