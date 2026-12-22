# Yazılım Terimleri Sözlüğü

Yalın PHP, PDO ve MySQL ile geliştirilen Türkçe arayüzlü yazılım kavramları sözlüğü. Mevcut uygulama sağlık kontrolü, katalog/ayrıntı, üyelik, kişisel favoriler, quiz çözme ve sonuç geçmişini içeriyor. Quiz örnek içeriği 7. aşamada eklenecek; tam yönetim ekranları sonraki aşamada.

## Teknolojiler

- PHP 8.2, Apache ve PDO
- MySQL 8.4
- HTML, CSS ve framework kullanmayan JavaScript
- Yerel çalışma için Docker Compose

## Mevcut ekranlar

- `/` ve `/concepts` yayımlanmış kavramları arama, konu, zorluk ve içerik dili filtreleriyle listeler.
- Arama Türkçe ve İngilizce dahil etkin çevirilerde çalışır. Varsayılan Türkçe katalogta Türkçe karşılığı bulunmayan kavramlar gösterilmez.
- `/concepts/{slug}` kavramın çevirilerini, konularını ve dil başına kullanım örneklerini gösterir.
- Giriş yapan kullanıcı katalog veya kavram ayrıntısından favori ekler/çıkarır; `/me/favorites` kişisel listesini gösterir.
- `/quizzes` aktif testleri dil ve zorlukla filtreler; giriş yapan kullanıcı test çözebilir ve `/me/quiz-attempts` üzerinden sonuçlarını izler.

`/health`, katalog/kavram, üyelik, favoriler, `/quizzes`, `/quizzes/{quizId}/attempts`, `/attempts/{attemptId}`, cevap/bitirme/sonuç yolları, `/me/quiz-attempts` ve rol kontrollü `/admin` mevcut route'lardır. `/admin` erişim kapısı hazırdır; içerik yönetim ekranları sonraki aşamadadır. Yerel veritabanına aktif quiz içeriği 7. aşamada eklenecek.

## Üyelik ve ilk yönetici

`/auth/register` üzerinden kayıt olan hesaplar her zaman normal üyedir; formdan rol seçilemez. Başarılı kayıttan sonra kullanıcı otomatik giriş yapar. Giriş, çıkış, favori ve quiz yazma formları CSRF korumalıdır. Giriş yapan kullanıcı katalog ve kavram ayrıntısından favori ekleyip çıkarabilir; listesi `/me/favorites` adresindedir. Quiz sonuçları `/me/quiz-attempts` ekranında görünür.

Yerel ortamda ilk yöneticiyi oluşturmak için:

1. Site üzerinden normal üye hesabı oluştur.
2. `.env` içinde `APP_ENV=local` olduğunu doğrula.
3. Terminalde e-posta adresini yazarak tek seferlik komutu çalıştır:

```bash
docker compose run --rm --build admin-bootstrap yonetici@example.test
```

E-posta kısmını yeni kaydettiğin gerçek adresle değiştir. Komut yalnızca yerel Compose hizmetinde root veritabanı parolasını kullanır; parola uygulama web konteynerine verilmez. Etkin bir yönetici varsa komut başka hesabı yükseltmez. İşlemden sonra çıkış yapıp tekrar giriş yap; yönetim erişimi yenilenmiş oturumda görünür.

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
docker compose exec -T web php /var/www/project/tests/auth_integration_test.php
docker compose exec -T web php /var/www/project/tests/favorites_integration_test.php
docker compose exec -T web php /var/www/project/tests/quiz_integration_test.php
docker compose exec -T web php /var/www/project/tests/database_integration_test.php
docker compose exec -T web php /var/www/project/tests/catalog_integration_test.php
docker compose exec -T db sh /var/www/project/tests/database_security_metadata_test.sh
```
