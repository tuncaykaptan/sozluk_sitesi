# Yapay Zeka Kullanım ve Hata Günlüğü

## Kullanılan YZ Araçları
OpenAI Codex, depo ve ödev notebook'unu inceleme, gereksinim dokümanlarını yazma, PHP/MySQL iskeletini oluşturma ve test hatalarını düzeltme için kullanıldı. ChatGPT proje planlama ve teknik açıklama için; Gemini ve Claude YZ destekli araştırma ve içerik hazırlama çalışmalarında kullanıldı. Kod, SQL ve içerik kararları öğrenci ekibi tarafından proje ölçütleriyle gözden geçirildi.

## Başarılı Prompt Örnekleri
- “Notebook hariç proje dosyalarını incele; ilk aşamada yalnızca kurulum için yönlendir.” Sonuç: zorunlu depo yapısı ve notebook maddeleri çıkarıldı; mevcut boş/şablon dosyalar belirlendi.
- “Yazılım terimleri sözlüğü; arama, diller, favori, quiz ve yönetici alanı; yalın PHP ve MySQL.” Sonuç: ilk PRD taslağı hazırlandı.
- “Veritabanı dersi için 11 puanlama ölçütü.” Sonuç: varlık, normalizasyon, kısıt, performans, view, prosedür, fonksiyon, yetki/maskeleme ve ön yüz ölçütleri mimariye eşlendi.
- “Katalog araması ve kavram ayrıntı ekranlarını mevcut MySQL veritabanına bağla; aramayı tüm çevirilerde yap ve Türkçe arayüzü koru.” Sonuç: PDO tabanlı katalog/ayrıntı ekranları, sayfalama, filtreler ve MySQL entegrasyon testleri eklendi.
- “Uygulamadaki Türkçe karakter bozulmasını kaynağında düzelt.” Sonuç: MySQL başlangıç SQL'inde istemci karakter kümesi açıkça `utf8mb4` yapıldı; daha önce bozuk kaydedilen Türkçe seed kayıtları onarıldı ve regresyon kontrolleri eklendi.

## YZ Hataları ve İnsan Müdahalesi
- İlk yerel HTTP kontrolünde Codex'in oluşturduğu `index.php`, kaynak dosyalarını Docker içindeki dizin konumuna göre bulamadı. HTTP isteği hatayı gösterdi; kaynak dizini için ortam değişkeni eklenip endpoint yeniden kontrol edildi.
- XAMPP'ta bulunan sunucu MariaDB 10.4.28 çıktı. İlk yerel öneride bu motorun ödevde açıkça sayılan MySQL ile aynı olduğu varsayılmıştı. DB dersi kriterleri ve sürüm kontrolünden sonra, motor belirsizliğini kaldırmak için yerel veritabanı resmi MySQL 8.4 Compose servisine alındı.
- İlk kavram ayrıntısı testinde MySQL, `DISTINCT` sorgusunda sıralama kolonunun sonuç listesinde bulunmadığını bildirdi. Sıralama seçili alan adlarına taşındı ve entegrasyon testi yeniden geçti.
- Arayüz etiketleri doğru görünürken veritabanından gelen Türkçe adlar `TÃ¼rkÃ§e` olarak görüntülendi. HTML ve PDO UTF-8 ayarları doğruydu; MySQL init istemci karakter kümesi açık ayarlanmadığı için seed metni bozuk baytlarla saklanmıştı. `SET NAMES utf8mb4`, idempotent seed onarımı ve DB regresyon testi eklendi.
- Canlı hostingin MariaDB 10.11.20 kullandığı anlaşılınca, hazırlanan import SQL'indeki MySQL'e özgü `VALUES (...) AS new_answer` satır takma adı uyumsuz bulundu. Öğrenci MariaDB uyumunu özellikle belirtti; güncelleme `VALUES(kolon)` biçimine çevrildi ve rutin bitiş ayıracı phpMyAdmin import akışına göre düzenlendi. Şema, ilişkiler ve başlangıç verileri korunup canlı kurulum sonrasında paket dosyaları depodan çıkarıldı.
