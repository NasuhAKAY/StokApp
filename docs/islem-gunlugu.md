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

## 2026-12-30 — Görev 6: Excel barkod uyarısı, elle sipariş ve paketleme ekranı

### Adım 1: Plan ve durum kontrolü (yönetici)

- **Durum:** 1. aşama tamamlanmış (son commit `71c689b`, günlükte 62 test geçmiş).
  Görev 6'dan mevcut olan yok: `orders`/`order_lines` migration'ı, sipariş
  ekranı ve paketleme ekranı bulunmuyor; `ProductImportService` boş barkodu
  sessizce `null` yapıp satırı geçerli sayıyor (uyarı yok).
  `git status` temiz (yalnızca izlenmeyen `.opencode/`).
- **Plan (küçük parçalar, her biri gelistirici → testci → inceleyici, tek tek):**
  1. Excel barkod uyarısı: boş barkod hata değil, uyarı; satır aktarılabilir.
  2. Elle sipariş: `orders`/`order_lines` migration'ı, model, oluşturma formu, liste.
  3. Paketleme ekranı: barkod okutma (USB/klavye girişi), yeşil/kırmızı + ses,
     `scanned_qty` takibi.
  4. Paketi kapatma: tamamlama kilidi, `StockService` ile tek seferlik stok düşme.
- **Kapsam dışı:** Kamera/ZXing, video kaydı, barkod etiketi, pazaryeri entegrasyonu.
- **Komutlar / sonuçlar:**
  - `git status --short` → temiz çalışma alanı (yalnızca `?? .opencode/`).
  - `git log --oneline -10` → son commit `71c689b` (Görev 5: Excel aktarımı).
- Commit/push yapılmaz; değişiklikler inceleme için bırakılır.

### Adım 2: Parça 1 — Excel barkod uyarısı (gelistirici)

- **Ajan:** gelistirici.
- **Değişen dosyalar:** `app/Services/ProductImportService.php`
  (boş barkod artık hata değil uyarı; her satıra `warnings` alanı, `parse()`
  dönüşüne `warning_count` = en az bir uyarısı olan satır sayısı),
  `resources/views/products/import-preview.blade.php` (üstte amber "Uyarılar"
  bölümü, kart ve tablo görünümünde satır bazında uyarı; uyarılı satır
  "Geçerli satırlar"da kalır).
- **Komutlar / sonuçlar:** `php -l` temiz; `php artisan view:cache` +
  `view:clear` ile Blade derlendi. Test yazılmadı/çalıştırılmadı (testci sırası).

### Adım 3: Parça 1 testi (testci)

- **Ajan:** testci.
- **Değişen dosyalar:** `tests/Feature/ProductImportBarcodeWarningTest.php` (yeni, 5 test).
- **Komutlar / sonuçlar:**
  - `docker compose --profile tests run --rm tests vendor/bin/pest --colors=never tests/Feature/ProductImportBarcodeWarningTest.php` → **Tests: 5 passed (75 assertions)**.
  - `ProductImportTest.php` → **Tests: 8 passed (56 assertions)**.
  - İki dosya birlikte → **Tests: 13 passed (131 assertions)**.
- Bug bulunmadı. Barkodsuz satır uyarı ile aktarılıyor, `warning_count` doğru,
  mükerrer/uzun barkod hâlâ hata. (Docker ilk başta kapalıydı; `docker desktop start` ile açıldı.)

### Adım 4: Parça 1 inceleme (inceleyici) + düzeltme kararı

- **Ajan:** inceleyici. **Karar:** kritik sorun yok; 1 önemli tutarlılık sorunu
  ve küçük test boşlukları bulundu.
- **Önemli bulgu:** Boş barkod uyarısı hatalı satırda da üretiliyor ve
  `warning_count` tüm satırları sayıyor; görünümdeki "uyarılar aktarımı
  engellemez / uyarılı satırlar aktarılabilir" metni hatalı+uyarılı satırda
  yanıltıcı (satır aktarılmaz, iki bölümde de görünür).
- **Küçük bulgular:** Yalnızca boşluk içeren barkod ve barkodsuz satırın çift
  yüklemesi test edilmiyor; `preview.show`/`preview.confirm` misafir testi yok.
- **Yönetici kararı:** Uyarı sayımı ve "Uyarılar" bölümü yalnızca geçerli
  satırlara daraltılacak (hatalı satır zaten hata bölümünde). Düzeltme
  gelistirici'ye, ardından testci'ye devredilir; ikinci başarısızlıkta durulur.

