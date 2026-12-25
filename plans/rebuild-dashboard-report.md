# Rencana Rebuild Dashboard & Report — Outside POS

> **Status:** Final Review  
> **Tanggal:** 2026-08-03  
> **Scope:** 8 file backend + 3 file frontend + 1 type definition

---

## 1. Ringkasan Audit Penuh

**26 bug ditemukan** dari audit menyeluruh semua komponen terkait laporan keuangan: Menu, Recipe, BahanBaku, Transaction, CashOut, CashIn, Operational, Cashbon, Absensi, Promo, Variant, Dashboard, Report, Frontend.

| Area                        | Bug Kritis | Bug Sedang | Bug Minor | Total  |
| --------------------------- | :--------: | :--------: | :-------: | :----: |
| Dashboard (Controller + FE) |     3      |     2      |     4     |   9    |
| Report (Controller + FE)    |     3      |     2      |     0     |   5    |
| CashOut                     |     3      |     1      |     0     |   4    |
| Operational                 |     1      |     0      |     0     |   1    |
| CashIn                      |     0      |     1      |     0     |   1    |
| BahanBaku                   |     0      |     1      |     0     |   1    |
| Recipe                      |     0      |     1      |     0     |   1    |
| Menu                        |     0      |     1      |     0     |   1    |
| Transaction API             |     0      |     0      |     1     |   1    |
| Promo                       |     0      |     0      |     0     |   1    |
| Absensi                     |     0      |     0      |     0     |   1    |
| **TOTAL**                   |   **10**   |   **9**    |   **5**   | **26** |

---

## 2. Struktur Data Lengkap

```mermaid
flowchart TB
    subgraph MASTER["📋 Master Data"]
        MENU["Menu<br/>name, price, stock, category_id"]
        CAT["Category<br/>name, position"]
        VAR["Variant → VariantOption<br/>name, price"]
        MENU_OPT["MenuOption (pivot)<br/>menu_id, variant_id"]
        RECIPE["Recipe<br/>menu_id, variant_options_id, instructions"]
        BAHAN["Bahan (pivot recipe-ingredient)<br/>recipe_id, bahan_baku_id, jumlah, satuan"]
        BB["BahanBaku<br/>kode, name, harga, per_unit, stock, satuan"]
    end

    subgraph TRANSAKSI["💳 Transaksi"]
        TX["Transaction<br/>order_id, total_price, discount, payment_method, type, status"]
        TXD["TransactionDetail<br/>transaction_id, menu_id, quantity"]
        TXDV["TransactionDetailVariant<br/>transaction_detail_id, variant_id, variant_options_id"]
        PROMO["Promo<br/>name, code, type, value, max_discount"]
    end

    subgraph KAS["💰 Kas / Keuangan"]
        CD["CashDrawer<br/>opening_balance"]
        CO["CashOut<br/>tanggal, amount, kategori, source, description, bahan_baku_id"]
        CI["CashIn<br/>description, amount"]
        OP["Operational<br/>name, description, harga"]
    end

    subgraph SDM["👥 SDM"]
        USR["User<br/>name, base_gaji, role"]
        ABS["Absensi<br/>user_id, tanggal, shift, jam_masuk"]
        CB["Cashbon<br/>user_id, jumlah, status, tanggal"]
    end

    subgraph RELASI["🔗 Relasi Kunci"]
        MENU -->|hasMany| RECIPE
        MENU -->|belongsToMany via MenuOption| VAR
        RECIPE -->|hasMany| BAHAN
        BAHAN -->|belongsTo| BB
        TX -->|hasMany| TXD
        TXD -->|belongsTo| MENU
        TXD -->|hasMany| TXDV
        TXDV -->|belongsTo| VariantOption
        TX -->|belongsTo| PROMO
    end
```

---

## 3. Arsitektur Target

### 3.1 Rumus Final — Single Source of Truth

