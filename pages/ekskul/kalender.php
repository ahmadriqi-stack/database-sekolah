<?php
$page_title = 'Kalender Ekskul Pilihan';
require_once __DIR__ . '/../../includes/auth.php';
require_guru_or_admin();
require_once __DIR__ . '/../../includes/ekskul_schema.php';

if (!$conn) {
    http_response_code(500);
    exit('Koneksi database gagal.');
}
eskkul_bootstrap_schema($conn);

$ekskul_id = (int)($_REQUEST['ekskul_id'] ?? 0);
$ta_id_req = (int)($_REQUEST['ta_id'] ?? 0);
$is_print = isset($_GET['print']);
$download = isset($_GET['download']) ? (string)$_GET['download'] : ''; // 'xlsx' | 'csv'

// Daftar TA
$ta_list = eskkul_safe_query($conn, "SELECT id, nama, semester, is_aktif FROM tahun_ajaran ORDER BY is_aktif DESC, nama DESC");
$ta_aktif = eskkul_safe_assoc($conn, "SELECT id, nama, semester FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1");
if (!$ta_aktif && $ta_list) $ta_aktif = $ta_list[0];
if ($ta_id_req <= 0) $ta_id_req = (int)($ta_aktif['id'] ?? 0);

$ta_row = null;
if ($ta_id_req > 0) {
    $stmt = $conn->prepare("SELECT id, nama, semester FROM tahun_ajaran WHERE id=? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $ta_id_req);
        $stmt->execute();
        $res = $stmt->get_result();
        $ta_row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
}
if (!is_array($ta_row)) {
    $ta_row = (is_array($ta_aktif) ? $ta_aktif : null) ?: ['id' => 0, 'nama' => '-', 'semester' => 'Ganjil'];
}
$ta_id = (int)($ta_row['id'] ?? 0);
$ta_nama = (string)($ta_row['nama'] ?? '-');
$semester = trim((string)($_POST['semester'] ?? $_GET['semester'] ?? $ta_row['semester'] ?? 'Ganjil'));
if (mb_stripos($semester, 'genap') !== false) {
    $semester = 'Genap';
} elseif (mb_stripos($semester, 'ganjil') !== false) {
    $semester = 'Ganjil';
} else {
    $semester = 'Ganjil';
}

// Ekskul
$ekskuls = eskkul_safe_query($conn, "SELECT * FROM ekskul ORDER BY nama ASC");
if ($ekskul_id <= 0 && $ekskuls) {
    $ekskul_id = (int)$ekskuls[0]['id'];
}
$eks = null;
if ($ekskul_id > 0) {
    foreach ($ekskuls as $row) {
        if ((int)$row['id'] === $ekskul_id) { $eks = $row; break; }
    }
}

// ── Aksi POST ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$is_print) {
    check_csrf();
    $action = $_POST['action'] ?? '';
    // Aksi destruktif / massal di kalender: admin only
    $ekskulAdminActions = ['generate', 'copy_calendar', 'clear', 'update_rows', 'update_jam'];
    if (in_array($action, $ekskulAdminActions, true) && get_user_role() !== 'admin') {
        set_flash('danger', 'Aksi kalender ini hanya untuk admin.');
        redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . (int)($_POST['ekskul_id'] ?? $ekskul_id) . '&ta_id=' . (int)($_POST['ta_id'] ?? $ta_id)));
    }
    $ekskul_id = (int)($_POST['ekskul_id'] ?? $ekskul_id);
    $ta_id = (int)($_POST['ta_id'] ?? $ta_id);
    $semester = trim($_POST['semester'] ?? $semester);
    if (mb_stripos($semester, 'genap') !== false) {
        $semester = 'Genap';
    } elseif (mb_stripos($semester, 'ganjil') !== false) {
        $semester = 'Ganjil';
    } else {
        $semester = 'Ganjil';
    }
    $eks = null;
    foreach ($ekskuls as $row) {
        if ((int)$row['id'] === $ekskul_id) { $eks = $row; break; }
    }
    $ta_row = null;
    if ($ta_id > 0) {
        $stmt = $conn->prepare("SELECT id, nama, semester FROM tahun_ajaran WHERE id=? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $ta_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $ta_row = $res ? $res->fetch_assoc() : null;
            $stmt->close();
        }
    }
    if (is_array($ta_row)) {
        $ta_nama = (string)$ta_row['nama'];
        if ($semester === '') $semester = (string)$ta_row['semester'];
    }

    if ($action === 'generate' && $eks && $ta_id > 0) {
        $hari = eskkul_normalize_hari($_POST['hari'] ?? ($eks['hari'] ?? 'Sabtu'));
        $n = eskkul_generate_dates($conn, $ekskul_id, $ta_id, $ta_nama, $semester, $hari);
        set_flash('success', "Kalender digenerate untuk {$eks['nama']} ($hari, semester $semester). Ditambahkan $n tanggal baru (yang sudah ada tidak ditimpa).");
        redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester)));
    }

    // Salin kalender dari ekskul lain (tanggal/status/keterangan) — pembina & jam TIDAK diubah
    if ($action === 'copy_calendar' && $eks && $ta_id > 0) {
        $srcId = (int)($_POST['source_ekskul_id'] ?? 0);
        if ($srcId <= 0 || $srcId === $ekskul_id) {
            // default: Panahan, atau ekskul lain pertama
            $srcId = 0;
            foreach ($ekskuls as $row) {
                if ((int)$row['id'] === $ekskul_id) continue;
                if (mb_stripos((string)$row['nama'], 'panahan') !== false) {
                    $srcId = (int)$row['id'];
                    break;
                }
                if ($srcId === 0) $srcId = (int)$row['id'];
            }
        }
        if ($srcId <= 0 || $srcId === $ekskul_id) {
            set_flash('danger', 'Tidak ada ekskul sumber lain untuk disalin.');
            redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester)));
        }
        $srcNama = '';
        foreach ($ekskuls as $row) {
            if ((int)$row['id'] === $srcId) { $srcNama = $row['nama']; break; }
        }
        $srcRows = [];
        $st = $conn->prepare(
            "SELECT tanggal, status, keterangan, pertemuan, semester
             FROM ekskul_jadwal WHERE ekskul_id=? AND tahun_ajaran_id=? ORDER BY tanggal ASC"
        );
        $st->bind_param('ii', $srcId, $ta_id);
        $st->execute();
        $rs = $st->get_result();
        while ($r = $rs->fetch_assoc()) $srcRows[$r['tanggal']] = $r;
        $st->close();
        if (!$srcRows) {
            set_flash('warning', 'Ekskul sumber "' . $srcNama . '" belum punya kalender di TA ini. Generate dulu di sana.');
            redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester)));
        }

        // Hapus baris tujuan pada TA ini lalu salin (pembina/jam ekskul tidak disentuh)
        $del = $conn->prepare("DELETE FROM ekskul_jadwal WHERE ekskul_id=? AND tahun_ajaran_id=?");
        $del->bind_param('ii', $ekskul_id, $ta_id);
        $del->execute();
        $del->close();

        $ins = $conn->prepare(
            "INSERT INTO ekskul_jadwal (ekskul_id, tanggal, status, keterangan, pertemuan, tahun_ajaran_id, semester)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $copied = 0;
        foreach ($srcRows as $tgl => $s) {
            $status = $s['status'] ?? 'belum_mulai';
            $ket = $s['keterangan'] ?? '';
            $pert = (int)($s['pertemuan'] ?? 0);
            $sem = $s['semester'] ?? null;
            if ($sem === null || $sem === '') {
                $bulan = (int)date('n', strtotime($tgl));
                $sem = ($bulan >= 8 || $bulan === 7) ? 'Ganjil' : 'Genap';
            }
            if ($ins->bind_param('isssiss', $ekskul_id, $tgl, $status, $ket, $pert, $ta_id, $sem)
                && $ins->execute()) {
                $copied++;
            }
        }
        $ins->close();
        eskkul_renumber_pertemuan($conn, $ekskul_id, $ta_id);
        set_flash('success', "Kalender disalin dari {$srcNama} → {$eks['nama']} ($copied tanggal). Pembina & jam tidak diubah.");
        redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester)));
    }

    // Jam dilakukan manual di halaman kalender (bukan otomatis dari generate)
    if ($action === 'update_jam' && $eks) {
        $jam_mulai = trim($_POST['jam_mulai'] ?? '');
        $jam_selesai = trim($_POST['jam_selesai'] ?? '');
        $norm = function ($t) {
            $t = str_replace('.', ':', trim((string)$t));
            if ($t === '') return null;
            if (preg_match('/^(\d{1,2}):(\d{2})$/', $t, $m)) {
                return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
            }
            return null;
        };
        $jm = $norm($jam_mulai);
        $js = $norm($jam_selesai);
        if ($jam_mulai !== '' && $jm === null) {
            set_flash('danger', 'Format jam mulai tidak valid. Contoh: 09:45 atau 09.45');
            redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester)));
        }
        if ($jam_selesai !== '' && $js === null) {
            set_flash('danger', 'Format jam selesai tidak valid. Contoh: 10:45 atau 10.45');
            redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester)));
        }
        $stmt = $conn->prepare("UPDATE ekskul SET jam_mulai=?, jam_selesai=? WHERE id=?");
        if ($stmt) {
            $stmt->bind_param('ssi', $jm, $js, $ekskul_id);
            $stmt->execute();
            $stmt->close();
            // muat ulang data ekskul
            $eks = null;
            foreach ($ekskuls as $row) {
                if ((int)$row['id'] === $ekskul_id) { $eks = $row; break; }
            }
            $cek = $conn->prepare("SELECT nama, jam_mulai, jam_selesai, pembina FROM ekskul WHERE id=? LIMIT 1");
            if ($cek) {
                $cek->bind_param('i', $ekskul_id);
                $cek->execute();
                $res = $cek->get_result();
                $fresh = $res ? $res->fetch_assoc() : null;
                $cek->close();
                if ($fresh && is_array($eks)) {
                    $eks = array_merge($eks, $fresh);
                } elseif ($fresh) {
                    $eks = $fresh;
                }
            }
            $label = ($jm && $js) ? ($jm . '–' . $js) : 'kosong (manual)';
            set_flash('success', 'Jam ' . ($eks['nama'] ?? '') . ' disimpan manual: ' . $label);
        } else {
            set_flash('danger', 'Gagal menyimpan jam: ' . ($conn->error ?: 'prepare gagal'));
        }
        redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester)));
    }

    if ($action === 'update_rows' && $eks && $ta_id > 0) {
        [$rstart, $rend] = eskkul_semester_range($ta_nama, $semester);
        $rows = $_POST['row'] ?? [];
        $allowed = ['belum_mulai', 'latihan', 'libur', 'cadangan'];
        $updated = 0;
        if (is_array($rows)) {
            $upd = $conn->prepare(
                "UPDATE ekskul_jadwal SET status=?, keterangan=?
                 WHERE id=? AND ekskul_id=? AND tahun_ajaran_id=?
                   AND tanggal >= ? AND tanggal <= ?"
            );
            foreach ($rows as $rid => $payload) {
                $rid = (int)$rid;
                if ($rid <= 0 || !is_array($payload)) continue;
                $status = $payload['status'] ?? 'belum_mulai';
                if (!in_array($status, $allowed, true)) $status = 'belum_mulai';
                $ket = mb_substr(trim($payload['keterangan'] ?? ''), 0, 255);
                if ($ket === '') {
                    $ket = ($status === 'belum_mulai') ? 'belum mulai'
                        : (($status === 'latihan') ? 'Latihan'
                        : (($status === 'libur') ? 'Libur' : 'Cadangan'));
                }
                $upd->bind_param('ssiiiss', $status, $ket, $rid, $ekskul_id, $ta_id, $rstart, $rend);
                if ($upd->execute()) $updated++;
            }
            $upd->close();
            eskkul_renumber_pertemuan($conn, $ekskul_id, $ta_id);
        }
        set_flash('success', "Updated $updated baris kalender semester $semester. Nomor pertemuan dihitung ulang untuk status Latihan.");
        redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester)));
    }

    if ($action === 'clear' && $eks && $ta_id > 0) {
        [$rstart, $rend] = eskkul_semester_range($ta_nama, $semester);
        $stmt = $conn->prepare(
            "UPDATE ekskul_jadwal SET status='belum_mulai', keterangan='belum mulai', pertemuan=0
             WHERE ekskul_id=? AND tahun_ajaran_id=?
               AND tanggal >= ? AND tanggal <= ?"
        );
        $stmt->bind_param('iiss', $ekskul_id, $ta_id, $rstart, $rend);
        $stmt->execute();
        $stmt->close();
        set_flash('info', "Semua tanggal semester $semester dikembalikan ke \"belum mulai\".");
        redirect(base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester)));
    }
}

