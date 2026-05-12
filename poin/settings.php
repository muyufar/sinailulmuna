<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';

require_roles(['admin', 'pengurus']);
ensure_point_tables($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save_auto') {
        save_setting($pdo, 'point_auto_alpa', (string) max(0, (int) ($_POST['point_auto_alpa'] ?? 5)));
        save_setting($pdo, 'point_auto_telat', (string) max(0, (int) ($_POST['point_auto_telat'] ?? 1)));
        set_flash('success', 'Setting auto poin presensi berhasil disimpan.');
    } elseif ($action === 'add_rule') {
        $insert = $pdo->prepare('
            INSERT INTO point_rules (kode_rule, kategori, nama_rule, bobot_poin, contoh_pelanggaran, urutan)
            VALUES (:kode_rule, :kategori, :nama_rule, :bobot_poin, :contoh_pelanggaran, :urutan)
        ');
        $insert->execute([
            'kode_rule' => trim((string) ($_POST['kode_rule'] ?? 'RULE_' . date('His'))),
            'kategori' => trim((string) ($_POST['kategori'] ?? 'Lainnya')),
            'nama_rule' => trim((string) ($_POST['nama_rule'] ?? 'Rule baru')),
            'bobot_poin' => (int) ($_POST['bobot_poin'] ?? 1),
            'contoh_pelanggaran' => trim((string) ($_POST['contoh_pelanggaran'] ?? '')),
            'urutan' => (int) ($_POST['urutan'] ?? 0),
        ]);
        set_flash('success', 'Rule poin berhasil ditambahkan.');
    } elseif ($action === 'delete_rule') {
        $del = $pdo->prepare('DELETE FROM point_rules WHERE id = :id');
        $del->execute(['id' => (int) ($_POST['id'] ?? 0)]);
        set_flash('success', 'Rule poin berhasil dihapus.');
    } elseif ($action === 'add_sanction') {
        $insert = $pdo->prepare('
            INSERT INTO point_sanctions (ambang_poin, tindakan, urutan)
            VALUES (:ambang_poin, :tindakan, :urutan)
        ');
        $insert->execute([
            'ambang_poin' => (int) ($_POST['ambang_poin'] ?? 0),
            'tindakan' => trim((string) ($_POST['tindakan'] ?? '')),
            'urutan' => (int) ($_POST['urutan'] ?? 0),
        ]);
        set_flash('success', 'Ambang sanksi berhasil ditambahkan.');
    } elseif ($action === 'delete_sanction') {
        $del = $pdo->prepare('DELETE FROM point_sanctions WHERE id = :id');
        $del->execute(['id' => (int) ($_POST['id'] ?? 0)]);
        set_flash('success', 'Ambang sanksi berhasil dihapus.');
    }
    header('Location: /absensi/poin/settings.php');
    exit;
}

$rules = $pdo->query('SELECT * FROM point_rules ORDER BY urutan ASC, id ASC')->fetchAll();
$sanctions = $pdo->query('SELECT * FROM point_sanctions ORDER BY ambang_poin ASC')->fetchAll();
$pointAutoAlpa = (int) app_setting($pdo, 'point_auto_alpa', '5');
$pointAutoTelat = (int) app_setting($pdo, 'point_auto_telat', '1');
$totalRules = count($rules);
$totalSanctions = count($sanctions);

$pageTitle = 'Setting Poin Kedisiplinan';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1">Modul Setting Poin</p>
    <h1 class="h4 mb-1">Konfigurasi poin kedisiplinan</h1>
    <p class="text-muted mb-0">Atur auto poin presensi, master rule pelanggaran, dan ambang sanksi.</p>
</div>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Rule poin</div>
            <div class="app-mini-stat-value"><?= $totalRules ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Ambang sanksi</div>
            <div class="app-mini-stat-value"><?= $totalSanctions ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Auto ALPA</div>
            <div class="app-mini-stat-value text-danger">+<?= $pointAutoAlpa ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Auto TELAT</div>
            <div class="app-mini-stat-value text-warning">+<?= $pointAutoTelat ?></div>
        </div>
    </div>
</div>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body">
                <h1 class="h6">Setting Auto Poin dari Presensi</h1>
                <form method="post" class="row g-2">
                    <input type="hidden" name="action" value="save_auto">
                    <div class="col-12">
                        <label class="form-label">ALPA otomatis (+)</label>
                        <input type="number" min="0" class="form-control" name="point_auto_alpa" value="<?= $pointAutoAlpa ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label">TELAT otomatis (+)</label>
                        <input type="number" min="0" class="form-control" name="point_auto_telat" value="<?= $pointAutoTelat ?>">
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h6">Tambah Rule Poin</h2>
                <form method="post" class="row g-2">
                    <input type="hidden" name="action" value="add_rule">
                    <div class="col-md-3"><input type="text" class="form-control" name="kode_rule" placeholder="Kode"></div>
                    <div class="col-md-3"><input type="text" class="form-control" name="kategori" placeholder="Kategori" required></div>
                    <div class="col-md-3"><input type="text" class="form-control" name="nama_rule" placeholder="Nama rule" required></div>
                    <div class="col-md-3"><input type="number" min="1" class="form-control" name="bobot_poin" placeholder="Poin" required></div>
                    <div class="col-md-9"><input type="text" class="form-control" name="contoh_pelanggaran" placeholder="Contoh pelanggaran"></div>
                    <div class="col-md-3"><input type="number" class="form-control" name="urutan" placeholder="Urutan"></div>
                    <div class="col-12"><button class="btn btn-success btn-sm">Tambah Rule</button></div>
                </form>
                <hr>
                <div class="table-responsive">
                <table class="table table-sm table-striped table-hover">
                    <thead><tr><th>Kode</th><th>Kategori</th><th>Rule</th><th>Poin</th><th class="text-end">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($rules as $r): ?>
                        <tr>
                            <td><?= htmlspecialchars($r['kode_rule']) ?></td>
                            <td><?= htmlspecialchars($r['kategori']) ?></td>
                            <td><?= htmlspecialchars($r['nama_rule']) ?></td>
                            <td><?= (int) $r['bobot_poin'] ?></td>
                            <td class="text-end">
                                <form method="post" onsubmit="return confirm('Hapus rule ini?')">
                                    <input type="hidden" name="action" value="delete_rule">
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <button class="btn btn-outline-danger btn-sm">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h6">Tambah Ambang Sanksi</h2>
                <form method="post" class="row g-2">
                    <input type="hidden" name="action" value="add_sanction">
                    <div class="col-md-3"><input type="number" min="1" class="form-control" name="ambang_poin" placeholder="Ambang poin" required></div>
                    <div class="col-md-7"><input type="text" class="form-control" name="tindakan" placeholder="Tindakan / Ta'zir" required></div>
                    <div class="col-md-2"><input type="number" class="form-control" name="urutan" placeholder="Urutan"></div>
                    <div class="col-12"><button class="btn btn-success btn-sm">Tambah Ambang</button></div>
                </form>
                <hr>
                <div class="table-responsive">
                <table class="table table-sm table-striped table-hover">
                    <thead><tr><th>Ambang</th><th>Tindakan</th><th class="text-end">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($sanctions as $s): ?>
                        <tr>
                            <td><?= (int) $s['ambang_poin'] ?></td>
                            <td><?= htmlspecialchars($s['tindakan']) ?></td>
                            <td class="text-end">
                                <form method="post" onsubmit="return confirm('Hapus ambang ini?')">
                                    <input type="hidden" name="action" value="delete_sanction">
                                    <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                    <button class="btn btn-outline-danger btn-sm">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
