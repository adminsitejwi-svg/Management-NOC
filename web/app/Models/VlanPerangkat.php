<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Data VLAN: satu perangkat yang memakai VLAN itu. */
class VlanPerangkat extends Model
{
    public $timestamps = false;

    protected $table = 'md_vlan_perangkat';

    protected $fillable = ['nama_perangkat', 'vendor', 'interface_port', 'mode_port', 'keterangan', 'urutan'];
}
