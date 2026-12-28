<?php
require_once __DIR__ . '/sprachausgabe.php';     // Stamm, fuer die Vorgaben der Sprachansagen schon beim ersten Lesen der Konfiguration
require_once __DIR__ . '/meldung.php';     // Statusmeldungen an SignalBot (seit 0.9.49)
/* Gemeinsames Sicherungsmodul (Abschrift von Werkzeuge/gemeinsam/sicherung.php, seit 0.9.42): "Einstellungen
 * sichern" und "Einstellungen zurueckspielen" verhalten sich in allen Plugins des Hauses gleich. Liegt neben
 * dieser Datei und schuetzt sich selbst gegen doppeltes Laden. */
require_once __DIR__ . '/sicherung.php';
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 0.9.49, Regeln/07)
require_once __DIR__ . '/uhrabgleich.php';   // gemeinsames Uhrmodul (Frage 95), Abschrift von Werkzeuge/gemeinsam/uhrabgleich.php
require_once __DIR__ . '/gesund.php';
/**
 * Anker SOLIX - gemeinsame Bibliothek
 *
 * Liegt bewusst unter webfrontend/html/, weil der Miniserver-Endpunkt sie
 * ebenso braucht wie die Oberflaeche. Nur so gibt es EINE Datei statt zweier
 * Kopien, die auseinanderlaufen. Die Oberflaeche unter htmlauth/ laedt sie von
 * hier (zwei Kandidatenpfade: installiert und im Archiv).
 *
 * Die Bibliothek spricht NIE mit der Anker-Cloud. Sie liest den
 * Zwischenspeicher, den bin/ankersolix.py schreibt, und legt Schreibbefehle in
 * einer Warteschlange ab. Ein Plugin, das den Datenabruf in der Oberflaeche
 * oder im Endpunkt erledigt, ist falsch gebaut - auch wenn es funktioniert.
 *
 * Praefix 'ak_', weil LBWeb::lbheader() SDK-Globale setzt und gleichnamige
 * Plugin-Variablen ueberschreiben wuerde.
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 */

if (!function_exists('ak_e')) {
    function ak_e($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }
}


/* Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen.
 *
 * Vom eigenen Ablageort aufwaerts, bis ein Verzeichnis gefunden ist, das
 * config/plugins UND webfrontend enthaelt. Das trifft die uebliche
 * Installation genauso wie eine an einem anderen Ort - und es trifft auch
 * den Fall, dass das Plugin noch als entpacktes Archiv daliegt (dann findet
 * es nichts und gibt einen Leerstring zurueck, was der Aufrufer ohnehin
 * abfangen muss).
 *
 * Der Name traegt kein Plugin-Kuerzel und ist deshalb abgesichert: zwei
 * Bibliotheken landen nie im selben Prozess, aber die Pruefung kostet nichts.
 */
if (!function_exists('lb_wurzel_ermitteln')) {
    function lb_wurzel_ermitteln()
    {
        /* K12 (seit 0.9.32): Wurzel ist nur, was config/plugins, data/plugins UND
         * config/system/general.json traegt (Regeln/06, wie der Dienst und
         * dienst.sh). Bis 0.9.31 genuegten config/plugins und webfrontend - ein
         * Pruefarchiv unter <wurzel>/tmp/ galt damit als Teil der Anlage. */
        $d = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            if (is_dir($d . '/config/plugins') && is_dir($d . '/data/plugins')
                && is_file($d . '/config/system/general.json')) {
                return $d;
            }
            $eltern = dirname($d);
            if ($eltern === $d) { break; }
            $d = $eltern;
        }
        return '';
    }
}

function ak_paths()
{
    /* K12 (seit 0.9.32, Bauart fer_paths() aus Ferien 1.2.28/1.2.29):
     *  - Wurzel = LBHOMEDIR (mit config/plugins und data/plugins), sonst lb_wurzel_ermitteln() (streng, mit
     *    general.json). Der feste Rueckfall auf ein Benutzerverzeichnis ist weg - diesen Pfad gab es auf
     *    keinem LoxBerry (Regeln/06).
     *  - Archivschutz: Pfade der Anlage nur, wenn diese Datei wirklich unter <wurzel>/webfrontend/html/plugins/
     *    <ordner>/ liegt (installiert) ODER LBHOMEDIR und ein gueltiges LBPPLUGINDIR ausdruecklich gesetzt sind
     *    (Pruefstaende, Freigabetor: beide Variablen noetig). Bis 0.9.31 las ein Archiv unter der Wurzel das
     *    Aktionstoken der Anlage (Probe k12 Fall A). Sonst Archivpfade neben dem Plugin.
     *  - Installiert gilt der eigene Ordner, nicht LBPPLUGINDIR.
     * Ergebnis je Prozess gemerkt, Schluessel = LBHOMEDIR und LBPPLUGINDIR. */
    static $merk = array();
    $env_home = rtrim((string) getenv('LBHOMEDIR'), '/');
    $env_ordner = (string) getenv('LBPPLUGINDIR');
    $schluessel = $env_home . "\n" . $env_ordner;
    if (isset($merk[$schluessel])) {
        return $merk[$schluessel];
    }
    $home_ok = ($env_home !== '' && is_dir($env_home . '/config/plugins') && is_dir($env_home . '/data/plugins'));
    $home = $home_ok ? $env_home : lb_wurzel_ermitteln();
    $self = basename(dirname(__FILE__));
    $ausdruecklich = basename(rtrim($env_ordner, '/'));
    $dir = '';
    if ($home !== '') {
        $ak_hier = @realpath(dirname(__FILE__));
        $ak_soll = @realpath($home . '/webfrontend/html/plugins/' . $self);
        if (!ak_ordner_ungueltig($self) && $ak_hier !== false && $ak_soll !== false && $ak_hier === $ak_soll) {
            $dir = $self;
        } elseif ($home_ok && !ak_ordner_ungueltig($ausdruecklich)
                  && preg_match('/^[A-Za-z0-9_\-]{1,64}\z/', $ausdruecklich)) {
            $dir = $ausdruecklich;
        }
    }
    if ($dir !== '') {
        return $merk[$schluessel] = array(
            'home'      => $home,
            'plugin'    => $dir,
            'configdir' => $home . '/config/plugins/' . $dir,
            'config'    => $home . '/config/plugins/' . $dir . '/ankersolix.json',
            'zugang'    => $home . '/config/plugins/' . $dir . '/zugang.json',
            'sicherung' => $home . '/config/plugins/' . $dir . '.backup.ankersolix.json',
            'zugang_sicherung' => $home . '/config/plugins/' . $dir . '.backup.zugang.json',
            'datadir'   => $home . '/data/plugins/' . $dir,
            'bindir'    => $home . '/bin/plugins/' . $dir,
            'logdir'    => $home . '/log/plugins/' . $dir,
            'log'       => $home . '/log/plugins/' . $dir . '/ankersolix.log',
            'startlog'  => $home . '/log/plugins/' . $dir . '/ankersolix_start.log',
            'general'   => $home . '/config/system/general.json',
            'lang'      => $home . '/templates/plugins/' . $dir . '/lang',
        );
    }
    // Nicht installiert (ausgepacktes Archiv, Entwicklung): neben dem Plugin arbeiten, nie in der Anlage.
    $basis = dirname(dirname(__DIR__));
    return $merk[$schluessel] = array(
        'home'      => '',
        'plugin'    => ak_ordner_ungueltig($self) ? 'ankersolix' : $self,
        'configdir' => $basis . '/config',
        'config'    => $basis . '/config/ankersolix.json',
        'zugang'    => $basis . '/config/zugang.json',
        'sicherung' => $basis . '/config/ankersolix.backup.json',
        'zugang_sicherung' => $basis . '/config/zugang.backup.json',
        'datadir'   => $basis . '/data',
        'bindir'    => $basis . '/bin',
        'logdir'    => $basis . '/log',
        'log'       => $basis . '/log/ankersolix.log',
        'startlog'  => $basis . '/log/ankersolix_start.log',
        'general'   => '',
        'lang'      => $basis . '/templates/lang',
    );
}

/**
 * Voreinstellungen.
 *
 * Muessen zu VORGABEN in bin/ankersolix.py passen - zwei Listen an zwei Orten
 * laufen sonst auseinander, und der Unterschied faellt erst auf, wenn die
 * Oberflaeche etwas anderes anzeigt als der Dienst tut. Der Reiter Test misst
 * die Uebereinstimmung deshalb selbst nach.
 *
 * 'aktionstoken' und 'wartezeit' gehoeren nicht zum Dienst: sie betreffen nur
 * Oberflaeche und Endpunkt. ak_vorgaben_dienst() nimmt sie heraus.
 */
function ak_vorgaben()
{
    return ak_ansage_vorgaben() + array(
        'schaubild'          => schaubild_vorgaben(),
        /* --- Konto und Takt --- */
        'land'               => 'DE',
        'intervall'          => 60,
        'takt_details'       => 10,
        'takt_energie'       => 15,
        'takt_prognose'      => 60,
        'endpunkt_limit'     => 10,
        'anfrage_pause'      => 3,     // Zehntelsekunden zwischen zwei Anfragen
        'anfrage_frist'      => 10,    // Sekunden Zeitschranke je Anfrage
        /* --- Abrufumfang: was NICHT geholt wird (spart Anfragen) --- */
        'ohne_details'       => 0,
        'ohne_energie'       => 0,
        'ohne_prognose'      => 1,
        /* --- Ablage --- */
        'verlauf_tage'       => 8,
        'energie_tage'       => 400,
        'zaehler_ein'        => 1,
        /* --- MQTT --- */
        // Seit 0.9.32 ab Werk 1 (Entscheidung 2, E-E12); eine eingerichtete Bestandsdatei ohne den
        // Schluessel liest ihn ueber ak_uebergang() weiter als 0.
        'mqtt_ein'           => 1,
        'mqtt_topic'         => 'ankersolix',
        'mqtt_nur_aenderung' => 0,
        /* --- Steuerung --- */
        'steuerung_ein'      => 0,
        'hauslast_min'       => 0,
        'hauslast_max'       => 1600,
        'anlagen_grenzen'    => array(),   // "1" => array('min'=>0,'max'=>1600)
        'schreibbremse'      => 10,
        'schrittweite'       => 10,
        'rueckfall_min'      => 0,
        'rueckfall_modus'    => 'eigenverbrauch',
        /* --- Meldewege --- */
        'melden_ein'         => 1,
        'melden_alter'       => 900,
        /* --- Strompreis (Anzeige, V2b, seit 0.9.32) - Abnehmer haus/strompreis im Dienst, ab Werk aus --- */
        'strompreis_ein'     => 0,
        /* --- Oberflaeche und Endpunkt --- */
        'aktionstoken'       => '',
        'wartezeit'          => 6,
        /* --- Schreiber-Wache am Endpunkt (Energie-1 C1, Entscheidung Nr. 25) ---
         * Meldet ab Werk (aendert an der Anlage nichts), sperrt ab Werk nicht.
         * Nur Oberflaeche und Endpunkt - ak_vorgaben_dienst() nimmt sie heraus. */
        'wache_ein'          => 1,     // mehrere Schreiber im Fenster melden (Protokoll, Reiter Test)
        'wache_fenster_min'  => 15,    // Fenster in Minuten (1..120)
        'wache_lb_melden'    => 0,     // neue Runde zusaetzlich als LoxBerry-Meldung
        'wache_sperren_ein'  => 0,     // fremde Schreiber mit 409 abweisen
        'wache_erlaubt'      => '',    // erlaubte Schreiber: Kennung, Adresse oder Kennung@Adresse
        /* --- Seit 0.9.32, nur Oberflaeche, Endpunkt und Bruecke (ak_vorgaben_dienst() nimmt sie heraus) ---
         * endpunkt_ein: der HTTP-Lesezweig fuer Loxone (status, energie, geraet, anlagen, roh). Neuinstallation
         * 0 - Werte kommen ueber MQTT; eine eingerichtete Bestandsdatei ohne den Schluessel liest ihn als 1
         * (ak_uebergang(), postupgrade.sh traegt ihn fest ein; E-E21). selftest und die Befehle mit Token
         * haengen nicht daran.
         * befehle_mqtt_ein: Befehle aus Loxone ueber die Befehlsbruecke annehmen (V1) - ab Werk aus, wirkt nur
         * mit mqtt_ein UND steuerung_ein (zweiter Haken). */
        'endpunkt_ein'       => 0,
        'befehle_mqtt_ein'   => 0,
    );
}

/**
 * Grenzen der Zahlenfelder - EINE Stelle fuer das Formular und das
 * Zurueckspielen (Befund Oberflaeche 4; Regeln/04 "Eine Grenze steht genau
 * einmal"). Der naheliegende Name ak_grenzen() ist vergeben (Hauslast je
 * Anlage, weiter unten).
 */
function ak_zahlgrenzen()
{
    return array(
        'intervall'      => array(30, 900),
        'takt_details'   => array(1, 240),
        'takt_energie'   => array(1, 240),
        'takt_prognose'  => array(1, 1440),
        'endpunkt_limit' => array(1, 60),
        'anfrage_pause'  => array(0, 100),
        'anfrage_frist'  => array(5, 60),
        'hauslast_min'   => array(0, 5000),
        'hauslast_max'   => array(0, 5000),
        'verlauf_tage'   => array(1, 90),
        'energie_tage'   => array(1, 3650),
        'schreibbremse'  => array(0, 3600),
        'schrittweite'   => array(0, 1000),
        'rueckfall_min'  => array(0, 1440),
        'melden_alter'   => array(60, 86400),
        'wartezeit'      => array(0, 20),
        // Schreiber-Wache (Energie-1 C1): ganze Minuten.
        'wache_fenster_min' => array(1, 120),
    );
}

/** Die Haken: gespeichert als 0 oder 1 (int). */
function ak_haken_felder()
{
    return array('ohne_details', 'ohne_energie', 'ohne_prognose', 'zaehler_ein',
                 'mqtt_ein', 'mqtt_nur_aenderung', 'steuerung_ein', 'melden_ein',
                 // Schreiber-Wache (Energie-1 C1)
                 'wache_ein', 'wache_lb_melden', 'wache_sperren_ein',
                 // seit 0.9.32 (E-E13)
                 'endpunkt_ein', 'befehle_mqtt_ein', 'strompreis_ein');
}

/** Die Schluessel, die auch der Dienst kennen muss. */
function ak_vorgaben_dienst()
{
    $v = ak_vorgaben();
    unset($v['aktionstoken'], $v['wartezeit']);
    // Seit 0.9.32: der Lesezweig des Endpunkts und der Haken der Bruecke betreffen den Dienst nicht.
    unset($v['endpunkt_ein'], $v['befehle_mqtt_ein'], $v['schaubild']);
    foreach (ak_ansage_schluessel() as $ak_as) { unset($v[$ak_as]); }     // 0.9.35: Die Sprachansagen betreffen den Dienst nicht
    // Die Schreiber-Wache (Energie-1 C1) lebt nur im Endpunkt; der Dienst kennt sie
    // nicht und braucht sie nicht (sonst meldete der Vorgaben-Abgleich "nur PHP").
    foreach (ak_wache_schluessel() as $ak_wk) {
        unset($v[$ak_wk]);
    }
    return $v;
}

/**
 * JSON lesen und dabei UNTERSCHEIDEN, ob die Datei fehlt oder kaputt ist.
 *
 * Bis 0.9.6 wurde beides zu array(). Eine abgeschnittene Datei - Stromausfall
 * mitten im Schreiben - ergab damit stillschweigend die Werkseinstellung; weil
 * dann das Token fehlte, wurde sofort zurueckgeschrieben und die intakte
 * Zweitschrift gleich mit ueberschrieben.
 *
 * $stand: 'ok' | 'fehlt' | 'kaputt'
 */
function ak_json_lesen($pfad, &$stand = null, &$roh_aus = null)
{
    $stand = 'fehlt';
    $roh_aus = null;   // seit 11.11.2026: der gelesene Rohtext fuer ak_config_vervollstaendigen()
    if (!is_file($pfad)) {
        return array();
    }
    $roh = @file_get_contents($pfad);
    if ($roh === false) {
        $stand = 'kaputt';
        return array();
    }
    $roh_aus = $roh;
    if (trim($roh) === '') {
        // Eine leere Datei ist kein Schaden: genau so legt postinstall.sh an.
        return array();
    }
    $d = json_decode($roh, true);
    if (!is_array($d)) {
        $stand = 'kaputt';
        return array();
    }
    $stand = 'ok';
    return $d;
}

/**
 * Atomar schreiben - und die Rechte gehoeren an das ANLEGEN, nicht hinterher.
 *
 * "Schreiben, dann chmod" laesst die Datei fuer die Dauer des Schreibens mit
 * den Vorgaben der umask stehen. Bei einer Datei mit einem Passwort im
 * Klartext ist das der Unterschied zwischen "kurz lesbar" und "nie lesbar".
 *
 * Die Nebendatei traegt die Prozessnummer im Namen, sonst zerlegen zwei
 * gleichzeitige Schreiber einander die Nebendatei.
 */
function ak_json_schreiben($pfad, $daten, $rechte = null)
{
    $json = json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // json_encode liefert bei ungueltigem UTF-8 false. Ohne diese Pruefung
    // schriebe der Aufrufer eine leere Datei - und meldete Erfolg.
    return $json !== false && ak_text_schreiben($pfad, $json, $rechte);
}

function ak_text_schreiben($pfad, $json, $rechte = null)
{
    $ordner = dirname($pfad);
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) {
        return false;
    }
    $tmp = $pfad . '.tmp.' . getmypid();
    $fh = @fopen($tmp, 'c');
    if ($fh === false) {
        return false;
    }
    if ($rechte !== null) {
        @chmod($tmp, $rechte);
    }
    /* Geschrieben ist erst, was GANZ geschrieben ist und sich so zuruecklesen
     * laesst (Befund Code 1, 29.09.2026): bei voller Karte liefert fwrite()
     * eine kleinere Zahl, nicht false - rename() ersetzte die heile Datei
     * durch die abgeschnittene, und der Aufrufer meldete Erfolg. */
    $n = ftruncate($fh, 0) ? @fwrite($fh, $json) : false;
    $ok = ($n === strlen($json));
    $ok = @fflush($fh) && $ok;
    $ok = @fclose($fh) && $ok;
    if ($ok) {
        clearstatcache(true, $tmp);
        $ok = (@file_get_contents($tmp) === $json);
    }
    if (!$ok) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $pfad)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * Eine Meldung hoechstens einmal je Zeitfenster ins Protokoll.
 *
 * Der Merker liegt in einer Datei, nicht im Prozess: Oberflaeche und Endpunkt
 * sind kurzlebig, ein Merker im Arbeitsspeicher haelt dort nichts still. Ohne
 * ihn schriebe eine Selbstheilung, die nicht greift, bei JEDEM Aufruf eine
 * Zeile - bei einem Endpunkt, den Loxone im Minutentakt anspricht.
 */
function ak_log_wenn_neu($schluessel, $text, $sekunden = 3600)
{
    $p = ak_paths();
    $merker = $p['datadir'] . '/.meldung_' . preg_replace('/[^a-z0-9_]/', '', $schluessel);
    $letzte = is_file($merker) ? (int) @file_get_contents($merker) : 0;
    if (time() - $letzte < $sekunden) {
        return false;
    }
    if (!is_dir($p['datadir']) && !@mkdir($p['datadir'], 0775, true) && !is_dir($p['datadir'])) {
        return false;
    }
    @file_put_contents($merker, (string) time());
    @file_put_contents($p['log'], '[' . date('Y-m-d H:i:s') . '] WARNING ' . $text . "\n", FILE_APPEND);
    return true;
}

/**
 * Gebremste Protokollzeile des Endpunkts (Verbesserung a4, 30.09.2026).
 *
 * Bis 0.9.23 schrieb der Endpunkt keine Zeile: ob der Miniserver gar nicht
 * anruft, mit einem alten Token anruft oder schaltet, war nicht zu
 * unterscheiden. Jetzt je Weg ('abweisung' = Token fehlt oder falsch,
 * 'befehl' = schaltende Aktion) hoechstens eine Zeile je $fenster Sekunden,
 * mit dem Absender aus REMOTE_ADDR. Dazwischen zaehlt der Merker
 * data/.endpunkt_<weg>.json (unter flock); die naechste Zeile nennt, wie
 * viele Aufrufe seither nicht einzeln protokolliert wurden, 'gesamt' zaehlt
 * alle.
 * Das Token steht nie in der Zeile. Es wird nichts angelegt ausser dem
 * Merker selbst: fehlt der Daten- oder der Logordner, bleibt es bei der
 * Antwort - der unangemeldete Endpunkt legt keine Ordner an.
 * Rueckgabe: true, wenn eine Zeile geschrieben wurde.
 */
function ak_endpunkt_log($weg, $text, $fenster = 600)
{
    $p = ak_paths();
    // 'endpunkt_aus' seit 0.9.32 (E-E21): ein Lesezweig-Aufruf bei endpunkt_ein 0.
    if (!in_array($weg, array('abweisung', 'befehl', 'endpunkt_aus'), true)
        || !is_dir($p['datadir']) || !is_dir(dirname($p['log']))) {
        return false;
    }
    $von = isset($_SERVER['REMOTE_ADDR'])
        ? substr(preg_replace('/[^0-9A-Fa-f:.]/', '', (string) $_SERVER['REMOTE_ADDR']), 0, 45) : '';
    if ($von === '') {
        $von = '?';
    }
    $fh = @fopen($p['datadir'] . '/.endpunkt_' . $weg . '.json', 'c+');
    if ($fh === false) {
        return false;
    }
    if (!@flock($fh, LOCK_EX)) {
        @fclose($fh);
        return false;
    }
    $m = json_decode((string) stream_get_contents($fh), true);
    if (!is_array($m)) {
        $m = array();
    }
    $letzte = isset($m['letzte_zeile']) ? (int) $m['letzte_zeile'] : 0;
    $still = isset($m['still']) ? (int) $m['still'] : 0;
    $gesamt = (isset($m['gesamt']) ? (int) $m['gesamt'] : 0) + 1;
    $jetzt = time();
    $geschrieben = false;
    // Eine zurueckgestellte Uhr ($letzte in der Zukunft) haelt nichts still.
    if ($jetzt - $letzte >= $fenster || $letzte > $jetzt) {
        $zeile = '[' . date('Y-m-d H:i:s') . '] ' . ($weg !== 'befehl' ? 'WARNING' : 'INFO')
               . ' Endpunkt (' . $weg . ') von ' . $von . ': '
               . str_replace(array("\r", "\n"), ' ', (string) $text);
        if ($still > 0 && $letzte > 0) {
            $zeile .= sprintf(' - dazu %d weitere Aufrufe seit %s, nicht einzeln protokolliert',
                $still, date('Y-m-d H:i:s', $letzte));
        }
        $geschrieben = @file_put_contents($p['log'], $zeile . "\n", FILE_APPEND | LOCK_EX) !== false;
    }
    if ($geschrieben) {
        $letzte = $jetzt;
        $still = 0;
    } else {
        $still++;
    }
    $neu = json_encode(array('letzte_zeile' => $letzte, 'still' => $still, 'gesamt' => $gesamt,
                             'letzter_aufruf' => $jetzt, 'letzter_absender' => $von));
    if (@ftruncate($fh, 0) && @rewind($fh)) {
        @fwrite($fh, (string) $neu);
        @fflush($fh);
    }
    @flock($fh, LOCK_UN);
    @fclose($fh);
    return $geschrieben;
}

/**
 * Konfiguration lesen.
 *
 * $erzeugen = false: es wird NICHTS angelegt und NICHTS zurueckgeschrieben.
 * Genau so ruft der unangemeldete Endpunkt auf. Wer sich nicht ausweisen kann,
 * legt nichts an - auch nichts Harmloses. Bis 0.9.6 fuehrte jeder Aufruf des
 * Endpunkts, auch einer ohne Token, ein mkdir() und ein copy() aus, noch bevor
 * das Token geprueft war.
 */
function ak_config($erzeugen = true)
{
    $p = ak_paths();
    $stand = 'fehlt';
    $cfg = ak_json_lesen($p['config'], $stand);

    if ($stand === 'kaputt') {
        // Ungueltiges JSON ist ein Fehler, kein leerer Wert. Die beschaedigte
        // Datei bleibt als .kaputt liegen - sonst liesse sich hinterher nicht
        // mehr feststellen, was verlorenging.
        if ($erzeugen) {
            $ziel = $p['config'] . '.kaputt';
            if (!is_file($ziel)) {
                @copy($p['config'], $ziel);
                // K15 (seit 0.9.32): copy() uebernimmt keine Rechte, die Abschrift traegt das Aktionstoken.
                @chmod($ziel, 0600);
            }
            ak_log_wenn_neu('config_kaputt',
                'Die Konfiguration ist unlesbar (kein gueltiges JSON). Eine Abschrift liegt als '
                . basename($ziel) . ' daneben; weitergearbeitet wird mit der Zweitschrift.');
        }
        $cfg = array();
        $stand = 'fehlt';
    }

    if ($stand !== 'ok' || !$cfg) {
        // Die Zweitschrift wird GELESEN, nicht kopiert - und nur dort
        // zurueckgeschrieben, wo Schreiben ueberhaupt erlaubt ist.
        $sstand = 'fehlt';
        $sich = ak_json_lesen($p['sicherung'], $sstand);
        if ($sstand === 'ok' && $sich) {
            $cfg = $sich;
            if ($erzeugen && ak_json_schreiben($p['config'], $cfg, 0600)) {
                ak_log_wenn_neu('config_geheilt',
                    'Die Konfiguration fehlte oder war unlesbar und wurde aus der Zweitschrift wiederhergestellt.');
            }
        }
    }
    // Seit 0.9.32: die Lese-Regel fuer Bestandsdateien (mqtt_ein, endpunkt_ein; E-E12, E-E21, N11).
    return array_merge(ak_vorgaben(), ak_uebergang(is_array($cfg) ? $cfg : array()));
}

function ak_config_speichern($cfg)
{
    $p = ak_paths();
    $eben_ein = !empty($cfg['wache_lb_melden']) && empty(ak_config(false)['wache_lb_melden']);
    // 0600: die Konfiguration traegt das Aktionstoken (Befund Code 11).
    if (!ak_json_schreiben($p['config'], $cfg, 0600)) {
        return false;
    }
    if ($eben_ein) { foreach (ak_anlagen() as $nr => $g) { meld_merker_schreiben(ak_wache_runde_datei($nr), '|', 0600); } }     // '|': eingeschaltet, noch niemand genannt
    // Die Zweitschrift wird erst erneuert, wenn die Konfiguration ganz
    // geschrieben und zurueckgelesen gleich ist - das prueft der Helfer.
    ak_json_schreiben($p['sicherung'], $cfg, 0600);
    return true;
}

/** Leere Objekte des Rohtextes ($o, json_decode ohne true) im Feld $a wieder als Objekt fuehren (11.11.2026),
 *  damit json_encode() sie als {} und nicht als [] schreibt - oben wie verschachtelt, auch unter fremden
 *  Schluesseln. Nur fuer ak_config_vervollstaendigen(); das Speichern im Formular bleibt, wie es ist.
 *  Bauart Bewaesserung 0.9.56 (bw_json_leere_objekte()). */
function ak_json_leere_objekte($a, $o)
{
    if (!is_array($a)) { return $a; }
    if (is_object($o)) {
        if (!get_object_vars($o) && $a === array()) { return new stdClass(); }
        foreach ($a as $k => $v) {
            $ks = (string) $k;
            if (is_array($v) && property_exists($o, $ks)) { $a[$k] = ak_json_leere_objekte($v, $o->$ks); }
        }
    } elseif (is_array($o)) {
        foreach ($a as $k => $v) {
            if (is_array($v) && array_key_exists($k, $o)) { $a[$k] = ak_json_leere_objekte($v, $o[$k]); }
        }
    }
    return $a;
}

/**
 * Konfiguration vervollstaendigen (seit 0.9.41, Regeln/05 "Die Konfiguration
 * wird vervollstaendigt, nicht nur ergaenzt"; Bauform Docker NG 1.3.7).
 *
 * Bis 0.9.40 ergaenzten ak_config() und config() im Dienst fehlende
 * Schluessel bei jedem Lesen nur im Speicher; in ankersolix.json kamen sie
 * erst mit dem naechsten Speichern in der Oberflaeche. Aufgerufen ueber
 * bin/ak_vervollstaendigen.php: beim Dienststart (ankersolix.py main(), vor
 * dem ersten Lesen der Konfiguration) und von postupgrade.sh, denn beim
 * Update startet postinstall.sh den Dienst, solange die Marke noch liegt.
 * Weil nur bei FEHLENDEN Schluesseln geschrieben wird, bleibt es bei einem
 * Schreibvorgang.
 *
 * - Nur in der Installation (oder mit ausdruecklich genannter Wurzel), nicht
 *   waehrend einer Aktualisierung (ak_upgrade_laeuft()), und nur wenn
 *   ankersolix.json ein lesbares Objekt ist, ein gueltiges Aktionstoken traegt
 *   (dasselbe Muster wie beim Zurueckspielen einer Sicherung) UND eingerichtet
 *   ist (ein Schluessel ausser aktionstoken - dasselbe Kriterium wie
 *   ak_uebergang()). Fehlende, leere oder kaputte Dateien sind Sache der
 *   Selbstheilung in ak_config().
 * - Geschrieben werden die WERTE AUS DER DATEI, nicht die von ak_config()
 *   aufbereiteten; fremde Schluessel bleiben stehen. Nachgetragen werden nur
 *   Schluessel aus ak_vorgaben() - die schreibt jedes Speichern.
 * - Fehlende Schluessel bekommen den Wert, den ak_config() liest: erst die
 *   Lese-Regel ak_uebergang() (mqtt_ein 0, endpunkt_ein 1 fuer eine
 *   eingerichtete Bestandsdatei), dann die Vorgabe. Mit den Vorgaben einer
 *   Neuinstallation schaltete das Nachtragen MQTT still ein und den
 *   HTTP-Lesezweig still ab.
 * - Geschrieben ueber ak_config_speichern() (0600, Zweitschrift).
 * - Genau eine Protokollzeile mit den Namen, nie mit Werten.
 *
 * Rueckgabe: array('stand' => ruht|ohne_datei|ohne_merkwort|nicht_eingerichtet
 *                  |vollstaendig|ergaenzt|fehler, 'schluessel' => array(...))
 */
function ak_config_vervollstaendigen()
{
    $p = ak_paths();
    if ($p['home'] === '' || ak_upgrade_laeuft()) {
        return array('stand' => 'ruht', 'schluessel' => array());
    }
    clearstatcache(true, $p['config']);
    if (!is_file($p['config'])) {
        return array('stand' => 'ohne_datei', 'schluessel' => array());
    }
    $stand = 'fehlt';
    $roh = null;
    $datei = ak_json_lesen($p['config'], $stand, $roh);
    if ($stand !== 'ok' || !isset($datei['aktionstoken']) || !is_string($datei['aktionstoken'])
            || !preg_match('/^[A-Za-z0-9]{16,64}\z/', $datei['aktionstoken'])) {
        return array('stand' => 'ohne_merkwort', 'schluessel' => array());
    }
    // Ein leeres Objekt der Datei ({}) bliebe nach json_decode(..., true) ein leeres Feld und kaeme beim
    // Schreiben als [] zurueck - der Rohwert wird erhalten, bevor ergaenzt wird (11.11.2026).
    $datei = ak_json_leere_objekte($datei, json_decode((string) $roh));
    if (count($datei) < 2) {
        return array('stand' => 'nicht_eingerichtet', 'schluessel' => array());
    }
    $soll = ak_uebergang($datei) + ak_vorgaben();
    $fehlend = array();
    foreach ($soll as $k => $w) {
        if (!array_key_exists($k, $datei)) {
            $datei[$k] = $w;
            $fehlend[] = $k;
        }
    }
    if (!$fehlend) {
        return array('stand' => 'vollstaendig', 'schluessel' => array());
    }
    $ok = ak_config_speichern($datei);
    $zeile = $ok
        ? 'INFO Konfiguration vervollstaendigt - ' . count($fehlend)
          . ' fehlende Vorgaben in ankersolix.json geschrieben: ' . implode(', ', $fehlend)
        : 'WARNING Konfiguration NICHT vervollstaendigt: ankersolix.json liess sich nicht schreiben ('
          . count($fehlend) . ' fehlende Schluessel).';
    if (is_dir(dirname($p['log']))) {
        @file_put_contents($p['log'], '[' . date('Y-m-d H:i:s') . '] ' . $zeile . "\n", FILE_APPEND | LOCK_EX);
    }
    return array('stand' => $ok ? 'ergaenzt' : 'fehler', 'schluessel' => $fehlend);
}

/**
 * Zugangsdaten.
 *
 * Eigene Datei mit Rechten 0600, nicht in der Konfiguration, die die
 * Oberflaeche anzeigt. Das Passwort wird nie zurueckgegeben - nur seine Laenge.
 */
function ak_zugang()
{
    $z = ak_json_lesen(ak_paths()['zugang']);
    return array(
        'email'  => isset($z['email']) ? (string) $z['email'] : '',
        'laenge' => isset($z['passwort']) ? strlen((string) $z['passwort']) : 0,
    );
}

function ak_zugang_speichern($email, $passwort)
{
    $p = ak_paths();
    $alt = ak_json_lesen($p['zugang']);
    $neu = array(
        'email'    => $email !== null ? $email : (isset($alt['email']) ? $alt['email'] : ''),
        // Leeres Feld loescht nichts: kommt das Passwortfeld leer zurueck,
        // bleibt das gespeicherte Passwort stehen.
        'passwort' => ($passwort !== null && $passwort !== '')
                      ? $passwort
                      : (isset($alt['passwort']) ? $alt['passwort'] : ''),
    );
    // Rechte beim ANLEGEN - hier steht ein Passwort im Klartext.
    if (!ak_json_schreiben($p['zugang'], $neu, 0600)) {
        return false;
    }
    // Ohne Passwort bleibt die Zweitschrift, wie sie ist (ebenso preupgrade.sh).
    if ($neu['passwort'] !== '' && !ak_json_schreiben($p['zugang_sicherung'], $neu, 0600)) {
        ak_log_wenn_neu('zugang_zweitschrift', 'Die Zweitschrift der Zugangsdaten liess sich nicht erneuern.');
    }
    if ($neu['email'] !== '' && $neu['passwort'] !== '') { ak_warten_beenden(); }
    return true;
}

/** Der Dienst sollte laufen, ihm fehlten nur die Zugangsdaten: Jetzt startet ihn der Waechter und raeumt den Merker ab. */
function ak_warten_beenden()
{
    $d = ak_paths()['datadir'];
    if (is_file($d . '/wartet_auf_zugang')) { @touch($d . '/soll_laufen'); }
}

/** Fehlende, leere oder beschaedigte zugang.json aus der Zweitschrift zurueckholen. Nur aus der Oberflaeche rufen. */
function ak_zugang_heilen()
{
    $p = ak_paths();
    clearstatcache(true, $p['zugang']);
    if (ak_json_lesen($p['zugang'], $stand, $roh) || ak_upgrade_laeuft()
        || (is_file($p['zugang']) && $roh === null)
        || !ak_json_lesen($p['zugang_sicherung'], $zstand, $zweit)) {
        return false;
    }
    if ($stand === 'kaputt' && !is_file($p['zugang'] . '.kaputt')) {
        ak_text_schreiben($p['zugang'] . '.kaputt', $roh, 0600);
    }
    $ok = ak_text_schreiben($p['zugang'], $zweit, 0600);
    if ($ok) { ak_warten_beenden(); }
    ak_log_wenn_neu($ok ? 'zugang_geheilt' : 'zugang_heilen', $ok
        ? 'Die Zugangsdaten fehlten oder waren unlesbar und wurden aus der Zweitschrift wiederhergestellt.'
        : 'Die Zugangsdaten fehlen oder sind unlesbar und liessen sich aus der Zweitschrift nicht wiederherstellen.');
    return $ok;
}

/** Zufallstoken fuer den unangemeldeten Endpunkt. */
function ak_token_erzeugen($laenge = 24)
{
    $zeichen = 'abcdefghijkmnpqrstuvwxyz23456789';
    $t = '';
    for ($i = 0; $i < $laenge; $i++) {
        $t .= $zeichen[random_int(0, strlen($zeichen) - 1)];
    }
    return $t;
}

