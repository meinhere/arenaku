# Deploy ArenaKu: Hugging Face Spaces + Neon + Vercel

> **Catatan 2026-12-13:** Hugging Face kini mewajibkan paid plan (PRO
> $9/bulan untuk akun personal) untuk membuat Space Docker, jadi jalur
> ini **tidak lagi gratis**. Kit-nya dipertahankan sebagai alternatif
> berbayar; jalur aktif saat ini adalah Render (lihat DEPLOY-RENDER.md).

Arsitekturnya sama seperti kit Render:

- **Backend** Laravel (FrankenPHP dalam Docker) berjalan di HF Space,
  mendengarkan port 7860 sebagai user non-root.
- **Database** tetap PostgreSQL di **Neon** (filesystem Space ephemeral,
  jadi data persisten tidak boleh tinggal di container).
- **Frontend** tetap di **Vercel**, dengan rewrite `/api/*` ke domain
  Space agar cookie login admin tetap satu domain (first-party).
- **Sweep hold** tetap dipicu GitHub Actions tiap 5 menit; ping itu
  sekaligus menjaga Space tetap bangun.

Nilai-nilai dari file `.env` Render yang sudah kamu buat bisa dipakai
ulang persis (APP_KEY, SCHEDULER_SECRET, ADMIN_PASSWORD, DATABASE_URL) —
yang berubah hanya tempat menempelkannya.

## 1. Buat akun dan Space di Hugging Face

1. Daftar di https://huggingface.co/join (email atau GitHub; **tanpa
   kartu**), lalu verifikasi email.
2. Klik foto profil → **New Space**:
   - **Space name:** `arenaku`
   - **License:** bebas (mis. MIT)
   - **Select the Space SDK:** **Docker** → template **Blank**
   - **Space hardware:** **CPU basic** (gratis)
   - **Visibility:** Public (Space gratis memang publik; kode ArenaKu
     sudah publik di GitHub, dan rahasia tidak tinggal di repo Space —
     lihat langkah 3).
3. Klik **Create Space**. HF membuat repo git kosong untuk Space-mu di
   `https://huggingface.co/spaces/<username>/arenaku`, dan alamat
   aplikasinya nanti `https://<username>-arenaku.hf.space`.

## 2. Push kode ke Space

Buat dulu access token untuk push: https://huggingface.co/settings/tokens
→ **Create new token** → role **Write** → salin tokennya (diawali `hf_`).

Dari folder repo arenaku di laptopmu (Git Bash bila di Windows):

```bash
HF_TOKEN=hf_tokenmu ./hf-space/push-to-space.sh https://huggingface.co/spaces/<username>/arenaku
```

Script itu menyalin `backend/` (tanpa `vendor`, `.env`, dan artefak
runtime) beserta `hf-space/Dockerfile` dan `hf-space/README.md` ke
folder sementara, lalu force-push ke branch `main` repo Space. Setiap
ada perubahan backend, jalankan script yang sama lagi untuk memperbarui
Space.

Alternatif manual tanpa script: clone repo Space, salin folder
`backend/` dari repo arenaku (hapus `backend/vendor` dan `backend/.env`
bila ada), salin `hf-space/Dockerfile` menjadi `Dockerfile` di root
Space dan `hf-space/README.md` menjadi `README.md`, lalu commit + push
(mis. lewat Source Control VS Code).

## 3. Isi Variables dan Secrets di Space

Di halaman Space → **Settings** → **Variables and secrets**. Nilai yang
sensitif masuk sebagai **Secret** (tidak terlihat publik), sisanya
sebagai **Variable**:

| Nama | Jenis | Nilai |
|---|---|---|
| `APP_NAME` | Variable | `ArenaKu` |
| `APP_ENV` | Variable | `production` |
| `APP_DEBUG` | Variable | `false` |
| `APP_KEY` | **Secret** | dari file env Render-mu (`base64:...`) |
| `APP_URL` | Variable | `https://<username>-arenaku.hf.space` |
| `FRONTEND_URL` | Variable | domain Vercel-mu (isi setelah langkah 5) |
| `DB_CONNECTION` | Variable | `pgsql` |
| `DATABASE_URL` | **Secret** | pooled connection string Neon (host mengandung `-pooler`) |
| `DB_SSLMODE` | Variable | `require` |
| `CACHE_STORE` | Variable | `database` |
| `CACHE_LIMITER` | Variable | `database` |
| `SESSION_DRIVER` | Variable | `database` |
| `QUEUE_CONNECTION` | Variable | `database` |
| `COOKIE_SECURE` | Variable | `true` |
| `SESSION_SECURE_COOKIE` | Variable | `true` |
| `SANCTUM_EXPIRATION_MINUTES` | Variable | `720` |
| `LOG_LEVEL` | Variable | `warning` |
| `ADMIN_PASSWORD` | **Secret** | kata sandi admin demo (min. 12 karakter) |
| `SEED_DEMO` | Variable | `true` (hanya deploy pertama) |
| `SCHEDULER_SECRET` | **Secret** | sama persis dengan GitHub Secret |

