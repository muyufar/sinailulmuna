<?php

function app_setting(PDO $pdo, string $key, ?string $default = null): ?string
{
    if (!table_exists($pdo, 'app_settings')) {
        return $default;
    }

    $statement = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = :setting_key LIMIT 1');
    $statement->execute(['setting_key' => $key]);
    $value = $statement->fetchColumn();

    return $value !== false ? (string) $value : $default;
}

function save_setting(PDO $pdo, string $key, string $value): void
{
    $statement = $pdo->prepare('
        INSERT INTO app_settings (setting_key, setting_value)
        VALUES (:setting_key, :setting_value)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ');
    $statement->execute([
        'setting_key' => $key,
        'setting_value' => $value,
    ]);
}

function islamic_calendar_locale(): string
{
    return 'en_US@calendar=islamic-umalqura';
}

function get_hijri_year_month(string $date): string
{
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        $timestamp = time();
    }
    if (!class_exists('IntlDateFormatter')) {
        return date('Y-m', $timestamp);
    }

    $formatter = new IntlDateFormatter(
        islamic_calendar_locale(),
        IntlDateFormatter::NONE,
        IntlDateFormatter::NONE,
        date_default_timezone_get(),
        IntlDateFormatter::TRADITIONAL,
        'yyyy-MM'
    );
    $formatted = $formatter->format($timestamp);
    if (is_string($formatted) && preg_match('/^\d{4}-\d{2}$/', $formatted)) {
        return $formatted;
    }

    // Fallback ke varian kalender islamic default bila umalqura tidak tersedia.
    $fallbackFormatter = new IntlDateFormatter(
        'id_ID@calendar=islamic',
        IntlDateFormatter::NONE,
        IntlDateFormatter::NONE,
        date_default_timezone_get(),
        IntlDateFormatter::TRADITIONAL,
        'yyyy-MM'
    );
    $fallback = $fallbackFormatter->format($timestamp);
    return is_string($fallback) && preg_match('/^\d{4}-\d{2}$/', $fallback) ? $fallback : date('Y-m', $timestamp);
}

function get_hijri_ym_from_gregorian_month(int $year, int $month): string
{
    $date = sprintf('%04d-%02d-01', $year, $month);
    return get_hijri_year_month($date);
}

function get_gregorian_range_from_hijri_month(int $hijriYear, int $hijriMonth): array
{
    $fallbackStart = sprintf('%04d-%02d-01', $hijriYear, $hijriMonth);
    $fallbackEnd = date('Y-m-t', strtotime($fallbackStart));
    if (!class_exists('IntlCalendar')) {
        return [$fallbackStart, $fallbackEnd];
    }

    $timezone = new DateTimeZone(date_default_timezone_get());
    $calendar = IntlCalendar::createInstance($timezone, islamic_calendar_locale());
    if (!$calendar) {
        return [$fallbackStart, $fallbackEnd];
    }

    $calendar->set(IntlCalendar::FIELD_YEAR, $hijriYear);
    $calendar->set(IntlCalendar::FIELD_MONTH, $hijriMonth - 1);
    $calendar->set(IntlCalendar::FIELD_DAY_OF_MONTH, 1);
    $calendar->set(IntlCalendar::FIELD_HOUR_OF_DAY, 0);
    $calendar->set(IntlCalendar::FIELD_MINUTE, 0);
    $calendar->set(IntlCalendar::FIELD_SECOND, 0);
    $startMs = $calendar->getTime();
    if ($startMs === false) {
        return [$fallbackStart, $fallbackEnd];
    }

    $nextCalendar = clone $calendar;
    $nextCalendar->add(IntlCalendar::FIELD_MONTH, 1);
    $nextStartMs = $nextCalendar->getTime();
    if ($nextStartMs === false) {
        return [$fallbackStart, $fallbackEnd];
    }

    $start = date('Y-m-d', (int) floor(((float) $startMs) / 1000));
    $end = date('Y-m-d', (int) floor((((float) $nextStartMs) - 86400000) / 1000));
    return [$start, $end];
}

function ensure_jadwal_kegiatan_tempat(PDO $pdo): void
{
    if (!table_exists($pdo, 'jadwal_kegiatan')) {
        return;
    }
    try {
        $pdo->exec('ALTER TABLE jadwal_kegiatan ADD COLUMN IF NOT EXISTS tempat VARCHAR(255) NULL');
    } catch (PDOException $e) {
        try {
            $pdo->exec('ALTER TABLE jadwal_kegiatan ADD COLUMN tempat VARCHAR(255) NULL');
        } catch (PDOException $e2) {
            $m2 = $e2->getMessage();
            if (stripos($m2, 'Duplicate column') !== false || strpos($m2, '1060') !== false) {
                return;
            }
            throw $e2;
        }
    }
}