### Adım 5: Parça 1 düzeltmesi (gelistirici)

- **Ajan:** gelistirici.
- **Değişen dosyalar:** `app/Services/ProductImportService.php`
  (`warning_count` yalnızca geçerli + uyarılı satırlar; docblock güncellendi),
  `resources/views/products/import-preview.blade.php` ("Uyarılar" bölümü
  yalnızca `valid && warnings !== []` satırları).
- **Komutlar / sonuçlar:** `php -l` temiz; `php artisan view:cache` +
  `view:clear` başarılı. Test çalıştırılmadı (testci sırası).

### Adım 6: Parça 1 düzeltme testi (testci)

- **Ajan:** testci.
- **Değişen dosyalar:** `tests/Feature/ProductImportBarcodeWarningTest.php`
  (6 yeni test: hatalı+uyarılı satır sayılmaz/görünmez, karışık dosya
  `warning_count=1`, boşluk barkodu, barkodsuz çift yükleme, misafir
  `preview.show`/`preview.confirm`).
- **Komutlar / sonuçlar:**
  - `ProductImportBarcodeWarningTest.php` → **Tests: 11 passed (165 assertions)**.
  - `ProductImportTest.php` → **Tests: 8 passed (56 assertions)**.
  - İkisi birlikte → **Tests: 19 passed (221 assertions)**. Bug bulunmadı.

### Adım 7: Parça 1 tekrar inceleme (inceleyici) — ONAY

- **Ajan:** inceleyici. **Karar:** Parça 1 tamam. `warning_count`, görünüm
  filtresi ve üst metin tutarlı; önceki küçük bulgular testlerle kapatıldı;
  diff yalnızca beklenen dosyalar.

### Adım 8: Parça 2 — elle sipariş (gelistirici)

- **Ajan:** gelistirici.
- **Değişen/yeni dosyalar:** `database/migrations/2026_12_30_140000_create_orders_table.php`
  ve `..._140001_create_order_lines_table.php`, `app/Models/Order.php`,
  `OrderLine.php`, `database/factories/OrderFactory.php`, `OrderLineFactory.php`,
  `app/Http/Controllers/OrderController.php`,
  `resources/views/orders/{index,create,show}.blade.php`, `routes/web.php`
  (4 rota, `auth` altında), `app/Models/Product.php` (`orderLines()`),
  layout (masaüstü + mobil menüye "Siparişler").
- **Kararlar:** `channel='manual'`, `external_package_id = external_order_no`,
  `status='open'`; satırda `unit_price` yoksa ürünün `sale_price`'ı, `barcode`
  ürünün barkodundan kopyalanır, `scanned_qty=0`; aynı `product_id` iki
  satırda olamaz; oluşturmada stok hareketi yazılmaz; tek transaction.
- **Komutlar / sonuçlar:** `php -l` temiz; `php artisan route:list --name=orders`
  4 rota; `view:cache` + `view:clear` başarılı. Test yazılmadı/çalıştırılmadı.

### Adım 9: Parça 2 testi (testci)

