<?php

namespace Tests\Feature;

use App\Models\DailyReport;
use App\Models\Role;
use App\Models\User;
use App\Services\Laporan\ExcelHarian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DailyReportTest extends TestCase
{
    use RefreshDatabase;

    private const ALAMAT = '/daily-report';

    private const ISI = [
        'nama' => 'Fahri <Hermawan>', 'departemen' => 'NOC', 'jabatan' => 'Supervisor', 'manager' => 'Abdul Aziz', 'tanggal' => '2026-03-09',
        'shift_mulai' => '08:00', 'shift_selesai' => '16:00', 'lokasi' => 'Office Tebet', 'kontak' => '0800 | a@b.id', 'ringkasan' => null,
        'kegiatan' => [
            4 => ['kegiatan' => '=1+1 & "standby"', 'mulai' => '08:00', 'selesai' => '16:00', 'catatan' => 'Normal'],
            7 => ['kegiatan' => 'Jaga malam', 'mulai' => '22:30', 'selesai' => '01:00', 'catatan' => null],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-03-10 05:00:00');
        $this->actingAs(User::factory()->administrator()->create());
    }

    public function test_tambah_lihat_ubah_hapus(): void
    {
        $this->get('/menu/daily-report')->assertRedirect(self::ALAMAT);
        $this->get(self::ALAMAT)->assertOk()->assertSee('Belum ada Daily Report.')->assertDontSee('data-ekspor', false);
        $this->get(self::ALAMAT.'/tambah')->assertOk()->assertSee('value="2026-03-10"', false)->assertDontSee('pakai_tanda_tangan')
            ->assertSee('data-salin="nama"', false)->assertSee('data-salin="tanggal"', false)->assertDontSee('End-of-Day Summary');

        $this->post(self::ALAMAT, ['kegiatan' => []] + self::ISI)->assertSessionHasErrors('kegiatan');
        $this->post(self::ALAMAT, ['shift_mulai' => '25:00', 'lampiran' => [['keterangan' => 'x'], ['keterangan' => 'y', 'gambar' => UploadedFile::fake()->create('a.svg', 1)], ['keterangan' => 'z', 'lama' => '../rahasia.png']]] + self::ISI)
            ->assertSessionHasErrors(['shift_mulai', 'lampiran.0.gambar', 'lampiran.1.gambar', 'lampiran.2.lama']);
        $this->assertDatabaseCount('d_daily_report', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post(self::ALAMAT, self::ISI + ['tanda_tangan' => UploadedFile::fake()->image('ttd.png', 265, 150), 'lampiran' => [
            3 => ['keterangan' => 'DUDE', 'gambar' => UploadedFile::fake()->image('a.png', 400, 200)], 5 => ['keterangan' => 'ZABBIX', 'gambar' => UploadedFile::fake()->image('b.jpg', 400, 200)],
        ]])->assertSessionHasNoErrors()->assertRedirect(self::ALAMAT.'/1');
        $d = DailyReport::first();
        $this->assertSame(['=1+1 & "standby"', 'Jaga malam'], array_column($d->kegiatan, 'kegiatan'));
        $this->assertSame(['DUDE', 'ZABBIX'], array_column($d->lampiran, 'keterangan'));
        $this->assertCount(3, Storage::disk('local')->allFiles());

        $this->get(self::ALAMAT)->assertViewHas('baris', fn ($b) => array_column($b[0]['isi'], 't') === ['09 Maret 2026', 'Fahri <Hermawan>', 'NOC', 'Supervisor', 'Abdul Aziz', '8:00 AM', '4:00 PM', '8.00', 'Office Tebet', '2', '2'])
            ->assertSee('Maret 2026</option>', false);
        $this->get(self::ALAMAT.'/1')->assertOk()->assertSee('MONITORING 09 MARET 2026')->assertSee('2.50')->assertSee('Fahri &lt;Hermawan&gt;', false);
        $this->get(self::ALAMAT.'/1/gambar/'.basename($d->tanda_tangan))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(self::ALAMAT.'/1/gambar/lain.png')->assertNotFound();

        // Laporan berikutnya terisi dari laporan terakhir akun ini, termasuk tanda tangannya.
        $this->get(self::ALAMAT.'/tambah')->assertSee('value="Office Tebet"', false)->assertSee('pakai_tanda_tangan')->assertDontSee('Jaga malam');
        $this->post(self::ALAMAT, ['tanggal' => '2026-03-10', 'pakai_tanda_tangan' => '1'] + self::ISI)->assertSessionHasNoErrors();
        $dua = DailyReport::find(2);
        $this->assertNotNull($dua->tanda_tangan);
        $this->assertNotSame($d->tanda_tangan, $dua->tanda_tangan);

        // Lampiran pertama dibuang, yang kedua dipertahankan, dan tanda tangan dihapus.
        $this->get(self::ALAMAT.'/1/ubah')->assertOk()->assertSee(basename($d->lampiran[1]['gambar']));
        $this->put(self::ALAMAT.'/1', ['hapus_tanda_tangan' => '1', 'lampiran' => [['keterangan' => 'ZABBIX 2', 'lama' => basename($d->lampiran[1]['gambar'])]]] + self::ISI)->assertSessionHasNoErrors();
        $this->assertSame([['keterangan' => 'ZABBIX 2', 'gambar' => $d->lampiran[1]['gambar']]], $d->fresh()->lampiran);
        $this->assertNull($d->fresh()->tanda_tangan);
        $this->assertCount(2, Storage::disk('local')->allFiles());

        $this->delete(self::ALAMAT.'/1')->assertSessionHas('sukses');
        $this->assertSame([$dua->tanda_tangan], Storage::disk('local')->allFiles());
    }

    public function test_excel(): void
    {
        $this->post(self::ALAMAT, ['tanda_tangan' => UploadedFile::fake()->image('ttd.png', 265, 150), 'lampiran' => [['keterangan' => 'DUDE', 'gambar' => UploadedFile::fake()->image('a.jpg', 400, 200)]]] + self::ISI);
        $r = $this->get(self::ALAMAT.'/1/excel')->assertOk()->assertDownload('Daily Report Fahri 09 Maret 2026.xlsx');
        $isi = $this->bongkar($r->getContent());
        foreach ($isi as $nama => $xml) {
            $this->assertTrue(str_starts_with($nama, 'xl/media/') || simplexml_load_string($xml) !== false, $nama);
        }
        $this->assertStringContainsString('=1+1 &amp; &quot;standby&quot;', $isi['xl/sharedStrings.xml']);
        $s = $isi['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('<f>MOD(C6 - B6, 1) * 24</f><v>8', $s);
        $this->assertStringContainsString('<f>(D10 - C10) * 24</f><v>2.5</v>', $s); // lewat tengah malam
        $this->assertStringContainsString('<c r="D15" s="26"><v>46090</v></c>', $s); // 9 Maret 2026
        $this->assertCount(2, array_filter(array_keys($isi), fn ($n) => str_starts_with($n, 'xl/media/')));

        // Tanpa gambar sama sekali: tidak ada bagian drawing yang tercatat.
        $isi = $this->bongkar(ExcelHarian::buat(new DailyReport(['lampiran' => [], 'kegiatan' => array_values(self::ISI['kegiatan'])] + self::ISI)));
        $this->assertStringNotContainsString('drawing', implode('', array_diff_key($isi, ['xl/theme/theme1.xml' => 1, 'xl/styles.xml' => 1])));
    }

    public function test_hak_akses(): void
    {
        $akun = fn (string $h) => User::factory()->create(['role_id' => Role::create(['nama' => $h, 'halaman' => [$h]])->id]);
        $this->actingAs($akun('daily-report'))->getJson(self::ALAMAT)->assertForbidden(); // centang lama "Coming soon"
        $this->actingAs($akun('laporan-harian'))->get(self::ALAMAT)->assertOk();
    }

    /** @return array<string, string> */
    private function bongkar(string $xlsx): array
    {
        $berkas = tempnam(sys_get_temp_dir(), 'uji');
        file_put_contents($berkas, $xlsx);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($berkas, ZipArchive::CHECKCONS));
        $isi = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $isi[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($berkas);

        return $isi;
    }
}
