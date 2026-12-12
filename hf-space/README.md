---
title: ArenaKu API
emoji: ⚽
colorFrom: green
colorTo: blue
sdk: docker
app_port: 7860
pinned: false
---

# ArenaKu API

Backend API ArenaKu — sistem booking lapangan futsal/mini soccer
(jadwal publik 7 hari, booking dengan hold DP 60 menit, panel admin,
laporan). Laravel + FrankenPHP dalam container Docker; database
PostgreSQL eksternal (Neon).

Repo utama & panduan deploy: https://github.com/meinhere/arenaku
(lihat `docs/DEPLOY-HF.md`). File di Space ini dihasilkan oleh
`hf-space/push-to-space.sh` dari repo utama — jangan edit manual di sini,
perubahan akan tertimpa push berikutnya.

Endpoint sehat: `GET /up` dan `GET /api/schedule`.
