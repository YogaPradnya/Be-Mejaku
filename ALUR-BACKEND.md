# Alur Backend MejaKu

Dokumen ini menjelaskan apa saja yang dipakai di backend MejaKu dan bagaimana alurnya berjalan. Kode backend ada di folder `backend/`.

MejaKu adalah API pemesanan makanan. Pelanggan memesan dari QR meja atau mode Take Away. Kasir dan admin memakai dashboard. Backend menerima request, memvalidasi data, menghitung harga, menyimpan ke MongoDB, lalu mengembalikan JSON.

## 1. Teknologi yang dipakai

| Bagian | Yang dipakai | Fungsi |
|---|---|---|
| Bahasa | PHP 8.3+ (Docker production memakai PHP 8.4) | Menjalankan aplikasi |
| Framework | Laravel 13 | Routing, validasi, middleware, cache, response JSON |
| Database | MongoDB lewat `mongodb/laravel-mongodb` | Menyimpan user, menu, meja, order, payment, shift, dan data lain |
| Auth dashboard | JWT (`php-open-source-saver/jwt-auth`) | Login admin dan karyawan, token dikirim sebagai `Authorization: Bearer ...` |
| Pembayaran | Midtrans (`midtrans/midtrans-php`) | QRIS, VA, dan Snap. Jika `MIDTRANS_SERVER_KEY` kosong, backend memakai mode demo |
| Upload foto menu | Cloudinary | Admin mengunggah gambar lewat backend, lalu URL disimpan di menu |
| Chatbot | Groq | `POST /api/chat` dan `POST /api/chat/stream` |
| Dokumentasi API | OpenAPI di `backend/swagger.yaml` + Scalar | Halaman tes di `/api/docs` |
| Hosting | Railway + Docker | Build image, migrate, lalu `php artisan serve` |
| Tes | PHPUnit | Tes fitur API di database `mejaku_testing` |

Cache, session, dan queue juga memakai MongoDB. Status toko buka/tutup disimpan di cache dengan kunci `store.is_open`.

## 2. Struktur folder penting

```
backend/
  app/Http/Controllers/     penerima request API
  app/Http/Controllers/Admin/  endpoint dashboard
  app/Http/Middleware/      cek JSON, JWT role, shift, idempotency
  app/Http/Requests/        validasi body request
  app/Services/             aturan bisnis: harga, order, bayar, shift, promo, chat
  app/Models/               model MongoDB
  routes/api.php            daftar endpoint /api
  config/                   JWT, Midtrans, Groq, Cloudinary, biaya MejaKu
  swagger.yaml              spesifikasi dokumentasi API
  Dockerfile                cara backend dijalankan di Railway
```

Alur kode secara umum:

```
Request FE
  -> routes/api.php
  -> middleware
  -> controller
  -> Form Request / validasi
  -> service
  -> model MongoDB
  -> response JSON
```

Controller tidak menghitung harga atau memotong stok sendiri. Pekerjaan itu ada di service, terutama `OrderService`, `PricingService`, `PromoService`, `PaymentService`, `MidtransService`, dan `ShiftService`.

## 3. Siapa yang memakai API

Ada tiga pemakai:

1. **Pelanggan** memakai API publik. Tidak perlu login. Contoh: lihat menu, validasi meja, buat order, bayar, cek status pesanan, chat.
2. **Karyawan** login JWT. Bisa memakai dashboard operasional setelah shift miliknya aktif: pesanan, meja, stok, pembayaran, buka/tutup toko, kas.
3. **Admin** login JWT. Bisa memantau tanpa membuka shift. Selain fitur karyawan, admin mengelola menu, promo, merchant, akun karyawan, dan laporan keuangan.

Role disimpan di field `users.role`: `admin` atau `karyawan`.

## 4. Alur request masuk

Setiap request `/api/*` melewati middleware berikut:

1. `ForceJsonResponse` memastikan response berbentuk JSON.
2. `DemoModeHeader` menambahkan header `X-Demo-Mode`.
3. Rate limit:
   - API umum: 60 request per menit
   - Buat order: 5 request per menit
   - Pembayaran: 30 request per menit
   - Chatbot: 10 request per menit
4. Untuk `POST /api/orders`, middleware `idempotency` membaca header `X-Idempotency-Key` agar order yang sama tidak dibuat dua kali.
5. Endpoint dashboard memakai `auth:api`. Token JWT wajib ada.
6. Sebagian endpoint dashboard memakai `shift.active`. Karyawan harus memegang shift yang sedang terbuka. Admin dikecualikan.
7. Endpoint khusus admin memakai `role:admin`.

