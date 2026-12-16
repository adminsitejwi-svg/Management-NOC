<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenggunaTest extends TestCase
{
    use RefreshDatabase;

    public function test_semua_role_bisa_melihat_tapi_hanya_admin_bisa_menghapus(): void
    {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create();
        $lain = User::factory()->create(['name' => 'Akun Lain']);

        $this->get('/pengguna')->assertRedirect('/login');
        $this->delete("/pengguna/{$lain->id}")->assertRedirect('/login');

        $this->actingAs($user);
        $this->get('/pengguna')->assertOk()->assertSee('Akun Lain')->assertSee($admin->email)->assertDontSee('data-hapus', false);
        $this->delete("/pengguna/{$lain->id}")->assertForbidden();
        $this->assertModelExists($lain);

        $this->actingAs($admin);
        $this->get('/pengguna')->assertOk()->assertSee("/pengguna/{$lain->id}", false)->assertDontSee("/pengguna/{$admin->id}\"", false);
        $this->delete("/pengguna/{$lain->id}")->assertRedirect('/pengguna')->assertSessionHas('sukses', 'Akun Akun Lain berhasil dihapus.');
        $this->assertModelMissing($lain);
        $this->delete("/pengguna/{$admin->id}")->assertRedirect('/pengguna')->assertSessionHas('gagal');
        $this->assertModelExists($admin);
        $this->delete('/pengguna/99999')->assertNotFound();
    }

    public function test_halaman_ikut_bahasa(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $this->get('/pengguna')->assertSee('Daftar akun yang terdaftar');
        $this->withCookie('bahasa', 'en')->get('/pengguna')->assertSee('Accounts registered in this application')->assertDontSee('Pengguna');
    }
}
