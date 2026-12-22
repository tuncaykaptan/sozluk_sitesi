# Test ve Kalite Güvencesi Raporu

## Test Stratejisi
Mevcut paket PHP sözdizimi, sağlık/route, auth/oturum, favori, quiz, MySQL, katalog/ayrıntı, MVP seed içe aktarma ve grant metadata entegrasyon kontrollerinden oluşur. Şu an ayrı saf-birim-test paketi yoktur. Uygulama testleri `sozluk_app` hesabıyla çalışır; DB metadata testi root bağlantısını yalnızca MySQL konteyneri içinde kullanıp rol grant'lerini denetler.

## Çalıştırma Komutları
```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/health_test.php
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

**Son doğrulama:** PHP syntax kontrolü, health/auth/favorite/quiz/admin/database/catalog/MVP seed entegrasyonları, MySQL grant metadata kontrolü ve yerel HTTP health/katalog kontrolleri geçti. CI iş akışı MVP seed tekrar çalıştırılabilirlik testini de çalıştırır.

## Bilinen Kısıtlar
Parola sıfırlama akışı yoktur. Ayrı bir kod stili linter'ı henüz eklenmedi; CI şu anda PHP syntax kontrolü ve testleri çalıştırıyor.