```
┌─────────────────────────────────────────────────────┐
│ LAPORAN LABA RUGI                                   │
├─────────────────────────────────────────────────────┤
│ PENDAPATAN                                           │
│   Omset = SUM(transactions.total_price)              │
│           WHERE total_price != 0                     │
│           (diskon sudah termasuk dalam total_price)   │
├─────────────────────────────────────────────────────┤
│ HPP / COST BAHAN                                    │
│   HPP = SUM(cost_by_date dari generateReport)        │
│   HPP = Σ (BB.harga ÷ BB.per_unit) × Bahan.jumlah   │
│           × TXD.quantity                             │
├─────────────────────────────────────────────────────┤
│ LABA KOTOR = Omset − HPP                            │
├─────────────────────────────────────────────────────┤
│ BIAYA-BIAYA                                          │
│   Biaya Gaji = Σ (base_gaji ÷ 26) × hari_hadir       │
│                + bonus FullTime                      │
│   Biaya Operational = Σ operational.harga            │
│   CashOut Operasional = Σ cash_out                   │
│         WHERE kategori = 'Operasional'               │
│   Total Biaya = Gaji + Operational + CO Operasional  │
├─────────────────────────────────────────────────────┤
│ LABA BERSIH = Laba Kotor − Total Biaya               │
└─────────────────────────────────────────────────────┘
```

### 3.2 Diagram Alur Laporan Keuangan

```mermaid
flowchart TB
    subgraph A["1️⃣ PENDAPATAN / OMSET"]
        A1["Transaction.total_price<br/>WHERE total_price != 0"]
    end

    subgraph B["2️⃣ HPP / COST BAHAN"]
        B1["Per transaksi: (BB.harga ÷ BB.per_unit)<br/>× Bahan.jumlah × TXD.quantity"]
        B2["generateReport() — sudah benar ✅"]
        B3["⚠️ Masalah: BB.harga dibaca REAL-TIME"]
    end

    subgraph C["3️⃣ LABA KOTOR"]
        C1["Omset − HPP"]
    end

    subgraph D["4️⃣ BIAYA"]
        D1["Biaya Gaji: (base_gaji÷26)×hadir + FullTime"]
        D2["Biaya Operasional: SUM(operational.harga)"]
        D3["CashOut Operasional"]
        D4["Cashbon: SUM(status='Disetujui')"]
    end

    subgraph E["5️⃣ LABA BERSIH"]
        E1["Laba Kotor − Biaya Gaji − Biaya Operasional − CO Operasional"]
    end

    A --> C
    B --> C
    C --> E
    D --> E
```

---

## 4. Semua Bug Ditemukan — Katalog Lengkap

### 🔴 KRITIS (10 bug)

| #   | File                                                                      | Baris                                                                                        | Masalah                                                                           | Dampak                                                       |
| --- | ------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| 1   | [`DashboardController.php`](app/Http/Controllers/DashboardController.php) | [201](app/Http/Controllers/DashboardController.php:201)                                      | `total_price = (base × qty) + variant` ❌ harus `(base + variant) × qty`          | Semua total di dashboard salah untuk transaksi dengan varian |
| 2   | [`DashboardController.php`](app/Http/Controllers/DashboardController.php) | [58](app/Http/Controllers/DashboardController.php:58)                                        | `Operational::sum('price')` — kolom tidak ada                                     | Selalu return 0                                              |
| 3   | [`ReportController.php`](app/Http/Controllers/ReportController.php)       | [148](app/Http/Controllers/ReportController.php:148)                                         | `cost_operational` harian dihitung sebelum dikurangi CO Operasional               | Laba bersih harian overstated                                |
| 4   | [`CashOutController.php`](app/Http/Controllers/CashOutController.php)     | [48](app/Http/Controllers/CashOutController.php:48)                                          | `$bahanBaku->harga = $item['harga']` — overwrite harga master                     | HPP historis rusak setiap kali restock                       |
| 5   | [`CashOutController.php`](app/Http/Controllers/CashOutController.php)     | [47](app/Http/Controllers/CashOutController.php:47)                                          | `stock += quantity` tanpa konversi `per_unit`                                     | Stok tidak akurat                                            |
| 6   | [`CashOutController.php`](app/Http/Controllers/CashOutController.php)     | [55-61](app/Http/Controllers/CashOutController.php:55)                                       | 1 record CashOut untuk multi-item, `bahan_baku_id` null                           | Data tidak bisa di-trace per bahan                           |
| 7   | [`page.tsx`](resources/js/pages/report/page.tsx)                          | [284](resources/js/pages/report/page.tsx:284), [357](resources/js/pages/report/page.tsx:357) | Est cost hardcode 40% drink, 35% food                                             | Bukan HPP asli                                               |
| 8   | [`page.tsx`](resources/js/pages/report/page.tsx)                          | [300-310](resources/js/pages/report/page.tsx:300)                                            | "Profit" = penjualan − CashOut Bar                                                | Metrik salah — CashOut Bar bukan HPP                         |
| 9   | [`page.tsx`](resources/js/pages/report/page.tsx)                          | [372-382](resources/js/pages/report/page.tsx:372)                                            | "Profit" = penjualan − CashOut Kitchen                                            | Metrik salah — double counting dengan HPP                    |
| 10  | [`ReportController.php`](app/Http/Controllers/ReportController.php)       | [324](app/Http/Controllers/ReportController.php:324)                                         | Recipe Large: `firstWhere('variant_options_id', '!=', null)` selalu ambil pertama | Salah recipe untuk menu dengan >1 varian berbayar            |

