<?php

namespace Tests\Feature;

use App\Models\DataCenter;
use App\Models\PerangkatRak;
use App\Models\Rak;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RakDcTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    private function rak(?DataCenter $dc = null): Rak
    {
        $dc ??= DataCenter::create(['kode_dc' => DataCenter::kodeBerikutnya(), 'nama_dc' => 'Uji', 'status' => 1]);

        return Rak::create(['data_center_id' => $dc->id, 'kode_rak' => 'R1', 'nama_rak' => 'Rak', 'ukuran_u' => 10, 'status' => 1]);
    }

    private function pasang(Rak $rak, array $isi, ?PerangkatRak $ubah = null): TestResponse
    {
        $isi += ['data_rak_id' => $rak->id, 'kode_perangkat' => 'P1', 'nama_perangkat' => 'Switch', 'jenis_perangkat' => 'SWITCH', 'ukuran_u' => '1', 'posisi_u' => '', 'status' => '1'];

        return $ubah ? $this->put("/infrastructure/perangkat/{$ubah->id}", $isi) : $this->post('/infrastructure/perangkat', $isi);
    }

    private function ditolak(TestResponse $r, string $pesan): void
    {
        $r->assertRedirect('/infrastructure')->assertSessionHas('form_lama');
        $this->assertStringContainsString($pesan, session('form_lama')['pesan']);
    }

    public function test_hak_akses(): void
    {
        $this->get('/infrastructure')->assertRedirect('/login');

        // Centang lama dari masa "Coming soon" tidak membuka halaman ini.
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard', 'infrastructure']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get('/infrastructure')->assertRedirect('/dashboard');
        $this->post('/infrastructure/dc', ['nama_dc' => 'X', 'status' => 1])->assertForbidden();
        $this->assertSame(0, DataCenter::count());

        $role->update(['halaman' => ['infrastruktur-rak-dc']]);
        $this->actingAs($user->fresh())->get('/infrastructure')->assertOk()->assertDontSee('class="nav-halaman"', false);
        $this->get('/menu/infrastructure')->assertRedirect('/infrastructure');
    }

    public function test_data_center(): void
    {
        $this->admin()->get('/infrastructure')->assertOk();
        $this->post('/infrastructure/dc', ['kode_dc' => 'DC999', 'nama_dc' => 'Cyber </script>', 'status' => '1'])->assertSessionHas('sukses');
        $dc = DataCenter::sole();
        $this->assertSame('DC001', $dc->kode_dc);
        $this->get('/infrastructure')->assertOk()->assertDontSee('Cyber </script>', false);

        $this->put("/infrastructure/dc/{$dc->id}", ['kode_dc' => 'X', 'nama_dc' => 'APJII', 'status' => '0'])->assertSessionHas('sukses');
        $this->assertSame(['DC001', 'APJII'], [$dc->refresh()->kode_dc, $dc->nama_dc]);
        $this->ditolak($this->post('/infrastructure/dc', ['nama_dc' => ' ', 'status' => '1']), 'Nama DC wajib diisi');

        $rak = $this->rak($dc);
        $this->delete("/infrastructure/dc/{$dc->id}")->assertSessionHas('gagal');
        $rak->delete();
        $this->delete("/infrastructure/dc/{$dc->id}")->assertSessionHas('sukses');
        $this->assertSame(0, DataCenter::count());
    }

    public function test_rak(): void
    {
        $rak = $this->admin()->rak();
        $isi = ['data_center_id' => $rak->data_center_id, 'kode_rak' => 'R1', 'nama_rak' => 'Baru', 'ukuran_u' => '42', 'tinggi_cm' => '200.5', 'status' => '1'];
        $this->ditolak($this->post('/infrastructure/rak', $isi), 'Kode Rak sudah dipakai');
        $this->ditolak($this->post('/infrastructure/rak', ['ukuran_u' => '0'] + $isi), 'minimal 1');
        $this->ditolak($this->post('/infrastructure/rak', ['ukuran_u' => '1.234'] + $isi), 'maksimal 2 desimal');
        $this->ditolak($this->post('/infrastructure/rak', ['data_center_id' => '999'] + $isi), 'Data Center yang dipilih tidak tersedia');
        $this->post('/infrastructure/rak', ['kode_rak' => 'R2'] + $isi)->assertSessionHas('sukses');
        // Kode yang sama boleh dipakai di Data Center lain.
        $this->post('/infrastructure/rak', ['data_center_id' => $this->rak()->data_center_id, 'kode_rak' => 'R2'] + $isi)->assertSessionHas('sukses');

        $this->pasang($rak, ['posisi_u' => '9', 'ukuran_u' => '2'])->assertSessionHas('sukses');
        $this->ditolak($this->put("/infrastructure/rak/{$rak->id}", ['ukuran_u' => '9'] + $isi), 'P1 terpasang di U9-U10');
        $this->put("/infrastructure/rak/{$rak->id}", ['ukuran_u' => '10'] + $isi)->assertSessionHas('sukses');
        $this->delete("/infrastructure/rak/{$rak->id}")->assertSessionHas('gagal');
        PerangkatRak::query()->delete();
        $this->delete("/infrastructure/rak/{$rak->id}")->assertSessionHas('sukses');
    }

    public function test_perangkat_dan_posisi(): void
    {
        $rak = $this->admin()->rak();
        $this->pasang($rak, ['posisi_u' => '5', 'ukuran_u' => '2'])->assertSessionHas('sukses');
        $p = PerangkatRak::sole();

        $this->ditolak($this->pasang($rak, []), 'Kode Perangkat sudah dipakai');
        $this->ditolak($this->pasang($rak, ['kode_perangkat' => 'P2', 'posisi_u' => '6']), 'bentrok dengan perangkat P1 di U5-U6');
        $this->ditolak($this->pasang($rak, ['kode_perangkat' => 'P2', 'posisi_u' => '10', 'ukuran_u' => '2']), 'melebihi tinggi rak R1 (10U)');
        $this->ditolak($this->pasang($rak, ['kode_perangkat' => 'P2', 'ip_address' => '10.0.0']), 'IP Address');
        $this->ditolak($this->pasang($rak, ['kode_perangkat' => 'P2', 'mac_address' => 'AA:BB']), 'MAC Address');
        $this->assertSame(1, PerangkatRak::count());

        $this->pasang($rak, ['kode_perangkat' => 'P2', 'posisi_u' => '7'])->assertSessionHas('sukses');
        $this->pasang($rak, ['kode_perangkat' => 'P3', 'tanggal_pasang' => '2026-12-01'])->assertSessionHas('sukses');
        $this->assertNull(PerangkatRak::firstWhere('kode_perangkat', 'P3')->posisi_u);
        // Perangkat yang diubah tidak bentrok dengan dirinya sendiri.
        $this->pasang($rak, ['posisi_u' => '4', 'ukuran_u' => '3'], $p)->assertSessionHas('sukses');
        $this->get('/infrastructure')->assertOk()->assertViewHas('perangkat', fn ($d) => $d->count() === 3);

        $this->delete("/infrastructure/perangkat/{$p->id}")->assertSessionHas('sukses');
        $this->assertSame(2, PerangkatRak::count());
    }
}
