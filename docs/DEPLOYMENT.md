# Checklist Deploy Aman — ArenaKu

Panduan memasang ArenaKu di server klien. Ikuti berurutan; jangan lewati bagian
keamanan. Asumsi: satu VPS Linux dengan PHP 8.2+, Composer, Node 20+, MySQL 8
(atau PostgreSQL), dan web server (Nginx/Apache) dengan domain untuk API dan
frontend (boleh satu domain: frontend di `/`, API di `/api`).

## 1. HTTPS wajib

- Pasang sertifikat TLS (mis. Let's Encrypt) untuk domain API dan frontend.
- Redirect semua HTTP ke HTTPS di web server.
- Tanpa HTTPS, cookie token admin tidak akan aman dan HSTS tidak aktif.

## 2. Konfigurasi backend (`backend/.env`)

Salin dari `.env.example`, lalu pastikan nilai produksi berikut:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.contohvenue.id
FRONTEND_URL=https://booking.contohvenue.id
COOKIE_SECURE=true
SESSION_SECURE_COOKIE=true
SANCTUM_EXPIRATION_MINUTES=720
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=arenaku
DB_USERNAME=arenaku
DB_PASSWORD=<kata sandi database yang kuat dan unik>
ADMIN_PASSWORD=<kata sandi admin kuat, minimal 12 karakter>
```

- `APP_KEY` dibuat dengan `php artisan key:generate` di server (jangan menyalin
  dari mesin pengembangan).
- File `.env` tidak boleh bisa diakses publik dan tidak masuk git
  (sudah ada di `.gitignore`).
- Pengguna database hanya diberi hak atas database ArenaKu, bukan root.

## 3. Install dan migrasi

```bash
cd backend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

- **Jangan** jalankan `DemoSeeder` di produksi. Seeder itu menolak berjalan di
  `APP_ENV=production` kecuali `ADMIN_PASSWORD` kuat terisi, tetapi data demo
  tetap tidak pantas untuk klien. Buat akun admin pertama lewat seeder khusus
  atau `php artisan tinker` dengan kata sandi dari `ADMIN_PASSWORD`, lalu ganti
  lewat panel begitu bisa masuk.
- Permission: folder `storage/` dan `bootstrap/cache/` writable oleh user web
  server; file lain read-only sebisa mungkin.

## 4. Frontend

```bash
cd frontend
# .env: VITE_API_URL=https://api.contohvenue.id/api
npm ci
npm run build
```

Sajikan folder `dist/` sebagai static site. Pastikan domain frontend persis
sama dengan `FRONTEND_URL` di backend (CORS hanya mengizinkan origin itu).

## 5. Scheduler (pelepasan hold kedaluwarsa)

Tambahkan cron per menit:

```cron
* * * * * cd /path/ke/backend && php artisan schedule:run >> /dev/null 2>&1
```

Tanpa ini, booking hold yang tidak dibayar DP-nya tidak otomatis dilepas.

## 6. Backup dan pemulihan

- Backup database harian (mysqldump/pg_dump) ke lokasi terpisah dari server,
  simpan minimal 14 hari, dan **uji restore** sekali sebelum serah terima.
- Backup juga file `.env` secara aman (mengandung APP_KEY dan kredensial).
- Bila `APP_KEY` bocor: buat key baru (`php artisan key:generate`), cabut semua
  token admin (`DELETE FROM personal_access_tokens`), ganti kata sandi admin dan
  database, lalu periksa `audit_logs` untuk aktivitas mencurigakan.

## 7. Verifikasi setelah deploy

- [ ] `https://api.../api/venue` menjawab 200 dan header keamanan ada
      (`X-Content-Type-Options`, `Strict-Transport-Security`, dll.).
- [ ] Login admin dari frontend berhasil; logout lalu akses panel ditolak.
- [ ] Booking publik dari HP menghasilkan kode `ARK-...` 8 karakter dan tombol
      WhatsApp mengarah ke nomor admin venue.
- [ ] Booking slot yang sama dua kali: yang kedua ditolak 409.
- [ ] `APP_DEBUG=false` terverifikasi: halaman error tidak menampilkan stack trace.
- [ ] Kata sandi admin bukan `password` dan akun demo tidak ada.
- [ ] Cron scheduler berjalan (hold kedaluwarsa terlepas dalam ±1 menit).
- [ ] Backup pertama berhasil dibuat dan bisa di-restore ke database uji.

## 8. Operasional berkala

- Perbarui dependensi (`composer update`, `npm update`) dan jalankan
  `php artisan test` sebelum deploy ulang.
- Pantau `storage/logs/laravel.log` dan tabel `audit_logs` untuk pola login
  gagal berulang atau booking spam.
- Rotasi kata sandi admin saat staf venue berganti; logout mencabut semua token.
