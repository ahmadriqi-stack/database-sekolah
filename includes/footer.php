        </main>
        </div>

        <!-- Footer -->
        <footer style="background: #f8fafc; border-top: 1px solid #e2e8f0;">
            <div class="container-fluid">
                <small class="text-muted">
                    &copy; <?= date('Y') ?> <strong>SMPIT SALSABILA</strong>
                </small>
            </div>
        </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
    <script>window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;</script>
    <script>window.APP_BASE = <?= json_encode(rtrim(base_url(''), '/')) ?>;</script>
    <script src="<?= base_url('/assets/js/app.js') ?>"></script>
    <script src="<?= base_url('/assets/js/pages.js') ?>"></script>
    <script src="<?= base_url('/assets/js/toast.js') ?>"></script>
    <script src="<?= base_url('/assets/js/csp-bootstrap.js') ?>"></script>

    <!-- Jam & Sholat di Navbar -->
    <script>
    (function(){
        function calcPrayerTimes(lat,lng){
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

        var navPT=null, navLat=-7.35, navLng=112.75;

        // Coba ambil lokasi dari GPS
        if(navigator.geolocation){
            navigator.geolocation.getCurrentPosition(function(p){
                navLat=p.coords.latitude;navLng=p.coords.longitude;
                navPT=calcPrayerTimes(navLat,navLng);
            },function(){navPT=calcPrayerTimes(navLat,navLng);},{timeout:8000,maximumAge:600000});
        } else {navPT=calcPrayerTimes(navLat,navLng);}

        // Jika GPS lambat, pakai default dulu
        setTimeout(function(){if(!navPT) navPT=calcPrayerTimes(navLat,navLng);},2000);

        function updateNavClock(){
            var now=new Date();
            var h=now.getHours(),m=now.getMinutes(),s=now.getSeconds();
            var h12=h%12||12;
            var ampm=h>=12?'PM':'AM';
            var el=document.getElementById('navClock');
            if(el) el.textContent=String(h12).padStart(2,'0')+':'+String(m).padStart(2,'0')+':'+String(s).padStart(2,'0')+' '+ampm;

            if(navPT){
                var ct=String(h).padStart(2,'0')+':'+String(m).padStart(2,'0');
                var pNames=['Subuh','Dzuhur','Ashar','Maghrib','Isya'];
                var nextN='Subuh',nextT=navPT.Subuh;
                for(var i=0;i<pNames.length;i++){if(ct<navPT[pNames[i]]){nextN=pNames[i];nextT=navPT[pNames[i]];break;}}
                var np=document.getElementById('navNextPrayer');
                var nt=document.getElementById('navNextTime');
                if(np) np.textContent=nextN;
                if(nt) nt.textContent=nextT;
            }
        }
        updateNavClock();
        setInterval(updateNavClock,1000);
    })();
    </script>
</body>
</html>
