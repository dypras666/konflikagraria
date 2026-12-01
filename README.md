# SIG Konflik Agraria Tulang Bawang (PHP OOP + SQLite)

Purwarupa WebGIS berbasis PHP 8.5 (Object-Oriented Programming) dan **SQLite** untuk memetakan konflik agraria di Kabupaten Tulang Bawang, Lampung.
Peta menampilkan jumlah kasus per kecamatan; klik kecamatan untuk melihat kasus per kampung, dan klik titik kasus untuk detailnya.

> **Data kasus bawaan di sini adalah data contoh**, bukan kasus nyata. Nama kecamatan, nama kampung,
> dan batas wilayah adalah data asli.

## Fitur

- Tiga tingkat wilayah: Lampung › Tulang Bawang › kecamatan
- Peta warna per kecamatan menurut jumlah kasus, dengan titik lokasi tiap kasus
- Saringan jenis konflik, status penanganan, dan tahun
- **Database SQLite (`storage/konflik.sqlite`)**: otomatis dibuat dan diisi 50 data contoh pada akses pertama
- **Session & RBAC di Halaman Utama (`index.php` & `detail.php`)**:
  - Pengguna umum / `viewer` hanya melihat ringkasan agregat per kecamatan di peta tanpa detail kasus individu
  - Hanya `superadmin` (`admin`) dan `editor` (`operator`) yang dapat melihat titik kasus, detail kasus, serta mengakses halaman **View Detail Kasus** (`detail.php?id=...`)
- **Admin Panel SQLite (`admin.php`)**:
  - **RBAC (Role-Based Access Control)** dengan 3 role (`superadmin`, `editor`, `viewer`) dan manajemen akun pengguna (`admin.php?action=users`)
  - **Paging & Nomor Urut**: paginasi SQL (`10/15/25/50` per halaman) dengan nomor urut berkesinambungan (`No`)
  - **Impor & Ekspor**: ekspor **Excel (`.xlsx`)**, **PDF (`.pdf`)**, CSV, JSON; impor **Excel (`.xlsx`)** dan **CSV** lengkap dengan template unduhan
  - Pencarian & filter, tambah/edit/hapus kasus, serta pemulihan data contoh
- Peta dasar: polos, OpenStreetMap, atau citra satelit (tambahkan `?plain=1` pada URL untuk mode tanpa peta dasar)
- Tampilan menyesuaikan layar HP

## Menjalankan Aplikasi (PHP 8.5 + SQLite)

```cmd
start.bat
```

Atau secara manual dengan mengaktifkan ekstensi `pdo_sqlite`:

```powershell
php -d extension_dir="<PATH_KE_PHP>\ext" -d extension=pdo_sqlite -d extension=sqlite3 -S localhost:8000 router.php
```

- Peta WebGIS: `http://localhost:8000`
- Admin Panel SQLite: `http://localhost:8000/admin.php`
  - `admin` / `admin123` (`Super Admin`)
  - `operator` / `operator123` (`Operator Data`)
  - `viewer` / `viewer123` (`Viewer`)

## Struktur OOP

| Path | Isi |
| --- | --- |
| `index.php` | Entry point peta WebGIS |
| `admin.php` | Entry point Admin Panel SQLite |
| `api/cases.php` | Endpoint REST (`GET`, `POST`, `DELETE`) lewat `CaseController` |
| `router.php` | Class `DevRouter` untuk `php -S` (melindungi `src/`, `storage/`, `templates/`, `tools/geo/`) |
| `start.ps1` | Skrip PowerShell untuk menjalankan server PHP dengan `pdo_sqlite` |
| `src/bootstrap.php` | Autoloader PSR-4 untuk namespace `App\` |
| `src/Config/AppConfig.php` | `App\Config\AppConfig` — konfigurasi aplikasi dan konstanta domain |
| `src/Database/SqliteConnection.php` | `App\Database\SqliteConnection` — koneksi PDO SQLite, migrasi skema, dan seeding |
| `src/Auth/AdminAuth.php` | `App\Auth\AdminAuth` — autentikasi sesi admin & token CSRF |
| `src/Geo/GeoValidator.php` | `App\Geo\GeoValidator` — validasi titik-dalam-poligon kecamatan |
| `src/Geo/CaseValidator.php` | `App\Geo\CaseValidator` — validasi payload kasus terpusat |
| `src/Repository/CaseRepository.php` | `App\Repository\CaseRepository` — CRUD & agregasi SQLite tabel `cases` |
| `src/Http/CaseController.php` | `App\Http\CaseController` — handler REST API kasus |
| `src/Http/AdminController.php` | `App\Http\AdminController` — controller dashboard, CRUD, ekspor, dan reset admin |
| `src/Http/JsonResponse.php` | `App\Http\JsonResponse` — helper respons JSON terstandar |
| `src/View/TemplateEngine.php` | `App\View\TemplateEngine` — engine templating (layout, section, partial, escaping) |
| `src/View/PageRenderer.php` | `App\View\PageRenderer` — penyusun data halaman utama |
| `src/Build/StaticAssembler.php` | `App\Build\StaticAssembler` — generator build statis |
| `templates/` | Layout (`layouts/main.php`), partial (`header.php`, `footer.php`), dan halaman (`map.php`, `admin_*.php`) |
| `assets/css/` & `assets/js/` | Stylesheet aplikasi/admin dan frontend OOP (`GeoHelper`, `CaseApiClient`, `KonflikMapApp`) |
| `storage/konflik.sqlite` | Berkas database SQLite (otomatis dibuat saat runtime) |

## Sumber data

- Batas kecamatan: © kontributor [OpenStreetMap](https://www.openstreetmap.org/copyright), lisensi ODbL
- Batas kabupaten: Badan Informasi Geospasial, lewat [ardian28/GeoJson-Indonesia-38-Provinsi](https://github.com/ardian28/GeoJson-Indonesia-38-Provinsi)
- Nama kecamatan dan kampung: [ibnux/data-indonesia](https://github.com/ibnux/data-indonesia)
- Peta: [Leaflet](https://leafletjs.com) 1.9.4
