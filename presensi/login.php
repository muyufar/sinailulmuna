<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../helpers/app.php';

if (isset($_SESSION['user'])) {
    header('Location: /absensi/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = trim((string) ($_POST['password'] ?? ''));
    $stored = app_setting($pdo, 'presensi_password', '');
    $isValid = false;

    if ($stored !== '') {
        $info = password_get_info($stored);
        if ($info['algo'] !== 0) {
            $isValid = password_verify($password, $stored);
        } else {
            $isValid = $password === $stored;
            if ($isValid) {
                save_setting($pdo, 'presensi_password', password_hash($password, PASSWORD_DEFAULT));
            }
        }
    }

    if ($isValid) {
        $_SESSION['user'] = [
            'id' => 0,
            'nama' => 'Petugas Presensi',
            'username' => 'petugas_presensi',
            'role' => 'petugas_absensi',
        ];

        set_flash('success', 'Login petugas presensi berhasil.');
        header('Location: /absensi/dashboard.php');
        exit;
    }

    set_flash('error', 'Password presensi salah.');
    header('Location: /absensi/presensi/login.php');
    exit;
}

$pageTitle = 'Login Petugas Presensi';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h3 mb-3 text-center">Login Petugas Presensi</h1>
                <p class="text-muted text-center">Masuk hanya dengan password khusus presensi.</p>
                <form method="post">
                    <div class="mb-3">
                        <label class="form-label">Password Presensi</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-success w-100">Login</button>
                </form>
                <div class="mt-3 text-center">
                    <a href="/absensi/login.php" class="btn btn-outline-secondary btn-sm">Login Administrator / Pengurus</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php';
