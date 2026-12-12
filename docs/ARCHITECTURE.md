# Arsitektur ArenaKu

Dokumen ini merangkum skema database, aturan anti double-booking, penanganan
skenario bug, dan cara testing. Acuan lengkapnya adalah dokumen arsitektur
demo ArenaKu yang menjadi dasar pembangunan versi produksi ini.

## 1. Skema database

Satu database, isolasi per venue dengan `venue_id` (multi-tenant ringan). Uang
disimpan sebagai **integer rupiah** (tanpa float). Tanggal dan jam dipisah
(`date` + jam integer) karena slot selalu dalam satu hari operasional venue.
Semua waktu dalam zona `Asia/Jakarta`.

| Tabel | Isi penting |
|---|---|
| `venues` | name, slug, address, whatsapp_admin, dp_percent (default 50), hold_minutes (default 60), timezone |
| `settings` | pasangan kunci-nilai per venue (mis. `payment_instructions`) |
| `fields` | venue_id, name, surface, is_active (soft delete) |
| `operating_hours` | field_id, day_of_week (0=Minggu..6=Sabtu), open_hour, close_hour (eksklusif, maks 24) |
| `price_rules` | field_id, day_type (weekday/weekend), start_hour, end_hour, price_per_hour |
| `customers` | venue_id, name, phone_wa (format 62…), unik per venue (soft delete) |
| `bookings` | code unik, date, start_hour, end_hour, total_amount & dp_amount (snapshot), status, hold_expires_at, source |
| `booking_slots` | satu baris per jam yang ditempati; `active` + `slot_key` unik (kunci anti bentrok) |
| `payments` | kind (dp/settlement/refund), amount, method, paid_at, recorded_by |
| `members` | venue_id, customer_id, team_name, tier, active_from, active_until |
| `member_schedules` | member_id, field_id, day_of_week, start_hour, end_hour, valid_from, valid_until |
| `slot_blocks` | field_id, date, start_hour, end_hour, reason (maintenance/event) |
| `audit_logs` | venue_id, actor, action, entity, entity_id, before, after |
| `users` | admin (Sanctum) |

Status booking: `hold` → `confirmed` (DP terkonfirmasi) → `completed`/`no_show`;
`cancelled` (dibatalkan admin) dan `expired` (hold kedaluwarsa) membebaskan slot.

Foreign key transaksi memakai `RESTRICT` agar booking/pembayaran tidak hilang
karena lapangan atau pelanggan dihapus; `fields` dan `customers` memakai soft delete.

## 2. Anti double-booking dua lapis

1. **Pemeriksaan di aplikasi** (`BookingService::assertNoConflict`) di dalam
   transaksi DB dengan `lockForUpdate` pada baris lapangan: slot aktif lain,
   blokir maintenance/event, dan jadwal rutin member.
2. **Constraint database**: `booking_slots.slot_key` berisi
   `"{field_id}|{date}|{hour}"` untuk slot aktif dan `NULL` untuk slot yang
   sudah dilepas, dengan indeks `UNIQUE`. SQLite dan MySQL sama-sama
   mengizinkan banyak nilai NULL dalam indeks unik, sehingga pendekatan ini
   portabel tanpa generated column khusus MySQL atau partial index khusus
   SQLite/PostgreSQL. Bila dua request bersamaan lolos pemeriksaan pertama,
   insert yang kalah gagal di database dan diterjemahkan menjadi HTTP 409
   "Slot baru saja diambil orang lain", bukan error 500.

Booking multi-jam = satu baris `booking_slots` per jam. Query grid jadwal
tinggal membaca slot aktif per tanggal; laporan okupansi adalah agregasi
langsung dari baris slot.

## 3. Penanganan skenario bug