// Muat baris kalender — hanya semester terpilih
$entries = [];
$by_month = [];
$hari_opsi = eskkul_hari_list();
[$range_start, $range_end] = eskkul_semester_range($ta_nama, $semester);
if ($eks && $ta_id > 0) {
    $stmt = $conn->prepare(
        "SELECT * FROM ekskul_jadwal
         WHERE ekskul_id=? AND tahun_ajaran_id=?
           AND tanggal >= ? AND tanggal <= ?
         ORDER BY tanggal ASC"
    );
    if ($stmt) {
        $stmt->bind_param('iiss', $ekskul_id, $ta_id, $range_start, $range_end);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $entries[] = $r;
                $m = date('Y-m', strtotime($r['tanggal']));
                $by_month[$m][] = $r;
            }
        }
        $stmt->close();
    }

    // Fallback: jika rentang tanggal kosong, pakai kolom semester (bila generate lama)
    if (!$entries) {
        $stmt = $conn->prepare(
            "SELECT * FROM ekskul_jadwal
             WHERE ekskul_id=? AND tahun_ajaran_id=?
               AND (semester=? OR (semester IS NULL AND (tanggal >= ? OR tanggal <= ?)))
             ORDER BY tanggal ASC"
        );
        if ($stmt) {
            $stmt->bind_param('iisss', $ekskul_id, $ta_id, $semester, $range_start, $range_end);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    // jaga agar tetap masuk akal untuk semester ini
                    $tgl = $r['tanggal'] ?? '';
                    if ($semester === 'Ganjil' && $tgl !== '') {
                        $bulan = (int)date('n', strtotime($tgl));
                        if ($bulan >= 1 && $bulan <= 6) continue;
                    }
                    if ($semester === 'Genap' && $tgl !== '') {
                        $bulan = (int)date('n', strtotime($tgl));
                        if ($bulan >= 7 && $bulan <= 12) continue;
                    }
                    $entries[] = $r;
                    $m = date('Y-m', strtotime($r['tanggal']));
                    $by_month[$m][] = $r;
                }
            }
            $stmt->close();
        }
    }
}

