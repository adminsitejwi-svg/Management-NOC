<?php

namespace App\Http\Controllers;

use RuntimeException;

/** Aksi di wiki ditolak atau isinya tidak ditemukan; pesannya aman ditampilkan ke pengguna. */
class WikiDitolak extends RuntimeException {}
