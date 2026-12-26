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

> ⚠️ **PENTING sebelum menjalankan test:** helper test bawaan (`TestBootstrapHelper::ensureERPInstalled()`) menjalankan `migrate:fresh` di database yang dipakai test. Sejak ERP-73, test ditolak kalau database-nya sama dengan `.env` atau namanya tidak memuat `test`. Buat `.env.testing` (sudah ada di `.gitignore`) berisi salinan `.env` dengan:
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
| Daftar Manufacturing Orders | Kolom **Source** | Nomor SO |
| Tab Work Orders | Langkah kerja | Sesuai operasi BoM (boleh kosong kalau BoM tidak punya operasi) |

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

- MO dari tombol ini **tidak** terhubung ke delivery SO. Untuk MO otomatis yang terhubung ke delivery, lihat ERP-59 (section 3).
- Mengubah qty di SO setelah MO dibuat **tidak** memperbarui MO.
- Kalau Sales dipasang **setelah** Manufacturing, kolom `sale_order_id` tidak punya FK, sehingga SO yang dihapus meninggalkan id lama di MO. Fitur tetap berjalan.
- Customer/Country belum tampil di tabel list MO.

---

## 3. ERP-59 — MO otomatis dari Sales Order

**Modul:** Sales → Orders (Confirm quotation), Inventory → Products (Routes), Manufacturing → Operations → Manufacturing Orders
**Tanggal:** 2026-12-16

### 3.1 Latar belakang

Briket diproduksi per pesanan (*make-to-order*). Di ERP-58, MO baru dibuat setelah PPIC menekan tombol **Create Manufacturing Orders**. Untuk produk yang memang selalu diproduksi per pesanan, langkah manual itu bisa terlupa. Akibatnya pesanan sudah dikonfirmasi tetapi produksinya belum berjalan.

### 3.2 Masalah

- `ProcurementRunner::runManufactureRules()` (plugin inventories) masih kosong.
- Belum ada rule dengan action **Manufacture**, dan belum ada route yang bisa dipasang di produk untuk menandai "produk ini diproduksi saat dipesan".

### 3.3 Keputusan tim

| Pertanyaan | Keputusan |
|---|---|
| Pemicu | Tombol **Confirm** yang sudah ada di quotation. Tidak ada tombol baru |
| Produk mana | Hanya produk yang dipasangi route **Manufacture** |
| Stok briket sudah ada | MO **tetap** dibuat sebesar qty pesanan (MTO murni, stok diabaikan) |
| Status MO | **Draft** (masih bisa diubah, di-confirm manual oleh PPIC) |
| Approval berjenjang | Belum ada di kode, jadi ditunda ke task terpisah |
| Tombol ERP-58 | Tetap ada, untuk produk tanpa route Manufacture. Tidak membuat MO ganda |
| Ubah file inti inventories | **Tidak**. Diisi lewat binding dari plugin manufacturing |

### 3.4 Before / After

| | Before | After |
|---|---|---|
| Confirm SO berisi produk dengan route **Manufacture** | Hanya delivery yang dibuat (dari stok) | Delivery **Waiting** + MO **Draft** untuk produk itu |
| Confirm SO berisi produk tanpa route Manufacture | Delivery dari stok | Sama (tidak ada MO) |
| Produk ber-route Manufacture tanpa BoM | — | Confirm menampilkan error "No bill of material found to manufacture …" |
| MO selesai (Produce) | — | Delivery SO otomatis menjadi **Ready** |
| Halaman quotation (View/Edit) | — | Field **Manufacturing Orders** berisi nomor MO sebagai link |
| Customer & Destination Country di MO | Hanya MO dari tombol ERP-58 | Juga terisi di MO otomatis |

### 3.5 Cara kerja (teknis)

Alur mengikuti pola Odoo, yaitu MTO + Manufacture dalam satu route:

```
Confirm SO → procurement di lokasi Customer
  → route Manufacture: "WH: Stock → Customers (Manufacture)" (PULL, Make To Order)
      → delivery move WAITING → procurement di WH/Stock
  → route Manufacture: "WH: Production → Stock" (action MANUFACTURE)
      → runManufactureRules() → MO dibuat (Draft), finished move → delivery move
```

1. **Route & rule.** `Manufacturing\Models\Warehouse::createManufactureToOrderRules()` membuat (atau memakai ulang) route **Manufacture** per company (`product_selectable`) dan dua rule per warehouse. Id rule disimpan di kolom yang sudah ada: `manufacture_mto_pull_id` dan `manufacture_pull_id`. Method ini dipanggil saat warehouse dibuat atau plugin di-install. Migrasi `2026_12_16_000001_create_manufacture_route_for_existing_warehouses` menambahkannya ke warehouse yang sudah ada.
2. **Binding.** `ManufacturingServiceProvider::packageRegistered()` mem-bind `Inventory\Services\ProcurementRunner` ke `Manufacturing\Services\ProcurementRunner`, yang meng-override `runManufactureRules()`. File inventories tidak diubah.
3. **Pembuatan MO.** Pembuatan MO di `SaleOrderManufacturer` (ERP-58) dipecah menjadi `createManufacturingOrder()`, yang dipakai bersama oleh tombol dan procurement. Untuk procurement: BoM default produk, `sale_order_id` dari procurement group SO, origin nomor SO, deadline dari SO. Delivery move diberi `created_order_id`, dan finished move MO di-chain ke delivery move. MO **tidak** di-confirm otomatis: tetap Draft supaya qty/BoM/komponen masih bisa diubah, lalu di-confirm manual.
4. **Link di quotation.** `QuotationInfolist::manufacturingOrdersEntry()` dipakai di infolist (View) dan form (Edit). Field hanya tampil kalau plugin manufacturing terpasang dan SO punya MO.

### 3.6 File terdampak

| No | File | Perubahan |
|---|---|---|
| 1 | `plugins/webkul/manufacturing/src/Models/Warehouse.php` | `createManufactureToOrderRules()`, `resolveManufactureRouteId()`, konstanta `MANUFACTURE_ROUTE_NAME` |
| 2 | `plugins/webkul/manufacturing/database/migrations/2026_12_16_000001_create_manufacture_route_for_existing_warehouses.php` | **Baru**: rule untuk warehouse yang sudah ada |
| 3 | `plugins/webkul/manufacturing/src/ManufacturingServiceProvider.php` | Daftarkan migrasi, binding runner, hapus route Manufacture saat uninstall |
| 4 | `plugins/webkul/manufacturing/src/Services/ProcurementRunner.php` | **Baru**: isi `runManufactureRules()` |
| 5 | `plugins/webkul/manufacturing/src/Services/SaleOrderManufacturer.php` | Ekstrak `createManufacturingOrder()` + chain ke delivery |
| 6 | `plugins/webkul/manufacturing/resources/lang/{en,ar,es,fr,pt_BR}/system.php` | Key `procurement.no-bill-of-material` |
| 7 | `plugins/webkul/sales/src/Filament/Clusters/Orders/Resources/QuotationResource/Schemas/QuotationInfolist.php` | Field **Manufacturing Orders** (link) |
| 8 | `plugins/webkul/sales/src/Filament/Clusters/Orders/Resources/QuotationResource/Schemas/QuotationForm.php` | Field yang sama di halaman Edit |
| 9 | `plugins/webkul/sales/resources/lang/{en,ar,es,fr,pt_BR}/filament/clusters/orders/resources/quotation.php` | Key `infolist.section.general.entries.manufacturing-orders` |
| 10 | `plugins/webkul/manufacturing/tests/Feature/SaleOrderAutoManufacturingTest.php` | **Baru**: 6 test |

### 3.7 Pengujian otomatis

Jalankan dengan database test terpisah (lihat peringatan di 1.7).

```bash
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/SaleOrderManufacturingTest.php plugins/webkul/manufacturing/tests/Feature/SaleOrderAutoManufacturingTest.php
```

Hasil terakhir: lihat 3.10.

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| 1 | Confirm SO briket (route Manufacture + BoM), qty 5 | 1 MO Draft, qty 5, origin = nomor SO, customer & negara terisi, komponen 10, delivery Waiting dan ter-chain ke MO |
| 2 | Produce MO (bahan tersedia) | Delivery menjadi Ready (Assigned) |
| 3 | Produk tanpa route Manufacture | Tidak ada MO, delivery biasa |
| 4 | Route Manufacture tanpa BoM | Confirm gagal dengan nama produk di pesan error |
| 5 | Tombol ERP-58 setelah MO otomatis | Tidak ada MO ganda |
| 6 | Halaman View quotation | Nomor MO tampil |

> Catatan: menjalankan file `SaleOrderAutoManufacturingTest.php` **sendirian** kadang gagal saat install DB test (`Failed to open the referenced table 'calendars'`), sebelum kode fitur sempat dijalankan. Jalankan bersama `SaleOrderManufacturingTest.php` seperti perintah di atas.

### 3.8 Pengujian manual

Data contoh di bawah sesuai DB dev lokal: produk **Briket** (Goods, sudah punya BoM dengan bahan **Arang kelapa**) dan customer **Tanaka Furniture** (Country Japan, lihat 2.8 A4). Kalau datanya berbeda, ganti dengan produk Goods lain yang punya BoM.

Lokasi checkbox route produk (dipakai di beberapa skenario):
**Inventory → Products → Products** → klik produk → tombol **Edit** (kanan atas) → scroll ke **section Inventory** (kolom kiri, bukan tab) → kotak **Operations** → checkbox **Routes**. Section ini hanya tampil kalau **Product Type = Goods**. Checkbox tidak tampil di halaman View, hanya di Edit.

#### A. Persiapan (sekali saja)

| No | Langkah | Cara cek |
|---|---|---|
| A1 | Di terminal proyek, jalankan `php artisan migrate`. | Migrasi `create_manufacture_route_for_existing_warehouses` berstatus `DONE`, atau "Nothing to migrate" kalau sudah pernah dijalankan. |
| A2 | Buka halaman **Edit** produk **Briket**, lalu lihat checkbox **Routes** (lokasi di atas). | Ada checkbox **Manufacture**. Kalau tidak ada, berarti A1 belum dijalankan. |
| A3 | Buka **Manufacturing → Products → Bills of Materials**. | Ada BoM untuk **Briket**. |

> Menu **Inventory → Configurations → Routes** hanya muncul kalau **Settings → Manage Warehouses → Multi Steps Routes** aktif. Menu ini **tidak** diperlukan untuk pengujian.

#### B. MO lahir dari Confirm

1. Buka halaman **Edit** produk **Briket**. Di checkbox **Routes**, **centang Manufacture**, lalu klik **Save**.
2. Refresh halaman Edit produk itu. Pastikan **Manufacture** masih tercentang.
3. Buka **Sales → Orders → Quotations → New**.
4. Isi **Customer** `Tanaka Furniture`.
5. Di tab **Order Line → Products**, klik **Add Product**, pilih **Briket**, isi **Quantity** `5`.
6. Klik **Save**. Quotation tersimpan dengan nomor baru, misalnya `SO/00003`. **Catat nomor ini.**
7. Klik **Confirm** di header (tombol yang sudah ada, bukan tombol baru).

**Hasil yang diharapkan**
- Notifikasi *Quotation confirmed*, dan status menjadi **Sales Order**.
- Di **section General** paling atas (tempat nomor SO), muncul field **Manufacturing Orders** berisi nomor MO yang berwarna dan bisa diklik.
- Kalau field tidak muncul: cek lagi langkah 1–2. Field ini hanya tampil kalau SO sudah punya MO.

