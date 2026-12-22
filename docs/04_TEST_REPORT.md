# Test ve Kalite Güvencesi Raporu

## Test Stratejisi
PHP handler'larının birim testleri ve MySQL'e bağlanan işlevler için entegrasyon testleri kullanılacak. Her özellik ve uç nokta kendi davranışını doğrulayan en az bir testle birlikte eklenecek.

## Çalıştırma Komutları
```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/health_test.php
# MySQL entegrasyon testleri Compose web servisi içinde çalıştırılır.
docker compose exec -T web php /var/www/project/tests/database_integration_test.php
docker compose exec -T web php /var/www/project/tests/catalog_integration_test.php
curl --fail --silent --show-error http://localhost:8080/health
curl --fail --silent --show-error http://localhost:8080/concepts
```

## Test Sonuçları
PHP 8.2 konteynerinde kaynak ve test dosyalarının sözdizimi kontrolü geçti. Sağlık/route testi, mevcut DB entegrasyon testi ve katalog/ayrıntı entegrasyon testi geçti. Yeni test arama dil davranışını, seçili dilde içerik bulunmasını, konu/zorluk filtresini, birden fazla konuya bağlı kavramın tek sonuç olmasını, sayfalamayı, çevirileri, örnekleri, 404 durumunu ve HTML kaçışını doğruluyor. `EXPLAIN` kontrolü terim/açıklama aramasının FULLTEXT indeksini kullandığını doğruluyor. Seed karakter kümesi ve Türkçe dil/rol/konu/açıklama/örnek alanları için UTF-8 regresyon kontrolleri geçiyor. `GET /health` ve katalog HTTP istekleri başarılı.

## Bilinen Kısıtlar
Hesap, favori, quiz ve yönetici işlevleri henüz uygulama ekranlarına bağlanmadı; ilgili testler bu özellikler geliştirildikçe genişletilecek.
