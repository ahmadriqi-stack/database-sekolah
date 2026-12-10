<?php
/**
 * Multi-AI Provider API Endpoint
 * Supports: Gemini, Groq, OpenAI, Deepgram
 */
// Resource limits — override php.ini defaults untuk API berat
ini_set('post_max_size', '60M');
ini_set('upload_max_filesize', '50M');
ini_set('memory_limit', '512M');
ini_set('max_execution_time', '900');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
// Error reporting diatur terpusat di config/debug.php (via koneksi.php)

// ─── CORS: same-origin only + localhost (jangan wildcard tunnel) ─
$allowedOrigins = ['http://localhost', 'http://localhost:8888', 'http://127.0.0.1', 'http://127.0.0.1:8888'];
$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
$currentHost = $_SERVER['HTTP_HOST'] ?? '';
$originHost = $requestOrigin !== '' ? (parse_url($requestOrigin, PHP_URL_HOST) ?: '') : '';
// Allow: no Origin (same-origin/server), localhost list, atau host yang sama dengan request ini
// (termasuk domain Cloudflare tunnel yang sedang dipakai — tanpa wildcard)
$isAllowed = empty($requestOrigin)
    || in_array($requestOrigin, $allowedOrigins, true)
    || ($currentHost !== '' && $originHost === $currentHost);
