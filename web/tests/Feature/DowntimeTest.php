<?php

namespace Tests\Feature;

use App\Models\DowntimePelanggan;
use App\Models\Pelanggan;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DowntimeTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/downtime-all-customer/retail';

    private const ISI = [
        'client' => 'Toko <Sinar>', 'jenis_layanan' => 'Broadband', 'solver' => 'Budi', 'start_time' => '2026-12-05T22:50', 'finish_time' => '2026-12-07T01:05',
        'problem' => "Kabel putus\nTiang miring", 'action' => 'Sambung ulang', 'note' => '', 'backup_start' => '2026-12-05T23:00', 'backup_finish' => '2026-12-06T01:30',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-31 18:00:00'); // 1 Januari 2027 01:00 WIB
        $this->actingAs(User::factory()->administrator()->create());
    }

    public function test_tambah_menghitung_durasi_dan_tampil_di_bulannya(): void
    {
        $this->get(self::ALAMAT)->assertOk()->assertSee('Downtime Retail - Januari 2027')->assertSee('Belum ada gangguan');
        $this->get(self::ALAMAT.'/tambah')->assertOk();
        $this->post(self::ALAMAT, self::ISI + ['durasi_menit' => 1, 'segmen' => 'corporate'])->assertRedirect(self::ALAMAT.'?bulan=2026-12')->assertSessionHas('sukses');
        $this->assertDatabaseHas('d_downtime_pelanggan', ['segmen' => 'retail', 'start_time' => '2026-12-05 22:50:00', 'durasi_menit' => 26 * 60 + 15, 'backup_durasi_menit' => 150, 'note' => null]);

        $this->get(self::ALAMAT.'?bulan=2026-12')->assertOk()->assertSee('Downtime Retail - Desember 2026')->assertDontSee('Toko <Sinar>', false)
            ->assertViewHas('baris', fn ($b) => array_column($b[0]['isi'], 't') === ['Toko <Sinar>', '05/12/2026 22:50', '07/12/2026 01:05', '26', '15', 'Broadband', "Kabel putus\nTiang miring", 'Sambung ulang', '-', 'Budi',
                '05/12/2026 23:00', '06/12/2026 01:30', '2 jam 30 menit']);
        $this->get(self::ALAMAT)->assertDontSee('Sinar');
        $this->get(self::ALAMAT.'?bulan=semua')->assertSee('Semua Bulan')->assertSee('Sinar');
        $this->get(self::ALAMAT.'?bulan=2026-99')->assertOk()->assertSee('Downtime Retail - Januari 2027');
        $this->get(self::ALAMAT.'?bulan[]=x')->assertOk();
    }

    public function test_ubah_dan_hapus(): void
    {
        $this->post(self::ALAMAT, self::ISI);
        $id = DowntimePelanggan::value('id');
        $this->get(self::ALAMAT."/{$id}/ubah")->assertOk()->assertSee('value="2026-12-05T22:50"', false);
        $this->put(self::ALAMAT."/{$id}", ['finish_time' => '2026-12-05T22:50', 'backup_start' => '', 'backup_finish' => ''] + self::ISI)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('d_downtime_pelanggan', ['id' => $id, 'durasi_menit' => 0, 'backup_start' => null, 'backup_durasi_menit' => null]);
        $this->delete(self::ALAMAT."/{$id}")->assertRedirect(self::ALAMAT.'?bulan=2026-12');
        $this->assertDatabaseCount('d_downtime_pelanggan', 0);
        $this->delete(self::ALAMAT."/{$id}")->assertNotFound();
    }

    public function test_isian_salah_ditolak(): void
    {
        $this->post(self::ALAMAT, ['finish_time' => '2026-12-05T22:49'] + self::ISI)->assertSessionHasErrors(['finish_time' => 'Finish Time tidak boleh sebelum Start Time.']);
        $this->post(self::ALAMAT, ['backup_finish' => ''] + self::ISI)->assertSessionHasErrors('backup_finish');
        $this->post(self::ALAMAT, ['backup_start' => ''] + self::ISI)->assertSessionHasErrors('backup_start');
        $this->post(self::ALAMAT, [])->assertSessionHasErrors(['client', 'jenis_layanan', 'solver', 'start_time', 'finish_time', 'problem', 'action']);
        $this->assertDatabaseCount('d_downtime_pelanggan', 0);
    }

    public function test_corporate_tidak_tercampur_dan_mengikuti_hak_akses(): void
    {
        $lain = DowntimePelanggan::create(['segmen' => 'corporate', 'client' => 'PT Lain', 'backup_start' => null, 'backup_finish' => null] + self::ISI);
        $this->get(self::ALAMAT.'?bulan=semua')->assertDontSee('PT Lain');
        $this->get(self::ALAMAT."/{$lain->id}/ubah")->assertNotFound();
        $this->delete(self::ALAMAT."/{$lain->id}")->assertNotFound();

        $akun = fn (array $h) => User::factory()->create(['role_id' => Role::create(['nama' => implode($h), 'halaman' => $h])->id]);
        $this->actingAs($akun(['downtime-all-customer-retail']))->getJson(self::ALAMAT)->assertForbidden();
        $this->actingAs($akun(['downtime-retail']))->get(self::ALAMAT)->assertOk();
    }

    public function test_corporate_memakai_vendor_dari_data_pelanggan(): void
    {
        $alamat = '/downtime-all-customer/corporate';
        $this->get($alamat)->assertOk()->assertDontSee('nav-halaman')->assertDontSee('menu-baru">New', false);
        $this->get("{$alamat}/tambah")->assertOk()->assertSee('Belum ada vendor.');
        $this->post($alamat, self::ISI)->assertSessionHasErrors('vendor');

        Pelanggan::create(['nama_vendor' => 'Telkom & Co', 'cid' => 'A1']);
        Pelanggan::create(['nama_vendor' => 'Telkom & Co', 'cid' => 'A2']);
        Pelanggan::create(['nama_vendor' => 'Biznet', 'cid' => 'B1']);
        $this->post($alamat, ['vendor' => 'Lain'] + self::ISI)->assertSessionHasErrors(['vendor' => 'Pilih vendor dari Data Pelanggan.']);
        $this->post($alamat, ['vendor' => 'Telkom & Co'] + self::ISI)->assertRedirect("{$alamat}?vendor=Telkom%20%26%20Co&bulan=2026-12");
        $this->assertDatabaseHas('d_downtime_pelanggan', ['segmen' => 'corporate', 'vendor' => 'Telkom & Co']);

        $this->get("{$alamat}?bulan=2026-12")->assertOk()->assertSeeInOrder(['nav-halaman', 'Biznet', 'Telkom &amp; Co'], false)
            ->assertViewHas('daftarVendor', fn ($v) => $v->all() === ['Biznet', 'Telkom & Co'])
            ->assertViewHas('baris', fn ($b) => array_column($b[0]['isi'], 't')[1] === 'Telkom & Co' && count($b[0]['isi']) === 14);
        $this->get("{$alamat}?bulan=2026-12&vendor=Biznet")->assertViewHas('baris', fn ($b) => $b->isEmpty());
        $this->get("{$alamat}?bulan=2026-12&vendor=".urlencode('Telkom & Co'))->assertViewHas('baris', fn ($b) => count($b) === 1)->assertSee('Downtime Corporate - Telkom \\u0026 Co - Desember 2026', false);
        $this->get("{$alamat}?vendor[]=x&bulan=2026-12")->assertOk()->assertViewHas('baris', fn ($b) => count($b) === 1);

        // Vendor yang sudah dihapus dari Data Pelanggan tetap bisa dibuka dan disimpan.
        Pelanggan::query()->delete();
        $id = DowntimePelanggan::value('id');
        $this->get("{$alamat}/{$id}/ubah")->assertOk()->assertSee('<option selected>Telkom &amp; Co</option>', false);
        $this->put("{$alamat}/{$id}", ['vendor' => 'Telkom & Co', 'solver' => 'Ani'] + self::ISI)->assertSessionHasNoErrors();
        $this->get(self::ALAMAT.'?bulan=semua')->assertDontSee('Telkom')->assertDontSee('nav-halaman');
        $this->delete("{$alamat}/{$id}")->assertSessionHas('sukses');

        $akun = fn (string $h) => User::factory()->create(['role_id' => Role::create(['nama' => $h, 'halaman' => [$h]])->id]);
        $this->actingAs($akun('downtime-all-customer-corporate'))->getJson($alamat)->assertForbidden();
        $this->actingAs($akun('downtime-corporate'))->get($alamat)->assertOk();
    }
}