/** Sorgt dafuer, dass ein Token vorhanden ist, und gibt es zurueck. */
function ak_token()
{
    $cfg = ak_config(true);
    if (trim((string) $cfg['aktionstoken']) === '') {
        $cfg['aktionstoken'] = ak_token_erzeugen();
        ak_config_speichern($cfg);
    }
    return (string) $cfg['aktionstoken'];
}

/**
 * Merkmal gegen fremde Absender.
 *
 * Der angemeldete Bereich ist durch die Anmeldung des LoxBerry geschuetzt -
 * gegen eine fremde Seite schuetzt das nicht: der Browser schickt die
 * hinterlegten Zugangsdaten bei einer Anfrage von aussen mit. Ein
 * untergeschobenes Formular koennte sonst "Neues Token erzeugen" ausloesen;
 * danach beantwortet der Endpunkt jeden Virtuellen Ausgang mit 403 - und ein
 * Virtueller Ausgang wertet die Antwort nicht aus, der Ausfall bliebe still.
 *
 * Fail closed: ohne hinterlegtes Token gibt es nichts zu vergleichen, und
 * hash_equals('', '') waere wahr.
 */
function ak_formtoken($cfg)
{
    $basis = (string) (isset($cfg['aktionstoken']) ? $cfg['aktionstoken'] : '');
    if (trim($basis) === '') {
        return '';
    }
    return hash_hmac('sha256', 'formular-v1', $basis);
}

function ak_formtoken_gueltig($cfg, $eingang)
{
    $soll = ak_formtoken($cfg);
    if ($soll === '' || !is_string($eingang) || $eingang === '') {
        return false;
    }
    return hash_equals($soll, $eingang);
}

/**
 * Themen-Praefix pruefen - EINE Stelle fuer Formular und Sicherung (Befund
 * MQTT M6). Nicht leer, nur A-Z a-z 0-9 _ - /, kein Schraegstrich am Anfang
 * oder Ende, keine zwei hintereinander, hoechstens 64 Zeichen; # und +
 * fallen damit ebenso heraus wie Leerzeichen. Der Dienst prueft dasselbe
 * (praefix_gueltig() in bin/ankersolix.py).
 */
function ak_topic_gueltig($s)
{
    if (!is_string($s) || trim($s) === '') {
        return false;
    }
    if (!preg_match('#^[A-Za-z0-9_/\-]{1,64}\z#', $s)) {
        return false;
    }
    return $s[0] !== '/' && substr($s, -1) !== '/' && strpos($s, '//') === false;
}

/* ---------------- Zwischenspeicher lesen ---------------- */

function ak_loxone()
{
    return ak_json_lesen(ak_paths()['datadir'] . '/loxone.json');
}

function ak_zustand()
{
    return ak_json_lesen(ak_paths()['datadir'] . '/zustand.json');
}

/**
 * Der VOLLSTAENDIGE Zwischenspeicher, so wie ihn die Anker-Cloud geliefert
 * hat - mit den echten Feldnamen.
 *
 * Bis 0.9.6 gab es diese Funktion zwar, aber sie wurde von keiner Zeile
 * aufgerufen. Der Knopf "Rohdaten als JSON ansehen" zeigte statt dessen das
 * bereits umgesetzte Abbild mit den Namen DIESES Plugins - also genau nicht
 * das, wofuer die Hilfe ihn ankuendigt ("dort steht, wie die Felder bei Ihnen
 * wirklich heissen").
 *
 * Diese Daten gehen NICHT ueber den tokengeschuetzten Endpunkt hinaus: der
 * Block 'account' traegt die Kontokennung. Sie sind nur im angemeldeten
 * Bereich zu sehen.
 */
function ak_cache()
{
    return ak_json_lesen(ak_paths()['datadir'] . '/cache.json');
}

/** Anlagen aus dem Abbild, 1-basiert. */
function ak_anlagen()
{
    $l = ak_loxone();
    return isset($l['anlagen']) && is_array($l['anlagen']) ? $l['anlagen'] : array();
}

function ak_geraete()
{
    $l = ak_loxone();
    return isset($l['geraete']) && is_array($l['geraete']) ? $l['geraete'] : array();
}

/**
 * Alter des Abbilds in Sekunden, oder -1 wenn es keines gibt.
 *
 * Der Zeitstempel wird vom Dienst NUR nach einem erfolgreichen Abruf
 * fortgeschrieben. Bis 0.9.6 geschah das bei jedem Lauf, auch nach einer
 * Fehlerantwort der Cloud - die im Reiter "Einbindung in Loxone" beschriebene
 * Ausfallerkennung ueber ALTER konnte damit nie ansprechen.
 */
function ak_alter()
{
    $l = ak_loxone();
    // ts 0 heisst "noch nie" (Befund Code 3): der Dienst schreibt 0, solange
    // kein Abruf gelungen ist.
    $ts = isset($l['ts']) ? (int) $l['ts'] : 0;
    return $ts > 0 ? max(0, time() - $ts) : -1;
}

/**
 * Der Abruftakt, wie ihn der Dienst faehrt: config() in bin/ankersolix.py
 * nimmt die Vorgabe, wenn der Wert fehlt oder keine Zahl ist, und kappt auf
 * die Grenzen aus ak_zahlgrenzen(). Dieselbe Rechnung hier - sonst misst OK
 * gegen einen Takt, den der Dienst gar nicht faehrt.
 */
function ak_takt_wirksam($cfg)
{
    $v = ak_vorgaben();
    $g = ak_zahlgrenzen();
    $w = (is_array($cfg) && isset($cfg['intervall'])) ? $cfg['intervall'] : null;
    if ($w === null || $w === '' || is_bool($w) || !is_numeric($w)) {
        $w = $v['intervall'];
    }
    return max($g['intervall'][0], min($g['intervall'][1], (int) $w));
}

/**
 * Ab diesem ALTER meldet der Endpunkt OK=0: dem Dreifachen des Abruftakts
 * (Entscheidung des Hausherrn 29.09.2026). ALTER selbst bleibt unveraendert.
 */
function ak_ok_grenze($cfg)
{
    return 3 * ak_takt_wirksam($cfg);
}

/* ---------------- Laeuft gerade eine Aktualisierung? ---------------- */

/**
 * Der Ablageort der Marke: NEBEN dem Datenordner, nicht darin.
 *
 * purge_installation loescht data/plugins/<ordner>/ bei jedem Upgrade
 * (Regeln/06); eine Marke darin waere genau dann weg, wenn sie gebraucht wird.
 */
function ak_upgrade_marke()
{
    $d = ak_paths()['datadir'];
    return dirname($d) . '/' . basename($d) . '.upgrade_laeuft';
}

/**
 * preupgrade.sh legt die Marke als Erstes an, postinstall.sh entfernt sie per
 * trap. Dazwischen ist config/plugins/<ordner>/ abgeraeumt - und was die
 * Oberflaeche in dieser Zeit anrichtet, ist gemessen (WSL, 18.09.2026,
 * Pruefung-AnkerSolix-0.9.18):
 *
 *   Fall L4  Ein Speichern schreibt zugang.json mit LEEREM Passwort. Die
 *            Kontofelder sind in der Luecke leer, weil die Datei fehlt, und
 *            ein leeres Passwortfeld loescht sonst absichtlich nichts - hier
 *            gibt es aber nichts mehr, was es bewahren koennte.
 *            postinstall.sh spielt die Sicherung danach NICHT ein: die Datei
 *            hat "Inhalt". Das Anker-Kontopasswort war nach dem Upgrade fort.
 *   Fall L5  Danach startete der Knopf "Dienst starten" den Dienst mitten in
 *            der Aktualisierung, mit ebendieser leeren Zugangsdatei.
 *   Fall G8  Dasselbe Speichern AUSSERHALB der Luecke haelt Passwort und
 *            Aktionstoken. Der Schaden haengt an der Luecke, nicht am Knopf.
 *
 * Deshalb sperrt diese Linie die Oberflaeche - wie Intercom 2.2.11, anders
 * als Sprachsteuerung 0.11.7, wo nichts verlorenging (Regeln/06: das ist eine
 * Messung, keine Regel).
 *
 * Aelter als eine Stunde oder unlesbar gilt die Marke nicht: eine
 * abgebrochene Installation darf die Seite nicht fuer immer stilllegen.
 */
function ak_upgrade_laeuft()
{
    $f = ak_upgrade_marke();
    if (!@is_file($f)) {
        return false;
    }
    $roh = @file_get_contents($f);
    if ($roh === false) {
        return false;
    }
    $roh = trim((string) $roh);
    if (!preg_match('/^[0-9]{1,12}\z/', $roh)) {
        return false;
    }
    $alter = time() - (int) $roh;
    // Ein paar Minuten "Zukunft" sind eine nachgestellte Uhr, keine Luege.
    return $alter > -300 && $alter < 3600;
}

/* ---------------- Dienst ---------------- */

/**
 * Ist die Prozessnummer $pid der Dienst DIESES Plugins?
 *
 * Argumentweise (Regeln/03, "Prozesse argumentweise erkennen"), nicht ueber
 * eine Teilzeichenkette. Bis 0.9.17 stand hier
 *     strpos($cmd, 'ankersolix.py') !== false
 * und das hielt jeden Prozess fuer den Dienst, in dessen Befehlszeile der Name
 * irgendwo vorkommt: einen Editor mit der Datei offen, ein Sicherungsskript,
 * das den Ordner durchsucht, den Einmallauf der eigenen Oberflaeche. In WSL
 * gemessen (Pruefung-AnkerSolix-0.9.17, Fall 8): fuer einen fremden Prozess
 * "python3 -c … <dienstpfad>", dessen Nummer in der PID-Datei stand, gab
 * ak_dienst_pid() dessen Nummer zurueck - die Kachel meldete "Dienst laeuft".
 *
 * Ein Treffer hat GENAU zwei Argumente: argv[0] ist ein Python, argv[1] ist
 * genau der eigene Dienstpfad. bin/dienst.sh startet den Dauerlaeufer an genau
 * einer Stelle als  venv/bin/python3 <bindir>/ankersolix.py; die Einmallaeufe
 * (--einmal, --selbsttest, --vorgaben, --freigeben) haben ein drittes Argument
 * und sind kein laufender Dienst.
 *
 * Der zweite Vergleich ueber realpath() deckt den Fall ab, dass der Dienst
 * ueber einen anderen Pfad auf dieselbe Datei gestartet wurde: bin/dienst.sh
 * loest seinen Ablageort mit readlink -f auf, ak_paths() baut ihn aus
 * LBHOMEDIR. Ohne ihn meldete die Oberflaeche "gestoppt", waehrend der Dienst
 * laeuft.
 */
function ak_ist_dienst($pid)
{
    $pid = (int) $pid;
    if ($pid <= 0) {
        return false;
    }
    $roh = @file_get_contents('/proc/' . $pid . '/cmdline');
    if (!is_string($roh) || $roh === '') {
        return false;
    }
    // Die Befehlszeile ist eine Folge von Argumenten, jedes mit einem Nullbyte
    // abgeschlossen; das letzte Stueck nach dem Trennen ist deshalb leer.
    $teile = explode("\0", $roh);
    if ($teile[count($teile) - 1] === '') {
        array_pop($teile);
    }
    if (count($teile) !== 2) {
        return false;
    }
    $a0 = basename($teile[0]);
    if ($a0 !== 'python' && strpos($a0, 'python3') !== 0) {
        return false;
    }
    $soll = ak_paths()['bindir'] . '/ankersolix.py';
    if ($teile[1] === $soll) {
        return true;
    }
    $r1 = @realpath($teile[1]);
    $r2 = @realpath($soll);
    return $r1 !== false && $r2 !== false && $r1 === $r2;
}

function ak_dienst_pid()
{
    $f = ak_paths()['datadir'] . '/dienst.pid';
    if (!is_file($f)) {
        return 0;
    }
    $pid = (int) trim((string) @file_get_contents($f));
    if ($pid <= 0 || !is_dir('/proc/' . $pid)) {
        return 0;
    }
    // Nummernrecycling und fremde Prozesse ausschliessen.
    return ak_ist_dienst($pid) ? $pid : 0;
}

function ak_dienst_soll()
{
    return is_file(ak_paths()['datadir'] . '/soll_laufen') ? 1 : 0;
}

/** Der letzte Start ist gescheitert (Merker aus bin/dienst.sh). */
function ak_start_gescheitert()
{
    return is_file(ak_paths()['datadir'] . '/start_gescheitert');
}

/**
 * Wie oft der Minutenwaechter den Dienst schon aufgesammelt hat.
 *
 * Ein Dienst, den der Waechter stuendlich neu startet, sieht in der Kachel
 * "Dienst laeuft" genauso gesund aus wie einer, der seit Wochen durchlaeuft.
 * Rueckgabe: array(anzahl, zeitpunkt).
 */
function ak_waechter_stand()
{
    $f = ak_paths()['datadir'] . '/waechter.txt';
    if (!is_file($f)) {
        return array(0, '');
    }
    $z = explode("\n", (string) @file_get_contents($f));
    return array((int) trim(isset($z[0]) ? $z[0] : '0'), trim(isset($z[1]) ? $z[1] : ''));
}

/** $befehl ist 'start', 'stop' oder 'restart'. Rueckgabe: array(ok, Ausgabe) */
function ak_dienst($befehl)
{
    if (!in_array($befehl, array('start', 'stop', 'restart'), true)) {
        return array(0, ak_t('EINST.DIENST_UNBEKANNT'));
    }
    $skript = ak_paths()['bindir'] . '/dienst.sh';
    if (!is_file($skript)) {
        return array(0, sprintf(ak_t('EINST.DIENST_SKRIPT_FEHLT'), $skript));
    }
    $ausgabe = array();
    $code = 0;
    @exec(escapeshellcmd($skript) . ' ' . escapeshellarg($befehl) . ' 2>&1', $ausgabe, $code);
    if ($befehl === 'stop' && $code === 0) {     // angehalten: kein Ausfall gilt mehr als gemeldet
        $f = ak_paths()['datadir'] . '/melde_merker.json';
        $m = json_decode(meld_merker_lesen($f), true);
        if (is_array($m)) { meld_merker_schreiben($f, json_encode(array('ausfall' => 0, 'notify_abruf_alt' => 0, 'ansage_noch' => null, 'glocke_noch' => null) + $m)); }
    }
    return array($code === 0 ? 1 : 0, implode("\n", $ausgabe));
}

/** Fassung der Python-Bibliothek in der virtuellen Umgebung, oder ''. */
function ak_bibliothek_fassung()
{
    $py = ak_paths()['bindir'] . '/venv/bin/python3';
    if (!is_file($py)) {
        return '';
    }
    $ausgabe = array();
    @exec(escapeshellcmd($py) . ' -c ' . escapeshellarg(
        'import importlib.metadata as m; print(m.version("anker-solix-api"))'
    ) . ' 2>/dev/null', $ausgabe);
    return trim(implode('', $ausgabe));
}

/** Ausgabe von ankersolix.py --selbsttest. */
function ak_selbsttest()
{
    $p = ak_paths();
    $py = $p['bindir'] . '/venv/bin/python3';
    $skript = $p['bindir'] . '/ankersolix.py';
    if (!is_file($py) || !is_file($skript)) {
        return "[FEHL] Die virtuelle Python-Umgebung oder ankersolix.py fehlt.\n"
             . "       Erwartet: " . $py . "\n"
             . "                 " . $skript . "\n"
             . "       Abhilfe: Plugin neu installieren; die Installation legt beides an.";
    }
    $ausgabe = array();
    @exec(escapeshellcmd($py) . ' ' . escapeshellarg($skript) . ' --selbsttest 2>&1', $ausgabe);
    return implode("\n", $ausgabe);
}

/** Die Vorgabeliste des Dienstes - fuer den Abgleich mit ak_vorgaben(). */
function ak_dienst_vorgaben()
{
    $p = ak_paths();
    $py = $p['bindir'] . '/venv/bin/python3';
    $skript = $p['bindir'] . '/ankersolix.py';
    if (!is_file($py) || !is_file($skript)) {
        return null;
    }
    $ausgabe = array();
    @exec(escapeshellcmd($py) . ' ' . escapeshellarg($skript) . ' --vorgaben 2>/dev/null', $ausgabe);
    $d = json_decode(implode('', $ausgabe), true);
    return is_array($d) ? $d : null;
}

/**
 * Vorgaben hier und im Dienst gegeneinander halten.
 *
 * Fast jedes Plugin dieser Reihe fuehrt die Liste zweimal - einmal in PHP fuer
 * die Oberflaeche, einmal in der Sprache des Dienstes. Pflicht ist nicht, das
 * zusammenzulegen, sondern diese Pruefzeile: sie faellt auf, sobald eine der
 * beiden Listen fortgeschrieben wird und die andere nicht.
 *
 * Rueckgabe: array(stand, text)
 */
function ak_vorgaben_abgleich()
{
    $dienst = ak_dienst_vorgaben();
    if ($dienst === null) {
        return array(-1, ak_t('TEST.A_VORGABEN_UNBEKANNT'));
    }
    $hier = ak_vorgaben_dienst();
    $nur_hier = array_diff(array_keys($hier), array_keys($dienst));
    $nur_dort = array_diff(array_keys($dienst), array_keys($hier));
    $andere = array();
    foreach ($hier as $k => $v) {
        if (!array_key_exists($k, $dienst) || is_array($v)) {
            continue;
        }
        // Lose vergleichen: JSON kennt 0 und "0" nicht auseinander.
        if ((string) $v !== (string) $dienst[$k]) {
            $andere[] = $k . ' (' . var_export($v, true) . ' / ' . var_export($dienst[$k], true) . ')';
        }
    }
    if (!$nur_hier && !$nur_dort && !$andere) {
        return array(1, sprintf(ak_t('TEST.A_VORGABEN_OK'), count($hier)));
    }
    $t = array();
    if ($nur_hier) { $t[] = ak_t('TEST.A_VORGABEN_NUR_PHP') . ': ' . implode(', ', $nur_hier); }
    if ($nur_dort) { $t[] = ak_t('TEST.A_VORGABEN_NUR_PY') . ': ' . implode(', ', $nur_dort); }
    if ($andere)   { $t[] = ak_t('TEST.A_VORGABEN_ANDERS') . ': ' . implode(', ', $andere); }
    return array(0, implode(' | ', $t));
}

/**
 * Trockenlauf: was ein Schreibbefehl TAETE, ohne ihn abzusetzen.
 *
 * Die Stufe vor dem ersten echten Befehl. Sie oeffnet keine Verbindung und
 * braucht keinen laufenden Dienst - gerade dann will man es wissen. Geprueft
 * werden dieselben Sperren in derselben Reihenfolge wie in
 * befehl_ausfuehren() in bin/ankersolix.py.
 *
 * Rueckgabe: array von array(stand, text). stand: 1 = ginge durch,
 * 0 = wuerde abgewiesen, -1 = Hinweis.
 */
function ak_trockenlauf($aktion, $anlage, $wert, $sn = '')
{
    /* Seit 0.9.32 alle sieben Befehle des Endpunkts (K18) - mit derselben
     * Bereichspruefung wie der Dienst (einspeisegrenze 0-20000 W,
     * notstromreserve 0-100, pvlimit 0-800 W und Seriennummer Pflicht) und der
     * Zeile zur Betriebsart bei der Hauslast (K24, E-E19). Befehlsziel ist nur
     * eine Solarbank - genau die waehlt speicher_waehlen() im Dienst; ein
     * Geraet "solarbank_pps" steht als eigene Zeile "nur lesend" da (K23 in
     * umgekehrter Richtung: die Bibliothek kann es nicht steuern). */
    $cfg = ak_config(true);
    $zeilen = array();
    $anlagen = ak_anlagen();
    $nr = (string) (int) $anlage;

    $zeilen[] = empty($cfg['steuerung_ein'])
        ? array(0, ak_t('TROCKEN.STEUERUNG_AUS'))
        : array(1, ak_t('TROCKEN.STEUERUNG_EIN'));

    $pid = ak_dienst_pid();
    $zeilen[] = $pid === 0
        ? array(0, ak_t('TROCKEN.DIENST_TOT'))
        : array(1, sprintf(ak_t('TROCKEN.DIENST_LAEUFT'), $pid));

    if (!isset($anlagen[$nr])) {
        $zeilen[] = array(0, sprintf(ak_t('TROCKEN.ANLAGE_UNBEKANNT'), $nr, count($anlagen)));
        return $zeilen;
    }
    $an = $anlagen[$nr];
    $zeilen[] = array(1, sprintf(ak_t('TROCKEN.ANLAGE'), $nr, $an['name']));

    if ($aktion === 'pvlimit') {
        // Die Wechselrichter-Begrenzung gilt EINEM Geraet (Seriennummer Pflicht).
        $alle = ak_geraete();
        $w = (int) $wert;
        if ((string) $sn === '' || !isset($alle[$sn])) {
            $zeilen[] = array(0, ak_t('TROCKEN.SN_FEHLT'));
        } else {
            $g = $alle[$sn];
            $zeilen[] = array(1, sprintf(ak_t('TROCKEN.GERAET'), $g['name'], $sn,
                (int) $g['generation'] > 0 ? (int) $g['generation'] : '?'));
        }
        $zeilen[] = array(-1, sprintf(ak_t('TROCKEN.WEG'), ak_befehlsweg($aktion, 0)));
        $zeilen[] = ($w < 0 || $w > 800)
            ? array(0, sprintf(ak_t('TROCKEN.AUSSER_BEREICH'), $w, 0, 800, 'W'))
            : array(1, sprintf(ak_t('TROCKEN.IN_BEREICH'), $w, 0, 800, 'W'));
        return array_merge($zeilen, ak_trockenlauf_bremse($cfg, false));
    }

    // Welches Geraet bekaeme den Befehl, und ueber welchen Weg?
    $speicher = array();
    foreach (ak_geraete() as $gsn => $g) {
        if ((string) $g['site_id'] !== (string) $an['site_id']) {
            continue;
        }
        if ($g['typ'] === 'solarbank') {
            $speicher[$gsn] = $g;
        } elseif ($g['typ'] === 'solarbank_pps') {
            $zeilen[] = array(-1, sprintf(ak_t('TROCKEN.PPS_NUR_LESEND'), $g['name'], $gsn));
        }
    }
    if (!$speicher) {
        $zeilen[] = array(0, ak_t('TROCKEN.KEIN_SPEICHER'));
        return $zeilen;
    }
    ksort($speicher);
    $gsn = (string) key($speicher);
    $g = $speicher[$gsn];
    $gen = (int) $g['generation'];
    $zeilen[] = array(1, sprintf(ak_t('TROCKEN.GERAET'), $g['name'], $gsn, $gen > 0 ? $gen : '?'));
    $zeilen[] = array(-1, sprintf(ak_t('TROCKEN.WEG'), ak_befehlsweg($aktion, $gen)));

    // Innerhalb der Schrittweite ginge nichts hinaus (Nr. 21): dann ist die
    // Schreibbremse nicht im Weg, und die Bremszeile entfaellt.
    $schritt_unveraendert = false;
    if ($aktion === 'hauslast') {
        $w = (int) $wert;
        list($lo, $hi) = ak_grenzen($cfg, $nr);
        $zeilen[] = ($w < $lo || $w > $hi)
            ? array(0, sprintf(ak_t('TROCKEN.AUSSER_GRENZEN'), $w, $lo, $hi))
            : array(1, sprintf(ak_t('TROCKEN.IN_GRENZEN'), $w, $lo, $hi));
        $soll = isset($an['sollwert']) ? $an['sollwert'] : null;
        if ($soll !== null && (int) $cfg['schrittweite'] > 0
            && abs($w - (int) $soll) < (int) $cfg['schrittweite']) {
            $zeilen[] = array(-1, sprintf(ak_t('TROCKEN.SCHRITTWEITE'),
                abs($w - (int) $soll), (int) $cfg['schrittweite']));
            $schritt_unveraendert = true;
        }
        if ($gen >= 2 && !$schritt_unveraendert) {
            // K24: wie hauslast_modus() im Dienst, hier nur nach dem Abbild.
            $m = isset($an['modus']) ? $an['modus'] : null;
            if ($m === null || (int) $m === 0) {
                $zeilen[] = array(-1, ak_t('TROCKEN.MODUS_HAUSLAST_UNBEKANNT'));
            } elseif (in_array((int) $m, array(2, 3), true)) {
                $zeilen[] = array(1, sprintf(ak_t('TROCKEN.MODUS_HAUSLAST_OK'), (int) $m));
            } else {
                $zeilen[] = array(0, sprintf(ak_t('TROCKEN.MODUS_HAUSLAST_NEIN'), (int) $m));
            }
        }
    } elseif ($aktion === 'modus') {
        $modi = ak_modi_erlaubt($an);
        $zeilen[] = in_array((string) $wert, $modi, true)
            ? array(1, sprintf(ak_t('TROCKEN.MODUS_OK'), (string) $wert))
            : array(0, sprintf(ak_t('TROCKEN.MODUS_UNZULAESSIG'), (string) $wert, implode(', ', $modi)));
        if ($gen > 0 && $gen < 2) {
            $zeilen[] = array(0, ak_t('TROCKEN.MODUS_GEN1'));
        }
    } elseif ($aktion === 'reserve') {
        $stufen = isset($g['cutoff_stufen']) && is_array($g['cutoff_stufen']) ? $g['cutoff_stufen'] : array();
        if (!$stufen) {
            $zeilen[] = array(-1, ak_t('TROCKEN.STUFEN_UNBEKANNT'));
        } else {
            $zeilen[] = in_array((int) $wert, array_map('intval', $stufen), true)
                ? array(1, sprintf(ak_t('TROCKEN.STUFE_OK'), (int) $wert))
                : array(0, sprintf(ak_t('TROCKEN.STUFE_UNZULAESSIG'), (int) $wert, implode(', ', $stufen)));
        }
    } elseif ($aktion === 'einspeisung') {
        $zeilen[] = in_array((string) $wert, array('ein', 'aus'), true)
            ? array(1, sprintf(ak_t('TROCKEN.EINSPEISUNG_OK'), (string) $wert))
            : array(0, ak_t('TROCKEN.EINSPEISUNG_WERT'));
    } elseif ($aktion === 'einspeisegrenze' || $aktion === 'notstromreserve') {
        $w = (int) $wert;
        list($gu, $go, $einheit) = $aktion === 'einspeisegrenze' ? array(0, 20000, 'W') : array(0, 100, 'Proz.');
        $zeilen[] = ($w < $gu || $w > $go)
            ? array(0, sprintf(ak_t('TROCKEN.AUSSER_BEREICH'), $w, $gu, $go, $einheit))
            : array(1, sprintf(ak_t('TROCKEN.IN_BEREICH'), $w, $gu, $go, $einheit));
    }
    return array_merge($zeilen, ak_trockenlauf_bremse($cfg, $schritt_unveraendert));
}

/** Welcher Bibliotheksaufruf traefe dieses Geraet? */
function ak_befehlsweg($aktion, $generation)
{
    switch ($aktion) {
        case 'hauslast':
            return $generation >= 2 ? 'set_sb2_home_load(preset=...)' : 'set_home_load(preset=...)';
        case 'modus':
            return $generation >= 2 ? 'set_sb2_home_load(usage_mode=...)' : '-';
        case 'reserve':
            return 'get_power_cutoff() + set_power_cutoff(setId=...)';
        case 'einspeisung':
        case 'einspeisegrenze':
            return 'set_station_parm(gridExport=..., gridExportLimit=...)';
        case 'notstromreserve':
            return 'set_station_parm(socReserve=...)';
        case 'pvlimit':
            return 'set_device_pv_power(limit=...)';
    }
    return '-';
}

/** Grenzen fuer die Hauslast: je Anlage, sonst die allgemeinen. */
function ak_grenzen($cfg, $nummer)
{
    $lo = (int) $cfg['hauslast_min'];
    $hi = (int) $cfg['hauslast_max'];
    $g = isset($cfg['anlagen_grenzen']) && is_array($cfg['anlagen_grenzen']) ? $cfg['anlagen_grenzen'] : array();
    $k = (string) (int) $nummer;
    if (isset($g[$k]) && is_array($g[$k])) {
        if (isset($g[$k]['min']) && $g[$k]['min'] !== '') { $lo = (int) $g[$k]['min']; }
        if (isset($g[$k]['max']) && $g[$k]['max'] !== '') { $hi = (int) $g[$k]['max']; }
    }
    return array($lo, $hi);
}

/**
 * Welche Betriebsarten diese Anlage annimmt.
 *
 * Der Dienst fragt sie beim Geraet ab (solarbank_usage_mode_options) und legt
 * sie ins Abbild. Eine fest eingetragene Liste waere eine Behauptung ueber
 * fremde Hardware: welchen Modus ein Geraet kann, weiss nur das Geraet.
 * Solange nichts gemeldet wurde, gilt die Liste der Bibliotheksfassung.
 */
function ak_modi_erlaubt($anlage)
{
    if (isset($anlage['modi_erlaubt']) && is_array($anlage['modi_erlaubt']) && $anlage['modi_erlaubt']) {
        return array_values($anlage['modi_erlaubt']);
    }
    return array_keys(ak_modi());
}

/**
 * Betriebsarten: Name -> Zahl der Bibliothek.
 *
 * Die Zahlen stammen aus SolarbankUsageMode (apitypes.py) und sind dort so
 * festgelegt. 4 (Notstrom) fehlt absichtlich: der Enum-Kommentar sagt
 * ausdruecklich, dass dieser Modus nur den Zustand abbildet und sich nicht
 * ueber den Zeitplan setzen laesst.
 */
function ak_modi()
{
    return array(
        'eigenverbrauch' => 1,   // smartmeter
        'steckdosen'     => 2,   // smartplugs
        'manuell'        => 3,   // manual
        'zeitplan'       => 5,   // use_time
        'smart'          => 7,   // smart
        'zeitfenster'    => 8,   // time_slot - fuer dynamische Tarife
    );
}

function ak_letzter_schreibbefehl()
{
    $f = ak_paths()['datadir'] . '/letzter_schreibbefehl';
    return is_file($f) ? (int) @file_get_contents($f) : 0;
}

/* ---------------- Sofortabruf-Bremse (Verbesserung a3 / X-7, 30.09.2026) ----
 *
 * Ein Sofortabruf holt ALLES neu aus der Cloud. Bis 0.9.23 reihte jeder
 * Aufruf von aktion=abruf einen ein - ein flatternder Ausgang in Loxone trieb
 * das Konto so in die 429-Sperre, und die trifft auch die Messwerte.
 * Jetzt hoechstens einer je ak_abruf_abstand() Sekunden. Der Merker liegt im
 * Datenordner und wird unter flock gelesen und geschrieben; laesst er sich
 * nicht oeffnen oder schreiben, faellt die Bremse GESCHLOSSEN aus (Rahmen
 * X-7, Bauform EVCC 0.9.34).
 */
function ak_abruf_abstand()
{
    return 30;
}

/**
 * Rueckgabe: 0 = frei (und jetzt vermerkt), > 0 = noch so viele Sekunden
 * warten, -1 = Merker nicht nutzbar (der Aufrufer weist ab).
 * Eine zurueckgestellte Uhr sperrt hoechstens ak_abruf_abstand() Sekunden.
 */
function ak_abruf_bremse()
{
    $p = ak_paths();
    $abstand = ak_abruf_abstand();
    $f = $p['datadir'] . '/abruf_bremse';
    $fh = is_dir($p['datadir']) ? @fopen($f, 'c+') : false;
    if ($fh === false || !@flock($fh, LOCK_EX)) {
        if ($fh !== false) {
            @fclose($fh);
        }
        ak_log_wenn_neu('abruf_bremse', 'Der Merker der Sofortabruf-Bremse (' . $f . ') laesst sich '
            . 'nicht oeffnen - aktion=abruf wird mit 503 abgewiesen, bis das behoben ist.');
        return -1;
    }
    $roh = trim((string) stream_get_contents($fh));
    $letzt = preg_match('/^[0-9]{1,12}\z/', $roh) ? (int) $roh : 0;
    $jetzt = time();
    $rest = $letzt > 0 ? min($abstand, $letzt + $abstand - $jetzt) : 0;
    if ($rest > 0) {
        @flock($fh, LOCK_UN);
        @fclose($fh);
        return $rest;
    }
    $neu = (string) $jetzt;
    $ok = @ftruncate($fh, 0) && @rewind($fh) && @fwrite($fh, $neu) === strlen($neu) && @fflush($fh);
    @flock($fh, LOCK_UN);
    @fclose($fh);
    if (!$ok) {
        ak_log_wenn_neu('abruf_bremse', 'Der Merker der Sofortabruf-Bremse (' . $f . ') laesst sich '
            . 'nicht schreiben - aktion=abruf wird mit 503 abgewiesen, bis das behoben ist.');
        return -1;
    }
    return 0;
}

/* ---------------- Gleichwert-Unterdrueckung (X-7) ----------------
 *
 * B-Nachzug 01.10.2026, Entscheidungen Nr. 16 (AnkerSolix) und Nr. 19;
 * Vorbild EVCC 0.9.37 (webfrontend/html/index.php, Befehlsbremse), Marstek
 * 1.1.19 und Heimkino (vb_hk2_bau). Ein Sollwert-Befehl des Endpunkts mit
 * DEMSELBEN Wert geht innerhalb von 60 s nicht erneut in die Warteschlange
 * (HTTP 200, UNVERAENDERT=1). Bis 0.9.24 reihte ein Loxone-Ausgang, der
 * denselben Wert wiederholt, jeden Aufruf ein; der Dienst schickte ihn erneut
 * an die Cloud, oder die Schreibbremse wies ihn mit OK=0 (HTTP 500) ab.
 * Ein anderer Wert geht sofort hinaus - ein zusaetzliches 429 gibt es nicht
 * (Nr. 16); Schreibbremse und Schrittweite des Dienstes bleiben. */

/** Fenster der Gleichwert-Unterdrueckung in Sekunden. */
function ak_gleichwert_fenster()
{
    return 60;
}

/**
 * Merkerschluessel eines Befehls, '' fuer alle nicht betroffenen.
 *
 * Betroffen sind die Sollwert-Befehle (Nr. 19: Modus, Grenzen, Ein/Aus):
 * hauslast, modus, reserve, einspeisung, einspeisegrenze, notstromreserve,
 * pvlimit. Nicht abruf (Ereignis mit eigener 30-s-Bremse). Der Schluessel
 * traegt Anlage (als Zahl, "01" = "1" wie im Dienst) und Seriennummer: ein
 * Befehl an ein anderes Geraet ist ein anderer Sollwert.
 */
function ak_gleichwert_schluessel($befehl)
{
    $aktion = (is_array($befehl) && isset($befehl['aktion'])) ? (string) $befehl['aktion'] : '';
    if (!in_array($aktion, array('hauslast', 'modus', 'reserve', 'einspeisung',
                                 'einspeisegrenze', 'notstromreserve', 'pvlimit'), true)) {
        return '';
    }
    return $aktion . '|' . (isset($befehl['anlage']) ? (int) $befehl['anlage'] : 1)
         . '|' . (isset($befehl['sn']) ? (string) $befehl['sn'] : '');
}

/** Der verglichene Wert eines Befehls: watt, prozent oder wert. */
function ak_gleichwert_wert($befehl)
{
    foreach (array('watt', 'prozent', 'wert') as $k) {
        if (is_array($befehl) && isset($befehl[$k])) {
            return $k . '=' . (string) $befehl[$k];
        }
    }
    return '';
}

/**
 * Den Merker oeffnen und sperren. Rueckgabe: Dateizeiger oder false.
 *
 * Die Sperre bleibt waehrend des Einreihens und Wartens gehalten (wie EVCC):
 * zwei gleichzeitige gleiche Aufrufe reihen so nur einmal ein. "e"
 * (close-on-exec) wie im Heimkino-Bau, falls je ein Kindprozess entsteht.
 * Angelegt wird nur der Merker selbst, kein Ordner: ohne Datenordner -
 * false, und der Endpunkt faellt geschlossen aus (503).
 */