if ($isAllowed) {
    if (!empty($requestOrigin)) {
        header('Access-Control-Allow-Origin: ' . $requestOrigin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['success' => false, 'error' => 'Metode tidak diizinkan']); exit(); }

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/ai_providers.php';
require_once __DIR__ . '/ai_helpers.php';

// ─── Helper: Kompresi audio menggunakan ffmpeg ───
function _compressAudioFile($filePath, $mimeType) {
    $outputPath = tempnam(sys_get_temp_dir(), 'comp_') . '.mp3';

    // Cari ffmpeg (Linux/Mac/Windows)
    $ffmpeg = '';
    $candidates = ['ffmpeg', '/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg'];
    foreach ($candidates as $bin) {
        $binEsc = escapeshellcmd($bin);
        $found = trim(shell_exec("which $binEsc 2>/dev/null || where $binEsc 2>/dev/null || echo ''"));
        if (!empty($found)) { $ffmpeg = escapeshellcmd($found); break; }
    }
    if (empty($ffmpeg)) return false;

    // Determine input options
    $inputOpts = '';
    if (stripos($mimeType, 'video/') !== false) {
        // Extract audio from video
        $inputOpts = '-vn -acodec libmp3lame -b:a 64k -ar 22050 -ac 1';
    } else {
        // Compress audio
        $inputOpts = '-b:a 64k -ar 22050 -ac 1';
    }

    $cmd = escapeshellarg($ffmpeg) . ' -y -i ' . escapeshellarg($filePath) . ' ' . $inputOpts . ' ' . escapeshellarg($outputPath);
    exec($cmd, $output, $ret);

    if ($ret === 0 && file_exists($outputPath)) {
        $data = file_get_contents($outputPath);
        unlink($outputPath);
        if (strlen($data) > 100) return $data; // sanity check
    }
    @unlink($outputPath);
    return false;
}

// ─── Session Check (after DB connection) ─────────────────
if (!isset($_SESSION['user_id'])) {
    error_log("AI: Permintaan tidak sah - tidak ada session user_id. IP: " . ($_SERVER['REMOTE_ADDR'] ?? '?'));
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Tidak sah - Silakan login terlebih dahulu.']);
    exit();
}

// ─── Role Check: hanya admin/guru ─────────────────────────
$aiRole = $_SESSION['user_role'] ?? '';
if (!in_array($aiRole, ['admin', 'guru'], true)) {
    error_log("AI: Role tidak diizinkan role=$aiRole user=" . ($_SESSION['user_id'] ?? '?'));
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Akses ditolak - hanya untuk admin/guru.']);
    exit();
}

// ─── CSRF Verification (wajib) ───────────────────────────
// Ambil dari header X-CSRF-Token atau body JSON/POST
$input = json_decode(file_get_contents('php://input'), true);
if (!$input && !empty($_POST)) {
    $input = $_POST;
}
$csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$csrfBody = $input['csrf_token'] ?? $_POST['csrf_token'] ?? '';
$csrfToken = $csrfHeader !== '' ? $csrfHeader : $csrfBody;

if (empty($csrfToken) || !verify_csrf($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Token keamanan tidak valid']);
    exit();
}

// ─── Rate Limiting (setelah auth + CSRF — user login saja yang dihitung) ───
// 30 requests per 60 detik per user+IP, memakai check_rate_limit() terpusat.
if (!check_rate_limit('api_ai', 30, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar.']);
    exit();
}

$action = $input['action'] ?? $_POST['action'] ?? '';

// Audio upload guards: never trust client paths/MIME, and cap temporary storage.
$audioMaxBytes = 100 * 1024 * 1024;
$audioChunkMaxBytes = 10 * 1024 * 1024;
$detectAudioMime = static function (string $path): string {
    if (!is_file($path) || filesize($path) <= 0 || !class_exists('finfo')) return '';
    $detected = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    return is_string($detected) ? strtolower(trim($detected)) : '';
};
$audioMimeAllowed = static function (string $mime): bool {
    return (bool)preg_match('/^(audio\\/(mpeg|mp3|wav|x-wav|wave|x-m4a|mp4|ogg|webm|flac|aac)|video\\/(mp4|webm|quicktime))$/i', $mime);
};

if (empty($action)) {
    echo json_encode(['success' => false, 'error' => 'Action tidak ditemukan']);
    exit();
}

$provider = getSetting($conn, 'ai_provider', 'gemini');

// Auto-detect: if provider key is empty, fallback
if ($provider === 'gemini') {
    $geminiKey = getSetting($conn, 'gemini_api_key', '');
    if (empty($geminiKey)) {
        $provider = 'groq';
        error_log("AI: Gemini key empty, fallback to Groq");
    }
} elseif ($provider === 'deepgram') {
    $deepgramKey = getSetting($conn, 'deepgram_api_key', '');
    if (empty($deepgramKey)) {
        $provider = 'groq';
        error_log("AI: Deepgram key empty, fallback to Groq");
    }
}

// Deepgram hanya untuk transkripsi. Untuk aksi teks, pakai Groq langsung
// agar tidak selalu gagal dulu lalu baru fallback.
$isTextAction = true;
if ($action === 'transcribe_audio' || $action === 'transcribe_audio_form') {
    $isTextAction = false;
}
if ($provider === 'deepgram' && $isTextAction) {
    $groqKey = getSetting($conn, 'groq_api_key', '');
    if (!empty($groqKey)) {
        $provider = 'groq';
        error_log("AI: Deepgram hanya untuk transkripsi — text action dialihkan ke Groq");
    }
}

error_log("AI request: provider=$provider, action=$action, user=" . ($_SESSION['user_id'] ?? '?'));

// ─── Provider & helper functions loaded from includes ─
// ai_providers.php: callGemini, callGroq, callOpenAI, callTogether, callDeepgram, callAI, callAIWithFallback
// ai_helpers.php: _chunkTranscript, _cleanModuleHtml, _stripHtmlLen, _buildAIProviderPayload,
//                 _detailProfile, _generateOneComponent, _chunkComponentTask

// ─── ACTION: generate_perangkat_pembelajaran ─────────────
// Mode:
// - generate (default): generate komponen terpilih, return HTML, TANPA simpan
// - save: simpan final_html (untuk update/insert dari frontend)
if ($action === 'generate_perangkat_pembelajaran') {
    ob_clean();

    try {
        $mode = ($input['mode'] ?? 'generate') === 'save' ? 'save' : 'generate';
        $editId = intval($input['id'] ?? 0);

        $mata_pelajaran = $input['mata_pelajaran'] ?? '';
        $kelas = intval($input['kelas'] ?? 7);
        $fase = $input['fase'] ?? 'F';
        $tema = $input['tema'] ?? '';
        $sub_tema = $input['sub_tema'] ?? '';
        $alokasi_waktu = intval($input['alokasi_waktu'] ?? 2);
        $jumlah_pertemuan = max(1, intval($input['jumlah_pertemuan'] ?? 1));
        $komponen = $input['komponen'] ?? ['tujuan_pembelajaran', 'kegiatan_pembelajaran', 'asesmen'];

        $kompetensi_dasar = $input['kompetensi_dasar'] ?? '';
        $indikator = $input['indikator'] ?? '';
        $model_pembelajaran = $input['model_pembelajaran'] ?? '';
        $metode_pembelajaran = $input['metode_pembelajaran'] ?? '';
        $moda_pembelajaran = $input['moda_pembelajaran'] ?? 'Luring';
        $lingkungan_belajar = $input['lingkungan_belajar'] ?? 'Kelas';
        $media_sarana = $input['media_sarana'] ?? '';
        $target_peserta = $input['target_peserta'] ?? '';
        $konteks = $input['konteks'] ?? '';

        // ── SAVE MODE: langsung simpan HTML dari frontend ──
        if ($mode === 'save') {
            $finalHtml = trim($input['final_html'] ?? '');
            if ($finalHtml === '') {
                echo json_encode(['success' => false, 'error' => 'Konten kosong, tidak ada yang disimpan.']);
                exit();
            }
            if (empty($mata_pelajaran) || empty($tema)) {
                echo json_encode(['success' => false, 'error' => 'Mata pelajaran dan tema harus diisi']);
                exit();
            }

            $komponenArr = is_array($input['komponen'] ?? null) ? $input['komponen'] : [];
            // Sanitasi HTML sebelum simpan (blokir script/iframe/event handler)
            $finalHtml = function_exists('sanitize_html') ? sanitize_html($finalHtml) : $finalHtml;
            $kontenData = [
                'form_data' => [
                    'mata_pelajaran' => $mata_pelajaran,
                    'kelas' => $kelas,
                    'fase' => $fase,
                    'tema' => $tema,
                    'sub_tema' => $sub_tema,
                    'alokasi_waktu' => $alokasi_waktu,
                    'jumlah_pertemuan' => $jumlah_pertemuan,
                    'kompetensi_dasar' => $kompetensi_dasar,
                    'indikator' => $indikator,
                    'model_pembelajaran' => $model_pembelajaran,
                    'metode_pembelajaran' => $metode_pembelajaran,
                    'moda_pembelajaran' => $moda_pembelajaran,
                    'lingkungan_belajar' => $lingkungan_belajar,
                    'media_sarana' => $media_sarana,
                    'target_peserta' => $target_peserta,
                    'konteks' => $konteks,
                ],
                'komponen' => $komponenArr,
                'full_html' => $finalHtml,
                'char_count' => _stripHtmlLen($finalHtml),
                'generated_at' => date('c'),
            ];
            $kontenJson = json_encode($kontenData, JSON_UNESCAPED_UNICODE);

            if ($editId > 0 && $aiRole !== 'admin') {
                echo json_encode(['success' => false, 'error' => 'Guru hanya dapat menyimpan perangkat baru. Perubahan perangkat lama memerlukan admin.']);
                exit();
            }

            if ($editId > 0) {
                $stmt = $conn->prepare("UPDATE perangkat_pembelajaran SET mata_pelajaran=?, kelas=?, fase=?, tema=?, sub_tema=?, alokasi_waktu=?, jumlah_pertemuan=?, konten=? WHERE id=?");
                $stmt->bind_param('sississsi', $mata_pelajaran, $kelas, $fase, $tema, $sub_tema, $alokasi_waktu, $jumlah_pertemuan, $kontenJson, $editId);
            } else {
                $stmt = $conn->prepare("INSERT INTO perangkat_pembelajaran (mata_pelajaran, kelas, fase, tema, sub_tema, alokasi_waktu, jumlah_pertemuan, konten) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param('sississs', $mata_pelajaran, $kelas, $fase, $tema, $sub_tema, $alokasi_waktu, $jumlah_pertemuan, $kontenJson);
            }

            if ($stmt->execute()) {
                $insertId = $editId > 0 ? $editId : $stmt->insert_id;
                if (ob_get_length() !== false) @ob_end_clean();
                echo json_encode([
                    'success' => true,
                    'id' => $insertId,
                    'html' => $finalHtml,
                    'char_count' => $kontenData['char_count'],
                    'komponen_count' => count($komponenArr),
                    'message' => $editId > 0 ? 'Modul Ajar berhasil diperbarui' : 'Modul Ajar berhasil dibuat'
                ]);
            } else {
                error_log("AI save error: " . $conn->error);
                echo json_encode(['success' => false, 'error' => 'Gagal menyimpan data.']);
            }
            $stmt->close();
            exit();
        }

        // ── GENERATE MODE ──
        if (empty($mata_pelajaran) || empty($tema)) {
            echo json_encode(['success' => false, 'error' => 'Mata pelajaran dan tema harus diisi']);
            exit();
        }

        // Level detail: ringkas | lengkap | super (default super = output panjang)
        $detailLevel = strtolower(trim((string)($input['detail'] ?? 'super')));
        if (!in_array($detailLevel, ['ringkas', 'lengkap', 'super'], true)) {
            $detailLevel = 'super';
        }
        $dp = _detailProfile($detailLevel);
        $detailLabel = $detailLevel === 'super' ? 'Super Panjang' : ($detailLevel === 'lengkap' ? 'Lengkap' : 'Ringkas');

        // ── EXPAND MODE: perpanjang HTML yang sudah ada ──
        if (!empty($input['expand_only'])) {
            $htmlBefore = trim((string)($input['html_before'] ?? ''));
            if ($htmlBefore === '') {
                echo json_encode(['success' => false, 'error' => 'Tidak ada konten yang bisa diperpanjang.']);
                exit();
            }
            $expandTarget = $detailLevel === 'super' ? 20000 : ($detailLevel === 'lengkap' ? 12000 : 8000);
            $expandUser = "=== KONTEKS MODUL ===\n{$mata_pelajaran} · Kelas {$kelas} · Tema {$tema}\n"
                . ($sub_tema ? "Sub Tema: {$sub_tema}\n" : '')
                . "KD: {$kompetensi_dasar}\nIPK: {$indikator}\n"
                . "Model: {$model_pembelajaran}\nMetode: {$metode_pembelajaran}\n"
                . "Jumlah pertemuan: {$jumlah_pertemuan} × {$alokasi_waktu} JP\n"
                . "\n=== KONTEN LAMA (mungkin terpotong) ===\n" . substr($htmlBefore, 0, 6000) . "\n\n"
                . "TULIS ULANG seluruh modul menjadi versi yang JAUH LEBIH LENGKAP dan PANJANG.\n"
                . "- Pertahankan semua komponen dan struktur HTML <div class='section-box'>\n"
                . "- Tambah detail, contoh, tabel, butir soal, langkah kegiatan, rubrik\n"
                . "- Target minimal {$expandTarget} karakter konten (tanpa tag HTML)\n"
                . "- Level detail: {$detailLabel}\n"
                . "- Output hanya HTML modul, tanpa <html>/<head>/<body>";
            $expandPayload = _buildAIProviderPayload(
                $provider,
                "Anda adalah penulis perangkat pembelajaran Kurikulum Merdeka SMP berpengalaman. Perpanjang modul ajar menjadi sangat lengkap, detail, HTML.",
                $expandUser,
                16384,
                0.72
            );
            $expandResult = callAIWithFallback($provider, $conn, $expandPayload);
            if (ob_get_length() !== false) @ob_end_clean();
            if (!$expandResult['success']) {
                echo json_encode(['success' => false, 'error' => $expandResult['error'] ?? 'Gagal memperpanjang konten']);
                exit();
            }
            $newHtml = _cleanModuleHtml($expandResult['result']);
            $newChars = _stripHtmlLen($newHtml);
            $oldChars = _stripHtmlLen($htmlBefore);
            if ($newChars < $oldChars) {
                // Jika hasil expand lebih pendek, gabung: simpan yang lama + tambahan
                $newHtml = $htmlBefore . "\n\n" . $newHtml;
                $newChars = _stripHtmlLen($newHtml);
            }
            echo json_encode([
                'success' => $newHtml !== '',
                'html' => $newHtml,
                'char_count' => $newChars,
                'char_before' => $oldChars,
                'detail' => $detailLevel,
                'message' => "Diperpanjang: {$oldChars} → {$newChars} karakter",
            ]);
            exit();
        }

        // Spesifikasi komponen — target panjang sangat detail
        $komponenSpecs = [
            'profil_pancasila' => [
                'title' => 'Profil Pelajar Pancasila',
                'min_chars' => 900,
                'task' => "Tulis lengkap:
1. Dimensi profil pelajar yang relevan dengan tema ini (minimal 3 dimensi, mis. bernalar kritis, kreatif, berkebinekaan global, gotong royong, mandiri, bermoral)
2. Elemen di dalam tiap dimensi
3. Contoh perilaku siswa yang terlihat saat pembelajaran tema ini
4. Strategi guru menumbuhkan dimensi tersebut di kelas
5. Tabel pemetaan dimensi → kegiatan pembelajaran
Minimal 400 kata isi.",
            ],
            'tujuan_pembelajaran' => [
                'title' => 'Tujuan Pembelajaran',
                'min_chars' => 700,
                'task' => "Tulis Tujuan Pembelajaran (TP) yang spesifik dan terukur:
1. Minimal 5 TP dengan kata kerja operasional (C1-C6)
2. TP terhubung ke KD/IPK dan tema
3. Setiap TP diberi nomor + penjelasan singkat capaiannya
4. Tabel hubungan TP ↔ aspek pengetahuan/keterampilan/sikap
Jangan hanya 3 kalimat pendek — rinciakan indikator keberhasilannya.",
            ],
            'pemahaman_bermakna' => [
                'title' => 'Pemahaman Bermakna',
                'min_chars' => 700,
                'task' => "Tulis Pemahaman Bermakna:
1. Pemahaman Berhubungan (koneksi antar konsep dalam mapel)
2. Pemahaman Berinteraksi (koneksi ke kehidupan sehari-hari siswa)
3. Pemahaman Kontekstual (relevansi dengan isu lokal/nasional/global)
4. Contoh pertanyaan yang mengarah ke pemahaman bermakna
Minimal 3 bagian dengan penjelasan panjang.",
            ],
            'pertanyaan_pemantik' => [
                'title' => 'Pertanyaan Pemantik',
                'min_chars' => 700,
                'task' => "Tulis Pertanyaan Pemantik:
1. Minimal 6 pertanyaan pemantik yang memancing rasa ingin tahu
2. Kelompokkan: pemantik pembuka, pemantik inti, pemantik penutup
3. Untuk tiap pertanyaan, tulis jawaban kasar yang diharapkan + alasan pemantik
4. Sertakan 2 pertanyaan pemantik berbasis cerita/visual/data",
            ],
            'kompetensi_dasar' => [
                'title' => 'Kompetensi Dasar & Indikator',
                'min_chars' => 900,
                'task' => "Tulis Kompetensi Dasar & IPK:
1. Rincikan KD pengetahuan dan keterampilan
2. Untuk tiap KD, minimal 3 Indikator Pencapaian Kompetensi (IPK)
3. Tabel: KD | IPK | Dimensi Profil Pelajar | Kata kunci penilaian
4. Sertakan elemen penilaian yang relevan (pengetahuan, keterampilan, sikap)",
            ],
            'kegiatan_pembelajaran' => [
                'title' => 'Kegiatan Pembelajaran',
                'min_chars' => 3500, // akan digenerate per pertemuan
                'task' => 'SPECIAL', // ditangani loop pertemuan
            ],
            'asesmen' => [
                'title' => 'Asesmen Diagnostik, Formatif & Sumatif',
                'min_chars' => 2800,
                'task' => "Tulis asesmen LENGKAP:
1. Asesmen Diagnostik awal: 4 soal pilihan ganda + 2 uraian singkat + kunci/jawaban + analisis
2. Asesmen Formatif proses: 6 soal pilihan ganda (dengan pembahasan) + 2 soal uraian + rubrik penskoran
3. Asesmen Sumatif akhir: 8 soal pilihan ganda + 3 soal uraian/pembahasan + rubrik penskoran lengkap
4. Tabel: butir soal | KD | dimensi profil pelajar | skor
5. Setiap soal harus kontekstual dengan tema dan kelas",
            ],
            'lkpd' => [
                'title' => 'Lembar Kerja Siswa (LKPD)',
                'min_chars' => 1800,
                'task' => "Tulis LKPD terstruktur siap cetak:
1. Identitas: nama, kelas, tanggal, pertemuan, tema
2. Tujuan belajar
3. Sarana/prasarana
4. Langkah kerja langkah demi langkah (minimal 6 langkah detail)
5. Tabel pengamatan/hasil untuk siswa
6. Lembar refleksi diri
7. Instruksi guru / diferensiasi jika perlu
Gunakan tabel untuk kolom pengisian siswa.",
            ],
            'refleksi' => [
                'title' => 'Refleksi Pembelajaran',
                'min_chars' => 600,
                'task' => "Tulis Refleksi:
1. Pertanyaan refleksi kognitif (apa yang dipahami)
2. Refleksi afektif (perasaan saat belajar)
3. Refleksi metakognitif (strategi belajar yang berhasil)
4. Pertanyaan evaluasi guru terhadap proses belajar
5. Jurnal belajar singkat untuk siswa
Minimal 8 pertanyaan refleksi dengan panduan jawaban.",
            ],
            'materi_pembelajaran' => [
                'title' => 'Materi Pembelajaran',
                'min_chars' => 2500,
                'task' => "Tulis Materi Pembelajaran secara mendalam:
1. Konsep dasar (penjelasan panjang, bukan definisi singkat)
2. Rumus/prinsip/alur berpikir jika relevan
3. Minimal 5 contoh soal bertingkat (mudah → sedang → sulit) + pembahasan
4. Latihan mandiri minimal 8 butir
5. Kesalahan umum siswa + cara mengatasinya
6. Kaitan dengan kehidupan nyata dan tema",
            ],
            'media_sarana' => [
                'title' => 'Media & Sarana Pembelajaran',
                'min_chars' => 700,
                'task' => "Tulis Media & Sarana:
1. Tabel: media | jenis | kegunaan | ketersediaan
2. Hardware, software, bahan ajar, alat peraga
3. Media digital (video, simulasi, aplikasi) + alternatif jika tidak ada internet
4. Persiapan guru sebelum kelas
5. Penggunaan media per tahap kegiatan",
            ],
            'target_peserta' => [
                'title' => 'Target Peserta Didik',
                'min_chars' => 700,
                'task' => "Tulis Target Peserta Didik:
1. Karakteristik perkembangan siswa kelas ini
2. Kebelajaran visual/auditori/kinestetik (dominan)
3. Kesiapan belajar dan hambatan umum
4. Strategi diferensiasi (pembelajaran berdiferensiasi)
5. Inklusi: dukungan untuk siswa dengan kebutuhan khusus ringan",
            ],
        ];

        if (!is_array($komponen)) $komponen = [];
        $requested = [];
        foreach ($komponen as $k) {
            if (isset($komponenSpecs[$k])) $requested[] = $k;
        }
        if (empty($requested)) {
            $requested = ['tujuan_pembelajaran', 'kegiatan_pembelajaran', 'asesmen'];
        }

        $context = "=== INFORMASI MODUL AJAR ===\n";
        $context .= "Mata Pelajaran: {$mata_pelajaran}\n";
        $context .= "Kelas: {$kelas} | Fase: {$fase}\n";
        $context .= "Tema / Bab: {$tema}\n";
        if ($sub_tema) $context .= "Sub Tema: {$sub_tema}\n";
        $context .= "Alokasi Waktu: {$alokasi_waktu} JP × {$jumlah_pertemuan} pertemuan = " . ($alokasi_waktu * $jumlah_pertemuan) . " JP total\n";
        if ($kompetensi_dasar) $context .= "\nKompetensi Dasar (KD):\n{$kompetensi_dasar}\n";
        if ($indikator) $context .= "\nIndikator Pencapaian Kompetensi (IPK):\n{$indikator}\n";
        if ($model_pembelajaran) $context .= "\nModel Pembelajaran: {$model_pembelajaran}\n";
        if ($metode_pembelajaran) $context .= "\nMetode Pembelajaran: {$metode_pembelajaran}\n";
        if ($moda_pembelajaran) $context .= "\nModa Pembelajaran: {$moda_pembelajaran}\n";
        if ($lingkungan_belajar) $context .= "\nLingkungan Belajar: {$lingkungan_belajar}\n";
        if ($media_sarana) $context .= "\nMedia & Sarana: {$media_sarana}\n";
        if ($target_peserta) $context .= "\nTarget Peserta Didik: {$target_peserta}\n";
        if ($konteks) $context .= "\nCatatan Khusus: {$konteks}\n";

        $modelNote = '';
        if ($model_pembelajaran) {
            if (stripos($model_pembelajaran, 'Problem Based Learning') !== false) {
                $modelNote = "Gunakan alur PBL: Identifikasi Masalah → Brainstorming → Pengumpulan Data → Analisis Data → Pengujian Hipotesis → Penyusunan Laporan.";
            } elseif (stripos($model_pembelajaran, 'Discovery') !== false) {
                $modelNote = "Gunakan Discovery Learning: Stimulasi → Identifikasi Masalah → Pengumpulan Data → Pengolahan Data → Verifikasi → Generalisasi.";
            } elseif (stripos($model_pembelajaran, 'Project Based') !== false) {
                $modelNote = "Gunakan PjBL: Penentuan Pertanyaan Dasar → Perencanaan → Monitoring → Pengujian Hasil → Evaluasi Pengalaman.";
            } elseif (stripos($model_pembelajaran, 'Inquiry') !== false) {
                $modelNote = "Gunakan Inquiry: Observasi → Formulasi Pertanyaan → Hipotesis → Pengumpulan Data → Analisis → Kesimpulan.";
            } elseif (stripos($model_pembelajaran, 'Scientific') !== false || stripos($model_pembelajaran, '5M') !== false) {
                $modelNote = "Gunakan Scientific Approach 5M: Mengamati → Menanya → Mencoba → Menalar → Mengomunikasikan.";
            } elseif (stripos($model_pembelajaran, 'Contextual') !== false || stripos($model_pembelajaran, 'CTL') !== false) {
                $modelNote = "Gunakan CTL: Konstruksi → Model → Demonstration → Application → Interaction → Transfer.";
            } elseif (stripos($model_pembelajaran, 'STAD') !== false) {
                $modelNote = "Gunakan STAD: pembagian kelompok heterogen, tugas belajar, kuis individual, skor tim.";
            }
        }
        if ($modelNote) $context .= "\nATURAN MODEL: {$modelNote}\n";

        $htmlParts = [];
        $errors = [];
        $totalChars = 0;
        $progressLog = [];

        foreach ($requested as $idx => $key) {
            $spec = $komponenSpecs[$key];
            $minForLevel = (int)max(400, round($spec['min_chars'] * $dp['mul']));
            $tokens = $dp['max_tokens'];
            $maxExpand = $dp['max_expand'];

            if ($spec['task'] === 'SPECIAL') {
                // Kegiatan pembelajaran: generate per pertemuan agar panjang & detail
                $pertemuanHtml = '';
                $pertemuanMin = (int)max(900, round(1400 * $dp['mul']));
                for ($p = 1; $p <= $jumlah_pertemuan; $p++) {
                    $task = "Tulis KEGIATAN PEMBELAJARAN untuk PERTEMUAN KE-{$p} dari {$jumlah_pertemuan}
(Alokasi: {$alokasi_waktu} JP = sekitar " . ($alokasi_waktu * 40) . " menit)

Struktur WAJIB lengkap:
A. PENDAHULUAN (±15-20% waktu)
   - Salam, doa, presensi, apersepsi, motivasi, penyampaian tujuan & KI/Pahlawan berkarakter
B. KEGIATAN INTI (±60-70% waktu) sesuai model pembelajaran
   - Langkah demi langkah (bukan judul saja)
   - Peran guru & siswa
   - Contoh dialog/teks guru
   - Lembar kerja / tugas mandiri / diskusi kelompok
   - Penilaian formatif di tengah kegiatan
C. PENUTUP (±15-20% waktu)
   - Kesimpulan bersama, refleksi, doa, salam, umpan balik

Format tabel alur waktu:
| Tahap | Aktivitas Guru | Aktivitas Siswa | Alokasi | Penilaian |

Minimal {$pertemuanMin} karakter konten untuk pertemuan ini. Detail, siap langsung dipakai guru di kelas. Level detail: {$detailLabel}.";

                    $part = _generateOneComponent($provider, $conn, $context, "Kegiatan Pembelajaran Pertemuan {$p}", $task, $pertemuanMin, $tokens, $maxExpand);
                    if ($part['success']) {
                        $pertemuanHtml .= "\n" . $part['html'];
                        $totalChars += $part['chars'];
                        $progressLog[] = "kegiatan_p{$p}: {$part['chars']} char";
                        error_log("PP_GEN: kegiatan pertemuan {$p} ok, chars={$part['chars']}");
                    } else {
                        $errors[] = "Pertemuan {$p}: " . ($part['error'] ?? 'gagal');
                        $progressLog[] = "kegiatan_p{$p}: FAIL";
                    }
                    if ($p < $jumlah_pertemuan) sleep(1);
                }
                if ($pertemuanHtml !== '') {
                    // Bungkus dengan judul komponen jika AI belum memberi section-box utama
                    if (stripos($pertemuanHtml, 'section-box') === false) {
                        $pertemuanHtml = "<div class='section-box'><h5>{$spec['title']}</h5>{$pertemuanHtml}</div>";
                    }
                    $htmlParts[] = trim($pertemuanHtml);
                }
                continue;
            }

            // Level lengkap/super: potong komponen besar jadi beberapa panggilan AI
            $chunkedKeys = ['asesmen', 'materi_pembelajaran', 'lkpd'];
            $useChunks = $dp['chunk_big'] && in_array($key, $chunkedKeys, true);
            if ($useChunks) {
                $chunkMaps = ['asesmen' => 3, 'materi_pembelajaran' => 3, 'lkpd' => 2];
                $chunks = $chunkMaps[$key] ?? 2;
                $chunkMin = (int)max(600, round($minForLevel / max(1, $chunks * 0.65)));
                $partHtml = '';
                $partChars = 0;
                for ($c = 1; $c <= $chunks; $c++) {
                    $cSpec = _chunkComponentTask($key, $spec['task'], $spec['title'], $c, $chunks);
                    $cPart = _generateOneComponent($provider, $conn, $context, $cSpec['title'], $cSpec['task'], $chunkMin, $tokens, max(2, (int)ceil($maxExpand / 2)));
                    if ($cPart['success']) {
                        $partHtml .= "\n" . $cPart['html'];
                        $partChars += $cPart['chars'];
                        $progressLog[] = "{$key}#{$c}: {$cPart['chars']} char";
                    } else {
                        $errors[] = $cSpec['title'] . ': ' . ($cPart['error'] ?? 'gagal');
                        $progressLog[] = "{$key}#{$c}: FAIL";
                    }
                    if ($c < $chunks) sleep(1);
                }
                if ($partHtml !== '') {
                    if (stripos($partHtml, 'section-box') === false) {
                        $partHtml = "<div class='section-box'><h5>{$spec['title']}</h5>{$partHtml}</div>";
                    }
                    $htmlParts[] = trim($partHtml);
                    $totalChars += $partChars;
                    error_log("PP_GEN: {$key} chunked ok, chars={$partChars}");
                }
                continue;
            }

            // Komponen biasa — 1 request + expand sesuai level detail
            $part = _generateOneComponent($provider, $conn, $context, $spec['title'], $spec['task'], $minForLevel, $tokens, $maxExpand);
            if ($part['success']) {
                $htmlParts[] = $part['html'];
                $totalChars += $part['chars'];
                $progressLog[] = "{$key}: {$part['chars']} char";
                error_log("PP_GEN: {$key} ok, chars={$part['chars']}");
            } else {
                $errors[] = $spec['title'] . ': ' . ($part['error'] ?? 'gagal');
                $progressLog[] = "{$key}: FAIL";
            }
            if ($idx < count($requested) - 1) sleep(1);
        }

        $fullHtml = trim(implode("\n\n", $htmlParts));
        error_log("PP_GEN_DONE: parts=" . count($htmlParts) . " totalChars={$totalChars} errors=" . count($errors) . " detail={$detailLevel}");

        // Super-expand jika total masih sangat pendek
        $superThreshold = $detailLevel === 'super' ? 8000 : ($detailLevel === 'lengkap' ? 5000 : 2500);
        $superTarget = $detailLevel === 'super' ? 20000 : ($detailLevel === 'lengkap' ? 12000 : 8000);
        if ($totalChars < $superThreshold && !empty($htmlParts)) {
            $superUser = "=== KONTEKS ===\n{$context}\n\n"
                . "Modul ajar hasil generate berikut masih terlalu pendek:\n"
                . substr($fullHtml, 0, 4000) . "\n\n"
                . "TULIS ULANG seluruh modul menjadi jauh lebih lengkap (target minimal {$superTarget} karakter konten).\n"
                . "Pertahankan semua komponen, tambah detail, contoh, tabel, dan butir asesmen.\n"
                . "Kembalikan HTML lengkap dengan <div class='section-box'> per komponen.";
            $superPayload = _buildAIProviderPayload($provider, 'Anda adalah ahli Kurikulum Merdeka SMP. Tulis modul ajar panjang, detail, HTML.', $superUser, 16384, 0.7);
            $super = callAIWithFallback($provider, $conn, $superPayload);
            if ($super['success']) {
                $superHtml = _cleanModuleHtml($super['result']);
                $superChars = _stripHtmlLen($superHtml);
                if ($superChars > $totalChars) {
                    $fullHtml = $superHtml;
                    $totalChars = $superChars;
                    $progressLog[] = "super_expand: {$superChars} char";
                    error_log("PP_GEN: super-expand ok, chars={$superChars}");
                }
            }
        }

        if (ob_get_length() !== false) @ob_end_clean();
        echo json_encode([
            'success' => $fullHtml !== '',
            'id' => $editId > 0 ? $editId : null,
            'html' => $fullHtml,
            'komponen_count' => count($requested),
            'char_count' => $totalChars,
            'detail' => $detailLevel,
            'errors' => $errors,
            'progress' => $progressLog,
            'message' => $fullHtml !== ''
                ? ('Modul Ajar digenerate (' . $totalChars . ' karakter konten · level ' . $detailLabel . ')')
                : 'Gagal generate semua komponen'
        ]);

    } catch (Throwable $e) {
        error_log("PP_GEN_EXCEPTION: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
        echo json_encode(['success' => false, 'error' => 'Kesalahan server internal. Silakan coba lagi atau hubungi admin.']);
    }
    exit();
}

// ─── ACTION: generate_capaian_pembelajaran ───────────────
if ($action === 'generate_capaian_pembelajaran') {
    ob_clean();

    try {
        $mata_pelajaran = trim($input['mata_pelajaran'] ?? '');
        $fase = trim($input['fase'] ?? 'E');
        $kelas = intval($input['kelas'] ?? 8);
        $siswa_id = intval($input['siswa_id'] ?? 0);

        if (empty($mata_pelajaran)) {
            echo json_encode(['success' => false, 'error' => 'Nama mata pelajaran harus diisi']);
            exit();
        }

        // Konteks siswa agar capaian lebih personal (opsional)
        $siswa_ctx = '';
        if ($siswa_id > 0) {
            // Otorisasi: admin/wali kelas rombel siswa atau guru mapel terkait.
            $sw_r = $conn->query("SELECT rombel_id FROM siswa WHERE id=" . intval($siswa_id));
            $sw_rombel = $sw_r ? intval($sw_r->fetch_assoc()['rombel_id'] ?? 0) : 0;
            $allowed = false;
            if (get_user_role() === 'admin') $allowed = true;
            elseif ($sw_rombel > 0 && is_wali_kelas($conn, $sw_rombel)) $allowed = true;
            elseif ($sw_rombel > 0) {
                $g = get_current_guru_id();
                if ($g > 0) {
                    $st = $conn->prepare("SELECT 1 FROM guru_jabatan WHERE guru_id=? AND rombel_id=? UNION SELECT 1 FROM guru_mapel WHERE guru_id=? AND rombel_id=? LIMIT 1");
                    $st->bind_param('iiii', $g, $sw_rombel, $g, $sw_rombel);
                    $st->execute();
                    $allowed = (bool)$st->get_result()->fetch_row();
                    $st->close();
                }
            }
            if (!$allowed) {
                echo json_encode(['success' => false, 'error' => 'Akses ditolak']);
                exit();
            }
            $sw_q = $conn->prepare("SELECT s.nama_lengkap, n.nilai_akhir FROM siswa s LEFT JOIN nilai n ON n.siswa_id=s.id AND n.jabatan_id=(SELECT id FROM jabatan WHERE nama_jabatan=? LIMIT 1) AND n.tahun_ajaran_id=(SELECT id FROM tahun_ajaran WHERE is_aktif=1 LIMIT 1) WHERE s.id=? LIMIT 1");
            $sw_q->bind_param("si", $mata_pelajaran, $siswa_id);
            $sw_q->execute();
            $sw_row = $sw_q->get_result()->fetch_assoc();
            $sw_q->close();
            if ($sw_row) {
                $nama_sw = trim($sw_row['nama_lengkap'] ?? '');
                $nilai_sw = $sw_row['nilai_akhir'] !== null ? floatval($sw_row['nilai_akhir']) : null;
                $siswa_ctx = "\nKonteks peserta didik:\n";
                if ($nama_sw !== '') $siswa_ctx .= "- Nama: {$nama_sw}\n";
                if ($nilai_sw !== null) {
                    $siswa_ctx .= "- Nilai akhir {$mata_pelajaran}: {$nilai_sw}\n";
                    $level = $nilai_sw >= 90 ? 'sangat baik (A)'
                        : ($nilai_sw >= 80 ? 'baik (B)'
                        : ($nilai_sw >= 70 ? 'cukup (C)'
                        : ($nilai_sw >= 60 ? 'perlu bimbingan (D)' : 'belum tuntas (E)')));
                    $siswa_ctx .= "- Tingkat penguasaan: {$level}\n";
                }
                $siswa_ctx .= "Sesuaikan bahasa capaian dengan capaian masing-masing peserta didik tersebut, bukan template generik.\n";
            }
        }

        $prompt = "Anda adalah ahli Kurikulum Merdeka untuk tingkat SMP.\n\n";
        $prompt .= "Buatkan CAPAIAN PEMBELAJARAN untuk mata pelajaran: {$mata_pelajaran}\n";
        $prompt .= "Kelas: {$kelas} | Fase: {$fase}\n";
        $prompt .= $siswa_ctx;
        $prompt .= "\nATURAN:\n";
        $prompt .= "- Buatkan 2-3 kalimat padat (sekitar 50-70 kata) capaian pembelajaran untuk mata pelajaran {$mata_pelajaran}\n";
        $prompt .= "- Gunakan bahasa Indonesia formal, sesuai kaidah Kurikulum Merdeka\n";
        $prompt .= "- Wajib mencakup ketiga aspek: pengetahuan (memahami), keterampilan (mampu melakukan), dan sikap (menunjukkan nilai)\n";
        $prompt .= "- Deskripsikan secara konkret apa yang dipahami dan mampu dilakukan peserta didik di mata pelajaran ini\n";
        $prompt .= "- Singkat dan padat tanpa pengulangan atau basa-basi\n";
        $prompt .= "- JANGAN gunakan format HTML, cukup teks biasa\n";
        $prompt .= "- JANGAN memberikan judul, heading, atau poin-poin (bullet), langsung tulis capaiannya\n";

        error_log("CP_GEN: mapel=$mata_pelajaran fase=$fase kelas=$kelas siswa=$siswa_id");

        if ($provider === 'gemini') {
            $aiPayload = [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 450, 'topP' => 0.8, 'topK' => 40]
            ];
        } else {
            $isGroq = ($provider === 'groq' || $provider === 'deepgram');
            $model = $provider === 'together' ? 'meta-llama/Llama-3.3-70B-Instruct-Turbo' : ($isGroq ? groq_default_model() : 'gpt-4o-mini');
            $aiPayload = [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => "Anda adalah ahli Kurikulum Merdeka untuk tingkat SMP. Buatkan capaian pembelajaran yang lengkap namun ringkas: 2-3 kalimat (50-70 kata) yang mencakup aspek pengetahuan, keterampilan, dan sikap secara konkret. Jawab dalam teks biasa tanpa HTML, tanpa judul, tanpa bullet."],
                    ['role' => 'user', 'content' => $prompt]
                ],
                'temperature' => 0.7,
                // Model reasoning Groq (gpt-oss-*) menghabiskan ratusan token
                // untuk "reasoning" sebelum menulis jawaban — 400 tidak cukup.
                'max_tokens' => ($isGroq ? 1600 : 450),
            ];
        }

        $result = callAIWithFallback($provider, $conn, $aiPayload);

        if ($result['success']) {
            $text = trim($result['result']);
            // Bersihkan output dari markdown/code block
            $text = preg_replace('/```\w*\n?/i', '', $text);
            $text = str_replace('```', '', $text);
            $text = trim($text);
            error_log("CP_GEN_OK: len=" . strlen($text));
            echo json_encode([
                'success' => true,
                'result' => $text,
                'usage' => $result['usage'] ?? [],
            ]);
        } else {
            error_log("CP_GEN_FAIL: " . ($result['error'] ?? '?'));
            echo json_encode(['success' => false, 'error' => $result['error'] ?? 'Gagal generate capaian pembelajaran']);
        }
    } catch (Throwable $e) {
        error_log("CP_GEN_EXCEPTION: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
        echo json_encode(['success' => false, 'error' => 'Kesalahan server internal. Silakan coba lagi atau hubungi admin.']);
    }
    exit();
}

// ─── ACTION: transcribe_audio ────────────────────────────
if ($action === 'transcribe_audio' || $action === 'transcribe_audio_form') {
    $mimeType = '';
    $audioData = null;
    $fileName = 'audio.mp3';

    // ── Extract chunk params (always available via $_POST) ──
    $chunkIndex = $_POST['chunk_index'] ?? null;
    $totalChunksRaw = $_POST['total_chunks'] ?? 1;
    $totalChunks = filter_var($totalChunksRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2, 'max_range' => 100]]);
    $uploadId = (string)($_POST['upload_id'] ?? '');
    if ($uploadId !== '' && !preg_match('/^[A-Za-z0-9_-]{16,64}$/', $uploadId)) {
        echo json_encode(['success' => false, 'error' => 'ID upload tidak valid.']); exit();
    }
    $isChunkedUpload = ($totalChunks !== false && $uploadId !== '');
    if ($chunkIndex !== 'done' && $isChunkedUpload && (filter_var($chunkIndex, FILTER_VALIDATE_INT) === false || (int)$chunkIndex < 0 || (int)$chunkIndex >= $totalChunks)) {
        echo json_encode(['success' => false, 'error' => 'Index chunk tidak valid.']); exit();
    }

    // ── Handle "done" request (assemble chunks + transcribe) ──
    // "done" request has no $_FILES — only $_POST metadata
    if ($chunkIndex === 'done' && $isChunkedUpload) {
        $chunkDir = sys_get_temp_dir() . '/audio_chunks_' . $uploadId . '/';
        $assembledFile = $chunkDir . 'assembled_audio.bin';
        $mimeType = trim($_POST['mime_type'] ?? 'audio/mpeg');

        if (file_exists($assembledFile) && filesize($assembledFile) > 0) {
            // Already assembled — use file path (saves memory)
            $audioData = $assembledFile;
        } elseif (is_dir($chunkDir)) {
            // Assemble from chunks
            $uploaded = glob($chunkDir . 'chunk_[0-9][0-9][0-9][0-9]');
            $expected = [];
            for ($i = 0; $i < $totalChunks; $i++) $expected[] = $chunkDir . 'chunk_' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
            $uploaded = array_values(array_filter($expected, 'is_file'));
            if (count($uploaded) !== $totalChunks || array_sum(array_map('filesize', $uploaded)) > $audioMaxBytes) {
                error_log("Chunk assembly: expected $totalChunks, found " . count($uploaded));
                echo json_encode(['success' => false, 'error' => 'Chunk tidak lengkap. Ditemukan ' . count($uploaded) . ' dari ' . $totalChunks . ' bagian.']);
                exit();
            }
            ksort($uploaded);
            // Stream-join chunks (avoids loading all into memory at once)
            $out = fopen($assembledFile, 'wb');
            foreach ($uploaded as $chunkPath) {
                $fp = fopen($chunkPath, 'rb');
                if ($fp) {
                    while (!feof($fp)) {
                        $buf = fread($fp, 65536);
                        if ($buf !== false) fwrite($out, $buf);
                    }
                    fclose($fp);
                }
            }
            fclose($out);
            // Clean up chunk files (keep assembled for now)
            foreach ($uploaded as $chunkPath) @unlink($chunkPath);
            $fileSize = filesize($assembledFile);
            error_log("Chunks assembled: " . count($uploaded) . " chunks → $fileSize bytes");
            // Pass file path to callDeepgram (saves ~34MB memory)
            $audioData = $assembledFile;
        } else {
            echo json_encode(['success' => false, 'error' => 'Direktori chunk tidak ditemukan. Upload mungkin sudah kedaluwarsa.']);
            exit();
        }

        // Validate assembled file is not empty
        if (empty($audioData) || !file_exists($audioData) || filesize($audioData) === 0) {
            @unlink($assembledFile ?? $audioData);
            @rmdir($chunkDir);
            echo json_encode(['success' => false, 'error' => 'Hasil assembly kosong.']);
            exit();
        }

        $detectedMime = $detectAudioMime($audioData);
        if (!$audioMimeAllowed($detectedMime)) {
            @unlink($audioData); @rmdir($chunkDir);
            echo json_encode(['success' => false, 'error' => 'Tipe file audio tidak valid.']); exit();
        }
        $mimeType = $detectedMime;
        // Auto-compress video audio >25MB using ffmpeg if available
        $assembledSize = filesize($audioData);
        if ($assembledSize > 25 * 1024 * 1024 && stripos($mimeType, 'video/') !== false) {
            $compressedData = _compressAudioFile($audioData, $mimeType);
            if ($compressedData !== false && strlen($compressedData) < $assembledSize) {
                // Write compressed data to temp file, replace assembled
                $compressedPath = tempnam(sys_get_temp_dir(), 'comp_');
                file_put_contents($compressedPath, $compressedData);
                unset($compressedData);
                @unlink($audioData);
                $audioData = $compressedPath;
                error_log("Audio compressed: $assembledSize → " . filesize($compressedPath) . " (via ffmpeg)");
            }
        }
        // Schedule cleanup (will be done after transcription)
        $chunkCleanupDir = $chunkDir;
        $chunkCleanupAssembled = $audioData;
        $fileName = 'assembled_audio.' . (strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) ?: 'mp4');

    // ── File upload (normal or chunked chunk) ──
    } elseif (isset($_FILES['audio_file']) && $_FILES['audio_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['audio_file'];
        $mimeType = '';
        $fileName = basename((string)$file['name']);
        if (!is_uploaded_file($file['tmp_name']) || !isset($file['size']) || $file['size'] <= 0 || $file['size'] > $audioMaxBytes) {
            echo json_encode(['success' => false, 'error' => 'File audio tidak valid atau terlalu besar.']); exit();
        }
        $detectedMime = $detectAudioMime($file['tmp_name']);
        if (!$audioMimeAllowed($detectedMime)) {
            echo json_encode(['success' => false, 'error' => 'Tipe file audio tidak valid.']); exit();
        }
        $mimeType = $detectedMime;

        // Validasi ekstensi audio
        $audioExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedAudioExts = ['mp3', 'wav', 'm4a', 'ogg', 'webm', 'mp4', 'flac', 'aac'];
        if (!in_array($audioExt, $allowedAudioExts)) {
            echo json_encode(['success' => false, 'error' => 'Format audio tidak didukung! Gunakan: mp3, wav, m4a, ogg, webm, mp4, flac, atau aac.']);
            exit();
        }

        if (empty($mimeType) || $mimeType === 'application/octet-stream') {
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $extMap = ['mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'm4a' => 'audio/x-m4a', 'ogg' => 'audio/ogg', 'webm' => 'audio/webm', 'mp4' => 'video/mp4'];
            $mimeType = $extMap[$ext] ?? 'audio/mpeg';
        }

        // Provider file size limits
        $providerLimits = [
            'deepgram' => 4 * 1024 * 1024 * 1024,
            'groq' => 25 * 1024 * 1024,
            'openai' => 25 * 1024 * 1024,
            'gemini' => 50 * 1024 * 1024,
        ];
        $maxSize = $providerLimits[$provider] ?? (25 * 1024 * 1024);
        if ($file['size'] > $maxSize) {
            $sizeMB = round($file['size'] / (1024 * 1024), 1);
            $limitMB = round($maxSize / (1024 * 1024));
            $hint = '';
            if ($provider === 'groq' || $provider === 'openai') {
                $hint = " Gunakan ffmpeg atau aplikasi kompresi audio untuk memperkecil ukuran file.";
            }
            echo json_encode(['success' => false, 'error' => "File terlalu besar ({$sizeMB}MB). {$provider} mendukung maksimal {$limitMB}MB." . $hint]);
            exit();
        }

        // ── Chunked upload: save chunk + return immediately ──
        if ($isChunkedUpload) {
            if ($file['size'] > $audioChunkMaxBytes) {
                echo json_encode(['success' => false, 'error' => 'Chunk terlalu besar.']); exit();
            }
            $chunkDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'audio_chunks_' . $uploadId . DIRECTORY_SEPARATOR;
            if (!is_dir($chunkDir)) mkdir($chunkDir, 0755, true);
            $chunkFile = $chunkDir . 'chunk_' . str_pad((int)$chunkIndex, 4, '0', STR_PAD_LEFT);
            // Stream copy to avoid double memory
            $in = fopen($file['tmp_name'], 'rb');
            $out = fopen($chunkFile, 'wb');
            if ($in && $out) {
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
            } else {
                if ($in) fclose($in);
                file_put_contents($chunkFile, file_get_contents($file['tmp_name']));
            }
            $uploaded = glob($chunkDir . 'chunk_*');
            $accepted = count($uploaded);
            error_log("Chunk accepted: index=$chunkIndex, total=$totalChunks, accepted=$accepted");
            echo json_encode(['success' => true, 'chunk_accepted' => true, 'upload_id' => $uploadId, 'chunk_index' => $chunkIndex, 'accepted' => $accepted]);
            exit();
        }

        // ── Normal single upload ──
        $audioData = file_get_contents($file['tmp_name']);

        // Auto-compress if >25MB using ffmpeg if available
        if ($file['size'] > 25 * 1024 * 1024 && !empty($mimeType) && stripos($mimeType, 'audio/') !== false) {
            $compressedData = _compressAudioFile($file['tmp_name'], $mimeType);
            if ($compressedData !== false && strlen($compressedData) < 25 * 1024 * 1024) {
                error_log("Audio compressed: " . $file['size'] . " → " . strlen($compressedData));
                $audioData = $compressedData;
            }
        }

    // JSON base64 (legacy)
    } elseif (!empty($input['audio_base64'])) {
        $mimeType = trim($input['mime_type'] ?? 'audio/mpeg');
        $allowedMime = ['audio/mpeg', 'audio/wav', 'audio/ogg', 'audio/mp4', 'audio/aac', 'audio/webm'];
        if (!in_array($mimeType, $allowedMime, true)) {
            echo json_encode(['success' => false, 'error' => 'Tipe audio tidak didukung.']);
            exit();
        }
        $b64 = trim($input['audio_base64']);
        // Batasi ukuran base64 sebelum decode (maks ~10MB audio ≈ 13MB base64)
        if (strlen($b64) > 14 * 1024 * 1024) {
            echo json_encode(['success' => false, 'error' => 'File audio terlalu besar (maks 10 MB).']);
            exit();
        }
        if (!preg_match('/^[A-Za-z0-9+\/=]+$/', $b64)) {
            echo json_encode(['success' => false, 'error' => 'Data audio tidak valid (base64).']);
            exit();
        }
        $audioData = base64_decode($b64, true);
        if ($audioData === false) {
            echo json_encode(['success' => false, 'error' => 'Gagal mendekode data audio.']);
            exit();
        }
        error_log("Transcribe JSON: provider=$provider, mime=$mimeType, data_len=" . strlen($audioData));

    } else {
        echo json_encode(['success' => false, 'error' => 'Tidak ada file audio yang dikirim.']);
        exit();
    }

    if (empty($audioData)) {
        echo json_encode(['success' => false, 'error' => 'Data audio kosong.']);
        exit();
    }

    // Handle both file path (chunked) and raw data (single upload) for logging/cleanup
    $isFilePath = is_string($audioData) && is_file($audioData);
    $audioSize = $isFilePath ? filesize($audioData) : strlen($audioData);
    error_log("Transcribe: provider=$provider, file=$fileName, mime=$mimeType, size=$audioSize, is_file=" . ($isFilePath ? 'yes' : 'no'));

    $prompt = 'Transkripsikan audio/rapat berikut secara lengkap dan akurat dalam bahasa Indonesia. Tuliskan semua yang dibicarakan termasuk nama orang jika bisa diidentifikasi. Gunakan format yang rapi. Hasilkan transkrip saja tanpa ringkasan.';

    $result = callAIWithFallback($provider, $conn, ['prompt' => $prompt], true, $audioData, $fileName, $mimeType);
    error_log("Transcribe result: success=" . ($result['success'] ? 'true' : 'false') . ", provider=$provider" . (isset($result['fallback']) ? " (fallback: " . $result['fallback'] . ")" : ""));

    // Clean up chunked upload temp files
    if (isset($chunkCleanupDir) && is_dir($chunkCleanupDir)) {
        foreach (glob($chunkCleanupDir . '*') as $f) @unlink($f);
        @rmdir($chunkCleanupDir);
    }
    // Clean up compressed temp file if it was a temp path
    if (isset($chunkCleanupAssembled) && $chunkCleanupAssembled !== ($assembledFile ?? '') && is_file($chunkCleanupAssembled)) {
        @unlink($chunkCleanupAssembled);
    }

    echo json_encode($result);
    exit();
}

// ─── ACTION: rangkum (Ringkasan singkat dari transkrip) ──
if ($action === 'rangkum') {
    $transcript = trim($input['transcript'] ?? '');
    if (empty($transcript)) {
        echo json_encode(['success' => false, 'error' => 'Transkrip tidak boleh kosong']);
        exit();
    }

    $prompt = 'Buatkan RANGKASAN RAPAT yang singkat, padat, dan jelas dari transkrip berikut.' . "\n\n";
    $prompt .= 'FORMAT RANGKUMAN:' . "\n\n";
    $prompt .= 'RAPAT: [Judul/Agenda Rapat]' . "\n";
    $prompt .= 'Tanggal: [Tanggal]' . "\n\n";
    $prompt .= '1. RINGKASAN' . "\n";
    $prompt .= '   [1-2 kalimat tentang inti pembahasan rapat]' . "\n\n";
    $prompt .= '2. POIN PENTING' . "\n";
    $prompt .= '   • [Poin 1]' . "\n";
    $prompt .= '   • [Poin 2]' . "\n";
    $prompt .= '   • [dst, maksimal 5-7 poin]' . "\n\n";
    $prompt .= '3. KEPUTUSAN' . "\n";
    $prompt .= '   • [Keputusan 1]' . "\n";
    $prompt .= '   • [Keputusan 2]' . "\n\n";
    $prompt .= '4. TINDAK LANJUT' . "\n";
    $prompt .= '   • [Apa] → [Siapa] → [Kapan]' . "\n\n";
    $prompt .= 'ATURAN:' . "\n";
    $prompt .= '- Tidak lebih dari 15 baris' . "\n";
    $prompt .= '- Gunakan bahasa Indonesia yang ringkas' . "\n";
    $prompt .= '- Fokus pada inti, bukan detail percakapan' . "\n";
    $prompt .= '- Jangan mengarang informasi' . "\n\n";
    $prompt .= 'Transkrip:' . "\n" . $transcript;

    if ($provider === 'gemini') {
        $payload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => 0.5, 'maxOutputTokens' => 1024, 'topP' => 0.8, 'topK' => 40]
        ];
    } else {
        $model = $provider === 'together' ? 'meta-llama/Llama-3.3-70B-Instruct-Turbo' : (($provider === 'groq' || $provider === 'deepgram') ? groq_default_model() : 'gpt-4o-mini');
        $payload = [
            'model' => $model,
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'temperature' => 0.5,
            'max_tokens' => (($provider === 'groq') ? 1000 : 1024),
        ];
    }

    $result = callAIWithFallback($provider, $conn, $payload);
    echo json_encode($result);
    exit();
}