| Masalah | Penanganan di kode |
|---|---|
| Dua orang booking slot sama bersamaan | Transaksi + constraint unik `slot_key`; yang kalah menerima 409 dengan pesan jelas |
| Hold tidak dibayar DP | `hold_expires_at` = sekarang + `hold_minutes`; command `bookings:sweep-expired` (scheduler per menit) melepasnya, dan grid jadwal juga menyapu saat dimuat |
| Booking waktu lampau / jam selesai ≤ mulai | Validasi server (FormRequest + service): tanggal ≥ hari ini, untuk hari ini jam mulai > jam sekarang, durasi 1–4 jam berurutan |
| Jam di luar operasional / melewati jam tutup | Validasi terhadap `operating_hours` hari tersebut |
| Nomor WA asal-asalan | `PhoneNumber`: normalisasi ke 62…, validasi pola seluler Indonesia; booking tetap tercatat walau WA gagal terkirim |
| DP tercatat dua kali / melebihi total | `confirmDp` idempoten (klik dua kali tidak menggandakan); total pembayaran divalidasi ≤ `total_amount`; refund ≤ jumlah terbayar |
| Admin membatalkan booking ber-DP | Status `cancelled`, slot dilepas (`active=false`, `slot_key=NULL`), refund tercatat terpisah di `payments`, audit log mencatat pelaku & waktu |
| Jadwal rutin member bentrok | `member_schedules` diperiksa saat booking publik dibuat dan saat member baru ditambahkan; publik melihat slot sebagai "member rutin" |
| Perubahan tarif di tengah jalan | Harga dihitung server-side dari `price_rules` dan disimpan sebagai snapshot di booking; perubahan tarif tidak mengubah booking lama |
| Venue tutup mendadak | `slot_blocks` (maintenance/event) menolak booking dan tampil di grid |
| Jam operasional lintas tengah malam | Didukung sampai jam tutup 24.00; slot tidak melewati tanggal (keputusan desain) |
| Data demo vs data asli | Seeder demo terpisah (`DemoSeeder`); produksi menjalankan migrasi tanpa seeder |
| HP admin offline | Frontend menampilkan status terakhir dari server; server tetap sumber kebenaran saat online lagi |
| Brute-force login admin | Lockout 5 kegagalan/menit per email+IP → 429 dengan `retry_after` |
| Spam booking penahan slot | Throttle 10/menit/IP + maksimal 5 hold aktif per nomor WA |
| Enumerasi kode booking | Kode 8 karakter acak tanpa karakter ambigu + throttle cek 20/menit/IP; respons publik menyamarkan WA |
| Token admin dicuri via XSS | Token hanya di cookie httpOnly; JavaScript tidak pernah memegangnya; umur 12 jam, logout mencabut semua |
| CSRF dari situs lain | Cookie SameSite=Lax + header kustom `X-Requested-With` wajib untuk mutasi + CORS hanya origin resmi |

Semua pesan error pengguna berbahasa Indonesia dan menjelaskan tindakan
berikutnya (422 untuk validasi, 409 untuk konflik slot, 401 untuk auth,
403 untuk header keamanan hilang, 429 untuk rate limit).

## 4. Testing

```bash
cd backend && php artisan test
```

`tests/Feature/BookingTest.php` (RefreshDatabase, SQLite in-memory) mencakup:

- booking sukses menghitung tarif malam weekday 2 jam = Rp260.000 dan DP 50%
- booking bentrok ditolak 409
- constraint database menolak insert slot ganda secara langsung
- hold kedaluwarsa melepas slot (command sweep) lalu slot bisa dipesan lagi
- validasi WA dan `end_hour > start_hour`
- kode booking unik dan bisa dicek via `GET /api/bookings/{code}`
- konfirmasi DP idempoten; pembayaran melebihi tagihan ditolak; pelunasan pas diterima
- DP tidak melebihi total; snapshot harga tidak berubah saat tarif diubah
- jadwal member mengunci slot publik (grid berstatus `member`); member baru bentrok ditolak
- pembatalan membebaskan slot dan menulis audit log
- login admin + endpoint terproteksi 401 tanpa token
- blokir maintenance menolak booking

`tests/Feature/SecurityTest.php` mencakup hardening: lockout login 429, throttle
booking per IP, anti-spam hold per WA, format & keunikan kode booking 8 karakter,
WA tersamar di respons publik, throttle cek booking, alur cookie
login→admin→logout→token ditolak, token kedaluwarsa, CSRF header (403 tanpa
header), header keamanan + HSTS, CORS origin asing ditolak, throttle admin
120/menit, dan penolakan seeder demo di produksi.

`tests/Feature/SchedulePerformanceTest.php` mengunci perbaikan performa audit
fundamental: grid jadwal 7 hari harus di bawah 15 query (sebelumnya 139),
cache jadwal batal segera setelah booking/tarif berubah, dan ETag/304 bekerja.

