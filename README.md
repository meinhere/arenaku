# ArenaKu — Sistem Booking Lapangan Futsal/Mini Soccer

ArenaKu adalah aplikasi booking lapangan versi produksi: jadwal publik 7 hari per lapangan,
booking multi-jam dengan penahanan slot (hold) 60 menit menunggu DP, kode booking unik,
pesan WhatsApp terformat ke admin, panel admin (konfirmasi DP, pelunasan, pembatalan,
kunci slot maintenance, booking manual, member rutin, kelola lapangan & tarif,
pengaturan venue), dan laporan (pendapatan, okupansi, jam terlaris, tunggakan).

Brand "ArenaKu" adalah brand dummy. Untuk klien nyata, ganti nama venue, nomor WhatsApp
admin, persen DP, dan durasi hold lewat pengaturan — tanpa mengubah kode.

## Demo

**Video demo** (31 detik, alur booking asli dari jadwal sampai kode booking terbit):
[docs/demo-arenaku.mp4](docs/demo-arenaku.mp4) ·
versi cepat 21 detik untuk DM: [docs/demo-arenaku-cepat.mp4](docs/demo-arenaku-cepat.mp4)

![Halaman utama ArenaKu](docs/screenshots/01-hero.png)

| Jadwal 7 hari & status slot | Pilih 1–4 jam berurutan, DP terhitung otomatis |
| --- | --- |
| ![Jadwal](docs/screenshots/02-jadwal.png) | ![Pilih slot](docs/screenshots/03-pilih-slot.png) |

| Booking tercatat: kode unik + tombol WhatsApp admin | Login admin |
| --- | --- |
| ![Booking sukses](docs/screenshots/04-booking-sukses.png) | ![Login admin](docs/screenshots/05-login-admin.png) |

Tampilan ponsel:

| Beranda | Jadwal & slot |
| --- | --- |
| ![Mobile beranda](docs/screenshots/06-mobile.png) | ![Mobile jadwal](docs/screenshots/07-mobile-jadwal.png) |

## Stack

- **Backend:** Laravel (API) + Sanctum, timezone `Asia/Jakarta`, locale `id`
- **Frontend:** Vite + React + TypeScript + Tailwind CSS, TanStack React Query, lucide-react
- **Database:** SQLite untuk pengembangan lokal; MySQL/PostgreSQL untuk produksi
  (skema dan constraint anti double-booking portabel ke keduanya — lihat `docs/ARCHITECTURE.md`)

> Catatan jujur soal stack: repo ini adalah versi produksi Laravel + React.
> Demo ArenaKu yang lebih dulu dibuat berjalan di stack lain (TypeScript/Bun/SQLite)
> dan hanya menjadi referensi perilaku; kode di repo ini berdiri sendiri.

## Prasyarat

- PHP 8.2+ dengan ekstensi: mbstring, xml, curl, zip, sqlite3, mysql, bcmath, intl
- Composer
- Node.js 20+ dan npm

## Menjalankan di VS Code (lokal)

Buka folder repo ini di VS Code, lalu jalankan dua terminal:

### Terminal 1 — Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed
php artisan serve            # http://localhost:8000
```

Untuk melepas hold kedaluwarsa secara berkala di lokal (opsional, grid jadwal juga
membersihkannya saat dimuat):

```bash
php artisan schedule:work
```

### Terminal 2 — Frontend

```bash
cd frontend
npm install
cp .env.example .env         # VITE_API_URL=http://localhost:8000/api
npm run dev                  # http://localhost:5173
```

Buka `http://localhost:5173`. Halaman publik menampilkan jadwal 7 hari; tab **Admin**
untuk panel pengelolaan dengan empat sub-tab: **Booking & Laporan** (konfirmasi DP,
pelunasan, pembatalan, kunci slot, booking manual), **Kelola Tarif** (aturan harga
per jam per lapangan untuk hari kerja/akhir pekan), **Kelola Member** (member rutin
dengan jadwal mingguan yang mengunci slot publik), dan **Pengaturan Venue** (nama,
alamat, WhatsApp admin, persen DP, durasi hold, instruksi pembayaran). Perubahan
tarif dan pengaturan langsung berlaku di halaman publik.

## Akun admin demo (lokal saja)

- Email: `admin@arenaku.test`
- Kata sandi: `password`

