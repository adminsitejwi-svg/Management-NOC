<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Data IP Address: sub judul, boleh di dalam sub judul lain (parent_id). */
class IpSubJudul extends Model
{
    protected $table = 'md_ip_public_subjudul';

    protected $fillable = ['judul_id', 'parent_id', 'sub_judul'];
}
