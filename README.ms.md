# Asetra

[English](README.md)

![Permohonan diluluskan, laptop diserah kepada rakan sekerja, kemudian laporan menunjukkan belanja pejabat](docs/images/demo.gif)

Sistem aset pejabat: peranti, lesen perisian dan alat tulis. Satu pemasangan boleh melayan banyak syarikat, setiap satu dengan pakej bulanan atau tahunan sendiri. Bahasa Inggeris (asal) dan Bahasa Melayu.

## Apa yang ada

- **Peranti**: daftar satu atau banyak sekali gus, tag automatik, label QR, serah, pulang, lanjut tarikh, servis, lupus, nilai semasa, import dan eksport.
- **Lesen**: kunci disulitkan, setiap kali kunci dibuka akan direkod, tempat duduk, tarikh tamat dan pembaharuan.
- **Alat tulis**: setiap cawangan simpan stok sendiri, ambil, terima, kira semula, pindah antara cawangan, senarai beli.
- **Kelulusan**: boleh hidup atau mati untuk peranti, lesen, alat tulis dan pindah stok. Sampai 4 peringkat, dan boleh ikut jumlah RM.
- **Peminjam**: profil setiap orang dengan apa yang dipegang dan sejarahnya.
- **Pembekal**: siapa bekalkan apa, orang untuk dihubungi, dan berapa yang dibayar kepada setiap satu.
- **Laporan**: belanja, nilai dan susut nilai peranti, tempat lesen yang kosong, guna alat tulis, dan kos servis. Tapis ikut tempoh dan lokasi, cetak atau eksport ke CSV.
- **Eksport CSV**: peranti, lesen (tanpa kunci), alat tulis dan pergerakannya, pinjaman, servis, pembekal dan setiap laporan.
- **Audit**: imbas QR dengan kamera atau taip tag, dan lihat apa yang belum jumpa.
- **Pemilik platform** (`/owner`): pelanggan, pakej, harga dan invois.

## Pasang di komputer

Perlu PHP 8.3 dengan `pdo_sqlite` atau `pdo_mysql`, `mbstring`, `xml` dan `zip`, serta Composer. Tiada Node, tiada langkah bina.

```bash
composer install
cp .env.example .env         # kemudian tukar APP_ENV=local dalam .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed   # buang --seed kalau tak mahu data contoh
php artisan serve
```

Buka http://localhost:8000.

### Log masuk contoh

Kata laluan semuanya `password`.

| E-mel | Peranan |
|---|---|
| admin@example.com | Admin IT dan pemilik platform |
| hod@example.com | Ketua jabatan |
| finance9@example.com | Kewangan |
| gm10@example.com | Pengurus besar |
| branch11@example.com | Pengurus cawangan |
| staff13@example.com | Staf |

Data contoh tidak boleh dimasukkan bila `APP_ENV=production`, sebab kata laluannya diketahui semua orang.

## Pasang di pelayan

1. Halakan laman ke folder `public`, bukan folder projek.
2. Isi `.env`: `APP_URL` (alamat https sebenar), `SESSION_SECURE_COOKIE=true`, pangkalan data, tetapan `MAIL_`, `ASETRA_SELLER` dan `ASETRA_PAY_TO`.
3. Jalankan:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate      # sekali sahaja
   php artisan migrate --force
   php artisan optimize
   ```
4. Lantik pemilik platform. Akaun dibuat kalau belum ada, dan pautan untuk tetapkan kata laluan akan dipaparkan:
   ```bash
   php artisan asetra:owner nama@syarikat.com
   ```
5. Tambah satu cron untuk peringatan dan invois harian:
   ```
   * * * * * cd /laluan/asetra && php artisan schedule:run >> /dev/null 2>&1
   ```

Simpan `APP_KEY` di tempat selamat. Kunci lesen disulitkan dengannya dan tak boleh dibaca semula kalau ia hilang.

## Langganan

Harga dan had setiap pakej diubah di `/owner/plans`. Harga yang datang bersama sistem hanya contoh. Pelanggan baharu dapat percubaan, kemudian invois. Invois ditanda dibayar sendiri bila dibayar online, atau pemilik tekan **Tanda dibayar** bila duit masuk melalui pindahan bank. Selepas tempoh ihsan, akaun jadi baca sahaja; data tidak dipadam dan masih boleh dieksport.

### Bayaran online

Sambung di `/owner/invoices`, butang **Sambung**. Satu gateway aktif pada satu masa. Duit masuk terus ke akaun gateway pemilik sistem.

| Gateway | Kunci yang diperlukan | Nota |
| --- | --- | --- |
| Bayarcash | Portal Key, Personal Access Token, API Secret Key | Cara bayaran diambil dari portal, boleh dihidupkan atau dimatikan selepas disambung |
| senangPay | Client ID, API key, Secret key | Akaun baharu di atas DOKU. Salin alamat webhook yang ditunjuk ke Settings, Webhook |
| senangPay (lama) | Merchant ID, Secret key | Salin Return URL dan Callback URL yang ditunjuk selepas disambung ke profil senangPay |
| SecurePay | UID, Auth token, Checksum token | Pembayar diminta nombor telefon sekali |
| Billplz | Collection ID, Secret key, X Signature key | Wajib alamat https awam |
| CHIP | Brand ID, Secret key | Kunci sendiri menentukan ujian atau sebenar |

- `APP_URL` mesti alamat https sebenar, sebab gateway menghantar keputusan ke situ.
- Invois hanya dikira dibayar jika tandatangan gateway sah atau gateway mengesahkannya bila ditanya terus. Cron `schedule:run` menyemak semula setiap 5 minit.
- Jumlah yang tak sepadan atau bayaran kedua tidak dibuang. Ia muncul di halaman Invois untuk disemak.
- Akaun ujian dan bank contoh tidak ditawarkan kepada pelanggan bila `APP_ENV=production`.
- Tiada potongan automatik. Pelanggan menekan **Bayar** setiap tempoh.

## Ujian

```bash
php artisan test
```

Ujian meliputi kelulusan berperingkat, stok yang ditahan, data syarikat yang diasingkan, peranan, had pakej, invois, import, jumlah dalam laporan, eksport, dan setiap skrin dalam Bahasa Melayu.

## Kod pihak lain

Font Plus Jakarta Sans (OFL, `public/font/LICENSE`) dan pengimbas QR zxing-wasm (`public/js/zxing/LICENSE`).
