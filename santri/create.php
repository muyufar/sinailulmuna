<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';

if (table_exists($pdo, 'santri')) {
    ensure_santri_identity_columns($pdo);
}

require_roles(['admin', 'pengurus']);

$tingkatanList = [];
if (table_exists($pdo, 'tingkatan')) {
    $tingkatanList = $pdo->query('SELECT nama_tingkatan FROM tingkatan ORDER BY nama_tingkatan ASC')->fetchAll(PDO::FETCH_COLUMN);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $atasKeinginanInput = $_POST['atas_keinginan'] ?? '';
    $atasKeinginan = is_array($atasKeinginanInput) ? implode(', ', array_map('trim', $atasKeinginanInput)) : trim((string) $atasKeinginanInput);
    $data = [
        'qr' => trim($_POST['qr'] ?? ''),
        'nis' => trim($_POST['nis'] ?? ''),
        'nama_santri' => trim($_POST['nama_santri'] ?? ''),
        'nik' => trim($_POST['nik'] ?? ''),
        'jenis_kelamin' => trim($_POST['jenis_kelamin'] ?? ''),
        'tempat_lahir_kab' => trim($_POST['tempat_lahir_kab'] ?? ''),
        'tanggal_lahir' => trim($_POST['tanggal_lahir'] ?? ''),
        'bulan_lahir' => trim($_POST['bulan_lahir'] ?? ''),
        'tahun_lahir' => trim($_POST['tahun_lahir'] ?? ''),
        'jumlah_saudara' => trim($_POST['jumlah_saudara'] ?? ''),
        'anak_ke' => trim($_POST['anak_ke'] ?? ''),
        'hobi' => trim($_POST['hobi'] ?? ''),
        'cita_cita' => trim($_POST['cita_cita'] ?? ''),
        'dusun' => trim($_POST['dusun'] ?? ''),
        'rt_rw' => trim($_POST['rt_rw'] ?? ''),
        'desa_kelurahan' => trim($_POST['desa_kelurahan'] ?? ''),
        'kecamatan' => trim($_POST['kecamatan'] ?? ''),
        'kabupaten' => trim($_POST['kabupaten'] ?? ''),
        'propinsi' => trim($_POST['propinsi'] ?? ''),
        'nama_ayah' => trim($_POST['nama_ayah'] ?? ''),
        'pekerjaan_ayah' => trim($_POST['pekerjaan_ayah'] ?? ''),
        'no_kontak_ayah' => trim($_POST['no_kontak_ayah'] ?? ''),
        'nama_ibu' => trim($_POST['nama_ibu'] ?? ''),
        'pekerjaan_ibu' => trim($_POST['pekerjaan_ibu'] ?? ''),
        'no_kontak_ibu' => trim($_POST['no_kontak_ibu'] ?? ''),
        'nama_kafil' => trim($_POST['nama_kafil'] ?? ''),
        'status_kafil' => trim($_POST['status_kafil'] ?? ''),
        'pekerjaan_kafil' => trim($_POST['pekerjaan_kafil'] ?? ''),
        'no_kontak_kafil' => trim($_POST['no_kontak_kafil'] ?? ''),
        'pendidikan_diniyyah_terakhir' => trim($_POST['pendidikan_diniyyah_terakhir'] ?? ''),
        'pendidikan_formal_terakhir' => trim($_POST['pendidikan_formal_terakhir'] ?? ''),
        'kitab_yang_pernah_dikaji' => trim($_POST['kitab_yang_pernah_dikaji'] ?? ''),
        'keluhan_sakit' => trim($_POST['keluhan_sakit'] ?? ''),
        'pengobatan' => trim($_POST['pengobatan'] ?? ''),
        'tanggal_masuk' => trim($_POST['tanggal_masuk'] ?? ''),
        'alasan_mondok' => trim($_POST['alasan_mondok'] ?? ''),
        'atas_keinginan' => $atasKeinginan,
        'mengapa_nailul' => trim($_POST['mengapa_nailul'] ?? ''),
        'tingkatan' => trim($_POST['tingkatan'] ?? ''),
        'no_wa_wali' => trim($_POST['no_wa_wali'] ?? ''),
    ];

    $statement = $pdo->prepare('
        INSERT INTO santri (qr, nis, nama_santri, nik, jenis_kelamin, tempat_lahir_kab, tanggal_lahir, bulan_lahir, tahun_lahir, jumlah_saudara, anak_ke, hobi, cita_cita, dusun, rt_rw, desa_kelurahan, kecamatan, kabupaten, propinsi, nama_ayah, pekerjaan_ayah, no_kontak_ayah, nama_ibu, pekerjaan_ibu, no_kontak_ibu, nama_kafil, status_kafil, pekerjaan_kafil, no_kontak_kafil, pendidikan_diniyyah_terakhir, pendidikan_formal_terakhir, kitab_yang_pernah_dikaji, keluhan_sakit, pengobatan, tanggal_masuk, alasan_mondok, atas_keinginan, mengapa_nailul, tingkatan, no_wa_wali)
        VALUES (:qr, :nis, :nama_santri, :nik, :jenis_kelamin, :tempat_lahir_kab, :tanggal_lahir, :bulan_lahir, :tahun_lahir, :jumlah_saudara, :anak_ke, :hobi, :cita_cita, :dusun, :rt_rw, :desa_kelurahan, :kecamatan, :kabupaten, :propinsi, :nama_ayah, :pekerjaan_ayah, :no_kontak_ayah, :nama_ibu, :pekerjaan_ibu, :no_kontak_ibu, :nama_kafil, :status_kafil, :pekerjaan_kafil, :no_kontak_kafil, :pendidikan_diniyyah_terakhir, :pendidikan_formal_terakhir, :kitab_yang_pernah_dikaji, :keluhan_sakit, :pengobatan, :tanggal_masuk, :alasan_mondok, :atas_keinginan, :mengapa_nailul, :tingkatan, :no_wa_wali)
    ');
    $statement->execute($data);

    set_flash('success', 'Data santri berhasil ditambahkan.');
    header('Location: /absensi/santri/index.php');
    exit;
}

$pageTitle = 'Tambah Santri';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Tambah Santri</h1>
    <div class="d-flex gap-2">
        <a href="/absensi/santri/import.php" class="btn btn-outline-success">Import Excel</a>
        <a href="/absensi/santri/index.php" class="btn btn-outline-secondary">Kembali</a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <form method="post" class="row g-3">
            <div class="col-md-6">
                <label class="form-label">QR</label>
                <input type="text" name="qr" class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label">NIS</label>
                <input type="text" name="nis" class="form-control" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Nama</label>
                <input type="text" name="nama_santri" class="form-control" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">NIK</label>
                <input type="text" name="nik" class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label">Jenis Kelamin</label>
                <div class="d-flex flex-wrap gap-2">
                    <input type="radio" class="btn-check" name="jenis_kelamin" id="jk-l" value="Laki-laki" autocomplete="off">
                    <label class="btn btn-outline-primary btn-sm" for="jk-l">Laki-laki</label>
                    <input type="radio" class="btn-check" name="jenis_kelamin" id="jk-p" value="Perempuan" autocomplete="off">
                    <label class="btn btn-outline-primary btn-sm" for="jk-p">Perempuan</label>
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Tempat Lahir (Kab.)</label>
                <input type="text" name="tempat_lahir_kab" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tanggal Lahir</label>
                <input type="text" name="tanggal_lahir" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Bulan Lahir</label>
                <input type="text" name="bulan_lahir" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tahun Lahir</label>
                <input type="text" name="tahun_lahir" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Jumlah Saudara</label>
                <input type="number" name="jumlah_saudara" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Anak Ke</label>
                <input type="number" name="anak_ke" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Hobi</label>
                <input type="text" name="hobi" class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label">Cita-cita</label>
                <input type="text" name="cita_cita" class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label">Tingkatan</label>
                <?php if ($tingkatanList): ?>
                    <select name="tingkatan" class="form-select" required>
                        <option value="">Pilih tingkatan</option>
                        <?php foreach ($tingkatanList as $tg): ?>
                            <option value="<?= htmlspecialchars((string) $tg) ?>"><?= htmlspecialchars((string) $tg) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="text" name="tingkatan" class="form-control" placeholder="Contoh: SMP, SMA, MA" required>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label">No WA Wali</label>
                <input type="text" name="no_wa_wali" class="form-control" placeholder="628xxxxxxxxxx">
            </div>
            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="toggle-jati-diri" checked>
                    <label class="form-check-label fw-semibold" for="toggle-jati-diri">Isi Jati Diri Santri Lengkap</label>
                </div>
            </div>
            <div class="col-12" id="jati-diri-fields">
                <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Dusun</label>
                <input type="text" name="dusun" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">RT/RW</label>
                <input type="text" name="rt_rw" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Desa/Kelurahan</label>
                <input type="text" name="desa_kelurahan" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Kecamatan</label>
                <input type="text" name="kecamatan" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Kabupaten</label>
                <input type="text" name="kabupaten" class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Propinsi</label>
                <input type="text" name="propinsi" class="form-control">
            </div>
            <div class="col-md-4"><label class="form-label">Nama Ayah</label><input type="text" name="nama_ayah" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Pekerjaan Ayah</label><input type="text" name="pekerjaan_ayah" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">No Kontak Ayah</label><input type="text" name="no_kontak_ayah" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Nama Ibu</label><input type="text" name="nama_ibu" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Pekerjaan Ibu</label><input type="text" name="pekerjaan_ibu" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">No Kontak Ibu</label><input type="text" name="no_kontak_ibu" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">Nama Kafil</label><input type="text" name="nama_kafil" class="form-control"></div>
            <div class="col-md-4">
                <label class="form-label">Status Kafil</label>
                <div class="d-flex flex-wrap gap-2">
                    <input type="radio" class="btn-check" name="status_kafil" id="kafil-aktif" value="Aktif" autocomplete="off">
                    <label class="btn btn-outline-secondary btn-sm" for="kafil-aktif">Aktif</label>
                    <input type="radio" class="btn-check" name="status_kafil" id="kafil-nonaktif" value="Tidak Aktif" autocomplete="off">
                    <label class="btn btn-outline-secondary btn-sm" for="kafil-nonaktif">Tidak Aktif</label>
                    <input type="radio" class="btn-check" name="status_kafil" id="kafil-tidakada" value="Tidak Ada" autocomplete="off">
                    <label class="btn btn-outline-secondary btn-sm" for="kafil-tidakada">Tidak Ada</label>
                </div>
            </div>
            <div class="col-md-4"><label class="form-label">Pekerjaan Kafil</label><input type="text" name="pekerjaan_kafil" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">No Kontak Kafil</label><input type="text" name="no_kontak_kafil" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Pendidikan Diniyyah Terakhir</label><input type="text" name="pendidikan_diniyyah_terakhir" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Pendidikan Formal Terakhir</label><input type="text" name="pendidikan_formal_terakhir" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Kitab Yang Pernah Dikaji</label><input type="text" name="kitab_yang_pernah_dikaji" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Keluhan Sakit</label><textarea name="keluhan_sakit" rows="2" class="form-control"></textarea></div>
            <div class="col-md-6"><label class="form-label">Pengobatan</label><textarea name="pengobatan" rows="2" class="form-control"></textarea></div>
            <div class="col-md-4"><label class="form-label">Tanggal Masuk</label><input type="date" name="tanggal_masuk" class="form-control"></div>
            <div class="col-md-8"><label class="form-label">Alasan Mondok</label><input type="text" name="alasan_mondok" class="form-control"></div>
            <div class="col-md-6">
                <label class="form-label">Atas Keinginan (centang)</label>
                <div class="d-flex flex-wrap gap-3">
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="atas_keinginan[]" value="Santri Sendiri" id="atas-1"><label class="form-check-label" for="atas-1">Santri Sendiri</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="atas_keinginan[]" value="Orang Tua" id="atas-2"><label class="form-check-label" for="atas-2">Orang Tua</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="atas_keinginan[]" value="Wali" id="atas-3"><label class="form-check-label" for="atas-3">Wali</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="atas_keinginan[]" value="Lainnya" id="atas-4"><label class="form-check-label" for="atas-4">Lainnya</label></div>
                </div>
            </div>
            <div class="col-md-6"><label class="form-label">Mengapa Nailul</label><input type="text" name="mengapa_nailul" class="form-control"></div>
                </div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-success">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const toggle = document.getElementById('toggle-jati-diri');
        const section = document.getElementById('jati-diri-fields');
        if (!toggle || !section) return;
        function syncSection() {
            section.style.display = toggle.checked ? '' : 'none';
        }
        toggle.addEventListener('change', syncSection);
        syncSection();
    })();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
