# Yazılım Terimleri Sözlüğü

Yalın PHP, PDO ve MySQL ile geliştirilen Türkçe arayüzlü yazılım kavramları sözlüğü. Mevcut uygulama sağlık kontrolü, katalog/ayrıntı, üyelik, kişisel favoriler, quiz çözme/sonuç geçmişi, yönetim ekranları ve Türkçe/İngilizce örnek MVP içeriği içeriyor.

## Teknolojiler

- Yerelde PHP 8.2, Apache ve PDO; paylaşımlı hosting paketi PHP 8.1 ile uyumlu olacak şekilde hazırlanmıştır
- MySQL 8.4
- HTML, CSS ve framework kullanmayan JavaScript
- Yerel çalışma için Docker Compose

## Mevcut ekranlar

- `/` ve `/concepts` yayımlanmış kavramları arama, konu, zorluk ve içerik dili filtreleriyle listeler.
- Arama Türkçe ve İngilizce dahil etkin çevirilerde çalışır. Varsayılan Türkçe katalogta Türkçe karşılığı bulunmayan kavramlar gösterilmez.
- `/concepts/{slug}` kavramın çevirilerini, konularını ve dil başına kullanım örneklerini gösterir.
- Giriş yapan kullanıcı katalog veya kavram ayrıntısından favori ekler/çıkarır; `/me/favorites` kişisel listesini gösterir.
- `/quizzes` aktif testleri dil ve zorlukla filtreler; giriş yapan kullanıcı test çözebilir ve `/me/quiz-attempts` üzerinden sonuçlarını izler.
- `/admin` ve altındaki yönetim bölümleri yalnızca yöneticilere açıktır. Kavram, çeviri, dil, konu, kullanım örneği, test/soru/şık ve üye durumu yönetilir; kullanıcı e-postaları maskeli gösterilir.

`/health`, katalog/kavram, üyelik, favoriler, quiz/deneme/sonuç ve `/admin`, `/admin/concepts`, `/admin/languages`, `/admin/topics`, `/admin/examples`, `/admin/quizzes`, `/admin/users` yolları mevcuttur. Yönetim yazmaları CSRF korumalıdır; quiz sorusu ve doğru şık tek transaction içinde kaydedilir.

## MVP örnek içeriği

`src/database/seeds/mvp_content.json`, konu/çeviri/örnek ilişkilerini, 5 yeni yayımlanmış kavramı, iki taslak kavramı ve iki adet dilli örnek quizi içerir. Yerel MySQL'e tekrar çalıştırılabilir biçimde aktarmak için:

```bash
docker compose exec -T web php /var/www/project/src/bin/import_mvp_content.php
```

## Üyelik ve ilk yönetici

`/auth/register` üzerinden kayıt olan hesaplar her zaman normal üyedir; formdan rol seçilemez. Başarılı kayıttan sonra kullanıcı otomatik giriş yapar. Giriş, çıkış, favori ve quiz yazma formları CSRF korumalıdır. Giriş yapan kullanıcı katalog ve kavram ayrıntısından favori ekleyip çıkarabilir; listesi `/me/favorites` adresindedir. Quiz sonuçları `/me/quiz-attempts` ekranında görünür.

Yerel ortamda ilk yöneticiyi oluşturmak için:

1. Site üzerinden normal üye hesabı oluştur.
2. `.env` içinde `APP_ENV=local` olduğunu doğrula.
3. Terminalde e-posta adresini yazarak tek seferlik komutu çalıştır:

```bash
docker compose run --rm --build admin-bootstrap yonetici@example.test
```

E-posta kısmını yeni kaydettiğin gerçek adresle değiştir. Komut yalnızca yerel Compose hizmetinde root veritabanı parolasını kullanır; parola uygulama web konteynerine verilmez. Etkin bir yönetici varsa komut başka hesabı yükseltmez. İşlemden sonra çıkış yapıp tekrar giriş yap; yönetim erişimi yenilenmiş oturumda görünür. Hostingde ilk yöneticiyi oluşturmak için üye hesabıyla kaydolup veritabanında `roles.code='admin'` rolünü hesaba ata; sayısal role ID varsayma. Ardından çıkış yapıp tekrar giriş yap.

## Yerelde çalıştırma

Docker Desktop'ı açıp proje klasöründe şunları çalıştırın:

```bash
cp .env.example .env
docker compose up --build
```

Uygulama `http://localhost:8080` adresinde, MySQL ise yerel makinede `127.0.0.1:3307` portunda açılır. PHP uygulaması veritabanına Compose içindeki `db` servis adıyla bağlanır. Arka planda çalıştırmak için `docker compose up --build -d`, durdurmak için `docker compose down` kullanın.

Aşama 6'dan önce oluşturulmuş bir MySQL volume'unu kullanıyorsanız, bir kez şu geçişi çalıştırın:

```bash
docker compose exec -T db sh -lc 'mysql --user=root --password="$MYSQL_ROOT_PASSWORD" sozluk' < src/database/migrations/006_admin_panel.sql
```

Yeni bir veritabanı `src/database/init/` içindeki güncel şemayla kurulur; bu geçiş mevcut eski volume'lar içindir.

## Canlı erişim

Uygulama kullanıcının PHP hostingindeki subdomain üzerinde çalışıyor: [yazilim-sozlugu.tuncay.dev](https://yazilim-sozlugu.tuncay.dev). Sağlık kontrolü: [/health](https://yazilim-sozlugu.tuncay.dev/health). Hosting PHP 8.1 ve MariaDB 10.11.20 kullanıyor; yerel geliştirme PHP 8.2 ve MySQL 8.4 ile yapılıyor.

## Kontroller

```bash
composer install
composer lint
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/health_test.php
php tests/unit_test.php
```

MySQL entegrasyon kontrolleri için Compose servisleri çalışırken:

```bash
docker compose exec -T web php /var/www/project/tests/wait_for_database.php
docker compose exec -T web php /var/www/project/tests/auth_integration_test.php
docker compose exec -T web php /var/www/project/tests/favorites_integration_test.php
docker compose exec -T web php /var/www/project/tests/quiz_integration_test.php
docker compose exec -T web php /var/www/project/tests/admin_integration_test.php
docker compose exec -T web php /var/www/project/tests/mvp_seed_import_test.php
docker compose exec -T web php /var/www/project/tests/database_integration_test.php
docker compose exec -T web php /var/www/project/tests/catalog_integration_test.php
docker compose exec -T db sh /var/www/project/tests/database_security_metadata_test.sh
```
