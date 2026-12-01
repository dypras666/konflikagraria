# SIG Konflik Agraria Tulang Bawang

Purwarupa WebGIS untuk memetakan konflik agraria di Kabupaten Tulang Bawang, Lampung.
Peta menampilkan jumlah kasus per kecamatan; klik kecamatan untuk melihat kasus per kampung,
dan klik titik kasus untuk detailnya.

Situs: https://konflikagraria.garudanexa.com

> **Data kasus di sini adalah data contoh**, bukan kasus nyata. Nama kecamatan, nama kampung,
> dan batas wilayah adalah data asli.

## Fitur

- Tiga tingkat wilayah: Lampung › Tulang Bawang › kecamatan
- Peta warna per kecamatan menurut jumlah kasus, dengan titik lokasi tiap kasus
- Saringan jenis konflik, status penanganan, dan tahun
- Catat kasus baru: klik peta, geser pin, atau ketik/tempel koordinat lat, lng
  (tersimpan di peramban masing-masing, belum ada database bersama)
- Peta dasar: polos, OpenStreetMap, atau citra satelit
- Tampilan menyesuaikan layar HP

## Struktur

| Path | Isi |
| --- | --- |
| `site/index.html` | Halaman yang di-deploy (hasil build, satu file) |
| `wrangler.jsonc` | Konfigurasi Cloudflare Workers Static Assets |
| `tools/template.html` | Sumber halaman (HTML, CSS, JS) |
| `tools/basemap.js` | Pilihan peta dasar untuk versi situs |
| `tools/assemble.py` | Menggabungkan template + data menjadi `site/index.html` |
| `tools/VERSION` | Nomor versi yang tampil di footer |
| `tools/geo/` | Batas wilayah, daftar kampung, dan data kasus contoh (`bundle.json`) |
| `tools/build.py`, `tools/data.py` | Skrip pembuat batas kecamatan dan data contoh (perlu `shapely` dan unduhan mentah dari Overpass yang tidak disertakan) |
| `peta-konflik-agraria.html` | Versi tanpa peta dasar |

## Mengubah dan deploy

```bash
python3 tools/assemble.py tools
npx wrangler@4.169.1 deploy
```

`wrangler.jsonc` menunjuk ke akun Cloudflare dan domain pemilik repo ini. Untuk deploy sendiri,
ganti `account_id` dan `routes` dengan milikmu.

## Sumber data

- Batas kecamatan: © kontributor [OpenStreetMap](https://www.openstreetmap.org/copyright), lisensi ODbL
- Batas kabupaten: Badan Informasi Geospasial, lewat [ardian28/GeoJson-Indonesia-38-Provinsi](https://github.com/ardian28/GeoJson-Indonesia-38-Provinsi)
- Nama kecamatan dan kampung: [ibnux/data-indonesia](https://github.com/ibnux/data-indonesia)
- Peta: [Leaflet](https://leafletjs.com) 1.9.4