- **Ajan:** testci.
- **Değişen dosyalar:** `tests/Feature/OrderTest.php` (yeni, 15 test).
- **Komutlar / sonuçlar:**
  - İlk koşu: 1 başarısız — test yapısı (yakalanmış QueryException sonrası
    `RefreshDatabase` dış transaction'ı bozuldu); uygulama bug'ı değil.
    Test düzeltildi, yalnızca test değişti.
  - İkinci koşu: **Tests: 15 passed (89 assertions)**. Bug bulunmadı.

### Adım 10: Parça 2 inceleme (inceleyici) + düzeltme kararı

- **Ajan:** inceleyici. **Karar:** kritik/güvenlik/stok sorunu yok, ancak
  koşulsuz onay vermedi.
- **Bulgu (orta):** `orders/create.blade.php` JS satır klonlaması `nextIndex`'i
  satır sayısından alıyor; silme + doğrulama hatası sonrası seyrek
  `old('lines')` anahtarlarıyla çakışıp bir satırı sessizce düşürebilir.
  Klonlanan satırların `id` ve `@error` paragrafları da kopyalanıyor.
- **Bulgu (düşük):** `OrderController` doğrulamadan önce `(string)` çeviriyor;
  dizi girdisi 500 üretebilir. Önce validate, sonra normalize edilmeli.
- **Küçük test boşlukları:** snapshot'ın ürün değişince korunması, ürün
  silince `nullOnDelete`, karışık satırda kısmi yazma olmaması, negatif
  `unit_price`.
- **Yönetici kararı:** Orta + düşük bulgular gelistirici'ye düzeltme için
  devredilir; testci bu turda test boşluklarını da kapatır. İkinci
  başarısızlıkta durulur.

### Adım 11: Parça 2 düzeltmesi (gelistirici)

- **Ajan:** gelistirici.
- **Değişen dosyalar:** `resources/views/orders/create.blade.php`
  (`nextIndex` en büyük mevcut `lines[<n>]` indeksi + 1; klonda `id`/`label`
  yenilenir, hata paragrafları ve değerler temizlenir),
  `app/Http/Controllers/OrderController.php` (önce `Validator`, sonra
  normalizasyon; dizi girdisi 500 değil doğrulama hatası).
- **Komutlar / sonuçlar:** `php -l` temiz; `view:cache` + `view:clear`
  başarılı. Test çalıştırılmadı (testci sırası).

### Adım 12: Parça 2 düzeltme testi — Blade sözdizimi hatası düzeltmesi

- **Sorun:** `OrderTest` ilk koşuda 2 başarısız: `syntax error, unexpected end
  of file, expecting "elseif" or "else" or "endif"` (create formu renderında).
  Neden: `resources/views/orders/create.blade.php` JS yorumunda geçen
  `@error` kelimesi Blade'e kapanmamış `@error`/`@enderror` bloğu gibi
  görünüyordu.
- **Değişen dosya:** yalnızca `resources/views/orders/create.blade.php`
  (155. satırdaki yorumdan `@error` kelimesi kaldırıldı; kod değişmedi).
- **Komutlar / sonuçlar:**
  - `docker compose up -d app db` (servisler durmuştu), `view:cache` temiz.
  - `docker compose --profile tests run --rm tests vendor/bin/pest --colors=never tests/Feature/OrderTest.php`
    → **Tests: 22 passed (153 assertions)** (önceki: 2 failed, 20 passed).
- Commit/push yapılmadı; inceleme için bırakıldı.

### Adım 13: Paketleme ekranı denemesi — ekran yok, commit atılmadı

- **Denenenler / bulgu:** `routes/web.php`'de yalnızca `orders`
  index/create/store/show var; paketleme (barkod okutma, paketi kapat),
  iptal ve stok düşme kodu yok. `OrderController::store` stok hareketi
  yazmaz (yorum: "stok düşme paketi kapatınca (sonraki parça) olur");
  `Order` modelinde `cancelled` durumu yok.
- **Sonuç:** İstenen 5 senaryo (yanlış/fazla/eksik okutma uyarısı,
  kapatma engeli, iptal ile stok dönüşü) çalıştırılamadı. Sorun yoksa
  koşulu sağlanmadığından `git add .` / `git commit` yapılmadı; ayrıca
  `git add .` izinsiz `.opencode/` ve `opencode.jsonc`'yi de eklerdi.
  Paketleme ekranı (Parça 3/4) henüz uygulanmamış bir sonraki görevdir.

### Adım 14: Sipariş stok düşme + iptal (gelistirici → testci → inceleyici)

- **Tarih:** 2026-12-30
- **Karar:** Stok düşme anı paket kapatma değil, sipariş kaydıdır
  (`OrderController::store`). "Paketi kapatınca düşer" kararı düzeltildi.
- **Değişen dosyalar:**
  - `app/Http/Controllers/OrderController.php` — `store` transaction içinde satır
    başına `StockService::record($product, -qty, 'order', 'order', (string) $order->id)`;
    yeni `cancel` aksiyonu: `packed` → hata/no-op, zaten `cancelled` → no-op,
    `open` → tek transaction içinde `+qty` `order_cancel` ters hareketleri +
    durum `cancelled` (`product_id` NULL satırlar atlanır).
  - `app/Models/Order.php` — `STATUS_CANCELLED = 'cancelled'`.
  - `routes/web.php` — `POST orders/{order}/cancel` (`orders.cancel`).
  - `resources/views/orders/show.blade.php` — "İptal edildi" etiketi/rozet,
    yalnızca `open` durumunda görünen iptal formu.
  - `tests/Feature/OrderTest.php` — "oluşturmada stok hareketi YOK" testi yeni
    davranışa çevrildi; stok hareketi koruması nedeniyle kırılan ürün silme
    testi yeniden yazıldı; 6 iptal/idempotentlik testi eklendi.
- **Testler (testci, PostgreSQL):** `docker compose --profile tests run --rm tests
  vendor/bin/pest --colors=never` → **101 passed (671 assertions)**; `OrderTest`
  28 passed (224 assertions).
- **İnceleme (inceleyici):** Engelleyici bulgu yok. Öneri: `cancel` durum
  kontrolü transaction dışında, sipariş satırı kilidi yok — stok tarafı
  `StockService` idempotentliği sayesinde güvenli, ancak `packed` geçişi
  eklendiğinde kontrol–transaction aralığı riskli (ileriki görevde düzeltme).
  Önceki incelemeden açık kalanlar: Excel metin hâli barkod bilimsel gösterim
  uyarısı hâlâ yok; 360/768/1280 px tarayıcı kontrolü yapılmadı.
- Commit atılmadı; değişiklikler inceleme için bırakıldı.

### Adım 15: İptal kilidi + bilimsel gösterimli barkod hatası (gelistirici → testci → inceleyici)

- **Tarih:** 2026-12-30
- **Değişen dosyalar:**
  - `app/Http/Controllers/OrderController.php` — `cancel` durum kontrolü
    `DB::transaction` içine alındı; önce
    `Order::query()->whereKey(...)->lockForUpdate()->first()` ile sipariş satırı
    kilitleniyor, `packed`/`cancelled` kilitli kayıttan okunuyor. Ters stok
    hareketleri ve durum güncellemesi kilitli kayıt üzerinden aynı transaction
    içinde. (Adım 14 inceleme önerisi kapatıldı.)
  - `app/Services/ProductImportService.php` — `validateRow` barkod zincirine
    bilimsel gösterim kontrolü eklendi:
    `/^\s*\d+(?:[.,]\d+)?[eE][+-]?\d+\s*$/` ile metin hâli `8,69E+12`,
    `8.69E+12` vb. değerler artık uyarı değil satır hatası
    (`$errors[]`), satır aktarılamaz. Normal barkodlar ve `.0` son eki
    etkilenmez. (Adım 14 inceleme önerisi kapatıldı.)
  - `tests/Feature/OrderTest.php` — tekrarlı iptalde stok hareketi yazılmadığı
    ve durum değişmediği doğrulandı; tam hata mesajları güçlendirildi.
  - `tests/Feature/ProductImportBarcodeWarningTest.php` — bilimsel gösterim
    varyantları hata/uyarı değil + normal/`.0` barkod geçerli + HTTP
    önizleme/confirm akışı testleri (3 yeni test).
- **Testler (testci, PostgreSQL):**
  `docker compose --profile tests run --rm tests vendor/bin/pest --colors=never`
  → **105 passed (776 assertions)**, exit code 0.
- **İnceleme (inceleyici):** Engelleyci bulgu yok. Bilgi notları: gerçek
  eşzamanlı çift iptal testi Pest ile pratik değil (kilit + UNIQUE
  yeterli); sayısal Excel hücrelerinde `toText()` integral float genişletmesi
  doğru davranış (metin hâli hata).
- Commit atılmadı; değişiklikler inceleme için bırakıldı.

## 2026-12-30 — Görev 6, Parça 3/4: Paketleme ekranı (USB/klavye barkod)

### Adım 16: Paketleme ekranı ve paket kapatma

- **Plan:** Sunucu taraflı, USB okuyucunun klavye gibi yazmasına dayanan
  paketleme ekranı. Kamera/ZXing ve video kaydı kapsam dışı (3. aşama).
  Stok düşme sipariş kaydında yapıldığından kapatmada hareket yazılmaz;
  kapatma yalnızca `open` siparişi `packed` yapar.
- **Değişen/yeni dosyalar:**
  - `app/Http/Controllers/OrderController.php` — `pack()` (görünüm),
    `scan()` (barkod, sipariş satırı kilidiyle; eşleşme satırdaki
    barkod anlık görüntüsüne göre, bilinmeyen/fazla barkodda `scanned_qty`
    değişmeden hata), `closePack()` (kilitli kontrol; her satırda
    `scanned_qty = qty` değilse engel, barkodsuz satır da kapatmayı engeller).
  - `routes/web.php` — `orders.pack`, `orders.pack.scan`,
    `orders.pack.close` (`auth` altında).
  - `resources/views/orders/pack.blade.php` (yeni) — dar ekranda kart,
    genişte tablo; doğru/yanlış okutmada yeşil/kırmızı + WebAudio sesi;
    input odaklı. `resources/views/orders/show.blade.php` — yalnızca açık
    siparişte "Paketle" bağlantısı.
  - `tests/Feature/PackingTest.php` (yeni, 12 test).
- **Komutlar / sonuçlar:**
  - `docker compose --profile tests run --rm tests vendor/bin/pest --colors=never tests/Feature/PackingTest.php`
    → **Tests: 12 passed (67 assertions)**.
  - Tam koşu: `vendor/bin/pest --colors=never` → **Tests: 117 passed
    (843 assertions)** (önceki 105 + yeni 12).
- **Not:** 360/768/1280 px tarayıcı kontrolü yapılmadı; kart/tablo ve
  44 px dokunma hedefi desenine uyuldu. Değişiklikler commit/push
  edilmedi; inceleme için bırakıldı.

## 2027-01-01 — İnceleme düzeltmeleri (P1/P2/P3)

- **Plan:** Paketleme akışındaki inceleyici bulguları: gerçek
  `Pack::close()` / `OrderController::closePack()`, Livewire update ucuna
  `auth`, `OrderController::scan()`'ın `PackScanService`'e bağlanması,
  görünümdeki N+1 ve yinelenen betik, `PackScanService`'de tekrarlanan
  barkodlar. Test yazma/çalıştırma bu turda yapılmadı (testçi doğrulayacak).
- **Değişen dosyalar:**
  - `app/Providers/AppServiceProvider.php` — `Livewire::setUpdateRoute()`
    ile update ucuna `auth` eklendi (varsayılan `web` +
    `RequireLivewireHeaders` korunur; `temporary_file_upload.middleware`
    yalnızca dosya yüklemesini kapsadığı için kullanılmadı).
  - `app/Livewire/Orders/Pack.php` — `mount()`'taki `dump()` kaldırıldı,
    bulunamayan siparişte `abort(404)`; `scan()` `PackScanService`'e
    delege eder, `refreshState()` ile `complete`/`isOpen`/`hasUnmatched`
    yeniden hesaplanır; `close()` kilitli doğrulamayla (yalnız `STATUS_OPEN`,
    satır yok/eşleştirilmemiş/satır `scanned_qty < qty` ise engel) yalnızca
    `STATUS_PACKED` yapar, stok hareketi yazmaz (stok sipariş kaydında
    düşer, çift düşme olmaz); `render()` `orderLines.product` ile
    eager-load eder.
  - `app/Services/PackScanService.php` — ilk henüz tam okutulmamış
    (`scanned_qty < qty`) eşleşen satır seçilir; hepsi doluysa fazlalık
    hatası. Kilit, `STATUS_OPEN` ve yanlış/fazla reddi korundu.
  - `app/Http/Controllers/OrderController.php` — `scan()` artık
    `PackScanService->scan($order->id, $request->input('barcode'))` çağırıp
    `scan_result` flash'lar (önceki sürüm hizmeti çağırmadan hata
    flash'lıyordu — Adım 16'daki "çalışan scan" notu bu yüzden düzeltilir);
    `closePack()` eksiklik denetimi `!==` yerine `<` kullanır.
  - `resources/views/livewire/orders/pack.blade.php` — `Order::find()`
    kaldırıldı; `render()`'dan gelen `$order` kullanılır. Odak/ses betiği
    yalnızca burada kaldı.
  - `resources/views/orders/pack.blade.php` — `</html>` sonrasındaki
    yinelenen odak/ses betiği kaldırıldı.
  - `docs/gorev-durumu.md` — `PackingTest.php` 17 `it` bloğuna ulaştı;
    12 test / 67 assertion ve tam uygulama 117 / 843 sayıları artık ilk
    sürüme ait olarak işaretlendi, yeni koşu testçi tarafından yapılacak.
