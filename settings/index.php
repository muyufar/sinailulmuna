<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';

require_roles(['admin', 'pengurus']);
$waTestResult = null;

if (!table_exists($pdo, 'app_settings')) {
    set_flash('error', 'Tabel app_settings belum ada. Jalankan schema_presensi.sql di phpMyAdmin.');
    header('Location: /absensi/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? 'save_settings'));
    if ($action === 'test_wa') {
        $testTarget = trim((string) ($_POST['wa_test_target'] ?? ''));
        $testMessage = trim((string) ($_POST['wa_test_message'] ?? 'Tes WA dari aplikasi manajement_santri.'));
        $override = [
            'endpoint' => trim((string) ($_POST['wa_gateway_url'] ?? app_setting($pdo, 'wa_gateway_url', ''))),
            'token' => trim((string) ($_POST['wa_gateway_token'] ?? app_setting($pdo, 'wa_gateway_token', ''))),
            'sender' => trim((string) ($_POST['wa_sender'] ?? app_setting($pdo, 'wa_sender', ''))),
        ];
        $waTestResult = send_wa_message_with_result($pdo, $testTarget, $testMessage, $override);
    }

    if ($action === 'save_settings') {
    $fields = [
        'nama_ponpes',
        'jenis_pendidikan',
        'alamat_ponpes',
        'nama_pengasuh',
        'wa_gateway_url',
        'wa_gateway_token',
        'wa_sender',
        'wa_pengurus',
        'jam_kirim_wa_auto',
        'batas_alpa_notif',
        'batas_telat_menit',
        'kategori_baik_max',
        'kategori_sedang_max',
    ];

    foreach ($fields as $field) {
        save_setting($pdo, $field, trim((string) ($_POST[$field] ?? '')));
    }

    if (trim((string) ($_POST['presensi_password'] ?? '')) !== '') {
        save_setting($pdo, 'presensi_password', password_hash(trim((string) $_POST['presensi_password']), PASSWORD_DEFAULT));
    }

    if (isset($_FILES['logo_file']) && is_array($_FILES['logo_file']) && (int) $_FILES['logo_file']['error'] === UPLOAD_ERR_OK) {
        $tmpFile = (string) $_FILES['logo_file']['tmp_name'];
        $originalName = (string) $_FILES['logo_file']['name'];
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];

        if (in_array($extension, $allowed, true)) {
            $targetDir = __DIR__ . '/../uploads/logos';
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0777, true);
            }

            $safeName = 'logo-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
            $targetPath = $targetDir . '/' . $safeName;

            if (move_uploaded_file($tmpFile, $targetPath)) {
                save_setting($pdo, 'logo_path', 'uploads/logos/' . $safeName);
            }
        } else {
            set_flash('error', 'Format logo tidak didukung. Gunakan JPG, PNG, atau WEBP.');
            header('Location: /absensi/settings/index.php');
            exit;
        }
    }

    set_flash('success', 'Pengaturan berhasil disimpan.');
    header('Location: /absensi/settings/index.php');
    exit;
    }
}

$values = [];
foreach ([
    'nama_ponpes',
    'jenis_pendidikan',
    'alamat_ponpes',
    'nama_pengasuh',
    'logo_path',
    'wa_gateway_url',
    'wa_gateway_token',
    'wa_sender',
    'wa_pengurus',
    'jam_kirim_wa_auto',
    'batas_alpa_notif',
    'batas_telat_menit',
    'kategori_baik_max',
    'kategori_sedang_max',
] as $key) {
    $values[$key] = app_setting($pdo, $key, '');
}
$waConfigured = trim((string) ($values['wa_gateway_token'] ?? '')) !== '';
$logoConfigured = trim((string) ($values['logo_path'] ?? '')) !== '';
$pengurusWaCount = 0;
if (trim((string) ($values['wa_pengurus'] ?? '')) !== '') {
    $pengurusWaCount = count(preg_split('/[\s,;]+/', (string) $values['wa_pengurus'], -1, PREG_SPLIT_NO_EMPTY) ?: []);
}

$pageTitle = 'Settings Aplikasi';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1">Modul Pengaturan</p>
    <h1 class="h4 mb-1">Pengaturan pondok &amp; WA gateway</h1>
    <p class="text-muted mb-0">Atur identitas pondok, notifikasi WA, tampilan, dan parameter sistem utama.</p>
</div>

