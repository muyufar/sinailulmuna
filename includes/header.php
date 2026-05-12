<?php

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/app.php';
$currentUser = $_SESSION['user']['nama'] ?? 'Guest';
$currentRole = $_SESSION['user']['role'] ?? 'admin';
if (isset($_SESSION['user']) && (($_SESSION['user']['username'] ?? '') === 'admin') && !isset($_SESSION['user']['is_super_admin'])) {
    $_SESSION['user']['is_super_admin'] = 1;
}
$requestPath = $_SERVER['REQUEST_URI'] ?? '';
$menuItems = [
    '/absensi/dashboard.php' => 'Dashboard',
    '/absensi/santri/create.php' => 'Jati Diri Santri',
    '/absensi/santri/index.php' => 'Santri Aktif',
    '/absensi/presensi/scan.php' => 'Scan Presensi',
    '/absensi/jadwal/index.php' => 'Jadwal',
    '/absensi/perizinan/permohonan.php' => 'Permohonan Izin',
    '/absensi/perizinan/index.php' => 'Perizinan',
    '/absensi/pembimbing/index.php' => 'Data Pembimbing',
    '/absensi/pembimbing/perizinan.php' => 'Izin Pembimbing',
    '/absensi/rekap/santri_bagus.php' => 'Rekap Keaktifan Santri',
    '/absensi/rekap/index.php' => 'Rekap Presensi',
    '/absensi/poin/input.php' => 'Input Poin',
    '/absensi/poin/rekap.php' => 'Rekap Poin',
    '/absensi/poin/settings.php' => 'Setting Poin',
    '/absensi/rekap/izin_telat.php' => 'Rekap Telat',
    '/absensi/rekap/pembimbing.php' => 'Rekap Pembimbing',
    '/absensi/settings/index.php' => 'Settings',
    '/absensi/settings/admin.php' => 'Kelola Akses User',
];

