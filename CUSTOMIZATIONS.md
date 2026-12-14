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

## Infrastruktur test: `TEST_REUSE_DB`

**Masalah:** test bawaan selalu menjalankan `migrate:fresh` + `erp:install`. Ini pernah menghapus database pengembangan.

**File upstream yang diubah:**
- `plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php`

**Perilaku saat `TEST_REUSE_DB=true`:**
- Test memakai database yang sudah ter-install, tanpa fresh dan tanpa install ulang.
- Kalau database belum ter-install, test berhenti dengan error, bukan menghapus data.
- Setelah test selesai, auto-increment MySQL dikembalikan ke `MAX(id)+1`, supaya ID tidak loncat akibat transaksi test yang di-rollback.
- Tanpa env itu, perilakunya sama persis dengan upstream, jadi CI tidak terpengaruh.

**Pemakaian lokal:**
- Isi `.env.testing` (gitignored) dengan salinan `.env`, ditambah `APP_ENV=testing` dan `TEST_REUSE_DB=true`.
- **Jangan jalankan test tanpa `.env.testing`.** Tanpa file itu, `migrate:fresh` akan jalan di database dari `.env`.
