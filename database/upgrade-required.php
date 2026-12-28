<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Veritabanı güncellemesi gerekli | DeliverDesk</title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
<main class="setup-message">
    <span class="eyebrow">VERİTABANI GÜNCELLEMESİ</span>
    <h1>Yeni özellikler için güncelleme gerekli</h1>
    <p>Mevcut proje ve kullanıcı verileri korunur. MySQL Workbench veya Adminer’da yönetici hesabıyla <code>database/migration-20261228-features.sql</code> dosyasını bir kez çalıştırın.</p>
    <p>Uygulama hesabına tablo oluşturma yetkisi verilmez; yönetici parolasını uygulama dosyalarına eklemeyin. Güncellemeden sonra sayfayı yenileyip tekrar giriş yapın.</p>
    <a class="button button-primary" href="../login.php">Giriş sayfasına dön</a>
</main>
</body>
</html>
