<?php
// Set headers FIRST before any output
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('Expires: 0');
header('X-UA-Compatible: IE=edge');

session_start();
require_once __DIR__ . '/db_connect.php';

// STRICT: Only allow logged-in admins
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    session_destroy();
    header('Location: login.php', true, 303);
    exit();
}

$success_message = $error_message = '';

// Handle admin POST actions on this admin page (add_user, promote_user, add_host)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_action'])) {
    $action = $_POST['admin_action'];
    try {
        if ($action === 'add_user') {
            $new_username = trim(filter_input(INPUT_POST, 'new_username', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
            $new_password = $_POST['new_password'] ?? '';
            $new_role = ($_POST['new_role'] === 'admin') ? 'admin' : 'user';
            if ($new_username === '' || $new_password === '') {
                $error_message = '❌ Username dan password diperlukan.';
            } else {
                $pwd_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt_add = $conn->prepare("INSERT INTO Users (username, password_hash, user_role) VALUES (?, ?, ?)");
                if ($stmt_add) {
                    $stmt_add->bind_param('sss', $new_username, $pwd_hash, $new_role);
                    if ($stmt_add->execute()) {
                        $success_message = "✅ Pengguna '$new_username' berhasil dibuat dengan peran: $new_role.";
                    } else {
                        $error_message = '❌ Gagal membuat pengguna. Username mungkin sudah ada.';
                    }
                    $stmt_add->close();
                } else {
                    $error_message = '❌ Gagal menyiapkan perintah pembuatan pengguna.';
                }
            }
        } elseif ($action === 'promote_user') {
            $promote_id = filter_input(INPUT_POST, 'promote_user_id', FILTER_SANITIZE_NUMBER_INT);
            if (empty($promote_id)) {
                $error_message = '❌ Pilih pengguna yang ingin dipromosikan.';
            } else {
                $stmt_promote = $conn->prepare("UPDATE Users SET user_role = 'admin' WHERE user_id = ?");
                if ($stmt_promote) {
                    $stmt_promote->bind_param('i', $promote_id);
                    if ($stmt_promote->execute()) {
                        if ($stmt_promote->affected_rows > 0) {
                            $success_message = '✅ Pengguna berhasil dipromosikan menjadi admin.';
                        } else {
                            $error_message = '❌ Tidak ada perubahan (mungkin pengguna tidak ditemukan).';
                        }
                    } else {
                        $error_message = '❌ Gagal memproses promosi pengguna.';
                    }
                    $stmt_promote->close();
                } else {
                    $error_message = '❌ Gagal menyiapkan perintah promosi pengguna.';
                }
            }
        } elseif ($action === 'add_host') {
            $new_host_name = trim(filter_input(INPUT_POST, 'new_host_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
            if ($new_host_name === '') {
                $error_message = '❌ Nama karyawan diperlukan.';
            } else {
                $ins_host = $conn->prepare("CREATE TABLE IF NOT EXISTS HostEmployees (host_id INT AUTO_INCREMENT PRIMARY KEY, employee_name VARCHAR(255) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
                // if prepare with CREATE TABLE fails (some drivers don't allow prepare for DDL), run direct query
                if ($ins_host) {
                    $ins_host->close();
                }
                // Ensure table exists via direct query
                $conn->query("CREATE TABLE IF NOT EXISTS HostEmployees (host_id INT AUTO_INCREMENT PRIMARY KEY, employee_name VARCHAR(255) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

                $ins = $conn->prepare("INSERT INTO HostEmployees (employee_name) VALUES (?)");
                if ($ins) {
                    $ins->bind_param('s', $new_host_name);
                    if ($ins->execute()) {
                        $success_message = "✅ Karyawan '$new_host_name' berhasil ditambahkan.";
                    } else {
                        $error_message = '❌ Gagal menambahkan karyawan: ' . $ins->error;
                    }
                    $ins->close();
                } else {
                    $error_message = '❌ Gagal menyiapkan perintah penambahan karyawan.';
                }
            }
        }
    } catch (Exception $e) {
        error_log('Admin panel action error: ' . $e->getMessage());
        $error_message = '❌ Terjadi kesalahan pada operasi admin.';
    }
}

// Fetch users for dropdown
$users = [];
try {
    $stmt = $conn->prepare("SELECT user_id, username, user_role FROM Users ORDER BY username");
    if ($stmt) {
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            while ($u = $res->fetch_assoc()) $users[] = $u;
            $res->free();
        }
        $stmt->close();
    }
} catch (Exception $e) {
    // ignore if Users table doesn't exist
}

// Fetch host employees for display
$host_list = [];
try {
    $stmt_h = $conn->prepare("SELECT host_id, employee_name FROM HostEmployees ORDER BY employee_name");
    if ($stmt_h) {
        $stmt_h->execute();
        $res_h = $stmt_h->get_result();
        if ($res_h) {
            while ($h = $res_h->fetch_assoc()) $host_list[] = $h;
            $res_h->free();
        }
        $stmt_h->close();
    }
} catch (Exception $e) {
    // ignore if table missing
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Panel - Manajemen Pengguna</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="stylesheet" href="custom.css">
    <link rel="icon" href="assets/logo_resepsionis.png" type="image/png">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php">✈️ Ground Control</a>
        <div class="ms-auto">
            <a class="btn btn-light btn-sm" href="index.php">← Kembali</a>
        </div>
    </div>
</nav>

<main class="container my-4">
    <div class="card border-warning">
        <div class="card-header bg-warning text-dark d-flex align-items-center">
            <div class="admin-icon me-2">A</div>
            <div>
                <strong>Admin Panel — Manajemen Pengguna</strong>
                <div class="text-muted small">Tambahkan pengguna baru atau promosikan pengguna menjadi admin.</div>
            </div>
            <div class="ms-auto">
                <a href="register_guest.php" class="btn btn-sm btn-outline-dark">➕ Register Guest</a>
            </div>
        </div>
        <div class="card-body">
            <?php if (!empty($success_message)) echo '<div class="alert alert-success">' . $success_message . '</div>'; ?>
            <?php if (!empty($error_message)) echo '<div class="alert alert-danger">' . $error_message . '</div>'; ?>

            <form method="post" action="admin_panel.php" class="mb-3">
                <input type="hidden" name="admin_action" value="add_user">
                <div class="row g-2">
                    <div class="col-md-4">
                        <input name="new_username" class="form-control" placeholder="Username" required>
                    </div>
                    <div class="col-md-4">
                        <input name="new_password" type="password" class="form-control" placeholder="Password" required>
                    </div>
                    <div class="col-md-2">
                        <select name="new_role" class="form-select">
                            <option value="user">User</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-primary w-100" type="submit">Tambah Pengguna</button>
                    </div>
                </div>
            </form>

            <form method="post" action="admin_panel.php">
                <input type="hidden" name="admin_action" value="promote_user">
                <div class="row g-2 align-items-center">
                    <div class="col-md-8">
                        <select name="promote_user_id" class="form-select" required>
                            <option value="">-- Pilih pengguna untuk dipromosikan --</option>
                            <?php foreach ($users as $u) { echo '<option value="' . $u['user_id'] . '">' . htmlspecialchars($u['username']) . ' (' . $u['user_role'] . ')</option>'; } ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button class="btn btn-danger w-100" type="submit">Promosikan jadi Admin</button>
                    </div>
                </div>
            </form>

            <hr>
            <h5 class="mt-3">Manajemen Karyawan (Host)</h5>
            <p class="text-muted small">Tambahkan karyawan yang nantinya bisa dipilih oleh tamu saat registrasi.</p>
            <form method="post" action="admin_panel.php" class="mb-3">
                <input type="hidden" name="admin_action" value="add_host">
                <div class="row g-2">
                    <div class="col-md-8">
                        <input name="new_host_name" class="form-control" placeholder="Nama Karyawan (contoh: Budi Santoso)" required>
                    </div>
                    <div class="col-md-4">
                        <button class="btn btn-outline-primary w-100" type="submit">Tambah Karyawan</button>
                    </div>
                </div>
            </form>

            <?php if (!empty($host_list)) { ?>
                <div class="table-responsive">
                    <table class="table table-sm table-striped">
                        <thead><tr><th>Karyawan</th><th>ID</th></tr></thead>
                        <tbody>
                        <?php foreach ($host_list as $h) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars($h['employee_name']); ?></td>
                                <td><?php echo (int)$h['host_id']; ?></td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
<script src="navbar.js"></script>
</body>
</html>
