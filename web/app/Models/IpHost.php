<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Data IP Address: satu IP di dalam subnet beserta hostname-nya. */
class IpHost extends Model
{
    protected $table = 'd_ip_public_host';

    protected $fillable = ['subnet_id', 'ip_address', 'hostname', 'deskripsi'];
}
