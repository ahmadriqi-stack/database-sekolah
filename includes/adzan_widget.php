<?php
require_once __DIR__ . '/prayer_times.php';

$lokasi = $conn->query("SELECT nama_sekolah, alamat FROM sekolah LIMIT 1")->fetch_assoc();
$schoolName = $lokasi['nama_sekolah'] ?? 'SMPIT Salsabila';

$adzSettings = $conn->query("SELECT * FROM adzan_settings LIMIT 1")->fetch_assoc();
$defaultLat = $adzSettings['latitude'] ?? -7.35;
$defaultLng = $adzSettings['longitude'] ?? 112.75;

$pt = new PrayerTimes($defaultLat, $defaultLng, 7);
$times = $pt->getTimes();
$now = date('H:i');

$prayers = [
    ['name' => 'Subuh',  'time' => $times['subuh'],  'color' => '#8b5cf6'],
    ['name' => 'Dzuhur', 'time' => $times['dzuhur'], 'color' => '#ef4444'],
    ['name' => 'Ashar',  'time' => $times['ashar'],  'color' => '#f97316'],
    ['name' => 'Maghrib','time' => $times['maghrib'],'color' => '#dc2626'],
    ['name' => 'Isya',   'time' => $times['isya'],   'color' => '#1e40af'],
];

$nextPrayer = null;
foreach ($prayers as $p) {
    if ($now < $p['time']) { $nextPrayer = $p; break; }
}
if (!$nextPrayer) $nextPrayer = $prayers[0];
?>

<!-- Audio Adhan Makkah -->
<audio id="adzanAudioSrc" preload="auto">
    <source src="https://www.soundhelix.com/examples/mp3/SoundHelix-Song-1.mp3" type="audio/mpeg">
</audio>

<!-- Modal Adhan -->
<div class="modal fade" id="adzanModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" style="border-radius:20px; overflow:hidden; box-shadow:0 20px 60px rgba(0,0,0,0.3);">
            <div class="modal-body text-center p-5" style="background:linear-gradient(135deg,#1e1b4b,#312e81,#4338ca); color:#fff;">
                <div style="font-size:4rem; animation:iconPulse 1.5s ease-in-out infinite;"><i class="bi bi-mosque-fill"></i></div>
                <h2 style="font-family:Georgia,serif; margin-bottom:5px;">أَللَّهُ أَكْبَرُ</h2>
                <h3 style="font-family:Georgia,serif; font-weight:normal; opacity:0.9;">Allahu Akbar</h3>
                <hr style="border-color:rgba(255,255,255,0.3); margin:15px auto; width:60%;">
                <h4 id="adzanPrayerName" style="color:#c4b5fd;">Sholat <span id="adzanNameText">Dzuhur</span></h4>
                <p class="mb-1" style="color:#a5b4fc;" id="adzanTimeText">12:00</p>
                <p class="mb-3" style="color:#818cf8; font-size:0.9rem;"><?= e($schoolName) ?></p>
                <div class="mb-3">
                    <small style="color:#94a3b8;">Otomatis tutup dalam</small><br>
                    <span class="badge" style="background:rgba(255,255,255,0.15); color:#fff; font-size:1rem; padding:8px 20px;" id="adzanCountdown">60</span>
                    <small style="color:#94a3b8;">detik</small>
                </div>
                <p style="font-family:Georgia,serif; font-size:1.1rem; color:#c4b5fd; margin-bottom:20px;">بِسْمِ اللَّهِ الرَّحْمَنِ الرَّحِيمِ</p>
                <div class="d-flex justify-content-center gap-3">
                    <button class="btn btn-lg px-4" style="background:rgba(255,255,255,0.15); color:#fff; border:1px solid rgba(255,255,255,0.3); border-radius:12px;" data-fn="stopAdzan">
                        <i class="bi bi-stop-circle-fill me-2"></i>Hentikan
                    </button>
                    <button class="btn btn-lg px-4" style="background:rgba(255,255,255,0.25); color:#fff; border:1px solid rgba(255,255,255,0.4); border-radius:12px;" data-fn="snoozeAdzan">
                        <i class="bi bi-alarm-fill me-2"></i>Tunda 5 Menit
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const prayerTimes = <?= json_encode(array_combine(array_column($prayers,'name'), array_column($prayers,'time'))) ?>;
const serverDate = '<?= date('Y-m-d') ?>';
let adhanPlaying = false, adzanCountdownInterval = null, adzanAutoCloseTimeout = null;

