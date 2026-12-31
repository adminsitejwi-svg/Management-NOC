<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Data IP Address: judul di bawah satu perusahaan. */
class IpJudul extends Model
{
    protected $table = 'md_ip_public_judul';

    protected $fillable = ['perusahaan', 'judul'];
}
