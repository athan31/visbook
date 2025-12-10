<?php
// Set headers FIRST before any output
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private');
header('Pragma: no-cache');
header('Expires: 0');
header('X-UA-Compatible: IE=edge');

session_start();

// Only allow admins to access dashboard. Non-admin users should use `option.php`.
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    $_SESSION['flash_message'] = 'Akses dashboard terbatas untuk administrator.';
    header('Location: option.php', true, 303);
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ATC Office Ground Control - Resepsionis System</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- NEW: Bootstrap Icons for .bi classes used in buttons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

    <link rel="stylesheet" href="custom.css">
    <link rel="icon" href="assets/logo_resepsionis.png" type="image/png">
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm sticky-top">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="index.php">✈️ Ground Control Terminal</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">📊 Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="laporan.php">📋 Flight Log</a>
                    </li>
                    <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="admin_panel.php"><i class="bi bi-gear"></i> Admin Panel</a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <a class="nav-link text-danger" href="logout.php"><i class="bi bi-door-left"></i> Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <main class="container-fluid py-5">
        <div class="container">
            <div class="text-center mb-5 pb-4">
                <h1 class="display-4 fw-bolder text-primary mb-3">✈️ Welcome to Ground Control</h1>
                <p class="lead text-muted fs-5">Kelola Kedatangan, Pertemuan, dan Pengiriman Logistik Kantor dengan Mudah</p>
            </div>
            
            <div class="row g-4">
                
                <div class="col-lg-4 col-md-6">
                    <div class="card card-hover arrival-card h-100">
                        <div class="card-body">
                            <div class="mb-3">
                                <span class="display-5">🛫</span>
                            </div>
                            <h2 class="card-title text-success">Kedatangan Tamu</h2>
                            <p class="card-text">Mencatat detail tamu, instansi, dan tujuan pertemuan dengan cepat dan akurat.</p>
                            <a href="guest_arrival.php" class="btn btn-success mt-4 w-100">
                                <i class="bi bi-arrow-right"></i> Mulai Cek In
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4 col-md-6">
                    <div class="card card-hover cargo-card h-100">
                        <div class="card-body">
                            <div class="mb-3">
                                <span class="display-5">📦</span>
                            </div>
                            <h2 class="card-title text-warning">Logistik Masuk</h2>
                            <p class="card-text">Mencatat surat, paket, atau dokumen yang diterima dan diteruskan ke karyawan.</p>
                            <a href="mail_log.php" class="btn btn-warning mt-4 w-100">
                                <i class="bi bi-arrow-right"></i> Input Kargo
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4 col-md-6">
                    <div class="card card-hover dispatch-card h-100">
                        <div class="card-body">
                            <div class="mb-3">
                                <span class="display-5">📡</span>
                            </div>
                            <h2 class="card-title text-info">Disposisi Event</h2>
                            <p class="card-text">Melacak surat event dari GM hingga Manajer terkait dengan transparansi penuh.</p>
                            <a href="memo_dispatch.php" class="btn btn-info mt-4 w-100">
                                <i class="bi bi-arrow-right"></i> Monitor Disposisi
                            </a>
                        </div>
                    </div>
                </div>
                
            </div>

            <?php if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin'): ?>
            <div class="row g-4 mt-4">
                <div class="col-lg-4 col-md-6">
                    <div class="card card-hover" style="border-left: 4px solid #f59e0b;">
                        <div class="card-body">
                            <div class="mb-3">
                                <span class="display-5">⚙️</span>
                            </div>
                            <h2 class="card-title" style="color: #f59e0b;">Admin Panel</h2>
                            <p class="card-text">Manajemen pengguna, tambah user baru, dan promosikan admin.</p>
                            <a href="admin_panel.php" class="btn btn-warning mt-4 w-100">
                                <i class="bi bi-gear"></i> Buka Admin Panel
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Admin panel moved to admin_panel.php -->

        </div>
    </main>

    <footer class="bg-dark text-white text-center py-4 mt-5">
        <div class="container">
            <p>&copy; 2025 <strong>Ground Control Terminal</strong> | ATC Office Reception System</p>
            <small class="text-muted">Powered by Bootstrap 5 & Premium Design</small>
        </div>
    </footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eBqQjJzZ+4sH6JpL6fG0S" crossorigin="anonymous"></script>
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