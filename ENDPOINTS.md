# Daftar Endpoint MejaKu (Laravel) + Alur

Sumber: `backend/routes/api.php`. Base URL `http://localhost:8001` (`php artisan serve --port=8001`).
Database: MongoDB (`mejaku_db`), ID dokumen tetap integer auto-increment (collection `counters`).
Auth dashboard: JWT Bearer (`POST /api/admin/auth/login` → pakai token di header `Authorization`).
Role: `admin` (semua fitur) dan `karyawan` (tanpa kelola menu/promo/merchant/akun) — lihat bagian 9.
- Docs interaktif: `GET /api/docs` (Swagger UI), `GET /api/docs.yaml`, `GET /api/docs.json`.

## 0. Alur Sistem

### 0.1 Arsitektur umum

```mermaid
flowchart LR
  C[Customer<br/>FE Vue #/pesan/:kodeMeja] -->|REST JSON| API[Laravel API<br/>routes/api.php]
  K[Kasir/Admin<br/>FE Vue #/orders #/payments] -->|JWT Bearer| API
  API -->|update stok atomik<br/>hitung server-side| DB[(MongoDB<br/>orders, payments, shifts,<br/>menu_items, tables)]
  API -->|charge / snap / sync| MT[Midtrans<br/>Core API + Snap]
  MT -.->|webhook SHA512| API
  API -->|promo validate| PR[PromoService]
  API -->|menu chatbot| G[Groq AI]
  API -->|upload image| CL[Cloudinary]
```

Lokasi kode: `backend/routes/api.php`, `backend/app/Services/OrderService.php`,
`backend/app/Services/PaymentService.php`, `backend/app/Services/MidtransService.php`.

### 0.2 Order — buat pesanan (`POST /api/orders`)

```mermaid
sequenceDiagram
  participant FE as Customer FE
  participant API as OrderController + OrderService
  participant DB as MongoDB
  FE->>API: POST /api/orders {table_code | "TAKEAWAY", customer_name, items[], promo_code}<br/>+ header X-Idempotency-Key
  API->>API: throttle:create-order + IdempotencyMiddleware
  API->>DB: find menu_items
  API->>API: PricingService.hitung porsi/addon → subtotal
  API->>API: PromoService.validateAndCalculate → discount
  API->>DB: decrement stock WHERE stock >= qty (atomik per menu)
  API->>DB: INSERT orders (pending/received) + order_items<br/>(gagal → stok dikembalikan)
  API-->>FE: 201 {order_number} / 200 bila key sudah dipakai / 422 stok kurang
```

Aturan: harga selalu dihitung ulang server-side. MongoDB lokal (standalone) tidak
mendukung transaksi, jadi stok dipotong dengan update bersyarat `stock >= qty`
(anti-oversell) dan dikembalikan bila langkah berikutnya gagal. `order_number`
format `MJK-{total}-{2 huruf acak}`.

### 0.3 Pembayaran — tiga cabang (`POST /api/payments/{orderNumber}`)

```mermaid
flowchart TD
  P[POST /api/payments] --> E{Cek payment pending?}
  E -- ada & method=cashier --> K[convertToCashier: pending lokal,<br/>tanpa Midtrans]
  E -- ada & channel beda / belum di-charge --> CH[chargeExisting via Midtrans Core API]
  E -- tidak ada --> N{method?}
  N -- cashier --> K
  N -- qris/bank_transfer + channel=qris/va --> D[chargeDirect: QR string / nomor VA<br/>tampil langsung di modal]
  N -- tanpa channel --> S[createSnapTransaction: snap_token + popup]
  D --> DB[(payments.midtrans_order_id)]
  CH --> DB
  S --> DB
```

- `channel: qris` → `payment_type=qris`, `qr_data` diisi `qr_string`.
- `channel: va` + `bank: bca/bri/bni/permata` → `va_number` + `va_bank`.
- Tanpa channel → Snap popup (semua metode).
- `cashier` → `payment_type=cashier`, `expires_at=null`, dilunasi manual admin.
- Payment ganda tidak dibuat: pending yang masih hidup dikembalikan (`is_existing: true`).