function activity_for_tingkatan(PDO $pdo, string $tingkatan, string $date, string $time): ?array
{
    if (!table_exists($pdo, 'jadwal_kegiatan') || !table_exists($pdo, 'kegiatan')) {
        return null;
    }
    ensure_jadwal_kegiatan_tempat($pdo);

    $day = date('N', strtotime($date));
    $statement = $pdo->prepare('
        SELECT k.id, k.nama_kegiatan, j.jam_mulai, j.jam_selesai, j.tempat
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id
        WHERE (j.tingkatan = :tingkatan OR j.tingkatan = "Semua Tingkatan")
          AND (j.hari_ke = 0 OR j.hari_ke = :hari_ke)
          AND :jam_now BETWEEN j.jam_mulai AND j.jam_selesai
          AND k.is_active = 1
        LIMIT 1
    ');
    $statement->execute([
        'tingkatan' => $tingkatan,
        'hari_ke' => $day,
        'jam_now' => $time,
    ]);

    $result = $statement->fetch();
    return $result ?: null;
}

function resolve_wa_endpoint(string $endpoint, string $token): string
{
    $endpoint = trim($endpoint);
    if ($endpoint !== '') {
        $normalized = $endpoint;
        if (!preg_match('#^https?://#i', $normalized)) {
            $normalized = 'https://' . ltrim($normalized, '/');
        }

        $parts = parse_url($normalized);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        // Banyak kasus URL panel/login Fonnte (mis. md.fonnte.com/new/login.php).
        // Paksa ke endpoint API resmi agar token-only tetap jalan.
        if (strpos($host, 'fonnte.com') !== false || strpos($host, 'fonte') !== false) {
            if ($host !== 'api.fonnte.com' || stripos($path, '/send') === false) {
                return 'https://api.fonnte.com/send';
            }
        }

        return $normalized;
    }

    // Jika hanya token yang diisi, gunakan endpoint default Fonnte.
    if (trim($token) !== '') {
        return 'https://api.fonnte.com/send';
    }

    return '';
}

function send_wa_message_with_result(PDO $pdo, string $phone, string $message, array $override = []): array
{
    $endpoint = isset($override['endpoint']) ? trim((string) $override['endpoint']) : app_setting($pdo, 'wa_gateway_url', '');
    $token = isset($override['token']) ? trim((string) $override['token']) : app_setting($pdo, 'wa_gateway_token', '');
    $sender = isset($override['sender']) ? trim((string) $override['sender']) : app_setting($pdo, 'wa_sender', '');
    $endpoint = resolve_wa_endpoint($endpoint, $token);
    $phone = normalize_wa_phone($phone);

    if ($endpoint === '' || $phone === '') {
        return [
            'success' => false,
            'http_code' => 0,
            'error' => $endpoint === '' ? 'WA gateway URL kosong.' : 'Nomor WA tidak valid.',
            'response' => '',
            'target' => $phone,
        ];
    }

    $payload = [
        'token' => $token,
        'sender' => $sender,
        'target' => $phone,
        'message' => $message,
    ];

    $ch = curl_init($endpoint);
    $isFonte = (bool) preg_match('/fonte|fonnte/i', $endpoint);
    $headers = [];
    if ($isFonte && $token !== '') {
        $headers[] = 'Authorization: ' . $token;
    }
    if ($isFonte) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $payload = [
            'token' => $token,
            'target' => $phone,
            'message' => $message,
            'countryCode' => '62',
        ];
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXREDIRS => 3,
    ]);
    $rawResponse = curl_exec($ch);
    $error = curl_error($ch);
    $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $responseHeaders = '';
    $response = '';
    if (is_string($rawResponse)) {
        $responseHeaders = substr($rawResponse, 0, $headerSize);
        $response = substr($rawResponse, $headerSize);
    }

    $isSuccess = $error === '' && $statusCode >= 200 && $statusCode < 300;
    // Redirect ke halaman login berarti endpoint salah/landing page, anggap gagal eksplisit.
    if (in_array($statusCode, [301, 302, 303, 307, 308], true)) {
        $isSuccess = false;
    }
    if ($isSuccess && is_string($response) && $response !== '') {
        $decoded = json_decode($response, true);
        if (is_array($decoded) && array_key_exists('status', $decoded)) {
            $statusValue = $decoded['status'];
            if ($statusValue === false || $statusValue === 0 || $statusValue === 'false') {
                $isSuccess = false;
            }
        }
    }

    $location = '';
    if ($responseHeaders !== '') {
        if (preg_match('/^Location:\s*(.+)$/mi', $responseHeaders, $matches)) {
            $location = trim((string) ($matches[1] ?? ''));
        }
    }
    $responseText = $error !== '' ? $error : (string) $response;
    if ($location !== '') {
        $responseText .= "\n[redirect] " . $location;
    }
    if (table_exists($pdo, 'wa_logs')) {
        $log = $pdo->prepare('
            INSERT INTO wa_logs (target_phone, message, response_text, is_success)
            VALUES (:target_phone, :message, :response_text, :is_success)
        ');
        $log->execute([
            'target_phone' => $phone,
            'message' => $message,
            'response_text' => $responseText,
            'is_success' => $isSuccess ? 1 : 0,
        ]);
    }

    return [
        'success' => $isSuccess,
        'http_code' => $statusCode,
        'error' => $error,
        'response' => $responseText,
        'target' => $phone,
    ];
}

function send_wa_message(PDO $pdo, string $phone, string $message): bool
{
    $result = send_wa_message_with_result($pdo, $phone, $message);
    return (bool) ($result['success'] ?? false);
}

function parse_phone_list(string $raw): array
{
    $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];
    $phones = [];
    foreach ($parts as $part) {
        $phone = normalize_wa_phone($part);
        if ($phone !== null && $phone !== '') {
            $phones[] = $phone;
        }
    }

    return array_values(array_unique($phones));
}

function normalize_wa_phone(string $phone): string
{
    $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
    if ($digits === '') {
        return '';
    }
    if (strpos($digits, '0') === 0) {
        return '62' . substr($digits, 1);
    }
    if (strpos($digits, '8') === 0) {
        return '62' . $digits;
    }
    return $digits;
}

function send_wa_bulk(PDO $pdo, string $phonesRaw, string $message): int
{
    $phones = parse_phone_list($phonesRaw);
    $sent = 0;
    foreach ($phones as $phone) {
        if (send_wa_message($pdo, $phone, $message)) {
            $sent++;
        }
    }

    return $sent;
}