> SO yang dikonfirmasi **sebelum** route Manufacture dicentang tidak akan membuat MO belakangan. Untuk SO seperti itu, pakai tombol **Create Manufacturing Orders** (ERP-58).

#### C. Isi MO

1. Di quotation dari skenario B, klik nomor MO di field **Manufacturing Orders**. Cara lain: buka **Manufacturing → Operations → Manufacturing Orders**, lalu cari baris dengan **Source** = nomor SO.

**Hasil yang diharapkan**

| Bagian | Field | Nilai |
|---|---|---|
| Atas | Status | **Draft** |
| General | Product | Briket |
| General | Customer | **Tanaka Furniture** (link ke SO) |
| General | Destination Country | **Japan** |
| General | Quantity | **5** |
| Tab Components | Bahan | **Arang kelapa 10**. BoM Briket = Arang kelapa × 2 per 1 Briket, jadi 2 × 5 = 10. Angka ini jumlah **bahan**, bukan jumlah produk jadi |
| Daftar Manufacturing Orders | Kolom **Source** | Nomor SO |

> Field **Source** di tab **Miscellaneous** adalah *lokasi* bahan baku (hanya tampil kalau setting Locations aktif), bukan nomor SO. Nomor SO tampil di kolom **Source** pada daftar MO, dan asal SO juga terlihat dari field **Customer** (link ke SO).

#### D. Delivery menunggu produksi

1. Kembali ke quotation dari skenario B, lalu buka tab **Deliveries** (navigasi di atas halaman SO).
2. Buka delivery-nya.

**Hasil yang diharapkan:** delivery berstatus **Waiting**, belum bisa dikirim.

**Menyelesaikan MO** (perlu stok bahan):

3. Tambah stok bahan: **Inventory → Operations → Adjustments → Quantities** → klik **Add Quantity** → pilih **Product** `Arang kelapa`, isi **Counted Quantity** `10` (minimal sejumlah Components di skenario C) → simpan. Di baris yang muncul, klik **Apply** supaya stok benar-benar masuk.
   > Angka `0` / `-` di daftar produk adalah stok on hand. Untuk mengubah stok, ubah **Counted Quantity** di halaman Quantities lalu klik **Apply**.
4. Buka MO dari skenario C (halaman View), klik **Confirm** (status jadi Confirmed), lalu klik **Check Availability**. Komponen menjadi tersedia.
5. Klik **Edit** di kanan atas. Di halaman **Edit**, klik **Produce All** (tombol ini **hanya ada di halaman Edit**, tidak di View). Kalau muncul dialog, klik **Confirm**.
6. MO berstatus **Done**. Buka lagi delivery dari langkah 2.

**Hasil yang diharapkan:** delivery menjadi **Ready**.

#### E. Produk tanpa route Manufacture tidak membuat MO

1. Buka halaman **Edit** produk Goods lain, misalnya **Meja (produk jadi)**. Pastikan **Manufacture** **tidak** tercentang di **Routes**.
2. Buat quotation baru: Customer `Tanaka Furniture`, produk **Meja (produk jadi)** qty `1`, klik **Save**, lalu **Confirm**.

**Hasil yang diharapkan:** field **Manufacturing Orders** tidak muncul, dan tidak ada MO baru dengan Source nomor SO ini.

#### F. Produk ber-route Manufacture tanpa BoM

1. Buka halaman **Edit** produk Goods yang **tidak punya BoM**, misalnya **Arang kelapa**. Centang **Manufacture** di **Routes**, lalu **Save**.
2. Buat quotation baru dengan produk itu qty `1`, klik **Save**, lalu **Confirm**.

**Hasil yang diharapkan:** notifikasi error *No bill of material found to manufacture Arang kelapa…*.

3. **Bersihkan:** hapus centang **Manufacture** dari **Arang kelapa**, lalu **Save**. Quotation dari skenario ini boleh di-Cancel.

#### G. Checklist

| No | Skenario | Hasil yang diharapkan | ✅/❌ | Catatan |
|---|---|---|---|---|
| A | Persiapan | Checkbox Manufacture ada, BoM Briket ada | | |
| B | Centang route + Confirm SO Briket | Link nomor MO tampil di section General quotation | | |
| C | Isi MO | Draft, qty 5, Customer & Country terisi | | |
| D | Delivery | Waiting, lalu Ready setelah MO selesai | | |
| E | Produk tanpa route | Tidak ada MO | | |
| F | Tanpa BoM | Error jelas | | |

Kalau ada hasil yang tidak sesuai, catat nomor SO/MO, screenshot halaman, dan langkah terakhir yang dilakukan.

### 3.9 Batasan / di luar cakupan

- **Approval berjenjang** belum ada. MO otomatis sudah dibuat Draft, jadi approval nanti cukup dipasang di tombol Confirm MO.
- Konfirmasi SO di sistem ini **tidak** berjalan dalam satu transaksi (perilaku bawaan). Kalau error "tanpa BoM" muncul, status SO sudah menjadi Sales Order dan delivery sudah dibuat tanpa MO. Perbaiki BoM, lalu pakai tombol ERP-58.
- Mengubah qty atau membatalkan SO **tidak** memperbarui atau membatalkan MO.
- Rule memakai lokasi **WH/Stock**. Untuk warehouse dengan Manufacture 3 langkah atau Delivery 2/3 langkah, rantai MO → delivery belum disesuaikan (hanya teruji untuk 1 langkah).
- `runBuyRules()` tetap kosong.

### 3.10 Hasil test terakhir

- ERP-58 + ERP-59 (`SaleOrderManufacturingTest` + `SaleOrderAutoManufacturingTest`): **15 passed**.
- Regresi terfokus (`sales/.../Workflows/OneStepSaleOrderTest.php`, `ChainedPullRouteSaleOrderTest.php`, `manufacturing/.../Workflows/OneStepManufacturingOrderTest.php`): **30 passed**.
- Belum dijalankan: suite penuh `manufacturing/tests/Feature`, `QuotationResourceTest`, `OrderResourceTest`, `inventories/.../Workflows`.

---

## 4. ERP-74 — Qty aktual MO penggilingan (pengganti ERP-60)

**Modul:** Manufacturing → Products → Bills of Materials, Manufacturing → Operations → Manufacturing Orders
**Tanggal:** 2026-12-17

### 4.1 Latar belakang

Pada proses giling, arang masuk, hasil giling, abu, dan mogolan **ditimbang**. MO sebelumnya menghitung semua angka dari rasio BoM, sehingga stok di sistem berbeda dari hasil timbangan. Susut giling juga tidak terlihat.

### 4.2 Keputusan tim

| Pertanyaan | Keputusan |
|---|---|
| BoM mana yang kena | Hanya BoM dengan toggle **Actual quantity** menyala. BoM lain tetap memakai rasio |
| Produk utama | Hasil giling (`Quantity` di General). Abu dan mogolan adalah by-product. Ketiganya masuk stok |
| Arang masuk | Jumlah `To Consume` semua baris komponen |
| Nol / kosong | Nol boleh untuk komponen dan by-product. Kosong ditolak. `Quantity` hasil giling tetap > 0 (lihat 4.7) |
| Output > input | Ditolak saat simpan |
| Lot | 1 MO = 1 lot. Nama lot arang dipakai untuk hasil giling, abu, dan mogolan. Lot di sistem terikat ke satu produk, jadi tiap produk punya record lot sendiri dengan **nama yang sama** (tidak memakai nomor batch baru) |
| Komponen dari 2 lot atau lebih | Ditolak dengan pesan error yang menyebut nama-nama lotnya |
| Setelah MO Confirmed/Done | Angka terkunci seperti biasa. Koreksi setelah Done nanti lewat Adjust Output (ERP-61, belum dibuat) |
| Cetak & oven | Tidak dicatat di MO ini |

### 4.3 Before / After

| | Before | After (BoM ber-toggle) |
|---|---|---|
| Ubah `Quantity` di MO draft | Komponen dihitung ulang dari rasio | Komponen tidak berubah |
| Ubah UoM MO draft | Komponen dihitung ulang | Tidak berubah |
| Tab By-Products (draft) | Pratinjau baca-saja dari rasio | Tabel dengan kolom `To Produce` yang bisa diketik |
| Simpan MO | Qty by-product dihitung dari rasio | Qty by-product = angka yang diketik |
| Hasil giling + abu + mogolan > arang | Diterima | Error di field Quantity: *Output (…) cannot exceed the components consumed (…)* |
| Susut giling | Tidak ada | Tampil di bawah Quantity: arang masuk − hasil giling (hanya baca, tanpa batas) |
| Lot produk jadi | Nomor batch baru dari sequence kategori (ERP-42) | Nama lot arang komponen. Abu dan mogolan (kalau lot-tracked) memakai nama yang sama |

BoM tanpa toggle tidak berubah sama sekali.

### 4.4 Cara kerja (teknis)

1. **Kolom baru** `uses_actual_quantity` (boolean, default false) di `manufacturing_bills_of_materials`. Toggle ada di form BoM, section General.
2. **Form MO.** `quantity`, `uom_id`, dan `quantity_producing` tidak memanggil perhitungan rasio kalau BoM-nya ber-toggle. Tab By-Products menampilkan repeater `actual_byproducts` (bukan relasi, satu baris per by-product BoM) selama MO masih draft. Saat Edit, isinya diambil dari finished move by-product yang sudah ada. Validasi output ≤ input dipasang sebagai rule pada field `quantity`.
3. **Simpan.** Halaman Create/Edit mengambil `actual_byproducts` dari data form, lalu di `afterCreate` / `afterSave` memanggil `Order::applyActualByproductQuantities()`. Method ini menulis `product_uom_qty` ke finished move per `byproduct_id`. Cara ini dipakai karena finished move dibuat ulang dari rasio setiap kali qty MO draft berubah (`computeFinishedMoves`). Saat produksi, qty by-product mengikuti `product_uom_qty` lewat `unit_factor`, jadi stok masuk sesuai timbangan.
4. **Lot.** `Order::generateLot()` memakai `componentLotName()` (lot dari move line komponen) untuk BoM ber-toggle, dan `lotNamedFor()` membuat/memakai lot bernama sama untuk produk itu. `ProductionRecorder::stampByproductLots()` memasang lot yang sama ke move line by-product yang lot-tracked.

### 4.5 File terdampak

| No | File | Perubahan |
|---|---|---|
| 1 | `plugins/webkul/manufacturing/database/migrations/2026_12_17_000001_add_uses_actual_quantity_to_manufacturing_bills_of_materials_table.php` | **Baru**: kolom `uses_actual_quantity` |
| 2 | `plugins/webkul/manufacturing/src/ManufacturingServiceProvider.php` | Daftarkan migrasi |
| 3 | `plugins/webkul/manufacturing/src/Models/BillOfMaterial.php` | Fillable + cast |
| 4 | `plugins/webkul/manufacturing/src/Filament/Clusters/Products/Resources/BillsOfMaterialResource/Schemas/BillOfMaterialForm.php` | Toggle **Actual quantity** |
| 5 | `plugins/webkul/manufacturing/src/Filament/Clusters/Operations/Resources/ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` | Lewati rasio, Susut giling, repeater by-product, validasi output ≤ input |
| 6 | `.../ManufacturingOrderResource/Pages/CreateManufacturingOrder.php`, `EditManufacturingOrder.php` | Simpan qty by-product setelah create/save |
| 7 | `plugins/webkul/manufacturing/src/Models/Order.php` | `generateLot()` memakai lot komponen, `componentLotName()`, `lotNamedFor()`, `applyActualByproductQuantities()` |
| 8 | `plugins/webkul/manufacturing/src/Services/ProductionRecorder.php` | `stampByproductLots()` |
| 9 | `plugins/webkul/manufacturing/resources/lang/{en,ar,es,fr,pt_BR}/...` | Key `actual-quantity`, `actual-quantity-help`, `milling-loss`, `output-exceeds-input`, `system.order.multiple-component-lots` |
| 10 | `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderActualQuantityTest.php` | **Baru**: 9 test |

