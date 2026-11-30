/**
 * Voice Note Module — Notulen Rapat
 * 3 input modes: paste text, record (Web Speech API), upload audio (Gemini)
 * Summarize via Gemini AI
 */
class VoiceNote {
    constructor(opts = {}) {
        // Elements
        this.el = {
            transcript:  document.getElementById('voiceTranscript'),
            target:      document.getElementById('isi_notulen') || document.getElementById('keterangan'),
            btnRecord:   document.getElementById('btnStartRecord'),
            btnStop:     document.getElementById('btnBtnStopRecord'),
            btnReset:    document.getElementById('btnResetTranscript'),
            btnSummarize:document.getElementById('btnSummarize'),
            btnNotulen:  document.getElementById('btnNotulen'),
            btnUpload:   document.getElementById('btnUploadAudio'),
            fileInput:   document.getElementById('audioFileInput'),
            uploadZone:  document.getElementById('audioUploadZone'),
            fileName:    document.getElementById('audioFileName'),
            fileNameText:document.getElementById('audioFileNameText'),
            btnRemove:   document.getElementById('btnRemoveAudio'),
            status:      document.getElementById('voiceStatus'),
            panel:       document.getElementById('voiceNotePanel'),
            timer:       document.getElementById('voiceTimer'),
            wordCount:   document.getElementById('voiceWordCount'),
            langSelect:  document.getElementById('voiceLangSelect'),
        };

        this.apiUrl = opts.apiUrl || '/siswa/api/ai.php';
        this.csrfToken = opts.csrfToken || (typeof window !== 'undefined' && window.CSRF_TOKEN) || '';
        this.recognition = null;
        this.recording = false;
        this.transcript = '';
        this.file = null;
        this.timer = null;
        this.startTime = 0;
        this.restartTimer = null;

        this._init();
    }

    // ─── CSRF helpers ──────────────────────────────────
    _getCsrfToken() {
        return this.csrfToken || (typeof window !== 'undefined' && window.CSRF_TOKEN) || '';
    }

    _csrfHeaders(extra = {}) {
        const headers = Object.assign({}, extra);
        const token = this._getCsrfToken();
        if (token) headers['X-CSRF-Token'] = token;
        return headers;
    }

    // ─── INIT ───────────────────────────────────────────
    _init() {
        const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
        this.canRecord = !!SR;

        if (this.canRecord) {
            this.recognition = new SR();
            this.recognition.continuous = true;
            this.recognition.interimResults = true;
            this.recognition.lang = 'id-ID';
            this.recognition.maxAlternatives = 1;

            this.recognition.onstart    = () => this._onStart();
            this.recognition.onresult   = (e) => this._onResult(e);
            this.recognition.onerror    = (e) => this._onError(e);
            this.recognition.onend      = () => this._onEnd();
        }

        // Bind buttons
        this._bind(this.el.btnRecord,   () => this.startRecording());
        this._bind(this.el.btnStop,     () => this.stopRecording());
        this._bind(this.el.btnReset,    () => this.reset());
        this._bind(this.el.btnSummarize,() => this.rangkum());
        this._bind(this.el.btnNotulen,  () => this.notulen());
        this._bind(this.el.btnUpload,   () => this.uploadAudio());

        // Transcript textarea → auto-enable summarize button
        if (this.el.transcript) {
            const check = () => this._checkSummarizeBtn();
            this.el.transcript.addEventListener('input',  check);
            this.el.transcript.addEventListener('paste',  () => setTimeout(check, 50));
            this.el.transcript.addEventListener('keyup',  check);
        }

        // Language selector
        if (this.el.langSelect && this.recognition) {
            this.el.langSelect.addEventListener('change', () => {
                this.recognition.lang = this.el.langSelect.value;
            });
        }

        // Audio upload
        this._initUpload();

        // Disable record buttons if not supported
        if (!this.canRecord) {
            this._disable(this.el.btnRecord);
            this._disable(this.el.btnStop);
            this._status('⚠️ Rekam real-time tidak didukung browser ini. Gunakan <strong>paste teks</strong> atau <strong>upload audio</strong>.', 'warning', true);
        } else {
            this._status('✅ Siap — Rekam, paste teks, atau upload audio', 'idle');
        }

        this._refreshBtn();
    }

