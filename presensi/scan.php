<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../helpers/app.php';

require_roles(['admin', 'pengurus', 'petugas_absensi']);

if (!table_exists($pdo, 'presensi')) {
    set_flash('error', 'Tabel presensi belum ada. Jalankan schema_presensi.sql di phpMyAdmin.');
    header('Location: /absensi/dashboard.php');
    exit;
}

$resultMessage = null;
$resultType = 'success';
$today = date('Y-m-d');
$nowTime = date('H:i:s');
$createdBy = (int) ($_SESSION['user']['id'] ?? 1);

if (table_exists($pdo, 'pembimbing')) {
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS presensi_pembimbing (
            id INT AUTO_INCREMENT PRIMARY KEY,
            pembimbing_id INT NOT NULL,
            kegiatan_id INT NULL,
            tanggal DATE NOT NULL,
            jam TIME NOT NULL,
            jenis_scan ENUM("DATANG","PULANG") NOT NULL DEFAULT "DATANG",
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (pembimbing_id) REFERENCES pembimbing(id) ON DELETE CASCADE
        )
    ');
    try { $pdo->exec('ALTER TABLE presensi_pembimbing ADD COLUMN IF NOT EXISTS kegiatan_id INT NULL AFTER pembimbing_id'); } catch (PDOException $e) {}
    ensure_jadwal_kegiatan_tempat($pdo);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['scan_source'] ?? '') !== 'camera') {
        $resultType = 'warning';
        $resultMessage = 'Input manual dinonaktifkan. Silakan gunakan scan kamera.';
    } else {
    $code = trim($_POST['kode_qr'] ?? '');
    if ($code !== '') {
        $find = $pdo->prepare('SELECT * FROM santri WHERE qr = :code OR nis = :code LIMIT 1');
        $find->execute(['code' => $code]);
        $santri = $find->fetch();

        $pembimbing = null;
        if (!$santri && table_exists($pdo, 'pembimbing')) {
            $findP = $pdo->prepare('SELECT id, nama_pembimbing FROM pembimbing WHERE qr = :code OR nip = :code LIMIT 1');
            $findP->execute(['code' => $code]);
            $pembimbing = $findP->fetch() ?: null;
        }

        if (!$santri && !$pembimbing) {
            $resultType = 'warning';
            $resultMessage = 'Peringatan: kode QR tidak terdaftar (santri maupun pembimbing).';
        } elseif ($santri) {
            $tanggal = date('Y-m-d');
            $jam = date('H:i:s');
            $hijri = get_hijri_year_month($tanggal);
            $kegiatan = activity_for_tingkatan($pdo, (string) ($santri['tingkatan'] ?? ''), $tanggal, $jam);
            if (!$kegiatan) {
                $resultType = 'warning';
                $resultMessage = 'Peringatan: scan di luar jadwal aktif untuk tingkatan ' . ($santri['tingkatan'] ?: '-') . '.';
                goto end_scan_process;
            }
            $kegiatanId = isset($kegiatan['id']) ? (int) $kegiatan['id'] : null;
            $lateThreshold = (int) app_setting($pdo, 'batas_telat_menit', '15');
            $catatan = null;
            if ($kegiatan && $lateThreshold > 0 && isset($kegiatan['jam_mulai']) && $kegiatan['jam_mulai'] !== null) {
                $start = DateTime::createFromFormat('H:i:s', $kegiatan['jam_mulai']);
                $current = DateTime::createFromFormat('H:i:s', $jam);
                if ($start && $current) {
                    $thresholdTime = (clone $start)->modify('+' . $lateThreshold . ' minutes');
                    if ($current > $thresholdTime) {
                        $diff = $current->getTimestamp() - $thresholdTime->getTimestamp();
                        $catatan = 'Terlambat ' . ceil($diff / 60) . ' menit';
                    }
                }
            }

            $existingStmt = $pdo->prepare('
                SELECT id, status_presensi
                FROM presensi
                WHERE santri_id = :santri_id
                  AND tanggal_presensi = :tanggal_presensi
                  AND (
                        (:kegiatan_id IS NULL AND kegiatan_id IS NULL)
                        OR kegiatan_id = :kegiatan_id
                  )
                ORDER BY id DESC
                LIMIT 1
            ');
            $existingStmt->execute([
                'santri_id' => (int) $santri['id'],
                'tanggal_presensi' => $tanggal,
                'kegiatan_id' => $kegiatanId,
            ]);
            $existing = $existingStmt->fetch();
            if ($existing) {
                $existingStatus = strtoupper((string) ($existing['status_presensi'] ?? ''));
                if ($existingStatus === 'HADIR') {
                    $resultType = 'warning';
                    $resultMessage = 'Presensi sudah tercatat untuk kegiatan aktif ini: ' . $santri['nama_santri'] . '.';
                    goto end_scan_process;
                }
                $update = $pdo->prepare('
                    UPDATE presensi
                    SET jam_presensi = :jam_presensi, status_presensi = "HADIR", kalender_hijriyah = :kalender_hijriyah, created_by = :created_by, catatan = :catatan
                    WHERE id = :id
                ');
                $update->execute([
                    'id' => (int) $existing['id'],
                    'jam_presensi' => $jam,
                    'kalender_hijriyah' => $hijri,
                    'created_by' => $createdBy,
                    'catatan' => $catatan,
                ]);
            } else {
                $insert = $pdo->prepare('
                    INSERT INTO presensi (santri_id, kegiatan_id, tanggal_presensi, jam_presensi, status_presensi, kalender_hijriyah, created_by, catatan)
                    VALUES (:santri_id, :kegiatan_id, :tanggal_presensi, :jam_presensi, :status_presensi, :kalender_hijriyah, :created_by, :catatan)
                ');
                $insert->execute([
                    'santri_id' => (int) $santri['id'],
                    'kegiatan_id' => $kegiatanId,
                    'tanggal_presensi' => $tanggal,
                    'jam_presensi' => $jam,
                    'status_presensi' => 'HADIR',
                    'kalender_hijriyah' => $hijri,
                    'created_by' => $createdBy,
                    'catatan' => $catatan,
                ]);
            }

            $resultType = 'success';
            $resultMessage = 'Santri hadir: ' . $santri['nama_santri'] . ' (' . ($santri['tingkatan'] ?: '-') . ').';
            $namaKeg = (string) ($kegiatan['nama_kegiatan'] ?? '');
            $tempatKeg = trim((string) ($kegiatan['tempat'] ?? ''));
            if ($namaKeg !== '') {
                $resultMessage .= ' Kegiatan: ' . $namaKeg;
            }
            if ($tempatKeg !== '') {
                $resultMessage .= ' — Tempat: ' . $tempatKeg;
            }
        } else {
            $tanggal = date('Y-m-d');
            $jam = date('H:i:s');
            $hariKe = (int) date('N');
            $jadwalAktifStmt = $pdo->prepare('
                SELECT j.kegiatan_id, k.nama_kegiatan, j.tempat
                FROM jadwal_kegiatan j
                INNER JOIN kegiatan k ON k.id = j.kegiatan_id
                WHERE j.pembimbing_id = :pembimbing_id
                  AND (j.hari_ke = 0 OR j.hari_ke = :hari_ke)
                  AND :jam_now BETWEEN j.jam_mulai AND j.jam_selesai
                  AND k.is_active = 1
                ORDER BY j.jam_mulai ASC
                LIMIT 1
            ');
            $jadwalAktifStmt->execute([
                'pembimbing_id' => (int) $pembimbing['id'],
                'hari_ke' => $hariKe,
                'jam_now' => $jam,
            ]);
            $jadwalAktif = $jadwalAktifStmt->fetch();
            if (!$jadwalAktif) {
                $resultType = 'warning';
                $resultMessage = 'Tidak ada kegiatan aktif untuk pembimbing "' . $pembimbing['nama_pembimbing'] . '" pada jam sekarang.';
                goto end_scan_process;
            }
            $check = $pdo->prepare('
                SELECT id
                FROM presensi_pembimbing
                WHERE pembimbing_id = :id
                  AND kegiatan_id = :kegiatan_id
                  AND tanggal = :tgl
                LIMIT 1
            ');
            $check->execute([
                'id' => (int) $pembimbing['id'],
                'kegiatan_id' => (int) $jadwalAktif['kegiatan_id'],
                'tgl' => $tanggal,
            ]);
            $existsThisKegiatan = $check->fetch();
            if ($existsThisKegiatan) {
                $resultType = 'warning';
                $resultMessage = 'Presensi pembimbing "' . $pembimbing['nama_pembimbing'] . '" sudah tercatat untuk kegiatan "' . (string) $jadwalAktif['nama_kegiatan'] . '".';
                goto end_scan_process;
            }
            $ins = $pdo->prepare('
                INSERT INTO presensi_pembimbing (pembimbing_id, kegiatan_id, tanggal, jam, jenis_scan, created_by)
                VALUES (:id, :kegiatan_id, :tgl, :jam, "DATANG", :by)
            ');
            $ins->execute([
                'id' => (int) $pembimbing['id'],
                'kegiatan_id' => (int) $jadwalAktif['kegiatan_id'],
                'tgl' => $tanggal,
                'jam' => $jam,
                'by' => $createdBy,
            ]);
            $resultType = 'success';
            $resultMessage = 'Pembimbing hadir: ' . $pembimbing['nama_pembimbing'] . ' — Kegiatan ' . (string) $jadwalAktif['nama_kegiatan'];
            $tempat = trim((string) ($jadwalAktif['tempat'] ?? ''));
            if ($tempat !== '') {
                $resultMessage .= ' (Tempat: ' . $tempat . ')';
            }
        }
    }
    }
}
end_scan_process:

$todayDate = date('Y-m-d');
$todayRowsStmt = $pdo->prepare('
    SELECT p.jam_presensi AS jam, p.status_presensi AS status, s.nama_santri AS nama, s.tingkatan AS info, "Santri" AS jenis
    FROM presensi p
    INNER JOIN santri s ON s.id = p.santri_id
    WHERE p.tanggal_presensi = :tanggal
    ORDER BY p.id DESC
    LIMIT 20
');
$todayRowsStmt->execute(['tanggal' => $todayDate]);
$todaySantri = $todayRowsStmt->fetchAll();

$todayPembimbing = [];
if (table_exists($pdo, 'presensi_pembimbing')) {
    $todayRowsP = $pdo->prepare('
        SELECT pp.jam AS jam, "HADIR" AS status, b.nama_pembimbing AS nama, COALESCE(k.nama_kegiatan, "-") AS info, "Pembimbing" AS jenis
        FROM presensi_pembimbing pp
        INNER JOIN pembimbing b ON b.id = pp.pembimbing_id
        LEFT JOIN kegiatan k ON k.id = pp.kegiatan_id
        WHERE pp.tanggal = :tanggal
        ORDER BY pp.id DESC
        LIMIT 20
    ');
    $todayRowsP->execute(['tanggal' => $todayDate]);
    $todayPembimbing = $todayRowsP->fetchAll();
}

$todayRows = array_merge($todaySantri, $todayPembimbing);
usort($todayRows, static function ($a, $b): int {
    return strcmp((string) ($b['jam'] ?? ''), (string) ($a['jam'] ?? ''));
});
$todayRows = array_slice($todayRows, 0, 30);

$pageTitle = 'Scan Presensi';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div>
                        <h1 class="h5 mb-1">Scan Presensi</h1>
                        <p class="small text-muted mb-0">Arahkan QR santri atau pembimbing ke kamera.</p>
                    </div>
                    <span class="badge text-bg-success">Kamera otomatis aktif</span>
                </div>
                <?php if ($resultMessage): ?>
                    <div class="alert alert-<?= htmlspecialchars($resultType) ?>"><?= htmlspecialchars($resultMessage) ?></div>
                <?php endif; ?>
                <form method="post" id="form-scan-presensi" class="visually-hidden">
                    <input type="text" id="kode_qr" name="kode_qr" required readonly>
                    <input type="hidden" name="scan_source" id="scan_source" value="">
                </form>
                <div id="camera-status" class="alert alert-danger py-2 small mb-2 d-none"></div>
                <div id="camera-help" class="card border-danger mb-2 d-none">
                    <div class="card-body py-2">
                        <div class="small fw-semibold text-danger mb-1">Izin kamera dibutuhkan</div>
                        <div class="small mb-2">Di Chrome HP: ketuk ikon gembok -&gt; Izin -&gt; Kamera -&gt; Izinkan, lalu muat ulang halaman.</div>
                        <button type="button" class="btn btn-sm btn-outline-danger mb-2" id="btn-open-camera-help">Buka panduan izin</button>
                        <div class="small text-muted d-none" id="camera-help-steps">
                            Android: Chrome -&gt; ikon gembok -&gt; Permissions -&gt; Camera -&gt; Allow.<br>
                            iPhone: Settings -&gt; Chrome -&gt; Camera -&gt; ON, lalu refresh halaman ini.
                        </div>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-warning mb-2 d-none" id="btn-retry-camera">Coba lagi kamera</button>
                <div id="qr-reader" class="border rounded p-2 mb-2 bg-white scan-camera-box"></div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-primary btn-sm" id="btn-start-camera">Mulai ulang</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btn-stop-camera">Stop kamera</button>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h2 class="h5 mb-0">Log presensi hari ini</h2>
                    <span class="small text-muted"><?= htmlspecialchars(date('d/m/Y')) ?></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-striped table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Jam</th>
                                <th>Jenis</th>
                                <th>Nama</th>
                                <th>Tingkatan / Kegiatan</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($todayRows): ?>
                                <?php foreach ($todayRows as $row): ?>
                                    <?php $jenis = (string) ($row['jenis'] ?? ''); ?>
                                    <tr>
                                        <td class="font-monospace"><?= htmlspecialchars(substr((string) ($row['jam'] ?? ''), 0, 5)) ?></td>
                                        <td>
                                            <span class="badge text-bg-<?= $jenis === 'Pembimbing' ? 'primary' : 'success' ?>"><?= htmlspecialchars($jenis) ?></span>
                                        </td>
                                        <td class="fw-semibold"><?= htmlspecialchars((string) ($row['nama'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars((string) ($row['info'] ?: '-')) ?></td>
                                        <td><span class="badge text-bg-light text-dark border"><?= htmlspecialchars((string) ($row['status'] ?? 'HADIR')) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted">Belum ada scan hari ini.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
    (function () {
        const input = document.getElementById('kode_qr');
        const form = document.getElementById('form-scan-presensi');
        const startBtn = document.getElementById('btn-start-camera');
        const stopBtn = document.getElementById('btn-stop-camera');
        const statusEl = document.getElementById('camera-status');
        const helpBox = document.getElementById('camera-help');
        const helpToggleBtn = document.getElementById('btn-open-camera-help');
        const helpSteps = document.getElementById('camera-help-steps');
        const retryBtn = document.getElementById('btn-retry-camera');
        const qrReader = new Html5Qrcode('qr-reader');
        let scanning = false;
        let lastCode = '';
        let lastTime = 0;
        let selectedCameraId = null;
        let hitCount = 0;

        function beepSuccess() {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const oscillator = ctx.createOscillator();
            const gainNode = ctx.createGain();
            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(880, ctx.currentTime);
            gainNode.gain.setValueAtTime(0.001, ctx.currentTime);
            gainNode.gain.exponentialRampToValueAtTime(0.2, ctx.currentTime + 0.01);
            gainNode.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.18);
            oscillator.connect(gainNode);
            gainNode.connect(ctx.destination);
            oscillator.start();
            oscillator.stop(ctx.currentTime + 0.2);
        }

        async function startScan() {
            if (scanning) {
                return;
            }
            if (!window.isSecureContext) {
                if (statusEl) {
                    statusEl.className = 'alert alert-danger py-2 small mb-2';
                    statusEl.textContent = 'Kamera butuh HTTPS atau localhost. Akses saat ini bukan secure context.';
                }
                if (helpBox) {
                    helpBox.classList.remove('d-none');
                }
                if (retryBtn) {
                    retryBtn.classList.remove('d-none');
                }
                return;
            }
            try {
                await qrReader.start(
                    selectedCameraId || { facingMode: 'environment' },
                    {
                        fps: 14,
                        qrbox: { width: 240, height: 240 },
                        aspectRatio: 1.0,
                        disableFlip: false,
                    },
                    onScanSuccess
                );
                scanning = true;
                if (statusEl) statusEl.classList.add('d-none');
                if (helpBox) {
                    helpBox.classList.add('d-none');
                }
                if (retryBtn) {
                    retryBtn.classList.add('d-none');
                }
            } catch (err) {
                if (statusEl) {
                    statusEl.className = 'alert alert-danger py-2 small mb-2';
                    statusEl.textContent = 'Gagal akses kamera: ' + (err && err.message ? err.message : String(err));
                }
                if (helpBox) {
                    helpBox.classList.remove('d-none');
                }
                if (retryBtn) {
                    retryBtn.classList.remove('d-none');
                }
            }
        }

        async function stopScan() {
            if (!scanning) {
                return;
            }
            try {
                await qrReader.stop();
            } catch (err) {
                console.log(err);
            }
            scanning = false;
        }

        async function preloadCameraPermission() {
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } } });
                stream.getTracks().forEach(function (track) { track.stop(); });
            } catch (err) {
                // Keep silent; status will be shown when scanner start fails
            }
        }

        preloadCameraPermission().then(function () {
            if (!window.isSecureContext) {
                throw new Error('Insecure context');
            }
            return Html5Qrcode.getCameras();
        }).then(function (devices) {
            if (!devices || devices.length === 0) {
                if (statusEl) {
                    statusEl.className = 'alert alert-warning py-2 small mb-2';
                    statusEl.textContent = 'Perangkat kamera tidak ditemukan.';
                }
                if (helpBox) {
                    helpBox.classList.remove('d-none');
                }
                return;
            }
            selectedCameraId = devices[0].id;
            const backCam = devices.find(function (d) {
                return /back|rear|environment|belakang/i.test(d.label || '');
            });
            if (backCam) {
                selectedCameraId = backCam.id;
            }
            startScan();
        }).catch(function () {
            if (statusEl) {
                statusEl.className = 'alert alert-danger py-2 small mb-2';
                statusEl.textContent = window.isSecureContext
                    ? 'Gagal akses kamera. Pastikan izin kamera Chrome aktif.'
                    : 'Kamera diblokir karena akses HTTP biasa. Gunakan HTTPS/tunnel atau localhost.';
            }
            if (helpBox) {
                helpBox.classList.remove('d-none');
            }
            if (retryBtn) {
                retryBtn.classList.remove('d-none');
            }
        });

        if (helpToggleBtn && helpSteps) {
            helpToggleBtn.addEventListener('click', function () {
                helpSteps.classList.toggle('d-none');
            });
        }

        if (retryBtn) {
            retryBtn.addEventListener('click', function () {
                stopScan().then(startScan);
            });
        }

        function onScanSuccess(decodedText) {
            const now = Date.now();
            if (decodedText === lastCode) {
                hitCount += 1;
            } else {
                hitCount = 1;
                lastCode = decodedText;
            }
            if (hitCount < 2) {
                return;
            }
            if (decodedText === lastCode && now - lastTime < 3000) {
                return;
            }
            lastCode = decodedText;
            lastTime = now;
            beepSuccess();
            input.value = decodedText;
            document.getElementById('scan_source').value = 'camera';
            form.submit();
        }

        startBtn.addEventListener('click', function () {
            startScan();
        });

        stopBtn.addEventListener('click', function () {
            stopScan();
        });

        window.addEventListener('beforeunload', function () {
            if (scanning) {
                qrReader.stop().catch(function () {});
            }
        });
    })();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