### 4.6 Pengujian

```bash
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderActualQuantityTest.php
```

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| 1 | BoM tanpa toggle, Quantity 3 | Komponen ikut rasio (3), tidak ada tabel by-product aktual |
| 2 | BoM ber-toggle, komponen 100 lalu Quantity 80 | Komponen tetap 100, Milling Loss tampil |
| 3 | Simpan arang 100, giling 80, abu 12, mogolan 0 | Move: giling 80, abu 12, mogolan 0 |
| 4 | Edit MO, abu 12 → 7, Save | Move abu 7 |
| 5 | Arang 100, giling 80 + abu 15 + mogolan 6 | Error di Quantity, MO tidak tersimpan |
| 6 | Abu kosong | Error required |
| 7 | Arang lot `ARANG-001`, Confirm → Produce | Hasil giling, abu, mogolan ber-lot `ARANG-001` dan stok 80 / 12 / 5 |
| 8 | Arang dari `ARANG-001` dan `ARANG-002` | `generateLot()` gagal dengan kedua nama lot di pesan |

Pengujian manual singkat:
1. Jalankan `php artisan migrate`.
2. Buka **Manufacturing → Products → Bills of Materials** → BoM hasil giling → **Edit** → nyalakan **Actual quantity** → **Save**. BoM ini harus punya by-product Abu dan Mogolan (setting **By-Products** di Manufacturing → Settings → Operations harus aktif).
3. Buat MO baru untuk hasil giling. Isi **To Consume** arang, **Quantity** hasil giling, lalu di tab **By-Products** isi **To Produce** abu dan mogolan. Cek **Milling Loss** di bawah Quantity.
4. Coba isi angka output lebih besar dari arang, lalu **Save** → muncul error. Perbaiki angkanya, lalu **Save** lagi.
5. Confirm → Check Availability → Produce. Cek di **Inventory → Products → Lots/Serial Numbers**: hasil giling, abu, dan mogolan memakai nama lot arang.

### 4.7 Batasan / di luar cakupan

- Perbandingan output ≤ input memakai angka mentah dan menganggap semua UoM sama (kg). Konversi per baris belum ada.
- `Quantity` hasil giling tetap minimal 0.0001. Kalau nol, qty by-product saat produksi menjadi nol karena dihitung lewat `unit_factor`.
- Angka hanya bisa diketik selama MO **Draft**. Adjust Output setelah Done ada di ERP-61.
- Kalau produk utama tidak lot-tracked, tidak ada lot yang disalin (perilaku `setQuantities()` bawaan).
- MO dari Sales Order (ERP-59) tidak melewati form, jadi qty by-product-nya tetap dari rasio sampai diedit di form.

### 4.8 Hasil test terakhir

- `ManufacturingOrderActualQuantityTest`: **9 passed** (termasuk skenario F lewat tombol Produce All di halaman Edit).
- Suite penuh `plugins/webkul/manufacturing/tests`: **122 passed (432 assertions)**.

---

## 5. ERP-75 — Peringatan total susut di MO briket

**Modul:** Manufacturing → Operations → Manufacturing Orders, Manufacturing → Settings → Operations
**Tanggal:** 2026-12-17

### 5.1 Latar belakang

Batas susut 25% berlaku dari **arang masuk sampai briket jadi**. Arang masuk tercatat di MO giling, briket jadi di MO briket, dan keduanya terhubung lewat lot (ERP-74: hasil giling memakai nama lot arang). Sebelumnya tidak ada yang menghitung susut total per lot, jadi lot yang susutnya berlebihan tidak terlihat.

### 5.2 Keputusan tim

| Pertanyaan | Keputusan |
|---|---|
| Batas | Disimpan di **Settings → Operations** (`max_total_loss_percent`), nilai awal 25%. Admin bisa mengubah |
| Di atas batas | Banner peringatan + satu baris di Chatter. MO tetap bisa disimpan, tanpa alasan wajib, tanpa approval |
| MO briket khusus? | **Tidak.** Semua MO ber-toggle *Actual quantity* diperlakukan sama. Total Loss muncul hanya kalau lot komponennya dihasilkan MO ber-toggle lain (MO hulu). MO giling memakai arang beli → tidak punya hulu → tidak kena batas |
| Label | "Milling Loss" diganti **Process Loss** (di MO giling = susut giling, di MO briket = susut oven). Tambahan **Total Loss** |
| Kapan dihitung | Lot komponen baru ada setelah **Check Availability**. Sebelum itu Total Loss dan banner tidak tampil |
| Kapan Chatter ditulis | Saat **Save** dan saat **Produce**, bila di atas batas. Tiap kejadian = satu baris |

### 5.3 Before / After

| | Before | After |
|---|---|---|
| Susut di form MO ber-toggle | Milling Loss, kg saja | Process Loss, kg + % |
| MO briket setelah lot ter-reserve | Tidak ada info susut total | Total Loss = arang masuk MO giling (bagian yang dipakai MO ini) − Quantity briket, kg + % |
| Total Loss > batas | — | Banner di atas stepper status (lot, Total Loss, batas, Process Loss) |
| Save / Produce di atas batas | — | Satu baris note di Chatter MO dengan teks yang sama |
| Settings → Operations | 3 toggle | + field **Maximum Total Loss** (%) |

### 5.4 Cara kerja (teknis)

1. **Rumus.** Process Loss = Σ To Consume komponen − `quantity`, % terhadap komponen. Total Loss = arang masuk bagian MO ini − `quantity` MO ini, % terhadap arang bagian itu (arang bagian MO ini = Σ `quantity` raw-material move MO hulu × To Consume lot ini ÷ hasil MO hulu; lihat bagian 12). Batas dibandingkan dengan `>` (25% pas tidak memicu).
2. **MO hulu.** `Order::upstreamActualOrder()` mengambil `lot_id` dari move line komponen, lalu mencari MO lain (bukan cancel, BoM ber-toggle) dengan `producing_lot_id` tersebut. Lot dicocokkan per record (bukan nama), sehingga MO briket sendiri (lot briket bernama sama) tidak ikut terhitung.
3. **Teks peringatan.** `Order::totalLossWarning()` mengembalikan teks atau null; dipakai banner (`Callout`) dan `Order::logTotalLossWarning()` (Chatter, `type = note`).
4. **Hook.** `EditManufacturingOrder::afterSave()` dan akhir `ProductionRecorder::record()`.

### 5.5 File terdampak

| No | File | Perubahan |
|---|---|---|
| 1 | `plugins/webkul/manufacturing/database/settings/2026_12_17_000002_add_max_total_loss_percent_to_manufacturing_operation_settings.php` | **Baru**: setting `max_total_loss_percent` = 25 |
| 2 | `plugins/webkul/manufacturing/src/ManufacturingServiceProvider.php` | Daftarkan settings migration |
| 3 | `plugins/webkul/manufacturing/src/Settings/OperationSettings.php` | Property `max_total_loss_percent` |
| 4 | `plugins/webkul/manufacturing/src/Filament/Clusters/Settings/Pages/ManageOperations.php` | Field Maximum Total Loss (0–100, %) |
| 5 | `plugins/webkul/manufacturing/src/Models/Order.php` | `upstreamActualOrder()`, `totalLoss()`, `totalLossWarning()`, `logTotalLossWarning()`, `formatLoss()` |
| 6 | `.../ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` | Banner `Callout`, Process Loss (ganti Milling Loss), Total Loss |
| 7 | `.../ManufacturingOrderResource/Pages/EditManufacturingOrder.php` | Chatter saat Save |
| 8 | `plugins/webkul/manufacturing/src/Services/ProductionRecorder.php` | Chatter saat Produce |
| 9 | `plugins/webkul/manufacturing/resources/lang/{en,ar,es,fr,pt_BR}/...` | Key `process-loss`, `total-loss`, `total-loss-warning.heading`, `system.order.total-loss-warning`, `max-total-loss-percent` (key `milling-loss` dihapus) |
| 10 | `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderTotalLossTest.php` | **Baru**: 5 test |
| 11 | `.../tests/Feature/Filament/ManageOperationsSettingsTest.php`, `ManufacturingOrderActualQuantityTest.php` | +1 test setting; label Process Loss |

### 5.6 Pengujian

```bash
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderTotalLossTest.php
```

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| 1 | MO giling arang 100 → giling 80 | Process Loss `20 kg (20%)`, tanpa Total Loss |
| 2 | Lot ARANG-001: arang 100 → giling 80 → briket 70 | Total Loss `30 kg (30%)`, banner tampil, Save → 1 baris Chatter |
| 3 | Sama, briket 78 | Total Loss `22 kg (22%)`, tanpa banner, tanpa Chatter |
| 4 | Batas diubah ke 35%, briket 70 | Tanpa peringatan |
| 5 | Produce MO briket 70 | 1 baris Chatter |
| 6 | Settings page, isi 30 → Save | Tersimpan 30 |

Pengujian manual singkat:
1. Jalankan `php artisan migrate` (settings migration ikut jalan).
2. **Manufacturing → Settings → Operations** → cek field **Maximum Total Loss** = 25.
3. Jalankan alur ERP-74 untuk MO giling sampai Done (lot arang mis. `ARANG-001`).
4. Buat MO briket (BoM briket ber-toggle *Actual quantity*, komponen hasil giling). Isi To Consume dan Quantity briket → Confirm → Check Availability (lot ARANG-001 ter-reserve).
5. Buka MO briket: Process Loss dan Total Loss tampil di section General. Kalau Total Loss > batas, banner kuning tampil di atas stepper. **Save** → cek Chatter.

### 5.7 Batasan / di luar cakupan

- Satu tingkat hulu saja (giling → briket). Semua angka dianggap kg, tanpa konversi UoM (sama dengan ERP-74).
- Tidak ada dedupe Chatter: Save berulang di atas batas = baris berulang.
- Banner dan angka hanya di form Edit, tidak di halaman View.
- Total Loss membaca `quantity` MO yang tersimpan. Di MO briket draft (belum reserve) tidak ada lot, jadi belum tampil.

### 5.8 Hasil test terakhir

- `ManufacturingOrderTotalLossTest` + `ManageOperationsSettingsTest` + `ManufacturingOrderActualQuantityTest`: **21 passed (95 assertions)**.
- Suite penuh `plugins/webkul/manufacturing/tests`: **129 passed (465 assertions)**.

---

## 6. ERP-76 — Approval timbangan MO giling

**Modul:** Manufacturing → Operations → Manufacturing Orders, Settings → Roles
**Tanggal:** 2026-12-17

### 6.1 Latar belakang

