<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_roles(['admin', 'pengurus']);

$pdo->exec('
    CREATE TABLE IF NOT EXISTS tingkatan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama_tingkatan VARCHAR(80) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $nama = trim((string) ($_POST['nama_tingkatan'] ?? ''));
        if ($nama !== '') {
            $insert = $pdo->prepare('INSERT IGNORE INTO tingkatan (nama_tingkatan) VALUES (:nama)');
            $insert->execute(['nama' => $nama]);
            set_flash('success', 'Tingkatan berhasil ditambahkan.');
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $delete = $pdo->prepare('DELETE FROM tingkatan WHERE id = :id');
            $delete->execute(['id' => $id]);
            set_flash('success', 'Tingkatan berhasil dihapus.');
        }
    }
    header('Location: /manajement_santri/settings/tingkatan.php');
    exit;
}

$rows = $pdo->query('SELECT id, nama_tingkatan FROM tingkatan ORDER BY nama_tingkatan ASC')->fetchAll();
$totalTingkatan = count($rows);

$pageTitle = 'Master Tingkatan';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-intro mb-3">
    <p class="page-intro-kicker mb-1">Modul Master Tingkatan</p>
    <h1 class="h4 mb-1">Kelola tingkatan</h1>
    <p class="text-muted mb-0">Tambah atau hapus master tingkatan yang dipakai pada data santri dan jadwal.</p>
</div>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Total tingkatan</div>
            <div class="app-mini-stat-value"><?= $totalTingkatan ?></div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body">
                <h1 class="h5">Tambah Tingkatan</h1>
                <form method="post" class="row g-2">
                    <input type="hidden" name="action" value="create">
                    <div class="col-12">
                        <input type="text" class="form-control" name="nama_tingkatan" placeholder="Contoh: SMP Kelas 7" required>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-success">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5">Daftar Tingkatan</h2>
                <div class="table-responsive">
                <table class="table table-sm table-striped table-hover">
                    <thead><tr><th>Tingkatan</th><th class="text-end">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['nama_tingkatan']) ?></td>
                            <td class="text-end">
                                <form method="post" onsubmit="return confirm('Hapus tingkatan ini?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger">Hapus</button>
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