Kredensial ini hanya untuk data demo lokal dari seeder. **Wajib diganti** sebelum
dipakai untuk klien nyata. Data demo (2 lapangan, contoh booking berbagai status,
2 member rutin, 1 maintenance) dibuat oleh `database/seeders/DemoSeeder.php` dengan
tanggal relatif terhadap hari ini.

> **Peringatan produksi:** jangan jalankan `DemoSeeder` di server klien. Seeder
> menolak berjalan saat `APP_ENV=production` kecuali `ADMIN_PASSWORD` di `.env`
> berisi kata sandi kuat (minimal 12 karakter, bukan `password`). Langkah deploy
> aman lengkap ada di [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Keamanan

- **Login admin** dilindungi lockout: 5 kegagalan per menit per email+IP menghasilkan
  HTTP 429. Token Sanctum berumur 12 jam disimpan di cookie `httpOnly` +
  `SameSite=Lax` (JavaScript tidak pernah memegang token, aman dari pencurian via
  XSS), dan logout mencabut semua token. Request mutasi yang terautentikasi via
  cookie wajib membawa header `X-Requested-With` (perlindungan CSRF).
- **Rate limiting:** booking publik 10/menit per IP, cek booking 20/menit per IP
  (anti enumerasi), endpoint admin 120/menit per pengguna. Selain itu satu nomor
  WhatsApp hanya boleh memiliki 5 booking berstatus hold aktif sekaligus
  (anti spam penahan slot).
- **Kode booking** `ARK-YYYYMMDD-XXXXXXXX`: 8 karakter acak kriptografis dari
  alfabet tanpa karakter ambigu (tanpa 0/O, 1/I/L) sehingga sulit ditebak.
  Endpoint cek booking hanya mengembalikan status, jadwal, dan sisa bayar dengan
  nomor WhatsApp tersamar.
- **CORS** hanya mengizinkan origin di `FRONTEND_URL`. Semua respons API membawa
  header keamanan (`X-Content-Type-Options`, `X-Frame-Options: DENY`,
  `Referrer-Policy`, CSP `default-src 'none'`, HSTS saat HTTPS) dan respons admin
  `Cache-Control: no-store`.
- Harga dan DP selalu dihitung server dari tabel tarif; anti double-booking dua
  lapis (transaksi + constraint unik database); setiap mutasi penting tercatat di
  audit log; file `.env` tidak pernah masuk repo.

Belum termasuk (rencana berikutnya): 2FA, peran pengguna bertingkat (RBAC), dan
CAPTCHA pada form publik.

## Testing

```bash
cd backend
php artisan test
```

Test mencakup: booking bentrok ditolak (409) termasuk uji constraint database,
hold kedaluwarsa melepas slot, perhitungan tarif malam weekday 2 jam = Rp260.000,
DP tidak melebihi total, pembayaran tidak melebihi tagihan, kode booking unik,
validasi nomor WhatsApp Indonesia, jam selesai > jam mulai, jadwal member rutin
tidak bentrok (termasuk saat member diubah jadwalnya), pembatalan membebaskan slot,
audit log, dan proteksi endpoint admin.

Test keamanan (`tests/Feature/SecurityTest.php`) mencakup: lockout login (429),
rate limit booking per IP dan anti-spam per nomor WA, format kode booking baru,
cek booking tidak membocorkan nomor WA lengkap, alur cookie login→admin→logout→
token ditolak, token kedaluwarsa ditolak, mutasi tanpa header CSRF ditolak (403),
header keamanan + HSTS, CORS hanya origin resmi, dan penolakan seeder demo di
produksi tanpa kata sandi kuat.

Test performa & konkurensi (`SchedulePerformanceTest`, `ConcurrencyTest`)
mengunci hasil audit fundamental: grid jadwal 7 hari di bawah 15 query
(terukur 12 dingin, 3 saat cache hangat; sebelumnya 139), cache jadwal batal
segera setelah booking/tarif berubah, balapan 12 proses ke slot yang sama
menghasilkan tepat satu pemenang, dan lock database menghasilkan 503 yang
rapi — bukan 500. Total 36 test hijau.

Build frontend:

```bash
cd frontend
npm run build
```

## Struktur folder

```
arenaku/
├── backend/            # Laravel API
│   ├── app/
│   │   ├── Http/Controllers/Api/   # endpoint publik & admin
│   │   ├── Http/Requests/          # validasi form booking
│   │   ├── Models/                 # Venue, Field, Booking, Payment, dst.
│   │   ├── Services/               # BookingService, PricingService, ScheduleService
│   │   └── Console/Commands/       # bookings:sweep-expired
│   ├── database/migrations/        # skema (lihat docs/ARCHITECTURE.md)
│   ├── database/seeders/           # DemoSeeder
│   └── tests/Feature/              # BookingTest
├── frontend/           # Vite React TypeScript
│   └── src/
│       ├── App.tsx     # halaman publik + kerangka panel admin
│       ├── admin/      # TarifView, MemberView, SettingsView
│       └── api.ts      # klien API bertipe
└── docs/
    └── ARCHITECTURE.md # skema, anti double-booking, penanganan bug, testing
```

## Ringkasan API

Publik:

- `GET /api/venue` — info venue, lapangan, tarif, instruksi pembayaran
- `GET /api/schedule?field_id=&start_date=&days=7` — grid jadwal (status per jam + tarif)
- `POST /api/bookings` — buat booking (hold 60 menit); respons berisi kode booking + `whatsapp_url`
- `GET /api/bookings/{code}` — cek status booking

Admin (cookie httpOnly dari login; klien non-browser juga bisa memakai
`Authorization: Bearer <token>`):

- `POST /api/admin/login`, `POST /api/admin/logout`, `GET /api/admin/me`
- `GET|POST /api/admin/bookings`, `POST /api/admin/bookings/{id}/confirm-dp`,
  `POST /api/admin/bookings/{id}/payments`, `POST /api/admin/bookings/{id}/cancel`
- `GET|POST /api/admin/fields`, `PUT|DELETE /api/admin/fields/{id}`,
  `POST /api/admin/fields/{id}/price-rules`, `PUT|DELETE /api/admin/price-rules/{id}`
- `GET|POST /api/admin/slot-blocks`, `DELETE /api/admin/slot-blocks/{id}`
- `GET|POST /api/admin/members`, `PUT|DELETE /api/admin/members/{id}`
- `GET|PUT /api/admin/settings`
- `GET /api/admin/reports/summary?from=&to=`

Internal (scheduler eksternal):

- `POST /api/internal/sweep-expired` — lepas hold kedaluwarsa; wajib header
  `X-Scheduler-Secret` yang cocok dengan env `SCHEDULER_SECRET`

## Deploy demo gratis (Hugging Face Spaces + Neon + Vercel)

Jalur gratis aktif — **tanpa kartu kredit**: backend Laravel berjalan
sebagai container Docker (FrankenPHP, port 7860, user non-root) di
Hugging Face Spaces, database PostgreSQL di Neon, frontend di Vercel
dengan rewrite `/api/*` ke Space agar cookie login admin tetap satu
domain, dan sweep hold dipicu GitHub Actions tiap 5 menit (sekaligus
menjaga Space tetap bangun). Panduan langkah demi langkah:
[docs/DEPLOY-HF.md](docs/DEPLOY-HF.md). Kit-nya: `hf-space/`
(Dockerfile Space, README front-matter, `push-to-space.sh`),
`backend/Dockerfile.hf`, `frontend/vercel.json`,
`.github/workflows/sweep.yml`.

Alternatif bila kartu kredit tersedia: Render + Neon + Vercel —
panduan di [docs/DEPLOY-RENDER.md](docs/DEPLOY-RENDER.md), kit-nya
`render.yaml` + `backend/Dockerfile` (destination rewrite di
`frontend/vercel.json` diarahkan kembali ke `arenaku-api.onrender.com`).

## Produksi (ringkas)

Checklist lengkap: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md). Ringkasnya:

1. Set `DB_CONNECTION=mysql` (atau pgsql) dan kredensial database di `backend/.env`,
   jalankan `php artisan migrate --force` (tanpa seeder demo).
2. Ganti kata sandi admin, set `APP_ENV=production`, `APP_DEBUG=false`,
   `COOKIE_SECURE=true`, `FRONTEND_URL` ke domain frontend klien, pasang HTTPS.
3. Tambahkan cron `* * * * * php artisan schedule:run` untuk pelepasan hold per menit.
4. Backup database harian. Pembayaran tetap manual (QRIS statis/transfer + konfirmasi
   admin) — uang klien tidak pernah melewati sistem ini; payment gateway adalah upgrade
   berikutnya di akun merchant klien sendiri.
