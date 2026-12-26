# Kustomisasi lokal Aureus ERP

File ini mencatat perubahan kita pada kode upstream Aureus ERP, supaya tidak hilang saat update.

**Setelah update Aureus:**
1. Cek setiap entri di bawah dan pastikan perubahannya masih ada. Pasang ulang kalau tertimpa.
2. Jalankan test di bagian "Cara cek" setiap entri.

---

## Task 54: Toggle By-products di Pengaturan

**Masalah:** fitur by-product sudah ada, tetapi toggle-nya disembunyikan (`->hidden()`). Akibatnya admin hanya bisa menyalakannya lewat tinker.

**File upstream yang diubah:**
- `plugins/webkul/manufacturing/src/Filament/Clusters/Settings/Pages/ManageOperations.php`
  - `->hidden()` dihapus dari `Toggle::make('enable_byproducts')`.
  - Toggle dipindah tepat di bawah `enable_work_orders`, di atas `enable_work_order_dependencies`.

**File test baru:**
- `plugins/webkul/manufacturing/tests/Feature/Filament/ManageOperationsSettingsTest.php`

**Hasil:**
- Menu **Settings → Manufacturing → Manage Operations** punya toggle **Byproducts** di bawah **Work Orders**.
- Saat toggle menyala, tab **By-products** muncul di form BoM dan tab **By-Products** muncul di form MO. Logika tab ini sudah ada di upstream (`BillOfMaterialForm.php` dan `ManufacturingOrderForm.php`, lewat `enable_byproducts`).

**Cara cek:**
```
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/ManageOperationsSettingsTest.php
```

---

## Task 53: Operasi by-product tidak hilang

**Masalah:** operasi by-product harus tersimpan di `mo_operation_id`. Hook `saving` di `Move` tidak boleh menimpanya kalau by-product tidak punya baris BoM.

**File upstream yang diubah:** tidak ada, karena perbaikannya sudah ada di upstream:
- `plugins/webkul/manufacturing/src/Models/Order.php`: `getMovesFinishedValues()` mengisi `mo_operation_id` dari `$byproduct->operation_id`.
- `plugins/webkul/manufacturing/src/Models/Move.php`: hook `saving` berupa `bomLine?->operation_id ?? mo_operation_id`.

**Test regresi yang ditambahkan:**
- `plugins/webkul/manufacturing/tests/Feature/Workflows/ManufacturingOrderTest.php`, test *"keeps the charcoal dust by-product on its grinding operation …"*.
- Skenarionya debu arang dari operasi penyerbukan. Test ini mengecek bahwa nilainya bertahan saat jumlah MO diubah, saat work order dibuat dan selesai, sampai produksi selesai.

- Test *"keeps the by-product on its second operation in a two-operation bill of material, picked with the production quantity once work starts"*: by-product di operasi kedua tetap tercatat di operasi itu dan terhubung ke work order-nya.
  - Test ini juga mendokumentasikan perilaku bawaan: by-product sudah ter-pick saat work order **pertama** di-Start. Penyebabnya, `WorkOrder::start()` mengisi `quantity_producing` MO, lalu `Order::setQuantityProducing()` menandai semua bahan dan by-product sekaligus. Perilaku ini sama dengan Odoo community dan sengaja **tidak** diubah. Jadi `is_picked` bukan bukti operasinya benar; buktinya `mo_operation_id` dan `work_order_id`.

**Cara cek:** kalau test ini gagal setelah update, periksa dua lokasi di atas.
```
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Workflows/ManufacturingOrderTest.php --filter="charcoal dust|two-operation"
```

---

## Task 55: Work Order tidak macet menunggu bahan

**Masalah:** setelah MO di-Confirm, Work Order bisa tertahan di status **Waiting for components** walaupun bahan sudah lengkap. Seharusnya statusnya **Ready**. Kasus nyatanya (MO/00013): stok Arang ditambah lewat **Update Quantity** (penyesuaian stok), tapi move bahan MO tidak di-reserve ulang. Akibatnya Work Order baru jadi Ready setelah **Check Availability** diklik manual. Tidak ada tombol baru; yang berubah hanya kolom **Status** di **Manufacturing → Operations → Work Orders** dan di tab **Work Orders** pada MO.

