# CUSTOM_IRGI — Catatan Pengembangan Kustom

Dokumen ini mencatat perubahan kustom pada AureusERP: tujuan, perilaku sebelum/sesudah, file terdampak, dan cara pengujian. Setiap task diberi nomor urut.

---

## 1. ERP-57 — Peringatan saat mengganti Bill of Material di Manufacturing Order

**Modul:** Manufacturing → Operations → Manufacturing Orders (form Create / Edit, status Draft)
**Tanggal:** 2026-12-14

### 1.1 Latar belakang

Istilah:
- **Manufacturing Order (MO)**: perintah produksi, misalnya "buat 1 Meja".
- **Bill of Material (BoM)**: resep produksi, yaitu daftar bahan dan langkah kerja. Satu produk bisa punya lebih dari satu BoM.

Saat BoM dipilih di form MO, sistem mengisi tab **Components** (bahan) dan **Work Orders** (langkah kerja) secara otomatis dari resep. User boleh mengedit isi kedua tab itu.

### 1.2 Masalah

Fungsi `applyBillOfMaterialDefaults()` langsung menimpa tab **Components** dan **Work Orders** begitu field **Bill of Material** diganti. Akibatnya semua bahan yang sudah diedit user hilang tanpa peringatan.

### 1.3 Tujuan

Melindungi editan user dari kehilangan data karena salah klik. Bahan dan Work Order baru diisi ulang **hanya setelah user mengonfirmasi**.

### 1.4 Before / After

| | Before | After |
|---|---|---|
| Ganti BoM saat tab Components/Work Orders sudah terisi | Tab langsung ditimpa resep baru, editan hilang | Muncul dialog peringatan; resep **belum** berganti |
| Pilih **Continue** di dialog | — | BoM berganti, tab diisi ulang dari resep baru |
| Pilih **Cancel** di dialog | — | BoM kembali ke resep semula, editan tetap utuh |
| Ganti BoM saat kedua tab kosong / memilih BoM pertama kali | Tab diisi dari resep | Sama seperti sebelumnya (tanpa dialog) |
| MO selain status Draft | Field BoM terkunci | Sama (tidak berubah) |

Tampilan dialog:

> ⚠️ **Change Bill of Material?**
> Components and Work Orders you have edited will be refilled from the new Bill of Material.
> [Cancel] [Continue]

Tidak ada menu baru, tidak ada perubahan database atau migrasi.

### 1.5 Cara kerja (teknis)

Semua perubahan ada di field `Select::make('bill_of_material_id')` pada `ManufacturingOrderForm`:

1. **`afterStateUpdated`** sekarang menerima `$component` dan `$old`. Jika BoM lama terisi, nilainya berubah, dan `rawMaterialMoves` atau `workOrders` tidak kosong:
   - nilai field dikembalikan ke BoM lama (`$set('bill_of_material_id', $old)`), sehingga tab belum tersentuh;
   - modal konfirmasi dibuka lewat `mountAction('confirmBillOfMaterialChange', ['bill_of_material_id' => $state], ['schemaComponent' => $component->getKey()])`.

   Jika syarat itu tidak terpenuhi, perilaku lama dijalankan (`applyBillOfMaterialDefaults()`).
2. **`registerActions([...])`** menambahkan action `confirmBillOfMaterialChange` (modal konfirmasi warna warning). Saat **Continue** ditekan, BoM baru di-set lalu `applyBillOfMaterialDefaults()` dipanggil. **Cancel** tidak butuh kode tambahan karena nilai sudah dikembalikan di langkah 1.

Pola ini mengikuti pola yang sudah ada di `plugins/webkul/crm/src/Filament/Concerns/ConfirmsTeamMoves.php`.

### 1.6 File terdampak

