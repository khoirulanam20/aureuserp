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

**Cara cek:** kalau test ini gagal setelah update, periksa dua lokasi di atas.
```
php artisan test --compact plugins/webkul/manufacturing/tests/Feature/Workflows/ManufacturingOrderTest.php --filter="charcoal dust"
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
