# WarisAlam

WarisAlam adalah aplikasi web untuk melaporkan dan memantau kerusakan situs cagar budaya dan cagar alam di Indonesia. Warga melapor dengan foto dan lokasi, moderator memeriksanya, lalu petugas BPK/BKSDA di provinsi situs itu menindaklanjuti sampai selesai.

Proyek ini mendukung **SDG 11, target 11.4**: melindungi warisan budaya dan alam dunia. Dibuat oleh kelompok SI-48-INT-B-A untuk mata kuliah PPL.

## Fitur

| Pengguna | Yang bisa dilakukan |
|---|---|
| Pengunjung | Melihat peta situs, detail situs, laporan yang sudah terverifikasi, dan total donasi |
| Warga | Membuat laporan (boleh anonim, bisa disimpan sebagai draf), mengonfirmasi atau membantah laporan orang lain, mengumpulkan poin, mengadopsi situs, check-in dengan GPS, dan berdonasi lewat QRIS |
| Moderator | Memeriksa antrean laporan, menyetujui atau menolak, menandai duplikat, dan mengonfirmasi penyelesaian |
| Petugas instansi | Menindaklanjuti laporan di provinsinya, melaporkan pemakaian donasi, dan melihat statistik provinsinya |
| Admin | Mengelola pengguna dan situs (termasuk impor CSV), dan melihat statistik semua provinsi |
| Superadmin | Semua hak admin, ditambah mengelola akun admin |

Aplikasi juga menghitung skor ancaman setiap situs tiap jam, meneruskan laporan terverifikasi ke petugas di provinsinya, dan memberi tahu pelapor saat status laporannya berubah.

### Alur laporan

```text
Draf → Menunggu → Terverifikasi → Diteruskan → Dalam Penanganan → Selesai
              └→ Ditolak
```

## Teknologi

- PHP 8.4, Laravel 13, Filament 5 (Livewire), Spatie Laravel Permission
- SQLite
- Leaflet dan OpenStreetMap untuk peta, Tailwind CSS, Alpine.js, Vite
- Midtrans Sandbox untuk donasi QRIS
- PHPUnit dan Laravel Dusk untuk pengujian

## Cara menjalankan

Yang dibutuhkan: **PHP 8.4.1 ke atas** dengan ekstensi `pdo_sqlite`, `gd`, `exif`, `intl`, dan `zip`, Composer, serta Node.js 22.12 ke atas.

1. Ambil kode dan pasang semua kebutuhannya. `composer setup` juga membuat `.env`, database, dan berkas tampilan.

   ```bash
   git clone https://github.com/PPL-Group-C/Team-B-A_WarisAlam.git
   cd Team-B-A_WarisAlam
   composer setup
   php artisan storage:link
   ```

2. Buat peran, akun admin, dan data contoh. Jalankan sesuai urutan ini.

   ```bash
   php artisan db:seed
   php artisan db:seed --class=ModerationDemoSeeder
   php artisan db:seed --class=SiteDetailDemoSeeder
   php artisan db:seed --class=MapDemoSiteSeeder
   php artisan db:seed --class=AdoptionDemoSeeder
   php artisan db:seed --class=HeritageSiteDataSeeder
   ```

3. Jalankan aplikasi di dua terminal, lalu buka <http://localhost:8000>.

   ```bash
   php artisan serve
   ```

   ```bash
   php artisan schedule:work
   ```

   `schedule:work` mengirim email yang antre dan menghitung ulang skor ancaman. Tanpa perintah ini, email verifikasi dan reset kata sandi tidak terkirim.

Setelah `git pull`, jalankan `php artisan migrate`.

### Akun contoh

| Peran | Email |
|---|---|
| Superadmin | `superadmin@warisalam.test` |
| Admin | `admin@warisalam.test` |
| Moderator | `moderator@warisalam.test` |
| Warga | `rian@warisalam.test`, `siti@warisalam.test` |

Kata sandinya ada di `database/seeders`. Akun ini hanya untuk percobaan di komputer sendiri. Akun petugas instansi dibuat admin lewat menu **Pengguna**, dengan peran `instansi` dan provinsi tugasnya.

### Pengaturan tambahan di `.env`

| Pengaturan | Kegunaan |
|---|---|
| `MAIL_*` | Mengirim email sungguhan. Bawaannya `MAIL_MAILER=log`, jadi email hanya tercatat di `storage/logs/laravel.log` |
| `MIDTRANS_SERVER_KEY` | Server Key dari Midtrans **Sandbox**, dibutuhkan untuk donasi |

Jangan pernah meng-commit `.env`.

## Pengujian

```bash
php artisan test
```

Test browser ada di `tests/Browser` dan dijalankan dengan Laravel Dusk. Test ini mengubah isi database, jadi pakai database terpisah, bukan database yang dipakai sehari-hari.

## Struktur kode

| Folder | Isi |
|---|---|
| `app/Http/Controllers` | Halaman publik, laporan, moderasi, instansi, dan donasi |
| `app/Filament` | Panel admin, login, profil, dan dasbor statistik |
| `app/Services` | Aturan utama: status laporan, skor ancaman, poin, badge, donasi, dan statistik |
| `resources/views` | Tampilan |
| `database` | Migrasi dan data contoh |
| `tests` | Test kode (`Feature`, `Unit`) dan test browser (`Browser`) |

## Anggota kelompok

- Fasya Arinal Hudha
- Miftahul Maulana Akbar
- Muhammand Akmal Hidayat DW
- Muhammand Aldrik Gustaf Faheem
- Muhammad Mumtaz
- Muhammand Raihan
- Ganang Maulana Al Misbah

## Sumber data dan peta

Peta memakai data © kontributor [OpenStreetMap](https://www.openstreetmap.org/copyright). Formulir laporan juga memakai citra satelit Esri dan peta OpenTopoMap. Sumber foto dan data situs dicantumkan di halaman detail situs.