| No | File | Perubahan |
|---|---|---|
| 1 | `plugins/webkul/manufacturing/src/Filament/Clusters/Operations/Resources/ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` | Field `bill_of_material_id`: tambah `registerActions()` (action konfirmasi) dan ubah `afterStateUpdated()` |
| 2 | `plugins/webkul/manufacturing/resources/lang/en/filament/clusters/operations/resources/manufacturing-order.php` | Key baru `form.sections.general.bill-of-material-change.{heading,description,submit}` |
| 3 | `plugins/webkul/manufacturing/resources/lang/ar/.../manufacturing-order.php` | Key yang sama (Arab) |
| 4 | `plugins/webkul/manufacturing/resources/lang/es/.../manufacturing-order.php` | Key yang sama (Spanyol) |
| 5 | `plugins/webkul/manufacturing/resources/lang/fr/.../manufacturing-order.php` | Key yang sama (Prancis) |
| 6 | `plugins/webkul/manufacturing/resources/lang/pt_BR/.../manufacturing-order.php` | Key yang sama (Portugis Brasil) |
| 7 | `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderBillOfMaterialChangeTest.php` | **Baru**: 4 test otomatis |

### 1.7 Pengujian otomatis

```bash
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderBillOfMaterialChangeTest.php
```

Hasil terakhir: **4 passed (19 assertions)**.

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| 1 | Edit komponen lalu ganti BoM | Dialog muncul, BoM dan editan belum berubah |
| 2 | Klik Continue | BoM berganti, komponen sesuai resep baru |
| 3 | Klik Cancel | BoM tetap yang lama, editan utuh |
| 4 | Tab kosong lalu ganti BoM | Tanpa dialog, BoM langsung berganti |

> ⚠️ **PENTING sebelum menjalankan test:** helper test bawaan (`TestBootstrapHelper::ensureERPInstalled()`) menjalankan `migrate:fresh` di database yang dipakai test. Tanpa database test terpisah, **database dev akan terhapus**. Buat `.env.testing` (sudah ada di `.gitignore`) berisi salinan `.env` dengan:
> ```
> APP_ENV=testing
> DB_DATABASE=aerouserp_test
> ```
> lalu buat database kosong `aerouserp_test`. Cek dengan:
> ```bash
> APP_ENV=testing php artisan tinker --execute="echo config('database.connections.mysql.database');"
> ```
> Output harus `aerouserp_test`.

### 1.8 Pengujian manual

**Persiapan**
1. Login ke `/admin`, lalu install plugin **Manufacturing** dari menu **Plugins**.
2. Buat produk bertipe Goods: `Meja`, `Kayu`, `Paku`.
3. Buka **Manufacturing → Products → Bills of Materials** dan buat 2 resep untuk `Meja`:
   - `RESEP-KAYU`: komponen Kayu, qty 2
   - `RESEP-PAKU`: komponen Paku, qty 5

**Langkah**
1. Buka **Manufacturing → Operations → Manufacturing Orders → New**, lalu pilih Product `Meja`. BoM dan tab Components terisi otomatis.
2. Di tab **Components**, ubah kolom **To Consume** menjadi `99`.
3. Ganti field **Bill of Material** (bagian General) ke resep lainnya. Dialog harus muncul.
4. Klik **Cancel**: BoM kembali ke resep lama dan nilai 99 tetap ada.
5. Ulangi langkah 3, lalu klik **Continue**: BoM berganti dan Components berisi bahan dari resep baru.
6. Hapus semua baris Components, lalu ganti BoM: tidak ada dialog, resep langsung berganti.

### 1.9 Batasan / di luar cakupan

- Mengganti **Product** (yang ikut mengganti BoM) **tidak** memunculkan peringatan.
- Mengubah **Quantity** tetap menghitung ulang bahan dan menimpa editan tanpa peringatan.
- Dialog muncul setiap kali tab terisi, tanpa mengecek apakah isinya benar-benar diedit. Ini disengaja karena perbandingan isi rapuh (key baris UUID, field tampilan).

Kandidat pengembangan berikutnya: tambahkan peringatan yang sama untuk perubahan **Quantity**.

---

## 2. ERP-58 — Customer & Destination Country di Manufacturing Order

**Modul:** Sales → Orders (halaman SO) dan Manufacturing → Operations → Manufacturing Orders
**Tanggal:** 2026-12-15

### 2.1 Latar belakang

