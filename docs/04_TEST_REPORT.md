# Test ve Kalite Güvencesi Raporu

## Test Stratejisi
PHP handler'larının birim testleri ve MySQL'e bağlanan işlevler için entegrasyon testleri kullanılacak. Her özellik ve uç nokta kendi davranışını doğrulayan en az bir testle birlikte eklenecek.

## Çalıştırma Komutları
```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/health_test.php
# MySQL entegrasyon testi Compose web servisi içinde çalıştırılır.
docker compose exec -T web php /var/www/project/tests/database_integration_test.php
curl --fail --silent --show-error http://localhost:8080/health
```

## Test Sonuçları
PHP 8.2 konteynerinde dört PHP dosyasının sözdizimi kontrolü geçti. Sağlık testi ve MySQL entegrasyon testi geçti; entegrasyon paketi tabloları, view/procedure/function sayılarını, aktif uygulama rolünü, FULLTEXT indeksini, CHECK kısıtını, maskeleme, favori tekrarı ve quiz yanıt/puanlama rutinlerini doğruluyor. Temiz MySQL 8.4.13 konteyneri dört başlangıç SQL dosyasını hatasız uyguladı. `GET /health` HTTP isteği `200` ve `{"status":"ok"}` döndürdü. `docker compose config --quiet` başarılı.

## Bilinen Kısıtlar
Uygulamanın ürün özellikleri henüz tamamlanmadı. Sözlük, hesap, quiz ve yönetici işlevleri eklendikçe davranış testleri genişletilecek.