Jika validasi gagal, backend mengembalikan 422. Jika token salah, 401. Jika role atau shift tidak sesuai, 403.

## 5. Alur pelanggan

### 5.1 Buka menu dan meja

1. Pelanggan scan QR meja, misalnya `A12`, atau QR Take Away `TAKEAWAY`.
2. FE memanggil `GET /api/tables/{code}` untuk memastikan meja aktif.
3. FE memanggil `GET /api/menu` untuk daftar menu yang tersedia.
4. Detail menu, porsi, addon, dan level pedas diambil dari `GET /api/menu/{slug}`.

Kode meja unik. `TAKEAWAY` selalu dianggap valid untuk mode ambil pulang.

### 5.2 Buat pesanan

Endpoint: `POST /api/orders`

Alur di backend:

1. `CreateOrderRequest` memvalidasi item, jumlah, meja, dan nama pemesan.
2. Jika `table_code` adalah `TAKEAWAY`, backend mengubahnya menjadi `delivery_type = take_away` dan mewajibkan `customer_name`.
3. Jika header `X-Idempotency-Key` sudah pernah dipakai, backend mengembalikan order lama, bukan membuat order baru.
4. `OrderService` mengambil harga dari database. Harga dari FE tidak dipakai sebagai sumber kebenaran.
5. `PricingService` menghitung:
   - harga satuan = harga dasar + surcharge porsi + addon
   - subtotal = jumlah semua item
   - pajak = 10% dari (subtotal - diskon + biaya layanan)
   - total = subtotal - diskon + biaya layanan + pajak
6. Biaya layanan default Rp 3.000. Pajak default 10%.
7. Jika ada kode promo, `PromoService` mengecek kode aktif dan syaratnya, lalu menghitung diskon.
8. Stok dipotong secara atomik. Update hanya berhasil jika stok masih cukup, supaya dua pesanan bersamaan tidak menjual stok yang sama.
9. Order disimpan dengan status:
   - `payment_status = pending`
   - `preparation_status = received`
10. Nomor order dibuat dengan pola `MJK-{total}-{2 huruf}`, contoh `MJK-67100-JO`.
11. Jika ada shift yang sedang terbuka, order dikaitkan ke shift itu.
12. Backend mencatat audit `order_created`.

Pesanan dine-in wajib punya meja. Pesanan Take Away tidak memakai meja.

### 5.3 Bayar

Endpoint: `POST /api/payments/{orderNumber}`

Metode yang diterima: `qris`, `bank_transfer`, `e_wallet`, `midtrans`, `cashier`.

Alur:

1. Backend mencari order.
2. Jika sudah lunas, pembayaran ditolak.
3. Jika masih ada pembayaran pending yang belum kedaluwarsa, backend mengembalikan pembayaran itu, kecuali kasir mengganti metode atau channel QRIS/VA perlu dibuat ulang.
4. Pembayaran kasir hanya membuat tagihan pending. Kasir menandai lunas dari dashboard.
5. Jika Midtrans aktif:
   - channel `qris` atau `va` memakai charge langsung, jadi QR atau nomor VA bisa ditampilkan di halaman
   - tanpa channel, backend membuat transaksi Snap
6. Jika Midtrans belum dikonfigurasi, backend membuat pembayaran demo dengan QR dummy.
7. Pembayaran online punya batas waktu, default 15 menit.

Status lunas bisa masuk lewat tiga jalur:

1. Webhook Midtrans ke `POST /api/midtrans/notification`. Signature dicek. URL ini harus publik.
2. Polling pelanggan ke `GET /api/orders/{orderNumber}` atau `GET /api/payments/{orderNumber}/status`. Backend menarik status terbaru dari Midtrans. `?fresh=1` memaksa sinkron.
3. Kasir menandai lunas manual lewat `PATCH /api/admin/orders/{orderNumber}/payment`.

Mode demo juga menyediakan `POST /api/payments/{orderNumber}/simulate` untuk simulasi bayar, gagal, atau expired.

### 5.4 Setelah bayar

1. FE pelanggan polling detail order.
2. Dashboard melihat pesanan masuk.
3. Status dapur bergerak: `received` -> `preparing` -> `ready` -> `completed`.
4. Pelanggan bisa memberi rating menu lewat `POST /api/menu/{id}/rate`.

## 6. Alur dashboard

### 6.1 Login

1. Dashboard mengirim email dan password ke `POST /api/admin/auth/login`.
2. Backend mengecek user di MongoDB.
3. Jika cocok, backend menerbitkan JWT.
4. Dashboard menyimpan token dan mengirimnya di request berikutnya.
5. `GET /api/admin/auth/me` mengembalikan profil user yang sedang login.
6. `POST /api/admin/auth/logout` membatalkan token aktif.

