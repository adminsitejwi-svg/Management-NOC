@extends('layout')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
    // Teks yang dipakai js/papan-tugas.js; terjemahannya di lang/id.json dan lang/en.json.
    $kata = [
        'New task', 'Boards', 'Add board', 'Add a task', 'Add new list', 'New list', 'Title', 'Details', 'Sort by', 'Custom order', 'Due date', 'Alphabetical',
        'Last updated', 'Priority', 'Rename list', 'Set color', 'Default', 'Duplicate list', 'Print list', 'Download CSV', 'Show deleted tasks', 'Select tasks', 'Delete all completed tasks',
        'Delete list', 'The default list cannot be deleted. To empty it, use "Select tasks" and delete them all at once.', 'Edit', 'Add a subtask', 'Duplicate task', 'History', 'Delete', 'Rename board', 'Change background', 'Open this board on start', 'Import tasks',
        'Board activity', 'Completed tasks', 'Print board', 'Delete board', 'Layout', 'List', 'Kanban', 'Calendar', 'Task count', 'Filter', 'Display', 'All',
        'Labels', 'Overdue', 'Today', 'Tomorrow', 'This weekend', 'Next week', 'In a month', 'No date', 'Set deadline', 'Deadline', 'Set time', 'Add label',
        'Label name', 'Set priority', 'High', 'Medium', 'Low', 'No priority', 'Repeat', 'Every day', 'Every week', 'Every month', 'Every year', 'Does not repeat',
        'Attach file', 'Assign to', 'Nobody', 'Remove', 'Completed', 'Mark complete', 'Mark incomplete', 'Menu', 'Save', 'Cancel', 'Close', 'Restore',
        'Add', 'Move to', 'Complete', ':n selected', 'Nothing here yet.', 'Previous', 'Next', 'Choose a due date first.', 'Delete list ":nama"?',
        'Delete board ":nama"?', 'All tasks and files in it will be deleted and cannot be restored.', 'Delete all completed tasks in ":nama"?', 'Deleted tasks can be restored from the list menu.', 'CSV file with the columns Title, Details, Due date (YYYY-MM-DD), List. Only Title is required.', 'The CSV file needs a "Title" column.', 'Row :n: the title is empty or the date is not YYYY-MM-DD.', ':n tasks imported.', 'Choose a CSV file', 'Task deleted.', 'Undo', 'Sesi login habis. Muat ulang halaman ini untuk login lagi.',
        'Permintaan ditolak.', 'Server tidak bisa dihubungi. Coba lagi.', 'Data ini sudah dihapus.', 'Created', 'View only', 'View only. Only :nama can change this task.', 'Berhasil', 'Gagal', 'Tutup pesan', 'Berkas maksimal 10 MB.',
    ];
    $ikon = [
        'tambah', 'kalender', 'kanban', 'baris', 'titik', 'urut', 'ubah', 'kuas', 'salin', 'cetak', 'unduh', 'unggah', 'riwayat', 'daftar', 'sampah',
        'rumah', 'centang', 'centang-bulat', 'bulat', 'cabang', 'label', 'bendera', 'ulangi', 'klip', 'target', 'jam', 'silang', 'kanan', 'kiri', 'orang', 'menu',
        'papan', 'segitiga',
    ];
@endphp

@section('judul', __('To-Do List'))

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/papan-tugas.css') }}">
    <script src="{{ $berkas('js/papan-tugas.js') }}" defer></script>
@endpush

@section('isi')
    <h1 class="tersembunyi">{{ __('To-Do List') }}</h1>
    <div class="tb" id="tb"></div>

    @foreach ($ikon as $i)
        <template id="ikon-{{ $i }}"><x-ikon :nama="$i" /></template>
    @endforeach
    <script type="application/json" id="data-papan">{!! json_encode([
        'alamat' => ['aksi' => route('papan-tugas.aksi'), 'data' => route('papan-tugas.data'), 'lampiran' => url('/to-do-list/lampiran')],
        'token' => csrf_token(),
        'bahasa' => app()->getLocale() === 'en' ? 'en-GB' : 'id-ID',
        'warna' => App\Models\Papan::WARNA,
        'isi' => $isi,
        'kata' => collect($kata)->mapWithKeys(fn ($k) => [$k => __($k)]),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endsection
