<?php
// Detail Koneksi Database MySQL (XAMPP Default)
$db_host = 'localhost';
$db_user = 'root';
$db_pass = ''; // Kosongkan jika password XAMPP Anda memang kosong
$db_name = 'resepsionis_db'; // Nama database yang telah kita buat

// Aktifkan pelaporan error untuk mysqli sehingga kita bisa menangkapnya.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    // Membuat koneksi
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
    // Pastikan charset di-set ke utf8mb4 untuk mendukung emoji dan karakter multibahasa
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    // Log error secara server-side dan tampilkan pesan umum ke pengguna
    error_log('Database connection error: ' . $e->getMessage());
    http_response_code(500);
    // Jangan membeberkan detail koneksi di tampilan publik
    die('Koneksi database gagal. Silakan hubungi administrator.');
}

// Variabel $conn kini tersedia untuk file yang meng-include file ini.
?>