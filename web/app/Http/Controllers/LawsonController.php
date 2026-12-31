<?php

namespace App\Http\Controllers;

use App\Models\TokoLawson;

/** Data Toko > Lawson. */
class LawsonController extends DataTokoController
{
    protected const MODEL = TokoLawson::class;

    protected const RUTE = 'lawson';

    protected const JUDUL = 'Data Toko Lawson';
}