**Yang sudah ada di upstream (tidak diubah):**
- `plugins/webkul/manufacturing/src/Models/Order.php`:
  - Hook `updated`, saat `state` berubah: `unsetRelation('rawMaterialMoves')` dijalankan sebelum `computeReservationState()`.
  - `syncWorkOrdersAvailability()` menurunkan `reservation_state` MO ke `production_availability` setiap Work Order, lalu `WorkOrder::computeState()` mengubah statusnya menjadi `ready`.
- `plugins/webkul/manufacturing/src/Observers/MoveObserver.php`: setiap move bahan berubah, reservasi MO dihitung ulang dan `syncWorkOrdersAvailability()` dipanggil.
- Penerimaan barang (Receipt di-Validate) sudah me-reserve move yang menunggu lewat `MoveCompleter::reserveWaitingOnRestock()`.

**File upstream yang diubah:**
- `plugins/webkul/inventories/src/Services/MoveReserver.php`: metode publik baru `reserveWaitingOnRestock(Collection $productLocationPairs)`. Isinya query "move make-to-stock yang menunggu produk X di lokasi Y" yang dipindah dari `MoveCompleter`, lalu me-reserve move tersebut.
- `plugins/webkul/inventories/src/Services/MoveCompleter.php`: `reserveWaitingOnRestock()` sekarang memanggil metode di `MoveReserver` (perilaku Receipt tidak berubah). Import `ProcureMethod` dan `ReservationMethod` dihapus karena tidak dipakai lagi.
- `plugins/webkul/inventories/src/Models/ProductQuantity.php`: di akhir `applyCountedDifference()`, kalau stok **bertambah** di lokasi **internal**, panggil `MoveReserver::reserveWaitingOnRestock()` untuk produk dan lokasi itu. Ini mencakup **Update Quantity** dan edit On Hand di halaman Quantities. Setelah move ter-reserve, `MoveObserver` membuat Work Order jadi Ready.

**Test regresi yang ditambahkan** di `plugins/webkul/manufacturing/tests/Feature/Workflows/ManufacturingOrderTest.php`:
- *"readies the work order when the missing components are added through a stock quantity update"*: meniru Update Quantity. Test ini **gagal sebelum perbaikan** (move tetap `partially_assigned`) dan lulus sesudahnya.
- *"readies the work order when its components are reserved from inventory without checking availability"*: jalur `MoveObserver`.
- *"readies the work order on confirmation even when the draft component moves were already loaded"*: `unsetRelation` di hook `updated`.
- *"keeps the work order waiting until every component is reserved"*: Work Order baru Ready setelah **semua** komponen ter-reserve.

Pengecekan balik: kalau `syncWorkOrdersAvailability()` di `MoveObserver` dihapus, 2 test gagal. Kalau `unsetRelation('rawMaterialMoves')` di `Order` dihapus, 1 test gagal.

**Cara cek:** kalau test ini gagal setelah update, periksa lokasi-lokasi di atas.
```
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Workflows/ManufacturingOrderTest.php --filter="readies|every component"
```

---

## Hapus MO: pesan jelas, bukan error Laravel

**Masalah:** aksi **Delete** di daftar Manufacturing Orders tetap muncul untuk MO yang sudah Confirmed/Done/Cancelled. Kalau diklik, database menolak (foreign key `manufacturing_work_orders.manufacturing_order_id` bersifat `restrictOnDelete`), dan yang tampil halaman error SQL Laravel.

