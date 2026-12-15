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

## Catatan lingkungan lokal

- `.env.testing` → database test `aerouserp_test` (tidak di-commit).
- `docs/superpowers/plans/localpath.md` → catatan pribadi, dimasukkan ke `.gitignore`.
