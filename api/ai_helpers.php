<?php
/**
 * AI Helper Functions — module/component generation utilities
 * Di-extract dari api/ai.php untuk modularisasi.
 * Di-include oleh ai.php setelah koneksi.php + helpers.php.
 */

if (basename($_SERVER['SCRIPT_NAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit;
}

if (!function_exists('_chunkTranscript')) {
    function _chunkTranscript(string $text, int $maxWords = 1500): array {
        $words = preg_split('/\s+/', $text);
        if (count($words) <= $maxWords) return [$text];
        $chunks = [];
        $current = [];
        foreach ($words as $word) {
            $current[] = $word;
            if (count($current) >= $maxWords) {
                $chunks[] = implode(' ', $current);
                $current = [];
            }
        }
        if (!empty($current)) $chunks[] = implode(' ', $current);
        return $chunks;
    }
}

if (!function_exists('_cleanModuleHtml')) {
    function _cleanModuleHtml(string $html): string {
        $html = preg_replace('/```\w*\n?/i', '', $html);
        $html = str_replace('```', '', $html);
        $html = trim($html);
        // Jika AI memotong di tengah div section-box, tutup agar preview tidak rusak
        $open = preg_match_all('/<div\b[^>]*class=[\'"]section-box[\'"][^>]*>/i', $html);
        $close = preg_match_all('/<\/div>/i', $html);
        if ($open > $close) {
            $html .= str_repeat('</div>', $open - $close);
        }
        return $html;
    }
}

if (!function_exists('_stripHtmlLen')) {
    function _stripHtmlLen(string $html): int {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text);
        return strlen(trim($text));
    }
}

if (!function_exists('_buildAIProviderPayload')) {
    function _buildAIProviderPayload(
        string $provider,
        string $system,
        string $user,
        int $maxTokens = 16384,
        float $temp = 0.75
    ): array {
        $maxTokens = (int)min(max(2048, $maxTokens), 16384);
        if ($provider === 'gemini') {
            return [
                'contents' => [['parts' => [['text' => $system . "\n\n" . $user]]]],
                'generationConfig' => ['temperature' => $temp, 'maxOutputTokens' => $maxTokens, 'topP' => 0.85, 'topK' => 40]
            ];
        }
        if ($provider === 'together') {
            $model = 'meta-llama/Llama-3.3-70B-Instruct-Turbo';
        } elseif ($provider === 'openai') {
            $model = 'gpt-4o-mini';
        } else {
            $model = groq_default_model();
        }
        return [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user]
            ],
            'temperature' => $temp,
            'max_tokens' => $maxTokens,
        ];
    }
}

if (!function_exists('_detailProfile')) {
    function _detailProfile(string $detail): array {
        $detail = strtolower(trim((string)$detail));
        if ($detail === 'super') {
            return ['level' => 'super', 'mul' => 2.8, 'max_expand' => 5, 'max_tokens' => 16384, 'chunk_big' => true];
        }
        if ($detail === 'lengkap') {
            return ['level' => 'lengkap', 'mul' => 1.8, 'max_expand' => 3, 'max_tokens' => 12288, 'chunk_big' => true];
        }
        return ['level' => 'ringkas', 'mul' => 1.0, 'max_expand' => 2, 'max_tokens' => 8192, 'chunk_big' => false];
    }
}