**File upstream yang diubah:**
- `plugins/webkul/manufacturing/src/Models/Order.php`: metode baru `isDeletable()`, `true` hanya untuk MO **Draft**.
- `plugins/webkul/manufacturing/src/Filament/Clusters/Operations/Resources/ManufacturingOrderResource/Tables/ManufacturingOrdersTable.php`:
  - **Delete per baris:** untuk MO bukan Draft, modal konfirmasi diganti pesan *"Manufacturing order cannot be deleted. … Cancel it instead."*, tanpa tombol Delete (hanya **Close**). Untuk MO Draft, modal dan perilakunya tetap seperti bawaan.
  - **Pengaman tambahan:** kalau penghapusan tetap gagal karena data terkait (`QueryException`), muncul notifikasi merah, bukan error Laravel.
  - **Delete massal:** hanya MO Draft yang dihapus. MO lain dilewati, dan jumlahnya dilaporkan di notifikasi.
- `plugins/webkul/manufacturing/resources/lang/en/filament/clusters/operations/resources/manufacturing-order.php`: teks pesan baru (`table.actions.delete.not-deletable.*`, `table.actions.delete.failed.*`, `table.bulk-actions.delete.not-deletable`, `table.bulk-actions.delete.failed`).

**File test baru:** `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderDeleteTest.php` (5 test). Dengan tabel versi upstream, 3 di antaranya gagal.

**Cara cek:**
```
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderDeleteTest.php
```

---

## Task 56: Check Availability di halaman MO

**Permintaan:** tombol **Check Availability** di header MO, di antara **Confirm** dan **Plan**. Tombol hanya muncul setelah MO dikonfirmasi dan masih ada bahan yang belum teralokasi. Kalau diklik, Work Order yang bahannya lengkap langsung Ready. Terjemahan untuk 5 bahasa. Kekurangan bahan tetap ditandai di tab **Components**, kolom **To Consume**.

**Yang sudah ada di upstream (tidak diubah):**
- Tombol di header `ViewManufacturingOrder.php` dan `EditManufacturingOrder.php`, urutannya Confirm → Check Availability → Plan.
- Aksinya `Filament/Clusters/Operations/Actions/CheckAvailabilityAction.php` → `Manufacturing::checkAvailabilityManufacturingOrder()` → `OrderWorkflow::checkAvailability()`: reserve bahan lalu `syncWorkOrdersAvailability()` (Work Order jadi Ready, lihat Task 55).
- Terjemahan label dan notifikasi tombol untuk en, ar, es, fr, pt_BR di `resources/lang/*/filament/clusters/operations/actions/check-availability.php`.

**Celah yang ditutup:** ikon ⚠ di kolom **To Consume** dulu hanya muncul saat MO **Draft**, dan hanya di halaman Edit. Setelah Confirm, saat tombol Check Availability justru tampil, tanda kekurangannya hilang. Halaman View juga tidak punya tanda sama sekali.

**File upstream yang diubah:**
- `plugins/webkul/manufacturing/src/Models/Move.php`: metode baru `isAwaitingReservation()`. Nilainya `true` untuk move bahan berstatus waiting/confirmed/partially_assigned yang `quantity`-nya masih di bawah `product_uom_qty`. Aturan ini dipakai bersama oleh tombol dan tanda, jadi keduanya selalu konsisten.
- `plugins/webkul/manufacturing/src/Filament/Clusters/Operations/Actions/CheckAvailabilityAction.php`: `hidden()` memakai `isAwaitingReservation()`.
- `.../ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` (halaman Edit):
  - Setelah Confirm, ikon ⚠ juga muncul di To Consume untuk bahan yang belum teralokasi penuh, dengan tooltip *"Not fully reserved: 4 of 10 kg reserved"*.
  - Perilaku saat Draft tidak berubah.
  - Helper baru: `notReservedTooltip()` dan `shortageIcon()`.
- `.../ManufacturingOrderResource/Schemas/ManufacturingOrderInfolist.php` (halaman View): kolom To Consume berwarna kuning dengan ikon ⚠ dan tooltip yang sama.
- `plugins/webkul/manufacturing/resources/lang/{en,ar,es,fr,pt_BR}/filament/clusters/operations/resources/manufacturing-order.php`: key baru `form.tabs.components.columns.to-consume-not-reserved-tooltip`.