Sejak ERP-74 angka timbangan diketik manual, dan angka itu menjadi dasar stok serta hitungan susut (ERP-75). Belum ada pihak yang bertanggung jawab atas angka tersebut. Persetujuan dibuat untuk **pertanggungjawaban**, bukan untuk menolak atau menahan MO.

### 6.2 Keputusan tim

| Pertanyaan | Keputusan |
|---|---|
| MO mana yang kena | MO dengan BoM ber-toggle **Actual quantity** (bukan Cancel) |
| Izin | Tiga izin di Role: `fill_weighing` (isi), `approve_weighing_milling` (SPV Giling), `approve_weighing_raw_material` (SPV Bahan Baku). SPV giling: isi + setujui giling. SPV bahan baku: setujui bahan baku |
| Field yang dikunci | `Quantity` (termasuk qty producing setelah Confirm), `To Consume` dan `Quantity` komponen (termasuk tambah/hapus baris), `To Produce` by-product |
| Kapan terkunci | Setelah **kedua** persetujuan ada, di semua status termasuk setelah Confirm. Tanpa izin isi: hanya saat Draft |
| Satu orang dua tanda | Tidak boleh |
| Buka persetujuan | Tiap pihak hanya membuka tandanya sendiri. Field terbuka lagi |
| Angka berubah setelah ada persetujuan | Semua persetujuan dihapus otomatis saat Save + catatan Chatter |
| Confirm / Produce | Tidak menunggu persetujuan |
| Setelah Done | Koreksi lewat Adjust Output (ERP-61, belum dibuat). ERP-61 cukup memanggil `Order::resetWeighingApproval()` |

### 6.3 Before / After

| | Before | After (MO giling) |
|---|---|---|
| Header Edit/View | — | Tombol **Raw Material Supervisor** dan **Milling Supervisor** dengan badge Pending/Approved; tooltip nama + waktu |
| Klik tombol (belum setuju, punya izin) | — | Modal konfirmasi → tersetujui |
| Klik tombol (tanda sendiri) | — | Modal **Reopen approval** → tanda dihapus |
| Tanpa izin isi | Bisa edit angka draft | Angka read-only |
| Dua persetujuan lengkap | — | Angka read-only untuk semua |
| Save dengan angka berubah | — | Persetujuan yang ada dihapus |
| Chatter | — | Note tiap Approve, Reopen, dan reset otomatis (nama + waktu dari author note) |
| Approve saat angka di form belum di-Save | — | Ditolak: *Save your changes first*, angka di layar tetap |

### 6.4 Cara kerja (teknis)

1. **Kolom** `milling_approved_by/at`, `raw_material_approved_by/at` di `manufacturing_orders` (tidak di `$fillable`, diisi lewat `forceFill`, jadi tidak bisa diset dari form).
2. **Migrasi** yang sama membuat ketiga izin (guard `web`, nama format Shield `fill_weighing_manufacturing_manufacturing::order` dst., supaya tampil di halaman Roles) dan memberikannya ke role default (Admin), supaya admin lama tetap bisa mengisi angka.
3. **`Order`**: `needsWeighingApproval()`, `isWeighingApproved()`, `canApproveWeighing()`, `canRevokeWeighing()`, `approveWeighing()`, `revokeWeighing()`, `resetWeighingApproval()`, `weighingSnapshot()`.
4. **Form**: `ManufacturingOrderForm::isWeighingLocked()` dipasang di `disabled` field Quantity, `quantity_producing`, `product_uom_qty` dan `quantity` komponen, `to_produce` by-product, dan `addable/deletable` repeater komponen. `applyActualByproductQuantities()` melewati baris tanpa `to_produce` (field disabled tidak ikut terkirim).
5. **Header**: `WeighingApprovalAction::forSlot('raw_material'|'milling')` di halaman Edit dan View. Yang disetujui adalah angka yang **tersimpan**. Kalau angka timbangan di form berbeda dari yang tersimpan (belum Save), Approve ditolak dengan notifikasi *Save your changes first* dan angka di layar tidak diubah.
6. **Reset**: `EditManufacturingOrder::beforeSave()` menyimpan `weighingSnapshot()`, `afterSave()` membandingkan dan memanggil `resetWeighingApproval()` bila berbeda.

### 6.5 File terdampak

| No | File | Perubahan |
|---|---|---|
| 1 | `plugins/webkul/manufacturing/database/migrations/2026_12_17_000003_add_weighing_approval_to_manufacturing_orders_table.php` | **Baru**: 4 kolom + 3 izin untuk role default |
| 2 | `plugins/webkul/manufacturing/src/ManufacturingServiceProvider.php` | Daftarkan migrasi |
| 3 | `plugins/webkul/manufacturing/config/filament-shield.php` | 3 izin baru di `ManufacturingOrderResource` |
| 4 | `plugins/webkul/manufacturing/src/Policies/OrderPolicy.php` | `fillWeighing`, `approveWeighingMilling`, `approveWeighingRawMaterial` |
| 5 | `plugins/webkul/manufacturing/src/Models/Order.php` | Relasi approver + method approval |
| 6 | `plugins/webkul/manufacturing/src/Filament/Clusters/Operations/Actions/WeighingApprovalAction.php` | **Baru**: tombol approval per pihak |
| 7 | `.../ManufacturingOrderResource/Pages/EditManufacturingOrder.php`, `ViewManufacturingOrder.php` | Tombol di header; reset saat angka berubah (Edit) |
| 8 | `.../ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` | `isWeighingLocked()` pada field timbangan |
| 9 | `plugins/webkul/manufacturing/resources/lang/{en,ar,es,fr,pt_BR}/system.php` + `filament/clusters/operations/actions/weighing-approval.php` | Teks Chatter, nama pihak, modal (file action **baru**) |
| 10 | `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderWeighingApprovalTest.php` | **Baru**: 9 test |

### 6.6 Pengujian

```bash
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderWeighingApprovalTest.php
```

| No | Skenario | Hasil yang diharapkan |
|---|---|---|
| 1 | SPV Giling setuju, lalu SPV Bahan Baku setuju | Field masih terbuka setelah tanda pertama; terkunci setelah kedua; 2 note Chatter |
| 2 | User tanpa izin isi | Quantity read-only |
| 3 | User dengan kedua izin setuju sebagai giling | Tombol bahan baku disabled |
| 4 | SPV Bahan Baku setuju lalu buka lagi | Tanda bahan baku kosong, tanda giling tetap, note "reopened", field terbuka |
| 5 | Save tanpa perubahan / Quantity 80 → 75 | Tanpa perubahan: persetujuan tetap. Berubah: persetujuan dihapus + note |
| 6 | Confirm tanpa persetujuan | MO Confirmed |
| 7 | BoM tanpa Actual quantity | Tombol tidak tampil |
| 8 | Quantity / abu diubah tanpa Save lalu Approve | Ditolak, notifikasi *Save your changes first*, angka di form tetap, belum tersetujui |
| 9 | MO sudah Confirm, kedua SPV setuju, lalu Edit (termasuk tab yang dibuka sebelum disetujui) | `Quantity` komponen dan qty producing terkunci, angka tidak tersimpan; terbuka lagi setelah satu tanda dibuka |

Pengujian manual singkat:
1. Jalankan `php artisan migrate`.
2. **Settings → Roles**: beri role SPV Giling izin *Fill Weighing* + *Approve Weighing Milling*, role SPV Bahan Baku izin *Approve Weighing Raw Material* (di bagian Manufacturing Order).
3. Login SPV Giling → buka MO giling draft → isi angka → **Save** → klik **Milling Supervisor** → Approve.
4. Login SPV Bahan Baku → buka MO yang sama → angka read-only → klik **Raw Material Supervisor** → Approve. Cek Chatter.
5. Klik lagi tombol sendiri → **Reopen approval** → angka bisa diedit SPV Giling lagi.

### 6.7 Batasan / di luar cakupan

- Koreksi setelah Done menunggu ERP-61; pengait `resetWeighingApproval()` sudah ada.
- MO dibuat dari Sales Order (ERP-59) atau halaman Create tidak dicek izin isi; penguncian berlaku di halaman Edit.
- Instalasi yang sudah jalan: izin baru otomatis diberikan ke role Admin lewat migrasi; role lain diatur manual.

### 6.8 Hasil test terakhir

- `ManufacturingOrderWeighingApprovalTest`: **8 passed (111 assertions)**.
- Suite penuh `plugins/webkul/manufacturing/tests`: **137 passed (576 assertions)**.

---

## 7. ERP-64 — Draf pembelian saat bahan MO kurang

**Modul:** Manufacturing → Operations → Manufacturing Orders (tab Components), Purchase → Orders → Purchase Orders
**Tanggal:** 2026-12-21

### 7.1 Latar belakang

Kalau bahan MO kurang dari stok, purchasing harus melihat sendiri bahan mana yang kurang, lalu membuat PO dari nol: pilih vendor, isi harga, pajak, dan tanggal terima. Pekerjaan ini berulang dan mudah terlewat.

### 7.2 Masalah

- `ProcurementRunner::runBuyRules()` (plugin inventories) masih kosong, jadi rule **Buy** tidak menghasilkan apa-apa.
- Dari MO tidak ada jalan pintas ke form pembelian.
- PO belum punya tempat mencatat ongkos kirim.

### 7.3 Keputusan tim

| Pertanyaan | Keputusan |
|---|---|
| Vendor | Baris harga vendor produk dengan urutan (`sort`) terkecil yang masih berlaku untuk qty dan tanggal |
| Produk tanpa vendor | **Gagal** dengan pesan "There is no matching vendor …", sama dengan pola error `no-rule-found` dan `no-bill-of-material` |
| Approval | Memakai yang sudah ada: tombol **Confirm** di header PO (masuk *To Approve* bila approval PO dinyalakan) |
| Ongkos kirim | Hanya **dicatat** (field **Freight**), tidak masuk total PO dan Bill |
| Ubah file inti inventories | **Tidak**. Diisi lewat binding dari plugin purchases |
| Duplikat | Satu draf per vendor + mata uang + origin. Produk yang sudah ada di draf itu tidak ditambahkan lagi |

### 7.4 Before / After

| | Before | After |
|---|---|---|
| Bahan MO kurang dan rute produk memakai rule **Buy** | Tidak terjadi apa-apa | Draf PO ke vendor default, qty sebesar kekurangan, harga/pajak/diskon dari vendor, tanggal terima mengikuti lead time |
| Baris Components yang kurang | Hanya ikon peringatan | Ada tautan **Create Purchase** ke form PO draf (vendor, produk, qty terisi) |
| Tab Additional Information di PO | Incoterm | **Freight** satu baris dengan Incoterm (juga tampil di halaman View) |
| Produk berrute Buy tanpa vendor | Lolos tanpa efek | Konfirmasi ditolak dengan pesan menyebut nama produk |
| Konfirmasi SO / POS berisi produk berrute Buy | Lolos tanpa efek | Ikut membuat draf PO (rule Buy sekarang berfungsi untuk semua pemanggil) |

### 7.5 Cara kerja (teknis)

