<?php

namespace App\Http\Controllers;

use App\Models\TokoMidi;

/** Data Toko > Alfamidi. */
class AlfamidiController extends DataTokoController
{
    protected const MODEL = TokoMidi::class;

    protected const RUTE = 'alfamidi';

    protected const JUDUL = 'Data Toko Alfamidi';
}