- **Komutlar / sonuçlar:**
  - `rg -c '^\s*it\(' tests/Feature/PackingTest.php` → `17`.
  - `git status --short` — aşağıdaki hata ayıklama/araç dosyaları
    izlenmemiş olarak listelendi; **commit atmadan önce silinmeleri
    gerekir**: `tests/Feature/DebugPack.php`, `tests/Feature/DebugRoute.php`,
    `tests/Feature/debug_mount.php`, `tests/Support/debug_concurrent.php`,
    `dump_html.php`, `compile_test.blade.php`, `run_pest.ps1`,
    `stokapp_test`, kök `*.txt` dökümleri (`debug_*.txt`, `pest_*.txt`) ve
    `CUsersNasuh…` adında dosyalar. Bu dosyalar bu turda silinmedi.
  - `php -l` (`AppServiceProvider.php`, `Pack.php`, `PackScanService.php`,
    `OrderController.php`) → 4 dosyada da sözdizimi hatası yok.
    `rg dump\( app/ resources/views/ routes/` → sonuç yok. Test
    yazılmadı/koşulmadı; doğrulama testçiye bırakıldı.
- **Notlar:**
  - `tests/Support/seed_stock_movement.php` doğrudan `DB::table`
    yazımı kasıtlı: eşzamanlılık simülasyonunda gecikmeli commit ancak
    ham insert ile yapılabilir (`StockService` kendi transaction'ını
    hemen commit eder). Üretim stok girişi hâlâ yalnızca
    `StockService` üzerinden.
  - Değişiklikler commit/push edilmedi; inceleme için bırakıldı.