### 🟡 SEDANG (9 bug)

| #   | File                                                                      | Baris                                                    | Masalah                                                                                                |
| --- | ------------------------------------------------------------------------- | -------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| 11  | [`DashboardController.php`](app/Http/Controllers/DashboardController.php) | [86,88](app/Http/Controllers/DashboardController.php:86) | Filter `total_price != 0` tidak konsisten: omsetToday tanpa filter, jumlahTransaksiToday dengan filter |
| 12  | [`DashboardController.php`](app/Http/Controllers/DashboardController.php) | [58](app/Http/Controllers/DashboardController.php:58)    | `totalGajiAll` campur biaya operasional: `(Operational::sum / days) × date` — ini bukan gaji           |
| 13  | [`DashboardController.php`](app/Http/Controllers/DashboardController.php) | [27-31](app/Http/Controllers/DashboardController.php:27) | `period` query param di-assign tapi tidak dipakai                                                      |
| 14  | [`ReportController.php`](app/Http/Controllers/ReportController.php)       | [254](app/Http/Controllers/ReportController.php:254)     | `$operator = $isRedem ? '=' : '>'` — transaksi full discount (0) tidak bisa dibedakan dengan redem     |
| 15  | [`CashInController.php`](app/Http/Controllers/CashInController.php)       | [11-17](app/Http/Controllers/CashInController.php:11)    | CashIn tidak dipakai di dashboard/report manapun                                                       |
| 16  | [`BahanBakuController.php`](app/Http/Controllers/BahanBakuController.php) | [21](app/Http/Controllers/BahanBakuController.php:21)    | `$bahan->total = $unitPrice × $stock` tidak digunakan dimanapun selain tampilan index                  |
| 17  | [`RecipeController.php`](app/Http/Controllers/RecipeController.php)       | [49](app/Http/Controllers/RecipeController.php:49)       | Tidak ada validasi duplikat recipe per variant_option                                                  |
| 18  | [`MenuController.php` (API)](app/Http/Controllers/API/MenuController.php) | [48](app/Http/Controllers/API/MenuController.php:48)     | `stock` di Menu diset manual, tidak dihitung dari stok bahan baku — bisa mismatch                      |
| 19  | [`CheckBahanBaku.php`](app/Console/Commands/CheckBahanBaku.php)           | [58](app/Console/Commands/CheckBahanBaku.php:58)         | Alert stok: logic `if ($alertStock >= $item->stock)` — perlu divalidasi ulang                          |

### 🟢 MINOR (5 bug)

| #   | File                                                                                    | Baris                                                             | Masalah                                                                                     |
| --- | --------------------------------------------------------------------------------------- | ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| 20  | [`TransactionController.php` (API)](app/Http/Controllers/API/TransactionController.php) | [54](app/Http/Controllers/API/TransactionController.php:54)       | `sub_total` dikirim tapi tidak ada kolom di migration                                       |
| 21  | [`TransactionController.php` (API)](app/Http/Controllers/API/TransactionController.php) | [143-144](app/Http/Controllers/API/TransactionController.php:143) | Recipe fallback: tidak ada `?? $recipe` — bisa null untuk menu tanpa recipe                 |
| 22  | [`ReportController.php`](app/Http/Controllers/ReportController.php)                     | [360-370](app/Http/Controllers/ReportController.php:360)          | Fallback 40% estimasi untuk produk tanpa resep — emergency fallback, perlu flag `estimated` |
| 23  | [`page.tsx`](resources/js/pages/report/page.tsx)                                        | [294-311](resources/js/pages/report/page.tsx:294)                 | "Total Penjualan" di drink section muncul 2x (duplikasi baris)                              |
| 24  | [`UpadateANdReportStock.php`](app/Console/Commands/UpadateANdReportStock.php)           | [28-31](app/Console/Commands/UpadateANdReportStock.php:28)        | Command `Stock:cron` cuma log "working fine", tidak ada logic                               |
| 25  | `Promo`                                                                                 | -                                                                 | Promo punya relasi di Transaction tapi tidak ada logic diskon di report/dashboard           |

