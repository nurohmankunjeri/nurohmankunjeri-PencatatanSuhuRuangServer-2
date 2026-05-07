<?php
// api_master.php - CRUD untuk Termometer dan Teknisi (Admin only)
session_start();
header('Content-Type: application/json; charset=utf-8');
error_reporting(0);

// Cek login admin
if (!isset($_SESSION['user_role']) || ($_SESSION['user_role'] != 'admin' && $_SESSION['user_role'] != 'superadmin')) {
    echo json_encode(['ok' => false, 'pesan' => 'Akses ditolak']);
    exit;
}

$db_host = 'localhost';
$db_user = 'root';
$db_password = '';
$db_name = 'datacenter_monitor';

$conn = new mysqli($db_host, $db_user, $db_password, $db_name);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'pesan' => 'DB Error: ' . $conn->connect_error]);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    echo json_encode(['ok' => false, 'pesan' => 'No data received']);
    exit;
}

$action = $input['action'] ?? '';

// ========== TERMOMETER ==========
if ($action == 'save_termometer') {
    $merk = $conn->real_escape_string($input['merk']);
    $tipe = $conn->real_escape_string($input['tipe']);
    $serial = $conn->real_escape_string($input['serial_number']);
    $lokasi = $conn->real_escape_string($input['lokasi_rack']);
    $tanggal = $conn->real_escape_string($input['tanggal_pasang']);
    $status = $conn->real_escape_string($input['status']);
    
    $sql = "INSERT INTO termometer (merk, tipe, serial_number, lokasi_rack, tanggal_pasang, status) 
            VALUES ('$merk', '$tipe', '$serial', '$lokasi', '$tanggal', '$status')";
    
    if ($conn->query($sql)) {
        echo json_encode(['ok' => true, 'pesan' => 'Termometer ditambahkan']);
    } else {
        echo json_encode(['ok' => false, 'pesan' => $conn->error]);
    }
}
elseif ($action == 'update_termometer') {
    $id = intval($input['id']);
    $merk = $conn->real_escape_string($input['merk']);
    $tipe = $conn->real_escape_string($input['tipe']);
    $serial = $conn->real_escape_string($input['serial_number']);
    $lokasi = $conn->real_escape_string($input['lokasi_rack']);
    $tanggal = $conn->real_escape_string($input['tanggal_pasang']);
    $status = $conn->real_escape_string($input['status']);
    
    $sql = "UPDATE termometer SET merk='$merk', tipe='$tipe', serial_number='$serial', 
            lokasi_rack='$lokasi', tanggal_pasang='$tanggal', status='$status' WHERE id=$id";
    
    if ($conn->query($sql)) {
        echo json_encode(['ok' => true, 'pesan' => 'Termometer diupdate']);
    } else {
        echo json_encode(['ok' => false, 'pesan' => $conn->error]);
    }
}
elseif ($action == 'get_termometer') {
    $id = intval($input['id']);
    $result = $conn->query("SELECT * FROM termometer WHERE id=$id");
    if ($row = $result->fetch_assoc()) {
        echo json_encode(['ok' => true, 'data' => $row]);
    } else {
        echo json_encode(['ok' => false, 'pesan' => 'Termometer tidak ditemukan']);
    }
}
elseif ($action == 'delete_termometer') {
    $id = intval($input['id']);
    
    // Cek apakah termometer digunakan di catatan_suhu
    $check = $conn->query("SELECT id FROM catatan_suhu WHERE termometer_a_id = $id OR termometer_b_id = $id LIMIT 1");
    if ($check && $check->num_rows > 0) {
        echo json_encode(['ok' => false, 'pesan' => 'Termometer sedang digunakan, tidak bisa dihapus']);
        exit;
    }
    
    $sql = "DELETE FROM termometer WHERE id = $id";
    if ($conn->query($sql)) {
        echo json_encode(['ok' => true, 'pesan' => 'Termometer berhasil dihapus']);
    } else {
        echo json_encode(['ok' => false, 'pesan' => $conn->error]);
    }
}

