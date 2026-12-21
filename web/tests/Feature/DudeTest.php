<?php

namespace Tests\Feature;

use App\Services\Dude\Server;
use PDO;
use Tests\TestCase;

class DudeTest extends TestCase
{
    public function test_hasil_dude_print_diuraikan(): void
    {
        $this->assertSame(['enabled' => 'yes', 'data-directory' => 'disk1/dude', 'status' => 'running'],
            Server::uraikan("         enabled: yes\r\n  data-directory: disk1/dude\r\n          status: running\r\n\r\n"));
    }

    public function test_susunan_database_terbaca(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'dude');
        $db = new PDO('sqlite:'.$file);
        $db->exec('CREATE TABLE contoh (id INTEGER, isi BLOB)');
        $db->exec('INSERT INTO contoh VALUES (1, x\'00\'), (2, x\'01\')');
        $db = null;
        $this->assertSame(['contoh' => ['kolom' => ['id', 'isi'], 'baris' => 2]], Server::tabel($file));
        unlink($file);
    }

    public function test_tanpa_sidik_password_tidak_dikirim(): void
    {
        $this->expectExceptionMessage('password tidak dikirim');
        (new Server(['host' => '127.0.0.1', 'port' => 1, 'user' => 'x', 'sandi' => 'y', 'sidik' => '']))->login();
    }

    public function test_perintah_menolak_kalau_belum_diatur(): void
    {
        config(['dude.host' => '']);
        $this->artisan('dude:uji')->expectsOutputToContain('DUDE_HOST')->assertFailed();
    }
}
