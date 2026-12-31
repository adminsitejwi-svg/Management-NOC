<?php

namespace Tests\Feature;

use App\Models\PengirimanPerangkat;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PengirimanTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/device-delivery';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['session.diam' => 0]);
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    private function kiriman(array $isi = []): array
    {
        return $isi + [
            'nomor_resi' => 'JP1234567890', 'tanggal_kirim' => '2026-12-31', 'pengirim' => 'Andi', 'penerima' => 'Budi',
            'asal' => 'Kantor', 'tujuan' => 'POP', 'perangkat' => 'Router', 'ekspedisi' => 'J&T', 'status' => 'Proses',
        ];
    }

    public function test_dashboard_menghitung_pengiriman_per_status_dan_bulan(): void
    {
        foreach ([['Proses', '2026-12-31'], ['Proses', '2026-12-01'], ['Diterima', '2026-11-30']] as [$status, $tanggal]) {
            PengirimanPerangkat::create($this->kiriman(['status' => $status, 'tanggal_kirim' => $tanggal]));
        }
        $this->assertSame(['2026-12' => ['Proses' => 2], '2026-11' => ['Diterima' => 1]], PengirimanPerangkat::statusPerBulan());
        $this->admin()->get('/dashboard')->assertOk()->assertSee('<strong>3</strong> <span>Total pengiriman barang</span>', false)
            ->assertSee('{"2026-12":{"Proses":2},"2026-11":{"Diterima":1}}', false)->assertSee('November 2026');

        $tamu = User::factory()->create(['role_id' => Role::create(['nama' => 'Tamu', 'halaman' => ['dashboard']])->id]);
        $this->actingAs($tamu)->get('/dashboard')->assertOk()->assertSee('<strong>–</strong> <span>Total pengiriman barang</span>', false)
            ->assertSee('belum diberi akses ke Pengiriman Perangkat')->assertDontSee('dasbor-tiket.js');
    }

    public function test_dashboard_peta_per_jam_dan_per_tujuan(): void
    {
        $this->travelTo('2026-12-31 08:30:00'); // UTC = 15.30 WIB
        foreach (['2026-12-31 08:10:00', '2026-12-31 08:20:00', '2026-12-24 17:05:00', '2026-12-24 16:59:00'] as $i => $dicatat) {
            PengirimanPerangkat::forceCreate($this->kiriman(['tujuan' => $i ? 'BTS' : 'POP']) + ['created_at' => CarbonImmutable::parse($dicatat, 'UTC')->setTimezone(config('app.timezone'))]);
        }
        $peta = PengirimanPerangkat::perJam();
        $this->assertCount(7, $peta);
        $this->assertSame([2, null, 1], [$peta[6]['jam'][15], $peta[6]['jam'][16], $peta[0]['jam'][0]]); // 25 Des 00.05 WIB masuk, 24 Des 23.59 tidak
        $this->assertSame(3, collect($peta)->pluck('jam')->flatten()->sum());
        $this->assertSame(['BTS' => 3, 'POP' => 1], PengirimanPerangkat::perTujuan());
        $this->admin()->get('/dashboard')->assertOk()->assertSee('Peta pengiriman barang')->assertSee('15:00: 2 pengiriman')->assertDontSee('Peta gangguan');
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        // Centang lama sewaktu halamannya masih "Coming soon" tidak membuka halaman ini.
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard', 'device-delivery']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $p = PengirimanPerangkat::create($this->kiriman(['foto' => 'pengiriman/a.jpg']));
        Storage::disk('local')->put('pengiriman/a.jpg', 'x');
        $this->actingAs($user)->get(self::ALAMAT)->assertRedirect('/dashboard');
        $this->get(self::ALAMAT."/{$p->id}/bukti/foto")->assertRedirect('/dashboard');
        $this->post(self::ALAMAT, $this->kiriman())->assertForbidden();

        $role->update(['halaman' => ['pengiriman-perangkat']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT)->assertOk();
        $this->get(self::ALAMAT.'/tambah')->assertOk();
        $this->get(self::ALAMAT."/{$p->id}/bukti/foto")->assertOk();
    }

    public function test_daftar_dan_saringan(): void
    {
        $this->admin()->get(self::ALAMAT)->assertOk()->assertSee('belum tersedia');
        PengirimanPerangkat::create($this->kiriman());
        PengirimanPerangkat::create($this->kiriman(['status' => 'Diterima', 'tanggal_kirim' => '2026-12-30', 'nomor_resi' => null, 'ekspedisi' => 'Kurir Internal']));

        $this->get(self::ALAMAT)->assertOk()->assertSee('Pengiriman Perangkat</h1>', false)
            ->assertViewHas('jumlah', fn ($j) => $j === ['' => 2, 'proses' => 1, 'diterima' => 1, 'pending' => 0])
            ->assertViewHas('baris', fn ($b) => $b[0]['isi'][0]['t'] === 'JP1234567890' && $b[1]['isi'][0]['t'] === '-' && $b[0]['isi'][9]['t'] === '-' && $b[0]['isi'][10]['t'] === '-');
        $this->get(self::ALAMAT.'?tampil=diterima')->assertViewHas('baris', fn ($b) => $b->count() === 1);
        $this->get(self::ALAMAT.'?tampil=ngawur')->assertViewHas('tampil', '');
        $this->withCookie('bahasa', 'en')->get(self::ALAMAT)->assertOk()->assertSee('Device Delivery')->assertSee('Tracking Number')->assertSee('Internal Courier')->assertDontSee('Nomor Resi');
    }

    public function test_tambah_ubah_hapus_beserta_bukti(): void
    {
        $disk = Storage::disk('local');
        $this->admin()->post(self::ALAMAT, $this->kiriman([
            'foto' => UploadedFile::fake()->image('paket.JPG'), 'tanda_terima' => UploadedFile::fake()->create('resi.pdf', 20, 'application/pdf'),
        ]))->assertRedirect(self::ALAMAT)->assertSessionHas('sukses', 'Pengiriman JP1234567890 berhasil ditambahkan.');
        $p = PengirimanPerangkat::sole();
        $disk->assertExists([$p->foto, $p->tanda_terima]);
        [$foto, $terima] = [$p->foto, $p->tanda_terima];
        $this->get(self::ALAMAT."/{$p->id}/bukti/foto")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(self::ALAMAT."/{$p->id}/bukti/tanda_terima")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(self::ALAMAT."/{$p->id}/bukti/pengirim")->assertNotFound();
        $this->get(self::ALAMAT."/{$p->id}/ubah")->assertOk()->assertSee('Edit Pengiriman Perangkat')->assertSee('Lihat berkas saat ini');

        // Tanpa memilih berkas, bukti lama tetap ada.
        $this->put(self::ALAMAT."/{$p->id}", $this->kiriman(['status' => 'Diterima']))->assertRedirect(self::ALAMAT)->assertSessionHasNoErrors();
        $this->assertSame(['Diterima', $foto, $terima], [$p->fresh()->status, $p->fresh()->foto, $p->fresh()->tanda_terima]);

        // Foto diganti, tanda terima dihapus: berkas lamanya ikut dibuang.
        $this->put(self::ALAMAT."/{$p->id}", $this->kiriman(['foto' => UploadedFile::fake()->image('baru.png'), 'hapus_tanda_terima' => '1']))->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertNull($p->tanda_terima);
        $disk->assertMissing([$foto, $terima])->assertExists($p->foto);

        $this->delete(self::ALAMAT."/{$p->id}")->assertRedirect(self::ALAMAT)->assertSessionHas('sukses');
        $this->assertSame(0, PengirimanPerangkat::count());
        $this->assertSame([], $disk->allFiles('pengiriman'));
        $this->get(self::ALAMAT."/{$p->id}/ubah")->assertNotFound();
    }

    public function test_asal_dan_tujuan_diketik_manual(): void
    {
        $this->admin()->get(self::ALAMAT.'/tambah')->assertOk()->assertSee('<input type="text" maxlength="50" autocomplete="off" value="" id="tujuan"', false);
        foreach (['BTS Cirebon', 'bts  cirebon', '12', 'A', 'B', 'C', 'D'] as $i => $tujuan) {
            $this->post(self::ALAMAT, $this->kiriman(['asal' => 'validation', 'tujuan' => $tujuan, 'nomor_resi' => "R{$i}"]))->assertSessionHasNoErrors();
        }
        $this->get(self::ALAMAT)->assertOk()->assertViewHas('baris', fn ($b) => $b->last()['isi'][4]['t'] === 'validation' && $b->last()['isi'][5]['t'] === 'BTS Cirebon');
        $this->assertSame(['BTS Cirebon' => 2, 12 => 1, 'A' => 1, 'B' => 1, 'C' => 1, 'Lainnya' => 1], PengirimanPerangkat::perTujuan());
        $this->get('/dashboard')->assertOk()->assertSee('["BTS Cirebon","12","A","B","C","Lainnya"]');
    }

    public function test_keterangan(): void
    {
        $teks = "Titip di satpam\n<b>Lantai 2</b>";
        $this->admin()->post(self::ALAMAT, $this->kiriman(['keterangan' => $teks]))->assertSessionHasNoErrors();
        $p = PengirimanPerangkat::sole();
        $this->assertSame($teks, $p->keterangan);
        $this->get(self::ALAMAT)->assertOk()->assertViewHas('baris', fn ($b) => $b[0]['isi'][9]['t'] === $teks)->assertDontSee('<b>Lantai 2</b>', false);
        $this->get(self::ALAMAT."/{$p->id}/ubah")->assertOk()->assertSee($teks);
        $this->put(self::ALAMAT."/{$p->id}", $this->kiriman(['keterangan' => str_repeat('a', 5001)]))->assertSessionHasErrors('keterangan');
        $this->put(self::ALAMAT."/{$p->id}", $this->kiriman(['keterangan' => '']))->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->keterangan);
    }

    public function test_aturan_isian(): void
    {
        $this->admin()->from(self::ALAMAT.'/tambah')->post(self::ALAMAT, $this->kiriman([
            'nomor_resi' => '', 'tanggal_kirim' => '31-12-2026', 'pengirim' => '', 'asal' => '', 'tujuan' => str_repeat('a', 51), 'perangkat' => 'Kulkas', 'status' => 'Hilang',
            'foto' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'), 'tanda_terima' => UploadedFile::fake()->create('b.pdf', 10241, 'application/pdf'),
        ]))->assertRedirect(self::ALAMAT.'/tambah')
            ->assertSessionHasErrors(['tanggal_kirim', 'pengirim', 'asal', 'tujuan', 'perangkat', 'status'])
            ->assertSessionHasErrors([
                'nomor_resi' => 'Nomor Resi wajib diisi, kecuali untuk Kurir Internal.',
                'foto' => 'Bukti Foto harus JPG, PNG, WEBP.', 'tanda_terima' => 'Bukti Tanda Terima maksimal 10 MB.',
            ]);
        $this->assertSame(0, PengirimanPerangkat::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post(self::ALAMAT, $this->kiriman(['nomor_resi' => '', 'ekspedisi' => 'Kurir Internal']))->assertSessionHasNoErrors()
            ->assertSessionHas('sukses', 'Pengiriman Router - Budi berhasil ditambahkan.');
        $this->assertNull(PengirimanPerangkat::sole()->nomor_resi);
    }
}
