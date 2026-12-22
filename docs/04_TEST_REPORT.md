# Test ve Kalite Güvencesi Raporu

## Test Stratejisi
Mevcut paket PHP sözdizimi, sağlık/route, MySQL entegrasyon ve katalog/ayrıntı entegrasyon kontrollerinden oluşur. Şu an ayrı saf-birim-test paketi yoktur. DB testi uygulamanın `sozluk_app` hesabıyla çalışır; DB metadata testi root bağlantısını yalnızca MySQL konteyneri içinde kullanıp rol grant'lerini denetler.

## Çalıştırma Komutları
```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/health_test.php
# MySQL entegrasyon testleri Compose web servisi içinde çalıştırılır.
docker compose exec -T web php /var/www/project/tests/wait_for_database.php
docker compose exec -T web php /var/www/project/tests/database_integration_test.php
docker compose exec -T web php /var/www/project/tests/catalog_integration_test.php
docker compose exec -T db sh /var/www/project/tests/database_security_metadata_test.sh
curl --fail --silent --show-error http://localhost:8080/health
curl --fail --silent --show-error http://localhost:8080/concepts
```

## Test Sonuçları
Katalog/detay entegrasyon testi Türkçe ve İngilizce aramayı, içerik dili/konu/zorluk filtrelerini, çoklu konu ilişkisi için tek sonuç dönmesini, 12 kayıtlık sayfalamayı, çevirileri, örnekleri, taslak ve bilinmeyen slug için 404'ü, HTML kaçışını ve FULLTEXT `EXPLAIN` planını kontrol eder. DB entegrasyon testi şema nesnelerini, etkin uygulama rolünü, root dışı bağlantıyı, Türkçe seed değerlerini, quiz cevap görünümünü, prosedürleri, fonksiyonları ve constraint davranışını kontrol eder. Güvenlik kontrolleri uygulama hesabının ham kullanıcı e-posta/parola özeti ile `favorites` ve `attempt_answers` tablolarını okuyamadığını; maskeli kullanıcı görünümünün adresi maskeleyip hassas kolonları göstermediğini doğrular. Root metadata testi rapor okuyucu rolünün yalnızca `vw_users_masked` ve `vw_admin_dashboard_stats` view'larını alabildiğini ve uygulama rolünde şema çapında izin bulunmadığını kontrol eder.

**Son doğrulama:** `docker compose config --quiet`, PHP syntax (`php -l`), güvenlik shell syntax (`sh -n`), sağlık/route testi, veritabanı hazır olma kontrolü, veritabanı entegrasyon testi, katalog/ayrıntı entegrasyon testi, MySQL güvenlik metadata testi ve `/health` ile katalog HTTP kontrolleri geçti. [main dalındaki GitHub Actions CI run 51109539160](https://github.com/tuncaykaptan/sozluk_sitesi/actions/runs/51109539160) tüm CI adımlarını geçti. Önceki post-merge koşusunda bulunan bağlantı yarışını TCP healthcheck ve uygulama hesabıyla hazır olma kontrolü giderdi.

## Bilinen Kısıtlar
Hesap/oturum, PHP üye-yönetici kontrolü, favori, quiz ve yönetim işlevleri henüz HTTP ekranlarına bağlanmadı. Bu nedenle SQL rollerinin tek başına uygulama kullanıcı yetkilendirmesini tamamladığı ileri sürülmüyor; PHP kontrolleri ilgili akışlar eklenirken test edilecek. Ayrı bir kod stili linter'ı henüz eklenmedi; CI şu anda PHP syntax kontrolü ve testleri çalıştırıyor.