1. **`Purchase\Services\ProcurementPurchaser`**: `buy()` memvalidasi semua produk dulu (satu error mengumpulkan semua produk tanpa vendor, tidak ada PO setengah jadi), lalu membuat/menambah draf lewat `Order::create` + `lines()->create`, dan memanggil `PurchaseOrder::computePurchaseOrder()` untuk total. `formDefaults()` memakai logika vendor yang sama untuk tautan manual.
2. **`Purchase\Services\PurchasingProcurementRunner`**: pembungkus runner yang sudah terdaftar. `PurchaseServiceProvider` memakai `$this->app->extend(ProcurementRunner::class, …)`, jadi runner Manufacturing tetap dipakai untuk rule Manufacture, dan rule Buy ditangani purchases. Tidak ada yang menimpa binding Manufacturing.
3. **Tanggal**: tanggal terima = tanggal bahan dibutuhkan, atau hari ini + lead time vendor bila lebih lambat. Order deadline = tanggal terima dikurangi lead time.
4. **Tautan Create Purchase**: `extraItemActions` di repeater Components (`ManufacturingOrderForm`), terlihat bila `Move::shortageQuantity()` > 0 dan plugin purchases terpasang. `CreateOrder::fillForm()` mengisi form dari query `product_id`, `qty`, `origin`.
5. **Freight**: kolom `freight_amount` (decimal 15,4, nullable) di `purchases_orders` lewat migrasi baru.

### 7.6 File terdampak

- `plugins/webkul/purchases/src/Services/ProcurementPurchaser.php` (baru)
- `plugins/webkul/purchases/src/Services/PurchasingProcurementRunner.php` (baru)
- `plugins/webkul/purchases/src/PurchaseServiceProvider.php` (extend runner, daftar migrasi)
- `plugins/webkul/purchases/database/migrations/2026_12_21_100000_add_freight_amount_to_purchases_orders_table.php` (baru)
- `plugins/webkul/purchases/src/Models/Order.php` (fillable + cast `freight_amount`)
- `plugins/webkul/purchases/src/Filament/Admin/Clusters/Orders/Resources/OrderResource/Schemas/OrderForm.php` dan `OrderInfolist.php` (field Freight)
- `plugins/webkul/purchases/src/Filament/Admin/Clusters/Orders/Resources/OrderResource/Pages/CreateOrder.php` (isi form dari tautan)
- `plugins/webkul/purchases/resources/lang/en/system.php` (baru) dan `…/order.php` (label Freight)
- `plugins/webkul/manufacturing/src/Models/Move.php` (`shortageQuantity()`)
- `plugins/webkul/manufacturing/src/Filament/Clusters/Operations/Resources/ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` dan lang `manufacturing-order.php` (tautan)
- Test: `purchases/tests/Feature/Workflows/ProcurementPurchaseTest.php`, `purchases/tests/Feature/Filament/PurchaseOrderResourceTest.php` (+1), `manufacturing/tests/Feature/Workflows/ShortagePurchaseTest.php`, `manufacturing/tests/Feature/Filament/ManufacturingOrderCreatePurchaseTest.php`

Migrasi baru: jalankan `php artisan migrate`.

### 7.7 Pengujian otomatis

```bash
php artisan test --compact plugins/webkul/purchases/tests/Feature/Workflows/ProcurementPurchaseTest.php
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Workflows/ShortagePurchaseTest.php
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderCreatePurchaseTest.php
```

Cakupan: vendor default dan harga/lead time, pajak, penggabungan per vendor + origin dan anti-duplikat, produk tanpa vendor atau vendor tidak valid, Confirm draf, Freight tidak mengubah total, runner membungkus runner Manufacturing, MO yang dikonfirmasi membuat draf sebesar kekurangan (qty stok sebagian dan penuh), tautan terlihat/tersembunyi, form terisi dari tautan.

### 7.8 Pengujian manual

1. Jalankan `php artisan migrate`.
2. Produk bahan: pasang route **Buy** dan isi tab **Vendors** (vendor, harga, delay).
3. Agar draf otomatis terbentuk, atur rule pengambilan bahan gudang ke **MTO** atau **MTS else MTO**. Dengan pengaturan bawaan, kekurangan bahan tidak memicu procurement, sehingga jalurnya lewat tautan.
4. Buat MO dengan bahan yang stoknya kurang, **Confirm**. Cek **Purchase → Orders**: ada PO draf ke vendor produk.
5. Buka MO yang bahannya kurang, tab **Components**: klik **Create Purchase**. Form PO terisi.
6. Di PO, tab **Additional Information**: isi **Freight** di samping Incoterm, simpan.
7. Klik **Confirm** di header PO.

### 7.9 Batasan / di luar cakupan

- Draf otomatis hanya terbentuk bila rule bahan MTO atau MTS else MTO (lihat 7.8 no. 3). Mengubah rule bawaan gudang tidak termasuk tiket.
- `min_qty` vendor dibandingkan dalam UoM produk, tanpa konversi ke UoM vendor.
- Fiscal position, payment term, dan alamat tujuan tidak diisi otomatis.
- Draf berstatus Draft, sedangkan daftar **Purchase Orders** hanya menampilkan state Purchase/Done. Draf otomatis dicari lewat daftar **Quotations**; tautan Create Purchase tetap membuka form di **Purchase Orders** sesuai tiket.
- Freight belum masuk total PO, Bill, atau laporan.

### 7.10 Hasil test terakhir

- Suite penuh `plugins/webkul/purchases/tests`: **194 passed (527 assertions)**.
- Suite penuh `plugins/webkul/manufacturing/tests`: **146 passed (595 assertions)**.
- Suite penuh `plugins/webkul/sales/tests` (pemanggil procurement lain): **181 passed (563 assertions)**.
- Suite penuh `plugins/webkul/inventories/tests`: **884 passed (2352 assertions)**; `plugins/webkul/point-of-sale/tests`: **335 passed (1040 assertions)**.
- Ulang di Docker (MySQL 8 dan Postgres 16): `purchases` **196 passed (531 assertions)**, `manufacturing` **147 passed (601 assertions)** di keduanya.

---

## 8. ERP-65 — Harga ekspor USD per ton

**Modul:** Sales → Orders → Quotations (tab Order Line)
**Tanggal:** 2026-12-21

### 8.1 Latar belakang

Harga ekspor dinegosiasikan dalam USD per ton, sedangkan stok dan pengiriman dalam kilogram. Sebelumnya user harus menghitung harga per kg sendiri lalu mengetiknya di **Unit Price**.

### 8.2 Keputusan tim

| Pertanyaan | Keputusan |
|---|---|
| Faktor ton ke kg | Dibaca dari master UoM (satuan `t` di kategori yang sama dengan `kg`) lewat `UOM::computePrice()`, tidak ditulis 1000 di kode |
| Kapan kolom aktif | Mata uang quotation `USD` dan satuan baris `kg`. Selain itu kolom nonaktif dan kosong |
| Kurs kuartal | Tetap diisi di master kurs (Currencies), dengan tanggal awal kuartal. Tidak ada input kurs di halaman quotation |
| Kapan `currency_rate` dihitung | Saat order dibuat, atau saat mata uang / Order Date berubah selagi belum Sales Order. Setelah Confirm tidak dihitung ulang |
| Kurs belum diinput | Fallback 1, plus notifikasi peringatan saat mata uang dipilih |
| Satuan harga lain (g, lb, dst.) | Di luar tiket, belum dibangun |

### 8.3 Before / After

| | Before | After |
|---|---|---|
| Baris USD per kg | Hanya **Unit Price** yang diketik | Kolom **Price per Ton** di sebelah **Unit Price**. **Unit Price** read-only, terisi `Price per Ton / 1000` |
| Produk dipilih / satuan diganti pada baris USD kg | Unit Price dari harga produk | Unit Price dari harga produk, **Price per Ton** terisi balik dari harga itu |
| Mata uang atau satuan diganti keluar dari USD + kg | - | **Price per Ton** dikosongkan, **Unit Price** bisa diketik lagi |
| `sales_orders.currency_rate` | Dihitung ulang tiap order disimpan, memakai tanggal hari ini | Memakai kurs kuartal pada Order Date, dikunci setelah Confirm |
| Presisi `currency_rate` | 4 desimal (kurs IDR ke USD sekitar 0,00006 jadi 0,0001) | 10 desimal |
| PDF quotation dan halaman View | - | Kolom **Price per Ton** muncul bila ada baris yang memakainya |
| Kurs yang tersimpan | Tidak terlihat di UI | Field baca-saja **Currency Rate** di form dan halaman View, hanya bila kurs bukan 1 |

### 8.4 Cara kerja (teknis)

1. Migrasi `2026_12_21_000100_...`: kolom `sales_order_lines.price_per_ton` (decimal 15,4, nullable). `2026_12_21_000200_...`: `sales_orders.currency_rate` menjadi decimal 20,10.
2. `QuotationForm`: field `price_per_ton` setelah `price_unit` (aktif lewat `linePricedPerTon()`). `afterPricePerTonUpdated()` mengisi `price_unit`. `syncPricePerTon()` dipanggil saat produk, satuan, atau mata uang berubah. Perubahan qty tidak menimpa harga yang berasal dari ton.
3. `Order::computeCurrencyId()` memanggil `shouldRecomputeCurrencyRate()` dan memakai `date_order` sebagai tanggal kurs.
4. `warnIfCurrencyRateMissing()` memberi notifikasi bila belum ada kurs untuk mata uang tersebut.

### 8.5 File terdampak

- `plugins/webkul/sales/database/migrations/2026_12_21_000100_add_price_per_ton_to_sales_order_lines_table.php` (baru)
- `plugins/webkul/sales/database/migrations/2026_12_21_000200_widen_currency_rate_on_sales_orders_table.php` (baru)
- `plugins/webkul/sales/src/SaleServiceProvider.php` (daftar dua migrasi)
- `plugins/webkul/sales/src/Models/OrderLine.php` (fillable), `Order.php` (kurs dikunci)
- `plugins/webkul/sales/src/Filament/Clusters/Orders/Resources/QuotationResource/Schemas/QuotationForm.php` dan `QuotationInfolist.php` (Price per Ton, Currency Rate)
- `plugins/webkul/sales/src/Http/Resources/V1/OrderLineResource.php`
- `plugins/webkul/sales/resources/views/sales/quotation.blade.php`, lang `app.php` dan `quotation.php`
- Test: `sales/tests/Feature/Workflows/OrderCurrencyRateTest.php`, `sales/tests/Feature/Filament/QuotationResourceTest.php` (+3)

Migrasi baru: jalankan `php artisan migrate`.

### 8.6 Pengujian otomatis

```bash
php artisan test --compact plugins/webkul/sales/tests/Feature/Workflows/OrderCurrencyRateTest.php
php artisan test --compact plugins/webkul/sales/tests/Feature/Filament/QuotationResourceTest.php
```

### 8.7 Pengujian manual

1. `php artisan migrate`.
2. Currencies → USD → tambah kurs dengan tanggal awal kuartal (mis. 2026-10-01).
3. Pastikan ada price list dengan mata uang USD, dan UoM `kg` serta `t` ada di kategori berat.
4. Buat quotation dengan price list USD, tambah produk berstatuan `kg`. Isi **Price per Ton** 250. **Unit Price** menjadi 0,25.
5. Ganti satuan ke `g` atau ganti price list ke non-USD: **Price per Ton** kosong dan nonaktif.
6. Confirm, lalu ubah kurs di master kurs: `currency_rate` di order tidak berubah.

### 8.8 Batasan / di luar cakupan