// ─── ACTION: summarize ───────────────────────────────────
$transcript = trim($input['transcript'] ?? '');
if (empty($transcript)) {
    echo json_encode(['success' => false, 'error' => 'Transkrip tidak boleh kosong']);
    exit();
}

$prompt = 'Anda adalah asisten AI notulis profesional untuk sekolah. Berdasarkan transkrip rapat di bawah, buatkan NOTULEN RAPAT yang lengkap dan terstruktur.' . "\n\n";

$prompt .= 'ATURAN PENTING:' . "\n";
$prompt .= '1. Identifikasi SEMUA informasi dari transkrip secara seksama.' . "\n";
$prompt .= '2. Jika informasi tidak disebutkan, tulis "-". Jangan mengarang.' . "\n";
$prompt .= '3. Gunakan bahasa Indonesia yang baku, formal, dan profesional.' . "\n";
$prompt .= '4. Setiap pembahasan harus ringkas tapi mencakup poin penting.' . "\n";
$prompt .= '5. Keputusan rapat harus ditulis secara eksplisit.' . "\n";
$prompt .= '6. Tindak lanjut harus jelas: SIAPA yang mengerjakan, APA yang harus dilakukan, KAPAN deadline-nya.' . "\n";
$prompt .= '7. Jika ada nama pembicara, identifikasi dengan benar.' . "\n";
$prompt .= '8. Waktu rapat bisa diestimasi dari konteks percakapan.' . "\n\n";

