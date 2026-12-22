SET NAMES utf8mb4;
USE sozluk;

UPDATE roles
SET display_name = 'Üye'
WHERE code = 'member';

UPDATE roles
SET display_name = 'Yönetici'
WHERE code = 'admin';

UPDATE languages
SET native_name = 'Türkçe'
WHERE code = 'tr';

UPDATE topic_translations topic_translation
JOIN topics topic ON topic.topic_id = topic_translation.topic_id
JOIN languages language ON language.language_id = topic_translation.language_id
SET topic_translation.name = 'Yazılım Temelleri',
    topic_translation.description = 'Yazılım geliştirmede temel kavramlar.'
WHERE topic.slug = 'software-fundamentals'
  AND language.code = 'tr';

UPDATE concept_translations concept_translation
JOIN concepts concept ON concept.concept_id = concept_translation.concept_id
JOIN languages language ON language.language_id = concept_translation.language_id
SET concept_translation.definition = 'Gereksiz ayrıntıları gizleyip önemli özellikleri öne çıkararak karmaşıklığı yönetme yaklaşımı.'
WHERE concept.slug = 'abstraction'
  AND language.code = 'tr';

UPDATE example_translations example_translation
JOIN examples example ON example.example_id = example_translation.example_id
JOIN concepts concept ON concept.concept_id = example.concept_id
JOIN languages language ON language.language_id = example_translation.language_id
SET example_translation.example_text = 'Bir veritabanı arayüzü, temel depolama ayrıntılarını soyutlar.',
    example_translation.usage_note = 'Arayüz, çağıran kodun dosya işlemlerini doğrudan yönetmeden veritabanını kullanmasını sağlar.'
WHERE concept.slug = 'abstraction'
  AND example.display_order = 1
  AND language.code = 'tr';
