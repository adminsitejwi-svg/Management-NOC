<?php

namespace Tests\Feature;

use App\Models\NetMon;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NetMonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->administrator()->create());
    }

    public function test_tambah_ubah_dan_hapus(): void
    {
        $this->get('/technical-data')->assertSee('href="'.route('netmon').'"', false);
        $this->get('/netmon')->assertOk()->assertSee('<title>NetMon</title>', false)->assertSee('Belum ada NetMon')->assertSee('0 link');
        $this->post('/netmon', ['judul' => ' Z <b>Backbone</b> ', 'link' => 'monitor.jwi.id/a?b=1', 'keterangan' => "Baris 1\nBaris 2"])->assertRedirect('/netmon')->assertSessionHas('sukses');
        $this->post('/netmon', ['judul' => 'Alpha', 'link' => 'http://10.10.2.14:8080', 'keterangan' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['https://monitor.jwi.id/a?b=1', 'http://10.10.2.14:8080'], NetMon::pluck('link')->all());
        $this->assertNull(NetMon::find(2)->keterangan);

        // Urut judul; tautannya dibuka di tab baru dan isinya tidak menjadi HTML.
        $this->get('/netmon')->assertSeeInOrder(['Alpha', '10.10.2.14', 'Tidak ada keterangan.', 'Z &lt;b&gt;Backbone&lt;/b&gt;', 'monitor.jwi.id'], false)->assertSee('2 link')
            ->assertSee('href="https://monitor.jwi.id/a?b=1" target="_blank" rel="noopener noreferrer"', false)->assertDontSee('<b>Backbone</b>', false);

        $this->put('/netmon/2', ['judul' => 'Alpha 2', 'link' => 'https://a.id'])->assertRedirect('/netmon')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('md_netmon', ['id' => 2, 'judul' => 'Alpha 2', 'link' => 'https://a.id']);
        $this->delete('/netmon/2')->assertRedirect('/netmon')->assertSessionHas('sukses');
        $this->assertSame(1, NetMon::count());
        $this->put('/netmon/2', ['judul' => 'x', 'link' => 'https://a.id'])->assertNotFound();
    }

    public function test_link_salah_ditolak_dan_isiannya_kembali(): void
    {
        foreach (['javascript:alert(1)', 'javascript://a.id/%0aalert(1)', 'ftp://a.id', 'data:text/html,x', 'bukan link', '', ['x'], 'https://'.str_repeat('a', 500).'.id'] as $link) {
            $this->from('/netmon')->post('/netmon', ['judul' => 'A', 'link' => $link])->assertRedirect('/netmon')->assertSessionHasErrors('link');
        }
        $this->post('/netmon', ['judul' => str_repeat('a', 151), 'link' => 'a.id'])->assertSessionHasErrors('judul');
        $this->assertSame(0, NetMon::count());

        $n = NetMon::create(['judul' => 'Lama', 'link' => 'https://a.id']);
        $lama = $this->from('/netmon')->followingRedirects()->put("/netmon/{$n->id}", ['id' => $n->id, 'judul' => 'Diketik', 'link' => 'ftp://a.id'])->assertOk()->assertSee('Link website tidak valid.')->getContent();
        $this->assertSame(1, preg_match('/data-lama="([^"]*)"/', $lama, $m));
        $this->assertSame(['alamat' => route('netmon.ubah', $n), 'edit' => true, 'judul' => 'Diketik', 'link' => 'ftp://a.id', 'keterangan' => ''], json_decode(html_entity_decode($m[1]), true));
    }

    public function test_hak_akses(): void
    {
        $akun = fn (array $h) => User::factory()->create(['role_id' => Role::create(['nama' => implode($h), 'halaman' => $h])->id]);
        $this->actingAs($akun(['data-teknis']))->getJson('/netmon')->assertForbidden();
        $this->postJson('/netmon', ['judul' => 'A', 'link' => 'a.id'])->assertForbidden();
        $this->actingAs($akun(['netmon']))->get('/netmon')->assertOk()->assertDontSee('href="'.route('data-teknis').'"', false);
        $this->withCookie('bahasa', 'en')->get('/netmon')->assertSee('Add NetMon')->assertSee('0 links');
    }
}
