<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';

require_roles(['admin', 'pengurus']);
ensure_point_tables($pdo);

$santriId = (int) ($_GET['santri_id'] ?? 0);
$month = max(1, min(12, (int) ($_GET['month'] ?? date('m'))));
$year = max(2020, min(2100, (int) ($_GET['year'] ?? date('Y'))));
$spLevel = strtoupper(trim((string) ($_GET['sp'] ?? 'SP1')));
if (!in_array($spLevel, ['SP1', 'SP2'], true)) {
    $spLevel = 'SP1';
}
if ($santriId <= 0) {
    exit('Santri tidak valid.');
}

$santriStmt = $pdo->prepare('SELECT id, nis, nama_santri, tingkatan FROM santri WHERE id = :id');
$santriStmt->execute(['id' => $santriId]);
$santri = $santriStmt->fetch();
if (!$santri) {
    exit('Data santri tidak ditemukan.');
}

$startDate = sprintf('%04d-%02d-01', $year, $month);
$endDate = date('Y-m-t', strtotime($startDate));
$pointStmt = $pdo->prepare('
    SELECT COALESCE(SUM(point_delta), 0) AS total_poin
    FROM point_ledger
    WHERE santri_id = :santri_id
      AND tanggal BETWEEN :start_date AND :end_date
');
$pointStmt->execute([
    'santri_id' => $santriId,
    'start_date' => $startDate,
    'end_date' => $endDate,
]);
$totalPoin = (int) $pointStmt->fetchColumn();

if ($spLevel === 'SP2' && $totalPoin < 75) {
    exit('Belum memenuhi ambang SP2 (minimal 75 poin).');
}
if ($spLevel === 'SP1' && $totalPoin < 50) {
    exit('Belum memenuhi ambang SP1 (minimal 50 poin).');
}

$bulanNama = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
$periodeLabel = ($bulanNama[$month] ?? (string) $month) . ' ' . $year;
$nomorSurat = $spLevel . '/' . $santri['nis'] . '/' . $month . '/' . $year;

$namaPonpes = app_setting($pdo, 'nama_ponpes', 'Pondok Pesantren');
$jenisPendidikan = app_setting($pdo, 'jenis_pendidikan', '');
$alamatPonpes = app_setting($pdo, 'alamat_ponpes', '-');
$namaPengasuh = app_setting($pdo, 'nama_pengasuh', '-');
$logoPath = app_setting($pdo, 'logo_path', '');
$logoUrl = app_setting($pdo, 'logo_url', '');
$logo = $logoPath !== '' ? '/absensi/' . $logoPath : $logoUrl;

$judul = $spLevel === 'SP2' ? 'Surat Peringatan 2 (SP2)' : 'Surat Peringatan 1 (SP1)';
$isiSanksi = $spLevel === 'SP2'
    ? 'Pemanggilan orang tua/wali dan pembinaan kedisiplinan lanjutan sesuai ketentuan pondok.'
    : 'Pembinaan kedisiplinan tahap awal sesuai ketentuan pondok.';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title><?= htmlspecialchars($judul) ?></title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { font-family: Arial, sans-serif; color: #111; }
        .head { text-align: center; border-bottom: 2px solid #111; padding-bottom: 8px; margin-bottom: 12px; }
        .head img { width: 62px; height: 62px; object-fit: cover; border-radius: 50%; }
        .head h2 { margin: 6px 0 2px; font-size: 20px; }
        .head p { margin: 0; font-size: 12px; }
        .title { text-align: center; margin-top: 10px; }
        .title h3 { margin: 0; text-transform: uppercase; text-decoration: underline; }
        .title .no { font-size: 13px; margin-top: 2px; }
        .content { margin-top: 16px; font-size: 14px; line-height: 1.6; }
        .tbl { width: 100%; margin: 8px 0; border-collapse: collapse; }
        .tbl td { padding: 2px 0; vertical-align: top; }
        .tbl td:first-child { width: 140px; }
        .ttd { margin-top: 36px; text-align: right; }
        .line { margin-top: 56px; font-weight: 700; text-decoration: underline; }
    </style>
</head>
<body onload="window.print()">
    <div class="head">
        <?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" alt="logo"><?php endif; ?>
        <h2><?= htmlspecialchars($namaPonpes) ?></h2>
        <p><?= htmlspecialchars($jenisPendidikan !== '' ? $jenisPendidikan : 'Lembaga Pondok Pesantren') ?></p>
        <p><?= htmlspecialchars($alamatPonpes) ?></p>
    </div>

    <div class="title">
        <h3><?= htmlspecialchars($judul) ?></h3>
        <div class="no">Nomor: <?= htmlspecialchars($nomorSurat) ?></div>
    </div>

    <div class="content">
        <p>Yang bertanda tangan di bawah ini, pengurus <?= htmlspecialchars($namaPonpes) ?>, menerangkan bahwa:</p>
        <table class="tbl">
            <tr><td>Nama Santri</td><td>: <?= htmlspecialchars($santri['nama_santri']) ?></td></tr>
            <tr><td>NIS</td><td>: <?= htmlspecialchars($santri['nis']) ?></td></tr>
            <tr><td>Tingkatan</td><td>: <?= htmlspecialchars((string) ($santri['tingkatan'] ?: '-')) ?></td></tr>
            <tr><td>Periode Poin</td><td>: <?= htmlspecialchars($periodeLabel) ?></td></tr>
            <tr><td>Total Poin</td><td>: <strong><?= $totalPoin ?> poin</strong></td></tr>
        </table>

        <p>Santri tersebut telah mencapai akumulasi poin kedisiplinan sesuai ketentuan pondok, sehingga diberikan <?= htmlspecialchars($judul) ?>.</p>
        <p>Tindak lanjut: <?= htmlspecialchars($isiSanksi) ?></p>
        <p>Demikian surat ini dibuat untuk dipergunakan sebagaimana mestinya.</p>
    </div>

    <div class="ttd">
        <div><?= htmlspecialchars('Ditetapkan: ' . date('d-m-Y')) ?></div>
        <div class="line"><?= htmlspecialchars($namaPengasuh) ?></div>
        <div>Pengasuh</div>
    </div>
</body>
</html>