Bagian produksi yang membuka MO perlu tahu barang itu **untuk customer siapa** dan **dikirim ke negara mana**, misalnya untuk label, packing ekspor, dan prioritas. Sebelumnya MO tidak menyimpan asal pesanannya.

### 2.2 Masalah

- MO tidak punya relasi ke Sales Order (SO).
- **Tidak ada alur SO → MO.** `runManufactureRules()` di `inventories/src/Services/ProcurementRunner.php` kosong, dan route/rule *Manufacture* belum pernah dibuat. Jadi konfirmasi SO tidak pernah menghasilkan MO, dan semua MO dibuat manual.

### 2.3 Keputusan tim

| Pertanyaan | Keputusan |
|---|---|
| Siapa yang memicu produksi | **PPIC**, lewat tombol di halaman SO (bukan otomatis saat SO dikonfirmasi) |
| Satu SO berisi beberapa produk | **Satu MO per produk**. Baris dengan produk yang sama digabung |
| Sumber negara | Negara **alamat utama customer** (`partners_partners.country_id`), bukan delivery address |
| Negara customer diubah setelah MO dibuat | MO **ikut berubah**. Negara tidak disalin (tidak ada snapshot) |

### 2.4 Before / After

| | Before | After |
|---|---|---|
| Halaman SO yang sudah dikonfirmasi | Tidak ada cara membuat MO dari SO | Tombol **Create Manufacturing Orders** |
| Klik tombol | — | MO **Draft** dibuat untuk tiap produk yang punya BoM dan belum punya MO dari SO ini |
| Klik tombol lagi | — | Tidak ada MO ganda. Hanya produk yang baru ditambah yang dibuatkan MO |
| Produk tanpa BoM | — | Dilewati dan disebutkan di notifikasi |
| Bagian **General** MO (di bawah Product) | — | **Customer** (bisa diklik ke Quotation) dan **Destination Country**, hanya-baca |
| MO dibuat manual dari menu Manufacturing | — | Customer & Destination Country kosong (`—`) |
| Quotation (belum dikonfirmasi) | — | Tombol tidak tampil |

MO yang dibuat dari SO:
- **Origin** diisi nomor SO.
- **Operation type** diambil dari BoM. Kalau BoM tidak menentukannya, dipakai tipe Manufacturing milik **warehouse SO**.
- Komponen dan Work Order diisi dari BoM.

### 2.5 Cara kerja (teknis)

1. **Kolom `manufacturing_orders.sale_order_id`.** Kolom ini selalu dibuat. FK ke `sales_orders` (`nullOnDelete`) hanya ditambahkan kalau tabel sales sudah ada. Alasannya, manufacturing tidak bergantung pada sales: kalau Manufacturing dipasang lebih dulu, kolomnya tetap ada sehingga fitur tetap jalan.
2. **Relasi** `Order::saleOrder()`. Customer dibaca dari `saleOrder.partner`, negara dari `saleOrder.partner.country`. Tidak ada kolom tambahan.
3. **`Webkul\Manufacturing\Services\SaleOrderManufacturer::createFor()`** mengelompokkan baris SO per produk, melewati produk yang sudah punya MO (selain Cancel) untuk SO ini, lalu membuat MO dengan pola yang sama seperti `ManufacturingHelper::order()` (finished move, raw moves dari BoM, work order dari operasi BoM). Semuanya berjalan dalam satu transaksi.
4. **Pemilihan BoM default** dipindah dari form ke `BillOfMaterial::defaultIdFor()`, supaya form MO dan service memakai logika yang sama.
5. **`CreateManufacturingOrdersAction`** (plugin sales) tampil hanya jika plugin manufacturing terpasang dan SO berstatus Sales Order. Halaman Order mewarisi halaman Quotation, jadi tombol juga tampil di sana.

### 2.6 File terdampak