`tests/Feature/ConcurrencyTest.php` menjalankan balapan sungguhan terhadap
database file: 12 proses anak (`pcntl_fork`) menembak slot yang sama bersamaan
dan tepat satu yang menang (sisanya 409/503, tidak pernah 500, tepat satu slot
aktif di database). Test kedua memegang write lock SQLite dari koneksi lain dan
membuktikan booking menerima 503 yang rapi, lalu berhasil setelah lock lepas.
Uji balapan HTTP penuh (24 request paralel ke server nyata) bisa diulang manual:
jalankan `php artisan serve`, lalu tembakkan `POST /api/bookings` bersamaan
dengan IP/WA berbeda ke slot yang sama — hasil yang benar: 1× 201, sisanya 409.

Checklist manual sebelum demo ke klien:

1. Buka jadwal dari HP: 7 hari tampil, warna status dan tarif benar.
2. Booking 2 jam sebagai pelanggan → terima kode → pesan WA terformat rapi.
3. Coba booking slot yang sama dari perangkat lain → ditolak 409 dengan pesan jelas.
4. Admin: konfirmasi DP → status terkonfirmasi; lunasi → tunggakan hilang.
5. Biarkan satu hold kedaluwarsa → slot kembali kosong.
6. Kunci slot maintenance → publik tidak bisa memilihnya.
7. Laporan: pendapatan & okupansi sesuai data yang baru dibuat.
8. Muat ulang halaman → data tetap ada.

## 5. Keamanan

- **Autentikasi admin:** login dengan lockout (5 kegagalan/menit per email+IP → 429,
  `RateLimiter` di `AuthController`). Token Sanctum berumur 12 jam
  (`SANCTUM_EXPIRATION_MINUTES`) dikirim sebagai cookie `httpOnly` + `SameSite=Lax`
  berpath `/api`; middleware `AuthenticateViaCookieToken` menerjemahkannya ke
  header Authorization sehingga JavaScript tidak pernah memegang token. Logout
  mencabut semua token. Mutasi via cookie wajib header `X-Requested-With`
  (anti-CSRF; form lintas-situs tidak bisa menyetel header kustom).
- **Rate limiting** (`AppServiceProvider` + middleware `throttle`): booking publik
  10/menit/IP, cek booking 20/menit/IP (anti enumerasi), admin 120/menit/pengguna,
  login 10/menit/IP sebagai backstop lockout. Di `BookingService`, satu nomor WA
  maksimal 5 booking hold aktif (anti spam penahan slot).
- **Kode booking** `ARK-YYYYMMDD-XXXXXXXX`: 8 karakter `random_int` dari alfabet
  tanpa 0/O, 1/I/L; tabrakan kode diulang otomatis. Respons publik
  (`presentPublic`) hanya memuat status/jadwal/sisa bayar dan WA tersamar
  (`62812*****111`); data penuh hanya di endpoint admin.
- **CORS** (`config/cors.php`): hanya origin `FRONTEND_URL`, credentials aktif.
  **Header keamanan** (`SecurityHeaders`): nosniff, `X-Frame-Options: DENY`,
  `Referrer-Policy: no-referrer`, CSP `default-src 'none'`, HSTS saat HTTPS,
  `Cache-Control: no-store` untuk respons admin. Tamu ke endpoint admin menerima
  401 JSON (bukan redirect/500) lewat `redirectGuestsTo` di `bootstrap/app.php`.
- **Produksi:** `DemoSeeder` menolak berjalan di `APP_ENV=production` tanpa
  `ADMIN_PASSWORD` kuat; checklist lengkap di `docs/DEPLOYMENT.md`.
- **Belum termasuk:** 2FA, RBAC multi-peran, CAPTCHA form publik.

## 6. Keputusan arsitektur: stateless, caching, retry, SLO

Bagian ini menulis keputusan yang sebelumnya hanya ada di implementasi
(temuan audit fundamental 12 Des 2026).

**Stateless vs stateful.** API bersifat stateless per request: autentikasi
dibawa token Sanctum dalam cookie httpOnly, tidak ada session server yang
harus menempel ke satu mesin, sehingga API bisa di-scale horizontal di
belakang load balancer. Dua hal yang memang stateful dan disadari:

- Rate limiter memakai store khusus (`CACHE_LIMITER`, default `file`):
  pada satu server hitungannya tidak berebut write lock dengan transaksi
  booking (store database di SQLite terbukti menghasilkan 500 saat balapan
  booking). Untuk multi-server, set `CACHE_LIMITER=database` (MySQL) atau
  redis agar hitungan konsisten antar-instance — konsekuensinya tiap
  request membayar query cache, dapat diterima pada skala venue.
