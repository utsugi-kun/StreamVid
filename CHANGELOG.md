# Changelog

## Bahasa Indonesia

### Belum rilis
- Crop + compress gambar di browser untuk foto profil, banner, thumbnail, foto artis/kategori (modal geser/zoom, WebP kecil) agar storage tidak membengkak.
- Bunny Storage opsional untuk gambar situs (foto profil, banner, favicon, thumbnail, foto artis/kategori) dengan Test Connection dan migrasi gambar lokal lama; fallback lokal bila belum diatur/gagal.

### v1.0.1 — belum rilis
- Keamanan: seeder tidak lagi membuat akun admin berpassword tetap; video dummy installer jadi milik admin yang dibuat di wizard, seed CLI memakai uploader contoh berpassword acak.

### v1.0.0 — 2026-12-16
- Rilis self-host pertama: installer web seperti WordPress (MySQL/MariaDB), auth anti-bot, upload 3 langkah per potongan, approval admin, player bawaan, filter panel, artist subscribe, profil + banner, direktori artist/kategori/tag, notifikasi, Settings Bunny Stream terenkripsi.

## English

### Unreleased
- In-browser image crop + compression for profile pictures, banners, thumbnails, and artist/category photos (drag/zoom modal, small WebP output) so storage does not bloat.
- Optional Bunny Storage for site images (profile pictures, banners, favicon, thumbnails, artist/category photos) with a connection test and migration of existing local images; local fallback when unconfigured or an upload fails.

### v1.0.1 — unreleased
- Security: the seeder no longer creates an admin account with a fixed password; installer dummy videos belong to the admin created in the wizard, and CLI seeding uses a sample uploader with a random password.

### v1.0.0 — 2026-12-16
- First self-host release: WordPress-style web installer (MySQL/MariaDB), anti-bot auth, 3-step chunked upload, admin approval, built-in player, filter panels, artist subscriptions, profile + banner, artist/category/tag directories, notifications, encrypted Bunny Stream settings.