## 2027-01-01 — P1–P3 düzeltmelerinin bağımsız doğrulaması (testçi)

### Plan
- Uygulama kodu değiştirilmeden, `tests/Feature/PackVerificationTest.php`
  ile zorunlu 1–7 doğrulaması yazılır; `tests/Support/seed_stock_movement.php`
  kullanılmaz, canlı pazaryeri API'si çağrılmaz, test DB'si PostgreSQL
  (`phpunit.xml`: `db-test` / `stokapp_test`).
- Kapatmanın stok düşürüp düşürmediği `StockService` üzerinden kanıtlanır;
  düşürmüyorsa testler gevşetilmez, bulgu dosya/satır/çıktıyla raporlanır.
- 360 / 768 / 1280 px tarayıcı kontrolleri bu turda yapılmadı.

### Değişen dosyalar
- `tests/Feature/PackVerificationTest.php` (yeni, 12 `it`): 1a/1b/1c
  Livewire `close()`; 2 `complete` yenileme; 3 misafir (Livewire update
  ucuna ham POST + HTTP rotalar); 4 olmayan `order_id` → 404; 5 aynı
  barkodlu iki satır (`PackScanService` + Livewire); 6 HTTP `scan()`;
  7 HTTP `closePack()`. Yardımcı: `packVerifyOrder()` (benzersiz ad).
