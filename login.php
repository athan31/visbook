<?php
// Set headers FIRST before any output
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('Expires: 0');
header('X-UA-Compatible: IE=edge');

session_start();
require_once __DIR__ . '/db_connect.php';

$error_message = '';

if ($_SERVER["REQUEST_METHOD"] === 'POST') {
    $username = trim(filter_input(INPUT_POST, 'username', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $password = $_POST['password'] ?? '';

    // Prepared statement to fetch user by username
    $sql = "SELECT user_id, password_hash, user_role FROM Users WHERE username = ?";
    $stmt = $conn->prepare($sql);

    if ($stmt) {
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $db_hash = $user['password_hash'] ?? '';

            if (password_verify($password, $db_hash)) {
                // Successful login: set session and redirect
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['user_role'] = $user['user_role'];
                $_SESSION['username'] = $username;

                $stmt->close();
                $conn->close();

                if ($user['user_role'] === 'admin') {
                    header('Location: index.php');
                    exit();
                } elseif ($user['user_role'] === 'guest') {
                    header('Location: guest_landing.php');
                    exit();
                } else {
                    // Unknown role, fallback to index
                    header('Location: index.php');
                    exit();
                }
            } else {
                $error_message = 'Kombinasi Username dan Password salah.';
            }
        } else {
            $error_message = 'Username tidak ditemukan.';
        }

        if ($stmt) $stmt->close();
    } else {
        $error_message = 'Database error: ' . $conn->error;
    }

    // Close connection if still open
    if ($conn) $conn->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <title>Login | Ground Control Terminal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="custom.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f6fb4 0%, #148be6 50%, #2ea8ff 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto;
        }
        .login-container {
            max-width: 420px;
            width: 100%;
            padding: 1rem;
        }
        .login-card {
            border: none;
            border-radius: 1.2rem;
            box-shadow: 0 20px 60px rgba(15, 111, 180, 0.3);
            overflow: hidden;
            animation: slideUp 0.6s ease;
        }
        @media (max-width: 576px) {
            body {
                padding: 0;
                min-height: 100vh;
                align-items: flex-start;
            }
            .login-container {
                max-width: 100vw;
                padding: 0.5rem;
            }
            .login-card {
                border-radius: 1rem;
                box-shadow: 0 8px 24px rgba(15, 111, 180, 0.18);
                margin: 0;
            }
            .card-header, .card-body {
                padding: 1.2rem 0.7rem !important;
            }
            .card-header h2 {
                font-size: 1.3rem !important;
            }
            .form-label, .form-control {
                font-size: 1rem !important;
            }
            .btn-login {
                font-size: 1.1rem !important;
                padding: 0.75rem 1rem !important;
            }
            .login-links a {
                font-size: 0.95rem !important;
                padding: 0.4rem !important;
            }
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .login-card .card-header {
            background: linear-gradient(135deg, #0f6fb4 0%, #148be6 100%);
            border: none;
            padding: 2.5rem 1.5rem;
            text-align: center;
        }
        
        .login-card .card-header h2 {
            font-size: 2rem;
            margin: 0;
            color: #fff;
            font-weight: 700;
        }
        
        .login-card .card-header p {
            color: rgba(255, 255, 255, 0.8);
            margin: 0.5rem 0 0 0;
            font-size: 0.9rem;
        }
        
        .login-card .card-body {
            padding: 2.5rem 1.5rem;
        }
        
        .form-control {
            height: 3rem;
            border: 2px solid #e5e7eb;
            border-radius: 0.7rem;
            padding: 0.75rem 1.2rem;
            font-size: 0.95rem;
        }
        
        .form-control:focus {
            border-color: #0f6fb4;
            box-shadow: 0 0 0 4px rgba(15, 111, 180, 0.1);
        }
        
        .form-label {
            font-weight: 600;
            color: #0b2a3a;
            margin-bottom: 0.7rem;
            font-size: 0.95rem;
        }
        
        .btn-login {
            height: 3rem;
            font-size: 1rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            background: linear-gradient(135deg, #0f6fb4 0%, #148be6 100%);
            border: none;
            border-radius: 0.7rem;
            color: #fff;
            transition: all 0.3s ease;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(15, 111, 180, 0.25);
            color: #fff;
        }
        
        .btn-login:active {
            transform: translateY(0);
        }
        
        .login-links {
            display: flex;
            flex-direction: column;
            gap: 1rem;
            margin-top: 1.5rem;
        }
        
        .login-links a {
            text-align: center;
            font-size: 0.9rem;
            color: #0f6fb4;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            padding: 0.5rem;
            border-radius: 0.5rem;
        }
        
        .login-links a:hover {
            background: rgba(15, 111, 180, 0.05);
            color: #148be6;
        }
        
        .divider {
            text-align: center;
            margin: 1.5rem 0;
            position: relative;
            color: #9ca3af;
            font-size: 0.85rem;
        }
        
        .divider::before {
            content: "";
            position: absolute;
            left: 0;
            top: 50%;
            width: 100%;
            height: 1px;
            background: #e5e7eb;
            z-index: 1;
        }
        
        .divider span {
            position: relative;
            background: #fff;
            padding: 0 0.5rem;
            z-index: 2;
        }
        
        .alert {
            border-radius: 0.7rem;
            border: none;
            animation: slideDown 0.4s ease;
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
    <div class="login-container mx-auto">
        <div class="card login-card w-100">
            <div class="card-header">
                <h2>✈️ Ground Control</h2>
                <p>Reception Terminal Login</p>
            </div>
            <div class="card-body">
                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger" role="alert">
                        <strong>⚠️ Login Failed</strong><br>
                        <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>
                <form method="POST" action="login.php">
                    <div class="mb-4">
                        <label for="username" class="form-label">👤 Username</label>
                        <input type="text" class="form-control" id="username" name="username" placeholder="Masukkan username Anda" required autocomplete="username">
                    </div>
                    <div class="mb-4">
                        <label for="password" class="form-label">🔒 Password</label>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Masukkan password Anda" required autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn btn-login w-100">🚀 Login</button>
                </form>
                <div class="divider">
                    <span>atau</span>
                </div>
                <div class="login-links">
                    <a href="option.php">
                        <strong>← Kembali ke Pilihan Tamu/Kurir</strong>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>