function ak_gleichwert_oeffnen()
{
    $p = ak_paths();
    $f = $p['datadir'] . '/befehl_gleichwert.json';
    $fh = is_dir($p['datadir']) ? @fopen($f, 'c+e') : false;
    if ($fh !== false && !@flock($fh, LOCK_EX)) {
        @fclose($fh);
        $fh = false;
    }
    if ($fh === false) {
        ak_log_wenn_neu('gleichwert', 'Der Merker der Gleichwert-Unterdrueckung (' . $f . ') laesst sich '
            . 'nicht oeffnen - schaltende Befehle werden mit 503 abgewiesen, bis das behoben ist. '
            . 'Pruefen: Datenordner, Platz und Eigentuemer (loxberry).');
    }
    return $fh;
}

/** Den gesperrten Merker lesen; Unlesbares gilt als leer (dann geht der
 * Befehl hinaus - im Zweifel senden, nie still verschlucken). */
function ak_gleichwert_lesen($fh)
{
    @rewind($fh);
    $d = json_decode((string) stream_get_contents($fh), true);
    return is_array($d) ? $d : array();
}

/** Sekunden seit DEMSELBEN Wert, -1 wenn ein anderer Wert gemerkt ist oder
 * der gemerkte nicht im Fenster liegt (eine zurueckgestellte Uhr haelt
 * nichts zurueck). */
function ak_gleichwert_seit($merker, $schluessel, $wert)
{
    if ($schluessel === '' || !isset($merker[$schluessel]) || !is_array($merker[$schluessel])) {
        return -1;
    }
    $e = $merker[$schluessel];
    if (!isset($e['w'], $e['t']) || (string) $e['w'] !== (string) $wert) {
        return -1;
    }
    $seit = time() - (int) $e['t'];
    return ($seit >= 0 && $seit < ak_gleichwert_fenster()) ? $seit : -1;
}

/**
 * Der Merker nach einem Befehl: bestaetigt (ok=1) - der eigene Wert mit
 * Zeit; abgelehnt oder ohne Antwort (0/2) - der eigene Eintrag faellt weg,
 * ein Wiederholen geht dann hinaus. Eintraege ausserhalb des Fensters
 * werden nicht mitgeschleppt.
 */
function ak_gleichwert_nachher($merker, $schluessel, $wert, $gelungen)
{
    $jetzt = time();
    foreach ($merker as $k => $e) {
        $alter = (is_array($e) && isset($e['t'])) ? $jetzt - (int) $e['t'] : -1;
        if ($alter < 0 || $alter >= ak_gleichwert_fenster()) {
            unset($merker[$k]);
        }
    }
    if (strpos($schluessel, 'modus|') === 0) {
        $anlage = 'hauslast|' . explode('|', $schluessel)[1] . '|';
        foreach (array_keys($merker) as $k) {
            if (strpos((string) $k, $anlage) === 0) {
                unset($merker[$k]);
            }
        }
    }
    if ($schluessel !== '') {
        if ($gelungen) {
            $merker[$schluessel] = array('w' => (string) $wert, 't' => $jetzt);
        } else {
            unset($merker[$schluessel]);
        }
    }
    return $merker;
}

/** Den Merker schreiben (ausser bei null), entsperren und schliessen.
 * Erfolg nur bei vollstaendig geschriebenem Inhalt (Fehlerklasse 1). */
function ak_gleichwert_schliessen($fh, $merker)
{
    $ok = true;
    if ($merker !== null) {
        $roh = (string) json_encode($merker);
        $ok = @ftruncate($fh, 0) && @rewind($fh) && @fwrite($fh, $roh) === strlen($roh) && @fflush($fh);
        if (!$ok) {
            ak_log_wenn_neu('gleichwert_schreiben', 'Der Merker der Gleichwert-Unterdrueckung liess sich '
                . 'nicht schreiben - ein gleicher Befehl geht dann erneut hinaus. '
                . 'Pruefen: Platz und Eigentuemer (loxberry).');
        }
    }
    @flock($fh, LOCK_UN);
    @fclose($fh);
    return $ok;
}

/**
 * Den Merker nach einem Befehl aus dem Reiter Test nachfuehren.
 *
 * Der Reiter Test unterdrueckt nichts (ein Mensch drueckt den Knopf
 * bewusst). Er fuehrt den Merker aber nach: sonst wuerde ein Loxone-Befehl,
 * der kurz zuvor denselben Wert setzte, nach einem anderen Wert aus dem
 * Reiter Test noch 60 s lang unterdrueckt. Laesst sich der Merker nicht
 * oeffnen, bleibt es still - der Endpunkt faellt dann ohnehin geschlossen aus.
 */
function ak_gleichwert_nachfuehren($befehl, $erg)
{
    $schl = ak_gleichwert_schluessel($befehl);
    if ($schl === '') {
        return false;
    }
    $fh = ak_gleichwert_oeffnen();
    if ($fh === false) {
        return false;
    }
    return ak_gleichwert_schliessen($fh, ak_gleichwert_nachher(ak_gleichwert_lesen($fh), $schl,
        ak_gleichwert_wert($befehl), (int) $erg === 1));
}

/* ---------------- Sollwert empfangen (Entscheidung Nr. 22, 01.10.2026) ----
 *
 * Der Rueckfall des Dienstes (rueckfall_min, ab Werk aus) misst die Zeit
 * seit dem letzten gueltigen Sollwert von Loxone. Bis 0.9.26 mass er nur ab
 * dem letzten GESENDETEN Befehl: einen gleichbleibenden Sollwert senden die
 * Gleichwert-Unterdrueckung und die Schrittweite nicht erneut, und der
 * Rueckfall griff, obwohl Loxone lebte.
 *
 * Merker data/sollwert_empfangen (Unix-Zeit). Der Endpunkt setzt ihn, wenn
 * die Gleichwert-Unterdrueckung antwortet; den eingereihten Befehl kennzeichnet
 * er mit 'quelle' => 'endpunkt', und der Dienst setzt ihn nach ok=1
 * (sollwert_empfangen_vermerken() in bin/ankersolix.py). Beide schreiben unter
 * flock auf data/sollwert_empfangen.sperre ("c+e": close-on-exec) eine
 * Nebendatei und benennen sie um. Fehlt der Merker oder laesst er sich nicht
 * schreiben, misst der Rueckfall wie bisher am gesendeten Befehl - er greift
 * dann eher zu frueh als nie. Der Reiter Test setzt ihn nie.
 */

/** Zeitpunkt des letzten empfangenen Sollwerts, 0 = keiner oder unbrauchbar
 * (mehr als 60 s in der Zukunft zaehlt nicht, wie im Dienst). */
function ak_sollwert_empfangen()
{
    $f = ak_paths()['datadir'] . '/sollwert_empfangen';
    if (!is_file($f)) {
        return 0;
    }
    $roh = trim((string) @file_get_contents($f));
    if (!preg_match('/^[0-9]{1,12}\z/', $roh)) {
        return 0;
    }
    $t = (int) $roh;
    return ($t > 0 && $t <= time() + 60) ? $t : 0;
}

/**
 * Den Merker auf jetzt setzen. Rueckgabe true bei Erfolg. Scheitert es,
 * bleibt die Antwort an Loxone unberuehrt (der Sollwert ist ja behandelt);
 * eine gebremste Protokollzeile nennt die Folge.
 */
function ak_sollwert_empfangen_vermerken()
{
    $p = ak_paths();
    $f = $p['datadir'] . '/sollwert_empfangen';
    $fh = is_dir($p['datadir']) ? @fopen($f . '.sperre', 'c+e') : false;
    if ($fh !== false && !@flock($fh, LOCK_EX)) {
        @fclose($fh);
        $fh = false;
    }
    $ok = false;
    if ($fh !== false) {
        $jetzt = time();
        if (ak_sollwert_empfangen() >= $jetzt) {
            $ok = true;
        } else {
            $tmp = $f . '.tmp';
            $roh = (string) $jetzt;
            $ok = @file_put_contents($tmp, $roh) === strlen($roh) && @rename($tmp, $f);
            if (!$ok) {
                @unlink($tmp);
            }
        }
        @flock($fh, LOCK_UN);
        @fclose($fh);
    }
    if (!$ok) {
        ak_log_wenn_neu('sollwert_empfangen', 'Der Merker ' . $f . ' (Sollwert empfangen) laesst sich nicht '
            . 'schreiben - der Rueckfall misst bis dahin nur am letzten gesendeten Befehl und kann greifen, '
            . 'obwohl Loxone Sollwerte schickt. Pruefen: Datenordner, Platz und Eigentuemer (loxberry).');
    }
    return $ok;
}

/* ================= Schreiber-Wache (Energie-1 C1, Entscheidung Nr. 25) ==================
 *
 * WOZU. Ein Stellglied sollen nicht zwei Regler zugleich fuehren. Im Haus
 * koordiniert Loxone (Vorrangkette Hausspeicher vor Auto, ENERGIE1_ENTWURF.md
 * Weg C); ein zweiter Schreiber am Endpunkt - ein anderes Plugin (die
 * Einspeisebremse am Speicherweg, die aWATTar-Kopplung), ein Skript, ein zweiter
 * Miniserver - stellte dieselbe Anlage gegen Loxone, und bis 0.9.27
 * unterschied der Endpunkt seine Schreiber nicht.
 *
 * WAS. Jeder Sollwert-Befehl (ak_wache_aktionen(): hauslast, modus, reserve,
 * einspeisung, einspeisegrenze, notstromreserve, pvlimit - dieselben sieben wie
 * die Gleichwert-Unterdrueckung) wird mit seiner Herkunft gemerkt: optional
 * &von=<kennung> (die Vorlage setzt von=loxone) und der Absender (REMOTE_ADDR).
 * Ein Schreiber ist das Paar Kennung@Absender; ohne &von= heisst er "ohne
 * Kennung" - das ist kein Fehler, so erscheint jede Loxone-Vorlage, die nicht
 * angepasst wurde. Nicht gemerkt wird aktion=abruf: er stellt keinen Sollwert,
 * sondern holt nur Werte (eigene 30-s-Bremse); zwei Abrufer fuehren keine
 * Anlage gegeneinander.
 * Der Merker gilt JE ANLAGE (data/schreiber_anlage<N>.json): ein Konflikt
 * besteht nur, wenn zwei Schreiber dasselbe Stellglied fuehren (Bauform Marstek
 * 1.1.19 "je Speicher"). Kommen innerhalb des Fensters (wache_fenster_min, ab
 * Werk 15) Befehle von mehr als einem Schreiber an dieselbe Anlage, steht das
 *   - im Protokoll, gebremst: eine Zeile, wenn die Runde der Schreiber neu ist,
 *     sonst hoechstens eine je Fenster,
 *   - in der Antwort (;SCHREIBER=n),
 *   - im Reiter Test (die Schreiber der letzten 24 h mit Zeitpunkt und Anzahl),
 *   - nur mit wache_lb_melden (ab Werk aus) als LoxBerry-Meldung (SEVERITY 4), wenn in der
 *     Runde ein Schreiber steht, der noch nicht gemeldet ist (ak_wache_lb_runde()).
 * Abgewiesen wird dadurch NICHTS (melden ab Werk an, Entscheidung Nr. 25).
 *
 * SPERREN (wache_sperren_ein, ab Werk aus): ein Befehl eines Schreibers, der
 * nicht in wache_erlaubt steht, bekommt HTTP 409 GRUND=FREMDSCHREIBER; nichts
 * wird eingereiht, und der Merker "Sollwert empfangen" (Nr. 22) bleibt
 * unberuehrt. Eine Ruecknahme wird nie abgewiesen (ak_wache_ruecknahme():
 * modus=eigenverbrauch - die Betriebsart, in der die Solarbank selbst nach dem
 * Smart Meter regelt; dieselbe, auf die das Plugin selbst zurueckstellt:
 * Rueckfall ab Werk, --freigeben, Deinstallation). Wer die Regie an die
 * Geraeteautomatik zurueckgibt, fuehrt keinen zweiten Regelkreis. Das Urteil
 * braucht den Merker nicht, es haengt nur an der Liste und an der Anfrage. Ist
 * Sperren an, die Liste aber leer oder unbrauchbar (nur von Hand moeglich -
 * Formular und Sicherung weisen das ab), wirkt die Sperre nicht, und das
 * Protokoll sagt es: eine verschriebene Liste darf den Hausregler nicht
 * aussperren.
 *
 * DER MERKER FAELLT OFFEN AUS. Geoeffnet mit close-on-exec ('e'), unter flock
 * (hoechstens 2 s warten), gehalten nur fuer Lesen und Schreiben, nie waehrend
 * des Einreihens (das kommt erst danach, unter dem Merker der
 * Gleichwert-Unterdrueckung). Laesst er sich nicht oeffnen, sperren oder
 * schreiben, geht der Befehl trotzdem weiter - die Antwort traegt ;WACHE=MERKER,
 * das Protokoll eine Zeile je Zustandswechsel. Anders als die
 * Gleichwert-Unterdrueckung (503, faellt geschlossen aus): die entscheidet ueber
 * das Senden, die Wache beobachtet nur. Eine Wache, die wegen eines kaputten
 * Merkers den Hausregler abwiese, richtete genau den Schaden an, vor dem sie
 * warnen soll.
 *
 * WARUM DER DATENORDNER. AnkerSolix hat keinen Laufzeitordner auf der Ramdisk;
 * alle Merker des Endpunkts (Gleichwert, Sofortabruf, Sollwert empfangen) liegen
 * in data/plugins/<ordner>. Der Installer raeumt ihn bei jeder Aktualisierung
 * ab - danach beginnt die Wache leer, und das ist richtig so.
 */
if (!defined('AK_WACHE_AUFBEWAHREN_S')) {
    define('AK_WACHE_AUFBEWAHREN_S', 86400);   // Reiter Test: Schreiber der letzten 24 h
}
if (!defined('AK_WACHE_HOECHSTENS')) {
    define('AK_WACHE_HOECHSTENS', 20);          // Schreiber je Merker (je Anlage)
}

/** Die Einstellungen der Wache - EINE Liste fuer Vorgaben, Sicherung und Formular. */
function ak_wache_schluessel()
{
    return array('wache_ein', 'wache_fenster_min', 'wache_lb_melden', 'wache_sperren_ein', 'wache_erlaubt');
}

/** Die Sollwert-Befehle, die die Wache sieht (dieselben wie ak_gleichwert_schluessel()). */
function ak_wache_aktionen()
{
    return array('hauslast', 'modus', 'reserve', 'einspeisung', 'einspeisegrenze', 'notstromreserve', 'pvlimit');
}

/** Pfad des Merkers einer Anlage ("01" = "1" wie im Dienst und in der Gleichwert-Unterdrueckung). */
function ak_wache_datei($anlage)
{
    return ak_paths()['datadir'] . '/schreiber_anlage' . (int) $anlage . '.json';
}

/** Eine Kennung fuer &von= und fuer die Liste: 1 bis 32 Zeichen aus A-Z a-z 0-9 _ -.
 *  Ohne Punkt und Doppelpunkt - so verwechselt sie sich nie mit einer Adresse.
 *  \z statt $: ein angehaengter Zeilenumbruch (von=loxone%0A) passt nicht. */
function ak_wache_kennung_gueltig($k)
{
    return is_string($k) && preg_match('/^[A-Za-z0-9_\-]{1,32}\z/', $k) === 1;
}

/** Eine Absenderadresse (IPv4 oder IPv6) fuer die Liste. */
function ak_wache_adresse_gueltig($a)
{
    return is_string($a) && $a !== '' && filter_var($a, FILTER_VALIDATE_IP) !== false;
}

/** Zwei Adressen gleich? IPv6 in jeder Schreibweise (::1 = 0:0:0:0:0:0:0:1). */
function ak_wache_adresse_gleich($a, $b)
{
    if ((string) $a === (string) $b) {
        return true;
    }
    $x = @inet_pton((string) $a);
    $y = @inet_pton((string) $b);
    return $x !== false && $y !== false && $x === $y;
}

/** Der Absender dieser Anfrage, auf die zulaessigen Zeichen beschraenkt (wie ak_endpunkt_log). */
function ak_wache_absender()
{
    $ip = isset($_SERVER['REMOTE_ADDR']) ? preg_replace('/[^0-9A-Fa-f:.]/', '', (string) $_SERVER['REMOTE_ADDR']) : '';
    return substr((string) $ip, 0, 45);
}

/**
 * Die Liste der erlaubten Schreiber zerlegen (rein).
 * Eintraege durch Komma, Semikolon oder Leerraum getrennt, je Eintrag eine Kennung
 * ("loxone"), eine Adresse (etwa die des Miniservers) oder beides als
 * Kennung@Adresse. Hoechstens 16 Eintraege.
 * Rueckgabe: array(Eintraege array('von','ip'), unzulaessige Teile).
 */
function ak_wache_liste($text)
{
    if (!is_string($text)) {
        return array(array(), array('?'));
    }
    $ein = array();
    $fehl = array();
    foreach (preg_split('/[\s,;]+/', trim($text)) as $teil) {
        if ($teil === '') {
            continue;
        }
        if (strpos($teil, '@') !== false) {
            list($von, $ip) = explode('@', $teil, 2);
            if (ak_wache_kennung_gueltig($von) && ak_wache_adresse_gueltig($ip)) {
                $ein[] = array('von' => $von, 'ip' => $ip);
                continue;
            }
        } elseif (ak_wache_adresse_gueltig($teil)) {
            $ein[] = array('von' => '', 'ip' => $teil);
            continue;
        } elseif (ak_wache_kennung_gueltig($teil)) {
            $ein[] = array('von' => $teil, 'ip' => '');
            continue;
        }
        $fehl[] = substr((string) preg_replace('/[^\x20-\x7E]/', '?', $teil), 0, 40);
    }
    if (count($ein) > 16) {
        $fehl[] = '> 16';
    }
    return array($ein, $fehl);
}

/** Die Wertpruefung von wache_erlaubt - EINE Stelle fuer Formular und Zurueckspielen.
 *  Rueckgabe: '' = gueltig, sonst die Beanstandung (ohne den Wert). */
function ak_wache_liste_mangel($w)
{
    if (!is_string($w)) {
        return ak_t('EINST.SICH_TEXT');
    }
    if (strlen($w) > 512 || preg_match('/[\x00-\x1F\x7F]/', $w) === 1) {
        return ak_t('EINST.SICH_WACHE_LISTE');
    }
    list(, $fehl) = ak_wache_liste($w);
    return $fehl ? ak_t('EINST.SICH_WACHE_LISTE') : '';
}

/** Steht der Schreiber Kennung@Absender in der Liste? (rein) */
function ak_wache_erlaubt(array $eintraege, $von, $ip)
{
    foreach ($eintraege as $e) {
        if ($e['von'] !== '' && $e['von'] !== (string) $von) {
            continue;
        }
        if ($e['ip'] !== '' && !ak_wache_adresse_gleich($e['ip'], $ip)) {
            continue;
        }
        return true;
    }
    return false;
}

/** Die Einstellungen der Wache aus einer Konfiguration. Was die eigene Pruefung
 *  (ak_sicherung_wert, dieselbe wie beim Zurueckspielen) nicht besteht - von Hand
 *  bearbeitet -, gilt mit der Vorgabe; "Einstellungen sichern" warnt dann (X-3). */
function ak_wache_einstellungen($cfg)
{
    $cfg = is_array($cfg) ? $cfg : array();
    $v = ak_vorgaben();
    $aus = array();
    foreach (ak_wache_schluessel() as $k) {
        $aus[$k] = (array_key_exists($k, $cfg) && ak_sicherung_wert($k, $cfg[$k]) === '') ? $cfg[$k] : $v[$k];
    }
    $aus['wache_ein'] = (int) $aus['wache_ein'];
    $aus['wache_fenster_min'] = (int) $aus['wache_fenster_min'];
    $aus['wache_lb_melden'] = (int) $aus['wache_lb_melden'];
    $aus['wache_sperren_ein'] = (int) $aus['wache_sperren_ein'];
    $aus['wache_erlaubt'] = (string) $aus['wache_erlaubt'];
    return $aus;
}

/** Kreuzpruefung (rein): Sperren an ohne einen einzigen erlaubten Schreiber wiese
 *  jeden Befehl ab - auch den des Hausreglers. Rueckgabe true = Mangel. */
function ak_wache_kreuz($c)
{
    return is_array($c) && isset($c['wache_sperren_ein'], $c['wache_erlaubt'])
        && is_scalar($c['wache_sperren_ein']) && (string) $c['wache_sperren_ein'] === '1'
        && is_string($c['wache_erlaubt']) && trim($c['wache_erlaubt']) === '';
}

/** Ist dieser Befehl eine Ruecknahme? Nur modus=eigenverbrauch gibt die Regie an die
 *  Geraeteautomatik zurueck (Kopf); er wird nie abgewiesen, gemerkt aber schon. */
function ak_wache_ruecknahme($aktion, $wert)
{
    return $aktion === 'modus' && (string) $wert === 'eigenverbrauch';
}

/**
 * Das Urteil der Sperre (rein). Rueckgabe array(aktiv, erlaubt, fehler):
 * aktiv = Sperren an UND eine brauchbare Liste. fehler 'LISTE': Sperren an, die
 * Liste aber leer oder unbrauchbar - dann wirkt die Sperre NICHT (Kopf).
 */
function ak_wache_sperre_urteil(array $w, $von, $ip)
{
    if ((int) $w['wache_sperren_ein'] !== 1) {
        return array(false, true, '');
    }
    list($ein, $fehl) = ak_wache_liste((string) $w['wache_erlaubt']);
    if ($fehl || !$ein) {
        return array(false, true, 'LISTE');
    }
    return array(true, ak_wache_erlaubt($ein, $von, $ip), '');
}

/**
 * Den Merker fortschreiben (rein, ohne Datei - von den Proben direkt gerufen).
 * $m: array('schreiber' => array('<von>' . '@' . '<ip>' => Eintrag), 'runde' => '', 'gemeldet' => ts)
 * Rueckgabe: array(Merker, Schreiber im Fenster (neueste zuerst), melden, neue Runde).
 * "Runde" ist die Menge der Schreiber im Fenster; gemeldet wird eine neue Runde
 * sofort, dieselbe hoechstens einmal je Fenster. Faellt die Runde auf einen
 * Schreiber zurueck, gilt die naechste zweite wieder als neu.
 */
function ak_wache_fortschreiben(array $m, $von, $ip, $art, $abgewiesen, $jetzt, $fenster_s)
{
    $jetzt = (int) $jetzt;
    $liste = (isset($m['schreiber']) && is_array($m['schreiber'])) ? $m['schreiber'] : array();
    $schl = (string) $von . '@' . (string) $ip;
    $e = (isset($liste[$schl]) && is_array($liste[$schl])) ? $liste[$schl]
        : array('von' => (string) $von, 'ip' => (string) $ip, 'erst' => $jetzt, 'n' => 0, 'abgewiesen' => 0);
    $e['zuletzt'] = $jetzt;
    $e['n'] = (int) (isset($e['n']) ? $e['n'] : 0) + 1;
    $e['abgewiesen'] = (int) (isset($e['abgewiesen']) ? $e['abgewiesen'] : 0) + ($abgewiesen ? 1 : 0);
    $e['art'] = (string) $art;
    $liste[$schl] = $e;
    // Aufbewahren: 24 h (in beide Richtungen - eine zurueckgesprungene Uhr laesst
    // keinen Eintrag ewig stehen), hoechstens AK_WACHE_HOECHSTENS.
    foreach ($liste as $k => $x) {
        if (!is_array($x) || !isset($x['zuletzt'], $x['von'], $x['ip'])
                || abs($jetzt - (int) $x['zuletzt']) > AK_WACHE_AUFBEWAHREN_S) {
            unset($liste[$k]);
        }
    }
    uasort($liste, function ($a, $b) {
        return (int) $b['zuletzt'] - (int) $a['zuletzt'];
    });
    $liste = array_slice($liste, 0, AK_WACHE_HOECHSTENS, true);
    $fenster = array();
    foreach ($liste as $k => $x) {
        if (abs($jetzt - (int) $x['zuletzt']) < (int) $fenster_s) {
            $fenster[$k] = $x;
        }
    }
    $gemeldet = isset($m['gemeldet']) ? (int) $m['gemeldet'] : 0;
    $runde = '';
    $melden = false;
    $neu = false;
    if (count($fenster) > 1) {
        $k2 = array_keys($fenster);
        sort($k2, SORT_STRING);
        $runde = implode('|', $k2);
        $neu = ($runde !== (isset($m['runde']) ? (string) $m['runde'] : ''));
        $melden = $neu || abs($jetzt - $gemeldet) >= (int) $fenster_s;
        if ($melden) {
            $gemeldet = $jetzt;
        }
    } else {
        $gemeldet = 0;
    }
    return array(array('schreiber' => $liste, 'runde' => $runde, 'gemeldet' => $gemeldet),
                 array_values($fenster), $melden, $neu);
}

/** Die gemeldeten Schreiber der Wache, im Datenordner: sie ueberstehen Neustart und Update. */
function ak_wache_runde_datei($anlage)
{
    return ak_paths()['datadir'] . '/wache_runde_anlage' . (int) $anlage;
}

/**
 * Die mit einer LoxBerry-Meldung schon genannten Schreiber; $neu ergaenzt sie. $f: ak_wache_runde_datei(), $m: der
 * fortgeschriebene Merker. Vergessen werden sie, wenn die Meldung aus ist (!$an) oder 24 h lang nur ein Schreiber da war.
 */
function ak_wache_lb_runde($f, $an, array $m, $jetzt, array $neu = array())
{
    $alt = meld_merker_lesen($f);
    $x = empty($m['schreiber']) ? array() : reset($m['schreiber']);
    $allein = isset($x['erst']) && count($m['schreiber']) < 2 && $jetzt - (int) $x['erst'] >= AK_WACHE_AUFBEWAHREN_S;
    $l = $an && !$allein ? array_slice(array_unique(array_merge(array_filter(explode('|', $alt)), $neu)), -50) : array();
    if (implode('|', $l) !== $alt) { meld_merker_schreiben($f, implode('|', $l), 0600); }
    return $l;
}

/** Ein Schreiber als Text (Kennung@Absender, ohne Kennung so benannt). $ohne: das Wort
 *  fuer "ohne Kennung" - das Protokoll bleibt deutsch, der Reiter Test reicht die
 *  Sprachdatei herein. */
function ak_wache_name(array $x, $ohne = 'ohne Kennung')
{
    return ((string) $x['von'] !== '' ? $x['von'] : (string) $ohne) . '@' . ((string) $x['ip'] !== '' ? $x['ip'] : '?');
}

/** Die Schreiber einer Runde als Text fuer Protokoll und Meldung. */
function ak_wache_text(array $fenster)
{
    $t = array();
    foreach ($fenster as $x) {
        $t[] = ak_wache_name($x)
             . ' (' . (int) $x['n'] . 'x' . (!empty($x['abgewiesen']) ? ', ' . (int) $x['abgewiesen'] . ' abgewiesen' : '')
             . ', zuletzt ' . date('H:i:s', (int) $x['zuletzt']) . ' ' . (string) $x['art'] . ')';
    }
    return implode(', ', $t);
}

/** Den Merker oeffnen - mit close-on-exec ('e'): ein Kindprozess erbt die flock-Sperre
 *  sonst und haelt sie ueber das Ende des Endpunkts hinaus ("Sperre vererbt sich an
 *  Kinder"). Unter Windows-PHP 7.4 und 8.5 geprueft: 'c+e' oeffnet ohne Meldung.
 *  Rueckgabe Handle oder false; ein Verzeichnis an der Stelle ist false. */
function ak_wache_oeffnen($f, $modus = 'c+')
{
    if (is_dir($f)) {
        return false;
    }
    return @fopen($f, $modus . 'e');
}

/** Eine Zeile ins Protokoll des Plugins. Legt nichts an: fehlt der Logordner, bleibt
 *  es bei der Antwort (der unangemeldete Endpunkt legt keine Ordner an). */
function ak_wache_log($text, $stufe = 'INFO')
{
    $p = ak_paths();
    if (!is_dir(dirname($p['log']))) {
        return false;
    }
    return @file_put_contents($p['log'], '[' . date('Y-m-d H:i:s') . '] ' . $stufe . ' '
        . str_replace(array("\r", "\n"), ' ', (string) $text) . "\n", FILE_APPEND | LOCK_EX) !== false;
}

/** Eine Protokollzeile je Zustandswechsel (gestoert <-> wieder in Ordnung), nicht je
 *  Aufruf. Die Merkdatei data/.wache_<schl> steht fuer "gestoert"; angelegt mit 'x',
 *  damit von gleichzeitigen Aufrufen nur einer die Zeile schreibt. Laesst sie sich
 *  nicht anlegen, hoechstens eine Zeile je Stunde (ak_log_wenn_neu). */
function ak_wache_zustand($schl, $gestoert, $text_gestoert, $text_wieder)
{
    $p = ak_paths();
    $m = $p['datadir'] . '/.wache_' . preg_replace('/[^a-z0-9_]/', '', (string) $schl);
    if ($gestoert) {
        if (is_file($m)) {
            return false;
        }
        $fh = is_dir($p['datadir']) ? @fopen($m, 'x') : false;
        if ($fh === false) {
            return is_file($m) ? false : ak_log_wenn_neu('wache_' . $schl, $text_gestoert);
        }
        @fwrite($fh, (string) time());
        @fclose($fh);
        return ak_wache_log($text_gestoert, 'WARNING');
    }
    if (is_file($m) && @unlink($m)) {
        return ak_wache_log($text_wieder, 'INFO');
    }
    return false;
}

/** LoxBerry-Meldung der Wache (nur mit wache_lb_melden). Bindet loxberry_log.php
 *  selbst ein - keine phplib laedt es von allein ("notify_ext() nie erreicht");
 *  bin/ak_notify.php des Dienstes tut dasselbe. Die Pfade werden NACH dem Einbinden
 *  neu geholt: loxberry_system.php setzt beim Einbinden ein eigenes $p. */
function ak_wache_lb_melden($text)
{
    /* LoxBerry-Meldung der Wache (nur mit wache_lb_melden). Bindet loxberry_log.php
     * selbst ein - keine phplib laedt es von allein ("notify_ext() nie erreicht");
     * bin/ak_notify.php des Dienstes tut dasselbe. E8 (seit 0.9.32): loxberry_log.php
     * laedt loxberry_system.php selbst; das require in DIESER Funktion macht dessen
     * Variablen funktionslokal - deshalb setzen wir $GLOBALS['lbpplugindir'] (E3),
     * sonst sortiert notify_ext() die Meldung als System (_ISSYSTEM) statt als
     * Plugin ein. Die Pfade werden NACH dem Einbinden neu geholt: loxberry_system.php
     * setzt beim Einbinden ein eigenes $p. */
    $ak_wp = ak_paths();
    if ($ak_wp['home'] !== '' && !function_exists('notify_ext')) {
        $ak_wl = $ak_wp['home'] . '/libs/phplib/loxberry_log.php';
        if (is_file($ak_wl)) {
            require_once $ak_wl;
        }
    }
    if (!function_exists('notify_ext')) {
        // Kein Bedienelement ohne Wirkung: gesagt, nicht behauptet.
        ak_log_wenn_neu('wache_lb', 'Schreiber-Wache: die LoxBerry-Meldung ist eingeschaltet, aber '
            . 'notify_ext() ist hier nicht vorhanden - gemeldet wird nur im Protokoll.');
        return false;
    }
    $GLOBALS['lbpplugindir'] = ak_paths()['plugin'];
    return meld_glocke(array(
        'PACKAGE'  => ak_paths()['plugin'],
        'NAME'     => 'Anker SOLIX',
        'MESSAGE'  => (string) $text,
        'SEVERITY' => 4,
    ));
}

/**
 * Einen Befehl bei der Wache anmelden. Faellt offen aus (Kopf).
 * $w: ak_wache_einstellungen(); $sperre: wirkt die Sperre (fuer den Text).
 * Rueckgabe: array('merker' => ging, 'anzahl' => Schreiber im Fenster).
 */
function ak_wache_merken($anlage, $von, $ip, $art, $abgewiesen, array $w, $sperre = false)
{
    $aus = array('merker' => true, 'anzahl' => 0);
    $nr = (int) $anlage;
    $fenster_s = 60 * (int) $w['wache_fenster_min'];
    $jetzt = time();
    $f = ak_wache_datei($nr);
    $gesagt_datei = ak_wache_runde_datei($nr);
    $an = (int) $w['wache_lb_melden'] === 1;
    $erg = null;
    $unlesbar = -1;
    // Angelegt wird nur der Merker selbst, kein Ordner.
    $fh = is_dir(dirname($f)) ? ak_wache_oeffnen($f) : false;
    if ($fh !== false) {
        $ende = microtime(true) + 2;
        $gesperrt = true;
        while (!@flock($fh, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $ende) {
                $gesperrt = false;
                break;
            }
            usleep(20000);
        }
        if ($gesperrt) {
            $roh = (string) stream_get_contents($fh);
            $m = $roh === '' ? array() : json_decode($roh, true);
            if (!is_array($m)) {
                // Unlesbar: neu beginnen - der Merker beobachtet nur.
                $unlesbar = strlen($roh);
                $m = array();
            }
            list($m2, $fenster, $melden, $neu) = ak_wache_fortschreiben($m, $von, $ip, $art, $abgewiesen, $jetzt, $fenster_s);
            $m2['lb_datei'] = 1;     // ohne dieses Feld ist die Runde im Merker schon gemeldet
            $inhalt = (string) json_encode($m2);
            if ($inhalt !== '' && @ftruncate($fh, 0) && @rewind($fh)
                    && @fwrite($fh, $inhalt) === strlen($inhalt) && @fflush($fh)) {
                $erg = array($fenster, $melden, ak_wache_lb_runde($gesagt_datei, $an, $m2, $jetzt,
                    empty($m['lb_datei']) && !empty($m['runde']) && meld_merker_lesen($gesagt_datei) === '' ? explode('|', (string) $m['runde']) : array()));
            }
            @flock($fh, LOCK_UN);
        }
        @fclose($fh);
    }
    if ($unlesbar >= 0) {
        // Eine Zeile, danach ist er wieder lesbar (kein Dauerprotokoll).
        ak_wache_log('Schreiber-Wache (Anlage ' . $nr . '): der Merker ' . $f . ' war unlesbar ('
            . $unlesbar . ' Byte) und beginnt neu.', 'WARNING');
    }
    if ($erg === null) {
        $aus['merker'] = false;
        ak_wache_zustand('merker' . $nr, true, 'Schreiber-Wache (Anlage ' . $nr . '): der Merker ' . $f
            . ' laesst sich nicht oeffnen, sperren oder schreiben - die Befehle gehen weiter hinaus, nur das '
            . 'Melden mehrerer Schreiber faellt aus, bis das behoben ist. Pruefen: Datenordner, Platz und '
            . 'Eigentuemer (loxberry).', '');
        return $aus;
    }
    ak_wache_zustand('merker' . $nr, false, '', 'Schreiber-Wache (Anlage ' . $nr . '): der Merker ist wieder lesbar.');
    list($fenster, $melden, $gesagt) = $erg;
    $aus['anzahl'] = count($fenster);
    if ($melden) {
        $text = 'Schreiber-Wache (Anlage ' . $nr . '): ' . count($fenster) . ' Schreiber in den letzten '
              . (int) $w['wache_fenster_min'] . ' min - ' . ak_wache_text($fenster)
              . ($sperre ? '.' : ((int) $w['wache_sperren_ein'] === 1
                  ? '. Nichts abgewiesen (Sperre wirkt nicht, Liste unbrauchbar).'
                  : '. Nichts abgewiesen (Sperren aus).'));
        ak_wache_log($text, 'WARNING');
        // Erst nach fclose: die Meldung haelt den Merker nie.
        $runde = explode('|', $m2['runde']);
        if ($an && array_diff($runde, $gesagt) && ak_wache_lb_melden($text)) { ak_wache_lb_runde($gesagt_datei, true, $m2, $jetzt, $runde); }
    }
    return $aus;
}

/** Die Schreiber einer Anlage fuer den Reiter Test, neueste zuerst.
 *  Rueckgabe array(zustand, eintraege): 'ok' | 'leer' (kein Befehl in 24 h oder seit
 *  der letzten Aktualisierung) | 'merker' (nicht lesbar). */
