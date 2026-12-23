# Sistem Mimarisi ve Tasarım

## Sistem Mimarisi

Hedef mimari yalın PHP 8.2, Apache, PDO ve MySQL 8.4 kullanır. Arayüz HTML, CSS ve framework kullanmayan JavaScript'ten oluşur. **Mevcut uygulama** sağlık, katalog, kavram ayrıntısı, hesap, kullanıcıya özel favoriler, quiz çözme/sonuç geçmişi, yönetim ekranları ve Türkçe/İngilizce örnek MVP içeriğini sunar. Oturumlar güvenli cookie ayarlarıyla tutulur, kimlik doğrulamada oturum kimliği yenilenir ve tüm POST formları CSRF token'ı kullanır. Başlangıç arayüzü Türkçedir; içerik Türkçe ve İngilizce çevirilerle tutulur.

Mevcut HTTP yüzeyi: `GET /health`, katalog/kavram, hesap/favori, quiz/deneme/sonuç yolları ve rol kontrollü `GET/POST /admin/{concepts,languages,topics,examples,quizzes,users}`. Yönetim işlemleri aynı kaynak yolunda form POST ile yürütülür.

```mermaid
flowchart LR
    B[Tarayıcı<br/>HTML / CSS / JavaScript] --> A[Apache + yalın PHP]
    A --> S[Uygulama katmanı<br/>oturum, roller, katalog, quiz, yönetim]
    S --> D[(MySQL 8.4<br/>InnoDB)]
    S --> H[GET /health]
```

Kaynaklar `src/` altında, testler `tests/` altında tutulur. `src/public/` web giriş noktası ve statik dosyaları; `src/app/` PHP iş mantığını; `src/database/` şema, rutin, view ve örnek veri SQL'lerini içerir. Yerel Compose tanımı PHP/Apache ile resmi MySQL imajını birlikte başlatır. PHP uygulaması framework kullanmaz.

Yerel geliştirme PHP 8.2/MySQL 8.4 kullanır. Paylaşımlı hosting paketi PHP 8.1+ ve MySQL 8.0.19+ hedefler. Uygulama veritabanı ayarlarını önce süreç ortam değişkenlerinden, bunlar yoksa `src/app/database.local.php` dosyasından alır; gerçek hosting dosyası web kökü dışında ve Git dışında tutulmalıdır. Hosting için ayrıntılı dosya yerleşimi ve import yönergesi `canliya_alma/KURULUM.md` içindedir.

### Veritabanı ölçütlerine karşılık

| Ölçüt | Tasarım karşılığı |
| --- | --- |
| RDBMS seçimi | Yerelde resmi `mysql:8.4`; paylaşımlı hostingte MariaDB 10.11.20 |
| En az 6 varlık | MySQL şemasında 19 temel tablo bulunur |
| Normalizasyon | Çeviriler, konular, quiz seçenekleri ve kullanıcı yanıtları ayrı tablolarda; çoktan çoğa ilişkiler ara tablolarla |
| Anahtar ve bütünlük | PK, FK, UNIQUE, CHECK, NOT NULL; InnoDB ve uygun silme kuralları |
| En az 5 kısıt / 3 tür | Mevcut şemada PRIMARY KEY, UNIQUE, FOREIGN KEY ve CHECK kısıtları tanımlıdır |
| Sorgu performansı | Arama ve filtre indeksleri, FK indeksleri, sayfalama, EXPLAIN incelemesi |
| Stored procedure | 6: üye kaydı, kimlik doğrulama hesabını bulma, favori ekleme/silme, yanıt kaydetme, quiz sonucunu tamamlama |
| View | 8: katalog, konu eşleşmeleri, favoriler, quiz kataloğu/şıkları, quiz geçmişi, maskeli üyeler, yönetim istatistikleri |
| Kullanıcı tanımlı fonksiyon | En az 2: e-posta maskeleme ve quiz yüzdesi hesaplama |
| Yetkilendirme/maskeleme | MySQL tablo/view/rutin grant'leri kullanılır; PHP rol kapısı, maskeli üye listesi, yalnızca status kolonunu güncelleme ve CSRF korumalı yönetim yazmaları uygulanmıştır |
| Ön yüz | Sade, responsive HTML/CSS ve vanilla JavaScript; erişilebilir form ve durum mesajları |

