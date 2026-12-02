# OJS 3.4 / 3.5 Toplu Eklenti Yöneticisi

![Version](https://img.shields.io/badge/versiyon-2.2.3-blue)
![OJS](https://img.shields.io/badge/OJS-3.4%20%7C%203.5-green)
![License](https://img.shields.io/badge/lisans-GPL--3.0-orange)

[English](README.md)

ojs-services eklentilerini dosya dosya bütünlük denetimiyle kurar ve günceller; eksik ya da bozuk eklenti dosyalarını bulur. 2.x sürümü OJS 3.4 ve 3.5 içindir; OJS 3.3 için 1.x sürümünü kullanın.

## Ne yapar

- **Eklenti listesi:** Kurulu her eklenti klasör durumuyla gösterilir: klasör yok, sınıf dosyası yok, 3.4/3.5'te yüklenemeyen OJS 3.3 kodu, `version.xml` yok.
- **Tanı:** Kurulu bir eklentiyi ojs-services paketiyle karşılaştırır:
  1. bu OJS sürümüne uyan paketi indirir; varsa kurulu sürümle aynı paketi seçer;
  2. paketi sistemin geçici klasörüne açar;
  3. dosya dosya iki geçici klasöre kopyalar: sistemin geçici klasörü ve OJS'in `cache` klasörü (`plugins/` ile aynı disktedir);
  4. her aşamayı paketin kendi dosya listesiyle (dosya sayısı ve boyutları) karşılaştırır; eksik dosyaları bir kez daha kopyalar;
  5. kurulu eklenti klasörünü okur, eksik ya da farklı dosyaları listeler;
  6. bütün geçici klasörleri siler.

  **`plugins/` altına hiçbir şey yazılmaz, hiçbir şey değiştirilmez.** Sonuç kısa bir açıklamayla tablo olarak gösterilir; metin rapor olarak indirilebilir.
- **ojs-services eklentilerini kurma ve güncelleme:** ojs-services eklentileri bu OJS sürümünün paketi, kurulu sürüm ve "Kur" ya da "Güncelle" düğmesiyle listelenir. İş sırası:
  1. paketi açar ve kendi dosya listesiyle denetler;
  2. `version.xml`'i (eklenti adı, kategori, klasör adı) ve paketin bu OJS sürümü için yapıldığını denetler;
  3. mevcut sürümü (ZIP) ve veritabanındaki sürüm kaydını yedekler;
  4. yeni dosyaları yerinde, tek tek yazar (klasör önce silinmez), her kopyayı denetler, eksikleri bir kez daha kopyalar; sonra yeni pakette olmayan eski dosyaları siler;
  5. OJS'in kendi kurulum ya da güncelleme adımını çalıştırır;
  6. eklentiyi ayrı bir PHP sürecinde yükler.

  Hâlâ eksik dosya varsa, OJS'in adımı başarısız olursa ya da eklenti yüklenemezse önceki sürüm ve sürüm kaydı kendiliğinden geri gelir. OJS'in kendi kopyalama yolu (`copyDir`) kullanılmaz. Aynı sürümü "Güncelle" ile yeniden kurma reddedilir; bunun için "Onar" kullanılır.
- **Onarım (yalnız site yöneticileri):** Kurulu bir eklentinin eksik ya da bozuk dosyalarını kurulu sürümün paketinden, yerinde, aynı yedek, denetim ve otomatik geri almayla yeniden yazar. Sürüm kaydı değişmez. İkinci denemeden sonra da yazılamayan dosya kalırsa mesaj bunları listeler: sunucu `plugins/` klasörüne yazmayı engelliyor olabilir.
- Toplu Eklenti Yöneticisi kendini değiştirmez.
- **Kendini denetleme:** Paketteki `manifest.json`, her dosyayı boyutu ve SHA-256 değeriyle listeler. Sayfa açılınca eklenti kendi dosyalarını buna göre denetler. Sunucu yüklemede dosya kaybettiyse hangilerinin eksik olduğunu söyler.

## Neden

Bazı sunucular, eklenti paketi OJS eklenti sayfasından yüklenirken dosya kaybediyor: her alt klasörden bir dosya. OJS ise yine "başarılı" diyor. Tanı, bunun sizin sunucunuzda olup olmadığını, hangi adımda (açma ya da kopyalama) olduğunu ve ikinci kopyanın sorunu çözüp çözmediğini gösterir.

## Kurulum

1. [Releases](../../releases) sayfasından `bulkPluginManager-ojs3.4-3.5-<sürüm>.tar.gz` dosyasını indirin.
2. OJS'te: Ayarlar > Web Sitesi > Eklentiler > Yeni Eklenti Yükle. Ya da paketi `plugins/generic/` klasörüne açın.
3. Genel Eklentiler altından **Toplu Eklenti Yöneticisi**'ni etkinleştirin. Ardından satırındaki **Toplu Eklenti Yöneticisini Aç** bağlantısını kullanın.

Sayfa ve stilleri bilerek eklentinin kök klasöründe durur. Böylece alt klasörlerden dosya kaybeden sunucularda da araç çalışır.

## Erişim

Site yöneticileri ve dergi yöneticileri; yönetim panelinin sol menüsündeki **Toplu Eklenti Yöneticisi** bağlantısından ya da şu adresten:

```
https://siteniz.com/index.php/DERGI/bulkPluginManager
```

## İsteğe bağlı yapılandırma

Paketler GitHub API ile bulunur: token olmadan saatte 60 istek; sonuçlar bir saat önbellekte tutulur. Sınırı artırmak ya da özel depolardaki eklentileri denetlemek için `config.inc.php` dosyasına bir token ekleyin:

```ini
[bulk_plugin_manager]
github_token = "ghp_your_token_here"
```

## Güvenlik

- Tanı yalnız geçerli bir OJS CSRF token'ı taşıyan POST isteklerini kabul eder.
- Eklenti kategorisi ve adı beyaz liste ve katı bir kalıpla denetlenir.
- Paketler yalnız HTTPS üzerinden `github.com/ojs-services` adresinden indirilir.
- Hedef klasörün dışına çıkabilecek arşiv girdileri reddedilir.

## Uyumluluk

OJS 3.4.0.x ve 3.5.0.x. PHP 8.0 ya da üstü.

## Lisans

[GPL v3](LICENSE)

## Geliştirici

[OJS Services](https://github.com/ojs-services)