// === Geolocation ===
let currentLat = <?= floatval($defaultLat) ?>, currentLng = <?= floatval($defaultLng) ?>;
if(navigator.geolocation){
    navigator.geolocation.getCurrentPosition(
        p=>{currentLat=p.coords.latitude;currentLng=p.coords.longitude;
            var t=calcPrayerTimesForLocation(currentLat,currentLng);
            Object.assign(prayerTimes,t);
            localStorage.setItem('adzan_times',JSON.stringify(t));
            localStorage.setItem('adzan_date',serverDate);
        },
        ()=>{var s=localStorage.getItem('adzan_times');if(s&&localStorage.getItem('adzan_date')===serverDate)Object.assign(prayerTimes,JSON.parse(s));},
        {timeout:8000,maximumAge:600000}
    );
}

function calcPrayerTimesForLocation(lat,lng){
    function dtr(d){return d*Math.PI/180}function rtd(r){return r*180/Math.PI}
    function fixAngle(a){a-=360*Math.floor(a/360);return a<0?a+360:a}
    function fixHour(h){h-=24*Math.floor(h/24);return h<0?h+24:h}
    function julianDate(y,m,d){if(m<=2){y--;m+=12}const A=Math.floor(y/100);return Math.floor(365.25*(y+4716))+Math.floor(30.6001*(m+1))+d+2-A+Math.floor(A/4)-1524.5}
    const jd=julianDate(new Date().getFullYear(),new Date().getMonth()+1,new Date().getDate());
    const D=jd-2451545.0,g=fixAngle(357.529+0.98560028*D),q=fixAngle(280.459+0.98564736*D);
    const L=fixAngle(q+1.915*Math.sin(dtr(g))+0.020*Math.sin(dtr(2*g)));
    const e=23.439-0.00000036*D,dec=Math.asin(Math.sin(dtr(e))*Math.sin(dtr(L)))*180/Math.PI;
    const eqt=229.18*(0.000075+0.001868*Math.cos(dtr(357.529))-0.032077*Math.sin(dtr(357.529)))/60;
    const mid=fixHour(12-eqt+7-lng/15);
    function ha(a){return rtd(Math.acos((-Math.sin(dtr(a))-Math.sin(dtr(lat))*Math.sin(dtr(dec)))/(Math.cos(dtr(lat))*Math.cos(dtr(dec)))))}
    const fmt=h=>String(Math.floor(h)).padStart(2,'0')+':'+String(Math.round((h-Math.floor(h))*60)).padStart(2,'0');
    return{Subuh:fmt(mid-ha(20.77)/15),Dzuhur:fmt(mid+2/60),Ashar:fmt(mid+rtd(Math.acos((Math.sin(rtd(Math.atan(1+Math.abs(Math.tan(dtr(lat)-dtr(dec))))))-Math.sin(dtr(lat))*Math.sin(dtr(dec)))/(Math.cos(dtr(lat))*Math.cos(dtr(dec)))))/15),Maghrib:fmt(mid+ha(0.833)/15+1/60),Isya:fmt(mid+ha(18)/15)};
}

// === Suara Adhan dari audio file ===
function playAdhanSound(){
    var audio = document.getElementById('adzanAudioSrc');
    audio.currentTime = 0;
    audio.volume = 0.8;
    audio.play().catch(function(e){
        console.log('Adhan autoplay blocked, need user interaction first');
    });
    adhanPlaying = true;
}

function stopAdhanSound(){
    var audio = document.getElementById('adzanAudioSrc');
    audio.pause();
    audio.currentTime = 0;
    adhanPlaying = false;
}