    // ─── RECORDING ──────────────────────────────────────
    startRecording() {
        if (!this.canRecord) return;
        if (this.el.langSelect) this.recognition.lang = this.el.langSelect.value;

        try {
            this.recognition.start();
            this.recording = true;
            this.transcript = '';
            this.networkRetries = 0;
            this.startTime = Date.now();
            this._startClock();
            this._status('🔴 Sedang merekam... Berbicara sekarang', 'recording');
            this._refreshBtn();
        } catch (err) {
            this._status('❌ Gagal mulai: ' + err.message, 'error', true);
        }
    }

    stopRecording() {
        if (!this.recognition) return;
        this.recording = false;
        this.recognition.stop();
        this._stopClock();
        this._syncTranscript();
        this._refreshBtn();
        this._status('✅ Rekam selesai — ' + this._elapsed() + ' — Pilih "Rangkuman" atau "Buat Notulen"', 'success');
    }

    _onStart() {
        console.log('🎤 Recognition started');
    }

    _onResult(e) {
        let interim = '', final = '';
        for (let i = e.resultIndex; i < e.results.length; i++) {
            const t = e.results[i][0]?.transcript || '';
            if (e.results[i].isFinal) final += t; else interim += t;
        }
        if (final) this.transcript += final + ' ';

        if (this.el.transcript) {
            this.el.transcript.value = this.transcript + interim;
            this.el.transcript.scrollTop = this.el.transcript.scrollHeight;
        }

        // Show live word count
        const wc = this.transcript.trim() ? this.transcript.trim().split(/\s+/).length : 0;
        if (this.el.wordCount) this.el.wordCount.textContent = wc + ' kata';
        this._status('🔴 Merekam... (' + wc + ' kata tercatat)', 'recording');
        this._checkSummarizeBtn();
    }

    _onError(e) {
        console.error('Speech error:', e.error);
        if (e.error === 'no-speech') {
            this._status('⚠️ Tidak ada suara terdeteksi. Coba bicara lebih jelas.', 'warning');
            return; // don't stop
        }
        // Network error: auto-retry up to 3 times before giving up
        if (e.error === 'network') {
            this.networkRetries = (this.networkRetries || 0) + 1;
            if (this.networkRetries <= 3 && this.recording) {
                this._status('⚠️ Koneksi ke server speech terputus. Mencoba lagi... (' + this.networkRetries + '/3)', 'warning');
                clearTimeout(this.restartTimer);
                this.restartTimer = setTimeout(() => {
                    if (!this.recording) return;
                    try { this.recognition.start(); } catch(ex) {}
                }, 1500);
                return;
            }
            // Check if accessed via IP instead of localhost
            const host = location.hostname;
            const isLocalhost = host === 'localhost' || host === '127.0.0.1';
            let extra = '';
            if (!isLocalhost) {
                extra = '<br><small>💡 Anda mengakses via <strong>' + host + '</strong>. Coba buka via <strong>http://localhost:8080/siswa/...</strong> agar speech recognition bisa terhubung.</small>';
            } else {
                extra = '<br><small>💡 Pastikan internet aktif dan tidak diblokir firewall. Atau gunakan <strong>Upload Audio</strong> sebagai alternatif.</small>';
            }
            this._status('🌐 Tidak bisa terhubung ke server Google Speech.' + extra, 'error');
            this.recording = false;
            this._stopClock();
            this._refreshBtn();
            return;
        }
        const msgs = {
            'audio-capture':  '🎤 Mikrofon tidak bisa diakses.',
            'not-allowed':    '🔒 Izin mikrofon ditolak. Klik ikon 🔒 di address bar.',
            'service-not-allowed': '🚫 Speech recognition tidak diizinkan. Gunakan Chrome/Edge.',
        };
        this._status(msgs[e.error] || ('⚠️ Error: ' + e.error), 'error');
        this.recording = false;
        this._stopClock();
        this._refreshBtn();
    }

    _onEnd() {
        // Auto-restart if still recording
        if (this.recording) {
            clearTimeout(this.restartTimer);
            this.restartTimer = setTimeout(() => {
                if (!this.recording) return;
                try { this.recognition.start(); }
                catch (e) {
                    this.recording = false;
                    this._stopClock();
                    this._refreshBtn();
                    this._status('⚠️ Recording terputus. Klik "Mulai Rekam" lagi.', 'warning');
                }
            }, 200);
        }
    }

    _syncTranscript() {
        // Ensure this.transcript has content from textarea (manual paste)
        if (!this.transcript.trim() && this.el.transcript?.value.trim()) {
            this.transcript = this.el.transcript.value;
        }
    }