## Veritabanı Şeması (ERD)

Modelin temel tabloları:

- `roles`, `users`: üye ve yönetici hesabı. Her kullanıcının bir uygulama rolü olur.
- `languages`, `concepts`, `concept_translations`: dil bağımsız kavram ile dil başına terim ve açıklama.
- `topics`, `topic_translations`, `concept_topics`: çevrilebilir konu adları ve kavram-konu çoktan çoğa ilişkisi.
- `examples`, `example_translations`: kavrama bağlı, dil başına kullanım örnekleri.
- `quizzes`, `quiz_translations`, `quiz_questions`, `question_translations`, `question_choices`, `choice_translations`: çevrilebilir quiz, soru ve şık içeriği; doğru şık bilgisi yalnızca sunucuda kullanılır.
- `favorites`: üye-kavram ilişkisi.
- `quiz_attempts`, `attempt_answers`: deneme özeti ve soru başına verilen yanıt.

```mermaid
erDiagram
    ROLES ||--o{ USERS : assigns
    USERS ||--o{ FAVORITES : saves
    CONCEPTS ||--o{ FAVORITES : is_saved
    LANGUAGES ||--o{ CONCEPT_TRANSLATIONS : labels
    CONCEPTS ||--o{ CONCEPT_TRANSLATIONS : has
    TOPICS ||--o{ TOPIC_TRANSLATIONS : has
    LANGUAGES ||--o{ TOPIC_TRANSLATIONS : labels
    CONCEPTS ||--o{ CONCEPT_TOPICS : classified_as
    TOPICS ||--o{ CONCEPT_TOPICS : includes
    CONCEPTS ||--o{ EXAMPLES : demonstrates
    EXAMPLES ||--o{ EXAMPLE_TRANSLATIONS : has
    LANGUAGES ||--o{ EXAMPLE_TRANSLATIONS : labels
    QUIZZES ||--o{ QUIZ_TRANSLATIONS : has
    LANGUAGES ||--o{ QUIZ_TRANSLATIONS : labels
    QUIZZES ||--o{ QUIZ_QUESTIONS : contains
    CONCEPTS ||--o{ QUIZ_QUESTIONS : tests
    QUIZ_QUESTIONS ||--o{ QUESTION_TRANSLATIONS : has
    LANGUAGES ||--o{ QUESTION_TRANSLATIONS : labels
    QUIZ_QUESTIONS ||--o{ QUESTION_CHOICES : offers
    QUESTION_CHOICES ||--o{ CHOICE_TRANSLATIONS : has
    LANGUAGES ||--o{ CHOICE_TRANSLATIONS : labels
    USERS ||--o{ QUIZ_ATTEMPTS : takes
    QUIZZES ||--o{ QUIZ_ATTEMPTS : attempted
    QUIZ_ATTEMPTS ||--o{ ATTEMPT_ANSWERS : records
    QUIZ_QUESTIONS ||--o{ ATTEMPT_ANSWERS : answered
    QUESTION_CHOICES ||--o{ ATTEMPT_ANSWERS : selected
```

Anahtarlar ve bütünlük kuralları:

