# Paylaşımlı PHP hosting kurulumu

Bu paket yalnızca hostingte kullanılacak dosyaları içerir. Yerel `.env`, Docker dosyaları, Composer geliştirme araçları ve testler pakete konmamıştır. Canlıya yükleme bu hazırlık sırasında yapılmadı.

## Hosting gereksinimleri

- PHP 8.1 veya üstü
- `PDO` ve `pdo_mysql` PHP eklentileri
- Apache `mod_rewrite` / `.htaccess` desteği
- MySQL 8.0.19 veya üstü; veritabanı kullanıcısının tablo, view, stored procedure ve function oluşturma yetkisi
- Subdomain için HTTPS sertifikası

## 1. Dosyaları yükle

Mümkünse `app/` ve `public_html/` klasörlerini aynı özel klasör içinde yan yana tut. Subdomain'in document root'unu bu klasördeki `public_html/` olarak ayarla. Böylece PHP kaynak kodu web kökünün dışında kalır.

Subdomain'in document root'u değiştirilemiyorsa `public_html/` içindeki dosyaları subdomain klasörüne yükle, `app/` klasörünü web kökünün dışında tut ve hosting panelindeki `APP_SOURCE_DIR` değişkenini `app/` klasörünü içeren üst klasöre ayarla. Hosting ortam değişkeni ayarlamayı desteklemiyorsa `app/` klasörünü document root'un bir üst klasörüne koy; paket içindeki `app/.htaccess` doğrudan HTTP erişimini engeller.

`app/database.local.example.php` dosyasını `app/database.local.php` adıyla kopyala ve içindeki host, port, veritabanı adı, kullanıcı ve parola alanlarını hosting panelindeki değerlerle doldur. Bu dosyayı **public_html içine koyma**. Dosya Git'e eklenmemelidir.

## 2. Veritabanını oluştur ve içe aktar

Hosting panelinde yeni bir MySQL veritabanı ile yalnızca bu veritabanına yetkili bir kullanıcı oluştur. Kullanıcıyı veritabanına bağla. Ardından phpMyAdmin'i aç, yeni veritabanını seç, **İçe aktar / Import** bölümünden `database/sozluk_hosting.sql` dosyasını seç ve içe aktarmayı başlat.

Bu SQL dosyası tabloları, indeks/kısıtları, view'ları, stored procedure'ları, fonksiyonları ve MVP başlangıç içeriğini kurar. **Boş/yeni veritabanında bir kez** çalıştır. Hostingin çoğu hesapta izin vermediği MySQL rol ve sunucu grant tanımları özellikle pakete dahil edilmedi; web uygulaması kullanıcısını sadece bu veritabanına yetkilendir.

Import, hosting kullanıcısının view/routine/function oluşturma izni yoksa tamamlanmayabilir. Bu durumda sağlayıcıdan MySQL 8.0.19+ ve bu nesneleri oluşturma izni gerektiğini sor; dosyaları tekrar tekrar import etme.

## 3. Uygulama ayarını yap

`app/database.local.php` içindeki değerleri kontrol et. Yaygın ayarlar `host=localhost`, `port=3306` olur; veritabanı adı ve kullanıcı çoğunlukla hosting hesap önekiyle verilir. Gerçek değerleri hosting panelinden al. PHP ortam ayarı varsa `APP_ENV=production` yap. Uygulamayı HTTPS üzerinden aç.

## 4. İlk yönetici hesabı

Site üzerinden normal bir hesap oluştur. Sonra phpMyAdmin'de `sozluk` veritabanını açıp aşağıdaki sorgudaki e-posta adresini kendi hesabınla değiştirerek **bir kez** çalıştır:

```sql
UPDATE users
SET role_id = (SELECT role_id FROM roles WHERE code = 'admin' LIMIT 1)
WHERE email = 'kendi-eposta-adresin@example.com'
  AND status = 'active';
```

Çıkış yapıp yeniden giriş yaptıktan sonra `/admin` yolunu aç. Yönetim ekranı veritabanı tablolarının genel amaçlı editörü değildir.

## 5. Açılış kontrolü

Subdomain ana sayfası açılmalı ve `https://SUBDOMAIN_ADRESIN/health` adresi `{"status":"ok"}` yanıtı vermeli. Bu paket hazırlanırken hostingte import veya canlı istek testi yapılmadı; gerçek MySQL sürümü/izinleri ve subdomain yolu hosting panelinde doğrulanmalıdır.

## Taşınacak dosyalar

- `app/` klasörü (özel ve web kökü dışında)
- `public_html/` klasörünün içeriği (subdomain document root'una)
- `database/sozluk_hosting.sql` (phpMyAdmin'e import edilir; web köküne konmaz)

Yükleme ve kurulum tamamlandıktan sonra bu geçici paket klasörünü silebilirsin. Kaynak proje `src/` altında kalır.
