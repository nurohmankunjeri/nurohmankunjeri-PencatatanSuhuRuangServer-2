<?php
// export_pdf.php - Generate PDF Report
session_start();
error_reporting(0);

// Cek login
if (!isset($_SESSION['user_id']) && !isset($_COOKIE['user_id'])) {
    header('Location: login.php');
    exit;
}

$db_host = 'localhost';
$db_user = 'root';
$db_password = '';
$db_name = 'datacenter_monitor';

$conn = new mysqli($db_host, $db_user, $db_password, $db_name);
$teknisi_id = $_SESSION['user_id'] ?? $_COOKIE['user_id'];
$user_name = $_SESSION['user_name'] ?? $_COOKIE['user_name'];

// Ambil parameter
$type = $_GET['type'] ?? 'daily';
$tgl = $_GET['tgl'] ?? date('Y-m-d');
$bulan = $_GET['bulan'] ?? date('Y-m');
$tahun = $_GET['tahun'] ?? date('Y');
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';

// Buat filter berdasarkan jenis laporan
$filter_sql = "";
$title = "";

switch($type) {
    case 'daily':
        $filter_sql = "WHERE DATE(c.timestamp) = '$tgl'";
        $title = "LAPORAN HARIAN - " . date('d-m-Y', strtotime($tgl));
        break;
    case 'weekly':
        $start_week = date('Y-m-d', strtotime('monday this week', strtotime($tgl)));
        $end_week = date('Y-m-d', strtotime('sunday this week', strtotime($tgl)));
        $filter_sql = "WHERE DATE(c.timestamp) BETWEEN '$start_week' AND '$end_week'";
        $title = "LAPORAN MINGGUAN - " . date('d-m-Y', strtotime($start_week)) . " s/d " . date('d-m-Y', strtotime($end_week));
        break;
    case 'monthly':
        $filter_sql = "WHERE MONTH(c.timestamp) = MONTH('$bulan-01') AND YEAR(c.timestamp) = YEAR('$bulan-01')";
        $title = "LAPORAN BULANAN - " . date('F Y', strtotime($bulan . '-01'));
        break;
    case 'yearly':
        $filter_sql = "WHERE YEAR(c.timestamp) = $tahun";
        $title = "LAPORAN TAHUNAN - $tahun";
        break;
    case 'custom':
        if ($start_date && $end_date) {
            $filter_sql = "WHERE DATE(c.timestamp) BETWEEN '$start_date' AND '$end_date'";
            $title = "LAPORAN KUSTOM - " . date('d-m-Y', strtotime($start_date)) . " s/d " . date('d-m-Y', strtotime($end_date));
        }
        break;
    default:
        $filter_sql = "WHERE DATE(c.timestamp) = CURDATE()";
        $title = "LAPORAN HARIAN - " . date('d-m-Y');
}

// Ambil data
$sql = "SELECT c.*, 
        ta.merk as merk_a, ta.tipe as tipe_a, ta.lokasi_rack as lokasi_a,
        tb.merk as merk_b, tb.tipe as tipe_b, tb.lokasi_rack as lokasi_b,
        tk.nama as teknisi_nama
        FROM catatan_suhu c
        LEFT JOIN termometer ta ON c.termometer_a_id = ta.id
        LEFT JOIN termometer tb ON c.termometer_b_id = tb.id
        LEFT JOIN teknisi tk ON c.teknisi_id = tk.id
        $filter_sql
        ORDER BY c.timestamp DESC";

$result = $conn->query($sql);

// Hitung statistik
$total_data = $result->num_rows;
$rata_suhu_a = 0;
$rata_suhu_b = 0;
$suhu_tertinggi = 0;
$suhu_terendah = 100;
$kritis = 0;
$warning = 0;
$normal = 0;