function ak_wache_lesen($anlage)
{
    $f = ak_wache_datei($anlage);
    clearstatcache(true, $f);
    if (!file_exists($f)) {
        return array('leer', array());
    }
    $fh = ak_wache_oeffnen($f, 'r');
    if ($fh === false) {
        return array('merker', array());
    }
    $ende = microtime(true) + 2;
    $ok = true;
    while (!@flock($fh, LOCK_SH | LOCK_NB)) {
        if (microtime(true) >= $ende) {
            $ok = false;
            break;
        }
        usleep(20000);
    }
    $roh = $ok ? (string) stream_get_contents($fh) : '';
    if ($ok) {
        @flock($fh, LOCK_UN);
    }
    @fclose($fh);
    $m = ($ok && $roh !== '') ? json_decode($roh, true) : ($ok ? array() : null);
    if (!is_array($m)) {
        return array('merker', array());
    }
    $aus = array();
    $liste = (isset($m['schreiber']) && is_array($m['schreiber'])) ? $m['schreiber'] : array();
    foreach ($liste as $x) {
        if (!is_array($x) || !isset($x['zuletzt'], $x['n']) || abs(time() - (int) $x['zuletzt']) > AK_WACHE_AUFBEWAHREN_S) {
            continue;
        }
        $aus[] = array('von' => isset($x['von']) && is_string($x['von']) ? $x['von'] : '',
                       'ip' => isset($x['ip']) && is_string($x['ip']) ? $x['ip'] : '',
                       'erst' => (int) (isset($x['erst']) ? $x['erst'] : 0), 'zuletzt' => (int) $x['zuletzt'],
                       'n' => (int) $x['n'], 'abgewiesen' => (int) (isset($x['abgewiesen']) ? $x['abgewiesen'] : 0),
                       'art' => isset($x['art']) && is_string($x['art']) ? $x['art'] : '');
    }
    usort($aus, function ($a, $b) {
        return $b['zuletzt'] - $a['zuletzt'];
    });
    return array($aus ? 'ok' : 'leer', $aus);
}

/** Die Anlagen, ueber die der Reiter Test urteilt: die erkannten und jede, fuer die
 *  ein Merker liegt (ein Befehl an eine unbekannte Anlage wird auch gemerkt). */
function ak_wache_anlagen()
{
    $nr = array();
    foreach (array_keys(ak_anlagen()) as $k) {
        if (preg_match('/^[0-9]{1,2}\z/', (string) $k)) {
            $nr[(int) $k] = true;
        }
    }
    $g = @glob(ak_paths()['datadir'] . '/schreiber_anlage*.json');
    foreach (is_array($g) ? $g : array() as $f) {
        if (preg_match('/schreiber_anlage([0-9]{1,2})\.json\z/', $f, $m)) {
            $nr[(int) $m[1]] = true;
        }
    }
    $aus = array_keys($nr);
    sort($aus);
    return $aus;
}

/**
 * Die Wache fuer einen Befehl des Endpunkts (Reihenfolge dort: Token, Aktion,
 * Parameter samt von, Freigabe 403, Dienst 503, WACHE, Gleichwert, Einreihen).
 * Merkt und meldet; mit "Fremde Schreiber abweisen" urteilt sie ueber 409.
 * Rueckgabe: array('abweisen' => bool, 'zusatz' => ';SCHREIBER=n' ab zwei Schreibern
 * im Fenster und ';WACHE=MERKER', wenn das Merken nicht ging, 'schreiber' => Name).
 */
function ak_wache_anwenden($aktion, $wert, $anlage, $von)
{
    $aus = array('abweisen' => false, 'zusatz' => '', 'schreiber' => '');
    if (!in_array((string) $aktion, ak_wache_aktionen(), true)) {
        return $aus;
    }
    $w = ak_wache_einstellungen(ak_config(false));
    $ip = ak_wache_absender();
    $nr = (int) $anlage;
    list($aktiv, $erlaubt, $fehler) = ak_wache_sperre_urteil($w, $von, $ip);
    if ($w['wache_sperren_ein'] === 1) {
        ak_wache_zustand('liste', $fehler !== '', 'Schreiber-Wache: Fremde Schreiber abweisen ist eingeschaltet, '
            . 'aber die Liste der erlaubten Schreiber ist leer oder unbrauchbar - die Sperre wirkt NICHT, bis die '
            . 'Liste im Reiter Einstellungen berichtigt ist.',
            'Schreiber-Wache: die Liste der erlaubten Schreiber ist wieder brauchbar, die Sperre wirkt.');
    }
    $abweisen = $aktiv && !$erlaubt && !ak_wache_ruecknahme($aktion, $wert);
    $aus['schreiber'] = ak_wache_name(array('von' => (string) $von, 'ip' => $ip));
    if ($w['wache_ein'] === 1) {
        $m = ak_wache_merken($nr, (string) $von, $ip, (string) $aktion, $abweisen, $w, $aktiv);
        if ($m['anzahl'] > 1) {
            $aus['zusatz'] .= ';SCHREIBER=' . (int) $m['anzahl'];
        }
        if (!$m['merker']) {
            $aus['zusatz'] .= ';WACHE=MERKER';
        }
    } else {
        ak_wache_lb_runde(ak_wache_runde_datei($nr), false, array(), time());
    }
    if ($abweisen) {
        $aus['abweisen'] = true;
        ak_log_wenn_neu('wache_409_' . $nr, 'Schreiber-Wache (Anlage ' . $nr . '): ' . $aktion . ' von '
            . $aus['schreiber'] . ' mit HTTP 409 abgewiesen - der Schreiber steht nicht in der Liste der '
            . 'erlaubten Schreiber (' . $w['wache_erlaubt'] . '). Nichts wurde eingereiht.', 600);
    }
    return $aus;
}

/* ---------------- Befehlswarteschlange ----------------
 *
 * Sowohl der Miniserver-Endpunkt als auch der Reiter Test setzen Befehle ueber
 * diese eine Funktion ab. Zwei Kopien derselben Logik laufen zwangslaeufig
 * auseinander.
 *
 * Rueckgabe: array(ok, meldung, unveraendert). ok = 1 erledigt, 0 abgelehnt,
 * 2 eingereiht, aber ohne Antwort in der Wartezeit - also Ergebnis unbekannt.
 * Es wird bewusst kein Erfolg gemeldet, den niemand geprueft hat.
 * unveraendert = 1 nur bei ok = 1, wenn der Dienst nichts gesendet hat, weil
 * der Wert innerhalb der Schrittweite neben dem gesetzten liegt
 * (Entscheidung Nr. 21); sonst 0.
 *
 * $cfg: die Konfiguration des Aufrufers. Bis 0.9.24 stand hier
 * ak_config(true): fehlte die Konfiguration oder war sie unlesbar, schrieb
 * schon ein schaltender Aufruf des UNANGEMELDETEN Endpunkts sie aus der
 * Zweitschrift zurueck (samt .kaputt-Abschrift und Protokollzeile) - obwohl
 * der Endpunkt ausdruecklich nichts anlegt (ak_config(false), X-1 im
 * B-Nachzug 01.10.2026). Jetzt wird nur gelesen; der Endpunkt reicht seine
 * ungeheilte Konfiguration durch, die Oberflaeche hat beim Seitenaufbau
 * ohnehin schon geheilt. Gebraucht wird hier nur die Wartezeit.
 */
function ak_befehl_absetzen($befehl, $wartezeit = null, $cfg = null)
{
    $p = ak_paths();
    if (!is_array($cfg)) {
        $cfg = ak_config(false);
    }
    if ($wartezeit === null) {
        $wartezeit = (int) $cfg['wartezeit'];
    }
    $wartezeit = max(0, min(20, (int) $wartezeit));

    // N1 (seit 0.9.32): ein eigener Ordner - befehle/ gehoert der Befehlsbruecke (zustand.json, waechter.json).
    $ordner = $p['datadir'] . '/auftraege';
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) {
        return array(0, sprintf(ak_t('TEST.M_ABLAGE_ORDNER'), $ordner), 0);
    }
    $uhr = explode(' ', microtime());
    $kennung = sprintf('%08x%05x%03x', (int) $uhr[1], min(999999, (int) ((float) $uhr[0] * 1000000)), random_int(0, 4095));
    $datei = $ordner . '/' . $kennung . '.json';
    $tmp = $datei . '.tmp';
    if (@file_put_contents($tmp, json_encode($befehl)) === false || !@rename($tmp, $datei)) {
        @unlink($tmp);
        return array(0, sprintf(ak_t('TEST.M_ABLAGE_DATEI'), $datei), 0);
    }
    $antwort = $p['datadir'] . '/antworten/' . $kennung . '.json';
    for ($i = 0; $i < $wartezeit * 10; $i++) {
        if (is_file($antwort)) {
            $a = ak_json_lesen($antwort);
            $ok = (int) (isset($a['ok']) ? $a['ok'] : 0);
            return array($ok,
                         (string) (isset($a['meldung']) ? $a['meldung'] : ''),
                         ($ok === 1 && isset($a['unveraendert']) && (int) $a['unveraendert'] === 1) ? 1 : 0);
        }
        usleep(100000);
    }
    return array(2, sprintf(ak_t('TEST.M_EINGEREIHT'), $wartezeit), 0);
}

/* ==================================================================
 * Gruppe 26 (0.9.32): Hausform MQTT, Befehlsbruecke, endpunkt_ein,
 * Strompreis-Anzeige, healthcheck (ENTSCHEIDUNGEN_GRUPPE26_ANKER.md,
 * entwurf_gruppe26_ak.txt Abschnitte 2 und 3)
 * ================================================================== */

/** Ordnernamen, die nie ein Pluginordner sind (wie bb_ordner_ungueltig() der Bruecke 1.0.1). */
function ak_ordner_ungueltig($ordner)
{
    return in_array((string) $ordner, array('', '.', '..', '/', 'html', 'htmlauth', 'bin', 'plugins', 'webfrontend'), true);
}

/**
 * Lese-Regel fuer Schluessel, deren Vorgabe sich mit 0.9.32 geaendert hat oder die neu sind und fuer eine
 * bestehende Anlage anders gelten muessen (E-E12, E-E21, N11) - dieselbe Regel wie uebergang() im Dienst.
 *
 * Eine EINGERICHTETE Datei (mindestens ein Schluessel ausser aktionstoken) stammt von vor 0.9.32, wenn ihr
 * der neue Schluessel fehlt: mqtt_ein galt dort 0 (die Vorgabe ist jetzt 1), und der HTTP-Lesezweig fuer
 * Loxone war offen (endpunkt_ein 1, die Vorgabe ist jetzt 0). Eine leere Datei ("{}", so legt postinstall.sh
 * an) und eine fehlende sind neu - es gelten die Vorgaben. Das Kriterium ist NICHT "Token vorhanden": das
 * erste Oeffnen der Oberflaeche speichert ueber ak_token() die vollstaendige Vorgabeliste samt Token - schon
 * mit den neuen Schluesseln. Geschrieben wird hier nichts; postupgrade.sh traegt endpunkt_ein fest ein.
 */
function ak_uebergang($roh)
{
    if (!is_array($roh)) {
        return array();
    }
    $eingerichtet = false;
    foreach (array_keys($roh) as $k) {
        if ((string) $k !== 'aktionstoken') {
            $eingerichtet = true;
            break;
        }
    }
    if ($eingerichtet) {
        if (!array_key_exists('mqtt_ein', $roh)) {
            $roh['mqtt_ein'] = 0;
        }
        if (!array_key_exists('endpunkt_ein', $roh)) {
            $roh['endpunkt_ein'] = 1;
        }
    }
    return $roh;
}

/**
 * Die Schluessel, die in einer Sicherung FEHLEN duerfen (Sicherung von vor ihrer Fassung): die Schreiber-Wache
 * (0.9.28) und die drei Schluessel von 0.9.32 (E-E13). Sie behalten dann den GELTENDEN Wert, und die Seite sagt
 * es (EINST.SICH_SPAETER). mqtt_ein steht in jeder Sicherung seit 0.9.x - keine Ausnahme.
 */
function ak_sicherung_spaeter()
{
    return array_merge(ak_wache_schluessel(), array('endpunkt_ein', 'befehle_mqtt_ein', 'strompreis_ein'));
}

/** Der Port des LoxBerry-Webservers aus general.json (Webserver.Port, Vorgabe 80) - K13, Bauform Marstek M4. */
function ak_webserver_port()
{
    $p = ak_paths();
    if ($p['general'] === '') {
        return 80;
    }
    $gen = ak_json_lesen($p['general']);
    $port = (isset($gen['Webserver']) && is_array($gen['Webserver']) && isset($gen['Webserver']['Port']))
        ? (int) $gen['Webserver']['Port'] : 0;
    return ($port >= 1 && $port <= 65535) ? $port : 80;
}

/** Der UDP-Eingang des MQTT-Gateways (Udpinport, Vorgabe 11884) - fuer Brueckenvorlage und Einbindung. */
function ak_udp_port()
{
    $m = ak_mqtt_zustand();
    $u = isset($m['udpport']) ? (int) $m['udpport'] : 0;
    return ($u > 0 && $u < 65536) ? $u : 11884;
}

/** Der Schreibbremsen-Teil des Trockenlaufs (Nr. 21: innerhalb der Schrittweite nicht im Weg). */
function ak_trockenlauf_bremse($cfg, $schritt_unveraendert)
{
    $bremse = (int) $cfg['schreibbremse'];
    if ($bremse <= 0 || $schritt_unveraendert) {
        return array();
    }
    $letzte = ak_letzter_schreibbefehl();
    $rest = $bremse - (time() - $letzte);
    return array(($letzte > 0 && $rest > 0)
        ? array(0, sprintf(ak_t('TROCKEN.BREMSE_AKTIV'), $rest, $bremse))
        : array(1, sprintf(ak_t('TROCKEN.BREMSE_FREI'), $bremse)));
}

/* ---------------- Einen Befehl annehmen - EINE Stelle fuer Endpunkt und Bruecke (E-E2) ----------------
 *
 * Der Ablauf des Endpunkts ab der Freigabe, herausgeloest (bis 0.9.31 stand er in webfrontend/html/index.php):
 * Steuerung aus 403 (ausser abruf), Dienst 503, Sofortabruf-Bremse 503/429, Pflichtwerte 400, Schreiber-Wache
 * 409, Gleichwert-Unterdrueckung (X-7, Merker "Sollwert empfangen" Nr. 22), Einreihen mit 'quelle', Warten auf
 * den Dienst, Schrittweite (UNVERAENDERT=1). Der Endpunkt prueft Token, Aktion und das Muster der Parameter
 * weiter selbst und gibt danach nur aus, was hier entsteht - seine Antworten sind byte-gleich mit 0.9.31
 * (Beleg ep_<k>.txt). Die Befehlsbruecke ruft dieselbe Funktion mit von=mqtt und quelle=mqtt.
 *
 * $roh: aktion, anlage (Text), sn (optional), watt/prozent/wert (Text oder Zahl, '' = fehlt).
 * Rueckgabe array(HTTP-Code, Antworttext samt Zeilenenden, ok 0|1|2, Kopfzeilen).
 */
function ak_befehl_annehmen($roh, $von, $quelle, $cfg = null)
{
    if (!is_array($cfg)) {
        $cfg = ak_config(false);
    }
    $aktion = isset($roh['aktion']) ? (string) $roh['aktion'] : '';
    $anlage = isset($roh['anlage']) ? (string) $roh['anlage'] : '1';
    $sn = isset($roh['sn']) ? (string) $roh['sn'] : '';
    if ($aktion !== 'abruf' && empty($cfg['steuerung_ein'])) {
        return array(403, "SET;OK=0;GRUND=STEUERUNG_AUS\n"
            . "Schreibende Befehle sind gesperrt. Reiter Einstellungen, Haken 'Schreibende Befehle zulassen'.\n",
            0, array());
    }
    if (ak_dienst_pid() === 0) {
        // Nicht stillschweigend einreihen: ohne laufenden Dienst passiert nichts,
        // und der Befehl laege bis zum naechsten Start in der Warteschlange.
        return array(503, "SET;OK=0;GRUND=DIENST_LAEUFT_NICHT\n"
            . "Der Abrufdienst laeuft nicht. Reiter Einstellungen, Knopf 'Dienst starten'.\n", 0, array());
    }
    /* Sofortabruf hoechstens alle 30 s (Verbesserung a3 / X-7). Faellt der Merker aus, wird abgewiesen. */
    if ($aktion === 'abruf') {
        $rest = ak_abruf_bremse();
        if ($rest < 0) {
            return array(503, "SET;OK=0;AKTION=abruf;GRUND=BREMSE_MERKER\n", 0, array());
        }
        if ($rest > 0) {
            return array(429, 'SET;OK=0;AKTION=abruf;GRUND=BREMSE;WARTEN_S=' . $rest . "\n", 0,
                array('Retry-After: ' . $rest));
        }
    }
    $befehl = array('aktion' => $aktion, 'anlage' => $anlage);
    if ($sn !== '') {
        $befehl['sn'] = $sn;
    }
    /* Welcher Parameter zu welcher Aktion gehoert - eine Stelle. Ein Feld, das nur zu einer Aktion gehoert,
     * wird bei den anderen gar nicht erst uebernommen. */
    $pflicht = array(
        'hauslast'        => array('watt', 'WATT_FEHLT'),
        'einspeisegrenze' => array('watt', 'WATT_FEHLT'),
        'pvlimit'         => array('watt', 'WATT_FEHLT'),
        'reserve'         => array('prozent', 'PROZENT_FEHLT'),
        'notstromreserve' => array('prozent', 'PROZENT_FEHLT'),
        'modus'           => array('wert', 'WERT_FEHLT'),
        'einspeisung'     => array('wert', 'WERT_FEHLT'),
    );
    if (isset($pflicht[$aktion])) {
        list($feld, $grund) = $pflicht[$aktion];
        $v = isset($roh[$feld]) ? $roh[$feld] : '';
        if ((string) $v === '') {
            return array(400, 'SET;OK=0;GRUND=' . $grund . "\n", 0, array());
        }
        $befehl[$feld] = ($feld === 'wert') ? (string) $v : (int) $v;
    }
    if ($aktion === 'einspeisung' && !in_array($befehl['wert'], array('ein', 'aus'), true)) {
        return array(400, "SET;OK=0;GRUND=WERT_UNZULAESSIG\nErlaubt sind: ein, aus\n", 0, array());
    }
    if ($aktion === 'pvlimit' && $sn === '') {
        // Eine Wechselrichter-Begrenzung gilt EINEM Geraet - geraten wird nicht.
        return array(400, "SET;OK=0;GRUND=SN_FEHLT\n", 0, array());
    }
    /* Schreiber-Wache (Energie-1 C1, Nr. 25) VOR der Gleichwert-Unterdrueckung. Ueber die Bruecke heisst der
     * Schreiber "mqtt" (keine Absenderadresse). */
    $wache = ak_wache_anwenden($aktion, isset($befehl['wert']) ? $befehl['wert'] : '', $anlage, $von);
    $wz = $wache['zusatz'];
    if ($wache['abweisen']) {
        return array(409, 'SET;OK=0;AKTION=' . $aktion . ";GRUND=FREMDSCHREIBER\n"
            . 'Der Schreiber ' . $wache['schreiber'] . ' steht nicht in der Liste der erlaubten Schreiber '
            . "(Reiter Einstellungen, Schreiber-Wache). Nichts wurde eingereiht.\n", 0, array());
    }
    /* Gleichwert-Unterdrueckung (X-7): der Merker bleibt bis nach der Antwort des Dienstes gesperrt; laesst er
     * sich nicht oeffnen, faellt es geschlossen aus (503) - eingereiht wird dann nichts. */
    $schl = ak_gleichwert_schluessel($befehl);
    $gw = null;
    $merker = array();
    $gwert = ak_gleichwert_wert($befehl);
    if ($schl !== '') {
        $gw = ak_gleichwert_oeffnen();
        if ($gw === false) {
            return array(503, 'SET;OK=0;AKTION=' . $aktion . ';GRUND=GLEICHWERT_MERKER' . $wz . "\n", 0, array());
        }
        $merker = ak_gleichwert_lesen($gw);
        $seit = ak_gleichwert_seit($merker, $schl, $gwert);
        if ($seit >= 0) {
            ak_gleichwert_schliessen($gw, null);
            // Derselbe Wert wie eben gesendet: Loxone lebt (Nr. 22).
            ak_sollwert_empfangen_vermerken();
            return array(200, sprintf("SET;OK=1;AKTION=%s;UNVERAENDERT=1;SEIT_S=%d;MELDUNG=Derselbe Wert ging vor %d s hinaus - nichts gesendet.%s\n",
                $aktion, $seit, $seit, $wz), 1, array());
        }
        // Kennzeichen fuer den Dienst (Nr. 22): nimmt er den Sollwert an, setzt ER den Merker - auch fuer die
        // Bruecke (Quelle mqtt, seit 0.9.32). Die Gleichwert-Werte oben sind schon gebildet.
        $befehl['quelle'] = (string) $quelle;
    }
    list($erg, $meldung, $unv) = ak_befehl_absetzen($befehl, null, $cfg);
    // Innerhalb der Schrittweite (Nr. 21) ging nichts hinaus: der Merker behaelt den zuletzt GESENDETEN Wert.
    $unveraendert = ($erg === 1 && !empty($unv));
    if ($gw !== null) {
        ak_gleichwert_schliessen($gw, ak_gleichwert_nachher($merker, $unveraendert ? '' : $schl, $gwert, $erg === 1));
    }
    $code = $erg === 0 ? 500 : 200;
    $m = str_replace(array("\r", "\n", ';'), ' ', (string) $meldung);
    if ($unveraendert) {
        return array($code, sprintf("SET;OK=1;AKTION=%s;UNVERAENDERT=1;MELDUNG=%s%s\n", $aktion, $m, $wz), 1, array());
    }
    return array($code, sprintf("SET;OK=%d;AKTION=%s;MELDUNG=%s%s\n", $erg, $aktion, $m, $wz), (int) $erg, array());
}

/**
 * Die Quittung der Befehlsbruecke aus der Antwort von ak_befehl_annehmen(): OK=1 (auch UNVERAENDERT=1) ->
 * array(true, ''); OK=2 (eingereiht, keine Antwort binnen Wartezeit) -> kein Erfolg, den niemand geprueft hat
 * (Kopf ak_befehl_absetzen()); sonst array(false, GRUND bzw. die Meldung des Dienstes, etwa
 * "MODUS_1: Hauslast wirkt nur in Betriebsart manuell ...").
 */
function ak_befehl_quittung($r)
{
    $ok = isset($r[2]) ? (int) $r[2] : 0;
    if ($ok === 1) {
        return array(true, '');
    }
    if ($ok === 2) {
        return array(false, 'OK=2 eingereiht, keine Antwort des Dienstes binnen Wartezeit');
    }
    $erste = (string) strtok((string) (isset($r[1]) ? $r[1] : ''), "\n");
    if (preg_match('/;GRUND=([A-Z_]+)/', $erste, $m)) {
        return array(false, $m[1]);
    }
    if (preg_match('/;MELDUNG=(.*)\z/', $erste, $m)) {
        $t = trim((string) preg_replace('/;(SCHREIBER|WACHE)=.*\z/', '', $m[1]));
        return array(false, $t !== '' ? $t : 'abgelehnt');
    }
    return array(false, 'HTTP ' . (int) (isset($r[0]) ? $r[0] : 0));
}

/* ---------------- Werte ueber MQTT: Namenstabelle, V2-Hakenliste (E-E8) ---------------- */

/**
 * Der Name, unter dem das MQTT-Gateway einen Wert an Loxone gibt: Praefix + "_" + Thema, "/", "%" und
 * Leerzeichen werden "_" (build_vi_name, Gedaechtnis mqtt-gateway-v2-verhalten; V1 gleich). Beispiele:
 * ankersolix_status_zaehler, ankersolix_anlage1_soc, ankersolix_anlage1_monat_pv. EINE Stelle fuer
 * Namenstabelle, Hakenliste und Bausteinliste.
 */
function ak_gateway_name($praefix, $thema)
{
    return str_replace(array('/', '%', ' '), '_', (string) $praefix . '_' . (string) $thema);
}

/** Ein Block aus dem Quelltext des Dienstes (MQTT_RETAINED, MQTT_TEXT): Liste der Staemme oder null. */
function ak_dienst_tabelle($name)
{
    $p = ak_paths();
    $py = $p['bindir'] . '/ankersolix.py';
    if (!is_file($py)) {
        $py = dirname(dirname(__DIR__)) . '/bin/ankersolix.py';
    }
    if (!is_file($py)) {
        return null;
    }
    $quelle = (string) @file_get_contents($py);
    if (!preg_match('/^' . preg_quote($name, '/') . '\s*=\s*\((.*?)\)\s*\n/ms', $quelle, $m)) {
        return null;
    }
    preg_match_all('/"([^"]+)"/', $m[1], $t);
    return $t[1];
}

/** Die Text-Themen (MQTT_TEXT im Dienst, E-E4): Fehlwert "-" statt -1. null = nicht lesbar. */
function ak_text_themen()
{
    return ak_dienst_tabelle('MQTT_TEXT');
}

/** Die 25 Haken der V2-Hakenliste fuer das Musterprojekt (Anlage 1, Entwurf 2.6). */
function ak_v2_haken()
{
    return array('status/zaehler', 'status/ok', 'status/alter',
        'anlageN/soc', 'anlageN/batp', 'anlageN/pv', 'anlageN/haus', 'anlageN/netzbezug', 'anlageN/netzeinspeisung',
        'anlageN/sollwert', 'anlageN/modus', 'anlageN/reserve', 'anlageN/einspeisung', 'anlageN/einspeisegrenze',
        'anlageN/prognose', 'anlageN/energie/pv', 'anlageN/energie/batterie_geladen',
        'anlageN/energie/batterie_abgegeben', 'anlageN/energie/haus', 'anlageN/energie/netzbezug',
        'anlageN/energie/netzeinspeisung', 'anlageN/monat/pv', 'anlageN/monat/haus', 'anlageN/jahr/pv',
        'anlageN/jahr/haus');
}

/** Wo der Wert im Musterprojekt steht (Seite "AnkerSolix" #n, "Steuerung" #n) - Anlage 1. */
function ak_mp_stellen()
{
    return array(
        'status/ok' => 'AnkerSolix #1, #30, Steuerung #1', 'status/alter' => 'AnkerSolix #2',
        'status/zaehler' => 'AnkerSolix #45', 'anlageN/soc' => 'AnkerSolix #3, Steuerung #2',
        'anlageN/batp' => 'AnkerSolix #4', 'anlageN/pv' => 'AnkerSolix #5', 'anlageN/haus' => 'AnkerSolix #6',
        'anlageN/netzbezug' => 'AnkerSolix #17', 'anlageN/netzeinspeisung' => 'AnkerSolix #18',
        'anlageN/sollwert' => 'AnkerSolix #19, Steuerung #3', 'anlageN/modus' => 'AnkerSolix #20',
        'anlageN/reserve' => 'AnkerSolix #21', 'anlageN/einspeisung' => 'AnkerSolix #22',
        'anlageN/einspeisegrenze' => 'AnkerSolix #23', 'anlageN/prognose' => 'AnkerSolix #24',
        'anlageN/energie/pv' => 'AnkerSolix #31', 'anlageN/energie/batterie_geladen' => 'AnkerSolix #32',
        'anlageN/energie/batterie_abgegeben' => 'AnkerSolix #33', 'anlageN/energie/haus' => 'AnkerSolix #34',
        'anlageN/energie/netzbezug' => 'AnkerSolix #35', 'anlageN/energie/netzeinspeisung' => 'AnkerSolix #36',
        'anlageN/monat/pv' => 'AnkerSolix #38', 'anlageN/monat/haus' => 'AnkerSolix #39',
        'anlageN/jahr/pv' => 'AnkerSolix #40', 'anlageN/jahr/haus' => 'AnkerSolix #41',
    );
}

/** Wertebereich und Fehlwert je Stamm fuer die Namenstabelle. */
function ak_mqtt_bereich($stamm, $text)
{
    if ($text) {
        return ak_t('MQTT.B_TEXT');
    }
    $fest = array('status/zaehler' => '0 … 999', 'status/ok' => '0 / 1', 'ok' => '0 / 1',
                  'status/alter' => ak_t('MQTT.B_SEKUNDEN'), 'ts' => ak_t('MQTT.B_UNIX'),
                  'anlagen' => ak_t('MQTT.B_ANZAHL'), 'anlageN/einspeisung' => '0 / 1 (-1)',
                  'geraet/<SN>/online' => '0 / 1 (-1)', 'anlageN/modus' => '1 … 8 (-1)');
    if (isset($fest[$stamm])) {
        return $fest[$stamm];
    }
    return ak_t('MQTT.B_ZAHL');
}

/**
 * Die Namenstabelle (Entwurf 2.6): je gesendetes Thema (ak_mqtt_themen() - EINE Quelle fuer Sendeliste,
 * Reiter, Hakenliste und Bausteinliste) der Gateway-Name, die Bauform (Virtueller Eingang bzw. Texteingang),
 * die Bedeutung, Wertebereich und Fehlwert, ob zurueckbehalten, ob in der V2-Hakenliste des Musterprojekts
 * (25 Haken bei Anlage 1), ob "Noncached" (status/ok) und die Stelle im Musterprojekt. Anlagen und Geraete
 * konkret aus dem Abbild; ohne Abbild Anlage 1 als Muster, Geraete als <SN>. Geraete-Themen tragen die
 * Seriennummer im Namen - die Tabelle steht nur im angemeldeten Reiter.
 */
function ak_mqtt_namenstabelle($cfg)
{
    $w = (is_array($cfg) && isset($cfg['mqtt_topic']) && ak_topic_gueltig($cfg['mqtt_topic']))
        ? (string) $cfg['mqtt_topic'] : 'ankersolix';
    $texte = ak_text_themen();
    if ($texte === null) {
        $texte = array('fehler', 'status/fehler', 'anlageN/name', 'geraet/<SN>/fw');
    }
    $retain = ak_retain_themen();
    $haken = ak_v2_haken();
    $mp = ak_mp_stellen();
    $nummern = array_keys(ak_anlagen());
    if (!$nummern) {
        $nummern = array('1');
    }
    $sns = array_keys(ak_geraete());
    $aus = array();
    foreach (ak_mqtt_themen() as $stamm => $bez) {
        $konkret = array();
        if (strpos($stamm, 'anlageN/') === 0) {
            foreach ($nummern as $n) {
                $konkret[] = array('anlage' . $n . '/' . substr($stamm, 8), (string) $n === '1');
            }
        } elseif (strpos($stamm, 'geraet/<SN>/') === 0) {
            foreach ($sns ? $sns : array('<SN>') as $sn) {
                $konkret[] = array('geraet/' . $sn . '/' . substr($stamm, 12), false);
            }
        } else {
            $konkret[] = array($stamm, true);
        }
        $text = in_array($stamm, $texte, true);
        foreach ($konkret as $k) {
            $aus[] = array(
                'thema' => $k[0], 'stamm' => $stamm, 'voll' => $w . '/' . $k[0],
                'name' => ak_gateway_name($w, $k[0]), 'text' => $text, 'bez' => $bez,
                'bereich' => ak_mqtt_bereich($stamm, $text), 'fehlwert' => $text ? '-' : '-1',
                'retain' => is_array($retain) && in_array($stamm, $retain, true),
                'haken' => $k[1] && in_array($stamm, $haken, true),
                'noncached' => $stamm === 'status/ok',
                'alt' => in_array($stamm, array('ok', 'ts', 'fehler'), true),
                'sn' => strpos($stamm, 'geraet/') === 0,
                'mp' => ($k[1] && isset($mp[$stamm])) ? $mp[$stamm] : '',
            );
        }
    }
    return $aus;
}

/* ---------------- Gateway V2: Selbsttest der Haken (Nachtwelle N4, 0.9.33) ---------------- */

/** Die angehakten Themen des MQTT-Gateways V2 (gesund.php): Thema => Noncached, null = nicht lesbar. */
function ak_v2_abos($daten)
{
    return gesund_abos($daten);
}

/** Soll gegen Ist (gesund.php): array(1|0, fehlt, noncached_fehlt, noncached_zu_viel, angehakt, soll). */
function ak_v2_haken_abgleich(array $soll, array $abo)
{
    return gesund_haken_abgleich($soll, $abo);
}

/**
 * Das Soll fuer den Selbsttest: die Zeilen der Namenstabelle mit Haken (ak_mqtt_namenstabelle() - DIESELBE Funktion
 * wie die V2-Hakenliste im Reiter MQTT, Regeln/07; 25 Haken bei Anlage 1), ohne Textthemen. Noncached: status/ok.
 */
function ak_v2_haken_soll($cfg)
{
    $aus = array();
    foreach (ak_mqtt_namenstabelle($cfg) as $z) {
        if (!$z['haken'] || $z['text']) {
            continue;
        }
        $aus[] = array('thema' => $z['voll'], 'name' => $z['name'], 'noncached' => (bool) $z['noncached']);
    }
    return $aus;
}

/**
 * Selbsttestzeile "Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?" (Nachtwelle N4, Vorschrift Punkt 4):
 * array(1|0|2, Text ohne Markup). 1 alle Haken da und Noncached wie in der Hakenliste; 0 es fehlt ein Haken oder
 * Noncached stimmt nicht (mit Namen); 2 trifft nicht zu (MQTT dieses Plugins aus, Gateway V1) oder nicht
 * feststellbar (Fassung 0, keine Wurzel, subscriptions.json nicht lesbar). Liest nur.
 */
function ak_v2_haken_lage($cfg = null)
{
    if ($cfg === null) {
        $cfg = ak_config(false);
    }
    if (empty($cfg['mqtt_ein'])) {
        return array(2, ak_t('TEST.V2_AUS'));
    }
    $m = ak_mqtt_zustand();
    $fassung = (int) $m['fassung'];
    $home = (string) ak_paths()['home'];
    if ($fassung === 0 || $home === '') {
        return array(2, ak_t('TEST.V2_UNKLAR'));
    }
    if ($fassung < 2) {
        return array(2, ak_t('TEST.V2_V1'));
    }
    $abo = ak_v2_abos(@json_decode((string) @file_get_contents($home . '/config/system/subscriptions.json'), true));
    if ($abo === null) {
        return array(2, ak_t('TEST.V2_UNKLAR'));
    }
    $liste = ak_v2_haken_soll($cfg);
    if (!$liste) {
        return array(2, ak_t('TEST.V2_LEER'));   // leere Hakenliste: kein Urteil (Hausform wie N7)
    }
    list($ok, $fehlt, $nc_fehlt, $nc_zuviel, $da, $soll) = ak_v2_haken_abgleich($liste, $abo);
    $txt = sprintf(ak_t('TEST.V2_ZAHL'), $da, $soll);
    if ($fehlt) {
        $txt .= ' ' . sprintf(ak_t('TEST.V2_FEHLT'), implode(', ', array_slice($fehlt, 0, 12))
            . (count($fehlt) > 12 ? ' …' : ''));
    }
    if ($nc_fehlt) {
        $txt .= ' ' . sprintf(ak_t('TEST.V2_NC_FEHLT'), implode(', ', $nc_fehlt));
    }
    if ($nc_zuviel) {
        $txt .= ' ' . sprintf(ak_t('TEST.V2_NC_ZUVIEL'), implode(', ', $nc_zuviel));
    }
    return array($ok, $txt);
}

/** Die EVCC-Werte, die die Seite "AnkerSolix Steuerung" fuer den EVCC-Vorrang braucht (V3, E-E18). */
function ak_evcc_werte()
{
    return array(
        array('evcc2lox_lp1_laedt', 'LOX.EVCC_LAEDT'),
        array('evcc2lox_netz_kw', 'LOX.EVCC_NETZ'),
        array('evcc2lox_status_zaehler', 'LOX.EVCC_ZAEHLER'),
    );
}

/* ---------------- Befehlsbruecke 1.0.1 (V1, E-E1 bis E-E3) ---------------- */

/** Die Bruecke als Bibliothek laden (BB_NUR_LADEN) - installiert oder im Archiv. */
function ak_bruecke_laden()
{
    if (function_exists('bb_waechter')) {
        return true;
    }
    $p = ak_paths();
    $kand = array();
    if ($p['home'] !== '') {
        $kand[] = $p['bindir'] . '/befehlsbruecke.php';
    }
    $kand[] = dirname(dirname(__DIR__)) . '/bin/befehlsbruecke.php';
    foreach ($kand as $k) {
        if (is_file($k)) {
            if (!defined('BB_NUR_LADEN')) {
                define('BB_NUR_LADEN', true);
            }
            require_once $k;
            return function_exists('bb_waechter');
        }
    }
    return false;
}