if (!function_exists('_generateOneComponent')) {
    function _generateOneComponent(
        string $provider,
        $conn,
        string $context,
        string $title,
        string $task,
        int $minChars,
        int $maxTokens = 16384,
        int $maxExpand = 2
    ): array {
        $system = "Anda adalah penulis perangkat pembelajaran Kurikulum Merdeka SMP berpengalaman 15+ tahun.\n"
            . "Tugasmu MENULIS SATU bagian modul ajar saja secara SANGAT LENGKAP, detail, dan siap pakai guru.\n"
            . "Jangan ringkas. Jangan tulis pembukaan basa-basi. Jangan tulis bagian lain.\n"
            . "Gunakan HTML: <div class='section-box'><h5>...</h5> ... </div>.\n"
            . "JANGAN gunakan tag <html>, <head>, <body>.\n"
            . "Gunakan <table>, <ol>, <ul>, <strong>, <p> untuk detail.\n"
            . "Bahasa Indonesia formal kaidah Kurikulum Merdeka.";

        $user = "=== KONTEKS MODUL AJAR ===\n{$context}\n\n"
            . "=== BAGIAN YANG HARUS DITULIS ===\n"
            . "JUDUL: {$title}\n"
            . "ISI YANG DIMINTA:\n{$task}\n\n"
            . "ATURAN MUTLAK:\n"
            . "- Tulis BAGIAN ini SAJA sampai tuntas\n"
            . "- Minimal panjang konten (tanpa tag HTML): sekitar {$minChars} karakter — lebih panjang lebih baik\n"
            . "- Rinci sub-bagian, contoh, butir, tabel, dan langkah konkret\n"
            . "- Contoh soal harus relevan level kelas dan tema\n"
            . "- Jangan mengarang data siswa pribadi\n"
            . "- Output hanya HTML bagian dalam <div class='section-box'>\n"
            . "- JANGAN menulis kalimat penutup seperti 'demikianlah...'";

        $payload = _buildAIProviderPayload($provider, $system, $user, $maxTokens, 0.75);
        $result = callAIWithFallback($provider, $conn, $payload);
        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error'] ?? 'Gagal generate', 'html' => '', 'chars' => 0];
        }

        $html = _cleanModuleHtml($result['result']);
        $chars = _stripHtmlLen($html);
        error_log("PP_COMP: [{$title}] pass1 chars={$chars} provider={$provider}");

        $expandPass = 0;
        while ($chars < $minChars && $expandPass < $maxExpand) {
            $expandPass++;
            $expandUser = "=== KONTEKS ===\n{$context}\n\n"
                . "=== TUGAS EXPAND ===\n"
                . "Bagian: {$title}\n"
                . "Versi awal (mungkin terpotong/pendek):\n"
                . substr($html, 0, 5000) . "\n\n"
                . "TULIS ULANG / PERLUAS bagian tersebut menjadi versi yang JAUH LEBIH LENGKAP dan PANJANG.\n"
                . "- Pertahankan semua poin yang sudah benar\n"
                . "- Tambah contoh, butir, langkah, tabel, penjelasan detail, skenario nyata\n"
                . "- Target minimal {$minChars} karakter konten (tanpa tag HTML)\n"
                . "- Jangan tambahkan komponen lain\n"
                . "- Kembali tulis sebagai HTML <div class='section-box'> yang utuh";

            $payload = _buildAIProviderPayload($provider, $system, $expandUser, $maxTokens, 0.7);
            $expandResult = callAIWithFallback($provider, $conn, $payload);
            if ($expandResult['success']) {
                $newHtml = _cleanModuleHtml($expandResult['result']);
                $newChars = _stripHtmlLen($newHtml);
                if ($newChars > $chars) {
                    $html = $newHtml;
                    $chars = $newChars;
                }
            }
            error_log("PP_COMP: [{$title}] expand#{$expandPass} chars={$chars}");
            if ($chars >= $minChars) break;
            sleep(1);
        }

        return ['success' => true, 'html' => $html, 'chars' => $chars, 'error' => ''];
    }
}