<div class="card shadow-sm mb-3" id="theme-settings-card">
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h2 class="h5 mb-1">Mode tampilan</h2>
                <p class="small text-muted mb-0">Pilih antara mode terang atau gelap. Pilihan ini disimpan di perangkat ini.</p>
            </div>
            <div class="btn-group app-theme-switch" role="group" aria-label="Pilih mode tampilan">
                <input type="radio" class="btn-check" name="theme-mode" id="theme-mode-light" value="light" autocomplete="off">
                <label class="btn btn-outline-primary" for="theme-mode-light">
                    <span aria-hidden="true">&#9728;</span>
                    <span class="ms-1">Light Mode</span>
                </label>
                <input type="radio" class="btn-check" name="theme-mode" id="theme-mode-dark" value="dark" autocomplete="off">
                <label class="btn btn-outline-primary" for="theme-mode-dark">
                    <span aria-hidden="true">&#9790;</span>
                    <span class="ms-1">Dark Mode</span>
                </label>
            </div>
        </div>
    </div>
</div>
<script>
    (function () {
        const radios = document.querySelectorAll('input[name="theme-mode"]');
        if (!radios.length) return;
        function currentMode() {
            return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        }
        function syncRadios(mode) {
            radios.forEach(function (r) { r.checked = (r.value === mode); });
        }
        syncRadios(currentMode());
        radios.forEach(function (r) {
            r.addEventListener('change', function () {
                if (!r.checked) return;
                const next = r.value === 'dark' ? 'dark' : 'light';
                document.documentElement.setAttribute('data-theme', next);
                try { localStorage.setItem('theme-mode', next); } catch (e) {}
            });
        });
    })();
