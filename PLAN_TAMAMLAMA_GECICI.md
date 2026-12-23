# Geçici Proje Tamamlama Planı

Bu dosya, iki dersin kalan ihtiyaçlarını sırayla kapatmak için çalışma listemizdir. Her aşama tamamlandığında kutular ve kanıtlar güncellenecek; kod değişiklikleri test edilip GitHub'a gönderilecek.

> **Son görev:** Proje, teslim dosyaları ve sunum hazırlığı tamamen bitince bu geçici plan dosyasını sil ve silme commit'ini GitHub'a push et. Bu madde tamamlanmadan dosyayı silme.

## Çalışma kuralları

- Her aşamanın kendi kapsamındaki özellikleri, testleri ve dokümanları birlikte tamamlanır; aşağıdaki sıranın dışına taşan geliştirme yapılmaz.
- Bir özellik, testleri ve ilgili doküman güncellemeleri tamamlanmadan kapatılmış sayılmaz.
- Her geliştirme dilimi ayrı `feature/...` veya `fix/...` dalında yapılır; dal GitHub'a push edilir ve yeşil CI sonrasında PR ile `main` dalına alınır.
- Verimli çalışma: ilgili yerel kontrolleri bir kez çalıştır, aşamanın değişikliklerini tek PR'da topla, PR CI yeşil olunca birleştir; belgeye CI bağlantısı eklemek için yeni CI/commit üretme ve merge sonrası CI'ı ayrıca bekleme.
- Yerelde Docker Compose ve MySQL 8.4 kullanılır. Canlıya alma, kullanıcının klasik PHP/MySQL hosting hizmetinde yalnızca son teslim aşamasında yapılır.
- Görsel arayüz cilası işlevsel ekranlar tamamlandıktan sonra yapılır.

## Denetimde doğrulanan mevcut durum

- [x] Public GitHub deposu; çalışma dalı `main`, çalışma ağacı temiz.
- [x] Kaynaklar `src/`, testler `tests/` altında; `AGENTS.md`, `.env.example`, Dockerfile/Compose ve dört zorunlu doküman mevcut.
- [x] `.env` Git'e ekli değil ve `.gitignore` tarafından yok sayılıyor.
- [x] MySQL 8.4 çalışma zamanında 19 tablo, 8 view, 4 stored procedure ve 2 kullanıcı tanımlı fonksiyon doğrulandı.
- [x] MySQL'de aşama 6 öncesi 18 CHECK, 29 FOREIGN KEY, 19 PRIMARY KEY ve 12 UNIQUE kısıtı vardı; örnek arşiv durumu için bir CHECK daha eklendi.
- [x] Katalog ve kavram ayrıntısı gerçek MySQL verisine bağlı; `/health`, katalog ve kavram ayrıntısı yerelde çalışıyor.
- [x] Güncel lint, sağlık, veritabanı ve katalog testleri ile GitHub Actions CI geçti.
- [x] Türkçe seed kodlaması düzeltildi; Türkçe regresyon kontrolleri geçti.
- [x] Veritabanı sınırı: yalnızca 1 yayımlanmış kavram ve 1 aktif konu var; aktif quiz, kullanıcı, favori ve quiz denemesi yok.
- [x] Başlangıç denetiminde sağlık/katalog/detay dışında hesap ve yönetim akışları yoktu; aşama 3'te hesap ekranları ve `/admin` rol kapısı eklendi.
- [x] Güvenlik sınırı (başlangıç denetimi): roller ve maskeli kullanıcı view'ı tanımlıydı; uygulama rolünün şema çapında yetkisi genişti ve maskeli view davranış testi yoktu. Aşama 2'de kapatıldı.
- [x] Başlangıç denetiminde feature branch/PR geçmişi yoktu; aşama 1-2 ve CI takip değişiklikleri yeşil PR'larla `main` dalına birleştirildi.
- [x] Teslim sınırı: `SUBMISSION.json` içinde canlı URL, health URL, CI run URL, demo, zaman damgaları ve ekip bilgileri boş.

## Aşamalar