**File test baru:** `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderCheckAvailabilityTest.php` (15 test). Setiap skenario dijalankan di halaman Edit dan View:
- Urutan header: Confirm → Check Availability → Plan.
- Tombol tersembunyi saat MO Draft, dan saat semua bahan sudah ter-reserve.
- Tombol tampil saat stok kurang, dan tanda ⚠ beserta tooltip-nya ada di To Consume.
- Setelah restock, tombol diklik: notifikasi muncul, move `assigned`, Work Order **Ready**, lalu tombol dan tanda hilang.
- Label tombol dan tooltip baru diterjemahkan di 5 bahasa.

Mutation check: kalau tanda di Form dan Infolist dimatikan, 2 test tanda gagal.

**Cara cek:**
```
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderCheckAvailabilityTest.php
```

---

## ERP-42: Nomor batch per kategori

**Permintaan:** nomor lot dari MO tidak lagi berurutan per produk (`0001`, `0002`, …), tapi mengikuti sequence **kategori produk**. Raw material, semi-finished, dan finished goods punya urutan sendiri. Prefix memakai kode perusahaan, dan urutannya lewat `SequenceService`. Tidak ada menu baru.

**Cara kerja:**
- Tiga kategori produk dibuat otomatis di bawah `All`: `All / Raw Material`, `All / Semi-finished`, `All / Finished Goods`. User menentukan jenis batch dengan memilih **Category** di form produk.
- Setiap kategori punya satu sequence *scoped* (`SequenceService::ensureFor()` / `nextFor()`, scope = `Webkul\Product\Models\Category`, per perusahaan). Di **Settings → Sequences** muncul 3 baris (*Batch: Raw Material*, dst.) dengan kolom **Applies To** = nama kategori.
- Prefix default `{kode perusahaan}/RM/`, `/SF/`, `/FG/`, padding 5 → `MC/FG/00001`. Bisa diubah di Settings → Sequences, termasuk placeholder `%(year)`.
- **Subkategori ikut induknya**: produk di `All / Finished Goods / Briket` memakai sequence Finished Goods.
- **Produk di luar tiga kategori** (mis. `All / Saleable`) tetap memakai penomoran lama per produk (`Lot::getNextSerial()`), jadi produksi tidak terhenti.
- **Kode perusahaan** = huruf awal tiap kata nama perusahaan (satu kata → 3 huruf pertama). "My Company" → `MC`. Tabel `companies` tidak punya kolom kode, jadi kode ini hanya dipakai sebagai prefix awal.
- Kalau sequence batch dihapus di Settings, sequence dibuat ulang saat lot berikutnya, dan nomornya melanjutkan lot tertinggi dengan prefix yang sama (`initial_from`), bukan mulai dari 1. Tiga kategori bawaan tetap dikenali sebagai kategori batch walaupun sequence-nya sedang dihapus.
- Lot lama tidak diubah. Lot hanya dibuat otomatis untuk produk ber-tracking *By Lots* / *By Unique Serial Number*.

**File baru:**
- `plugins/webkul/manufacturing/src/Services/LotNumberService.php`: `next()`, `batchCategoryFor()`, `ensureBatchCategories()`, `ensureSequences()`, `ensureSequencesForAllCompanies()`, `companyCode()`.
- `plugins/webkul/manufacturing/database/migrations/2026_12_16_000001_seed_manufacturing_batch_category_sequences.php`: membuat 3 kategori dan sequence-nya untuk setiap perusahaan di database yang sudah ter-install.