/** Die Befehlsliste der Bruecke (bb_liste(): EINE Quelle fuer Reiter und Vorlage). array(Liste|null, Fehlertext). */
function ak_bruecke_liste()
{
    if (!ak_bruecke_laden()) {
        return array(null, ak_t('BEFEHL.T_NICHT_DA'));
    }
    list($z, $fehler) = bb_zuordnung_laden();
    if ($z === null) {
        return array(null, $fehler);
    }
    $GLOBALS['bb_zuordnung'] = $z;
    list($fehl) = bb_zuordnung_pruefen($z);
    if ($fehl) {
        return array(null, $fehl[0]);
    }
    return array(bb_liste($z, bb_einstellungen($z)), '');
}

/**
 * Die Bruecke sofort schalten - nach dem Speichern im Reiter MQTT und nach dem Zurueckspielen einer Sicherung
 * (Bauart fer_bruecke_schalten()). Soll sie laufen (befehle_mqtt_ein UND mqtt_ein): befehlsbruecke.sh start;
 * sonst, wenn sie laeuft: stop. Rueckgabe array(rc oder null = nichts zu tun, 'start'|'stop'|'', Ausgabe).
 */
function ak_bruecke_schalten($cfg)
{
    if (!ak_bruecke_laden()) {
        return array(1, '', ak_t('BEFEHL.T_NICHT_DA'));
    }
    $p = bb_pfade();
    if (!$p) {
        return array(1, '', ak_t('BEFEHL.T_KEINE_WURZEL'));
    }
    if (!empty($cfg['befehle_mqtt_ein']) && !empty($cfg['mqtt_ein'])) {
        list($rc, $aus) = bb_sh($p, 'start');
        return array($rc, 'start', $aus);
    }
    if (!bb_dienste()) {
        return array(null, '', '');
    }
    list($rc, $aus) = bb_sh($p, 'stop');
    return array($rc, 'stop', $aus);
}

/** Meldungen fuer die Oberflaeche nach ak_bruecke_schalten(): array(ok-Meldungen, Fehlermeldungen), maskiert. */
function ak_bruecke_meldungen($r)
{
    list($rc, $art, $aus) = $r;
    if ($art === 'start') {
        return $rc === 0 ? array(array(ak_t('BEFEHL.M_EIN') . ' ' . ak_e($aus)), array())
                         : array(array(), array(sprintf(ak_t('BEFEHL.M_START_FEHL'), ak_e($aus))));
    }
    if ($art === 'stop') {
        return $rc === 0 ? array(array(ak_t('BEFEHL.M_AUS')), array())
                         : array(array(), array(sprintf(ak_t('BEFEHL.M_STOP_FEHL'), ak_e($aus))));
    }
    if ($rc !== null && $rc !== 0) {
        return array(array(), array(sprintf(ak_t('BEFEHL.M_START_FEHL'), ak_e($aus))));
    }
    return array(array(), array());
}

/**
 * Lage der Befehlsbruecke fuer den Reiter Test: Dienst laeuft (argumentweise), zustand.json juenger
 * als 180 s, Abo steht. Rueckgabe array(true|false|null, Text) - null heisst "aus" (Haken).
 */
function ak_bruecke_lage()
{
    if (!ak_bruecke_laden()) {
        return array(false, ak_t('BEFEHL.T_NICHT_DA'));
    }
    if (!bb_pfade()) {
        return array(null, ak_t('BEFEHL.T_KEINE_WURZEL'));
    }
    list($soll, $grund) = bb_soll_ermitteln();
    if ($soll === 1) {
        return array(null, ak_t('BEFEHL.T_AUS'));
    }
    if ($soll !== 0) {
        return array(false, sprintf(ak_t('BEFEHL.T_DEFEKT'), ak_e($grund)));
    }
    $zu = bb_zustand_lesen();
    $pids = bb_dienste();
    $alter = (is_array($zu) && isset($zu['ts'])) ? time() - (int) $zu['ts'] : null;
    if ($pids && $alter !== null && $alter <= BB_WACHE_GRENZE && !empty($zu['abo'])) {
        $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
        $txt = sprintf(ak_t('BEFEHL.T_LAEUFT'), ak_e(implode(' ', $pids)),
            ak_e(is_string($zu['abo']) ? $zu['abo'] : ''),
            isset($zl['angenommen']) ? (int) $zl['angenommen'] : 0, isset($zl['abgelehnt']) ? (int) $zl['abgelehnt'] : 0);
        $lz = (isset($zu['letzter']) && is_array($zu['letzter'])) ? $zu['letzter'] : null;
        if ($lz !== null && isset($lz['name'])) {
            $txt .= ' ' . sprintf(ak_t('BEFEHL.T_LETZTER'), ak_e((string) $lz['name']),
                ak_e(isset($lz['ergebnis']) ? (string) $lz['ergebnis'] : '-'),
                isset($lz['zeit']) ? max(0, time() - (int) $lz['zeit']) : 0);
        } else {
            $txt .= ' ' . ak_t('BEFEHL.T_KEINER');
        }
        return array(true, $txt);
    }
    $wie = !$pids ? ak_t('BEFEHL.W_KEIN_DIENST') : ($alter === null ? ak_t('BEFEHL.W_KEIN_ZUSTAND')
        : ($alter > BB_WACHE_GRENZE ? sprintf(ak_t('BEFEHL.W_ALT'), $alter)
        : ak_t('BEFEHL.W_OHNE_ABO') . (is_array($zu) && !empty($zu['fehler']) ? ': ' . ak_e($zu['fehler']) : '')));
    return array(false, sprintf(ak_t('BEFEHL.T_STEHT'), $wie));
}

/**
 * Die Befehle der Brueckenvorlage VQ_ankersolix_steuern.xml (Entwurf 3.1/3.3, E-E2, E-E20): Titel wie im
 * Musterprojekt und in jeder Sprache gleich (es sind Objektnamen wie die Gateway-Namen, nicht Beschriftungen) -
 * Musterprojekt ("Anker: Hauslast setzen (W)" ..., Anlage 2-9 mit Ziffer "Anker 2: ..."), Befehl
 * "publish <praefix>/befehl/<name> <wert>" an den UDP-Eingang des Gateways. Die Themen kommen aus bb_liste()
 * (eine Quelle mit dem Abo der Bruecke); laesst sich die Bruecke nicht laden, aus derselben Regel.
 * Rueckgabe Liste von array('titel', 'ein', 'analog', 'kommentar').
 */
function ak_vo_befehle_mqtt($nummer = 1)
{
    $cfg = ak_config(false);
    $w = ak_topic_gueltig($cfg['mqtt_topic']) ? (string) $cfg['mqtt_topic'] : 'ankersolix';
    $nummer = max(1, min(9, (int) $nummer));
    $vor = $nummer === 1 ? '' : $nummer . '/';
    $themen = array();
    list($l) = ak_bruecke_liste();
    if (is_array($l)) {
        foreach ($l['befehle'] as $b) {
            $themen[$b['name']] = $b['thema'];
        }
    }
    $thema = function ($name) use ($themen, $w, $vor, $nummer) {
        $muster = ($nummer === 1 || $name === 'abruf') ? $name : '{nr}/' . $name;
        $t = isset($themen[$muster]) ? $themen[$muster] : $w . '/befehl/' . $muster;
        return str_replace('{nr}', (string) $nummer, $t);
    };
    $titel = $nummer === 1 ? 'Anker: ' : 'Anker ' . $nummer . ': ';
    $aus = array(
        array($titel . 'Hauslast setzen (W)', 'publish ' . $thema('hauslast') . ' <v.0>', true, ''),
        array($titel . 'Betriebsart Eigenverbrauch', 'publish ' . $thema('modus') . ' eigenverbrauch', false, ''),
        array($titel . 'Betriebsart Manuell', 'publish ' . $thema('modus') . ' manuell', false, ''),
        array($titel . 'Betriebsart Smart', 'publish ' . $thema('modus') . ' smart', false, ''),
        array($titel . 'Betriebsart Zeitfenster', 'publish ' . $thema('modus') . ' zeitfenster', false, ''),
        array($titel . 'Entladegrenze setzen (Proz)', 'publish ' . $thema('reserve') . ' <v.0>', true, ''),
        array($titel . 'Netzeinspeisung freigeben', 'publish ' . $thema('einspeisung') . ' 1', false, ''),
        array($titel . 'Netzeinspeisung sperren', 'publish ' . $thema('einspeisung') . ' 0', false, ''),
        array($titel . 'Einspeisegrenze setzen (W)', 'publish ' . $thema('einspeisegrenze') . ' <v.0>', true, ''),
        array($titel . 'Notstromreserve setzen (Proz)', 'publish ' . $thema('notstromreserve') . ' <v.0>', true, ''),
    );
    if ($nummer === 1) {
        $aus[] = array($titel . 'Sofort abrufen', 'publish ' . $thema('abruf') . ' 1', false, '');
    }
    return $aus;
}

/** Die Brueckenvorlage VQ_ankersolix_steuern.xml (VirtualOut an /dev/udp/<LoxBerry>/<Udpinport>, ohne Token).
 * Seit 0.9.33 (Nachtwelle N4) CRLF wie bb_vorlage() der Bruecke 1.0.2 und die Ausfuhren der Loxone Config
 * (Regeln/07); Inhalt sonst byte-gleich zu 0.9.32. */
function ak_vo_vorlage_mqtt($nummer = 1)
{
    $nummer = max(1, min(9, (int) $nummer));
    $host = preg_replace('/:[0-9]+\z/', '', ak_host());
    $z = array('<?xml version="1.0" encoding="utf-8"?>');
    $z[] = '<VirtualOut HintText="" Title="' . ak_x('AnkerSolix steuern' . ($nummer > 1 ? ' ' . $nummer : '') . ' (MQTT)')
         . '" Comment="' . ak_x(ak_t('VO.MQTT_KOMMENTAR')) . '" Address="' . ak_x('/dev/udp/' . $host . '/' . ak_udp_port())
         . '" CmdInit="" CloseAfterSend="true" CmdSep="">';
    $z[] = "\t" . '<Info templateType="3" minVersion="17010727"/>';
    foreach (ak_vo_befehle_mqtt($nummer) as $b) {
        $z[] = "\t" . '<VirtualOutCmd Title="' . ak_x($b[0]) . '" Comment="' . ak_x('Anker SOLIX: ' . preg_replace('/^Anker( [0-9])?: /', '', $b[0]) . ' (MQTT), nie retain')
            . '" CmdOnMethod="GET" CmdOffMethod="GET" CmdOn="' . ak_x($b[1])
            . '" CmdOnHTTP="" CmdOnPost="" CmdOff="" CmdOffHTTP="" CmdOffPost="" CmdAnswer=""'
            . ($b[2] ? ' Analog="true"' : '') . ' Repeat="0" RepeatRate="0"'
            . ($b[2] ? ' SourceValLow="0" DestValLow="0" SourceValHigh="10" DestValHigh="10"' : '') . ' HintText=""/>';
    }
    $z[] = '</VirtualOut>';
    return array('VQ_ankersolix_steuern' . ($nummer > 1 ? $nummer : '') . '.xml', implode("\r\n", $z) . "\r\n");
}

/* ---------------- Abraeumen anstossen (K22, E-E9) ---------------- */

/**
 * Ein Argument fuer die Schale anfuehren, Byte fuer Byte: fuer Themen, Werte und Texte, nicht fuer Pfade.
 * Bis 0.9.34 stand hier escapeshellarg(). Es verwirft unter PHP 7.4 jedes Byte, das im LC_CTYPE kein gueltiges Zeichen ist; Apache startet mit LANG=C, eine
 * Befehlsbruecke ohne LANG: aus "Kueche" mit Umlaut wurde "Kche", ohne Fehler (am Geraet gemessen 01.11.2026). setlocale() fehlt, wo keine UTF-8-Locale
 * erzeugt ist, und aendert basename() und PCRE. Einfache Anfuehrungszeichen sind fuer sh und dash byte-erhaltend; ein Nullbyte kann kein Argument tragen.
 */
function ak_shell_arg($s)
{
    return "'" . str_replace("'", "'\\''", str_replace("\0", '', (string) $s)) . "'";
}

/**
 * Das Abraeumen mit Ruecklesen fuer ein Praefix ABGEKOPPELT starten (ankersolix.py --abraeumen <praefix>) - die
 * Seite wartet nicht die 6 s am Broker ab (Bauart Marstek: Deskriptoren > 2 geschlossen, kein Erbe der
 * Sperren). Das Ergebnis steht im Protokoll und als Einmalmeldung beim naechsten Seitenaufbau. Kein Kennwort in
 * der Befehlszeile - der Dienst liest den Broker-Zugang selbst. Rueckgabe gestartet | kein_start | ungueltig.
 */
function ak_abraeumen_anstossen($praefix)
{
    if (!ak_topic_gueltig($praefix)) {
        return 'ungueltig';
    }
    $p = ak_paths();
    $py = $p['bindir'] . '/venv/bin/python3';
    $skript = $p['bindir'] . '/ankersolix.py';
    if ($p['home'] === '' || !is_file($py) || !is_file($skript)) {
        return 'kein_start';
    }
    $log = $p['log'];
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'erg=$(' . escapeshellarg($py) . ' ' . escapeshellarg($skript) . ' --abraeumen ' . ak_shell_arg($praefix)
            . ' 2>&1 | head -n 5 | tr -d "\r"); '
            . 'printf "[%s] INFO Abraeumen (Reiter MQTT): %s\n" "$(date "+%Y-%m-%d %H:%M:%S")" "$erg" >> '
            . escapeshellarg($log);
    @exec('bash -c ' . ak_shell_arg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** Die Praefixe, unter denen der Dienst je retained gesendet hat (Merker und Zweitschrift, K22) - nur gelesen. */
function ak_gemerkte_praefixe()
{
    $p = ak_paths();
    $aus = array();
    $dateien = array($p['datadir'] . '/mqtt_praefixe.json');
    if ($p['home'] !== '') {
        $dateien[] = $p['home'] . '/config/plugins/' . $p['plugin'] . '.mqtt_praefixe.json';
    }
    foreach ($dateien as $f) {
        $d = ak_json_lesen($f);
        if (isset($d['praefixe']) && is_array($d['praefixe'])) {
            foreach (array_keys($d['praefixe']) as $k) {
                if (ak_topic_gueltig((string) $k)) {
                    $aus[(string) $k] = true;
                }
            }
        }
    }
    return array_keys($aus);
}

/**
 * Nach dem Speichern im Reiter MQTT und nach dem Zurueckspielen (K22, V1): jedes Praefix, unter dem retained
 * gesendet wurde und das jetzt nicht mehr das Sendepraefix ist ("MQTT aus" oder Praefixwechsel), abgekoppelt
 * abraeumen lassen - auch wenn MQTT schon vorher aus war, sofern es im Merker steht; danach die Bruecke schalten.
 * $vorher: array(mqtt_ein, mqtt_topic) vor dem Speichern. Rueckgabe array(Meldungen, Beanstandungen), maskiert.
 */
function ak_nach_mqtt_speichern($vorher, $cfg)
{
    $ok = array();
    $fehl = array();
    $aktiv = !empty($cfg['mqtt_ein']) ? (string) $cfg['mqtt_topic'] : '';
    $alt = ak_gemerkte_praefixe();
    if (!empty($vorher[0]) && ak_topic_gueltig($vorher[1]) && !in_array($vorher[1], $alt, true)) {
        $alt[] = (string) $vorher[1];
    }
    sort($alt);
    foreach ($alt as $pr) {
        if ($pr === $aktiv) {
            continue;
        }
        $r = ak_abraeumen_anstossen($pr);
        if ($r === 'gestartet') {
            $ok[] = sprintf(ak_t('MQTT.M_ABRAEUMEN'), ak_e($pr));
        } else {
            $fehl[] = sprintf(ak_t('MQTT.M_ABRAEUMEN_NICHT'), ak_e($pr));
        }
    }
    list($bo, $bf) = ak_bruecke_meldungen(ak_bruecke_schalten($cfg));
    return array(array_merge($ok, $bo), array_merge($fehl, $bf));
}

/* ---------------- Lebenszeichen, Monatssumme, Strompreis (Reiter Test, healthcheck) ---------------- */

/** Was der Dienst zuletzt als Lebenszeichen gerechnet hat (zustand.json), oder null. */
function ak_lebenszeichen()
{
    $zu = ak_zustand();
    return (isset($zu['lebenszeichen']) && is_array($zu['lebenszeichen'])) ? $zu['lebenszeichen'] : null;
}

/**
 * status/ok des Dienstes gegen OK des Endpunkts (N5): dieselbe Grenze (3 x wirksamer Takt) in zwei Sprachen.
 * Rueckgabe array(stand, text).
 */
function ak_lebenszeichen_abgleich($cfg)
{
    $lz = ak_lebenszeichen();
    if ($lz === null || !isset($lz['ok'], $lz['ts'])) {
        return array(-1, ak_t('TEST.A_LEBEN_UNBEKANNT'));
    }
    $l = ak_loxone();
    $alter = ak_alter();
    $ok_ep = (!empty($l['ok']) && $alter >= 0 && $alter <= ak_ok_grenze($cfg)) ? 1 : 0;
    $vor = max(0, time() - (int) $lz['ts']);
    $grenze_d = isset($lz['grenze']) ? (int) $lz['grenze'] : -1;
    if ($grenze_d !== ak_ok_grenze($cfg)) {
        return array(0, sprintf(ak_t('TEST.A_LEBEN_GRENZE'), $grenze_d, ak_ok_grenze($cfg)));
    }
    $txt = sprintf(ak_t('TEST.A_LEBEN'), (int) $lz['zaehler'], $vor, (int) $lz['ok'], $ok_ep,
        !empty($lz['gesendet']) ? ak_t('TEST.A_LEBEN_GESENDET') : ak_t('TEST.A_LEBEN_NICHT_GESENDET'));
    if ($vor > 150) {
        return array(0, $txt . ' ' . ak_t('TEST.A_LEBEN_ALT'));
    }
    // Zwischen dem Lebenszeichen und jetzt kann die Grenze ueberschritten worden sein - dann nur Hinweis.
    return array((int) $lz['ok'] === $ok_ep ? 1 : -1, $txt);
}

/** Monatssumme Dienst (anlage1 'monat') gegen ak_energie_summe() (N3, E-E7) - Feld pv. */
function ak_monat_abgleich()
{
    $a = ak_anlagen();
    if (!isset($a['1']) || !isset($a['1']['monat']) || !is_array($a['1']['monat'])) {
        return array(-1, ak_t('TEST.A_MONAT_UNBEKANNT'));
    }
    $d = $a['1']['monat']['pv'];
    $e = ak_energie_summe(1, 'monat');
    $e = $e['pv'];
    if ($d === null && $e === null) {
        return array(-1, ak_t('TEST.A_MONAT_LEER'));
    }
    $gleich = ($d !== null && $e !== null && abs((float) $d - (float) $e) < 0.006);
    return array($gleich ? 1 : 0, sprintf(ak_t('TEST.A_MONAT'), $d === null ? '-1' : ak_e($d), $e === null ? '-1' : ak_e($e)));
}

/**
 * Die Lage der Preisquelle haus/strompreis (V2b, E-E10) aus zustand.json - die Oberflaeche oeffnet keine eigene
 * Verbindung. Rueckgabe array(stand, text, lage): stand 1 = Preise da, -1 = aus oder schweigt (Hinweis),
 * 0 = unbrauchbar/deckt die Stunde nicht.
 */
function ak_preis_lage($cfg)
{
    if (empty($cfg['strompreis_ein'])) {
        return array(-1, ak_t('PREIS.AUS'), 'aus');
    }
    $zu = ak_zustand();
    $p = (isset($zu['preis']) && is_array($zu['preis'])) ? $zu['preis'] : null;
    if ($p === null || !isset($p['lage'])) {
        return array(-1, ak_t('PREIS.NOCH_NICHT'), 'unbekannt');
    }
    switch ((string) $p['lage']) {
        case 'haus':
            $h = array();
            foreach ((isset($p['guenstigste']) && is_array($p['guenstigste'])) ? $p['guenstigste'] : array() as $t) {
                $h[] = date('H', (int) $t);
            }
            return array(1, sprintf(ak_t('PREIS.HAUS'), ak_e(str_replace('.', ',', (string) $p['jetzt_ct'])),
                (int) $p['rang'], (int) $p['stunden'], ak_e(implode(', ', $h)),
                ak_e(isset($p['anbieter']) ? (string) $p['anbieter'] : '-')), 'haus');
        case 'schweigt':
            $s = isset($p['seit_s']) ? (int) $p['seit_s'] : -1;
            return array(-1, $s >= 0 ? sprintf(ak_t('PREIS.SCHWEIGT'), $s) : ak_t('PREIS.NIE'), 'schweigt');
        case 'aus':
            return array(-1, ak_t('PREIS.DIENST_AUS') . (!empty($p['grund']) ? ' (' . ak_e($p['grund']) . ')' : ''), 'aus');
        case 'deckt_stunde_nicht':
            return array(0, ak_t('PREIS.DECKT_NICHT'), 'deckt_stunde_nicht');
    }
    return array(0, sprintf(ak_t('PREIS.UNBRAUCHBAR'), ak_e(isset($p['grund']) ? (string) $p['grund'] : '-')), 'unbrauchbar');
}

/** Fassung von paho-mqtt im venv (N10) - nur im offenen Reiter Test (startet Python). */
function ak_paho_fassung()
{
    $py = ak_paths()['bindir'] . '/venv/bin/python3';
    if (!is_file($py)) {
        return '';
    }
    $ausgabe = array();
    @exec(escapeshellcmd($py) . ' -c ' . escapeshellarg(
        'import importlib.metadata as m; print(m.version("paho-mqtt"))') . ' 2>/dev/null', $ausgabe);
    return trim(implode('', $ausgabe));
}

/* ---------------- Healthcheck ---------------- */

/** Der Waechter startete den Dienst in den letzten 24 h neu; nach dem Hochfahren des LoxBerry ist das ueblich. */
function ak_gesund_waechter()
{
    list($n, $um) = ak_waechter_stand();
    $ts = $um !== '' ? strtotime($um) : false;
    $seit = gesund_laufzeit();
    $spanne = $seit >= 0 ? min(86400, $seit - 600) : 86400;
    return $n > 0 && $ts !== false && time() - $ts < $spanne ? array(4, sprintf(ak_t('GESUND.WAECHTER'), $n, $um)) : null;
}

/** Fakten fuer den Healthcheck; Rueckgabe siehe Kopf von gesund.php. */
function ak_gesund_lage()
{
    $p = ak_paths();
    ak_json_lesen($p['zugang'], $z_stand);
    $cfg = ak_config(false);
    $z = ak_zugang();
    $fehlt = array();
    if ($z_stand !== 'kaputt') {
        if ($z['email'] === '') { $fehlt[] = ak_t('EINST.L_EMAIL'); }
        if ($z['laenge'] === 0) { $fehlt[] = ak_t('EINST.L_PASSWORT'); }
    }
    $neu = count($fehlt) === 2;
    $b = array(gesund_b_konfig($z_stand === 'kaputt'),
        $neu ? gesund_b_einrichten(gesund_aufzaehlung($fehlt)) : gesund_b_fehlt($fehlt));
    $laeuft = ak_dienst_pid() > 0;
    $alter = ak_alter();
    if (!$neu) {
        $b[] = gesund_b_dienst(ak_dienst_soll() === 1 || ak_start_gescheitert(), $laeuft);
        $b[] = ak_gesund_waechter();
    }
    if (!$neu && $laeuft) {
        $b[] = gesund_b_alter('ABRUF', $alter, max((int) $cfg['melden_alter'], ak_ok_grenze($cfg)), null,
            gesund_dateialter($p['datadir'] . '/dienst.pid'));
        if ($alter >= 0 && !ak_anlagen() && !ak_geraete()) { $b[] = array(4, ak_t('GESUND.KEINE_ANLAGE')); }
        if (!empty($cfg['strompreis_ein'])) {
            list(, $text, $lage) = ak_preis_lage($cfg);
            if ($lage !== 'haus') { $b[] = array(6, sprintf(ak_t('GESUND.PREIS'), $text)); }
        }
    }
    return array('bereit' => !$neu, 'befunde' => $b, 'gut' => gesund_gut('ABRUF', $alter),
        'mqtt' => empty($cfg['mqtt_ein']) ? '' : 'udp', 'haken' => empty($cfg['mqtt_ein']) ? null : ak_v2_haken_soll($cfg));
}

/* ---------------- Verlauf ---------------- */

/** Messpunkte eines Tages: Array von array(ts, soc, batp). */
function ak_verlauf_lesen($nummer, $tag = '')
{
    if ($tag === '') {
        $tag = date('Ymd');
    }
    if (!preg_match('/^[0-9]{8}\z/', (string) $tag)) {
        return array();
    }
    $f = ak_paths()['datadir'] . '/verlauf/anlage' . (int) $nummer . '_' . $tag . '.csv';
    $out = array();
    if (is_file($f)) {
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: array() as $zeile) {
            $c = explode(';', $zeile);
            if (count($c) >= 2) {
                $out[] = array((int) $c[0], (float) $c[1], isset($c[2]) && $c[2] !== '' ? (float) $c[2] : 0);
            }
        }
    }
    return $out;
}

/**
 * Welche Tage liegen ueberhaupt vor - neuester zuerst.
 *
 * Bis 0.9.6 hielt der Dienst bis zu 90 Tage vor, die Oberflaeche zeigte aber
 * immer nur den heutigen: die Einstellung "Verlauf aufbewahren" hatte keine
 * sichtbare Wirkung. Entweder es gibt eine Tagesauswahl, oder die Einstellung
 * ist irrefuehrend.
 */
function ak_verlauf_tage($nummer)
{
    $ordner = ak_paths()['datadir'] . '/verlauf';
    $tage = array();
    foreach (glob($ordner . '/anlage' . (int) $nummer . '_*.csv') ?: array() as $f) {
        if (preg_match('/_([0-9]{8})\.csv\z/', $f, $m)) {
            $tage[] = $m[1];
        }
    }
    rsort($tage);
    return $tage;
}

/**
 * Tagesenergien aus der eigenen Aufzeichnung.
 *
 * Die Cloud liefert nur "heute"; um Mitternacht faellt der Wert auf 0 zurueck.
 * Wer in Loxone eine Statistik fuehrt, verliert damit den Tagesabschluss. Der
 * Dienst schreibt die Tagessummen deshalb selbst fort.
 *
 * Rueckgabe: Datum (JJJJ-MM-TT) => array der Energiewerte.
 */
function ak_energie_lesen($nummer, $von = '', $bis = '')
{
    $f = ak_paths()['datadir'] . '/energie/anlage' . (int) $nummer . '.csv';
    $out = array();
    if (!is_file($f)) {
        return $out;
    }
    foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: array() as $zeile) {
        $c = explode(';', $zeile);
        if (count($c) < 7 || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $c[0])) {
            continue;
        }
        if ($von !== '' && $c[0] < $von) { continue; }
        if ($bis !== '' && $c[0] > $bis) { continue; }
        $out[$c[0]] = array(
            'pv'                 => $c[1] === '' ? null : (float) $c[1],
            'batterie_geladen'   => $c[2] === '' ? null : (float) $c[2],
            'batterie_abgegeben' => $c[3] === '' ? null : (float) $c[3],
            'haus'               => $c[4] === '' ? null : (float) $c[4],
            'netzbezug'          => $c[5] === '' ? null : (float) $c[5],
            'netzeinspeisung'    => $c[6] === '' ? null : (float) $c[6],
        );
    }
    return $out;
}

/** Summe ueber einen Zeitraum: 'monat', 'jahr' oder 'gesamt'. */
function ak_energie_summe($nummer, $zeitraum = 'monat', $stichtag = '')
{
    $stichtag = $stichtag !== '' ? $stichtag : date('Y-m-d');
    if ($zeitraum === 'monat') {
        $von = substr($stichtag, 0, 7) . '-01';
        $bis = date('Y-m-t', strtotime($von));
    } elseif ($zeitraum === 'jahr') {
        $von = substr($stichtag, 0, 4) . '-01-01';
        $bis = substr($stichtag, 0, 4) . '-12-31';
    } else {
        $von = '';
        $bis = '';
    }
    $summe = array('pv' => null, 'batterie_geladen' => null, 'batterie_abgegeben' => null,
                   'haus' => null, 'netzbezug' => null, 'netzeinspeisung' => null, 'tage' => 0);
    foreach (ak_energie_lesen($nummer, $von, $bis) as $tag) {
        $summe['tage']++;
        foreach ($tag as $k => $v) {
            if ($v === null) {
                continue;
            }
            $summe[$k] = ($summe[$k] === null ? 0.0 : $summe[$k]) + $v;
        }
    }
    foreach ($summe as $k => $v) {
        if ($k !== 'tage' && $v !== null) {
            $summe[$k] = round($v, 2);
        }
    }
    return $summe;
}

/* ---------------- Protokoll ----------------
 *
 * NICHT die ganze Datei einlesen und NICHT exec("tail"). An 12.000 Zeilen
 * (610 kB) gemessen, je 20 Durchlaeufe:
 *     file() + array_reverse   0,37 ms   zusaetzlich 2048 kB
 *     exec("tail -n 400")      2,17 ms   zusaetzlich    0 kB
 *     rueckwaerts mit fseek    0,05 ms   zusaetzlich    0 kB
 * Ein Prozessstart kostet mehr, als das Einlesen je gespart hat.
 */
function ak_log_ende($datei, $anzahl = 400, $block = 8192)
{
    // Erst fragen, dann oeffnen. Ein @fopen() auf eine fehlende Datei ist
    // stumm, aber nicht folgenlos: ein gesetzter Fehlerbehandler sieht die
    // Warnung trotzdem, und im Pruefstand steht sie dann als Befund da.
    // Die Protokolldatei fehlt regelmaessig - vor dem ersten Start gibt es
    // sie noch gar nicht.
    if (!is_file($datei)) {
        return array();
    }
    $fp = @fopen($datei, 'rb');
    if ($fp === false) {
        return array();
    }
    fseek($fp, 0, SEEK_END);
    $pos = ftell($fp);
    $puffer = '';
    $zeilen = array();
    while ($pos > 0 && count($zeilen) <= $anzahl) {
        $lese = (int) min($block, $pos);
        $pos -= $lese;
        fseek($fp, $pos, SEEK_SET);
        $puffer = fread($fp, $lese) . $puffer;
        $zeilen = explode("\n", $puffer);
    }
    fclose($fp);
    $zeilen = array_values(array_filter(array_map('rtrim', $zeilen), 'strlen'));
    return array_slice(array_reverse($zeilen), 0, $anzahl);
}

/* ---------------- MQTT-Gateway ----------------
 *
 * Das MQTT-Gateway ist seit LoxBerry 3 Bestandteil des Systems, kein Plugin.
 * Es wird nicht nachinstalliert, sondern unter System -> MQTT Gateway
 * eingeschaltet.
 *
 * Mqtt.Brokerhost ist ab Werk auf 'localhost' gesetzt. Eine Pruefung darauf
 * beantwortet also NICHT die Frage, ob Nachrichten ankommen koennen.
 * Massgeblich ist Gatewayautostart.
 */
function ak_mqtt_zustand()
{
    $p = ak_paths();
    $leer = array('gefunden' => 0, 'autostart' => 0, 'fassung' => 0, 'udpport' => 0,
                  'broker' => '', 'brokerport' => '', 'websocket' => '');
    if ($p['home'] === '') {
        return $leer;
    }
    $gen = ak_json_lesen($p['home'] . '/config/system/general.json');
    $m = array();
    if (isset($gen['Mqtt']) && is_array($gen['Mqtt'])) {
        $m = $gen['Mqtt'];
    } elseif (isset($gen['mqtt']) && is_array($gen['mqtt'])) {
        $m = $gen['mqtt'];
    }
    if (!$m) {
        return $leer;
    }
    $hol = function ($gross, $klein) use ($m) {
        if (isset($m[$gross])) {
            return $m[$gross];
        }
        return isset($m[$klein]) ? $m[$klein] : '';
    };
    return array(
        'gefunden'   => 1,
        'autostart'  => gesund_autostart($hol('Gatewayautostart', 'gatewayautostart')) ? 1 : 0,
        /* Die FASSUNG des MQTT-Gateways, ab Werk 1. Sie entscheidet, was der
         * Anwender eintragen muss: unter V1 jedes Thema von Hand, ab V2
         * erscheint die Themengruppe von selbst in den Subscriptions.
         * 0 heisst "nicht feststellbar" - dann wird nichts behauptet,
         * sondern es werden beide Faelle genannt. */
        'fassung'    => (int) $hol('Gatewayversion', 'gatewayversion'),
        'udpport'    => (int) $hol('Udpinport', 'udpinport'),
        'broker'     => (string) $hol('Brokerhost', 'brokerhost'),
        'brokerport' => (string) $hol('Brokerport', 'brokerport'),
        'websocket'  => (string) $hol('Websocketport', 'websocketport'),
    );
}

/**
 * Der Hinweis zum MQTT-Abo - in der Fassung, die zum GATEWAY passt.
 *
 * Bis hierher stand an den Ausgabestellen unbedingt "Ohne diesen Eintrag
 * kommt am Miniserver nichts an". Das gilt fuer Gateway V1, wo jedes Thema
 * von Hand einzutragen ist. Ab V2 erscheint die Themengruppe von selbst in
 * den Subscriptions - der Satz schickte jeden V2-Anwender zu einem
 * Eingabeplatz, den es nicht gibt.
 *
 * Drei Ausgaenge, nicht zwei: ist die Fassung nicht feststellbar, werden
 * BEIDE Faelle genannt statt einer behauptet.
 */
function ak_abo_text()
{
    $m = ak_mqtt_zustand();
    $f = isset($m['fassung']) ? (int) $m['fassung'] : 0;
    if ($f <= 0) {
        return ak_t('MQTT.ABO_UNBEKANNT');
    }
    $gemessen = ' <span class="sm-mono">'
              . sprintf(ak_t('MQTT.ABO_GEMESSEN'), $f) . '</span>';
    return ak_t($f >= 2 ? 'MQTT.ABO_V2' : 'MQTT.ABO_WARNUNG') . $gemessen;
}


/**
 * Alle Themen, die der Dienst veroeffentlicht, mit ihrer Bedeutung.
 *
 * Diese Liste IST die Anleitung. Sie wird an den Sendecode angeglichen, nicht
 * umgekehrt - der Reiter Test misst beide gegeneinander.
 *
 * 'ts' und 'fehler' sind seit 0.9.7 dabei. Ueber MQTT gibt es kein "Alter":
 * beim Senden ist es immer null. Wer die beiden Wege gleich behandeln will,
 * veroeffentlicht den ZEITSTEMPEL und laesst die Gegenseite rechnen. Ohne ihn
 * ist ein toter Dienst von einem gesunden nicht zu unterscheiden - es wird
 * schlicht nichts mehr gesendet, und die letzten Werte bleiben im Broker
 * stehen.
 *
 * Die Spalte "Bedeutung" ist als BESCHRIFTUNG geschrieben, nicht als Satz:
 * Werte, die ueber MQTT gehen, bekommen keine Importvorlage, aus der Loxone
 * einen Anzeigenamen bilden koennte. Diese Spalte ist die einzige brauchbare
 * Vorlage fuer den Namen, den man in Loxone von Hand setzt.
 */
