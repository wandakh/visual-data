---
title: Visual Data
emoji: 📊
colorFrom: indigo
colorTo: blue
sdk: docker
app_port: 7860
---

# Visual Data — Sales Monitoring & Multi-Branch Analytics System

Sistem monitoring penjualan internal berbasis web, dibangun untuk mengelola dan menganalisis ratusan ribu baris data transaksi lintas cabang, dengan kontrol akses berbasis peran dan cabang (ORG_CODE), audit trail penuh, dan dashboard analitik yang berbeda untuk setiap level pengguna.

Proyek ini awalnya dikembangkan sebagai proyek Praktik Kerja Lapangan (PKL) untuk **Kisel** (anak perusahaan Telkomsel) dan meraih predikat **PKL Terbaik**. Versi ini adalah hasil rombak total (rebuild) dari basis kode Laravel 8 yang lama menjadi arsitektur Laravel 12 modern, dengan puluhan perbaikan bug, penambahan fitur enterprise-grade, dan modernisasi tampilan penuh.

---

## Daftar Isi

- [Ringkasan](#ringkasan)
- [Fitur Utama](#fitur-utama)
- [Tumpukan Teknologi](#tumpukan-teknologi)
- [Sorotan Arsitektur & Teknis](#sorotan-arsitektur--teknis)
- [Matriks Peran & Hak Akses](#matriks-peran--hak-akses)
- [Struktur Proyek](#struktur-proyek)
- [Skema Database (Ringkas)](#skema-database-ringkas)
- [Instalasi & Menjalankan Proyek](#instalasi--menjalankan-proyek)
- [Keamanan](#keamanan)
- [Catatan Operasional & Konfigurasi Lanjutan](#catatan-operasional--konfigurasi-lanjutan)
- [Latar Belakang Proyek](#latar-belakang-proyek)

---

## Ringkasan

Visual Data mengelola data transaksi penjualan (customer, produk, harga, margin, pajak) untuk sebuah bisnis distribusi multi-cabang. Sistem ini menangani:

- **Skala data nyata** — diuji langsung dengan file impor Excel berisi **211.000+ baris** transaksi (29MB), bukan data dummy.
- **Multi-cabang** — setiap cabang (`ORG_CODE`) punya datanya sendiri; karyawan cabang otomatis terkunci hanya ke data cabang mereka, sementara admin punya visibilitas global.
- **Audit penuh** — setiap perubahan data, login, export, dan aktivitas sensitif lainnya tercatat dengan pemisahan log yang jelas (perubahan data vs aktivitas akun).
- **Kontrol waktu akses** — jam kerja otomatis dibatasi untuk karyawan (07.00–18.00), dengan mekanisme pengajuan akses lembur mandiri yang tetap tercatat untuk akuntabilitas.

---

## Fitur Utama

### Dashboard & Data Penjualan
- Tabel data dengan pagination, pencarian bebas (nama customer / kode produk), filter tanggal, dan filter customer
- Kartu statistik real-time (Total Transaksi, Total Pendapatan, Total Customer) yang mengikuti filter aktif
- Form tambah/edit data dengan **dropdown yang menyesuaikan otomatis** — begitu customer dipilih, pilihan kolom lain (kode produk, tipe mitra, dst.) langsung dipersempit ke pola yang biasa dipakai customer tersebut
- Panel detail per transaksi yang dikelompokkan (Info Umum, Produk & Mitra, Pajak, Finansial)

### Soft Delete & Retensi Data
- Data yang dihapus **tidak langsung hilang** — masuk ke "Data Terhapus" dan bisa dipulihkan dalam 24 jam
- Setelah 24 jam, data terhapus otomatis dibersihkan permanen
- Setiap penghapusan **wajib disertai alasan** (Salah ketik, Data duplikat, Data tidak valid, Lainnya) lewat modal konfirmasi 2 langkah — mencegah penghapusan tidak sengaja
- Widget rekap jumlah penghapusan per kategori alasan

### Import & Export Excel
- Import mendukung file besar (hingga 100MB / ratusan ribu baris) lewat **chunked reading + batch insert**, dengan pilihan mode sinkron maupun **background queue** (`ProcessSalesImportJob`) + banner progres *live-polling* di Dashboard
- **Proteksi file duplikat berbasis SHA-256** — mencegah file yang sama persis ter-import dua kali secara tidak sengaja (tersedia opsi override bila memang disengaja)
- Pembacaan kolom berbasis **nama header** (bukan posisi), dengan beberapa alias per kolom — tahan terhadap variasi urutan/format file sumber, termasuk parsing tanggal Indonesia (`DD/MM/YYYY`)
- Laporan hasil import yang jelas: jumlah baris berhasil, dilewati, dan ditolak (termasuk penolakan otomatis untuk baris yang `ORG_CODE`-nya bukan milik cabang karyawan yang mengimpor)
- Export "Semua Kolom" vs "Summary" (rekap agregat per customer) menggunakan **streaming `FromQuery`** agar tetap hemat memori pada skala ratusan ribu baris
- Export otomatis mengikuti filter yang sedang aktif di layar (tanggal, pencarian, dsb.)

### Analitik & Diagram (Berbeda per Peran)
| Admin (Helicopter View) | Karyawan (Fokus Cabang) |
|---|---|
| Perbandingan **Month-over-Month (MoM)**: Pendapatan, Margin, & Transaksi vs bulan sebelumnya | Perbandingan **Month-over-Month (MoM)**: Pendapatan & Transaksi cabang vs bulan sebelumnya |
| **Deteksi Anomali Margin Negatif** (daftar top 10 transaksi merugi `Margin_INPPN < 0`) | — |
| Tren Pendapatan vs Keuntungan (line chart 2 seri) | Tren Transaksi Harian (jumlah transaksi saja) |
| Top Performa Cabang (bar chart) | — |
| Top Customer **Global** lintas cabang | Top Customer **Cabang sendiri** |
| Komposisi Penjualan per Tipe Produk (donut) | Produk Terlaris Cabang (donut) |

Data margin/keuntungan (termasuk panel anomali margin negatif) **tidak pernah dihitung atau dikirim** ke tampilan Karyawan — bukan cuma disembunyikan di CSS, tapi memang tidak ada di response server.

### Manajemen User & Multi-Cabang
- Tidak ada pendaftaran akun publik — akun hanya dibuat oleh Admin lewat halaman "Kelola User"
- Setiap akun Karyawan wajib terikat ke satu `ORG_CODE` (cabang)
- Akun bisa **dinonaktifkan** (soft delete) saat karyawan resign — langsung tidak bisa login, tapi riwayat log tetap utuh dan tetap menampilkan nama mereka
- Semua query data (dashboard, diagram, dropdown, import, export) otomatis terfilter sesuai `ORG_CODE` milik user yang sedang login — dipaksakan di level server, bukan cuma disembunyikan di tampilan

### Jam Akses & Lembur
- Karyawan hanya bisa mengakses sistem pukul 07.00–18.00; Admin akses 24 jam
- Di luar jam kerja, karyawan diarahkan ke halaman pengajuan akses lembur (alasan + durasi tambahan), self-service namun tetap tercatat penuh untuk audit
- Notifikasi peringatan otomatis 10 menit sebelum sesi berakhir
- Draft form yang sedang diisi otomatis disimpan ke browser sebelum auto-logout paksa, dan bisa dipulihkan saat login kembali

### Audit Log (Dipisah per Kategori)
- **Log Data** — riwayat tambah/edit/hapus/pulihkan data, import, dan export (masing-masing kategori kartu terpisah, dengan detail seperti rentang tanggal data yang diimpor)
- **Log Login** — riwayat login/logout per role (Admin & Karyawan dipisah tabelnya), percobaan login gagal, dan pengajuan lembur
- Rekap harian (jumlah login unik per role, bukan jumlah aktivitas) dan indikator user yang masih aktif di luar jam kerja

### Antarmuka
- Desain modern berbasis Tailwind CSS v4 + Alpine.js (menggantikan AdminLTE/Bootstrap/jQuery lama)
- Palet warna & tipografi konsisten (Manrope untuk judul, Inter untuk data), ikon SVG custom di seluruh aplikasi
- Toast notification, loading state pada semua aksi submit, progress bar navigasi, empty state yang informatif, dan pagination custom

---

## Tumpukan Teknologi

| Kategori | Teknologi |
|---|---|
| Backend | PHP 8.3+, Laravel 12 |
| Database | MySQL / MariaDB |
| Frontend | Tailwind CSS v4, Alpine.js, Vite |
| Otorisasi | Spatie Laravel-Permission (role & permission) |
| Excel | Maatwebsite/Laravel-Excel (PhpSpreadsheet) — chunked reading, batch insert |
| Visualisasi | Chart.js 4 |
| Font | Manrope, Inter (Google Fonts) |

---

## Sorotan Arsitektur & Teknis

Beberapa keputusan teknis yang jadi nilai tambah proyek ini:

- **Skalabilitas import data nyata**: import 211.000+ baris (29MB) awalnya gagal karena batas ukuran file dan pendekatan insert satu-per-satu. Diselesaikan dengan `WithChunkReading` + `WithBatchInserts` dari Laravel Excel, plus penyesuaian konfigurasi PHP (`upload_max_filesize`, `memory_limit`, `max_execution_time`).
- **Data scoping yang konsisten & aman**: alih-alih menambal filter `ORG_CODE` di tiap controller secara terpisah, dibuat method `SalesRecord::applyFilters()` dan `User::scopedOrgCode()` yang dipakai bersama oleh Dashboard, Diagram, Import, dan Export — memastikan tidak ada celah kebocoran data antar cabang.
- **Migration yang aman untuk data produksi**: keputusan sadar untuk **tidak** mengubah tipe data kolom lama (tetap `string`, bukan `decimal`/`date`) demi kompatibilitas dengan data existing, dengan catatan eksplisit soal trade-off ini didokumentasikan di kode.
- **Migration idempotent**: migration penghapus kolom lama (`role`, `role_id`) ditulis defensif dengan `Schema::hasColumn()`, sehingga aman dijalankan baik di database yang sempat punya kolom itu maupun yang tidak pernah punya — instalasi baru dan instalasi lama sama-sama konsisten.
- **Integritas audit log lintas soft-delete**: relasi `user()` di model log menggunakan `withTrashed()`, sehingga riwayat aktivitas tetap menampilkan nama user yang sudah dinonaktifkan, bukan `null`.
- **Retensi data otomatis tanpa scheduler eksternal**: pembersihan data yang lewat masa retensi 24 jam dilakukan secara *lazy purge* (saat halaman Data Terhapus diakses) — cukup untuk kebutuhan operasional sehari-hari tanpa perlu setup cron job terpisah.

---

## Matriks Peran & Hak Akses

| Aksi | Admin | Karyawan |
|---|:---:|:---:|
| Lihat data & diagram | Semua cabang | Cabang sendiri saja |
| Lihat kolom HPP & Margin | ✅ | ❌ |
| Tambah / Edit data | ✅ | ✅ (terkunci ke `ORG_CODE` sendiri) |
| Hapus data / kelola Trash | ✅ | ❌ |
| Import Excel | ✅ (semua baris) | ✅ (baris di luar cabangnya ditolak otomatis) |
| Export Excel | ✅ (semua data) | ✅ (cabang sendiri saja) |
| Kelola User (buat/nonaktifkan akun) | ✅ | ❌ |
| Lihat Log Data & Log Login | ✅ | ❌ |
| Akses jam kerja | 24 jam | 07.00–18.00 (bisa ajukan lembur) |

---

## Struktur Proyek

```
app/
  Console/Commands/       NormalizeSalesDataCommand (audit & normalisasi data legacy)
  Exports/, Imports/      Streaming FromQuery Excel export + chunked batch import
  Http/Controllers/       SalesRecordController (resourceful), Diagram, Excel, Overtime,
                          Profile, UserManagement, ActivityLog, UserActivityLog, Session
  Http/Middleware/        RestrictAccessHours (jam operasional berbasis AccessWindow)
  Http/Requests/          SalesRecordRequest, StoreSalesRecordRequest, UpdateSalesRecordRequest
  Http/Resources/         SalesRecordResource (menyembunyikan HPP/Margin secara kondisional)
  Jobs/                   ProcessSalesImportJob (background queue Excel import)
  Models/                 SalesRecord (SoftDeletes + Prunable), User, ImportJob,
                          ActivityLog, UserActivityLog, OvertimeRequest
  Policies/               SalesRecordPolicy (otorisasi cabang & permission)
  Services/               AccessWindow (single source of truth jam kerja & lembur)
config/
  access.php              Konfigurasi jam operasional, peringatan auto-logout & mode lembur
database/
  factories/              UserFactory, SalesRecordFactory, OvertimeRequestFactory
  migrations/             Riwayat skema, composite indexes (200k+ baris), & tabel import_jobs
  seeders/                DatabaseSeeder, RoleSeeder, DemoSeeder (showcase multi-cabang)
resources/
  views/
    sales/                Dashboard (+ live import banner), form tambah/edit, diagram (MoM + anomali), trash
    activity-log/         Log Data
    user-activity-log/    Log Login & antrean persetujuan lembur
    user-management/      Kelola User (buat, ubah role/cabang, reset password, nonaktifkan)
    profile/              Profil, upload foto aman, & ubah password mandiri
    partials/             Komponen reusable (modal import queue, ikon SVG, empty state, dll.)
routes/
  web.php                 Route dengan middleware auth/guest bawaan, jamAkses, & can:*
  console.php             Jadwal hourly `model:prune` untuk pembersihan trash > 24 jam
tests/Feature/            52+ Feature Tests (390+ assertions): multi-tenant, margin, auth,
                          jam kerja/lembur, trash, Excel queue/hash, diagram MoM, & DemoSeeder
Procfile                  Konfigurasi web + queue worker untuk Railway / Render / PaaS
.github/workflows/ci.yml  GitHub Actions CI (Laravel Pint + PHPUnit)
```

---

## Skema Database (Ringkas)

| Tabel | Fungsi |
|---|---|
| `users` | Akun, dengan `org_code` (cabang) dan `soft delete` untuk nonaktifkan akun |
| `databases` | Data transaksi penjualan (24 kolom), composite indexes, `soft delete` + `deleted_reason` |
| `import_jobs` | Pelacakan status background import (`queued`/`processing`/`completed`/`failed`) & SHA-256 hash file |
| `activity_logs` | Log perubahan data (create/update/delete/restore/import/export) |
| `user_activity_logs` | Log login/logout/percobaan gagal (IP & UA), lembur, & manajemen akun |
| `overtime_requests` | Riwayat pengajuan lembur (`pending`/`approved`/`rejected`) + reviewer |
| `roles`, `permissions`, `model_has_roles`, `role_has_permissions` | Tabel bawaan Spatie Permission |

---

## Instalasi & Menjalankan Proyek

```bash
git clone https://github.com/wandakh/visual-data.git
cd visual-data

composer install
cp .env.example .env
php artisan key:generate

# Sesuaikan koneksi database (DB_CONNECTION, DB_DATABASE, dll.) di .env
php artisan migrate --seed
php artisan storage:link

npm install
npm run build
php artisan serve
```

### Mode Demo Cepat (Untuk Showcase / Uji Coba Lokal)
Ingin langsung mencoba dashboard multi-cabang, perbandingan MoM, deteksi anomali margin negatif, trash, dan log tanpa menyiapkan file Excel? Jalankan [`DemoSeeder`](database/seeders/DemoSeeder.php) (aman dijalankan berulang / *idempotent*):

```bash
php artisan db:seed --class=DemoSeeder
```

Akun demo yang dibuat otomatis (password semua akun: `Password123`):

| Peran | Email | Cabang (`ORG_CODE`) |
|---|---|---|
| Admin (Global + Margin + Anomali) | `admin@visualdata.test` | Semua cabang |
| Karyawan Cabang Jakarta | `karyawan.jkt@visualdata.test` | `JKT` |
| Karyawan Cabang Bandung | `karyawan.bdg@visualdata.test` | `BDG` |

> Untuk database produksi yang kosong tanpa data demo, cukup jalankan `php artisan migrate --seed` lalu buat akun Admin pertama:
> ```bash
> php artisan tinker --execute='tap(App\Models\User::create(["name" => "Admin", "email" => "admin@example.com", "password" => "Password123"]))->assignRole("admin");'
> ```

### Background Queue Worker (Import Excel File Besar)
Jika memakai opsi **"Jalankan di background (queue)"** saat import Excel dan `QUEUE_CONNECTION=database` di `.env`, jalankan worker di terminal terpisah:

```bash
php artisan queue:work --tries=1 --timeout=600
```

### Deployment Cepat (Hugging Face Spaces / Render Docker + Clever Cloud / TiDB Cloud MySQL)
Repositori ini menyertakan [`Dockerfile`](Dockerfile) (multi-stage Node 22 + PHP 8.3 Apache, mendukung non-root UID 1000 & port `7860`/`$PORT`), [`docker/entrypoint.sh`](docker/entrypoint.sh), dan [`Procfile`](Procfile):

1. **Buat Database MySQL gratis** di **Clever Cloud** (add-on MySQL DEV Free) atau **TiDB Cloud Serverless** (5GB gratis), lalu catat `HOST`, `PORT`, `DATABASE`, `USERNAME`, dan `PASSWORD`.
2. **Opsi Gratis Tanpa Kartu Kredit — Hugging Face Spaces (Docker, 2 vCPU / 16GB RAM)**:
   - Buat Space baru di `huggingface.co/new-space` → SDK **Docker (Blank)** → Visibility **Public**.
   - Masuk **Settings → Variables and secrets**, tambahkan:
     - **Variables:** `APP_NAME=Visual Data`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Asia/Jakarta`, `APP_URL=https://<username>-<space-name>.hf.space`, `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `SESSION_DRIVER=database`, `SESSION_SAME_SITE=none`, `SESSION_SECURE_COOKIE=true`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync`, `SEED_DEMO_DATA=true`
     - **Secrets:** `APP_KEY` *(dari `php artisan key:generate --show`)* dan `DB_PASSWORD`
     - *(Khusus TiDB Cloud / MySQL SSL)* tambahkan variable `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt`
   - Push branch `rombak-v12` ke repo Hugging Face Space:
     ```bash
     git remote add hf https://huggingface.co/spaces/<username>/<space-name>
     git push hf rombak-v12:main --force
     ```
3. **Alternatif — Render Web Service (Docker)**: hubungkan repo GitHub branch `rombak-v12`, Runtime **Docker**, Health Check Path `/up`, dan masukkan daftar Environment Variables yang sama (dengan `APP_URL=https://<nama-service>.onrender.com`).
4. Container otomatis build aset Vite, menjalankan `php artisan migrate --force`, dan mengisi data demo secara idempotent bila `SEED_DEMO_DATA=true`.

### Menjalankan Test & Utilitas
```bash
php artisan test                          # Jalankan seluruh automated test suite (SQLite :memory:)
vendor/bin/pint --test                    # Cek format kode standar Laravel
php artisan sales:normalize-data          # Audit data tanggal/angka legacy (dry-run; tambah --apply untuk menerapkan)
php artisan model:prune                   # Bersihkan permanen trash > 24 jam (terjadwal tiap jam di routes/console.php)
```

---

## Keamanan

- Password di-hash dengan bcrypt (`'password' => 'hashed'` cast), minimal 8 karakter kombinasi huruf & angka; tersedia ubah password mandiri & reset password oleh Admin (otomatis memutus sesi aktif).
- Proteksi CSRF di seluruh form (`@csrf`), termasuk **logout khusus via `POST`** (mencegah CSRF logout).
- Isolasi multi-cabang (`ORG_CODE`) bersifat **fail-closed** di [`SalesRecord::scopeForUser()`](app/Models/SalesRecord.php) dan [`DatabaseImport`](app/Imports/DatabaseImport.php) — Karyawan tanpa `ORG_CODE` otomatis mendapat 0 data dan ditolak di semua endpoint.
- Data finansial sensitif (**HPP & Margin**) dilindungi di seluruh lapisan: UI form, panel detail, JSON [`SalesRecordResource`](app/Http/Resources/SalesRecordResource.php), endpoint `/sales-record-options`, analitik Diagram (termasuk panel anomali margin negatif), dan file Export Excel (`DatabaseExport` & `DatabaseSummaryExport`).
- Permission Admin granular (`delete-data`, `manage-users`, `view-activity-logs`, `view-user-logs`, `view-margin`) diperiksa via middleware `can:*` dan [`SalesRecordPolicy`](app/Policies/SalesRecordPolicy.php).
- Rate limiting login per kombinasi `email + IP` (maks. 5 percobaan/menit) agar tidak memblokir satu jaringan kantor cabang, plus pencatatan IP & User-Agent pada login gagal.
- Sanitasi *Excel Formula Injection* pada seluruh ekspor Excel (tetap menjaga angka negatif utuh), validasi duplikat berbasis SHA-256 pada import, dan slugify nama file unduhan.
- Upload foto profil tervalidasi `image|mimes:png,jpg,jpeg|max:2048` ke `Storage::disk('public')` dengan ekstensi berbasis MIME, nama acak (*cache-busting*), dan penghapusan otomatis foto lama.
- Exception internal import/export dicatat ke `Log::error()` tanpa membocorkan stack trace / pesan SQL mentah ke antarmuka pengguna.

---

## Catatan Operasional & Konfigurasi Lanjutan

- **Migrasi kolom `databases` ke tipe native (`DATE` / `DECIMAL`)**: gunakan `php artisan sales:normalize-data --apply` untuk membersihkan data legacy terlebih dahulu sebelum menjalankan migrasi perubahan tipe kolom.
- **Mode persetujuan lembur**: mendukung mode self-service maupun approval Admin melalui `ACCESS_OVERTIME_REQUIRES_APPROVAL=true` di `.env` (persetujuan dilakukan di halaman **Riwayat Akses**).
- **Queue worker untuk import file besar**: jika `QUEUE_CONNECTION=database`, pastikan proses `worker` (`php artisan queue:work --tries=1 --timeout=600`) aktif agar job import di background langsung diproses.

---

## Latar Belakang Proyek

Visual Data awalnya dibangun sebagai proyek Praktik Kerja Lapangan (PKL) di **Kisel**, anak perusahaan **Telkomsel** yang bergerak di bidang distribusi digital, dan meraih predikat **PKL Terbaik**. Versi yang ada di repositori ini adalah hasil rombak total dari basis kode aslinya (Laravel 8) ke Laravel 12 dengan hardening keamanan berlapis, optimasi SQL untuk skala 200.000+ baris, arsitektur idiomatik, automated testing, dan CI pipeline.