`PORT` tidak perlu diisi: Dockerfile sudah menetapkannya ke 7860.
Setelah semua terisi, Space akan restart/build ulang otomatis.

## 4. Verifikasi backend

Pantau tab **Logs** di halaman Space. Urutan sehat: build image selesai
(beberapa menit pada build pertama) → "Menjalankan migrasi..." →
"Data demo terpasang" → "ArenaKu siap di port 7860". Status Space
berubah menjadi **Running**.

Lalu buka:

- `https://<username>-arenaku.hf.space/up` → menjawab OK (health check).
- `https://<username>-arenaku.hf.space/api/schedule` → JSON jadwal
  7 hari berisi data demo.

Setelah data demo terpasang, ubah `SEED_DEMO` menjadi `false` di
Settings (Space restart; data demo tidak ditimpa karena seeder hanya
mengisi database kosong).

## 5. Frontend Vercel mengarah ke Space

1. Di repo arenaku, edit `frontend/vercel.json`: ganti
   `GANTI-USERNAME` pada destination rewrite dengan username HF-mu,
   sehingga menjadi
   `https://<username>-arenaku.hf.space/api/:path*`.
   Commit dan push ke GitHub — Vercel men-deploy ulang otomatis.
   (Env Vercel tetap `VITE_API_URL=/api`; rewrite membuat browser
   melihat satu domain sehingga cookie `SameSite=Lax` bekerja.)
2. Kembali ke Settings Space: isi `FRONTEND_URL` dengan domain Vercel-mu
   (mis. `https://arenaku.vercel.app`) agar CORS akses langsung benar.
3. Buka domain Vercel-mu: jadwal tampil, buat booking uji, lalu login
   admin demo (`admin@arenaku.test` + `ADMIN_PASSWORD`-mu) dan
   konfirmasi DP booking uji itu.

## 6. Sweep hold via GitHub Actions

Workflow `.github/workflows/sweep.yml` tidak berubah; cukup perbarui
secret-nya di GitHub (repo arenaku → Settings → Secrets and variables →
Actions):

- `ARENAKU_API_URL` = `https://<username>-arenaku.hf.space`
- `SCHEDULER_SECRET` = sama persis dengan Secret di Space

Jalankan workflow sekali manual (tab Actions → "Sweep hold kedaluwarsa"
→ Run workflow) untuk memastikan hijau. Setelah itu sweep berjalan tiap
5 menit — dan karena setiap ping adalah request HTTP ke Space, Space
gratis-mu praktis tidak pernah tidur selama workflow aktif. Ingat:
GitHub menonaktifkan workflow terjadwal bila repo 60 hari tanpa
aktivitas; aktifkan lagi dari tab Actions bila berhenti.

## Batas jujur jalur HF gratis

- **Space bersifat publik:** siapa pun bisa melihat kode di repo Space
  (memang sudah publik di GitHub). Rahasia aman karena tinggal di
  Settings sebagai Secret, bukan di repo — jangan pernah commit `.env`.
- **Tidur setelah lama tidak aktif:** Space CPU basic gratis berhenti
  setelah periode panjang tanpa request (orde puluhan jam). Ping sweep
  5 menit menjaganya bangun; bila workflow GitHub berhenti, kunjungan
  pertama membangunkan Space dalam waktu singkat.
- **Build pertama beberapa menit** (unduh image FrankenPHP + Composer);
  build berikutnya lebih cepat berkat cache layer.
- **Untuk demo dan uji coba, bukan produksi klien berbayar.** Untuk
  klien sungguhan pindah ke VPS mengikuti `docs/DEPLOYMENT.md`
  (Dockerfile yang sama, database yang sama). Bila suatu saat kartu
  kredit tersedia, jalur Render di `docs/DEPLOY-RENDER.md` tetap bisa
  dipakai — kit-nya utuh, hanya `frontend/vercel.json` yang perlu
  diarahkan kembali ke `arenaku-api.onrender.com`.

## Troubleshooting

- **Build gagal:** baca tab Logs dari baris error pertama. Penyebab
  tersering: nama/tag image atau ekstensi PHP — perbaiki di
  `backend/Dockerfile.hf` **dan** `hf-space/Dockerfile` (keduanya harus
  selalu sama isinya kecuali path COPY), lalu push ulang dengan script.
- **502 / Space tidak merespons:** aplikasi belum mendengarkan 7860 atau
  masih build. Cek Logs: baris terakhir harus "ArenaKu siap di port
  7860". Pastikan `app_port: 7860` ada di README Space (sudah dari
  template kita).
- **Login admin gagal / cookie tidak terkirim:** pastikan kamu membuka
  frontend lewat domain Vercel (bukan domain Space langsung) agar
  rewrite satu domain bekerja, dan `FRONTEND_URL` di Space sama dengan
  domain Vercel itu.
- **Error koneksi database:** `DATABASE_URL` harus pooled connection
  string Neon (host mengandung `-pooler`) dan `DB_SSLMODE=require`.
  Cek juga project Neon region Singapura masih aktif.
- **Sweep gagal 403:** `SCHEDULER_SECRET` di GitHub dan di Space tidak
  sama. Samakan, lalu Run workflow manual.