### 0.4 Sinkron status Midtrans — tanpa webhook pun lunas

```mermaid
flowchart LR
  B[Customer bayar di QRIS/m-Banking] --> M[Midtrans]
  M -.->|butuh URL publik| W[POST /midtrans/notification<br/>verifikasi SHA512]
  W --> DB[(orders.payment_status<br/>payments.status)]
  C[Polling FE 5 dtk<br/>GET /orders/:nomor<br/>GET /payments/:nomor/status] -->|syncOrderNow / checkStatus| M
  A[Admin buka list<br/>GET /admin/orders] -->|syncStalePending >60 dtk| M
  T[Tombol Cek Pembayaran<br/>?fresh=1] -->|sync paksa| M
  M -->|settlement/capture| L[paid → preparation received→preparing]
  M -->|expire| X[expired]
  M -->|cancel/deny| F[failed]
```

Mapping: `capture+accept/settlement → paid`, `pending → pending`,
`expire → expired`, `cancel/deny/refund → failed`. Saat `paid`,
`preparation_status: received → preparing` otomatis.

### 0.5 Dapur & kasir — status ganda

```
payment_status:     pending → paid | expired | failed | cancelled
preparation_status: received → preparing → ready → completed
```

- Customer lunas → dapur otomatis `preparing`.
- Admin/kasir: `PATCH /admin/orders/{nomor}/preparation` (maju dapur),
  `PATCH .../payment` (tandai lunas tunai → buat record kasir bila belum ada),
  `POST .../cancel` (batal + `increment` stok kembali; 422 bila sudah `paid`).
- Throttle: `create-order` 5/mnt, `payment` 10/mnt, `chatbot` 10/mnt.

### 0.6 Admin & pendukung

- Auth: `POST /admin/auth/login` → JWT Bearer → `auth:api` untuk semua
  `/api/admin/*`. `logout` = blacklist token.
- Katalog: menu (porsi/addon = replace penuh, `image: null` hapus foto,
  `DELETE` soft / `?force=1` permanen), merchant single (tolak 409 bila sudah
  ada 1), meja (`code` uppercase, tolak 409 bila ada order aktif), promo
  (percentage 1–100, order simpan snapshot kode).
- Upload: `POST /admin/menu/upload-image` (multipart → Cloudinary → `{url, public_id}`).
- Chat: `POST /api/chat` + `/chat/stream` (SSE) via `ChatbotService` → Groq,
  503 bila key kosong.
- Rating: `POST /api/menu/{id}/rate` (+ `order_number` opsional; bila diisi
  order harus lunas & berisi menu itu, kalau tidak 422).

## 1. Publik — Menu & Merchant (7)

| Method & Path | Alur / Keterangan |
|---|---|
| `GET /api/menu` | Daftar menu `is_available` + merchant, rating, image |
| `GET /api/menu/{slug}` | Detail: porsi, addon, flag pedas, semua level pedas, 5 ulasan terbaru |
| `POST /api/menu/{id}/rate` | Nilai 1–5. Jika sertakan `order_number`, order harus lunas & berisi menu itu, kalau tidak → 422 |
| `GET /api/menu/{id}/reviews` | Ulasan + paginasi |
| `GET /api/merchants/{id}` | Info merchant + menu ringkas |
| `GET /api/spice-levels` | Daftar level pedas global |
| `GET /api/admin/menu/upload-image` | — (admin, lihat bagian 8) |

## 2. Meja (2)

| Method & Path | Alur / Keterangan |
|---|---|
| `GET /api/tables` | Meja aktif (untuk dropdown kasir) |
| `GET /api/tables/{code}` | Validasi QR → 200 valid / 404 kode salah atau nonaktif. Kode khusus `TAKEAWAY` → `{code: "TAKEAWAY", is_take_away: true}` |

## 3. Order / Pesanan (3)

