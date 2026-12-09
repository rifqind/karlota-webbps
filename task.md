# Task Plan (Final) — Proyek AI Analisis Fenomena ("Orchestra")

Dokumen ini adalah rencana final dan daftar *tracking progress* implementasi fitur **Orchestra** (Analisis AI keselarasan catatan fenomena terhadap angka pertumbuhan PDRB) pada **KARLOTA**:
- **Backend (Laravel 12)**: `e:\laragon\www\karlota-webbps`
- **Frontend (Nuxt 4 + Nuxt UI 4)**: `e:\xampp\htdocs\karlota-nuxt`
- **Referensi awal**: [ai-fenomena.md](file:///e:/laragon/www/karlota-webbps/ai-fenomena.md)

---

## 1. Keputusan Desain Final (Sudah Disepakati + Perbaikan)

| Area | Keputusan Final |
| :--- | :--- |
| **API Key & Model** | Simpan `GEMINI_API_KEY` di `.env` backend (endpoint Google AI Studio `v1beta` dengan opsi override `GEMINI_API_BASE_URL`), model default `gemini-3.5-flash-lite` dengan Structured JSON Output + retry otomatis 429/5xx. Key telah dihapus dari `ai-fenomena.md`. |
| **Klasifikasi & Pre-filter** | Rule-based (0 token AI) untuk **`Tidak Ada Fenomena`**, **`Fenomena Kosong - Naik/Turun`**, dan **`Perlu Cek - Stagnan`**. AI (Gemini) hanya dipanggil untuk baris dengan growth ≠ 0 & fenomena terisi → **`Selaras` / `Kurang Informatif` / `Tidak Selaras` / `Ambigu` - `Naik` / `Turun`**. |
| **Mode Analisis (1 Mode Penuh + Silent Selaras)** | **Langsung mode penuh**: AI mengevaluasi keselarasan, kesesuaian periode (`Q-to-Q`/`Y-on-Y`/`C-to-C`/`Implisit`), dan rekomendasi. Jika hasil **`Selaras`** dan **`context_match = true`**, kolom Rekomendasi otomatis `-` (tidak menulis kalimat basa-basi agar ringkas & hemat token). |
| **Penyimpanan** | **Simpan di Database** (`fenomena_ai_analyses`) dengan `fenomena_hash` & `growth_value` untuk deteksi otomatis jika data berubah (*stale detection*). Tampilan awal tetap kosong sampai user klik tombol analisis. |
| **Struktur Halaman** | **1 halaman gabungan** (`/fenomena/orchestra`), sidebar otomatis tertutup saat masuk, dengan 2 komponen tabel modular (`OrchestraLapusTable.vue` & `OrchestraPengTable.vue`). |
| **Akses & Wilayah** | Dapat diakses **semua user**, tetapi daftar Kabupaten/Kota & endpoint backend dibatasi sesuai satker user menggunakan `Region::getMyRegion()` / `Region::getMyRegionId()`. |
| **Fitur UX Tambahan** | Toggle **`Show/Hide Implisit`**, **Download Excel**, Summary Cards, Filter cepat per status, Re-analyze 1 baris, indikator sisa kuota, dan **Tombol/Ikon Info Batasan Analisis** (`i-lucide-info`). |
| **Limitasi Kuota & Bypass** | Kuota harian per user & Kabupaten/Kota (configurable via `.env`, default: **1× Analisis AI Penuh/hari** per wilayah + **10× Satuan/hari** per wilayah; sehingga user Kab/Kota bisa 1× dan Admin Provinsi bisa 1× per masing-masing wilayah). **Unlimited** **hanya** untuk **`rifqi.mubarak`**; role `admin` tetap mengikuti batas kuota. |

---

## 2. Arsitektur Alur Kerja (Unified AI + Batch 25 + Quota 1×/Wilayah)

```mermaid
flowchart LR
    A["Nuxt: /fenomena/orchestra"] -->|"1. Filter & Wilayah (getMyRegion)"| B["GET /api/fenomena/orchestra/data"]
    B -->|"Growth + Fenomena + Saved AI + Info Kuota"| A
    A -->|"2. Klik Analisis AI (Chunk 25 baris, 1 run_id)"| C["POST /api/fenomena/orchestra/analyze"]
    C -->|"Cek Wilayah & Kuota (Bypass: hanya rifqi.mubarak)"| D{"Kuota Tersedia?"}
    D -->|"Tidak"| E["429 Too Many Requests + Info Reset Besok"]
    D -->|"Ya"| F["Pre-filter Deterministik (0 Token)"]
    F -->|"Perlu AI"| G["Gemini: Klasifikasi + Cek Konteks + Rekomendasi (Kosong jika Selaras)"]
    G --> H["Simpan DB + Catat Usage Log"]
    H -->|"Update Tabel + Sisa Kuota"| A
```

### Detail Sistem Kuota & Optimasi Token
- **Batching 25 baris per request**: Mengurangi jumlah HTTP request & RPD (*Requests Per Day*) hampir setengahnya dibanding 15 baris/request.
- **Silent Selaras**: Baris `Selaras` & `context_match = true` dipaksa mengembalikan `""` dari AI lalu disimpan sebagai `'-'` sehingga menghemat output token secara signifikan.
- **Konfigurasi di `.env`**:
  - `ORCHESTRA_DAILY_LIMIT_FULL=1`
  - `ORCHESTRA_DAILY_LIMIT_SINGLE=10`
  - `ORCHESTRA_UNLIMITED_USERS=rifqi.mubarak`

---

## 3. Daftar Tugas Implementasi (*Progress Checklist*)

### Fase 1 — Konfigurasi & Keamanan Backend (`karlota-webbps`)
- [x] Tambahkan konfigurasi `gemini` dan `orchestra` (`daily_limit_full`, `daily_limit_single`, `unlimited_users`) di `config/services.php`.
- [x] Tambahkan `GEMINI_API_KEY`, `GEMINI_MODEL=gemini-3.5-flash-lite`, dan variabel `ORCHESTRA_*` di `.env` serta placeholder di `.env.example`.
- [x] Hapus API key dari [ai-fenomena.md](file:///e:/laragon/www/karlota-webbps/ai-fenomena.md).
- [x] Uji konektivitas ke Google AI Studio `v1beta` (`gemini-3.5-flash-lite`) dengan smoke test.

### Fase 2 — Database & Model (`karlota-webbps`)
- [x] Buat & jalankan migrasi `fenomena_ai_analyses` serta `orchestra_usage_logs`.
- [x] Buat Model `App\Models\FenomenaAiAnalysis` dan `App\Models\OrchestraUsageLog`.

### Fase 3 — Service & API Backend Orchestra (`karlota-webbps`)
- [x] Buat `App\Services\OrchestraGrowthService` (perhitungan *read-only* identik untuk Lapus & Pengeluaran, KBLI 2020 & 2025).
- [x] Buat `App\Services\OrchestraQuotaService` (kuota `full=1/hari` & `single=10/hari` per user & wilayah; bypass **hanya** untuk `rifqi.mubarak`).
- [x] Buat `App\Services\GeminiFenomenaService` (pre-filter deterministik + analisis AI penuh dengan `recommendation` kosong otomatis untuk `Selaras` + retry 429/5xx).
- [x] Buat `App\Http\Controllers\Api\OrchestraController` & daftarkan 4 route di `routes/api.php` (`regions`, `data`, `analyze`, `reset`).

### Fase 4 — Frontend Nuxt (`karlota-nuxt`)
- [x] Tambahkan menu **"Orchestra"** di [AppSidebar.vue](file:///e:/xampp/htdocs/karlota-nuxt/app/components/AppSidebar.vue#L187-L196).
- [x] Buat halaman `app/pages/fenomena/orchestra.vue` dengan 1 tombol utama **"Analisis AI"** (modal pilihan *Baris Bermasalah* vs *Semua Baris* saat sudah ada hasil), chunk `25` baris, badge kuota `Analisis AI X/1 • Satuan Y/10`, modal **Info Batasan**, toggle **Implisit**, dan **Download Excel**.
- [x] Buat `app/utils/orchestraHelper.ts`, `OrchestraTable.vue`, `OrchestraLapusTable.vue`, dan `OrchestraPengTable.vue`.

### Fase 5 — Pengujian & Verifikasi End-to-End
- [x] Uji paritas `OrchestraGrowthService` (Lapus 480 sel & Pengeluaran 84 sel, `max_diff = 0`).
- [x] Uji `GeminiFenomenaService` terpadu (verifikasi `Selaras - Naik` + `context_match = true` mengembalikan rekomendasi `-`, sedangkan `Kurang Informatif`, `Tidak Selaras`, & `Ambigu` mendapat rekomendasi).
- [x] Uji pembatasan wilayah (HTTP 403 lintas satker), persistensi DB via API, reset endpoint, dan kuota `full=1/hari` per wilayah (`admin` terkena limit, `rifqi.mubarak` unlimited).
- [x] Jalankan `nuxt typecheck` dan `eslint` di `e:\xampp\htdocs\karlota-nuxt`.
- [ ] Uji manual alur lengkap di browser termasuk Export Excel & tampilan visual tabel.

### Fase 6 — Skoring Kualitas & Rekap/Runner Provinsi (*NEXT-STEP*)
- [x] Implementasi endpoint `GET /api/fenomena/orchestra/summary` (otorisasi Provinsi, bobot `Selaras=1.0`, `Selaras Konteks≠=0.8`, `Kurang Informatif=0.5`, `Ambigu=0.2`, `Perlu Cek=0.2`, `Fenomena Kosong=0`, `Tidak Selaras=0`, `Tidak Ada Fenomena=N/A`).
- [x] Tambahkan helper `computeOrchestraScore()` dan `buildAOAOrchestraSummary()` untuk Excel rekap Provinsi.
- [x] Tambahkan tampilan **2 Tab** pada `orchestra.vue` (Tab 1: Analisis per Wilayah + badge Skor %; Tab 2: `OrchestraSummaryTab.vue` khusus Provinsi dengan **Smart Sequential Runner**, jeda aman 1.5 detik antar batch AI, auto-skip wilayah lengkap, tombol Stop, tombol Analisis per baris, tombol Detail, dan Download Excel Rekap).
- [x] Verifikasi `/api/fenomena/orchestra/summary` (HTTP 403 untuk user Kab/Kota, HTTP 200 & ketepatan rumus skor untuk user Provinsi) + lolos `eslint` & `nuxt typecheck`.
