<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('ak_config')) {
    $ak_bild_ort = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $ak_bild_ort . '/ak_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('ak_schaubild')) {

/** Verlauf der letzten 24 Stunden: Liste von array(Zeit, Ladestand, Leistung); fehlende Werte sind null. */
function ak_schaubild_verlauf($nr)
{
    $aus = array();
    $ab = time() - 86400;
    foreach (array(date('Ymd', $ab), date('Ymd')) as $tag) {
        $f = ak_paths()['datadir'] . '/verlauf/anlage' . (int) $nr . '_' . $tag . '.csv';
        foreach (is_file($f) ? (@file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: array()) : array() as $z) {
            $c = explode(';', $z);
            if (count($c) < 2 || !is_numeric($c[0]) || (int) $c[0] < $ab) { continue; }
            $aus[] = array((int) $c[0], is_numeric($c[1]) ? (float) $c[1] : null, isset($c[2]) && is_numeric($c[2]) ? (float) $c[2] : null);
        }
    }
    return $aus;
}

function ak_schaubild_zustand($batp)
{
    if ($batp === null) { return ''; }
    if (abs($batp) <= 20) { return ak_t('BILD.RUHT'); }
    return sprintf(ak_t($batp > 0 ? 'BILD.LAEDT' : 'BILD.ENTLAEDT'), schaubild_zahl(abs($batp), 0, ak_schaubild_linie()));
}

function ak_schaubild_adresse(array $w, array $c)
{
    return trim((string) $c['aktionstoken']) === '' ? '' : str_replace('%7Bw%7D', '{w}', ak_adresse($w + array('von' => 'loxone')));
}

/** Die zulaessigen Entladegrenzen des Speichers, an den der Dienst die Befehle dieser Anlage gibt. */
function ak_schaubild_stufen(array $a)
{
    $s = array();
    foreach (ak_geraete() as $sn => $g) {
        if (isset($g['typ'], $g['site_id'], $a['site_id']) && $g['typ'] === 'solarbank' && (string) $g['site_id'] === (string) $a['site_id']) { $s[(string) $sn] = isset($g['cutoff_stufen']) && is_array($g['cutoff_stufen']) ? $g['cutoff_stufen'] : array(); }
    }
    ksort($s);
    $s = $s ? array_map('intval', reset($s)) : array();
    sort($s);
    return $s;
}

function ak_schaubild()
{
    $c = ak_config(false);
    $lox = ak_loxone();
    $anlagen = ak_anlagen();
    $stand = isset($lox['ts']) && (int) $lox['ts'] > 0 ? (int) $lox['ts'] : null;
    $alt_ab = ak_ok_grenze($c);
    $ok = !empty($lox['ok']) && $stand !== null && time() - $stand <= $alt_ab;
    $zahl = function ($w, $k) { return isset($w[$k]) && is_numeric($w[$k]) ? $w[$k] + 0 : null; };
    $L = ak_schaubild_linie();
    $summe = array('pv' => null, 'ausgang' => null, 'haus' => null, 'netz' => null, 'batp' => null);
    $ringe = array();
    $soc = array();
    $watt = array();
    $karten = array();
    $regler = array();
    foreach ($anlagen as $nr => $a) {
        $nr = (int) $nr;
        $name = isset($a['name']) && (string) $a['name'] !== '' ? (string) $a['name'] : sprintf(ak_t('BILD.ANLAGE'), $nr);
        $batp = $zahl($a, 'batp');
        $s = $zahl($a, 'soc');
        $res = $zahl($a, 'reserve');
        $bezug = $zahl($a, 'netzbezug');
        $ein = $zahl($a, 'netzeinspeisung');
        $w = array('pv' => $zahl($a, 'pv'), 'ausgang' => $zahl($a, 'ausgang'), 'haus' => $zahl($a, 'haus'), 'batp' => $batp, 'netz' => $bezug === null && $ein === null ? null : (float) $bezug - (float) $ein);
        foreach ($w as $k => $v) { if ($v !== null) { $summe[$k] = (float) $summe[$k] + $v; } }
        $ringe[] = array('name' => $name, 'wert' => $s, 'einheit' => '%', 'min' => 0, 'max' => 100, 'unter' => ak_schaubild_zustand($batp),
            'art' => $s === null || !$ok ? 'grau' : ($res !== null && $s <= $res ? 'warn' : 'gut'), 'marken' => $res === null ? array() : array(array('name' => ak_t('BILD.RESERVE'), 'wert' => $res)));
        $p1 = array();
        $p2 = array();
        foreach (ak_schaubild_verlauf($nr) as $p) { $p1[] = array($p[0], $p[1]); $p2[] = array($p[0], $p[2]); }
        if ($p1) { $soc[] = array('name' => $name, 'punkte' => $p1); $watt[] = array('name' => $name, 'punkte' => $p2); }

        $werte = array(array(ak_t('BILD.SOLL'), schaubild_mit($zahl($a, 'sollwert'), array('einheit' => 'W'), $L)));
        $modus = array_search((int) $zahl($a, 'modus'), ak_modi(), true);
        $werte[] = array(ak_t('BILD.MODUS'), $modus === false ? '–' : ak_t('MODUS.' . strtoupper($modus)));
        if ($zahl($a, 'prognose_rest') !== null) { $werte[] = array(ak_t('BILD.PROGNOSE'), schaubild_mit($zahl($a, 'prognose_rest'), array('einheit' => 'kWh', 'stellen' => 1), $L)); }

        $vor = $nr > 1 ? $nr . '/' : '';
        list($lo, $hi) = ak_grenzen($c, $nr);
        $namen = array();
        foreach (ak_modi_erlaubt($a) as $m) { if (isset(ak_modi()[$m])) { $namen[$m] = ak_t('MODUS.' . strtoupper($m)); } }
        $viele = count($anlagen) > 2;
        $neu = array(
            array('id' => 'hauslast_' . $nr, 'name' => ak_t('BILD.R_HAUSLAST'), 'befehl' => $vor . 'hauslast', 'min' => $lo, 'max' => $hi, 'schritt' => max(1, (int) $c['schrittweite']), 'einheit' => 'W', 'wert' => $zahl($a, 'sollwert'),
                'hilfe' => ak_t('BILD.H_HAUSLAST'), 'frage' => sprintf(ak_t('BILD.F_HAUSLAST'), $name), 'http' => ak_schaubild_adresse(array('aktion' => 'hauslast', 'anlage' => $nr, 'watt' => '{w}'), $c)),
            array('id' => 'modus_' . $nr, 'name' => ak_t('BILD.MODUS'), 'befehl' => $vor . 'modus', 'werte' => $namen, 'wert' => $modus === false ? null : $modus,
                'frage' => sprintf(ak_t('BILD.F_MODUS'), $name), 'http' => ak_schaubild_adresse(array('aktion' => 'modus', 'anlage' => $nr, 'wert' => '{w}'), $c)));
        $stufen = $viele ? array() : ak_schaubild_stufen($a);
        if (count($stufen) > 1) {
            $neu[] = array('id' => 'reserve_' . $nr, 'name' => ak_t('BILD.R_RESERVE'), 'befehl' => $vor . 'reserve', 'min' => $stufen[0], 'max' => end($stufen), 'schritt' => max(1, $stufen[1] - $stufen[0]), 'einheit' => '%', 'wert' => $res,
                'http' => ak_schaubild_adresse(array('aktion' => 'reserve', 'anlage' => $nr, 'prozent' => '{w}'), $c));
        }
        if (!$viele && $zahl($a, 'einspeisegrenze') !== null) {
            $neu[] = array('id' => 'einspeisegrenze_' . $nr, 'name' => ak_t('BILD.R_GRENZE'), 'befehl' => $vor . 'einspeisegrenze', 'max' => max(2500, $zahl($a, 'einspeisegrenze')), 'schritt' => 50, 'einheit' => 'W', 'wert' => $zahl($a, 'einspeisegrenze'),
                'http' => ak_schaubild_adresse(array('aktion' => 'einspeisegrenze', 'anlage' => $nr, 'watt' => '{w}'), $c));
        }
        foreach ($neu as $r) { $regler[] = $r + array('rueckmeldung' => false); }
        $karten[] = array('name' => $name, 'text' => $ok ? ak_schaubild_zustand($batp) : ak_t('BILD.WEG'), 'lage' => !$ok ? 'weg' : ($batp !== null && abs($batp) > 20 ? 'an' : 'aus'), 'werte' => $werte, 'regler' => array_column($neu, 'id'));
    }

    $eins = count($anlagen) === 1;
    $ganz = $eins ? $ringe[0]['wert'] : null;
    list($lo, $hi) = ak_grenzen($c, $eins ? (int) key($anlagen) : 0);
    $teile = array(
        array('art' => 'fluss', 'id' => 'fluss', 'titel' => ak_t('BILD.T_FLUSS'), 'text' => ak_t('BILD.X_FLUSS'), 'leer' => ak_t('BILD.LEER_ANLAGE'), 'schwelle' => 5,
            'knoten' => !$anlagen ? array() : array(
                array('id' => 'pv', 'name' => ak_t('BILD.PV'), 'platz' => array(24, 20), 'symbol' => 'sonne', 'wert' => $summe['pv'], 'einheit' => 'W'),
                array('id' => 'netz', 'name' => ak_t('BILD.NETZ'), 'platz' => array(76, 20), 'symbol' => 'netz', 'wert' => $summe['netz'] === null ? null : abs($summe['netz']), 'einheit' => 'W', 'unter' => $summe['netz'] === null || abs($summe['netz']) <= 5 ? '' : ak_t($summe['netz'] > 0 ? 'BILD.BEZUG' : 'BILD.EINSPEISUNG')),
                array('id' => 'speicher', 'name' => ak_t('BILD.SPEICHER'), 'platz' => array(24, 76), 'symbol' => 'speicher', 'wert' => $ganz !== null ? $ganz : $summe['batp'], 'einheit' => $ganz !== null ? '%' : 'W', 'unter' => ak_schaubild_zustand($summe['batp']), 'art' => $ok ? 'gut' : 'grau'),
                array('id' => 'haus', 'name' => ak_t('BILD.HAUS'), 'platz' => array(76, 76), 'symbol' => 'haus', 'wert' => $summe['haus'], 'einheit' => 'W', 'unter' => ak_t('BILD.VERBRAUCH'))),
            'kanten' => array(
                array('von' => 'pv', 'nach' => 'speicher', 'wert' => $summe['pv'], 'einheit' => 'W'),
                array('von' => 'speicher', 'nach' => 'haus', 'wert' => $summe['ausgang'], 'einheit' => 'W'),
                array('von' => 'netz', 'nach' => 'haus', 'wert' => $summe['netz'], 'einheit' => 'W'))),
        array('art' => 'ring', 'id' => 'ladestand', 'titel' => ak_t('BILD.T_RING'), 'ringe' => $ringe, 'leer' => ak_t('BILD.LEER_ANLAGE')),
        array('art' => 'verlauf', 'id' => 'soc', 'titel' => ak_t('BILD.T_SOC'), 'einheit' => '%', 'min' => 0, 'max' => 100, 'reihen' => $soc, 'leer' => ak_t('BILD.LEER_VERLAUF'),
            'linien' => $eins && $res !== null ? array(array('name' => ak_t('BILD.RESERVE'), 'wert' => $res, 'art' => 'warn')) : array()),
        array('art' => 'verlauf', 'id' => 'leistung', 'titel' => ak_t('BILD.T_WATT'), 'text' => ak_t('BILD.X_WATT'), 'einheit' => 'W', 'reihen' => $watt, 'leer' => ak_t('BILD.LEER_VERLAUF')));
    if ($karten) { $teile[] = array('art' => 'karten', 'id' => 'anlagen', 'titel' => ak_t('BILD.T_ANLAGEN'), 'text' => ak_t('BILD.X_ANLAGEN'), 'karten' => $karten); }
    foreach (array('hauslast_min' => array('BILD.R_MIN', $c['hauslast_min']), 'hauslast_max' => array('BILD.R_MAX', $c['hauslast_max'])) as $k => $x) {
        $regler[] = array('id' => $k, 'name' => ak_t($x[0]), 'einstellung' => true, 'art' => 'ganz', 'min' => 0, 'max' => 5000, 'schritt' => 10, 'einheit' => 'W', 'wert' => (int) $x[1], 'hilfe' => $k === 'hauslast_max' ? ak_t('BILD.H_MAX') : '');
    }
    return array('stand' => $stand, 'alt_ab' => $alt_ab, 'hinweis' => $anlagen && empty($lox['ok']) ? ak_t('BILD.M_FEHLER') : '', 'teile' => $teile, 'regler' => $regler);
}

function ak_schaubild_speichern($block)
{
    $c = ak_config(false);
    $c['schaubild'] = $block;
    return ak_config_speichern($c) ? true : sprintf(ak_t('EINST.FEHLER_SPEICHERN'), ak_paths()['config']);
}

function ak_schaubild_einstellen($id, $wert)
{
    if (!in_array($id, array('hauslast_min', 'hauslast_max'), true)) { return ak_t('EINST.SICH_TEXT'); }
    $c = ak_config(false);
    $c[$id] = (int) $wert;
    $g = ak_sicherung_wert($id, $c[$id]);
    if ($g !== '') { return $g; }
    foreach (ak_sicherung_quer($c, array('beanstandet' => array()), $c) as $x) { return is_array($x) ? (string) $x[1] : (string) $x; }
    return ak_config_speichern($c) ? true : sprintf(ak_t('EINST.FEHLER_SPEICHERN'), ak_paths()['config']);
}

/** Die Befehle der Bruecke je Anlage ausgeschrieben, damit sperre() die Anlage kennt; Quelle ist die Oberflaeche. */
function ak_schaubild_befehle()
{
    $f = ak_paths()['bindir'] . '/befehle_zuordnung.php';
    if (!is_file($f)) { return array(); }
    $z = require $f;
    foreach (array_keys(ak_anlagen()) as $nr) {
        foreach (array('hauslast' => 'watt', 'modus' => 'wert', 'reserve' => 'prozent', 'einspeisegrenze' => 'watt') as $b => $feld) {
            $z['befehle'][((int) $nr > 1 ? (int) $nr . '/' : '') . $b] = array('tun' => function ($w, $t) use ($b, $feld, $nr) {
                return ak_befehl_quittung(ak_befehl_annehmen(array('aktion' => $b, 'anlage' => (string) $nr, $feld => $feld === 'wert' ? (string) $w : (int) $w), 'schaubild', 'web'));
            }) + $z['befehle'][$b];
        }
    }
    return $z;
}

function ak_schaubild_sperre($befehl, $wert)
{
    $t = explode('/', (string) $befehl);
    $b = end($t);
    $g = array();
    foreach (ak_trockenlauf($b, count($t) > 1 ? (int) $t[0] : 1, $wert) as $z) { if ((int) $z[0] === 0) { $g[] = $z[1]; } }
    $c = ak_config(false);
    list($aktiv, $erlaubt) = ak_wache_sperre_urteil(ak_wache_einstellungen($c), 'schaubild', ak_wache_absender());
    if ($aktiv && !$erlaubt && !ak_wache_ruecknahme($b, $wert)) { $g[] = ak_t('BILD.G_WACHE'); }
    return implode(' ', $g);
}

function ak_schaubild_linie()
{
    return array(
        't' => 'ak_t',
        'titel' => 'Anker SOLIX',
        'bild' => 'ak_schaubild',
        'cfg' => function () { return ak_config(false); },
        'speichern' => 'ak_schaubild_speichern',
        'einstellen' => 'ak_schaubild_einstellen',
        'befehle' => 'ak_schaubild_befehle',
        'sperre' => 'ak_schaubild_sperre',
    );
}

}
return ak_schaubild_linie();
