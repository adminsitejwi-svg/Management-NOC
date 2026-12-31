<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Data VLAN: satu VLAN di satu lokasi / POP. */
class Vlan extends Model
{
    protected $table = 'md_vlan';

    protected $fillable = ['vlan_id', 'nama_vlan', 'jenis_layanan', 'lokasi_pop', 'status', 'keterangan'];

    protected $casts = ['vlan_id' => 'integer'];

    public function perangkat(): HasMany
    {
        return $this->hasMany(VlanPerangkat::class, 'md_vlan_id')->orderBy('urutan')->orderBy('id');
    }
}