### ℹ️ CATATAN (2 item — bukan bug tapi gap)

| #   | Area         | Catatan                                                                                                                                                                                             |
| --- | ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 26  | HPP Historis | HPP dihitung REAL-TIME dari `BB.harga`. Kalau harga berubah (via overwrite atau update manual), HPP bulan lalu IKUT BERUBAH. Perlu `harga_pokok` di `Bahan` atau `TransactionDetail` di masa depan. |
| 27  | `CashIn`     | Tabel dan halaman ada, tapi tidak terintegrasi ke laporan keuangan. Fungsinya tidak jelas — pemasukan non-transaksi? Scope terpisah.                                                                |

---

## 5. Komponen Tidak Disentuh (Sudah Benar)

| Komponen                    | File                                                                                  | Alasan                                              |
| --------------------------- | ------------------------------------------------------------------------------------- | --------------------------------------------------- |
| `generateReport()`          | [`ReportController:240-487`](app/Http/Controllers/ReportController.php:240)           | HPP akurat dari recipe, chunkById(300)              |
| `splitOmset()`              | [`ReportController:172-236`](app/Http/Controllers/ReportController.php:172)           | Rumus `(base+variant)×qty` benar, pisah Bar/Kitchen |
| `TransactionController` API | [`API/TransactionController.php`](app/Http/Controllers/API/TransactionController.php) | Simpan transaksi + decrement stok solid             |
| All Models                  | `app/Models/*`                                                                        | Relasi benar                                        |
| All Migrations              | `database/migrations/*`                                                               | Skema cukup                                         |
| `CheckBahanBaku` Command    | [`CheckBahanBaku.php`](app/Console/Commands/CheckBahanBaku.php)                       | Notifikasi WhatsApp — di luar scope                 |
| `PoolPrintKitchen`          | [`PoolPrintKitchen.php`](app/Models/PoolPrintKitchen.php)                             | Print dapur — di luar scope                         |

---

## 6. Spesifikasi Rebuild

### 6.1 `DashboardController.php` — Rewrite Total

**File:** [`app/Http/Controllers/DashboardController.php`](app/Http/Controllers/DashboardController.php)

**Perubahan:**

| Sebelum                                       | Sesudah                                                        |
| --------------------------------------------- | -------------------------------------------------------------- |
| `total_price = (base × qty) + variant`        | `(base + variant) × qty`                                       |
| Card "Total" = omset − cashOut                | Card HPP, Laba Kotor, Laba Bersih                              |
| Card "Saldo Operational" = totalGajiAll       | Card "Biaya Operasional", "Biaya Gaji" terpisah                |
| Tidak ada HPP                                 | Panggil `generateReport()` untuk `cost_by_date`                |
| `Operational::sum('price')` — kolom tidak ada | `Operational::sum('harga')`                                    |
| `period` param tidak dipakai                  | Hapus dead code                                                |
| `totalGajiAll` campur operasional             | Pisah: `totalGajiAll` murni gaji, `totalOperational` murni ops |

**Output data baru:**