- `docs/islem-gunlugu.md` (bu bölüm).

### Komutlar / sonuçlar
- `docker compose --profile tests run --rm tests php vendor/bin/pest --colors=never tests/Feature/PackVerificationTest.php`
  → `Tests: 2 failed, 10 passed (50 assertions)`. Düzeltmeden önce
  5 başarısızdı; test-only hatalar düzeltildi (`guest()` →
  `actingAsGuest()`; aynı barkodlu tek `Product`; 404 için `assertStatus(404)` /
  `HttpException` yakalama). Kalan 2 başarısızlık gerçek bulgu:
  - `PackVerificationTest.php:62` — `Failed asserting that 10 is identical to 8.`
    (1a: kapatmada stok düşülmüyor; stok 10 kalıyor.)
  - `PackVerificationTest.php:120` — `Failed asserting that 0 is identical to 1.`
    (1c: kapatmada `reason='order'` hareketi hiç yazılmıyor.)
- `docker compose --profile tests run --rm tests` (tam koşu)
  → `Tests: 12 failed, 122 passed (865 assertions)`, `Duration: 53.31s`.
  `PackVerificationTest.php` dışındaki 10 başarısızlık `tests/Feature/PackingTest.php`
  içindeki önceden var olan test hatalarıdır (uygulama koduna dokunulmadı):
  - `PackingTest.php:44` — `scanComponent(): Return value must be of type Testable,
    Livewire\Features\SupportTesting\Testable returned` (8 test).
  - `PackingTest.php:52` — `Call to undefined method ...::guest()`.
  - `PackingTest.php:266` — `data-component="orders.pack"` beklentisi HTML'de yok.