- Kolom **Price per Ton** belum ada di Invoice.
- Tombol Download PDF quotation tidak ada (PDF hanya sebagai lampiran **Send by Email**) dan tidak termasuk tiket.
- `currency_rates.rate` masih decimal 15,6: kurs sekecil 0,00006 hanya punya 2 angka signifikan. Isi kurs dengan arah yang presisinya cukup, atau perlu tiket terpisah untuk memperlebar kolom itu.
- Mata uang order mengikuti price list (atau mata uang perusahaan), bukan dipilih bebas.
- Optional products belum punya Price per Ton.

### 8.9 Hasil test terakhir

- Suite penuh `plugins/webkul/sales/tests`: **190 passed (578 assertions)** di MySQL 8 dan Postgres 16 (Docker).
- Regresi ERP-64 dan ERP-75 setelah perubahan ini: lihat 7.10; test ERP-75 (3 file) 21 passed di kedua database.

---

## 9. Bug — Purchaser bisa edit PO To Approve dan Purchase Order

**Modul:** Purchases → Orders (Quotations, Purchase Orders) dan API purchase order
**Tanggal:** 2026-12-23

### 9.1 Masalah

Ambang approval hanya dihitung saat **Confirm**. Setelah itu purchaser masih bisa mengubah harga lalu Save, sehingga total berubah tanpa approval ulang.

### 9.2 Before / After

Berlaku saat **Order Approval** aktif di Settings. Approver = user dengan resource permission Global atau Group.

| | Before | After |
|---|---|---|
| Non-approver, PO To Approve / Purchase Order / Locked | Bisa Edit dan Save | Halaman Edit ditolak (403), tombol Edit hilang; View tetap bisa |
| Tab Edit yang dibuka sebelum status berubah | Save berhasil | Save ditolak |
| Non-approver klik Confirm dari halaman Edit | Tetap di Edit | Dialihkan ke halaman View |
| `PUT/PATCH` API purchase order oleh non-approver | Tersimpan | 403 |
| Approver, PO Draft / RFQ Sent, atau Order Approval nonaktif | Bisa Edit | Sama |

Untuk merevisi PO, purchaser memakai **Cancel** → **Set to Draft** → Edit → **Confirm**; ambang dihitung ulang saat Confirm.

### 9.3 File terdampak

- `plugins/webkul/purchases/src/Services/OrderWorkflow.php` (`isLockedFor()`), `src/PurchaseOrder.php`
- `.../Orders/Resources/OrderResource.php` (izin Edit), `OrderResource/Actions/ConfirmAction.php` (pengalihan)
- `plugins/webkul/purchases/src/Http/Controllers/API/V1/PurchaseOrderController.php`
- Test: `purchases/tests/Feature/Filament/PurchaseOrderResourceTest.php`, `purchases/tests/Feature/API/V1/PurchaseOrderTest.php`

### 9.4 Batasan

- PO di bawah ambang yang sudah Confirm juga terkunci untuk non-approver, supaya totalnya tidak bisa dinaikkan melewati ambang.
- Approval berjenjang tetap di ERP-66.

---

## 10. Bug — Komponen MO Done masih bisa dihapus

**Modul:** Manufacturing → Operations → Manufacturing Orders (Edit)
**Tanggal:** 2026-12-23

Tombol tambah komponen sudah nonaktif saat MO Done/Cancelled, tetapi tombol hapus tidak. Baris yang dihapus ikut hilang dari database saat Save.

| MO Done / Cancelled | Before | After |
|---|---|---|
| Hapus baris komponen | Bisa, hilang permanen | Tidak bisa |
| Hapus baris work order | Bisa | Tidak bisa |
| Tambah / edit komponen | Tambah nonaktif, field terkunci per baris | Seluruh tabel terkunci |
| Save dari tab yang dibuka sebelum MO Done | Baris terhapus | Tabel tidak ikut disimpan |

- File: `.../ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` (`isClosed()` pada repeater komponen dan work order).
- Test: `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderClosedTest.php`.
- Koreksi setelah Done menunggu Adjust Output (ERP-61, belum dibuat). Baris yang terlanjur terhapus tidak dipulihkan oleh perbaikan ini.

---

## 11. Bug — Consumption Efficiency tidak masuk akal

**Modul:** Manufacturing → Operations → Manufacturing Orders (daftar dan View)
**Tanggal:** 2026-12-23

**Rumus:** kebutuhan komponen menurut BoM / komponen yang terpakai x 100. Di atas 100% berarti lebih hemat dari BoM, di bawah 100% berarti lebih boros.

**Penyebab:** kebutuhan BoM dihitung `qty baris BoM x qty MO` tanpa dibagi qty hasil BoM. Untuk BoM per 1000 kg, hasilnya 1000 kali terlalu besar. Satuan juga dijumlahkan apa adanya.

| | Before | After |
|---|---|---|
| MO 2000 kg, BoM per 1000 kg, pemakaian tepat sesuai BoM | 100000% | 100% |
| Komponen gram dicampur kg | Angka langsung dijumlah | Disamakan ke satuan dasar kategori |
| Satuan MO beda dari BoM (ton vs kg) | Tidak dikonversi | Dikonversi |

- File: `plugins/webkul/manufacturing/src/Models/Order.php` (`getConsumptionEfficiencyAttribute()`, memakai `getMovesRawValues()`).
- Test: `plugins/webkul/manufacturing/tests/Feature/Workflows/ConsumptionEfficiencyTest.php`.
- Nilai dihitung saat ditampilkan, jadi MO lama ikut benar tanpa migrasi.
- Batasan: komponen beda kategori satuan (kg dan pcs) tetap dijumlahkan menjadi satu angka, seperti sebelumnya.

---

## 12. Bug — Warning susut MO baru dihitung dari seluruh lot lama

**Modul:** Manufacturing → Operations → Manufacturing Orders
**Tanggal:** 2026-12-23

### 12.1 Masalah

ERP-75 menganggap satu lot dipakai habis oleh satu MO briket. Kalau MO baru ter-reserve sisa lot yang sudah dipakai MO lain, output MO baru dibandingkan dengan **seluruh** arang masuk lot itu, sehingga sisa lot dianggap susut.

### 12.2 Before / After

Contoh: arang 100 → giling 80. MO briket A memakai 70, MO briket B memakai 10 → 9,5.

| MO B | Before | After |
|---|---|---|
| Arang masuk | 100 | 100 × 10 ÷ 80 = 12,5 |
| Total Loss | 90,5 kg (90,5%), banner tampil | 3 kg (24%), tanpa banner |

MO yang memakai seluruh hasil giling: angkanya tidak berubah. Giling yang tidak terpakai (sisa di stok) tidak lagi dihitung sebagai susut.

### 12.3 File terdampak

| File | Perubahan |
|---|---|
| `plugins/webkul/manufacturing/src/Models/Order.php` | `totalLoss()`: arang masuk dibagi proporsional dengan To Consume |
| `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderTotalLossTest.php` | +2 test |

---

## 13. Bug — Consumption Warning memakai rasio BoM, bukan To Consume yang diketik

**Modul:** Manufacturing → Operations → Manufacturing Orders → Produce All
**Tanggal:** 2026-12-23

### 13.1 Masalah

Angka To Consume yang diketik tersimpan benar di DB, tetapi `Order::getConsumptionIssues()` menghitung angka pembanding dari rasio BoM. Pada BoM ber-toggle **Actual quantity** (ERP-74) rasio bukan acuan, jadi dialog muncul tanpa alasan. Tombol **Set Quantities and Confirm** memakai angka yang sama, sehingga konsumsi hasil timbang bisa tertimpa angka rasio.

### 13.2 Before / After

Contoh: rasio BoM 1000, To Consume diketik 1200, Consumption BoM = Warning atau Strict.

| BoM ber-toggle Actual quantity | Before | After |
|---|---|---|
| Consumed 1200 | Dialog muncul, To Consume 1000 | Tanpa Consumption Warning |
| Consumed diubah ke 1100 | To Consume 1000 | To Consume 1200 |
| Set Quantities and Confirm | Konsumsi menjadi 1000 | Konsumsi menjadi 1200 dengan lot yang sama |

BoM tanpa toggle tidak berubah: pembandingnya tetap rasio BoM.

Menaikkan konsumsi (mis. 1100 → 1200) membuat baris tambahan. Untuk BoM ber-toggle, baris itu memakai lot yang sudah ter-reserve selama sisa lotnya cukup. Kalau tidak cukup, tetap ditolak dengan pesan *You need to supply a Lot/Serial Number*.

Lot hasil jadi sebelumnya hanya dibuat kalau Quantity producing masih 0 saat **Produce All** diklik. Kalau diisi manual, produksi ditolak dengan pesan lot yang sama. Sekarang lotnya dibuat saat produksi bila belum ada. Ini berlaku untuk semua produk jadi ber-tracking Lot, termasuk BoM tanpa toggle.

### 13.3 File terdampak

| File | Perubahan |
|---|---|
| `plugins/webkul/manufacturing/src/Models/Order.php` | `getConsumptionIssues()` |
| `plugins/webkul/manufacturing/src/Models/Move.php` | `buildOverflowLines()` |
| `plugins/webkul/manufacturing/src/Services/ProductionRecorder.php` | `ensureProducingLot()` |
| `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderActualQuantityTest.php` | +5 test |

---

## 14. Bug — Overview MO dan BoM menampilkan "$"

**Modul:** Manufacturing → Manufacturing Orders → Overview, Bills of Materials → Overview
**Tanggal:** 2026-12-24

Simbol `$` tertulis langsung di Blade. Sekarang semua biaya memakai `money()` dengan mata uang perusahaan pada MO/BoM. Kalau perusahaan tidak punya mata uang, dipakai mata uang default sistem. Hanya format tampilan yang berubah, tanpa konversi kurs.

| | Before | After (perusahaan ber-mata uang IDR, bahasa EN) |
|---|---|---|
| Biaya 1234 | `$1,234.00` | `IDR 1,234.00` |

| File | Perubahan |
|---|---|
| `.../manufacturing-order/pages/overview-manufacturing-order.blade.php` | `money()` |
| `.../bill-of-material/pages/bill-of-material-overview.blade.php` | `money()` |
| `plugins/webkul/manufacturing/tests/Feature/Filament/OverviewCurrencyTest.php` | **Baru**: 2 test |

Belum diubah (modul lain): laporan Aged Payable dan Aged Receivable di Accounting juga menulis `$` langsung.

---

## 15. Bug — Dropdown vendor berisi staf dan customer, ada duplikat

**Modul:** Purchases → Quotations / Purchase Orders, Purchase Agreements, Vendor Price Lists
**Tanggal:** 2026-12-24

### 15.1 Masalah

Dropdown vendor mengambil semua partner. Nama staf muncul dua kali karena User dan Employee masing-masing membuat data partner. Selain itu, vendor yang dibuat lewat tombol "+" di form PO tidak ditandai sebagai vendor.

### 15.2 Before / After

Vendor = partner dengan `supplier_rank > 0`, sama seperti halaman daftar Vendor.

| | Before | After |
|---|---|---|
| Dropdown vendor di form PO, Agreement, Vendor Price, dan filter Vendor Price | Semua partner | Hanya vendor |
| Data lama dengan partner bukan vendor | Tampil | Partner yang sudah terpilih tetap tampil di data itu |
| Vendor baru lewat "+" di form PO | Tidak bertanda vendor | `supplier_rank` = 1 |
| Vendor lama tanpa tanda | — | Ditandai oleh migrasi bila pernah dipakai di PO, Agreement, atau Vendor Price, kecuali partner staf |

### 15.3 File terdampak

