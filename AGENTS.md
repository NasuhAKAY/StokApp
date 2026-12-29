# Proje: Tek mağazalık stok, sipariş ve paketleme uygulaması

Tek işletme kullanacak. Üyelik satışı, paket/plan, kontör, çok firmalı yapı YOK.
Arayüz Türkçe. Kod ve tablo adları İngilizce.

## Teknoloji
- PHP 8.3+, Laravel 13, PostgreSQL
- Blade + Livewire 4 (güvenlik güncellemeli son sürüm) + Tailwind CSS. Ayrı bir frontend projesi yok. PWA.
- Arka plan işleri: Laravel Queue (database sürücüsü) + Scheduler
- Pazaryeri istekleri: Laravel HTTP Client; testlerde `Http::fake()`
- Testler: Pest. Excel aktarma: maatwebsite/excel
- Barkod: USB okuyucu (klavye gibi yazar) ve telefon kamerası (ZXing, JavaScript)
- Video: tarayıcıda MediaRecorder (JavaScript), dosyalar `storage/app/private`
- Docker Compose: app, queue, scheduler, db, caddy (HTTPS; telefonda kamera için şart)

## Responsive kuralları
- Mobil öncelikli: önce 360 px genişlik, sonra tablet ve masaüstü.
- Sayfa yatay kaymaz. Tablolar dar ekranda kart listesine dönüşür.
- Dokunma hedefleri en az 44x44 px. Form yazıları en az 16 px.
- Telefonda ana menü altta: Siparişler, Paketle, Ürünler, Diğer.
- Paketleme ekranı telefonda dikey, masaüstünde iki sütun (kamera + ürün listesi).
- Kamera/video alanı `wire:ignore` içinde; Livewire güncellemesi kaydı bozmamalı.
- Her ekran 360, 768 ve 1280 px'de kontrol edilmeden bitmiş sayılmaz.

## Veri modeli
- users(id, name, password_hash)
- products(id, sku UNIQUE, barcode UNIQUE, name, image_url, sale_price)
- channel_listings(id, product_id, channel, external_id, external_sku, barcode, last_sent_qty)
  channel: trendyol | hepsiburada | n11
- stock_movements(id, product_id, qty, reason, ref_type, ref_id, created_at)
  Silinmez, güncellenmez. Stok = SUM(qty).
  UNIQUE(ref_type, ref_id, product_id, reason)
- orders(id, channel, external_order_no, external_package_id, status,
  customer_name, cargo_company, cargo_tracking_no, raw_json, created_at)
  UNIQUE(channel, external_package_id)
- order_lines(id, order_id, product_id NULL, barcode, qty, unit_price, scanned_qty)
- packing_videos(id, order_id, path, duration_sec, created_at)
- sync_log(id, channel, operation, success, request, response, created_at)

## Değişmez kurallar
1. Aynı sipariş iki kez çekilse de stok bir kez düşer.
2. İptal, ters stok hareketiyle geri alınır. İade, ürün okutulunca stoğa girer.
3. Eşleşmeyen ürünlü sipariş kaybolmaz; "eşleştir" listesine düşer.
4. `SYNC_DRY_RUN=true` varsayılan: pazaryerine yazılacak her istek yalnızca loglanır.
5. Eşleşmemiş ya da stok sayımı onaylanmamış ürün için pazaryerine stok GÖNDERİLMEZ.
6. Yalnızca değişen stok gönderilir. Hız sınırı ve tekrar deneme (backoff) uygulanır.
7. API anahtarları `.env` içinde. Log'a ve git'e yazılmaz.
8. Müşteri verisi ve videolar giriş yapmadan erişilemez.

## Pazaryeri adaptörleri
Ortak arayüz: `fetch_products`, `fetch_orders`, `update_stock`, `get_label_data`.
Her kanal ayrı modül. Endpoint ve alan adlarını TAHMİN ETME: `docs/api/<kanal>/`
klasöründeki resmi dokümanı oku. Doküman yoksa dur ve iste.
Testler `tests/fixtures/` içindeki örnek yanıtlarla çalışır, canlı API çağırmaz.

- Trendyol: Basic Auth (API Key:Secret) + User-Agent `{SaticiId} - SelfIntegration`.
  Siparişler Order V2: `/integration/order/sellers/{sellerId}/v2/orders`.
  Stok: `/integration/inventory/sellers/{sellerId}/products/price-and-inventory`
  (istek başına en çok 1000 kalem; sonuç batch id ile kontrol edilir).
- Hepsiburada: Merchant ID + servis anahtarı + User-Agent (entegratör kullanıcı adı).
  Sipariş ve listing servisleri ayrı adreslerdedir.
- n11: REST, `appkey` / `appsecret` başlıkta. Eski SOAP sipariş servislerini kullanma.

## Paketleme akışı
1. Kargo etiketi ya da sipariş numarası okutulur, sipariş açılır.
2. Video kaydı başlar.
3. Ürünler okutulur: doğruysa yeşil, yanlış ya da fazlaysa kırmızı ve sesli uyarı.
4. Tüm adetler okutulmadan "Paketi kapat" aktif olmaz.
5. Kayıt durur, video yüklenir, siparişe bağlanır. Yükleme başarısızsa tekrar denenir.
6. Video, sipariş ya da kargo numarasıyla aranıp indirilebilir.
Saklama süresi `VIDEO_RETENTION_DAYS` (varsayılan 90).

## Aşamalar (sırayla, biri bitmeden diğerine geçme)
1. İskelet, giriş, ürünler, stok hareketleri, Excel'den ürün aktarma
2. Barkod okutma, barkod etiketi, paketleme ekranı (elle girilen siparişle)
3. Video kaydı, arama, otomatik silme
4. Trendyol: yalnızca OKUMA (ürün, sipariş)
5. Trendyol: stok gönderme (önce dry-run, sonra tek ürünle canlı)
6. Hepsiburada, ardından n11 (aynı sırayla: oku, sonra yaz)
7. İade ekranı, raporlar, kesinti/komisyon raporu, yedekleme

## Çalışma şekli
- Her seferinde tek küçük görev. Önce kısa plan, sonra kod, sonra test.
- Testler geçmeden görev bitmiş sayılmaz.

## Görünürlük
- Başlamadan önce plan yazılır (neler yapılacak, sırayla).
- `docs/islem-gunlugu.md` dosyasına çalışırken adım adım ekleme yapılır:
  tarih, ne yapıldığı, değişen dosyalar, çalıştırılan komutlar ve sonuçları.
- Günlüğe şifre, anahtar veya müşteri verisi yazılmaz.
- Görev sonunda commit atılmaz; değişiklikler kullanıcı incelemesi için bırakılır.
