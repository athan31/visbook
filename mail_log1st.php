<?php
// Set headers FIRST before any output
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('Expires: 0');
header('X-UA-Compatible: IE=edge');

session_start();
require_once __DIR__ . '/db_connect.php';

// Defensive: ensure DB connection exists to avoid fatal errors
if (!isset($conn) || !$conn) {
    $_SESSION['flash_message'] = 'Terjadi kesalahan: koneksi database tidak tersedia.';
    header('Location: option.php');
    exit;
}

// Ensure this "1st" variant is intended for users coming from `option.php`.
// If an admin tries to open it, redirect them to the admin-accessible page.
$current_user_role = $_SESSION['user_role'] ?? 'guest';
if ($current_user_role === 'admin') {
    // Set a flash message so admin sees why they were redirected
    $_SESSION['flash_message'] = 'Anda adalah admin — dialihkan ke halaman admin.';
    header('Location: mail_log.php');
    exit;
}

// Ensure typical users reach this page only via the option menu
$allowed_ts = $_SESSION['allow_first_access'] ?? 0;
if ($current_user_role !== 'admin') {
    if (empty($allowed_ts) || (time() - (int)$allowed_ts) > 600) { // 10 minutes
        $_SESSION['flash_message'] = 'Akses ditolak: silakan buka halaman ini melalui menu pilihan.';
        header('Location: option.php');
        exit;
    }
}

$success_message = $error_message = '';