```php
[
    // Omset
    'omsetToday'           => float,
    'omsetThisMonth'       => float,
    'jumlahTransaksiToday' => int,
    'jumlahTransaksiThisMonth' => int,

    // HPP & Laba (NEW)
    'hppThisMonth'         => float,
    'labaKotorThisMonth'   => float,
    'labaBersihThisMonth'  => float,

    // Biaya
    'totalGajiAll'         => float,  // fix: gaji saja
    'totalOperational'     => float,  // NEW: ops tetap
    'totalCashOut'         => float,
    'cashbon'              => float,

    // Pembayaran
    'totalTransaksiQris'           => float,
    'totalTransaksiCash'           => float,
    'totalTransaksiQrisThisMonth'  => float,
    'totalTransaksiCashThisMonth'  => float,

    // Chart
    'dataOmset'            => OmsetChartData[],
    'dataOmsetLastMonth'   => OmsetChartData[],
    'dataLabaKotor'        => OmsetChartData[],  // NEW
    'dataLabaBersih'       => OmsetChartData[],  // NEW

    // Existing (fix rumus)
    'period'               => ['start' => '', 'end' => ''],
    'categories'           => Category[],
    'txDrink'              => TxMenu[],  // fix: total_price
    'txFood'               => TxMenu[],  // fix: total_price
    'txUnknown'            => TxMenu[],
    'load'                 => array,     // fix: gaji per karyawan
]
```

**Cara hitung HPP bulan ini:**

```php
$reportData = $this->generateReport($startOfPeriod, $endOfPeriod);
$hppThisMonth = $reportData['cost_by_date']->sum();
```

**Cara hitung data laba kotor/bersih harian (untuk chart):**

```php
$dataLabaKotor = $dataOmset->map(function ($item) use ($reportData) {
    $date = $item->date;
    $hpp = $reportData['cost_by_date']->get($date, 0);
    return [
        'date' => $date,
        'Omset' => (float) $item->Omset,
        'HPP' => (float) $hpp,
        'LabaKotor' => (float) $item->Omset - (float) $hpp,
    ];
});
```

---

### 6.2 `ReportController::index()` — Refactor

**File:** [`app/Http/Controllers/ReportController.php:19-169`](app/Http/Controllers/ReportController.php:19)

**Perubahan:**

| Sebelum                                                                  | Sesudah                                                      |
| ------------------------------------------------------------------------ | ------------------------------------------------------------ |
| `cost_operational` = `sumOperational / splitDays` (sebelum dikurangi CO) | Pindahkan pengurangan CO sebelum perhitungan harian          |
| Recipe Large: `firstWhere('variant_options_id', '!=', null)`             | Cari berdasarkan `variant_options_id` dari variant transaksi |
| Tidak ada kolom HPP/laba harian                                          | Tambah `hpp`, `laba_kotor`, `laba_bersih`                    |

**Fix timing `cost_operasional`:**

```php
// Pindahkan line 155 ke sebelum line 118:
$sumOperational = $sumOperational - $cashOut->where('kategori', 'Operasional')->sum('amount');

// Baru hitung dataOmsetDaily dengan sumOperational yang sudah benar
$dataOmsetDaily = DB::query()
    ->fromSub($omset, 'o')
    // ...
    ->map(function ($r) use ($sumOperational, ...) {
        return [
            'cost_operasional' => $sumOperational / $splitDays, // sekarang sudah benar
            // ...
        ];
    });
```

**Fix recipe selection di `generateReport()`:**

```php
// Line 317-328 — ganti dengan:
$recipe = $menu->recipes->first(); // default

// Ambil variant_option_id dari variant pertama transaksi
$firstVariantOptionId = $detail->variants->first()?->variant_options_id;

if ($firstVariantOptionId) {
    $specificRecipe = $menu->recipes->firstWhere('variant_options_id', $firstVariantOptionId);
    if ($specificRecipe) {
        $recipe = $specificRecipe;
    }
}

// Fallback ke heuristic nama hanya jika tidak ada variant_option_id spesifik
if (!$firstVariantOptionId || !($specificRecipe ?? null)) {
    $lowerDrinkKey = strtolower($drinkKey);
    if (str_contains($lowerDrinkKey, 'large')) {
        $drinkKey = $baseKey . ' - L';
        $recipe = $menu->recipes->firstWhere('variant_options_id', '!=', null) ?? $recipe;
    } elseif (str_contains($lowerDrinkKey, 'reguler') || str_contains($lowerDrinkKey, 'regular')) {
        $drinkKey = $baseKey . ' - R';
        $recipe = $menu->recipes->first() ?? $recipe;
    }
}
```

**Struktur `dataOmsetDaily` baru:**

