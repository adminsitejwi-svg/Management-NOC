<?php

namespace Tests\Feature;

use App\Models\JadwalPemeliharaan;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ContohPemeliharaanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PemeliharaanTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/maintenance-schedule';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 05:00:00'); // 12.00 WIB
        config(['session.diam' => 0]);
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    private function jadwal(array $isi = []): array
    {
        return $isi + [
            'maintenance_name' => 'Upgrade firmware OLT', 'maintenance_type' => 'Upgrade Maintenance', 'device_name' => 'OLT',
            'location' => 'POP Cirebon', 'description' => 'Upgrade firmware kartu GPON.', 'scheduled_date' => '2026-12-24',
            'start_time' => '22:00', 'end_time' => '23:00', 'technician' => 'Andi', 'status' => 'Scheduled', 'notes' => '',
        ];
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        // Centang lama sewaktu halamannya masih "Coming soon" tidak membuka halaman ini.
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard', 'maintenance-schedule']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get(self::ALAMAT)->assertRedirect('/dashboard');
        $this->post(self::ALAMAT, $this->jadwal())->assertForbidden();

        $role->update(['halaman' => ['jadwal-pemeliharaan']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT)->assertOk();
        $this->get(self::ALAMAT.'/tambah')->assertOk();
    }

    public function test_kosong_lalu_berisi_contoh(): void
    {
        $this->admin()->get(self::ALAMAT)->assertOk()->assertSee('belum tersedia');
        $this->seed(ContohPemeliharaanSeeder::class);
        $this->seed(ContohPemeliharaanSeeder::class); // tidak menggandakan
        $this->assertSame(12, JadwalPemeliharaan::count());

        $this->get(self::ALAMAT)->assertOk()
            ->assertViewHas('baris', fn ($b) => $b->count() === 12)
            ->assertViewHas('jumlah', fn ($j) => $j[''] === 12 && $j['scheduled'] === 5 && $j['in-progress'] === 1 && $j['completed'] === 4)
            ->assertSee('Penggantian access point lantai 2');
        $this->get(self::ALAMAT.'?tampil=delayed')->assertViewHas('baris', fn ($b) => $b->count() === 1 && $b[0]['isi'][8]['t'] === 'Delayed');
        $this->get(self::ALAMAT.'?tampil=ngawur')->assertViewHas('tampil', '');

        // Pekerjaan malam yang lewat tengah malam.
        $this->get(self::ALAMAT)->assertViewHas('baris', fn ($b) => $b->contains(fn ($r) => $r['isi'][6]['t'] === '02:00 (+1 hari)'));
        $this->withCookie('bahasa', 'en')->get(self::ALAMAT)->assertOk()->assertSee('Maintenance Schedule')->assertSee('Activity Name')->assertDontSee('Cari data');
    }

    public function test_tambah_ubah_hapus(): void
    {
        $this->admin()->post(self::ALAMAT, $this->jadwal())->assertRedirect(self::ALAMAT)->assertSessionHas('sukses');
        $j = JadwalPemeliharaan::sole();
        $this->assertSame(['2026-12-24', '22:00', '23:00', null], [$j->scheduled_date, JadwalPemeliharaan::jam($j->start_time), JadwalPemeliharaan::jam($j->end_time), $j->notes]);

        $this->get(self::ALAMAT."/{$j->id}/ubah")->assertOk()->assertSee('Edit Jadwal Pemeliharaan')->assertSee('value="22:00"', false);
        $this->put(self::ALAMAT."/{$j->id}", $this->jadwal(['status' => 'Completed', 'end_time' => '01:30', 'notes' => 'Selesai lancar']))->assertRedirect(self::ALAMAT);
        $this->assertSame(['Completed', '01:30', 'Selesai lancar'], [$j->fresh()->status, JadwalPemeliharaan::jam($j->fresh()->end_time), $j->fresh()->notes]);
        $this->assertTrue($j->fresh()->lewatTengahMalam());

        $this->delete(self::ALAMAT."/{$j->id}")->assertRedirect(self::ALAMAT)->assertSessionHas('sukses');
        $this->assertSame(0, JadwalPemeliharaan::count());
        $this->get(self::ALAMAT."/{$j->id}/ubah")->assertNotFound();
    }

    public function test_aturan_isian(): void
    {
        $this->admin()->from(self::ALAMAT.'/tambah')->post(self::ALAMAT, $this->jadwal([
            'maintenance_type' => 'Asal', 'device_name' => 'Kulkas', 'status' => 'Done', 'end_time' => '22:00', 'scheduled_date' => '24-12-2026', 'technician' => '',
        ]))->assertRedirect(self::ALAMAT.'/tambah')
            ->assertSessionHasErrors(['maintenance_type', 'device_name', 'status', 'scheduled_date', 'technician'])
            ->assertSessionHasErrors(['end_time' => 'Jam Selesai tidak boleh sama dengan Jam Mulai.']);
        $this->assertSame(0, JadwalPemeliharaan::count());

        foreach (JadwalPemeliharaan::PERANGKAT as $p) {
            $this->post(self::ALAMAT, $this->jadwal(['device_name' => $p]))->assertSessionHasNoErrors();
        }
        $this->assertSame(9, JadwalPemeliharaan::count());
    }
}
