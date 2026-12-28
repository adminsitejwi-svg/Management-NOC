<?php

namespace Tests\Feature;

use App\Models\AksesPerangkat;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AksesPerangkatTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/device-access';

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get(self::ALAMAT)->assertRedirect('/dashboard');
        $this->postJson(self::ALAMAT.'/password', ['jenis' => 'router'])->assertForbidden();

        $role->update(['halaman' => ['akses-perangkat']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT)->assertOk()->assertSee('Akses Perangkat</h1>', false);
    }

    public function test_simpan_ubah_hapus_dan_password(): void
    {
        $r = $this->admin()->postJson(self::ALAMAT.'/simpan', ['jenis' => 'switch', 'baris' => [
            ['id' => 0, 'ip' => ' 10.0.0.1 ', 'username' => 'adm', 'password' => ' rahasia-uji ', 'port' => '22', 'port_telnet' => '23', 'keterangan' => '</script>'],
            ['id' => 0, 'ip' => 'sw.contoh.id'],
        ]])->assertOk()->assertJson(['ok' => true]);
        $a = AksesPerangkat::find($r->json('id.0'));
        $this->assertSame('10.0.0.1', $a->ip);
        $this->assertStringNotContainsString('rahasia-uji', $a->password);
        $this->assertSame(' rahasia-uji ', $a->bukaPassword());

        $this->get(self::ALAMAT)->assertOk()->assertSee('10.0.0.1')->assertDontSee('rahasia-uji')->assertDontSee('"</script>', false);
        $this->postJson(self::ALAMAT.'/password', ['jenis' => 'switch'])->assertExactJson(['ok' => true, 'password' => [$a->id => ' rahasia-uji ']]);
        $this->postJson(self::ALAMAT.'/password', ['jenis' => 'router'])->assertContent('{"ok":true,"password":{}}');

        // Kolom yang tidak dikirim tidak berubah; yang dikirim kosong dikosongkan.
        $this->postJson(self::ALAMAT.'/simpan', ['jenis' => 'switch', 'baris' => [['id' => $a->id, 'port' => '']]])->assertJson(['ok' => true]);
        $a->refresh();
        $this->assertNull($a->port);
        $this->assertSame(' rahasia-uji ', $a->bukaPassword());

        $this->postJson(self::ALAMAT.'/hapus', ['id' => $a->id])->assertJson(['ok' => true]);
        $this->assertModelMissing($a);
        $this->postJson(self::ALAMAT.'/simpan', ['jenis' => 'switch', 'baris' => [['id' => $a->id, 'port' => '1']]])->assertJson(['ok' => false]);
    }

    public function test_kolom_tambahan(): void
    {
        $this->admin();
        $kolom = fn (array $isi) => $this->postJson(self::ALAMAT.'/kolom', $isi + ['jenis' => 'router'])->assertOk();
        $a = $kolom(['nama' => ' Lokasi '])->assertJson(['ok' => true, 'nama' => 'Lokasi'])->json('kunci');
        $b = $kolom(['nama' => 'VLAN'])->json('kunci');
        foreach (['lokasi', 'Password', ' ', str_repeat('x', 51)] as $nama) {
            $kolom(['nama' => $nama])->assertJson(['ok' => false]);
        }
        $kolom(['nama' => 'Lokasi', 'jenis' => 'cloud'])->assertJson(['ok' => true]);

        $simpan = fn (array $baris) => $this->postJson(self::ALAMAT.'/simpan', ['jenis' => 'router', 'baris' => [$baris]])->assertOk();
        $id = $simpan(['id' => 0, 'ip' => '10.0.0.1', $a => 'Cirebon', $b => '100'])->json('id.0');
        $simpan(['id' => $id, $b => ''])->assertJson(['ok' => true]);
        $this->assertSame([$a => 'Cirebon'], AksesPerangkat::find($id)->tambahan);
        $simpan(['id' => $id, $a => str_repeat('x', 256)])->assertJson(['ok' => false]);
        $this->get(self::ALAMAT)->assertOk()->assertSee('"'.$a.'":"Cirebon"', false);

        $kolom(['id' => (int) substr($a, 1), 'nama' => 'Site'])->assertJson(['ok' => true, 'kunci' => $a]);
        $this->postJson(self::ALAMAT.'/kolom/hapus', ['id' => (int) substr($a, 1)])->assertJson(['ok' => true]);
        $this->assertNull(AksesPerangkat::find($id)->tambahan);
        $simpan(['id' => $id, $a => 'x'])->assertJson(['ok' => false]);
    }

    public function test_satu_baris_salah_membatalkan_semua(): void
    {
        $this->admin();
        $salah = fn (string $jenis, array $baris) => $this->postJson(self::ALAMAT.'/simpan', ['jenis' => $jenis, 'baris' => $baris])
            ->assertOk()->assertJson(['ok' => false])->json('salah.*.kolom');
        $this->assertSame(['ip', 'port'], $salah('router', [['ip' => '10.0.0.1'], ['ip' => '10.0.0.999'], ['ip' => '10.0.0.2', 'port' => '70000']]));
        $this->assertSame(['ip'], $salah('router', [['username' => 'x']]));
        $this->assertSame(['username'], $salah('cloud', [['password' => 'x']]));
        $this->assertSame(0, AksesPerangkat::count());
        $this->postJson(self::ALAMAT.'/simpan', ['jenis' => 'lain', 'baris' => [[]]])->assertJson(['ok' => false]);
        $this->postJson(self::ALAMAT.'/simpan', ['jenis' => 'cloud', 'baris' => ['x']])->assertJson(['ok' => false]);
    }
}