if (!function_exists('_chunkComponentTask')) {
    function _chunkComponentTask(string $key, string $fullTask, string $title, int $chunk, int $chunks): array {
        if ($chunks <= 1) {
            return ['title' => $title, 'task' => $fullTask];
        }
        $chunkTasks = [
            'asesmen' => [
                'Asesmen Diagnostik & Kesiapan Awal',
                "Tulis SAJA Asesmen DIAGNOSTIK awal modul ini (JANGAN tulis formatif/sumatif):
1. Identitas singkat penggunaan
2. 8 soal pilihan ganda kontekstual + kunci + pembahasan singkat
3. 4 soal uraian singkat + skala penskoran awal
4. Tabel analisis kesiapan siswa (indikator | bila kurang | tindakan guru)
5. Rekomendasi diferensiasi berdasarkan hasil diagnostik",
                'Asesmen Formatif Proses Belajar',
                "Tulis SAJA Asesmen FORMATIF saat proses pembelajaran (JANGAN tulis diagnostik/sumatif):
1. 10 soal PG bertingkat + pembahasan
2. 4 soal uraian + rubrik penskoran formatif
3. Lembar observasi sikap kerja siswa
4. Tanya-jawab kelas: bank 10 pertanyaan + panduan respon guru
5. Checklist progres belajar siswa per pertemuan",
                'Asesmen Sumatif & Rubrik Akhir',
                "Tulis SAJA Asesmen SUMATIF akhir (JANGAN tulis diagnostik/formatif):
1. Instrumen sumatif siap pakai: 15 PG + 5 uraian + 1 proyek/hitungan praktis
2. Kunci jawaban lengkap + pembahasan setiap butir
3. Rubrik penskoran sumatif (kategori A/B/C/D)
4. Tabel butir soal: no | KD/IPK | dimensi profil pelajar | bobot | skor
5. Format rekapitulasi nilai siswa kelas
6. Analisis butir soal (mudah/sedang/sulit) dan tindak lanjut",
            ],
            'materi_pembelajaran' => [
                'Materi: Konsep Dasar & Prinsip',
                "Tulis SAJA penjelasan konsep dasar materi pembelajaran ini (JANGAN tulis bank soal latihan):
1. Pengertian operasional + sejarah singkat jika relevan
2. Rumus/prinsip/alur berpikir lengkap dengan penjelasan tiap simbol
3. 3 diagram tabel langkah demi langkah
4. Miskonsepsi umum siswa + penjelasan perbaikan konsep
5. Kaitan antar sub-konsep dan dengan materi kelas sebelumnya",
                'Materi: Contoh Soal & Pembahasan',
                "Tulis SAJA contoh soal BERTINGKAT + pembahasan (JANGAN ulangi teori konsep panjang):
1. Minimal 10 contoh soal: 4 mudah, 4 sedang, 2 sulit
2. Setiap contoh: soal + langkah penyelesaian nomor-nomor + jawaban akhir
3. Tabel ringkasan strategi penyelesaian per tipe soal
4. 3 soal HOTS dengan rubrik jawaban ideal
5. Catatan: kesalahan yang sering muncul saat mengerjakan tiap tipe",
                'Materi: Latihan Mandiri & Tindak Lanjut',
                "Tulis SAJA latihan mandiri siswa (JANGAN tulis teori/contoh panjang):
1. Minimal 16 latihan mandiri: PG + singkat + uraian + praktis
2. Tabel kolom jawaban / lembar pengisian
3. 4 soal proyek kecil/aplikasi nyata tema
4. Kunci + pembahasan ringkas di akhir
5. Panduan belajar mandiri 7 hari (jadwal harian belajar)",
            ],
            'kegiatan_pembelajaran' => [
                'Kegiatan: Pendahuluan & Motivasi',
                "Tulis SAJA bagian PENDAHULUAN kegiatan pembelajaran (JANGAN tulis inti/penutup):
1. Salam, doa, presensi, apersepsi, motivasi
2. Contoh dialog/teks guru lengkap
3. Kaitan KI/Pahlawan berkarakter
4. Penyampaian tujuan & KI dengan bahasa siswa
5. Tabel alur waktu pendahuluan",
                'Kegiatan: Inti Langkah demi Langkah',
                "Tulis SAJA bagian KEGIATAN INTI (JANGAN tulis pendahuluan/penutup):
1. Langkah demi langkah sesuai model pembelajaran
2. Peran guru & siswa per tahap
3. Contoh dialog/teks guru panjang
4. Lembar kerja / tugas mandiri / diskusi kelompok
5. Penilaian formatif di tengah kegiatan
6. Tabel alur waktu inti per tahap",
                'Kegiatan: Penutup, Refleksi & Evaluasi',
                "Tulis SAJA bagian PENUTUP kegiatan (JANGAN tulis pendahuluan/inti):
1. Kesimpulan bersama, refleksi, doa, salam
2. Umpan balik guru ke siswa
3. Tugas rumah / proyek lanjutan
4. Persiapan pertemuan berikutnya
5. Tabel rekapitulasi penilaian di kelas",
            ],
            'lkpd' => [
                'LKPD: Identitas, Tujuan & Instruksi',
                "Tulis SAJA bagian awal LKPD siap cetak:
1. Identitas: nama, kelas, tanggal, pertemuan, tema
2. Tujuan belajar + indikator
3. Sarana/prasarana
4. Instruksi guru / diferensiasi
5. Panduan pengerjaan per tahap (langkah 1..n)",
                'LKPD: Aktivitas Kerja Siswa & Tabel',
                "Tulis SAJA aktivitas kerja siswa:
1. Langkah kerja langkah demi langkah (minimal 10 langkah detail)
2. Tabel pengamatan/hasil untuk siswa
3. Kerja kelompok + individual
4. Ruang untuk jawaban siswa (tabel/kolom)
5. Pertanyaan pemandu per aktivitas",
                'LKPD: Refleksi, Evaluasi & Pengayaan',
                "Tulis SAJA penutup LKPD:
1. Lembar refleksi diri siswa
2. Penilaian self-assessment / peer assessment
3. Pengayaan untuk siswa cepat
4. Remidial untuk siswa yang belum tuntas
5. Rubrik sederhana penilaian produk/tugas",
            ],
        ];

        if (!isset($chunkTasks[$key])) {
            return ['title' => $title, 'task' => $fullTask];
        }
        $pair = $chunkTasks[$key][$chunk - 1] ?? null;
        if (!$pair) {
            return ['title' => $title, 'task' => $fullTask];
        }
        return ['title' => $title . ' — ' . $pair[0], 'task' => $pair[1]];
    }
}