    // ─── AUDIO UPLOAD ───────────────────────────────────
    _initUpload() {
        const zone = this.el.uploadZone, input = this.el.fileInput;
        if (!zone || !input) return;

        zone.addEventListener('click', (e) => {
            if (!e.target.closest('#btnRemoveAudio')) input.click();
        });
        input.addEventListener('change', () => {
            if (input.files.length) this._pickFile(input.files[0]);
        });
        zone.addEventListener('dragover', (e) => { e.preventDefault(); zone.style.borderColor = '#2563eb'; });
        zone.addEventListener('dragleave', () => { zone.style.borderColor = '#93c5fd'; });
        zone.addEventListener('drop', (e) => {
            e.preventDefault(); zone.style.borderColor = '#93c5fd';
            if (e.dataTransfer.files.length) this._pickFile(e.dataTransfer.files[0]);
        });
        this._bind(this.el.btnRemove, (e) => { e.stopPropagation(); this._clearFile(); });
    }

    _pickFile(file) {
        console.log('File selected:', file.name, 'Type:', file.type, 'Size:', file.size);

        // Check by extension first (most reliable), then by MIME type
        const ext = file.name.split('.').pop().toLowerCase();
        const allowedExt = ['mp3','wav','m4a','ogg','webm','mp4'];
        const allowedMime = ['audio/mpeg','audio/mp3','audio/wav','audio/x-wav','audio/mp4','audio/x-m4a','audio/ogg','audio/webm','video/mp4','application/mp4','application/octet-stream'];

        const extOk = allowedExt.includes(ext);
        const mimeOk = allowedMime.includes(file.type) || file.type.startsWith('audio/') || file.type.startsWith('video/');

        if (!extOk && !mimeOk) {
            console.warn('Rejected file:', file.name, 'Type:', file.type);
            this._status('⚠️ Format tidak didukung: ' + file.type + ' (' + ext + '). Pakai MP3, WAV, M4A, OGG, WebM, atau MP4.', 'error');
            return;
        }
        const maxSize = 50 * 1024 * 1024; // 50MB (auto-compress if >25MB)
        if (file.size > maxSize) {
            const sizeMB = (file.size / 1048576).toFixed(1);
            this._status('⚠️ File terlalu besar (' + sizeMB + 'MB). Maksimal 50MB.', 'error');
            return;
        }
        this.file = file;
        const sizeMB = (file.size / 1048576).toFixed(1);
        if (this.el.fileName && this.el.fileNameText) {
            this.el.fileNameText.textContent = file.name + ' (' + sizeMB + ' MB)';
            this.el.fileName.style.display = 'block';
        }
        this._enable(this.el.btnUpload);

        // Give time estimate based on file size
        let timeEstimate = '';
        if (file.size > 10 * 1024 * 1024) {
            timeEstimate = ' ⏱️ File besar, estimasi 1-3 menit.';
        } else if (file.size > 5 * 1024 * 1024) {
            timeEstimate = ' ⏱️ Estimasi 30-60 detik.';
        } else {
            timeEstimate = ' ⏱️ Estimasi 10-30 detik.';
        }

        this._status('📁 File siap: ' + file.name + ' (' + sizeMB + 'MB)' + timeEstimate + ' Klik "Transkripsi dengan AI" untuk memproses.', 'idle');
    }

    _clearFile() {
        this.file = null;
        if (this.el.fileInput) this.el.fileInput.value = '';
        if (this.el.fileName) this.el.fileName.style.display = 'none';
        this._disable(this.el.btnUpload);
        this._status('✅ Siap — Paste teks, rekam, atau upload audio', 'idle');
    }

