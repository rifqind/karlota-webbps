# Changelog — Karlota Backend (Laravel / WebBPS)

Catatan perubahan *major* pada branch utama (`main`) repositori `karlota-webbps`. Commit kecil/pemeliharaan minor (typo, lint, chore) diabaikan agar riwayat tetap ringkas dan mudah dibaca.

> **Catatan Versi:** Nomor versi mengikuti format [Semantic Versioning](https://semver.org/) (`MAJOR.MINOR.PATCH`) yang ditetapkan secara retrospektif berdasarkan milestone di riwayat git dan diselaraskan dengan repositori frontend (`karlota-nuxt`).

---

## [v3.2.0] — 2026-12-09 — API Analisis Fenomena AI (Orchestra) (`PR #55`, `5dd28d7`)
- Menambahkan backend **Orchestra AI** terintegrasi Gemini (`OrchestraController`, `GeminiFenomenaService`, `OrchestraGrowthService`, `OrchestraQuotaService`).
- Menambahkan model dan migrasi `fenomena_ai_analyses` serta `orchestra_usage_logs` beserta endpoint API baru.

## [v3.1.1] — 2026-11-26 — Penyesuaian Fenomena: C-to-C & KBLI (`PR #54`, `5cb8c15`)
- Menambahkan migrasi kolom `ctoc` pada tabel `fenomenas` dan `kbli` pada `fenomena_sets`, serta pembaruan `FenomenaController`.

## [v3.1.0] — 2026-11-25 — Dukungan KBLI pada Ringkasan (Summaries) (`PR #53`, `36272cb`)
- Menambahkan migrasi kolom `kbli` pada tabel summary (`summary_pdrbs`, `summary_times`) serta memperbarui `SummaryController`, `HomeController`, dan `SpvController`.

## [v3.0.1] — 2026-11-24 — Pembaruan Login SSO Baru (`PR #52`, `2c36ac4`)
- Refaktor `SsoController`, konfigurasi `services.php`, dan routing untuk mekanisme autentikasi SSO baru.

## [v3.0.0] — 2026-11-24 — Karlota v3: Data KBLI 2025 & Filter KBLI (`PR #51`, `fbd0ffb`)
- Menambahkan kolom `kbli` pada kategori, sektor, subsektor, dan periode beserta seeder **KBLI 2025** (`CategoryKbli2025Seeder`, `SectorKbli2025Seeder`, `SubsectorKbli2025Seeder`).
- Menambahkan filter KBLI pada `PdrbController` dan `PeriodController` serta penyesuaian CSP pada `ViteSecurity`.

## [v2.2.0] — 2026-11-18 — Migrasi Routing v2-to-v1 & Hardening Keamanan (`PR #48`–`#50`, `0b144d9`..`dc1d39c`)
- Penyesuaian routing web/auth untuk promosi frontend Nuxt (`v2-to-v1`).
- Menambahkan middleware keamanan: `CorsGuard`, `FrameGuard`, dan `ViteSecurity`.

## [v2.1.1] — 2026-11-12 — Optimasi Index Database (`4a4b74c`)
- Menambahkan index pada tabel `regions` dan `adjustments` untuk performa query.

## [v2.1.0] — 2026-08-28 — API Backend untuk Nuxt v2.1 (Data Sekunder) (`PR #46`, `b59435d`)
- Menambahkan dukungan endpoint API backend untuk modul Data Sekunder di frontend Nuxt (pembuatan data sekunder & pengurutan master data).

## [v2.0.0] — 2026-08-08 s.d. 2026-08-19 — Integrasi API Backend untuk Frontend Nuxt v2.0 (`PR #43`–`#45`, `e66959a`..`689ecc1`)
- Menambahkan respons API JSON untuk seluruh modul inti PDRB, Periode, User, Dashboard/Summary, dan Fenomena.
- Penyesuaian token expiry, SSO, dan inline logout untuk integrasi dengan `karlota-nuxt`.

## [v1.9.0] — 2026-07-28 — Fitur Autosave Entri & Adjustment (`PR #42`, `da1cbb5`)
- Menambahkan dukungan autosave pada entri PDRB dan adjustment.

## [v1.8.1] — 2026-04-15 s.d. 2026-05-06 — Perhitungan C-to-C/Implisit & Halaman Error 503 (`7299c0c`, `3909353`, `cbf3818`)
- Pemetaan dan perhitungan C-to-C / implisit, perbaikan payload unduhan & perbandingan, serta penambahan halaman error 503.

## [v1.8.0] — 2026-03-19 — Tampilan Fenomena Berkode & Ekspor Pertumbuhan (`PR #41`, `1bd963c`)
- Menambahkan tampilan `LapusFenomenaCoded`, tampilan Pengeluaran berkode, modal "Ambil Nilai", serta ekspor fenomena/pertumbuhan.

## [v1.7.0] — 2026-03-09 — Optimasi Diskrepansi & Laju Implisit Y-on-Y (`PR #39`, `PR #40`, `15ea853`, `94261c5`)
- Refaktor besar komponen dan perhitungan diskrepansi agar lebih efisien, ditambah fitur unduh diskrepansi Lapus & Pengeluaran.
- Menambahkan perhitungan Laju Implisit Y-on-Y (`giyony`).

## [v1.6.0] — 2026-02-06 s.d. 2026-03-02 — Perbandingan Multi-Tahun (Cek Tahunan & 3 Tahunan) (`16d63b0`, `PR #37`, `PR #38`)
- Menambahkan perbandingan PDRB tahunan (`cek tahunan`), dukungan multi-tahun (`Tambah Periode Lain`), dan refaktor ekspor Pengeluaran.

## [v1.5.0] — 2026-01-06 s.d. 2026-01-27 — Penyempurnaan Data Sekunder & Role Viewer (`5bc34cc`, `PR #32`–`#34`, `PR #36`)
- Menambahkan tampilan **Data Sekunder per Dinas** (`ByDinasView`) beserta perbandingan pertumbuhan tahunan (`PR #36`).
- Menambahkan role **Viewer** dan pembaruan kontrol akses (`PR #34`).
- Optimasi parsing TSV, validasi penambahan tahun sekunder, dan peningkatan presisi desimal `datacontent`.

## [v1.4.0] — 2025-12-02 — Audit Log (SuperLog) (`PR #31`, `5355731`)
- Menambahkan model `SuperLog` dan pencatatan log aktivitas/job.

## [v1.3.0] — 2025-10-13 — Modul Data Sekunder (`PR #27`, `114417e`)
- Implementasi perdana modul **Data Sekunder** (master data, status sekunder, entri tabel, pertumbuhan, dan pelacakan `edited_by`).

## [v1.2.0] — 2025-09-10 s.d. 2025-09-17 — Login SSO & Panduan Aplikasi (`PR #24`, `PR #25`, `5fba35a`, `a0af79f`)
- Menambahkan autentikasi **SSO Login** dan fitur unduh panduan aplikasi (`app-guide`).

## [v1.1.0] — 2025-07-08 s.d. 2025-08-27 — Dashboard, Summary PDRB & Unduh Diskrepansi (`PR #18`, `PR #20`, `PR #22`, `a5a138e`)
- Menambahkan modul Dashboard dengan grafik dan ringkasan PDRB (`SummaryController`, agregasi total kab/kota), unduh fenomena, dan unduh diskrepansi.

## [v1.0.0] — 2025-02-09 s.d. 2025-03-13 — Rilis Awal Karlota v1 (Laravel + Inertia/Vue) (`93ec5fe`..`c9438b9`)
- Inisialisasi proyek Karlota: migrasi & seeder wilayah/master PDRB, manajemen periode & user.
- Pembangunan fitur inti PDRB: Entri Lapus & Pengeluaran, Adjustment, Monitoring, Hasil PDRB, Diskrepansi, Modul Fenomena, FAQ/Questions, hingga persiapan beta & hosting.