```php
[
    'date'             => 'Y-m-d',
    'omset'            => float,
    'qris'             => float,
    'cash'             => float,
    'opening_balance'  => float,
    'total_cash'       => float,
    'bar'              => float,  // splitOmset
    'kitchen'          => float,  // splitOmset
    'unknown'          => float,
    'hpp'              => float,  // NEW: dari costByDate
    'laba_kotor'       => float,  // NEW: omset − hpp
    'cost_gaji'        => float,
    'cost_operasional' => float,  // fix: sudah dikurangi CO
    'laba_bersih'      => float,  // NEW: laba_kotor − gaji − operasional
]
```

---

### 6.3 `CashOutController::store()` — Rewrite

**File:** [`app/Http/Controllers/CashOutController.php:37-68`](app/Http/Controllers/CashOutController.php:37)

**Masalah utama:** Overwrite `BahanBaku.harga` → HPP historis rusak. Stok tanpa konversi `per_unit`.

**Logic baru:**

```php
DB::beginTransaction();

$desc = $request->description ?? '';
$primaryBahanBakuId = null;

foreach ($request->rows as $item) {
    if ($item['bahan_baku_id'] == 78) {
        continue;
    }

    $bahanBaku = BahanBaku::find($item['bahan_baku_id']);
    if (!$bahanBaku) continue;

    // Konversi quantity berdasarkan per_unit
    if ($bahanBaku->per_unit > 0) {
        $realQty = (float) $item['quantity'] / (float) $bahanBaku->per_unit;
    } else {
        $realQty = (float) $item['quantity'];
    }

    $oldStock = $bahanBaku->stock;
    $bahanBaku->stock += $realQty;
    // JANGAN overwrite $bahanBaku->harga
    $bahanBaku->save();

    // Set primary bahan_baku_id (item pertama)
    if (!$primaryBahanBakuId) {
        $primaryBahanBakuId = $item['bahan_baku_id'];
    }

    $desc .= " Pembelian - {$bahanBaku->name}: +{$item['quantity']} "
          .  "(real: +{$realQty}) | Harga beli: {$item['harga']} "
          .  "| Stock: {$oldStock} → {$bahanBaku->stock}";
}

CashOut::create([
    'amount'        => $request->total,
    'description'   => trim($desc),
    'tanggal'       => $request->tanggal,
    'kategori'      => $request->kategori,
    'source'        => $request->source,
    'bahan_baku_id' => $primaryBahanBakuId,
]);

DB::commit();
```

---

### 6.4 `Operational` — Fix Field Name

**Migration:** Kolom `harga`  
**Kode:** Panggil `price`

**Fix (2 file):**

```php
// DashboardController.php line 58
// Sebelum: Operational::all()->sum('price')
// Sesudah: Operational::all()->sum('harga')

// ReportController.php line 36
// Sebelum: $operational->sum('price')
// Sesudah: $operational->sum('harga')
```

---

### 6.5 `dashboard.tsx` — Rewrite

**File:** [`resources/js/pages/dashboard/dashboard.tsx`](resources/js/pages/dashboard/dashboard.tsx)

**Layout card target:**

```
┌──────────────┬──────────────┬──────────────┬──────────────┬──────────────┐
│ Omset        │ Omset        │ HPP          │ Laba Kotor   │ Laba Bersih  │
│ Hari Ini     │ Bulan Ini    │ Bulan Ini    │ Bulan Ini    │ Bulan Ini    │
├──────────────┼──────────────┼──────────────┼──────────────┼──────────────┤
│ QRIS         │ Cash         │ QRIS         │ Cash         │              │
│ Hari Ini     │ Hari Ini     │ Bulan Ini    │ Bulan Ini    │              │
├──────────────┼──────────────┼──────────────┼──────────────┼──────────────┤
│ Biaya        │ Biaya        │ Total        │              │              │
│ Operasional  │ Gaji         │ CashOut      │              │              │
└──────────────┴──────────────┴──────────────┴──────────────┴──────────────┘
```

**Hapus:**

- Card "Total" (omset − cashOut) — tidak berguna
- Card "Saldo Operational" — label misleading, isi bukan saldo

**Props baru:**