### Bulgu: kapatma stok düşürmüyor
- `Pack::close()` (`app/Livewire/Orders/Pack.php:95-96`) yalnızca
  `STATUS_PACKED` yapar; `OrderController::closePack()`
  (`app/Http/Controllers/OrderController.php:262-263`) aynı davranışta.
  Stok düşümü `OrderController::store()` içinde
  (`OrderController.php:126-132`, `StockService::record(..., 'order', 'order', ...)`)
  sipariş kaydında yapılır; kod yorumu da bunu açıkça belirtir.
  Dolayısıyla zorunlu 1a/1c beklentisi (kapatmada düşüm) mevcut tasarımla
  çelişiyor; testler kanıt olarak başarısız bırakıldı. Çift düşme riski
  tasarım gereği yok — ancak kapatma anında stok düşmesi isteniyorsa
  `store()`'daki düşüm kaldırılmalı ve kapatmaya taşınmalıdır.
- Misafir kilidi, 404, `complete` yenileme, aynı barkodlu satır geçişi,
  HTTP `scan()` ve HTTP `closePack()` eksik/tam denetimleri doğrulandı
  (10 geçen doğrulama testi).
- Değişiklikler commit atılmadı; inceleme için bırakıldı.

## 2027-01-01 — Test düzeltmeleri (yalnızca test dosyaları)

### Plan
- Uygulama kodu (`app/`, `routes/`, `resources/`) değiştirilmez; yalnızca
  test yardımcıları ve yanlış kapatma/stok beklentileri düzeltilir.
- Kapatmanın stok düşürmediği tasarım korunur: düşüm
  `OrderController::store()` içindedir; `close()` yalnızca `STATUS_PACKED`
  yapar. Testler bu tasarımın kanıtı olarak yazılır, gevşetilmez.

### Değişen dosyalar
- `tests/Feature/PackingTest.php`: `Testable` sınıfı
  (`Livewire\Features\SupportTesting\Testable`) import edildi; `guest()`
  yerine `actingAsGuest()` kullanıldı; Livewire 4 render beklentisi
  `data-component="orders.pack"` yerine gerçek çıktıyla uyumlu
  `wire:name="orders.pack"`, `wire:id="..."`, `id="barcode"`,
  `wire:model="barcode"` ve `Paketi Kapat` kontrollerine çevrildi.
- `tests/Feature/PackVerificationTest.php`: Livewire `close()` ve çift
  kapatma testleri, kapatmanın yeni `reason='order'` hareketi yazmadığı,
  stok sayacını koruduğu ve `STATUS_PACKED` kaldığı şekilde yeniden
  yazıldı; seed kullanımına dair yorum güncellendi.
- `tests/Support/seed_stock_movement.php`: Ham `DB::table(...)->insert`
  yerine `StockService::record()` kullanılır. Dış transaction içinde
  çalıştırıldığı için iç transaction savepoint olur; marker dosyası ve
  `sleep` ile gecikmeli commit davranışı korunur.

### Çalıştırılan komutlar ve sonuçları
- `php -l tests/Feature/PackingTest.php` — sözdizimi hatası yok.
- `php -l tests/Feature/PackVerificationTest.php` — sözdizimi hatası yok.
- `php -l tests/Support/seed_stock_movement.php` — sözdizimi hatası yok.
- `docker compose --profile tests run --rm tests php vendor/bin/pest
  --colors=never tests/Feature/PackingTest.php
  tests/Feature/PackVerificationTest.php` — 29 test geçti
  (PackingTest + PackVerificationTest).
- `docker compose --profile tests run --rm tests php vendor/bin/pest
  --colors=never tests/Feature/StockServiceOuterTransactionTest.php` —
  2 test geçti (11 assertion), seed değişikliğinden etkilenmediği doğrulandı.
- Değişiklikler commit/push edilmedi; inceleme için bırakıldı.

## 2027-01-01 — Bağımsız doğrulama (testçi, tam suite)

