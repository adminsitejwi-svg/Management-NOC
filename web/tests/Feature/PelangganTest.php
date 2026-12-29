<?php

namespace Tests\Feature;

use App\Models\Pelanggan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PelangganTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->administrator()->create());
    }

    private function isi(array $lain = []): array
    {
        return $lain + ['nama_vendor' => 'Vendor </script>', 'cid' => 'CID-001', 'note' => "Baris 1\nBaris 2"];
    }

    public function test_tambah_ubah_dan_hapus(): void
    {
        $this->get('/customer-data')->assertOk()->assertSee('<title>Data Pelanggan</title>', false)->assertSee('Belum ada data pelanggan.');
        $this->get('/customer-data/tambah')->assertOk();
        $this->post('/customer-data', $this->isi())->assertRedirect(route('pelanggan', ['vendor' => 'Vendor </script>']))->assertSessionHas('sukses');
        $this->get('/customer-data')->assertOk()->assertSee('CID-001')->assertDontSee('Vendor </script>', false);

        $id = Pelanggan::value('id');
        $this->get("/customer-data/{$id}/ubah")->assertOk()->assertSee('value="CID-001"', false);
        $this->put("/customer-data/{$id}", $this->isi(['note' => '']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('d_pelanggan', ['id' => $id, 'note' => null]);
        $this->delete("/customer-data/{$id}")->assertRedirect(route('pelanggan', ['vendor' => 'Vendor </script>']));
        $this->assertDatabaseCount('d_pelanggan', 0);
        $this->get("/customer-data/{$id}/ubah")->assertNotFound();
    }

    public function test_isian_salah_dan_cid_ganda_ditolak(): void
    {
        $this->post('/customer-data', [])->assertSessionHasErrors(['nama_vendor', 'cid']);
        $this->post('/customer-data', $this->isi());
        $this->post('/customer-data', $this->isi())->assertSessionHasErrors(['cid' => 'CID ini sudah ada pada vendor tersebut.']);
        $this->post('/customer-data', $this->isi(['nama_vendor' => 'Vendor Dua']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('d_pelanggan', 2);
    }

    public function test_vendor_menjadi_navbar(): void
    {
        foreach ([['Telkom', 'T1'], ['biznet', 'B1'], ['Telkom', 'T2']] as [$v, $cid]) {
            Pelanggan::create(['nama_vendor' => $v, 'cid' => $cid]);
        }

        $this->get('/customer-data')->assertSeeInOrder(['nav-halaman', 'aria-current="page" >Vendor</a>', 'biznet', 'Telkom'], false)->assertViewHas('daftarVendor', fn ($v) => $v->all() === ['biznet', 'Telkom'])
            ->assertViewHas('baris', fn ($b) => count($b) === 3);
        $this->get('/customer-data?vendor=telkom')->assertViewHas('vendor', 'Telkom')->assertViewHas('baris', fn ($b) => count($b) === 2)
            ->assertSee('/customer-data/tambah?vendor=Telkom', false);
        foreach (['vendor=tidak-ada', 'vendor[]=x'] as $q) {
            $this->get("/customer-data?{$q}")->assertOk()->assertViewHas('baris', fn ($b) => count($b) === 3);
        }
        $this->get('/customer-data/tambah?vendor=Telkom')->assertSee('value="Telkom"', false);
    }

    public function test_hanya_yang_diberi_akses(): void
    {
        $akun = fn (string $h) => User::factory()->create(['role_id' => Role::create(['nama' => $h, 'halaman' => [$h]])->id]);
        $this->actingAs($akun('data-pelanggan'))->getJson('/customer-data')->assertForbidden();
        $this->actingAs($akun('pelanggan-vendor'))->get('/customer-data')->assertOk();
    }
}
