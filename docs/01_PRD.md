# Ürün Gereksinim Dokümanı (PRD)

## Problem
Yazılım alanında sık kullanılan kavramlar ve bunların farklı dillerdeki karşılıkları, başlangıç seviyesindeki kişiler için dağınık kaynaklarda bulunuyor ve öğrenmesi zor olabiliyor. Bu proje, yazılım terimlerini sade açıklamalar, çeviriler, kullanım örnekleri ve kısa testlerle tek yerde öğrenilebilir hale getirir.

## Hedef Kitle
- Yazılım öğrenmeye başlayan öğrenciler ve kendi kendine öğrenenler.
- Teknik İngilizce ve yazılım terminolojisi bilgisini geliştirmek isteyen geliştiriciler.
- Sözlük içeriğini ve quizleri yöneten site yöneticileri.

## Kullanıcı Hikayeleri
- Bir ziyaretçi olarak, kavramı adıyla aramak ve konuya veya zorluk seviyesine göre listelemek istiyorum; böylece aradığım terimi hızlıca bulurum.
- Bir ziyaretçi olarak, kavramın açıklamasını, başka dillerdeki karşılıklarını ve kullanım örneklerini görmek istiyorum; böylece terimi bağlamıyla öğrenirim.
- Bir üye olarak, kavramları favorilerime ekleyip kaldırmak istiyorum; böylece tekrar çalışacağım terimleri saklarım.
- Bir üye olarak, çoktan seçmeli quiz çözmek ve önceki sonuçlarımı görmek istiyorum; böylece öğrenme durumumu takip ederim.
- Bir yönetici olarak, kavramları, çevirileri, dilleri, örnekleri, konuları, quizleri, üyeleri ve genel istatistikleri yönetmek istiyorum; böylece içeriği ve siteyi güncel tutarım.

## MVP Kapsamı
- **Mevcut uygulama durumu:** Bu bölüm ürün hedefini tanımlar. Yayımlanmış kavram kataloğu ve ayrıntı, üyelik, kullanıcıya özel favoriler, quiz çözme ve sonuç geçmişi tamamlandı. Aktif quiz örnek içeriği 7. aşamada eklenecek. Kayıtlar normal üye olur; ilk yönetici yerel, tek kullanımlık kurulum komutuyla belirlenir. Yönetim alanında yalnızca rol kapısı vardır; tam yönetim ekranı sonraki aşamadadır.
- Ziyaretçilerin kavramları arayabilmesi; konu ve zorluk seviyesine göre listeleyebilmesi.
- Bir kavramın birden fazla konuyla ilişkilendirilebilmesi.
- Kavram ayrıntısında açıklama, farklı dillerde karşılıklar ve kullanım örneklerinin gösterilmesi.
- Üyelik ve giriş; normal üye ile yönetici rollerinin ayrılması.
- Üyelerin favori ekleyip çıkarabilmesi ve aynı kavramı birden fazla kez favorileyememesi.
- Çoktan seçmeli quizler, cevap/başarı sonucu ve üyeye ait geçmiş sonuçların gösterilmesi.
- Yönetici bölümünde kavram, çeviri, dil, örnek, konu, quiz/soru/şık ve üye yönetimi ile genel istatistiklerin sunulması.
- Uygulamanın sade, erişilebilir ve masaüstü ile mobil tarayıcılarda kullanılabilir olması.

## Kapsam Dışı
- İlk sürümde yerel iOS veya Android uygulaması.
- Ücretli üyelik, ödeme ve abonelik yönetimi.
- Sosyal ağ, mesajlaşma ve kullanıcılar arası içerik paylaşımı.
- Çeviri veya kavram içeriğinin yapay zekâ tarafından otomatik üretilmesi.

## Kararlar ve açık konular
- **Karar:** Arayüz Türkçe kalır. Katalog araması etkin dillerdeki tüm karşılıkları tarar; varsayılan katalog Türkçe karşılığı olmayan kavramı göstermez. Kullanıcı içerik dilini seçebilir. Kavram ayrıntısı mevcut tüm dil karşılıklarını gösterir.
- **Karar:** İlk içerik dilleri Türkçe ve İngilizcedir.
- **Açık konu:** Quizlerde puanlama ve cevap açıklamalarının kullanıcıya gösterilme biçimi.
- **Karar:** İlk yönetici yerel ve tek kullanımlık Compose CLI komutuyla oluşturulur; hesap önce normal üye olarak kaydolur.
- **Açık konu:** Parola sıfırlama akışı.
- **Açık konu:** Yönetici ekranındaki ilk sürüm istatistiklerinin kapsamı.