function ak_mqtt_themen()
{
    /* Alle Themen, die der Dienst veroeffentlicht, mit ihrer Bedeutung - die Liste
     * IST die Anleitung (Sendeliste, Reiter, Namenstabelle, Hakenliste). Sie wird
     * an den Sendecode angeglichen, nicht umgekehrt; der Reiter Test misst beide
     * gegeneinander (ankersolix.py --themen).
     *
     * Seit 0.9.32: das Lebenszeichen status/zaehler, ok, alter, fehler (fest alle
     * 60 s, E5/E-E5) und je Anlage die Summen des laufenden Monats und Jahres
     * (N3, E-E7). ok, ts und fehler an der Wurzel gehen noch eine Fassung weiter
     * (E-E6) und tragen in der Namenstabelle "alt". */
    return array(
        'ok'                          => 'AK_MQTT.OK',
        'ts'                          => 'AK_MQTT.TS',
        'fehler'                      => 'AK_MQTT.FEHLER',
        'status/zaehler'              => 'AK_MQTT.ST_ZAEHLER',
        'status/ok'                   => 'AK_MQTT.ST_OK',
        'status/alter'                => 'AK_MQTT.ST_ALTER',
        'status/fehler'               => 'AK_MQTT.ST_FEHLER',
        'anlagen'                     => 'AK_MQTT.ANLAGEN',
        'anlageN/soc'                 => 'AK_MQTT.SOC',
        'anlageN/pv'                  => 'AK_MQTT.PV',
        'anlageN/laden'               => 'AK_MQTT.LADEN',
        'anlageN/entladen'            => 'AK_MQTT.ENTLADEN',
        'anlageN/batp'                => 'AK_MQTT.BATP',
        'anlageN/ausgang'             => 'AK_MQTT.AUSGANG',
        'anlageN/haus'                => 'AK_MQTT.HAUS',
        'anlageN/netzbezug'           => 'AK_MQTT.NETZBEZUG',
        'anlageN/netzeinspeisung'     => 'AK_MQTT.NETZEINSP',
        'anlageN/sollwert'            => 'AK_MQTT.SOLLWERT',
        'anlageN/modus'               => 'AK_MQTT.MODUS',
        'anlageN/reserve'             => 'AK_MQTT.RESERVE',
        'anlageN/einspeisung'         => 'AK_MQTT.EINSPEISUNG',
        'anlageN/einspeisegrenze'     => 'AK_MQTT.GRENZE',
        'anlageN/prognose'            => 'AK_MQTT.PROGNOSE',
        'anlageN/name'                => 'AK_MQTT.NAME',
        'anlageN/energie/pv'          => 'AK_MQTT.E_PV',
        'anlageN/energie/batterie_geladen'   => 'AK_MQTT.E_LADEN',
        'anlageN/energie/batterie_abgegeben' => 'AK_MQTT.E_ENTLADEN',
        'anlageN/energie/haus'        => 'AK_MQTT.E_HAUS',
        'anlageN/energie/netzbezug'   => 'AK_MQTT.E_NETZBEZUG',
        'anlageN/energie/netzeinspeisung' => 'AK_MQTT.E_NETZEINSP',
        'anlageN/zaehler/pv'          => 'AK_MQTT.Z_PV',
        'anlageN/zaehler/haus'        => 'AK_MQTT.Z_HAUS',
        'anlageN/zaehler/netzbezug'   => 'AK_MQTT.Z_NETZBEZUG',
        'anlageN/zaehler/netzeinspeisung' => 'AK_MQTT.Z_NETZEINSP',
        'anlageN/monat/pv'            => 'AK_MQTT.M_PV',
        'anlageN/monat/batterie_geladen'   => 'AK_MQTT.M_LADEN',
        'anlageN/monat/batterie_abgegeben' => 'AK_MQTT.M_ENTLADEN',
        'anlageN/monat/haus'          => 'AK_MQTT.M_HAUS',
        'anlageN/monat/netzbezug'     => 'AK_MQTT.M_NETZBEZUG',
        'anlageN/monat/netzeinspeisung' => 'AK_MQTT.M_NETZEINSP',
        'anlageN/jahr/pv'             => 'AK_MQTT.J_PV',
        'anlageN/jahr/batterie_geladen'   => 'AK_MQTT.J_LADEN',
        'anlageN/jahr/batterie_abgegeben' => 'AK_MQTT.J_ENTLADEN',
        'anlageN/jahr/haus'           => 'AK_MQTT.J_HAUS',
        'anlageN/jahr/netzbezug'      => 'AK_MQTT.J_NETZBEZUG',
        'anlageN/jahr/netzeinspeisung' => 'AK_MQTT.J_NETZEINSP',
        'geraet/<SN>/soc'             => 'AK_MQTT.G_SOC',
        'geraet/<SN>/pv'              => 'AK_MQTT.G_PV',
        'geraet/<SN>/ausgang'         => 'AK_MQTT.G_AUSGANG',
        'geraet/<SN>/laden'           => 'AK_MQTT.G_LADEN',
        'geraet/<SN>/sollwert'        => 'AK_MQTT.G_SOLLWERT',
        'geraet/<SN>/online'          => 'AK_MQTT.G_ONLINE',
        'geraet/<SN>/wlan'            => 'AK_MQTT.G_WLAN',
        'geraet/<SN>/leistung'        => 'AK_MQTT.G_LEISTUNG',
        'geraet/<SN>/fw'              => 'AK_MQTT.G_FW',
    );
}

/**
 * Die Themen, die der Dienst WIRKLICH bildet: ankersolix.py --themen
 * (Verbesserung b2, 30.09.2026). null, wenn der Dienst nicht zu fragen ist.
 */
function ak_dienst_themen()
{
    $p = ak_paths();
    $py = $p['bindir'] . '/venv/bin/python3';
    $skript = $p['bindir'] . '/ankersolix.py';
    if (!is_file($py) || !is_file($skript)) {
        return null;
    }
    $ausgabe = array();
    $rc = 1;
    @exec(escapeshellcmd($py) . ' ' . escapeshellarg($skript) . ' --themen 2>/dev/null', $ausgabe, $rc);
    $d = json_decode(implode('', $ausgabe), true);
    if ($rc !== 0 || !is_array($d)) {
        return null;
    }
    return array_values(array_filter($d, 'is_string'));
}

/**
 * Die Themenliste gegen den Sendecode halten.
 *
 * Der teuerste Befund der Renault-Sitzung: Oberflaeche, Baustein-Liste und
 * Importdatei nannten fuenf Themen, die der Sendecode nie veroeffentlicht hat.
 * Wer die Importdatei einlas, bekam virtuelle Eingaenge, die dauerhaft auf 0
 * standen - ohne Fehlermeldung. Angeglichen wird die Anleitung an den
 * Sendecode, nicht umgekehrt; diese Zeile findet den Unterschied.
 *
 * Bis 0.9.23 las diese Zeile die Tabelle MQTT_THEMEN aus dem Quelltext des
 * Dienstes - Tabelle gegen Tabelle. 'anlageN/prognose' stand in beiden und
 * wurde nie gesendet (Befund MQTT M1), die Zeile zeigte einen Haken. Jetzt
 * fragt sie den Dienst, welche Themen er aus einem Musterabbild bildet
 * (--themen), und vergleicht in beiden Richtungen. Laesst er sich nicht
 * fragen, ist die Zeile grau - "nicht geprueft", nicht "in Ordnung".
 *
 * Rueckgabe: array(stand, text)
 */
function ak_themen_abgleich()
{
    $dienst = ak_dienst_themen();
    if ($dienst === null) {
        return array(-1, ak_t('TEST.A_THEMEN_UNBEKANNT'));
    }
    // Eine leere Menge ist kein Einklang (Hausregeln, 6).
    if (!$dienst) {
        return array(0, ak_t('TEST.A_THEMEN_LEER'));
    }
    $hier = array_keys(ak_mqtt_themen());
    $nur_hier = array_values(array_diff($hier, $dienst));
    $nur_dort = array_values(array_diff($dienst, $hier));
    if (!$nur_hier && !$nur_dort) {
        return array(1, sprintf(ak_t('TEST.A_THEMEN_OK'), count($hier)));
    }
    $s = array();
    // Themennamen wie geraet/<SN>/fw maskieren - sonst verschluckt der Browser sie als Tag.
    if ($nur_hier) { $s[] = ak_t('TEST.A_THEMEN_NUR_LISTE') . ': ' . htmlspecialchars(implode(', ', $nur_hier), ENT_QUOTES, 'UTF-8'); }
    if ($nur_dort) { $s[] = ak_t('TEST.A_THEMEN_NUR_CODE') . ': ' . htmlspecialchars(implode(', ', $nur_dort), ENT_QUOTES, 'UTF-8'); }
    return array(0, implode(' | ', $s));
}

/**
 * Die Retain-Tabelle des Dienstes (MQTT_RETAINED in bin/ankersolix.py).
 *
 * Sie steht an EINER Stelle, im Dienst, der danach sendet; die Oberflaeche
 * liest sie nur (Regeln/07: "Die Retain-Tabelle gehoert in die gemeinsame
 * Datei, aus der auch die Oberflaeche sie liest"). Rueckgabe: Liste der
 * Themenstaemme, oder null, wenn der Block nicht lesbar ist - dann zeigt die
 * Spalte "unbekannt", nie ein geratenes "nein".
 */
function ak_retain_themen()
{
    $p = ak_paths();
    $py = $p['bindir'] . '/ankersolix.py';
    if (!is_file($py)) {
        $py = dirname(dirname(__DIR__)) . '/bin/ankersolix.py';
    }
    if (!is_file($py)) {
        return null;
    }
    $quelle = (string) @file_get_contents($py);
    if (!preg_match('/^MQTT_RETAINED\s*=\s*\((.*?)\)\s*\n/ms', $quelle, $m)) {
        return null;
    }
    preg_match_all('/"([^"]+)"/', $m[1], $t);
    return $t[1];
}

/**
 * Die Retain-Tabelle pruefen: lesbar, nicht leer, nur Themen der Liste, und
 * weder Lebenszeichen noch Dienstaussage darin (ok, ts, fehler - Regeln/07,
 * Entscheidungen 03.09., 18.09. und 19.09.2026).
 *
 * Rueckgabe: array(stand, text)
 */
function ak_retain_abgleich()
{
    /* Die Retain-Tabelle pruefen: lesbar, nicht leer, nur Themen der Liste, und
     * weder Lebenszeichen noch Dienstaussage darin (ok, ts, fehler und seit 0.9.32
     * status/* - Regeln/07, Entscheidungen 03.09., 18.09. und 19.09.2026).
     * Rueckgabe: array(stand, text) */
    $r = ak_retain_themen();
    if ($r === null) {
        return array(-1, ak_t('TEST.A_RETAIN_UNBEKANNT'));
    }
    if (!$r) {
        return array(0, ak_t('TEST.A_RETAIN_LEER'));
    }
    $liste = array_keys(ak_mqtt_themen());
    $fremd = array_values(array_diff($r, $liste));
    $leben = array();
    foreach ($r as $ak_rt) {
        if (in_array($ak_rt, array('ok', 'ts', 'fehler'), true) || strpos($ak_rt, 'status/') === 0) {
            $leben[] = $ak_rt;
        }
    }
    $s = array();
    if ($fremd) { $s[] = ak_t('TEST.A_RETAIN_FREMD') . ': ' . ak_e(implode(', ', $fremd)); }
    if ($leben) { $s[] = ak_t('TEST.A_RETAIN_LEBEN') . ': ' . ak_e(implode(', ', $leben)); }
    if ($s) {
        return array(0, implode(' | ', $s));
    }
    return array(1, sprintf(ak_t('TEST.A_RETAIN_OK'), count($r), count($liste)));
}

/* ==================================================================
 * Loxone-Vorlagen
 *
 * Nachbau der Bausteine aus LoxBerry::LoxoneTemplateBuilder; das Modul gibt es
 * nur in Perl. Attributreihenfolge, CRLF als Zeilenende und der Tabulator vor
 * den Kindelementen entsprechen dem Original. Wortgleich uebernommen aus
 * LoxBerry-Plugin-APC-UPS-1.0.0 (ap_xml_virtual_in_http) - nicht neu
 * geschrieben, weil die Fassung dort geprueft ist.
 * ================================================================== */

function ak_x($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function ak_xml_virtual_in_http($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    /* Nachgezogen auf die Fassung aus APC-UPS 1.2.7 (29.09.2026): HintText
     * vorn, <Info templateType="2">, Unit und eigene Grenzen je Befehl. Die
     * Fassung aus APC-UPS 1.0.0 kannte das nicht - in Loxone Config standen
     * nackte Zahlen ohne Einheit (Regeln/07, "Unit ist Pflicht"). */
    $o .= '<VirtualInHttp ';
    $o .= 'HintText="' . ak_x(isset($kopf['hint']) ? $kopf['hint'] : '') . '" ';
    $o .= 'Title="' . ak_x($kopf['title']) . '" ';
    $o .= 'Comment="' . ak_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . ak_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'PollingTime="' . ak_x(isset($kopf['polling']) ? $kopf['polling'] : '60') . '"';
    $o .= '>' . $crlf;
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        $einheit = isset($c['einheit']) ? trim((string) $c['einheit']) : '';
        $o .= "\t" . '<VirtualInHttpCmd ';
        $o .= 'Title="' . ak_x($c['title']) . '" ';
        $o .= 'Comment="' . ak_x(isset($c['comment']) ? $c['comment'] : '') . '" ';
        $o .= 'Check="' . ak_x(isset($c['check']) ? $c['check'] : ' ') . '" ';
        $o .= 'Signed="true" ';
        $o .= 'Analog="true" ';
        $o .= 'SourceValLow="0" ';
        $o .= 'DestValLow="0" ';
        $o .= 'SourceValHigh="100" ';
        $o .= 'DestValHigh="100" ';
        $o .= 'DefVal="0" ';
        $o .= 'MinVal="' . ak_x(isset($c['min']) ? $c['min'] : -2147483647) . '" ';
        $o .= 'MaxVal="' . ak_x(isset($c['max']) ? $c['max'] : 2147483647) . '" ';
        $o .= 'Unit="' . ak_x($einheit === '' ? '<v.1>' : '<v.1> ' . $einheit) . '" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

/**
 * Die Befehlserkennung eines Feldes - EINE Stelle fuer Vorlage und Tabelle.
 *
 * Das Semikolon gehoert ins Muster, und zwar zwingend.
 *
 * Loxone sucht die Zeichenkette WOERTLICH und nimmt den ersten Treffer. Ohne
 * fuehrendes Semikolon findet "LADEN=" auch die Stelle in "ENTLADEN=" - dass
 * es heute stimmt, laege nur daran, dass LADEN in der Zeile zufaellig vor
 * ENTLADEN steht. Faellt LADEN einmal weg oder wechselt die Reihenfolge,
 * stuende die Entladeleistung im Ladeeingang. Ein falscher Wert ist schlimmer
 * als ein fehlender.
 *
 * In jeder Statuszeile geht jedem Feld ein Semikolon voran
 * (ANKER;OK=1;SOC=...), das Muster passt also unveraendert.
 *
 * Bis 0.9.6 gab es diese Funktion nicht: die Vorlage setzte das Semikolon, die
 * Tabelle zum Abschreiben nicht - zwei Stellen, die dasselbe zusammensetzen,
 * laufen auseinander. Genau das war passiert.
 */
function ak_check($feld)
{
    return '\i;' . $feld . '=\i\v';
}

/**
 * Die Felder der Statusantwort.
 *
 * Je Feld: Einheit, Sprachschluessel, 'zeile'.
 *
 * 'zeile' => 0 heisst: nur ueber MQTT und aktion=roh, NICHT in der
 * ;-getrennten Statuszeile. Ein Anlagenname mit ';' oder '=' zerlegt sonst die
 * Zeile, die Loxone mit einer Befehlserkennung liest, und der Miniserver sieht
 * nur noch den Anfang.
 */
function ak_status_felder()
{
    return array(
        'OK'          => array('',    'AK_FELD.OK',          1),
        'SOC'         => array('%',   'AK_FELD.SOC',         1),
        'PV'          => array('W',   'AK_FELD.PV',          1),
        'LADEN'       => array('W',   'AK_FELD.LADEN',       1),
        'ENTLADEN'    => array('W',   'AK_FELD.ENTLADEN',    1),
        'BATP'        => array('W',   'AK_FELD.BATP',        1),
        'AUSGANG'     => array('W',   'AK_FELD.AUSGANG',     1),
        'HAUS'        => array('W',   'AK_FELD.HAUS',        1),
        'NETZBEZUG'   => array('W',   'AK_FELD.NETZBEZUG',   1),
        'NETZEINSP'   => array('W',   'AK_FELD.NETZEINSP',   1),
        'SOLL'        => array('W',   'AK_FELD.SOLL',        1),
        'MODUS'       => array('',    'AK_FELD.MODUS',       1),
        'RESERVE'     => array('%',   'AK_FELD.RESERVE',     1),
        'EINSPEISUNG' => array('',    'AK_FELD.EINSPEISUNG', 1),
        'GRENZE'      => array('W',   'AK_FELD.GRENZE',      1),
        'PROGNOSE'    => array('kWh', 'AK_FELD.PROGNOSE',    1),
        'GERAETE'     => array('',    'AK_FELD.GERAETE',     1),
        'ALTER'       => array('s',   'AK_FELD.ALTER',       1),
        'NAME'        => array('',    'AK_FELD.NAME',        0),
    );
}

function ak_energie_felder()
{
    return array(
        'OK'        => array('',    'AK_EFELD.OK',        1),
        'PV'        => array('kWh', 'AK_EFELD.PV',        1),
        'BATLD'     => array('kWh', 'AK_EFELD.BATLD',     1),
        'BATENTL'   => array('kWh', 'AK_EFELD.BATENTL',   1),
        'HAUS'      => array('kWh', 'AK_EFELD.HAUS',      1),
        'NETZBEZUG' => array('kWh', 'AK_EFELD.NETZBEZUG', 1),
        'NETZEINSP' => array('kWh', 'AK_EFELD.NETZEINSP', 1),
        'ZPV'       => array('kWh', 'AK_EFELD.ZPV',       1),
        'ZHAUS'     => array('kWh', 'AK_EFELD.ZHAUS',     1),
        'ZBEZUG'    => array('kWh', 'AK_EFELD.ZBEZUG',    1),
        'ZEINSP'    => array('kWh', 'AK_EFELD.ZEINSP',    1),
        'MPV'       => array('kWh', 'AK_EFELD.MPV',       1),
        'MHAUS'     => array('kWh', 'AK_EFELD.MHAUS',     1),
        'JPV'       => array('kWh', 'AK_EFELD.JPV',       1),
        'JHAUS'     => array('kWh', 'AK_EFELD.JHAUS',     1),
        'ALTER'     => array('s',   'AK_EFELD.ALTER',     1),
        'DATUM'     => array('',    'AK_EFELD.DATUM',     0),
    );
}

function ak_geraet_felder()
{
    return array(
        'OK'        => array('',  'AK_GFELD.OK',        1),
        'SOC'       => array('%', 'AK_GFELD.SOC',       1),
        'PV'        => array('W', 'AK_GFELD.PV',        1),
        'AUSGANG'   => array('W', 'AK_GFELD.AUSGANG',   1),
        'LADEN'     => array('W', 'AK_GFELD.LADEN',     1),
        'SOLL'      => array('W', 'AK_GFELD.SOLL',      1),
        'ONLINE'    => array('',  'AK_GFELD.ONLINE',    1),
        'WLAN'      => array('',  'AK_GFELD.WLAN',      1),
        'LEISTUNG'  => array('W', 'AK_GFELD.LEISTUNG',  1),
        'ALTER'     => array('s', 'AK_GFELD.ALTER',     1),
        'NAME'      => array('',  'AK_GFELD.NAME',      0),
        'FW'        => array('',  'AK_GFELD.FW',        0),
    );
}

/** Die Feldliste eines Satzes. */
function ak_felder($satz)
{
    if ($satz === 'energie') {
        return ak_energie_felder();
    }
    if ($satz === 'geraet') {
        return ak_geraet_felder();
    }
    return ak_status_felder();
}

/** Nur die Felder, die wirklich in der ;-getrennten Zeile stehen. */
function ak_felder_zeile($satz)
{
    $out = array();
    foreach (ak_felder($satz) as $name => $f) {
        if (!empty($f[2])) {
            $out[$name] = $f;
        }
    }
    return $out;
}

/**
 * Ist jedes Suchmuster in der Zeile eindeutig?
 *
 * Loxone nimmt den ERSTEN woertlichen Treffer. Zwei Felder, von denen das eine
 * im anderen steckt, waeren eine Falle - ';LADEN=' gegen ';ENTLADEN=' geht nur
 * deshalb gut, weil das fuehrende Semikolon dabei ist. Diese Zeile misst das
 * nach, statt es zu behaupten.
 *
 * Bis 0.9.23 verglich sie ';A=' mit ';B=' fuer zwei VERSCHIEDENE Namen - das
 * trifft nie, die Zeile konnte nicht anschlagen (Befund b3), und sie fragte
 * ak_check() gar nicht. Jetzt (Verbesserung b3, 30.09.2026): die Antwortzeile
 * wird gebaut wie im Endpunkt (Kennung, dann ';FELD=Wert' in der Reihenfolge
 * von ak_felder_zeile()), der Suchtext kommt aus ak_check() (zwischen den
 * beiden \i), und sein ERSTER Treffer muss das eigene Feld sein.
 *
 * $saetze: fuer die Gegenprobe eine eigene Liste (Satz => Feldnamen); ohne
 * Angabe die Felder aus ak_felder_zeile().
 * Rueckgabe: array(stand, text)
 */
function ak_muster_eindeutig($saetze = null)
{
    if (!is_array($saetze)) {
        $saetze = array();
        foreach (array('status', 'energie', 'geraet') as $satz) {
            $saetze[$satz] = array_keys(ak_felder_zeile($satz));
        }
    }
    $doppel = array();
    $anzahl = 0;
    foreach ($saetze as $satz => $namen) {
        // Eine leere Feldliste ist kein "eindeutig" (Hausregeln, 6).
        if (!is_array($namen) || !$namen) {
            $doppel[] = $satz . ': ' . ak_t('TEST.A_MUSTER_LEER');
            continue;
        }
        $zeile = 'X';
        $stellen = array();
        foreach ($namen as $i => $n) {
            $stellen[$i] = strlen($zeile);
            $zeile .= ';' . $n . '=0';
        }
        foreach ($namen as $i => $n) {
            $anzahl++;
            if (!preg_match('/\\\\i(.+?)\\\\i/', ak_check($n), $m)) {
                $doppel[] = $satz . ': ' . $n . ' (' . ak_t('TEST.A_MUSTER_KEIN_SUCHTEXT') . ')';
                continue;
            }
            // Wo der Suchtext im EIGENEN Abschnitt ';NAME=Wert' steht - dort
            // muss sein erster Treffer in der ganzen Zeile liegen.
            $innen = strpos(';' . $n . '=0', $m[1]);
            if ($innen === false) {
                $doppel[] = $satz . ': ' . $n . ' (' . ak_t('TEST.A_MUSTER_FREMD') . ')';
                continue;
            }
            $pos = strpos($zeile, $m[1]);
            if ($pos === $stellen[$i] + $innen) {
                continue;
            }
            // Wessen Abschnitt trifft der Suchtext zuerst?
            $bei = '?';
            if ($pos !== false) {
                foreach ($stellen as $j => $s) {
                    if ($s <= $pos) {
                        $bei = $namen[$j];
                    }
                }
            }
            $doppel[] = $satz . ': ' . $n . ' -> ' . $bei;
        }
    }
    return $doppel
        ? array(0, sprintf(ak_t('TEST.A_MUSTER_DOPPELT'), ak_e(implode(', ', $doppel))))
        : array(1, sprintf(ak_t('TEST.A_MUSTER_OK'), $anzahl));
}

/** Der Rechnername, aus dem alle angezeigten Adressen gebildet werden. */
function ak_host()
{
    return isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string) $_SERVER['HTTP_HOST'])
        : (gethostname() ?: 'loxberry');
}

/**
 * Die Adresse eines Endpunktaufrufs - EINE Stelle.
 *
 * Eine Adresse, die angezeigt wird, wird aus demselben Bauteil gebildet wie
 * die Adressen, die das Plugin selbst benutzt. Zwei Stellen, die dasselbe
 * zusammensetzen, laufen auseinander - und dann weist das Plugin die eigene
 * Anleitung ab. Jede angezeigte Adresse traegt deshalb jeden Parameter, den
 * der Endpunkt verlangt, das Token eingeschlossen.
 */
function ak_adresse($parameter = array(), $mit_host = true)
{
    $p = ak_paths();
    $q = array_merge(array('token' => ak_token()), $parameter);
    $teile = array();
    foreach ($q as $k => $v) {
        $teile[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
    }
    return ($mit_host ? 'http://' . ak_host() : '')
         . '/plugins/' . $p['plugin'] . '/index.php?' . implode('&', $teile);
}

/**
 * Titel und Namensvorsatz der Vorlagen (Welle Bild 9 VOLL, 0.9.31). ak_vorlage() und
 * ak_vo_vorlage() setzten sie bis 0.9.30 fest ein; jetzt nennen auch die Baustein-Listen im
 * Reiter "Einbindung in Loxone" Vorlagentitel und Eingangsnamen - aus derselben Quelle wie
 * die Importdateien. $nummer und $sn kommen schon geprueft (ak_vorlage()) bzw. als Zahl.
 */
function ak_vorlage_titel($satz, $nummer = 1, $sn = '')
{
    if ($satz === 'geraet') {
        return 'Anker SOLIX Geraet ' . $sn;
    }
    return $satz === 'energie' ? 'Anker SOLIX Energie ' . $nummer : 'Anker SOLIX ' . $nummer;
}

/** Vorsatz der Eingangsnamen: ANKER_1, ANKER_E_1, ANKER_G_<SN> (dahinter _FELD). */
function ak_vorlage_praefix($satz, $nummer = 1, $sn = '')
{
    return $satz === 'geraet'
        ? 'ANKER_G_' . $sn
        : 'ANKER_' . ($satz === 'energie' ? 'E_' : '') . $nummer;
}

/** Titel der Vorlage der Steuerbefehle (Virtueller Ausgang). */
function ak_vo_titel($nummer = 1)
{
    return 'Anker SOLIX ' . (int) $nummer . ' steuern (LoxBerry-Plugin)';
}

/**
 * Vorlage fuer den Import in Loxone Config.
 *
 * $satz: 'status' | 'energie' | 'geraet'.
 * Rueckgabe: array(name, inhalt)
 */
function ak_vorlage($satz = 'status', $nummer = 1, $sn = '')
{
    $satz = in_array($satz, array('status', 'energie', 'geraet'), true) ? $satz : 'status';
    $nummer = max(1, min(99, (int) $nummer));
    $sn = preg_replace('/[^A-Za-z0-9]/', '', (string) $sn);
    $cmds = array();
    $praefix = ak_vorlage_praefix($satz, $nummer, $sn);
    foreach (ak_felder_zeile($satz) as $feld => $info) {
        // Der Text laeuft gleich durch ak_x() und wuerde dort ein zweites Mal
        // maskiert. Deshalb erst Auszeichnung entfernen und Entitaeten
        // aufloesen - sonst stuende in Loxone Config wortwoertlich
        // 'l&auml;dt' statt 'laedt'.
        // Der Comment wird in Loxone Config zum Kachelnamen - hoechstens 40
        // Zeichen (Verbesserung b4, 30.09.2026). Gibt es eine Kurzfassung
        // (AK_KURZ.FELD_OK zu AK_FELD.OK), gilt sie; die Feldtabelle im Reiter
        // "Einbindung in Loxone" behaelt die ausfuehrliche Beschreibung.
        $ak_kurz = 'AK_KURZ.' . str_replace('.', '_', substr($info[1], 3));
        $ak_text = ak_t($ak_kurz);
        if ($ak_text === $ak_kurz) {
            $ak_text = ak_t($info[1]);
        }
        $bedeutung = trim(strip_tags(html_entity_decode($ak_text, ENT_QUOTES, 'UTF-8')));
        /* Grenzen sind in Loxone eine VALIDIERUNG: ein Wert darueber wird 0
         * (Regeln/07). Deshalb weit genug fuer jeden Wert, den das Plugin
         * senden kann; ALTER kann -1 sein ("noch nie abgerufen"), Leistungen
         * sind vorzeichenbehaftet. Fehlende Werte gehen als "-" hinaus und
         * beruehren die Grenzen nicht. */
        $grenzen = array('%' => array(0, 100), 'W' => array(-1000000, 1000000),
                         'kWh' => array(0, 1000000000), 's' => array(-1, 2147483647));
        $g = isset($grenzen[$info[0]]) ? $grenzen[$info[0]] : array(-2147483647, 2147483647);
        $cmds[] = array(
            'title'   => $praefix . '_' . $feld,
            'comment' => $bedeutung,
            'check'   => ak_check($feld),
            'einheit' => $info[0],
            'min'     => $g[0],
            'max'     => $g[1],
        );
    }
    if ($satz === 'geraet') {
        $adresse = ak_adresse(array('aktion' => 'geraet', 'sn' => $sn));
        $titel = ak_vorlage_titel('geraet', $nummer, $sn);
        $takt = '60';
        $name = 'ankersolix_geraet_' . $sn . '.xml';
    } elseif ($satz === 'energie') {
        $adresse = ak_adresse(array('aktion' => 'energie', 'anlage' => $nummer));
        $titel = ak_vorlage_titel('energie', $nummer);
        $takt = '300';
        $name = 'ankersolix_energie' . $nummer . '.xml';
    } else {
        $adresse = ak_adresse(array('aktion' => 'status', 'anlage' => $nummer));
        $titel = ak_vorlage_titel('status', $nummer);
        $takt = '60';
        $name = 'ankersolix_anlage' . $nummer . '.xml';
    }
    return array($name, ak_xml_virtual_in_http(array(
        'title'   => $titel,
        'address' => $adresse,
        'polling' => $takt,
        'comment' => 'Erzeugt vom LoxBerry-Plugin Anker SOLIX (' . date('d.m.Y') . '). '
                   . 'Loxone Config legt beim Import neu an und überschreibt nichts - '
                   . 'zweimal eingelesen ergibt doppelte Bausteine.',
    ), $cmds));
}

/**
 * Vorlage der Steuerbefehle (Virtueller Ausgang).
 *
 * Format wie ein Original-Export aus Loxone Config 17.1. Uebernommen aus
 * LoxBerry-Plugin-MarstekVenus-1.0.15 (marstek_vo_vorlage) - dort geprueft.
 *
 * ACHTUNG: die Datei enthaelt das Aktionstoken im Klartext. Das steht auch im
 * Kommentar der Datei selbst, damit es niemand weitergibt.
 */
function ak_vo_vorlage($nummer = 1)
{
    /* Die HTTP-Vorlage der Steuerbefehle (Virtueller Ausgang mit Aktionstoken) - seit 0.9.32 der "alte Weg" fuer
     * bestehende Anlagen (Reiter Einbindung, "Bestehende Anlagen: HTTP-Endpunkt"), Dateiname
     * VQ_ankersolix_steuern_HTTP.xml; der Name VQ_ankersolix_steuern.xml gehoert der Brueckenvorlage
     * (ak_vo_vorlage_mqtt(), Entwurf 2.10). Neu: "Betriebsart Zeitfenster" (V2a, E-E20).
     *
     * Format wie ein Original-Export aus Loxone Config 17.1. Uebernommen aus
     * LoxBerry-Plugin-MarstekVenus-1.0.15 (marstek_vo_vorlage) - dort geprueft.
     *
     * ACHTUNG: die Datei enthaelt das Aktionstoken im Klartext. Das steht auch im
     * Kommentar der Datei selbst, damit es niemand weitergibt. */
    $p = ak_paths();
    $nummer = max(1, min(99, (int) $nummer));
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualOut HintText="" Title="' . ak_vo_titel($nummer) . '" '
        . 'Comment="Steuerbefehle über das Plugin ' . ak_x($p['plugin'])
        . ' - ENTHÄLT DAS AKTIONSTOKEN, nicht weitergeben. Loxone Config legt beim '
        . 'Import neu an und überschreibt nichts." '
        . 'Address="http://' . ak_x(ak_host()) . '" CmdInit="" CloseAfterSend="true" CmdSep="">' . $crlf;
    $o .= "\t" . '<Info templateType="3" minVersion="17010727"/>' . $crlf;
    $befehle = array(
        array(ak_t('VO.HAUSLAST'),  array('aktion' => 'hauslast', 'anlage' => $nummer), 'watt=<v>', true),
        array(ak_t('VO.EIGEN'),     array('aktion' => 'modus', 'anlage' => $nummer, 'wert' => 'eigenverbrauch'), '', false),
        array(ak_t('VO.MANUELL'),   array('aktion' => 'modus', 'anlage' => $nummer, 'wert' => 'manuell'), '', false),
        array(ak_t('VO.SMART'),     array('aktion' => 'modus', 'anlage' => $nummer, 'wert' => 'smart'), '', false),
        array(ak_t('VO.ZEITFENSTER'), array('aktion' => 'modus', 'anlage' => $nummer, 'wert' => 'zeitfenster'), '', false),
        array(ak_t('VO.RESERVE'),   array('aktion' => 'reserve', 'anlage' => $nummer), 'prozent=<v>', true),
        array(ak_t('VO.EINSP_AUS'), array('aktion' => 'einspeisung', 'anlage' => $nummer, 'wert' => 'aus'), '', false),
        array(ak_t('VO.EINSP_EIN'), array('aktion' => 'einspeisung', 'anlage' => $nummer, 'wert' => 'ein'), '', false),
        array(ak_t('VO.GRENZE'),    array('aktion' => 'einspeisegrenze', 'anlage' => $nummer), 'watt=<v>', true),
        array(ak_t('VO.NOTSTROM'),  array('aktion' => 'notstromreserve', 'anlage' => $nummer), 'prozent=<v>', true),
        array(ak_t('VO.ABRUF'),     array('aktion' => 'abruf', 'anlage' => $nummer), '', false),
    );
    /* Der Comment ist der ANZEIGENAME in Loxone Config (Regeln/07); bis
     * 0.9.11 stand dort "", und Config zeigte den Titel. Der Vorsatz nennt
     * die Anlage - bei zwei Speichern stehen sonst zweimal dieselben zehn
     * Namen in der Bausteinsuche. Uebersetzt wird nichts Neues: die
     * Beschriftung ist derselbe Text wie im Titel. */
    $vorsatz = 'SOLIX ' . $nummer . ': ';
    foreach ($befehle as $c) {
        // Der Platzhalter <v> darf NICHT durch rawurlencode laufen - Loxone
        // ersetzt ihn woertlich. Deshalb wird er hinter der Adresse angehaengt.
        /* Energie-1 C1: jeder Sollwert-Befehl traegt von=loxone, damit die
         * Schreiber-Wache den Miniserver von anderen Schreibern unterscheidet. Nicht
         * der Abruf: die Wache sieht ihn nicht (kein Sollwert). Wer die Vorlage
         * nicht anpasst, erscheint dort als "ohne Kennung" - kein Fehler. */
        $ak_vp = $c[1];
        if ($ak_vp['aktion'] !== 'abruf') {
            $ak_vp['von'] = 'loxone';
        }
        $adr = ak_adresse($ak_vp, false) . ($c[2] !== '' ? '&' . $c[2] : '');
        $o .= "\t" . '<VirtualOutCmd Title="' . ak_x($c[0]) . '" Comment="'
            . ak_x($vorsatz . $c[0]) . '" CmdOnMethod="GET" CmdOffMethod="GET" ';
        $o .= 'CmdOn="' . ak_x($adr) . '" ';
        $o .= 'CmdOnHTTP="" CmdOnPost="" CmdOff="" CmdOffHTTP="" CmdOffPost="" CmdAnswer="" ';
        $o .= 'Analog="' . (!empty($c[3]) ? 'true' : 'false') . '" Repeat="0" RepeatRate="0" HintText=""/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return array('VQ_ankersolix_steuern' . ($nummer > 1 ? $nummer : '') . '_HTTP.xml', $o);
}

/**
 * Alles auf einmal: jede Vorlage, die zu dieser Anlage gehoert, in EINEM
 * Archiv. Wer mehrere Anlagen und mehrere Geraete hat, klickt sonst ein
 * Dutzend Mal.
 *
 * Rueckgabe: array(name, inhalt) - ein ZIP, wenn die Erweiterung da ist,
 * sonst null. ZipArchive steht NICHT in dpkg/apt, ist also nicht zugesichert
 * und wird mit class_exists() geprueft.
 */
function ak_vorlagen_paket()
{
    /* Alles auf einmal: jede HTTP-Vorlage, die zu dieser Anlage gehoert, in EINEM
     * Archiv - der alte Weg fuer bestehende Anlagen (seit 0.9.32 im Abschnitt
     * "Bestehende Anlagen: HTTP-Endpunkt"). Die Brueckenvorlage gehoert nicht
     * hinein: sie traegt kein Token und hat ihren eigenen Knopf.
     *
     * Rueckgabe: array(name, inhalt) - ein ZIP, wenn die Erweiterung da ist,
     * sonst null. ZipArchive steht NICHT in dpkg/apt, ist also nicht zugesichert
     * und wird mit class_exists() geprueft. */
    if (!class_exists('ZipArchive')) {
        return null;
    }
    $dateien = array();
    foreach (ak_anlagen() as $nr => $an) {
        $dateien[] = ak_vorlage('status', (int) $nr);
        $dateien[] = ak_vorlage('energie', (int) $nr);
        $dateien[] = ak_vo_vorlage((int) $nr);
    }
    foreach (ak_geraete() as $sn => $g) {
        $dateien[] = ak_vorlage('geraet', 1, $sn);
    }
    if (!$dateien) {
        return null;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'ak_');
    if ($tmp === false) {
        return null;
    }
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        @unlink($tmp);
        return null;
    }
    foreach ($dateien as $d) {
        $zip->addFromString($d[0], $d[1]);
    }
    $zip->addFromString('LIESMICH.txt',
        "Anker SOLIX - Loxone-Vorlagen (HTTP-Weg fuer bestehende Anlagen)\r\n"
        . "Erzeugt am " . date('d.m.Y H:i') . "\r\n\r\n"
        . "ankersolix_anlageN.xml          Virtuelle Eingaenge, Leistungswerte (Takt 60 s)\r\n"
        . "ankersolix_energieN.xml         Virtuelle Eingaenge, Energiewerte (Takt 300 s)\r\n"
        . "ankersolix_geraet_SN.xml        Virtuelle Eingaenge je Geraet\r\n"
        . "VQ_ankersolix_steuern_HTTP.xml  Virtueller Ausgang mit den Steuerbefehlen\r\n\r\n"
        . "Neue Anlagen brauchen das nicht: Werte ueber MQTT (Namenstabelle im Reiter\r\n"
        . "Einbindung in Loxone), Befehle ueber die Befehlsbruecke (VQ_ankersolix_steuern.xml).\r\n"
        . "Der Lesezweig des Endpunkts antwortet nur mit dem Haken endpunkt_ein.\r\n\r\n"
        . "ACHTUNG: die Dateien enthalten das Aktionstoken im Klartext.\r\n"
        . "Wer sie weitergibt, gibt den Zugriff auf die Anlage mit weiter.\r\n\r\n"
        . "Loxone Config legt beim Import NEU an und ueberschreibt nichts -\r\n"
        . "zweimal eingelesen ergibt doppelte Bausteine.\r\n");
    $zip->close();
    $inhalt = (string) @file_get_contents($tmp);
    @unlink($tmp);
    return array('ankersolix_vorlagen.zip', $inhalt);
}

/* ==================================================================
 * Selbstpruefung: Teile, die BEIDE Seiten brauchen
 * ================================================================== */

/**
 * Ruft den eigenen Endpunkt wirklich auf.
 *
 * Alle uebrigen Pruefzeilen sehen sich Dateien an. Nur diese eine spricht die
 * Stelle an, die spaeter der Miniserver anspricht - und nur sie findet die
 * Klasse, bei der html/ und htmlauth/ installiert in getrennten Baeumen liegen
 * und der Endpunkt mit HTTP 500 antwortet, ohne dass es jemand merkt.
 *
 * Drei Ausgaenge, nicht zwei. Der dritte ist wichtig: ein Webserver, der nur
 * eine Anfrage zugleich bearbeitet, kann sich waehrend des Seitenaufbaus nicht
 * selbst aufrufen. Ein Kreuz waere dort ein Kreuz, das nichts bedeutet.
 *
 * 127.0.0.1 ist hier die RICHTIGE Adresse - das gilt fuer einen Aufruf vom
 * Server aus, nicht fuer einen Knopf, den ein Mensch im Browser anklickt.
 *
 * Rueckgabe: array(stand, text). stand 1 = Haken, 0 = Kreuz, -1 = Hinweis.
 */
function ak_endpunkt_probe($frist = 3)
{
    /* Ruft den eigenen Endpunkt wirklich auf (aktion=selftest - bleibt auch bei
     * endpunkt_ein 0 offen, E-E21). Seit 0.9.32 am Port des LoxBerry-Webservers
     * aus general.json (K13, Bauform Marstek 1.1.27 M4) und ohne Umleitungen.
     *
     * Drei Ausgaenge, nicht zwei. Der dritte ist wichtig: ein Webserver, der nur
     * eine Anfrage zugleich bearbeitet, kann sich waehrend des Seitenaufbaus nicht
     * selbst aufrufen. Ein Kreuz waere dort ein Kreuz, das nichts bedeutet.
     *
     * 127.0.0.1 ist hier die RICHTIGE Adresse - das gilt fuer einen Aufruf vom
     * Server aus, nicht fuer einen Knopf, den ein Mensch im Browser anklickt.
     *
     * Rueckgabe: array(stand, text). stand 1 = Haken, 0 = Kreuz, -1 = Hinweis. */
    $p = ak_paths();
    $pfad = '/plugins/' . $p['plugin'] . '/index.php?token=' . rawurlencode(ak_token()) . '&aktion=selftest';
    $port = ak_webserver_port();
    $url = 'http://127.0.0.1' . ($port !== 80 ? ':' . $port : '') . $pfad;
    $rumpf = '';
    $code = 0;
    $fehler = '';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, (int) $frist);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, (int) $frist);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Host: ' . ak_host()));
        $rumpf = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $fehler = (string) curl_error($ch);
        // Seit PHP 8.0 wirkungslos, unter 8.5 als ueberholt gemeldet.
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }
    } else {
        // Ohne die curl-Erweiterung ueber Streams. php-curl steht NICHT in
        // dpkg/apt, ist also nicht zugesichert - deshalb function_exists().
        $ctx = stream_context_create(array('http' => array(
            'timeout' => (int) $frist, 'ignore_errors' => true, 'follow_location' => 0,
            'header' => 'Host: ' . ak_host() . "\r\n",
        )));
        list($ak_roh, $code) = ak_http_abruf($url, $ctx);
        $rumpf = $ak_roh === false ? '' : (string) $ak_roh;
    }

    if ($code === 0 && trim($rumpf) === '') {
        return array(-1, sprintf(ak_t('TEST.A_ENDPUNKT_STUMM'), $fehler !== '' ? $fehler : '-'));
    }
    if ($code === 200 && strpos($rumpf, 'SELFTEST;OK=1') !== false) {
        return array(1, sprintf(ak_t('TEST.A_ENDPUNKT_OK'), $pfad));
    }
    return array(0, sprintf(ak_t('TEST.A_ENDPUNKT_FEHL'),
        $code, substr(trim(preg_replace('/\s+/', ' ', $rumpf)), 0, 160)));
}

