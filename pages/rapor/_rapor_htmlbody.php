<div class="halaman-1">
    <div class="header">
        <div class="header-title">LAPORAN HASIL BELAJAR (RAPOR)</div>
        <div class="header-school"><?= htmlspecialchars($nama_sekolah) ?></div>
    </div>

    <!-- ═══ IDENTITAS ═══ -->
    <table class="id-table">
        <tr>
            <td class="lbl">Nama Peserta Didik</td><td>:</td>
            <td style="width:44%; font-weight:700;"><?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?></td>
            <td class="lbl">Kelas</td><td>:</td>
            <td><?= htmlspecialchars($siswa['nama_kelas']) ?></td>
        </tr>
        <tr>
            <td class="lbl">NIS/NISN</td><td>:</td>
            <td><?= htmlspecialchars($siswa['nis'] ?? '-') ?> / <?= htmlspecialchars($siswa['nisn'] ?? '-') ?></td>
            <td class="lbl">Fase</td><td>:</td>
            <td><strong><?= htmlspecialchars($fase) ?></strong></td>
        </tr>
        <tr>
            <td class="lbl">Sekolah</td><td>:</td>
            <td><?= htmlspecialchars($nama_sekolah) ?></td>
            <td class="lbl">Semester</td><td>:</td>
            <td><?= htmlspecialchars($semester_romawi) ?></td>
        </tr>
        <tr>
            <td class="lbl">Alamat</td><td>:</td>
            <td class="address-value"><?= htmlspecialchars(preg_replace('/\bKi\s+Mangunsarkoro\b/i', 'Kimangunsarkoro', preg_replace('/^Jln\.?\s*/i', 'Jl. ', (string)($sekolah['alamat'] ?? '')))) ?><?= !empty($kota) ? ' - ' . htmlspecialchars($kota) : '' ?></td>
            <td class="lbl">Tahun Ajaran</td><td>:</td>
            <td><strong><?= htmlspecialchars($tahun_nama) ?></strong></td>
        </tr>
    </table>

    <!-- ═══ INTRAKURIKULER — tanpa kolom Predikat ═══ -->
    <div class="sec">INTRAKURIKULER</div>
    <table class="tabel-rapor">
        <thead>
            <tr>
                <th colspan="4" style="text-align: left; padding-left: 6px;">INTRAKURIKULER</th>
            </tr>
            <tr>
                <th class="col-no">No</th>
                <th class="col-mapel">Mata Pelajaran</th>
                <th class="col-nilai">Nilai Akhir</th>
                <th class="col-capaian" style="text-align: center;">Capaian Pembelajaran</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($semua_nilai)): ?>
            <?php $no = 1; foreach ($semua_nilai as $item):
                $cp_entry = $capaian_map[$item['jabatan_id']] ?? null;
                $cp_text = $cp_entry['text'] ?? '';
                $cp_ket_belum = $cp_entry['keterangan_belum'] ?? '';
                $has_nilai = $item['nilai'] !== null && $item['nilai'] > 0;

                // Gabungkan capaian_text + keterangan_belum (tanpa label status di cetak)
                $capaian_display = '';
                if (!empty($cp_text)) {
                    $capaian_display .= $cp_text;
                }
                if (!empty($cp_ket_belum)) {
                    if (!empty($capaian_display)) $capaian_display .= ' ';
                    $capaian_display .= $cp_ket_belum;
                }

                // Fallback hanya bila ada nilai tapi capaian kosong
                if (empty($capaian_display) && $has_nilai) {
                    $capaian_display = 'Peserta didik menunjukkan kemampuan yang ' . ($item['nilai'] >= 80 ? 'baik' : 'cukup') . ' dalam mata pelajaran ' . $item['mapel'] . '.';
                }
            ?>
            <tr>
                <td class="col-no"><?= $no++ ?></td>
                <td class="col-mapel"><?= htmlspecialchars($item['mapel']) ?></td>
                <td class="col-nilai"><?= $has_nilai ? number_format($item['nilai'], 0, ',', '.') : '–' ?></td>
                <td class="col-capaian"><?= $capaian_display !== '' ? nl2br(htmlspecialchars($capaian_display)) : '' ?></td>
            </tr>
            <?php endforeach; ?>
            <?php else: ?>
            <tr><td colspan="4" class="text-center" style="padding:12px; color:#9ca3af;">Belum ada daftar mata pelajaran</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- ═══ KOKURIKULER — deskripsi gabungan (pindah halaman) ═══ -->
    <div class="footer-rapor">
        01 | <?= htmlspecialchars(strtoupper($siswa['nama_lengkap'])) ?> | <?= htmlspecialchars($siswa['nama_kelas']) ?> | <?= htmlspecialchars($nama_sekolah) ?>
    </div>
    </div>
    <div class="page-break"></div>
    <div class="sec">KOKURIKULER</div>
    <div class="box" style="min-height:50px;"><?= nl2br(htmlspecialchars($kokurikuler)) ?></div>

    <!-- ═══ EKSTRAKURIKULER ═══ -->
    <div class="sec">EKSTRAKURIKULER</div>
    <?php
    $is_ekskul_json = !empty($ekskul_raw) && is_array(json_decode($ekskul_raw, true)) && (json_last_error() === JSON_ERROR_NONE);
    if ($is_ekskul_json && (!empty($ekskul_data['wajib']) || !empty($ekskul_data['pilihan']))):
    ?>
    <table class="dt" style="margin-bottom:8px;">
        <thead>
            <tr><th style="width:5%;">No</th><th style="width:30%;">Jenis Kegiatan</th><th style="width:10%;">Predikat</th><th style="width:55%;">Keterangan</th></tr>
        </thead>
        <tbody>
            <?php $no_ek = 1; foreach (['wajib','pilihan'] as $tipe):
                if (!empty($ekskul_data[$tipe])):
            ?>
            <tr style="background:#f3f4f6;"><td colspan="4" class="fw-bold" style="font-size:10pt;">EKSKUL <?= strtoupper($tipe) ?></td></tr>
            <?php foreach ($ekskul_data[$tipe] as $ek): ?>
            <tr>
                <td class="text-center"><?= $no_ek++ ?></td>
                <td><?= htmlspecialchars($ek['nama'] ?? '-') ?></td>
                <td class="text-center fw-bold"><?= htmlspecialchars($ek['predikat'] ?? '-') ?></td>
                <td><?= htmlspecialchars($ek['keterangan'] ?? '-') ?></td>
            </tr>
            <?php endforeach; endif; endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <div class="box" style="min-height:50px; margin-bottom:8px;"><?= nl2br(htmlspecialchars($ekskul_raw ?: '-')) ?></div>
    <?php endif; ?>

    <!-- ═══ CATATAN & KETIDAKHADIRAN ═══ -->
    <table style="width:100%; border-collapse:collapse; margin-bottom:8px;">
        <tr>
            <td style="width:55%; vertical-align:top; padding-right:8px;">
                <div class="sec">CATATAN WALI KELAS</div>
                <div class="box" style="min-height:60px; margin-bottom:0;"><?= nl2br(htmlspecialchars($catatan_walas)) ?></div>
            </td>
            <td style="width:45%; vertical-align:top;">
                <div class="sec">KETIDAKHADIRAN</div>
                <table class="dt" style="margin-bottom:0;">
                    <tr><td style="width:60%;">Sakit</td><td class="text-center fw-bold"><?= $absensi['sakit'] ?> Hari</td></tr>
                    <tr><td>Izin</td><td class="text-center fw-bold"><?= $absensi['izin'] ?> Hari</td></tr>
                    <tr><td>Tanpa Keterangan</td><td class="text-center fw-bold"><?= $absensi['alpha'] ?> Hari</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- ═══ TANGGAPAN ORANG TUA ═══ -->
    <div class="sec">TANGGAPAN ORANG TUA/ WALI MURID</div>
    <div class="box" style="min-height:40px; margin-bottom:8px;">&nbsp;</div>

    <!-- ═══ KEPUTUSAN ═══ -->
    <div class="decision">
        <div class="decision-title">Keputusan :</div>
        Berdasarkan pencapaian seluruh kompetensi, peserta didik dinyatakan :<br>
        Naik ke- /Tinggal di*) kelas : <?= htmlspecialchars($siswa['nama_kelas'] ?? '-') ?><br>
        <em>*)Coret yang tidak perlu</em>
    </div>

    <!-- ═══ TANDA TANGAN ═══ -->
    <table class="sig">
        <tr>
            <td style="width:33%;"></td>
            <td style="width:34%;"></td>
            <td style="width:33%; text-align:left; padding-left:15px;"><?= htmlspecialchars($kota) ?>, <?= htmlspecialchars($tanggal_rapor) ?></td>
        </tr>
        <tr>
            <td>Orang Tua / Wali Murid</td>
            <td>Kepala <?= htmlspecialchars($nama_sekolah) ?></td>
            <td style="padding-left:15px;">Wali Kelas</td>
        </tr>
        <tr class="sig-space"><td></td><td></td><td></td></tr>
        <tr>
            <td class="fw-bold">(...........................................)</td>
            <td class="fw-bold"><u><?= htmlspecialchars($sekolah['kepala_sekolah'] ?? '-') ?></u></td>
            <td class="fw-bold" style="padding-left:15px;"><u><?= htmlspecialchars($wali_nama) ?></u></td>
        </tr>
        <tr>
            <td></td>
            <td style="font-size:11pt;">NIK.<?= htmlspecialchars($sekolah['nip_kepsek'] ?? '-') ?></td>
            <td style="font-size:11pt; padding-left:15px;">NIK. <?= htmlspecialchars($wali_nip) ?></td>
        </tr>
    </table>
</div>
