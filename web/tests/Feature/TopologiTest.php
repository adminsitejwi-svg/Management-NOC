<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Topologi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TopologiTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->actingAs(User::factory()->administrator()->create());
    }

    public function test_hak_akses_topologi(): void
    {
        $this->get('/network-topology')->assertRedirect('/login');

        $user = User::factory()->create();
        $role = Role::create(['nama' => 'NOC', 'halaman' => []]);
        $user->forceFill(['role_id' => $role->id])->save();

        $this->actingAs($user)->get('/network-topology')->assertRedirect();

        $role->update(['halaman' => ['topologi-jaringan']]);
        $this->actingAs($user->fresh())->get('/network-topology')->assertOk()->assertSee('Data Topologi');
    }

    public function test_crud_dan_diagram_topologi(): void
    {
        Storage::fake('local');
        $this->admin();

        // Validasi nama wajib diisi
        $this->post(route('topologi.buat'), ['nama' => '   '])
            ->assertRedirect(route('topologi'))
            ->assertSessionHas('gagal');

        // Buat topologi -> langsung ke editor
        $res = $this->post(route('topologi.buat'), [
            'nama' => 'Backbone Palu',
            'keterangan' => 'Main & backup',
        ]);
        $t = Topologi::firstOrFail();
        $res->assertRedirect(route('topologi.editor', $t));

        // Daftar, halaman lihat, dan halaman editor terbuka tanpa error asset
        $this->get(route('topologi'))->assertOk()->assertSee('Backbone Palu');
        $this->get(route('topologi.lihat', $t))->assertOk()->assertSee('Backbone Palu');
        $this->get(route('topologi.editor', $t))->assertOk()->assertSee('Backbone Palu');

        // Ubah info
        $this->put(route('topologi.ubah', $t), [
            'nama' => 'Backbone Palu - BTS',
            'keterangan' => 'Jalur utama',
        ])->assertRedirect(route('topologi'))->assertSessionHas('sukses');
        $this->assertSame('Backbone Palu - BTS', $t->fresh()->nama);

        // Tolak XML tidak valid
        $png = UploadedFile::fake()->image('topologi.png', 100, 100);
        $this->postJson(route('topologi.diagram', $t), [
            'xml' => '<invalid></invalid>',
            'gambar' => $png,
        ])->assertStatus(422);

        // Simpan diagram XML + PNG
        $xml = '<mxfile host="app"><diagram id="1">abc</diagram></mxfile>';
        $this->postJson(route('topologi.diagram', $t), [
            'xml' => $xml,
            'gambar' => $png,
        ])->assertOk()->assertJsonPath('status', 'ok');

        $t->refresh();
        $this->assertSame($xml, $t->xml);
        $this->assertNotNull($t->gambar);
        Storage::disk('local')->assertExists($t->gambar);

        // Akses lihat (dengan XML + gambar), gambar, dan unduh PNG
        $this->get(route('topologi.lihat', $t))->assertOk()->assertSee('Interaktif');
        $this->get(route('topologi.gambar', $t))->assertOk();
        $this->get(route('topologi.unduh', $t))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename="Backbone Palu - BTS.png"');

        // Hapus topologi menghapus record dan file PNG
        $gambar = $t->gambar;
        $this->delete(route('topologi.hapus', $t))
            ->assertRedirect(route('topologi'))
            ->assertSessionHas('sukses');
        $this->assertDatabaseCount('d_topologi', 0);
        Storage::disk('local')->assertMissing($gambar);
    }

    public function test_import_foto_jpg_dan_png(): void
    {
        Storage::fake('local');
        $this->admin();

        // Tolak selain JPG / PNG
        $pdf = UploadedFile::fake()->create('topologi.pdf', 50, 'application/pdf');
        $this->post(route('topologi.import'), [
            'nama' => 'Topologi PDF',
            'gambar' => $pdf,
        ])->assertRedirect(route('topologi'))->assertSessionHas('gagal');
        $this->assertDatabaseCount('d_topologi', 0);

        // Import foto JPG
        $jpg = UploadedFile::fake()->image('backbone.jpg', 320, 200);
        $this->post(route('topologi.import'), [
            'nama' => 'Backbone Foto JPG',
            'keterangan' => 'Foto dokumentasi rak',
            'gambar' => $jpg,
        ])->assertRedirect(route('topologi'))->assertSessionHas('sukses');

        $tJpg = Topologi::firstOrFail();
        $this->assertNotNull($tJpg->xml);
        $this->assertStringContainsString('<mxfile', $tJpg->xml);
        $this->assertStringContainsString('<mxGraphModel', $tJpg->xml);
        $this->assertStringContainsString('image=data:image/jpeg,', $tJpg->xml);
        $this->assertStringEndsWith('.jpg', (string) $tJpg->gambar);
        Storage::disk('local')->assertExists($tJpg->gambar);

        $this->get(route('topologi'))->assertOk()->assertSee('Backbone Foto JPG')->assertSee('JPG');
        $this->get(route('topologi.lihat', $tJpg))->assertOk()->assertSee('Backbone Foto JPG')->assertSee('Interaktif');
        $this->get(route('topologi.editor', $tJpg))->assertOk()->assertSee('image=data:image\/jpeg,', false);
        $this->get(route('topologi.gambar', $tJpg))->assertOk();
        $this->get(route('topologi.unduh', $tJpg))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename="Backbone Foto JPG.jpg"');

        // Import foto PNG -> otomatis menjadi XML draw.io
        $png = UploadedFile::fake()->image('distribusi.png', 320, 200);
        $this->post(route('topologi.import'), [
            'nama' => 'Distribusi Foto PNG',
            'gambar' => $png,
        ])->assertRedirect(route('topologi'))->assertSessionHas('sukses');

        $tPng = Topologi::orderByDesc('id')->firstOrFail();
        $this->assertStringContainsString('image=data:image/png,', (string) $tPng->xml);
        $this->assertStringEndsWith('.png', (string) $tPng->gambar);
        Storage::disk('local')->assertExists($tPng->gambar);

        // Import PNG xmlpng bawaan draw.io -> mengekstrak XML diagram asli
        $xmlAsli = '<mxfile host="test"><diagram id="asli">xyz</diagram></mxfile>';
        $pngMentah = file_get_contents($png->getPathname());
        $dataChunk = "mxfile\0".rawurlencode($xmlAsli);
        $chunk = pack('N', strlen($dataChunk)).'tEXt'.$dataChunk.pack('N', crc32('tEXt'.$dataChunk));
        $xmlPngBytes = substr($pngMentah, 0, -12).$chunk.substr($pngMentah, -12);
        $xmlPngFile = UploadedFile::fake()->createWithContent('diagram-asli.png', $xmlPngBytes);

        $this->post(route('topologi.import'), [
            'nama' => 'Diagram Asli Drawio',
            'gambar' => $xmlPngFile,
        ])->assertRedirect(route('topologi'))->assertSessionHas('sukses');

        $tAsli = Topologi::orderByDesc('id')->firstOrFail();
        $this->assertSame($xmlAsli, $tAsli->xml);
    }
}
