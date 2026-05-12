<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$pageTitle = 'Data Kamar';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card shadow-sm">
    <div class="card-body">
        <h1 class="h4">Modul Kamar Belum Dipakai</h1>
        <p class="text-muted mb-2">
            Struktur database yang aktif saat ini hanya tabel <code>santri</code> dengan kolom
            <code>id, qr, nis, nama_santri, tingkatan, kelas</code>.
        </p>
        <p class="mb-0">
            Jika ingin, saya bisa lanjutkan membuat tabel <code>kamar</code> dan integrasi relasinya di tahap berikutnya.
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
