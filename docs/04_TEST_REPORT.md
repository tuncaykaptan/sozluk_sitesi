# Test ve Kalite Güvencesi Raporu

## Test Stratejisi
Paket Composer üzerinden PHP_CodeSniffer/PSR-12 linter'ı, saf doğrulama/oturum-yardımcısı birim testleri, sağlık/route, auth/oturum, favori, quiz, MySQL, katalog/ayrıntı, MVP seed içe aktarma ve grant metadata entegrasyon testlerini içerir. Uygulama testleri `sozluk_app` hesabıyla çalışır; DB metadata testi root bağlantısını yalnızca MySQL konteyneri içinde kullanıp rol grant'lerini denetler.

## Çalıştırma Komutları
```bash
composer install
composer lint
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/health_test.php
php tests/unit_test.php
# MySQL entegrasyon testleri Compose web servisi içinde çalıştırılır.
docker compose exec -T web php /var/www/project/tests/wait_for_database.php
docker compose exec -T web php /var/www/project/tests/auth_integration_test.php
docker compose exec -T web php /var/www/project/tests/favorites_integration_test.php
docker compose exec -T web php /var/www/project/tests/quiz_integration_test.php
docker compose exec -T web php /var/www/project/tests/admin_integration_test.php
docker compose exec -T web php /var/www/project/tests/database_integration_test.php
docker compose exec -T web php /var/www/project/tests/catalog_integration_test.php
docker compose exec -T web php /var/www/project/tests/mvp_seed_import_test.php
docker compose exec -T db sh /var/www/project/tests/database_security_metadata_test.sh
curl --fail --silent --show-error http://localhost:8080/health
curl --fail --silent --show-error http://localhost:8080/concepts
```

## Test Sonuçları
Auth entegrasyon testi Türkçe kayıt/giriş/çıkışı, parola hash doğrulamasını, CSRF eksik/geçersiz token durumlarını, oturum kimliği yenilemeyi, devre dışı hesabı, tekrar e-postayı, sahte admin rol alanını ve üye/yönetici route sınırını doğrular. Favori entegrasyon testi katalog/detay formlarını, CSRF korumasını, aynı kavramı ikinci kez eklememeyi, kullanıcıya özel listeyi, başka kullanıcının favorisini silememeyi, kaldırmayı ve misafir erişimini doğrular. Quiz entegrasyon testi aktif katalog, dil/zorluk filtresi, soru/şık gösterimi, doğru yanıt açıklamasının gizli kalması, CSRF, farklı kullanıcıya ait deneme/sonuç erişimi, başka soruya ait şık, açık denemede yanıt güncelleme, tamamlanan denemeyi değiştirememe ve DB hesaplı skoru doğrular. Admin entegrasyon testi misafir/üye erişimini, CSRF, dashboard view, dil/çeviri, çoklu konu, tekrar eden slug, örnek arşivleme, quiz/soru/şık transaction'ı, tek doğru cevap, hatalı seçim, maskeli kullanıcı listesi, status-only güncelleme ve arşivlenmiş kavramın 404 olmasını doğrular. MVP seed entegrasyon testi JSON doğrulamasını, tekrar içe aktarmada yinelenen kayıt oluşmamasını, UTF-8 Türkçe katalog verisini, draft gizliliğini, kullanım örneklerini ve her quiz dilinde tek doğru yanıt/çeviri tamamlığını kontrol eder. Quiz okuması `vw_quiz_catalog`, `vw_quiz_choices` ve `vw_quiz_attempt_history`; cevap ve puanlama mevcut quiz prosedürleri üzerinden yapılır. Favoriler `vw_favorite_concepts` ile oturumdaki kullanıcı kimliğine göre okunur; yazmalar `sp_add_favorite` ve `sp_remove_favorite` üzerinden yapılır. Yönetici dashboard `vw_admin_dashboard_stats`, hesap listesi `vw_users_masked` kullanır; uygulama rolünün kullanıcı tablosunda yalnızca `status` UPDATE ve `user_id` SELECT kolon izni vardır. Katalog/detay entegrasyon testi Türkçe ve İngilizce aramayı, içerik dili/konu/zorluk filtrelerini, çoklu konu ilişkisi için tek sonuç dönmesini, 12 kayıtlık sayfalamayı, çevirileri, örnekleri, taslak ve bilinmeyen slug için 404'ü, HTML kaçışını ve FULLTEXT `EXPLAIN` planını kontrol eder. DB entegrasyon testi etkin uygulama rolünü, root dışı bağlantıyı, Türkçe seed değerlerini, quiz cevap görünümünü, prosedürleri, fonksiyonları ve constraint davranışını kontrol eder. Root metadata testi 19 tablo, 8 view, 6 stored procedure, 2 fonksiyon, rapor okuyucu rolünün yalnızca iki izinli view'a erişimi ve kullanıcı yetkilerinin dar kolon allowlist'ini doğrular.

