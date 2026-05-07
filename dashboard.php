<?php
// dashboard.php - COMPLETE & FULLY FUNCTIONAL
session_start();
error_reporting(0);

// ============ FUNGSI FORMAT TANGGAL INDONESIA ============
function formatTanggalIndo($datetime) {
    $date = new DateTime($datetime);
    return $date->format('d-m-Y H:i:s');
}

// ============ AMBIL DARI COOKIE JIKA SESSION KOSONG ============
if (!isset($_SESSION['user_id']) && isset($_COOKIE['user_id'])) {
    $_SESSION['user_id'] = $_COOKIE['user_id'];
    $_SESSION['user_name'] = $_COOKIE['user_name'];
    $_SESSION['user_role'] = $_COOKIE['user_role'];
    $_SESSION['user_type'] = $_COOKIE['user_type'];
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// ============ KONEKSI DATABASE ============
$db_host = 'localhost';
$db_user = 'root';
$db_password = '';
$db_name = 'datacenter_monitor';

$conn = new mysqli($db_host, $db_user, $db_password, $db_name);
if ($conn->connect_error) {
    die("Koneksi DB gagal: " . $conn->connect_error);
}

// ============ AMBIL DATA USER ============
$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];
$user_role = $_SESSION['user_role'];
$user_type = $_SESSION['user_type'] ?? 'teknisi';

// ============ AMBIL MASTER DATA ============
// Termometer aktif untuk dropdown
$termometer = [];
$res = $conn->query("SELECT id, merk, tipe, lokasi_rack FROM termometer WHERE status='aktif' ORDER BY lokasi_rack ASC");
while ($row = $res->fetch_assoc()) {
    $termometer[] = $row;
}

// Semua termometer untuk tabel master
$allTermometer = [];
$res = $conn->query("SELECT * FROM termometer ORDER BY status DESC, lokasi_rack ASC");
while ($row = $res->fetch_assoc()) {
    $allTermometer[] = $row;
}

// Teknisi untuk dropdown (admin bisa pilih semua, teknisi hanya dirinya)
$teknisiList = [];
if ($user_role == 'admin' || $user_role == 'superadmin') {
    $res = $conn->query("SELECT id, nik, nama, jabatan FROM teknisi WHERE status='aktif' ORDER BY nama ASC");
    while ($row = $res->fetch_assoc()) {
        $teknisiList[] = $row;
    }
} else {
    $res = $conn->query("SELECT id, nik, nama, jabatan FROM teknisi WHERE id = $user_id AND status='aktif'");
    while ($row = $res->fetch_assoc()) {
        $teknisiList[] = $row;
    }
}

// Semua teknisi untuk tabel master
$allTeknisi = [];
$res = $conn->query("SELECT * FROM teknisi ORDER BY status DESC, nama ASC");
while ($row = $res->fetch_assoc()) {
    $allTeknisi[] = $row;
}

// ============ AMBIL RIWAYAT SUHU ============
$riwayat = [];
if ($user_role == 'admin' || $user_role == 'superadmin') {
    $sql = "SELECT c.*, 
            ta.merk as merk_a, ta.tipe as tipe_a, ta.lokasi_rack as lokasi_a,
            tb.merk as merk_b, tb.tipe as tipe_b, tb.lokasi_rack as lokasi_b,
            tk.nik as teknisi_nik, tk.nama as teknisi_nama
            FROM catatan_suhu c
            LEFT JOIN termometer ta ON c.termometer_a_id = ta.id
            LEFT JOIN termometer tb ON c.termometer_b_id = tb.id
            LEFT JOIN teknisi tk ON c.teknisi_id = tk.id
            ORDER BY c.timestamp DESC LIMIT 100";
} else {
    $sql = "SELECT c.*, 
            ta.merk as merk_a, ta.tipe as tipe_a, ta.lokasi_rack as lokasi_a,
            tb.merk as merk_b, tb.tipe as tipe_b, tb.lokasi_rack as lokasi_b,
            tk.nik as teknisi_nik, tk.nama as teknisi_nama
            FROM catatan_suhu c
            LEFT JOIN termometer ta ON c.termometer_a_id = ta.id
            LEFT JOIN termometer tb ON c.termometer_b_id = tb.id
            LEFT JOIN teknisi tk ON c.teknisi_id = tk.id
            WHERE c.teknisi_id = $user_id
            ORDER BY c.timestamp DESC LIMIT 100";
}
$res = $conn->query($sql);
while ($row = $res->fetch_assoc()) {
    $riwayat[] = $row;
}

