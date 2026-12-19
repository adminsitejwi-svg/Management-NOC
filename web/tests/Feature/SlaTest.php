<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Sla\Halaman;
use Database\Seeders\ContohSlaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SlaTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/sla-management';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-19 05:00:00'); // 12.00 WIB
        config(['session.diam' => 0]);
    }

    private function admin(): static
    {
        $this->seed(ContohSlaSeeder::class);

        return $this->actingAs(User::factory()->administrator()->create());
    }

    private function id(string $tabel, string $kolom, string $nilai): int
    {
        return DB::table($tabel)->where($kolom, $nilai)->value('id');
    }

    private function tiket(array $isi = []): array
    {
        return $isi + [
            'kode_ticket' => 'TCK-003', 'nama_gangguan' => 'Link putus', 'contract_id' => $this->id('sla_contracts', 'kode_kontrak', 'KON-SLA-001'), 'priority_id' => $this->id('sla_priorities', 'kode_prioritas', 'P1'),
            'waktu_laporan' => '2026-12-19T11:00', 'waktu_respons' => '2026-12-19T11:10', 'waktu_penyelesaian' => '2026-12-19T11:40', 'status_ticket' => 'Resolved',
        ];
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard', 'sla-management']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get(self::ALAMAT.'/kontrak')->assertRedirect('/dashboard');
        $this->post(self::ALAMAT.'/master', [])->assertForbidden();
        $this->getJson(self::ALAMAT.'/laporan/hitung')->assertForbidden();

        $role->update(['halaman' => ['manajemen-sla']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT.'/kontrak')->assertOk();
        $this->get('/menu/sla-management')->assertRedirect(self::ALAMAT);
    }

    public function test_semua_halaman_kosong_dan_berisi_contoh(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        foreach (Halaman::semua() as $kunci => $h) {
            $this->get(self::ALAMAT."/{$kunci}")->assertOk()->assertSee('belum tersedia');
            $this->get(self::ALAMAT."/{$kunci}/tambah")->assertOk()->assertSee('Tambah '.$h['judul']);
        }

        $this->seed(ContohSlaSeeder::class);
        $this->seed(ContohSlaSeeder::class); // tidak menggandakan
        $jumlah = ['master' => 3, 'target' => 3, 'kontrak' => 2, 'prioritas' => 4, 'insiden' => 2, 'eskalasi' => 4, 'laporan' => 2];
        foreach (Halaman::semua() as $kunci => $h) {
            $this->assertSame($jumlah[$kunci], DB::table($h['tabel'])->count(), $kunci);
            $this->get(self::ALAMAT."/{$kunci}")->assertOk()->assertViewHas('baris', fn ($b) => $b->count() === $jumlah[$kunci]);
            $id = DB::table($h['tabel'])->value('id');
            $this->get(self::ALAMAT."/{$kunci}/{$id}/ubah")->assertOk()->assertSee('Edit '.$h['judul']);
            $this->get(self::ALAMAT."/{$kunci}/99999/ubah")->assertNotFound();
            $this->withCookie('bahasa', 'en')->get(self::ALAMAT."/{$kunci}")->assertOk()->assertDontSee('Semua')->assertDontSee('Cari data')->assertDontSee('Waktu');
            $this->withCookie('bahasa', 'en')->get(self::ALAMAT."/{$kunci}/tambah")->assertOk()->assertDontSee('Pilih')->assertDontSee('Kembali')->assertDontSee('menit');
            $this->withCookie('bahasa', 'id');
        }
        $this->get(self::ALAMAT.'/ngawur')->assertNotFound();

        $sel = fn (string $kunci, int $baris, string $kolom) => $this->get(self::ALAMAT."/{$kunci}")->viewData('baris')[$baris]['isi'][array_search($kolom, array_keys(Halaman::semua()[$kunci]['kolom']), true)]['t'];
        $this->assertSame('99,9%', $sel('target', 0, 'target_uptime'));
        $this->assertSame('-', $sel('target', 1, 'max_latency'));
        $this->assertSame('1.440 menit', $sel('prioritas', 2, 'resolution_time'));
        $this->assertSame(['Breached', '45 menit'], [$sel('insiden', 0, 'status_sla'), $sel('insiden', 0, 'response_duration')]);
        $this->assertSame(['Within SLA', '1 Desember 2026 08:00'], [$sel('insiden', 1, 'status_sla'), $sel('insiden', 1, 'waktu_laporan')]);
        $this->assertSame(['98%', '95,83%'], [$sel('laporan', 0, 'compliance_percentage'), $sel('laporan', 1, 'compliance_percentage')]);
    }

    public function test_tambah_ubah_hapus_master(): void
    {
        $this->admin()->get(self::ALAMAT.'/master/tambah')->assertSee('value="SLA-004"', false);
        $isi = ['kode_sla' => 'SLA-004', 'nama_sla' => '<b>Wifi</b>', 'jenis_layanan' => 'Internet', 'status' => 'Active', 'deskripsi' => ''];
        $this->post(self::ALAMAT.'/master', $isi)->assertRedirect(self::ALAMAT.'/master')->assertSessionHas('sukses', 'Data Master SLA berhasil ditambahkan.');
        $this->get(self::ALAMAT.'/master')->assertDontSee('<b>Wifi</b>', false);
        $id = $this->id('sla_master', 'kode_sla', 'SLA-004');
        $this->assertNotNull(DB::table('sla_master')->find($id)->created_at);

        $this->post(self::ALAMAT.'/master', $isi)->assertSessionHasErrors('kode_sla');
        $this->post(self::ALAMAT.'/master', ['jenis_layanan' => 'Lain', 'status' => 'X'] + $isi)->assertSessionHasErrors(['jenis_layanan', 'status']);
        $this->put(self::ALAMAT."/master/{$id}", ['nama_sla' => 'Wifi', 'status' => 'Inactive'] + $isi)->assertSessionHasNoErrors();
        $this->assertSame(['Wifi', 'Inactive'], [DB::table('sla_master')->find($id)->nama_sla, DB::table('sla_master')->find($id)->status]);

        $this->delete(self::ALAMAT."/master/{$id}")->assertSessionHas('sukses');
        $dipakai = $this->id('sla_master', 'kode_sla', 'SLA-001');
        $this->delete(self::ALAMAT."/master/{$dipakai}")->assertSessionHas('gagal', 'Data ini masih dipakai 1 data di Target SLA. Hapus atau pindahkan dulu.');
        $this->assertSame(3, DB::table('sla_master')->count());
    }

    public function test_aturan_antar_data(): void
    {
        $this->admin();
        $this->post(self::ALAMAT.'/target', ['sla_id' => $this->id('sla_master', 'kode_sla', 'SLA-001'), 'target_uptime' => '99.9', 'response_time' => 1, 'resolution_time' => 2])
            ->assertSessionHasErrors(['sla_id' => 'SLA ini sudah punya target. Ubah data yang sudah ada.']);
        $this->post(self::ALAMAT.'/target', ['target_uptime' => '100.5'])->assertSessionHasErrors(['target_uptime', 'sla_id']);

        $eskalasi = ['priority_id' => $this->id('sla_priorities', 'kode_prioritas', 'P1'), 'level' => 1, 'nama_level' => 'A', 'penanggung_jawab' => 'B', 'batas_waktu' => 5, 'notifikasi' => '0', 'status' => 'Active'];
        $this->post(self::ALAMAT.'/eskalasi', $eskalasi)->assertSessionHasErrors(['level' => 'Level ini sudah ada di prioritas tersebut.']);
        $this->post(self::ALAMAT.'/eskalasi', ['priority_id' => $this->id('sla_priorities', 'kode_prioritas', 'P2')] + $eskalasi)->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('sla_escalations')->latest('id')->value('notifikasi'));

        $laporan = ['contract_id' => $this->id('sla_contracts', 'kode_kontrak', 'KON-SLA-001'), 'periode_mulai' => '2026-11-01', 'periode_akhir' => '2026-11-30', 'total_ticket' => 3, 'ticket_selesai' => 3, 'ticket_breached' => 1];
        $this->post(self::ALAMAT.'/laporan', $laporan)->assertSessionHasErrors(['periode_akhir' => 'Laporan kontrak ini untuk periode tersebut sudah ada.']);
        $this->post(self::ALAMAT.'/laporan', ['periode_mulai' => '2026-10-01', 'periode_akhir' => '2026-09-01', 'ticket_breached' => 4] + $laporan)->assertSessionHasErrors(['periode_akhir', 'ticket_breached']);
        $this->post(self::ALAMAT.'/laporan', ['periode_mulai' => '2026-10-01', 'periode_akhir' => '2026-10-31', 'compliance_percentage' => 100] + $laporan)->assertSessionHasNoErrors();
        $this->assertEquals(66.67, DB::table('sla_reports')->latest('id')->value('compliance_percentage'));
    }

    public function test_tiket_dihitung_otomatis(): void
    {
        $this->admin();
        $data = fn () => DB::table('sla_incidents')->latest('id')->first();

        $this->post(self::ALAMAT.'/insiden', $this->tiket(['status_sla' => 'Breached']))->assertSessionHasNoErrors();
        $this->assertSame([10, 40, 'Within SLA', '2026-12-19 04:00:00'], [(int) $data()->response_duration, (int) $data()->resolution_duration, $data()->status_sla, $data()->waktu_laporan]);
        $this->get(self::ALAMAT.'/insiden/'.$data()->id.'/ubah')->assertSee('value="2026-12-19T11:00"', false);

        $this->post(self::ALAMAT.'/insiden', $this->tiket(['kode_ticket' => 'A', 'waktu_respons' => '2026-12-19T10:00']))->assertSessionHasErrors('waktu_respons');
        $this->post(self::ALAMAT.'/insiden', $this->tiket(['kode_ticket' => 'A', 'waktu_respons' => '']))->assertSessionHasErrors('waktu_respons');
        $this->post(self::ALAMAT.'/insiden', $this->tiket(['kode_ticket' => 'A', 'waktu_penyelesaian' => '']))->assertSessionHasErrors('waktu_penyelesaian');
        $this->post(self::ALAMAT.'/insiden', $this->tiket(['kode_ticket' => 'A', 'status_ticket' => 'Open']))->assertSessionHasErrors('status_ticket');

        // Tiket terbuka: statusnya berubah sendiri begitu lewat batas, dan eskalasinya naik.
        $this->post(self::ALAMAT.'/insiden', $this->tiket(['kode_ticket' => 'TCK-004', 'waktu_laporan' => '2026-12-19T11:50', 'waktu_respons' => '', 'waktu_penyelesaian' => '', 'status_ticket' => 'Open']))->assertSessionHasNoErrors();
        $this->assertSame(['Within SLA', null], [$data()->status_sla, $data()->response_duration]);
        $this->travel(25)->minutes();
        $this->get(self::ALAMAT.'/insiden')->assertSee('Level 2 - Network Engineer');
        $this->assertSame('Breached', $data()->status_sla);
    }

    public function test_laporan_dihitung_dari_tiket(): void
    {
        $this->admin();
        $kontrak = $this->id('sla_contracts', 'kode_kontrak', 'KON-SLA-001');
        $alamat = fn (string $a, string $b) => self::ALAMAT."/laporan/hitung?contract_id={$kontrak}&periode_mulai={$a}&periode_akhir={$b}";
        // 1 Desember: gangguan 08.00-10.00 dari contoh, ditambah 09.00-11.00 yang bertumpuk = 3 jam dari 24 jam.
        $this->post(self::ALAMAT.'/insiden', $this->tiket(['waktu_laporan' => '2026-12-01T09:00', 'waktu_respons' => '2026-12-01T09:20', 'waktu_penyelesaian' => '2026-12-01T11:00']))->assertSessionHasNoErrors();

        $this->getJson($alamat('2026-12-01', '2026-12-01'))->assertOk()->assertExactJson([
            'total_ticket' => 2, 'ticket_selesai' => 2, 'ticket_breached' => 1, 'uptime_percentage' => 87.5, 'rata_response_time' => 15, 'rata_resolution_time' => 120,
        ]);
        $this->getJson($alamat('2026-12-02', '2026-12-03'))->assertJson(['total_ticket' => 0, 'uptime_percentage' => 100, 'rata_response_time' => null]);
        $this->getJson($alamat('2027-01-01', '2027-01-31'))->assertJson(['uptime_percentage' => null]);
        $this->getJson($alamat('2026-12-03', '2026-12-02'))->assertUnprocessable();
    }

    public function test_kontrak_dokumen_dan_kedaluwarsa(): void
    {
        $this->admin();
        $pdf = function (string $isi = "%PDF-1.4\n%%EOF", string $nama = 'Kontrak.pdf') {
            file_put_contents($lokasi = tempnam(sys_get_temp_dir(), 'uji'), $isi);

            return new UploadedFile($lokasi, $nama, null, null, true);
        };
        $isi = ['kode_kontrak' => 'KON/3', 'nama_pelanggan' => 'PT X', 'sla_id' => $this->id('sla_master', 'kode_sla', 'SLA-001'), 'jenis_kontrak' => 'Vendor', 'tanggal_mulai' => '2026-01-01', 'tanggal_berakhir' => '2026-12-18', 'nilai_kontrak' => '1500000.5', 'status' => 'Active'];

        $this->post(self::ALAMAT.'/kontrak', ['dokumen_kontrak' => $pdf('<?php echo 1;')] + $isi)->assertSessionHasErrors(['dokumen_kontrak' => 'Dokumen harus PDF, PNG, atau JPG.']);
        $this->post(self::ALAMAT.'/kontrak', ['dokumen_kontrak' => $pdf()] + $isi)->assertSessionHasNoErrors();
        $k = DB::table('sla_contracts')->latest('id')->first();
        $this->get(self::ALAMAT."/kontrak/{$k->id}/dokumen")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(self::ALAMAT.'/kontrak')->assertOk()->assertSee('Rp 1.500.000,5');
        $this->assertSame('Expired', DB::table('sla_contracts')->find($k->id)->status);
        $this->assertSame('Active', DB::table('sla_contracts')->where('kode_kontrak', 'KON-SLA-001')->value('status'));

        // Menyimpan tanpa memilih file baru tidak menghilangkan dokumennya.
        $this->put(self::ALAMAT."/kontrak/{$k->id}", $isi)->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists($k->dokumen_kontrak);
        $this->put(self::ALAMAT."/kontrak/{$k->id}", $isi + ['hapus_dokumen_kontrak' => 1])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($k->dokumen_kontrak);
        $this->get(self::ALAMAT."/kontrak/{$k->id}/dokumen")->assertNotFound();
        $this->delete(self::ALAMAT."/kontrak/{$k->id}")->assertSessionHas('sukses');
    }
}
