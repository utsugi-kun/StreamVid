# StreamVid Self-Host v1.0.0

## Bahasa Indonesia

StreamVid adalah situs streaming video self-host berbasis Laravel + MySQL/MariaDB, dengan Bunny Stream opsional untuk transcode dan CDN.

### Fitur singkat
- Installer web seperti WordPress: cek server, data database MySQL, nama situs, akun admin, Bunny opsional.
- Daftar/masuk dengan anti spam/bot, aturan password kuat, checkbox Terms dengan popup TOS.
- Upload 3 langkah File → Details → Done, progress bar persentase, per potongan, maks 2048 MB (2 GB, bisa diturunkan admin di Settings), hanya format video tervalidasi isi file.
- Artist & kategori multi-pilih hanya dari yang ada, tags bebas isi, semuanya dengan dropdown rekomendasi.
- Approval admin, edit video tayang jadi usulan, notifikasi lonceng.
- Homepage panel All filters, sidebar, pagination, player bawaan custom, subscribe artist, profil + banner, direktori All Artists/Categories/Tags.
- Settings Bunny Stream di admin: API key terenkripsi + termasking + Test Connection. Tanpa Bunny, upload lokal tetap jalan.
- Bunny Storage opsional untuk gambar (foto profil, banner, favicon, thumbnail, foto artis/kategori): atur Storage Zone + Pull Zone di Admin → Bunny API, ada Test Connection dan migrasi gambar lokal lama. Belum diatur/gagal = gambar tetap tersimpan lokal.

### Instalasi
Kebutuhan: PHP 8.2+, Composer, MySQL 8 / MariaDB, ekstensi pdo_mysql, mbstring, openssl, fileinfo, gd, curl. FFmpeg opsional untuk thumbnail frame otomatis.

Repo ini tidak menyertakan folder `vendor/`; jalankan `composer install` dulu (atau pakai paket zip clean install yang sudah berisi vendor).

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
```

Buka `http://127.0.0.1:8000`, ikuti wizard installer, isi database MySQL yang sudah dibuat, nama situs, dan akun admin. Setelah selesai installer terkunci otomatis. Pakai perintah `php -S` di atas selama instalasi, jangan `php artisan serve`: server bawaan Artisan me-restart dirinya saat installer menulis file `.env`, sehingga request instalasi bisa terputus di tengah. Setelah terinstal, `php artisan serve` boleh dipakai seperti biasa. Di server Apache/Nginx hal ini tidak terjadi.

Docker:

```bash
docker compose up -d
```

Lalu buka `http://127.0.0.1:8000` dan isi installer dengan host `mysql`, database `streamvid`, user `streamvid`, password `streamvid_local`.

Catatan upload besar: naikkan `upload_max_filesize` dan `post_max_size` PHP minimal 16 MB (upload dikirim per potongan 4 MiB), dan batas body web server bila perlu.

### Uji lokal tanpa wizard
```bash
cp .env.example .env   # sesuaikan DB_*
php artisan key:generate
php artisan migrate:fresh --seed
touch storage/installed.lock
php artisan storage:link
php artisan serve
```
Tidak ada akun admin bawaan berpassword tetap. Video dummy dari installer jadi milik akun admin yang kamu buat di wizard; seed CLI membuat uploader contoh berpassword acak yang tidak bisa login, jadi daftar akun sendiri lalu naikkan role-nya jadi admin bila perlu.
Tes: `php artisan test`

---

## English

StreamVid is a self-hosted video streaming site built with Laravel + MySQL/MariaDB, with optional Bunny Stream for transcoding and CDN delivery.

### Features
- WordPress-style web installer: server check, MySQL database details, site name, admin account, optional Bunny.
- Sign up / sign in with anti-spam/bot protection, strong password rules, and a Terms checkbox with a TOS popup.
- 3-step upload File → Details → Done with a percentage progress bar, chunked uploads, 2048 MB (2 GB) cap, admin-adjustable in Settings, video formats only with content validation.
- Multi-select artists & categories from existing entries only, free-form tags, all with recommendation dropdowns.
- Admin approval, live-video edits as proposals, bell notifications.
- Homepage All filters panel, hideable sidebar, pagination, custom built-in player, artist subscriptions, profile + banner, All Artists/Categories/Tags directories.
- Bunny Stream settings in admin: encrypted, masked API key + Test Connection. Without Bunny, local uploads still work.
- Optional Bunny Storage for images (profile pictures, banners, favicon, thumbnails, artist/category photos): configure a Storage Zone + Pull Zone in Admin → Bunny API, with a connection test and migration of existing local images. Unconfigured or failed uploads keep saving locally.

### Installation
Requirements: PHP 8.2+, Composer, MySQL 8 / MariaDB, pdo_mysql, mbstring, openssl, fileinfo, gd, curl extensions. FFmpeg is optional for automatic frame thumbnails.

This repo does not include the `vendor/` folder; run `composer install` first (or use the clean-install zip package that already bundles vendor).

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
```

Open `http://127.0.0.1:8000`, follow the installer wizard, and enter your MySQL database, site name, and admin account. The installer locks itself when done. Use the `php -S` command above during installation, not `php artisan serve`: Artisan's built-in server restarts itself when the installer writes the `.env` file, which can cut the install request off midway. After installation, `php artisan serve` is fine. This does not happen on Apache/Nginx.

Docker:

```bash
docker compose up -d
```

Then open `http://127.0.0.1:8000` and use host `mysql`, database `streamvid`, user `streamvid`, password `streamvid_local` in the installer.

Large uploads: raise PHP `upload_max_filesize` and `post_max_size` to at least 16 MB (uploads are sent in 4 MiB chunks), plus your web server body limit if needed.

### Local test without the wizard
```bash
cp .env.example .env   # adjust DB_*
php artisan key:generate
php artisan migrate:fresh --seed
touch storage/installed.lock
php artisan storage:link
php artisan serve
```
There is no built-in admin account with a fixed password. Dummy videos from the installer belong to the admin account you create in the wizard; CLI seeding creates a sample uploader with a random password that cannot log in, so register your own account and promote its role to admin if needed.
Tests: `php artisan test`