| No | File | Perubahan |
|---|---|---|
| 1 | `plugins/webkul/manufacturing/database/migrations/2026_12_15_000001_add_sale_order_id_to_manufacturing_orders_table.php` | **Baru**: kolom `sale_order_id` |
| 2 | `plugins/webkul/manufacturing/src/ManufacturingServiceProvider.php` | Daftarkan migrasi |
| 3 | `plugins/webkul/manufacturing/src/Models/Order.php` | `sale_order_id` di fillable + relasi `saleOrder()` |
| 4 | `plugins/webkul/manufacturing/src/Models/BillOfMaterial.php` | `defaultIdFor()` (dipindah dari form) |
| 5 | `plugins/webkul/manufacturing/src/Services/SaleOrderManufacturer.php` | **Baru**: pembuat MO dari SO |
| 6 | `plugins/webkul/manufacturing/src/Filament/Clusters/Operations/Resources/ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` | Field Customer & Destination Country di halaman Create/Edit, pakai `defaultIdFor()` |
| 6b | `plugins/webkul/manufacturing/src/Filament/Clusters/Operations/Resources/ManufacturingOrderResource/Schemas/ManufacturingOrderInfolist.php` | Field Customer & Destination Country di halaman **View** (halaman yang terbuka saat baris MO diklik) |
| 7 | `plugins/webkul/manufacturing/resources/lang/{en,ar,es,fr,pt_BR}/filament/clusters/operations/resources/manufacturing-order.php` | Key `form.sections.general.fields.{customer,destination-country}` dan `infolist.sections.general.entries.{customer,destination-country}` |
| 8 | `plugins/webkul/sales/src/Filament/Clusters/Orders/Resources/QuotationResource/Actions/CreateManufacturingOrdersAction.php` | **Baru**: tombol di SO |
| 9 | `plugins/webkul/sales/src/Filament/Clusters/Orders/Resources/QuotationResource/Pages/{View,Edit}Quotation.php` | Daftarkan tombol |
| 10 | `plugins/webkul/sales/resources/lang/{en,ar,es,fr,pt_BR}/filament/clusters/orders/resources/quotation/actions/create-manufacturing-orders.php` | **Baru**: label & notifikasi |
| 11 | `plugins/webkul/manufacturing/tests/Feature/Filament/SaleOrderManufacturingTest.php` | **Baru**: 9 test (7 skenario; tampilan dicek di halaman View dan Edit) |

### 2.7 Pengujian otomatis

Jalankan dengan database test terpisah (lihat peringatan di 1.7).

```bash
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/SaleOrderManufacturingTest.php
```

Hasil terakhir: **9 passed**. Regresi: semua test `manufacturing/tests/Feature/Filament` (**13 passed**), `sales/.../QuotationResourceTest.php`, dan `OrderResourceTest.php` lolos (**42 passed**), begitu juga `ManufacturingOrderTest` + `OneStepManufacturingOrderTest`. Diuji dengan dua urutan install plugin (Sales dulu dan Manufacturing dulu).

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| 1 | SO dengan Meja (3 + 2) dan Kursi (4) | 2 MO Draft, Meja qty 5, origin = nomor SO, komponen terisi |
| 2 | Service dijalankan dua kali | Tidak ada MO ganda |
| 3 | Produk tanpa BoM | Dilewati dan dilaporkan |
| 4 | Buka MO dari SO (halaman View dan Edit), lalu negara customer diubah | Customer & negara tampil, negara ikut berubah |
| 5 | MO manual | Customer kosong |
| 6 | Klik tombol di halaman SO | MO terbuat dan notifikasi muncul |
| 7 | Quotation (belum dikonfirmasi) | Tombol tersembunyi |

### 2.8 Pengujian manual

Bagian ini ditulis supaya bisa diikuti siapa pun di tim tanpa membaca kode. Setiap skenario berisi **langkah** dan **hasil yang diharapkan**. Tandai ✅/❌ pada tabel checklist di akhir.

Istilah singkat:
- **Quotation**: penawaran ke customer (belum jadi pesanan).
- **Sales Order (SO)**: quotation yang sudah di-**Confirm** dan menjadi pesanan.
- **Manufacturing Order (MO)**: perintah produksi.
- **Bill of Material (BoM)**: resep produksi (bahan + langkah kerja).

