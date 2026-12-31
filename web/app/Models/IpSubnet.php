<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Data IP Address: satu subnet, di bawah judul atau sub judul. */
class IpSubnet extends Model
{
    protected $table = 'd_ip_public_subnet';

    protected $fillable = ['judul_id', 'subjudul_id', 'subnet', 'deskripsi'];
}