/**
 * Eine Adresse abrufen und den HTTP-Code aus den Kopfzeilen lesen.
 * Rueckgabe: array(Inhalt oder false, Code; 0 = kein Code erkennbar).
 *
 * Ueber fopen() und stream_get_meta_data() statt ueber die alte
 * Kopfzeilen-Variable von PHP: 8.5 meldet sie als ueberholt (Kette
 * 29.09.2026). Bauform eb_http_abruf() aus Einspeisebremse 0.9.28; die
 * Kopfzeilen im wrapper_data gibt es unter 7.4 wie unter 8.x.
 */
function ak_http_abruf($url, $ctx)
{
    $fp = @fopen($url, 'r', false, $ctx);
    if ($fp === false) {
        return array(false, 0);
    }
    $meta = @stream_get_meta_data($fp);
    $t = @stream_get_contents($fp);
    @fclose($fp);
    $code = 0;
    $kopf = (is_array($meta) && isset($meta['wrapper_data']) && is_array($meta['wrapper_data']))
        ? $meta['wrapper_data'] : array();
    foreach ($kopf as $z) {
        if (is_string($z) && preg_match('#^HTTP/\S+\s+([0-9]{3})#', $z, $m)) {
            $code = (int) $m[1];
        }
    }
    return array($t, $code);
}

/* ==================================================================
 * Sprache (Pflicht: Deutsch und Englisch)
 *
 * Englisch ist die Rueckfallebene, nicht Deutsch: wer eine dritte Sprache
 * eingestellt hat, versteht eher Englisch. Deshalb muss language_en.ini immer
 * vollstaendig sein.
 *
 * Die Funktion setzt kein ak_paths() voraus, damit derselbe Block in jedes
 * Plugin passt. Der Pfad wird zweistufig gesucht:
 *   installiert: <home>/templates/plugins/<ordner>/lang
 *   Archiv:      <pluginwurzel>/templates/lang
 * ================================================================== */

function ak_sprache()
{
    $sprache = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $sprache = LBSystem::lblanguage();
    } elseif (getenv('LBLANG')) {
        $sprache = getenv('LBLANG');
    }
    $sprache = strtolower(substr((string) $sprache, 0, 2));
    return in_array($sprache, array('de', 'en'), true) ? $sprache : 'en';
}

/**
 * Text zu einem Schluessel 'ABSCHNITT.SCHLUESSEL'.
 *
 * Ist der Schluessel unbekannt, wird er selbst zurueckgegeben - so faellt beim
 * Durchsehen sofort auf, was fehlt, statt dass die Seite leer bleibt.
 */
function ak_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {
        /* K12 (seit 0.9.32): die Sprachdateien ueber ak_paths() - installiert unter
         * <wurzel>/templates/plugins/<ordner>/lang, sonst im Archiv. Kein fester
         * Systempfad mehr; fehlt der Anlagenordner (Pruefstand), gilt das Archiv. */
        $pfad = ak_paths()['lang'];
        if (!is_dir($pfad)) {
            $pfad = dirname(dirname(dirname(__FILE__))) . '/templates/lang';
        }
        $texte = @parse_ini_file($pfad . '/language_' . ak_sprache() . '.ini', true, INI_SCANNER_RAW);
        if (!is_array($texte)) {
            $texte = array();
        }
        $rueck = @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW);
        if (is_array($rueck)) {
            $texte = array_replace_recursive($rueck, $texte);
        }
        // INI_SCANNER_RAW liefert die Werte samt der Anfuehrungszeichen
        // zurueck, in die sie in der Datei stehen muessen. Die gehoeren nicht
        // in die Ausgabe.
        foreach ($texte as $ab => $paare) {
            if (!is_array($paare)) {
                continue;
            }
            foreach ($paare as $s => $w) {
                $texte[$ab][$s] = trim((string) $w, '"');
            }
        }
    }
    $teile = array_pad(explode('.', $schluessel, 2), 2, '');
    $a = $teile[0];
    $s = $teile[1];
    return isset($texte[$a][$s]) ? $texte[$a][$s] : $schluessel;
}


/**
 * Eine Sicherungsdatei einlesen - und dabei NICHTS durchgehen lassen.
 *
 * Die sieben Punkte aus REGELN_2, und der wichtigste ist der dritte: eine
 * halb gueltige Datei ueberschreibt GAR NICHTS. Wer eine Sicherung
 * zurueckspielt, will entweder den ganzen Stand oder gar keinen - eine zur
 * Haelfte uebernommene Konfiguration ist schlimmer als die alte, und man
 * sieht es ihr nicht an.
 *
 * Unbekannte Schluessel sind eine Beanstandung, kein stiller Verlust: sie
 * stammen aus einer anderen Fassung oder einem anderen Plugin.
 *
 * Rueckgabe: array(Konfiguration|null, Beanstandungen[], uebernommene Werte,
 * Zugangsdaten|null).
 */
/** Die Schluessel der Sprachansagen in der Hauptkonfiguration. */
function ak_ansage_schluessel()
{
    return array('tts', 'ansage_regeln', 'ansage_haken', 'meldung', 'ansage_token_herkunft', 'ansage_aus_datei');
}

/** Die Vorgaben: nie gesetzt = ab Werk EIN. Ein gespeicherter Block bleibt, auch 'aus'. */
function ak_ansage_vorgaben()
{
    return array('tts' => ansage_werk_block(), 'ansage_regeln' => ansage_regeln_vorgaben(), 'ansage_haken' => array('ausfall' => 1, 'rueckfall' => 1), 'meldung' => meld_vorgaben(ak_meld_haken_vorgabe(), ak_meld_haken_vorgabe()), 'ansage_token_herkunft' => array(), 'ansage_aus_datei' => 0);
}

/** Der Satz, warum ein Schluessel der Sprachansagen nicht gilt (nie ein Wert); ohne Kennung des Moduls der allgemeine Satz. */
function ak_ansage_warum($k, $w)
{
    $g = '';
    if ($k === 'tts' && is_array($w)) { ansage_wert_pruefen(ansage_sicherung_bereinigen($w), $g, ak_ansage_modi()); }
    if ($k === 'ansage_regeln' && is_array($w)) { ansage_regeln_wert($w, $g); }
    if ($g === '') { return ak_t('ANSAGEPLUGIN.M_FEHL'); }
    $t = ansage_kennung_text($g, ak_ansage_k());
    return strpos($t, $k . '.') === 0 ? $t : $k . ': ' . $t;
}

/** Wertpruefung fuer die Sprachansagen: null = nicht meine Schluessel, sonst tauglich ja/nein. */
function ak_ansage_wert($k, $w)
{
    if (!in_array((string) $k, ak_ansage_schluessel(), true)) { return null; }
    if ((string) $k === 'meldung') { return !meld_block_pruefen($w, ak_ansage_anlaesse()); }     // 0.9.49
    $g = '';
    switch ((string) $k) {
        case 'tts':
            return is_array($w) && ansage_wert_pruefen($w, $g, ak_ansage_modi()) !== null;
        case 'ansage_regeln':
            return is_array($w) && ansage_regeln_wert($w, $g) !== null;
        case 'ansage_haken':
            if (!is_array($w)) { return false; }
            foreach ($w as $a => $v) {
                if (!array_key_exists($a, array('ausfall' => 1, 'rueckfall' => 1)) || !in_array($v, array(0, 1, '0', '1'), true)) { return false; }
            }
            return true;
        case 'ansage_token_herkunft':
            return is_array($w);
        case 'ansage_aus_datei':
            return in_array($w, array(0, 1, '0', '1'), true);
    }
    return false;
}

/**
 * Die Hauptkonfiguration. Liegt eine ansage.json aus einer Probe vom 01.11., wird sie EINMAL uebernommen (Vermerk ansage_aus_datei) und bleibt liegen.
 */
function ak_ansage_cfg()
{
    $c = ak_config(false);
    if (empty($c['ansage_aus_datei'])) {
        $f = rtrim(dirname(ak_paths()['config']), '/') . '/ansage.json';
        if (is_file($f)) {
            $d = json_decode((string) @file_get_contents($f), true);
            if (is_array($d)) {
                foreach (array('tts', 'ansage_regeln', 'ansage_haken', 'ansage_token_herkunft') as $k) {
                    if (array_key_exists($k, $d) && ak_ansage_wert($k, $d[$k]) === true) { $c[$k] = $d[$k]; }
                }
            }
            $c['ansage_aus_datei'] = 1;
            ak_ansage_cfg_schreiben($c);
        }
    }
    return $c;
}

function ak_ansage_cfg_schreiben(array $cfg)
{
    return ak_config_speichern($cfg);
}

/** Die Ausgabearten dieser Linie. */
function ak_ansage_modi()
{
    return array_values(array_diff(ansage_modi(), array('audioserver')));
}

/** Der Block tts: gespeichert bleibt, auch 'aus'; ungueltig gilt als 'aus'. */
function ak_tts($cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    return ansage_block_oder_aus(isset($cfg['tts']) ? $cfg['tts'] : ansage_werk_block(), ak_ansage_modi());
}

/** Der Kontext des Moduls. */
function ak_ansage_k()
{
    $d = ak_paths()['datadir'];
    return array(
        'port' => ansage_webport(ansage_lbhome() . '/config/system/general.json'),
        'home' => ansage_lbhome(),
        'kopf' => array('User-Agent: LoxBerry Anker SOLIX'),
        'ordner' => @is_dir($d) ? $d : '',
        't' => function ($s) { return ak_t($s); },
        'werk' => ansage_werk_modus(),
    );
}

/** Die Anlaesse: Name => Beschriftung. */
function ak_ansage_anlaesse()
{
    return array('ausfall' => ak_t('ANSAGEPLUGIN.L_AUSFALL'), 'rueckfall' => ak_t('ANSAGEPLUGIN.L_RUECKFALL'));
}

/** Ist der Haken dieses Anlasses gesetzt? Fehlt er, gilt die Vorgabe der Linie. */
/** 0.9.49: Will die Ansage ODER die Meldung an SignalBot diesen Anlass? So legt die Erkennung ihn fuer beide Wege hin;
 * ak_ansage_senden() trennt sie wieder (ak_meld_nur_ansage()). */
function ak_ansage_anlass_an($a, $cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    return meld_anlass_an(ak_meld_block($cfg), (string) $a) || (ak_ansage_anlass_sprache($a, $cfg) && ansage_hoerbar(ak_tts($cfg), ak_ansage_regeln($cfg), ak_ansage_k()));
}

/** Ist der Haken dieses Anlasses fuer die ANSAGE gesetzt? (bis 0.9.49 hiess das ak_ansage_anlass_an()) */
function ak_ansage_anlass_sprache($a, $cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    $h = (isset($cfg['ansage_haken']) && is_array($cfg['ansage_haken'])) ? $cfg['ansage_haken'] : array();
    $v = array('ausfall' => 1, 'rueckfall' => 1);
    return !empty(array_key_exists($a, $h) ? $h[$a] : (isset($v[$a]) ? $v[$a] : 0));
}

/** Die Eingaben nach einer Beanstandung bis zur naechsten Seite aufheben, nie ein Sprechtoken. */
function ak_ansage_eingaben($setzen = null)
{
    $f = ak_paths()['datadir'] . '/ansage_eingaben.json';
    if (is_array($setzen)) {
        if (!is_dir(dirname($f))) { @mkdir(dirname($f), 0775, true); }
        @file_put_contents($f, (string) json_encode($setzen));
        @chmod($f, 0600);
        return $setzen;
    }
    $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    if (is_array($d) && $d) { @file_put_contents($f, '{}'); return $d; }
    return array();
}

/** Das Formular lesen und speichern: array(gelungen, Fehlertexte, Hinweise). */
function ak_ansage_post(array $post)
{
    $cfg = ak_ansage_cfg();
    $k = ak_ansage_k();
    $m = array();
    $b = array();
    $h = array();
    $neu = ansage_formular_lesen($post, ak_tts($cfg), $m, $b, array('modi' => ak_ansage_modi(), 'ziele' => true, 'token_vor_ort' => true, 'aus_gewinnt' => true), $k, $h);
    list($r, $hk) = ansage_regeln_formular($post, ak_ansage_regeln($cfg), ak_ansage_anlaesse(), $m, $b, $k);
    // 0.9.49: der Block 'Meldungen an SignalBot' (eine Beanstandung haelt das ganze Formular an, wie die Regeln)
    $meld = meld_formular_lesen($post, array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, ak_ansage_anlaesse(), $m, $b, ak_meld_k(), ak_meld_haken_vorgabe());
    if ($m) {
        $t = array();
        foreach ($m as $x) { $t[] = $x['text']; }
        $e = array('_bean' => array_values($b));
        foreach ($post as $n => $w) {
            if (strncmp((string) $n, 'tts_', 4) === 0 || strncmp((string) $n, 'ansage_', 7) === 0 || strncmp((string) $n, 'meld_', 5) === 0) {
                if ((string) $n !== 'tts_alexa_token' && (string) $n !== 'tts_google_token') { $e[$n] = $w; }
            }
        }
        ak_ansage_eingaben($e);
        return array(false, $t, array());
    }
    $cfg['tts'] = $neu;
    // 0.9.38: ein eingetipptes oder geloeschtes Sprechtoken ist nicht mehr vom Nachbarn; bis 0.9.37 ueberschrieb es der naechste Abgleich.
    $cfg['ansage_token_herkunft'] = ansage_token_herkunft_formular($post, isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array());
    $cfg['ansage_regeln'] = $r;
    $cfg['ansage_haken'] = $hk;
    $cfg['meldung'] = $meld;
    $t = array();
    foreach ($h as $x) { $t[] = $x['text']; }
    return array(ak_ansage_cfg_schreiben($cfg), array(), $t);
}

/** Der Abschnitt im Reiter Einstellungen, eigenes Formular. $felder: die versteckten Felder (Formularmerkmal, Reiter). Nach einer Beanstandung traegt er das Eingetippte. */
function ak_ansage_form_html($felder)
{
    $cfg = ak_ansage_cfg();
    $k = ak_ansage_k();
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $ein = ak_ansage_eingaben();
    $bean = isset($ein['_bean']) && is_array($ein['_bean']) ? $ein['_bean'] : array();
    $h = array(
        'w' => function ($n, $g) use ($ein) { return (isset($ein[$n]) && is_string($ein[$n])) ? $ein[$n] : $g; },
        'm' => function ($n) use ($bean) { return in_array($n, $bean, true) ? ' class="sm-beanstandet"' : ''; },
        'c' => function ($n, $g) use ($ein) { return $ein ? !empty($ein[$n]) : (bool) $g; },
    );
    $o = array();
    $o[] = '<h2>' . $e(ak_t('ANSAGEPLUGIN.H')) . '</h2>';
    $o[] = '<form action="index.php" method="post" autocomplete="off">' . $felder;
    $o[] = ansage_formular_html(ak_tts($cfg), $h + array('modi' => ak_ansage_modi(), 'ziele' => true, 'ziele_post' => isset($ein['tts_ziel_art']) ? $ein : null), $k);
    $o[] = ansage_regeln_html(ak_ansage_regeln($cfg), isset($cfg['ansage_haken']) && is_array($cfg['ansage_haken']) ? $cfg['ansage_haken'] : array('ausfall' => 1, 'rueckfall' => 1), ak_ansage_anlaesse(), $h + array('token_vor_ort' => true), $k);
    // 0.9.49: Statusmeldungen an SignalBot (gemeinsames Modul meldung.php), im selben Formular
    $o[] = '<h3>' . $e(ak_t('SIGNALMELDUNG.TITEL')) . '</h3>';
    $o[] = meld_formular_html(ak_meld_block($cfg), ak_ansage_anlaesse(), $h, ak_meld_k());
    list(, $meld_lage) = meld_pruefzeile(ak_meld_block($cfg), ak_meld_bean($cfg), ak_meld_k());
    $o[] = '<div class="sm-hilfe">' . $e(ak_t('SIGNALMELDUNG.F_TEST') . ' ' . $meld_lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_speichern" value="1">' . $e(ak_t('ANSAGEPLUGIN.K_SPEICHERN')) . '</button>';
    $o[] = '<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_test" value="1">' . $e(ak_t('ANSAGEPLUGIN.K_TEST')) . '</button></div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">' . $e(ak_t('SIGNALMELDUNG.K_TEST')) . '</button></div>';     // 0.9.49
    $o[] = '</form>';
    $o[] = ak_ansage_lage_html($cfg);
    return implode("\n", $o) . "\n";
}

/** Die Testansage (der Knopf spricht immer). Rueckgabe: array(gesendet, Grund). */
function ak_ansage_test()
{
    $k = ak_ansage_k();
    ak_ansage_token_pflegen();
    $r = ansage_testansage(ak_ansage_vor_ort(), $k);
    ak_ansage_zeile('Testansage: ' . ansage_kurz($r));
    return array($r['stand'] === 1, $r['stand'] === 1 ? '' : ansage_kennung_text($r['kennung'], $k));
}

/* ---------------- Sprachansagen: Regeln aus dem Stamm (0.9.35, Welle S2, Stamm sprachausgabe.php 1.3.2) ----------------
 *
 * Nachtruhe, Sperre und Schalter "Ansagen aus" stehen im Stamm. Ab Werk EIN: ansage_werk_block() in den Vorgaben, also nur fuer einen
 * nie gespeicherten Block; ein gespeicherter bleibt, auch 'aus'. Ein Minutenlauf und ein Dienst sprechen nie selbst: Sie legen den Anlass
 * in <Daten>/ansage_warte.json, ein abgekoppelter Sender (php -r, eigene Sperre) spricht und wartet auf die Lautsprecher.
 */

/** So alt darf ein wartender Anlass werden (nach einem Update oder Hang wird nichts Aufgestautes angesagt). */
if (!defined('AK_ANSAGE_HOECHSTALTER')) { define('AK_ANSAGE_HOECHSTALTER', 600); }

/** Die Regeln: gespeichert und gueltig, sonst aus einer alten Einstellung dieser Linie, sonst die Vorgabe (mit Nachtruhe). */
function ak_ansage_regeln($cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    $g = '';
    if (!empty($cfg['ansage_regeln'])) {
        $r = ansage_regeln_wert($cfg['ansage_regeln'], $g);
        return $r === null ? ansage_regeln_vorgaben() : $r;
    }
    $r = ansage_regeln_vorgaben();
    $p = ansage_regeln_wert($r, $g);
    return $p === null ? ansage_regeln_vorgaben() : $p;
}

/** Die Warteliste unter einer Dateisperre aendern: $fn(Liste) -> array(neue Liste, Ergebnis). */
function ak_ansage_warte($fn)
{
    $d = ak_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $h = meld_auf($d . '/ansage_warte.json');
    if ($h === null) { return null; }
    $alt = json_decode((string) stream_get_contents($h), true);
    list($neu, $erg) = call_user_func($fn, is_array($alt) ? $alt : array());
    meld_fuellen($h, $neu);
    fclose($h);
    return $erg;
}

/**
 * Anlaesse hinlegen und den Sender starten; wartet auf nichts. $l: Eintraege fuer ansage_regel_sprechen() (schluessel, text, dringend,
 * sperre_min, nur_nach). Die Schale schliesst vor dem exec jede Deskriptor-Nummer ueber 2, sonst erbte der Sender die Sperren des Rufers.
 */
function ak_ansage_legen(array $l, $jetzt = null)
{
    if (!$l) { return 'nichts'; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    ak_ansage_warte(function ($alt) use ($l, $jetzt) {
        foreach ($l as $e) { $alt[] = $e + array('zeit' => $jetzt); }
        return array(array_slice($alt, -50), null);
    });
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY) && stripos(basename(PHP_BINARY), 'php') === 0 && stripos(basename(PHP_BINARY), 'fpm') === false) ? PHP_BINARY : 'php';
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' -r ' . escapeshellarg('chdir(dirname($argv[1])); $_SERVER["SCRIPT_FILENAME"] = $_SERVER["PHP_SELF"] = $argv[1]; require $argv[1]; ak_ansage_senden();') . ' -- ' . escapeshellarg(__FILE__);
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** Das Sprechtoken aus Alexa-NG und Chromecast4lox uebernehmen (Stamm 1.3.1). Schreibt NUR bei einer Aenderung, nennt nie das Token. */
function ak_ansage_token_pflegen($cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    list($neu, $her2, $g) = ansage_token_abgleich(ak_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), ak_ansage_k());
    if (!$g) { return false; }
    $cfg = ak_ansage_cfg();
    $cfg['tts'] = $neu;
    $cfg['ansage_token_herkunft'] = $her2;
    if (!ak_ansage_cfg_schreiben($cfg)) { return false; }
    ak_ansage_zeile('Ansage: Sprechtoken uebernommen (' . implode(', ', $g) . ').');
    return true;
}

/** Der Block fuer Testansage und Pruefzeile: uebernommene Token aufgeloest. Nur im Speicher. */
function ak_ansage_vor_ort($cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    return ansage_tafel_einreihen(ansage_token_fuer_lauf(ak_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), ak_ansage_k()), ak_ansage_regeln($cfg), ak_ansage_k(), true);     // Stamm 1.4.0: die Tafel, wenn sie bereitsteht
}

/** Der Block fuer die Pruefzeile: nur die eingerichteten Ziele; ist keines eingerichtet, sagt die Zeile "aus" statt eines Kreuzes. */
function ak_ansage_pruefblock($cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    $t = ak_tts($cfg);
    if ($t['mode'] === 'aus') { return $t; }
    list($b) = ansage_ziele_bereit(ak_ansage_vor_ort($cfg), ak_ansage_k());
    if ($b === null) { $t['mode'] = 'aus'; return $t; }
    return $b;
}

/** Die Lage im Reiter Test: Ziele, Nachtruhe, Schalter. Nur im geoeffneten Reiter (der Schalter fragt den Broker). */
function ak_ansage_lage_html($cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    $k = ak_ansage_k();
    $o = array();
    foreach (ansage_regel_lage(ak_tts($cfg), ak_ansage_regeln($cfg), $k, true) as $z) {
        $o[] = '<div class="sm-hilfe">' . htmlspecialchars((string) $z[1], ENT_QUOTES, 'UTF-8') . '</div>';
    }
    return implode("\n", $o) . "\n";
}

/** Die Felder der Regeln fuer die Einmalmeldung (X-2). */
function ak_ansage_regel_felder(array $anlaesse = array())
{
    return ansage_regeln_x2_felder($anlaesse);
}

/**
 * Im Vorgang sprechen, wo der Rufer das Ergebnis braucht (Antwort an Loxone, Befehl): Regeln aus dem Stamm mit "dringend, ohne Sperre" - es zaehlt nur der Schalter.
 * Schalter gesetzt: stand -1, Kennung SCHALTER. Nichts bereit oder Original-Audioserver: wie bisher ansage_sprechen(), damit die Antwort sagt, was fehlt.
 */
function ak_ansage_direkt($text, array $e = array(), $tts = null)
{
    $conf = ak_ansage_cfg();
    $k = ak_ansage_k();
    $t = $tts === null ? ak_tts($conf) : $tts;
    $a = ansage_regel_sprechen(array($e + array('schluessel' => 'direkt', 'text' => (string) $text, 'dringend' => true, 'sperre_min' => 0)), $t, ak_ansage_regeln($conf), $k);
    if ($a['r'] !== null) { return $a['r']; }
    if ($a['regel'] === 'SCHALTER') {
        return array('stand' => -1, 'kennung' => 'SCHALTER', 'art' => isset($t['mode']) ? (string) $t['mode'] : '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    }
    return ansage_sprechen((string) $text, $t, $k);
}

/**
 * Der Sender: eigene Sperre, nimmt die Warteliste und spricht nach den Regeln. "aus" und "kein Ziel eingerichtet" hinterlassen keine Zeile;
 * ein gescheitertes Ziel genau eine je Aenderung (ab Werk EIN darf kein Protokoll vollaufen). Text und Token stehen nie im Protokoll.
 */
function ak_ansage_senden($jetzt = null, $noch = 20)
{
    $d = ak_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $fh = @fopen(meld_ort($d . '/ansage_senden.lock'), 'c');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) { return 'laeuft'; }
    $erg = 'nichts';
    $l = ak_ansage_warte(function ($alt) { return array(array(), $alt); });
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $frisch = array();
    foreach (is_array($l) ? $l : array() as $e) {
        if (is_array($e) && isset($e['zeit']) && $jetzt - (int) $e['zeit'] <= AK_ANSAGE_HOECHSTALTER) { $frisch[] = $e; }
    }
    $frisch = meld_ueberholt($frisch);
    if ($frisch) {
        $conf = ak_ansage_cfg();
        ak_ansage_token_pflegen($conf);
        $conf = ak_ansage_cfg();
        ak_meld_senden($frisch, $conf);     // 0.9.49: dieselben Anlaesse an SignalBot (eigene Haken)
        $frisch = ak_meld_nur_ansage($frisch, $conf);     // die Ansage nur mit ihrem eigenen Haken
        $a = ansage_regel_sprechen($frisch, ak_tts($conf), ak_ansage_regeln($conf), ak_ansage_k());
        $erg = $a['regel'] !== '' ? $a['regel'] : 'gesprochen';
        if ($a['r'] !== null) {
            $merk = $d . '/ansage_lage.txt';
            $lage = $a['r']['stand'] === 1 ? 'gesprochen' : ansage_kurz($a['r']);
            if ($a['r']['stand'] === 1 || (string) @file_get_contents($merk) !== $lage) { ak_ansage_zeile('Ansage: ' . ansage_regel_kurz($a)); }
            @file_put_contents($merk, $lage);
        } elseif (!in_array($a['regel'], array('AUS', 'KEIN_ZIEL', 'KEIN_TEXT'), true)) {     // KEIN_TEXT: alles war nur fuer SignalBot
            ak_ansage_zeile('Ansage entfaellt: ' . ansage_regel_kurz($a));
        }
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    // was waehrend des Sendens dazukam, traf auf die Sperre
    if ($noch > 0 && ak_ansage_warte(function ($alt) { return array($alt, count($alt)); })) { ak_ansage_senden($jetzt, $noch - 1); }
    return $erg;
}

/** Eine Protokollzeile der Sprachansagen (im Protokoll des Dienstes). */
function ak_ansage_zeile($t)
{
    $d = ak_paths()['logdir'];
    if (is_dir($d)) { @file_put_contents($d . '/ankersolix.log', date('Y-m-d H:i:s') . ' INFO ' . $t . "\n", FILE_APPEND | LOCK_EX); }
}

/** Fiel eine Stoerung in die Sperre und haelt sie an: die Wege, auf denen sie jetzt noch einmal zu legen ist (meld_nachholen()). */
function ak_meld_nachholen($s, $stand, $jetzt)
{
    if (!function_exists('meld_nachholen')) { return ''; }
    $d = ak_paths()['datadir'];
    return meld_nachholen($s, $stand, $jetzt, $d, function () use ($d, $s) {
        $c = ak_ansage_cfg();
        $a = (string) strtok($s, '|:');
        return array('block' => ak_meld_block($c), 'm' => ak_meld_block($c)['sperre_min'], 'a' => ak_ansage_regeln($c)['sperre_min'], 'ordner' => $d,
            'ansage' => ak_ansage_anlass_sprache($a, $c) && ansage_hoerbar(ak_tts($c), ak_ansage_regeln($c), ak_ansage_k()));
    });
}

/** Aus bin/ak_ansage.php: einen Anlass hinlegen. Ausfall und Rueckkehr haengen am Haken 'ausfall', "wieder da" nur nach einem gesprochenen
 *  Ausfall; "haelt_an" legt den Ausfall nur, wenn sein Eintritt in die Sperre fiel und sie vorbei ist; "entwarnen" bringt eine Entwarnung
 *  hinaus, die keinen Broker fand. $seit: der erste Versuch, auf den die Antwort ausblieb; ging der Anlass seither hinaus, kommt
 *  er nicht noch einmal. */
function ak_ansage_anlass($anlass, $seit = 0)
{
    $haken = in_array($anlass, array('wieder', 'haelt_an', 'entwarnen', 'an'), true) ? 'ausfall' : $anlass;
    if (!in_array($haken, array('ausfall', 'rueckfall'), true)) { return 'aus'; }
    $an = ak_ansage_anlass_an($haken);
    if ($an && $anlass === 'an') { return 'an'; }
    if (meld_seither($anlass, $seit, ak_paths()['datadir']) !== '') { return 'schon'; }
    $weg = $haken !== 'ausfall' ? '' : ak_meld_nachholen('ausfall', !$an || $anlass === 'wieder' || $anlass === 'entwarnen' ? 0 : ($anlass === 'ausfall' ? 2 : 1), time());
    if (!$an) { return 'aus'; }
    if ($anlass === 'haelt_an' || $anlass === 'entwarnen') {
        if ($weg === '') { return 'nichts'; }
        $anlass = 'ausfall';
    }
    $e = array('schluessel' => $anlass, 'text' => ak_t('ANSAGEPLUGIN.SATZ_' . strtoupper($anlass)));
    if ($anlass === 'wieder') { $e['nur_nach'] = 'ausfall'; }
    if ($weg !== '') { $e['weg'] = $weg; }
    ak_ansage_token_pflegen();
    return ak_ansage_legen(array($e));
}

/**
 * 0.9.42: Die Beschreibung dieser Linie fuer das gemeinsame Sicherungsmodul
 * (Werkzeuge/gemeinsam/sicherung.php, Auftrag des Hausherrn 12.11.2026). Lesen,
 * Pruefen und Zurueckspielen macht das Modul; bis 0.9.41 stand hier eine eigene
 * Schleife (ak_sicherung_lesen()): ein unbekannter Schluessel oben wies die ganze
 * Datei ab, einer in einem Block der Sprachansagen ebenso, und eine Datei ohne
 * Kennzeichen oder mit dem eines anderen Plugins wurde gelesen wie eine eigene
 * (gemessen 14.11.2026 an 0.9.41 mit Werkzeuge/sicherung_pruefstand.py --profil
 * ist, Klasse A).
 *
 * Seither: der Kopf traegt _plugin = 'LoxBerry-Plugin-AnkerSolix' (Name des
 * Repositorys; bis 0.9.41 gab es kein Kennzeichen) und _fassung; eine Datei mit
 * fremdem Kennzeichen wird abgewiesen, eine ohne nur dann gelesen, wenn sie eine
 * aeltere eigene Sicherung ist (ak_sicherung_alt_erkennen(), ab 0.9.21);
 * unbekannte Schluessel oben, in den Bloecken und im Teil "zugang" werden
 * verworfen und mit Namen gemeldet; ein leerer Wert ueberschreibt keinen
 * bestehenden, auch nicht die E-Mail-Adresse oder das Passwort.
 *
 * Die Zugangsdaten stehen in der Datei seit 0.9.42 im Block "zugang" (email,
 * passwort); bis 0.9.41 standen sie flach oben. Der Uebersetzer fuer aeltere
 * Sicherungen legt sie in den Block - sie gehen wie bisher in zugang.json (0600),
 * nicht in die Konfiguration.
 *
 * Wie bisher: jeder Wert geht durch ak_sicherung_wert() (Typ wie in
 * ak_vorgaben(), Grenzen wie im Formular), die Sprachansagen durch
 * ak_ansage_wert() (eine Datei mit Sprechtoken wird abgewiesen); hauslast_min
 * nicht ueber hauslast_max, je Anlage min nicht ueber max gegen den geltenden
 * Wert, Sperren an ohne erlaubten Schreiber wird abgewiesen; eine halb gueltige
 * Datei aendert nichts, alle Beanstandungen werden gesammelt; was eine fruehere
 * Fassung nicht kannte (ak_sicherung_spaete_schluessel()), behaelt den geltenden
 * Wert; die Vermerke ansage_token_herkunft und ansage_aus_datei kommen nie aus
 * einer Datei.
 */
function ak_sicherung_beschreibung()
{
    $p = ak_paths();
    $tts = array_merge(array_keys(ansage_werk_block()), ansage_geheim());
    $av = ak_ansage_vorgaben();
    $schluessel = array(
        'tts' => sicherung_block($tts, array('ziele' => sicherung_liste(array('art', 'wo', 'laut', 'sprache', 'ein'))
                                                        + array('fehlt' => 'behalten')))
                 + array(
                     'sichern' => 'ansage_sicherung_bereinigen',
                     'pruefen' => function ($w, $k = '', $neu = null, $roh = null) {
                         /* 0.9.35: eine Sicherung dieses Plugins traegt nie ein Sprechtoken - traegt die Datei eines,
                          * wird sie abgewiesen. Gemessen am Block der DATEI, denn Regel 3 des Moduls setzt ein leeres
                          * Feld vorher auf den geltenden Wert. */
                         if (ansage_sicherung_mangel($roh) || ak_ansage_wert('tts', ansage_sicherung_bereinigen($w)) !== true) {
                             return ak_e(ak_ansage_warum('tts', $w));
                         }
                         return '';
                     },
                     'wandeln' => function ($w) {
                         $g = '';
                         return ansage_wert_pruefen(ansage_sicherung_bereinigen($w), $g, ak_ansage_modi());
                     }),
        'ansage_regeln' => sicherung_block(array_keys(ansage_regeln_vorgaben())),
        'ansage_haken' => sicherung_block(array_keys($av['ansage_haken'])),
        'meldung'      => meld_sicherung_knoten(ak_ansage_anlaesse(), ak_meld_k()),     // 0.9.49
        'schaubild'    => schaubild_sicherung_knoten(array('t' => 'ak_t')),
        /* je Anlagennummer (1-99) min und max: dynamische Namen, die Pruefung der Linie entscheidet */
        'anlagen_grenzen' => sicherung_offen(),
        'zugang' => sicherung_block(array('email', 'passwort')),
    );
    foreach (ak_sicherung_spaete_schluessel() as $s) {
        if (!isset($schluessel[$s])) { $schluessel[$s] = array(); }
        $schluessel[$s]['fehlt'] = 'behalten';
    }
    $fassung = '';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'pluginversion')) {
        $fassung = (string) LBSystem::pluginversion($p['plugin']);
    }
    return array(
        'kennzeichen' => 'LoxBerry-Plugin-AnkerSolix',
        /* Der Kopftext wie bis 0.9.41: ak_sicherung_alt_erkennen() erkennt aeltere Sicherungen an seinem Anfang. */
        'hinweis' => sprintf(ak_t('EINST.SICH_KOPF'), $p['plugin'], $fassung !== '' ? $fassung : '?', date('Y-m-d H:i:s')),
        /* _fassung kommt aus der Plugin-Datenbank bzw. plugin.cfg - keine fuenfte Stelle neben den vier, die
         * Werkzeuge/fassung_setzen.py pflegt. */
        'home' => (string) $p['home'], 'ordner' => (string) $p['plugin'],
        'plugin_cfg' => dirname(dirname(__DIR__)) . '/plugin.cfg',
        'vorgaben' => ak_vorgaben(),
        'schluessel' => $schluessel,
        'nie_aus_datei' => array('ansage_token_herkunft', 'ansage_aus_datei'),
        'teile' => array('zugang' => 'ak_sicherung_zugang_lesen'),
        'teile_jetzt' => array('zugang' => 'ak_sicherung_zugang_jetzt'),
        'pruefen' => function ($k, $w) {
            $f = ak_sicherung_wert($k, $w);
            return $f === '' ? '' : ak_e($k) . ': ' . $f;
        },
        'quer' => 'ak_sicherung_quer',
        'uebersetzer' => 'ak_sicherung_alt_erkennen',
        'vorbereiten' => 'ak_sicherung_vorbereiten',
        'jetzt' => 'ak_ansage_cfg',
        't' => 'ak_t',
        'e' => 'ak_e',
    );
}