$prompt .= 'FORMAT NOTULEN (ikuti format ini dengan tepat):' . "\n\n";

$prompt .= 'NOTULEN RAPAT' . "\n";
$prompt .= '=====================================' . "\n\n";

$prompt .= 'Hari/Tanggal : [Hari], [Tanggal Bulan Tahun]' . "\n";
$prompt .= 'Waktu        : [Jam Mulai] - [Jam Selesai]' . "\n";
$prompt .= 'Lokasi       : [Tempat rapat]' . "\n";
$prompt .= 'Kegiatan     : [Nama kegiatan/agenda rapat]' . "\n";
$prompt .= 'Pimpinan Rapat : [Nama pimpinan rapat]' . "\n";
$prompt .= 'Notulis        : [Nama notulis]' . "\n\n";

$prompt .= '-------------------------------------' . "\n";
$prompt .= 'AGENDA' . "\n";
$prompt .= '-------------------------------------' . "\n";
$prompt .= '1. [Agenda pertama]' . "\n";
$prompt .= '2. [Agenda kedua]' . "\n";
$prompt .= 'dst.' . "\n\n";

$prompt .= '-------------------------------------' . "\n";
$prompt .= 'PRESENSI (KEHADIRAN)' . "\n";
$prompt .= '-------------------------------------' . "\n";
$prompt .= 'Hadir:' . "\n";
$prompt .= '- [Nama] - [Jabatan/Posisi]' . "\n";
$prompt .= '- [Nama] - [Jabatan/Posisi]' . "\n\n";
$prompt .= 'Tidak Hadir:' . "\n";
$prompt .= '- [Nama] - [Keterangan: sakit/izin/tugas lain]' . "\n\n";

