<?php

namespace App\Http\Controllers;

use App\Services\MenuSamping;
use Illuminate\View\View;

class SegeraHadirController extends Controller
{
    public function __invoke(MenuSamping $menu, string $slug): View
    {
        $item = $menu->semua()->first(fn (array $m) => $m['slug'] === $slug && ! isset($m['route']));
        abort_if($item === null, 404);

        return view('segera-hadir', ['menu' => $item]);
    }
}