- Her tabloda birincil anahtar bulunur. Bağlantı tablolarında çift kolonlu PK veya UNIQUE kullanılır.
- `users.email`, `roles.code`, `languages.code` ve `concepts.slug` UNIQUE olur.
- Çeviri tablolarında `(entity_id, language_id)` UNIQUE olur; aynı kavrama aynı dilde tekrar kayıt girilemez.
- `concept_topics` ve `favorites` sırasıyla `(concept_id, topic_id)` ve `(user_id, concept_id)` çiftlerini UNIQUE/PK yapar. Favori prosedürü tekrar eklemeyi güvenle sonuçsuz bırakır.
- İlişkiler FK ile korunur. Çeviri/ara tablo satırları üst kayıt silinince CASCADE; kullanıcı ve geçmiş kayıtlarında varsayılan davranış RESTRICT veya hesabı pasifleştirmedir.
- Gerekli alanlar NOT NULL; seviye, durum, pozitif sıra numarası ve 0–100 quiz yüzdesi CHECK ile sınırlandırılır.
- Tablolar InnoDB ve metinler `utf8mb4` kullanır. Quizde bir sorunun tam bir doğru şıkkı olması yönetici kayıt akışı/prosedürü içinde doğrulanır; doğru cevap şıklar API yanıtında gösterilmez.
- Quiz denemesinde puan ve doğru/toplam sayısı, deneme tamamlandığı andaki sonucu korumak için snapshot olarak saklanır; yanıtların kendisi ayrı `attempt_answers` kayıtlarındadır.

Normalizasyon yaklaşımı: dil başına kolon açılmaz; terim, açıklama, örnek, konu, soru ve şık çevirileri dil ilişkili ayrı tablolardadır. Bir kavramın birden fazla konusu ara tabloyla tutulur. Quiz soruları, şıkları, denemeler ve verilen cevaplar ayrı varlıklardır. Böylece tekrar eden gruplar ve çeviri güncellemelerindeki anomali azaltılır.

## API Özeti

PHP giriş noktası framework kullanmaz. Aşağıdaki mevcut yollar uygulamada çalışır:

- `GET /health` — Uygulamanın ayakta olduğunu döndürür; parola veya bağlantı sırrı göstermez.
- `GET /`, `GET /concepts?q=&topic=&difficulty=&language=&page=` — Sunucu tarafında oluşturulan katalog ekranı. Arama tüm etkin dil çevirilerini tarar; kartlar seçilen dilde gösterilir ve varsayılan dil Türkçedir. Bir konuya bağlı kavram sonuçta tek kez görünür.
- `GET /concepts/{slug}` — Yayımlanmış kavramın etkin dillerdeki terim ve açıklamalarını, konu adlarını, kullanım örneklerini ve kullanım notlarını gösterir. Bulunmayan veya yayımlanmamış slug `404` döndürür.
- `GET /auth/register`, `POST /auth/register` — Türkçe kayıt formu ve normal üye kaydı; rol alanı istemciden alınmaz.
- `GET /auth/login`, `POST /auth/login` — Türkçe giriş formu ve parola doğrulama. Başarısız, bulunmayan veya devre dışı hesaplar aynı genel hata mesajını alır.
- `POST /auth/logout` — CSRF korumalı çıkış; oturum temizlenir ve eski oturum kimliği geçersizleştirilir.
- `GET /me/favorites` — Yalnızca oturumdaki kullanıcıya ait favorileri Türkçe terim önceliğiyle gösterir.
- `POST /favorites/{conceptId}` — CSRF korumalı formdan `_action=add` veya `_action=remove` alır; kullanıcı kimliği yalnızca oturumdan alınır ve veritabanı prosedürleri çağrılır.
- `GET /quizzes?language=&difficulty=` — Etkin testleri seçili dil ve zorlukta listeler.
- `POST /quizzes/{quizId}/attempts` — Oturumdaki kullanıcı için seçilen dilde deneme başlatır; aktif quiz ve çevrilebilir soru/şıkları doğrular.
- `GET /attempts/{attemptId}` — Yalnızca deneme sahibine soru ve şıkları gösterir; doğru cevap ve açıklama tarayıcıya gönderilmez.
- `POST /attempts/{attemptId}/answers`, `POST /attempts/{attemptId}/submit` — CSRF korumalı olarak cevabı kaydeder veya `sp_finalize_quiz_attempt` ile puanı tamamlar.
- `GET /attempts/{attemptId}/result`, `GET /me/quiz-attempts` — Yalnızca oturum sahibine tamamlanan sonucu ve kişisel geçmişi gösterir.
- `GET /admin` — Yönetici dashboard istatistiklerini `vw_admin_dashboard_stats` üzerinden gösterir.
- `GET/POST /admin/concepts`, `/admin/languages`, `/admin/topics`, `/admin/examples`, `/admin/quizzes`, `/admin/users` — Yönetici içerik ve hesap yönetimi; misafir girişe yönlendirilir, üye `403` alır, her POST CSRF doğrular.

