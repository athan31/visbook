<?php
require_once __DIR__ . '/db_connect.php';

$success_message = $error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // collect and sanitize
    $username = trim(filter_input(INPUT_POST, 'username', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $password = (string) ($_POST['password'] ?? '');
    $confirm_password = (string) ($_POST['confirm_password'] ?? '');

    $guest_full_name = trim(filter_input(INPUT_POST, 'guest_full_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $guest_company = trim(filter_input(INPUT_POST, 'guest_company', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $guest_phone_number = trim(filter_input(INPUT_POST, 'guest_phone_number', FILTER_SANITIZE_FULL_SPECIAL_CHARS));

    // basic validation
    if ($password !== $confirm_password) {
        $error_message = 'Konfirmasi password tidak cocok.';
    } elseif (strlen($password) < 6) {
        $error_message = 'Password minimal 6 karakter.';
    } elseif (empty($username) || empty($guest_full_name)) {
        $error_message = 'Username dan Nama Lengkap harus diisi.';
    } else {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        // 1) check username
        $sql_check = 'SELECT user_id FROM Users WHERE username = ?';
        $stmt_check = $conn->prepare($sql_check);
        if ($stmt_check === false) {
            $error_message = 'Gagal menyiapkan query.';
        } else {
            $stmt_check->bind_param('s', $username);
            $stmt_check->execute();
            $res_check = $stmt_check->get_result();
            if ($res_check && $res_check->num_rows > 0) {
                $error_message = 'Username sudah digunakan. Silakan pilih username lain.';
                $stmt_check->close();
            } else {
                $stmt_check->close();

                // 2) insert guest
                $sql_guest = "INSERT INTO Guests (date_time_recorded, guest_full_name, guest_company, guest_phone_number, document_number, visit_purpose, signature_path, status, is_registered_user) VALUES (NOW(), ?, ?, ?, NULL, 'Pendaftaran Akun Tamu', 'placeholder_register.png', 'Out', 1)";
                $stmt_guest = $conn->prepare($sql_guest);
                if ($stmt_guest === false) {
                    $error_message = 'Gagal menyiapkan query insert tamu.';
                } else {
                    $stmt_guest->bind_param('sss', $guest_full_name, $guest_company, $guest_phone_number);
                    if ($stmt_guest->execute()) {
                        $new_guest_id = $stmt_guest->insert_id;
                        $stmt_guest->close();

                        // 3) insert user
                        $sql_user = "INSERT INTO Users (username, password_hash, user_role, guest_id_fk) VALUES (?, ?, 'guest', ?)";
                        $stmt_user = $conn->prepare($sql_user);
                        if ($stmt_user === false) {
                            $error_message = 'Gagal menyiapkan query insert user.';
                        } else {
                            $stmt_user->bind_param('ssi', $username, $password_hash, $new_guest_id);
                            if ($stmt_user->execute()) {
                                // success: redirect to login
                                $stmt_user->close();
                                $conn->close();
                                header('Location: login.php?registered=1');
                                exit();
                            } else {
                                $error_message = '❌ Error saat membuat akun user: ' . $stmt_user->error;
                                // rollback guest
                                $del = $conn->prepare('DELETE FROM Guests WHERE guest_id = ?');
                                if ($del) {
                                    $del->bind_param('i', $new_guest_id);
                                    $del->execute();
                                    $del->close();
                                }
                                $stmt_user->close();
                            }
                        }
                    } else {
                        $error_message = '❌ Error saat mencatat data tamu: ' . $stmt_guest->error;
                        $stmt_guest->close();
                    }
                }
            }
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Tamu | Resepsionis Terminal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="custom.css">
    <style>
        .register-container { max-width: 600px; margin-top: 50px; }
    </style>
</head>
<body>
    <div class="container register-container">
        <div class="card shadow-lg">
            <div class="card-header bg-info text-white text-center">
                <h3 class="mb-0">Daftar Akun Tamu</h3>
                <p class="mb-0">Daftar sekali, Cek In cepat di kunjungan berikutnya.</p>
            </div>
            <div class="card-body">
                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success"><?php echo $success_message; ?></div>
                <?php endif; ?>
                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger"><?php echo $error_message; ?></div>
                <?php endif; ?>
                
                <form method="POST" action="register_guest.php">
                    <h5 class="text-primary">Data Personal</h5>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="guest_full_name" class="form-label">Nama Lengkap</label>
                            <input type="text" class="form-control" name="guest_full_name" value="<?php echo htmlspecialchars($guest_full_name ?? '', ENT_QUOTES); ?>" autocomplete="off" required>
                        </div>
                        <div class="col-md-6">
                            <label for="guest_company" class="form-label">Nama Instansi/Perusahaan</label>
                            <input type="text" class="form-control" name="guest_company" value="<?php echo htmlspecialchars($guest_company ?? '', ENT_QUOTES); ?>" autocomplete="off">
                        </div>
                        <div class="col-md-12">
                            <label for="guest_phone_number" class="form-label">Nomor Handphone</label>
                            <input type="tel" class="form-control" name="guest_phone_number" value="<?php echo htmlspecialchars($guest_phone_number ?? '', ENT_QUOTES); ?>" autocomplete="off">
                        </div>
                    </div>

                    <h5 class="text-primary">Data Akun (Login)</h5>
                    <div class="row g-3 mb-4">
                        <div class="col-md-12">
                            <label for="username" class="form-label">Username (Email atau Nama Panggilan)</label>
                            <input type="text" class="form-control" name="username" value="<?php echo htmlspecialchars($username ?? '', ENT_QUOTES); ?>" autocomplete="off" required>
                        </div>
                        <div class="col-md-6">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control" name="password" autocomplete="off" required>
                        </div>
                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label">Ulangi Password</label>
                            <input type="password" class="form-control" name="confirm_password" autocomplete="off" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-info w-100 mb-3">Daftar Akun Tamu</button>
                </form>
                
                <p class="text-center">Sudah punya akun? <a href="login.php">Login di sini</a></p>
            </div>
        </div>
    </div>
</body>
</html>