    // ─── AUDIO UPLOAD (Chunked untuk file besar) ──
    async uploadAudio() {
        if (!this.file) return;
        this._processing(true);
        this._status('🔄 Mengunggah & mentranskripsi audio... Mohon tunggu.', 'processing');

        try {
            if (this.file.size > 50 * 1024 * 1024) {
                throw new Error('File terlalu besar (maks 50MB). File Anda: ' + (this.file.size / 1048576).toFixed(1) + 'MB');
            }
            const sizeMB = (this.file.size / 1048576).toFixed(1);
            this._status('🔄 Mengirim file ke server... (' + sizeMB + 'MB). Mohon tunggu, proses ini bisa memakan waktu.', 'processing');

            var useChunked = this.file.size > 20 * 1024 * 1024;
            var controller = new AbortController();
            var timeoutId = setTimeout(function() { controller.abort(); }, 900000); // 15 min (match PHP max_execution_time)

            if (useChunked) {
                var CHUNK_SIZE = 5 * 1024 * 1024;
                var totalChunks = Math.ceil(this.file.size / CHUNK_SIZE);
                var uploadId = Date.now().toString(36) + Math.random().toString(36).slice(2);
                var chunkIndex = 0;

                this._status('📤 Mengirim file dalam ' + totalChunks + ' bagian...', 'processing');

                for (var i = 0; i < totalChunks; i++) {
                    var start = i * CHUNK_SIZE;
                    var end = Math.min(start + CHUNK_SIZE, this.file.size);
                    var blob = this.file.slice(start, end);
                    var formData = new FormData();
                    formData.append('audio_file', blob);
                    formData.append('mime_type', this.file.type || 'audio/mpeg');
                    formData.append('action', 'transcribe_audio_form');
                    formData.append('upload_id', uploadId);
                    formData.append('chunk_index', i);
                    formData.append('total_chunks', totalChunks);
                    const csrfTok = this._getCsrfToken();
                    if (csrfTok) formData.append('csrf_token', csrfTok);
                    try {
                        var res = await fetch(this.apiUrl, {
                            method: 'POST', credentials: 'same-origin', body: formData,
                            headers: this._csrfHeaders(), signal: controller.signal
                        });
                        var chunkResult = await res.json();
                        if (!chunkResult.success) throw new Error(chunkResult.error || 'Chunk gagal');
                        chunkIndex = i + 1;
                        this._status('📤 Mengirim bagian ' + chunkIndex + '/' + totalChunks + '...', 'processing');
                    } catch (e) {
                        if (e.name === 'AbortError') throw new Error('Upload dibatalkan (timeout)');
                        throw new Error('Bagian ' + (i+1) + ' gagal: ' + e.message);
                    }
                }
                this._status('✅ Semua bagian terkirim. Memproses transkripsi...', 'processing');
                var processFormData = new FormData();
                processFormData.append('action', 'transcribe_audio_form');
                processFormData.append('mime_type', this.file.type || 'audio/mpeg');
                processFormData.append('upload_id', uploadId);
                processFormData.append('total_chunks', totalChunks);
                processFormData.append('chunk_index', 'done');
                const csrfTokFinal = this._getCsrfToken();
                if (csrfTokFinal) processFormData.append('csrf_token', csrfTokFinal);
                var resFinal = await fetch(this.apiUrl, {
                    method: 'POST', credentials: 'same-origin', body: processFormData,
                    headers: this._csrfHeaders(), signal: controller.signal
                });
                clearTimeout(timeoutId);
                if (!resFinal.ok) {
                    var errorMsg = 'Server error: ' + resFinal.status;
                    try { var errData = await resFinal.json(); errorMsg = errData.error || errorMsg; } catch(e) {}
                    throw new Error(errorMsg);
                }
                var finalData = await resFinal.json();
            } else {
                var formData = new FormData();
                formData.append('audio_file', this.file);
                formData.append('mime_type', this.file.type || 'audio/mpeg');
                formData.append('action', 'transcribe_audio_form');
                const csrfTokUpload = this._getCsrfToken();
                if (csrfTokUpload) formData.append('csrf_token', csrfTokUpload);
                var res = await fetch(this.apiUrl, {
                    method: 'POST', credentials: 'same-origin', body: formData,
                    headers: this._csrfHeaders(), signal: controller.signal
                });
                clearTimeout(timeoutId);
                if (!res.ok) {
                    var errorMsg = 'Server error: ' + res.status;
                    try { var errData = await res.json(); errorMsg = errData.error || errorMsg; } catch(e) {}
                    throw new Error(errorMsg);
                }
                var finalData = await res.json();
            }

            if (!finalData.success) throw new Error(finalData.error || 'Gagal transkripsi');

            this.transcript = finalData.result;
            if (this.el.transcript) {
                this.el.transcript.value = finalData.result;
                this.el.transcript.dispatchEvent(new Event('input', { bubbles: true }));
            }
            this._clearFile();
            this._checkSummarizeBtn();
            var tk = finalData.usage?.totalTokenCount || 0;
            this._status('✅ Transkripsi berhasil! (' + tk + ' token) — Pilih "Rangkuman" atau "Buat Notulen"', 'success');
        } catch (err) {
            this._status('❌ Gagal: ' + err.message, 'error', true);
        }
        this._processing(false);
        this._refreshBtn();
    }

