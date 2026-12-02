<?php
// Kopyala: config.php. Bu dosya sunucuda tutulur, depoya EKLENMEZ.
return [
    'dsn'   => 'mysql:host=127.0.0.1;port=3306;dbname=VERITABANI;charset=utf8mb4',
    'user'  => 'KULLANICI',
    'pass'  => 'SIFRE',
    'secret' => 'UZUN-RASTGELE-DIZE',            // hash anahtarı
    'setup_token_hash' => 'SHA256-OF-KURULUM-TOKEN', // yönetici kurulum bağlantısı için
    'site'  => 'https://aikullanim.com',
];
