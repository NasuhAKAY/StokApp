# İşlem Günlüğü

> Çalışma adımları buraya adım adım eklenir: tarih, ne yapıldı, değişen dosyalar,
> çalıştırılan komutlar ve sonuçları. Şifre, anahtar veya müşteri verisi yazılmaz.

## 2026-12-30 — Excel'den ürün aktarma + StockService dış işlem kontrolü

### Adım 1: Plan ve hazırlık

- **Plan:** Önce `StockService::record()`'un dış `DB::transaction` içinde mükerrer
  kayıtta PostgreSQL işlemini bozup bozmadığı test edilir, gerekiyorsa düzeltilir.
  Sonra maatwebsite/excel ile şablon indirme, önizleme + satır bazında hata listesi
  ve onayla aktarma yapılır; açılış stoğu yalnızca `StockService` üzerinden işlenir,
  aynı dosyanın ikinci yüklemesi stoğu ikiye katlamaz. Testler PostgreSQL
  (`stokapp_test`) üzerinde çalıştırılır, commit atılmaz.
- **Kontrol edilenler:** `AGENTS.md`, `app/Services/StockService.php`,
  `app/Http/Controllers/ProductController.php`, `routes/web.php`, ürün/stok
  migration'ları, `tests/Feature/StockMovementTest.php`, `phpunit.xml`,
  `docker-compose.yml`, layout ve ürün görünümleri.
- **Değişen dosyalar:** `AGENTS.md` (görünürlük kuralı eklendi),
  `docs/islem-gunlugu.md` (bu dosya oluşturuldu).
- **Komutlar / sonuçlar:**
  - `git status --short` → temiz çalışma alanı.
  - `git log --oneline -3` → son commit `08ea74b`.
  - `docker ps` → `app`, `db`, `db-test` (healthy), `queue`, `scheduler`, `caddy` ayakta;
    Docker Compose v5.8.1.
- **Not:** `vendor/laravel/framework` içindeki transaction koduna bakıldı: iç içe
  `DB::transaction` savepoint kullanır. Şüphe, benzersizlik hatasının `DB::transaction`
  bloğunun *içinde* yakalanıp sorgunun hemen devamında yapılmasından: PostgreSQL
  hatadan sonra savepoint'e dönülmeden sorgu kabul etmez. Bu adımın testiyle doğrulanacak.

### Adım 2: StockService dış işlem kontrolü — BUG bulundu ve düzeltildi

- **Sorun:** `StockService::record()` benzersizlik hatasını `DB::transaction`
  bloğunun *içinde* yakalayıp hemen sorgu çalıştırıyordu. PostgreSQL'de hata
  sonrası işlem, savepoint'e dönülmeden sorgu kabul etmez.
- **Değişen dosyalar:** `app/Services/StockService.php` (yakalama `DB::transaction`'ın
  dışına alındı; `attempt()` + `findExisting()` ayrıldı, kazanan geri alınırsa bir
  kez tekrar denemesi eklendi; `isUniqueViolation()` `errorInfo` ve
  `UniqueConstraintViolationException` kontrolüyle güçlendirildi),
  `tests/Feature/StockServiceOuterTransactionTest.php` (yeni),
  `tests/Support/seed_stock_movement.php` (yeni, yarış simülasyonu için).
- **Komutlar / sonuçlar:**
  - İlk koşu: 2 test başarısız. Birincisi testteki `whereKey` hatası (test düzeltildi).
    İkincisi gerçek bug: `SQLSTATE[25P02]: In failed sql transaction` at `StockService.php:75`.
  - Trigger ile deneme: kazanan satır savepoint geri dönüşünde silindiği için bu
    simülasyon gerçek yarışı temsil etmiyordu; trigger testi kaldırıldı, yerine
    ayrı süreç + geciktirilmiş commit ile gerçek yarış testi yazıldı.
  - Düzeltme sonrası: `Tests: 2 passed (11 assertions)` — mükerrer kayıt dış
    işlemde işi bozmuuyor, benzersizlik yarışı savepoint'e dönülüp dış işleme
    devam ediyor.

### Adım 3: maatwebsite/excel kurulumu ve import akışı

- **Paket:** `docker compose exec app composer require maatwebsite/excel` →
  maatwebsite/excel **4.0.8** kuruldu; `composer.json`'da `^4.0` olarak sabitlendi.
