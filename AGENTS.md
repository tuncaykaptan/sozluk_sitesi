# Yapay Zeka Kodlama Asistanı Kuralları

1. Tüm kaynak kodlar `src/` altında, tüm testler `tests/` altında yer almalıdır.
2. Her yeni özellik veya endpoint eklendiğinde mutlaka ilgili birim/entegrasyon testi yazılmalıdır.
3. Gizli anahtarlar (API key, DB şifresi) asla koda gömülmemeli, `.env` üzerinden okunmalıdır.
4. Kod değişikliklerinden sonra linter ve test komutları çalıştırılmalıdır.