$stat = ['belum_mulai' => 0, 'latihan' => 0, 'libur' => 0, 'cadangan' => 0];
foreach ($entries as $r) {
    $s = $r['status'] ?? '';
    if (isset($stat[$s])) $stat[$s]++;
}

// ── Download Excel / CSV (semester terpilih saja) ──────────────
// Boleh dari halaman biasa atau print=1 — file diunduh tanpa render cetak.
if ($download !== '' && $eks && $ta_id > 0) {
    $sekolahName = 'SMPIT SALSABILA';
    $sekRes = $conn->query("SELECT nama_sekolah FROM sekolah LIMIT 1");
    $sekRow = $sekRes ? $sekRes->fetch_assoc() : null;
    if (!empty($sekRow['nama_sekolah'])) $sekolahName = $sekRow['nama_sekolah'];

    $eksNama = $eks['nama'] ?? 'ekskul';
    $safe = preg_replace('/[^A-Za-z0-9_-]+/', '_', $eksNama);
    $baseName = 'kalender_' . $safe . '_TA' . preg_replace('/[^0-9]/', '', $ta_nama) . '_' . $semester;
    $jamTxt = '';
    if (!empty($eks['jam_mulai']) && !empty($eks['jam_selesai'])) {
        $jamTxt = str_replace(':', '.', substr($eks['jam_mulai'], 0, 5))
            . '-' . str_replace(':', '.', substr($eks['jam_selesai'], 0, 5));
    }
    $rowsOut = [];
    foreach ($by_month as $mkey => $rows) {
        $ts = strtotime($mkey . '-01');
        $bulanJudul = eskkul_bulan_nama((int)date('n', $ts)) . ' ' . date('Y', $ts);
        foreach ($rows as $r) {
            $rowsOut[] = [
                $bulanJudul,
                eskkul_format_tanggal($r['tanggal']),
                $r['status'] ?? '',
                eskkul_display_keterangan($r),
                (($r['status'] ?? '') === 'latihan') ? (int)$r['pertemuan'] : '',
            ];
        }
    }

    if ($download === 'csv') {
        $filename = $baseName . '.csv';
        if (ob_get_level()) {
            while (ob_get_level() > 0) ob_end_clean();
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Sekolah', $sekolahName]);
        fputcsv($out, ['Ekskul', $eksNama]);
        fputcsv($out, ['Tahun Ajaran', $ta_nama]);
        fputcsv($out, ['Semester', $semester]);
        fputcsv($out, ['Rentang tanggal', $range_start . ' s/d ' . $range_end]);
        fputcsv($out, ['Hari', $eks['hari'] ?? '']);
        fputcsv($out, ['Jam', $jamTxt]);
        fputcsv($out, ['Pembina', $eks['pembina'] ?? '']);
        fputcsv($out, ['Total tanggal', count($entries)]);
        fputcsv($out, ['Latihan', (int)$stat['latihan']]);
        fputcsv($out, ['Libur', (int)$stat['libur']]);
        fputcsv($out, ['Cadangan', (int)$stat['cadangan']]);
        fputcsv($out, ['Belum mulai', (int)$stat['belum_mulai']]);
        fputcsv($out, []);
        if (!$rowsOut) {
            fputcsv($out, ['CATATAN', 'Belum ada jadwal untuk semester ' . $semester . '. Generate atau salin kalender dulu.']);
        } else {
            fputcsv($out, ['No', 'Bulan', 'Hari/Tanggal', 'Status', 'Keterangan', 'Pertemuan']);
            $no = 1;
            foreach ($rowsOut as $row) {
                fputcsv($out, array_merge([$no++], $row));
            }
        }
        fclose($out);
        exit;
    }

    // default: Excel .xlsx — PhpSpreadsheet dulu, lalu writer manual
    require_once __DIR__ . '/../../includes/excel_reader.php';
    $raw = [];
    $raw[] = ['Sekolah', $sekolahName];
    $raw[] = ['Ekskul', $eksNama];
    $raw[] = ['Tahun Ajaran', $ta_nama];
    $raw[] = ['Semester', $semester];
    $raw[] = ['Rentang tanggal', $range_start . ' s/d ' . $range_end];
    $raw[] = ['Hari', (string)($eks['hari'] ?? '')];
    $raw[] = ['Jam', $jamTxt];
    $raw[] = ['Pembina', (string)($eks['pembina'] ?? '')];
    $raw[] = ['Total tanggal', (string)count($entries)];
    $raw[] = ['Latihan', (string)(int)$stat['latihan']];
    $raw[] = ['Libur', (string)(int)$stat['libur']];
    $raw[] = ['Cadangan', (string)(int)$stat['cadangan']];
    $raw[] = ['Belum mulai', (string)(int)$stat['belum_mulai']];
    if (!$rowsOut) {
        $raw[] = [];
        $raw[] = ['CATATAN', 'Belum ada jadwal untuk semester ' . $semester . '.'];
        $raw[] = ['Langkah', 'Generate kalender atau salin dari ekskul lain (mis. Panahan) lalu download ulang.'];
    } else {
        $raw[] = [];
        $raw[] = ['No', 'Bulan', 'Hari/Tanggal', 'Status', 'Keterangan', 'Pertemuan'];
        $no = 1;
        foreach ($rowsOut as $row) {
            $raw[] = array_merge([(string)$no++], array_map('strval', $row));
        }
    }

    $filename = $baseName . '.xlsx';
    $tmpFile = sys_get_temp_dir() . '/' . $filename;
    if (is_file($tmpFile)) {
        @unlink($tmpFile);
    }

    $saved = false;
    // 1) PhpSpreadsheet langsung (paling stabil di Excel)
    try {
        $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
        if (class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) {
            $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sh = $ss->getActiveSheet();
            $sh->setTitle('Kalender');
            $ri = 1;
            foreach ($raw as $row) {
                $ci = 1;
                foreach ((array)$row as $val) {
                    $val = (string)$val;
                    $cell = $sh->getCellByColumnAndRow($ci, $ri);
                    if ($val !== '' && is_numeric($val) && !preg_match('/^0\d/', $val)) {
                        $cell->setValueExplicit($val + 0, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
                    } else {
                        $cell->setValueExplicit($val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    }
                    $ci++;
                }
                $ri++;
            }
            $sh->getStyle('A1:B1')->getFont()->setBold(true);
            $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($ss, 'Xlsx');
            $writer->save($tmpFile);
            $ss->disconnectWorksheets();
            unset($ss);
            if (is_file($tmpFile) && filesize($tmpFile) > 0) {
                $saved = true;
            }
        }
    } catch (Throwable $ex) {
        $saved = false;
    }

    // 2) SimpleExcelWriter (manual OOXML)
    if (!$saved) {
        try {
            $writer = new SimpleExcelWriter();
            $writer->setHeaders(['No', 'Bulan', 'Hari/Tanggal', 'Status', 'Keterangan', 'Pertemuan']);
            $writer->setColWidths([6, 16, 24, 12, 40, 12]);
            $writer->setRawData($raw);
            $writer->save($tmpFile);
            if (is_file($tmpFile) && filesize($tmpFile) > 0) {
                $saved = true;
            }
        } catch (Throwable $ex) {
            $saved = false;
        }
    }

    // 3) Fallback SpreadsheetML (.xls) — Excel buka tanpa zip
    if (!$saved) {
        $xmlRows = '';
        $ri = 1;
        foreach ($raw as $row) {
            $xmlRows .= '<Row>';
            foreach ((array)$row as $val) {
                $val = (string)$val;
                $xmlRows .= '<Cell><Data ss:Type="String">' . htmlspecialchars($val, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</Data></Cell>';
            }
            $xmlRows .= '</Row>';
            $ri++;
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>
<?mso-application progid="Excel.Sheet"?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
<Worksheet ss:Name="Kalender"><Table>' . $xmlRows . '</Table></Worksheet>
</Workbook>';
        $xlsName = $baseName . '.xls';
        if (ob_get_level()) {
            while (ob_get_level() > 0) ob_end_clean();
        }
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $xlsName . '"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        echo $xml;
        exit;
    }

    if (ob_get_level()) {
        while (ob_get_level() > 0) ob_end_clean();
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmpFile));
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    readfile($tmpFile);
    @unlink($tmpFile);
    exit;
}

if ($is_print) {
    // Cetak: layout bersih seperti contoh kalender
    $sekolah = 'SMPIT SALSABILA';
    $sek = $conn->query("SELECT nama_sekolah FROM sekolah LIMIT 1")->fetch_assoc();
    if (!empty($sek['nama_sekolah'])) $sekolah = $sek['nama_sekolah'];
    $eks_nama = $eks ? $eks['nama'] : '-';
    $jam_info = '';
    if ($eks && !empty($eks['jam_mulai']) && !empty($eks['jam_selesai'])) {
        $jam_info = ' · ' . str_replace(':', '.', substr($eks['jam_mulai'], 0, 5))
            . '-' . str_replace(':', '.', substr($eks['jam_selesai'], 0, 5));
    }
    if ($eks && !empty($eks['pembina'])) {
        $jam_info .= ' · Pembina: ' . $eks['pembina'];
    }
    $bulan_label = ($semester && mb_stripos($semester, 'ganjil') !== false)
        ? 'Agustus - Desember'
        : (($semester && mb_stripos($semester, 'genap') !== false) ? 'Januari - Juni' : $semester);
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Kalender Ekskul <?= e($eks_nama) ?> | <?= e($sekolah) ?></title>
<style>
    /* Kertas F4 (215×330mm) — font 11pt */
    @page {
        size: 215mm 330mm;
        margin: 12mm 14mm;
    }
    * { box-sizing: border-box; }
    body {
        font-family: Georgia, 'Times New Roman', serif;
        color: #111;
        margin: 0;
        font-size: 11pt;
        line-height: 1.35;
    }
    h1 {
        font-size: 12pt;
        text-align: center;
        margin: 0 0 4px;
        letter-spacing: 0.04em;
    }
    .sub { text-align: center; font-size: 11pt; margin-bottom: 2px; }
    .eks-title { text-align: center; font-weight: bold; font-size: 13pt; margin: 14px 0 10px; }
    h2 {
        font-size: 11pt;
        margin: 14px 0 6px;
        border-bottom: 1px solid #333;
        padding-bottom: 2px;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 8px;
        font-size: 11pt;
    }
    th, td {
        border: 1px solid #444;
        padding: 3px 8px;
        text-align: left;
        font-size: 11pt;
    }
    th { background: #f3f4f6; font-weight: 600; font-size: 11pt; }
    td.no, td.pert { text-align: center; width: 48px; }
    .footer-note { margin-top: 18px; font-size: 11pt; color: #444; }
    .ttd { margin-top: 32px; text-align: center; font-size: 11pt; }

    /* Toolbar layar saja (tidak ikut dicetak) */
    .print-bar {
        position: sticky; top: 0; z-index: 20;
        display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: center;
        padding: 10px 12px; margin: 0 0 12px;
        background: #0f172a; color: #fff;
        font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
        font-size: 13px; line-height: 1.2;
    }
    .print-bar a, .print-bar button {
        display: inline-flex; align-items: center; gap: 6px;
        border: 0; border-radius: 8px; padding: 7px 12px;
        font: inherit; font-weight: 600; cursor: pointer;
        text-decoration: none; white-space: nowrap;
    }
    .print-bar a.btn-dl {
        background: #10b981; color: #fff;
    }
    .print-bar a.btn-dl:hover,
    .print-bar a.btn-dl-ghost:hover {
        filter: brightness(1.08); text-decoration: none;
    }
    .print-bar a.btn-dl-ghost {
        background: rgba(255,255,255,0.12); color: #fff; border: 1px solid rgba(255,255,255,0.22);
    }
    .print-bar button.btn-print {
        background: #3b82f6; color: #fff;
    }
    .print-bar .sep {
        opacity: 0.35; padding: 0 2px; user-select: none;
    }
    @media print {
        body { margin: 0; }
        .print-bar { display: none !important; }
        h1, h2, table, .sub, .eks-title, .ttd { break-inside: avoid; }
    }
</style>
</head>
<body>
    <?php
    $dlBaseQ = 'ekskul_id=' . (int)$ekskul_id
        . '&ta_id=' . (int)$ta_id
        . '&semester=' . urlencode($semester);
    $dlXlsx = base_url('/pages/ekskul/kalender.php?' . $dlBaseQ . '&download=xlsx');
    $dlCsv = base_url('/pages/ekskul/kalender.php?' . $dlBaseQ . '&download=csv');
    $backUrl = base_url('/pages/ekskul/kalender.php?' . $dlBaseQ);
    ?>
    <div class="print-bar" role="toolbar" aria-label="Menu cetak dan download">
        <a class="btn-dl" href="<?= e($dlXlsx) ?>" title="Unduh Excel semester <?= e($semester) ?>">
            ⬇ Download Excel
        </a>
        <a class="btn-dl btn-dl-ghost" href="<?= e($dlCsv) ?>" title="Unduh CSV semester <?= e($semester) ?>">
            ⬇ Download CSV
        </a>
        <span class="sep">|</span>
        <button type="button" class="btn-print" data-print-page>
            ⎙ Cetak
        </button>
        <a class="btn-dl-ghost" href="<?= e($backUrl) ?>">
            ← Kembali
        </a>
        <span class="sep" style="opacity:.7">·</span>
        <span style="opacity:.85"><?= e($eks_nama) ?> · <?= e($semester) ?> · <?= e($ta_nama) ?></span>
    </div>

    <h1>KALENDER PELAKSANAAN EKSKUL PILIHAN <?= e(mb_strtoupper($sekolah)) ?></h1>
    <div class="sub">TAHUN AJARAN <?= e($ta_nama) ?></div>
    <div class="sub">Semester <?= e($semester) ?> (<?= e($bulan_label) ?>)</div>

    <div class="eks-title"><?= e($eks_nama) ?><?= e($jam_info) ?></div>

    <?php if (!$by_month): ?>
        <p style="text-align:center;">Belum ada jadwal. Generate kalender terlebih dahulu dari halaman admin.</p>
    <?php else: ?>
        <?php foreach ($by_month as $mkey => $rows): ?>
            <?php
            $ts = strtotime($mkey . '-01');
            $judul = eskkul_bulan_nama((int)date('n', $ts)) . ' ' . date('Y', $ts);
            ?>
            <h2><?= e($judul) ?></h2>
            <table>
                <thead>
                    <tr>
                        <th style="width:40px;">No</th>
                        <th>Hari/Tanggal</th>
                        <th>Keterangan</th>
                        <th style="width:70px;">Pertemuan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; foreach ($rows as $r): ?>
                    <tr>
                        <td class="no"><?= $no++ ?></td>
                        <td><?= e(eskkul_format_tanggal($r['tanggal'])) ?></td>
                        <td><?= e(eskkul_display_keterangan($r)) ?></td>
                        <td class="pert">
                            <?php if (($r['status'] ?? '') === 'latihan'): ?>
                                <?= (int)$r['pertemuan'] ?>
                            <?php else: ?>
                                &nbsp;
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="ttd">
        <div><?= e($sekolah) ?>, ....................</div>
        <div>Pembina Ekskul</div>
        <div style="margin-top:36px;">(........................................)</div>
    </div>
    <script>
    (function () {
        var btn = document.querySelector('[data-print-page]');
        if (btn) btn.addEventListener('click', function () { window.print(); });
        // Cetak otomatis hanya saat buka print preview; menu download tetap bisa dipakai
        // setelah dialog print ditutup / batal.
        window.addEventListener('load', function () {
            setTimeout(function () { window.print(); }, 200);
        });
    })();
    </script>
</body>
</html>
    <?php
    exit;
}

require_once __DIR__ . '/../../includes/header.php';
?>

<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= base_url('/index.php') ?>">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="<?= base_url('/pages/ekskul/index.php') ?>">Ekskul Pilihan</a></li>
        <li class="breadcrumb-item active">Kalender</li>
    </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h4><i class="bi bi-calendar3 me-2"></i>Kalender Ekskul Pilihan</h4>
    <div class="d-flex gap-2 flex-wrap">
        <a href="<?= base_url('/pages/ekskul/index.php') ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-list-ul me-1"></i> Daftar Ekskul
        </a>
        <?php if ($eks): ?>
        <div class="btn-group btn-sm">
            <a href="<?= base_url('/pages/ekskul/kalender.php?ekskul_id=' . (int)$eks['id'] . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester) . '&print=1') ?>"
               class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener">
                <i class="bi bi-printer me-1"></i> Cetak
            </a>
            <button type="button" class="btn btn-outline-success btn-sm dropdown-toggle dropdown-toggle-split"
                    data-bs-toggle="dropdown" aria-expanded="false" title="Download">
                <span class="visually-hidden">Download</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li>
                    <a class="dropdown-item"
                       href="<?= base_url('/pages/ekskul/kalender.php?ekskul_id=' . (int)$eks['id'] . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester) . '&download=xlsx') ?>">
                        <i class="bi bi-file-earmark-excel me-1"></i> Download Excel (.xlsx)
                    </a>
                </li>
                <li>
                    <a class="dropdown-item"
                       href="<?= base_url('/pages/ekskul/kalender.php?ekskul_id=' . (int)$eks['id'] . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester) . '&download=csv') ?>">
                        <i class="bi bi-filetype-csv me-1"></i> Download CSV (.csv)
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <span class="dropdown-item-text small text-muted">
                        Semester <?= e($semester) ?> · TA <?= e($ta_nama) ?>
                    </span>
                </li>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($flash = get_flash()): ?>
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>

<?php if (!$ekskuls): ?>
    <div class="card">
        <div class="card-body text-center py-5">
            <p>Belum ada ekskul. Tambahkan dulu, lalu generate kalender.</p>
            <a href="<?= base_url('/pages/ekskul/tambah.php') ?>" class="btn btn-primary">Tambah Ekskul</a>
        </div>
    </div>
<?php else: ?>

<!-- Filter: Ekskul + TA + Semester (tab) -->
<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="semester" value="<?= e($semester) ?>">
            <div class="col-md-4">
                <label class="form-label">Ekskul</label>
                <select name="ekskul_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($ekskuls as $row): ?>
                        <option value="<?= (int)$row['id'] ?>" <?= ((int)$row['id'] === $ekskul_id) ? 'selected' : '' ?>>
                            <?= e($row['nama']) ?><?= ((int)($row['is_aktif'] ?? 1) !== 1 ? ' (nonaktif)' : '') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Tahun Ajaran</label>
                <select name="ta_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($ta_list as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= ((int)$t['id'] === $ta_id) ? 'selected' : '' ?>>
                            <?= e($t['nama']) ?><?= ((int)($t['is_aktif'] ?? 0) === 1 ? ' *' : '') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <div class="form-text">&nbsp;</div>
                <small class="text-muted">* = TA aktif · tampilan mengikuti semester terpilih</small>
            </div>
        </form>

        <div class="d-flex flex-wrap gap-2 mt-3 align-items-center">
            <span class="text-muted small fw-semibold me-1">Semester:</span>
            <?php foreach (['Ganjil', 'Genap'] as $semOpt): ?>
                <?php
                $isActive = (mb_strtolower($semester) === mb_strtolower($semOpt));
                $semUrl = base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semOpt));
                ?>
                <a href="<?= e($semUrl) ?>"
                   class="btn btn-sm <?= $isActive ? 'btn-success' : 'btn-outline-success' ?>">
                    <i class="bi bi-calendar3 me-1"></i><?= e($semOpt) ?>
                </a>
            <?php endforeach; ?>
            <span class="text-muted small ms-1">
                Rentang: <strong><?= e(eskkul_format_tanggal($range_start)) ?></strong> –
                <strong><?= e(eskkul_format_tanggal($range_end)) ?></strong>
            </span>
        </div>

        <?php
        // Tombol salin kalender dari ekskul lain (default Panahan)
        $copySrc = null;
        foreach ($ekskuls as $row) {
            if ((int)$row['id'] === $ekskul_id) continue;
            if (mb_stripos((string)$row['nama'], 'panahan') !== false) { $copySrc = $row; break; }
            if (!$copySrc) $copySrc = $row;
        }
        if ($copySrc):
        ?>
        <form method="POST" class="mt-3"
              data-confirm="Salin seluruh kalender dari <?= e($copySrc['nama']) ?> ke <?= e($eks['nama'] ?? '') ?> (TA ini)? Pembina & jam tidak ikut berubah.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="copy_calendar">
            <input type="hidden" name="ekskul_id" value="<?= $ekskul_id ?>">
            <input type="hidden" name="ta_id" value="<?= $ta_id ?>">
            <input type="hidden" name="semester" value="<?= e($semester) ?>">
            <input type="hidden" name="source_ekskul_id" value="<?= (int)$copySrc['id'] ?>">
            <button type="submit" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-clipboard-data me-1"></i>
                Samakan kalender dengan <?= e($copySrc['nama']) ?>
                <span class="text-muted">(kecuali pembina &amp; jam)</span>
            </button>
        </form>
        <?php endif; ?>

        <hr class="my-3">

        <form method="POST" class="row g-2 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="generate">
            <input type="hidden" name="ekskul_id" value="<?= $ekskul_id ?>">
            <input type="hidden" name="ta_id" value="<?= $ta_id ?>">
            <div class="col-md-3">
                <label class="form-label">Semester (generate)</label>
                <select name="semester" class="form-select form-select-sm">
                    <?php foreach (['Ganjil', 'Genap'] as $semOpt): ?>
                        <option value="<?= e($semOpt) ?>" <?= (mb_strtolower($semester) === mb_strtolower($semOpt)) ? 'selected' : '' ?>><?= e($semOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Hari (generate)</label>
                <select name="hari" class="form-select form-select-sm">
                    <?php $defHari = $eks['hari'] ?? 'Sabtu'; foreach ($hari_opsi as $h): ?>
                        <option value="<?= e($h) ?>" <?= ($defHari === $h) ? 'selected' : '' ?>><?= e($h) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <div class="form-text mb-1">
                    Hanya mengisi tanggal pada semester terpilih · Tanggal baru = <em>belum mulai</em>; yang sudah ada tidak ditimpa.
                </div>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-calendar-plus me-1"></i> Generate Kalender
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($eks): ?>
<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex flex-wrap gap-3 align-items-start">
            <div class="flex-grow-1">
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                    <strong><?= e($eks['nama']) ?></strong>
                    <span class="badge bg-success">Semester <?= e($semester) ?></span>
                    <span class="badge bg-secondary"><?= e($eks['hari']) ?></span>
                    <?php if (!empty($eks['pembina'])): ?>
                        <span class="text-muted">Pembina: <?= e($eks['pembina']) ?></span>
                    <?php endif; ?>
                </div>
                <form method="POST" class="row g-2 align-items-end">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_jam">
                    <input type="hidden" name="ekskul_id" value="<?= $ekskul_id ?>">
                    <input type="hidden" name="ta_id" value="<?= $ta_id ?>">
                    <input type="hidden" name="semester" value="<?= e($semester) ?>">
                    <div class="col-auto">
                        <label class="form-label small mb-1 fw-semibold">Jam Mulai <span class="text-muted fw-normal">(manual)</span></label>
                        <input type="time" name="jam_mulai" class="form-control form-control-sm"
                               value="<?= e(!empty($eks['jam_mulai']) ? substr($eks['jam_mulai'], 0, 5) : '') ?>"
                               style="width:9.5rem;">
                    </div>
                    <div class="col-auto">
                        <label class="form-label small mb-1 fw-semibold">Jam Selesai <span class="text-muted fw-normal">(manual)</span></label>
                        <input type="time" name="jam_selesai" class="form-control form-control-sm"
                               value="<?= e(!empty($eks['jam_selesai']) ? substr($eks['jam_selesai'], 0, 5) : '') ?>"
                               style="width:9.5rem;">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-outline-success btn-sm">
                            <i class="bi bi-clock me-1"></i> Simpan Jam
                        </button>
                    </div>
                    <div class="col-12">
                        <div class="form-text">
                            Jam diisi <strong>manual</strong> di sini (tidak otomatis dari generate).
                            Bisa ketik 09.45 / 09:45 — disimpan ke data ekskul.
                        </div>
                    </div>
                </form>
            </div>
            <div class="text-muted small text-md-end">
                Total <strong><?= count($entries) ?></strong> tanggal ·
                Latihan <strong><?= (int)$stat['latihan'] ?></strong> ·
                Libur <strong><?= (int)$stat['libur'] ?></strong> ·
                Cadangan <strong><?= (int)$stat['cadangan'] ?></strong> ·
                Belum mulai <strong><?= (int)$stat['belum_mulai'] ?></strong>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!$entries): ?>
    <div class="card">
        <div class="card-body text-center py-5 text-muted">
            Belum ada tanggal pada kalender semester <strong><?= e($semester) ?></strong> untuk ekskul/TA ini.<br>
            Klik <strong>Generate Kalender</strong> untuk membuat daftar Sabtu (atau hari lain) pada semester terpilih.
        </div>
    </div>
<?php else: ?>

<form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update_rows">
    <input type="hidden" name="ekskul_id" value="<?= $ekskul_id ?>">
    <input type="hidden" name="ta_id" value="<?= $ta_id ?>">
    <input type="hidden" name="semester" value="<?= e($semester) ?>">

    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <small class="text-muted">
            Semester <strong><?= e($semester) ?></strong> ·
            Ubah status per tanggal, lalu <strong>Simpan Perubahan</strong>.
            Pertemuan otomatis dihitung untuk status Latihan.
        </small>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan
            </button>
        </div>
    </div>

    <?php foreach ($by_month as $mkey => $rows): ?>
        <?php
        $ts = strtotime($mkey . '-01');
        $judul = eskkul_bulan_nama((int)date('n', $ts)) . ' ' . date('Y', $ts);
        ?>
        <div class="card mb-3">
            <div class="card-header bg-white">
                <strong><?= e($judul) ?></strong>
                <span class="badge bg-light text-dark border ms-2">Semester <?= e($semester) ?></span>
                <span class="text-muted small ms-2"><?= count($rows) ?> tanggal</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40px;">No</th>
                                <th>Hari/Tanggal</th>
                                <th style="width:130px;">Status</th>
                                <th>Keterangan</th>
                                <th style="width:80px;" class="text-center">Pertemuan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($rows as $r): ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= e(eskkul_format_tanggal($r['tanggal'])) ?></td>
                                <td>
                                    <select name="row[<?= (int)$r['id'] ?>][status]" class="form-select form-select-sm">
                                        <?php
                                        $opts = [
                                            'belum_mulai' => 'belum mulai',
                                            'latihan' => 'Latihan',
                                            'libur' => 'Libur',
                                            'cadangan' => 'Cadangan',
                                        ];
                                        foreach ($opts as $val => $lab):
                                        ?>
                                            <option value="<?= e($val) ?>" <?= (($r['status'] ?? '') === $val) ? 'selected' : '' ?>><?= e($lab) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="text"
                                           name="row[<?= (int)$r['id'] ?>][keterangan]"
                                           class="form-control form-control-sm"
                                           maxlength="255"
                                           placeholder="Latihan / Libur (SSC) / Cadangan"
                                           value="<?= e($r['keterangan'] ?? '') ?>">
                                </td>
                                <td class="text-center">
                                    <?php if (($r['status'] ?? '') === 'latihan'): ?>
                                        <span class="badge bg-primary"><?= (int)$r['pertemuan'] ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="mb-4 d-flex gap-2 flex-wrap">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check2-circle me-1"></i> Simpan Perubahan
        </button>
        <a href="<?= base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester) . '&print=1') ?>"
           class="btn btn-outline-primary" target="_blank" rel="noopener">
            <i class="bi bi-printer me-1"></i> Cetak Kalender <?= e($semester) ?>
        </a>
        <a href="<?= base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester) . '&download=xlsx') ?>"
           class="btn btn-outline-success">
            <i class="bi bi-file-earmark-excel me-1"></i> Download Excel
        </a>
        <a href="<?= base_url('/pages/ekskul/kalender.php?ekskul_id=' . $ekskul_id . '&ta_id=' . $ta_id . '&semester=' . urlencode($semester) . '&download=csv') ?>"
           class="btn btn-outline-secondary">
            <i class="bi bi-filetype-csv me-1"></i> Download CSV
        </a>
    </div>
</form>

<form method="POST" class="mb-4"
      data-confirm="Kembalikan semua tanggal semester <?= e($semester) ?> ke 'belum mulai'? Nomor pertemuan semester ini akan dihapus.">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="clear">
    <input type="hidden" name="ekskul_id" value="<?= $ekskul_id ?>">
    <input type="hidden" name="ta_id" value="<?= $ta_id ?>">
    <input type="hidden" name="semester" value="<?= e($semester) ?>">
    <button type="submit" class="btn btn-outline-danger">
        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Semester <?= e($semester) ?>
    </button>
</form>

<?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
