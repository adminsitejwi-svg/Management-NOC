<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu link website monitoring di Data Teknis > NetMon. */
class NetMon extends Model
{
    protected $table = 'md_netmon';

    protected $fillable = ['judul', 'link', 'keterangan'];

    public function host(): string
    {
        return parse_url($this->link, PHP_URL_HOST) ?: $this->link;
    }
}