$prompt .= '-------------------------------------' . "\n";
$prompt .= 'ISI NOTULEN / PEMBAHASAN' . "\n";
$prompt .= '-------------------------------------' . "\n";
$prompt .= 'Untuk SETIAP agenda, tulis:' . "\n";
$prompt .= '- Poin pembahasan utama' . "\n";
$prompt .= '- Masukan/diskusi dari peserta' . "\n";
$prompt .= '- Keputusan yang diambil' . "\n";
$prompt .= 'Gunakan format poin-poin yang rapi dan mudah dibaca.' . "\n\n";

$prompt .= '-------------------------------------' . "\n";
$prompt .= 'KEPUTUSAN RAPAT' . "\n";
$prompt .= '-------------------------------------' . "\n";
$prompt .= '1. [Keputusan pertama]' . "\n";
$prompt .= '2. [Keputusan kedua]' . "\n";
$prompt .= 'dst.' . "\n\n";

$prompt .= '-------------------------------------' . "\n";
$prompt .= 'TINDAK LANJUT' . "\n";
$prompt .= '-------------------------------------' . "\n";
$prompt .= '| No | Uraian Tindak Lanjut | Penanggung Jawab | Deadline |' . "\n";
$prompt .= '|----|----------------------|------------------|----------|' . "\n";
$prompt .= '| 1  | [Apa yang harus dilakukan] | [Siapa] | [Kapan] |' . "\n";
$prompt .= '| 2  | [Apa yang harus dilakukan] | [Siapa] | [Kapan] |' . "\n\n";