Mevcut katalog sorguları parametreli PDO ifadeleri kullanır ve HTML çıktısı kaçışlanır. Kayıt/giriş/çıkış yazmaları CSRF ile korunur; kullanıcı rolü sunucu ve veritabanı prosedürü tarafından belirlenir.

## Veritabanı Nesneleri, Yetki ve Performans

Tanımlı stored procedure'ler:

1. `sp_register_member`: rol kodunu veritabanında `member` olarak belirleyip yeni hesabı oluşturur.
2. `sp_auth_user_by_email`: giriş doğrulaması için gereken hesap alanlarını uygulamaya döndürür.
3. `sp_add_favorite`: favoriyi ekler; UNIQUE kısıtı sayesinde aynı favoriyi ikinci kez oluşturmaz.
4. `sp_remove_favorite`: üyeye ait favoriyi kaldırır.
5. `sp_save_attempt_answer`: deneme sahipliğini ve seçimin soruya ait olduğunu doğrular, doğru cevap bilgisini sunucu tarafında snapshot olarak kaydeder.
6. `sp_finalize_quiz_attempt`: deneme sahibini ve durumunu doğrular, yanıtları değerlendirip sonucu tamamlar.

Tanımlı view'lar: `vw_active_concept_catalog`, `vw_concept_topics`, `vw_favorite_concepts`, `vw_quiz_catalog`, `vw_quiz_choices`, `vw_quiz_attempt_history`, `vw_users_masked`, `vw_admin_dashboard_stats`.

Tanımlı kullanıcı fonksiyonları: `fn_mask_email` (e-posta adresini maskeler) ve `fn_quiz_score_percent` (doğru/toplam yanıtı yüzdeye çevirir). Sıfır sorulu denemede fonksiyon sıfıra bölme yapmaz.

`password_hash` / `password_verify` parola işlemleri PHP'de çalışır. Kayıt prosedürü role değerini sabit olarak normal üyeye ayarlar; app DB rolü `users` raw SELECT/INSERT almaz, `user_id` SELECT ve `status` UPDATE kolon grants-ini kullanır. Girişin hash/status/role verisi yalnızca auth prosedürüyle alınır. Yönetici üye listesi `vw_users_masked` kullanır; rol/parola değişikliği vermez, kendini veya son etkin yöneticiyi kapatamaz. Favori okuması `vw_favorite_concepts` sorgusunda oturumdaki kullanıcı kimliğiyle sınırlandırılır. Quiz soruları `vw_quiz_choices` içinden doğru cevap bayrağı seçilmeden okunur; cevap ve tamamlama yazmaları `sp_save_attempt_answer` ve `sp_finalize_quiz_attempt` üzerinden yapılır. Deneme ve geçmiş sorguları oturumdaki kullanıcı kimliğine göre sınırlandırılır; puanı `fn_quiz_score_percent` hesaplar. Oturum kimliği giriş ve çıkışta yenilenir; cookie `HttpOnly`, `SameSite=Lax` ve HTTPS/production ortamında `Secure` olur. Kayıt/giriş/çıkış/favori/quiz/yönetim POST istekleri CSRF token'ı doğrular. Quiz doğru cevap değişikliği transaction içinde önce eski bayrakları kaldırır, seçileni belirler ve yayın öncesinde her etkin soruda tek doğru yanıtı doğrular. İlk yönetici hesabı yalnızca `admin-bootstrap` Compose profili içindeki, `APP_ENV=local` ile sınırlı CLI komutuyla yükseltilir; root DB parolası web servisine verilmez. `sozluk_report_reader` yalnızca `vw_users_masked` ve `vw_admin_dashboard_stats` view'larına SELECT alır.

