<?php
/**
 * Prayer Times Calculator - Kementerian Agama RI
 * Standar perhitungan untuk Indonesia
 */
class PrayerTimes {
    private $lat, $lng, $tz;
    private $method = 'kemenag';

    public function __construct($lat = -7.3, $lng = 112.7, $tz = 7) {
        $this->lat = $lat;
        $this->lng = $lng;
        $this->tz = $tz;
    }

    private function dtr($d) { return $d * M_PI / 180; }
    private function rtd($r) { return $r * 180 / M_PI; }
    private function fixAngle($a) { $a -= 360 * floor($a / 360); return $a < 0 ? $a + 360 : $a; }
    private function fixHour($h) { $h -= 24 * floor($h / 24); return $h < 0 ? $h + 24 : $h; }

    private function julianDate($y, $m, $d) {
        if ($m <= 2) { $y--; $m += 12; }
        $A = floor($y / 100);
        $B = 2 - $A + floor($A / 4);
        return floor(365.25 * ($y + 4716)) + floor(30.6001 * ($m + 1)) + $d + $B - 1524.5;
    }

    private function sunPosition($jd) {
        $D = $jd - 2451545.0;
        $g = $this->fixAngle(357.529 + 0.98560028 * $D);
        $q = $this->fixAngle(280.459 + 0.98564736 * $D);
        $L = $this->fixAngle($q + 1.915 * sin($this->dtr($g)) + 0.020 * sin($this->dtr(2 * $g)));
        $e = 23.439 - 0.00000036 * $D;
        $d = $this->rtd(asin(sin($this->dtr($e)) * sin($this->dtr($L))));
        $RA = $this->rtd(atan2(cos($this->dtr($e)) * sin($this->dtr($L)), cos($this->dtr($L)))) / 15;
        $RA = $this->fixHour($RA);
        return ['dec' => $d, 'ra' => $RA];
    }

    private function eqTime($sun) {
        $g = $this->dtr(357.529);
        $Eqt = 229.18 * (0.000075 + 0.001868 * cos($g) - 0.032077 * sin($g) - 0.014615 * cos(2*$g) - 0.040849 * sin(2*$g));
        return $Eqt / 60;
    }

    private function midDay($sun) {
        return $this->fixHour(12 - $this->eqTime($sun) + $this->tz - $this->lng / 15);
    }

    public function getTimes($date = null) {
        if (!$date) $date = getdate();
        $jd = $this->julianDate($date['year'], $date['mon'], $date['mday']);
        $sun = $this->sunPosition($jd);
        $d = $sun['dec'];
        $lat = $this->lat;

        $mid = $this->midDay($sun);

        // Dhuur (zenith 0.833)
        $dhuhr = $mid;

        // Subuh (zenith 20.77)
        $haSubuh = $this->rtd(acos((-sin($this->dtr(20.77)) - sin($this->dtr($lat)) * sin($this->dtr($d))) / (cos($this->dtr($lat)) * cos($this->dtr($d)))));
        $fajr = $this->fixHour($mid - $haSubuh / 15);

        // Sunrise (zenith 0.833)
        $haRise = $this->rtd(acos((-sin($this->dtr(0.833)) - sin($this->dtr($lat)) * sin($this->dtr($d))) / (cos($this->dtr($lat)) * cos($this->dtr($d)))));
        $sunrise = $this->fixHour($mid - $haRise / 15);

        // Maghrib (zenith 0.833 + 1 menit)
        $maghrib = $this->fixHour($mid + $haRise / 15 + 1.0/60);

        // Ashar (Shafi'i)
        $asrHA = $this->rtd(acos((sin($this->rtd(atan(1 + tan(abs($this->dtr($lat) - $this->dtr($d)))))) - sin($this->dtr($lat)) * sin($this->dtr($d))) / (cos($this->dtr($lat)) * cos($this->dtr($d)))));
        $asr = $this->fixHour($mid + $asrHA / 15);

        // Isya (zenith 18)
        $haIsya = $this->rtd(acos((-sin($this->dtr(18)) - sin($this->dtr($lat)) * sin($this->dtr($d))) / (cos($this->dtr($lat)) * cos($this->dtr($d)))));
        $isha = $this->fixHour($mid + $haIsya / 15);

        $fmt = function($h) { return sprintf('%02d:%02d', floor($h), ($h - floor($h)) * 60); };

        return [
            'imsak'  => $fmt($fajr - 10.0/60),
            'subuh'  => $fmt($fajr),
            'terbit' => $fmt($sunrise),
            'dzuhur' => $fmt($dhuhr + 2.0/60),
            'ashar'  => $fmt($asr),
            'maghrib'=> $fmt($maghrib),
            'isya'   => $fmt($isha),
        ];
    }
}
