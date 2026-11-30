<?php
/**
 * Shared CSS + animated background untuk modul Kesiswaan.
 * Tema terang: teks hitam, backdrop pastel bergerak, animasi bubble naik.
 */
?>
<style>
/* ── Page wrapper: backdrop terang + wash bergerak ── */
.ks-page {
    --g1: #0f766e; --g2: #115e59; --g3: #134e4a;
    position: relative; min-height: calc(100vh - 80px);
    padding: 1.5rem; border-radius: 24px; overflow: hidden;
    background: transparent;
    color: #111111;
    isolation: isolate;
}

/* Layer 1 — backdrop pastel terang, bergerak lambat */
.ks-page::before {
    content: ''; position: absolute; inset: -30%;
    z-index: 0; pointer-events: none;
    background-color: #f6f8fc;
    background-image:
        radial-gradient(38% 42% at 22% 28%, rgba(16,185,129,.20) 0%, transparent 65%),
        radial-gradient(42% 40% at 78% 18%, rgba(59,130,246,.16) 0%, transparent 65%),
        radial-gradient(45% 45% at 65% 78%, rgba(168,85,247,.14) 0%, transparent 65%),
        radial-gradient(30% 34% at 30% 82%, rgba(250,204,21,.14) 0%, transparent 70%),
        radial-gradient(28% 30% at 88% 60%, rgba(244,114,182,.12) 0%, transparent 70%);
    filter: blur(40px) saturate(1.15);
    opacity: 1;
    animation: ksWash 30s ease-in-out infinite alternate;
}
@keyframes ksWash {
    0%   { transform: translate(0,0) rotate(0deg) scale(1); }
    33%  { transform: translate(3%,-4%) rotate(3deg) scale(1.05); }
    66%  { transform: translate(-4%,3%) rotate(-2deg) scale(1.03); }
    100% { transform: translate(2%,4%) rotate(4deg) scale(1.08); }
}

/* Layer 2 — shimmer halus menyapu */
.ks-page::after {
    content: ''; position: absolute; inset: -10%;
    z-index: 0; pointer-events: none;
    background: linear-gradient(115deg, transparent 35%, rgba(255,255,255,.5) 50%, transparent 65%);
    background-size: 280% 280%;
    animation: ksSweep 11s linear infinite;
}
@keyframes ksSweep {
    0%   { background-position: -40% 50%; }
    100% { background-position: 140% 50%; }
}
.ks-page > * { position: relative; z-index: 1; }

/* ── Animasi bubble (di-inject JS) ── */
.ks-bubbles {
    position: absolute; inset: 0;
    z-index: 0; overflow: hidden; pointer-events: none;
}
.ks-bubble {
    position: absolute; left: var(--x); bottom: -12vh;
    width: var(--s); height: var(--s); border-radius: 50%;
    opacity: 0; will-change: transform, opacity;
    background: radial-gradient(circle at 30% 28%, rgba(255,255,255,.95) 0%, var(--bc) 58%, var(--bc2) 100%);
    border: 1px solid rgba(255,255,255,.85);
    box-shadow: 0 6px 18px rgba(15,23,42,.10), inset 0 -6px 14px rgba(255,255,255,.55);
    animation: ksBubbleRise var(--dur) linear var(--delay) infinite;
}
.ks-bubble::after {
    content: ''; position: absolute; top: 18%; left: 22%;
    width: 26%; height: 18%; border-radius: 50%;
    background: rgba(255,255,255,.85); filter: blur(1px);
    transform: rotate(-25deg);
}
@keyframes ksBubbleRise {
    0%   { transform: translateY(0) translateX(0) scale(.85); opacity: 0; }
    8%   { opacity: var(--op, .85); }
    25%  { transform: translateY(-30vh) translateX(var(--sway)) scale(.95); }
    50%  { transform: translateY(-58vh) translateX(calc(var(--sway) * -1)) scale(1); }
    75%  { transform: translateY(-88vh) translateX(var(--sway)) scale(1.02); }
    93%  { opacity: var(--op, .85); }
    100% { transform: translateY(-125vh) translateX(calc(var(--sway) * -.5)) scale(1.05); opacity: 0; }
}