$prompt .= '-------------------------------------' . "\n";
$prompt .= 'PENUTUP' . "\n";
$prompt .= '-------------------------------------' . "\n";
$prompt .= 'Rapat ditutup pada pukul [jam] dan dilanjutkan pada rapat berikutnya.' . "\n\n";

$prompt .= 'Mengetahui,' . "\n";
$prompt .= 'Kepala Sekolah                 Notulis' . "\n\n";
$prompt .= '=====================================' . "\n\n";

$prompt .= 'TRANSKRAP RAPAT:' . "\n";
$prompt .= '=====================================' . "\n";
$prompt .= $transcript;

// ─── Chunking: jika transkrip terlalu panjang, bagi dulu ───
$wordCount = str_word_count($transcript);
$useChunking = ($wordCount > 1500 && $provider !== 'gemini');

if ($useChunking) {
    error_log("Summarize: transcript has {$wordCount} words, using chunking for provider=$provider");
    $chunks = _chunkTranscript($transcript, 1500);
    $chunkSummaries = [];

    foreach ($chunks as $i => $chunk) {
        $chunkPrompt = 'Anda adalah asisten AI notulis. Berdasarkan potongan transkrip rapat berikut, ekstrak informasi penting: agenda dibahas, keputusan, nama/nomor yang disebutkan, tindak lanjut. Tulis ringkas tapi lengkap.' . "\n\n";
        $chunkPrompt .= "POTONGAN TRANSKRIP (" . ($i + 1) . "/" . count($chunks) . "):\n";
        $chunkPrompt .= $chunk;

        $model = $provider === 'together' ? 'meta-llama/Llama-3.3-70B-Instruct-Turbo' : (($provider === 'groq' || $provider === 'deepgram') ? groq_default_model() : 'gpt-4o-mini');
        $chunkPayload = [
            'model' => $model,
            'messages' => [['role' => 'user', 'content' => $chunkPrompt]],
            'temperature' => 0.3,
            'max_tokens' => (($provider === 'groq') ? 1000 : 2048),
        ];

        $chunkResult = callAIWithFallback($provider, $conn, $chunkPayload);
        if ($chunkResult['success']) {
            $chunkSummaries[] = $chunkResult['result'];
            error_log("Summarize chunk " . ($i + 1) . "/" . count($chunks) . " OK");
        } else {
            error_log("Summarize chunk " . ($i + 1) . "/" . count($chunks) . " FAILED: " . $chunkResult['error']);
            $chunkSummaries[] = "[Gagal merangkum bagian " . ($i + 1) . "]";
        }
        // Jeda antar chunk untuk hindari Groq ITPM rate limit
        if ($i < count($chunks) - 1) sleep(2);
    }

    // Gabungkan ringkasan chunk lalu format final
    $combinedSummary = implode("\n\n", $chunkSummaries);
    $finalPrompt = 'Anda adalah asisten AI notulis profesional untuk sekolah. Berdasarkan ringkasan-ringkasan berikut dari transkrip rapat, buatkan NOTULEN RAPAT yang lengkap, terstruktur, dan rapi.' . "\n\n";
    $finalPrompt .= 'ATURAN: Identifikasi semua informasi, jangan mengarang, gunakan bahasa Indonesia baku.' . "\n\n";
    $finalPrompt .= 'FORMAT NOTULEN:' . "\n";
    $finalPrompt .= 'NOTULEN RAPAT' . "\n";
    $finalPrompt .= "=====================================\n\n";
    $finalPrompt .= 'Hari/Tanggal : [estimasi dari konteks]' . "\n";
    $finalPrompt .= 'Waktu        : [estimasi]' . "\n";
    $finalPrompt .= 'Lokasi       : [jika disebutkan]' . "\n";
    $finalPrompt .= 'Kegiatan     : [nama kegiatan/agenda rapat]' . "\n";
    $finalPrompt .= 'Pimpinan Rapat : [jika disebutkan]' . "\n";
    $finalPrompt .= 'Notulis        : [jika disebutkan]' . "\n\n";
    $finalPrompt .= "-------------------------------------\nISI NOTULEN / PEMBAHASAN\n-------------------------------------\n";
    $finalPrompt .= "[Susun poin-poin pembahasan berdasarkan ringkasan di bawah]\n\n";
    $finalPrompt .= "-------------------------------------\nKEPUTUSAN / KESETUJUAN\n-------------------------------------\n";
    $finalPrompt .= "[Keputusan yang diambil dalam rapat]\n\n";
    $finalPrompt .= "-------------------------------------\nTINDAK LANJUT\n-------------------------------------\n";
    $finalPrompt .= "[SIAPA - APA - KAPAN]\n\n";
    $finalPrompt .= "=====================================\nRINGKASAN DARI TRANSKRIP:\n=====================================\n";
    $finalPrompt .= $combinedSummary;

    $model = $provider === 'together' ? 'meta-llama/Llama-3.3-70B-Instruct-Turbo' : (($provider === 'groq' || $provider === 'deepgram') ? groq_default_model() : 'gpt-4o-mini');
    $payload = [
        'model' => $model,
        'messages' => [['role' => 'user', 'content' => $finalPrompt]],
        'temperature' => 0.7,
        'max_tokens' => (($provider === 'groq') ? 1000 : 4096),
    ];
    $result = callAIWithFallback($provider, $conn, $payload);

} else {
    // Normal (tanpa chunking)
    if ($provider === 'gemini') {
        $payload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 4096, 'topP' => 0.8, 'topK' => 40]
        ];
    } else {
        $model = $provider === 'together' ? 'meta-llama/Llama-3.3-70B-Instruct-Turbo' : (($provider === 'groq' || $provider === 'deepgram') ? groq_default_model() : 'gpt-4o-mini');
        $payload = [
            'model' => $model,
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'temperature' => 0.7,
            'max_tokens' => (($provider === 'groq') ? 1000 : 4096),
        ];
    }
    $result = callAIWithFallback($provider, $conn, $payload);

    error_log("Summarize result: success=" . ($result['success'] ? 'true' : 'false') . ", provider=$provider" . (isset($result['fallback']) ? " (fallback: " . $result['fallback'] . ")" : ""));
    echo json_encode($result);
    exit();
}