| File | Perubahan |
|---|---|
| `.../Orders/Resources/VendorResource.php` | `onlyVendors()` |
| `OrderForm.php`, `PurchaseAgreementForm.php`, `VendorPriceForm.php`, `VendorPricesTable.php` | Memakai `onlyVendors()`; `OrderForm` menandai vendor baru |
| `plugins/webkul/purchases/database/migrations/2026_12_24_100000_mark_purchased_partners_as_vendors.php` | **Baru**: menandai vendor lama. Tidak bisa di-rollback |
| `plugins/webkul/purchases/src/PurchaseServiceProvider.php` | Daftarkan migrasi |
| `plugins/webkul/purchases/tests/Feature/Filament/VendorSelectTest.php` | **Baru**: 7 test |

Deploy: jalankan `php artisan migrate`.

### 15.4 Batasan

- Dua vendor asli dengan nama sama tetap tampil dua-duanya; datanya harus digabung manual.
- Partner yang dibuat dari Contacts dan belum pernah dipakai di pembelian tidak tampil. Buat vendor dari menu Vendors atau tombol "+".
- Pilihan penerima di dialog kirim email PO dan API tidak berubah.

---

## 16. Bug — Notifikasi "Order confirmed" muncul saat PO baru To Approve

**Modul:** Purchases → Quotations / Purchase Orders
**Tanggal:** 2026-12-25

Tombol dan notifikasi memakai satu teks untuk semua hasil. Sekarang teksnya mengikuti status PO:

| Aksi | Tombol | Notifikasi before | Notifikasi after |
|---|---|---|---|
| Draft → To Approve | Confirm Order | Order confirmed | Order sent for approval |
| To Approve → Purchase Order | Confirm Order → **Approve** | Order confirmed | Order approved |
| Draft/Sent → Purchase Order | Confirm Order | Order confirmed | Order confirmed |

Hanya teks yang berubah; alur approval tetap sama.

| File | Perubahan |
|---|---|
| `.../OrderResource/Actions/ConfirmAction.php` | Label dan notifikasi sesuai status |
| `plugins/webkul/purchases/resources/lang/{en,ar,es,fr,pt_BR}/.../order/actions/confirm.php` | Key `approve-label`, `to-approve`, `approved` |
| `plugins/webkul/purchases/tests/Feature/Filament/PurchaseOrderResourceTest.php` | +3 test |

---

## 17. Bug — Quantity komponen yang diketik tertimpa saat disimpan bersama Quantity producing

**Modul:** Manufacturing → Operations → Manufacturing Orders → Edit
**Tanggal:** 2026-12-25
**Asal:** ditemukan saat uji manual bug bagian 13, bukan dari tiket QA.

### 17.1 Masalah

Baris komponen disimpan lebih dulu, lalu perubahan Quantity producing menghitung ulang konsumsi dan menimpa angka yang diketik. Tidak ada peringatan, karena hasil hitungan sama dengan To Consume. Akibatnya stok dan Consumption Efficiency bisa salah.

### 17.2 Before / After

Contoh: To Consume 1200, Quantity producing diisi 1000 (penuh), Quantity komponen diketik 1100, lalu Save satu kali.

| | Before | After |
|---|---|---|
| Quantity komponen tersimpan | 1200 | 1100 |
| Komponen yang tidak diketik | Dihitung otomatis | Tetap dihitung otomatis |

Berlaku untuk BoM dengan dan tanpa **Actual quantity**.

### 17.3 File terdampak

| File | Perubahan |
|---|---|
| `.../ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` | Mencatat komponen yang diketik |
| `.../ManufacturingOrderResource/Pages/EditManufacturingOrder.php` | `handleRecordUpdate()` mengembalikan angka yang diketik |
| `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderActualQuantityTest.php` | +4 test |

---

## 18. ERP-100 — Tombol Create Manufacturing Order di komponen MO

**Modul:** Manufacturing → Operations → Manufacturing Orders → Edit (tab Components)
**Tanggal:** 2026-12-26

### 18.1 Before / After

| | Before | After |
|---|---|---|
| Ikon di baris komponen yang kurang | Create Purchase, Delete | Create Purchase, **Create Manufacturing Order**, Delete |
| Membuat MO untuk komponen yang kurang | Manual dari menu MO | Klik ikon → konfirmasi → MO **Draft** sebesar kekurangan, origin = nomor MO asal |

### 18.2 Aturan

- Ikon tampil bila komponen kurang (hitungan sama dengan Create Purchase) dan user boleh membuat MO.
- Produk **tanpa BoM**: klik ikon menampilkan peringatan "Cannot create a manufacturing order" dan MO tidak dibuat.
- Ikon hilang selama MO komponen dari MO asal yang sama masih terbuka, supaya tidak dobel. Muncul lagi bila MO itu Cancelled, atau Done tetapi komponen masih kurang.
- MO tidak di-confirm otomatis (sama dengan ERP-59). Pembuatan memakai `SaleOrderManufacturer::createManufacturingOrder()`.
- MO baru tidak di-chain ke MO asal. Setelah selesai, klik **Check Availability** di MO asal.

### 18.3 File terdampak

| File | Perubahan |
|---|---|
| `.../ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` | Aksi `createManufacturingOrder` |
| `plugins/webkul/manufacturing/src/Services/SaleOrderManufacturer.php` | `createForShortage()` |
| `plugins/webkul/manufacturing/resources/lang/{en,ar,es,fr,pt_BR}/.../manufacturing-order.php` | Teks tombol, konfirmasi, notifikasi |
| `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderCreateManufacturingOrderTest.php` | 5 test (baru) |

### 18.4 Pengujian manual

1. Siapkan komponen yang punya BoM dan stoknya kurang.
2. Buat MO yang memakai komponen itu, **Confirm**, lalu buka halaman **Edit** → tab **Components**.
3. Klik ikon gudang di samping ikon keranjang → **Confirm**.
4. Klik **Open** di notifikasi: MO baru berstatus **Draft**, qty sebesar kekurangan.
5. Kembali ke MO asal: ikon tersebut sudah tidak tampil.
6. Buka MO yang komponennya kurang dan tidak punya BoM, klik ikon gudang: muncul peringatan, tidak ada MO baru.

---

## 19. ERP-97 — Delivery tetap "Waiting Another Operation" setelah MO Done

**Modul:** Manufacturing → Operations → Manufacturing Orders, Inventory → Operations → Deliveries
**Tanggal:** 2026-12-26

### 19.1 Penyebab

MO otomatis dari Sales Order (ERP-59) berstatus Draft. Saat MO Draft diedit (qty, BoM, dll.), finished move-nya dihapus lalu dibuat ulang, tetapi hubungannya ke delivery tidak ikut dibuat ulang. Delivery menunggu MO yang sudah tidak terhubung, sehingga **Check Availability** tidak berefek.

### 19.2 Before / After

| | Before | After |
|---|---|---|
| MO Draft diedit, lalu Done | Delivery tetap Waiting, qty 0 | Delivery **Ready**, lot hasil produksi ter-reserve |
| Produksi 98 dari pesanan 100 | Delivery tetap Waiting, qty 0 | 98 ter-reserve, delivery **Ready** (kebijakan kirim parsial) |
| Delivery lama yang sudah putus | Pilih lot manual | `php artisan migrate`, lalu klik **Check Availability** |

### 19.3 File terdampak

| File | Perubahan |
|---|---|
| `plugins/webkul/manufacturing/src/Models/Order.php` | `chainFinishedMovesToDestinations()`, dipanggil setiap finished move dibuat ulang |
| `plugins/webkul/manufacturing/database/migrations/2026_12_26_000001_relink_deliveries_to_manufacturing_orders.php` | **Baru**: menyambungkan ulang delivery terbuka yang sudah putus |
| `plugins/webkul/manufacturing/src/ManufacturingServiceProvider.php` | Daftarkan migrasi |
| `plugins/webkul/manufacturing/tests/Feature/SaleOrderAutoManufacturingTest.php` | +3 test |

### 19.4 Pengujian manual

1. Confirm SO untuk produk ber-route **Manufacture**. MO Draft dan delivery **Waiting** terbentuk.
2. Buka MO → **Edit**, ubah **Quantity**, lalu **Save**.
3. **Confirm** MO dan selesaikan sampai **Done**.
4. Buka delivery SO: status **Ready**, dan lot hasil produksi sudah terisi.
5. Delivery lama yang putus: jalankan `php artisan migrate`, buka delivery, klik **Check Availability** → **Ready**.

### 19.5 Batasan

- Check Availability tetap tidak menampilkan pesan bila tidak ada stok yang bisa di-reserve (berlaku untuk semua transfer).
- Bila produk MO diganti saat Draft, MO tidak disambungkan ke delivery produk lama.

---

## 20. ERP-98 — Company kosong setelah memilih produk di form BoM

**Modul:** Manufacturing → Products → Bills of Materials (Create / Edit), Products → tab Bills of Materials
**Tanggal:** 2026-12-26

### 20.1 Penyebab

Produk yang dipakai bersama antar-company tidak punya Company. Saat produk itu dipilih, nilai kosongnya menimpa Company di form BoM.

### 20.2 Before / After

| | Before | After |
|---|---|---|
| Pilih produk/varian tanpa Company | Company di form menjadi kosong, BoM gagal disimpan | Company di form tetap terisi |
| Pilih produk/varian yang punya Company | Company mengikuti produk | Sama (tidak berubah) |
| Create BoM dari halaman produk tanpa Company | Company kosong | Terisi company aktif |

### 20.3 File terdampak

| File | Perubahan |
|---|---|
| `.../BillsOfMaterialResource/Schemas/BillOfMaterialForm.php` | Company form dipertahankan bila produk/varian tidak punya Company |
| `.../ProductResource/Pages/ManageBillsOfMaterials.php` | Company default ke company aktif |
| `plugins/webkul/manufacturing/tests/Feature/Filament/BillOfMaterialCompanyTest.php` | 3 test (baru) |

### 20.4 Pengujian manual

1. Siapkan produk dengan **Company** kosong.
2. Buka **Bills of Materials** → **Create**, pastikan Company terisi, lalu pilih produk itu.
3. Company tetap terisi dan BoM bisa disimpan.

---

## 21. ERP-66 — Approval berjenjang (tahap 1: Purchase Order)

**Modul:** Settings → Purchase → Manage Orders, Purchase → Orders → Quotations / Purchase Orders
**Tanggal:** 2026-12-26

SO (bagian 22) dan MO (bagian 23) memakai trait, tombol, dan field setting yang sama.

### 21.1 Before / After

| | Before | After |
|---|---|---|
| Jumlah jenjang | Satu | Diatur di setting, berurutan dari atas ke bawah |
| Penyetuju | Semua user berakses GLOBAL/GROUP | User yang dipilih per jenjang, cukup satu yang setuju |
| Ambang | Satu **Minimum Amount** | Per jenjang, dalam mata uang company; di bawah ambang jenjang dilewati |
| Menolak | Cancel | **Reject** dengan alasan, PO kembali ke Draft |

### 21.2 Aturan

