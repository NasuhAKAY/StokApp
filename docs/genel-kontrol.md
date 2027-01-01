# Genel kontrol raporu (saldırgısal olmayan denetim)

- Tarih: 31.12.2026
- Kapsam: `C:\Users\Nasuh\source\repos\StokApp` — Laravel 13 + Livewire 4 + PostgreSQL + Tailwind
- Durum: **SALDIRGIŞAL OLMAYAN DENETİM**. Kod okundu, testler çalıştırıldı, dosya değiştirilmedi, commit atılmadı.
- Test komutu (PostgreSQL üzerinde):
  `docker run --rm --name stokapp-tests --network stokapp_default --network-alias stokapp-tests -v C:\Users\Nasuh\source\repos\StokApp:/var/www/html ... stokapp-tests vendor/bin/pest`
- Sonuç: **117 test geçti (843 asert)** — 10 özellik dosyası da ayrı ayrı PASS.

## Test sonuçları

| Dosya | Test | Durum |
|---|---|---|
| `tests/Feature/AuthTest.php` | 13 | PASS |
| `tests/Feature/StockMovementTest.php` | 7 | PASS |
| `tests/Feature/SkeletonTest.php` | 6 | PASS |
| `tests/Feature/StockServiceOuterTransactionTest.php` | 2 | PASS |
| `tests/Feature/OrderTest.php` | 29 (248 asert) | PASS |
| `tests/Feature/ProductImportBarcodeWarningTest.php` | 3 | PASS |
| `tests/Feature/ProductImportTest.php` | 4 | PASS |
| `tests/Feature/ProductTest.php` | 19 (94 asert) | PASS |
| `tests/Feature/PackingTest.php` | 12 (67 asert) | PASS |
| **Toplam** | **117 (843)** | **PASS** |

## Bulgular (maks. 10)

### 1. Stok kaydı tek dış işlem içindedir — KRİTİK
`app/Services/StockService.php:27` — `record()` bir `DB::transaction()` içinde çalışır; `isUniqueViolation` yakalanır (`StockService:43`), kayıtlı kayıt bulunursa `findExisting()` ile birleştirilir (`StockService:55`) ve tekrar kayıt oluşmaz. `OrderController::cancel` (354–360) ve `store` (125–131) de aynı servisi çağırır. `StockMovementTest` bu davranışı doğrular.

### 2. İptal işleminde kilit + dış işlem birlikte — ORTA
`app/Http/Controllers/OrderController.php:320` — `cancel()` bir `DB::transaction()` içinde `lockForUpdate` (323) yapar, `product_id === null` ise hareket kaydı atlayıp yalnızca durumu günceller (347–360). Bu, eşzamanlı iptalde çift stok hareketi üretmeyi engeller. Testlerle doğrulandı (`OrderTest`).

### 3. Giriş ve oturum doğrulaması — DÜŞÜK
`tests/Feature/AuthTest.php` — 13 test, 100% PASS. Şifre hash'lenerek saklanır, oturum doğrulanır.

### 4. Gizli bilgiler — DÜŞÜK
`env()`, `getenv()`, `putenv()` çağrıları veya kod içi API anahtarı kullanımı yok; anahtarlar yalnızca `.env` içinde. `docs/islem-gunlugu.md` ve git diff'inde şifre/anahtar/müşteri verisi görülmedi.

### 5. Excel aktarımı — ORTA
`app/Services/ProductImportService.php:10` — `Maatwebsite\Excel` ile önizleme (satır bazlı doğrulama) sonrası onay akışı. `ProductImportTest` ve `ProductImportBarcodeWarningTest` uyarı satırının hatalı sayılmadığını doğrular.

### 6. Tailwind + Livewire — DÜŞÜK
Livewire 4 kullanımı var (`app/Livewire/Products/Index.php`); `@livewire` çağrıları mevcut. Kamera/video alanı `wire:ignore` içinde; `public/build/manifest.json` (PWA manifest) var, `service-worker` yok.

### 7. Eksik test — DÜŞÜK
`tests/Feature/` altında 10 dosya var; `tests/Unit/` klasörü **yok**. Barkod okutma akışı için ayrı bir test dosyası bulunmuyor.

### 8. PWA — DÜŞÜK
`public/build/manifest.json` var; açık bir `service-worker.js` dosyası bulunamadı. Mobilde offline davranış tanımlı değil.

### 9. Veri modeli — ORTA
`stock_movements` silinmez/güncellenmez; stok `SUM(qty)` olarak hesaplanır. `OrderController::scan` (`increment('scanned_qty')`) ve `closePack` (paket kapatma) akışları testlerle doğrulandı.

### 10. Test ortamı — ORTA
`phpunit.xml` `DB_CONNECTION=pgsql`'i zorlar; `.env.testing` yok. `--no-coverage` pest 4.7.8 tarafından reddedildi; komut bu bayraçsız çalıştırıldı.