/**
 * 0.9.42: Die Schluessel, die eine aeltere Sicherung dieser Linie noch nicht
 * kennen konnte. Fehlen sie, behalten sie den geltenden Wert, und die Meldung
 * nennt sie (Regeln/05 Punkt 6): die von ak_sicherung_spaeter() (Schreiber-Wache
 * seit 0.9.28, endpunkt_ein, befehle_mqtt_ein und strompreis_ein seit 0.9.32,
 * wie bisher) und die Sprachansagen (bis 0.9.41 setzte ak_ansage_sicherung_vor()
 * sie still auf den geltenden Wert).
 */
function ak_sicherung_spaete_schluessel()
{
    return array_merge(ak_sicherung_spaeter(), array('tts', 'ansage_regeln', 'ansage_haken', 'schaubild'));
}

/**
 * 0.9.42: Eine Sicherung dieser Linie aus der Zeit vor dem Kennzeichen _plugin
 * (0.9.21 bis 0.9.41) traegt den lesbaren Kopf _hinweis aus EINST.SICH_KOPF, den
 * nur der Sichern-Knopf dieser Linie schreibt - je nach Sprache der Oberflaeche
 * deutsch oder englisch. Gemessen 14.11.2026 an allen Fassungen 0.9.10 bis 0.9.41
 * (Ordner und Archive): ab 0.9.21 je Sprache ein Wortlaut, er beginnt mit
 * "Sicherung des LoxBerry-Plugins Anker SOLIX (Ordner " bzw. "Backup of the
 * LoxBerry plugin Anker SOLIX (folder ". Daran wird sie erkannt. 0.9.10 bis 0.9.20
 * schrieben keinen Kopf; eine solche Datei ist nicht sicher von einer fremden zu
 * unterscheiden und wird abgewiesen (Entscheidung des Hausherrn 12.11.2026).
 * Die flach gesicherten Zugangsdaten (email, passwort) kommen in den Block
 * "zugang", wie ihn diese Fassung schreibt. Rueckgabe: die Daten oder null.
 */
function ak_sicherung_alt_erkennen($d)
{
    if (!is_array($d) || !isset($d['_hinweis']) || !is_string($d['_hinweis'])) { return null; }
    $eigen = false;
    foreach (array('Sicherung des LoxBerry-Plugins Anker SOLIX (Ordner ', 'Backup of the LoxBerry plugin Anker SOLIX (folder ') as $a) {
        if (strpos($d['_hinweis'], $a) === 0) { $eigen = true; }
    }
    if (!$eigen) { return null; }
    if (!array_key_exists('zugang', $d)) {
        $z = array();
        foreach (array('email', 'passwort') as $f) {
            if (array_key_exists($f, $d)) { $z[$f] = $d[$f]; unset($d[$f]); }
        }
        if ($z) { $d['zugang'] = $z; }
    }
    return $d;
}

/** 0.9.42: Die Zugangsdaten, wie sie in zugang.json stehen - fuer die Sicherung und Regel 3 (leer bleibt). */
function ak_sicherung_zugang_jetzt()
{
    $z = ak_json_lesen(ak_paths()['zugang']);
    return array('email' => isset($z['email']) ? (string) $z['email'] : '',
                 'passwort' => isset($z['passwort']) ? (string) $z['passwort'] : '');
}

/**
 * 0.9.42: Der Teil "zugang" einer Sicherung. Er gehoert NICHT in die
 * Konfiguration, sondern in zugang.json (0600). Geprueft wie bis 0.9.41: eine
 * Zeichenkette je Feld, die E-Mail-Adresse leer oder gueltig. Ein Feld, das die
 * Datei nicht traegt, bleibt unberuehrt (null). Rueckgabe fuer das
 * Sicherungsmodul: array(Zugangsdaten|null, Beanstandungen[]).
 */
function ak_sicherung_zugang_lesen($w)
{
    if (!is_array($w)) {
        return array(null, array('zugang: ' . ak_t('EINST.SICH_TEXT')));
    }
    $mangel = array();
    $aus = array('email' => null, 'passwort' => null);
    foreach (array('email', 'passwort') as $k) {
        if (!array_key_exists($k, $w)) { continue; }
        if (!is_string($w[$k])) {
            $mangel[] = ak_e($k) . ': ' . ak_t('EINST.SICH_TEXT');
        } elseif ($k === 'email' && $w[$k] !== '' && filter_var($w[$k], FILTER_VALIDATE_EMAIL) === false) {
            $mangel[] = ak_e($k) . ': ' . ak_t('EINST.FEHLER_EMAIL');
        } else {
            $aus[$k] = $w[$k];
        }
    }
    return $mangel ? array(null, $mangel) : array($aus, array());
}

/**
 * Was nur im ZUSAMMENSPIEL falsch sein kann (wie bis 0.9.41). Rueckgabe fuer das
 * Sicherungsmodul: Liste von array(Name, Text). $daten: die Datei vor Regel 2 und 3.
 *  - kleinste Hauslast nicht ueber der groessten - nur wenn beide Werte aus der
 *    Datei angenommen wurden;
 *  - K3/K14 (seit 0.9.32): je Anlage min nicht ueber max - gegen den GELTENDEN Wert
 *    (ein leeres Feld gilt mit der allgemeinen Grenze dieser Datei);
 *  - Energie-1 C1: Sperren an ohne erlaubten Schreiber.
 */
function ak_sicherung_quer($neu, $r, $daten)
{
    $aus = array();
    $bean = array();
    foreach ($r['beanstandet'] as $x) { $bean[] = $x['name']; }
    if (isset($daten['hauslast_min'], $daten['hauslast_max'])
        && !in_array('hauslast_min', $bean, true) && !in_array('hauslast_max', $bean, true)
        && $neu['hauslast_min'] > $neu['hauslast_max']) {
        $aus[] = array('hauslast_min', ak_t('EINST.FEHLER_HAUSLAST_TAUSCH'));
    }
    if (isset($daten['anlagen_grenzen']) && !in_array('anlagen_grenzen', $bean, true)
        && is_array($neu['anlagen_grenzen'])) {
        foreach ($neu['anlagen_grenzen'] as $nr => $g) {
            $lo = ((string) $g['min'] === '') ? (int) $neu['hauslast_min'] : (int) $g['min'];
            $hi = ((string) $g['max'] === '') ? (int) $neu['hauslast_max'] : (int) $g['max'];
            if ($lo > $hi) {
                $aus[] = array('anlagen_grenzen', sprintf(ak_t('EINST.FEHLER_GRENZE_TAUSCH'), ak_e($nr)));
                break;
            }
        }
    }
    if (ak_wache_kreuz($neu) && !in_array('wache_sperren_ein', $bean, true) && !in_array('wache_erlaubt', $bean, true)) {
        $aus[] = array('wache_sperren_ein', ak_t('EINST.SICH_WACHE_KREUZ'));
    }
    return $aus;
}

/**
 * 0.9.42: Vor dem Speichern (Rueckruf 'vorbereiten' des Moduls). Der Block tts
 * wird wie bis 0.9.41 vervollstaendigt, und die geltenden Sprechtoken bleiben
 * (die Sicherung traegt keine). Kam der Block nicht aus der Datei, steht dort
 * schon der geltende. Die Vermerke ansage_token_herkunft und ansage_aus_datei
 * behalten ihren geltenden Wert ('nie_aus_datei', Modul 1.2.1); der geltende
 * Stand kommt aus ak_ansage_cfg() ('jetzt'), die eine liegengebliebene
 * ansage.json aus der Probe vom 01.11. vorher einmal uebernimmt.
 */
function ak_sicherung_vorbereiten($neu, $jetzt, $r)
{
    if (!in_array('tts', $r['fehlt_behalten'], true) && isset($neu['tts']) && is_array($neu['tts'])) {
        $jt = (is_array($jetzt) && isset($jetzt['tts']) && is_array($jetzt['tts'])) ? $jetzt['tts'] : array();
        list($tv) = ansage_vervollstaendigen($neu['tts'], 'aus');
        $neu['tts'] = ansage_sicherung_tokens_behalten($tv, $jt);
    }
    return $neu;
}

/**
 * 0.9.42: Nach dem Zurueckspielen nachziehen und sagen, was mit dem Dienst
 * geschah (Regeln/05). Rueckgabe array(Hinweise, Fehler), fertig maskiert.
 *  - MQTT: wie beim Speichern im Reiter MQTT (K22/V1, seit 0.9.32) -
 *    verlassene Praefixe abraeumen, Befehlsbruecke schalten.
 *  - Der Abrufdienst (bin/ankersolix.py) liest die Einstellungen in jedem
 *    Durchlauf neu; die Zugangsdaten und das Land aber nur beim Start. Er wird
 *    NICHT neu gestartet (Regeln/04: nichts ungefragt umbauen); bringt die
 *    Sicherung andere Zugangsdaten oder ein anderes Land, sagt der Hinweis, dass
 *    er bis zum Neustart mit der bisherigen Anmeldung arbeitet.
 */
function ak_sicherung_nachziehen($neu, $jetzt, $r, $mqtt_vorher, $zugang_vorher)
{
    list($h, $f) = ak_nach_mqtt_speichern($mqtt_vorher, $neu);
    if (ak_dienst_pid() <= 0) {
        $h[] = ak_t('EINST.SICH_DIENST_AUS');
        return array($h, $f);
    }
    $h[] = ak_t('EINST.SICH_DIENST_TAKT');
    $z = ak_sicherung_zugang_jetzt();
    $anders = $z !== $zugang_vorher
        || (is_array($jetzt) && isset($jetzt['land']) && (string) $jetzt['land'] !== (string) $neu['land']);
    if ($anders) {
        $h[] = ak_t('EINST.SICH_DIENST_ZUGANG');
    }
    return array($h, $f);
}

/**
 * Einen Wert der Sicherung pruefen: Typ wie in ak_vorgaben(), Grenzen wie
 * im Formular (ak_zahlgrenzen()), Auswahl nur aus der erlaubten Liste.
 * Rueckgabe: '' = gueltig, sonst die Beanstandung.
 */
function ak_sicherung_wert($k, $w)
{
    $ak_aw = ak_ansage_wert($k, $w);     // 0.9.35
    if ($ak_aw !== null) { return $ak_aw ? '' : ak_e(ak_ansage_warum((string) $k, $w)); }
    if ($k === 'schaubild') { return ak_e(implode(' ', array_map(function ($x) { return schaubild_t($x, array('t' => 'ak_t')); }, schaubild_block_pruefen($w)))); }
    $zahlen = ak_zahlgrenzen();
    if (isset($zahlen[$k])) {
        // is_int: true/false und "5" werden abgewiesen, nicht umgedeutet.
        return (is_int($w) && $w >= $zahlen[$k][0] && $w <= $zahlen[$k][1])
            ? '' : sprintf(ak_t('EINST.SICH_ZAHL'), $zahlen[$k][0], $zahlen[$k][1]);
    }
    if (in_array($k, ak_haken_felder(), true)) {
        return ($w === 0 || $w === 1) ? '' : ak_t('EINST.SICH_HAKEN');
    }
    switch ($k) {
        case 'land':
            // Wie das Formular: zwei Grossbuchstaben (eine feste Liste gibt es nicht).
            return (is_string($w) && preg_match('/^[A-Z]{2}\z/', $w)) ? '' : ak_t('EINST.SICH_LAND');
        case 'rueckfall_modus':
            return (is_string($w) && array_key_exists($w, ak_modi()))
                ? '' : sprintf(ak_t('EINST.SICH_AUSWAHL'), implode(', ', array_keys(ak_modi())));
        case 'mqtt_topic':
            /* 0.9.49: kein Praefix auf einem gemeinsamen Bereich unter haus/ (Regeln/07) - wie im Formular. */
            if (ak_topic_gueltig($w) && hb_bereich($w) !== '') {
                return ak_e(sprintf(ak_t('HAUSBEREICH.SICH_W'), hb_bereich($w)));
            }
            return ak_topic_gueltig($w) ? '' : ak_t('EINST.FEHLER_TOPIC');
        case 'aktionstoken':
            return (is_string($w) && preg_match('/^[A-Za-z0-9]{16,64}\z/', $w)) ? '' : ak_t('EINST.SICH_TOKEN');
        case 'anlagen_grenzen':
            return ak_sicherung_grenzen_gueltig($w) ? '' : ak_t('EINST.SICH_GRENZEN');
        case 'wache_erlaubt':
            // Energie-1 C1: dieselbe Zerlegung wie der Endpunkt (ak_wache_liste()).
            return ak_wache_liste_mangel($w);
    }
    // Ein kuenftiger Schluessel ohne eigene Regel: wenigstens der Typ der Vorgabe.
    $v = ak_vorgaben();
    return (array_key_exists($k, $v) && gettype($w) === gettype($v[$k])) ? '' : ak_t('EINST.SICH_TEXT');
}

/**
 * anlagen_grenzen so, wie das Formular sie baut: je Anlagennummer (1-99)
 * genau min und max, jedes '' oder hoechstens vier Ziffern (als Zeichenkette
 * wie aus dem Formular, oder als Zahl), min nicht groesser als max.
 */
function ak_sicherung_grenzen_gueltig($w)
{
    /* anlagen_grenzen so, wie das Formular sie baut: je Anlagennummer (1-99)
     * genau min und max, jedes '' oder eine ganze Zahl 0..5000 (als Zeichenkette
     * wie aus dem Formular, oder als Zahl). Seit 0.9.32 (K3/K14) die Obergrenze
     * aus ak_zahlgrenzen() statt 9999; die Kreuzpruefung min <= max gegen den
     * GELTENDEN Wert (leeres Feld = allgemeiner Wert) macht ak_sicherung_quer(),
     * die die allgemeinen Grenzen der Datei kennt. */
    if (!is_array($w)) {
        return false;
    }
    $zg = ak_zahlgrenzen();
    $gu = $zg['hauslast_min'][0];
    $go = $zg['hauslast_max'][1];
    foreach ($w as $nr => $g) {
        if (!preg_match('/^[1-9][0-9]?\z/', (string) $nr) || !is_array($g)) {
            return false;
        }
        $s = array_keys($g);
        sort($s);
        if ($s !== array('max', 'min')) {
            return false;
        }
        foreach (array('min', 'max') as $f) {
            $v = $g[$f];
            if (is_int($v)) {
                if ($v < $gu || $v > $go) {
                    return false;
                }
            } elseif (!is_string($v) || ($v !== '' && (!preg_match('/^[0-9]{1,4}\z/', $v) || (int) $v > $go))) {
                return false;
            }
        }
    }
    return true;
}

/**
 * Die Sicherung als Feld: lesbarer Kopf (_hinweis, _plugin, _fassung, _stand,
 * bei Bedarf _warnung), alle Einstellungen und im Block "zugang" E-Mail und
 * Passwort aus zugang.json (Hausstandard: die Datei traegt alle Zugangsdaten;
 * Befund Oberflaeche 3). Seit 0.9.42 gebaut vom gemeinsamen Sicherungsmodul
 * (sicherung_bauen()); nie ein Sprechtoken, nie die Vermerke (0.9.35). X-3: wuerde
 * das eigene Zurueckspielen die Datei abweisen, nennt _warnung die Namen, nie
 * Werte; geliefert wird sie trotzdem.
 */
function ak_sicherung_daten()
{
    $z = ak_sicherung_zugang_jetzt();
    return sicherung_bauen(ak_sicherung_beschreibung(), ak_config(), array('zugang' => $z));
}

/**
 * X-3 (Verbesserungsbau 30.09.2026): Welche gespeicherten Werte bestuenden
 * das eigene Zurueckspielen nicht? Seit 0.9.42 dieselbe Pruefung wie beim
 * Zurueckspielen ueber das Sicherungsmodul (sicherung_selbstpruefung()) an genau
 * der Datei, die "Einstellungen sichern" liefert. Rueckgabe: Liste der NAMEN,
 * nie der Werte; leer = die Sicherung liesse sich zurueckspielen.
 */
function ak_rueckspiel_altwerte()
{
    $d = ak_sicherung_daten();
    unset($d['_warnung']);
    return sicherung_selbstpruefung(ak_sicherung_beschreibung(), $d, ak_ansage_cfg());
}

/* ---------------- Einmalmeldung nach dem POST (B11) ----------------
 *
 * Jeder POST endet mit 303 (Regeln/04); was die Seite danach zeigen soll,
 * reist in dieser Datei: im Datenordner, 0600, beim naechsten GET gelesen
 * und geloescht, aelter als 120 s verworfen. Bauform eb_einmal_*() aus
 * Einspeisebremse 0.9.28. Passwort und Aktionstoken werden vor dem
 * Schreiben unkenntlich gemacht (Regeln/04, Nachtrag Raumklima 17.09.).
 */
/* ==================================================================
 * Eingaben nach einer Beanstandung (Verbesserungsbau 30.09.2026, X-2;
 * Regeln/04 "Nach einer Beanstandung stehen die eingetippten Werte wieder
 * im Formular")
 *
 * Nur nach einer Beanstandung, nur das eine Formular und nur seine Felder.
 * Nie Geheimnisse: das Passwort des Anker-Kontos steht in keiner Liste und
 * reist deshalb nie mit; sein Feld wird hoechstens markiert.
 * ================================================================== */

/** Die Felder je Formular: array(text => [...], haken => [...], muster => regex|''). */
function ak_eingabe_felder($form)
{
    $felder = array(
        'settings' => array(
            'text'   => array('email', 'land', 'intervall', 'takt_details', 'takt_energie',
                              'takt_prognose', 'endpunkt_limit', 'anfrage_pause', 'anfrage_frist',
                              'verlauf_tage', 'energie_tage', 'hauslast_min', 'hauslast_max',
                              'schreibbremse', 'schrittweite', 'rueckfall_min', 'rueckfall_modus',
                              'wartezeit', 'melden_alter',
                              // Energie-1 C1, Schreiber-Wache
                              'wache_fenster_min', 'wache_erlaubt'),
            'haken'  => array('ohne_details', 'ohne_energie', 'ohne_prognose', 'zaehler_ein',
                              'steuerung_ein', 'melden_ein',
                              // Energie-1 C1, Schreiber-Wache
                              'wache_ein', 'wache_lb_melden', 'wache_sperren_ein',
                              // seit 0.9.32 (V2b)
                              'strompreis_ein'),
            // Grenzen je Anlage: gmin_<nr>, gmax_<nr>
            'muster' => '/^g(min|max)_[1-9][0-9]?\z/',
        ),
        'mqtt' => array(
            'text'   => array('mqtt_topic'),
            'haken'  => array('mqtt_ein', 'mqtt_nur_aenderung', 'befehle_mqtt_ein'),
            'muster' => '',
        ),
        'test' => array(
            'text'   => array('test_anlage', 'test_watt', 'test_prozent', 'test_modus', 'test_trocken', 'test_sn'),
            'haken'  => array(),
            'muster' => '',
        ),
    );
    return isset($felder[$form]) ? $felder[$form] : null;
}

/** Gehoert $feld zum Formular $form (Text oder Muster)? */
function ak_eingabe_textfeld($f, $feld)
{
    return in_array($feld, $f['text'], true)
        || ($f['muster'] !== '' && preg_match($f['muster'], $feld) === 1);
}

/**
 * Die eingetippten Werte eines Formulars aus $_POST, fuer die Einmalmeldung.
 * Ein Wert, der kein gueltiges UTF-8 ist oder laenger als 256 Byte, reist
 * nicht mit (sonst scheiterte json_encode und mit ihm die Umleitung) - das
 * Feld zeigt dann den gespeicherten Stand.
 */
function ak_eingaben_sammeln($form, $beanstandet)
{
    $f = ak_eingabe_felder($form);
    if ($f === null || !$beanstandet) {
        return null;
    }
    $werte = array();
    foreach ($_POST as $feld => $w) {
        $feld = (string) $feld;
        if (ak_eingabe_textfeld($f, $feld) && is_string($w) && strlen($w) <= 256
            && preg_match('//u', $w) === 1) {
            $werte[$feld] = $w;
        }
    }
    foreach ($f['haken'] as $feld) {
        $werte[$feld] = isset($_POST[$feld]) ? '1' : '';
    }
    return array('form' => $form, 'werte' => $werte,
                 'beanstandet' => array_values(array_unique(array_map('strval', $beanstandet))));
}

/** Die Eingaben aus der Einmalmeldung annehmen (nur bekannte Felder, nur Text). */
function ak_eingaben_setzen($roh = null)
{
    static $ein = array('form' => '', 'werte' => array(), 'beanstandet' => array());
    if ($roh === null) {
        return $ein;
    }
    if (!is_array($roh) || !isset($roh['form']) || !is_string($roh['form'])
        || ak_eingabe_felder($roh['form']) === null) {
        return $ein;
    }
    $f = ak_eingabe_felder($roh['form']);
    $werte = array();
    if (isset($roh['werte']) && is_array($roh['werte'])) {
        foreach ($roh['werte'] as $k => $v) {
            $k = (string) $k;
            if ((ak_eingabe_textfeld($f, $k) || in_array($k, $f['haken'], true)) && is_string($v)) {
                $werte[$k] = $v;
            }
        }
    }
    $bean = array();
    if (isset($roh['beanstandet']) && is_array($roh['beanstandet'])) {
        foreach ($roh['beanstandet'] as $b) {
            if (is_string($b) && ($b === 'passwort' || ak_eingabe_textfeld($f, $b)
                                  || in_array($b, $f['haken'], true))) {
                $bean[] = $b;
            }
        }
    }
    if ($bean) {
        $ein = array('form' => $roh['form'], 'werte' => $werte, 'beanstandet' => $bean);
    }
    return $ein;
}

/** Welches Formular zeigt gerade Eingaben ('' = keines)? */
function ak_eingaben_aktiv()
{
    $ein = ak_eingaben_setzen();
    return $ein['form'];
}

/** Wert eines Textfelds: die Eingabe nach einer Beanstandung, sonst der gespeicherte. */
function ak_eingabe($form, $feld, $gespeichert)
{
    $ein = ak_eingaben_setzen();
    if ($ein['form'] === $form && array_key_exists($feld, $ein['werte'])) {
        return $ein['werte'][$feld];
    }
    return $gespeichert;
}

/** Haken: nach einer Beanstandung der abgeschickte Stand, sonst der gespeicherte. */
function ak_eingabe_an($form, $feld, $gespeichert)
{
    $ein = ak_eingaben_setzen();
    if ($ein['form'] === $form && array_key_exists($feld, $ein['werte'])) {
        return $ein['werte'][$feld] === '1';
    }
    return (bool) $gespeichert;
}

/** Das beanstandete Feld wird rot umrandet (Klasse sm-beanstandet). */
function ak_markierung($feld)
{
    $ein = ak_eingaben_setzen();
    return in_array($feld, $ein['beanstandet'], true)
        ? ' class="sm-beanstandet" aria-invalid="true"' : '';
}

function ak_einmal_schreiben($meldungen, $fehler, $test, $trocken, $eingaben = null)
{
    $p = ak_paths();
    $geheim = array();
    $cfg = ak_config(false);
    $z = ak_json_lesen($p['zugang']);
    foreach (array(isset($cfg['aktionstoken']) ? $cfg['aktionstoken'] : '',
                   isset($z['passwort']) ? $z['passwort'] : '') as $g) {
        if (is_string($g) && strlen($g) >= 4) {
            $geheim[] = $g;
            $geheim[] = ak_e($g);
        }
    }
    $weg = function ($t) use ($geheim) {
        return $geheim ? str_replace($geheim, '***', (string) $t) : (string) $t;
    };
    $zeilen = array();
    foreach ((array) $trocken as $r) {
        if (is_array($r) && count($r) >= 2) {
            $zeilen[] = array((int) $r[0], $weg($r[1]));
        }
    }
    // X-2: die Eingaben eines beanstandeten Formulars, ebenso gesaeubert.
    if (is_array($eingaben) && isset($eingaben['werte']) && is_array($eingaben['werte'])) {
        $eingaben['werte'] = array_map($weg, $eingaben['werte']);
    } else {
        $eingaben = null;
    }
    return ak_json_schreiben($p['datadir'] . '/einmalmeldung.json', array(
        'zeit'      => time(),
        'meldungen' => array_map($weg, array_values((array) $meldungen)),
        'fehler'    => array_map($weg, array_values((array) $fehler)),
        'test'      => $weg($test),
        'trocken'   => $zeilen,
        'eingaben'  => $eingaben,
    ), 0600);
}

function ak_einmal_lesen()
{
    $f = ak_paths()['datadir'] . '/einmalmeldung.json';
    if (!is_file($f)) {
        return null;
    }
    $d = json_decode((string) @file_get_contents($f), true);
    @unlink($f);
    if (!is_array($d) || !isset($d['zeit']) || abs(time() - (int) $d['zeit']) > 120) {
        return null;
    }
    $liste = function ($x) {
        return is_array($x) ? array_values(array_map('strval', array_filter($x, 'is_scalar'))) : array();
    };
    $zeilen = array();
    foreach ((isset($d['trocken']) && is_array($d['trocken'])) ? $d['trocken'] : array() as $r) {
        if (is_array($r) && isset($r[0], $r[1])) {
            $zeilen[] = array((int) $r[0], (string) $r[1]);
        }
    }
    return array(
        'meldungen' => $liste(isset($d['meldungen']) ? $d['meldungen'] : null),
        'fehler'    => $liste(isset($d['fehler']) ? $d['fehler'] : null),
        'test'      => isset($d['test']) ? (string) $d['test'] : '',
        'trocken'   => $zeilen,
        'eingaben'  => (isset($d['eingaben']) && is_array($d['eingaben'])) ? $d['eingaben'] : null,
    );
}

/**
 * 0.9.49 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): Zeile im Reiter Test -
 * faellt das gespeicherte Themen-Praefix auf einen gemeinsamen Bereich unter haus/? Speichern und Zurueckspielen
 * weisen ein solches Praefix ab; ein schon gespeichertes bleibt in Betrieb und ist hier rot, grau bei ausgeschaltetem MQTT.
 * Dazu der Vergleich der Liste mit der, die der Dienst in seinen Zustand schreibt (haus_bereiche).
 * Liste und Pruefung aus dem gemeinsamen Modul haus_bereiche.php. Rueckgabe array(stand, html).
 */
function ak_pruef_praefix_haus($cfg)
{
    $p = (trim((string) $cfg['mqtt_topic'], '/') !== '' ? trim((string) $cfg['mqtt_topic'], '/') : 'ankersolix');
    $b = hb_bereich($p);
    if ($b !== '') {
        if (!(!empty($cfg['mqtt_ein']))) {
            return array(-1, sprintf(ak_t('HAUSBEREICH.A_AUS'), ak_e($p), ak_e($b)));
        }
        return array(0, sprintf(ak_t('HAUSBEREICH.A_NEIN'), ak_e($p), ak_e($b)));
    }
    $z = (is_array(ak_zustand()) && isset(ak_zustand()['haus_bereiche'])) ? ak_zustand()['haus_bereiche'] : null;
    if (!is_array($z)) {
        return array(-1, sprintf(ak_t('HAUSBEREICH.A_UNBEKANNT'), ak_e($p)));
    }
    if ($z !== hb_bereiche()) {
        return array(0, sprintf(ak_t('HAUSBEREICH.A_LISTE'), ak_e(implode(', ', hb_bereiche())),
            ak_e(implode(', ', array_map('strval', $z)))));
    }
    return array(1, sprintf(ak_t('HAUSBEREICH.A_JA'), ak_e($p)));
}

if (!function_exists('ak_meld_block')) {

/* ---------------- Statusmeldungen an SignalBot (0.9.49, gemeinsames Modul meldung.php) ----------------
 *
 * Auftrag des Hausherrn 23.11.2026, Entscheidungen 23.11.2026 ("haus/meldung (Empfehlung)", "Wie empfohlen"): dieselben
 * Anlaesse wie die Ansage, eigener Haken je Anlass, ab Werk aus; Sperre, Bremse und Versand im Modul. Die Erkennung legt
 * einen Anlass hin, wenn Ansage ODER Meldung ihn will (ak_ansage_anlass_an()); der Sender trennt die Wege wieder.
 */

/** Die ab-Werk-Haken der Ansage dieser Linie: so stehen auch die Haken der Meldung, solange der Block nie gespeichert ist. */
function ak_meld_haken_vorgabe()
{
    return array('ausfall' => 1, 'rueckfall' => 1);
}

/** Der wirksame Block 'meldung' fuer den Betrieb (ungueltig gespeichert gilt als aus und wird im Formular genannt). */
function ak_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    list($b) = meld_block(array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, ak_ansage_anlaesse(), ak_meld_haken_vorgabe());
    return $b;
}

/** Die Beanstandungen eines gespeicherten Blocks (leer = gueltig). */
function ak_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    list(, $f) = meld_block(array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, ak_ansage_anlaesse(), ak_meld_haken_vorgabe());
    return $f;
}

/** Der Kontext des Moduls: Datenordner (data/plugins/<ordner>, daraus der Absender) und Texte - wie bei der Ansage. */
function ak_meld_k()
{
    return ak_ansage_k();
}

/** Fuer die Ansage nur Eintraege, deren Ansage-Haken gesetzt ist; ein Eintrag ohne bekannten Anlass bleibt wie bisher. */
function ak_meld_nur_ansage(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    $anl = ak_ansage_anlaesse();
    $aus = array();
    foreach ($l as $e) {
        if (is_array($e) && array_key_exists(meld_anlass_von($e), $anl) && !ak_ansage_anlass_sprache(meld_anlass_von($e), $cfg)) { continue; }
        $aus[] = $e;
    }
    return $aus;
}

/** Die Eintraege an SignalBot melden. Protokoll: eine Zeile, wenn gesendet oder gescheitert (nie der Text). */
function ak_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = ak_ansage_cfg(); }
    $b = ak_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, ak_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        ak_ansage_zeile(meld_regel_kurz($a));
    }
    return $a;
}

/** Der Knopf "Testmeldung senden": array(angenommen, Satz). Geht an Haken, Sperre und Bremse vorbei. */
function ak_meld_test()
{
    $r = meld_testmeldung(ak_meld_k());
    ak_ansage_zeile('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}
}
