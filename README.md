# Yazılım Terimleri Sözlüğü

Yazılım kavramlarını açıklama, farklı dillerde karşılık ve kullanım örnekleriyle öğrenmeye yarayan; favoriler, çoktan seçmeli quizler ve yönetici araçları içeren yalın PHP uygulaması.

## Teknolojiler

- PHP 8.2, Apache ve PDO
- MySQL 8.4
- HTML, CSS ve framework kullanmayan JavaScript
- Yerel çalışma için Docker Compose

## Sözlük ekranları

- `/` ve `/concepts` yayımlanmış kavramları arama, konu, zorluk ve içerik dili filtreleriyle listeler.
- Arama Türkçe ve İngilizce dahil etkin çevirilerde çalışır. Varsayılan Türkçe katalogta Türkçe karşılığı bulunmayan kavramlar gösterilmez.
- `/concepts/{slug}` kavramın çevirilerini, konularını ve dil başına kullanım örneklerini gösterir.

## Yerelde çalıştırma

Docker Desktop'ı açıp proje klasöründe şunları çalıştırın:

```bash
cp .env.example .env
docker compose up --build
```

Uygulama `http://localhost:8080` adresinde, MySQL ise yerel makinede `127.0.0.1:3307` portunda açılır. PHP uygulaması veritabanına Compose içindeki `db` servis adıyla bağlanır. Arka planda çalıştırmak için `docker compose up --build -d`, durdurmak için `docker compose down` kullanın.

## Kontroller

```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/health_test.php
```

MySQL entegrasyon kontrolleri için Compose servisleri çalışırken:

```bash
docker compose exec -T web php /var/www/project/tests/database_integration_test.php
docker compose exec -T web php /var/www/project/tests/catalog_integration_test.php
```
