<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}
// CLI test: CSP rewrite must preserve HTML and convert handlers safely
require_once __DIR__ . '/../includes/helpers.php';

function assert_true($name, $ok, &$fail) {
    echo ($ok ? '[OK] ' : '[FAIL] ') . $name . "\n";
    if (!$ok) $fail++;
}

$fail = 0;

// ── 1) Jadwal-like multi-onclick + data-jadwal JSON ──────────────
$html = <<<'HTML'
<div id="viewTable">
<table>
<tr>
<td>
<button type="button" class="jd-act edit"
  data-jadwal="{&quot;id&quot;:1,&quot;nama&quot;:&quot;Matematika&quot;}"
  onclick="editJadwalFromBtn(this)"><i class="bi bi-pencil-fill"></i></button>
<button type="button" class="jd-act del" data-id="1"
  onclick="hapusJadwalFromBtn(this)"><i class="bi bi-trash-fill"></i></button>
</td>
</tr>
<tr>
<td>Matematika — 7A</td>
<td>07:00</td>
<td>07:35</td>
</tr>
</table>
</div>
<button onclick="switchView('table')" id="btnTable">Tabel</button>
<button onclick="switchView('weekly')" id="btnWeekly">Mingguan</button>
<button onclick="saveJadwal(event)" id="btnSave">Simpan</button>
<form id="formJadwal" onsubmit="return saveJadwal(event)"></form>
<button onclick="resetForm()">Tambah</button>
<script>
function editJadwalFromBtn(el) { return el; }
function hapusJadwalFromBtn(el) { return el; }
function switchView(v) { return v; }
function saveJadwal(e) { return e; }
function resetForm() {}
</script>
HTML;

$out = csp_rewrite_html($html);
assert_true('data-jadwal preserved', strpos($out, 'data-jadwal=') !== false, $fail);
assert_true('row text preserved', strpos($out, 'Matematika — 7A') !== false, $fail);
assert_true('table closed', strpos($out, '</table>') !== false, $fail);
assert_true('no raw onclick left', strpos($out, 'onclick=') === false, $fail);
assert_true('data-fn edit present', strpos($out, 'data-fn="editJadwalFromBtn"') !== false, $fail);
assert_true('data-arg-this present', strpos($out, 'data-arg-this="1"') !== false, $fail);
assert_true('data-arg-event present', strpos($out, 'data-arg-event="1"') !== false, $fail);
assert_true('data-fn saveJadwal on form', strpos($out, 'data-fn="saveJadwal"') !== false, $fail);
assert_true('script body intact', strpos($out, 'function editJadwalFromBtn') !== false, $fail);
assert_true('script has nonce', (bool)preg_match('/<script[^>]*nonce="/', $out), $fail);
assert_true('btnTable data-fn', strpos($out, 'data-fn="switchView"') !== false, $fail);
assert_true('no CSP placeholder left', strpos($out, '@@CSP_P') === false, $fail);

// ── 2) Special handlers ──────────────────────────────────────────
$html2 = <<<'HTML'
<button onclick="window.print()">Print</button>
<button onclick="window.scrollTo({top:0,behavior:'smooth'})">Top</button>
<select onchange="this.form.submit()"><option>1</option></select>
<select onchange="window.location.href='?tanggal='+this.value"></select>
<button onclick="document.getElementById('fileInput').click()">Pick</button>
<a href="#" onclick="switchTab('siswa'); return false;">Tab</a>
<button onclick="printSingle(this.closest('.qr-card'))">QR</button>
<button onclick="generateCapaianForSiswa(null)">Gen</button>
<button onclick="toggleAllKomponen(true)">All</button>
<input type="text" onchange="handleFile(this)">
<input type="text" oninput="onGradeInput(this)">
<button onclick="return confirm('Yakin?')">ConfirmBtn</button>
<form method="POST" onsubmit="return confirm('Yakin form?')"></form>
<form id="f2" onsubmit="return saveJadwal(event)"></form>
<button type="button" id="btnSave" onclick="saveJadwal(event)">Save</button>
HTML;

$out2 = csp_rewrite_html($html2);
assert_true('2: no raw onclick left', strpos($out2, 'onclick=') === false, $fail);
assert_true('2: no raw onchange left', strpos($out2, 'onchange=') === false, $fail);
assert_true('2: no raw onsubmit left', strpos($out2, 'onsubmit=') === false, $fail);
assert_true('2: no raw oninput left', !preg_match('/\soninput\s*=/i', $out2), $fail);
assert_true('2: data-print', strpos($out2, 'data-print="1"') !== false, $fail);
assert_true('2: data-scroll-top', strpos($out2, 'data-scroll-top="1"') !== false, $fail);
assert_true('2: data-submit-form', strpos($out2, 'data-submit-form="1"') !== false, $fail);
assert_true('2: data-click-target', strpos($out2, 'data-click-target="fileInput"') !== false, $fail);
assert_true('2: data-navigate-param', strpos($out2, 'data-navigate-param="tanggal"') !== false, $fail);
assert_true('2: data-fn switchTab + prevent', strpos($out2, 'data-fn="switchTab"') !== false && strpos($out2, 'data-prevent-default="1"') !== false, $fail);
assert_true('2: data-arg-this-closest', strpos($out2, 'data-arg-this-closest="1:.qr-card"') !== false, $fail);
assert_true('2: data-arg-null', strpos($out2, 'data-arg-null="1"') !== false, $fail);
assert_true('2: data-arg-true', strpos($out2, 'data-arg-true="1"') !== false, $fail);
assert_true('2: data-oninput grade', strpos($out2, 'data-oninput="1"') !== false && strpos($out2, 'data-fn="onGradeInput"') !== false, $fail);
assert_true('2: data-confirm btn', strpos($out2, 'data-confirm="Yakin?"') !== false, $fail);
assert_true('2: data-confirm form', strpos($out2, 'data-confirm="Yakin form?"') !== false, $fail);
assert_true('2: form saveJadwal event', (bool)preg_match('/data-fn="saveJadwal"[^>]*data-arg-event="1"|data-arg-event="1"[^>]*data-fn="saveJadwal"/', $out2), $fail);

// ── 3) Bootstrap inject with nonce when missing ──────────────────
$html3 = '<div><button onclick="foo()">x</button></div>';
$out3 = csp_rewrite_html($html3);
assert_true('3: bootstrap injected', strpos($out3, 'csp-bootstrap.js') !== false, $fail);
assert_true('3: injected bootstrap has nonce', (bool)preg_match('/<script[^>]*nonce="[^"]+"[^>]*csp-bootstrap\.js|<script[^>]*csp-bootstrap\.js[^>]*nonce="/', $out3), $fail);
assert_true('3: no double bootstrap', substr_count(strtolower($out3), 'csp-bootstrap.js') === 1, $fail);

// ── 4) No inject when bootstrap already in protected script ──────
$html4 = <<<'HTML'
<button onclick="bar()">x</button>
<script src="/siswa/assets/js/csp-bootstrap.js"></script>
HTML;
$out4 = csp_rewrite_html($html4);
assert_true('4: no second bootstrap', substr_count(strtolower($out4), 'csp-bootstrap.js') === 1, $fail);

echo "\n=== SUMMARY: " . ($fail === 0 ? 'ALL PASS' : "$fail FAILED") . " ===\n";
exit($fail ? 1 : 0);