// ========== TEKNISI ==========
elseif ($action == 'save_teknisi') {
    $nik = $conn->real_escape_string($input['nik']);
    $username = $conn->real_escape_string($input['username']);
    $password = md5($input['password']);
    $nama = $conn->real_escape_string($input['nama']);
    $jabatan = $conn->real_escape_string($input['jabatan']);
    $hp = $conn->real_escape_string($input['no_hp']);
    $status = $conn->real_escape_string($input['status']);
    
    // Cek duplikasi username
    $cek = $conn->query("SELECT id FROM teknisi WHERE username = '$username'");
    if ($cek && $cek->num_rows > 0) {
        echo json_encode(['ok' => false, 'pesan' => 'Username sudah digunakan']);
        exit;
    }
    
    $sql = "INSERT INTO teknisi (nik, username, password, nama, jabatan, no_hp, status) 
            VALUES ('$nik', '$username', '$password', '$nama', '$jabatan', '$hp', '$status')";
    
    if ($conn->query($sql)) {
        echo json_encode(['ok' => true, 'pesan' => 'Teknisi ditambahkan']);
    } else {
        echo json_encode(['ok' => false, 'pesan' => $conn->error]);
    }
}
elseif ($action == 'update_teknisi') {
    $id = intval($input['id']);
    $nik = $conn->real_escape_string($input['nik']);
    $username = $conn->real_escape_string($input['username']);
    $nama = $conn->real_escape_string($input['nama']);
    $jabatan = $conn->real_escape_string($input['jabatan']);
    $hp = $conn->real_escape_string($input['no_hp']);
    $status = $conn->real_escape_string($input['status']);
    $password = isset($input['password']) && !empty($input['password']) ? md5($input['password']) : null;
    
    // Cek duplikasi username (kecuali dirinya sendiri)
    $cek = $conn->query("SELECT id FROM teknisi WHERE username = '$username' AND id != $id");
    if ($cek && $cek->num_rows > 0) {
        echo json_encode(['ok' => false, 'pesan' => 'Username sudah digunakan oleh teknisi lain']);
        exit;
    }
    
    if ($password) {
        $sql = "UPDATE teknisi SET nik='$nik', username='$username', nama='$nama', 
                jabatan='$jabatan', no_hp='$hp', status='$status', password='$password' WHERE id=$id";
    } else {
        $sql = "UPDATE teknisi SET nik='$nik', username='$username', nama='$nama', 
                jabatan='$jabatan', no_hp='$hp', status='$status' WHERE id=$id";
    }
    
    if ($conn->query($sql)) {
        echo json_encode(['ok' => true, 'pesan' => 'Teknisi diupdate']);
    } else {
        echo json_encode(['ok' => false, 'pesan' => $conn->error]);
    }
}
elseif ($action == 'get_teknisi') {
    $id = intval($input['id']);
    $result = $conn->query("SELECT id, nik, username, nama, jabatan, no_hp, status FROM teknisi WHERE id=$id");
    if ($row = $result->fetch_assoc()) {
        echo json_encode(['ok' => true, 'data' => $row]);
    } else {
        echo json_encode(['ok' => false, 'pesan' => 'Teknisi tidak ditemukan']);
    }
}
elseif ($action == 'delete_teknisi') {
    $id = intval($input['id']);
    
    // Cek apakah teknisi memiliki catatan suhu
    $check = $conn->query("SELECT id FROM catatan_suhu WHERE teknisi_id = $id LIMIT 1");
    if ($check && $check->num_rows > 0) {
        echo json_encode(['ok' => false, 'pesan' => 'Teknisi memiliki data suhu, tidak bisa dihapus']);
        exit;
    }
    
    $sql = "DELETE FROM teknisi WHERE id = $id";
    if ($conn->query($sql)) {
        echo json_encode(['ok' => true, 'pesan' => 'Teknisi berhasil dihapus']);
    } else {
        echo json_encode(['ok' => false, 'pesan' => $conn->error]);
    }
}

else {
    echo json_encode(['ok' => false, 'pesan' => 'Unknown action: ' . $action]);
}

$conn->close();
?>