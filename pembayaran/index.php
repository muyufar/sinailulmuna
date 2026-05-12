<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$pageTitle = 'Pembayaran';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card shadow-sm">
    <div class="card-body">
        <h1 class="h4">Modul Pembayaran Belum Dipakai</h1>
        <p class="text-muted mb-2">
            Halaman ini disederhanakan dulu supaya aplikasi tetap stabil dengan struktur tabel
            <code>santri</code> yang kamu pakai sekarang.
        </p>
        <p class="mb-0">
            Kalau kamu siap, saya bisa lanjutkan dengan membuat tabel <code>pembayaran</code> yang terhubung ke santri.
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