// ============ STATISTIK ============
$total = count($riwayat);
$totalSuhu = 0;
$jumlahSuhu = 0;
$suhuTertinggi = 0;
$suhuTerakhir = '-';
$kritis = 0;
$warning = 0;
$normal = 0;

foreach ($riwayat as $r) {
    $maxT = max($r['suhu_a'], $r['suhu_b']);
    $totalSuhu += $r['suhu_a'] + $r['suhu_b'];
    $jumlahSuhu += 2;
    if ($maxT > $suhuTertinggi) $suhuTertinggi = $maxT;
    if ($maxT > 32) $kritis++;
    elseif ($maxT >= 28) $warning++;
    else $normal++;
}
$rataSuhu = ($jumlahSuhu > 0) ? round($totalSuhu / $jumlahSuhu, 1) : 0;
if (!empty($riwayat)) {
    $suhuTerakhir = max($riwayat[0]['suhu_a'], $riwayat[0]['suhu_b']) . '°';
}

// ============ DATA GRAFIK ============
$chartData = [];
if ($user_role == 'admin' || $user_role == 'superadmin') {
    $sqlChart = "SELECT DATE(timestamp) as tgl, 
                 ROUND(AVG(suhu_a), 1) as avg_a, 
                 ROUND(AVG(suhu_b), 1) as avg_b 
                 FROM catatan_suhu 
                 WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                 GROUP BY DATE(timestamp)
                 ORDER BY tgl ASC";
} else {
    $sqlChart = "SELECT DATE(timestamp) as tgl, 
                 ROUND(AVG(suhu_a), 1) as avg_a, 
                 ROUND(AVG(suhu_b), 1) as avg_b 
                 FROM catatan_suhu 
                 WHERE teknisi_id = $user_id AND timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                 GROUP BY DATE(timestamp)
                 ORDER BY tgl ASC";
}
$resChart = $conn->query($sqlChart);
while ($row = $resChart->fetch_assoc()) {
    $chartData[] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>DataCenter Monitor</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background: #f0f4f8; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; padding: 16px; }
        .container { max-width: 1400px; margin: 0 auto; }
        
        .header { background: linear-gradient(135deg, #0a2b3e, #1a4a6e); color: white; padding: 20px; border-radius: 20px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .header h1 { font-size: 1.3rem; display: flex; align-items: center; gap: 10px; }
        .user-info { background: rgba(255,255,255,0.2); padding: 8px 16px; border-radius: 40px; font-size: 0.8rem; }
        .user-info a { color: #f59e0b; margin-left: 10px; text-decoration: none; }
        
        .tabs { display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap; }
        .tab-btn { background: white; border: none; padding: 10px 20px; border-radius: 40px; font-weight: 600; cursor: pointer; color: #475569; }
        .tab-btn.active { background: #2c7da0; color: white; }
        .tab-pane { display: none; }
        .tab-pane.active { display: block; }
        
        .card { background: white; border-radius: 20px; padding: 20px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .card h3 { color: #1e4a6b; margin-bottom: 16px; font-size: 1rem; border-left: 3px solid #2c7da0; padding-left: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
        
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media (max-width: 768px) { .form-grid { grid-template-columns: 1fr; } }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; font-size: 0.75rem; margin-bottom: 5px; color: #334155; }
        .form-group select, .form-group textarea { width: 100%; padding: 10px 12px; border: 1.5px solid #e2e8f0; border-radius: 12px; font-size: 0.85rem; background: white; }
        
        .foto-area { margin-top: 10px; }
        .foto-preview { width: 100%; height: 120px; background: #f8fafc; border: 2px dashed #cbd5e1; border-radius: 12px; display: flex; align-items: center; justify-content: center; cursor: pointer; overflow: hidden; margin-bottom: 8px; }
        .foto-preview img { width: 100%; height: 120px; object-fit: cover; }
        .foto-preview .placeholder { text-align: center; color: #94a3b8; font-size: 12px; }
        .btn-foto { background: #64748b; color: white; border: none; padding: 6px 12px; border-radius: 20px; font-size: 11px; cursor: pointer; }
        .btn-hapus { background: #dc2626; color: white; border: none; padding: 6px 12px; border-radius: 20px; font-size: 11px; cursor: pointer; }
        .foto-buttons { display: flex; gap: 8px; }
        
        .btn-simpan { background: #2c7da0; color: white; border: none; padding: 12px; border-radius: 40px; width: 100%; font-size: 1rem; font-weight: bold; cursor: pointer; margin-top: 10px; }
        .btn-primary { background: #2c7da0; color: white; border: none; padding: 8px 16px; border-radius: 40px; cursor: pointer; }
        .btn-warning { background: #f59e0b; color: white; border: none; padding: 6px 12px; border-radius: 20px; cursor: pointer; font-size: 0.7rem; }
        .btn-danger { background: #dc2626; color: white; border: none; padding: 6px 12px; border-radius: 20px; cursor: pointer; font-size: 0.7rem; }
        .btn-secondary { background: #64748b; color: white; border: none; padding: 6px 12px; border-radius: 20px; cursor: pointer; font-size: 0.7rem; }
        
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.7rem; }
        th { background: #1e4a6b; color: white; padding: 10px 8px; text-align: left; white-space: nowrap; }
        td { padding: 10px 8px; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
        tr:hover { background: #f8fafc; }
        
        .status-badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 0.65rem; font-weight: bold; }
        .status-normal { background: #dcfce7; color: #166534; }
        .status-warning { background: #fef3c7; color: #92400e; }
        .status-critical { background: #fee2e2; color: #991b1b; }
        .badge-aktif { background: #d1fae5; color: #065f46; }
        .badge-kalibrasi { background: #fed7aa; color: #9a3412; }
        .badge-rusak { background: #fee2e2; color: #991b1b; }
        
        .foto-thumb { width: 32px; height: 32px; object-fit: cover; border-radius: 6px; cursor: pointer; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 20px; }
        @media (max-width: 600px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } }
        .stat-card { background: white; border-radius: 16px; padding: 15px; text-align: center; border-left: 4px solid #2c7da0; }
        .stat-card .value { font-size: 1.8rem; font-weight: bold; color: #1e4a6b; }
        .stat-card .label { font-size: 0.7rem; color: #64748b; margin-top: 5px; }
        
        .export-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; margin-bottom: 15px; }
        @media (max-width: 768px) { .export-grid { grid-template-columns: repeat(2, 1fr); } }
        .export-item { background: #f8fafc; padding: 10px; border-radius: 12px; }
        .export-item label { font-size: 0.7rem; font-weight: 600; color: #334155; }
        .export-item input { width: 100%; padding: 6px 8px; margin: 5px 0; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 0.75rem; }
        .export-item button { width: 100%; background: #2c7da0; color: white; border: none; padding: 6px; border-radius: 20px; font-size: 0.7rem; cursor: pointer; }
        .btn-custom { background: #10b981 !important; }
        
        canvas { max-height: 250px; width: 100%; }
        
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.95); z-index: 1000; align-items: center; justify-content: center; cursor: pointer; }
        .modal-content { background: white; border-radius: 24px; padding: 24px; max-width: 500px; width: 90%; max-height: 90%; overflow-y: auto; }
        .flex-buttons { display: flex; gap: 10px; margin-top: 20px; }
        hr { margin: 15px 0; border: none; border-top: 1px solid #e2e8f0; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h1>🌡️ DataCenter Monitor</h1>
        <div class="user-info">
            👤 <?php echo htmlspecialchars($user_name); ?> (<?php echo ($user_role == 'admin' || $user_role == 'superadmin') ? 'Admin' : 'Teknisi'; ?>)
            <a href="logout.php">🚪 Logout</a>
        </div>
    </div>
    
    <div class="tabs">
        <button class="tab-btn active" onclick="showTab('input')">📝 Pencatatan Suhu</button>
        <button class="tab-btn" onclick="showTab('termometer')">🖥️ Master Termometer</button>
        <button class="tab-btn" onclick="showTab('teknisi')">👨‍🔧 Master Teknisi</button>
        <button class="tab-btn" onclick="showTab('riwayat')">📋 Riwayat & Grafik</button>
    </div>
    
    <!-- ==================== TAB 1: INPUT SUHU ==================== -->
    <div id="tab-input" class="tab-pane active">
        <div class="card">
            <h3>📝 Input Suhu Hari Ini</h3>
            <div class="form-grid">
                <div>
                    <div class="form-group"><label>🌡️ Termometer A</label><select id="termA"><option value="">-- Pilih --</option><?php foreach ($termometer as $t): ?><option value="<?php echo $t['id']; ?>"><?php echo htmlspecialchars($t['merk'] . ' ' . $t['tipe'] . ' - ' . $t['lokasi_rack']); ?></option><?php endforeach; ?></select></div>
                    <div class="form-group"><label>🌡️ Suhu A (°C)</label><select id="suhuA"><option value="">-- Pilih --</option><?php for ($i = 15; $i <= 45; $i++): ?><option value="<?php echo $i; ?>"><?php echo $i; ?> °C</option><?php endfor; ?></select></div>
                    <div class="foto-area"><label>📷 Foto A (opsional)</label><div class="foto-preview" id="previewA" onclick="ambilFoto('A')"><div class="placeholder">📸 Tap untuk ambil foto</div></div><div class="foto-buttons"><button type="button" class="btn-foto" onclick="ambilFoto('A')">📷 Ambil Foto</button><button type="button" class="btn-hapus" onclick="hapusFoto('A')">🗑️ Hapus</button></div><input type="file" id="fileA" accept="image/*" capture="environment" style="display:none" onchange="prosesFoto('A', this)"></div>
                </div>
                <div>
                    <div class="form-group"><label>🌡️ Termometer B</label><select id="termB"><option value="">-- Pilih --</option><?php foreach ($termometer as $t): ?><option value="<?php echo $t['id']; ?>"><?php echo htmlspecialchars($t['merk'] . ' ' . $t['tipe'] . ' - ' . $t['lokasi_rack']); ?></option><?php endforeach; ?></select></div>
                    <div class="form-group"><label>🌡️ Suhu B (°C)</label><select id="suhuB"><option value="">-- Pilih --</option><?php for ($i = 15; $i <= 45; $i++): ?><option value="<?php echo $i; ?>"><?php echo $i; ?> °C</option><?php endfor; ?></select></div>
                    
					<div class="foto-area"><label>📷 Foto B (opsional)</label><div class="foto-preview" id="previewB" onclick="ambilFoto('B')"><div class="placeholder">📸 Tap untuk ambil foto</div></div><div class="foto-buttons"><button type="button" class="btn-foto" onclick="ambilFoto('B')">📷 Ambil Foto</button><button type="button" class="btn-hapus" onclick="hapusFoto('B')">🗑️ Hapus</button></div><input type="file" id="fileB" accept="image/*" capture="environment" style="display:none" onchange="prosesFoto('B', this)"></div>
                    
				</div>	
					<div class="form-group"><label>👨‍🔧 Teknisi</label><select id="teknisiSelect"><option value="">-- Pilih --</option><?php foreach ($teknisiList as $t): ?><option value="<?php echo $t['id']; ?>"><?php echo htmlspecialchars($t['nik'] . ' - ' . $t['nama'] . ' (' . $t['jabatan'] . ')'); ?></option><?php endforeach; ?></select></div>
                    
				
				
            </div>
            <div class="form-group"><label>📝 Catatan</label><textarea id="catatan" rows="2" placeholder="Catatan tambahan..."></textarea></div>
            <button class="btn-simpan" onclick="simpanData()">💾 Simpan Data</button>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card"><div class="value"><?php echo $total; ?></div><div class="label">Total Pencatatan</div></div>
            <div class="stat-card"><div class="value"><?php echo $rataSuhu; ?>°</div><div class="label">Rata-rata Suhu</div></div>
            <div class="stat-card"><div class="value"><?php echo $suhuTertinggi; ?>°</div><div class="label">Suhu Tertinggi</div></div>
            <div class="stat-card"><div class="value"><?php echo $suhuTerakhir; ?></div><div class="label">Suhu Terakhir</div></div>
        </div>
    </div>
    
    <!-- ==================== TAB 2: MASTER TERMOMETER ==================== -->
    <div id="tab-termometer" class="tab-pane">
        <div class="card">
            <h3>🖥️ Daftar Termometer <button class="btn-primary" onclick="openModalTermometer()">+ Tambah</button></h3>
            <div class="table-wrapper"><table><thead><tr><th>Merk</th><th>Tipe</th><th>Serial</th><th>Lokasi Rack</th><th>Tgl Pasang</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
            <?php foreach ($allTermometer as $t): ?>
            <tr><td><?php echo htmlspecialchars($t['merk']); ?></td><td><?php echo htmlspecialchars($t['tipe']); ?></td><td><?php echo htmlspecialchars($t['serial_number'] ?? '-'); ?></td><td><?php echo htmlspecialchars($t['lokasi_rack']); ?></td><td><?php echo date('d-m-Y', strtotime($t['tanggal_pasang'])); ?></td><td><span class="status-badge <?php echo $t['status'] == 'aktif' ? 'badge-aktif' : ($t['status'] == 'kalibrasi' ? 'badge-kalibrasi' : 'badge-rusak'); ?>"><?php echo $t['status']; ?></span></td>
            <td><button class="btn-warning" onclick="editTermometer(<?php echo $t['id']; ?>)">Edit</button> <button class="btn-danger" onclick="deleteTermometer(<?php echo $t['id']; ?>)">Hapus</button></td></tr>
            <?php endforeach; ?>
            <?php if (empty($allTermometer)): ?><tr><td colspan="7" style="text-align:center;">Belum ada data</td></tr><?php endif; ?>
            </tbody></table></div>
        </div>
    </div>
    
    <!-- ==================== TAB 3: MASTER TEKNISI ==================== -->
    <div id="tab-teknisi" class="tab-pane">
        <div class="card">
            <h3>👨‍🔧 Daftar Teknisi <button class="btn-primary" onclick="openModalTeknisi()">+ Tambah</button></h3>
            <div class="table-wrapper"><table><thead><tr><th>NIK</th><th>Username</th><th>Nama</th><th>Jabatan</th><th>No HP</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
            <?php foreach ($allTeknisi as $t): ?>
            <tr><td><?php echo htmlspecialchars($t['nik']); ?></td><td><?php echo htmlspecialchars($t['username']); ?></td><td><?php echo htmlspecialchars($t['nama']); ?></td><td><?php echo htmlspecialchars($t['jabatan']); ?></td><td><?php echo htmlspecialchars($t['no_hp'] ?? '-'); ?></td><td><span class="status-badge <?php echo $t['status'] == 'aktif' ? 'badge-aktif' : 'badge-rusak'; ?>"><?php echo $t['status']; ?></span></td>
            <td><button class="btn-warning" onclick="editTeknisi(<?php echo $t['id']; ?>)">Edit</button> <button class="btn-danger" onclick="deleteTeknisi(<?php echo $t['id']; ?>)">Hapus</button></td></tr>
            <?php endforeach; ?>
            <?php if (empty($allTeknisi)): ?><tr><td colspan="7" style="text-align:center;">Belum ada data</td></tr><?php endif; ?>
            </tbody></table></div>
        </div>
    </div>
    
    <!-- ==================== TAB 4: RIWAYAT & GRAFIK ==================== -->
    <div id="tab-riwayat" class="tab-pane">
        <div class="card"><h3>📄 Export Laporan PDF</h3>
            <div class="export-grid">
                <div class="export-item"><label>📅 Harian</label><input type="date" id="tgl_harian" value="<?php echo date('Y-m-d'); ?>"><button onclick="exportPDF('daily')">Export</button></div>
                <div class="export-item"><label>📆 Mingguan</label><input type="date" id="tgl_mingguan" value="<?php echo date('Y-m-d'); ?>"><button onclick="exportPDF('weekly')">Export</button></div>
                <div class="export-item"><label>📊 Bulanan</label><input type="month" id="bulan" value="<?php echo date('Y-m'); ?>"><button onclick="exportPDF('monthly')">Export</button></div>
                <div class="export-item"><label>🗓️ Tahunan</label><input type="number" id="tahun" value="<?php echo date('Y'); ?>"><button onclick="exportPDF('yearly')">Export</button></div>
                <div class="export-item"><label>🎯 Kustom</label><input type="date" id="tgl_awal" placeholder="Dari"><input type="date" id="tgl_akhir" placeholder="Sampai"><button class="btn-custom" onclick="exportPDF('custom')">Export</button></div>
            </div>
        </div>
        
        <div class="card"><h3>📈 Tren Suhu (7 Hari Terakhir)</h3><canvas id="suhuChart"></canvas></div>
        
        <div class="card"><h3>📋 Riwayat Pencatatan</h3>
            <div class="table-wrapper"><table><thead><tr><th>Tgl & Waktu</th><th>Termometer A</th><th>Lokasi A</th><th>Suhu A</th><th>Termometer B</th><th>Lokasi B</th><th>Suhu B</th><th>Teknisi</th><th>Foto</th><th>Status</th></tr></thead><tbody>
            <?php foreach ($riwayat as $r): $maxT = max($r['suhu_a'], $r['suhu_b']); $statusClass = $maxT > 32 ? 'status-critical' : ($maxT >= 28 ? 'status-warning' : 'status-normal'); $statusText = $maxT > 32 ? 'KRITIS' : ($maxT >= 28 ? 'PERINGATAN' : 'NORMAL'); ?>
            <tr><td style="white-space:nowrap;"><?php echo formatTanggalIndo($r['timestamp']); ?></td><td><?php echo htmlspecialchars($r['merk_a'] . ' ' . ($r['tipe_a'] ?? '')); ?></td><td><?php echo htmlspecialchars($r['lokasi_a']); ?></td><td style="text-align:center; font-weight:bold;"><?php echo $r['suhu_a']; ?>°C</td>
            <td><?php echo htmlspecialchars($r['merk_b'] . ' ' . ($r['tipe_b'] ?? '')); ?></td><td><?php echo htmlspecialchars($r['lokasi_b']); ?></td><td style="text-align:center; font-weight:bold;"><?php echo $r['suhu_b']; ?>°C</td>
            <td><?php echo htmlspecialchars($r['teknisi_nama'] ?? '-'); ?></td>
            <td style="text-align:center;"><?php if ($r['foto_a']): ?><img src="<?php echo $r['foto_a']; ?>" class="foto-thumb" onclick="lihatFoto('<?php echo addslashes($r['foto_a']); ?>')" style="cursor:pointer;"><?php endif; ?><?php if ($r['foto_b']): ?><img src="<?php echo $r['foto_b']; ?>" class="foto-thumb" onclick="lihatFoto('<?php echo addslashes($r['foto_b']); ?>')" style="cursor:pointer;"><?php endif; ?><?php if (!$r['foto_a'] && !$r['foto_b']): ?>-<?php endif; ?></td>
            <td style="text-align:center;"><span class="status-badge <?php echo $statusClass; ?>"><?php echo $statusText; ?></span></td></tr>
            <?php endforeach; ?>
            <?php if (empty($riwayat)): ?><tr><td colspan="10" style="text-align:center;">Belum ada data</td></tr><?php endif; ?>
            </tbody></table></div>
        </div>
    </div>
</div>

<!-- MODAL TERMOMETER -->
<div id="modalTermometer" class="modal" onclick="if(event.target===this) closeModalTermometer()">
    <div class="modal-content"><h3 id="modalTermometerTitle">Tambah Termometer</h3><input type="hidden" id="editTermometerId" value="0">
    <div class="form-group"><label>Merk</label><input type="text" id="merkTermometer" placeholder="HIOKI"></div>
    <div class="form-group"><label>Tipe</label><input type="text" id="tipeTermometer" placeholder="LR5001"></div>
    <div class="form-group"><label>Serial Number</label><input type="text" id="serialTermometer" placeholder="SN-001"></div>
    <div class="form-group"><label>Lokasi Rack</label><input type="text" id="lokasiTermometer" placeholder="RACK-A1"></div>
    <div class="form-group"><label>Tanggal Pasang</label><input type="date" id="tanggalTermometer"></div>
    <div class="form-group"><label>Status</label><select id="statusTermometer"><option value="aktif">Aktif</option><option value="kalibrasi">Kalibrasi</option><option value="rusak">Rusak</option></select></div>
    <div class="flex-buttons"><button class="btn-primary" onclick="simpanTermometer()">Simpan</button><button class="btn-secondary" onclick="closeModalTermometer()">Batal</button></div></div>
</div>

<!-- MODAL TEKNISI -->
<div id="modalTeknisi" class="modal" onclick="if(event.target===this) closeModalTeknisi()">
    <div class="modal-content"><h3 id="modalTeknisiTitle">Tambah Teknisi</h3><input type="hidden" id="editTeknisiId" value="0">
    <div class="form-group"><label>NIK</label><input type="text" id="nikTeknisi" placeholder="TEC001"></div>
    <div class="form-group"><label>Username (Login)</label><input type="text" id="usernameTeknisi" placeholder="teknisi1"></div>
    <div class="form-group"><label>Password</label><input type="password" id="passwordTeknisi" placeholder="Kosongkan jika tidak diubah"></div>
    <div class="form-group"><label>Nama Lengkap</label><input type="text" id="namaTeknisi" placeholder="Budi Santoso"></div>
    <div class="form-group"><label>Jabatan</label><select id="jabatanTeknisi"><option>Teknisi</option><option>Senior Teknisi</option><option>Supervisor</option></select></div>
    <div class="form-group"><label>No HP</label><input type="text" id="hpTeknisi" placeholder="08123456789"></div>
    <div class="form-group"><label>Status</label><select id="statusTeknisi"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></div>
    <div class="flex-buttons"><button class="btn-primary" onclick="simpanTeknisi()">Simpan</button><button class="btn-secondary" onclick="closeModalTeknisi()">Batal</button></div></div>
</div>

<!-- MODAL FOTO -->
<div id="imageModal" class="modal" onclick="this.style.display='none'"><img id="modalImage" src=""></div>

<script>
var fotoA = null, fotoB = null, chartInstance = null;

function kompresGambar(dataUrl, kualitas, callback) { var img = new Image(); img.onload = function() { var canvas = document.createElement('canvas'); var ctx = canvas.getContext('2d'); var w = img.width, h = img.height, max=800; if(w>max){ h=(h*max)/w; w=max; } canvas.width=w; canvas.height=h; ctx.drawImage(img,0,0,w,h); callback(canvas.toDataURL('image/jpeg', kualitas)); }; img.src = dataUrl; }
function ambilFoto(term) { document.getElementById('file'+term).click(); }
function prosesFoto(term, input) { var file = input.files[0]; if(!file) return; if(file.size>5*1024*1024){ alert('Foto maksimal 5MB'); input.value=''; return; } var reader = new FileReader(); reader.onload = function(e) { kompresGambar(e.target.result, 0.7, function(c){ document.getElementById('preview'+term).innerHTML='<img src="'+c+'">'; if(term==='A') fotoA=c; else fotoB=c; }); }; reader.readAsDataURL(file); }
function hapusFoto(term) { if(term==='A'){ fotoA=null; document.getElementById('previewA').innerHTML='<div class="placeholder">📸 Tap untuk ambil foto</div>'; } else { fotoB=null; document.getElementById('previewB').innerHTML='<div class="placeholder">📸 Tap untuk ambil foto</div>'; } }
function lihatFoto(src) { document.getElementById('modalImage').src=src; document.getElementById('imageModal').style.display='flex'; }

function simpanData() { var termA=document.getElementById('termA').value, termB=document.getElementById('termB').value, suhuA=document.getElementById('suhuA').value, suhuB=document.getElementById('suhuB').value, teknisi=document.getElementById('teknisiSelect').value, catatan=document.getElementById('catatan').value; if(!termA||!termB){ alert('Pilih termometer!'); return; } if(!suhuA||!suhuB){ alert('Pilih suhu!'); return; } if(!teknisi){ alert('Pilih teknisi!'); return; } var btn=document.querySelector('.btn-simpan'), teks=btn.innerHTML; btn.innerHTML='⏳ Menyimpan...'; btn.disabled=true; fetch('save_api.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({termA:parseInt(termA),termB:parseInt(termB),suhuA:parseInt(suhuA),suhuB:parseInt(suhuB),teknisi:parseInt(teknisi),catatan:catatan,fotoA:fotoA||'',fotoB:fotoB||''})}).then(res=>res.json()).then(res=>{ if(res.ok){ alert('✅ Data tersimpan!'); location.reload(); } else alert('❌ Gagal: '+res.pesan); btn.innerHTML=teks; btn.disabled=false; }).catch(err=>{ alert('Error: '+err.message); btn.innerHTML=teks; btn.disabled=false; }); }

// TERMOMETER CRUD
function openModalTermometer() { document.getElementById('editTermometerId').value='0'; document.getElementById('merkTermometer').value=''; document.getElementById('tipeTermometer').value=''; document.getElementById('serialTermometer').value=''; document.getElementById('lokasiTermometer').value=''; document.getElementById('tanggalTermometer').valueAsDate=new Date(); document.getElementById('statusTermometer').value='aktif'; document.getElementById('modalTermometer').style.display='flex'; }
function closeModalTermometer() { document.getElementById('modalTermometer').style.display='none'; }
function simpanTermometer() { var id=document.getElementById('editTermometerId').value; var data={action:id=='0'?'save_termometer':'update_termometer',id:parseInt(id),merk:document.getElementById('merkTermometer').value,tipe:document.getElementById('tipeTermometer').value,serial_number:document.getElementById('serialTermometer').value,lokasi_rack:document.getElementById('lokasiTermometer').value,tanggal_pasang:document.getElementById('tanggalTermometer').value,status:document.getElementById('statusTermometer').value}; fetch('api_master.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)}).then(res=>res.json()).then(res=>{ if(res.ok){ alert(res.pesan); location.reload(); } else alert('Gagal: '+res.pesan); }); }
function editTermometer(id) { fetch('api_master.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'get_termometer',id:id})}).then(res=>res.json()).then(res=>{ if(res.ok && res.data){ var t=res.data; document.getElementById('editTermometerId').value=t.id; document.getElementById('merkTermometer').value=t.merk; document.getElementById('tipeTermometer').value=t.tipe; document.getElementById('serialTermometer').value=t.serial_number||''; document.getElementById('lokasiTermometer').value=t.lokasi_rack; document.getElementById('tanggalTermometer').value=t.tanggal_pasang; document.getElementById('statusTermometer').value=t.status; document.getElementById('modalTermometer').style.display='flex'; } else alert('Gagal ambil data'); }); }
function deleteTermometer(id) { if(confirm('Hapus termometer ini?')){ fetch('api_master.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'delete_termometer',id:id})}).then(res=>res.json()).then(res=>{ if(res.ok){ alert(res.pesan); location.reload(); } else alert('Gagal: '+res.pesan); }); } }

// TEKNISI CRUD
function openModalTeknisi() { document.getElementById('editTeknisiId').value='0'; document.getElementById('nikTeknisi').value=''; document.getElementById('usernameTeknisi').value=''; document.getElementById('passwordTeknisi').value=''; document.getElementById('namaTeknisi').value=''; document.getElementById('jabatanTeknisi').value='Teknisi'; document.getElementById('hpTeknisi').value=''; document.getElementById('statusTeknisi').value='aktif'; document.getElementById('modalTeknisi').style.display='flex'; }
function closeModalTeknisi() { document.getElementById('modalTeknisi').style.display='none'; }
function simpanTeknisi() { var id=document.getElementById('editTeknisiId').value; var data={action:id=='0'?'save_teknisi':'update_teknisi',id:parseInt(id),nik:document.getElementById('nikTeknisi').value,username:document.getElementById('usernameTeknisi').value,password:document.getElementById('passwordTeknisi').value,nama:document.getElementById('namaTeknisi').value,jabatan:document.getElementById('jabatanTeknisi').value,no_hp:document.getElementById('hpTeknisi').value,status:document.getElementById('statusTeknisi').value}; fetch('api_master.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)}).then(res=>res.json()).then(res=>{ if(res.ok){ alert(res.pesan); location.reload(); } else alert('Gagal: '+res.pesan); }); }
function editTeknisi(id) { fetch('api_master.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'get_teknisi',id:id})}).then(res=>res.json()).then(res=>{ if(res.ok && res.data){ var t=res.data; document.getElementById('editTeknisiId').value=t.id; document.getElementById('nikTeknisi').value=t.nik; document.getElementById('usernameTeknisi').value=t.username; document.getElementById('namaTeknisi').value=t.nama; document.getElementById('jabatanTeknisi').value=t.jabatan; document.getElementById('hpTeknisi').value=t.no_hp||''; document.getElementById('statusTeknisi').value=t.status; document.getElementById('modalTeknisi').style.display='flex'; } else alert('Gagal ambil data'); }); }
function deleteTeknisi(id) { if(confirm('Hapus teknisi ini?')){ fetch('api_master.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'delete_teknisi',id:id})}).then(res=>res.json()).then(res=>{ if(res.ok){ alert(res.pesan); location.reload(); } else alert('Gagal: '+res.pesan); }); } }

// EXPORT PDF
function exportPDF(type) { var url='export_pdf.php?type='+type; if(type=='daily'){ var tgl=document.getElementById('tgl_harian').value; if(!tgl){ alert('Pilih tanggal!'); return; } url+='&tgl='+tgl; } else if(type=='weekly'){ var tgl=document.getElementById('tgl_mingguan').value; if(!tgl){ alert('Pilih tanggal!'); return; } url+='&tgl='+tgl; } else if(type=='monthly'){ var bulan=document.getElementById('bulan').value; if(!bulan){ alert('Pilih bulan!'); return; } url+='&bulan='+bulan; } else if(type=='yearly'){ var tahun=document.getElementById('tahun').value; if(!tahun){ alert('Pilih tahun!'); return; } url+='&tahun='+tahun; } else if(type=='custom'){ var start=document.getElementById('tgl_awal').value, end=document.getElementById('tgl_akhir').value; if(!start||!end){ alert('Pilih tanggal awal dan akhir!'); return; } if(start>end){ alert('Tanggal awal harus lebih kecil!'); return; } url+='&start_date='+start+'&end_date='+end; } window.open(url,'_blank'); }

// GRAFIK
function renderChart() { var cd=<?php echo json_encode($chartData); ?>; if(!cd||cd.length===0) return; var ctx=document.getElementById('suhuChart').getContext('2d'); var labels=cd.map(d=>{ var date=new Date(d.tgl); return date.getDate()+'/'+(date.getMonth()+1); }); var dataA=cd.map(d=>parseFloat(d.avg_a)||0); var dataB=cd.map(d=>parseFloat(d.avg_b)||0); if(chartInstance) chartInstance.destroy(); chartInstance=new Chart(ctx,{type:'line',data:{labels:labels,datasets:[{label:'Termometer A',data:dataA,borderColor:'#e67e22',tension:0.2,pointRadius:4},{label:'Termometer B',data:dataB,borderColor:'#2c7da0',tension:0.2,pointRadius:4}]},options:{responsive:true,scales:{y:{min:15,max:45}}}}); }

function showTab(tabName) { document.querySelectorAll('.tab-pane').forEach(p=>p.classList.remove('active')); document.getElementById('tab-'+tabName).classList.add('active'); document.querySelectorAll('.tab-btn').forEach(btn=>btn.classList.remove('active')); event.target.classList.add('active'); if(tabName==='riwayat') renderChart(); }
renderChart();
</script>
</body>
</html>