<?php

/*
|--------------------------------------------------------------------------
| Pesan Validasi Bahasa Indonesia
|--------------------------------------------------------------------------
|
| Pesan kesalahan validasi yang ditampilkan ke pengguna. Hanya aturan yang
| dipakai aplikasi yang diterjemahkan; sisanya mengikuti format yang sama.
|
*/

return [

    'accepted' => ':attribute harus diterima.',
    'array' => ':attribute harus berupa daftar.',
    'between' => [
        'array' => ':attribute harus berisi antara :min dan :max item.',
        'file' => ':attribute harus berukuran antara :min dan :max kilobyte.',
        'numeric' => ':attribute harus antara :min dan :max.',
        'string' => ':attribute harus antara :min dan :max karakter.',
    ],
    'boolean' => ':attribute harus berupa benar atau salah.',
    'date' => ':attribute harus berupa tanggal yang valid.',
    'date_format' => ':attribute harus sesuai format :format.',
    'email' => ':attribute harus berupa alamat email yang valid.',
    'exists' => ':attribute yang dipilih tidak valid.',
    'gt' => [
        'array' => ':attribute harus berisi lebih dari :value item.',
        'file' => ':attribute harus berukuran lebih dari :value kilobyte.',
        'numeric' => ':attribute harus lebih besar dari :value.',
        'string' => ':attribute harus lebih dari :value karakter.',
    ],
    'gte' => [
        'array' => ':attribute harus berisi :value item atau lebih.',
        'file' => ':attribute harus berukuran :value kilobyte atau lebih.',
        'numeric' => ':attribute harus :value atau lebih.',
        'string' => ':attribute harus :value karakter atau lebih.',
    ],
    'in' => ':attribute yang dipilih tidak valid.',
    'integer' => ':attribute harus berupa angka bulat.',
    'lt' => [
        'array' => ':attribute harus berisi kurang dari :value item.',
        'file' => ':attribute harus berukuran kurang dari :value kilobyte.',
        'numeric' => ':attribute harus kurang dari :value.',
        'string' => ':attribute harus kurang dari :value karakter.',
    ],
    'lte' => [
        'array' => ':attribute harus berisi :value item atau kurang.',
        'file' => ':attribute harus berukuran :value kilobyte atau kurang.',
        'numeric' => ':attribute harus :value atau kurang.',
        'string' => ':attribute harus :value karakter atau kurang.',
    ],
    'max' => [
        'array' => ':attribute tidak boleh berisi lebih dari :max item.',
        'file' => ':attribute tidak boleh berukuran lebih dari :max kilobyte.',
        'numeric' => ':attribute tidak boleh lebih besar dari :max.',
        'string' => ':attribute tidak boleh lebih dari :max karakter.',
    ],
    'min' => [
        'array' => ':attribute harus berisi minimal :min item.',
        'file' => ':attribute harus berukuran minimal :min kilobyte.',
        'numeric' => ':attribute harus minimal :min.',
        'string' => ':attribute harus minimal :min karakter.',
    ],
    'numeric' => ':attribute harus berupa angka.',
    'required' => ':attribute wajib diisi.',
    '(and :count more error)' => '(dan :count kesalahan lagi)',
    '(and :count more errors)' => '(dan :count kesalahan lagi)',
    'string' => ':attribute harus berupa teks.',

    /*
    |--------------------------------------------------------------------------
    | Nama Atribut Kustom
    |--------------------------------------------------------------------------
    */

    'attributes' => [
        'start_hour' => 'Jam mulai',
        'end_hour' => 'Jam selesai',
        'dp_percent' => 'Persen DP',
        'hold_minutes' => 'Durasi tahan slot',
        'price_per_hour' => 'Harga per jam',
        'customer_name' => 'Nama pemesan',
        'customer_wa' => 'Nomor WhatsApp',
        'whatsapp_admin' => 'Nomor WhatsApp admin',
        'name' => 'Nama',
        'email' => 'Email',
        'password' => 'Kata sandi',
        'date' => 'Tanggal',
        'field_id' => 'Lapangan',
        'team_name' => 'Nama tim',
        'tier' => 'Paket',
        'day_type' => 'Jenis hari',
        'day_of_week' => 'Hari',
        'active_from' => 'Tanggal mulai aktif',
        'active_until' => 'Tanggal akhir aktif',
        'address' => 'Alamat',
        'payment_instructions' => 'Instruksi pembayaran',
        'amount' => 'Jumlah pembayaran',
        'method' => 'Metode pembayaran',
        'reason' => 'Alasan',
        'code' => 'Kode booking',
        'days' => 'Jumlah hari',
        'schedule' => 'Jadwal rutin',
        'schedule.start_hour' => 'Jam mulai jadwal rutin',
        'schedule.end_hour' => 'Jam selesai jadwal rutin',
    ],

];
