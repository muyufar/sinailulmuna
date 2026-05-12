<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';

if (table_exists($pdo, 'santri')) {
    ensure_santri_identity_columns($pdo);
}

require_roles(['admin', 'pengurus']);

$santri = $pdo->query('
    SELECT id, qr, nis, nama_santri, nik, jenis_kelamin, tingkatan, no_wa_wali, is_aktif
    FROM santri s
    ORDER BY nama_santri ASC
')->fetchAll();
$totalSantri = count($santri);
$totalAktif = count(array_filter($santri, static fn(array $s): bool => (int) ($s['is_aktif'] ?? 1) === 1));
$totalIzin = $totalSantri - $totalAktif;

$pageTitle = 'Santri Aktif';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="page-intro w-100 me-3">
        <p class="page-intro-kicker mb-1">Modul Santri</p>
        <h1 class="h3 mb-1">Santri Aktif</h1>
        <p class="text-muted mb-0">Kelola jati diri dan status santri aktif.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="/absensi/santri/create.php" class="btn btn-outline-primary">Jati Diri Santri</a>
        <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#importSantriModal">Import Excel</button>
        <a href="/absensi/santri/create.php" class="btn btn-success">Tambah Santri</a>
    </div>
</div>

<div class="modal fade" id="importSantriModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="/absensi/santri/import.php" enctype="multipart/form-data">
            <input type="hidden" name="redirect_to" value="/absensi/santri/index.php">
            <div class="modal-header">
                <h5 class="modal-title">Import Data Santri (Excel/CSV)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">
                    Upload file <code>.xlsx</code> atau <code>.csv</code> dengan baris pertama berisi header.
                </p>
                <div class="alert alert-info py-2 mb-3 small">
                    Kolom yang dipakai (urutan bebas, harus tepat namanya):
                    <code>qr</code>, <code>nis</code>, <code>nama_santri</code>, <code>tingkatan</code>, <code>no_wa_wali</code>.
                </div>
                <label class="form-label">Pilih file</label>
                <input type="file" class="form-control" name="file_import" accept=".xlsx,.csv" required>
                <div class="mt-3">
                    <a class="btn btn-outline-secondary btn-sm" href="/absensi/santri/import.php?template=csv">Unduh Template CSV</a>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success">Mulai Import</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Total santri</div>
            <div class="app-mini-stat-value"><?= $totalSantri ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Status aktif</div>
            <div class="app-mini-stat-value text-success"><?= $totalAktif ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="app-mini-stat h-100">
            <div class="app-mini-stat-label">Sedang izin</div>
            <div class="app-mini-stat-value text-warning"><?= $totalIzin ?></div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead>
                <tr>
                    <th>QR</th>
                    <th>NIS</th>
                    <th>Nama</th>
                    <th>NIK</th>
                    <th>JK</th>
                    <th>Tingkatan</th>
                    <th>WA Wali</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($santri): ?>
                    <?php foreach ($santri as $item): ?>
                        <tr>
                            <td><?= htmlspecialchars($item['qr'] ?: '-') ?></td>
                            <td><?= htmlspecialchars($item['nis']) ?></td>
                            <td><?= htmlspecialchars($item['nama_santri']) ?></td>
                            <td><?= htmlspecialchars($item['nik'] ?: '-') ?></td>
                            <td><?= htmlspecialchars($item['jenis_kelamin'] ?: '-') ?></td>
                            <td><?= htmlspecialchars($item['tingkatan'] ?: '-') ?></td>
                            <td><?= htmlspecialchars($item['no_wa_wali'] ?: '-') ?></td>
                            <td>
                                <span class="badge text-bg-<?= (int) ($item['is_aktif'] ?? 1) === 1 ? 'success' : 'warning' ?>">
                                    <?= (int) ($item['is_aktif'] ?? 1) === 1 ? 'Aktif' : 'Izin' ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="/absensi/santri/edit.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-warning">Edit</a>
                                <a href="/absensi/santri/delete.php?id=<?= $item['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus data ini?')">Hapus</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted">Belum ada data santri aktif.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