- Toggle mati: PO langsung dikonfirmasi. Toggle nyala tanpa jenjang: approval satu tingkat yang lama.
- **Confirm** mengajukan PO. Approve terakhir langsung menjadikannya Purchase Order dan membuat receipt.
- Jenjang disalin ke PO saat diajukan. Perubahan setting hanya berlaku untuk pengajuan berikutnya.
- PO yang menunggu tidak bisa diedit siapa pun. Setelah Reject, pengajuan mulai lagi dari jenjang pertama.
- Penyetuju yang sedang giliran mendapat activity dan notifikasi. Approve/Reject tercatat di Chatter.
- Toggle dimatikan saat PO menunggu: tombol **Confirm** muncul lagi dan PO langsung dikonfirmasi.

### 21.3 File terdampak

| File | Perubahan |
|---|---|
| `plugins/webkul/support/src/Traits/HasApprovalSteps.php` | **Baru**: logika jenjang, dipakai bersama |
| `plugins/webkul/support/src/Filament/Actions/{ApproveAction,RejectAction}.php` | **Baru**: tombol header |
| `plugins/webkul/support/src/Filament/Forms/Components/ApprovalLevels.php` | **Baru**: repeater jenjang di setting |
| `plugins/webkul/support/resources/lang/{en,ar,es,fr,pt_BR}/approval.php` | **Baru**: teks |
| `plugins/webkul/purchases/src/Services/OrderWorkflow.php`, `Models/Order.php`, `PurchaseOrder.php` | Alur confirm berjenjang |
| `plugins/webkul/purchases/src/Settings/OrderSettings.php`, `.../Pages/ManageOrders.php` | Setting `approval_levels` |
| `.../OrderResource/{Actions/ConfirmAction,Pages/EditOrder,Pages/ViewOrder,Schemas/OrderForm,Schemas/OrderInfolist}.php` | Tombol dan stepper |
| `plugins/webkul/purchases/database/{migrations,settings}/2026_12_27_100000_*` | **Baru**: kolom `approval_steps` dan setting |
| `plugins/webkul/purchases/tests/Feature/Filament/PurchaseOrderApprovalLevelsTest.php` | **Baru**: 9 test |

### 21.4 Pengujian manual

1. Jalankan `php artisan migrate`.
2. **Settings → Purchase → Manage Orders**: nyalakan **Purchase Order Approval**, tambah jenjang Manager (ambang 0) dan Direktur (ambang 50.000.000), lalu simpan.
3. Buat PO 60 juta, klik **Confirm Order**: stepper menampilkan "Waiting: Manager (1/2)".
4. Login sebagai Direktur: **Approve** dan **Reject** belum tampil.
5. Login sebagai Manager, klik **Approve**: giliran pindah ke Direktur.
6. Login sebagai Direktur, klik **Approve**: PO menjadi **Purchase Order** dan receipt terbentuk.
7. Ulangi dengan PO 20 juta: selesai setelah Manager. Coba **Reject**: PO kembali ke Draft, alasan ada di Chatter.

### 21.5 Batasan

- Pilihan penyetuju hanya user berakses GLOBAL/GROUP, dan user itu tetap perlu izin melihat PO. Penyetuju GROUP hanya bisa membuka PO timnya.
- Bila semua penyetuju sebuah jenjang tidak aktif, Cancel lalu kembalikan ke Draft dan ajukan ulang.

---

## 22. ERP-66 — Approval berjenjang (tahap 2: Sales Order)

**Modul:** Settings → Sales → Manage Quotation & Order, Sales → Orders → Quotations, CRM → Sales → Quotations
**Tanggal:** 2026-12-26

Aturan jenjang, ambang, Approve/Reject, dan activity sama dengan PO (lihat bagian 21).

### 22.1 Before / After

| | Before | After |
|---|---|---|
| Confirm Quotation | Langsung menjadi Sales Order | Bila approval nyala, menunggu di status baru **To Approve** |
| Delivery / procurement | Dibuat saat Confirm | Dibuat setelah jenjang terakhir setuju |
| Setting | Tidak ada | Section **Approval**: toggle dan daftar jenjang, minimal satu bila toggle nyala |

### 22.2 Aturan

- Toggle mati: Confirm langsung menjadi Sales Order, seperti sebelumnya.
- Ambang dibandingkan dengan total order dalam mata uang company.
- Quotation yang menunggu tidak bisa diedit atau dikirim ulang lewat **Confirm**, tetapi bisa di-**Cancel**.
- Reject mengembalikan ke status **Quotation**.
- Quotation yang menunggu tetap dihitung sebagai quotation di tab daftar, dashboard Sales, dan dashboard tim CRM.
- Bulk confirm di CRM menyebutkan berapa yang dikonfirmasi dan berapa yang dikirim untuk approval.
- API: `confirm` mengembalikan `state: to_approve`, `update` ditolak (403) selama menunggu, `cancel` tetap boleh.

### 22.3 File terdampak

| File | Perubahan |
|---|---|
| `plugins/webkul/sales/src/Enums/OrderState.php` | Status `TO_APPROVE` |
| `plugins/webkul/sales/src/Services/OrderWorkflow.php`, `SaleManager.php`, `Models/Order.php` | Alur confirm berjenjang |
| `plugins/webkul/sales/src/Settings/QuotationAndOrderSettings.php`, `.../Pages/ManageQuotationAndOrder.php` | Setting `enable_order_approval` dan `approval_levels` |
| `.../QuotationResource.php`, `.../QuotationResource/{Actions,Pages,Schemas}` | Tombol, stepper, kunci edit |
| `plugins/webkul/sales/src/Http/Controllers/API/V1/OrderController.php` | Pesan dan batasan API |
| `plugins/webkul/crm/src/...` (`ConfirmAction`, `ConfirmQuotationsBulkAction`, `TeamOrderScope`, `TeamDashboard`) | Mengikuti status baru |
| `plugins/webkul/sales/database/{migrations,settings}/2026_12_27_110000_*` | **Baru**: kolom `approval_steps` dan setting |
| `plugins/webkul/sales/tests/Feature/Filament/QuotationApprovalLevelsTest.php` | **Baru**: 7 test |

### 22.4 Pengujian manual

1. Jalankan `php artisan migrate`.
2. **Settings → Sales → Manage Quotation & Order**: nyalakan toggle di section **Approval**, isi jenjang, simpan.
3. Confirm quotation di atas ambang: stepper menampilkan jenjang yang ditunggu dan delivery belum ada.
4. Setujui dengan user tiap jenjang secara berurutan: status menjadi **Sales Order** dan delivery terbentuk.
5. Coba **Reject**: kembali ke **Quotation**, alasan ada di Chatter.

---

## 23. ERP-66 — Approval berjenjang (tahap 3: Manufacturing Order)

**Modul:** Settings → Manufacturing → Manage Operations, Manufacturing → Operations → Manufacturing Orders
**Tanggal:** 2026-12-26

Aturan jenjang, ambang, Approve/Reject, dan activity sama dengan PO (lihat bagian 21).

### 23.1 Before / After

| | Before | After |
|---|---|---|
| Confirm MO | Langsung **Confirmed** | Bila approval nyala, menunggu di status baru **To Approve** |
| Work Order | Bisa dimulai setelah Confirm | Bisa dimulai setelah jenjang terakhir setuju |
| Setting | Tidak ada | Section **Approval** di bawah toggle **Byproducts**, minimal satu jenjang bila nyala |

### 23.2 Aturan

- Toggle mati: Confirm langsung, seperti sebelumnya.
- Ambang dibandingkan dengan estimasi biaya produksi: komponen + operasi, angka yang sama dengan halaman **Overview**.
- Selama menunggu, MO tidak bisa diedit, di-Plan, atau di-Start, dan stok komponen belum dipesan. **Cancel** tetap boleh.
- Reject mengembalikan MO ke **Draft**.
- Approval timbangan SPV (raw material / milling) terpisah dan tidak menahan Confirm.
- Di layar barcode, MO yang menunggu tidak punya tombol; Approve dilakukan di halaman MO.

### 23.3 File terdampak

| File | Perubahan |
|---|---|
| `plugins/webkul/manufacturing/src/Enums/ManufacturingOrderState.php` | Status `TO_APPROVE` |
| `plugins/webkul/manufacturing/src/Services/OrderWorkflow.php`, `ManufacturingManager.php` | Alur confirm dan plan berjenjang |
| `plugins/webkul/manufacturing/src/Models/{Order,Move,WorkOrder}.php` | Trait approval, `estimatedCost()` (dipindah dari halaman Overview) |
| `plugins/webkul/manufacturing/src/Settings/OperationSettings.php`, `.../Pages/ManageOperations.php` | Setting `enable_order_approval` dan `approval_levels` |
| `.../Operations/Actions/{Confirm,Plan,Start,Unplan}Action.php`, `.../ManufacturingOrderResource*`, `.../WorkOrderResource/*` | Tombol, stepper, kunci edit |
| `plugins/webkul/manufacturing/database/{migrations,settings}/2026_12_27_120000_*` | **Baru**: kolom `approval_steps` dan setting |
| `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderApprovalLevelsTest.php` | **Baru**: 8 test |

### 23.4 Pengujian manual

1. Jalankan `php artisan migrate`.
2. **Settings → Manufacturing → Manage Operations**: nyalakan toggle di section **Approval**, isi jenjang, simpan.
3. Buat MO, cek total biaya di **Overview**, lalu **Confirm**: stepper menampilkan jenjang yang ditunggu.
4. Pastikan **Plan** dan **Start** belum tampil, juga tombol mulai di daftar Work Orders.
5. Setujui berurutan: MO menjadi **Confirmed**. Coba juga **Reject**: kembali ke **Draft**, alasan ada di Chatter.

---

## 24. ERP-131 — Tanggal mundur 7 jam saat kirim sebagian

**Modul:** Inventory → Operations → Deliveries / Receipts
**Tanggal:** 2026-12-26

### 24.1 Penyebab

`Move::split()` menyalin move lewat `toArray()`, yang mengubah tanggal ke format JSON (UTC). Nilai itu lalu disimpan sebagai jam lokal, sehingga mundur 7 jam di `Asia/Jakarta` setiap kali dipecah. Sekarang nilai asli disalin lewat `getAttributes()`.

### 24.2 Before / After

| | Before | After |
|---|---|---|
| Scheduled At di transfer asal dan backorder | Mundur 7 jam tiap pemecahan | Tetap |
| `reservation_date` di move pecahan | Mundur satu hari | Tetap |
| Receipt sebagian | Sama bermasalahnya | Tetap |

### 24.3 File terdampak

| File | Perubahan |
|---|---|
| `plugins/webkul/inventories/src/Models/Move.php` | `split()` memakai `getAttributes()` |
| `plugins/webkul/inventories/tests/Feature/Workflows/BackorderDatesTest.php` | **Baru**: delivery dan receipt, dua kali sebagian, zona waktu `Asia/Jakarta` |

### 24.4 Pengujian manual

1. Pastikan `APP_TIMEZONE=Asia/Jakarta`.
2. Buka delivery **Ready** yang quantity-nya kurang dari permintaan, catat **Scheduled At** di tab **Additional Information**.
3. **Validate**, lalu **Confirm** untuk membuat backorder.
4. **Scheduled At** di delivery asal dan backorder sama dengan catatan. Ulangi sekali lagi dari backorder, dan coba juga di receipt.

### 24.5 Batasan

Data lama yang tanggalnya sudah terlanjur mundur tidak diperbaiki otomatis.

---

## Catatan lingkungan lokal

- `.env.testing` → database test `aerouserp_test` (tidak di-commit).
- `docs/superpowers/plans/localpath.md` → catatan pribadi, dimasukkan ke `.gitignore`.
