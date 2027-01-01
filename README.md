# StokApp

Tek mağazalık stok, sipariş ve paketleme uygulaması. Arayüz Türkçe; kod ve tablo adları İngilizce.

## Şu an mevcut yetenekler

### Giriş ve güvenlik

- Giriş/çıkış ekranı; giriş yapmadan korunan sayfalar oturum ister.
- Herkese açık kayıt sayfası yok. Kullanıcılar yalnızca Artisan komutuyla oluşturulur:

  ```bash
  php artisan user:create --name="Mağaza Sahibi" --email="ornek@stokapp.test" --password="güvenli-şifre"
  ```

- Hatalı giriş denemeleri e-posta + IP başına 60 saniyede en fazla 5 ile sınırlanır; aşım durumunda `429` ve `Retry-After` döndürülür.

### Ürün yönetimi

- Ürün listeleme, ekleme ve düzenleme.
- Ad, SKU ve barkod üzerinde arama (Livewire bileşeni; sonuçlar sayfalı).
- `sku` ve `barcode` benzersizdir.
- Barkod metin olarak saklanır; baştaki sıfırlar korunur.
- Stok hareketi olan ürün silinemez.
- Ürün tablosuna stok sütunu eklenmez; stok hareketlerinden hesaplanır.

### Stok hareketleri

- `stock_movements` kaydı tek giriş noktası olan `App\Services\StockService::record()` ile oluşturulur.
- Miktar tam sayı ve sıfırdan farklı olmalıdır.
- Mevcut stok `SUM(qty)` ile hesaplanır.
- Kayıtlar güncellenemez ve silinemez; PostgreSQL trigger'ları bunu veritabanı seviyesinde de zorlar.
- Aynı `(ref_type, ref_id, product_id, reason)` ikinci kez gelirse stok tekrar değişmez.
- Ürün ekranında elle stok giriş/çıkış ve son hareketlerin geçmişi görüntülenir.
- Çift tıklamaya karşı her form gösteriminde yeni bir idempotency anahtarı kullanılır.

### Excel'den ürün aktarımı

- İndirilebilir Excel şablonu (maatwebsite/excel).
- Yüklemede önce önizleme gösterilir; hatalar satır bazında listelenir. Önizleme sırasında hiçbir kayıt oluşmaz.
- Onaydan sonra yalnızca geçerli satırlar aktarılır; dosyada veya veritabanında mükerrer SKU/barkod satırları hatalı sayılır.
- SKU ve barkod metin olarak okunur; baştaki sıfırlar korunur.
- Açılış stoğu yalnızca `StockService` üzerinden `opening_stock` hareketi olarak yazılır. Aynı dosyanın ikinci yüklemesinde ürünler mevcut sayıldığı için stok tekrar artmaz.
- Metin olarak gelen bilimsel gösterimli barkodlar (`8,69E+12`, `8.69E+12`) önizlemede uyarı değil satır hatasıdır; satır aktarılamaz.

### Elle siparişler

- Sipariş listeleme, elle oluşturma ve detay görüntüleme (üye/pazaryeri entegrasyonu olmadan).
- Sipariş kaydı tek transaction içinde yapılır; her satır için `StockService::record()` ile stok bir kez düşürülür (`reason=order`). Aynı `(channel, external_package_id)` ikinci kez kaydedilemez; stok hareketi de `StockService` idempotency'siyle tekrar yazılmaz.
- Sipariş iptali ters stok hareketiyle stoğu geri alır (`reason=order_cancel`); ikinci iptal hiçbir şeyi değiştirmez. Paketlenmiş sipariş iptal edilemez. İptalde sipariş satırı `lockForUpdate()` ile kilitlenir ve durum kilitten sonra kontrol edilir.
- Ürünü silinmiş (`product_id` NULL) satırlar iptalde stok hareketi yazmadan atlanır; sipariş kaybolmaz.

### Paketleme (USB barkod okuyucu)

- Açık siparişte barkod okutma ekranı: doğru barkod yeşil, yanlış veya fazla barkod kırmızı gösterir ve ses çıkarır.
- Eşleşme satırdaki barkod anlık görüntüsüne göredir; okutulan adet `scanned_qty` ile izlenir.
- Tüm adetler okutulmadan "Paketi kapat" aktif olmaz; kapatma stok hareketi yazmaz (stok sipariş kaydında düşmüştür).

### Arayüz ve altyapı

- Mobil öncelikli, 360, 768 ve 1280 px genişliklerde kontrol edilen arayüz.
- Dar ekranda ürünler kart görünümünde; dokunma hedefleri en az 44×44 px, form yazıları en az 16 px.
- Laravel 13, PHP 8.3+, PostgreSQL, Blade + Livewire 4 + Tailwind CSS, Pest ve maatwebsite/excel.
- Docker Compose ile `app`, `queue`, `scheduler`, `db`, `db-test` ve `caddy` servisleri; Caddy üzerinden HTTPS.
- Arka plan işleri için Laravel Queue (database sürücüsü).

## Henüz yapılmadı

1. aşama tamamlandı: iskelet, giriş, ürün yönetimi, stok hareketleri ve Excel'den ürün aktarımı. Elle sipariş oluşturma, siparişte stok düşme ve iptal de tamamlandı. Aşağıdakiler `AGENTS.md` planındaki sonraki görevlerdir; bu README'de mevcut özellik sayılmaz:

- Barkod etiketi, kamera ile barkod okutma (ZXing)
- Video kaydı, arama ve otomatik silme
- Pazaryeri entegrasyonları: Trendyol (önce okuma, sonra stok gönderme), ardından Hepsiburada ve n11
- İade ekranı, raporlar, kesinti/komisyon raporu ve yedekleme

## Kurulum

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan user:create --name="Mağaza Sahibi" --email="ornek@stokapp.test" --password="güvenli-şifre"
```

Uygulama, Caddy üzerinden HTTPS ile `https://localhost` adresinden açılır.

## Testler

Testler ana veritabanına dokunmaz; ayrı `stokapp_test` PostgreSQL veritabanında çalışır:

```bash
docker compose --profile tests run --rm tests
```

## Geliştirme notları

- Her görev, testleri geçmeden bitmiş sayılmaz.
- Stok hareketleri yalnızca `StockService` üzerinden yazılır.
- `stock_movements` satırları güncellenmez ve silinmez.
