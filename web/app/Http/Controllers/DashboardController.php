<?php

namespace App\Http\Controllers;

use App\Services\ContohDashboard;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(ContohDashboard $contoh): View
    {
        $data = $contoh->data();
        array_walk_recursive($data, function (&$nilai) {
            // Kata huruf kecil semua adalah kode (ikon, status), bukan tulisan.
            $nilai = is_string($nilai) && ! ctype_lower(str_replace('-', '', $nilai)) ? __($nilai) : $nilai;
        });

        return view('dashboard', $data);
    }
}