- `lockForUpdate` pada baris lapangan menyerialisasi booking ke lapangan
  yang sama di database. Ini pilihan sadar: integritas (nol double-booking)
  diutamakan di atas throughput tulis per lapangan, yang untuk satu venue
  futsal memang rendah (puluhan booking per hari, bukan ribuan per detik).

**Caching jadwal.** Grid jadwal publik di-cache 45 detik per
venue+lapangan+rentang (`ScheduleService`), dengan invalidasi versi
(`ScheduleCache`): setiap mutasi yang mengubah grid — booking
dibuat/dikonfirmasi/dibatalkan (termasuk sweep hold kedaluwarsa), blokir
slot, member, tarif, lapangan, pengaturan — menaikkan nomor versi venue
sehingga pembaca berikutnya langsung melihat grid segar. Respons jadwal
juga membawa ETag + `Cache-Control: public, max-age=30` agar browser/CDN
bisa revalidasi murah (304). Grid dibangun dengan bulk-load (±6 query
untuk 7 hari), bukan query per jam.

**Retry lock/deadlock.** Transaksi booking berjalan dengan retry terbatas
(3 percobaan) untuk lock/deadlock — SQLite "database is locked" maupun
MySQL deadlock 1213/lock wait 1205. SQLite dikonfigurasi WAL +
`busy_timeout` 5 detik agar penulis menunggu, bukan langsung gagal.
Bila lock bertahan setelah retry, API menjawab **503** dengan pesan jujur
dan header `Retry-After`, bukan 500. Tabrakan slot tetap 409; tabrakan
kode booking diulang dengan kode baru.

**SLO target (skala satu venue, diukur di server produksi):**

| Indikator | Target |
|---|---|
| p95 `GET /api/schedule` | < 300 ms |
| p95 `POST /api/bookings` | < 500 ms |
| Error rate (5xx) jam operasional | < 0,5% |
| Ketersediaan jam operasional | 99,5% |
| Double-booking | 0 (SLO integritas, ditegakkan constraint database) |

Angka lokal terukur (SQLite, mesin bersama 1,5 vCPU, server 8 worker):

| Pengukuran | Sebelum perbaikan | Sesudah perbaikan |
|---|---|---|
| Query grid jadwal 7 hari | 139 | 12 (dingin), 3 (cache hangat) |
| p99 jadwal, 10 konkuren | 797 ms | 209 ms |
| p99 jadwal, 25 konkuren | 2.010 ms | 499 ms |
| p99 jadwal, 50 konkuren | 2.292 ms | 704 ms |
| Booking slot berbeda, 39 @ 10 konkuren | 9× 500 (23% error) | 39× 201, 0 error |
| Balapan 24 request slot sama | 1× 201, 23× 409 | 1× 201, 23× 409 (tetap) |

Catatan jujur dari proses perbaikan: `transaction_mode=IMMEDIATE` hanya
dihormati PHP ≥ 8.4, jadi di PHP 8.3 serialisasi penulis SQLite dilakukan
file lock aplikasi (`BookingService::withWriteLock`) — tanpa itu transaksi
DEFERRED gagal upgrade lock (SQLITE_BUSY_SNAPSHOT) tanpa menunggu
busy_timeout. Rate limiter juga dipindah ke store `file` agar tidak ikut
berebut write lock database aplikasi. SLO di atas adalah target yang harus
diverifikasi di server produksi (MySQL/VPS), bukan klaim yang sudah
terpenuhi di semua lingkungan. Monitoring SLO nyata (uptime + latensi)
belum terpasang — itu langkah deployment klien pertama.

## 7. Dari repo ini ke klien nyata

1. Ganti brand & data: nama venue, lapangan, tarif, nomor WA lewat panel admin/pengaturan.
2. Buat akun admin klien, matikan seeder demo, ganti kata sandi.
3. Domain + HTTPS, cron scheduler, backup database harian, monitor uptime sederhana.
4. Latih admin 30 menit: konfirmasi DP, kunci slot, jadwal member, baca laporan.
5. Upgrade berbayar berikutnya: payment gateway di akun merchant klien,
   WhatsApp Business API resmi, multi-venue.