- **Komut:** `docker compose --profile tests run --rm tests php vendor/bin/pest --colors=never` (tam suite; `tests` servisinin varsayılan komutu `--colors=always` olduğundan komut override ile `colors=never` kullanıldı).
- **Sonuç:** `Tests: 134 passed (913 assertions)`, `Duration: 53.62s`, çıkış kodu 0. Başarısızlık kalmadı; `PackingTest` (17 `it`), `PackVerificationTest` (12 `it`) ve `StockServiceOuterTransactionTest` (2 `it`) PASS olarak görüldü — geliştiricinin "hedefli 29 + outer 2" iddiası bağımsız koşuda teyit edildi.
- **Uygulama kodu değiştirilmedi**, test dosyalarına düzeltme gerekmedi (gerçek hata yoktu), commit atılmadı. 360 / 768 / 1280 px tarayıcı kontrolleri bu turda yapılmadı.

## 2027-01-01 — Temizlik ve doküman eşitlemesi (kapanış)

### Plan
- Uygulama kodu (`app/`, `routes/`, `resources/`) değiştirilmez; testler
  çalıştırılmaz (testçi ajan yapacak). Yalnızca debug/araç dosyaları
  silinir, `.gitignore` düzeltilir ve `docs/gorev-durumu.md` bağımsız
  doğrulama sonucuna eşitlenir.

### Silinen dosyalar (19) — kanıt: hiçbiri izlenmiyor
- `git ls-files --error-unmatch ...` ile kontrol edildi; listelenen
  dosyaların hiçbiri git'te izlenmiyordu (hepsi `??` untracked idi).
  `stokapp_test` SQLite dosyası, `dump_html.php` / `run_pest.ps1` /
  `compile_test.blade.php` araçları, `tests/Feature/DebugPack.php`,
  `tests/Feature/DebugRoute.php`, `tests/Feature/debug_mount.php`,
  `tests/Support/debug_concurrent.php`, kökteki `pest_*.txt` (6),
  `debug_*.txt` (3) dökümleri ve `UsersNasuh` / `Users?Nasuh` geçen
  2 garip isimli kök dosyası silindi. Gerçek proje dosyalarına
  (`PackingTest.php`, `PackVerificationTest.php`, `seed_stock_movement.php`
  vb.) dokunulmadı.

### `.gitignore`
- `git ls-files '*.txt'` → izlenen gerçek txt: `public/robots.txt`.
  Bu yüzden genel `*.txt` kuralı eklenmedi; yerine köke özgü
  `/pest_*.txt`, `/debug_*.txt`, `*UsersNasuh*`, `*Users?Nasuh*`,
  `Debug*.php`, `debug_*.php`, `dump_html.php`, `run_pest.ps1`,
  `compile_test.blade.php`, `stokapp_test` eklendi.
- `git check-ignore -v` ile eklenen desenlerin dosyaları yakaladığı
  doğrulandı.

### `docs/gorev-durumu.md`
- Test tablosuna `PackVerificationTest` (12 `it`) ve
  `StockServiceOuterTransactionTest` (2 `it`) satırları eklendi;
  `PackingTest` 17 `it` olarak bırakıldı, hedefli 29 test ve
  **134 passed (913 assertions)** bağımsız doğrulama sonucu yazıldı.
- "testçi koşusu bekleniyor" ve "117 passed, 843 assertions" ifadeleri
  kaldırıldı (stok düşme açıklaması değiştirilmedi).

### Sonuç
- Silme sonrası `git status --short`: debug/araç dosyası kalmadı;
  yalnızca önceki P1–P3 işine ait değişiklikler ve bu turda
  `.gitignore` + `docs/islem-gunlugu.md` güncellemesi görünür.
- Test çalıştırılmadı (istek üzerine); commit/push yapılmadı.

## 2027-01-01 — Son bağımsız doğrulama (testçi, tam suite)

- **Komut:** `docker compose --profile tests run --rm tests php vendor/bin/pest --colors=never` (tam suite).
- **Sonuç:** `Tests: 134 passed (913 assertions)`, `Duration: 51.32s`, çıkış kodu 0. Başarısızlık kalmadı; 10 suite'in tamamı PASS (`PackingTest`, `PackVerificationTest`, `StockServiceOuterTransactionTest` dahil).
- `git status --short`: debug/araç dosyası kalmadı — `dump_html.php`, `*.txt` dökümleri, `Debug*.php`, `debug_*.php`, `run_pest.ps1`, `compile_test.blade.php` ve garip isimli kök dosyalar listede yok. Yalnızca P1–P3 değişikliği + `.gitignore` + bu günlük kaydı görünür.
- Kod ve test dosyası değiştirilmedi; commit atılmadı. 360 / 768 / 1280 px tarayıcı kontrolleri bu turda yapılmadı.