#### A. Persiapan (sekali saja)

| No | Langkah | Cara cek |
|---|---|---|
| A1 | Di terminal proyek, jalankan `php artisan migrate`. | Muncul `DONE` untuk migrasi `add_sale_order_id_to_manufacturing_orders_table`, atau "Nothing to migrate" kalau sudah pernah dijalankan. |
| A2 | Login ke `/admin` sebagai admin. | Dashboard terbuka. |
| A3 | Buka menu **Plugins**. Pastikan **Sales**, **Inventory**, dan **Manufacturing** berstatus terpasang. | Ketiganya tampil sebagai *installed*. |
| A4 | Buka **Contacts**, lalu cari `Tanaka Furniture`. Kalau belum ada, klik **New**, isi **Name** `Tanaka Furniture`, pilih tipe **Company**, isi **Country** `Japan`, lalu **Save**. | Kontak tersimpan dan kolom Country berisi **Japan**. |
| A5 | Pastikan ada produk jadi bertipe **Goods** dengan BoM. Di dev lokal sudah ada **Meja (produk jadi)** dengan BoM *Kayu × 2* dan *Paku × 5*. Kalau belum ada, ikuti persiapan di 1.8. | Buka **Manufacturing → Products → Bills of Materials**. Ada BoM untuk produk tersebut. |
| A6 | (Opsional, untuk skenario C) Siapkan produk Goods **tanpa BoM**, misalnya `Taplak Meja`. | Produk tidak muncul di daftar Bills of Materials. |

> Catatan: MO dari SO memakai BoM **default** produk, yaitu yang pertama ditemukan. Untuk Meja di dev lokal, BoM itu adalah *Kayu × 2*.

#### B. Tombol belum muncul di Quotation

1. Buka **Sales → Orders → Quotations**, lalu klik **New**.
2. Di bagian **General**, isi **Customer** dengan `Tanaka Furniture`.
3. Di tab **Order Line → Products**, klik **Add Product**. Pilih **Meja (produk jadi)** dan isi **Quantity** `5`.
4. (Opsional, skenario C) Klik **Add Product** lagi, lalu tambah baris `Taplak Meja` (produk tanpa BoM) dengan **Quantity** `1`.

   > Satu produk hanya bisa dipilih **sekali** per quotation, karena produk yang sudah dipakai di baris lain tidak bisa dipilih lagi. Penggabungan qty per produk tetap ada di sistem, tetapi hanya teruji lewat test otomatis.
5. Periksa tab **Other Information → Shipping → Warehouse**. Biarkan terisi warehouse default.
6. Klik **Save**.

**Hasil yang diharapkan**
- Quotation tersimpan dengan nomor seperti `SO/00001`. **Catat nomor ini.**
- Di tombol kanan atas **tidak ada** tombol **Create Manufacturing Orders**, karena dokumen masih Quotation.

#### C. Membuat MO dari SO

1. Di halaman quotation tadi, klik **Confirm**.
2. Muncul notifikasi *Quotation confirmed*. Status berubah menjadi **Sales Order**.
3. Sekarang muncul tombol **Create Manufacturing Orders** di kanan atas. Klik tombol itu.
4. Muncul dialog konfirmasi: *"A draft manufacturing order will be created for each product that has a bill of material and no manufacturing order yet."* Klik **Confirm**.

**Hasil yang diharapkan**
- Notifikasi hijau: **"1 manufacturing order(s) created"**. Satu MO untuk Meja.
- Kalau baris `Taplak Meja` ditambahkan: di bawah judul notifikasi tertulis **"Skipped (no bill of material): Taplak Meja"**.

> Confirm SO juga membuat dokumen **Delivery** di Inventory. Itu perilaku bawaan dan tidak terkait fitur ini.

#### D. Memeriksa isi MO

1. Buka **Manufacturing → Operations → Manufacturing Orders**.
2. Cari baris yang kolom **Source**-nya berisi nomor SO dari langkah B (misalnya `SO/00001`). Klik barisnya: halaman **View** MO terbuka.
3. Field yang sama juga harus tampil di halaman **Edit** (tombol **Edit** di kanan atas).