/* ── Glass panel — putih transparan, teks hitam ── */
.ks-glass {
    background: rgba(255,255,255,.62);
    backdrop-filter: blur(16px) saturate(1.15); -webkit-backdrop-filter: blur(16px) saturate(1.15);
    border: 1px solid rgba(15,23,42,.08);
    border-radius: 18px;
    box-shadow: 0 8px 32px rgba(15,23,42,.08), inset 0 1px 0 rgba(255,255,255,.8);
    color: #111111;
}
.ks-glass .card-header {
    background: rgba(255,255,255,.72);
    border-bottom: 1px solid rgba(15,23,42,.08);
    color: #111111; font-weight: 700; font-size: .85rem;
    border-radius: 18px 18px 0 0 !important;
}
.ks-glass .card-body { color: #111111; }

/* ── Form controls ── */
.ks-glass .form-control, .ks-glass .form-select {
    background: rgba(255,255,255,.88);
    border: 1px solid rgba(15,23,42,.15);
    color: #111111;
}
.ks-glass .form-control::placeholder { color: #94a3b8; }
.ks-glass .form-control:focus, .ks-glass .form-select:focus {
    background: #ffffff;
    border-color: rgba(15,23,42,.4);
    box-shadow: 0 0 0 3px rgba(15,23,42,.08);
    color: #111111;
}
.ks-glass .form-select option { background: #ffffff; color: #111111; }
.ks-glass .form-label { color: #333333; }
.ks-glass .form-check-input {
    background: rgba(255,255,255,.9);
    border: 1px solid rgba(15,23,42,.3);
}
.ks-glass .form-check-input:checked { background: #0f172a; border-color: #0f172a; }
.ks-glass .form-check-label { color: #111111; }

/* ── Table ── */
.ks-glass .table { color: #111111; }
.ks-glass .table thead th {
    color: #334155;
    font-size: .72rem; text-transform: uppercase;
    letter-spacing: .6px; font-weight: 700;
    border-bottom: 1px solid rgba(15,23,42,.12);
    background: transparent;
}
.ks-glass .table tbody td {
    border-bottom: 1px solid rgba(15,23,42,.07);
    color: #111111; font-size: .82rem;
}
.ks-glass .table-hover tbody tr:hover { background: rgba(15,23,42,.05); }
.ks-glass .table .text-muted { color: #64748b !important; }

/* ── Hero ── */
.ks-hero-glass {
    background: rgba(255,255,255,.66);
    backdrop-filter: blur(18px) saturate(1.2); -webkit-backdrop-filter: blur(18px) saturate(1.2);
    border: 1px solid rgba(15,23,42,.08);
    border-radius: 20px; padding: 1.6rem 2rem; color: #111111;
    margin-bottom: 1.4rem;
    box-shadow: 0 8px 32px rgba(15,23,42,.08), inset 0 1px 0 rgba(255,255,255,.8);
}
.ks-hero-glass h4 {
    font-size: 1.25rem; font-weight: 800; margin-bottom: .25rem;
    color: #111111;
}
.ks-hero-glass p {
    font-size: .82rem; margin-bottom: 0;
    color: #475569;
}

/* ── Stat cards ── */
.ks-stat-glass {
    background: rgba(255,255,255,.68);
    backdrop-filter: blur(14px) saturate(1.15); -webkit-backdrop-filter: blur(14px) saturate(1.15);
    border: 1px solid rgba(15,23,42,.08);
    border-radius: 16px; padding: 1rem 1.1rem; color: #111111;
    transition: all .3s ease;
    box-shadow: 0 4px 16px rgba(15,23,42,.07), inset 0 1px 0 rgba(255,255,255,.8);
}
.ks-stat-glass:hover {
    background: rgba(255,255,255,.85);
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(15,23,42,.12), inset 0 1px 0 #ffffff;
}
.ks-stat-glass .stat-icon {
    width: 44px; height: 44px; border-radius: 13px; display: flex;
    align-items: center; justify-content: center; font-size: 1.15rem;
    background: rgba(15,23,42,.06);
}
.ks-stat-glass .stat-value {
    font-size: 1.5rem; font-weight: 800; line-height: 1;
    color: #111111;
}
.ks-stat-glass .stat-label {
    font-size: .7rem; color: #475569; font-weight: 600;
    margin-top: .25rem;
}

/* ── Nav cards ── */
.ks-nav-glass {
    border-radius: 18px; overflow: hidden; text-decoration: none;
    background: rgba(255,255,255,.62);
    backdrop-filter: blur(14px) saturate(1.15); -webkit-backdrop-filter: blur(14px) saturate(1.15);
    border: 1px solid rgba(15,23,42,.08);
    transition: all .35s cubic-bezier(.175,.885,.32,1.275);
    display: block; color: #111111;
    box-shadow: 0 4px 16px rgba(15,23,42,.07), inset 0 1px 0 rgba(255,255,255,.8);
}
.ks-nav-glass:hover {
    transform: translateY(-8px) scale(1.03);
    background: rgba(255,255,255,.88);
    border-color: rgba(15,23,42,.14);
    box-shadow: 0 20px 48px rgba(15,23,42,.14), inset 0 1px 0 #ffffff;
    text-decoration: none; color: #111111;
}
.ks-nav-glass .ks-nav-icon {
    width: 56px; height: 56px; border-radius: 16px; margin: 0 auto .8rem;
    display: flex; align-items: center; justify-content: center;
    font-size: 1.5rem; background: rgba(15,23,42,.06);
    transition: transform .3s ease, background .3s ease;
}
.ks-nav-glass:hover .ks-nav-icon {
    transform: scale(1.12) rotate(-5deg);
    background: rgba(15,23,42,.1);
}
.ks-nav-glass h6 {
    font-weight: 700; margin-bottom: .2rem; font-size: .92rem;
    color: #111111;
}
.ks-nav-glass p {
    font-size: .72rem; margin-bottom: 0;
    color: #475569;
}

/* ── Section label ── */
.ks-section-label {
    color: #334155; font-size: .82rem; font-weight: 700;
    text-transform: uppercase; letter-spacing: .8px; margin-bottom: .8rem;
}

/* ── Info cards ── */
.ks-info-glass {
    background: rgba(255,255,255,.68);
    backdrop-filter: blur(14px) saturate(1.15); -webkit-backdrop-filter: blur(14px) saturate(1.15);
    border: 1px solid rgba(15,23,42,.08);
    border-radius: 16px; padding: 1.2rem; color: #111111;
    margin-bottom: 1rem;
    box-shadow: 0 4px 16px rgba(15,23,42,.07), inset 0 1px 0 rgba(255,255,255,.8);
}
.ks-info-glass .info-title {
    font-size: .74rem; text-transform: uppercase; letter-spacing: .6px;
    color: #475569; font-weight: 700; margin-bottom: .5rem;
}
.ks-info-glass .info-value {
    font-size: 2.2rem; font-weight: 800; line-height: 1;
    color: #111111;
}
.ks-info-glass .info-sub {
    font-size: .74rem; color: #64748b; margin-top: .3rem;
}

/* ── Buttons ── */
.ks-page .btn-primary {
    background: #111111;
    border: 1px solid #111111;
    color: #ffffff; font-weight: 700;
}
.ks-page .btn-primary:hover {
    background: #333333;
    border-color: #333333;
    transform: translateY(-1px); color: #ffffff;
}
.ks-page .btn-danger {
    background: #dc2626;
    border: 1px solid #dc2626;
    color: #ffffff; font-weight: 700;
}
.ks-page .btn-danger:hover {
    background: #b91c1c;
    transform: translateY(-1px); color: #ffffff;
}
.ks-page .btn-outline-secondary {
    background: rgba(255,255,255,.6);
    border: 1px solid rgba(15,23,42,.25);
    color: #333333;
}
.ks-page .btn-outline-secondary:hover {
    background: #ffffff;
    border-color: rgba(15,23,42,.45);
    color: #111111;
}

/* ── Progress ── */
.ks-glass .progress { background: rgba(15,23,42,.08); border-radius: 99px; height: 8px; }
.ks-glass .progress-bar { background: linear-gradient(90deg, #0d9488, #34d399); border-radius: 99px; }

/* ── List items ── */
.ks-glass .list-group-item {
    background: rgba(255,255,255,.55);
    border-color: rgba(15,23,42,.08);
    color: #111111;
}
</style>
<script <?= csp_nonce_attr() ?>>
(function () {
    var PALETTE = [
        ['rgba(45,212,191,.55)', 'rgba(45,212,191,.25)'],
        ['rgba(96,165,250,.55)', 'rgba(96,165,250,.25)'],
        ['rgba(167,139,250,.50)', 'rgba(167,139,250,.22)'],
        ['rgba(250,204,21,.50)', 'rgba(250,204,21,.22)'],
        ['rgba(244,114,182,.48)', 'rgba(244,114,182,.20)'],
        ['rgba(251,146,60,.48)', 'rgba(251,146,60,.20)'],
        ['rgba(148,163,184,.45)', 'rgba(148,163,184,.18)']
    ];
    function spawnBubbles() {
        var pages = document.querySelectorAll('.ks-page');
        for (var p = 0; p < pages.length; p++) {
            var pg = pages[p];
            if (pg.querySelector('.ks-bubbles')) continue;
            var wrap = document.createElement('div');
            wrap.className = 'ks-bubbles';
            wrap.setAttribute('aria-hidden', 'true');
            var n = 16;
            for (var i = 0; i < n; i++) {
                var b = document.createElement('span');
                b.className = 'ks-bubble';
                var size = 12 + Math.random() * 56;
                var c = PALETTE[i % PALETTE.length];
                b.style.setProperty('--x', (Math.random() * 98).toFixed(2) + '%');
                b.style.setProperty('--s', size.toFixed(0) + 'px');
                b.style.setProperty('--dur', (9 + Math.random() * 12).toFixed(1) + 's');
                b.style.setProperty('--delay', (-Math.random() * 18).toFixed(1) + 's');
                b.style.setProperty('--sway', ((Math.random() * 60) - 30).toFixed(0) + 'px');
                b.style.setProperty('--op', (0.5 + Math.random() * 0.4).toFixed(2));
                b.style.setProperty('--bc', c[0]);
                b.style.setProperty('--bc2', c[1]);
                wrap.appendChild(b);
            }
            pg.appendChild(wrap);
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', spawnBubbles);
    } else {
        spawnBubbles();
    }
})();
</script>
