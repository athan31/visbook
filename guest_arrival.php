<?php
// Set headers FIRST before any output
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('Expires: 0');
header('X-UA-Compatible: IE=edge');

// 1. Sertakan file koneksi database
session_start();
require_once __DIR__ . '/db_connect.php';

// NEW: use consistent session keys across app
$current_user_role = $_SESSION['user_role'] ?? 'guest';
$current_username = $_SESSION['username'] ?? null;

// Detect whether Guests table has a 'meeting_time' column so we can save it if present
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

// 2. Logika PHP untuk Memproses Formulir (hanya untuk guest check-in)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Ambil data dari formulir dan bersihkan menggunakan filter dan escaping
    $guest_full_name = trim(filter_input(INPUT_POST, 'guest_full_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $guest_company = trim(filter_input(INPUT_POST, 'guest_company', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $guest_phone_number = trim(filter_input(INPUT_POST, 'guest_phone_number', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $document_number = trim(filter_input(INPUT_POST, 'document_number', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $visit_purpose = trim(filter_input(INPUT_POST, 'visit_purpose', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $host_id_fk = filter_input(INPUT_POST, 'host_id_fk', FILTER_SANITIZE_NUMBER_INT);
    $meeting_time = trim(filter_input(INPUT_POST, 'meeting_time', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $meeting_purpose = trim(filter_input(INPUT_POST, 'meeting_purpose', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    $is_appointment = isset($_POST['is_appointment']) ? 1 : 0;
    $is_mail_only = isset($_POST['is_mail_only']) ? 1 : 0;

    // Normalize host param early so we can check "busy" state safely
    $host_param = ($host_id_fk === null || $host_id_fk === '') ? null : (int)$host_id_fk;

    // **NEW**: Status respon awal selalu 'Pending' saat Cek In
    $host_response_status = 'Pending';

    // Waktu pencatatan saat ini
    $date_time_recorded = date('Y-m-d H:i:s');

    // Placeholder signature path (implement upload/canvas later)
    $signature_path = 'placeholder_signature_' . time() . '.png';

    // Before saving, check if selected host is currently busy
    if ($host_param !== null) {
        try {
            $busyCheck = $conn->prepare("SELECT COUNT(*) AS cnt FROM Guests WHERE host_id_fk = ? AND status = 'In'");
            $busyCheck->bind_param('i', $host_param);
            $busyCheck->execute();
            $resBusy = $busyCheck->get_result();
            if ($resBusy && $rowBusy = $resBusy->fetch_assoc()) {
                $busyCount = (int)($rowBusy['cnt'] ?? 0);
                if ($busyCount > 0) {
                    $error_message = '❌ Pilihan karyawan tersebut saat ini sedang ada pertemuan. Silakan pilih karyawan lain.';
                    // Skip inserting by forcing host_param to null
                    $host_param = null;
                }
            }
            $busyCheck->close();
        } catch (Exception $e) {
            error_log('Busy check failed: ' . $e->getMessage());
        }
    }

    // Gunakan prepared statement untuk menyimpan data
    // If DB doesn't support meeting_time, store the selected meeting datetime as a fallback
    if (!$supports_meeting_time && !empty($meeting_time)) {
        // Append selected datetime to meeting_purpose so it's not lost
        $meeting_purpose = trim("[WAKTU: $meeting_time] " . ($meeting_purpose ?? ''));
        // Clear meeting_time to avoid using it in the INSERT SQL branch that expects the column
        $meeting_time = null;
    }

    if ($supports_meeting_time && !empty($meeting_time)) {
        $sql = "INSERT INTO Guests (date_time_recorded, guest_full_name, guest_company, guest_phone_number, document_number, visit_purpose, signature_path, host_id_fk, host_response_status, meeting_time, meeting_purpose, is_appointment, is_mail_only, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    } else {
        $sql = "INSERT INTO Guests (date_time_recorded, guest_full_name, guest_company, guest_phone_number, document_number, visit_purpose, signature_path, host_id_fk, host_response_status, meeting_purpose, is_appointment, is_mail_only, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    }
    try {
        $stmt = $conn->prepare($sql);

        // Siapkan nilai yang akan di-bind
        $meeting_param = ($meeting_purpose === null || $meeting_purpose === '') ? null : $meeting_purpose;
        $status = 'In';

        // Karena beberapa DB drivers tidak langsung menerima NULL via bind_param untuk nullable integer,
        // kita akan bind semuanya sebagai string dan letakkan NULL secara eksplisit jika diperlukan.
        if ($supports_meeting_time && !empty($meeting_time)) {
            $bind_values = [
                $date_time_recorded,
                $guest_full_name,
                $guest_company,
                $guest_phone_number,
                $document_number,
                $visit_purpose,
                $signature_path,
                $host_param,
                $host_response_status,
                $meeting_time,
                $meeting_param,
                $is_appointment,
                $is_mail_only,
                $status
            ];
        } else {
            $bind_values = [
                $date_time_recorded,
                $guest_full_name,
                $guest_company,
                $guest_phone_number,
                $document_number,
                $visit_purpose,
                $signature_path,
                $host_param,
                $host_response_status,
                $meeting_param,
                $is_appointment,
                $is_mail_only,
                $status
            ];
        }

        // Bind parameters dynamically (treat most as strings; DB will convert types as needed)
        $types = '';
        foreach ($bind_values as $v) {
            $types .= is_int($v) ? 'i' : 's';
        }

        // Prepare argument list for bind_param
        $stmt_params = array_merge([$types], $bind_values);

        // bind_param requires references
        $tmp = [];
        foreach ($stmt_params as $key => $value) {
            $tmp[$key] = &$stmt_params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $tmp);

        $executed = $stmt->execute();
        if ($executed) {
            $safe_name = htmlspecialchars($guest_full_name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $success_message = "✅ Data tamu $safe_name berhasil dicatat. Status Pertemuan: PENDING.";
            // If this entry is mail-only (courier package), record it in MailEventMemo so it appears in memo_dispatch unpicked list
            if ($is_mail_only) {
                try {
                    $new_guest_id = $conn->insert_id;
                    $mail_subject = $visit_purpose ?: 'Paket/Surat dari ' . $guest_full_name;
                    $date_received = date('Y-m-d');
                    $stmt_mail = $conn->prepare("INSERT INTO MailEventMemo (guest_id_fk, mail_subject, date_received_gm, memo_status) VALUES (?, ?, ?, 'Awaiting Pickup')");
                    if ($stmt_mail) {
                        $stmt_mail->bind_param('iss', $new_guest_id, $mail_subject, $date_received);
                        $stmt_mail->execute();
                        $stmt_mail->close();
                    }
                } catch (Exception $e) {
                    error_log('Failed to create MailEventMemo for mail-only guest: ' . $e->getMessage());
                }
            }
        } else {
            error_log('Insert Guests failed: ' . $stmt->error);
            $error_message = '❌ Gagal menyimpan data. Silakan coba lagi.';
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log('Database error on insert: ' . $e->getMessage());
        $error_message = '❌ Terjadi kesalahan saat menyimpan data. Hubungi administrator.';
    }
}

// 3. Ambil data Host Employees untuk dropdown
$host_employees = [];
$busy_hosts = [];
try {
    $stmt_hosts = $conn->prepare("SELECT host_id, employee_name FROM HostEmployees ORDER BY employee_name");
    if ($stmt_hosts) {
        $stmt_hosts->execute();
        $res_hosts = $stmt_hosts->get_result();
        if ($res_hosts) {
            while ($row = $res_hosts->fetch_assoc()) {
                $host_employees[] = $row;
            }
            $res_hosts->free();
        }
        $stmt_hosts->close();
    }

    // Cari host yang sedang ada pertemuan (status = 'In') sehingga tidak bisa dipilih
    $stmt_busy = $conn->prepare("SELECT DISTINCT host_id_fk FROM Guests WHERE host_id_fk IS NOT NULL AND status = 'In'");
    if ($stmt_busy) {
        $stmt_busy->execute();
        $res_busy = $stmt_busy->get_result();
        if ($res_busy) {
            while ($r = $res_busy->fetch_assoc()) {
                $busy_hosts[] = (int)$r['host_id_fk'];
            }
            $res_busy->free();
        }
        $stmt_busy->close();
    }
} catch (Exception $e) {
    error_log('Failed to fetch host employees or busy hosts: ' . $e->getMessage());
}

// --- NEW: If admin, fetch users for admin panel (if table exists) ---
$users_list = [];
if ($current_user_role === 'admin') {
    try {
        $stmt_users = $conn->prepare("SELECT user_id, username, user_role FROM Users ORDER BY username");
        if ($stmt_users) {
            $stmt_users->execute();
            $res_users = $stmt_users->get_result();
            if ($res_users) {
                while ($u = $res_users->fetch_assoc()) {
                    $users_list[] = $u;
                }
                $res_users->free();
            }
            $stmt_users->close();
        }
    } catch (Exception $e) {
        // table might not exist yet; that's fine — admin can create users via the form
        error_log('Users fetch failed (table may not exist): ' . $e->getMessage());
    }
}

// Also fetch host employees for admin panel management listing
$host_list_for_admin = [];
if ($current_user_role === 'admin') {
    try {
        $stmt_hlist = $conn->prepare("SELECT host_id, employee_name FROM HostEmployees ORDER BY employee_name");
        if ($stmt_hlist) {
            $stmt_hlist->execute();
            $res_hlist = $stmt_hlist->get_result();
            if ($res_hlist) {
                while ($h = $res_hlist->fetch_assoc()) {
                    $host_list_for_admin[] = $h;
                }
                $res_hlist->free();
            }
            $stmt_hlist->close();
        }
    } catch (Exception $e) {
        error_log('Host list fetch failed: ' . $e->getMessage());
    }
}

// 4. Tutup koneksi setelah selesai mengambil data
$conn->close();
// Flash message from redirects (if any)
$info_message = '';
if (!empty($_SESSION['flash_message'])) {
    $info_message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=5.0, user-scalable=yes">
    <meta name="theme-color" content="#0f6fb4">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Cek In Tamu | Ground Control Terminal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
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
            <a class="navbar-brand fw-bold" href="index.php">✈️ Ground Control Terminal</a>
            <span class="navbar-text text-white">| Flight Arrival</span>
            <div class="ms-auto">
                <a href="index.php" class="btn btn-secondary btn-sm me-2">← Kembali</a>
            </div>
        </div>
    </nav>

    <main class="container my-5">
        <div class="card shadow-lg">
            <div class="card-header bg-success text-white">
                <h2 class="mb-0">🛫 Formulir Cek In Tamu</h2>
                <p class="mb-0">Mohon isi semua detail kunjungan dengan akurat.</p>
            </div>
            <div class="card-body">

                <?php
                // Tampilkan pesan info/sukses/error setelah submit
                if (!empty($info_message)) {
                    echo '<div class="alert alert-info" role="alert">' . $info_message . '</div>';
                }
                if (isset($success_message) && $success_message !== '') {
                    echo '<div class="alert alert-success" role="alert">' . $success_message . '</div>';
                }
                if (isset($error_message) && $error_message !== '') {
                    echo '<div class="alert alert-danger" role="alert">' . $error_message . '</div>';
                }
                ?>

                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">

                    <div class="mb-4">
                        <label class="form-label text-muted">TANGGAL & JAM Pencatatan</label>
                        <p class="form-control-plaintext fw-bold" id="current_datetime">--:--</p>
                    </div>

                    <h4 class="mb-3 text-primary">Data Tamu</h4>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="guest_full_name" class="form-label">NAMA LENGKAP <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="guest_full_name" name="guest_full_name" required>
                        </div>
                        <div class="col-md-6">
                            <label for="guest_company" class="form-label">INSTANSI / ASAL <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="guest_company" name="guest_company" required>
                        </div>
                        <div class="col-md-6">
                            <label for="guest_phone_number" class="form-label">NO HANDPHONE <span class="text-danger">*</span></label>
                            <input type="tel" class="form-control" id="guest_phone_number" name="guest_phone_number" required>
                        </div>
                        <div class="col-md-6">
                            <label for="document_number" class="form-label">NO DOKUMEN (KTP/SIM/Lainnya) <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="document_number" name="document_number" required>
                        </div>
                        <div class="col-12">
                            <label for="visit_purpose" class="form-label">KEPERLUAN UMUM <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="visit_purpose" name="visit_purpose" rows="2" required></textarea>
                        </div>
                    </div>

                    <hr class="my-4">
                    
                    <h4 class="mb-3 text-primary">Detail Pertemuan</h4>

                    <div class="form-check form-check-inline mb-3">
                        <input class="form-check-input" type="checkbox" id="is_mail_only" name="is_mail_only" value="1">
                        <label class="form-check-label" for="is_mail_only">Hanya Menitip Surat/Dokumen</label>
                    </div>
                    
                    <div id="meeting_details">
                        <div class="row g-3">
                            <div class="col-md-6">
                                    <label for="host_id_fk" class="form-label">BERTEMU KE SIAPA? <span class="text-danger meeting-required">*</span></label>
                                    <select class="form-select" id="host_id_fk" name="host_id_fk">
                                        <option value="">-- Pilih Karyawan --</option>
                                        <?php foreach ($host_employees as $host) {
                                            $isBusy = in_array((int)$host['host_id'], $busy_hosts, true);
                                        ?>
                                            <option value="<?php echo $host['host_id']; ?>" <?php echo $isBusy ? 'disabled class="text-muted"' : ''; ?>><?php echo htmlspecialchars($host['employee_name']); ?><?php echo $isBusy ? ' (Sedang Meeting)' : ''; ?></option>
                                        <?php } ?>
                                    </select>

                                    <!-- NEW: Explanation why some hosts are disabled -->
                                    <div class="form-text text-muted">
                                        Jika karyawan muncul sebagai "Sedang Meeting" maka pilihan dinonaktifkan — sistem mendeteksi entri tamu dengan status 'In' untuk karyawan tersebut. Untuk membebaskan karyawan, ubah status entri tamu di menu laporan atau hubungi admin.
                                    </div>
                            </div>
                            <div class="col-md-6">
                                <label for="meeting_purpose" class="form-label">KEPERLUAN DETAIL PERTEMUAN <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="meeting_purpose" name="meeting_purpose">
                            </div>
                                    <div class="col-12">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="is_appointment" name="is_appointment">
                                            <label class="form-check-label" for="is_appointment">SUDAH JANJI / MEMILIKI APPOINTMENT?</label>
                                        </div>
                                    </div>
                        </div>
                    </div>
                    
                    <hr class="my-4">
                    

                    <button class="btn btn-success btn-lg w-100" type="submit">📝 Finalisasi Cek In & Simpan Data</button>
                    
                </form>

            </div>
        </div>
    </main>

    <footer class="bg-dark text-white text-center py-3 mt-5">
        <p class="m-0">&copy; 2025 Air Traffic Controller System | Powered by Bootstrap</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eBqQjJzZ+4sH6JpL6fG0S" crossorigin="anonymous"></script>
    
    <script>
        // Script Kustom untuk Interaksi Formulir (Ditambahkan penanda required)
        document.getElementById('is_mail_only').addEventListener('change', function() {
            var meetingDetails = document.getElementById('meeting_details');
            var requiredIndicators = document.querySelectorAll('.meeting-required');

            if (this.checked) {
                meetingDetails.style.display = 'none';
                document.getElementById('host_id_fk').removeAttribute('required');
                document.getElementById('meeting_purpose').removeAttribute('required');
                document.getElementById('meeting_time') && document.getElementById('meeting_time').removeAttribute('required');
                requiredIndicators.forEach(el => el.style.display = 'none');
            } else {
                meetingDetails.style.display = 'block';
                document.getElementById('host_id_fk').setAttribute('required', true);
                document.getElementById('meeting_purpose').setAttribute('required', true);
                document.getElementById('meeting_time') && document.getElementById('meeting_time').setAttribute('required', true);
                requiredIndicators.forEach(el => el.style.display = 'inline');
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            // Terapkan required default hanya jika mail_only tidak dicentang
            if (!document.getElementById('is_mail_only').checked) {
                document.getElementById('host_id_fk').setAttribute('required', true);
                document.getElementById('meeting_purpose').setAttribute('required', true);
                document.getElementById('meeting_time') && document.getElementById('meeting_time').setAttribute('required', true);
            }

            // Realtime clock display
            function pad(n){return n<10?'0'+n:n}
            function updateClock(){
                var el = document.getElementById('current_datetime');
                if(!el) return;
                var now = new Date();
                var d = pad(now.getDate()) + '-' + pad(now.getMonth()+1) + '-' + now.getFullYear();
                var t = pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
                el.textContent = d + ' ' + t;
            }
            updateClock();
            setInterval(updateClock, 1000);

            // Set minimum allowed meeting_time to current datetime (prevent past scheduling)
            var mtInput = document.getElementById('meeting_time');
            if (mtInput) {
                var now = new Date();
                var yyyy = now.getFullYear();
                var mm = String(now.getMonth() + 1).padStart(2, '0');
                var dd = String(now.getDate()).padStart(2, '0');
                var hh = String(now.getHours()).padStart(2, '0');
                var min = String(now.getMinutes()).padStart(2, '0');
                mtInput.min = yyyy + '-' + mm + '-' + dd + 'T' + hh + ':' + min;
            }

            // +1 hour button behavior
            var addHourBtn = document.getElementById('add_hour_btn');
            if (addHourBtn) {
                addHourBtn.addEventListener('click', function() {
                    var mt = document.getElementById('meeting_time');
                    if (!mt) return;
                    var now = new Date();
                    now.setHours(now.getHours() + 1);
                    // format to yyyy-MM-ddTHH:mm for datetime-local
                    var yyyy = now.getFullYear();
                    var mm = String(now.getMonth() + 1).padStart(2, '0');
                    var dd = String(now.getDate()).padStart(2, '0');
                    var hh = String(now.getHours()).padStart(2, '0');
                    var min = String(now.getMinutes()).padStart(2, '0');
                    mt.value = yyyy + '-' + mm + '-' + dd + 'T' + hh + ':' + min;
                });
            }
        });
    </script>
    <script src="js/navbar.js"></script>

</body>
</html>