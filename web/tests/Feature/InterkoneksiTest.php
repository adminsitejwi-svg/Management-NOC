<?php

namespace Tests\Feature;

use App\Models\Interkoneksi;
use App\Models\LokasiDc;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InterkoneksiTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/infrastructure/interkoneksi';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    private function isi(array $isi = []): array
    {
        return $isi + ['kode_interkoneksi' => 'K1', 'customer' => 'Cust', 'data_center_id' => LokasiDc::firstOrCreate(['nama_dc' => 'APJII', 'alamat_dc' => 'Cyber', 'lokasi_rak' => 'B3'])->id,
            'sumber' => 'PT. Juragan Wifi Indonesia', 'tujuan' => 'Tujuan', 'status' => 'Active'];
    }

    private function pdf(string $nama = 'Kontrak.pdf', string $isi = "%PDF-1.4\n%%EOF"): UploadedFile
    {
        // Bukan UploadedFile::fake(): yang itu menebak jenis berkas dari namanya, bukan dari isinya.
        file_put_contents($lokasi = tempnam(sys_get_temp_dir(), 'uji'), $isi);

        return new UploadedFile($lokasi, $nama, null, null, true);
    }

    private function ditolak(TestResponse $r, string $pesan): void
    {
        $r->assertRedirect(self::ALAMAT)->assertSessionHas('form_lama');
        $this->assertStringContainsString($pesan, session('form_lama')['pesan']);
    }

    public function test_hak_akses(): void
    {
        $this->get(self::ALAMAT)->assertRedirect('/login');
        $role = Role::create(['nama' => 'NOC', 'halaman' => ['dashboard']]);
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user)->get(self::ALAMAT)->assertRedirect('/dashboard');
        $this->post(self::ALAMAT.'/dc', [])->assertForbidden();

        $role->update(['halaman' => ['infrastruktur-rak-dc']]);
        $this->actingAs($user->fresh())->get(self::ALAMAT)->assertOk()->assertSee('Data Center &amp; Interkoneksi', false)->assertSee(route('kartu-infrastruktur'));
    }

    public function test_data_center(): void
    {
        $this->admin()->post(self::ALAMAT.'/dc', ['nama_dc' => 'A </script>', 'alamat_dc' => 'X', 'lokasi_rak' => 'R'])->assertSessionHas('sukses');
        $dc = LokasiDc::sole();
        $this->get(self::ALAMAT)->assertOk()->assertDontSee('A </script>', false);
        $this->put(self::ALAMAT."/dc/{$dc->id}", ['nama_dc' => 'B', 'alamat_dc' => 'X', 'lokasi_rak' => 'R'])->assertSessionHas('sukses');
        $this->assertSame('B', $dc->refresh()->nama_dc);
        $this->ditolak($this->post(self::ALAMAT.'/dc', ['nama_dc' => 'C', 'alamat_dc' => ' ']), 'wajib diisi');

        $i = Interkoneksi::create($this->isi(['data_center_id' => $dc->id]));
        $this->delete(self::ALAMAT."/dc/{$dc->id}")->assertSessionHas('gagal');
        $i->delete();
        $this->delete(self::ALAMAT."/dc/{$dc->id}")->assertSessionHas('sukses');
        $this->assertModelMissing($dc);
    }

    public function test_interkoneksi(): void
    {
        $this->admin()->post(self::ALAMAT, $this->isi())->assertSessionHas('sukses');
        $i = Interkoneksi::sole();
        $this->get(self::ALAMAT)->assertOk()->assertSee('K1');
        $this->ditolak($this->post(self::ALAMAT, $this->isi()), 'Kode Interkoneksi sudah dipakai');
        $this->ditolak($this->post(self::ALAMAT, $this->isi(['kode_interkoneksi' => 'K2', 'sumber' => 'Lain'])), 'tidak tersedia');
        $this->ditolak($this->post(self::ALAMAT, $this->isi(['kode_interkoneksi' => 'K2', 'data_center_id' => 999])), 'tidak tersedia');
        $this->put(self::ALAMAT."/{$i->id}", $this->isi(['status' => '']))->assertSessionHas('sukses');
        $this->assertNull($i->refresh()->status);
        $this->delete(self::ALAMAT."/{$i->id}")->assertSessionHas('sukses');
        $this->assertModelMissing($i);
    }

    public function test_dokumen(): void
    {
        $berkas = fn () => Storage::disk('local')->files('interkoneksi');
        $this->admin();
        $this->ditolak($this->post(self::ALAMAT, $this->isi(['file_dokumen' => $this->pdf('a.php', '<?php echo 1;')])), 'harus PDF');
        $this->ditolak($this->post(self::ALAMAT, $this->isi(['file_dokumen' => $this->pdf('a.pdf', '<script>alert(1)</script>')])), 'harus PDF');
        $this->ditolak($this->post(self::ALAMAT, $this->isi(['file_dokumen' => UploadedFile::fake()->create('a.pdf', 10241, 'application/pdf')])), 'maksimal 10 MB');
        $this->assertSame([], $berkas());

        $this->post(self::ALAMAT, $this->isi(['file_dokumen' => $this->pdf()]))->assertSessionHas('sukses');
        $i = Interkoneksi::sole();
        $r = $this->get(self::ALAMAT."/{$i->id}/dokumen")->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('inline; filename=Kontrak.pdf', $r->headers->get('Content-Disposition'));

        $lama = $berkas();
        $this->put(self::ALAMAT."/{$i->id}", $this->isi())->assertSessionHas('sukses');
        $this->assertSame($lama, $berkas());
        $this->put(self::ALAMAT."/{$i->id}", $this->isi(['file_dokumen' => $this->pdf('Baru é.pdf')]))->assertSessionHas('sukses');
        $this->assertCount(1, $berkas());
        $this->assertNotSame($lama, $berkas());
        $this->get(self::ALAMAT."/{$i->id}/dokumen")->assertOk();

        $this->put(self::ALAMAT."/{$i->id}", $this->isi(['hapus_dokumen' => '1']))->assertSessionHas('sukses');
        $this->assertSame([], $berkas());
        $this->get(self::ALAMAT."/{$i->id}/dokumen")->assertNotFound();

        $this->put(self::ALAMAT."/{$i->id}", $this->isi(['file_dokumen' => $this->pdf()]));
        $this->delete(self::ALAMAT."/{$i->id}");
        $this->assertSame([], $berkas());
    }
}
