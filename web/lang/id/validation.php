<?php

return [
    'required' => ':Attribute wajib diisi.',
    'string' => ':Attribute harus berupa teks.',
    'ip' => ':Attribute tidak benar.',
    'integer' => ':Attribute harus berupa angka.',
    'numeric' => ':Attribute harus berupa angka.',
    'date_format' => 'Format :attribute tidak benar.',
    'after_or_equal' => ':Attribute tidak boleh sebelum :date.',
    'lte' => ['numeric' => ':Attribute tidak boleh lebih dari :value.'],
    'file' => ':Attribute harus berupa file.',
    'in' => ':Attribute yang dipilih tidak tersedia.',
    'exists' => ':Attribute yang dipilih tidak tersedia.',
    'between' => ['numeric' => ':Attribute harus antara :min dan :max.'],
    'email' => 'Format email tidak benar, nama@domain.com.',
    'unique' => ':Attribute ini sudah terdaftar.',
    'confirmed' => 'Ulangi kata sandi dengan isian yang sama.',
    'current_password' => 'Kata sandi salah.',
    'different' => 'Kata sandi baru harus berbeda dari yang lama.',
    'enum' => 'Pilih :attribute yang tersedia.',
    'min' => ['string' => ':Attribute minimal :min karakter.'],
    'max' => ['string' => ':Attribute maksimal :max karakter.'],

    'attributes' => [
        'name' => 'nama',
        'email' => 'email',
        'role' => 'role',
        'role_id' => 'role',
        'password' => 'kata sandi',
        'current_password' => 'kata sandi',
        'token' => 'token',
    ],
];