### 1. Dokümanları gerçek durumla hizalama — tamamlandı

- [x] PRD'de hedef/MVP özellikleri ile gerçekten tamamlanan özellikleri ayır; Türkçe arayüz, arama dili ve varsayılan katalog kararlarını kapat.
- [x] Mimari dokümanında çalışan endpoint'leri mevcut, hesap/favori/quiz/yönetim yollarını planlanan olarak işaretle.
- [x] README'ye yerel kurulum, mevcut route'lar ve canlıya alınmadığını belirten teslim alanını koy.
- [x] Test raporunda mevcut test kapsamını, komutları ve eksik PHP kullanıcı yetkilendirmesini açıkla.
- [x] Ürün kodu değişmedi; bu aşamada yalnızca dokümanlar düzenlendi.

**Kanıt:** `docs/01_PRD.md`, `docs/02_ARCHITECTURE.md`, `README.md` ve `docs/04_TEST_REPORT.md` mevcut route ve özellik durumunu aynı biçimde anlatır. Lint/test ve HTTP sonuçları test raporunda; [main dalındaki GitHub Actions CI](https://github.com/tuncaykaptan/sozluk_sitesi/actions/runs/51109539160) başarılı.

**Kabul:** PRD, mimari, README ve test raporu mevcut kodla çelişmiyor; notebook'taki zorunlu başlıklar korunuyor.

### 2. Veritabanı yetkileri ve güvenlik temeli — tamamlandı

- [x] Şema çapındaki izinleri kaldır; uygulama rolüne açık tablo/view/rutin izinleri ver ve kullanıcı tablosunda yalnızca `user_id` okuma izni tanımla.
- [x] Rapor okuyucu rolünü yalnızca `vw_users_masked` ve `vw_admin_dashboard_stats` view'larına sınırla; root metadata testi bu allowlist'i doğrular.
- [x] Test kullanıcısında maskeli e-posta değerini doğrula; ham e-posta/parola özeti kolonlarının view'da bulunmadığını ve temel kullanıcı verisinin app hesabına kapalı olduğunu test et.
- [x] Uygulama root hesabı kullanmıyor; mevcut public-only HTTP yollarında üye/yönetici PHP kontrolü yok. Bu durum mimaride açıkça yazıldı ve PHP kontrollerinin hesap/yönetim aşamalarında ekleneceği belirtildi.
- [x] App hesabı testleri, rapor rolü/şema envanteri metadata testi ve tüm test adımları GitHub Actions CI iş akışına eklendi.

**Kanıt:** `database_integration_test.php` uygulama rolünün root olmadığını, raw kullanıcı/favori/yanıt tablolarını okuyamadığını, view maskelemesini, rutin ve quiz akışını doğrular. Güncel `database_security_metadata_test.sh` 19 tablo, 8 view, 6 procedure, 2 function, yalnızca 2 rapor okuyucu view izni ve şema çapında grant bulunmadığını doğrular. Aşama 3, auth akışları için iki yeni procedure eklemiştir.

**Kabul:** Uygulama root kullanmıyor; etkin izinler gerekli işlemlerle sınırlı; maskelenmiş görünümün davranışı testli.

### 3. Hesap, oturum ve rol akışları — tamamlandı

- [x] Türkçe `GET/POST /auth/register`, `GET/POST /auth/login` ve `POST /auth/logout` akışları eklendi.
- [x] Parolalar `password_hash` ile saklanır ve `password_verify` ile sınanır; duplicate e-posta, hatalı parola ve devre dışı hesap ele alınır.
- [x] Kayıt/giriş/çıkışta oturum kimliği yenilenir; cookie `HttpOnly`, `SameSite=Lax`, HTTPS/production'da `Secure`; tüm POST formlarında CSRF token'ı vardır.
- [x] Kayıt işlemi rol parametresi kabul etmez; `sp_register_member` hesabı daima normal üye olarak oluşturur. Uygulama DB rolünde kullanıcı INSERT/UPDATE izni yoktur.
- [x] İlk yöneticiyi yalnızca `APP_ENV=local` iken çalışan, Compose `tools` profilindeki `admin-bootstrap` CLI komutuyla oluşturma yolu eklendi. Root parolası yalnızca tek seferlik hizmete verilir.
- [x] Üye/yönetici erişim kapısı, başarısız giriş, devre dışı hesap, CSRF, duplicate, rol taklidi ve oturum yenileme testleri eklendi.

**Kanıt:** `tests/auth_integration_test.php` hesap akışlarını ve rol kapısını doğrular. `docker compose run --rm --build admin-bootstrap ...` komutu geçici hesapla yerelde çalıştırıldı; `admin` rolü doğrulanıp test hesabı silindi. HTTP kontrolü oturum cookie'sinde `HttpOnly` ve `SameSite=Lax` bulunduğunu doğruladı. [Aşama 3 PR CI](https://github.com/tuncaykaptan/sozluk_sitesi/actions/runs/51122034049) geçti.

**Kabul:** Üye kaydolup oturum açıp kapatabiliyor; kullanıcı kendini yönetici yapamıyor; yetkisiz yönetici erişimi engelleniyor.

### 4. Favoriler

- [x] Giriş yapmış kullanıcıya katalog ve kavram ayrıntısından favori ekleme/çıkarma formu ekle.
- [x] `/me/favorites` liste ekranını ekle; tüm sorguları oturumdaki kullanıcı kimliğiyle sınırla.
- [x] Var olan `sp_add_favorite`, `sp_remove_favorite`, `vw_favorite_concepts` ve UNIQUE kısıtını uygulama akışlarında kullan.
- [x] Tekrar favorileme, başka kullanıcının favorisine erişim, CSRF ve çıkış yapmış istekler için test ekle.

**Kanıt:** `tests/favorites_integration_test.php` form ve route akışını, kullanıcı izolasyonunu, tekil favori kuralını, kaldırmayı, CSRF'yi ve misafir yönlendirmesini doğrular. Favori verisi yeni tablo veya şema değişikliği gerektirmeden mevcut view ve prosedürlerle işlenir.

**Kabul:** Aynı kullanıcı aynı kavramı tek kez favorileyebilir; üye yalnızca kendi listesini görür.

### 5. Quiz çözme ve sonuç geçmişi

- [x] Quiz kataloğunu aktif quizler, dil ve zorluk bilgileriyle göster.
- [x] Quiz başlatma, soru/şık gösterme, cevap kaydetme ve bitirme akışlarını mevcut procedure/view'larla bağla.
- [x] Doğru cevap bayrağını cevap gönderilmeden tarayıcıya sızdırma.
- [x] Sonuç ekranı ile yalnızca giriş yapan kullanıcının quiz geçmişini ekle.
- [x] Quiz sahipliği, geçersiz şık, tekrar cevap, tamamlanmış denemeyi değiştirme ve puan hesaplama durumlarını test et.

**Kanıt:** `tests/quiz_integration_test.php` aktif katalog, dil/zorluk, cevap gizliliği, oturum sahipliği, tekrar yanıt güncelleme, tamamlanan deneme kilidi, puan ve kişisel geçmişi doğrular. `sp_save_attempt_answer`, `sp_finalize_quiz_attempt`, `vw_quiz_choices`, `vw_quiz_catalog`, `vw_quiz_attempt_history` ve `fn_quiz_score_percent` mevcut veritabanı nesneleri kullanılır.

**Kabul:** Quiz baştan sona çözülebilir; puan DB rutiniyle hesaplanır; kullanıcı yalnızca kendi geçmişini görür.

### 6. Yönetim paneli

- [x] Yöneticiye özel panel ana sayfası ve erişim kontrolü ekle.
- [x] Kavram, çeviri, dil, kullanım örneği ve konu için listeleme/oluşturma/düzenleme/arşivleme akışlarını ekle.
- [x] Kavramın birden fazla konuya bağlanmasını ve her çeviri dilinin ayrı kaydını destekle.
- [x] Quiz, soru ve şık oluşturma/düzenleme akışında aktif soru başına tek doğru cevap kuralını işlem bütünlüğü içinde doğrula.
- [x] Üye durumunu yönet ve kişisel verileri yalnızca gereken maskeli görünümden göster.
- [x] Mevcut dashboard stats view'ını yönetici ekranında kullan.
- [x] Yönetici olmayan erişim, doğrulama, duplicate ve arşivleme davranışlarını test et.

**Kanıt:** `src/app/admin.php`, `src/database/init/01_schema.sql`, `src/database/init/03_security.sql` ve `tests/admin_integration_test.php`. Örnek arşivinde `examples.is_active` kullanılır; üye listesi `vw_users_masked` içinden okunur ve app rolüne yalnız `users.status` UPDATE izni verilir. Test dashboard view'ını, CSRF/rol kapısını, birden çok konu ve dil çevirilerini, arşivlemeyi, duplicate/validation hatalarını ve quizin tek doğru şık kuralını doğrular. PHP syntax ile tam yerel Compose test paketi geçti; CI workflow da admin entegrasyonunu çalıştırır.

**Kabul:** İstenen içerik türleri yönetici tarafından yönetilebilir; yönetici alanı üyelere kapalı; quiz doğru cevapları çözüm ekranına sızmaz.

### 7. Yeterli örnek içerik ve ilişkiler

- [x] Sözlük için Türkçe/İngilizce karşılık, açıklama, örnek ve konu ilişkileri içeren temsilî kavram seti hazırla.
- [x] Birden fazla konuya bağlı kavram, çevirisi eksik taslak ve yayımlanmamış kavram durumlarını kapsa.
- [x] Uçtan uca demo için soru/şık çevirileriyle en az birkaç aktif quiz ekle.
- [x] İçeriklerin tamamında UTF-8 ve seed tekrarlanabilirliğini doğrula.

**Kanıt:** `src/database/seeds/mvp_content.json` içinde 3 konu, 5 iki dilli yayımlanmış ve 2 çevirisi eksik taslak kavram, ayrıca 2 quiz ve toplam 8 tam çevrilmiş soru bulunur. `src/bin/import_mvp_content.php` bunu transaction içinde tekrar çalıştırılabilir biçimde içe alır; `tests/mvp_seed_import_test.php` tekrarlı importu, taslakların görünmemesini, kullanım örneklerini, UTF-8 Türkçe değerleri ve quiz dil/tek doğru cevap koşullarını test eder. Tek komut: `docker compose exec -T web php /var/www/project/src/bin/import_mvp_content.php`.

**Kabul:** Yerel kurulumda katalog, ayrıntı, favori, quiz ve yönetici akışları gerçekçi MVP verisiyle denenebiliyor.

### 8. Kalite, güvenlik ve ödev kanıtları

- [x] Saf yardımcı/iş mantığı için birim testlerini, PDO/HTTP akışları için entegrasyon testlerini tamamla.
- [x] PHP sözdizimi kontrolünün yanına otomatik kod stili linter'ı ekle ve CI'da çalıştır.
- [x] Hata durumlarında kullanıcıya sır göstermeden temel sunucu loglaması ekle.
- [x] Constraint, prosedür, view, fonksiyon, masking, rol yetkisi, FULLTEXT/EXPLAIN kanıtlarını test raporunda eşleştir.
- [x] CI'ı temiz MySQL hacmiyle çalıştır; tüm testler yeşil olmadan PR birleştirme.
- [x] `docs/04_TEST_REPORT.md` dosyasına gerçek komutları ve son CI sonucunu yaz.

**Kanıt:** `composer lint` PHPCS/PSR-12 çalıştırır; `tests/unit_test.php` saf kayıt ve kimlik doğrulama doğrulamasını, güvenli log biçimini test eder. `routes.php` beklenmeyen hata mesajı veya form/veri içeriği loglamadan sunucu error log'una route kategorisi ve exception sınıfı yazar. Veritabanı metadata testi 19 CHECK, 29 FK, 19 PK ve 12 UNIQUE kısıtını; 6 stored procedure, 8 view ve 2 fonksiyonu doğrular. FULLTEXT `EXPLAIN`, maskeli view ve izin allowlist testleri de `docs/04_TEST_REPORT.md` tablosunda dosyalarla eşleştirildi. CI aynı kontrolleri temiz Docker Compose/MySQL kurulumunda çalıştırır.

**Kabul:** Test, lint ve CI komutları tekrar çalıştırılabilir; rapordaki her iddianın test veya metadata kanıtı var.

### 9. İşlevler bittikten sonra arayüz cilası (şimdilik atlandı)

- [ ] Font ailesi ve tipografik hiyerarşiyi gözden geçir.
- [ ] Katalog, ayrıntı, hesap, quiz ve yönetim ekranlarında renk, boşluk ve bileşen tutarlılığını sağla.
- [ ] Mobil genişlik, klavye ile kullanım, odak görünümü, etiketler ve hata/boş durumlarını kontrol et.
- [ ] Arayüz değişikliklerinden sonra ekranları tarayıcıda doğrula ve mevcut testleri tekrar çalıştır.

**Kabul:** Tamamlanmış kullanıcı senaryoları masaüstü ve mobil görünümde okunaklı ve kullanılabilir; iş mantığı değişmemiş.

### 10. Hosting paketi hazırlığı (canlıya alma kullanıcı tarafından)

- [ ] Tüm kullanıcı senaryolarını yerel Docker Compose ortamında son kez yürüt. **Kullanıcı isteğiyle atlandı; bu aşamada çalıştırılmayacak.**
- [x] Hosting PHP 8.1 ve MariaDB 10.11.20 bilgilerini kaydet; PDO MySQL ve rewrite gereksinimlerini belirle.
- [x] Web kökü dışında kullanılacak örnek DB config dosyasını ekle; gerçek parola veya `.env` dosyasını pakete/depoya koyma.
- [x] Yayımlanmış MVP içeriğiyle tek SQL import dosyası ve public/private uygulama dosyalarını `canliya_alma/` içine hazırla.
- [x] Kullanıcı paketi yükleyip SQL'i import etti; canlı uygulamanın çalıştığını bildirdi.
- [ ] Ekip, notebook son doğrulamasından önce canlı health, kayıt/giriş, favori, quiz ve yönetici senaryolarını son kez manuel kontrol edecek.

**Aşama 10 durumu:** Kullanıcı hosting kurulumunu tamamlayıp `canliya_alma/` dosyalarını projeden çıkardı; subdomain uygulaması çalışıyor. Paket silme değişiklikleri henüz commit edilmedi. Yerel Docker Compose kullanıcı senaryoları son kabul adımı olarak bilerek yeniden yürütülmedi.

### 11. Teslim ve sunum hazırlığı

- [x] `SUBMISSION.json` içine canlı URL, health URL ve yeşil CI bağlantısını ekle; demo bağlantısı ve zaman damgalarını video çekilene kadar boş bırak.
- [x] Üç ekip üyesinin öğrenci, GitHub ve rol bilgilerini kullanıcıdan alıp ekle.
- [x] Notebook gereği `repo_bundle.txt` ve `git_history.txt` üret; teslim ZIP'inde yalnızca istenen üç teslim dosyasını bulundur.
- [ ] Ekip 3–5 dakikalık liste dışı demo kaydında canlı ürün, temel akış/hata senaryosu, yeşil CI ve YZ çalışma sürecini gösterecek; video URL/timestamp değerlerini sonra ekleyecek.
- [ ] Kullanıcı için mimari, ERD, endpoint'ler, veri akışı ve DB dersinin 11 ölçütünün projede nerede karşılandığını anlatan çalışma/sunum notu hazırla.
- [ ] Bütün proje tamamlandıktan sonra bu planı çalışma ağacından sil ve silme commit'ini push et.

**Kabul:** Teslim bağlantıları herkese açık ve çalışır; demo notebook sırasını izler; kullanıcı projeyi ve hocanın ölçütlerinin uygulamasını açıklayabilir; bu dosya silinmiştir.