| Method & Path | Alur / Keterangan |
|---|---|
| `POST /api/orders` | Header opsional `X-Idempotency-Key`. Hitung harga server-side, tolak bila stok kurang/menu nonaktif, potong stok atomik anti-oversell. 200 bila idempotency key sudah pernah dipakai. **Take Away:** `table_code: "TAKEAWAY"` (atau `delivery_type: take_away`) tanpa meja, `customer_name` wajib (422 bila kosong) |
| `GET /api/orders/{orderNumber}` | Detail + item + payment. Auto-sinkron Midtrans bila ada `midtrans_order_id`; `?fresh=1` memaksa sinkron (lewati throttle 30 dtk) |
| `PATCH /api/orders/{orderNumber}/status` 🔒 | Update status dapur (admin). `received→preparing→ready→completed` |

## 4. Pembayaran (5)

| Method & Path | Alur / Keterangan |
|---|---|
| `POST /api/payments/{orderNumber}` | Buat tagihan. `method`: `qris`/`bank_transfer`/`e_wallet`/`midtrans` (Snap) /`cashier`. `channel: qris/va` + `bank` untuk charge langsung (QR string / nomor VA tampil di modal). Tanpa channel → Snap popup |
| `GET /api/payments/{orderNumber}/status` | Cek status + sinkron Midtrans langsung (tanpa throttle). Dipakai tombol "Cek Pembayaran" |
| `POST /api/payments/{orderNumber}/simulate` | Simulasi `pay/fail/expire`. 403 bila bukan mode demo |
| `GET /api/payments/finish` | Landing pasca-Snap |
| `POST /api/midtrans/notification` | Webhook (verifikasi SHA512). Butuh URL publik — localhost tidak terjangkau Midtrans |

## 5. Promo & Chat (4)

| Method & Path | Alur / Keterangan |
|---|---|
| `GET /api/promos` | Promo aktif |
| `POST /api/promo/validate` | `{code, subtotal}` → `{valid, discount}` |
| `POST /api/chat` | Chatbot Groq (10/mnt). 503 bila key kosong |
| `POST /api/chat/stream` | SSE streaming |

## 6. Admin Auth (3) 🔒 = JWT

| Method & Path | Alur / Keterangan |
|---|---|
| `POST /api/admin/auth/login` | Email+password → `{user, token, token_type: Bearer, expires_in}`. Token lama Sanctum tidak berlaku |
| `POST /api/admin/auth/logout` | Blacklist JWT aktif (token langsung mati) |
| `GET /api/admin/auth/me` | Profil admin |

## 7. Admin Order (5) 🔒

| Method & Path | Alur / Keterangan |
|---|---|
| `GET /api/admin/orders` | Filter `payment_status/preparation_status/delivery_type/search/table_code/sort` (`table_code=TAKEAWAY` = semua Take Away; `search` juga mencari nama pelanggan). Sinkronkan pending basi (>60 dtk) dulu |
| `GET /api/admin/orders/{orderNumber}` | Detail + `?fresh=1` paksa sinkron |
| `PATCH .../preparation` | Status dapur |
| `PATCH .../payment` | Tandai lunas manual = uang tunai di laci (metode jadi `cashier` walau pelanggan sempat memilih QRIS). **Wajib ada shift aktif** → 422 `code: NO_ACTIVE_SHIFT`. `received`→`preparing` otomatis |
| `POST .../cancel` | Batal + kembalikan stok. 422 bila sudah lunas |

## 8. Admin Katalog (25) 🔒

**Meja (6):** `GET+POST /admin/tables`, `GET+PUT+DELETE /admin/tables/{id}` (tolak 409 bila ada order aktif), `PATCH /admin/tables/{id}/toggle`. Kode selalu uppercase.

**Promo (5):** `GET+POST /admin/promos` (percentage 1–100), `GET+PUT+DELETE /admin/promos/{id}` (hard delete; order menyimpan snapshot kode).

