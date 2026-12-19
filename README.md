# Management NOC (Laravel + Rust + MySQL XAMPP)

| Folder | Isi |
| --- | --- |
| `web` | Laravel: halaman, formulir, validasi, migrasi database |
| `rust-service` | Rust (axum + sqlx): mengecek port TCP secara paralel, menulis hasil ke MySQL |

Keduanya memakai database `management_noc` dan pengaturan yang sama di `web/.env`.

## Menjalankan

1. Nyalakan MySQL XAMPP.
2. Klik dua kali `jalankan.bat`, lalu buka http://127.0.0.1:8010.

Lewat satu terminal: `cd web` lalu `php artisan dev` (atau `composer run dev`), berhenti dengan Ctrl+C.
Sekali saja sebelumnya di komputer baru: `npm install --ignore-scripts`.

Bila memakai `jalankan.bat`, untuk berhenti tutup jendela "Layanan Rust" dan "Laravel".

## Membagikan lewat internet

Klik dua kali `bagikan-internet.bat`. Linknya ada di baris "Forwarding". Komputer ini, MySQL, dan jendela itu harus tetap menyala.

Kalau link ngrok tampil putih di jaringan lain, pakai `bagikan-cloudflare.bat`. Linknya berakhiran `trycloudflare.com` dan berganti setiap kali dijalankan.
Server publiknya Apache sendiri di 127.0.0.1:8011 (`server/apache.conf`), terpisah dari Apache XAMPP. Tampilan error teknis dimatikan di sana.
Setelah mengubah `web/.env` atau `web/config` (termasuk menu), tutup jendelanya lalu jalankan lagi supaya link publik ikut berubah.

## Halaman setelah login

- `/dashboard`: angkanya masih contoh, semuanya dari `web/app/Services/ContohDashboard.php`. Ganti isinya dengan data asli saat modulnya dibuat.
- Isi sidebar ada di `web/config/menu.php`. Menu tanpa `route` membuka halaman "Coming soon".
- Kerangka (sidebar dan navbar) ada di `web/resources/views/kerangka`, gayanya di `web/public/css/kerangka.css`, perilakunya di `web/public/js/kerangka.js`.
- Tema dan warna utama: `web/public/js/tema.js` dan `web/public/css/app.css`. Terjemahan Inggris: `web/lang/en.json`.
- Isi lonceng masih kosong. Bentuk datanya dicatat di `web/app/Providers/AppServiceProvider.php`.
- Fitur host sudah dihapus dari web. `rust-service` serta tabel `hosts` dan `pengecekan` masih ada, tetapi tidak dipakai.

## Pengaturan di `web/.env`

- `PEMANTAU_INTERVAL_DETIK`: jarak antar pengecekan (minimal 5)
- `PEMANTAU_TIMEOUT_MS`: batas waktu menunggu jawaban host
- `PEMANTAU_SIMPAN_HARI`: lama riwayat disimpan
- `PEMANTAU_PORT`, `PEMANTAU_TOKEN`: alamat dan kunci API Rust

Jalankan ulang `jalankan.bat` setelah mengubahnya.

## API Rust (127.0.0.1:9100)

- `GET /health`: status layanan dan database
- `POST /cek`: cek semua host aktif (butuh `Authorization: Bearer <PEMANTAU_TOKEN>`)
- `POST /cek/{id}`: cek satu host (butuh token)

## Pengembangan

- Setelah mengubah kode Rust: tutup jendela Layanan Rust, lalu `cargo build --release` di `rust-service`.
- Tes: `cargo test` di `rust-service`, `php artisan test` di `web`.
- Akun hanya dibuat Administrator di `/pengguna/tambah`; tidak ada halaman daftar. Role dan halamannya diatur di `/hak-akses`.
- Komputer baru yang belum punya akun: `php artisan akun:admin` di `web` membuat Administrator pertama.