Akun nonaktif tidak bisa memakai dashboard.

### 6.2 Shift kasir

Hanya satu shift yang boleh berstatus `open`.

1. Karyawan membuka shift dengan modal awal: `POST /api/admin/shifts/open`.
2. Selama shift terbuka, order dan pembayaran lunas dikaitkan ke shift itu.
3. Kas bisa dicatat masuk atau keluar: `POST /api/admin/shifts/cash-movements`.
4. Saat tutup shift, backend menghitung:
   - penjualan tunai
   - kas masuk dan kas keluar
   - kas yang seharusnya ada di laci
   - selisih jika kas fisik tidak sama
5. Jika masih ada pesanan pending, pesanan itu bisa dibawa ke shift berikutnya.

Admin boleh membuka dashboard tanpa shift. Karyawan yang belum memegang shift aktif mendapat error `SHIFT_REQUIRED`.

### 6.3 Kerja operasional

Setelah login, dan setelah shift untuk karyawan, dashboard bisa:

- melihat statistik
- melihat dan mencari pesanan
- mengubah status dapur
- menandai lunas pembayaran kasir
- membatalkan pesanan yang belum lunas
- melihat stok dan daftar menu
- mengelola meja
- membuka atau menutup toko

Pembatalan pesanan mengembalikan stok dan menandai payment pending menjadi `cancelled`. Pesanan yang sudah lunas tidak bisa dibatalkan dari alur ini.

### 6.4 Khusus admin

Hanya role `admin` yang bisa:

- melihat dan mengekspor laporan harian serta bulanan
- menambah, mengubah, menonaktifkan, dan menghapus menu
- upload foto menu ke Cloudinary
- mengelola promo
- mengelola merchant
- mengelola akun karyawan

## 7. Data yang disimpan

MongoDB tidak memakai tabel SQL. Data disimpan sebagai collection. ID dibuat berurutan lewat collection `counters`.

| Collection | Isi |
|---|---|
| `users` | Akun admin dan karyawan |
| `merchants` | Data merchant |
| `menu_items` | Menu, harga, stok, status tersedia |
| `menu_portions` | Pilihan porsi dan tambahan harga |
| `menu_addons` | Pelengkap menu |
| `spice_levels` | Level pedas |
| `tables` | Meja dan kode QR |
| `orders` | Pesanan, total, status bayar, status dapur |
| `order_items` | Item di dalam pesanan |
| `order_item_addons` | Addon yang dipilih pada item |
| `payments` | Tagihan, metode, status, data Midtrans |
| `promo_codes` | Kode promo |
| `shifts` | Shift kasir |
| `cash_movements` | Kas masuk dan kas keluar |
| `menu_ratings` / `menu_reviews` | Rating dan ulasan |
| `order_audit_logs` | Jejak perubahan order |
| `cache`, `sessions`, `jobs` | Cache, session, dan antrian Laravel |

Status penting:

- Pembayaran order: `pending`, `paid`, `expired`, `cancelled`
- Dapur: `received`, `preparing`, `ready`, `completed`
- Shift: `open`, `closed`
- Tipe pesanan: `dine_in`, `take_away`

## 8. Layanan luar

```
Pelanggan / Dashboard
        |
        v
   Backend Laravel
        |
        +--> MongoDB Atlas atau MongoDB lokal
        +--> Midtrans, jika server key diisi
        +--> Cloudinary, saat admin upload foto
        +--> Groq, saat pelanggan memakai chatbot
```

Jika Midtrans tidak dikonfigurasi, pembayaran online tetap bisa dicoba dalam mode demo. Jika Groq atau Cloudinary belum diisi, fitur chat atau upload foto akan menolak request dengan pesan konfigurasi belum lengkap.

## 9. Dokumentasi dan tes

- Halaman tes interaktif: `/api/docs`
- Spesifikasi YAML: `/api/docs.yaml`
- Spesifikasi JSON: `/api/docs.json`
- Health check hosting: `/up`

Tes otomatis dijalankan dari folder `backend/`:

```
php artisan test
```

## 10. Alur saat backend dinyalakan di Railway

1. Docker membangun image PHP dan memasang ekstensi MongoDB.
2. Saat container start, Laravel cache config.
3. Migrasi dijalankan untuk membuat collection dan index.
4. Jika `SEED_ON_DEPLOY=true`, data awal diisi.
5. Server PHP jalan di port Railway.
6. Railway mengecek `/up` untuk memastikan aplikasi hidup.

Frontend pelanggan dan dashboard tidak berada di dalam backend. Keduanya memanggil API ini lewat HTTP.