    // ─── RANGKUM (Ringkasan Singkat) ───────────────────
    async rangkum() {
        this._syncTranscript();
        const text = this.transcript.trim() || this.el.transcript?.value.trim() || '';
        if (!text) {
            this._status('⚠️ Tidak ada transkrip untuk dirangkum', 'warning');
            return;
        }
        this.transcript = text;

        this._processing(true);
        this._status('📝 AI sedang membuat rangkuman...', 'processing');

        try {
            const res = await fetch(this.apiUrl, {
                method: 'POST',
                headers: this._csrfHeaders({ 'Content-Type': 'application/json' }),
                credentials: 'same-origin',
                body: JSON.stringify({ transcript: text, action: 'rangkum', csrf_token: this._getCsrfToken() })
            });
            const data = await res.json();
            if (!data.success) throw new Error(data.error || 'Gagal membuat rangkuman');

            if (this.el.target) {
                this.el.target.value = data.result;
                this.el.target.dispatchEvent(new Event('input', { bubbles: true }));
                this.el.target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            const tk = data.usage?.totalTokenCount || 0;
            this._status('✅ Rangkuman selesai! (' + tk + ' token) — Silakan cek di bawah', 'success');
        } catch (err) {
            console.error('Rangkum error:', err);
            this._status('❌ Gagal: ' + err.message, 'error', true);
        }
        this._processing(false);
        this._refreshBtn();
    }

    // ─── NOTULEN (Buat Notulen Lengkap) ──────────────
    async summarize() {
        this._syncTranscript();
        const text = this.transcript.trim() || this.el.transcript?.value.trim() || '';
        if (!text) {
            this._status('⚠️ Tidak ada transkrip untuk dirangkum', 'warning');
            return;
        }
        this.transcript = text;

        this._processing(true);
        this._status('🤖 AI sedang merangkum transkrip...', 'processing');

        try {
            const res = await fetch(this.apiUrl, {
                method: 'POST',
                headers: this._csrfHeaders({ 'Content-Type': 'application/json' }),
                credentials: 'same-origin',
                body: JSON.stringify({ transcript: text, action: 'summarize', csrf_token: this._getCsrfToken() })
            });
            const data = await res.json();
            if (!data.success) throw new Error(data.error || 'Gagal merangkum');

            if (this.el.target) {
                this.el.target.value = data.result;
                this.el.target.dispatchEvent(new Event('input', { bubbles: true }));
                this.el.target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            const tk = data.usage?.totalTokenCount || 0;
            this._status('✅ Notulen berhasil dibuat! (' + tk + ' token) — Silakan cek & edit di bawah', 'success');
        } catch (err) {
            let msg = err.message;
            if (msg.includes('API Key')) {
                msg += ' <a href="' + ((window.APP_BASE || '') + '/pages/settings/gemini.php') + '" target="_blank" style="color:#3b82f6;text-decoration:underline;">Buka Pengaturan →</a>';
            }
            this._status('❌ ' + msg, 'error');
        }
        this._processing(false);
        this._refreshBtn();
    }

    // ─── NOTULEN (Buat Notulen Lengkap via API) ──
    async notulen() {
        this._syncTranscript();
        const text = this.transcript.trim() || this.el.transcript?.value.trim() || '';
        if (!text) {
            this._status('⚠️ Tidak ada transkrip untuk dibuat notulennya', 'warning');
            return;
        }
        this.transcript = text;

        this._processing(true);
        this._status('🤖 AI sedang membuat notulen lengkap...', 'processing');

        try {
            const res = await fetch(this.apiUrl, {
                method: 'POST',
                headers: this._csrfHeaders({ 'Content-Type': 'application/json' }),
                credentials: 'same-origin',
                body: JSON.stringify({ transcript: text, action: 'summarize', csrf_token: this._getCsrfToken() })
            });
            const data = await res.json();
            if (!data.success) throw new Error(data.error || 'Gagal membuat notulen');

            if (this.el.target) {
                this.el.target.value = data.result;
                this.el.target.dispatchEvent(new Event('input', { bubbles: true }));
                this.el.target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            this._status('✅ Notulen lengkap berhasil dibuat! Silakan cek & edit di bawah', 'success');
        } catch (err) {
            console.error('Notulen error:', err);
            this._status('❌ Gagal: ' + err.message, 'error', true);
        }
        this._processing(false);
        this._refreshBtn();
    }

    // ─── RESET ──────────────────────────────────────────
    reset() {
        this.recording = false;
        this.transcript = '';
        if (this.recognition) try { this.recognition.stop(); } catch(e){}
        this._stopClock();
        clearTimeout(this.restartTimer);
        if (this.el.transcript) this.el.transcript.value = '';
        if (this.el.wordCount) this.el.wordCount.textContent = '0 kata';
        this._clearFile();
        this._refreshBtn();
        this._status('✅ Siap — Rekam, paste teks, atau upload audio', 'idle');
    }

    // ─── HELPERS ────────────────────────────────────────
    _checkSummarizeBtn() {
        const has = (this.transcript.trim().length > 0) ||
                    (this.el.transcript?.value.trim().length > 0);
        const blocked = this.recording;

        if (this.el.btnSummarize) {
            this.el.btnSummarize.disabled = !has || blocked;
            this.el.btnSummarize.style.opacity = (!has || blocked) ? '0.5' : '1';
        }
        if (this.el.btnNotulen) {
            this.el.btnNotulen.disabled = !has || blocked;
            this.el.btnNotulen.style.opacity = (!has || blocked) ? '0.5' : '1';
        }
    }

    _refreshBtn() {
        this._checkSummarizeBtn();
        // Record button
        if (this.el.btnRecord) {
            if (this.canRecord) {
                this.el.btnRecord.disabled = this.recording;
                this.el.btnRecord.style.opacity = this.recording ? '0.5' : '1';
                this.el.btnRecord.innerHTML = this.recording
                    ? '<i class="bi bi-mic-fill me-1"></i> Merekam...'
                    : '<i class="bi bi-mic-fill me-1"></i> Mulai Rekam';
                this.el.btnRecord.style.background = this.recording ? '#dc2626' : '#ef4444';
            } else {
                this._disable(this.el.btnRecord);
            }
        }
        // Stop button
        if (this.el.btnStop) {
            if (this.canRecord) {
                this.el.btnStop.disabled = !this.recording;
                this.el.btnStop.style.opacity = this.recording ? '1' : '0.5';
            } else {
                this._disable(this.el.btnStop);
            }
        }
        // Panel color
        if (this.el.panel) {
            this.el.panel.className = this.el.panel.className.replace(/voice-\w+/g, '');
            this.el.panel.classList.add(this.recording ? 'voice-recording' : 'voice-idle');
        }
    }

    _processing(on) {
        if (this.el.btnSummarize) {
            this.el.btnSummarize.dataset.processing = on ? '1' : '0';
            this.el.btnSummarize.disabled = on;
            this.el.btnSummarize.style.opacity = on ? '0.5' : '1';
        }
        if (this.el.btnNotulen) {
            this.el.btnNotulen.dataset.processing = on ? '1' : '0';
            this.el.btnNotulen.disabled = on;
            this.el.btnNotulen.style.opacity = on ? '0.5' : '1';
        }
        if (on && this.el.btnRecord) { this.el.btnRecord.disabled = true; this.el.btnRecord.style.opacity = '0.5'; }
        if (on && this.el.btnUpload) { this.el.btnUpload.disabled = true; this.el.btnUpload.style.opacity = '0.5'; }
    }

    _status(msg, type, allowHtml = false) {
        if (!this.el.status) return;
        if (allowHtml) {
            this.el.status.innerHTML = msg;
        } else {
            this.el.status.textContent = msg;
        }
        this.el.status.className = 'voice-status voice-status-' + type;
    }

    _startClock() {
        this._stopClock();
        this.timer = setInterval(() => {
            if (this.el.timer) this.el.timer.textContent = this._elapsed();
        }, 1000);
    }

    _stopClock() {
        clearInterval(this.timer);
        this.timer = null;
    }

    _elapsed() {
        const s = Math.floor((Date.now() - this.startTime) / 1000);
        return String(Math.floor(s/60)).padStart(2,'0') + ':' + String(s%60).padStart(2,'0');
    }

    _bind(el, fn) { if (el) el.addEventListener('click', fn); }
    _enable(el)  { if (el) { el.disabled = false; el.style.opacity = '1'; } }
    _disable(el) { if (el) { el.disabled = true;  el.style.opacity = '0.4'; } }
}

// ─── AUTO-INIT ────────────────────────────────────────
function initVoiceNote() {
    if (document.getElementById('voiceNotePanel') && !window.voiceNote) {
        window.voiceNote = new VoiceNote();
        console.log('✅ VoiceNote ready');
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initVoiceNote);
} else {
    initVoiceNote();
}