**Menu (7):** `GET+POST /admin/menu` (merchant otomatis = satu-satunya; `merchant_id` dikirim pun diabaikan), `POST /admin/menu/upload-image` (multipart → Cloudinary, balas `{url, public_id}`), `GET+PUT+DELETE /admin/menu/{id}` (kirim portions/addons = replace penuh; hapus foto = kirim `image: null`; DELETE = soft, `?force=1` permanen), `PATCH /admin/menu/{id}/toggle`.

**Merchant (5):** `GET+POST /admin/merchants` (tolak 409 bila sudah ada 1 — konsep single merchant), `GET+PUT+DELETE /admin/merchants/{id}` (tolak hapus merchant terakhir / yang masih punya menu tanpa `?force=1`).

**Lainnya (4):** `GET /admin/stats` (`?date=` untuk grafik), `GET+PUT /admin/store/status` (buka/tutup toko), `GET /api/admin/payments` (rekap + ringkasan lunas).

Menu punya field `category`: `makanan-utama`, `sate-bakaran`, `hidangan-berkuah`,
`kudapan-snack`, `minuman-dessert` (sama dengan tab kategori FE pelanggan).

## 9. Role, Akun Karyawan, Shift & Laporan 🔒

**Hak akses.** Semua `/api/admin/*` butuh JWT. Khusus `role:admin` (karyawan → 403):
laporan keuangan `/admin/reports/*`, `POST/PUT/PATCH/DELETE /admin/menu*` (baca menu
tetap boleh untuk halaman Stok), semua `/admin/promos*`, `POST/PUT/DELETE /admin/merchants*`,
semua `/admin/users*`. Akun nonaktif tidak bisa login dan tokennya langsung tidak berlaku.

**Wajib shift (karyawan).** Selain `auth/*`, `shifts/current`, dan `shifts/open`, semua
endpoint dashboard menolak karyawan yang tidak memegang shift aktif → 403
`code: SHIFT_REQUIRED` (juga bila shift masih dipegang karyawan lain). Admin bebas.

**Data per karyawan.** Pesanan dicap `shift_id` shift yang aktif saat pesanan masuk.
Karyawan hanya melihat pesanan/pembayaran/statistik shift-nya sendiri (pesanan shift
lain → 404). Saat shift baru dibuka, pesanan yang belum tuntas (belum lunas, atau lunas
tapi belum `completed`) diteruskan ke shift baru (`carried_over_from`); penjualan yang
sudah lunas tetap milik shift asalnya.

| Method & Path | Alur / Keterangan |
|---|---|
| `GET /api/admin/users` | (admin) Daftar akun, filter `?role=` |
| `POST /api/admin/users` | (admin) `{name, email, password, role?}` — default `karyawan` |
| `PUT /api/admin/users/{id}` | (admin) Ubah nama/email/role/`is_active`, password opsional. Tidak bisa menurunkan role / menonaktifkan diri sendiri (422) |
| `DELETE /api/admin/users/{id}` | (admin) 409 bila akun punya riwayat shift — nonaktifkan saja |
| `GET /api/admin/shifts/current` | Shift aktif + penjualan live (`null` bila tidak ada) |
| `POST /api/admin/shifts/open` | `{opening_cash, note?}` — 422 bila masih ada shift lain terbuka (hanya 1 shift aktif) |
| `POST /api/admin/shifts/close` | `{closing_cash, difference_reason?, note?}` — pemilik shift atau admin (tutup paksa). `cash_difference = closing_cash − (opening_cash + penjualan tunai + kas masuk − kas keluar)`. **`difference_reason` wajib bila selisih ≠ 0** (422). Snapshot penjualan disimpan |
| `POST /api/admin/shifts/cash-movements` | `{type: in\|out, amount, reason}` — kas masuk/keluar laci shift aktif (mis. beli es batu, tambah uang kembalian) |
| `GET /api/admin/shifts` | Riwayat shift, filter `?date=&month=&user_id=`. Karyawan hanya shift miliknya |
| `GET /api/admin/shifts/{id}` | Detail shift: ringkasan, pesanan ditangani (lanjutan/diteruskan), transaksi lunas, kas masuk/keluar, menu terlaris. Karyawan hanya shift miliknya (lainnya 404) |
| `GET /api/admin/employee-report?month=Y-m&user_id=` | **Laporan Karyawan**: rekap shift satu karyawan sebulan (total penjualan, tunai, pesanan, pembatalan, total selisih) + daftar shift. Karyawan selalu laporannya sendiri; admin boleh pilih `user_id` |
| `POST /api/admin/orders/{nomor}/cancel` | `{reason?}` — pembatalan dicatat (`cancelled_at`, `cancelled_by_name`, `cancel_reason`) untuk laporan |
| `GET /api/admin/reports/daily?date=Y-m-d` | (admin) **Laporan Keuangan POS**: ringkasan penjualan (kotor, diskon, bersih, layanan, pajak, total, item terjual, batal, belum bayar), rekonsiliasi kas laci (modal, tunai, kas masuk/keluar, seharusnya, fisik, selisih) total & per shift + alasan, di luar shift, per karyawan, per metode, per jenis, per kategori, per jam, menu terlaris, daftar kas masuk/keluar, daftar pembatalan |
| `GET /api/admin/reports/monthly?month=Y-m` | (admin) Sama seperti harian untuk sebulan + rekap per tanggal (shift, trx, kotor, diskon, diterima, tunai, non-tunai, modal, selisih) |
| `GET /api/admin/reports/{daily\|monthly}/export` | (admin) CSV untuk Excel (UTF-8 BOM, pemisah `;`) berisi semua bagian di atas |