**File upstream yang diubah:**
- `plugins/webkul/manufacturing/src/Models/Order.php`: `generateLot()` memakai `LotNumberService::next()` dan mengisi `company_id` lot.
- `plugins/webkul/manufacturing/database/seeders/SequenceSeeder.php`: install baru langsung membuat kategori dan sequence batch.
- `plugins/webkul/manufacturing/src/ManufacturingServiceProvider.php`: migration baru didaftarkan; uninstall ikut menghapus sequence batch (sequence scoped kategori produk). Kategori produknya dibiarkan, karena milik plugin products.
- `.../ManufacturingOrderResource/Schemas/ManufacturingOrderForm.php` dan `ManufacturingOrderInfolist.php`: kolom **Lot/Serial** di tab **Work Orders** (halaman Edit dan View MO), tepat setelah Product. Isinya lot hasil produksi MO, atau `—` kalau belum ada. Label memakai kunci terjemahan `form.tabs.work-orders.columns.lot-serial` yang sudah ada di 5 bahasa tapi sebelumnya tidak dipakai.
- `.../WorkOrderResource/Tables/WorkOrdersTable.php`: kolom **Lot/Serial** di daftar **Operations → Work Orders** sekarang tampil secara default (sebelumnya tersembunyi).

**File test baru:** `plugins/webkul/manufacturing/tests/Feature/Workflows/BatchNumberPerCategoryTest.php` (13 test):
- Tiga kategori di bawah `All`, tiga sequence per perusahaan dengan prefix kode perusahaan dan *Applies To* = nama kategori.
- Lot dari MO: dua produk Finished Goods → `MC/FG/00001`, `MC/FG/00002`; Semi-finished → `MC/SF/00001`; Raw Material → `MC/RM/00001`.
- Subkategori ikut kategori induk.
- Nomor ikut Category, bukan BoM.
- Produk di luar tiga kategori → penomoran lama per produk.
- Prefix yang diubah ikut dipakai; sequence yang dihapus lalu dibuat ulang melanjutkan nomor tertinggi.
- Kode perusahaan dari nama.

**File test baru:** `plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderLotSerialColumnTest.php` (4 test): kolom Lot/Serial di tab Work Orders menampilkan nomor batch di halaman Edit dan View, dan `—` sebelum lot dibuat. Mutation check: kalau kolom di Form dan Infolist dimatikan, 2 test gagal.

**Cara cek:**
```
php artisan migrate
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Workflows/BatchNumberPerCategoryTest.php
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Filament/ManufacturingOrderLotSerialColumnTest.php
```

---

## Infrastruktur test: database terpisah dan `TEST_REUSE_DB`

**Masalah:** test bawaan selalu menjalankan `migrate:fresh` + `erp:install`. Ini pernah menghapus database pengembangan.

**File upstream yang diubah:**
- `plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php`

**File baru:**
- `plugins/webkul/support/tests/Helpers/TestDatabaseGuard.php`

**Test wajib memakai database terpisah (ERP-73).** Di semua mode, test berhenti dengan error sebelum mengubah data kalau:
- nama database sama dengan `DB_DATABASE` di `.env`, atau
- namanya tidak memuat `test` atau `testing` sebagai kata terpisah. `erp_server_test` diterima, `erp_server` dan `latest_erp` ditolak.

Database worker paralel (`<nama>_p<TEST_TOKEN>`) dibuat otomatis dan diterima. Di GitHub Actions, test otomatis memakai `<nama>_test`, jadi workflow tidak perlu diubah.

**Perilaku saat `TEST_REUSE_DB=true`:**
- Test memakai database yang sudah ter-install, tanpa fresh dan tanpa install ulang.
- Kalau database belum ter-install, test berhenti dengan error, bukan menghapus data.
- Setelah test selesai, auto-increment MySQL dikembalikan ke `MAX(id)+1`, supaya ID tidak loncat akibat transaksi test yang di-rollback.
- Tanpa env itu, database test dihapus dan di-install ulang setiap kali test dijalankan, sama seperti upstream.

**Pemakaian lokal:**
- Buat database kosong, misalnya `erp_server_test`.
- Isi `.env.testing` (gitignored) dengan salinan `.env`, lalu ubah `APP_ENV=testing` dan `DB_DATABASE=erp_server_test`.
- Setelah database itu ter-install (sekali menjalankan test sudah cukup), tambahkan `TEST_REUSE_DB=true` supaya test berikutnya lebih cepat.
