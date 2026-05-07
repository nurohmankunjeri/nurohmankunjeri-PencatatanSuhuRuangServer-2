<?php
// login.php - Login untuk Teknisi dan Admin
session_start();
error_reporting(0);

$db_host = 'localhost';
$db_user = 'root';
$db_password = '';
$db_name = 'datacenter_monitor';

$conn = new mysqli($db_host, $db_user, $db_password, $db_name);
if ($conn->connect_error) {
    die("Koneksi DB gagal: " . $conn->connect_error);
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $conn->real_escape_string($_POST['username']);
    $password = $_POST['password'];
    
    // Cek di tabel users (admin)
    $result = $conn->query("SELECT * FROM users WHERE username = '$username' AND status = 'aktif'");
    
    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();
        if (md5($password) === $user['password']) {
            $_SESSION['logged_in'] = true;
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['nama_lengkap'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_type'] = 'admin';
            
            setcookie('user_id', $user['id'], time() + 86400, '/');
            setcookie('user_name', $user['nama_lengkap'], time() + 86400, '/');
            setcookie('user_role', $user['role'], time() + 86400, '/');
            setcookie('user_type', 'admin', time() + 86400, '/');
            
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Password salah!';
        }
    } else {
        // Cek di tabel teknisi
        $result = $conn->query("SELECT * FROM teknisi WHERE username = '$username' AND status = 'aktif'");
        
        if ($result && $result->num_rows > 0) {
            $teknisi = $result->fetch_assoc();
            if (md5($password) === $teknisi['password']) {
                // Update last_login
                $conn->query("UPDATE teknisi SET last_login = NOW() WHERE id = " . $teknisi['id']);
                
                $_SESSION['logged_in'] = true;
                $_SESSION['user_id'] = $teknisi['id'];
                $_SESSION['user_name'] = $teknisi['nama'];
                $_SESSION['user_role'] = 'teknisi';
                $_SESSION['user_type'] = 'teknisi';
                $_SESSION['nik'] = $teknisi['nik'];
                
                setcookie('user_id', $teknisi['id'], time() + 86400, '/');
                setcookie('user_name', $teknisi['nama'], time() + 86400, '/');
                setcookie('user_role', 'teknisi', time() + 86400, '/');
                setcookie('user_type', 'teknisi', time() + 86400, '/');
                
                header('Location: dashboard.php');
                exit;
            } else {
                $error = 'Password salah!';
            }
        } else {
            $error = 'Username tidak ditemukan!';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>Login - DataCenter Monitor</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            background: linear-gradient(135deg, #0a2b3e, #1a4a6e);
            font-family: -apple-system, 'Helvetica Neue', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .login-card {
            background: white;
            border-radius: 24px;
            padding: 32px;
            width: 100%;
            max-width: 380px;
            text-align: center;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
        }
        .login-card h2 {
            color: #1e4a6b;
            margin-bottom: 8px;
        }
        .login-card p {
            color: #64748b;
            font-size: 0.8rem;
            margin-bottom: 24px;
        }
        .login-card input {
            width: 100%;
            padding: 14px;
            margin: 10px 0;
            border: 1.5px solid #e2e8f0;
            border-radius: 14px;
            font-size: 1rem;
        }
        .login-card input:focus {
            outline: none;
            border-color: #2c7da0;
        }
        .login-card button {
            width: 100%;
            padding: 14px;
            background: #2c7da0;
            color: white;
            border: none;
            border-radius: 40px;
            font-size: 1rem;
            font-weight: bold;
            cursor: pointer;
            margin-top: 10px;
        }
        .login-card button:active {
            transform: scale(0.98);
        }
        .error {
            background: #fee2e2;
            color: #dc2626;
            padding: 12px;
            border-radius: 12px;
            margin: 15px 0;
            font-size: 0.8rem;
        }
        .info {
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid #e2e8f0;
            font-size: 0.7rem;
            color: #64748b;
        }
        .info code {
            background: #f1f5f9;
            padding: 2px 6px;
            border-radius: 6px;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <h2>🌡️ DataCenter Monitor</h2>
        <p>Login sebagai Teknisi atau Admin</p>
        
        <?php if($error): ?>
        <div class="error">❌ <?php echo $error; ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <input type="text" name="username" placeholder="Username" required autofocus>
            <input type="password" name="password" placeholder="Password" required>
            <button type="submit">🔓 Login</button>
        </form>
        
        <div class="info">
            <strong>Akun Demo:</strong><br>
            👑 Admin: <code>admin</code> / <code>admin123</code><br>
            👨‍🔧 Teknisi: <code>teknisi1</code> / <code>teknisi123</code><br>
            👨‍🔧 Teknisi: <code>teknisi2</code> / <code>teknisi123</code>
        </div>
    </div>
</body>
</html>