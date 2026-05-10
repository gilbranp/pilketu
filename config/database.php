<?php
// Konfigurasi database sistem Pemilihan Ketua Kelas
// Untuk MAMP default: user root, password root.
// Untuk hosting, sesuaikan user/password sesuai panel hosting.
$host = 'localhost';
$user = 'root';
$pass = 'root';
$db   = 'pilketu';

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    http_response_code(500);
    die('Koneksi database gagal. Cek config/database.php. Detail: ' . mysqli_connect_error());
}

mysqli_set_charset($conn, 'utf8mb4');
date_default_timezone_set('Asia/Jakarta');
?>
