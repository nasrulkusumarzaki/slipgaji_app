# Panduan Notifikasi Slip Gaji

## 1. Siapkan kunci dan alamat aplikasi

Notifikasi push memerlukan HTTPS (kecuali saat memakai `localhost`). Setelah aplikasi memiliki alamat HTTPS publik, jalankan:

```sh
php artisan webpush:vapid
```

Simpan `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, dan `VAPID_SUBJECT` pada environment server. `VAPID_SUBJECT` harus berupa URL domain HTTPS yang valid atau alamat `mailto:`; jangan bagikan atau ganti kunci privat setelah perangkat berlangganan.

## 2. Aktifkan penjadwal

Tambahkan cron pada server agar Laravel menjalankan jadwal setiap menit:

```cron
* * * * * cd /path/aplikasi && php artisan schedule:run >> /dev/null 2>&1
```

Perintah `pengingat:proses` akan berjalan tiap lima menit di zona `Asia/Jakarta`. `slip:harian` tetap dijalankan oleh scheduler.

## 3. Tes melalui HP

Untuk tes lokal, jalankan aplikasi lalu buka tunnel HTTPS ke port aplikasi, misalnya `ngrok http 8000`. Atur `APP_URL` ke alamat tunnel, lalu buat kunci VAPID untuk environment yang digunakan. Buka alamat HTTPS tersebut dari HP, masuk ke **Profil**, tekan **Aktifkan notifikasi di HP ini**, izinkan notifikasi, lalu tekan **Kirim notifikasi uji**.

### Android

Gunakan Chrome atau browser yang mendukung Web Push. Buka aplikasi melalui HTTPS, izinkan notifikasi saat diminta, dan bila diinginkan pilih **Tambahkan ke layar utama** dari menu browser.

### iPhone

Gunakan iOS/iPadOS 16.4 atau lebih baru. Di Safari, pilih **Bagikan → Tambahkan ke Layar Utama**, buka aplikasi dari ikon tersebut, lalu aktifkan notifikasi dari halaman Profil.

## 4. Pemecahan masalah

- **Push tidak didukung:** lonceng dan daftar notifikasi dalam aplikasi tetap dapat digunakan; gunakan browser yang mendukung Service Worker dan Push API.
- **Izin ditolak:** ubah izin notifikasi dari pengaturan situs/perangkat, lalu muat ulang aplikasi.
- **Kunci VAPID belum dikonfigurasi:** jalankan `php artisan webpush:vapid` dan pastikan tiga variabel VAPID tersedia pada environment server.
- **Service worker tidak ditemukan:** pastikan `https://domain-aplikasi/sw.js` dan `/manifest.webmanifest` bisa dibuka langsung.
- **Pengingat tidak muncul:** pastikan cron berjalan dengan `php artisan schedule:run` setiap menit dan periksa bahwa jam notifikasi pengguna sudah lewat.
- **iPhone tidak menerima push:** pastikan aplikasi sudah ditambahkan ke Layar Utama dan dibuka dari ikon tersebut.