```tsx
type DashboardProps = {
    // ... existing ...
    hppThisMonth: number;
    labaKotorThisMonth: number;
    labaBersihThisMonth: number;
    totalOperational: number;
    totalGajiAll: number; // fix: gaji saja
    dataLabaKotor: OmsetChartData[];
    dataLabaBersih: OmsetChartData[];
};
```

**Penjualan hari ini:** Tetap seperti sekarang — cuma fix backend `total_price`.

---

### 6.6 `report/page.tsx` — Refactor

**File:** [`resources/js/pages/report/page.tsx`](resources/js/pages/report/page.tsx)

**Hapus dari rekap penjualan (drink & food section):**

| Baris                    | Lokasi                                                 | Masalah             |
| ------------------------ | ------------------------------------------------------ | ------------------- |
| "Total est cost" 40%     | [line 283-285](resources/js/pages/report/page.tsx:283) | Hardcode, bukan HPP |
| "Total est profit" 40%   | [line 287-292](resources/js/pages/report/page.tsx:287) | Hardcode            |
| "Total Penjualan" (ke-2) | [line 294-298](resources/js/pages/report/page.tsx:294) | Duplikasi           |
| "Total CashOut Bar"      | [line 299-303](resources/js/pages/report/page.tsx:299) | Metrik salah        |
| "Total profit" (Bar)     | [line 304-310](resources/js/pages/report/page.tsx:304) | Metrik salah        |
| "Total est cost" 35%     | [line 355-358](resources/js/pages/report/page.tsx:355) | Hardcode            |
| "Total est profit" 35%   | [line 359-365](resources/js/pages/report/page.tsx:359) | Hardcode            |
| "Total cost" (Kitchen)   | [line 368-375](resources/js/pages/report/page.tsx:368) | Metrik salah        |
| "Total profit" (Kitchen) | [line 376-382](resources/js/pages/report/page.tsx:376) | Metrik salah        |

**Ganti dengan (per section):**

```tsx
{/* Drink section */}
<span className="text-sm font-semibold">
    Total Penjualan: {formatRupiah(transactions_drink.reduce((sum, r) => sum + r.total_price, 0))}
</span>
<span className="text-sm font-semibold">
    Total HPP: {formatRupiah(
        transactions_drink.reduce((sum, r) =>
            sum + (r.used_ingredients ?? []).reduce((s: number, i: any) => s + (Number(i.cost) || 0), 0)
        , 0)
    )}
</span>
<span className="text-sm font-semibold">
    Laba Kotor: {formatRupiah(
        transactions_drink.reduce((sum, r) => sum + r.total_price, 0) -
        transactions_drink.reduce((sum, r) =>
            sum + (r.used_ingredients ?? []).reduce((s: number, i: any) => s + (Number(i.cost) || 0), 0)
        , 0)
    )}
</span>
```

---

### 6.7 `report/colums.tsx` — Update

**File:** [`resources/js/pages/report/colums.tsx`](resources/js/pages/report/colums.tsx)

**Tambah 3 kolom baru, ganti 2 kolom lama:**

```tsx
// GANTI kolom 'laba_kotor' lama (line 57-66) dengan accessorKey:
{
    accessorKey: 'hpp',
    id: 'hpp',
    header: ({ column }) => <DataTableColumnHeader column={column} title="HPP" />,
    cell: ({ getValue }) => <span>{formatRupiah((getValue() as number) ?? 0)}</span>,
    enableSorting: true,
},
{
    accessorKey: 'laba_kotor',
    id: 'laba_kotor',
    header: ({ column }) => <DataTableColumnHeader column={column} title="Laba Kotor" />,
    cell: ({ getValue }) => <span>{formatRupiah((getValue() as number) ?? 0)}</span>,
    enableSorting: true,
},
// GANTI kolom 'laba_bersih' lama (line 97-108) dengan accessorKey:
{
    accessorKey: 'laba_bersih',
    id: 'laba_bersih',
    header: ({ column }) => <DataTableColumnHeader column={column} title="Laba Bersih" />,
    cell: ({ getValue }) => {
        const val = getValue() as number;
        return <span className={val < 0 ? 'text-red-500' : ''}>{formatRupiah(val ?? 0)}</span>;
    },
    enableSorting: true,
},
```

---

### 6.8 `types/index.d.ts` — Update

**File:** [`resources/js/types/index.d.ts`](resources/js/types/index.d.ts)

