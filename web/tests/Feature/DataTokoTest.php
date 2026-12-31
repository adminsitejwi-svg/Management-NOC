<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TokoLawson;
use App\Models\TokoMidi;
use App\Models\User;
use App\Services\Toko\TitikLokasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class DataTokoTest extends TestCase
{
    use RefreshDatabase;

    private const ISI = [
        'kategori' => 'fo', 'nama_pengisi' => 'Rifi', 'perusahaan' => 'PT Genezis Mitra Technology', 'tanggal' => '2026-12-30', 'toko' => 'Midi', 'branch' => 'Palu', 'kode_toko' => 'MJ03',
        'nama_toko' => 'Nambo <Bosaa>', 'titik' => '-1.0831333, 122.7291899', 'mode_foto_sn_fortigate' => 'link', 'link_foto_sn_fortigate' => 'https://drive.google.com/open?id=1', 'mode_sn_ont_fo' => 'link',
        'mode_foto_imei_modem_1' => 'link', 'mode_foto_imei_modem_2' => 'link', 'msisdn_modem_1' => '081230294976',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->administrator()->create(['name' => 'Rifi']));
    }

    public function test_tambah_ubah_hapus_dengan_dokumen(): void
    {
        $this->get('/alfamidi')->assertOk()->assertSee('Data Toko Alfamidi');
        foreach (['fo', 'modem', 'vsat'] as $k) {
            $this->get("/alfamidi/tambah/{$k}")->assertOk()->assertSee('name="titik"', false);
        }
        $this->get('/alfamidi/tambah/lain')->assertNotFound();

        $foto = UploadedFile::fake()->image('ont.jpg');
        $this->post('/alfamidi', ['mode_sn_ont_fo' => 'file', 'sn_ont_fo' => $foto, 'nama_vendor' => 'bukan isian FO'] + self::ISI)->assertRedirect('/alfamidi')->assertSessionHas('sukses');
        $t = TokoMidi::sole();
        $this->assertEquals(['fo', -1.0831333, 122.7291899, null, '', 'https://drive.google.com/open?id=1'], [$t->kategori, $t->latitude, $t->longitude, $t->nama_vendor, $t->sharelock_tikor_alamat, $t->foto_sn_fortigate]);
        Storage::disk('local')->assertExists($t->sn_ont_fo);
        $this->get('/alfamidi')->assertSee('Nambo \u003CBosaa\u003E', false)->assertDontSee($t->sn_ont_fo);
        $this->get("/alfamidi/{$t->id}/berkas/sn_ont_fo")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        foreach (['foto_sn_fortigate', 'nama_toko'] as $k) {
            $this->get("/alfamidi/{$t->id}/berkas/{$k}")->assertNotFound();
        }

        // Tanpa memilih file baru, file lama tetap; diganti link, file lamanya ikut terhapus.
        $lama = $t->sn_ont_fo;
        $this->get("/alfamidi/{$t->id}/ubah")->assertOk()->assertSee('Nambo &lt;Bosaa&gt;', false);
        $this->put("/alfamidi/{$t->id}", ['mode_sn_ont_fo' => 'file', 'kategori' => 'vsat', 'kode_toko' => 'MJ04'] + self::ISI)->assertRedirect('/alfamidi');
        $this->assertSame([$lama, 'fo', 'MJ04'], array_values($t->refresh()->only('sn_ont_fo', 'kategori', 'kode_toko')));
        $this->put("/alfamidi/{$t->id}", ['link_sn_ont_fo' => 'ZTE123'] + self::ISI)->assertRedirect('/alfamidi');
        $this->assertSame('ZTE123', $t->refresh()->sn_ont_fo);
        Storage::disk('local')->assertMissing($lama);

        $this->put("/alfamidi/{$t->id}", ['mode_sn_ont_fo' => 'file', 'sn_ont_fo' => $foto] + self::ISI)->assertRedirect('/alfamidi');
        $berkas = $t->refresh()->sn_ont_fo;
        $this->delete("/alfamidi/{$t->id}")->assertRedirect('/alfamidi');
        $this->assertSame(0, TokoMidi::count());
        Storage::disk('local')->assertMissing($berkas);
    }

    public function test_isian_salah_ditolak(): void
    {
        foreach ([
            'titik' => ['https://maps.app.goo.gl/abc', '106.79, -6.28', '51.5000, 100.1000', ''], 'perusahaan' => ['PT Lain'], 'toko' => ['Lawson'], 'tanggal' => ['30/12/2026'], 'branch' => [''], 'kategori' => ['lain'],
            'link_sn_ont_fo' => ['uploads/toko_midi/milik-lain.jpg'], 'nama_toko' => [['a']],
        ] as $k => $semua) {
            foreach ($semua as $v) {
                $this->post('/alfamidi', [$k => $v] + self::ISI)->assertSessionHasErrors($k);
            }
        }
        $this->post('/alfamidi', ['kategori' => 'modem'] + self::ISI)->assertSessionHasErrors('tipe_modem_gsm_1');
        $this->post('/alfamidi', ['mode_sn_ont_fo' => 'file', 'sn_ont_fo' => new UploadedFile(__FILE__, 'a.jpg', null, null, true)] + self::ISI)->assertSessionHasErrors('sn_ont_fo');
        $this->post('/alfamidi', ['mode_sn_ont_fo' => 'file', 'sn_ont_fo' => UploadedFile::fake()->create('a.pdf', 5200, 'application/pdf')] + self::ISI)->assertSessionHasErrors('sn_ont_fo');
        $this->followingRedirects()->from('/alfamidi/tambah/fo')->post('/alfamidi', ['titik' => 'x', 'branch' => 'Jayapura'] + self::ISI)->assertSee('data-nilai="Jayapura"', false)->assertSee('Titik Koordinat harus berupa angka');
        $this->assertSame(0, TokoMidi::count());
    }

    public function test_impor_dan_ekspor(): void
    {
        $kepala = ['Timestamp', 'NAMA PENGISI', 'TANGGAL', 'TOKO', 'BRANCH', 'KODE TOKO', 'NAMA TOKO', 'FOTO SN FORTIGATE', 'NOMOR TELEPON/ NOMOR MSISDN (MODEM 1)', 'NOMOR ICCID (MODEM 1)', 'SHARELOCK/TIKOR/ALAMAT'];
        $isi = [
            [46000.5, 'Budi', 46001, 'Alfamidi', 'PALU', 'MJ03', 'NAMBO', 'uploads/toko_midi/milik-lain.jpg', 81230294976, 621008141549625600, '-1.0831333, 122.7291899'],
            [46000.5, 'Budi', '', 'MIDI', 'PALU', 'SJ41', 'ANOA', '=1+1', '', '', 'Jl. Anoa'],
            [46000.5, 'Budi', 46001, 'Lawson', 'PALU', 'L001', 'LAWSON', '', '', '', ''],
            ['', 'Budi', 'kapan-kapan', 'Midi', 'PALU', 'SJ55', 'X', '', '', '', ''],
        ];
        $kirim = fn (array $lain = [], ?array $data = null) => $this->postJson('/alfamidi/impor', $lain + ['file' => $this->excel($data ?? [['Rekap'], $kepala, ...$isi]), 'kategori' => 'modem', 'perusahaan' => 'PT Genezis Mitra Technology', 'mode' => 'ganti']);

        $r = $kirim()->assertOk()->assertJson(['masuk' => 2]);
        $this->assertCount(2, $r->json('dilewati'));
        [$a, $b] = TokoMidi::orderBy('id')->get()->all();
        $this->assertSame(['modem', 'Midi', '081230294976', '621008141549625600', null, '2025-12-10'], [$a->kategori, $a->toko, $a->msisdn_modem_1, $a->iccid_modem_1, $a->foto_sn_fortigate, substr($a->tanggal, 0, 10)]);
        $this->assertEquals([-1.0831333, null, '2025-12-09'], [$a->latitude, $b->latitude, substr($b->tanggal, 0, 10)]);

        $kirim(['mode' => 'tambah'])->assertJson(['masuk' => 0]); // file yang sama tidak masuk dua kali
        $kirim(['kategori' => 'fo'])->assertJson(['masuk' => 2]); // koneksi lain tidak tersentuh
        $kirim()->assertJson(['masuk' => 2]);
        $this->assertSame(4, TokoMidi::count());

        // Hasil export bisa diimport lagi, termasuk titik koordinatnya; rumus tetap sebagai teks.
        $ids = TokoMidi::where('kategori', 'modem')->orderByDesc('id')->pluck('id');
        $x = $this->post('/alfamidi/ekspor', ['ids' => $ids->join(',')])->assertOk()->assertDownload('Data Toko Alfamidi.xlsx');
        file_put_contents($f = tempnam(sys_get_temp_dir(), 'uji'), $x->streamedContent());
        $lembar = IOFactory::load($f)->getActiveSheet();
        $this->assertSame(['SJ41', 'MJ03', '=1+1', 's'], [$lembar->getCell('G3')->getValue(), $lembar->getCell('G4')->getValue(), $lembar->getCell('J3')->getValue(), $lembar->getCell('J3')->getDataType()]);
        $this->postJson('/alfamidi/impor', ['file' => new UploadedFile($f, 'x.xlsx', null, null, true), 'kategori' => 'vsat', 'perusahaan' => 'PT Juragan Wifi Indonesia', 'mode' => 'tambah'])->assertJson(['masuk' => 2, 'dilewati' => []]);
        $this->assertEquals(122.7291899, TokoMidi::where(['kategori' => 'vsat', 'kode_toko' => 'MJ03'])->sole()->longitude);
        unlink($f);

        $kirim([], [['NAMA', 'X'], ['a', 'b']])->assertStatus(422)->assertJson(['message' => 'Kolom "KODE TOKO" tidak ditemukan di file. Pastikan baris judul kolom ikut di file.']);
        $kirim(['file' => UploadedFile::fake()->createWithContent('a.xlsx', 'bukan excel')])->assertStatus(422);
        $kirim(['perusahaan' => ''])->assertJsonValidationErrors('perusahaan');
        $this->post('/alfamidi/ekspor', ['ids' => '1;drop'])->assertSessionHasErrors('ids');
        $this->assertSame(6, TokoMidi::count()); // yang gagal tidak menghapus apa pun
    }

    public function test_lawson_terpisah_dari_alfamidi(): void
    {
        $this->get('/lawson')->assertOk()->assertSee('Data Toko Lawson');
        $this->get('/lawson/tambah/fo')->assertOk()->assertSee('<option>Lawson</option>', false)->assertSee('action="'.route('lawson.simpan').'"', false);
        $this->post('/lawson', self::ISI)->assertSessionHasErrors('toko');
        $this->post('/lawson', ['toko' => 'Lawson', 'mode_sn_ont_fo' => 'file', 'sn_ont_fo' => UploadedFile::fake()->image('a.png')] + self::ISI)->assertRedirect('/lawson');
        $t = TokoLawson::sole();
        $this->assertStringStartsWith('uploads/toko_lawson/', $t->sn_ont_fo);
        $this->assertSame(0, TokoMidi::count());
        $this->get("/lawson/{$t->id}/berkas/sn_ont_fo")->assertOk();
        $this->get("/alfamidi/{$t->id}/berkas/sn_ont_fo")->assertNotFound();

        $file = $this->excel([['TOKO', 'KODE TOKO', 'NAMA TOKO', 'TANGGAL'], ['Lawson', 'L001', 'A', '2026-12-01'], ['Midi', 'M001', 'B', '2026-12-01']]);
        $r = $this->postJson('/lawson/impor', ['file' => $file, 'kategori' => 'modem', 'perusahaan' => 'PT Genezis Mitra Technology', 'mode' => 'ganti'])->assertJson(['masuk' => 1]);
        $this->assertStringContainsString('bukan Lawson', $r->json('dilewati.0'));
        $this->post('/lawson/ekspor', ['ids' => (string) $t->id])->assertDownload('Data Toko Lawson.xlsx');
        $this->delete("/lawson/{$t->id}")->assertRedirect('/lawson');
        $this->assertSame('L001', TokoLawson::sole()->kode_toko);
    }

    public function test_titik_dari_teks_dan_link(): void
    {
        $this->assertSame([-1.3842575, 120.7567309], TitikLokasi::dariTeks('-1.3842575,120.7567309'));
        $this->assertSame([-1.0848333, 119.5], TitikLokasi::dariTeks("https://www.google.com/maps/place/1%C2%B005'05.4%22S/@-1.09,119.4,17z/data=!3m1!4b1!4m4!3d-1.0848333!4d119.5000000"));
        $this->assertNull(TitikLokasi::dariTeks('https://www.google.com/maps/@-1.0912345,119.4123456,17z'));
        $this->assertSame([-7.8801667, 111.4616111], TitikLokasi::dariTeks('7°52\'48.6"S 111°27\'41.8"E'));
        $this->assertSame([1.0802222, 120.5], TitikLokasi::dariTeks("https://www.google.com/maps/place/1%C2%B004'48.8%22N+120%C2%B030'00.0%22E"));
        $this->assertNull(TitikLokasi::dariTeks('51°30\'00.0"N 100°00\'00.0"E'));
        $this->assertNull(TitikLokasi::dariTeks('Jl. Anoa No. 12'));
    }

    public function test_hak_akses(): void
    {
        $akun = fn (array $h) => User::factory()->create(['role_id' => Role::create(['nama' => implode($h), 'halaman' => $h])->id]);
        $this->actingAs($akun(['lawson']))->getJson('/alfamidi')->assertForbidden();
        $this->post('/alfamidi', self::ISI)->assertForbidden();
        $this->getJson('/alfamidi/1/berkas/sn_ont_fo')->assertForbidden();
        $this->actingAs($akun(['alfamidi']))->get('/alfamidi')->assertOk();
        $this->get('/store-data')->assertOk()->assertSee('href="'.route('alfamidi').'"', false);
    }

    private function excel(array $isi): UploadedFile
    {
        $buku = new Spreadsheet;
        foreach ($isi as $r => $baris) {
            foreach ($baris as $c => $v) {
                is_string($v) ? $buku->getActiveSheet()->setCellValueExplicit([$c + 1, $r + 1], $v, 's') : $buku->getActiveSheet()->setCellValue([$c + 1, $r + 1], $v);
            }
        }
        (new Xlsx($buku))->save($f = tempnam(sys_get_temp_dir(), 'uji'));

        return new UploadedFile($f, 'rekap.xlsx', null, null, true);
    }
}
