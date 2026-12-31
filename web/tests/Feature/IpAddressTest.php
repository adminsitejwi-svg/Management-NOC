<?php

namespace Tests\Feature;

use App\Models\IpHost;
use App\Models\IpJudul;
use App\Models\IpSubJudul;
use App\Models\IpSubnet;
use App\Models\Role;
use App\Models\User;
use App\Services\IpAddress\Subnet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class IpAddressTest extends TestCase
{
    use RefreshDatabase;

    private const PT = 'PT JURAGAN WIFI INDONESIA';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->administrator()->create());
    }

    private function judul(string $nama = 'Jakarta'): IpJudul
    {
        return IpJudul::create(['perusahaan' => self::PT, 'judul' => $nama]);
    }

    private function subnet(string $subnet = '103.10.20.0/29', array $lain = []): IpSubnet
    {
        return IpSubnet::create($lain + ['subnet' => $subnet, 'judul_id' => IpJudul::first()?->id ?? $this->judul()->id]);
    }

    /** Data JSON yang dibaca js/ip-address.js */
    private function data(TestResponse $r): array
    {
        $this->assertSame(1, preg_match('~id="data-ip">(.*?)</script>~s', $r->assertOk()->getContent(), $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_hitungan_subnet(): void
    {
        $this->assertSame('103.10.20.0/29', Subnet::rapikan(' 103.10.20.0 /29'));
        $this->assertSame('2001:db8::/48', Subnet::rapikan('2001:DB8::/48'));
        foreach (['103.10.20.0', '103.10.20.0/33', '2001:db8::/129', '300.1.1.1/24', 'x/24', ''] as $salah) {
            $this->assertNull(Subnet::rapikan($salah), $salah);
        }
        $this->assertSame(['jumlah' => 8, 'awal' => '103.10.20.0', 'akhir' => '103.10.20.7'], Subnet::info('103.10.20.5/29'));
        $this->assertSame(['jumlah' => 2 ** 32, 'awal' => '0.0.0.0', 'akhir' => '255.255.255.255'], Subnet::info('10.0.0.0/0'));
        $this->assertSame('2^80', Subnet::info('2001:db8::/48')['jumlah']);
        $this->assertTrue(Subnet::memuat('103.10.20.0/29', '103.10.20.7'));
        $this->assertFalse(Subnet::memuat('103.10.20.0/29', '103.10.20.8'));
        $this->assertFalse(Subnet::memuat('103.10.20.0/29', '::1'));
        $this->assertTrue(Subnet::memuat('2001:db8::/47', '2001:db8:1::5'));
        $this->assertSame(['network', 'broadcast', null, null], [Subnet::khusus('10.0.0.0/30', '10.0.0.0'), Subnet::khusus('10.0.0.0/30', '10.0.0.3'), Subnet::khusus('10.0.0.0/30', '10.0.0.1'), Subnet::khusus('10.0.0.0/31', '10.0.0.0')]);
        $this->assertTrue(Subnet::sama('10.61.0.5/16', '10.61.0.0/16'));
        $this->assertFalse(Subnet::sama('10.61.0.0/16', '10.61.0.0/24'));
    }

    public function test_dari_judul_sampai_hostname(): void
    {
        $this->get('/technical-data')->assertSee('href="'.route('ip-address').'"', false);
        $this->get('/ip-address')->assertSee('<title>Data IP Address</title>', false);

        $this->post('/ip-address/judul', ['perusahaan' => self::PT, 'judul' => ' IP  </script>Jakarta '])->assertRedirect('/ip-address?judul=1')->assertSessionHas('sukses');
        $this->post('/ip-address/sub', ['judul_id' => 1, 'sub_judul' => 'POP'])->assertRedirect('/ip-address?sub=1');
        $this->post('/ip-address/sub', ['judul_id' => 1, 'parent_id' => 1, 'sub_judul' => 'POP'])->assertRedirect('/ip-address?sub=2');
        $this->post('/ip-address/subnet', ['judul_id' => 1, 'subjudul_id' => 2, 'subnet' => '103.10.20.0 / 24', 'deskripsi' => 'Backbone'])->assertRedirect('/ip-address?subnet=1');
        foreach (['103.10.20.10', '103.10.20.2'] as $i => $ip) {
            $this->post('/ip-address/host', ['subnet_id' => 1, 'ip_address' => $ip, 'hostname' => "rtr-{$i}"])->assertRedirect('/ip-address?subnet=1');
        }

        $data = $this->data($this->get('/ip-address?subnet=1'));
        $this->assertSame('IP </script>Jakarta', $data['judul'][0]['judul']);
        $this->assertSame(['id' => 1, 'judul_id' => 1, 'subjudul_id' => 2, 'subnet' => '103.10.20.0/24', 'deskripsi' => 'Backbone', 'jumlah' => 256, 'awal' => '103.10.20.0', 'akhir' => '103.10.20.255'], $data['subnet'][0]);
        $this->assertSame(['103.10.20.2', '103.10.20.10'], array_column($data['host'], 'ip_address')); // urut alamat, bukan urut huruf
        $this->assertNull($data['lama']);

        // Yang masih berisi tidak bisa dihapus.
        foreach (['judul/1', 'sub/1', 'sub/2', 'subnet/1'] as $x) {
            $this->delete("/ip-address/{$x}")->assertRedirect()->assertSessionHas('gagal');
        }
        foreach (['host/1', 'host/2', 'subnet/1', 'sub/2', 'sub/1', 'judul/1'] as $x) {
            $this->delete("/ip-address/{$x}")->assertRedirect()->assertSessionHas('sukses');
        }
        $this->assertSame(0, IpJudul::count() + IpSubJudul::count() + IpSubnet::count() + IpHost::count());
        $this->delete('/ip-address/judul/1')->assertNotFound();
    }

    public function test_judul_dan_sub_judul(): void
    {
        $a = $this->judul('A');
        $b = $this->judul('B');
        $this->post('/ip-address/judul', ['perusahaan' => self::PT, 'judul' => 'A'])->assertSessionHasErrors('judul');
        $this->post('/ip-address/judul', ['perusahaan' => 'PT LAIN', 'judul' => 'C'])->assertSessionHasErrors('perusahaan');
        $this->post('/ip-address/judul', ['perusahaan' => 'PT ANAGRAM DATA TEKNOLOGI', 'judul' => 'A'])->assertSessionHasNoErrors();
        $this->put("/ip-address/judul/{$a->id}", ['perusahaan' => self::PT, 'judul' => 'A'])->assertSessionHasNoErrors();

        $sub = fn (IpJudul $j, string $n, ?IpSubJudul $p = null) => IpSubJudul::create(['judul_id' => $j->id, 'parent_id' => $p?->id, 'sub_judul' => $n]);
        $satu = $sub($a, 'Satu');
        $dua = $sub($a, 'Dua', $satu);
        $lain = $sub($b, 'Lain');
        $this->subnet(lain: ['subjudul_id' => $dua->id]);

        $this->post('/ip-address/sub', ['judul_id' => $a->id, 'sub_judul' => 'Satu'])->assertSessionHasErrors('sub_judul');
        $this->post('/ip-address/sub', ['judul_id' => $a->id, 'parent_id' => $satu->id, 'sub_judul' => 'Satu'])->assertSessionHasNoErrors();
        $this->put("/ip-address/sub/{$satu->id}", ['judul_id' => $a->id, 'parent_id' => $dua->id, 'sub_judul' => 'Satu'])->assertSessionHasErrors('parent_id');
        $this->put("/ip-address/sub/{$satu->id}", ['judul_id' => $a->id, 'parent_id' => $lain->id, 'sub_judul' => 'Satu'])->assertSessionHasErrors('parent_id');

        // Pindah judul: sub judul di dalamnya dan subnetnya ikut.
        $this->put("/ip-address/sub/{$satu->id}", ['judul_id' => $b->id, 'parent_id' => $lain->id, 'sub_judul' => 'Satu'])->assertSessionHasNoErrors();
        $this->assertSame([$b->id, $b->id, $b->id], [$satu->refresh()->judul_id, $dua->refresh()->judul_id, IpSubnet::first()->judul_id]);
        $this->assertSame($lain->id, $satu->parent_id);
        $this->assertSame($satu->id, $dua->parent_id);
    }

    public function test_subnet_dan_hostname_ditolak(): void
    {
        $n = $this->subnet();
        foreach (['103.10.20.0/29', '103.10.20.0', '1.2.3.4/40', '', ['x']] as $salah) {
            $this->post('/ip-address/subnet', ['judul_id' => $n->judul_id, 'subnet' => $salah])->assertSessionHasErrors('subnet');
        }
        $this->post('/ip-address/subnet', ['judul_id' => 99, 'subnet' => '10.0.0.0/8'])->assertSessionHasErrors('judul_id');

        // Judul mengikuti sub judulnya.
        $lain = $this->judul('Lain');
        $sub = IpSubJudul::create(['judul_id' => $lain->id, 'sub_judul' => 'S']);
        $this->post('/ip-address/subnet', ['judul_id' => $n->judul_id, 'subjudul_id' => $sub->id, 'subnet' => '10.0.0.0/8'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('d_ip_public_subnet', ['subnet' => '10.0.0.0/8', 'judul_id' => $lain->id]);

        $host = fn (array $x) => $this->from('/ip-address?subnet='.$n->id)->post('/ip-address/host', $x + ['subnet_id' => $n->id, 'ip_address' => '103.10.20.5', 'hostname' => 'a']);
        $host([])->assertSessionHasNoErrors();
        foreach (['103.10.20.5', '103.10.20.0', '103.10.20.7', '103.10.20.8', '::1', 'x', '', ['x']] as $ip) {
            $host(['ip_address' => $ip])->assertSessionHasErrors('ip_address');
        }
        $host(['ip_address' => '103.10.20.6', 'hostname' => ' '])->assertSessionHasErrors('hostname');
        $host(['subnet_id' => 'x', 'ip_address' => '103.10.20.6'])->assertSessionHasErrors('subnet_id');
        $this->assertSame(1, IpHost::count());

        // Subnet tidak bisa dipersempit sampai hostname-nya di luar.
        $this->put("/ip-address/subnet/{$n->id}", ['judul_id' => $n->judul_id, 'subnet' => '103.10.20.0/30'])->assertSessionHasErrors('subnet');
        $this->put("/ip-address/subnet/{$n->id}", ['judul_id' => $n->judul_id, 'subnet' => '103.10.20.0/28'])->assertSessionHasNoErrors();

        // Isian yang ditolak kembali ke pop up-nya.
        $data = $this->data($this->followingRedirects()->from('/ip-address?subnet='.$n->id)->put('/ip-address/host/1', ['jenis' => 'host', 'id' => '1', 'subnet_id' => $n->id, 'ip_address' => '9.9.9.9', 'hostname' => 'diketik']));
        $this->assertSame(['jenis' => 'host', 'id' => '1', 'ip_address' => '9.9.9.9', 'hostname' => 'diketik'], array_diff_key($data['lama'], ['subnet_id' => 0]));
        $this->assertSame('IP 9.9.9.9 tidak berada di dalam subnet 103.10.20.0/28.', $data['pesan']);
    }

    public function test_impor_hostname(): void
    {
        $n = $this->subnet('10.61.0.0/16');
        IpHost::create(['subnet_id' => $n->id, 'ip_address' => '10.61.0.2', 'hostname' => 'lama', 'deskripsi' => 'tetap']);
        $kirim = fn (UploadedFile $f, array $x = []) => $this->post('/ip-address/impor', $x + ['subnet_id' => $n->id, 'berkas' => $f], ['Accept' => 'application/json']);
        $baris = [
            ['10.61.0.0/16 - POP'], [],
            ['ip address', 'ip state', 'Description', 'hostname', 'mac'],
            ['10.61.0.1', 'Active', 'Gateway', 'gw', ''],
            ['10.61.0.2', 'Active', '', 'baru', ''],
            ['10.61.0.3', 'Active', 2130000000000001, '', ''],
            ['10.61.0.4', 'Active', '', '', ''],
            ['10.62.0.1', '', 'x', 'x', ''],
            ['10.61.0.0', '', 'x', 'x', ''],
            ['10.61.0.1', '', 'x', 'x', ''],
            ['bukan ip', '', 'x', 'x', ''],
        ];
        $buku = new Spreadsheet;
        $buku->getActiveSheet()->fromArray($baris);
        foreach (['xlsx' => Xlsx::class, 'xls' => Xls::class] as $jenis => $penulis) {
            $berkas = tempnam(sys_get_temp_dir(), 'ip');
            (new $penulis($buku))->save($berkas);
            $f = fn () => new UploadedFile($berkas, "phpipam.{$jenis}", null, null, true);
            $cek = $kirim($f())->assertOk()->assertJson(['jumlah' => ['baru' => 2, 'ubah' => 0, 'lewati' => 1, 'tolak' => 5], 'total' => 8, 'subnet_file' => null]);
            $this->assertSame(['tolak', 'tolak', 'tolak', 'tolak', 'tolak', 'lewati', 'baru', 'baru'], array_column($cek->json('baris'), 'status'));
            $this->assertSame(['Hostname & description kosong', 'Di luar subnet 10.61.0.0/16', 'Alamat network', 'IP dobel di file (baris 4)', 'IP address tidak valid', 'Sudah ada: lama / tetap', '', ''], array_column($cek->json('baris'), 'alasan'));
            $this->assertSame('2130000000000001', $cek->json('baris.7.deskripsi'));
        }
        $this->assertSame(1, IpHost::count()); // baru dicek, belum disimpan

        $kirim($f(), ['aksi' => 'simpan', 'mode' => 'perbarui'])->assertOk()->assertJson(['alamat' => route('ip-address', ['subnet' => $n->id])])->assertSessionHas('sukses', 'Import hostname ke 10.61.0.0/16: 2 ditambahkan, 1 diperbarui, 0 dilewati, 5 ditolak.');
        $this->assertSame([['10.61.0.1', 'gw', 'Gateway'], ['10.61.0.2', 'baru', 'tetap'], ['10.61.0.3', '', '2130000000000001']], IpHost::orderBy('ip_address')->get()->map(fn ($h) => [$h->ip_address, $h->hostname, $h->deskripsi])->all());
        unlink($berkas);

        // Hasil impor tanpa hostname boleh tetap kosong sewaktu diubah.
        $id = IpHost::firstWhere('hostname', '')->id;
        $this->put("/ip-address/host/{$id}", ['subnet_id' => $n->id, 'ip_address' => '10.61.0.3', 'hostname' => '', 'deskripsi' => 'x'])->assertSessionHasNoErrors();
        $this->put("/ip-address/host/{$id}", ['subnet_id' => $n->id, 'ip_address' => '10.61.0.3', 'hostname' => '', 'deskripsi' => ''])->assertSessionHasErrors('hostname');

        $csv = fn (string $isi, string $nama = 'a.csv') => UploadedFile::fake()->createWithContent($nama, $isi);
        $kirim($csv("10.99.0.0/16;;\nip address;hostname;description\n10.61.0.9;sw;\n"))->assertOk()->assertJson(['jumlah' => ['baru' => 1], 'subnet_file' => '10.99.0.0/16']);
        $kirim($csv("ip address,hostname\n10.61.0.1,gw\n"), ['aksi' => 'simpan'])->assertUnprocessable()->assertJsonValidationErrors(['berkas' => 'Tidak ada hostname yang bisa disimpan']);
        $kirim($csv("a,b\n1,2\n"))->assertJsonValidationErrors(['berkas' => 'tidak ditemukan']);
        $kirim($csv("ip address,hostname\n"))->assertJsonValidationErrors(['berkas' => 'hanya judul kolom']);
        $kirim($csv('bukan excel', 'a.xlsx'))->assertJsonValidationErrors(['berkas' => 'tidak bisa dibaca']);
        $kirim($csv('x', 'a.txt'))->assertJsonValidationErrors(['berkas' => 'berformat Excel']);
        $kirim($csv("ip address,hostname\n"), ['subnet_id' => 99])->assertJsonValidationErrors('subnet_id');
    }

    public function test_hak_akses(): void
    {
        $akun = fn (array $h) => User::factory()->create(['role_id' => Role::create(['nama' => implode($h), 'halaman' => $h])->id]);
        $this->actingAs($akun(['data-teknis']))->getJson('/ip-address')->assertForbidden();
        $this->postJson('/ip-address/judul', ['perusahaan' => self::PT, 'judul' => 'A'])->assertForbidden();
        $this->postJson('/ip-address/impor')->assertForbidden();
        $this->actingAs($akun(['data-ip-address']))->get('/ip-address')->assertOk()->assertDontSee('href="'.route('data-teknis').'"', false);
    }
}