```ts
// Update interface untuk data_omset_daily
interface OmsetDailyRecord {
    date: string;
    omset: number;
    qris: number;
    cash: number;
    opening_balance: number;
    total_cash: number;
    bar: number;
    kitchen: number;
    unknown: number;
    hpp: number; // NEW
    laba_kotor: number; // NEW
    cost_operasional: number;
    cost_gaji: number;
    laba_bersih: number; // NEW
}

// Update StockRow (jika belum punya used_ingredients)
interface StockRow {
    menu?: string;
    name?: string;
    category: number;
    quantity: number;
    base_price: number;
    variant_price: number;
    total_price: number;
    variants: VariantItem[];
    used_ingredients?: IngredientItem[]; // pastikan ada
}
```

---

## 7. Execution Order

```mermaid
flowchart LR
    A["1. Fix Operational<br/>harga vs price<br/>(2 file, 2 baris)"]
    --> B["2. Rewrite CashOut::store<br/>fix stok & harga<br/>(1 file)"]
    --> C["3. Fix recipe selection<br/>di generateReport<br/>(1 file)"]
    --> D["4. Rewrite DashboardController<br/>HPP + laba + fix<br/>(1 file)"]
    --> E["5. Rewrite dashboard.tsx<br/>(1 file)"]
    --> F["6. Refactor ReportController::index<br/>fix timing, tambah hpp/laba<br/>(1 file)"]
    --> G["7. Refactor report/page.tsx<br/>+ colums.tsx<br/>(2 file)"]
    --> H["8. Update types/index.d.ts<br/>(1 file)"]
```

---

## 8. Testing Checklist

### Backend

- [ ] `Operational::sum('harga')` return nilai benar (bukan 0)
- [ ] CashOut tidak overwrite `BahanBaku.harga`
- [ ] CashOut stok bertambah sesuai konversi `per_unit`
- [ ] `total_price` di DashboardController = `(base + variant) × qty`
- [ ] HPP Bulan Ini = `SUM(generateReport.cost_by_date)`
- [ ] Laba Kotor = Omset − HPP
- [ ] Laba Bersih = Laba Kotor − Gaji − Operasional − CO Operasional
- [ ] `cost_operasional` harian di report sudah termasuk pengurangan CO Operasional
- [ ] Recipe Large pakai `variant_options_id` yang cocok dengan transaksi

### Frontend

- [ ] Dashboard card: Omset, HPP, Laba Kotor, Laba Bersih tampil
- [ ] Dashboard card: tidak ada "Total" (omset − cashOut) lagi
- [ ] Dashboard card: tidak ada "Saldo Operational" lagi
- [ ] Report tabel harian: kolom HPP, Laba Kotor, Laba Bersih tampil
- [ ] Report rekap penjualan: tidak ada hardcode 35-40%
- [ ] Report rekap penjualan: tidak ada "profit = penjualan − CashOut"
- [ ] Report rekap penjualan: HPP asli dari `used_ingredients` tampil
- [ ] TypeScript: tidak ada type error

---

## 9. Risiko & Mitigasi

| Risiko                                                | Severity | Mitigasi                                                                                                                                                                                                    |
| ----------------------------------------------------- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `generateReport()` lambat untuk data besar            | Low      | Sudah pakai `chunkById(300)`                                                                                                                                                                                |
| Perubahan `dataOmsetDaily` structure break frontend   | Medium   | Update `index.d.ts` bersamaan                                                                                                                                                                               |
| Harga BahanBaku sudah terlanjur di-overwrite historis | **High** | Tidak bisa rollback data lama. Ke depan: hentikan overwrite. Catat bahwa HPP sebelum fix mungkin tidak akurat. Untuk akurasi penuh, perlu tabel `harga_pokok` historis di `Bahan` — di luar scope saat ini. |
| `CashIn` belum terintegrasi                           | Low      | Scope terpisah — tambahkan setelah rebuild ini                                                                                                                                                              |
| Recipe variant matching perlu `variant_options_id`    | Low      | Sudah ada di `TransactionDetailVariant`                                                                                                                                                                     |
| Fallback 40% untuk produk tanpa recipe                | Low      | Biarkan sebagai emergency fallback. Sudah ada flag `estimated: true`                                                                                                                                        |
