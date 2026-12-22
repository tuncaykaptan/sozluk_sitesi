# Yazılım Terimleri Sözlüğü

Yalın PHP, PDO ve MySQL ile geliştirilen Türkçe arayüzlü yazılım kavramları sözlüğü. Ürün hedefinde favoriler, çoktan seçmeli quizler ve yönetici araçları bulunuyor; mevcut çalışan uygulama sağlık kontrolü, arama/katalog ve kavram ayrıntı ekranlarını içeriyor.

## Teknolojiler

- PHP 8.2, Apache ve PDO
- MySQL 8.4
- HTML, CSS ve framework kullanmayan JavaScript
- Yerel çalışma için Docker Compose

## Mevcut ekranlar

- `/` ve `/concepts` yayımlanmış kavramları arama, konu, zorluk ve içerik dili filtreleriyle listeler.
- Arama Türkçe ve İngilizce dahil etkin çevirilerde çalışır. Varsayılan Türkçe katalogta Türkçe karşılığı bulunmayan kavramlar gösterilmez.
- `/concepts/{slug}` kavramın çevirilerini, konularını ve dil başına kullanım örneklerini gösterir.

`/health`, `/`, `/concepts`, `/concepts/{slug}` mevcut route'lardır. Kayıt/giriş, favoriler, quiz ve yönetim ekranları henüz uygulama route'u değildir.

## Yerelde çalıştırma

Docker Desktop'ı açıp proje klasöründe şunları çalıştırın:

```bash
cp .env.example .env
docker compose up --build
```

Uygulama `http://localhost:8080` adresinde, MySQL ise yerel makinede `127.0.0.1:3307` portunda açılır. PHP uygulaması veritabanına Compose içindeki `db` servis adıyla bağlanır. Arka planda çalıştırmak için `docker compose up --build -d`, durdurmak için `docker compose down` kullanın.

## Canlı erişim

Proje henüz canlıya dağıtılmadı. Canlı URL ve `/health` adresi, yerel geliştirme tamamlanıp son dağıtım yapıldığında `SUBMISSION.json` dosyasına eklenecek.

## Kontroller

```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/health_test.php
```

MySQL entegrasyon kontrolleri için Compose servisleri çalışırken:

```bash
docker compose exec -T web php /var/www/project/tests/wait_for_database.php
docker compose exec -T web php /var/www/project/tests/database_integration_test.php
docker compose exec -T web php /var/www/project/tests/catalog_integration_test.php
docker compose exec -T db sh /var/www/project/tests/database_security_metadata_test.sh
```