// ─── ACTION: generate_catatan_walas ──────────────────────
// Generate catatan wali kelas berdasarkan data siswa
if ($action === 'generate_catatan_walas') {
    $siswa_id = intval($input['siswa_id'] ?? 0);
    $kelas_id = intval($input['kelas_id'] ?? 0);
    $target_field = $input['target_field'] ?? 'catatan_walas'; // default: catatan wali kelas

    if (!$siswa_id || !$kelas_id) {
        echo json_encode(['success' => false, 'error' => 'Data siswa dan kelas harus diisi']);
        exit();
    }

    // Ambil data siswa (sertakan rombel_id untuk cek wali kelas)
    $stmt = $conn->prepare("SELECT s.nama_lengkap, s.nisn, s.nis, s.jenis_kelamin, s.rombel_id, r.nama_kelas, r.fase FROM siswa s JOIN rombel r ON s.rombel_id=r.id WHERE s.id=?");
    $stmt->bind_param("i", $siswa_id);
    $stmt->execute();
    $siswa = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$siswa) {
        echo json_encode(['success' => false, 'error' => 'Siswa tidak ditemukan']);
        exit();
    }

    // Cek akses: admin atau wali kelas siswa tersebut
    $siswaRombel = intval($siswa['rombel_id'] ?? 0);
    if ($kelas_id > 0 && $siswaRombel > 0 && $kelas_id !== $siswaRombel) {
        // kelas_id tidak boleh berbeda dengan rombel siswa
        echo json_encode(['success' => false, 'error' => 'Kelas tidak sesuai dengan data siswa']);
        exit();
    }
    $rombelForCheck = $siswaRombel > 0 ? $siswaRombel : $kelas_id;
    if (!is_wali_kelas($conn, $rombelForCheck)) {
        echo json_encode(['success' => false, 'error' => 'Akses ditolak - hanya wali kelas atau admin']);
        exit();
    }

    // Ambil data nilai
    $nilai = [];
    $stmt_n = $conn->prepare("SELECT DISTINCT jp.nama_mapel, ROUND(AVG(n.nilai),1) as rata_rata FROM nilai n JOIN jadwal_pembelajaran jp ON n.jadwal_id=jp.id WHERE jp.rombel_id=? GROUP BY jp.nama_mapel ORDER BY jp.nama_mapel");
    $stmt_n->bind_param("i", $kelas_id);
    $stmt_n->execute();
    $result_n = $stmt_n->get_result();
    while ($row = $result_n->fetch_assoc()) {
        $nilai[] = $row;
    }
    $stmt_n->close();

    // Ambil data absensi siswa
    $absensi = ['hadir' => 0, 'sakit' => 0, 'izin' => 0, 'alpha' => 0];
    $stmt_a = $conn->prepare("SELECT status, COUNT(*) as jumlah FROM absensi_siswa WHERE siswa_id=? GROUP BY status");
    $stmt_a->bind_param("i", $siswa_id);
    $stmt_a->execute();
    $result_a = $stmt_a->get_result();
    while ($row = $result_a->fetch_assoc()) {
        $status = strtolower($row['status']);
        if (isset($absensi[$status])) $absensi[$status] = intval($row['jumlah']);
    }
    $stmt_a->close();

    // Build context
    $context = "DATA SISWA:\n";
    $context .= "- Nama: {$siswa['nama_lengkap']}\n";
    $context .= "- Kelas: {$siswa['nama_kelas']}\n";
    $context .= "- Jenis Kelamin: {$siswa['jenis_kelamin']}\n";
    if (!empty($nilai)) {
        $context .= "\nNILAI RATA-RATA:\n";
        foreach ($nilai as $n) {
            $context .= "- {$n['nama_mapel']}: {$n['rata_rata']}\n";
        }
    }
    $context .= "\nABSENSI:\n";
    $context .= "- Hadir: {$absensi['hadir']} hari\n";
    $context .= "- Sakit: {$absensi['sakit']} hari\n";
    $context .= "- Izin: {$absensi['izin']} hari\n";
    $context .= "- Alpha: {$absensi['alpha']} hari\n";

    // Build prompt based on target_field
    $fieldDescriptions = [
        'catatan_walas' => 'Buatkan CATATAN WALI KELAS yang mencakup perkembangan akademik, sikap, dan rekomendasi untuk siswa.',
        'sikap_spiritual' => 'Buatkan deskripsi SIKAP SPIRITUAL siswa berdasarkan data yang tersedia.',
        'sikap_sosial' => 'Buatkan deskripsi SIKAP SOSIAL siswa berbasiskan data yang tersedia.',
        'dtype_spiritual' => 'Buatkan deskripsi KETUNTASAN SPIRITUAL siswa.',
        'dtype_sosial' => 'Buatkan deskripsi KETUNTASAN SOSIAL siswa.',
        'dstk_spiritual' => 'Buatkan deskripsi TINDAK LANJUT SPIRITUAL untuk pengembangan siswa.',
        'dstk_sosial' => 'Buatkan deskripsi TINDAK LANJUT SOSIAL untuk pengembangan siswa.',
    ];

    $fieldDesc = $fieldDescriptions[$target_field] ?? $fieldDescriptions['catatan_walas'];

    $prompt = "Anda adalah wali kelas profesional di SMP Islam Terpadu.\n\n";
    $prompt .= "{$context}\n\n";
    $prompt .= "TUGAS: {$fieldDesc}\n\n";
    $prompt .= "ATURAN:\n";
    $prompt .= "- Gunakan bahasa Indonesia yang baik dan benar\n";
    $prompt .= "- Tulis secara objektif berdasarkan data\n";
    $prompt .= "- Panjang: 3-5 kalimat\n";
    $prompt .= "- Sertakan analisis singkat dan rekomendasi jika perlu\n";
    $prompt .= "- Jangan mengarang informasi yang tidak ada di data\n";
    $prompt .= "- Jika data kurang lengkap, buat berdasarkan data yang ada\n";

    error_log("CATATAN_WALAS: siswa=$siswa_id field=$target_field provider=$provider");

    if ($provider === 'gemini') {
        $payload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 1024, 'topP' => 0.8, 'topK' => 40]
        ];
    } else {
        $model = $provider === 'together' ? 'meta-llama/Llama-3.3-70B-Instruct-Turbo' : (($provider === 'groq' || $provider === 'deepgram') ? groq_default_model() : 'gpt-4o-mini');
        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => 'Anda adalah wali kelas profesional yang membuat catatan siswa secara objektif dan terstruktur.'],
                ['role' => 'user', 'content' => $prompt]
            ],
            'temperature' => 0.7,
            'max_tokens' => (($provider === 'groq') ? 1000 : 1024),
        ];
    }

    $result = callAIWithFallback($provider, $conn, $payload);
    echo json_encode($result);
    exit();
}

