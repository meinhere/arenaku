# ArenaKu — Sistem Booking Lapangan Futsal/Mini Soccer

ArenaKu adalah aplikasi booking lapangan versi produksi: jadwal publik 7 hari per lapangan,
booking multi-jam dengan penahanan slot (hold) 60 menit menunggu DP, kode booking unik,
pesan WhatsApp terformat ke admin, panel admin (konfirmasi DP, pelunasan, pembatalan,
kunci slot maintenance, booking manual, member rutin, kelola lapangan & tarif,
pengaturan venue), dan laporan (pendapatan, okupansi, jam terlaris, tunggakan).

Brand "ArenaKu" adalah brand dummy. Untuk klien nyata, ganti nama venue, nomor WhatsApp
admin, persen DP, dan durasi hold lewat pengaturan — tanpa mengubah kode.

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

Admin (Sanctum, `Authorization: Bearer <token>`):

- `POST /api/admin/login`, `POST /api/admin/logout`, `GET /api/admin/me`
- `GET|POST /api/admin/bookings`, `POST /api/admin/bookings/{id}/confirm-dp`,
  `POST /api/admin/bookings/{id}/payments`, `POST /api/admin/bookings/{id}/cancel`
- `GET|POST /api/admin/fields`, `PUT|DELETE /api/admin/fields/{id}`,
  `POST /api/admin/fields/{id}/price-rules`, `PUT|DELETE /api/admin/price-rules/{id}`
- `GET|POST /api/admin/slot-blocks`, `DELETE /api/admin/slot-blocks/{id}`
- `GET|POST /api/admin/members`, `PUT|DELETE /api/admin/members/{id}`
- `GET|PUT /api/admin/settings`
- `GET /api/admin/reports/summary?from=&to=`

## Produksi (ringkas)

1. Set `DB_CONNECTION=mysql` (atau pgsql) dan kredensial database di `backend/.env`,
   jalankan `php artisan migrate --force` (tanpa seeder demo).
2. Ganti kata sandi admin, set `APP_DEBUG=false`, pasang HTTPS.
3. Tambahkan cron `* * * * * php artisan schedule:run` untuk pelepasan hold per menit.
4. Backup database harian. Pembayaran tetap manual (QRIS statis/transfer + konfirmasi
   admin) — uang klien tidak pernah melewati sistem ini; payment gateway adalah upgrade
   berikutnya di akun merchant klien sendiri.