### Veritabanı dersi ölçüt kanıtları

| Ölçüt | Uygulama kanıtı | Doğrulama |
| --- | --- | --- |
| Varlık sayısı, normalizasyon, PK/FK/UNIQUE/CHECK | `src/database/init/01_schema.sql` | Metadata testi 19 tablo, 19 CHECK, 29 FK, 19 PK ve 12 UNIQUE sayısını doğrular; `database_integration_test.php` CHECK davranışını çalıştırır |
| Sorgu performansı | FULLTEXT ve filtre indeksleri, sayfalı PDO sorguları | `catalog_integration_test.php` FULLTEXT sorgusunda `EXPLAIN` anahtarını doğrular |
| Stored procedure, view ve fonksiyon | `src/database/init/02_routines_and_views.sql` | `database_integration_test.php` rutinleri, maskeyi ve puan fonksiyonunu çağırır |
| Rol, yetki ve maskeleme | `src/database/init/03_security.sql`, `vw_users_masked` | `database_security_metadata_test.sh`, `database_integration_test.php`, `admin_integration_test.php` |
| Ön yüz ve erişim akışları | PHP route/render dosyaları | health, katalog, auth, favorites, quiz ve admin entegrasyon testleri |

Metadata testi ayrıca 6 stored procedure, 8 view, 2 fonksiyon, maskeli kullanıcı view'ı ve dar rol izinlerini doğrular. Katalog entegrasyon testi FULLTEXT indeks seçimini `EXPLAIN` ile doğrular.

`tests/unit_test.php` kayıt doğrulamasını, parola/hesap durumunu, özel DB config dosyasının doğru yüklenmesini/hatalı biçimde reddedilmesini ve loglarda istek kimliği/istisna mesajı sızmamasını kontrol eder. Uygulamanın beklenmeyen hataları sunucu `error_log` kanalına yalnız HTTP yöntemi, sabit route kategorisi ve istisna sınıfı olarak kaydedilir; mesaj, query ve form değerleri yazılmaz.

**Son otomatik doğrulama:** PHP_CodeSniffer, PHP syntax kontrolü, saf-birim, health/auth/favorite/quiz/admin/database/catalog/MVP seed entegrasyonları, MySQL grant metadata kontrolü ve yerel HTTP health/katalog kontrolleri önceki yeşil CI koşusunda geçti. Son hosting yüklemesinden sonra uygulama ve yönetici erişimini öğrenci ekibi canlı sunucuda doğruladı. Teslim öncesi notebook doğrulayıcısı ve son kullanıcı senaryoları bu aşamada yeniden çalıştırılmadı; ekip tarafından yapılacak.

## Bilinen Kısıtlar
Parola sıfırlama akışı yoktur. Kod stili denetimi CI'da PHP_CodeSniffer/PSR-12 ile yapılır; yeni ölçütlü özellikler eklendikçe birim ve entegrasyon testlerinin kapsamı büyütülmelidir.
