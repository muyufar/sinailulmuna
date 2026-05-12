<?php

require_once __DIR__ . '/../config/session.php';

function is_logged_in(): bool
{
    return isset($_SESSION['user']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Silakan login terlebih dahulu.');
        header('Location: /absensi/login.php');
        exit;
    }
}

function require_roles(array $roles): void
{
    require_login();
    if (is_super_admin()) {
        return;
    }

    $role = (string) ($_SESSION['user']['role'] ?? 'admin');
    $permissionKey = permission_key_for_request((string) ($_SERVER['REQUEST_URI'] ?? ''));
    if ($permissionKey !== null) {
        if (!user_has_current_page_permission()) {
            set_flash('error', 'Anda tidak memiliki akses ke halaman ini.');
            header('Location: /absensi/dashboard.php');
            exit;
        }
        return;
    }

    if (!in_array($role, $roles, true)) {
        set_flash('error', 'Anda tidak memiliki akses ke halaman ini.');
        header('Location: /absensi/dashboard.php');
        exit;
    }
}

function is_super_admin(): bool
{
    return (int) ($_SESSION['user']['is_super_admin'] ?? 0) === 1;
}

function require_super_admin(): void
{
    require_login();
    if (!is_super_admin()) {
        set_flash('error', 'Fitur ini hanya untuk admin super.');
        header('Location: /absensi/dashboard.php');
        exit;
    }
}

function permission_key_for_request(string $requestPath): ?string
{
    $pathMap = [
        '/absensi/dashboard.php' => 'dashboard',
        '/absensi/santri/index.php' => 'santri_index',
        '/absensi/santri/create.php' => 'santri_create',
        '/absensi/santri/import.php' => 'santri_import',
        '/absensi/presensi/scan.php' => 'presensi_scan',
        '/absensi/jadwal/index.php' => 'jadwal',
        '/absensi/perizinan/index.php' => 'perizinan',
        '/absensi/perizinan/kembali.php' => 'perizinan_scan',
        '/absensi/perizinan/permohonan.php' => 'perizinan_permohonan',
        '/absensi/pembimbing/index.php' => 'pembimbing',
        '/absensi/pembimbing/presensi.php' => 'presensi_scan',
        '/absensi/pembimbing/perizinan.php' => 'pembimbing_perizinan',
        '/absensi/rekap/santri_bagus.php' => 'rekap_keaktifan',
        '/absensi/rekap/index.php' => 'rekap',
        '/absensi/rekap/izin_telat.php' => 'rekap_telat',
        '/absensi/rekap/pembimbing.php' => 'rekap_pembimbing',
        '/absensi/poin/input.php' => 'poin_input',
        '/absensi/poin/rekap.php' => 'poin_rekap',
        '/absensi/poin/settings.php' => 'poin_settings',
        '/absensi/settings/index.php' => 'settings_umum',
        '/absensi/settings/admin.php' => 'settings_admin',
    ];

    foreach ($pathMap as $path => $permissionKey) {
        if (str_contains($requestPath, $path)) {
            return $permissionKey;
        }
    }

    return null;
}

function user_has_current_page_permission(): bool
{
    if (is_super_admin()) {
        return true;
    }

    $permissionKey = permission_key_for_request((string) ($_SERVER['REQUEST_URI'] ?? ''));
    if ($permissionKey === null) {
        return false;
    }

    $userId = (int) ($_SESSION['user']['id'] ?? 0);
    if ($userId <= 0) {
        return false;
    }

    global $pdo;
    if (!$pdo instanceof PDO) {
        return false;
    }

    try {
        $stmt = $pdo->prepare('SELECT 1 FROM user_access_permissions WHERE user_id = :user_id AND permission_key = :permission_key LIMIT 1');
        $stmt->execute([
            'user_id' => $userId,
            'permission_key' => $permissionKey,
        ]);

        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function user_can_access_permission_key(string $permissionKey): bool
{
    if (is_super_admin()) {
        return true;
    }
    $userId = (int) ($_SESSION['user']['id'] ?? 0);
    if ($userId <= 0 || $permissionKey === '') {
        return false;
    }
    global $pdo;
    if (!$pdo instanceof PDO) {
        return false;
    }
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM user_access_permissions WHERE user_id = :user_id AND permission_key = :permission_key LIMIT 1');
        $stmt->execute([
            'user_id' => $userId,
            'permission_key' => $permissionKey,
        ]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}
