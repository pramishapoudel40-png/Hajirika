<?php
/**
 * Root Index Entrypoint
 * College Attendance Management System
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    $role = $_SESSION['role'] ?? '';
    if ($role === 'admin') {
        header("Location: " . BASE_URL . "admin/dashboard.php");
        exit;
    } elseif ($role === 'teacher') {
        header("Location: " . BASE_URL . "teacher/dashboard.php");
        exit;
    } elseif ($role === 'student') {
        header("Location: " . BASE_URL . "student/dashboard.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home - <?= APP_NAME ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>" rel="stylesheet">
</head>
<body class="home-page">
    <nav class="home-navbar navbar navbar-expand-lg">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="<?= BASE_URL ?>">
                <span class="brand-icon"><i class="bi bi-mortarboard-fill"></i></span>
                <span>Hajirika</span>
            </a>
            <a class="btn btn-primary ms-auto px-4" href="<?= BASE_URL ?>login.php">
                <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
            </a>
        </div>
    </nav>

    <main>
        <section class="home-hero">
            <div class="container">
                <div class="row align-items-center g-5">
                    <div class="col-lg-7">
                        <div class="home-hero-content">
                            <span class="hero-eyebrow">
                                <i class="bi bi-shield-check me-1"></i> Smart college attendance
                            </span>
                            <h1 class="hero-title">Manage attendance with clarity and confidence.</h1>
                            <p class="hero-text">
                                Hajirika brings students, teachers, and administrators together in one simple platform for attendance, reports, exam results, and academic logbooks.
                            </p>
                            <div class="home-highlights" aria-label="Platform features">
                                <div class="home-highlight">
                                    <span class="highlight-icon"><i class="bi bi-check2-square"></i></span>
                                    <span>Attendance records</span>
                                </div>
                                <div class="home-highlight">
                                    <span class="highlight-icon"><i class="bi bi-bar-chart-line"></i></span>
                                    <span>Academic reports</span>
                                </div>
                                <div class="home-highlight">
                                    <span class="highlight-icon"><i class="bi bi-people"></i></span>
                                    <span>Role-based portals</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="home-visual">
                            <img
                                class="home-laptop-image"
                                src="<?= BASE_URL ?>assets/images/attendance-laptop.svg"
                                alt="Laptop displaying an attendance management dashboard"
                                width="720"
                                height="560"
                            >
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="home-footer">
        <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <span>&copy; <?= date('Y') ?> <strong>Hajirika</strong>. All rights reserved.</span>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