function trigger_auto_wa_notifications(PDO $pdo): void
{
    if (!table_exists($pdo, 'app_settings') || !table_exists($pdo, 'presensi') || !table_exists($pdo, 'santri')) {
        return;
    }

    $pengurusWa = trim((string) app_setting($pdo, 'wa_pengurus', ''));
    if ($pengurusWa === '') {
        return;
    }

    $jamAutoWa = trim((string) app_setting($pdo, 'jam_kirim_wa_auto', ''));
    if ($jamAutoWa !== '' && date('H:i') < $jamAutoWa) {
        return;
    }

    $today = date('Y-m-d');
    $lastSentDate = trim((string) app_setting($pdo, 'wa_auto_last_sent_date', ''));
    if ($lastSentDate === $today) {
        return;
    }

    $threshold = max(1, (int) app_setting($pdo, 'batas_alpa_notif', '3'));
    $startMonth = date('Y-m-01');
    $endMonth = date('Y-m-t');

    $sqlWithKegiatan = '
        SELECT
            COALESCE(k.nama_kegiatan, "Tanpa kegiatan") AS nama_kegiatan,
            s.nama_santri,
            s.nis,
            s.tingkatan,
            COUNT(p.id) AS total_alpha
        FROM presensi p
        INNER JOIN santri s ON s.id = p.santri_id
        LEFT JOIN kegiatan k ON k.id = p.kegiatan_id
        WHERE p.status_presensi = "ALPA"
          AND p.tanggal_presensi BETWEEN :start_date AND :end_date
        GROUP BY COALESCE(p.kegiatan_id, 0), COALESCE(k.nama_kegiatan, "Tanpa kegiatan"), s.id, s.nama_santri, s.nis, s.tingkatan
        HAVING COUNT(p.id) >= :threshold
        ORDER BY nama_kegiatan ASC, total_alpha DESC, s.nama_santri ASC
        LIMIT 80
    ';
    $sqlNoKegiatan = '
        SELECT
            "Tanpa kegiatan" AS nama_kegiatan,
            s.nama_santri,
            s.nis,
            s.tingkatan,
            COUNT(p.id) AS total_alpha
        FROM presensi p
        INNER JOIN santri s ON s.id = p.santri_id
        WHERE p.status_presensi = "ALPA"
          AND p.tanggal_presensi BETWEEN :start_date AND :end_date
        GROUP BY s.id, s.nama_santri, s.nis, s.tingkatan
        HAVING COUNT(p.id) >= :threshold
        ORDER BY total_alpha DESC, s.nama_santri ASC
        LIMIT 80
    ';
    $stmt = $pdo->prepare(table_exists($pdo, 'kegiatan') ? $sqlWithKegiatan : $sqlNoKegiatan);
    $stmt->bindValue(':start_date', $startMonth);
    $stmt->bindValue(':end_date', $endMonth);
    $stmt->bindValue(':threshold', $threshold, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    if (!$rows) {
        return;
    }

    $tsPeriode = strtotime($startMonth) ?: time();
    $namaBulanId = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $periodeLabel = ($namaBulanId[(int) date('n', $tsPeriode)] ?? date('F', $tsPeriode)) . ' ' . date('Y', $tsPeriode);
    if (class_exists('IntlDateFormatter')) {
        $fmt = new IntlDateFormatter('id_ID', IntlDateFormatter::FULL, IntlDateFormatter::NONE, date_default_timezone_get(), IntlDateFormatter::GREGORIAN, 'LLLL yyyy');
        $periodeLabel = $fmt->format($tsPeriode) ?: $periodeLabel;
    }

    $message = wa_format_rekap_alpa_per_kegiatan($pdo, $periodeLabel, $threshold, $rows);

    $sent = send_wa_bulk($pdo, $pengurusWa, $message);
    if ($sent > 0) {
        save_setting($pdo, 'wa_auto_last_sent_date', $today);
        save_setting($pdo, 'wa_auto_last_sent_at', date('Y-m-d H:i:s'));
    }
}

function ensure_point_tables(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS point_rules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            kode_rule VARCHAR(40) NOT NULL UNIQUE,
            kategori VARCHAR(80) NOT NULL,
            nama_rule VARCHAR(150) NOT NULL,
            bobot_poin INT NOT NULL DEFAULT 0,
            contoh_pelanggaran TEXT NULL,
            urutan INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ');
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS point_sanctions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ambang_poin INT NOT NULL,
            tindakan TEXT NOT NULL,
            urutan INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ');
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS point_ledger (
            id INT AUTO_INCREMENT PRIMARY KEY,
            santri_id INT NOT NULL,
            tanggal DATE NOT NULL,
            jenis_perubahan ENUM("PLUS","MINUS") NOT NULL DEFAULT "PLUS",
            point_delta INT NOT NULL,
            rule_id INT NULL,
            sumber_data VARCHAR(40) NOT NULL DEFAULT "MANUAL",
            reference_presensi_id INT NULL,
            keterangan TEXT NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_point_source_ref (sumber_data, reference_presensi_id),
            INDEX idx_point_santri_tanggal (santri_id, tanggal),
            CONSTRAINT fk_point_ledger_santri FOREIGN KEY (santri_id) REFERENCES santri(id) ON DELETE CASCADE,
            CONSTRAINT fk_point_ledger_rule FOREIGN KEY (rule_id) REFERENCES point_rules(id) ON DELETE SET NULL
        )
    ');
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS point_followups (
            id INT AUTO_INCREMENT PRIMARY KEY,
            santri_id INT NOT NULL,
            periode_bulan TINYINT NOT NULL,
            periode_tahun SMALLINT NOT NULL,
            total_poin INT NOT NULL DEFAULT 0,
            tindakan VARCHAR(120) NOT NULL,
            durasi_keterangan VARCHAR(120) NULL,
            keterangan TEXT NULL,
            status_tindak ENUM("BELUM","PROSES","SELESAI") NOT NULL DEFAULT "BELUM",
            bukti_tindak TEXT NULL,
            handled_by_user_id INT NULL,
            handled_by_nama VARCHAR(120) NOT NULL,
            tanggal_tindak DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_followup_periode (periode_tahun, periode_bulan),
            INDEX idx_followup_santri (santri_id),
            CONSTRAINT fk_point_followups_santri FOREIGN KEY (santri_id) REFERENCES santri(id) ON DELETE CASCADE
        )
    ');
    $pdo->exec('ALTER TABLE point_followups ADD COLUMN IF NOT EXISTS status_tindak ENUM("BELUM","PROSES","SELESAI") NOT NULL DEFAULT "BELUM"');
    $pdo->exec('ALTER TABLE point_followups ADD COLUMN IF NOT EXISTS bukti_tindak TEXT NULL');

    $rulesCount = (int) $pdo->query('SELECT COUNT(*) FROM point_rules')->fetchColumn();
    if ($rulesCount === 0) {
        $defaults = [
            ['A_SANGAT_BERAT', 'A. Sangat Berat', 'Pelanggaran sangat berat', 25, 'Percintaan, Pencurian, Perkelahian, Perjudian, Narkoba/Miras, Asusila.', 10],
            ['B_BERAT_15', 'B. Berat', 'Pelanggaran berat', 15, 'Membawa HP/Elektronik tanpa izin, kendaraan tanpa izin, ghosob, masuk asrama lawan jenis.', 20],
            ['B_BERAT_10', 'B. Berat', 'Pelanggaran berat level 2', 10, 'Bolos ngaji/belajar/mujahadah, merusak fasilitas, kata kasar, tidur saat kegiatan sama.', 30],
            ['C_SEDANG_5', 'C. Sedang', 'Pelanggaran sedang', 5, 'Keluar tanpa izin, ngiras/ngendong, bermain catur/kartu, meminjam dipan.', 40],
            ['C_SEDANG_3', 'C. Sedang', 'Pelanggaran sedang level 2', 3, 'Tidak piket, gaduh, tidur saat kegiatan.', 50],
            ['D_RINGAN_1', 'D. Ringan', 'Pelanggaran ringan', 1, 'Peci non-hitam, lengan pendek saat sholat, rambut/model tidak lazim, geland/kalung, sampah.', 60],
        ];
        $insertRule = $pdo->prepare('
            INSERT INTO point_rules (kode_rule, kategori, nama_rule, bobot_poin, contoh_pelanggaran, urutan)
            VALUES (:kode_rule, :kategori, :nama_rule, :bobot_poin, :contoh_pelanggaran, :urutan)
        ');
        foreach ($defaults as $row) {
            $insertRule->execute([
                'kode_rule' => $row[0],
                'kategori' => $row[1],
                'nama_rule' => $row[2],
                'bobot_poin' => $row[3],
                'contoh_pelanggaran' => $row[4],
                'urutan' => $row[5],
            ]);
        }
    }

    $sanctionCount = (int) $pdo->query('SELECT COUNT(*) FROM point_sanctions')->fetchColumn();
    if ($sanctionCount === 0) {
        $sanctions = [
            [10, 'Pilihan: Membaca Al-Quran 2 juz, Mujahadah 1 jam, atau 1 jam bersih-bersih.', 10],
            [25, 'Wajib gundul (putra)/kerudung disiplin (putri). Pilihan: berdiri 2 jam, baca Yasin 2 jam, Mujahadah 2 jam, atau 2 jam bersih-bersih.', 20],
            [50, 'Surat Peringatan 1 (SP1). Wajib gundul/kerudung disiplin. Pilihan: baca Yasin 3 jam, Al-Quran 5 juz, Mujahadah 3 jam, atau 3 jam bersih-bersih.', 30],
            [75, 'Surat Peringatan 2 (SP2) dan pemanggilan orang tua. Wajib gundul/kerudung disiplin. Pilihan: baca Yasin 4 jam, Al-Quran 7 juz, Mujahadah 4 jam, atau 4 jam bersih-bersih.', 40],
            [100, 'Sanksi final: dikeluarkan dari pesantren. Wajib gundul/kerudung disiplin hingga dijemput. Pilihan: baca Yasin 5 jam, Al-Quran 9 juz, Mujahadah 5 jam, atau 5 jam bersih-bersih.', 50],
        ];
        $insertSanction = $pdo->prepare('
            INSERT INTO point_sanctions (ambang_poin, tindakan, urutan)
            VALUES (:ambang_poin, :tindakan, :urutan)
        ');
        foreach ($sanctions as $item) {
            $insertSanction->execute([
                'ambang_poin' => $item[0],
                'tindakan' => $item[1],
                'urutan' => $item[2],
            ]);
        }
    }
}

function poin_ambang_sanksi_minimum(PDO $pdo): int
{
    if (!table_exists($pdo, 'point_sanctions')) {
        return 10;
    }
    $v = $pdo->query('SELECT MIN(ambang_poin) FROM point_sanctions WHERE is_active = 1')->fetchColumn();
    if ($v === false || $v === null) {
        return 10;
    }
    $m = (int) $v;

    return $m > 0 ? $m : 10;
}

/**
 * Status tindak lanjut terbaru per santri untuk periode bulan/tahun (berdasarkan id terbesar).
 *
 * @return array<int, string> santri_id => BELUM|PROSES|SELESAI
 */
function poin_latest_followup_status_map(PDO $pdo, int $month, int $year): array
{
    if (!table_exists($pdo, 'point_followups')) {
        return [];
    }
    $st = $pdo->prepare('
        SELECT pf.santri_id, pf.status_tindak
        FROM point_followups pf
        INNER JOIN (
            SELECT santri_id, MAX(id) AS mid
            FROM point_followups
            WHERE periode_bulan = :m AND periode_tahun = :y
            GROUP BY santri_id
        ) t ON t.mid = pf.id
    ');
    $st->execute(['m' => $month, 'y' => $year]);
    $map = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $map[(int) $r['santri_id']] = strtoupper((string) $r['status_tindak']);
    }

    return $map;
}

/**
 * Santri dengan total poin periode >= ambang sanksi aktif terendah,
 * yang belum ditangani: tidak ada tindak lanjut atau status terakhir bukan SELESAI.
 *
 * @return list<array{santri_id:int,nis:string,nama_santri:string,tingkatan:?string,total_poin:int|string}>
 */
function poin_santri_perlu_tindakan(PDO $pdo, int $month, int $year, ?string $tingkatanFilter = null): array
{
    if (!table_exists($pdo, 'point_ledger')) {
        return [];
    }
    $ambangMin = poin_ambang_sanksi_minimum($pdo);
    $start = sprintf('%04d-%02d-01', $year, $month);
    $end = date('Y-m-t', strtotime($start));
    $statusMap = poin_latest_followup_status_map($pdo, $month, $year);

    $stmt = $pdo->prepare('
        SELECT s.id AS santri_id, s.nis, s.nama_santri, s.tingkatan,
            COALESCE(SUM(pl.point_delta), 0) AS total_poin
        FROM santri s
        LEFT JOIN point_ledger pl ON pl.santri_id = s.id AND pl.tanggal BETWEEN :a AND :b
        GROUP BY s.id, s.nis, s.nama_santri, s.tingkatan
        HAVING total_poin >= :ambang
        ORDER BY total_poin DESC, s.nama_santri ASC
    ');
    $stmt->execute(['a' => $start, 'b' => $end, 'ambang' => $ambangMin]);
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($tingkatanFilter !== null && $tingkatanFilter !== '') {
            if (strcasecmp((string) ($row['tingkatan'] ?? ''), $tingkatanFilter) !== 0) {
                continue;
            }
        }
        $sid = (int) $row['santri_id'];
        if (($statusMap[$sid] ?? '') === 'SELESAI') {
            continue;
        }
        $out[] = $row;
    }

    return $out;
}

function sync_points_from_presensi(PDO $pdo, int $createdBy): int
{
    if (!table_exists($pdo, 'presensi') || !table_exists($pdo, 'point_ledger')) {
        return 0;
    }

    $pointAlpa = (int) app_setting($pdo, 'point_auto_alpa', '5');
    $pointTelat = (int) app_setting($pdo, 'point_auto_telat', '1');
    $insert = $pdo->prepare('
        INSERT INTO point_ledger (santri_id, tanggal, jenis_perubahan, point_delta, sumber_data, reference_presensi_id, keterangan, created_by)
        VALUES (:santri_id, :tanggal, "PLUS", :point_delta, :sumber_data, :reference_presensi_id, :keterangan, :created_by)
    ');

    $added = 0;
    if ($pointAlpa > 0) {
        $alpaRows = $pdo->query('
            SELECT p.id, p.santri_id, p.tanggal_presensi
            FROM presensi p
            LEFT JOIN point_ledger pl ON pl.sumber_data = "PRESENSI_ALPA_AUTO" AND pl.reference_presensi_id = p.id
            WHERE p.status_presensi = "ALPA"
              AND pl.id IS NULL
        ')->fetchAll();
        foreach ($alpaRows as $row) {
            $insert->execute([
                'santri_id' => (int) $row['santri_id'],
                'tanggal' => $row['tanggal_presensi'],
                'point_delta' => $pointAlpa,
                'sumber_data' => 'PRESENSI_ALPA_AUTO',
                'reference_presensi_id' => (int) $row['id'],
                'keterangan' => 'Auto poin dari presensi ALPA.',
                'created_by' => $createdBy,
            ]);
            $added++;
        }
    }

    if ($pointTelat > 0) {
        $telatRows = $pdo->query('
            SELECT p.id, p.santri_id, p.tanggal_presensi, p.catatan
            FROM presensi p
            LEFT JOIN point_ledger pl ON pl.sumber_data = "PRESENSI_TELAT_AUTO" AND pl.reference_presensi_id = p.id
            WHERE p.catatan LIKE "%Terlambat%"
              AND pl.id IS NULL
        ')->fetchAll();
        foreach ($telatRows as $row) {
            $insert->execute([
                'santri_id' => (int) $row['santri_id'],
                'tanggal' => $row['tanggal_presensi'],
                'point_delta' => $pointTelat,
                'sumber_data' => 'PRESENSI_TELAT_AUTO',
                'reference_presensi_id' => (int) $row['id'],
                'keterangan' => 'Auto poin dari presensi telat. ' . (string) ($row['catatan'] ?? ''),
                'created_by' => $createdBy,
            ]);
            $added++;
        }
    }

    return $added;
}

function santri_category(int $alphaCount, int $goodMax, int $mediumMax): string
{
    if ($alphaCount === 0) {
        return 'Bagus';
    }

    if ($alphaCount <= $goodMax) {
        return 'Baik';
    }

    if ($alphaCount <= $mediumMax) {
        return 'Sedang';
    }

    return 'Buruk';
}

function sanitize_db_column_name(string $name): string
{
    $column = strtolower(trim($name));
    $column = str_replace(['-', '/', '.'], '_', $column);
    $column = preg_replace('/\s+/', '_', $column) ?? $column;
    $column = preg_replace('/[^a-z0-9_]/', '', $column) ?? $column;
    return trim($column, '_');
}

/**
 * Menambah kolom pada tabel santri bila belum ada; mendukung server tanpa sintaks IF NOT EXISTS.
 */
function santri_add_column_if_missing(PDO $pdo, string $column, string $definition): void
{
    if (!table_exists($pdo, 'santri') || column_exists($pdo, 'santri', $column)) {
        return;
    }

    $quoted = '`' . str_replace('`', '``', $column) . '`';

    try {
        $pdo->exec('ALTER TABLE santri ADD COLUMN IF NOT EXISTS ' . $quoted . ' ' . $definition);
    } catch (PDOException $e) {
        try {
            $pdo->exec('ALTER TABLE santri ADD COLUMN ' . $quoted . ' ' . $definition);
        } catch (PDOException $e2) {
            $msg = $e2->getMessage();
            if (stripos($msg, 'Duplicate column') === false && strpos($msg, '1060') === false) {
                throw $e2;
            }
        }
    }
}

/**
 * Skema lama memakai kolom `nama`; aplikasi memakai `nama_santri`.
 */
function ensure_santri_nama_santri_column(PDO $pdo): void
{
    if (!table_exists($pdo, 'santri') || column_exists($pdo, 'santri', 'nama_santri')) {
        return;
    }

    santri_add_column_if_missing($pdo, 'nama_santri', 'VARCHAR(200) NULL');

    if (column_exists($pdo, 'santri', 'nama')) {
        $pdo->exec(
            "UPDATE `santri` SET `nama_santri` = `nama` WHERE (`nama_santri` IS NULL OR TRIM(COALESCE(`nama_santri`, '')) = '') AND `nama` IS NOT NULL"
        );
    }
}

function ensure_santri_identity_columns(PDO $pdo): void
{
    if (!table_exists($pdo, 'santri')) {
        return;
    }

    ensure_santri_nama_santri_column($pdo);

    $definitions = [
        'qr' => 'VARCHAR(120) NULL',
        'nis' => 'VARCHAR(50) NULL',
        'nik' => 'VARCHAR(40) NULL',
        'no_wa_wali' => 'VARCHAR(30) NULL',
        'is_aktif' => 'TINYINT(1) NOT NULL DEFAULT 1',
        'jenis_kelamin' => 'VARCHAR(20) NULL',
        'tempat_lahir_kab' => 'VARCHAR(120) NULL',
        'tanggal_lahir' => 'VARCHAR(20) NULL',
        'bulan_lahir' => 'VARCHAR(20) NULL',
        'tahun_lahir' => 'VARCHAR(10) NULL',
        'jumlah_saudara' => 'VARCHAR(10) NULL',
        'anak_ke' => 'VARCHAR(10) NULL',
        'hobi' => 'VARCHAR(120) NULL',
        'cita_cita' => 'VARCHAR(120) NULL',
        'dusun' => 'VARCHAR(120) NULL',
        'rt_rw' => 'VARCHAR(30) NULL',
        'desa_kelurahan' => 'VARCHAR(120) NULL',
        'kecamatan' => 'VARCHAR(120) NULL',
        'kabupaten' => 'VARCHAR(120) NULL',
        'propinsi' => 'VARCHAR(120) NULL',
        'nama_ayah' => 'VARCHAR(120) NULL',
        'pekerjaan_ayah' => 'VARCHAR(120) NULL',
        'no_kontak_ayah' => 'VARCHAR(30) NULL',
        'nama_ibu' => 'VARCHAR(120) NULL',
        'pekerjaan_ibu' => 'VARCHAR(120) NULL',
        'no_kontak_ibu' => 'VARCHAR(30) NULL',
        'nama_kafil' => 'VARCHAR(120) NULL',
        'status_kafil' => 'VARCHAR(80) NULL',
        'pekerjaan_kafil' => 'VARCHAR(120) NULL',
        'no_kontak_kafil' => 'VARCHAR(30) NULL',
        'pendidikan_diniyyah_terakhir' => 'TEXT NULL',
        'pendidikan_formal_terakhir' => 'TEXT NULL',
        'kitab_yang_pernah_dikaji' => 'TEXT NULL',
        'keluhan_sakit' => 'TEXT NULL',
        'pengobatan' => 'TEXT NULL',
        'tanggal_masuk' => 'DATE NULL',
        'alasan_mondok' => 'TEXT NULL',
        'atas_keinginan' => 'TEXT NULL',
        'mengapa_nailul' => 'TEXT NULL',
        'tingkatan' => 'VARCHAR(100) NULL',
        'nama_santri' => 'VARCHAR(200) NULL',
    ];

    foreach ($definitions as $column => $typeSql) {
        santri_add_column_if_missing($pdo, $column, $typeSql);
    }

    if (column_exists($pdo, 'santri', 'nama') && column_exists($pdo, 'santri', 'nama_santri')) {
        $pdo->exec(
            "UPDATE `santri` SET `nama_santri` = `nama` WHERE (`nama_santri` IS NULL OR TRIM(COALESCE(`nama_santri`, '')) = '') AND `nama` IS NOT NULL"
        );
    }
}

function ensure_pembimbing_table(PDO $pdo): void
{
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS pembimbing (
            id INT AUTO_INCREMENT PRIMARY KEY,
            qr VARCHAR(120) NULL,
            nip VARCHAR(40) NOT NULL UNIQUE,
            nama_pembimbing VARCHAR(120) NOT NULL,
            no_wa VARCHAR(30) NULL,
            is_aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ');
}

function sync_daily_presence_for_tingkatan(PDO $pdo, string $tanggal, string $tingkatan, ?int $kegiatanId, int $createdBy): void
{
    if ($tingkatan === '' || !table_exists($pdo, 'presensi') || !table_exists($pdo, 'perizinan')) {
        return;
    }

    $santriStmt = $pdo->prepare('SELECT id FROM santri WHERE tingkatan = :tingkatan AND is_aktif = 1');
    $santriStmt->execute(['tingkatan' => $tingkatan]);
    $santriIds = array_map('intval', $santriStmt->fetchAll(PDO::FETCH_COLUMN));
    if (!$santriIds) {
        return;
    }

    $hijri = get_hijri_year_month($tanggal);
    $jam = date('H:i:s');
    $approvalFilter = '';
    if (table_exists($pdo, 'perizinan') && column_exists($pdo, 'perizinan', 'approval_status')) {
        $approvalFilter = ' AND approval_status = "DISETUJUI"';
    }
    $izinStmt = $pdo->prepare('
        SELECT santri_id, jenis_izin
        FROM perizinan
        WHERE status_izin = "IZIN"
          AND :tanggal_now BETWEEN tanggal_mulai AND tanggal_selesai' . $approvalFilter . '
    ');
    $izinStmt->execute(['tanggal_now' => $tanggal]);
    $izinMap = [];
    foreach ($izinStmt->fetchAll() as $izinRow) {
        $izinMap[(int) $izinRow['santri_id']] = (string) $izinRow['jenis_izin'];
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
    $insertStmt = $pdo->prepare('
        INSERT INTO presensi (santri_id, kegiatan_id, tanggal_presensi, jam_presensi, status_presensi, kalender_hijriyah, created_by)
        VALUES (:santri_id, :kegiatan_id, :tanggal_presensi, :jam_presensi, :status_presensi, :kalender_hijriyah, :created_by)
    ');
    $updateStmt = $pdo->prepare('
        UPDATE presensi
        SET status_presensi = :status_presensi, jam_presensi = :jam_presensi, kalender_hijriyah = :kalender_hijriyah, created_by = :created_by
        WHERE id = :id
    ');

    foreach ($santriIds as $santriId) {
        $desiredStatus = 'ALPA';
        if (isset($izinMap[$santriId])) {
            $desiredStatus = strtoupper((string) $izinMap[$santriId]) === 'SAKIT' ? 'SAKIT' : 'IZIN';
        }

        $existingStmt->execute([
            'santri_id' => $santriId,
            'tanggal_presensi' => $tanggal,
            'kegiatan_id' => $kegiatanId,
        ]);
        $existing = $existingStmt->fetch();
        if ($existing && strtoupper((string) $existing['status_presensi']) === 'HADIR') {
            continue;
        }

        if (!$existing) {
            $insertStmt->execute([
                'santri_id' => $santriId,
                'kegiatan_id' => $kegiatanId,
                'tanggal_presensi' => $tanggal,
                'jam_presensi' => $jam,
                'status_presensi' => $desiredStatus,
                'kalender_hijriyah' => $hijri,
                'created_by' => $createdBy,
            ]);
            continue;
        }

        if (strtoupper((string) $existing['status_presensi']) !== $desiredStatus) {
            $updateStmt->execute([
                'id' => (int) $existing['id'],
                'status_presensi' => $desiredStatus,
                'jam_presensi' => $jam,
                'kalender_hijriyah' => $hijri,
                'created_by' => $createdBy,
            ]);
        }
    }
}

function sync_presence_for_active_schedules(PDO $pdo, string $tanggal, string $jam, int $createdBy): int
{
    if (!table_exists($pdo, 'jadwal_kegiatan') || !table_exists($pdo, 'kegiatan')) {
        return 0;
    }

    $hariKe = (int) date('N', strtotime($tanggal));
    $stmt = $pdo->prepare('
        SELECT DISTINCT j.kegiatan_id, j.tingkatan
        FROM jadwal_kegiatan j
        INNER JOIN kegiatan k ON k.id = j.kegiatan_id
        WHERE (j.hari_ke = 0 OR j.hari_ke = :hari_ke)
          AND :jam_now BETWEEN j.jam_mulai AND j.jam_selesai
          AND k.is_active = 1
    ');
    $stmt->execute([
        'hari_ke' => $hariKe,
        'jam_now' => $jam,
    ]);
    $rows = $stmt->fetchAll();
    if (!$rows) {
        return 0;
    }

    $synced = 0;
    foreach ($rows as $row) {
        $tingkatan = trim((string) ($row['tingkatan'] ?? ''));
        $kegiatanId = isset($row['kegiatan_id']) ? (int) $row['kegiatan_id'] : null;
        if ($tingkatan === '' || strtolower($tingkatan) === 'semua tingkatan') {
            if (!table_exists($pdo, 'tingkatan')) {
                continue;
            }
            $tingkatanList = $pdo->query('SELECT nama_tingkatan FROM tingkatan ORDER BY nama_tingkatan ASC')->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tingkatanList as $tg) {
                sync_daily_presence_for_tingkatan($pdo, $tanggal, (string) $tg, $kegiatanId, $createdBy);
                $synced++;
            }
            continue;
        }

        sync_daily_presence_for_tingkatan($pdo, $tanggal, $tingkatan, $kegiatanId, $createdBy);
        $synced++;
    }

    return $synced;
}

/**
 * Label jenis izin untuk tampilan (sama dengan opsi dropdown di perizinan).
 */
function jenis_izin_label(string $jenis): string
{
    return match (strtoupper(trim($jenis))) {
        'SAKIT' => 'Izin Kesehatan',
        'KELUAR' => 'Izin Sambang',
        'PULANG' => 'Izin Syar\'i',
        default => $jenis !== '' ? $jenis : 'Izin Sambang',
    };
}

function wa_salam_pembuka(): string
{
    return "Assalamu'alaikum warahmatullahi wabarakatuh.";
}

function wa_kop_instansi(PDO $pdo): string
{
    $nama = trim((string) app_setting($pdo, 'nama_ponpes', 'Pondok Pesantren'));
    return '*' . $nama . '*' . "\n" . '_Manajemen Santri — notifikasi otomatis_';
}

/**
 * Rekap ALPA bulanan: kelompok per nama kegiatan.
 *
 * @param array<int, array{nama_kegiatan: string, nama_santri: string, tingkatan: string, nis: string, total_alpha: int|string}> $rows
 */
function wa_format_rekap_alpa_per_kegiatan(PDO $pdo, string $periodeLabel, int $ambang, array $rows): string
{
    if ($rows === []) {
        return '';
    }
    $byKegiatan = [];
    foreach ($rows as $row) {
        $kg = trim((string) ($row['nama_kegiatan'] ?? '')) !== '' ? (string) $row['nama_kegiatan'] : 'Tanpa kegiatan';
        $byKegiatan[$kg][] = $row;
    }
    ksort($byKegiatan, SORT_NATURAL);

    $body = wa_salam_pembuka() . "\n\n" . wa_kop_instansi($pdo) . "\n\n"
        . "*PEMBERITAHUAN RESMI*\n"
        . "Perihal: Rekapitulasi ketidakhadiran (*ALPA*)\n"
        . 'Periode data: ' . $periodeLabel . "\n"
        . 'Kriteria: jumlah ALPA ≥ *' . $ambang . "* per santri per kegiatan\n\n"
        . "Berikut daftar santri yang memenuhi kriteria, dikelompokkan menurut *kegiatan*:\n\n";

    foreach ($byKegiatan as $namaKegiatan => $items) {
        $body .= '▸ *' . $namaKegiatan . "*\n";
        foreach ($items as $item) {
            $nama = (string) ($item['nama_santri'] ?? '-');
            $nis = trim((string) ($item['nis'] ?? ''));
            $tg = trim((string) ($item['tingkatan'] ?? ''));
            $n = (int) ($item['total_alpha'] ?? 0);
            $body .= '   • ' . $nama;
            if ($nis !== '') {
                $body .= ' (NIS ' . $nis . ')';
            }
            $body .= ' — ' . ($tg !== '' ? $tg : '-');
            $body .= ': *' . $n . "* kali ALPA\n";
        }
        $body .= "\n";
    }

    $body .= "Mohon arahan dan tindak lanjut sesuai peraturan pesantren.\n"
        . "Demikian disampaikan.\n\n"
        . '_Hormat kami,_' . "\n"
        . '_Sistem Informasi_';

    return $body;
}

/**
 * Hasil generate ALPA massal (satu tanggal / satu tingkatan / satu konteks kegiatan).
 *
 * @param array<int, array{nama_santri: string, nis: string, total_alpha: int}> $santriList
 */
function wa_format_laporan_alpa_generate(PDO $pdo, string $tanggalIdn, string $tingkatan, string $namaKegiatan, int $ambang, array $santriList): string
{
    if ($santriList === []) {
        return '';
    }
    $body = wa_salam_pembuka() . "\n\n" . wa_kop_instansi($pdo) . "\n\n"
        . "*LAPORAN RESMI — PENCATATAN ALPA*\n\n"
        . 'Tanggal kegiatan: *' . $tanggalIdn . "*\n"
        . 'Tingkatan: *' . $tingkatan . "*\n"
        . 'Kegiatan: *' . $namaKegiatan . "*\n"
        . 'Ambang pemberitahuan bulan berjalan: *≥ ' . $ambang . "* kali ALPA\n\n"
        . "Santri berikut memenuhi ambang setelah pencatatan ini:\n\n";

    foreach ($santriList as $s) {
        $nama = (string) ($s['nama_santri'] ?? '-');
        $nis = trim((string) ($s['nis'] ?? ''));
        $n = (int) ($s['total_alpha'] ?? 0);
        $body .= '• ' . $nama;
        if ($nis !== '') {
            $body .= ' (NIS ' . $nis . ')';
        }
        $body .= ': *' . $n . "* kali ALPA (kumulatif bulan ini)\n";
    }

    $body .= "\nMohon ditindaklanjuti sesuai ketentuan.\n"
        . "Demikian laporan ini disampaikan.\n\n"
        . '_Hormat kami,_' . "\n"
        . '_Sistem Informasi_';

    return $body;
}

function wa_format_pengajuan_izin_baru(
    PDO $pdo,
    string $namaSantri,
    string $nis,
    string $tingkatan,
    string $jenisKode,
    string $tanggalMulai,
    string $tanggalSelesai,
    string $jamMulai,
    string $jamSelesai,
    string $alasan
): string {
    $jenis = jenis_izin_label($jenisKode);
    $nisT = trim($nis);
    $tgT = trim($tingkatan);

    $body = 'Ada pengajuan izin baru: ' . $namaSantri . ' - Alasan: ' . $alasan . "\n\n"
        . wa_salam_pembuka() . "\n\n" . wa_kop_instansi($pdo) . "\n\n"
        . "*PEMBERITAHUAN RESMI*\n"
        . "Perihal: Pengajuan perizinan santri (menunggu persetujuan)\n\n"
        . "Dengan hormat diinformasikan bahwa telah masuk permohonan izin dengan rincian:\n\n"
        . '• Nama santri: *' . $namaSantri . "*\n";

    if ($nisT !== '') {
        $body .= '• NIS: *' . $nisT . "*\n";
    }
    if ($tgT !== '') {
        $body .= '• Tingkatan: *' . $tgT . "*\n";
    }
    $body .= '• Jenis izin: *' . $jenis . "*\n"
        . '• Tanggal: *' . $tanggalMulai . '* s/d *' . $tanggalSelesai . "*\n"
        . '• Waktu: *' . $jamMulai . '* – *' . $jamSelesai . "*\n"
        . '• Ringkasan keperluan: _' . $alasan . "_\n\n"
        . "Mohon segera ditinjau melalui panel perizinan.\n"
        . "Demikian disampaikan.\n\n"
        . '_Hormat kami,_' . "\n"
        . '_Sistem Informasi_';

    return $body;
}

function wa_format_izin_disetujui_untuk_wali(
    PDO $pdo,
    string $namaSantri,
    string $jenisLabel,
    string $tanggalSelesai,
    string $jamSelesai,
    string $alasan
): string {
    $namaPonpes = trim((string) app_setting($pdo, 'nama_ponpes', 'Pondok Pesantren'));

    return wa_salam_pembuka() . "\n\n"
        . '*Yth. Wali santri ' . $namaSantri . '*' . "\n\n"
        . wa_kop_instansi($pdo) . "\n\n"
        . "*SURAT PEMBERITAHUAN (digital)*\n\n"
        . 'Dengan hormat kami sampaikan bahwa permohonan *' . $jenisLabel . '* atas nama putra/putri Anda *'
        . $namaSantri . '* telah *DISETUJUI* oleh pengurus *' . $namaPonpes . "*.\n\n"
        . "Rincian penting:\n"
        . '• Jadwal kembali ke pesantren: *' . $tanggalSelesai . '* pukul *' . $jamSelesai . "*\n"
        . '• Keterangan: _' . $alasan . "_\n\n"
        . "Mohon putra/putri Anda kembali tepat waktu sesuai ketentuan yang berlaku.\n"
        . "Atas perhatian dan kerja samanya disampaikan terima kasih.\n\n"
        . '*Wassalamu\'alaikum warahmatullahi wabarakatuh.*' . "\n"
        . '_' . $namaPonpes . '_';
}
