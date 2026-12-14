# Panduan validasi gaji

## Memulai dengan data nyata

1. Jalankan `php artisan demo:bersihkan` dan periksa jumlah data yang akan dihapus. Jawab **yes** setelah yakin. Gunakan `--force` hanya jika memang ingin melewati konfirmasi.
2. Buat pekerjaan nyata pada menu **Pekerjaan**. Lengkapi cara hitung, periode, dan tanggal cair.
3. Jika pekerjaan memakai shift, buka **Ubah Pekerjaan** lalu tambahkan setiap shift yang digunakan.
4. Buka **Absensi → Isi absensi massal**, pilih pekerjaan dan rentang tanggal (maksimal 62 hari), lalu tinjau pratinjau sebelum menyimpan. Absensi yang sudah ada dilewati kecuali opsi timpa dipilih.

## Mencocokkan slip

1. Buka detail slip setelah tanggal cair.
2. Buka **Cara hitungnya** untuk memeriksa rincian harian, minggu bonus, dan rumus pokok/lembur/bonus.
3. Isi **Gaji yang kamu terima** dengan nominal yang masuk ke rekening atau diterima tunai. Tambahkan catatan bila ada potongan atau perbedaan yang diketahui.
4. Riwayat dan rekap bulanan menampilkan status pencocokan serta total selisih.

| Periksa | Pertanyaan |
| --- | --- |
| Tanggal cair | Apakah tanggal cair sesuai kesepakatan kerja? |
| Gaji pokok | Apakah hari kerja dan hari dibayar sudah tepat? |
| Lembur | Apakah jumlah jam dan tarif lembur sesuai? |
| Bonus | Apakah minggu yang hangus sesuai dengan tanggal sakit, izin, atau alpa? Libur tidak menghanguskan bonus. |

## Melaporkan selisih

Sertakan tanggal mulai–selesai periode, nomor slip, total hitungan aplikasi, nominal yang diterima, dan penyebab yang dicurigai (misalnya tanggal absensi, shift, jam lembur, atau bonus). Jangan mengirim kata sandi atau data rekening.

## Menghitung ulang setelah perbaikan aturan

Mulai dengan simulasi:

```sh
php artisan slip:hitung-ulang --user=EMAIL_ATAU_ID --dry-run
```

Untuk membatasi ke satu pekerjaan, tambahkan `--pekerjaan=ID`. Setelah hasilnya diperiksa, terapkan hanya perubahan pada slip Ngegantung:

```sh
php artisan slip:hitung-ulang --user=EMAIL_ATAU_ID --pekerjaan=ID --terapkan
```

Slip Cair hanya dibandingkan dan tidak diubah oleh perintah ini.