</script>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Logo pondok</div>
            <div class="app-mini-stat-value <?= $logoConfigured ? 'text-success' : 'text-warning' ?>"><?= $logoConfigured ? 'Siap' : 'Belum' ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Token WA</div>
            <div class="app-mini-stat-value <?= $waConfigured ? 'text-success' : 'text-warning' ?>"><?= $waConfigured ? 'Aktif' : 'Kosong' ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">No. pengurus WA</div>
            <div class="app-mini-stat-value"><?= $pengurusWaCount ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Jam kirim otomatis</div>
            <div class="app-mini-stat-value" style="font-size:1.05rem;"><?= htmlspecialchars($values['jam_kirim_wa_auto'] !== '' ? $values['jam_kirim_wa_auto'] : 'Langsung') ?></div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <h1 class="h4 mb-3">Pengaturan Pondok dan WA Gateway</h1>
        <a href="/absensi/settings/admin.php" class="btn btn-outline-primary btn-sm mb-3">Kelola Admin Tambahan</a>
        <?php if (is_array($waTestResult)): ?>
            <div class="alert alert-<?= !empty($waTestResult['success']) ? 'success' : 'danger' ?>">
                <strong>Hasil Tes WA:</strong><br>
                Target: <?= htmlspecialchars((string) ($waTestResult['target'] ?? '-')) ?><br>
                HTTP: <?= (int) ($waTestResult['http_code'] ?? 0) ?><br>
                Status: <?= !empty($waTestResult['success']) ? 'BERHASIL' : 'GAGAL' ?><br>
                Error: <?= htmlspecialchars((string) (($waTestResult['error'] ?? '') !== '' ? $waTestResult['error'] : '-')) ?><br>
                Respon Gateway: <code><?= htmlspecialchars((string) ($waTestResult['response'] ?? '')) ?></code>
            </div>
        <?php endif; ?>
        <form method="post" class="row g-3" enctype="multipart/form-data">
            <input type="hidden" name="action" value="save_settings">
            <div class="col-md-6">
                <label class="form-label">Nama Ponpes</label>
                <input type="text" class="form-control" name="nama_ponpes" value="<?= htmlspecialchars($values['nama_ponpes']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Jenis Pendidikan</label>
                <input type="text" class="form-control" name="jenis_pendidikan" value="<?= htmlspecialchars($values['jenis_pendidikan']) ?>" placeholder="Contoh: Pondok Pesantren Putra / Putri">
            </div>
            <div class="col-md-6">
                <label class="form-label">Alamat Ponpes</label>
                <input type="text" class="form-control" name="alamat_ponpes" value="<?= htmlspecialchars($values['alamat_ponpes']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Nama Pengasuh</label>
                <input type="text" class="form-control" name="nama_pengasuh" value="<?= htmlspecialchars($values['nama_pengasuh']) ?>">
            </div>
            <div class="col-md-12">
                <a href="/absensi/settings/tingkatan.php" class="btn btn-outline-secondary btn-sm">Kelola Master Tingkatan</a>
            </div>
            <div class="col-md-12">
                <label class="form-label">Upload Logo Ponpes</label>
                <input type="file" class="form-control" name="logo_file" accept=".jpg,.jpeg,.png,.webp">
                <div class="form-text">Upload dari komputer/ponsel. Format: JPG, PNG, WEBP.</div>
                <?php if (!empty($values['logo_path'])): ?>
                    <div class="mt-2">
                <img src="/absensi/<?= htmlspecialchars($values['logo_path']) ?>" alt="Logo ponpes" style="height:64px; width:64px; object-fit:cover; border-radius:10px;">
                    </div>
                <?php endif; ?>
            </div>
            <hr class="my-2">
            <div class="col-md-6">
                <label class="form-label">WA Gateway URL</label>
                <input type="text" class="form-control" name="wa_gateway_url" value="<?= htmlspecialchars($values['wa_gateway_url']) ?>">
                <div class="form-text">Opsional. Jika kosong tapi token terisi, sistem otomatis memakai endpoint Fonnte: https://api.fonnte.com/send</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">WA Gateway Token</label>
                <input type="text" class="form-control" name="wa_gateway_token" value="<?= htmlspecialchars($values['wa_gateway_token']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">WA Sender</label>
                <input type="text" class="form-control" name="wa_sender" value="<?= htmlspecialchars($values['wa_sender']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">No WA Pengurus (tujuan notifikasi alpa)</label>
                <input type="text" class="form-control" name="wa_pengurus" value="<?= htmlspecialchars($values['wa_pengurus']) ?>">
                <div class="form-text">Bisa lebih dari satu nomor. Pisahkan dengan koma, titik koma, atau spasi.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">Jam Kirim WA Otomatis</label>
                <input type="time" class="form-control" name="jam_kirim_wa_auto" value="<?= htmlspecialchars($values['jam_kirim_wa_auto']) ?>">
                <div class="form-text">Kosongkan jika kirim langsung saat trigger.</div>
            </div>
            <hr class="my-2">
            <div class="col-md-4">
                <label class="form-label">Batas Alpa Kirim WA</label>
                <input type="number" min="1" class="form-control" name="batas_alpa_notif" value="<?= htmlspecialchars($values['batas_alpa_notif']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Batas Telat (menit)</label>
                <input type="number" min="0" class="form-control" name="batas_telat_menit" value="<?= htmlspecialchars($values['batas_telat_menit']) ?>" placeholder="15">
            </div>
            <div class="col-md-4">
                <label class="form-label">Password Presensi</label>
                <input type="password" class="form-control" name="presensi_password" placeholder="Kosongkan jika tidak ingin mengubah">
                <div class="form-text">Biarkan kosong untuk mempertahankan password presensi yang ada.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">Kategori Baik (max alpa)</label>
                <input type="number" min="0" class="form-control" name="kategori_baik_max" value="<?= htmlspecialchars($values['kategori_baik_max']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Kategori Sedang (max alpa)</label>
                <input type="number" min="0" class="form-control" name="kategori_sedang_max" value="<?= htmlspecialchars($values['kategori_sedang_max']) ?>">
            </div>
            <div class="col-12">
                <button class="btn btn-success" type="submit">Simpan Pengaturan</button>
            </div>
        </form>
        <hr class="my-4">
        <h2 class="h5 mb-3">Uji Kirim WA (1 Nomor)</h2>
        <form method="post" class="row g-3">
            <input type="hidden" name="action" value="test_wa">
            <div class="col-md-6">
                <label class="form-label">WA Gateway URL</label>
                <input type="text" class="form-control" name="wa_gateway_url" value="<?= htmlspecialchars($values['wa_gateway_url']) ?>">
                <div class="form-text">Opsional. Kosongkan jika menggunakan token Fonnte saja.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">WA Gateway Token</label>
                <input type="text" class="form-control" name="wa_gateway_token" value="<?= htmlspecialchars($values['wa_gateway_token']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">WA Sender (opsional)</label>
                <input type="text" class="form-control" name="wa_sender" value="<?= htmlspecialchars($values['wa_sender']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Nomor Tujuan Tes</label>
                <input type="text" class="form-control" name="wa_test_target" placeholder="08xxxxxxxxxx / 62xxxxxxxxxx" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Pesan Tes</label>
                <input type="text" class="form-control" name="wa_test_message" value="Tes WA dari aplikasi manajement_santri.">
            </div>
            <div class="col-12">
                <button class="btn btn-outline-primary" type="submit">Kirim Tes WA</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