$menuStructure = [
    ['type' => 'item', 'path' => '/absensi/dashboard.php'],
    ['type' => 'item', 'path' => '/absensi/santri/create.php'],
    ['type' => 'item', 'path' => '/absensi/santri/index.php'],
    ['type' => 'item', 'path' => '/absensi/presensi/scan.php'],
    ['type' => 'item', 'path' => '/absensi/jadwal/index.php'],
    ['type' => 'item', 'path' => '/absensi/perizinan/permohonan.php'],
    ['type' => 'item', 'path' => '/absensi/perizinan/index.php'],
    ['type' => 'group', 'id' => 'menu-grp-pembimbing', 'label' => 'Pembimbing', 'paths' => [
        '/absensi/pembimbing/index.php',
        '/absensi/pembimbing/perizinan.php',
    ]],
    ['type' => 'group', 'id' => 'menu-grp-poin', 'label' => 'Poin', 'paths' => [
        '/absensi/poin/input.php',
        '/absensi/poin/rekap.php',
        '/absensi/poin/settings.php',
    ]],
    ['type' => 'group', 'id' => 'menu-grp-rekap', 'label' => 'Rekap', 'paths' => [
        '/absensi/rekap/santri_bagus.php',
        '/absensi/rekap/index.php',
        '/absensi/rekap/izin_telat.php',
        '/absensi/rekap/pembimbing.php',
    ]],
    ['type' => 'item', 'path' => '/absensi/settings/index.php'],
    ['type' => 'item', 'path' => '/absensi/settings/admin.php'],
];
$permissionPathMap = [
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
if (isset($_SESSION['user']) && table_exists($pdo, 'users')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS is_super_admin TINYINT(1) NOT NULL DEFAULT 0");
}
if (isset($_SESSION['user']) && table_exists($pdo, 'users') && !table_exists($pdo, 'user_access_permissions')) {
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS user_access_permissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            permission_key VARCHAR(80) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_user_permission (user_id, permission_key),
            CONSTRAINT fk_user_access_permissions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ');
}
if (isset($_SESSION['user']) && !((int) ($_SESSION['user']['is_super_admin'] ?? 0) === 1) && table_exists($pdo, 'user_access_permissions')) {
    $userId = (int) ($_SESSION['user']['id'] ?? 0);
    $allowedPermissions = $pdo->prepare('SELECT permission_key FROM user_access_permissions WHERE user_id = :user_id');
    $allowedPermissions->execute(['user_id' => $userId]);
    $allowedKeys = array_map('strval', $allowedPermissions->fetchAll(PDO::FETCH_COLUMN));
    $allowedMap = array_flip($allowedKeys);

    $menuItems = array_filter(
        $menuItems,
        static function (string $label, string $path) use ($permissionPathMap, $allowedMap): bool {
            if (!isset($permissionPathMap[$path])) {
                return true;
            }
            return isset($allowedMap[$permissionPathMap[$path]]);
        },
        ARRAY_FILTER_USE_BOTH
    );

    foreach ($permissionPathMap as $path => $permissionKey) {
        if (str_contains($requestPath, $path) && !isset($allowedMap[$permissionKey])) {
            set_flash('error', 'Anda tidak memiliki akses ke fitur ini. Hubungi admin super.');
            $fallbackPath = '/absensi/dashboard.php';
            foreach ($permissionPathMap as $candidatePath => $candidatePermission) {
                if (isset($allowedMap[$candidatePermission])) {
                    $fallbackPath = $candidatePath;
                    break;
                }
            }
            header('Location: ' . $fallbackPath);
            exit;
        }
    }
}

if (isset($_SESSION['user']) && table_exists($pdo, 'jadwal_kegiatan')) {
    ensure_jadwal_kegiatan_tempat($pdo);
}
if (isset($_SESSION['user']) && table_exists($pdo, 'jadwal_kegiatan') && table_exists($pdo, 'kegiatan')) {
    sync_presence_for_active_schedules(
        $pdo,
        date('Y-m-d'),
        date('H:i:s'),
        (int) ($_SESSION['user']['id'] ?? 1)
    );
}
if (isset($_SESSION['user'])) {
    ensure_point_tables($pdo);
    sync_points_from_presensi($pdo, (int) ($_SESSION['user']['id'] ?? 1));
    trigger_auto_wa_notifications($pdo);
}

if (!function_exists('render_app_menu')) {
    function render_app_menu(array $structure, array $items, string $requestPath, string $idSuffix = ''): void
    {
        foreach ($structure as $node) {
            $type = (string) ($node['type'] ?? 'item');
            if ($type === 'item') {
                $path = (string) ($node['path'] ?? '');
                if ($path === '' || !array_key_exists($path, $items)) {
                    continue;
                }
                $active = str_contains($requestPath, $path);
                echo '<a class="app-menu-link ' . ($active ? 'active' : '') . '" href="' . htmlspecialchars($path) . '">'
                    . htmlspecialchars((string) $items[$path])
                    . '</a>';
                continue;
            }
            if ($type === 'group') {
                $children = array_values(array_filter(
                    (array) ($node['paths'] ?? []),
                    static fn(string $p): bool => array_key_exists($p, $items)
                ));
                if (!$children) {
                    continue;
                }
                $hasActive = false;
                foreach ($children as $cp) {
                    if (str_contains($requestPath, $cp)) {
                        $hasActive = true;
                        break;
                    }
                }
                $cid = htmlspecialchars((string) ($node['id'] ?? 'menu-grp')) . htmlspecialchars($idSuffix);
                $expanded = $hasActive ? 'true' : 'false';
                $show = $hasActive ? 'show' : '';
                $label = htmlspecialchars((string) ($node['label'] ?? 'Group'));
                echo '<button class="app-menu-link app-menu-group-toggle ' . ($hasActive ? 'has-active' : '') . '" type="button" data-bs-toggle="collapse" data-bs-target="#' . $cid . '" aria-expanded="' . $expanded . '">'
                    . '<span class="app-menu-group-label">' . $label . '</span>'
                    . '<span class="app-menu-caret" aria-hidden="true">&#9662;</span>'
                    . '</button>';
                echo '<div class="collapse app-menu-group ' . $show . '" id="' . $cid . '">';
                foreach ($children as $cp) {
                    $active = str_contains($requestPath, $cp);
                    echo '<a class="app-menu-link app-menu-sublink ' . ($active ? 'active' : '') . '" href="' . htmlspecialchars($cp) . '">'
                        . htmlspecialchars((string) $items[$cp])
                        . '</a>';
                }
                echo '</div>';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Manajemen Santri') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/absensi/assets/css/app.css" rel="stylesheet">
    <script>
        (function () {
            const saved = localStorage.getItem('theme-mode');
            const mode = saved === 'dark' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', mode);
        })();
    </script>
</head>
<body>
<nav class="navbar navbar-dark app-topbar mb-3">
    <div class="container-fluid px-3 px-md-4">
        <div class="app-topbar-left">
            <button class="btn btn-light btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Buka menu">
                <span class="app-topbar-icon" aria-hidden="true">&#9776;</span>
                <span class="d-none d-sm-inline ms-1">Menu</span>
            </button>
            <button class="btn btn-outline-light btn-sm d-none d-lg-inline-flex" type="button" id="sidebar-toggle-btn" aria-label="Toggle sidebar">
                <span class="app-topbar-icon" aria-hidden="true">&#9776;</span>
                <span class="ms-2">Sembunyikan Menu</span>
            </button>
            <span class="app-topbar-title d-none d-md-inline-flex"><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></span>
        </div>
        <div class="app-topbar-right">
            <span class="app-topbar-user d-none d-sm-inline-flex" title="<?= htmlspecialchars($currentUser) ?>"><?= htmlspecialchars($currentUser) ?></span>
            <?php if (isset($_SESSION['user'])): ?>
                <a class="btn btn-sm btn-outline-light" href="/absensi/logout.php">Keluar</a>
            <?php endif; ?>
        </div>
    </div>
</nav>
<div class="app-shell px-2 px-md-3 pb-5" id="app-shell">
    <aside class="app-sidebar d-none d-lg-block">
        <div class="app-sidebar-inner">
            <?php render_app_menu($menuStructure, $menuItems, $requestPath, '-d'); ?>
        </div>
    </aside>
    <div class="offcanvas offcanvas-start" tabindex="-1" id="mobileSidebar">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title">Menu Aplikasi</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body">
            <div class="d-grid gap-1 app-sidebar-mobile">
                <?php render_app_menu($menuStructure, $menuItems, $requestPath, '-m'); ?>
            </div>
        </div>
    </div>
    <main class="app-content app-main">
    <?php if ($success = get_flash('success')): ?>
        <div class="alert alert-success app-flash mb-3" role="alert"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error = get_flash('error')): ?>
        <div class="alert alert-danger app-flash mb-3" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <script>
        (function () {
            const shell = document.getElementById('app-shell');
            const btn = document.getElementById('sidebar-toggle-btn');
            if (!shell || !btn) return;
            const key = 'sidebar-collapsed';
            const saved = localStorage.getItem(key);
            if (saved === '1') {
                shell.classList.add('sidebar-collapsed');
                btn.lastElementChild && (btn.lastElementChild.textContent = 'Tampilkan Menu');
            }
            btn.addEventListener('click', function () {
                shell.classList.toggle('sidebar-collapsed');
                const collapsed = shell.classList.contains('sidebar-collapsed');
                localStorage.setItem(key, collapsed ? '1' : '0');
                if (btn.lastElementChild) {
                    btn.lastElementChild.textContent = collapsed ? 'Tampilkan Menu' : 'Sembunyikan Menu';
                }
            });
        })();
    </script>
