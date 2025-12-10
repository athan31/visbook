<?php
// Set headers FIRST before any output
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('Expires: 0');
header('X-UA-Compatible: IE=edge');

session_start();
require_once __DIR__ . '/db_connect.php';

// STRICT: Verify user is still logged in
if (!isset($_SESSION['user_id'])) {
    session_destroy();
    header('Location: login.php', true, 303);
    exit();
}

$success_message = $error_message = '';
$unpicked_days = 3; // Default threshold for unpicked packages (days)
// 1. Logika untuk Memproses Pemasukan Surat Event Baru
if (isset($_POST['action']) && $_POST['action'] == 'add_memo') {
    
    // Ambil dan bersihkan data
    $guest_id_fk = filter_input(INPUT_POST, 'guest_id_fk', FILTER_SANITIZE_NUMBER_INT);
    $mail_subject = trim(filter_input(INPUT_POST, 'mail_subject', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $date_received_gm = date('Y-m-d'); // Tanggal diteruskan ke GM adalah hari ini
    
    // Query INSERT ke MailEventMemo
    $sql = "INSERT INTO MailEventMemo (
                guest_id_fk, mail_subject, date_received_gm, memo_status
            ) VALUES (
                ?, ?, ?, 'GM Review'
            )";
    $stmt = $conn->prepare($sql);
    
    if ($stmt) {
        $stmt->bind_param('iss', $guest_id_fk, $mail_subject, $date_received_gm);
        if ($stmt->execute() === TRUE) {
            $success_message = "✅ Surat event berhasil dicatat dan dalam status **GM Review**.";
        } else {
            $error_message = "❌ Error saat mencatat surat: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error_message = "❌ Database error: " . $conn->error;
    }
}

// 2. Logika untuk Memproses Update Disposisi GM
if (isset($_POST['action']) && $_POST['action'] == 'update_disposition') {
    
    // Ambil dan bersihkan data update
    $memo_id = filter_input(INPUT_POST, 'memo_id', FILTER_SANITIZE_NUMBER_INT);
    $gm_disposition = trim(filter_input(INPUT_POST, 'gm_disposition', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $forwarded_to_manager_id_fk = filter_input(INPUT_POST, 'forwarded_to_manager_id_fk', FILTER_SANITIZE_NUMBER_INT);
    $date_forwarded_manager = date('Y-m-d H:i:s');
    
    // Query UPDATE di tabel MailEventMemo
    $sql = "UPDATE MailEventMemo SET 
                gm_disposition = ?,
                forwarded_to_manager_id_fk = ?,
                date_forwarded_manager = ?,
                memo_status = 'Forwarded'
            WHERE memo_id = ?";
    $stmt = $conn->prepare($sql);
    
    if ($stmt) {
        $stmt->bind_param('sisi', $gm_disposition, $forwarded_to_manager_id_fk, $date_forwarded_manager, $memo_id);
        if ($stmt->execute() === TRUE) {
            $success_message = "✅ Disposisi GM berhasil diperbarui! Surat diteruskan ke Manajer.";
        } else {
            $error_message = "❌ Error saat update disposisi: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error_message = "❌ Database error: " . $conn->error;
    }
}

// 3a. Mark memo as Picked Up / Awaiting Pickup (tracking)
if (isset($_POST['action']) && $_POST['action'] == 'mark_picked') {
    $memo_id = filter_input(INPUT_POST, 'memo_id', FILTER_SANITIZE_NUMBER_INT);
    $date_picked = date('Y-m-d H:i:s');
    $stmt_pick = $conn->prepare("UPDATE MailEventMemo SET memo_status = 'Picked Up', date_forwarded_manager = ? WHERE memo_id = ?");
    if ($stmt_pick) {
        $stmt_pick->bind_param('si', $date_picked, $memo_id);
        if ($stmt_pick->execute() === TRUE) {
            $success_message = "✅ Paket/Surat telah ditandai sebagai 'Picked Up'.";
        } else {
            $error_message = "❌ Gagal menandai sebagai Picked Up: " . $stmt_pick->error;
        }
        $stmt_pick->close();
    } else {
        $error_message = "❌ Database error: " . $conn->error;
    }
}

if (isset($_POST['action']) && $_POST['action'] == 'mark_not_picked') {
    $memo_id = filter_input(INPUT_POST, 'memo_id', FILTER_SANITIZE_NUMBER_INT);
    $stmt_np = $conn->prepare("UPDATE MailEventMemo SET memo_status = 'Awaiting Pickup', date_forwarded_manager = NULL WHERE memo_id = ?");
    if ($stmt_np) {
        $stmt_np->bind_param('i', $memo_id);
        if ($stmt_np->execute() === TRUE) {
            $success_message = "✅ Paket/Surat ditandai sebagai 'Awaiting Pickup'.";
        } else {
            $error_message = "❌ Gagal menandai sebagai Awaiting Pickup: " . $stmt_np->error;
        }
        $stmt_np->close();
    } else {
        $error_message = "❌ Database error: " . $conn->error;
    }
}

// 3. Ambil Data Karyawan (HostEmployees) untuk dropdown Manajer Tujuan
$host_employees = [];
$stmt_hosts = $conn->prepare("SELECT host_id, employee_name FROM HostEmployees ORDER BY employee_name");
if ($stmt_hosts) {
    $stmt_hosts->execute();
    $res_hosts = $stmt_hosts->get_result();
    if ($res_hosts) {
        while($row = $res_hosts->fetch_assoc()) {
            $host_employees[] = $row;
        }
        $res_hosts->free();
    }
    $stmt_hosts->close();
}

// 4. Ambil Daftar Surat Event yang Perlu Ditindaklanjuti
$memos = [];
$sql_memos = "SELECT 
                m.memo_id, m.mail_subject, m.date_received_gm, m.memo_status, m.gm_disposition,
                g.guest_full_name AS sender_name,
                h.employee_name AS manager_name
              FROM MailEventMemo m
              JOIN Guests g ON m.guest_id_fk = g.guest_id
              LEFT JOIN HostEmployees h ON m.forwarded_to_manager_id_fk = h.host_id
              ORDER BY m.memo_id DESC";

$stmt_memos = $conn->prepare($sql_memos);
if ($stmt_memos) {
    $stmt_memos->execute();
    $res_memos = $stmt_memos->get_result();
    if ($res_memos) {
        while($row = $res_memos->fetch_assoc()) {
            $memos[] = $row;
        }
        $res_memos->free();
    }
    $stmt_memos->close();
}

// 4. Ambil daftar surat/paket yang belum di-pickup (untuk tracking)
$unpicked = [];
$sql_unpicked = "SELECT m.memo_id, m.mail_subject, m.date_received_gm, m.memo_status, g.guest_full_name AS sender_name
                 FROM MailEventMemo m
                 JOIN Guests g ON m.guest_id_fk = g.guest_id
                 WHERE m.memo_status != 'Picked Up'
                 ORDER BY m.date_received_gm DESC";
$stmt_unpicked = $conn->prepare($sql_unpicked);
if ($stmt_unpicked) {
    $stmt_unpicked->execute();
    $res_unpicked = $stmt_unpicked->get_result();
    if ($res_unpicked) {
        while ($r = $res_unpicked->fetch_assoc()) {
            $unpicked[] = $r;
        }
        $res_unpicked->free();
    }
    $stmt_unpicked->close();
}
// use default unpicked threshold for display
$threshold_date = date('Y-m-d', strtotime("-{$unpicked_days} days"));
$unpicked_filtered = [];
foreach ($unpicked as $row) {
    if (date('Y-m-d', strtotime($row['date_received_gm'])) <= $threshold_date) {
        $unpicked_filtered[] = $row;
    }
}

// Ambil 5 Tamu terakhir (untuk asumsi surat event baru dari tamu terakhir)
$recent_guests = [];
$stmt_recent = $conn->prepare("SELECT guest_id, guest_full_name, date_time_recorded FROM Guests ORDER BY guest_id DESC LIMIT 5");
if ($stmt_recent) {
    $stmt_recent->execute();
    $res_recent = $stmt_recent->get_result();
    if ($res_recent) {
        while($row = $res_recent->fetch_assoc()) {
            $recent_guests[] = $row;
        }
        $res_recent->free();
    }
    $stmt_recent->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Disposisi Event | Ground Control Terminal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link rel="stylesheet" href="custom.css">
    <link rel="icon" href="assets/logo_resepsionis.png" type="image/png">
</head>
<body>
    
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">✈️ Ground Control Terminal</a>
            <span class="navbar-text text-white">| Tower Dispatch</span>
            <div class="ms-auto">
                <a href="index.php" class="btn btn-secondary btn-sm me-2">← Kembali</a>
            </div>
        </div>
    </nav>

    <main class="container my-5">
        <div class="text-center mb-5">
            <h1 class="text-info fw-bolder">📡 Tower Dispatch (Alur Disposisi Event)</h1>
            <p class="lead text-muted">Mencatat penerusan surat event ke GM dan Manajer terkait.</p>
        </div>

        <?php 
        if (!empty($success_message)) {
            echo '<div class="alert alert-success" role="alert">' . $success_message . '</div>';
        }
        if (!empty($error_message)) {
            echo '<div class="alert alert-danger" role="alert">' . $error_message . '</div>';
        }
        ?>

        <div class="card shadow mb-5">
            <div class="card-header bg-secondary text-white">
                <h4 class="mb-0">1. Catat Surat Event Baru ke GM</h4>
            </div>
            <div class="card-body">
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
                    <input type="hidden" name="action" value="add_memo">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="guest_id_fk" class="form-label">Tamu Pembawa Surat <span class="text-danger">*</span></label>
                            <select class="form-select" id="guest_id_fk" name="guest_id_fk" required>
                                <option value="">-- Pilih Tamu Terakhir --</option>
                                <?php foreach ($recent_guests as $guest) { ?>
                                    <option value="<?php echo $guest['guest_id']; ?>">
                                        <?php echo htmlspecialchars($guest['guest_full_name']) . ' (' . date('d/m H:i', strtotime($guest['date_time_recorded'])) . ')'; ?>
                                    </option>
                                <?php } ?>
                            </select>
                            <div class="form-text">Asumsi surat ini dibawa oleh tamu yang baru saja Cek In/Logistik.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="mail_subject" class="form-label">Perihal Surat Event <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="mail_subject" name="mail_subject" required>
                            <div class="form-text">Contoh: Permohonan Izin Kegiatan Seminar.</div>
                        </div>
                    </div>
                    <button class="btn btn-secondary mt-3 w-100" type="submit">📝 Kirim Surat ke GM (Status: GM Review)</button>
                </form>
            </div>
        </div>

        <!-- Unpicked Packages / Surat yang belum di-pickup -->
        <div class="card shadow mb-4">
            <div class="card-header bg-danger text-white">
                <h4 class="mb-0">Unpicked Packages / Surat (Belum Diambil)</h4>
            </div>
            <div class="card-body">
                <p class="small text-muted">Daftar surat/paket yang statusnya belum 'Picked Up'. Anda dapat menandai item sebagai diambil setelah pengambilan.</p>
                <table class="table table-sm table-striped">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Subjek</th>
                            <th>Dari Tamu</th>
                            <th>Tgl Diterima</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($unpicked_filtered)): ?>
                            <tr><td colspan="6" class="text-center">Semua paket/surat telah diambil atau belum memenuhi threshold umur.</td></tr>
                        <?php else: ?>
                            <?php foreach ($unpicked_filtered as $u): ?>
                                <tr>
                                    <td><?php echo $u['memo_id']; ?></td>
                                    <td><?php echo htmlspecialchars($u['mail_subject']); ?></td>
                                    <td><?php echo htmlspecialchars($u['sender_name']); ?></td>
                                    <td><?php echo date('d-M-Y', strtotime($u['date_received_gm'])); ?></td>
                                    <td><span class="badge bg-warning text-dark"><?php echo htmlspecialchars($u['memo_status']); ?></span></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="action" value="mark_picked">
                                            <input type="hidden" name="memo_id" value="<?php echo $u['memo_id']; ?>">
                                            <button class="btn btn-sm btn-success" type="submit">Mark Picked</button>
                                        </form>
                                        <form method="POST" class="d-inline ms-1">
                                            <input type="hidden" name="action" value="mark_not_picked">
                                            <input type="hidden" name="memo_id" value="<?php echo $u['memo_id']; ?>">
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">Mark Awaiting</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card shadow">
            <div class="card-header bg-info text-white">
                <h4 class="mb-0">2. Tracking Disposisi GM & Penerusan</h4>
            </div>
            <div class="card-body">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Subjek</th>
                            <th>Dari Tamu</th>
                            <th>Tgl GM Review</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($memos)): ?>
                            <tr>
                                <td colspan="6" class="text-center">Tidak ada surat event yang sedang dalam proses.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($memos as $memo): ?>
                                <tr>
                                    <td><?php echo $memo['memo_id']; ?></td>
                                    <td><?php echo htmlspecialchars($memo['mail_subject']); ?></td>
                                    <td><?php echo htmlspecialchars($memo['sender_name']); ?></td>
                                    <td><?php echo date('d-M-Y', strtotime($memo['date_received_gm'])); ?></td>
                                    <td>
                                        <span class="badge 
                                            <?php 
                                            if ($memo['memo_status'] == 'GM Review') echo 'bg-warning text-dark';
                                            else if ($memo['memo_status'] == 'Forwarded') echo 'bg-success';
                                            else if ($memo['memo_status'] == 'Picked Up') echo 'bg-secondary';
                                            else echo 'bg-primary';
                                            ?>">
                                            <?php echo $memo['memo_status']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($memo['memo_status'] == 'GM Review'): ?>
                                            <button type="button" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#dispositionModal" 
                                                    data-memo-id="<?php echo $memo['memo_id']; ?>"
                                                    data-mail-subject="<?php echo htmlspecialchars($memo['mail_subject']); ?>">
                                                Input Disposisi
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#detailModal"
                                                    data-manager-name="<?php echo htmlspecialchars($memo['manager_name']); ?>"
                                                    data-gm-disposition="<?php echo htmlspecialchars($memo['gm_disposition']); ?>">
                                                Detail
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($memo['memo_status'] != 'Picked Up'): ?>
                                            <form method="POST" class="d-inline ms-1">
                                                <input type="hidden" name="action" value="mark_picked">
                                                <input type="hidden" name="memo_id" value="<?php echo $memo['memo_id']; ?>">
                                                <button class="btn btn-sm btn-success" type="submit">Mark Picked</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" class="d-inline ms-1">
                                                <input type="hidden" name="action" value="mark_not_picked">
                                                <input type="hidden" name="memo_id" value="<?php echo $memo['memo_id']; ?>">
                                                <button class="btn btn-sm btn-outline-secondary" type="submit">Mark Awaiting</button>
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
    </main>

    <div class="modal fade" id="dispositionModal" tabindex="-1" aria-labelledby="dispositionModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
                    <div class="modal-header bg-info text-white">
                        <h5 class="modal-title" id="dispositionModalLabel">Disposisi Surat Event</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_disposition">
                        <input type="hidden" name="memo_id" id="modal_memo_id">
                        
                        <p class="mb-3">Subjek: <strong id="modal_mail_subject"></strong></p>

                        <div class="mb-3">
                            <label for="gm_disposition" class="form-label">Catatan/Disposisi dari Bapak GM <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="gm_disposition" name="gm_disposition" rows="3" required></textarea>
                            <div class="form-text">Contoh: "Disetujui, harap diteruskan ke Manajer Pemasaran untuk tindak lanjut."</div>
                        </div>

                        <div class="mb-3">
                            <label for="forwarded_to_manager_id_fk" class="form-label">Diteruskan ke Manajer <span class="text-danger">*</span></label>
                            <select class="form-select" id="forwarded_to_manager_id_fk" name="forwarded_to_manager_id_fk" required>
                                <option value="">-- Pilih Manajer Tujuan --</option>
                                <?php foreach ($host_employees as $host) { ?>
                                    <option value="<?php echo $host['host_id']; ?>"><?php echo htmlspecialchars($host['employee_name']); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-info">Simpan Disposisi & Teruskan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <div class="modal fade" id="detailModal" tabindex="-1" aria-labelledby="detailModalLabel" aria-hidden="true">
        </div>

    <footer class="bg-dark text-white text-center py-3 mt-5">
        <p class="m-0">&copy; 2025 Air Traffic Controller System | Powered by Bootstrap</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    
    <script>
        // expose current server-side role to client for role-sync checks
        window.currentRole = '<?php echo addslashes($_SESSION['user_role'] ?? 'guest'); ?>';
        // Script untuk mengisi data ke Modal Input Disposisi
        var dispositionModal = document.getElementById('dispositionModal');
        dispositionModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget; 
            var memoId = button.getAttribute('data-memo-id');
            var mailSubject = button.getAttribute('data-mail-subject');

            var modalMemoId = dispositionModal.querySelector('#modal_memo_id');
            var modalMailSubject = dispositionModal.querySelector('#modal_mail_subject');

            modalMemoId.value = memoId;
            modalMailSubject.textContent = mailSubject;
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