if ($total_data > 0) {
    $sum_a = 0;
    $sum_b = 0;
    while($row = $result->fetch_assoc()) {
        $sum_a += $row['suhu_a'];
        $sum_b += $row['suhu_b'];
        $maxT = max($row['suhu_a'], $row['suhu_b']);
        if ($maxT > 32) $kritis++;
        elseif ($maxT >= 28) $warning++;
        else $normal++;
        if ($maxT > $suhu_tertinggi) $suhu_tertinggi = $maxT;
        if ($maxT < $suhu_terendah) $suhu_terendah = $maxT;
    }
    $rata_suhu_a = round($sum_a / $total_data, 1);
    $rata_suhu_b = round($sum_b / $total_data, 1);
    
    // Reset result pointer
    $result->data_seek(0);
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?php echo $title; ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            padding: 20px;
            background: white;
        }
        .report-container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        /* Header */
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid #2c7da0;
        }
        .header h1 {
            color: #1e4a6b;
            font-size: 24px;
            margin-bottom: 5px;
        }
        .header h2 {
            color: #2c7da0;
            font-size: 18px;
            margin-bottom: 10px;
        }
        .header .date {
            color: #64748b;
            font-size: 12px;
            margin-top: 5px;
        }
        
        /* Info Box */
        .info-box {
            background: #f0f4f8;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .info-item {
            text-align: center;
            flex: 1;
            min-width: 100px;
        }
        .info-item .label {
            font-size: 11px;
            color: #64748b;
            text-transform: uppercase;
        }
        .info-item .value {
            font-size: 20px;
            font-weight: bold;
            color: #1e4a6b;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }
        .stat-card {
            background: #f8fafc;
            padding: 15px;
            border-radius: 12px;
            text-align: center;
            border-left: 4px solid;
        }
        .stat-card.total { border-left-color: #2c7da0; }
        .stat-card.kritis { border-left-color: #dc2626; }
        .stat-card.warning { border-left-color: #f59e0b; }
        .stat-card.normal { border-left-color: #10b981; }
        .stat-card .number {
            font-size: 28px;
            font-weight: bold;
        }
        .stat-card.total .number { color: #2c7da0; }
        .stat-card.kritis .number { color: #dc2626; }
        .stat-card.warning .number { color: #f59e0b; }
        .stat-card.normal .number { color: #10b981; }
        .stat-card .text {
            font-size: 11px;
            color: #64748b;
            margin-top: 5px;
        }
        
        /* Table */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            font-size: 12px;
        }
        th {
            background: #1e4a6b;
            color: white;
            padding: 10px 8px;
            text-align: left;
        }
        td {
            padding: 8px;
            border-bottom: 1px solid #e2e8f0;
        }
        tr:hover {
            background: #f8fafc;
        }
        .status-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
        }
        .status-normal { background: #dcfce7; color: #166534; }
        .status-warning { background: #fef3c7; color: #92400e; }
        .status-critical { background: #fee2e2; color: #991b1b; }
        
        /* Footer */
        .footer {
            margin-top: 30px;
            padding-top: 15px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            font-size: 10px;
            color: #64748b;
        }
        
        /* Print Button */
        .print-btn {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: #2c7da0;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 40px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
            z-index: 1000;
        }
        .print-btn:hover {
            background: #1f5e7a;
        }
        
        @media print {
            .print-btn {
                display: none;
            }
            body {
                padding: 0;
                margin: 0;
            }
            .stats-grid {
                break-inside: avoid;
            }
            table {
                break-inside: auto;
            }
        }
        
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .info-box {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
<div class="report-container">
    <div class="header">
        <h1>🌡️ DATACENTER MONITOR</h1>
        <h2><?php echo $title; ?></h2>
        <div class="date">
            Dicetak oleh: <?php echo htmlspecialchars($user_name); ?> | 
            Tanggal cetak: <?php echo date('d-m-Y H:i:s'); ?>
        </div>
    </div>
    
    <div class="info-box">
        <div class="info-item">
            <div class="label">Total Pencatatan</div>
            <div class="value"><?php echo $total_data; ?></div>
        </div>
        <div class="info-item">
            <div class="label">Rata-rata Suhu A</div>
            <div class="value"><?php echo $rata_suhu_a; ?>°C</div>
        </div>
        <div class="info-item">
            <div class="label">Rata-rata Suhu B</div>
            <div class="value"><?php echo $rata_suhu_b; ?>°C</div>
        </div>
        <div class="info-item">
            <div class="label">Rentang Suhu</div>
            <div class="value"><?php echo $suhu_terendah; ?>° - <?php echo $suhu_tertinggi; ?>°</div>
        </div>
    </div>
    
    <div class="stats-grid">
        <div class="stat-card total">
            <div class="number"><?php echo $total_data; ?></div>
            <div class="text">Total Pencatatan</div>
        </div>
        <div class="stat-card kritis">
            <div class="number"><?php echo $kritis; ?></div>
            <div class="text">Kejadian Kritis (>32°C)</div>
        </div>
        <div class="stat-card warning">
            <div class="number"><?php echo $warning; ?></div>
            <div class="text">Peringatan (28-32°C)</div>
        </div>
        <div class="stat-card normal">
            <div class="number"><?php echo $normal; ?></div>
            <div class="text">Normal (≤28°C)</div>
        </div>
    </div>
    
    <?php if($total_data > 0): ?>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Tanggal & Waktu</th>
                <th>Termometer A</th>
                <th>Lokasi A</th>
                <th>Suhu A</th>
                <th>Termometer B</th>
                <th>Lokasi B</th>
                <th>Suhu B</th>
                <th>Teknisi</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $no = 1;
            while($row = $result->fetch_assoc()): 
                $maxT = max($row['suhu_a'], $row['suhu_b']);
                $statusClass = $maxT > 32 ? 'status-critical' : ($maxT >= 28 ? 'status-warning' : 'status-normal');
                $statusText = $maxT > 32 ? 'KRITIS' : ($maxT >= 28 ? 'PERINGATAN' : 'NORMAL');
            ?>
            <tr>
                <td><?php echo $no++; ?></td>
                <td><?php echo date('d-m-Y H:i:s', strtotime($row['timestamp'])); ?></td>
                <td><?php echo htmlspecialchars($row['merk_a'] . ' ' . $row['tipe_a']); ?></td>
                <td><?php echo htmlspecialchars($row['lokasi_a']); ?></td>
                <td style="text-align:center; font-weight:bold;"><?php echo $row['suhu_a']; ?>°C</td>
                <td><?php echo htmlspecialchars($row['merk_b'] . ' ' . $row['tipe_b']); ?></td>
                <td><?php echo htmlspecialchars($row['lokasi_b']); ?></td>
                <td style="text-align:center; font-weight:bold;"><?php echo $row['suhu_b']; ?>°C</td>
                <td><?php echo htmlspecialchars($row['teknisi_nama']); ?></td>
                <td><span class="status-badge <?php echo $statusClass; ?>"><?php echo $statusText; ?></span></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    <?php else: ?>
    <div style="text-align: center; padding: 50px; color: #64748b;">
        <i class="fas fa-inbox"></i> Tidak ada data untuk periode yang dipilih
    </div>
    <?php endif; ?>
    
    <div class="footer">
        <p>Laporan ini dibuat secara otomatis oleh Sistem Monitoring DataCenter</p>
        <p>* Laporan resmi - Tanda tangan diperlukan untuk verifikasi</p>
    </div>
</div>

<button class="print-btn" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>

<script>
    // Auto scroll to top
    window.onload = function() {
        window.scrollTo(0, 0);
    }
</script>
</body>
</html>