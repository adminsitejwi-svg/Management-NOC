<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorTest extends TestCase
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
        $this->get('/vendor-data')->assertOk()->assertSee('<title>Data Vendor</title>', false)->assertSee('Belum ada data vendor.');
        $this->get('/vendor-data/tambah')->assertOk();
        $this->post('/vendor-data', $this->isi())->assertRedirect(route('vendor'))->assertSessionHas('sukses');
        $this->get('/vendor-data')->assertOk()->assertSee('CID-001')->assertDontSee('Vendor </script>', false);

        $id = Vendor::value('id');
        $this->get("/vendor-data/{$id}/ubah")->assertOk()->assertSee('value="CID-001"', false);
        $this->put("/vendor-data/{$id}", $this->isi(['note' => '']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('d_pelanggan', ['id' => $id, 'note' => null]);
        $this->delete("/vendor-data/{$id}")->assertRedirect(route('vendor'));
        $this->assertDatabaseCount('d_pelanggan', 0);
        $this->get("/vendor-data/{$id}/ubah")->assertNotFound();
    }

    public function test_isian_salah_dan_cid_ganda_ditolak(): void
    {
        $this->post('/vendor-data', [])->assertSessionHasErrors(['nama_vendor', 'cid']);
        $this->post('/vendor-data', $this->isi());
        $this->post('/vendor-data', $this->isi())->assertSessionHasErrors(['cid' => 'CID ini sudah ada pada vendor tersebut.']);
        $this->post('/vendor-data', $this->isi(['nama_vendor' => 'Vendor Dua']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('d_pelanggan', 2);
    }

    public function test_semua_vendor_dalam_satu_tabel_tanpa_navbar(): void
    {
        foreach ([['Telkom', 'T1'], ['biznet', 'B1'], ['Telkom', 'T2']] as [$v, $cid]) {
            Vendor::create(['nama_vendor' => $v, 'cid' => $cid]);
        }

        $this->get('/vendor-data')->assertOk()->assertDontSee('nav-halaman', false)->assertViewHas('baris', fn ($b) => count($b) === 3);
        $this->get('/vendor-data?vendor=Telkom')->assertOk()->assertViewHas('baris', fn ($b) => count($b) === 3); // tautan lama
        $this->get('/vendor-data/tambah')->assertOk()->assertSee('<option value="Telkom">', false);
    }

    public function test_berdiri_sendiri_di_master_data(): void
    {
        $menu = collect(config('menu.Master Data'))->keyBy('nama');
        $this->assertSame('vendor', $menu['Data Vendor']['route']);
        $this->assertArrayNotHasKey('route', $menu['Data Pelanggan']);
        $this->get('/vendor-data')->assertSeeInOrder(['Data Teknis', 'Data Pelanggan', 'Data Vendor', 'Data Toko'], false);
    }

    public function test_hanya_yang_diberi_akses(): void
    {
        $akun = fn (string $h) => User::factory()->create(['role_id' => Role::create(['nama' => $h, 'halaman' => [$h]])->id]);
        $this->actingAs($akun('data-pelanggan'))->getJson('/vendor-data')->assertForbidden();
        $this->actingAs($akun('pelanggan-vendor'))->get('/vendor-data')->assertOk();
    }
}
