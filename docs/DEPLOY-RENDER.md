# Deploy ArenaKu Gratis: Render + Neon + Vercel

Panduan langkah demi langkah menaruh ArenaKu di internet **tanpa kartu kredit**,
untuk demo dan uji coba manual. Arsitekturnya:

```
Pengunjung ──▶ Vercel (frontend React)
                  │  rewrite /api/* (satu domain, cookie login aman)
                  ▼
               Render (backend Laravel, Docker/FrankenPHP)
                  │
                  ▼
               Neon (PostgreSQL)

GitHub Actions ── tiap 5 menit ──▶ POST /api/internal/sweep-expired (rahasia)
```

Kenapa frontend lewat rewrite Vercel, bukan memanggil Render langsung?
Login admin ArenaKu memakai cookie httpOnly `SameSite=Lax`. Cookie itu hanya
terkirim bila frontend dan API terlihat **satu domain** oleh browser. Rewrite
Vercel membuat browser hanya melihat domain Vercel, jadi cookie bekerja tanpa
melonggarkan keamanan ke `SameSite=None`.

Semua akun di bawah bisa dibuat dengan login GitHub, tanpa kartu.

---

## Langkah 1 — Database di Neon (±5 menit)

1. Buka [neon.tech](https://neon.tech), daftar dengan akun GitHub.
2. Buat project baru: nama `arenaku`, region **Singapore** (paling dekat Indonesia).
3. Di halaman project, salin **direct connection string** (matikan toggle
   "Connection pooling"; host-nya TIDAK mengandung `-pooler`), bentuknya:
   `postgresql://user:password@ep-xxxx.ap-southeast-1.aws.neon.tech/neondb?sslmode=require`
   Jangan pakai pooled string: PgBouncer transaction-pooling dapat memutus
   prepared statement native PDO Laravel dan menggagalkan migrasi
   (SQLSTATE[25P02]). Satu instance Render tidak membutuhkan pooling.
4. Simpan string itu; akan ditempel ke Render sebagai `DATABASE_URL`.

Batas gratis Neon: 0,5 GB storage dan compute yang tidur saat idle (bangun
dalam hitungan detik). Untuk skala demo satu venue, ini lebih dari cukup.

## Langkah 2 — Backend di Render (±10 menit)

1. Buka [render.com](https://render.com), daftar dengan akun GitHub.
2. **New → Blueprint**, pilih repo `meinhere/arenaku`. Render membaca
   `render.yaml` di repo dan menyiapkan service `arenaku-api`.
3. Isi env yang diminta (yang bertanda `sync: false` di `render.yaml`):
   - `DATABASE_URL` — direct connection string dari Neon (tanpa `-pooler`).
   - `ADMIN_PASSWORD` — kata sandi admin demo, minimal 12 karakter. Ini yang
     dipakai login admin nanti (email `admin@arenaku.test`). Jangan dibagikan.
   - `APP_KEY` — buat di komputer lokal: jalankan
     `php artisan key:generate --show` di folder `backend`, salin hasilnya
     (diawali `base64:`), tempel di sini.
   - `APP_URL` — boleh diisi belakangan setelah service jadi (langkah 4).
   - `FRONTEND_URL` — diisi setelah Vercel jadi (langkah 5).
4. Klik **Apply / Deploy**. Build Docker pertama memakan beberapa menit.
5. Setelah deploy hijau, buka URL service (mis.
   `https://arenaku-api.onrender.com/up`) — harus menjawab OK.
6. Isi `APP_URL` dengan URL service itu, lalu **Manual Deploy → Deploy latest
   commit** sekali agar env baru terbaca.

Catatan seed demo: `render.yaml` memasang `SEED_DEMO=true`. Pada start
pertama, entrypoint menjalankan migrasi lalu mengisi data demo **hanya bila
database masih kosong** (command `arenaku:seed-demo-if-empty`). Setelah demo
terpasang dan jadwal tampil, ubah `SEED_DEMO` menjadi `false` di dashboard
Render (Environment) agar tidak ada keraguan di deploy berikutnya — data yang
sudah ada tidak akan ditimpa, tetapi mematikan flag adalah kebiasaan yang benar.

## Langkah 3 — Frontend di Vercel (±5 menit)

1. Buka [vercel.com](https://vercel.com), daftar dengan akun GitHub.
2. **Add New → Project**, import repo `meinhere/arenaku`.
3. Atur **Root Directory** ke `frontend`. Framework terdeteksi Vite; biarkan
   build command dan output apa adanya.
4. Tambahkan Environment Variable: `VITE_API_URL` = `/api`
   (relatif — wajib, jangan URL absolut; lihat penjelasan cookie di atas).
5. **Deploy**. Setelah jadi, catat domainnya (mis. `https://arenaku.vercel.app`).

Bila nama service Render-mu bukan `arenaku-api`, sesuaikan tujuan rewrite di
`frontend/vercel.json` (`destination` harus menunjuk domain Render-mu), commit,
push — Vercel akan redeploy otomatis.

## Langkah 4 — Sambungkan keduanya

1. Di Render → `arenaku-api` → Environment: isi
   `FRONTEND_URL=https://arenaku.vercel.app` (domain Vercel-mu, tanpa garis
   miring di akhir).
2. **Manual Deploy → Deploy latest commit** di Render.
3. Buka domain Vercel: jadwal 7 hari harus tampil. Coba booking satu slot,
   lalu login admin (`admin@arenaku.test` + `ADMIN_PASSWORD` yang kamu isi)
   dan konfirmasi DP-nya.

## Langkah 5 — Scheduler sweep lewat GitHub Actions

Render gratis tidak punya cron persisten, jadi sweep hold kedaluwarsa dipicu
GitHub Actions (`.github/workflows/sweep.yml`, tiap 5 menit):

1. Di Render → Environment, salin nilai `SCHEDULER_SECRET` (dibuat otomatis
   oleh blueprint).
2. Di GitHub repo → **Settings → Secrets and variables → Actions**, buat dua
   secret:
   - `SCHEDULER_SECRET` — nilai yang sama persis dari Render.
   - `ARENAKU_API_URL` — mis. `https://arenaku-api.onrender.com`
3. Buka tab **Actions**, jalankan workflow "Sweep hold kedaluwarsa" sekali
   secara manual (Run workflow) untuk membuktikan hijau.

Kejujuran soal cron GitHub: jadwal bisa terlambat beberapa menit, dan workflow
terjadwal mati otomatis bila repo 60 hari tanpa aktivitas (aktifkan lagi dari
tab Actions). Ini tidak fatal: backend juga menyapu hold kedaluwarsa setiap
jadwal publik diminta, jadi slot kedaluwarsa tidak pernah tampil terisi.

## Checklist verifikasi pasca-deploy

- [ ] `https://<render>/up` menjawab OK.
- [ ] Domain Vercel menampilkan jadwal 7 hari dengan tarif.
- [ ] Booking publik menghasilkan kode `ARK-...` dan tombol WhatsApp.
- [ ] Booking slot yang sama ditolak (409) — anti double-booking hidup.
- [ ] Login admin berhasil; konfirmasi DP mengubah status menjadi confirmed.
- [ ] Ubah tarif di admin → jadwal publik langsung berubah.
- [ ] Workflow sweep di GitHub Actions hijau.
- [ ] `SEED_DEMO` sudah diubah ke `false` di Render.

## Batas gratis yang harus kamu tahu

- **Render tidur setelah 15 menit tanpa trafik**; request pertama sesudahnya
  menunggu ±1 menit. Sebelum demo ke klien, buka halamanmu 5 menit lebih awal
  (atau ping `/up`) agar server bangun duluan. Kuota 750 jam instance/bulan
  cukup untuk satu service.
- **Neon gratis**: 0,5 GB; compute tidur saat idle, bangun dalam hitungan detik.
- **Vercel gratis**: untuk proyek personal/demo; cukup untuk frontend ini.
- Filesystem Render ephemeral: file yang ditulis aplikasi hilang saat restart.
  ArenaKu tidak menyimpan file penting di disk (cache/session/queue semua di
  database Neon), jadi aman.

## Ganti kata sandi admin

Kata sandi admin demo berasal dari `ADMIN_PASSWORD` saat seed pertama.
Mengganti env sesudahnya **tidak** mengubah kata sandi yang sudah tersimpan.
Untuk menggantinya: login admin, lalu ubah lewat database Neon (SQL editor)
dengan hash bcrypt baru, atau buat ulang data demo di database kosong.
Untuk klien sungguhan, jangan pakai akun demo ini — buat user admin klien
sendiri dan hapus akun demo.

## Bila ada masalah

- **Login admin selalu gagal / kembali ke halaman login:** hampir selalu
  `FRONTEND_URL` belum diisi atau `VITE_API_URL` bukan `/api`. Periksa dua
  hal itu dulu, lalu redeploy backend dan frontend.
- **Jadwal kosong / error 500:** cek log Render (tab Logs). Penyebab umum:
  `DATABASE_URL` salah tempel (pastikan direct string utuh termasuk
  `?sslmode=require`) atau `APP_KEY` belum diisi.
- **Sweep 403:** `SCHEDULER_SECRET` di GitHub tidak sama dengan di Render.
- **Halaman pertama lambat ±1 menit:** itu cold start Render; normal di tier
  gratis (lihat trik membangunkan server di atas).
