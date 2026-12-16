# Panduan Pindah Host / Domain StreamVid Laravel

Panduan umum memindahkan instalasi StreamVid Laravel ke host/domain lain tanpa instal ulang.

## Yang harus dibawa dari host lama

1. Semua file di `htdocs`, **termasuk** `.env` dan `storage/installed.lock` (jangan dihapus, supaya tidak instal ulang).
2. Database MySQL: ekspor dari host lama, impor di host baru.
3. Folder `public/storage` (upload lokal, thumbnail, avatar, banner, logo/favicon).

Video Bunny tidak ikut pindah — tetap di Bunny, API key dan Library ID tetap sama di Admin > Bunny API.

## Yang disesuaikan di host/domain baru

1. `.env`: `APP_URL` ke domain baru. Kalau nama database/user/password berubah, sesuaikan `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (dan `DB_HOST` bila beda).
2. **Bunny Dashboard > Stream > library > Security > Allowed domains**: tambahkan domain baru. Ini yang paling sering kelupaan — CDN Bunny mengunci referrer, jadi tanpa ini playback/thumbnail/download dari domain baru ditolak 403. Referer dari StreamVid otomatis mengikuti domain yang dipakai, tidak perlu ubah kode.
3. Bunny Dashboard > Stream > library > Encoding: pastikan **MP4 Fallback** dan **Keep original files** tetap menyala, supaya download video baru selalu punya file MP4/original (video lama tanpa MP4 tetap bisa diunduh lewat jalur HLS `.ts`).
4. SMTP di Admin > Email Settings tetap sama, kecuali host baru memblokir port SMTP — kirim Send test email setelah pindah.
5. Document root host baru arahkan ke folder aplikasi (paket sudah punya `index.php` + `.htaccess` di root untuk shared hosting seperti ByetHost; di VPS boleh arahkan ke `public/`).

## Cek setelah pindah

- Buka `https://domain-baru/update-stamp.txt` — harus sama dengan stamp paket terakhir.
- Login admin, cek Admin > Bunny API > Test Connection.
- Putar satu video Bunny (cek menu Quality), klik Download (harus muncul pilihan kualitas), upload satu video tes.
- Cek thumbnail, avatar, dan logo tampil (tanda `public/storage` terbawa).
- Kirim test email dari Admin > Email Settings.

## Paket

- Paket update kumulatif `update-YYYY-MM-DD-HHMM.zip`: timpa isi `htdocs`, tanpa `.env`/`installed.lock`.
- Paket instal bersih `streamvid-laravel-vX.Y.Z.zip` dari halaman Releases: berisi vendor + root `index.php`/`.htaccess`, tanpa `.env`, tanpa `installed.lock`.