Performans için:

- Terim ve açıklama üzerinde MySQL FULLTEXT indeksi; durum/seviye ve yaygın filtre kombinasyonlarında bileşik B-tree indeksleri kullanılır.
- FK kolonları, favorilerde `(user_id, created_at)`, denemelerde `(user_id, submitted_at)`, quiz sorularında `(quiz_id, position)` indekslenir.
- Liste ekranları sayfalı sorgulanır; yalnızca gereken kolonlar seçilir. Sorgular `EXPLAIN` ile incelenir ve gerçekçi seed veriyle doğrulanır.

Katalog, `vw_active_concept_catalog` ve `vw_concept_topics` üzerinden yayımlanmış kayıtları okur. Terim ve açıklama araması `concept_translations` FULLTEXT indeksiyle desteklenir; terim alt-dizesi eşleşmesi de kullanıcı aramasını tamamlar. PDO yerel hazırlanmış ifadeleri kullanır. Katalog 12 kayıtlık sayfalara ayrılır; bağlantılar ve filtreler HTML çıktısında kaçışlanır. Seed SQL'i `SET NAMES utf8mb4` ile çalışır; PDO bağlantısı da açıkça `utf8mb4` kullanır.

## Mimari Kararlar (ADR)

### ADR-01: MySQL 8.4 kullanımı
- **Bağlam:** Veritabanı dersi MySQL, PostgreSQL veya Oracle istiyor; uygulama da MySQL tabanlı klasik hosting ile uyumlu olmalı.
- **Karar:** Geliştirme ve değerlendirme için MySQL 8.4 kullanılır. XAMPP'ın bu bilgisayardaki MariaDB 10.4.28 sunucusu MySQL ile uyumlu bir fork olsa da ölçüt adını birebir karşılamadığı için veritabanı motoru olarak seçilmez. Resmi MySQL Docker imajı ARM64'ü destekler.
- **Gerekçe:** Rubrikteki RDBMS seçimini açıkça karşılar; CHECK, rutin, view ve rol tabanlı yetki özellikleri aynı motorda denenir.

### ADR-02: Framework kullanmadan PHP ve PDO
- **Bağlam:** Teknoloji tercihi yalın PHP, HTML, CSS ve JavaScript; Laravel/React istenmiyor.
- **Karar:** Küçük bir PHP giriş noktası ve modüler uygulama dosyaları kullanılır; MySQL erişimi PDO ile yapılır.
- **Gerekçe:** Dersin istediği teknolojiler görünür kalır ve web uygulaması klasik PHP/Apache ortamında çalışabilir.

### ADR-03: Yerel geliştirmede Docker Compose
- **Bağlam:** Tek komutla çalışan Docker çözümü ödev ölçütü; PHP ile veritabanı sürümü tutarlı olmalı.
- **Karar:** Compose PHP/Apache ve MySQL servislerini başlatır; MySQL verisi Docker volume içinde tutulur. `.env` yerel sırları içerir ve repoya eklenmez.
- **Gerekçe:** Proje tek komutla tekrarlanabilir; XAMPP MariaDB sürümüyle MySQL 8.4 arasında davranış farkı riski azaltılır. Uygulama kodu Docker'a özel API kullanmaz.

## Kararlar ve açık konular

- **Karar:** Arayüz dili Türkçe; katalog araması tüm etkin dillerde; ilk içerik dilleri Türkçe ve İngilizce.
- **Karar:** Türkçe karşılığı bulunmayan kavram varsayılan Türkçe katalogda gösterilmez; ayrıntı sayfası tüm mevcut çevirileri gösterir.
- **Açık konu:** Parola sıfırlama akışı.
- **Uygulama durumu:** ERD ve SQL nesneleri tanımlıdır. Katalog, kavram ayrıntısı, hesap, kişisel favori, quiz/sonuç geçmişi ve yönetim HTTP akışları çalışır. İki dilli MVP içerik `src/database/seeds/mvp_content.json` dosyasından CLI importer ile eklenir.
