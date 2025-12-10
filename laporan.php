<?php
// Set headers FIRST before any output
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('Expires: 0');
header('X-UA-Compatible: IE=edge');

session_start();

// STRICT: Verify user is still logged in - if not, force redirect to login
if (!isset($_SESSION['user_id'])) {
    session_destroy();
    header('Location: login.php', true, 303);
    exit();
}

require_once __DIR__ . '/db_connect.php';

$success_message = $error_message = '';

// Detect whether Guests table has a 'meeting_time' column so we can include it safely
$supports_meeting_time = false;
try {
    $colCheckSql = "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Guests' AND COLUMN_NAME = 'meeting_time'";
    $stmt_col = $conn->prepare($colCheckSql);
    if ($stmt_col) {
        $stmt_col->execute();
        $res_col = $stmt_col->get_result();
        if ($res_col && $row = $res_col->fetch_assoc()) {
            if (!empty($row) && isset($row['cnt']) && (int)$row['cnt'] > 0) {
                $supports_meeting_time = true;
            }
        }
        if ($res_col) $res_col->free();
        $stmt_col->close();
    }
} catch (Exception $e) {
    // ignore — feature is optional
}

// 1. Logika untuk Memproses Update Status Pertemuan (Approved/Declined)
if (isset($_POST['action']) && $_POST['action'] == 'update_meeting_status') {
    
    $guest_id = filter_input(INPUT_POST, 'guest_id', FILTER_SANITIZE_NUMBER_INT);
    $new_status = trim(filter_input(INPUT_POST, 'new_status', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    
    // Query UPDATE status pertemuan
    $sql_update = "UPDATE Guests SET host_response_status = ? WHERE guest_id = ?";
    $stmt = $conn->prepare($sql_update);
    
    if ($stmt) {
        $stmt->bind_param('si', $new_status, $guest_id);
        if ($stmt->execute() === TRUE) {
            $success_message = "✅ Status pertemuan tamu ID $guest_id berhasil diubah menjadi **$new_status**.";
        } else {
            $error_message = "❌ Error saat update status: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error_message = "❌ Database error: " . $conn->error;
    }
}

// 2. Logika untuk Memproses Update Status Tamu (Cek Out / Departure)
if (isset($_POST['action']) && $_POST['action'] == 'checkout_guest') {
    
    $guest_id = filter_input(INPUT_POST, 'guest_id', FILTER_SANITIZE_NUMBER_INT);
    $departure_time = date('Y-m-d H:i:s');
    
    // Query UPDATE status tamu menjadi 'Out' dan mencatat waktu kepulangan
    $sql_checkout = "UPDATE Guests SET status = 'Out', departure_time = ? WHERE guest_id = ?";
    $stmt = $conn->prepare($sql_checkout);
    
    if ($stmt) {
        $stmt->bind_param('si', $departure_time, $guest_id);
        if ($stmt->execute() === TRUE) {
            $success_message = "✅ Tamu ID $guest_id berhasil di-Cek Out (Departure) pada $departure_time.";
        } else {
            $error_message = "❌ Error saat Cek Out: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error_message = "❌ Database error: " . $conn->error;
    }
}


// 3. Ambil Data Tamu Saat Ini (Status = 'In')
$active_guests = [];
$sql_active = "SELECT 
    g.guest_id, g.guest_full_name, g.guest_company, g.date_time_recorded, 
    g.host_response_status, g.is_mail_only, g.host_id_fk, g.is_appointment, " . ($supports_meeting_time ? 'g.meeting_time, g.meeting_purpose, ' : '') . "
    h.employee_name AS host_name
    FROM Guests g
    LEFT JOIN HostEmployees h ON g.host_id_fk = h.host_id
    -- Show all guests currently 'In' (no date filter) so Pending entries are visible
    WHERE g.status = 'In'
    -- Prioritise guests who already have an appointment (is_appointment = 1)
    ORDER BY g.is_appointment DESC, g.date_time_recorded ASC";

$stmt_active = $conn->prepare($sql_active);
if ($stmt_active) {
    $stmt_active->execute();
    $res_active = $stmt_active->get_result();
    if ($res_active) {
        while($row = $res_active->fetch_assoc()) {
            $active_guests[] = $row;
        }
        $res_active->free();
    }
    $stmt_active->close();
}

// 4. Ambil Data Status Disposisi Event (Status 'GM Review')
$pending_memos = [];
$sql_memos = "SELECT 
                m.memo_id, m.mail_subject, m.date_received_gm, g.guest_full_name AS sender_name
              FROM MailEventMemo m
              JOIN Guests g ON m.guest_id_fk = g.guest_id
              WHERE m.memo_status = 'GM Review'
              ORDER BY m.memo_id ASC";

$stmt_memos = $conn->prepare($sql_memos);
if ($stmt_memos) {
    $stmt_memos->execute();
    $res_memos = $stmt_memos->get_result();
    if ($res_memos) {
        while($row = $res_memos->fetch_assoc()) {
            $pending_memos[] = $row;
        }
        $res_memos->free();
    }
    $stmt_memos->close();
}

// 5. Ambil daftar paket/kurir (Guests yang is_mail_only = 1)
$courier_packages = [];
$sql_packages = "SELECT g.guest_id, g.guest_full_name, g.guest_company, g.date_time_recorded, m.memo_id
                 FROM Guests g
                 LEFT JOIN MailEventMemo m ON m.guest_id_fk = g.guest_id AND m.memo_status != 'Picked Up'
                 WHERE g.is_mail_only = 1 AND g.status = 'In'
                 ORDER BY g.date_time_recorded DESC";
$stmt_packages = $conn->prepare($sql_packages);
if ($stmt_packages) {
    $stmt_packages->execute();
    $res_packages = $stmt_packages->get_result();
    if ($res_packages) {
        while ($r = $res_packages->fetch_assoc()) {
            $courier_packages[] = $r;
        }
        $res_packages->free();
    }
    $stmt_packages->close();
}

// Handle creating MailEventMemo for an existing guest (if missing)
if (isset($_POST['action']) && $_POST['action'] === 'create_memo_for_guest') {
    $create_guest_id = filter_input(INPUT_POST, 'guest_id', FILTER_SANITIZE_NUMBER_INT);
    if ($create_guest_id) {
        $date_received = date('Y-m-d');
        // check exists
        $chk = $conn->prepare("SELECT memo_id FROM MailEventMemo WHERE guest_id_fk = ? AND memo_status != 'Picked Up' LIMIT 1");
        if ($chk) {
            $chk->bind_param('i', $create_guest_id);
            $chk->execute();
            $res_chk = $chk->get_result();
            if ($res_chk && $res_chk->num_rows == 0) {
                // create
                $subject = 'Paket/Surat - dicatat otomatis';
                $ins = $conn->prepare("INSERT INTO MailEventMemo (guest_id_fk, mail_subject, date_received_gm, memo_status) VALUES (?, ?, ?, 'Awaiting Pickup')");
                if ($ins) {
                    $ins->bind_param('iss', $create_guest_id, $subject, $date_received);
                    if ($ins->execute()) {
                        $success_message = '✅ Memo paket berhasil dibuat.';
                    } else {
                        $error_message = '❌ Gagal membuat memo: ' . $ins->error;
                    }
                    $ins->close();
                }
            }
            if ($res_chk) $res_chk->free();
            $chk->close();
        }
    }
    // refresh redirect to avoid duplicate POST
    header('Location: laporan.php');
    exit();
}


// Split active guests into appointments and walk-ins for separate display
$appointments = [];
$walkins = [];
foreach ($active_guests as $g) {
    if (!empty($g['is_appointment']) && (int)$g['is_appointment'] === 1) {
        $appointments[] = $g;
    } else {
        $walkins[] = $g;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Flight Log | Ground Control Terminal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="custom.css">
    <link rel="icon" href="assets/logo_resepsionis.png" type="image/png">
</head>
<body>
    
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">✈️ Ground Control Terminal</a>
            <span class="navbar-text text-white">| Flight Log</span>
            <div class="ms-auto">
                <a href="index.php" class="btn btn-secondary btn-sm me-2">← Kembali</a>
            </div>
        </div>
    </nav>

        <div class="card shadow mb-5">
            <div class="card-header bg-warning text-dark">
                <h4 class="mb-0">📦 Paket / Kiriman Kurir (Belum Diambil)</h4>
            </div>
            <div class="card-body">
                <p class="small text-muted">Daftar paket yang dititipkan oleh kurir (is_mail_only). Klik "Buat Memo" untuk mencatat ke sistem pengiriman jika belum ada.</p>
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Guest ID</th>
                            <th>Nama</th>
                            <th>Instansi</th>
                            <th>Waktu</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($courier_packages)): ?>
                            <tr><td colspan="5" class="text-center">Tidak ada paket kurir yang tercatat saat ini.</td></tr>
                        <?php else: ?>
                            <?php foreach ($courier_packages as $cp): ?>
                                <tr>
                                    <td><?php echo $cp['guest_id']; ?></td>
                                    <td><?php echo htmlspecialchars($cp['guest_full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($cp['guest_company']); ?></td>
                                    <td><?php echo date('d-M-Y H:i', strtotime($cp['date_time_recorded'])); ?></td>
                                    <td>
                                        <?php if (!empty($cp['memo_id'])): ?>
                                            <a class="btn btn-sm btn-info" href="memo_dispatch.php">Lihat di Memo Dispatch</a>
                                        <?php else: ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="action" value="create_memo_for_guest">
                                                <input type="hidden" name="guest_id" value="<?php echo $cp['guest_id']; ?>">
                                                <button class="btn btn-sm btn-primary">Buat Memo</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php 
        if (!empty($success_message)) {
            echo '<div class="alert alert-success" role="alert">' . $success_message . '</div>';
        }
        if (!empty($error_message)) {
            echo '<div class="alert alert-danger" role="alert">' . $error_message . '</div>';
        }
        ?>

        <div class="row g-4">
            <div class="col-12 col-lg-6">
                <div class="card shadow mb-5">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">📅 Appointments (Prioritas)</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Waktu Cek In</th>
                                    <th>Nama</th>
                                    <th>Instansi</th>
                                    <th>Bertemu Siapa</th>
                                    <?php if ($supports_meeting_time) { echo '<th>Waktu Pertemuan</th><th>Tujuan</th>'; } ?>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($appointments)): ?>
                                    <tr><td colspan="8" class="text-center">Tidak ada janji yang tercatat.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($appointments as $guest): ?>
                                        <tr>
                                            <td><?php echo $guest['guest_id']; ?></td>
                                            <td><?php echo date('d-M-Y H:i', strtotime($guest['date_time_recorded'])); ?></td>
                                            <td><?php echo htmlspecialchars($guest['guest_full_name']); ?></td>
                                            <td><?php echo htmlspecialchars($guest['guest_company']); ?></td>
                                            <td><?php echo $guest['is_mail_only'] ? 'Logistik' : (!empty($guest['host_name']) ? htmlspecialchars($guest['host_name']) : (!empty($guest['host_id_fk']) ? 'Karyawan ID: ' . (int)$guest['host_id_fk'] : '-')); ?></td>
                                            <?php if ($supports_meeting_time) { ?>
                                                <td><?php echo !empty($guest['meeting_time']) ? date('d-M-Y H:i', strtotime($guest['meeting_time'])) : '-'; ?></td>
                                                <td><?php echo !empty($guest['meeting_purpose']) ? htmlspecialchars($guest['meeting_purpose']) : '-'; ?></td>
                                            <?php } ?>
                                            <td>
                                                <?php 
                                                $status = $guest['host_response_status'];
                                                $class = '';
                                                if ($status == 'Approved') $class = 'bg-success';
                                                else if ($status == 'Declined') $class = 'bg-danger';
                                                else $class = 'bg-warning text-dark';
                                                echo "<span class='badge $class'>$status</span>";
                                                ?>
                                            </td>
                                            <td>
                                                <?php if (!$guest['is_mail_only'] && $status == 'Pending'): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#updateStatusModal" data-guest-id="<?php echo $guest['guest_id']; ?>" data-guest-name="<?php echo htmlspecialchars($guest['guest_full_name']); ?>">
                                                        Update Status
                                                    </button>
                                                <?php endif; ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Yakin Cek Out tamu <?php echo htmlspecialchars($guest['guest_full_name']); ?>?');">
                                                    <input type="hidden" name="action" value="checkout_guest">
                                                    <input type="hidden" name="guest_id" value="<?php echo $guest['guest_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Cek Out</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="card shadow mb-5">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0">👥 Walk-ins (Tanpa Janji)</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Waktu Cek In</th>
                                    <th>Nama</th>
                                    <th>Instansi</th>
                                    <th>Bertemu Siapa</th>
                                    <?php if ($supports_meeting_time) { echo '<th>Waktu Pertemuan</th><th>Tujuan</th>'; } ?>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($walkins)): ?>
                                    <tr><td colspan="8" class="text-center">Tidak ada walk-in saat ini.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($walkins as $guest): ?>
                                        <tr>
                                            <td><?php echo $guest['guest_id']; ?></td>
                                            <td><?php echo date('d-M-Y H:i', strtotime($guest['date_time_recorded'])); ?></td>
                                            <td><?php echo htmlspecialchars($guest['guest_full_name']); ?></td>
                                            <td><?php echo htmlspecialchars($guest['guest_company']); ?></td>
                                            <td><?php echo $guest['is_mail_only'] ? 'Logistik' : (!empty($guest['host_name']) ? htmlspecialchars($guest['host_name']) : (!empty($guest['host_id_fk']) ? 'Karyawan ID: ' . (int)$guest['host_id_fk'] : '-')); ?></td>
                                            <?php if ($supports_meeting_time) { ?>
                                                <td><?php echo !empty($guest['meeting_time']) ? date('d-M-Y H:i', strtotime($guest['meeting_time'])) : '-'; ?></td>
                                                <td><?php echo !empty($guest['meeting_purpose']) ? htmlspecialchars($guest['meeting_purpose']) : '-'; ?></td>
                                            <?php } ?>
                                            <td>
                                                <?php 
                                                $status = $guest['host_response_status'];
                                                $class = '';
                                                if ($status == 'Approved') $class = 'bg-success';
                                                else if ($status == 'Declined') $class = 'bg-danger';
                                                else $class = 'bg-warning text-dark';
                                                echo "<span class='badge $class'>$status</span>";
                                                ?>
                                            </td>
                                            <td>
                                                <?php if (!$guest['is_mail_only'] && $status == 'Pending'): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#updateStatusModal" data-guest-id="<?php echo $guest['guest_id']; ?>" data-guest-name="<?php echo htmlspecialchars($guest['guest_full_name']); ?>">
                                                        Update Status
                                                    </button>
                                                <?php endif; ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Yakin Cek Out tamu <?php echo htmlspecialchars($guest['guest_full_name']); ?>?');">
                                                    <input type="hidden" name="action" value="checkout_guest">
                                                    <input type="hidden" name="guest_id" value="<?php echo $guest['guest_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Cek Out</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow mb-5">
            <div class="card-header bg-info text-white">
                <h4 class="mb-0">📡 Pending Dispatch (Surat Event Menunggu GM Review)</h4>
            </div>
            <div class="card-body">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Memo ID</th>
                            <th>Subjek Surat</th>
                            <th>Dibawa Oleh</th>
                            <th>Tgl Diteruskan ke GM</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pending_memos)): ?>
                            <tr><td colspan="5" class="text-center">Semua surat event sudah diproses/disposisi.</td></tr>
                        <?php else: ?>
                            <?php foreach ($pending_memos as $memo): ?>
                                <tr>
                                    <td><?php echo $memo['memo_id']; ?></td>
                                    <td><?php echo htmlspecialchars($memo['mail_subject']); ?></td>
                                    <td><?php echo htmlspecialchars($memo['sender_name']); ?></td>
                                    <td><?php echo date('d-M-Y', strtotime($memo['date_received_gm'])); ?></td>
                                    <td><a href="memo_dispatch.php" class="btn btn-sm btn-info">Proses Disposisi</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>
    
    <div class="modal fade" id="updateStatusModal" tabindex="-1" aria-labelledby="updateStatusModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title" id="updateStatusModalLabel">Konfirmasi Status Pertemuan</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_meeting_status">
                        <input type="hidden" name="guest_id" id="modal_guest_id">
                        
                        <p>Mengubah status pertemuan untuk: <strong id="modal_guest_name"></strong></p>

                        <div class="mb-3">
                            <label for="new_status" class="form-label">Konfirmasi dari Karyawan/GM <span class="text-danger">*</span></label>
                            <select class="form-select" id="new_status" name="new_status" required>
                                <option value="">-- Pilih Status --</option>
                                <option value="Approved">Approved (Diizinkan Bertemu)</option>
                                <option value="Declined">Declined (Tidak Diizinkan Bertemu)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success">Simpan & Perbarui Status</button>
                    </div>
                </form>
            </div>
        </div>
    </div>


    <footer class="bg-dark text-white text-center py-3 mt-5">
        <p class="m-0">&copy; 2025 Air Traffic Controller System | Powered by Bootstrap</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    
    <script>
        window.currentRole = '<?php echo addslashes($_SESSION['user_role'] ?? 'guest'); ?>';
        // Script untuk mengisi data ke Modal Update Status
        var updateStatusModal = document.getElementById('updateStatusModal');
        updateStatusModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget; 
            var guestId = button.getAttribute('data-guest-id');
            var guestName = button.getAttribute('data-guest-name');

            var modalGuestId = updateStatusModal.querySelector('#modal_guest_id');
            var modalGuestName = updateStatusModal.querySelector('#modal_guest_name');

            modalGuestId.value = guestId;
            modalGuestName.textContent = guestName;
        });
    </script>
    <script>
        // Security: Check if user session is still valid on page load
        window.addEventListener('load', function() {
            fetch('check_session.php', { method: 'GET', credentials: 'include' })
                .then(res => res.json())
                .then(data => {
                    if (!data.logged_in) {
                        window.location.href = 'login.php';
                    }
                })
                .catch(() => console.log('Session check failed'));
        });
    </script>
    <script src="navbar.js"></script>

</body>
</html>