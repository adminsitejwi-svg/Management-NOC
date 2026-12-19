<?php

namespace Tests\Feature;

use App\Models\Role;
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

    public function test_hanya_admin_bisa_menambah_akun(): void
    {
        $data = ['name' => 'Akun Baru', 'email' => ' Baru@Example.com', 'password' => 'sandi-uji-1', 'password_confirmation' => 'sandi-uji-1'];
        $support = Role::create(['nama' => 'Support', 'halaman' => ['dashboard']]);

        $this->get('/pengguna/tambah')->assertRedirect('/login');
        $this->post('/pengguna', $data + ['role_id' => $support->id])->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        $this->get('/pengguna')->assertOk()->assertDontSee('/pengguna/tambah', false);
        $this->get('/pengguna/tambah')->assertForbidden();
        $this->post('/pengguna', $data + ['role_id' => $support->id])->assertForbidden();

        $this->actingAs($admin = User::factory()->administrator()->create());
        $this->get('/pengguna')->assertSee('/pengguna/tambah', false);
        // Role dari Hak Akses langsung muncul di pilihan.
        $this->get('/pengguna/tambah')->assertOk()->assertSee('value="'.$support->id.'"', false)->assertSee('Support');
        $this->post('/pengguna', $data + ['role_id' => $support->id])->assertRedirect('/pengguna')->assertSessionHas('sukses', 'Akun Akun Baru berhasil dibuat.');
        $baru = User::firstWhere('email', 'baru@example.com');
        $this->assertSame($support->id, $baru->role_id);
        $this->assertAuthenticatedAs($admin);

        $this->post('/pengguna', $data + ['role_id' => $support->id])->assertSessionHasErrors('email');
        $this->post('/pengguna', ['email' => 'a@b.co', 'role_id' => 999] + $data)->assertSessionHasErrors('role_id');
        $this->post('/pengguna', ['email' => 'a@b.co', 'password' => 'pendek'] + $data)->assertSessionHasErrors(['password', 'role_id']);

        // Akun baru langsung bisa masuk tanpa kode dari email.
        $this->post('/logout');
        $this->post('/login', ['email' => 'baru@example.com', 'password' => 'sandi-uji-1'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
    }

    public function test_role_tidak_bisa_dibuat_dari_halaman_tambah_akun(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $this->get('/pengguna/tambah')->assertOk()->assertDontSee('role_baru', false)->assertDontSee('value="baru"', false);

        $this->post('/pengguna', ['name' => 'Akun Baru', 'email' => 'baru@example.com', 'password' => 'sandi-uji-1', 'password_confirmation' => 'sandi-uji-1', 'role_id' => 'baru', 'role_baru' => 'Teknisi'])
            ->assertSessionHasErrors('role_id');
        $this->assertNull(Role::firstWhere('nama', 'Teknisi'));
        $this->assertNull(User::firstWhere('email', 'baru@example.com'));
    }

    public function test_halaman_ikut_bahasa(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $this->get('/pengguna')->assertSee('Daftar akun yang terdaftar');
        $this->withCookie('bahasa', 'en')->get('/pengguna')->assertSee('Accounts registered in this application')->assertDontSee('Pengguna');
        $this->withCookie('bahasa', 'en')->get('/pengguna/tambah')->assertSee('Add account')->assertDontSee('Kata sandi');
    }
}
