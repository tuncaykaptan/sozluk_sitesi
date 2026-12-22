# Test ve Kalite Güvencesi Raporu

## Test Stratejisi
Mevcut paket PHP sözdizimi, sağlık/route, auth/oturum, favori, MySQL, katalog/ayrıntı ve grant metadata entegrasyon kontrollerinden oluşur. Şu an ayrı saf-birim-test paketi yoktur. Uygulama testleri `sozluk_app` hesabıyla çalışır; DB metadata testi root bağlantısını yalnızca MySQL konteyneri içinde kullanıp rol grant'lerini denetler.

## Çalıştırma Komutları
```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/health_test.php
# MySQL entegrasyon testleri Compose web servisi içinde çalıştırılır.
docker compose exec -T web php /var/www/project/tests/wait_for_database.php
docker compose exec -T web php /var/www/project/tests/auth_integration_test.php
docker compose exec -T web php /var/www/project/tests/favorites_integration_test.php
docker compose exec -T web php /var/www/project/tests/database_integration_test.php
docker compose exec -T web php /var/www/project/tests/catalog_integration_test.php
docker compose exec -T db sh /var/www/project/tests/database_security_metadata_test.sh
curl --fail --silent --show-error http://localhost:8080/health
curl --fail --silent --show-error http://localhost:8080/concepts
```

## Test Sonuçları
Auth entegrasyon testi Türkçe kayıt/giriş/çıkışı, parola hash doğrulamasını, CSRF eksik/geçersiz token durumlarını, oturum kimliği yenilemeyi, devre dışı hesabı, tekrar e-postayı, sahte admin rol alanını ve üye/yönetici route sınırını doğrular. Favori entegrasyon testi katalog/detay formlarını, CSRF korumasını, aynı kavramı ikinci kez eklememeyi, kullanıcıya özel listeyi, başka kullanıcının favorisini silememeyi, kaldırmayı ve misafir erişimini doğrular. Favoriler `vw_favorite_concepts` ile oturumdaki kullanıcı kimliğine göre okunur; yazmalar `sp_add_favorite` ve `sp_remove_favorite` üzerinden yapılır. Kayıt ve giriş prosedürleri uygulama rolünün doğrudan kullanıcı INSERT/UPDATE/SELECT izni olmadan çalışır. Yerel bootstrap komutu ayrıca geçici test hesabıyla çalıştırıldı: üyeyi yönetici yaptı, maskeli view rolü doğruladı ve test hesabı silindi. Katalog/detay entegrasyon testi Türkçe ve İngilizce aramayı, içerik dili/konu/zorluk filtrelerini, çoklu konu ilişkisi için tek sonuç dönmesini, 12 kayıtlık sayfalamayı, çevirileri, örnekleri, taslak ve bilinmeyen slug için 404'ü, HTML kaçışını ve FULLTEXT `EXPLAIN` planını kontrol eder. DB entegrasyon testi etkin uygulama rolünü, root dışı bağlantıyı, Türkçe seed değerlerini, quiz cevap görünümünü, prosedürleri, fonksiyonları ve constraint davranışını kontrol eder. Root metadata testi 19 tablo, 8 view, 6 stored procedure, 2 fonksiyon, rapor okuyucu rolünün yalnızca iki izinli view'a erişimi ve uygulama rolünün auth rutinleri dışında kullanıcı INSERT/UPDATE alamadığını doğrular.

**Son doğrulama:** PHP syntax (`php -l`), shell syntax (`sh -n`), Compose ayarı, sağlık/route, auth/oturum, favori, DB/katalog entegrasyonları ve grant metadata kontrolleri geçti. CI iş akışı favori entegrasyon testini de çalıştırır.

## Bilinen Kısıtlar
Quiz işlevleri ile tam CRUD yönetim ekranları henüz HTTP ekranlarına bağlanmadı. `/admin` aşama 3'te rol kapısı olarak korunuyor; içerik yönetimi sonraki aşamadadır. Parola sıfırlama akışı yoktur. Ayrı bir kod stili linter'ı henüz eklenmedi; CI şu anda PHP syntax kontrolü ve testleri çalıştırıyor.