```mermaid
flowchart LR
  O[Karyawan 1<br/>Buka Shift + modal awal] --> S1[Shift 1 aktif<br/>penjualan mulai Rp 0]
  S1 -->|Payment jadi paid<br/>kasir / QRIS / Midtrans| S1
  S1 --> C[Tutup Shift<br/>uang fisik → selisih kas<br/>snapshot disimpan]
  C --> O2[Karyawan 2<br/>Buka Shift] --> S2[Shift 2 mulai Rp 0]
  S1 & S2 --> D[Laporan harian<br/>= semua shift + di luar shift]
  D --> M[Laporan bulanan<br/>= rangkuman harian]
```

Pencatatan ke shift terjadi di satu titik: saat `Payment.status` berubah menjadi
`paid` (model event), payment dicap `shift_id` shift aktif + `processed_by` kasir
(null bila dibayar online). Tanpa shift aktif → "Di luar shift". Laporan dihitung
live dari payment lunas berdasarkan `paid_at` (zona waktu `Asia/Jakarta`).

## Alur ujung-ke-ujung (customer)
1. Scan QR → `GET /api/tables/{code}` → 2. `GET /api/menu` → pilih porsi/addon → 3. `POST /api/orders` (201 + `order_number`) → 4. `POST /api/payments/{nomor}` (`channel: qris/va` atau Snap) → 5. Bayar → 6. `GET /api/payments/{nomor}/status` sampai `paid` → 7. Dapur: `PATCH .../preparation` → `ready` → `completed`. Nilai: `POST /api/menu/{id}/rate` (+ `order_number` lunas).

Take Away: scan QR `/pesan/TAKEAWAY` → sama seperti di atas, tapi isi nama pemesan di checkout (dipanggil di kasir saat siap).

## Alur kasir (karyawan/admin)
Login → **wajib** Buka Shift (modal awal) → `GET /admin/orders` (hanya pesanan shift sendiri + lanjutan) → Bayar (QRIS/VA/Snap) atau Tandai Lunas → Mulai Siapkan → Siap → Selesai. Batal via `POST .../cancel` dengan alasan (stok kembali). Kas masuk/keluar dicatat selama shift. Akhir shift → Tutup Shift (hitung uang fisik, alasan wajib bila selisih) → karyawan berikutnya Buka Shift. Karyawan melihat Laporan Karyawan miliknya; admin melihat Laporan Keuangan gabungan.