- **Değişen dosyalar:**
  - `app/Imports/ProductsImport.php` (ToCollection + WithHeadingRow; anahtarlar
    normalize edilir, boş satırlar atlanır; SKU/barkod sayıya çevrilmez).
  - `app/Exports/ProductsTemplateExport.php` (başlıklar + A/B sütunları metin
    biçiminde, `AfterSheet` olayından `getDelegate()` ile).
  - `app/Services/ProductImportService.php` (önizleme doğrulaması: dosyada ve
    veritabanında mükerrer SKU/barkod, eksik/negatif alanlar; onay: yalnızca
    geçerli satırlar, her satır kendi transaction'ında, açılış stoğu yalnızca
    `StockService` üzerinden, sabit `excel:<dosya_hash>:<sku>` referansıyla).
  - `app/Http/Controllers/ProductImportController.php` + `routes/web.php`
    (`products.import.*`; hepsi `auth` altında).
  - `resources/views/products/import.blade.php`,
    `resources/views/products/import-preview.blade.php` (dar ekranda kart,
    genişte tablo; hata listesi satır bazında).
- **Komutlar / sonuçlar:**
  - İlk import test koşusu: 6 başarısız, 2 geçti. Nedenleri: testte yanlış
    `NumberFormat` sınıf yolu, `AfterSheet`'in olay nesnesi beklemesi, Pest 4'te
    `$this->response` olmaması. Üçü de düzeltildi.
  - `ProductImportTest.php`: **8 passed (56 assertions)** — şablon indirme,
    satır bazında hata listesi (önizlemede hiçbir kayıt oluşmaz), yalnızca
    geçerli satır aktarımı, `000123456789` barkodunun ve `00123` SKU'sunun
    metin olarak korunması, aynı dosyanın ikinci yüklemesinde stok/movement
    sayısının değişmemesi, zorunlu sütun/yanlış dosya reddi, misafir yönlendirmesi.
  - Not: Test koşuları host aracının duvar saati sınırına takıldığı için
    `docker compose --profile tests run -d --name ...` ile başlatılıp
    `docker logs` üzerinden izlendi.

### Adım 4: Tam test çalıştırma ve kapanış

- **Komut:** `docker compose --profile tests run -d --name stokapp-all-tests tests vendor/bin/pest --colors=never`
  (PostgreSQL `stokapp_test`, `phpunit.xml` force ayarlarıyla).
- **Sonuç:** **Tests: 62 passed (282 assertions)** (önceki 52 + dış işlem 2 + import 8).
- **Değişiklikler commit/push edilmedi**; inceleme için bırakıldı.
- **Not:** Görünüm 360/768/1280 px'de tarayıcıda ayrıca kontrol edilmedi;
  yalnızca kart/tablo ve medya sınıfı desenine uyuldu.

## 2026-12-30 — README: yapılanlar ve bekleyenler güncellendi

### Adım 1: Plan ve doğrulama

- **Plan:** Önce README'nin Excel aktarımını hâlâ bekleyenler arasında gösterdiği kontrol edilir; rotalar, servis ve kontrolörden gerçek durum doğrulanır. Sonra README'de Excel aktarımı mevcut yeteneklere alınır, bekleyenler `AGENTS.md` aşamalarına göre sadeleştirilir ve günlüğe eklenir. Commit atılmaz.
- **Kontrol edilenler:** `README.md`, `AGENTS.md`, `routes/web.php`, `app/Services/ProductImportService.php`, `app/Http/Controllers/ProductImportController.php`.
- **Değişen dosyalar:** `README.md`, `docs/islem-gunlugu.md`.
- **Komutlar / sonuçlar:**
  - `git status --short` → temiz çalışma alanı.
  - `git log --oneline -8` → son commit `8d3032c` (Excel aktarımı).
  - Rota kontrolü: `products/import`, `products/import/template`, `products/import/preview` ve onay rotası `auth` altında mevcut.
  - Servis kontrolü: önizleme satır bazında doğrulama yapar; onay yalnızca geçerli satırları aktarır; açılış stoğu `StockService` üzerinden `opening_stock` / `excel_import` olarak yazılır.
- **Not:** README yalnızca dokümantasyon değişikliği olduğu için test çalıştırılmadı.

### Adım 2: README ve günlük güncellemesi

- **README:** "Excel'den ürün aktarımı" mevcut yeteneklere eklendi; şablon, önizleme, satır bazında hata listesi, metin SKU/barkod ve tekrar yüklemede stok artmaması belirtildi. Bekleyenler listesinden çıkarıldı ve 1. aşamanın tamamlandığı yazıldı. Teknoloji satırına maatwebsite/excel eklendi.
- **Değişen dosyalar:** `README.md`, `docs/islem-gunlugu.md`.
- **Komutlar / sonuçlar:** Bu adımın doğrulaması `git diff -- README.md docs/islem-gunlugu.md` ve `git status --short` ile yapılır. Commit atılmaz.
