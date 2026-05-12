<?php

function parse_xlsx_rows(string $filePath): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Extension ZipArchive belum aktif di PHP.');
    }

    $zip = new ZipArchive();
    if ($zip->open($filePath) !== true) {
        throw new RuntimeException('File Excel tidak bisa dibuka.');
    }

    $sharedStrings = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $shared = simplexml_load_string($sharedXml);
        if ($shared && isset($shared->si)) {
            foreach ($shared->si as $item) {
                $value = '';
                if (isset($item->t)) {
                    $value = (string) $item->t;
                } elseif (isset($item->r)) {
                    foreach ($item->r as $run) {
                        $value .= (string) $run->t;
                    }
                }
                $sharedStrings[] = $value;
            }
        }
    }

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false) {
        throw new RuntimeException('Sheet1 pada Excel tidak ditemukan.');
    }

    $sheet = simplexml_load_string($sheetXml);
    if (!$sheet || !isset($sheet->sheetData->row)) {
        return [];
    }

    $rows = [];
    foreach ($sheet->sheetData->row as $row) {
        $rowData = [];
        foreach ($row->c as $cell) {
            $ref = (string) $cell['r'];
            $column = preg_replace('/\d+/', '', $ref);
            $type = (string) $cell['t'];
            $value = '';
            if (isset($cell->v)) {
                $raw = (string) $cell->v;
                if ($type === 's') {
                    $idx = (int) $raw;
                    $value = $sharedStrings[$idx] ?? '';
                } else {
                    $value = $raw;
                }
            }
            $rowData[$column] = trim($value);
        }
        $rows[] = $rowData;
    }

    return $rows;
}

function normalize_santri_import_rows(array $rows): array
{
    if (!$rows) {
        return [];
    }

    $result = [];
    $first = $rows[0];
    $headerMap = [];
    $expected = ['qr', 'nis', 'nama_santri', 'tingkatan', 'no_wa_wali'];

    foreach ($first as $col => $value) {
        $name = strtolower(trim($value));
        if (in_array($name, $expected, true)) {
            $headerMap[$name] = $col;
        }
    }

    $startIndex = count($headerMap) >= 2 ? 1 : 0;

    for ($i = $startIndex; $i < count($rows); $i++) {
        $r = $rows[$i];
        if ($headerMap) {
            $entry = [
                'qr' => trim((string) ($r[$headerMap['qr'] ?? ''] ?? '')),
                'nis' => trim((string) ($r[$headerMap['nis'] ?? ''] ?? '')),
                'nama_santri' => trim((string) ($r[$headerMap['nama_santri'] ?? ''] ?? '')),
                'tingkatan' => trim((string) ($r[$headerMap['tingkatan'] ?? ''] ?? '')),
                'no_wa_wali' => trim((string) ($r[$headerMap['no_wa_wali'] ?? ''] ?? '')),
            ];
        } else {
            $entry = [
                'qr' => trim((string) ($r['A'] ?? '')),
                'nis' => trim((string) ($r['B'] ?? '')),
                'nama_santri' => trim((string) ($r['C'] ?? '')),
                'tingkatan' => trim((string) ($r['D'] ?? '')),
                'no_wa_wali' => trim((string) ($r['E'] ?? '')),
            ];
        }

        if ($entry['nis'] === '' || $entry['nama_santri'] === '') {
            continue;
        }
        $result[] = $entry;
    }

    return $result;
}
