<?php
session_start();
require_once __DIR__ . '/db_connect.php';
// Mark that the option menu was shown — allow access to the first-entry pages for a short time
$_SESSION['allow_first_access'] = time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=5.0, user-scalable=yes">
    <meta name="theme-color" content="#0f6fb4">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Ground Control Terminal - Pilih Tipe Pengunjung</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="custom.css">
    <style>
        * {
            -webkit-tap-highlight-color: transparent;
            -webkit-touch-callout: none;
            box-sizing: border-box;
        }

        html, body {
            width: 100%;
            height: 100%;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }

        body {
            background: linear-gradient(135deg, #0f6fb4 0%, #148be6 50%, #2ea8ff 100%);
            background-attachment: fixed;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 0;
            margin: 0;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .option-container {
            max-width: 900px;
            width: 100%;
            padding: 1rem;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .header-section {
            text-align: center;
            color: white;
            margin-bottom: 2rem;
        }

        .header-section h1 {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.2);
            word-break: break-word;
        }

        .header-section p {
            font-size: 1.1rem;
            opacity: 0.95;
            margin: 0;
        }

        .options-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .option-card {
            background: white;
            border: none;
            border-radius: 1.5rem;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            overflow: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
            cursor: pointer;
            -webkit-user-select: none;
            user-select: none;
        }

        .option-card:active {
            transform: translateY(-5px);
            box-shadow: 0 15px 50px rgba(0, 0, 0, 0.2);
        }

        @media (hover: hover) and (pointer: fine) {
            .option-card:hover {
                transform: translateY(-10px);
                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.25);
            }
        }

        .option-card .card-icon {
            font-size: 4rem;
            padding: 1.5rem 1rem 0.5rem;
            text-align: center;
            line-height: 1;
        }

        .option-card .card-header-custom {
            padding: 0.5rem 1rem 1rem;
            text-align: center;
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .option-card h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0.5rem 0;
            color: #0f6fb4;
        }

        .option-card p {
            font-size: 0.9rem;
            color: #6c757d;
            margin: 0;
            line-height: 1.5;
        }

        .option-card .btn {
            width: 100%;
            border-radius: 0;
            padding: 0.875rem 1rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.3s ease;
            border: none;
            font-size: 0.95rem;
            cursor: pointer;
            -webkit-appearance: none;
            appearance: none;
        }

        .option-card.guest-card .btn {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }

        .option-card.guest-card .btn:active {
            background: linear-gradient(135deg, #047857 0%, #037a5c 100%);
        }

        @media (hover: hover) and (pointer: fine) {
            .option-card.guest-card .btn:hover {
                background: linear-gradient(135deg, #059669 0%, #047857 100%);
                color: white;
            }
        }

        .option-card.courier-card .btn {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
        }

        .option-card.courier-card .btn:active {
            background: linear-gradient(135deg, #b45309 0%, #a35306 100%);
        }

        @media (hover: hover) and (pointer: fine) {
            .option-card.courier-card .btn:hover {
                background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
                color: white;
            }
        }

        .admin-section {
            text-align: center;
            color: white;
        }

        .admin-section a {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 0.5rem;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-block;
            border: 2px solid rgba(255, 255, 255, 0.3);
            font-weight: 600;
            -webkit-appearance: none;
            appearance: none;
            cursor: pointer;
        }

        .admin-section a:active {
            background: rgba(255, 255, 255, 0.35);
            border-color: rgba(255, 255, 255, 0.6);
        }

        @media (hover: hover) and (pointer: fine) {
            .admin-section a:hover {
                background: rgba(255, 255, 255, 0.3);
                border-color: rgba(255, 255, 255, 0.5);
                color: white;
            }
        }

        @media (max-width: 768px) {
            .option-container {
                padding: 0.75rem;
            }

            .header-section {
                margin-bottom: 1.5rem;
            }

            .header-section h1 {
                font-size: 2rem;
            }

            .header-section p {
                font-size: 1rem;
            }

            .options-grid {
                gap: 1rem;
                margin-bottom: 1.5rem;
            }

            .option-card {
                border-radius: 1.2rem;
            }

            .option-card .card-icon {
                font-size: 3.5rem;
                padding: 1.25rem 1rem 0.25rem;
            }

            .option-card .card-header-custom {
                padding: 0.25rem 0.75rem 0.75rem;
            }

            .option-card h3 {
                font-size: 1.3rem;
                margin: 0.25rem 0;
            }

            .option-card p {
                font-size: 0.85rem;
                line-height: 1.4;
            }

            .option-card .btn {
                padding: 0.75rem 0.875rem;
                font-size: 0.9rem;
            }

            .admin-section a {
                padding: 0.625rem 1.25rem;
                font-size: 0.95rem;
            }
        }

        @media (max-width: 480px) {
            body {
                min-height: 100vh;
                padding: 0;
            }

            .option-container {
                padding: 0.5rem;
            }

            .header-section {
                margin-bottom: 1.25rem;
            }

            .header-section h1 {
                font-size: 1.5rem;
            }

            .header-section p {
                font-size: 0.9rem;
            }

            .options-grid {
                grid-template-columns: 1fr;
                gap: 0.75rem;
                margin-bottom: 1.25rem;
            }

            .option-card {
                border-radius: 1rem;
                box-shadow: 0 5px 20px rgba(0, 0, 0, 0.12);
            }

            .option-card .card-icon {
                font-size: 2.5rem;
                padding: 1rem 0.75rem 0;
            }

            .option-card .card-header-custom {
                padding: 0.5rem 0.75rem;
            }

            .option-card h3 {
                font-size: 1.1rem;
                margin: 0.25rem 0;
            }

            .option-card p {
                font-size: 0.8rem;
                line-height: 1.3;
            }

            .option-card .btn {
                padding: 0.7rem 0.75rem;
                font-size: 0.875rem;
            }

            .admin-section {
                margin-top: 0.75rem;
            }

            .admin-section a {
                padding: 0.6rem 1.2rem;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <div class="option-container">
        <div class="header-section">
            <h1>✈️ Ground Control Terminal</h1>
            <p>Selamat datang. Silakan pilih tipe kunjungan Anda</p>
        </div>

        <div class="options-grid">
            <!-- Guest Option -->
            <a href="guest_arrival1st.php" class="option-card guest-card">
                <div class="card-icon">👤</div>
                <div class="card-header-custom">
                    <div>
                        <h3>Tamu</h3>
                        <p>Kunjungan resmi ke kantor untuk bertemu dengan karyawan</p>
                    </div>
                </div>
                <button type="button" class="btn btn-success">Lanjut sebagai Tamu →</button>
            </a>

            <!-- Courier Option -->
            <a href="mail_log1st.php" class="option-card courier-card">
                <div class="card-icon">📦</div>
                <div class="card-header-custom">
                    <div>
                        <h3>Kurir</h3>
                        <p>Pengiriman surat, paket, atau dokumen ke kantor</p>
                    </div>
                </div>
                <button type="button" class="btn btn-warning">Lanjut sebagai Kurir →</button>
            </a>
        
        </div>

        <div class="admin-section">
            <a href="login.php">🔐 Login sebagai Admin</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <?php
    $flash_msg = '';
    if (!empty($_SESSION['flash_message'])) {
        $flash_msg = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
    }
    if ($flash_msg) {
        echo '<div class="container mt-3"><div class="alert alert-info">' . htmlspecialchars($flash_msg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</div></div>';
    }
    ?>
</body>
</html>