**Hasil yang diharapkan**

| Bagian | Field | Nilai |
|---|---|---|
| Atas | Status | **Draft** |
| General | Product | Meja (produk jadi) |
| General | **Customer** | **Tanaka Furniture**, tampil sebagai link berwarna |
| General | **Destination Country** | **Japan** |
| General | Quantity | **5** |
| General | Bill of Material | BoM default Meja |
| Tab Components | Bahan | Sesuai BoM. Untuk resep *Kayu × 2*: **Kayu 10** (2 × 5) |
| Tab Work Orders | Langkah kerja | Sesuai operasi BoM (boleh kosong kalau BoM tidak punya operasi) |
| Tab Miscellaneous | Source | Nomor SO |

Customer dan Destination Country **tidak bisa diedit** di MO, karena keduanya hanya menampilkan data dari SO.

#### E. Link Customer ke Quotation asal

1. Di MO tadi, klik tulisan **Tanaka Furniture** di field Customer.

**Hasil yang diharapkan:** halaman Sales Order asal (nomor dari langkah B) terbuka dalam mode view.

#### F. Tidak ada MO ganda

1. Kembali ke SO dari langkah B.
2. Klik **Create Manufacturing Orders** lagi, lalu **Confirm**.

**Hasil yang diharapkan**
- Notifikasi kuning: **"No manufacturing order created"**.
- Di daftar Manufacturing Orders tetap hanya **satu** MO dengan Source nomor SO tersebut.

> Kalau MO itu di-**Cancel**, tombol akan membuatkan MO baru untuk produk tersebut. Ini disengaja.

#### G. Negara ikut data customer terbaru

1. Buka **Contacts → Tanaka Furniture**, ubah **Country** menjadi `Singapore`, lalu **Save**.
2. Buka lagi MO dari langkah D (refresh halaman).

**Hasil yang diharapkan:** **Destination Country** berubah menjadi **Singapore**. Setelah selesai, kembalikan Country ke `Japan`.

#### H. MO manual tetap kosong

1. Buka **Manufacturing → Operations → Manufacturing Orders → New**.
2. Pilih Product **Meja (produk jadi)**, lalu **Save**.

**Hasil yang diharapkan:** di bagian General, **Customer** dan **Destination Country** tampil **—**. Source juga kosong.

#### I. Checklist

| No | Skenario | Hasil yang diharapkan | ✅/❌ | Catatan |
|---|---|---|---|---|
| B | Quotation belum di-confirm | Tombol tidak tampil | | |
| C | Klik Create Manufacturing Orders | "1 manufacturing order(s) created", produk tanpa BoM disebut | | |
| D | Isi MO | Draft, Customer Tanaka Furniture, Country Japan, Qty 5, komponen sesuai BoM | | |
| E | Klik Customer | Membuka SO asal | | |
| F | Klik tombol kedua kali | "No manufacturing order created", tidak ada duplikat | | |
| G | Ganti negara customer | Country di MO ikut berubah | | |
| H | MO manual | Customer & Country "—" | | |

Kalau ada hasil yang tidak sesuai, catat nomor SO/MO, screenshot halaman, dan langkah terakhir yang dilakukan.

### 2.9 Batasan / di luar cakupan

- MO **tidak** dibuat otomatis saat SO dikonfirmasi (route/rule Manufacture + `runManufactureRules` belum ada).
- Delivery SO **tidak** menunggu MO selesai. Keduanya belum terhubung secara stok.
- Mengubah qty di SO setelah MO dibuat **tidak** memperbarui MO.
- Kalau Sales dipasang **setelah** Manufacturing, kolom `sale_order_id` tidak punya FK, sehingga SO yang dihapus meninggalkan id lama di MO. Fitur tetap berjalan.
- Customer/Country belum tampil di tabel list MO.

---

## Catatan lingkungan lokal

- `.env.testing` → database test `aerouserp_test` (tidak di-commit).
- `docs/superpowers/plans/localpath.md` → catatan pribadi, dimasukkan ke `.gitignore`.
