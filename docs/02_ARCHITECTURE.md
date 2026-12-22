# Sistem Mimarisi ve Tasarım

## Sistem Mimarisi

İlk sürüm yalın PHP 8.2, Apache, PDO ve MySQL 8.4 ile hazırlanır. Arayüz HTML, CSS ve framework kullanmayan JavaScript'ten oluşur. PHP sayfaları/işleyicileri oturum, rol kontrolü ve doğrulamayı yapar; veritabanına parametreli PDO sorguları ile erişir. Başlangıç arayüzü Türkçe varsayılmıştır; sözlük ve quiz içeriği dil tablolarıyla çok dilli tutulur.

```mermaid
flowchart LR
    B[Tarayıcı<br/>HTML / CSS / JavaScript] --> A[Apache + yalın PHP]
    A --> S[Uygulama katmanı<br/>oturum, roller, katalog, quiz, yönetim]
    S --> D[(MySQL 8.4<br/>InnoDB)]
    S --> H[GET /health]
```

Kaynaklar `src/` altında, testler `tests/` altında tutulur. `src/public/` web giriş noktası ve statik dosyaları; `src/app/` PHP iş mantığını; `src/database/` şema, rutin, view ve örnek veri SQL'lerini içerir. Yerel Compose tanımı PHP/Apache ile resmi MySQL imajını birlikte başlatır. PHP uygulaması framework kullanmaz.

### Veritabanı ölçütlerine karşılık

| Ölçüt | Tasarım karşılığı |
| --- | --- |
| RDBMS seçimi | MySQL 8.4; yerel geliştirmede resmi `mysql:8.4` imajı |
| En az 6 varlık | Aşağıdaki model 19 varlık/tablo içerir |
| Normalizasyon | Çeviriler, konular, quiz seçenekleri ve kullanıcı yanıtları ayrı tablolarda; çoktan çoğa ilişkiler ara tablolarla |
| Anahtar ve bütünlük | PK, FK, UNIQUE, CHECK, NOT NULL; InnoDB ve uygun silme kuralları |
| En az 5 kısıt / 3 tür | Şema bölümünde 5'ten fazla UNIQUE/FK/CHECK/NOT NULL kısıtı tanımlanacak |
| Sorgu performansı | Arama ve filtre indeksleri, FK indeksleri, sayfalama, EXPLAIN incelemesi |
| Stored procedure | 4: favori ekleme/silme, yanıt kaydetme, quiz sonucunu tamamlama |
| View | 8: katalog, konu eşleşmeleri, favoriler, quiz kataloğu/şıkları, quiz geçmişi, maskeli üyeler, yönetim istatistikleri |
| Kullanıcı tanımlı fonksiyon | En az 2: e-posta maskeleme ve quiz yüzdesi hesaplama |
| Yetkilendirme/maskeleme | PHP'de üye/yönetici rol kontrolü; MySQL'de en az yetkili bağlantı rolleri ve maskeli view |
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

PHP giriş noktası bu işlevleri sağlar; uygulama framework'ü kullanılmaz.

- `GET /health` — Uygulamanın ayakta olduğunu döndürür; parola veya bağlantı sırrı göstermez.
- `GET /`, `GET /concepts?q=&topic=&difficulty=&language=&page=` — Sunucu tarafında oluşturulan katalog ekranı. Arama tüm etkin dil çevirilerini tarar; kartlar seçilen dilde gösterilir ve varsayılan dil Türkçedir. Bir konuya bağlı kavram sonuçta tek kez görünür.
- `GET /concepts/{slug}` — Yayımlanmış kavramın etkin dillerdeki terim ve açıklamalarını, konu adlarını, kullanım örneklerini ve kullanım notlarını gösterir. Bulunmayan veya yayımlanmamış slug `404` döndürür.
- `POST /auth/register`, `POST /auth/login`, `POST /auth/logout` — Hesap işlemleri.
- `POST /favorites/{conceptId}`, `DELETE /favorites/{conceptId}`, `GET /me/favorites` — Üyeye ait favoriler.
- `GET /quizzes?topic=&difficulty=&language=`, `POST /quizzes/{quizId}/attempts` — Quiz kataloğu ve deneme başlatma.
- `POST /attempts/{attemptId}/answers`, `POST /attempts/{attemptId}/submit`, `GET /me/quiz-attempts` — Yanıt, tamamlama ve sonuç geçmişi.
- `/admin/*` — Yalnızca yönetici rolüyle kavram, çeviri, örnek, dil, konu, quiz, üye ve istatistik yönetimi.

Tüm yazma isteklerinde sunucu tarafı doğrulama, oturum kontrolü, CSRF koruması, parametreli PDO sorgusu ve HTML çıktısında kaçış uygulanır.

## Veritabanı Nesneleri, Yetki ve Performans

Planlanan stored procedure'ler:

1. `sp_add_favorite`: favoriyi ekler; UNIQUE kısıtı sayesinde aynı favoriyi ikinci kez oluşturmaz.
2. `sp_remove_favorite`: üyeye ait favoriyi kaldırır.
3. `sp_save_attempt_answer`: deneme sahipliğini ve seçimin soruya ait olduğunu doğrular, doğru cevap bilgisini sunucu tarafında snapshot olarak kaydeder.
4. `sp_finalize_quiz_attempt`: deneme sahibini ve durumunu doğrular, yanıtları değerlendirip sonucu tamamlar.

Planlanan view'lar: `vw_active_concept_catalog`, `vw_concept_topics`, `vw_favorite_concepts`, `vw_quiz_catalog`, `vw_quiz_choices`, `vw_quiz_attempt_history`, `vw_users_masked`, `vw_admin_dashboard_stats`.

Planlanan kullanıcı tanımlı fonksiyonlar: `fn_mask_email` (e-posta adresini maskeler) ve `fn_quiz_score_percent` (doğru/toplam yanıtı yüzdeye çevirir). Sıfır sorulu denemede fonksiyon sıfıra bölme yapmaz.

Uygulama parola özetlerini `password_hash` ile saklar ve `password_verify` ile doğrular; açık parola saklamaz. Normal üye/yönetici ayrımı her korumalı PHP işleyicisinde sunucu tarafında denetlenir. Oturum açmış üyenin kayıtları her sorguda oturumdaki kullanıcı kimliğiyle sınırlandırılır. Quiz şıklarında doğru cevap alanı tarayıcıya gönderilmez. Maskeli view parola özeti ve tam e-postayı web görünümüne taşımaz. Veritabanına root ile bağlanılmaz; uygulama bağlantısı yalnızca gerekli tablo/view/rutin izinlerini alır. Yerel SQL örneğinde salt-okunur rapor rolü ve uygulama rolü ayrıca tanımlanır.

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

## Açık Kararlar

- İlk sürümde kullanılacak diller ve Türkçe dışındaki arayüz metinlerinin de çevrilip çevrilmeyeceği.
- Quiz puanlaması, soru/quiz konu ilişkisi ve cevap açıklamalarının kullanıcıya gösterilme biçimi.
- Yönetici hesabının başlangıçta güvenli biçimde oluşturulma akışı.
- Veritabanı nesnelerinin ve erişim izinlerinin son SQL tanımları; uygulama/test akışları netleştikçe kesinleştirilecek.