// Logika PHP untuk Memproses Formulir Logistik (sama seperti admin version)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Ambil dan bersihkan data dari formulir
    $sender_name = trim(filter_input(INPUT_POST, 'sender_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $sender_company = trim(filter_input(INPUT_POST, 'sender_company', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $sender_phone_number = trim(filter_input(INPUT_POST, 'sender_phone_number', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $document_number = trim(filter_input(INPUT_POST, 'document_number', FILTER_SANITIZE_FULL_SPECIAL_CHARS)); // Bisa jadi No Resi atau ID Kurir
    $visit_purpose = "Menitip Logistik/Surat"; // Tujuan standar
    $mail_recipient = trim(filter_input(INPUT_POST, 'mail_recipient', FILTER_SANITIZE_FULL_SPECIAL_CHARS)); // Penerima Internal

    // Waktu pencatatan saat ini
    $date_time_recorded = date('Y-m-d H:i:s');
    $signature_path = "placeholder_signature_mail_" . time() . ".png"; 

    // Query INSERT ke tabel Guests
    $sql = "INSERT INTO Guests (
                date_time_recorded, guest_full_name, guest_company, guest_phone_number, 
                document_number, visit_purpose, signature_path, 
                host_id_fk, meeting_purpose, is_appointment, is_mail_only, status
            ) VALUES (
                ?, ?, ?, ?, 
                ?, ?, ?, 
                NULL, NULL, 0, 1, 'In'
            )";
    $stmt = $conn->prepare($sql);
    
    if ($stmt) {
        $stmt->bind_param('sssssss', $date_time_recorded, $sender_name, $sender_company, $sender_phone_number, $document_number, $visit_purpose, $signature_path);
        if ($stmt->execute() === TRUE) {
            $new_guest_id = $stmt->insert_id;
            $success_message = "✅ Logistik dari **$sender_name** berhasil dicatat. Ditujukan kepada: **$mail_recipient**.";
        } else {
            $error_message = "❌ Error: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error_message = "❌ Database error: " . $conn->error;
    }
}

// For the 1st variant, always return to option menu
$back_url = 'option.php';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=5.0, user-scalable=yes">
    <meta name="theme-color" content="#0f6fb4">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Input Logistik Masuk | Ground Control Terminal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="custom.css">
    <link rel="icon" href="assets/logo_resepsionis.png" type="image/png">
    <style>
        * {
            -webkit-tap-highlight-color: transparent;
            -webkit-touch-callout: none;
        }

        html, body {
            width: 100%;
            overflow-x: hidden;
        }

        body {
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        input, select, textarea {
            font-size: 16px !important;
            -webkit-appearance: none;
            appearance: none;
            border-radius: 0.5rem;
        }

        input[type="text"],
        input[type="tel"],
        input[type="email"],
        input[type="date"],
        input[type="datetime-local"],
        select,
        textarea {
            background-color: #fff;
            border: 2px solid #e5e7eb;
        }

        input[type="text"]:focus,
        input[type="tel"]:focus,
        input[type="email"]:focus,
        input[type="date"]:focus,
        input[type="datetime-local"]:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: #0f6fb4;
            box-shadow: 0 0 0 3px rgba(15, 111, 180, 0.1);
        }

        button, .btn {
            min-height: 44px;
            min-width: 44px;
            padding: 0.75rem 1.5rem;
            font-size: 1rem;
            -webkit-appearance: none;
            appearance: none;
        }

        @media (max-width: 480px) {
            body {
                font-size: 14px;
            }

            .container {
                padding: 0 0.5rem;
            }

            .card {
                margin-bottom: 0.5rem;
            }

            .btn, button {
                width: 100%;
                min-height: 48px;
                font-size: 1rem;
            }
        }
    </style>
</head>
<body>
    
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold" href="option.php">✈️ Ground Control Terminal</a>
            <span class="navbar-text text-white">| Cargo Manifest</span>
            <div class="ms-auto">
                <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary">← Kembali</a>
            </div>
        </div>
    </nav>

    <main class="container my-5">
        <div class="card shadow-lg">
            <div class="card-header bg-warning text-dark">
                <h2 class="mb-0">📦 Formulir Logistik Masuk</h2>
                <p class="mb-0">Mencatat surat/paket yang diterima, ditujukan kepada karyawan internal.</p>
            </div>
            <div class="card-body">
                
                <?php 
                if (isset($success_message) && $success_message !== '') {
                    echo '<div class="alert alert-success" role="alert">' . $success_message . '</div>';
                }
                if (isset($error_message) && $error_message !== '') {
                    echo '<div class="alert alert-danger" role="alert">' . $error_message . '</div>';
                }
                ?>
                
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">

                    <div class="mb-4">
                        <label class="form-label text-muted">TANGGAL & JAM Penerimaan</label>
                        <p class="form-control-plaintext fw-bold"><?php echo date('d-m-Y H:i:s'); ?></p>
                    </div>

                    <h4 class="mb-3 text-primary">Data Pengirim</h4>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="sender_name" class="form-label">NAMA Pengirim / Kurir <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="sender_name" name="sender_name" required>
                        </div>
                        <div class="col-md-6">
                            <label for="sender_company" class="form-label">INSTANSI / Perusahaan Kurir <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="sender_company" name="sender_company" required>
                        </div>
                        <div class="col-md-6">
                            <label for="sender_phone_number" class="form-label">NO HANDPHONE Pengirim (Opsional)</label>
                            <input type="tel" class="form-control" id="sender_phone_number" name="sender_phone_number">
                        </div>
                        <div class="col-md-6">
                            <label for="document_number" class="form-label">NO RESI / NO DOKUMEN <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="document_number" name="document_number" required>
                        </div>
                    </div>

                    <hr class="my-4">
                    
                    <h4 class="mb-3 text-primary">Detail Tujuan</h4>

                    <div class="col-12 mb-3">
                        <label for="mail_recipient" class="form-label">DITUJUKAN KEPADA SIAPA? (Penerima Internal) <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="mail_recipient" name="mail_recipient" required placeholder="Nama Karyawan / Departemen Penerima">
                    </div>


                    <button class="btn btn-warning btn-lg w-100 text-dark" type="submit">📦 Simpan Logistik Masuk</button>
                    
                </form>
            </div>
        </div>
    </main>

    <footer class="bg-dark text-white text-center py-3 mt-5">
        <p class="m-0">&copy; 2025 Air Traffic Controller System | Powered by Bootstrap</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="navbar.js"></script>
</body>
</html>
