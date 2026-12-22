SET NAMES utf8mb4;
USE sozluk;

INSERT IGNORE INTO roles (code, display_name) VALUES
    ('member', 'Üye'),
    ('admin', 'Yönetici');

INSERT IGNORE INTO languages (code, native_name, is_enabled) VALUES
    ('tr', 'Türkçe', TRUE),
    ('en', 'English', TRUE);

INSERT IGNORE INTO topics (slug, is_active) VALUES
    ('software-fundamentals', TRUE);

INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Yazılım Temelleri', 'Yazılım geliştirmede temel kavramlar.'
FROM topics t
JOIN languages l ON l.code = 'tr'
WHERE t.slug = 'software-fundamentals';

INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Software Fundamentals', 'Foundational concepts used in software development.'
FROM topics t
JOIN languages l ON l.code = 'en'
WHERE t.slug = 'software-fundamentals';

INSERT IGNORE INTO concepts (slug, difficulty, status)
VALUES ('abstraction', 2, 'published');

INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'soyutlama',
       'Gereksiz ayrıntıları gizleyip önemli özellikleri öne çıkararak karmaşıklığı yönetme yaklaşımı.'
FROM concepts c
JOIN languages l ON l.code = 'tr'
WHERE c.slug = 'abstraction';

INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'abstraction',
       'A way to manage complexity by hiding unnecessary details and exposing the essential characteristics.'
FROM concepts c
JOIN languages l ON l.code = 'en'
WHERE c.slug = 'abstraction';

INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id
FROM concepts c
JOIN topics t ON t.slug = 'software-fundamentals'
WHERE c.slug = 'abstraction';

INSERT IGNORE INTO examples (concept_id, display_order)
SELECT c.concept_id, 1
FROM concepts c
WHERE c.slug = 'abstraction';

INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id,
       'A database interface provides abstraction over the underlying storage details.',
       'The interface lets callers use the database without managing file operations directly.'
FROM examples e
JOIN concepts c ON c.concept_id = e.concept_id
JOIN languages l ON l.code = 'en'
WHERE c.slug = 'abstraction' AND e.display_order = 1;

INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id,
       'Bir veritabanı arayüzü, temel depolama ayrıntılarını soyutlar.',
       'Arayüz, çağıran kodun dosya işlemlerini doğrudan yönetmeden veritabanını kullanmasını sağlar.'
FROM examples e
JOIN concepts c ON c.concept_id = e.concept_id
JOIN languages l ON l.code = 'tr'
WHERE c.slug = 'abstraction' AND e.display_order = 1;
