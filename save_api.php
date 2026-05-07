<?php
// save_api.php - Save data with teknisi_id from session
session_start();
header('Content-Type: application/json; charset=utf-8');
error_reporting(0);

$db_host = 'localhost';
$db_user = 'root';
$db_password = '';
$db_name = 'datacenter_monitor';

$conn = new mysqli($db_host, $db_user, $db_password, $db_name);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'pesan' => 'Koneksi DB gagal']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    echo json_encode(['ok' => false, 'pesan' => 'Tidak ada data']);
    exit;
}

// Ambil teknisi_id dari session atau dari input
$teknisi_id = $_SESSION['user_id'] ?? $input['teknisi'] ?? 0;

// Jika user adalah admin, bisa override dengan teknisi dari form
if (($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'superadmin') && isset($input['teknisi']) && $input['teknisi'] > 0) {
    $teknisi_id = intval($input['teknisi']);
}

$termA = intval($input['termA'] ?? 0);
$termB = intval($input['termB'] ?? 0);
$suhuA = floatval($input['suhuA'] ?? 0);
$suhuB = floatval($input['suhuB'] ?? 0);
$catatan = $conn->real_escape_string($input['catatan'] ?? '');
$fotoA = $conn->real_escape_string($input['fotoA'] ?? '');
$fotoB = $conn->real_escape_string($input['fotoB'] ?? '');

// Validasi
if ($termA == 0) { echo json_encode(['ok' => false, 'pesan' => 'Pilih termometer A']); exit; }
if ($termB == 0) { echo json_encode(['ok' => false, 'pesan' => 'Pilih termometer B']); exit; }
if ($suhuA == 0) { echo json_encode(['ok' => false, 'pesan' => 'Pilih suhu A']); exit; }
if ($suhuB == 0) { echo json_encode(['ok' => false, 'pesan' => 'Pilih suhu B']); exit; }
if ($teknisi_id == 0) { echo json_encode(['ok' => false, 'pesan' => 'Teknisi tidak valid']); exit; }

$conn->query("SET FOREIGN_KEY_CHECKS = 0");
$sql = "INSERT INTO catatan_suhu (termometer_a_id, termometer_b_id, suhu_a, suhu_b, teknisi_id, catatan, foto_a, foto_b) 
        VALUES ($termA, $termB, $suhuA, $suhuB, $teknisi_id, '$catatan', '$fotoA', '$fotoB')";

if ($conn->query($sql)) {
    echo json_encode(['ok' => true, 'pesan' => 'Data berhasil disimpan']);
} else {
    echo json_encode(['ok' => false, 'pesan' => 'Database error: ' . $conn->error]);
}
$conn->query("SET FOREIGN_KEY_CHECKS = 1");
$conn->close();
?>