function triggerAdhan(p){
    if(localStorage.getItem('adzan_snoozed_'+serverDate)==='true')return;
    var s=parseInt(localStorage.getItem('adzan_snooze_until_'+serverDate)||'0');
    if(s&&Date.now()<s)return;

    document.getElementById('adzanNameText').textContent=p.name;
    document.getElementById('adzanTimeText').textContent=p.time;
    document.getElementById('adzanPrayerName').innerHTML='Sholat '+p.name;

    new bootstrap.Modal(document.getElementById('adzanModal')).show();
    playAdhanSound();

    var c=120;
    document.getElementById('adzanCountdown').textContent=c;
    adzanCountdownInterval=setInterval(function(){
        c--;
        document.getElementById('adzanCountdown').textContent=c;
        if(c<=0){
            clearInterval(adzanCountdownInterval);
            stopAdhanSound();
            bootstrap.Modal.getInstance(document.getElementById('adzanModal'))?.hide();
        }
    },1000);

    adzanAutoCloseTimeout=setTimeout(function(){
        stopAdhanSound();
        bootstrap.Modal.getInstance(document.getElementById('adzanModal'))?.hide();
    },120000);
}

function stopAdzan(){
    stopAdhanSound();
    if(adzanCountdownInterval)clearInterval(adzanCountdownInterval);
    if(adzanAutoCloseTimeout)clearTimeout(adzanAutoCloseTimeout);
    bootstrap.Modal.getInstance(document.getElementById('adzanModal'))?.hide();
    localStorage.setItem('adzan_snoozed_'+serverDate,'true');
}

function snoozeAdzan(){
    stopAdhanSound();
    if(adzanCountdownInterval)clearInterval(adzanCountdownInterval);
    if(adzanAutoCloseTimeout)clearTimeout(adzanAutoCloseTimeout);
    bootstrap.Modal.getInstance(document.getElementById('adzanModal'))?.hide();
    var s=new Date();s.setMinutes(s.getMinutes()+5);
    localStorage.setItem('adzan_snooze_until_'+serverDate,s.getTime().toString());
}

function testAdzan(){
    document.getElementById('adzanNameText').textContent='Test';
    document.getElementById('adzanTimeText').textContent='<?=date('H:i')?>';
    document.getElementById('adzanPrayerName').innerHTML='Test Adhan Makkah';
    new bootstrap.Modal(document.getElementById('adzanModal')).show();
    playAdhanSound();
    var c=30;
    document.getElementById('adzanCountdown').textContent=c;
    adzanCountdownInterval=setInterval(function(){
        c--;
        document.getElementById('adzanCountdown').textContent=c;
        if(c<=0){
            clearInterval(adzanCountdownInterval);
            stopAdhanSound();
            bootstrap.Modal.getInstance(document.getElementById('adzanModal'))?.hide();
        }
    },1000);
}

// === Countdown Timer ===
function updateCountdown(){
    var now=new Date(),ct=String(now.getHours()).padStart(2,'0')+':'+String(now.getMinutes()).padStart(2,'0');
    var pNames=['Subuh','Dzuhur','Ashar','Maghrib','Isya'];
    var nextName='Subuh',nextTime=prayerTimes.Subuh;
    for(var i=0;i<pNames.length;i++){if(ct<prayerTimes[pNames[i]]){nextName=pNames[i];nextTime=prayerTimes[pNames[i]];break;}}
    var[nh,nm]=nextTime.split(':').map(Number),target=new Date(now);target.setHours(nh,nm,0,0);if(target<=now)target.setDate(target.getDate()+1);
    var diff=target-now,h=Math.floor(diff/3600000),m=Math.floor((diff%3600000)/60000),s=Math.floor((diff%60000)/1000);
    document.getElementById('countdownText').textContent=String(h).padStart(2,'0')+':'+String(m).padStart(2,'0')+':'+String(s).padStart(2,'0');
    document.getElementById('nextPrayerName').textContent=nextName;
    if(h===0&&m===0&&s<=10&&s>0){var k='adzan_triggered_'+nextName+'_'+serverDate;if(!localStorage.getItem(k)){localStorage.setItem(k,'true');triggerAdhan({name:nextName,time:nextTime})}}
}
setInterval(updateCountdown,1000);updateCountdown();
</script>