// ─── ACTION: generate_ekskul_keterangan ──────────────────
if ($action === 'generate_ekskul_keterangan') {
    ob_clean();
    try {
        $siswa_id = intval($input['siswa_id'] ?? 0);
        $ekskul = trim($input['ekskul'] ?? '');
        $predikat = strtoupper(trim($input['predikat'] ?? 'A'));
        $jenis = ($input['jenis'] ?? 'wajib') === 'pilihan' ? 'pilihan' : 'wajib';

        if ($ekskul === '') {
            echo json_encode(['success' => false, 'error' => 'Nama ekskul wajib diisi']);
            exit();
        }
        if (!in_array($predikat, ['A', 'B', 'C', 'D', 'E'], true)) $predikat = 'A';

        $level = [
            'A' => 'sangat baik / sangat aktif',
            'B' => 'baik / aktif',
            'C' => 'cukup / cukup aktif',
            'D' => 'perlu bimbingan',
            'E' => 'belum tuntas / kurang optimal',
        ][$predikat];

        $nama_sw = '';
        if ($siswa_id > 0) {
            $sw_r = $conn->query("SELECT rombel_id FROM siswa WHERE id=" . intval($siswa_id));
            $sw_rombel = $sw_r ? intval($sw_r->fetch_assoc()['rombel_id'] ?? 0) : 0;
            $allowed = false;
            if (get_user_role() === 'admin') $allowed = true;
            elseif ($sw_rombel > 0 && is_wali_kelas($conn, $sw_rombel)) $allowed = true;
            elseif ($sw_rombel > 0) {
                $g = get_current_guru_id();
                if ($g > 0) {
                    $st = $conn->prepare("SELECT 1 FROM guru_jabatan WHERE guru_id=? AND rombel_id=? UNION SELECT 1 FROM guru_mapel WHERE guru_id=? AND rombel_id=? LIMIT 1");
                    $st->bind_param('iiii', $g, $sw_rombel, $g, $sw_rombel);
                    $st->execute();
                    $allowed = (bool)$st->get_result()->fetch_row();
                    $st->close();
                }
            }
            if (!$allowed) {
                echo json_encode(['success' => false, 'error' => 'Akses ditolak']);
                exit();
            }
            $st = $conn->prepare("SELECT nama_lengkap FROM siswa WHERE id=? LIMIT 1");
            $st->bind_param("i", $siswa_id);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            $nama_sw = trim($row['nama_lengkap'] ?? '');
        }

        $prompt = "Anda adalah wali kelas SMP Islam Terpadu.\n\n";
        if ($nama_sw !== '') $prompt .= "Peserta didik: {$nama_sw}\n";
        $prompt .= "Kegiatan ekstrakurikuler: {$ekskul} (jenis: {$jenis})\n";
        $prompt .= "Predikat keaktifan/penguasaan: {$predikat} (tingkat: {$level})\n\n";
        $prompt .= "TUGAS: Tulis KETERANGAN ekstrakurikuler untuk rapor (kolom Keterangan).\n\n";
        $prompt .= "ATURAN:\n";
        $prompt .= "- 1–2 kalimat padat, bahasa Indonesia formal\n";
        $prompt .= "- Jelaskan keterlibatan dan pencapaian siswa pada kegiatan {$ekskul}\n";
        $prompt .= "- Sesuaikan nada dengan predikat {$predikat} (A sangat baik, E perlu bimbingan)\n";
        $prompt .= "- Jangan menyebut nama siswa — cukup deskripsi umum (mis. Peserta didik mampu...)\n";
        $prompt .= "- Teks biasa, tanpa HTML, judul, atau bullet\n";

        error_log("EKS_GEN: ekskul=$ekskul pred=$predikat siswa=$siswa_id");

        if ($provider === 'gemini') {
            $payload = [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 400, 'topP' => 0.8, 'topK' => 40]
            ];
        } else {
            $isGroq = ($provider === 'groq' || $provider === 'deepgram');
            $model = $provider === 'together' ? 'meta-llama/Llama-3.3-70B-Instruct-Turbo' : ($isGroq ? groq_default_model() : 'gpt-4o-mini');
            $payload = [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => "Buatkan keterangan ekstrakurikuler singkat (1–2 kalimat) untuk rapor SMP dalam bahasa Indonesia formal. Teks biasa tanpa HTML."],
                    ['role' => 'user', 'content' => $prompt]
                ],
                'temperature' => 0.7,
                'max_tokens' => ($isGroq ? 1600 : 400),
            ];
        }

        $result = callAIWithFallback($provider, $conn, $payload);
        if ($result['success']) {
            $text = trim($result['result']);
            $text = preg_replace('/```\w*\n?/i', '', $text);
            $text = trim(str_replace('```', '', $text));
            $text = preg_replace('/^(keterangan|deskripsi)\s*:\s*/i', '', $text);
            error_log("EKS_GEN_OK: len=" . strlen($text));
            echo json_encode(['success' => true, 'result' => $text]);
        } else {
            error_log("EKS_GEN_FAIL: " . ($result['error'] ?? '?'));
            echo json_encode(['success' => false, 'error' => $result['error'] ?? 'Gagal generate keterangan ekskul']);
        }
    } catch (Throwable $e) {
        error_log("EKS_GEN_EXCEPTION: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Kesalahan server internal']);
    }
    exit();
}

// ─── Unknown action — jangan fallthrough / diam ──────────
http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Action tidak dikenal: ' . $action]);
exit();
