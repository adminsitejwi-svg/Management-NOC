<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\Vlan;
use App\Models\VlanPerangkat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class VlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->administrator()->create());
    }

    private function isi(array $lain = []): array
    {
        return $lain + ['vlan_id' => '100', 'nama_vlan' => 'VLAN-CORP', 'jenis_layanan' => 'Corporate', 'lokasi_pop' => 'POP Duren Tiga', 'status' => 'Aktif'];
    }

    /** Data JSON yang dibaca js/vlan.js */
    private function data(TestResponse $r): array
    {
        $this->assertSame(1, preg_match('~id="data-vlan">(.*?)</script>~s', $r->assertOk()->getContent(), $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_tambah_ubah_dan_hapus(): void
    {
        $this->get('/technical-data')->assertSee('href="'.route('vlan').'"', false);
        $this->post('/vlan', $this->isi(['nama_vlan' => '</script>CORP', 'perangkat' => [
            3 => ['nama_perangkat' => 'CORE-1', 'vendor' => null, 'interface_port' => 'ether1', 'mode_port' => 'Trunk'],
            5 => ['nama_perangkat' => '', 'vendor' => '', 'interface_port' => ''],
            7 => ['nama_perangkat' => 'SW-2', 'vendor' => 'Ruijie', 'keterangan' => 'manual'],
        ]]))->assertRedirect('/vlan')->assertSessionHas('sukses');
        $this->post('/vlan', $this->isi(['vlan_id' => 20]))->assertSessionHasNoErrors();
        $this->post('/vlan', $this->isi(['lokasi_pop' => 'POP Bandung', 'jenis_layanan' => 'IPTV']))->assertSessionHasNoErrors(); // ID sama, lokasi lain

        $data = $this->data($this->get('/vlan')->assertSee('<title>Data VLAN</title>', false));
        $this->assertSame([['POP Bandung', 100], ['POP Duren Tiga', 20], ['POP Duren Tiga', 100]], array_map(fn ($v) => [$v['lokasi_pop'], $v['vlan_id']], $data['vlan']));
        $this->assertSame('</script>CORP', $data['vlan'][2]['nama_vlan']);
        $this->assertSame([['CORE-1', null, 'ether1', 'Trunk', null], ['SW-2', 'Ruijie', null, null, 'manual']], array_map(array_values(...), $data['vlan'][2]['perangkat']));
        $this->assertNull($data['lama']);

        // Menyimpan ulang mengganti seluruh mapping perangkatnya.
        $this->put('/vlan/1', $this->isi(['status' => 'Non Aktif', 'perangkat' => [['nama_perangkat' => 'SW-2'], ['nama_perangkat' => 'BARU']]]))->assertRedirect('/vlan')->assertSessionHasNoErrors();
        $this->assertSame(['SW-2', 'BARU'], Vlan::find(1)->perangkat->pluck('nama_perangkat')->all());
        $this->assertSame('Non Aktif', Vlan::find(1)->status);

        $this->delete('/vlan/1')->assertRedirect('/vlan')->assertSessionHas('sukses');
        $this->assertSame([2, 0], [Vlan::count(), VlanPerangkat::count()]);
        $this->delete('/vlan/1')->assertNotFound();
    }

    public function test_isian_salah_ditolak_dan_kembali_ke_pop_up(): void
    {
        $this->post('/vlan', $this->isi())->assertSessionHasNoErrors();
        foreach (['100', '0', '4095', '1.5', 'x', '', ['1']] as $n) {
            $this->from('/vlan')->post('/vlan', $this->isi(['vlan_id' => $n]))->assertRedirect('/vlan')->assertSessionHasErrors('vlan_id');
        }
        foreach (['nama_vlan' => str_repeat('a', 151), 'jenis_layanan' => '', 'lokasi_pop' => ['x'], 'status' => 'Rusak'] as $k => $v) {
            $this->post('/vlan', $this->isi(['vlan_id' => 5, $k => $v]))->assertSessionHasErrors($k);
        }
        $this->assertSame(1, Vlan::count());

        $data = $this->data($this->from('/vlan')->followingRedirects()->put('/vlan/1', $this->isi(['id' => '1', 'nama_vlan' => 'Diketik', 'perangkat' => [['nama_perangkat' => 'A'], ['nama_perangkat' => '', 'vendor' => 'Cisco']]])));
        $this->assertSame('Nama Perangkat pada mapping baris 2 wajib diisi.', $data['pesan']);
        $this->assertSame(['1', 'Diketik', 'Cisco'], [$data['lama']['id'], $data['lama']['nama_vlan'], $data['lama']['perangkat'][1]['vendor']]);
        $this->assertSame(['VLAN-CORP', 0], [Vlan::first()->nama_vlan, VlanPerangkat::count()]);
    }

    public function test_hak_akses(): void
    {
        $akun = fn (array $h) => User::factory()->create(['role_id' => Role::create(['nama' => implode($h), 'halaman' => $h])->id]);
        $this->actingAs($akun(['data-teknis']))->getJson('/vlan')->assertForbidden();
        $this->postJson('/vlan', $this->isi())->assertForbidden();
        $this->actingAs($akun(['data-vlan']))->get('/vlan')->assertOk()->assertDontSee('href="'.route('data-teknis').'"', false);
    }
}
