<?php
/**
 * Anker SOLIX - Bedienoberflaeche
 *
 * Reiter: Einstellungen | Schaubild | MQTT | Einbindung in Loxone | Test | Logdateien
 *
 * Diese Datei ist NUR Oberflaeche. Der Datenabruf laeuft im Dienst
 * (bin/ankersolix.py), der Miniserver spricht mit webfrontend/html/index.php.
 * Ein Plugin, das den Abruf hier erledigt, ist falsch gebaut - auch wenn es
 * funktioniert.
 *
 * Praefix 'ak_', weil LBWeb::lbheader() SDK-Globale setzt (unter anderem $cfg
 * aus der general.json als stdClass) und gleichnamige Plugin-Variablen
 * ueberschreiben wuerde.
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1, 'tts_ziel_loeschen' => 1,
    'tts_ziel_sprache' => 1, 'tts_ziel_wo' => 1));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

/* Bibliothek einbinden. Sie liegt unter webfrontend/html/, weil der
 * Miniserver-Endpunkt sie ebenfalls braucht - installiert unter
 * .../html/plugins/<ordner>/, im Archiv unter ../html/. */
$ak_gefunden = false;
foreach (array(
    // installiert: <home>/webfrontend/htmlauth/plugins/<ordner>  ->
    //              <home>/webfrontend/html/plugins/<ordner>
    dirname(dirname(__DIR__)) . '/html/plugins/' . basename(__DIR__) . '/ak_lib.php',
    dirname(dirname(dirname(__DIR__))) . '/html/plugins/' . basename(__DIR__) . '/ak_lib.php',
    // im Archiv: <plugin>/webfrontend/htmlauth -> <plugin>/webfrontend/html
    dirname(__DIR__) . '/html/ak_lib.php',
) as $ak_kandidat) {
    if (is_file($ak_kandidat)) {
        require_once $ak_kandidat;
        $ak_gefunden = true;
        break;
    }
}
if (!$ak_gefunden) {
    echo '<p><b>Fehler:</b> ak_lib.php wurde nicht gefunden. Bitte das Plugin neu installieren.</p>';
    exit;
}
require_once __DIR__ . '/ak_test.php';

$ak_p = ak_paths();
if ($ak_p['home'] !== '' && is_file($ak_p['home'] . '/libs/phplib/loxberry_system.php')) {
    require_once $ak_p['home'] . '/libs/phplib/loxberry_system.php';
    require_once $ak_p['home'] . '/libs/phplib/loxberry_web.php';
}

/* ---------------- Waehrend einer Aktualisierung: nur ein Hinweis ----------
 *
 * Das steht VOR jedem ak_config() und vor jedem Handler. Wer erst die
 * Konfiguration anlegt und dann sperrt, hat schon geschrieben: in der Luecke
 * ist config/plugins/<ordner>/ abgeraeumt, und ak_config(true) legt sie aus
 * der Zweitschrift neu an (Fall L3c).
 *
 * Gemessen (WSL, 18.09.2026, Pruefung-AnkerSolix-0.9.18): ohne diese Sperre
 * kostete ein Speichern in der Luecke das Anker-Kontopasswort (L4d), und der
 * Knopf "Dienst starten" liess den Dienst mit der leeren Zugangsdatei
 * anlaufen (L5b). Dieselbe Bauart wie Intercom 2.2.11.
 *
 * Der unangemeldete Endpunkt (webfrontend/html/index.php) sperrt bewusst
 * NICHT: er schreibt keine Einstellungen, und ein abgewiesener Schaltbefehl
 * des Miniservers ginge still verloren - ein Virtueller Ausgang wertet die
 * Antwort nicht aus. Er reiht ihn ein, und der Dienst arbeitet ihn nach der
 * Installation ab (Fall L6).
 */
if (ak_upgrade_laeuft()) {
    $ak_rahmen = class_exists('LBWeb', false);
    if ($ak_rahmen) {
        // K7 (seit 0.9.32): die eigene Wikiseite statt der Startseite des Wikis.
        require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
        LBWeb::lbheader(plugin_kopftitel('Anker SOLIX', __DIR__), 'https://wiki.loxberry.de/plugins/ankersolix/start', 'help.html');
    }
    echo '<div style="max-width:980px;margin:0 auto;'
       . 'font-family:-apple-system,Segoe UI,Roboto,sans-serif;color:#333">' . "\n"
       . '<h2 style="color:#6dac20">Anker SOLIX</h2>' . "\n"
       . '<div style="border-radius:8px;padding:10px 14px;margin:12px 0;'
       . 'background:#fdf3e3;border:1px solid #e0620d"><b>'
       . ak_e(ak_t('HINWEIS.UPGRADE_LAEUFT')) . '</b> '
       . ak_e(ak_t('HINWEIS.UPGRADE_NICHT_GESPEICHERT'))
       . '</div>' . "\n" . '</div>' . "\n";
    if ($ak_rahmen) {
        LBWeb::lbfooter();
    }
    exit;
}

/* ---------------- Die Reiterliste steht genau einmal ----------------
 *
 * Aus diesem Feld entsteht der Pruefausdruck fuer 'activetab'. Die Leiste
 * weiter unten und die Bereiche stehen AUSGESCHRIEBEN da - eine Schleife
 * waere hier falsch: hausstandard_pruefen.py sucht data-ziel="tab-…" als
 * Literal, faende bei einer Schleife null Reiter und setzte die Spalte auf
 * "-", also "trifft nicht zu". Ein Strich sammelt sich beim Ueberfliegen wie
 * ein Haken ein. Dass die drei Stellen zusammenpassen, misst der Reiter Test
 * (ak_kongruenz) nach. */
$ak_reiter = array(
    'settings' => 'REITER.EINSTELLUNGEN',
    'schaubild' => 'SCHAUBILD.REITER',
    'mqtt'     => null,                    // Eigenname, nicht uebersetzt
    'loxone'   => 'REITER.LOXONE',
    'test'     => 'REITER.TEST',
    'log'      => 'REITER.LOG',
);
$ak_muster = '/^tab-(' . implode('|', array_map(function ($k) {
    return preg_quote($k, '/');
}, array_keys($ak_reiter))) . ')$/';

$ak_tab = 'tab-settings';
if (isset($_POST['activetab']) && preg_match($ak_muster, (string) $_POST['activetab'])) {
    $ak_tab = (string) $_POST['activetab'];
} elseif (isset($_GET['form']) && preg_match($ak_muster, 'tab-' . (string) $_GET['form'])) {
    $ak_tab = 'tab-' . (string) $_GET['form'];
}

/* E2 (seit 0.9.32, Form Docker D22 / Beschattung B1): die Selbstpruefung samt HTTP-Selbstabfrage (bis 3 s) laeuft
 * nur, wenn der Reiter Test AUSDRUECKLICH angefordert ist (GET index.php?form=test - auch die Umleitung nach einem
 * POST aus dem Reiter) - nicht bei jedem Seitenaufruf (Regeln/04 :397). Das Reiter-JS laedt den Reiter Test
 * deshalb neu, statt ihn nur einzublenden. */
$ak_test_offen = (isset($_GET['form']) && $_GET['form'] === 'test'
                  && (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET') !== 'POST');

$ak_meldungen = array();   // Erfolgsmeldungen
$ak_fehler = array();      // Beanstandungen - gesammelt, nicht ueberschrieben
$ak_testausgabe = '';
$ak_trockenlauf = array();
// X-2 (Verbesserungsbau 30.09.2026): welches Formular, welche Felder
// beanstandet wurden - daraus reisen die Eingaben mit der Einmalmeldung.
$ak_eingaben_form = '';
$ak_beanstandet = array();
$ak_post = (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') === 'POST';
// Jeder POST endet mit 303, auch einer mit ungueltigem Formmerkmal (B11).
$ak_post_roh = $ak_post;

/* ---------------- Merkmal gegen fremde Absender ----------------
 *
 * EINE zentrale Pruefung, bevor irgendein Handler laeuft - einen einzelnen
 * Handler kann man vergessen. Der angemeldete Bereich ist durch die Anmeldung
 * des LoxBerry geschuetzt; gegen eine fremde Seite schuetzt das nicht, denn
 * der Browser schickt die hinterlegten Zugangsdaten bei einer Anfrage von
 * aussen mit. Ein untergeschobenes Formular koennte sonst "Neues Token
 * erzeugen" ausloesen - danach beantwortet der Endpunkt jeden Virtuellen
 * Ausgang mit 403, und ein Virtueller Ausgang wertet die Antwort nicht aus:
 * der Ausfall bliebe still.
 *
 * Faellt die Pruefung durch, wird der POST zurueckgenommen UND gemeldet. Ein
 * Formular, das wortlos nichts tut, schickt den Anwender auf die Suche nach
 * einem Fehler, den es nicht gibt. */
ak_zugang_heilen();
$ak_cfg = ak_config(true);
$ak_token = ak_token();
$ak_cfg['aktionstoken'] = $ak_token;
$ak_formtoken = ak_formtoken($ak_cfg);
if ($ak_post && !ak_formtoken_gueltig($ak_cfg, isset($_POST['formtoken']) ? (string) $_POST['formtoken'] : '')) {
    $ak_fehler[] = ak_t('ALLG.FORMTOKEN');
    $ak_post = false;
}

$ak_bild = require __DIR__ . '/schaubild_linie.php';
$ak_bild_felder = '<input data-role="none" type="hidden" name="formtoken" value="' . ak_e($ak_formtoken) . '"><input data-role="none" type="hidden" name="activetab" value="tab-schaubild">';
if (!$ak_post_roh) { schaubild_abruf($ak_bild, $ak_bild_felder); }
if ($ak_post && isset($_POST['action']) && $_POST['action'] === 'schaubild') {
    list($ak_bild_ok, $ak_bild_satz) = schaubild_absenden($ak_bild, $_POST);
    if ($ak_bild_ok) { $ak_meldungen[] = ak_e($ak_bild_satz); } else { $ak_fehler[] = ak_e($ak_bild_satz); }
    $ak_tab = 'tab-schaubild';
}

/* Die Einmalmeldung der vorigen Anfrage - NUR beim GET (B11, Befund
 * Oberflaeche 1/2). Beim POST ist $ak_fehler der Sammler der
 * Eingabepruefung; eine alte Beanstandung verhinderte dort das Speichern. */
if (!$ak_post_roh) {
    $ak_einmal = ak_einmal_lesen();
    if ($ak_einmal) {
        $ak_meldungen = $ak_einmal['meldungen'];
        $ak_fehler = array_merge($ak_fehler, $ak_einmal['fehler']);
        $ak_testausgabe = $ak_einmal['test'];
        $ak_trockenlauf = $ak_einmal['trocken'];
        // X-2: nach einer Beanstandung die eingetippten Werte zeigen.
        if (is_array($ak_einmal['eingaben'])) {
            ak_eingaben_setzen($ak_einmal['eingaben']);
            if (ak_eingaben_aktiv() !== '') {
                $ak_meldungen[] = ak_t('EINST.EINGABEN_ZURUECK');
            }
        }
    }
}

/* ==================================================================
 * DIE HANDLER STEHEN VOR lbheader() - DAS IST BAUVORSCHRIFT
 * ==================================================================
 *
 * Stand der Kopf davor, war er beim Aufruf von header() schon
 * geschrieben - "Cannot modify header information", und der Knopf
 * "Einstellungen sichern" lieferte eine Seite mit angehaengtem JSON
 * statt einer Datei.
 *
 * Am PHP-CLI ist das unsichtbar: header() ist dort wirkungslos und
 * headers_sent() immer falsch. Und wer OHNE gueltiges Formularmerkmal
 * misst, wird vom Wachposten abgewiesen, bevor der Handler anlaeuft.
 * Beides hat den Fehler lange verdeckt.
 *
 * Reihenfolge: Bibliothek, Konfiguration, Wachposten, Reiterwahl,
 * ALLE Handler samt Downloads, dann erst lbheader(), dann HTML.
 * ================================================================== */
/* ---------------- Vorlage herunterladen ---------------- */
if ($ak_post && isset($_POST['vorlage'])) {
    $ak_art = (string) $_POST['vorlage'];
    $ak_nr = isset($_POST['vorlage_nr']) && preg_match('/^[0-9]{1,2}\z/', (string) $_POST['vorlage_nr'])
        ? (int) $_POST['vorlage_nr'] : 1;
    $ak_vsn = isset($_POST['vorlage_sn']) ? preg_replace('/[^A-Za-z0-9]/', '', (string) $_POST['vorlage_sn']) : '';
    $ak_datei = null;
    if ($ak_art === 'ausgang') {
        $ak_datei = ak_vo_vorlage($ak_nr);
    } elseif ($ak_art === 'mqtt') {
        // Seit 0.9.32 (E-E2): die Brueckenvorlage VQ_ankersolix_steuern.xml - ohne Token.
        $ak_datei = ak_vo_vorlage_mqtt($ak_nr);
    } elseif ($ak_art === 'alles') {
        $ak_datei = ak_vorlagen_paket();
        if ($ak_datei === null) {
            $ak_fehler[] = ak_t('LOX.KEIN_ZIP');
            $ak_tab = 'tab-loxone';
        }
    } elseif (in_array($ak_art, array('status', 'energie', 'geraet'), true)) {
        $ak_datei = ak_vorlage($ak_art, $ak_nr, $ak_vsn);
    }
    if ($ak_datei !== null) {
        list($ak_name, $ak_inhalt) = $ak_datei;
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: ' . ($ak_art === 'alles' ? 'application/zip' : 'application/xml') . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $ak_name . '"');
        echo $ak_inhalt;
        exit;
    }
}

/* ---------------- Einstellungen speichern ---------------- */
if ($ak_post && isset($_POST['speichern'])) {
    $ak_cfg = ak_config(true);

    /* Nr. 19 (B-Nachzug 01.10.2026): nichts still entfernen. Bis 0.9.24
     * wurden Steuer- und Anfuehrungszeichen herausgeschnitten und das
     * Ergebnis gespeichert (D"E -> DE). Jetzt nur Leerraum am Rand und
     * Grossschreibung (Darstellung); ein Feld statt Text ist kein Land. */
    $ak_land = (isset($_POST['land']) && is_string($_POST['land'])) ? strtoupper(trim($_POST['land'])) : '';
    if (!preg_match('/^[A-Z]{2}\z/', $ak_land)) {
        $ak_fehler[] = ak_t('EINST.FEHLER_LAND');
        $ak_beanstandet[] = 'land';
    } else {
        $ak_cfg['land'] = $ak_land;
    }

    // Die Grenzen stehen EINMAL in ak_zahlgrenzen(); das Zurueckspielen
    // prueft gegen dieselbe Tabelle (B9).
    foreach (ak_zahlgrenzen() as $ak_feld => $ak_grenzen) {
        $ak_wert = isset($_POST[$ak_feld]) ? trim((string) $_POST[$ak_feld]) : '';
        if (!preg_match('/^[0-9]+\z/', $ak_wert)) {
            $ak_fehler[] = sprintf(ak_t('EINST.FEHLER_ZAHL'), ak_t('EINST.L_' . strtoupper($ak_feld)));
            $ak_beanstandet[] = $ak_feld;
            continue;
        }
        $ak_zahl = (int) $ak_wert;
        if ($ak_zahl < $ak_grenzen[0] || $ak_zahl > $ak_grenzen[1]) {
            $ak_fehler[] = sprintf(ak_t('EINST.FEHLER_BEREICH'),
                ak_t('EINST.L_' . strtoupper($ak_feld)), $ak_grenzen[0], $ak_grenzen[1]);
            $ak_beanstandet[] = $ak_feld;
            continue;
        }
        $ak_cfg[$ak_feld] = $ak_zahl;
    }
    if (isset($ak_cfg['hauslast_min'], $ak_cfg['hauslast_max'])
        && $ak_cfg['hauslast_min'] > $ak_cfg['hauslast_max']) {
        $ak_fehler[] = ak_t('EINST.FEHLER_HAUSLAST_TAUSCH');
        $ak_beanstandet[] = 'hauslast_min';
        $ak_beanstandet[] = 'hauslast_max';
    }

    foreach (array('steuerung_ein', 'zaehler_ein', 'melden_ein',
                   'ohne_details', 'ohne_energie', 'ohne_prognose',
                   // Schreiber-Wache (Energie-1 C1)
                   'wache_ein', 'wache_lb_melden', 'wache_sperren_ein',
                   // Strompreis-Anzeige (V2b, seit 0.9.32)
                   'strompreis_ein') as $ak_haken) {
        $ak_cfg[$ak_haken] = isset($_POST[$ak_haken]) ? 1 : 0;
    }

    $ak_rm = isset($_POST['rueckfall_modus']) ? (string) $_POST['rueckfall_modus'] : '';
    if (!array_key_exists($ak_rm, ak_modi())) {
        $ak_fehler[] = ak_t('EINST.FEHLER_RUECKFALL_MODUS');
        $ak_beanstandet[] = 'rueckfall_modus';
    } else {
        $ak_cfg['rueckfall_modus'] = $ak_rm;
    }

    /* Schreiber-Wache (Energie-1 C1, Entscheidung Nr. 25). Das Fenster laeuft oben
     * mit den Zahlen (ak_zahlgrenzen), die drei Haken mit den Haken. Die Liste der
     * erlaubten Schreiber: abgewiesen statt zurechtgebogen (Nr. 16/19) - nichts
     * wird gespeichert, das Feld ist markiert, die Eingabe kommt zurueck (X-2). Still
     * bleibt nur Leerraum am Rand. Dieselbe Pruefung wie beim Zurueckspielen
     * (ak_wache_liste_mangel, ak_wache_kreuz). */
    $ak_wer_roh = isset($_POST['wache_erlaubt']) ? $_POST['wache_erlaubt'] : '';
    $ak_wer = is_string($ak_wer_roh) ? trim($ak_wer_roh) : '';
    $ak_wef = ak_wache_liste_mangel(is_string($ak_wer_roh) ? $ak_wer : $ak_wer_roh);
    if (is_string($ak_wer_roh) && strlen($ak_wer) > 512) {
        $ak_fehler[] = ak_t('EINST.FEHLER_WACHE_LANG');
        $ak_beanstandet[] = 'wache_erlaubt';
    } elseif ($ak_wef !== '') {
        list(, $ak_wteile) = is_string($ak_wer_roh) ? ak_wache_liste($ak_wer) : array(array(), array());
        $ak_fehler[] = sprintf(ak_t('EINST.FEHLER_WACHE_LISTE'),
            ak_e(implode(', ', array_slice($ak_wteile ? $ak_wteile : array('?'), 0, 4))));
        $ak_beanstandet[] = 'wache_erlaubt';
    } elseif (ak_wache_kreuz(array('wache_sperren_ein' => $ak_cfg['wache_sperren_ein'], 'wache_erlaubt' => $ak_wer))) {
        $ak_fehler[] = ak_t('EINST.FEHLER_WACHE_LEER');
        $ak_beanstandet[] = 'wache_sperren_ein';
        $ak_beanstandet[] = 'wache_erlaubt';
    } else {
        $ak_cfg['wache_erlaubt'] = $ak_wer;
    }

    /* Grenzen je Anlage. Ein gemeinsames Maximum fuer eine Solarbank E1600
     * und eine Solarbank 3 ist entweder zu klein oder zu gross. Ein leeres
     * Feld heisst "es gilt der allgemeine Wert" - nicht "0". */
    $ak_gr = array();
    /* K3/K14 (seit 0.9.32): nur Text (ein Feld statt Text wird beanstandet, nie zu "Array"), je Wert die
     * Grenzen der Hauslast aus ak_zahlgrenzen() (0..5000, bis 0.9.31 bis 9999), und min nicht ueber max gegen
     * den GELTENDEN Wert - ein leeres Feld gilt mit der allgemeinen Grenze (min 3000 bei allgemein max 1600
     * sperrte bis 0.9.31 jede Hauslast der Anlage). Dieselbe Regel beim Zurueckspielen und im Dienst. */
    $ak_zg = ak_zahlgrenzen();
    foreach (ak_anlagen() as $ak_nr => $ak_an) {
        $ak_r1 = isset($_POST['gmin_' . $ak_nr]) ? $_POST['gmin_' . $ak_nr] : '';
        $ak_r2 = isset($_POST['gmax_' . $ak_nr]) ? $_POST['gmax_' . $ak_nr] : '';
        $ak_e1 = is_string($ak_r1) ? trim($ak_r1) : '?';
        $ak_e2 = is_string($ak_r2) ? trim($ak_r2) : '?';
        foreach (array('gmin_' => $ak_e1, 'gmax_' => $ak_e2) as $ak_gname => $ak_v) {
            if ($ak_v !== '' && (!preg_match('/^[0-9]{1,4}\z/', $ak_v) || (int) $ak_v < $ak_zg['hauslast_min'][0]
                                 || (int) $ak_v > $ak_zg['hauslast_max'][1])) {
                $ak_fehler[] = sprintf(ak_t('EINST.FEHLER_GRENZE_ANLAGE'), $ak_nr);
                $ak_beanstandet[] = $ak_gname . $ak_nr;
            }
        }
        $ak_glo = $ak_e1 !== '' ? (int) $ak_e1 : (int) $ak_cfg['hauslast_min'];
        $ak_ghi = $ak_e2 !== '' ? (int) $ak_e2 : (int) $ak_cfg['hauslast_max'];
        if (($ak_e1 !== '' || $ak_e2 !== '') && $ak_glo > $ak_ghi) {
            $ak_fehler[] = sprintf(ak_t('EINST.FEHLER_GRENZE_TAUSCH'), $ak_nr);
            $ak_beanstandet[] = 'gmin_' . $ak_nr;
            $ak_beanstandet[] = 'gmax_' . $ak_nr;
        }
        if ($ak_e1 !== '' || $ak_e2 !== '') {
            $ak_gr[(string) $ak_nr] = array('min' => $ak_e1, 'max' => $ak_e2);
        }
    }
    $ak_cfg['anlagen_grenzen'] = $ak_gr;

    /* mqtt_ein, mqtt_topic und mqtt_nur_aenderung werden hier bewusst NICHT
     * angefasst: sie wohnen im Reiter MQTT und haben dort ein eigenes
     * Formular. $ak_cfg kommt aus ak_config(), die Werte ueberleben also
     * unveraendert. Stuende hier weiter "isset($_POST['mqtt_ein']) ? 1 : 0",
     * wuerde jedes Speichern der Einstellungen MQTT stillschweigend
     * abschalten - genau diese Falle kostete am 13.08.2026 drei Plugins ihr
     * Aktionstoken. */

    /* Zugangsdaten: eigene Datei mit Rechten 0600. Ein leer zurueckgegebenes
     * Passwortfeld loescht nichts - sonst stuende irgendwann ein leeres
     * Passwort in der Datei, ohne dass es jemand merkt. */
    /* Nr. 19 (B-Nachzug 01.10.2026): bis 0.9.24 schnitt hier ein
     * preg_replace Steuer- und Anfuehrungszeichen heraus und speicherte das
     * Ergebnis - aus o'brien@example.org wurde still obrien@example.org,
     * also ein anderes Konto. Jetzt nur Leerraum am Rand; geprueft wird wie
     * beim Zurueckspielen (filter_var). Ein Feld statt Text wird beanstandet
     * und nie zu "Array" oder zu einer leeren (geloeschten) Adresse. */
    $ak_email_roh = isset($_POST['email']) ? $_POST['email'] : '';
    $ak_email = is_string($ak_email_roh) ? trim($ak_email_roh) : '';
    /* Ebenso das Passwort: bis 0.9.24 wurde passwort[]=x per (string) zum
     * Passwort "Array" und gespeichert. Ein Feld statt Text wird beanstandet;
     * leer bleibt "unveraendert" (Geheimnisfeld). */
    if (isset($_POST['passwort']) && !is_string($_POST['passwort'])) {
        $ak_fehler[] = ak_t('EINST.L_PASSWORT') . ': ' . ak_t('EINST.SICH_TEXT');
        $ak_beanstandet[] = 'passwort';
    }
    $ak_pw = (isset($_POST['passwort']) && is_string($_POST['passwort'])) ? $_POST['passwort'] : '';
    if (!is_string($ak_email_roh)
        || ($ak_email !== '' && !filter_var($ak_email, FILTER_VALIDATE_EMAIL))) {
        $ak_fehler[] = ak_t('EINST.FEHLER_EMAIL');
        $ak_beanstandet[] = 'email';
    }
    // Geprueft wird, was NACH dem Speichern stuende - geschrieben wird erst
    // unten: ein leeres Passwortfeld laesst das gespeicherte stehen.
    $ak_zg = ak_zugang();
    $ak_pw_laenge = $ak_pw !== '' ? strlen($ak_pw) : (int) $ak_zg['laenge'];
    if ($ak_pw_laenge > 0 && $ak_email === '') {
        $ak_fehler[] = ak_t('EINST.WARN_PW_OHNE_KONTO');
        $ak_beanstandet[] = 'email';
    }

    /* Reihenfolge (Befund Oberflaeche 6): alles pruefen, dann Zugang, dann
     * Konfiguration. Bis 0.9.21 wurde zugang.json schon geschrieben, wenn
     * danach eine andere Beanstandung das Speichern verhinderte. */
    if (!$ak_fehler) {
        if (!ak_zugang_speichern($ak_email, $ak_pw)) {
            $ak_fehler[] = ak_t('EINST.FEHLER_ZUGANG_SPEICHERN');
        } elseif (ak_config_speichern($ak_cfg)) {
            $ak_meldungen[] = ak_t('EINST.GESPEICHERT');
        } else {
            $ak_fehler[] = sprintf(ak_t('EINST.FEHLER_SPEICHERN'), $ak_p['config']);
        }
    }
    if ($ak_beanstandet) {
        $ak_eingaben_form = 'settings';
    }
    $ak_tab = 'tab-settings';
}

/* ---------------- MQTT (eigener Reiter, eigenes Formular) ----------------
 *
 * Eigenes Formular UND eigener Handler gehoeren zusammen. Wuerden beide
 * Formulare denselben Handler ausloesen, setzte dieser die Haken des jeweils
 * nicht abgeschickten Formulars per isset() auf 0 - der Benutzer verliert
 * Werte, die er nie gesehen hat. Der Handler laedt darum den Bestand und
 * ruehrt ausschliesslich die MQTT-Werte an. */
if ($ak_post && isset($_POST['save_mqtt'])) {
    $ak_cfg = ak_config(true);
    // K22 (seit 0.9.32): der Stand VOR dem Speichern - fuer das Abraeumen bei "MQTT aus" oder Praefixwechsel.
    $ak_mqtt_vorher = array((int) !empty($ak_cfg['mqtt_ein']), (string) $ak_cfg['mqtt_topic']);
    $ak_cfg['mqtt_ein'] = isset($_POST['mqtt_ein']) ? 1 : 0;
    $ak_cfg['mqtt_nur_aenderung'] = isset($_POST['mqtt_nur_aenderung']) ? 1 : 0;
    // V1 (seit 0.9.32): Befehle ueber die Befehlsbruecke annehmen.
    $ak_cfg['befehle_mqtt_ein'] = isset($_POST['befehle_mqtt_ein']) ? 1 : 0;
    // Ungueltig wird abgewiesen, nicht still gesaeubert (Befund MQTT M6);
    // dieselbe Pruefung gilt beim Zurueckspielen und im Dienst.
    $ak_topic = isset($_POST['mqtt_topic']) && is_string($_POST['mqtt_topic'])
        ? trim($_POST['mqtt_topic']) : '';
    if (!ak_topic_gueltig($ak_topic)) {
        $ak_fehler[] = ak_t('EINST.FEHLER_TOPIC');
        $ak_eingaben_form = 'mqtt';
        $ak_beanstandet[] = 'mqtt_topic';
    } elseif (hb_bereich($ak_topic) !== '' && $ak_topic !== (string) $ak_cfg['mqtt_topic']) {   // nur NEUE Eingaben: ein schon gespeichertes Praefix sperrt das Speichern
        // des Reiters nicht (Regeln/07; Bauart Einspeisebremse 0.9.25)
        /* 0.9.49 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): kein Praefix auf einem
         * gemeinsamen Bereich unter haus/ - nur hier und beim Zurueckspielen, nicht in der Pruefung beim Lesen der
         * Konfiguration: ein schon gespeichertes bleibt in Betrieb, der Reiter Test meldet es. */
        $ak_fehler[] = sprintf(ak_t('HAUSBEREICH.FEHLER'), ak_e($ak_topic), ak_e(hb_bereich($ak_topic)));
        $ak_eingaben_form = 'mqtt';
        $ak_beanstandet[] = 'mqtt_topic';
    } else {
        $ak_cfg['mqtt_topic'] = $ak_topic;
    }
    if (!$ak_fehler) {
        if (ak_config_speichern($ak_cfg)) {
            $ak_meldungen[] = ak_t('EINST.GESPEICHERT');
            list($ak_mn, $ak_mf) = ak_nach_mqtt_speichern($ak_mqtt_vorher, $ak_cfg);
            $ak_meldungen = array_merge($ak_meldungen, $ak_mn);
            $ak_fehler = array_merge($ak_fehler, $ak_mf);
        } else {
            $ak_fehler[] = sprintf(ak_t('EINST.FEHLER_SPEICHERN'), $ak_p['config']);
        }
    }
    $ak_tab = 'tab-mqtt';
}

/* ---------------- HTTP-Lesezweig fuer Loxone (seit 0.9.32, E-E21) ----------------
 * Eigenes Formular im Reiter Einbindung, Abschnitt "Bestehende Anlagen". Der Handler laedt den Bestand und
 * ruehrt nur endpunkt_ein an. */
if ($ak_post && isset($_POST['save_endpunkt'])) {
    $ak_cfg = ak_config(true);
    $ak_cfg['endpunkt_ein'] = isset($_POST['endpunkt_ein']) ? 1 : 0;
    if (ak_config_speichern($ak_cfg)) {
        $ak_meldungen[] = ak_t('EINST.GESPEICHERT');
    } else {
        $ak_fehler[] = sprintf(ak_t('EINST.FEHLER_SPEICHERN'), $ak_p['config']);
    }
    $ak_tab = 'tab-loxone';
}

/* ---------------- Dienst starten, anhalten, neu starten ---------------- */
/* 0.9.35: Sprachansagen, eigenes Formular. Die Testansage spricht immer. */
/* 0.9.49: Testmeldung an SignalBot (Knopf unter den Sprachansagen) - wie die Testansage darunter. */
if ($ak_post && isset($_POST['meld_test'])) {
    list($ak_at, $ak_ag) = ak_meld_test();
    if ($ak_at) { $ak_meldungen[] = ak_e(ak_t('SIGNALMELDUNG.T_OK')); } else { $ak_fehler[] = ak_e($ak_ag); }
    $ak_tab = 'tab-settings';
}
if ($ak_post && isset($_POST['ansage_test'])) {
    list($ak_at, $ak_ag) = ak_ansage_test();
    if ($ak_at) { $ak_meldungen[] = ak_e(ak_t('ANSAGEPLUGIN.M_TEST_OK')); } else { $ak_fehler[] = ak_e(ak_t('ANSAGEPLUGIN.M_TEST_FEHL') . ' ' . $ak_ag); }
    $ak_tab = 'tab-settings';
}
if ($ak_post && isset($_POST['ansage_speichern'])) {
    list($ak_ao, $ak_af, $ak_ah) = ak_ansage_post($_POST);
    if ($ak_af) { foreach ($ak_af as $ak_ax) { $ak_fehler[] = ak_e($ak_ax); } }
    elseif ($ak_ao) { $ak_meldungen[] = ak_e(trim(ak_t('ANSAGEPLUGIN.M_OK') . ' ' . implode(' ', $ak_ah))); }
    else { $ak_fehler[] = ak_e(ak_t('ANSAGEPLUGIN.M_FEHL')); }
    $ak_tab = 'tab-settings';
}
if ($ak_post && isset($_POST['dienst'])) {
    $ak_befehl = (string) $_POST['dienst'];
    list($ak_ok, $ak_ausgabe) = ak_dienst($ak_befehl);
    if ($ak_ok) {
        $ak_meldungen[] = ak_t('EINST.DIENST_' . strtoupper($ak_befehl)) . ' ' . ak_e($ak_ausgabe);
    } else {
        $ak_fehler[] = nl2br(ak_e($ak_ausgabe));
    }
    $ak_tab = 'tab-settings';
}

/* ---------------- Neues Token ---------------- */
if ($ak_post && isset($_POST['token_neu'])) {
    $ak_cfg = ak_config(true);
    $ak_cfg['aktionstoken'] = ak_token_erzeugen();
    if (ak_config_speichern($ak_cfg)) {
        $ak_meldungen[] = ak_t('LOX.TOKEN_NEU');
    } else {
        $ak_fehler[] = sprintf(ak_t('EINST.FEHLER_SPEICHERN'), $ak_p['config']);
    }
    $ak_tab = 'tab-loxone';
}

/* ---------------- Log leeren ---------------- */
/* K4 (seit 0.9.32, Regeln/04 :289): nur mit dem Bestaetigungshaekchen, sonst geschieht nichts; der
 * Rueckgabewert wird geprueft (bis 0.9.31 hiess es immer "geleert"), und ankersolix_start.log wird mitgeleert. */
if ($ak_post && isset($_POST['log_leeren'])) {
    if (empty($_POST['log_bestaetigt'])) {
        $ak_fehler[] = ak_t('LOG.NICHT_BESTAETIGT');
    } else {
        @mkdir(dirname($ak_p['log']), 0775, true);
        $ak_lok = @file_put_contents($ak_p['log'], '[' . date('Y-m-d H:i:s') . '] ' . ak_t('LOG.GELEERT') . "\n") !== false;
        $ak_sok = !is_file($ak_p['startlog']) || @file_put_contents($ak_p['startlog'], '') !== false;
        if ($ak_lok && $ak_sok) {
            $ak_meldungen[] = ak_t('LOG.GELEERT_BEIDE');
        } else {
            $ak_fehler[] = ak_t('LOG.NICHT_GELEERT');
        }
    }
    $ak_tab = 'tab-log';
}

/* ---------------- Aktionen des Reiters Test ---------------- */
if ($ak_post && isset($_POST['trockenlauf'])) {
    list($ak_ta, $ak_trockenlauf) = ak_trockenlauf_aktion();
    $ak_tab = 'tab-test';
}
if ($ak_post && isset($_POST['test'])) {
    $ak_tfeld = '';
    list($ak_stand, $ak_text) = ak_test_aktion((string) $_POST['test'], $ak_tfeld);
    if ($ak_tfeld !== '') {
        $ak_eingaben_form = 'test';
        $ak_beanstandet[] = $ak_tfeld;
    }
    if ($ak_stand === 1) {
        $ak_meldungen[] = ak_e($ak_text);
    } else {
        // 0 = abgelehnt, 2 = eingereiht ohne Antwort. Beides ist KEIN Erfolg,
        // und ein Erfolg, den niemand geprueft hat, wird nie gemeldet.
        $ak_fehler[] = ak_e($ak_text);
    }
    $ak_tab = 'tab-test';
}
if ($ak_post && isset($_POST['selbsttest'])) {
    $ak_testausgabe = ak_selbsttest();
    $ak_tab = 'tab-test';
}

/* ---------------- Laden ---------------- */
$ak_cfg = ak_config(true);
$ak_token = ak_token();
$ak_cfg['aktionstoken'] = $ak_token;
$ak_formtoken = ak_formtoken($ak_cfg);
$ak_bild_felder = '<input data-role="none" type="hidden" name="formtoken" value="' . ak_e($ak_formtoken) . '"><input data-role="none" type="hidden" name="activetab" value="tab-schaubild">';
$ak_zg = ak_zugang();
$ak_anlagen = ak_anlagen();
$ak_geraete = ak_geraete();
$ak_zustand = ak_zustand();
$ak_alter = ak_alter();
$ak_pid = ak_dienst_pid();
$ak_mqtt = ak_mqtt_zustand();
$ak_host = ak_host();
$ak_basis = 'http://' . $ak_host . '/plugins/' . $ak_p['plugin'] . '/index.php';
list($ak_wn, $ak_wz) = ak_waechter_stand();
// Seit 0.9.32 (E-E8): EINE Namenstabelle fuer Reiter MQTT, Einbindung und Bausteinliste.
$ak_nt = ak_mqtt_namenstabelle($ak_cfg);

/* Welcher Verlaufstag wird gezeigt? Bis 0.9.6 gab es keine Auswahl - der
 * Dienst hielt bis zu 90 Tage vor, sichtbar war immer nur heute. */
$ak_vtag = isset($_GET['tag']) && preg_match('/^[0-9]{8}\z/', (string) $_GET['tag'])
    ? (string) $_GET['tag'] : date('Ymd');

// Protokoll rueckwaerts lesen, nicht die ganze Datei einlesen.
$ak_logzeilen = ak_log_ende($ak_p['log'], 400);
$ak_startlog = ak_log_ende($ak_p['startlog'], 40);

$ak_rahmen = class_exists('LBWeb', false);

/* ---------------- Einstellungen sichern ----------------
 *
 * Ausgegeben wird die VOLLE Konfiguration - samt Aktionstoken. Ohne ihn
 * stuenden nach dem Zurueckspielen alle Felder richtig, und das Plugin
 * kaeme trotzdem nicht an die Anlage; die Datei waere wertlos. Damit
 * traegt sie ein Geheimnis, und der Hinweis am Knopf sagt das. */
if ($ak_post && isset($_POST['ak_sichern'])) {
    /* 0.9.42: Kopf (_hinweis, _plugin, _fassung, _stand), Einstellungen und den Block "zugang" aus
     * zugang.json baut das gemeinsame Sicherungsmodul (ak_sicherung_daten() -> sicherung_bauen()).
     * X-3 (Verbesserungsbau 30.09.2026): bestuende ein gespeicherter Wert das eigene Zurueckspielen
     * nicht, sagt es der Kopf _warnung - mit den NAMEN, nie den Werten. Geliefert wird trotzdem,
     * vollstaendig. */
    $ak_js = sicherung_json(ak_sicherung_daten());
    if ($ak_js !== '') {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="ankersolix_einstellungen_'
               . date('Ymd_His') . '.json"');
        echo $ak_js;
        exit;
    }
    $ak_fehler[] = ak_t('EINST.SICH_SCHREIBFEHLER');
}

/* ---------------- Einstellungen zurueckspielen ----------------
 *
 * 0.9.42: den Eingang prueft das gemeinsame Sicherungsmodul (sicherung_eingang(), Modul 1.1.0,
 * Entscheidung des Hausherrn 12.11.2026) - in jeder Linie gleich: zuerst der Haken zurueck_ok (ohne
 * ihn wird nichts gelesen und nichts geaendert), dann is_uploaded_file() (sonst liesse sich jede
 * Datei des Servers unterschieben) und die Groessengrenze des Moduls; erst danach wird die Datei
 * gelesen. */
if ($ak_post && isset($_POST['ak_zurueck'])) {
    list($ak_roh, $ak_ab) = sicherung_eingang(ak_sicherung_beschreibung(), $_POST, $_FILES, 'ak_sicherung');
    if ($ak_ab !== null) {
        $ak_sm = sicherung_meldungen(ak_sicherung_beschreibung(), $ak_ab);
        foreach ($ak_sm['fehler'] as $ak_x) { $ak_fehler[] = $ak_x; }
    } else {
        /* 0.9.42: das gemeinsame Sicherungsmodul (sicherung_zurueckspielen(), Beschreibung
         * ak_sicherung_beschreibung()) liest, prueft, verwirft Unbekanntes mit Namen, laesst leere
         * Werte den bisherigen stehen und aendert bei einer Beanstandung GAR NICHTS (alle
         * Beanstandungen, nicht nur die erste). */
        // K22/V1 (seit 0.9.32): der MQTT-Stand vor dem Zurueckspielen - wie beim Speichern im Reiter MQTT.
        $ak_vor = ak_config(false);
        $ak_mqtt_vorher = array((int) !empty($ak_vor['mqtt_ein']), (string) $ak_vor['mqtt_topic']);
        $ak_zugang_vorher = ak_sicherung_zugang_jetzt();
        $ak_b = ak_sicherung_beschreibung();
        $ak_b['speichern'] = function ($neu, $jetzt, $r) use (&$ak_fehler) {
            /* Erst der Zugang, dann die Konfiguration: scheitert der Zugang, bleibt auch die
             * Konfiguration unveraendert. Ein Feld, das die Datei nicht traegt, bleibt (null). */
            $zg = isset($r['teile']['zugang']) && is_array($r['teile']['zugang']) ? $r['teile']['zugang'] : null;
            if ($zg !== null && !ak_zugang_speichern($zg['email'], $zg['passwort'])) {
                $ak_fehler[] = ak_t('EINST.FEHLER_ZUGANG_SPEICHERN');
                return false;
            }
            return ak_config_speichern($neu);
        };
        $ak_b['zweitschrift'] = function () { $p = ak_paths(); return array($p['config'], $p['sicherung']); };
        $ak_b['nachziehen'] = function ($neu, $jetzt, $r) use (&$ak_fehler, $ak_mqtt_vorher, $ak_zugang_vorher) {
            list($h, $f) = ak_sicherung_nachziehen($neu, $jetzt, $r, $ak_mqtt_vorher, $ak_zugang_vorher);
            foreach ($f as $x) { $ak_fehler[] = $x; }
            return $h;
        };
        $ak_b['log'] = function ($z) {
            ak_wache_log($z, strpos((string) $z, 'Sicherung zurueckgespielt') === 0 ? 'INFO' : 'WARNING');
        };
        $ak_r = sicherung_zurueckspielen($ak_b, $ak_roh);
        $ak_sm = sicherung_meldungen($ak_b, $ak_r);
        foreach ($ak_sm['fehler'] as $ak_x) { $ak_fehler[] = $ak_x; }
        foreach ($ak_sm['hinweise'] as $ak_x) { $ak_meldungen[] = $ak_x; }
    }
}


/* ---------------- Nach dem POST: umleiten (B11) ----------------
 *
 * Befund Oberflaeche 1/2 (29.09.2026): kein Handler leitete um; ein
 * Neuladen ("Formular erneut senden") schickte einen Test-Schaltbefehl ein
 * zweites Mal an die Anlage (Warteschlange 0 -> 1 -> 2). Jetzt endet jeder
 * POST mit 303, auch einer mit ungueltigem Formmerkmal; Meldungen,
 * Beanstandungen, Selbsttest und Trockenlauf reisen als Einmalmeldung.
 * Die Downloads (Vorlage, Sicherung) sind oben schon mit exit hinaus.
 * Scheitert das Schreiben der Einmalmeldung, wird wie bisher direkt
 * gerendert - so geht keine Meldung verloren. */
if ($ak_post_roh && ak_einmal_schreiben($ak_meldungen, $ak_fehler, $ak_testausgabe, $ak_trockenlauf,
                                         ak_eingaben_sammeln($ak_eingaben_form, $ak_beanstandet))) {
    header('Location: index.php?form=' . rawurlencode(substr($ak_tab, 4)), true, 303);
    exit;
}

if ($ak_rahmen) {
    require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
    LBWeb::lbheader(plugin_kopftitel('Anker SOLIX', __DIR__), 'https://wiki.loxberry.de/plugins/ankersolix/start', 'help.html');
}

?>
<style>
/* Hausstandard, wortgetreu aus VORLAGE_hausstandard.css.html uebernommen.
   Nicht neu erfinden: der Knopf-Fehler vom 30.07.2026 steckte in sieben
   Plugins gleichzeitig, weil jedes seine eigene Kopie hatte. */
.sm-wrap { max-width: 980px; margin: 0 auto; font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #333; }
.sm-wrap, .sm-wrap *, .sm-tabs, .sm-tabs * { text-shadow: none !important; }
.sm-wrap h2 { color: #6dac20; margin: 24px 0 10px; font-size: 1.15em; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px; }
.sm-wrap h3 { color: #4f7d17; font-size: 1.0em; font-weight: 700; margin: 16px 0 2px; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0;
          padding: 9px 18px; font-size: 0.95em; color: #444 !important; text-decoration: none; display: inline-block; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-feld { margin: 14px 0; }
.sm-feld > label { display: block; font-weight: 600; font-size: 0.9em; color: #555; margin: 0 0 4px; }
.sm-feld .ui-input-text, .sm-feld .ui-select, .sm-feld .ui-textinput { max-width: 520px; }
.sm-feld .ui-input-text input, .sm-feld .ui-input-text textarea { font-size: 0.95em; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; max-width: 640px; }
.sm-step { border: 1px solid #ddd; border-left: 4px solid #6dac20; background: #fafafa;
    border-radius: 6px; padding: 12px 14px; margin: 12px 0; font-size: 0.92em; line-height: 1.5; }
.sm-tbl { border-collapse: collapse; width: 100%; margin: 8px 0; font-size: 0.9em; }
.sm-tbl th, .sm-tbl td { border: 1px solid #ccc; padding: 5px 7px; text-align: left; vertical-align: top; }
.sm-tbl th { background: #eef3e6; font-weight: 600; }
/* Jede Tabelle mit mehr als sechs Spalten oder mit Eingabefeldern kommt in
   einen Rollbehaelter. Ohne ihn steht die letzte Spalte auf einem schmalen
   Bildschirm ausserhalb - und ist UNERREICHBAR, nicht bloss unbequem:
   .sm-tbl hat width:100%, .sm-wrap hat max-width ohne Ueberlauf. */
.sm-breit { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px 0; }
.sm-breit .sm-tbl { margin: 0; min-width: 760px; }
.sm-mono { font-family: Consolas, "Courier New", monospace; background: #f0f0f0;
    padding: 1px 4px; border-radius: 3px; font-size: 0.94em; word-break: break-all; }
.sm-pre { background: #f4f4f4; border: 1px solid #ccc; padding: 10px; font-size: 0.85em;
    overflow: auto; margin: 8px 0; white-space: pre-wrap; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
.sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn {
    flex: 0 0 auto; min-width: 250px; text-align: center; display: inline-flex;
    align-items: center; justify-content: center; line-height: 1.25;
    padding: 10px 14px !important; border-radius: 6px !important;
    color: #fff !important; text-decoration: none !important; font-size: 0.92em;
    border: 0 !important; cursor: pointer; font-weight: 600 !important;
    text-shadow: none !important; box-shadow: none !important;
    opacity: 1 !important; margin: 0 !important; width: auto !important; }
.sm-kacheln { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.sm-kachel { border: 1px solid #ddd; border-radius: 10px; padding: 10px 14px; min-width: 130px; }
.sm-kachel b { display: block; font-size: 1.35em; color: #33691e; }
.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-wrap .sm-btn.sm-b-lesen   { background: #6dac20 !important; }
.sm-wrap .sm-btn.sm-b-technik { background: #546e7a !important; }
.sm-wrap .sm-btn.sm-b-aktion  { background: #e0620d !important; }
.sm-wrap .sm-btn.sm-b-lesen:hover,   .sm-wrap .sm-btn.sm-b-lesen:focus   { background: #5c9219 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-technik:hover, .sm-wrap .sm-btn.sm-b-technik:focus { background: #435962 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-aktion:hover,  .sm-wrap .sm-btn.sm-b-aktion:focus  { background: #b84f0a !important; color: #fff !important; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }
.sm-seite { display: none; padding-top: 4px; }
.sm-seite.sm-active { display: block; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-fehler { border: 1px solid #ef9a9a; background: #ffebee; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-an  { color: #1a7f1a; font-weight: 700; }
.sm-aus { color: #b00000; font-weight: 700; }
.sm-log { background: #1e1e1e; color: #d4d4d4; font-family: Consolas, "Courier New", monospace;
    font-size: 0.82em; padding: 12px; border-radius: 8px; max-height: 480px; overflow: auto;
    white-space: pre-wrap; }
/* Ein Auswahlfeld muss man als Auswahlfeld erkennen: ueber die volle Breite
   mit data-role="none" sieht es sonst aus wie ein Textfeld, und der eingebaute
   Pfeil faellt am rechten Rand nicht auf. Die Raute im SVG wird als %23
   geschrieben - eine rohe Raute beendet in einer CSS-Adresse den Wert. */
.sm-wrap select {
    appearance: none; -webkit-appearance: none; -moz-appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1 1l6 6 6-6' fill='none' stroke='%234f7d17' stroke-width='2'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    padding-right: 32px; cursor: pointer; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }
/* Ergaenzung zur Vorlage (X-2, Verbesserungsbau 30.09.2026): das beanstandete
   Feld nach der Umleitung rot umrandet. */
.sm-wrap input.sm-beanstandet, .sm-wrap select.sm-beanstandet {
    border: 2px solid #c62828 !important; background-color: #fff5f5; }
/* Ergaenzung (Gruppe 26, 0.9.32): Kopierknopf der Namenstabelle und der zugeklappte Abschnitt
   "Bestehende Anlagen: HTTP-Endpunkt". */
.sm-wrap .sm-btn.sm-kopie { min-width: 0 !important; padding: 2px 8px !important; font-size: 0.8em; margin-left: 6px !important; }
.sm-alt { border: 1px solid #ddd; border-radius: 6px; padding: 8px 12px; margin: 14px 0; background: #fbfbfb; }
.sm-alt summary { cursor: pointer; }
/* Ergaenzung (Welle Bild, Entscheidung 45): Bild der Bausteine aus dem gemeinsamen Musterprojekt. */
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
</style>
<div class="sm-wrap">

<?php foreach ($ak_meldungen as $ak_m) { ?>
<div class="sm-hinweis"><?= $ak_m ?></div>
<?php } ?>
<?php if ($ak_fehler) { ?>
<div class="sm-fehler"><b><?= ak_e(ak_t('ALLG.BEANSTANDUNG')) ?></b>
<ul style="margin:6px 0 0 18px;padding:0;">
<?php foreach ($ak_fehler as $ak_f) { ?><li><?= $ak_f ?></li><?php } ?>
</ul></div>
<?php } ?>

<!-- ================= Statuskacheln ================= -->
<div class="sm-kacheln">
  <div class="sm-kachel"><?= ak_e(ak_t('ALLG.DIENST')) ?>
    <b class="<?= $ak_pid ? 'sm-an' : 'sm-aus' ?>"><?= $ak_pid ? ak_e(ak_t('ALLG.LAEUFT')) : ak_e(ak_t('ALLG.GESTOPPT')) ?></b>
    <span class="sm-hilfe"><?= $ak_pid ? 'PID ' . (int) $ak_pid : ak_e(ak_t('ALLG.KEINE_PID')) ?></span>
  </div>
  <div class="sm-kachel"><?= ak_e(ak_t('ALLG.LETZTER_ABRUF')) ?>
    <b><?= $ak_alter < 0 ? '&ndash;' : (int) $ak_alter . ' s' ?></b>
    <span class="sm-hilfe"><?= $ak_alter < 0 ? ak_e(ak_t('ALLG.NIE')) : ak_e(date('d.m.Y H:i:s', time() - $ak_alter)) ?></span>
  </div>
  <div class="sm-kachel"><?= ak_e(ak_t('ALLG.ANLAGEN')) ?>
    <b><?= count($ak_anlagen) ?></b>
    <span class="sm-hilfe"><?= count($ak_geraete) ?> <?= ak_e(ak_t('ALLG.GERAETE')) ?></span>
  </div>
  <!-- Der grosse Wert ist die MQTT-Veroeffentlichung DIESES Plugins (mqtt_ein),
       der Autostart des Gateways steht klein darunter. Bis 0.9.19 stand hier
       der Autostart des Gateways; "MQTT ein" las sich, als sende das Plugin,
       auch wenn es gar nicht veroeffentlichte.
       Vorbild ZendureSolarFlow 0.9.21 und BatterieBMS 0.9.22. Ohne
       MQTT-Abschnitt in general.json heisst der Autostart "nicht feststellbar"
       statt "aus". -->
  <div class="sm-kachel">MQTT
    <b class="<?= !empty($ak_cfg['mqtt_ein']) ? 'sm-an' : 'sm-aus' ?>"><?= !empty($ak_cfg['mqtt_ein']) ? ak_e(ak_t('ALLG.EIN')) : ak_e(ak_t('ALLG.AUS')) ?></b>
    <span class="sm-hilfe"><?= ak_e(sprintf(ak_t('ALLG.KACHEL_MQTT_HILFE'),
        !$ak_mqtt['gefunden'] ? ak_t('ALLG.NICHT_FESTSTELLBAR')
        : ($ak_mqtt['autostart'] ? ak_t('ALLG.EIN') : ak_t('ALLG.AUS')))) ?></span>
  </div>
  <div class="sm-kachel"><?= ak_e(ak_t('ALLG.STEUERUNG')) ?>
    <b class="<?= !empty($ak_cfg['steuerung_ein']) ? 'sm-an' : 'sm-aus' ?>"><?= !empty($ak_cfg['steuerung_ein']) ? ak_e(ak_t('ALLG.EIN')) : ak_e(ak_t('ALLG.AUS')) ?></b>
    <span class="sm-hilfe"><?= ak_e(ak_t('ALLG.SCHREIBEND')) ?></span>
  </div>
</div>

<?php if (!empty($ak_zustand['fehler'])) { ?>
<div class="sm-warnung"><b><?= ak_e(ak_t('ALLG.LETZTE_STOERUNG')) ?></b> <?= ak_e($ak_zustand['fehler']) ?></div>
<?php } ?>
<?php if ($ak_wn > 0) { ?>
<div class="sm-warnung"><?= sprintf(ak_t('ALLG.WAECHTER_HINWEIS'), (int) $ak_wn, ak_e($ak_wz)) ?></div>
<?php } ?>

<?php foreach ($ak_anlagen as $ak_nr => $ak_an) {
    $ak_tage = ak_verlauf_tage((int) $ak_nr); ?>
<div class="sm-hinweis">
<b><?= ak_e($ak_an['name']) ?></b> (<?= ak_e(ak_t('ALLG.ANLAGE')) ?> <?= ak_e($ak_nr) ?>)
&middot; <?= ak_e(ak_t('ALLG.SOC')) ?> <b><?= $ak_an['soc'] === null ? '&ndash;' : ak_e($ak_an['soc']) . ' %' ?></b>
&middot; <?= ak_e(ak_t('ALLG.PV')) ?> <?= $ak_an['pv'] === null ? '&ndash;' : ak_e($ak_an['pv']) . ' W' ?>&#32;
&middot; <?= ak_e(ak_t('ALLG.BATTERIE')) ?> <?= $ak_an['batp'] === null ? '&ndash;' : ak_e($ak_an['batp']) . ' W' ?>&#32;
&middot; <?= ak_e(ak_t('ALLG.HAUS')) ?> <?= $ak_an['haus'] === null ? '&ndash;' : ak_e($ak_an['haus']) . ' W' ?>&#32;
&middot; <?= ak_e(ak_t('ALLG.MODUS')) ?> <?= ak_e($ak_an['modus_text']) ?>
<?php if (isset($ak_an['prognose_rest']) && $ak_an['prognose_rest'] !== null) { ?>
&middot; <?= ak_e(ak_t('ALLG.PROGNOSE')) ?> <?= ak_e($ak_an['prognose_rest']) ?> kWh
<?php } ?>
<div style="margin-top:8px;"><?= ak_soc_svg(ak_verlauf_lesen((int) $ak_nr, $ak_vtag), $ak_vtag) ?></div>
<?php if (count($ak_tage) > 1) { ?>
<div class="sm-feld" style="margin:6px 0 0;">
  <label for="tagwahl<?= ak_e($ak_nr) ?>"><?= ak_e(ak_t('ALLG.TAG_WAEHLEN')) ?></label>
  <select data-role="none" id="tagwahl<?= ak_e($ak_nr) ?>"
          onchange="location.href='index.php?form=<?= ak_e(substr($ak_tab, 4)) ?>&amp;tag='+this.value">
<?php foreach ($ak_tage as $ak_td) { ?>
    <option value="<?= ak_e($ak_td) ?>"<?= $ak_td === $ak_vtag ? ' selected' : '' ?>><?= ak_e(
      substr($ak_td, 6, 2) . '.' . substr($ak_td, 4, 2) . '.' . substr($ak_td, 0, 4)) ?></option>
<?php } ?>
  </select>
</div>
<?php } ?>
<div class="sm-hilfe"><?= ak_e(ak_t('ALLG.VERLAUF_HINWEIS')) ?></div>
<div style="margin-top:10px;"><?= ak_energie_svg(ak_energie_lesen((int) $ak_nr), 30) ?></div>
<div class="sm-hilfe"><?= ak_t('ALLG.ENERGIE_HINWEIS') ?></div>
</div>
<?php } ?>

<!-- Reiterleiste: echte Links, JavaScript faengt den Klick ab. So bleibt jeder
     Reiter verlinkbar, und Eingaben in anderen Reitern gehen nicht verloren.

     sm-active setzt der SERVER - an der Leiste und am Bereich. Bis 0.9.6 tat
     das ausschliesslich das Skript am Seitenende, und weil .sm-seite auf
     display:none steht, war die Seite ohne JavaScript VOLLSTAENDIG leer,
     nicht etwa untereinander aufgeklappt. Im Quelltext stand darueber der
     Satz, die Seite sei dann "weiterhin bedienbar" - ein Kommentar, der eine
     Eigenschaft behauptet, ist kein Beleg dafuer. Der Reiter Test zaehlt das
     jetzt nach. -->
<div class="sm-tabs">
	<a class="sm-tab<?= $ak_tab === 'tab-settings' ? ' sm-active' : '' ?>" data-ziel="tab-settings"
	   href="index.php?form=settings"><?= ak_e(ak_t('REITER.EINSTELLUNGEN')) ?></a>
	<a class="sm-tab<?= $ak_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" data-ziel="tab-schaubild"
	   href="index.php?form=schaubild"><?= ak_e(ak_t('SCHAUBILD.REITER')) ?></a>
	<a class="sm-tab<?= $ak_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" data-ziel="tab-mqtt"
	   href="index.php?form=mqtt">MQTT</a>
	<a class="sm-tab<?= $ak_tab === 'tab-loxone' ? ' sm-active' : '' ?>" data-ziel="tab-loxone"
	   href="index.php?form=loxone"><?= ak_e(ak_t('REITER.LOXONE')) ?></a>
	<a class="sm-tab<?= $ak_tab === 'tab-test' ? ' sm-active' : '' ?>" data-ziel="tab-test"
	   href="index.php?form=test"><?= ak_e(ak_t('REITER.TEST')) ?></a>
	<a class="sm-tab<?= $ak_tab === 'tab-log' ? ' sm-active' : '' ?>" data-ziel="tab-log"
	   href="index.php?form=log"><?= ak_e(ak_t('REITER.LOG')) ?></a>
</div>

<!-- ================= Reiter: Einstellungen ================= -->
<div class="sm-seite<?= $ak_tab === 'tab-settings' ? ' sm-active' : '' ?>" id="tab-settings">
<div class="sm-hinweis"><?= ak_t('EINST.WAS_IST_DAS') ?></div>

<h2><?= ak_e(ak_t('EINST.H_DIENST')) ?></h2>
<p class="sm-hilfe"><?= ak_t('EINST.DIENST_ERKLAERUNG') ?></p>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= ak_t('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= ak_t('LEGENDE.AKTION') ?></span>
</div>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="dienst" value="start"><?= ak_e(ak_t('EINST.K_START')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst" value="restart"><?= ak_e(ak_t('EINST.K_NEUSTART')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst" value="stop"><?= ak_e(ak_t('EINST.K_STOPP')) ?></button>
  </form>
</div>

<form action="index.php" method="post" autocomplete="off">
<input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
<input data-role="none" type="hidden" name="speichern" value="1">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">

<h2><?= ak_e(ak_t('EINST.H_KONTO')) ?></h2>
<div class="sm-warnung"><?= ak_t('EINST.KONTO_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label for="email"><?= ak_e(ak_t('EINST.L_EMAIL')) ?></label>
  <input data-role="none" type="text" id="email" name="email" value="<?= ak_e(ak_eingabe('settings', 'email', $ak_zg['email'])) ?>"<?= ak_markierung('email') ?> placeholder="name@example.com">
  <div class="sm-hilfe"><?= ak_t('EINST.H_EMAIL') ?></div>
</div>
<div class="sm-feld">
  <label for="passwort"><?= ak_e(ak_t('EINST.L_PASSWORT')) ?></label>
  <input data-role="none" type="password" id="passwort" name="passwort" value="" placeholder="<?= $ak_zg['laenge'] > 0 ? ak_e(sprintf(ak_t('EINST.PW_GESETZT'), $ak_zg['laenge'])) : ak_e(ak_t('EINST.PW_LEER')) ?>"<?= ak_markierung('passwort') ?>>
  <div class="sm-hilfe"><?= ak_t('EINST.H_PASSWORT') ?></div>
</div>
<div class="sm-feld">
  <label for="land"><?= ak_e(ak_t('EINST.L_LAND')) ?></label>
  <input data-role="none" type="text" id="land" name="land" value="<?= ak_e(ak_eingabe('settings', 'land', $ak_cfg['land'])) ?>"<?= ak_markierung('land') ?> maxlength="2" placeholder="DE">
  <div class="sm-hilfe"><?= ak_t('EINST.H_LAND') ?></div>
</div>

<h2><?= ak_e(ak_t('EINST.H_TAKT')) ?></h2>
<div class="sm-feld">
  <label for="intervall"><?= ak_e(ak_t('EINST.L_INTERVALL')) ?></label>
  <input data-role="none" type="number" id="intervall" name="intervall" value="<?= ak_e(ak_eingabe('settings', 'intervall', (int) $ak_cfg['intervall'])) ?>"<?= ak_markierung('intervall') ?> min="30" max="900">
  <div class="sm-hilfe"><?= ak_t('EINST.H_INTERVALL') ?></div>
</div>
<div class="sm-feld">
  <label for="takt_details"><?= ak_e(ak_t('EINST.L_TAKT_DETAILS')) ?></label>
  <input data-role="none" type="number" id="takt_details" name="takt_details" value="<?= ak_e(ak_eingabe('settings', 'takt_details', (int) $ak_cfg['takt_details'])) ?>"<?= ak_markierung('takt_details') ?> min="1" max="240">
  <div class="sm-hilfe"><?= ak_t('EINST.H_TAKT_DETAILS') ?></div>
</div>
<div class="sm-feld">
  <label for="takt_energie"><?= ak_e(ak_t('EINST.L_TAKT_ENERGIE')) ?></label>
  <input data-role="none" type="number" id="takt_energie" name="takt_energie" value="<?= ak_e(ak_eingabe('settings', 'takt_energie', (int) $ak_cfg['takt_energie'])) ?>"<?= ak_markierung('takt_energie') ?> min="1" max="240">
  <div class="sm-hilfe"><?= ak_t('EINST.H_TAKT_ENERGIE') ?></div>
</div>
<div class="sm-feld">
  <label for="takt_prognose"><?= ak_e(ak_t('EINST.L_TAKT_PROGNOSE')) ?></label>
  <input data-role="none" type="number" id="takt_prognose" name="takt_prognose" value="<?= ak_e(ak_eingabe('settings', 'takt_prognose', (int) $ak_cfg['takt_prognose'])) ?>"<?= ak_markierung('takt_prognose') ?> min="1" max="1440">
  <div class="sm-hilfe"><?= ak_t('EINST.H_TAKT_PROGNOSE') ?></div>
</div>
<div class="sm-feld">
  <label for="endpunkt_limit"><?= ak_e(ak_t('EINST.L_ENDPUNKT_LIMIT')) ?></label>
  <input data-role="none" type="number" id="endpunkt_limit" name="endpunkt_limit" value="<?= ak_e(ak_eingabe('settings', 'endpunkt_limit', (int) $ak_cfg['endpunkt_limit'])) ?>"<?= ak_markierung('endpunkt_limit') ?> min="1" max="60">
  <div class="sm-hilfe"><?= ak_t('EINST.H_ENDPUNKT_LIMIT') ?></div>
</div>
<div class="sm-feld">
  <label for="anfrage_pause"><?= ak_e(ak_t('EINST.L_ANFRAGE_PAUSE')) ?></label>
  <input data-role="none" type="number" id="anfrage_pause" name="anfrage_pause" value="<?= ak_e(ak_eingabe('settings', 'anfrage_pause', (int) $ak_cfg['anfrage_pause'])) ?>"<?= ak_markierung('anfrage_pause') ?> min="0" max="100">
  <div class="sm-hilfe"><?= ak_t('EINST.H_ANFRAGE_PAUSE') ?></div>
</div>
<div class="sm-feld">
  <label for="anfrage_frist"><?= ak_e(ak_t('EINST.L_ANFRAGE_FRIST')) ?></label>
  <input data-role="none" type="number" id="anfrage_frist" name="anfrage_frist" value="<?= ak_e(ak_eingabe('settings', 'anfrage_frist', (int) $ak_cfg['anfrage_frist'])) ?>"<?= ak_markierung('anfrage_frist') ?> min="5" max="60">
  <div class="sm-hilfe"><?= ak_t('EINST.H_ANFRAGE_FRIST') ?></div>
</div>

<h2><?= ak_e(ak_t('EINST.H_UMFANG')) ?></h2>
<div class="sm-hinweis"><?= ak_t('EINST.UMFANG_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="ohne_details" value="1" <?= ak_eingabe_an('settings', 'ohne_details', !empty($ak_cfg['ohne_details'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_OHNE_DETAILS')) ?>
  </label>
</div>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="ohne_energie" value="1" <?= ak_eingabe_an('settings', 'ohne_energie', !empty($ak_cfg['ohne_energie'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_OHNE_ENERGIE')) ?>
  </label>
</div>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="ohne_prognose" value="1" <?= ak_eingabe_an('settings', 'ohne_prognose', !empty($ak_cfg['ohne_prognose'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_OHNE_PROGNOSE')) ?>
  </label>
  <div class="sm-hilfe"><?= ak_t('EINST.H_OHNE_PROGNOSE') ?></div>
</div>

<h2><?= ak_e(ak_t('EINST.H_ABLAGE')) ?></h2>
<div class="sm-feld">
  <label for="verlauf_tage"><?= ak_e(ak_t('EINST.L_VERLAUF_TAGE')) ?></label>
  <input data-role="none" type="number" id="verlauf_tage" name="verlauf_tage" value="<?= ak_e(ak_eingabe('settings', 'verlauf_tage', (int) $ak_cfg['verlauf_tage'])) ?>"<?= ak_markierung('verlauf_tage') ?> min="1" max="90">
  <div class="sm-hilfe"><?= ak_t('EINST.H_VERLAUF_TAGE') ?></div>
</div>
<div class="sm-feld">
  <label for="energie_tage"><?= ak_e(ak_t('EINST.L_ENERGIE_TAGE')) ?></label>
  <input data-role="none" type="number" id="energie_tage" name="energie_tage" value="<?= ak_e(ak_eingabe('settings', 'energie_tage', (int) $ak_cfg['energie_tage'])) ?>"<?= ak_markierung('energie_tage') ?> min="1" max="3650">
  <div class="sm-hilfe"><?= ak_t('EINST.H_ENERGIE_TAGE') ?></div>
</div>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="zaehler_ein" value="1" <?= ak_eingabe_an('settings', 'zaehler_ein', !empty($ak_cfg['zaehler_ein'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_ZAEHLER_EIN')) ?>
  </label>
  <div class="sm-hilfe"><?= ak_t('EINST.H_ZAEHLER_EIN') ?></div>
</div>

<h2><?= ak_e(ak_t('EINST.H_STEUERUNG')) ?></h2>
<div class="sm-warnung"><?= ak_t('EINST.STEUERUNG_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="steuerung_ein" value="1" <?= ak_eingabe_an('settings', 'steuerung_ein', !empty($ak_cfg['steuerung_ein'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_STEUERUNG_EIN')) ?>
  </label>
</div>
<div class="sm-feld">
  <label for="hauslast_min"><?= ak_e(ak_t('EINST.L_HAUSLAST_MIN')) ?></label>
  <input data-role="none" type="number" id="hauslast_min" name="hauslast_min" value="<?= ak_e(ak_eingabe('settings', 'hauslast_min', (int) $ak_cfg['hauslast_min'])) ?>"<?= ak_markierung('hauslast_min') ?> min="0" max="5000">
</div>
<div class="sm-feld">
  <label for="hauslast_max"><?= ak_e(ak_t('EINST.L_HAUSLAST_MAX')) ?></label>
  <input data-role="none" type="number" id="hauslast_max" name="hauslast_max" value="<?= ak_e(ak_eingabe('settings', 'hauslast_max', (int) $ak_cfg['hauslast_max'])) ?>"<?= ak_markierung('hauslast_max') ?> min="0" max="5000">
  <div class="sm-hilfe"><?= ak_t('EINST.H_HAUSLAST') ?></div>
</div>

<?php if (count($ak_anlagen) > 0) { ?>
<h3><?= ak_e(ak_t('EINST.H_GRENZEN_ANLAGE')) ?></h3>
<p class="sm-hilfe"><?= ak_t('EINST.H_GRENZEN_ANLAGE_TEXT') ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('ALLG.ANLAGE')) ?></th><th><?= ak_e(ak_t('EINST.T_NAME')) ?></th>
    <th><?= ak_e(ak_t('EINST.L_HAUSLAST_MIN')) ?></th><th><?= ak_e(ak_t('EINST.L_HAUSLAST_MAX')) ?></th>
    <th><?= ak_e(ak_t('EINST.T_GILT')) ?></th></tr>
<?php foreach ($ak_anlagen as $ak_nr => $ak_an) {
    $ak_g = isset($ak_cfg['anlagen_grenzen'][(string) $ak_nr]) ? $ak_cfg['anlagen_grenzen'][(string) $ak_nr] : array();
    list($ak_glo, $ak_ghi) = ak_grenzen($ak_cfg, $ak_nr); ?>
<tr><td><?= ak_e($ak_nr) ?></td><td><?= ak_e($ak_an['name']) ?></td>
    <td><input data-role="none" type="number" name="gmin_<?= ak_e($ak_nr) ?>" min="0" max="5000" style="width:90px;"
        value="<?= ak_e(ak_eingabe('settings', 'gmin_' . $ak_nr, isset($ak_g['min']) ? $ak_g['min'] : '')) ?>"<?= ak_markierung('gmin_' . $ak_nr) ?> placeholder="<?= (int) $ak_cfg['hauslast_min'] ?>"></td>
    <td><input data-role="none" type="number" name="gmax_<?= ak_e($ak_nr) ?>" min="0" max="5000" style="width:90px;"
        value="<?= ak_e(ak_eingabe('settings', 'gmax_' . $ak_nr, isset($ak_g['max']) ? $ak_g['max'] : '')) ?>"<?= ak_markierung('gmax_' . $ak_nr) ?> placeholder="<?= (int) $ak_cfg['hauslast_max'] ?>"></td>
    <td><span class="sm-mono"><?= (int) $ak_glo ?>&hellip;<?= (int) $ak_ghi ?> W</span></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>

<div class="sm-feld">
  <label for="schreibbremse"><?= ak_e(ak_t('EINST.L_SCHREIBBREMSE')) ?></label>
  <input data-role="none" type="number" id="schreibbremse" name="schreibbremse" value="<?= ak_e(ak_eingabe('settings', 'schreibbremse', (int) $ak_cfg['schreibbremse'])) ?>"<?= ak_markierung('schreibbremse') ?> min="0" max="3600">
  <div class="sm-hilfe"><?= ak_t('EINST.H_SCHREIBBREMSE') ?></div>
</div>
<div class="sm-feld">
  <label for="schrittweite"><?= ak_e(ak_t('EINST.L_SCHRITTWEITE')) ?></label>
  <input data-role="none" type="number" id="schrittweite" name="schrittweite" value="<?= ak_e(ak_eingabe('settings', 'schrittweite', (int) $ak_cfg['schrittweite'])) ?>"<?= ak_markierung('schrittweite') ?> min="0" max="1000">
  <div class="sm-hilfe"><?= ak_t('EINST.H_SCHRITTWEITE') ?></div>
</div>
<div class="sm-feld">
  <label for="rueckfall_min"><?= ak_e(ak_t('EINST.L_RUECKFALL_MIN')) ?></label>
  <input data-role="none" type="number" id="rueckfall_min" name="rueckfall_min" value="<?= ak_e(ak_eingabe('settings', 'rueckfall_min', (int) $ak_cfg['rueckfall_min'])) ?>"<?= ak_markierung('rueckfall_min') ?> min="0" max="1440">
  <div class="sm-hilfe"><?= ak_t('EINST.H_RUECKFALL_MIN') ?></div>
</div>
<div class="sm-feld">
  <label for="rueckfall_modus"><?= ak_e(ak_t('EINST.L_RUECKFALL_MODUS')) ?></label>
  <select data-role="none" id="rueckfall_modus" name="rueckfall_modus"<?= ak_markierung('rueckfall_modus') ?>>
<?php foreach (array_keys(ak_modi()) as $ak_mo) { ?>
    <option value="<?= ak_e($ak_mo) ?>"<?= ak_eingabe('settings', 'rueckfall_modus', $ak_cfg['rueckfall_modus']) === $ak_mo ? ' selected' : '' ?>><?= ak_e(ak_t('MODUS.' . strtoupper($ak_mo))) ?></option>
<?php } ?>
  </select>
</div>
<div class="sm-feld">
  <label for="wartezeit"><?= ak_e(ak_t('EINST.L_WARTEZEIT')) ?></label>
  <input data-role="none" type="number" id="wartezeit" name="wartezeit" value="<?= ak_e(ak_eingabe('settings', 'wartezeit', (int) $ak_cfg['wartezeit'])) ?>"<?= ak_markierung('wartezeit') ?> min="0" max="20">
  <div class="sm-hilfe"><?= ak_t('EINST.H_WARTEZEIT') ?></div>
</div>

<?php /* Schreiber-Wache (Energie-1 C1, Entscheidung Nr. 25): melden ab Werk an,
         sperren ab Werk aus. Steht immer da - gemerkt wird nur, was der Endpunkt
         annimmt, und das setzt "Schreibende Befehle zulassen" voraus. */ ?>
<h3><?= ak_e(ak_t('EINST.H_WACHE')) ?></h3>
<div class="sm-hilfe"><?= ak_t('EINST.H_WACHE_TEXT') ?></div>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="wache_ein" value="1"<?= ak_markierung('wache_ein') ?> <?= ak_eingabe_an('settings', 'wache_ein', !empty($ak_cfg['wache_ein'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_WACHE_EIN')) ?>
  </label>
</div>
<div class="sm-feld">
  <label for="wache_fenster_min"><?= ak_e(ak_t('EINST.L_WACHE_FENSTER_MIN')) ?></label>
  <input data-role="none" type="number" id="wache_fenster_min" name="wache_fenster_min" value="<?= ak_e(ak_eingabe('settings', 'wache_fenster_min', (string) $ak_cfg['wache_fenster_min'])) ?>"<?= ak_markierung('wache_fenster_min') ?> min="1" max="120">
  <div class="sm-hilfe"><?= ak_t('EINST.H_WACHE_FENSTER') ?></div>
</div>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="wache_lb_melden" value="1"<?= ak_markierung('wache_lb_melden') ?> <?= ak_eingabe_an('settings', 'wache_lb_melden', !empty($ak_cfg['wache_lb_melden'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_WACHE_LB')) ?>
  </label>
</div>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="wache_sperren_ein" value="1"<?= ak_markierung('wache_sperren_ein') ?> <?= ak_eingabe_an('settings', 'wache_sperren_ein', !empty($ak_cfg['wache_sperren_ein'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_WACHE_SPERREN')) ?>
  </label>
  <div class="sm-hilfe"><?= ak_t('EINST.H_WACHE_SPERREN') ?></div>
</div>
<div class="sm-feld">
  <label for="wache_erlaubt"><?= ak_e(ak_t('EINST.L_WACHE_ERLAUBT')) ?></label>
  <input data-role="none" type="text" id="wache_erlaubt" name="wache_erlaubt" value="<?= ak_e(ak_eingabe('settings', 'wache_erlaubt', (string) $ak_cfg['wache_erlaubt'])) ?>"<?= ak_markierung('wache_erlaubt') ?> placeholder="loxone">
  <div class="sm-hilfe"><?= ak_t('EINST.H_WACHE_ERLAUBT') ?></div>
</div>

<h2><?= ak_e(ak_t('EINST.H_MELDEN')) ?></h2>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="melden_ein" value="1" <?= ak_eingabe_an('settings', 'melden_ein', !empty($ak_cfg['melden_ein'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_MELDEN_EIN')) ?>
  </label>
  <div class="sm-hilfe"><?= ak_t('EINST.H_MELDEN_EIN') ?></div>
</div>
<div class="sm-feld">
  <label for="melden_alter"><?= ak_e(ak_t('EINST.L_MELDEN_ALTER')) ?></label>
  <input data-role="none" type="number" id="melden_alter" name="melden_alter" value="<?= ak_e(ak_eingabe('settings', 'melden_alter', (int) $ak_cfg['melden_alter'])) ?>"<?= ak_markierung('melden_alter') ?> min="60" max="86400">
  <div class="sm-hilfe"><?= ak_t('EINST.H_MELDEN_ALTER') ?></div>
</div>

<?php /* MQTT stand bis 0.9.4 hier. Es wohnt jetzt vollstaendig im Reiter
         MQTT - eine Sache, eine Stelle. */ ?>

<?php /* Seit 0.9.32 (V2b, E-E10/E-E11): Abnehmer haus/strompreis - nur Anzeige neben der Betriebsart
         "Zeitfenster". Die Legende steht seit 0.9.32 nur noch oben im Reiter (N13). */ ?>
<h2><?= ak_e(ak_t('PREIS.H_TITEL')) ?></h2>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="strompreis_ein" value="1" <?= ak_eingabe_an('settings', 'strompreis_ein', !empty($ak_cfg['strompreis_ein'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('PREIS.L_EIN')) ?>
  </label>
  <div class="sm-hilfe"><?= ak_t('PREIS.H_EIN') ?></div>
</div>
<?php list($ak_ps, $ak_pt) = ak_preis_lage($ak_cfg); ?>
<div class="<?= $ak_ps === 1 ? 'sm-hinweis' : 'sm-warnung' ?>"><?= ak_t('PREIS.ZEITFENSTER') ?><br><?= $ak_pt ?></div>

<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?= ak_e(ak_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>

<h2><?= ak_e(ak_t('EINST.H_ERKANNT')) ?></h2>
<?php if (!$ak_geraete) { ?>
<div class="sm-warnung"><?= ak_t('EINST.KEINE_GERAETE') ?></div>
<?php } else { ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('EINST.T_NAME')) ?></th><th><?= ak_e(ak_t('EINST.T_TYP')) ?></th>
    <th><?= ak_e(ak_t('EINST.T_MODELL')) ?></th><th><?= ak_e(ak_t('EINST.T_SN')) ?></th>
    <th><?= ak_e(ak_t('EINST.T_ANLAGE')) ?></th><th><?= ak_e(ak_t('EINST.T_FW')) ?></th>
    <th><?= ak_e(ak_t('EINST.T_ONLINE')) ?></th><th><?= ak_e(ak_t('EINST.T_STUFEN')) ?></th>
    <th><?= ak_e(ak_t('EINST.T_WEG')) ?></th></tr>
<?php foreach ($ak_geraete as $ak_sn => $ak_g) {
    $ak_nr = '';
    foreach ($ak_anlagen as $ak_i => $ak_a) {
        if ($ak_a['site_id'] === $ak_g['site_id']) { $ak_nr = $ak_i; break; }
    }
    $ak_stufen = isset($ak_g['cutoff_stufen']) && is_array($ak_g['cutoff_stufen']) ? $ak_g['cutoff_stufen'] : array(); ?>
<tr><td><?= ak_e($ak_g['name']) ?></td><td><?= ak_e($ak_g['typ']) ?></td>
    <td><?= ak_e($ak_g['pn']) ?></td><td><span class="sm-mono"><?= ak_e($ak_sn) ?></span></td>
    <td><?= ak_e($ak_nr) ?></td><td><?= ak_e($ak_g['fw']) ?></td>
    <td class="<?= $ak_g['online'] ? 'sm-an' : 'sm-aus' ?>"><?= $ak_g['online'] ? ak_e(ak_t('ALLG.JA')) : ak_e(ak_t('ALLG.NEIN')) ?></td>
    <td><?= $ak_stufen ? ak_e(implode(', ', $ak_stufen)) . ' %' : '&mdash;' ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_befehlsweg('hauslast', (int) $ak_g['generation'])) ?></span></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= ak_t('EINST.H_WEG') ?></p>
<?php } ?>

<?= ak_ansage_form_html('<input data-role="none" type="hidden" name="formtoken" value="' . ak_e($ak_formtoken) . '"><input data-role="none" type="hidden" name="activetab" value="tab-settings">') ?>
<h2><?= ak_e(ak_t('EINST.H_SICHERUNG')) ?></h2>
<div class="sm-hinweis"><?= ak_t('EINST.SICH_ERKLAERUNG') ?></div>
<div class="sm-warnung"><?= ak_t('EINST.SICH_WARNUNG') ?></div>
<?php $ak_altwerte = ak_rueckspiel_altwerte(); if ($ak_altwerte) { ?>
<div class="sm-warnung"><?= sprintf(ak_t('EINST.SICH_ALTWERT'), ak_e(implode(', ', $ak_altwerte))) ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <!-- ZWEI GETRENNTE Formulare. Das Sichern schickt einen Download und ruft
       exit auf; das Zurueckspielen braucht enctype="multipart/form-data".
       Wer beides in ein Formular legt, bekommt entweder keinen Upload oder
       einen Download, der das Speichern verschluckt. -->
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="ak_sichern" value="1"><?= ak_e(ak_t('EINST.K_SICHERN')) ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="file" name="ak_sicherung" accept=".json">
    <?= sicherung_haken_zeile(ak_sicherung_beschreibung()) ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ak_zurueck" value="1"><?= ak_e(ak_t('EINST.K_ZURUECK')) ?></button>
  </form>
</div>
</div>

<!-- ================= Reiter: Schaubild ================= -->
<div class="sm-seite<?= $ak_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" id="tab-schaubild">
<h2><?= ak_e(ak_t('SCHAUBILD.REITER')) ?></h2>
<?= schaubild_reiter_html($ak_bild, $ak_bild_felder) ?>
</div>

<!-- ================= Reiter: MQTT ================= -->
<div class="sm-seite<?= $ak_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" id="tab-mqtt">

<h2><?= ak_e(ak_t('EINST.H_MQTT')) ?></h2>
<?php /* Eine Legende oben im Reiter (Regeln/04, N13): hier gibt es nur den Speichern-Knopf. */ ?>
<div class="sm-legende"><span><i class="sm-punkt sm-b-aktion"></i> <?= ak_t('LEGENDE.AKTION') ?></span></div>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
<input data-role="none" type="hidden" name="save_mqtt" value="1">
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt">
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="mqtt_ein" value="1" <?= ak_eingabe_an('mqtt', 'mqtt_ein', !empty($ak_cfg['mqtt_ein'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_MQTT_EIN')) ?>
  </label>
<?php if (empty($ak_cfg['mqtt_ein'])) { ?>
  <div class="sm-hilfe" style="color:#777;"><?= ak_t('MQTT.AUS_SATZ') ?></div>
<?php } ?>
</div>
<div class="sm-feld">
  <label for="mqtt_topic"><?= ak_e(ak_t('EINST.L_MQTT_TOPIC')) ?></label>
  <input data-role="none" type="text" id="mqtt_topic" name="mqtt_topic" value="<?= ak_e(ak_eingabe('mqtt', 'mqtt_topic', $ak_cfg['mqtt_topic'])) ?>"<?= ak_markierung('mqtt_topic') ?> placeholder="ankersolix">
  <div class="sm-hilfe"><?= ak_t('EINST.H_MQTT_TOPIC') ?></div>
</div>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="mqtt_nur_aenderung" value="1" <?= ak_eingabe_an('mqtt', 'mqtt_nur_aenderung', !empty($ak_cfg['mqtt_nur_aenderung'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('EINST.L_MQTT_AENDERUNG')) ?>
  </label>
  <div class="sm-hilfe"><?= ak_t('EINST.H_MQTT_AENDERUNG') ?></div>
</div>
<?php /* Seit 0.9.32 (V1, E-E2/E-E3): Befehle aus Loxone ueber die Befehlsbruecke. */ ?>
<h3><?= ak_e(ak_t('BEFEHL.H_BEFEHLE')) ?></h3>
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="befehle_mqtt_ein" value="1" <?= ak_eingabe_an('mqtt', 'befehle_mqtt_ein', !empty($ak_cfg['befehle_mqtt_ein'])) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('BEFEHL.L_ANNEHMEN')) ?>
  </label>
  <div class="sm-hilfe"><?= ak_t('BEFEHL.H_ANNEHMEN') ?></div>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?= ak_e(ak_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>

<h2><?= ak_e(ak_t('MQTT.H_ZUSTAND')) ?></h2>
<p class="sm-hilfe"><?= ak_t('MQTT.GATEWAY_ERKLAERUNG') ?></p>

<?php if (!$ak_mqtt['gefunden']) { ?>
<div class="sm-fehler"><?= ak_t('MQTT.NICHT_GEFUNDEN') ?></div>
<?php } elseif (!$ak_mqtt['autostart']) { ?>
<div class="sm-fehler"><?= ak_t('MQTT.AUTOSTART_AUS') ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= ak_t('MQTT.AUTOSTART_EIN') ?></div>
<?php } ?>

<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('ALLG.EIGENSCHAFT')) ?></th><th><?= ak_e(ak_t('ALLG.WERT')) ?></th></tr>
<tr><td><?= ak_e(ak_t('MQTT.T_AUTOSTART')) ?></td><td class="<?= $ak_mqtt['autostart'] ? 'sm-an' : 'sm-aus' ?>"><?= $ak_mqtt['autostart'] ? ak_e(ak_t('ALLG.EIN')) : ak_e(ak_t('ALLG.AUS')) ?></td></tr>
<tr><td><?= ak_e(ak_t('MQTT.T_BROKER')) ?></td><td><span class="sm-mono"><?= ak_e($ak_mqtt['broker']) ?>:<?= ak_e($ak_mqtt['brokerport']) ?></span></td></tr>
<tr><td><?= ak_e(ak_t('MQTT.T_UDP')) ?></td><td><span class="sm-mono"><?= (int) $ak_mqtt['udpport'] ?></span></td></tr>
<tr><td><?= ak_e(ak_t('MQTT.T_PLUGIN')) ?></td><td class="<?= !empty($ak_cfg['mqtt_ein']) ? 'sm-an' : 'sm-aus' ?>"><?= !empty($ak_cfg['mqtt_ein']) ? ak_e(ak_t('ALLG.EIN')) : ak_e(ak_t('ALLG.AUS')) ?></td></tr>
</table>

<h2><?= ak_e(ak_t('MQTT.H_ABO')) ?></h2>
<div class="sm-warnung"><?= ak_abo_text() ?></div>
<?php if ((int) $ak_mqtt['fassung'] === 1 || (int) $ak_mqtt['fassung'] <= 0) { ?>
<div class="sm-step">
<?= ak_t('MQTT.ABO_SCHRITTE') ?>
<p><span class="sm-mono"><?= ak_e($ak_cfg['mqtt_topic']) ?>/#</span></p>
</div>
<?php } ?>
<?php if ((int) $ak_mqtt['fassung'] !== 1) {
    /* V2-Hakenliste (Entwurf 2.6, E-E8): 25 Haken fuer das Musterprojekt, Anlage 1; status/ok mit
       "Noncached". Nur bei Gateway V2 oder unbekannter Fassung. */ ?>
<h3><?= ak_e(ak_t('MQTT.H_V2')) ?></h3>
<p class="sm-hilfe"><?= ak_t('MQTT.V2_SATZ') ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('MQTT.T_NAME')) ?></th><th><?= ak_e(ak_t('MQTT.T_THEMA')) ?></th><th><?= ak_e(ak_t('MQTT.T_NONCACHED')) ?></th><th><?= ak_e(ak_t('MQTT.T_MP')) ?></th></tr>
<?php foreach ($ak_nt as $ak_ne) { if (!$ak_ne['haken']) { continue; } ?>
<tr><td><span class="sm-mono"><?= ak_e($ak_ne['name']) ?></span></td>
    <td><span class="sm-mono"><?= ak_e($ak_ne['voll']) ?></span></td>
    <td><?= $ak_ne['noncached'] ? '<b>' . ak_e(ak_t('ALLG.JA')) . '</b>' : ak_e(ak_t('ALLG.NEIN')) ?></td>
    <td><?= ak_e($ak_ne['mp']) ?></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= ak_t('MQTT.V2_NICHT') ?></p>
<?php } ?>

<h2><?= ak_e(ak_t('MQTT.H_THEMEN')) ?></h2>
<p class="sm-hilfe"><?= ak_t('MQTT.THEMEN_ERKLAERUNG') ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('MQTT.T_THEMA')) ?></th><th><?= ak_e(ak_t('MQTT.T_BEDEUTUNG')) ?></th><th><?= ak_e(ak_t('MQTT.T_RETAINED')) ?></th><th><?= ak_e(ak_t('MQTT.T_OHNE')) ?></th></tr>
<?php $ak_retained = ak_retain_themen(); $ak_textth = ak_text_themen(); ?>
<?php foreach (ak_mqtt_themen() as $ak_thema => $ak_schluessel) { ?>
<tr><td><span class="sm-mono"><?= ak_e($ak_cfg['mqtt_topic'] . '/' . $ak_thema) ?></span><?= in_array($ak_thema, array('ok', 'ts', 'fehler'), true) ? ' <i>(' . ak_e(ak_t('MQTT.ALT')) . ')</i>' : '' ?></td>
    <td><?= ak_t($ak_schluessel) ?></td>
    <td><?= $ak_retained === null ? ak_e(ak_t('MQTT.RETAINED_UNBEKANNT')) : (in_array($ak_thema, $ak_retained, true) ? ak_e(ak_t('ALLG.JA')) : ak_e(ak_t('ALLG.NEIN'))) ?></td>
    <td><span class="sm-mono"><?= $ak_textth === null ? '?' : (in_array($ak_thema, $ak_textth, true) ? '-' : '-1') ?></span></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= ak_t('MQTT.PLATZHALTER') ?></p>
<div class="sm-warnung"><?= ak_t('MQTT.TS_HINWEIS') ?></div>
</div>

<!-- ================= Reiter: Einbindung in Loxone ================= -->
<div class="sm-seite<?= $ak_tab === 'tab-loxone' ? ' sm-active' : '' ?>" id="tab-loxone">
<h2><?= ak_e(ak_t('LOX.H_TITEL')) ?></h2>
<?php /* Eine Legende oben im Reiter (Regeln/04, N13): gruen die Kopierknoepfe, grau die Vorlagen,
         orange Token und Speichern. */ ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= ak_t('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?= ak_t('LEGENDE.TECHNIK') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= ak_t('LEGENDE.AKTION') ?></span>
</div>
<p><?= ak_t('LOX.EINLEITUNG') ?></p>

<div class="sm-step"><b><?= ak_e(ak_t('LOX.S1_TITEL')) ?></b><br>
<?= ak_t('LOX.S1_TEXT') ?>
</div>

<?php /* Seit 0.9.32 (Entscheidung 2, E-E8): Werte ueber MQTT - Namenstabelle mit Gateway-Namen. */ ?>
<div class="sm-step"><b><?= ak_e(ak_t('LOX.W_TITEL')) ?></b><br>
<?= ak_t('LOX.W_TEXT') ?>
<div class="sm-warnung"><?= ak_abo_text() ?></div>
<ul class="sm-hilfe">
<li><?= ak_t('LOX.W_RECHTE') ?></li>
<li><?= ak_t('LOX.W_RECONNECT') ?></li>
<li><?= ak_t('LOX.W_SN') ?></li>
</ul>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('MQTT.T_NAME')) ?></th><th><?= ak_e(ak_t('MQTT.T_BAUFORM')) ?></th><th><?= ak_e(ak_t('MQTT.T_BEDEUTUNG')) ?></th>
    <th><?= ak_e(ak_t('MQTT.T_WERTE')) ?></th><th><?= ak_e(ak_t('MQTT.T_OHNE')) ?></th><th><?= ak_e(ak_t('MQTT.T_RETAINED')) ?></th>
    <th><?= ak_e(ak_t('MQTT.T_HAKEN')) ?></th><th><?= ak_e(ak_t('MQTT.T_MP')) ?></th></tr>
<?php foreach ($ak_nt as $ak_ne) { ?>
<tr><td><span class="sm-mono"><?= ak_e($ak_ne['name']) ?></span>
      <button data-role="none" type="button" class="sm-btn sm-b-lesen sm-kopie" data-kopie="<?= ak_e($ak_ne['name']) ?>"><?= ak_e(ak_t('LOX.K_KOPIEREN')) ?></button>
      <?= $ak_ne['alt'] ? '<br><i>' . ak_e(ak_t('MQTT.ALT')) . '</i>' : '' ?></td>
    <td><?= ak_e(ak_t($ak_ne['text'] ? 'MQTT.B_TEXTEINGANG' : 'MQTT.B_EINGANG')) ?></td>
    <td><?= ak_t($ak_ne['bez']) ?></td>
    <td><?= ak_e($ak_ne['bereich']) ?></td>
    <td><span class="sm-mono"><?= ak_e($ak_ne['fehlwert']) ?></span></td>
    <td><?= $ak_ne['retain'] ? ak_e(ak_t('ALLG.JA')) : ak_e(ak_t('ALLG.NEIN')) ?></td>
    <td><?= $ak_ne['haken'] ? ak_e(ak_t('ALLG.JA')) . ($ak_ne['noncached'] ? ', Noncached' : '') : '&ndash;' ?></td>
    <td><?= $ak_ne['mp'] !== '' ? ak_e($ak_ne['mp']) : '&ndash;' ?></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= ak_t('LOX.W_EVCC') ?></p>
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('MQTT.T_NAME')) ?></th><th><?= ak_e(ak_t('MQTT.T_BEDEUTUNG')) ?></th></tr>
<?php foreach (ak_evcc_werte() as $ak_ev) { ?>
<tr><td><span class="sm-mono"><?= ak_e($ak_ev[0]) ?></span>
      <button data-role="none" type="button" class="sm-btn sm-b-lesen sm-kopie" data-kopie="<?= ak_e($ak_ev[0]) ?>"><?= ak_e(ak_t('LOX.K_KOPIEREN')) ?></button></td>
    <td><?= ak_t($ak_ev[1]) ?></td></tr>
<?php } ?>
</table>
</div>

<?php /* Seit 0.9.32 (V1, E-E2): Befehle ueber die Befehlsbruecke - die Liste aus bb_liste(). */ ?>
<div class="sm-step"><b><?= ak_e(ak_t('LOX.B_TITEL')) ?></b><br>
<?= ak_t('LOX.B_TEXT') ?>
<div class="sm-warnung"><?= ak_t('LOX.B_HAUSLAST_MODUS') ?></div>
<?php list($ak_bl, $ak_blf) = ak_bruecke_liste(); ?>
<?php if (!is_array($ak_bl)) { ?>
<div class="sm-fehler"><?= ak_e($ak_blf) ?></div>
<?php } else { ?>
<p class="sm-hilfe"><?= sprintf(ak_t('LOX.B_AUSGANG'), ak_e(preg_replace('/:[0-9]+\z/', '', $ak_host)), (int) ak_udp_port()) ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('LOX.T_B_NAME')) ?></th><th><?= ak_e(ak_t('LOX.T_B_WERTE')) ?></th><th><?= ak_e(ak_t('LOX.T_B_LOXONE')) ?></th><th><?= ak_e(ak_t('LOX.T_B_SPERRE')) ?></th></tr>
<?php foreach ($ak_bl['befehle'] as $ak_bb) {
    $ak_lx = $ak_bb['loxone'];
    $ak_zeilen = isset($ak_lx['je_wert']) ? array_values($ak_lx['je_wert'])
        : array_values(array_filter(array($ak_lx['ein'], $ak_lx['aus']), 'strlen'));
    $ak_werte = $ak_bb['art'] === 'auswahl' ? implode(', ', $ak_bb['werte'])
        : (isset($ak_bb['min']) ? $ak_bb['min'] . ' … ' . $ak_bb['max'] : ($ak_bb['art'] === 'schalter' ? '1 / 0' : '1')); ?>
<tr><td><span class="sm-mono"><?= ak_e($ak_bb['thema']) ?></span><br><?= ak_e(ak_t($ak_bb['kachel'])) ?></td>
    <td><?= ak_e($ak_werte) ?></td>
    <td><span class="sm-mono"><?= implode('<br>', array_map('ak_e', $ak_zeilen)) ?></span></td>
    <td><?= (int) $ak_bb['sperre_s'] ?> s</td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= sprintf(ak_t('LOX.B_QUITTUNG'), ak_e($ak_bl['lebenszeichen'])) ?></p>
<?php } ?>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <input data-role="none" type="hidden" name="vorlage" value="mqtt">
    <input data-role="none" type="hidden" name="vorlage_nr" value="1">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit"><?= ak_e(ak_t('LOX.K_VORLAGE_MQTT')) ?></button>
  </form>
</div>
<p class="sm-hilfe"><?= ak_t('LOX.B_VORLAGE') ?></p>
</div>

<div class="sm-step"><b><?= ak_e(ak_t('LOX.S8_TITEL')) ?></b><br>
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('ALLG.EIGENSCHAFT')) ?></th><th><?= ak_e(ak_t('ALLG.WERT')) ?></th></tr>
<tr><td><?= ak_e(ak_t('LOX.T_TOKEN')) ?></td><td><span class="sm-mono"><?= ak_e($ak_token) ?></span></td></tr>
</table>
<?= ak_t('LOX.S8_TEXT') ?>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="token_neu" value="1"><?= ak_e(ak_t('LOX.K_TOKEN_NEU')) ?></button>
  </form>
</div>
</div>


<?php
/**
 * Die Baustein-Listen. Pflicht im Hausstandard.
 *
 * Zwei Seiten aus dem LoxBerry-Plugins Musterprojekt (Musterprojekt/baustein_listen.txt, Abschnitte "AnkerSolix"
 * 51 und "AnkerSolix Steuerung" 48 Zeilen, wortgleich; seit 0.9.32 Gruppe 26, Entwurf Abschnitt 9): Virtuelle
 * Eingaenge mit Gateway-Namen (ankersolix_status_ok ...), die Befehle am Ausgang "LoxBerry MQTT-Gateway"
 * ("Anker: ..."), die Lebenszeichen-Validierung und der EVCC-Vorrang. Bis 0.9.31 standen hier Vorlagen-Eingaenge
 * des HTTP-Endpunkts (ANKER_1_OK ...) und der Ausgang mit Aktionstoken.
 *
 * Je Tabellenzeile EIN Sprachschluessel BAUSTEIN.Z<seite>_<nn> = "Typ | Name | Parameter | Eingaenge" ohne
 * Auszeichnung; jede Zelle wird maskiert ausgegeben. Die Gateway-Namen der Linie kommen aus ak_gateway_name()
 * ueber die Namenstabelle (Anlage 1): beim Praefix "ankersolix" gleich den Namen des Musterprojekts, ein anderes
 * Praefix aendert die Titel mit (ak_bs_name()). Die EVCC-Namen bleiben fest (Praefix des EVCC-Plugins ab Werk
 * evcc2lox). Die Bausteinnamen-Probe des Reiters Test haelt die Befehlsnamen gegen die Brueckenvorlage.
 */
function ak_bausteinseiten()
{
    $z1 = array();
    for ($i = 1; $i <= 51; $i++) {
        $z1[$i] = ak_t(sprintf('BAUSTEIN.Z1_%02d', $i));
    }
    $z2 = array();
    for ($i = 1; $i <= 48; $i++) {
        $z2[$i] = ak_t(sprintf('BAUSTEIN.Z2_%02d', $i));
    }
    $einst = ak_t('REITER.EINSTELLUNGEN');
    return array(
        array('kopf' => 'AnkerSolix', 'titel' => ak_t('LOX.BL_WERTE'), 'bild' => 'einbindung_loxone_werte.png',
              'schritte' => array(
                  sprintf(ak_t('BAUSTEIN.S1_SCHRITT1'), ak_t('LOX.W_TITEL')),
                  ak_t('BAUSTEIN.S1_SCHRITT2'),
                  ak_t('BAUSTEIN.S1_SCHRITT3'),
                  ak_t('BAUSTEIN.S1_SCHRITT4'),
                  ak_t('BAUSTEIN.S1_SCHRITT5'),
                  sprintf(ak_t('BAUSTEIN.S1_SCHRITT6'), $einst, ak_t('EINST.L_STEUERUNG_EIN'), ak_t('BEFEHL.L_ANNEHMEN'),
                      ak_t('EINST.L_OHNE_PROGNOSE'))),
              'hinweise' => array('H_STATUS', 'H_ODER', 'H_VERZ', 'H_LEBEN', 'H_LEER', 'H_TASTEN', 'H_EINMAL'),
              'zeilen' => $z1),
        array('kopf' => 'AnkerSolix Steuerung', 'titel' => ak_t('LOX.BL_STEUERUNG'),
              'bild' => 'einbindung_loxone_steuerung.png',
              'schritte' => array(
                  ak_t('BAUSTEIN.S2_SCHRITT1'),
                  ak_t('BAUSTEIN.B_S2'),
                  ak_t('BAUSTEIN.B_S3'),
                  ak_t('BAUSTEIN.S2_SCHRITT4'),
                  sprintf(ak_t('BAUSTEIN.B_S5'), $einst, ak_t('EINST.L_STEUERUNG_EIN'), ak_t('EINST.L_RUECKFALL_MIN')),
                  ak_t('BAUSTEIN.B_S6'),
                  ak_t('BAUSTEIN.S2_SCHRITT7')),
              'hinweise' => array('H_MODUS', 'H_SCHREIBBREMSE', 'H_GLEICH', 'H_RUECKFALL', 'H_EVCC', 'H_EINMAL',
                                  'H_PROZENT'),
              'zeilen' => $z2),
    );
}

/** Ein Name der Baustein-Seiten fuer die Ausgabe: ankersolix_<thema> -> Gateway-Name beim eingestellten Praefix. */
function ak_bs_name($s, array $karte)
{
    $s = (string) $s;
    return isset($karte[$s]) ? $karte[$s] : $s;
}

$ak_bs_karte = array();
foreach ($ak_nt as $ak_ne) {
    if (strpos($ak_ne['thema'], 'geraet/') !== 0 && strpos($ak_ne['thema'], 'anlage') !== 0
        || strpos($ak_ne['thema'], 'anlage1/') === 0) {
        $ak_bs_karte[ak_gateway_name('ankersolix', $ak_ne['thema'])] = $ak_ne['name'];
    }
}
?>

<div class="sm-step"><b><?= ak_e(ak_t('LOX.S10_TITEL')) ?></b><br>
<?= ak_t('LOX.S10_TEXT') ?>
<?php foreach (ak_bausteinseiten() as $ak_bs) { ?>
<h4><?= ak_e($ak_bs['kopf']) ?></h4>
<p class="sm-hilfe"><b><?= ak_e($ak_bs['titel']) ?></b></p>
<div class="sm-hinweis"><b><?= ak_e(ak_t('BAUSTEIN.SO_TITEL')) ?></b>
<ol>
<?php foreach ($ak_bs['schritte'] as $ak_bsch) { ?>
<li><?= $ak_bsch ?></li>
<?php } ?>
</ol>
</div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th>#</th><th><?= ak_e(ak_t('LOX.T_BAUSTEIN')) ?></th><th><?= ak_e(ak_t('LOX.T_NAMENSVORSCHLAG')) ?></th>
    <th><?= ak_e(ak_t('LOX.T_PARAMETER')) ?></th><th><?= ak_e(ak_t('LOX.T_EINGAENGE')) ?></th></tr>
<?php foreach ($ak_bs['zeilen'] as $ak_bn => $ak_bz) {
    $ak_bc = array_pad(explode(' | ', $ak_bz, 4), 4, ''); ?>
<tr><td><?= (int) $ak_bn ?></td><td><?= ak_e($ak_bc[0]) ?></td>
    <td><?= strpos($ak_bc[0], 'Virtu') === 0 && strpos($ak_bc[1], '_') !== false
             ? '<span class="sm-mono">' . ak_e(ak_bs_name($ak_bc[1], $ak_bs_karte)) . '</span>' : ak_e($ak_bc[1]) ?></td>
    <td><?= ak_e($ak_bc[2]) ?></td>
    <td><?= ak_e($ak_bc[3]) ?></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><b><?= ak_e(ak_t('BAUSTEIN.H_TITEL')) ?></b></p>
<ul class="sm-hilfe">
<?php foreach ($ak_bs['hinweise'] as $ak_bh) { ?>
<li><?= ak_t('BAUSTEIN.' . $ak_bh) ?></li>
<?php } ?>
</ul>
<figure class="sm-bild">
<img src="<?= ak_e($ak_bs['bild']) ?>" alt="<?= ak_e(sprintf(ak_t('LOX.BILD_ALT'), $ak_bs['titel'])) ?>" loading="lazy">
<figcaption><?= ak_e(sprintf(ak_t('LOX.BILD_UNTERSCHRIFT'), $ak_bs['kopf'])) ?></figcaption>
</figure>
<p class="sm-hilfe"><?= ak_t('LOX.MUSTERPROJEKT') ?></p>
<?php } ?>
</div>

<div class="sm-step"><b><?= ak_e(ak_t('LOX.S11_TITEL')) ?></b><br>
<?= ak_t('LOX.S11_TEXT') ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('LOX.T_PRUEFUNG')) ?></th><th><?= ak_e(ak_t('LOX.T_ERWARTUNG')) ?></th></tr>
<tr><td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'selftest'))) ?></span></td>
    <td><span class="sm-mono">SELFTEST;OK=1;TOKEN=OK</span></td></tr>
<tr><td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'status', 'anlage' => 1))) ?></span></td>
    <td><?= !empty($ak_cfg['endpunkt_ein']) ? '<span class="sm-mono">ANKER;OK=1;SOC=...</span>'
        : '<span class="sm-mono">ANKER;OK=0;GRUND=ENDPUNKT_AUS</span> (HTTP 403)' ?></td></tr>
<tr><td><span class="sm-mono"><?= ak_e($ak_basis) ?>?aktion=status</span></td>
    <td><span class="sm-mono">FEHLER;OK=0;GRUND=TOKEN</span> (HTTP 403)</td></tr>
<tr><td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'quatsch'))) ?></span></td>
    <td><span class="sm-mono">FEHLER;OK=0;GRUND=UNBEKANNTE_AKTION</span> (HTTP 400)</td></tr>
</table>
</div>
</div>

<?php /* Seit 0.9.32 (Entscheidung 2, E-E21, Entwurf 2.10/3.4): der HTTP-Weg fuer bestehende Anlagen - zugeklappt,
         offen bei endpunkt_ein 1. Der Haken gilt nur dem Lesezweig (status, energie, geraet, anlagen, roh);
         selftest und die Befehle mit Token haengen nicht daran. */ ?>
<details class="sm-alt"<?= !empty($ak_cfg['endpunkt_ein']) ? ' open' : '' ?>>
<summary><b><?= ak_e(ak_t('LOX.ALT_TITEL')) ?></b></summary>
<div class="sm-hinweis"><?= ak_t('LOX.ALT_TEXT') ?></div>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
<input data-role="none" type="hidden" name="save_endpunkt" value="1">
<input data-role="none" type="hidden" name="activetab" value="tab-loxone">
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="endpunkt_ein" value="1" <?= !empty($ak_cfg['endpunkt_ein']) ? 'checked' : '' ?>>
    <?= ak_e(ak_t('LOX.L_ENDPUNKT')) ?>
  </label>
  <div class="sm-hilfe"><?= ak_t('LOX.H_ENDPUNKT') ?></div>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?= ak_e(ak_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>
<div class="sm-step"><b><?= ak_e(ak_t('LOX.S3_TITEL')) ?></b><br>
<?= ak_t('LOX.S3_TEXT') ?>
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('ALLG.EIGENSCHAFT')) ?></th><th><?= ak_e(ak_t('ALLG.WERT')) ?></th></tr>
<tr><td><?= ak_e(ak_t('LOX.T_ADRESSE')) ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'status', 'anlage' => 1))) ?></span></td></tr>
<tr><td><?= ak_e(ak_t('LOX.T_ZYKLUS')) ?></td><td>60 <?= ak_e(ak_t('ALLG.SEKUNDEN')) ?></td></tr>
</table>
<?= ak_t('LOX.S3_BEFEHLE') ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('LOX.T_TITEL')) ?></th><th><?= ak_e(ak_t('LOX.T_BEFEHL')) ?></th>
    <th><?= ak_e(ak_t('LOX.T_EINHEIT')) ?></th><th><?= ak_e(ak_t('LOX.T_BEDEUTUNG')) ?></th></tr>
<?php foreach (ak_felder_zeile('status') as $ak_feld => $ak_info) { ?>
<tr><td><span class="sm-mono">ANKER_1_<?= ak_e($ak_feld) ?></span></td>
    <td><span class="sm-mono"><?= ak_e(ak_check($ak_feld)) ?></span></td>
    <td><?= ak_e($ak_info[0]) ?></td><td><?= ak_t($ak_info[1]) ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-warnung"><?= ak_t('LOX.S3_SEMIKOLON') ?></div>
<div class="sm-warnung"><?= ak_t('LOX.S3_STRICH') ?></div>
<?php if (count($ak_anlagen) > 1) { ?>
<p><b><?= ak_e(ak_t('LOX.MEHRERE_ANLAGEN')) ?></b></p>
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('ALLG.ANLAGE')) ?></th><th><?= ak_e(ak_t('EINST.T_NAME')) ?></th><th><?= ak_e(ak_t('LOX.T_ADRESSE')) ?></th></tr>
<?php foreach ($ak_anlagen as $ak_nr => $ak_an) { ?>
<tr><td><?= ak_e($ak_nr) ?></td><td><?= ak_e($ak_an['name']) ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'status', 'anlage' => (int) $ak_nr))) ?></span></td></tr>
<?php } ?>
</table>
<?php } ?>
</div>

<div class="sm-step"><b><?= ak_e(ak_t('LOX.S4_TITEL')) ?></b><br>
<?= ak_t('LOX.S4_TEXT') ?>
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('ALLG.EIGENSCHAFT')) ?></th><th><?= ak_e(ak_t('ALLG.WERT')) ?></th></tr>
<tr><td><?= ak_e(ak_t('LOX.T_ADRESSE')) ?></td><td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'energie', 'anlage' => 1))) ?></span></td></tr>
<tr><td><?= ak_e(ak_t('LOX.T_ZYKLUS')) ?></td><td>300 <?= ak_e(ak_t('ALLG.SEKUNDEN')) ?></td></tr>
</table>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('LOX.T_BEFEHL')) ?></th><th><?= ak_e(ak_t('LOX.T_EINHEIT')) ?></th><th><?= ak_e(ak_t('LOX.T_BEDEUTUNG')) ?></th></tr>
<?php foreach (ak_felder_zeile('energie') as $ak_feld => $ak_info) { ?>
<tr><td><span class="sm-mono"><?= ak_e(ak_check($ak_feld)) ?></span></td>
    <td><?= ak_e($ak_info[0]) ?></td><td><?= ak_t($ak_info[1]) ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-hinweis"><?= ak_t('LOX.S4_ZEITRAUM') ?></div>
</div>

<div class="sm-step"><b><?= ak_e(ak_t('LOX.S5_TITEL')) ?></b><br>
<?= ak_t('LOX.S5_TEXT') ?>
<?php if (!$ak_geraete) { ?>
<div class="sm-warnung"><?= ak_t('EINST.KEINE_GERAETE') ?></div>
<?php } else { ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('EINST.T_NAME')) ?></th><th><?= ak_e(ak_t('EINST.T_SN')) ?></th>
    <th><?= ak_e(ak_t('LOX.T_ADRESSE')) ?></th></tr>
<?php foreach ($ak_geraete as $ak_sn => $ak_g) { ?>
<tr><td><?= ak_e($ak_g['name']) ?></td><td><span class="sm-mono"><?= ak_e($ak_sn) ?></span></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'geraet', 'sn' => $ak_sn))) ?></span></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('LOX.T_BEFEHL')) ?></th><th><?= ak_e(ak_t('LOX.T_EINHEIT')) ?></th><th><?= ak_e(ak_t('LOX.T_BEDEUTUNG')) ?></th></tr>
<?php foreach (ak_felder_zeile('geraet') as $ak_feld => $ak_info) { ?>
<tr><td><span class="sm-mono"><?= ak_e(ak_check($ak_feld)) ?></span></td>
    <td><?= ak_e($ak_info[0]) ?></td><td><?= ak_t($ak_info[1]) ?></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>
</div>

<div class="sm-step"><b><?= ak_e(ak_t('LOX.S6_TITEL')) ?></b><br>
<?= ak_t('LOX.S6_TEXT') ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('ALLG.EIGENSCHAFT')) ?></th><th><?= ak_e(ak_t('ALLG.WERT')) ?></th></tr>
<tr><td><?= ak_e(ak_t('LOX.T_VA_ADRESSE')) ?></td><td><span class="sm-mono">http://<?= ak_e($ak_host) ?></span></td></tr>
<?php /* Energie-1 C1: wie die Vorlage mit von=loxone (Schreiber-Wache). */ ?>
<tr><td><?= ak_e(ak_t('LOX.T_VA_HAUSLAST')) ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'hauslast', 'anlage' => 1, 'von' => 'loxone'), false)) ?>&amp;watt=&lt;v&gt;</span></td></tr>
<tr><td><?= ak_e(ak_t('LOX.T_VA_MODUS')) ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'modus', 'anlage' => 1, 'wert' => 'eigenverbrauch', 'von' => 'loxone'), false)) ?></span></td></tr>
<tr><td><?= ak_e(ak_t('LOX.T_VA_RESERVE')) ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'reserve', 'anlage' => 1, 'von' => 'loxone'), false)) ?>&amp;prozent=&lt;v&gt;</span></td></tr>
<tr><td><?= ak_e(ak_t('LOX.T_VA_EINSPEISUNG')) ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'einspeisung', 'anlage' => 1, 'wert' => 'aus', 'von' => 'loxone'), false)) ?></span></td></tr>
<tr><td><?= ak_e(ak_t('LOX.T_VA_GRENZE')) ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'einspeisegrenze', 'anlage' => 1, 'von' => 'loxone'), false)) ?>&amp;watt=&lt;v&gt;</span></td></tr>
<tr><td><?= ak_e(ak_t('LOX.T_VA_NOTSTROM')) ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'notstromreserve', 'anlage' => 1, 'von' => 'loxone'), false)) ?>&amp;prozent=&lt;v&gt;</span></td></tr>
<tr><td><?= ak_e(ak_t('LOX.T_VA_PVLIMIT')) ?></td>
    <td><span class="sm-mono"><?= ak_e(ak_adresse(array('aktion' => 'pvlimit', 'von' => 'loxone'), false)) ?>&amp;sn=SN&amp;watt=&lt;v&gt;</span></td></tr>
</table>
</div>
<?= ak_t('LOX.S6_MODI') ?>
<div class="sm-hinweis"><?= ak_t('LOX.VON_HINWEIS') ?></div>
<div class="sm-warnung"><?= ak_t('LOX.S6_WARNUNG') ?></div>
<div class="sm-warnung"><?= ak_t('LOX.S6_UNGEPRUEFT') ?></div>
</div>

<div class="sm-step"><b><?= ak_e(ak_t('LOX.S7_TITEL')) ?></b><br>
<?= ak_t('LOX.S7_TEXT') ?>
</div>

<div class="sm-step"><b><?= ak_e(ak_t('LOX.S9_TITEL')) ?></b><br>
<?= ak_t('LOX.S9_TEXT') ?>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <input data-role="none" type="hidden" name="vorlage" value="status">
    <input data-role="none" type="hidden" name="vorlage_nr" value="1">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit"><?= ak_e(ak_t('LOX.K_VORLAGE')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <input data-role="none" type="hidden" name="vorlage" value="energie">
    <input data-role="none" type="hidden" name="vorlage_nr" value="1">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit"><?= ak_e(ak_t('LOX.K_VORLAGE_ENERGIE')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <input data-role="none" type="hidden" name="vorlage" value="ausgang">
    <input data-role="none" type="hidden" name="vorlage_nr" value="1">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit"><?= ak_e(ak_t('LOX.K_VORLAGE_AUSGANG')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <input data-role="none" type="hidden" name="vorlage" value="alles">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit"><?= ak_e(ak_t('LOX.K_VORLAGE_ALLES')) ?></button>
  </form>
</div>
<div class="sm-warnung"><?= ak_t('LOX.VORLAGE_TOKEN_WARNUNG') ?></div>
<?php if (count($ak_anlagen) > 1 || count($ak_geraete) > 0) { ?>
<p class="sm-hilfe"><?= ak_t('LOX.VORLAGE_EINZELN') ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('LOX.T_SATZ')) ?></th><th><?= ak_e(ak_t('EINST.T_NAME')) ?></th><th>&nbsp;</th></tr>
<?php foreach ($ak_anlagen as $ak_nr => $ak_an) {
    foreach (array('status', 'energie', 'ausgang') as $ak_art) { ?>
<tr><td><?= ak_e(ak_t('LOX.SATZ_' . strtoupper($ak_art))) ?> <?= ak_e($ak_nr) ?></td>
    <td><?= ak_e($ak_an['name']) ?></td>
    <td><form action="index.php" method="post">
      <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
      <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
      <input data-role="none" type="hidden" name="vorlage" value="<?= ak_e($ak_art) ?>">
      <input data-role="none" type="hidden" name="vorlage_nr" value="<?= ak_e($ak_nr) ?>">
      <button data-role="none" class="sm-btn sm-b-technik" style="min-width:150px;" type="submit"><?= ak_e(ak_t('LOX.K_ERZEUGEN')) ?></button>
    </form></td></tr>
<?php } } ?>
<?php foreach ($ak_geraete as $ak_sn => $ak_g) { ?>
<tr><td><?= ak_e(ak_t('LOX.SATZ_GERAET')) ?></td>
    <td><?= ak_e($ak_g['name']) ?> (<span class="sm-mono"><?= ak_e($ak_sn) ?></span>)</td>
    <td><form action="index.php" method="post">
      <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
      <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
      <input data-role="none" type="hidden" name="vorlage" value="geraet">
      <input data-role="none" type="hidden" name="vorlage_sn" value="<?= ak_e($ak_sn) ?>">
      <button data-role="none" class="sm-btn sm-b-technik" style="min-width:150px;" type="submit"><?= ak_e(ak_t('LOX.K_ERZEUGEN')) ?></button>
    </form></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>
</div>

</details>
</div>

<!-- ================= Reiter: Test ================= -->
<div class="sm-seite<?= $ak_tab === 'tab-test' ? ' sm-active' : '' ?>" id="tab-test">
<h2><?= ak_e(ak_t('TEST.H_SELBSTPRUEFUNG')) ?></h2>
<?php /* Eine Legende oben im Reiter (Regeln/04, N13). */ ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= ak_t('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?= ak_t('LEGENDE.TECHNIK') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= ak_t('LEGENDE.AKTION') ?></span>
</div>
<p class="sm-hilfe"><?= ak_t('TEST.EINLEITUNG') ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:36px;">&nbsp;</th><th><?= ak_e(ak_t('TEST.T_FRAGE')) ?></th><th><?= ak_e(ak_t('TEST.T_BEFUND')) ?></th></tr>
<?php if (!$ak_test_offen) { ?>
<tr><td style="text-align:center;"><span style="color:#888;">&#9679;</span></td>
    <td><?= ak_e(ak_t('TEST.F_NUR_OFFEN')) ?></td><td><?= ak_t('TEST.A_NUR_OFFEN') ?></td></tr>
<?php } ?>
<?php foreach ($ak_test_offen ? ak_pruefungen() : array() as $ak_z) { ?>
<tr><td style="text-align:center;"><?php
    if (isset($ak_z['uhr'])) { echo uhr_zeichen($ak_z['uhr']); }
    elseif ($ak_z['stand'] === 1) { echo '<span class="sm-an">&#10004;</span>'; }
    elseif ($ak_z['stand'] === 0) { echo '<span class="sm-aus">&#10008;</span>'; }
    else { echo '<span style="color:#888;">&#9679;</span>'; }
?></td><td><?= $ak_z['frage'] ?></td><td><?= $ak_z['antwort'] ?></td></tr>
<?php } ?>
</table>
</div>

<?php
/* Schreiber der letzten 24 Stunden (Energie-1 C1), je Anlage. Frisch aus den
   Merkern gelesen (LOCK_SH), die Einstellungen aus der Datei - nicht aus der
   X-2-Rueckfuellung. Ueber eine leere Menge wird nicht geurteilt. */
$ak_wtw = ak_wache_einstellungen(ak_config(false));
$ak_wtl = array();
$ak_wtm = array();
foreach (ak_wache_anlagen() as $ak_wnr) {
    list($ak_wzs, $ak_wls) = ak_wache_lesen($ak_wnr);
    if ($ak_wzs === 'merker') {
        $ak_wtm[] = $ak_wnr;
    }
    foreach ($ak_wls as $ak_wx) {
        $ak_wx['anlage'] = $ak_wnr;
        $ak_wtl[] = $ak_wx;
    }
}
usort($ak_wtl, function ($a, $b) {
    return $b['zuletzt'] - $a['zuletzt'];
}); ?>
<h3><?= ak_e(ak_t('TEST.H_WACHE_TABELLE')) ?></h3>
<?php foreach ($ak_wtm as $ak_wnr) { ?>
<div class="sm-fehler"><?= sprintf(ak_t('TEST.A_WACHE_MERKER'), ak_e(ak_wache_datei($ak_wnr))) ?></div>
<?php } ?>
<?php if (!$ak_wtl) { ?>
<div class="sm-hilfe"><?= ak_t('TEST.A_WACHE_TABELLE_LEER') ?></div>
<?php } else { ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= ak_e(ak_t('TEST.T_W_ANLAGE')) ?></th><th><?= ak_e(ak_t('TEST.T_W_KENNUNG')) ?></th><th><?= ak_e(ak_t('TEST.T_W_ABSENDER')) ?></th><th><?= ak_e(ak_t('TEST.T_W_ZUERST')) ?></th><th><?= ak_e(ak_t('TEST.T_W_ZULETZT')) ?></th><th><?= ak_e(ak_t('TEST.T_W_ANZAHL')) ?></th><th><?= ak_e(ak_t('TEST.T_W_ABGEWIESEN')) ?></th><th><?= ak_e(ak_t('TEST.T_W_FENSTER')) ?></th></tr>
<?php foreach ($ak_wtl as $ak_wx) { ?>
<tr><td><?= (int) $ak_wx['anlage'] ?></td>
    <td><?= $ak_wx['von'] !== '' ? '<span class="sm-mono">' . ak_e($ak_wx['von']) . '</span>' : ak_e(ak_t('TEST.W_OHNE_KENNUNG')) ?></td>
    <td><span class="sm-mono"><?= ak_e($ak_wx['ip'] !== '' ? $ak_wx['ip'] : '?') ?></span></td>
    <td><?= ak_e(date('d.m. H:i:s', $ak_wx['erst'])) ?></td>
    <td><?= ak_e(date('d.m. H:i:s', $ak_wx['zuletzt'])) ?></td>
    <td><?= (int) $ak_wx['n'] ?></td>
    <td><?= (int) $ak_wx['abgewiesen'] ?></td>
    <td><?= ak_e(ak_t(abs(time() - $ak_wx['zuletzt']) < 60 * $ak_wtw['wache_fenster_min'] ? 'TEST.W_JA' : 'TEST.W_NEIN')) ?></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>

<h3><?= ak_e(ak_t('TEST.H_LESEN')) ?></h3>
<div class="sm-knopfreihe">
<?php /* Seit 0.9.32 (E-E21): die Lesezweig-Knoepfe nur, wenn der Lesezweig offen ist - sonst antwortete jeder mit 403. */ ?>
<?php if (!empty($ak_cfg['endpunkt_ein'])) { ?>
  <a data-role="none" class="sm-btn sm-b-lesen" href="<?= ak_e(ak_adresse(array('aktion' => 'status', 'anlage' => 1))) ?>" target="_blank"><?= ak_e(ak_t('TEST.K_STATUS')) ?></a>
  <a data-role="none" class="sm-btn sm-b-lesen" href="<?= ak_e(ak_adresse(array('aktion' => 'energie', 'anlage' => 1))) ?>" target="_blank"><?= ak_e(ak_t('TEST.K_ENERGIE')) ?></a>
  <a data-role="none" class="sm-btn sm-b-lesen" href="<?= ak_e(ak_adresse(array('aktion' => 'anlagen'))) ?>" target="_blank"><?= ak_e(ak_t('TEST.K_ANLAGEN')) ?></a>
<?php } ?>
  <a data-role="none" class="sm-btn sm-b-lesen" href="<?= ak_e(ak_adresse(array('aktion' => 'selftest'))) ?>" target="_blank"><?= ak_e(ak_t('TEST.K_SELFTEST')) ?></a>
</div>

<h3><?= ak_e(ak_t('TEST.H_TECHNIK')) ?></h3>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="selbsttest" value="1"><?= ak_e(ak_t('TEST.K_SELBSTTEST')) ?></button>
  </form>
  <a data-role="none" class="sm-btn sm-b-technik" href="<?= ak_e(ak_adresse(array('aktion' => 'roh'))) ?>" target="_blank"><?= ak_e(ak_t('TEST.K_ABBILD')) ?></a>
  <a data-role="none" class="sm-btn sm-b-technik" href="index.php?form=test&amp;rohdaten=1"><?= ak_e(ak_t('TEST.K_ROH')) ?></a>
</div>
<?php if ($ak_testausgabe !== '') { ?>
<div class="sm-pre"><?= ak_e($ak_testausgabe) ?></div>
<?php } ?>

<?php
/* Die Rohdaten der Cloud - mit den ECHTEN Feldnamen.
 *
 * Bis 0.9.6 versprach die Hilfe genau das vom Knopf "Rohdaten als JSON
 * ansehen", und der zeigte das bereits umgesetzte Abbild mit den Namen dieses
 * Plugins. Fuer eine Fassung, deren erklaerter Zweck das Nachmessen der
 * Feldnamen ist, war das die teuerste Luecke.
 *
 * Sie werden NUR hier gezeigt, im angemeldeten Bereich: der Block 'account'
 * traegt die Kontokennung, und der tokengeschuetzte Endpunkt ist im
 * unangemeldeten Bereich erreichbar. */
if (isset($_GET['rohdaten'])) {
    $ak_roh = ak_cache();
    echo '<h3>' . ak_e(ak_t('TEST.H_ROHDATEN')) . '</h3>';
    echo '<div class="sm-warnung">' . ak_t('TEST.ROHDATEN_WARNUNG') . '</div>';
    if (!$ak_roh) {
        echo '<div class="sm-hinweis">' . ak_t('TEST.ROHDATEN_LEER') . '</div>';
    } else {
        echo '<p class="sm-hilfe">' . sprintf(ak_t('TEST.ROHDATEN_STAND'),
            ak_e(date('d.m.Y H:i:s', (int) (isset($ak_roh['ts']) ? $ak_roh['ts'] : 0)))) . '</p>';
        echo '<div class="sm-pre" style="max-height:520px;">'
           . ak_e(json_encode($ak_roh, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
           . '</div>';
    }
}
?>

<h3><?= ak_e(ak_t('TEST.H_SCHALTEN')) ?></h3>
<div class="sm-warnung"><?= ak_t('TEST.SCHALTEN_WARNUNG') ?></div>
<?php if (empty($ak_cfg['steuerung_ein'])) { ?>
<div class="sm-hinweis"><?= ak_t('TEST.SCHALTEN_GESPERRT') ?></div>
<?php } ?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-test">
<div class="sm-feld">
  <label for="test_anlage"><?= ak_e(ak_t('TEST.L_ANLAGE')) ?></label>
  <input data-role="none" type="number" id="test_anlage" name="test_anlage" value="<?= ak_e(ak_eingabe('test', 'test_anlage', '1')) ?>"<?= ak_markierung('test_anlage') ?> min="1" max="99">
</div>
<div class="sm-feld">
  <label for="test_watt"><?= ak_e(ak_t('TEST.L_WATT')) ?></label>
  <input data-role="none" type="number" id="test_watt" name="test_watt" value="<?= ak_e(ak_eingabe('test', 'test_watt', (int) $ak_cfg['hauslast_min'])) ?>"<?= ak_markierung('test_watt') ?> min="-5000" max="5000">
  <div class="sm-hilfe"><?= ak_t('TEST.H_WATT') ?></div>
</div>
<div class="sm-feld">
  <label for="test_prozent"><?= ak_e(ak_t('TEST.L_PROZENT')) ?></label>
  <input data-role="none" type="number" id="test_prozent" name="test_prozent" value="<?= ak_e(ak_eingabe('test', 'test_prozent', '10')) ?>"<?= ak_markierung('test_prozent') ?> min="0" max="100">
  <div class="sm-hilfe"><?= ak_t('TEST.H_PROZENT') ?></div>
</div>
<div class="sm-feld">
  <label for="test_modus"><?= ak_e(ak_t('TEST.L_MODUS')) ?></label>
  <select data-role="none" id="test_modus" name="test_modus"<?= ak_markierung('test_modus') ?>>
<?php foreach (array_keys(ak_modi()) as $ak_mo) { ?>
    <option value="<?= ak_e($ak_mo) ?>"<?= ak_eingabe('test', 'test_modus', '') === $ak_mo ? ' selected' : '' ?>><?= ak_e(ak_t('MODUS.' . strtoupper($ak_mo))) ?></option>
<?php } ?>
  </select>
</div>

<h3><?= ak_e(ak_t('TEST.H_TROCKEN')) ?></h3>
<div class="sm-hinweis"><?= ak_t('TEST.TROCKEN_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label for="test_trocken"><?= ak_e(ak_t('TEST.L_TROCKEN')) ?></label>
  <select data-role="none" id="test_trocken" name="test_trocken">
<?php /* K18 (seit 0.9.32): alle sieben Befehle des Endpunkts. */ ?>
<?php foreach (ak_trocken_aktionen() as $ak_tw => $ak_tk) { ?>
    <option value="<?= ak_e($ak_tw) ?>"<?= ak_eingabe('test', 'test_trocken', 'hauslast') === $ak_tw ? ' selected' : '' ?>><?= ak_e(ak_t($ak_tk)) ?></option>
<?php } ?>
  </select>
  <div class="sm-hilfe"><?= ak_t('TEST.H_TROCKEN_WERTE') ?></div>
</div>
<?php if ($ak_geraete) { ?>
<div class="sm-feld">
  <label for="test_sn"><?= ak_e(ak_t('TEST.L_SN')) ?></label>
  <select data-role="none" id="test_sn" name="test_sn"<?= ak_markierung('test_sn') ?>>
    <option value="">&ndash;</option>
<?php foreach ($ak_geraete as $ak_sn => $ak_g) { ?>
    <option value="<?= ak_e($ak_sn) ?>"<?= ak_eingabe('test', 'test_sn', '') === (string) $ak_sn ? ' selected' : '' ?>><?= ak_e($ak_g['name'] . ' (' . $ak_sn . ')') ?></option>
<?php } ?>
  </select>
</div>
<?php } ?>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="trockenlauf" value="1"><?= ak_e(ak_t('TEST.K_TROCKEN')) ?></button>
</div>

<h3><?= ak_e(ak_t('TEST.H_SCHARF')) ?></h3>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="abruf"><?= ak_e(ak_t('TEST.K_ABRUF')) ?></button>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="hauslast_test"><?= ak_e(ak_t('TEST.K_HAUSLAST')) ?></button>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="modus_test"><?= ak_e(ak_t('TEST.K_MODUS')) ?></button>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="reserve_test"><?= ak_e(ak_t('TEST.K_RESERVE')) ?></button>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="notstrom_test"><?= ak_e(ak_t('TEST.K_NOTSTROM')) ?></button>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="grenze_test"><?= ak_e(ak_t('TEST.K_GRENZE')) ?></button>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="einspeisung_aus"><?= ak_e(ak_t('TEST.K_EINSP_AUS')) ?></button>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="einspeisung_ein"><?= ak_e(ak_t('TEST.K_EINSP_EIN')) ?></button>
</div>
</form>

<?php if ($ak_trockenlauf) { ?>
<h3><?= ak_e(ak_t('TEST.H_TROCKEN_ERGEBNIS')) ?></h3>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:36px;">&nbsp;</th><th><?= ak_e(ak_t('TEST.T_BEFUND')) ?></th></tr>
<?php foreach ($ak_trockenlauf as $ak_z) { ?>
<tr><td style="text-align:center;"><?php
    if ($ak_z[0] === 1) { echo '<span class="sm-an">&#10004;</span>'; }
    elseif ($ak_z[0] === 0) { echo '<span class="sm-aus">&#10008;</span>'; }
    else { echo '<span style="color:#888;">&#9679;</span>'; }
?></td><td><?= ak_e($ak_z[1]) ?></td></tr>
<?php } ?>
</table>
</div>
<?php } ?>

<div class="sm-warnung"><b><?= ak_e(ak_t('TEST.H_UNGEPRUEFT')) ?></b><br><?= ak_t('TEST.UNGEPRUEFT') ?></div>
</div>

<!-- ================= Reiter: Logdateien ================= -->
<div class="sm-seite<?= $ak_tab === 'tab-log' ? ' sm-active' : '' ?>" id="tab-log">
<h2><?= ak_e(ak_t('LOG.H_TITEL')) ?></h2>
<?php /* K8 (seit 0.9.32, Docker-Form): kein loglist_html() mehr - LoxBerry::Log kennt das Protokoll des Dienstes
         nicht (der RotatingFileHandler meldet es nicht an), die Liste darueber blieb leer. Eine Legende oben. */ ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?= ak_t('LEGENDE.AKTION_LOG') ?></span>
</div>
<p class="sm-hilfe"><?= ak_t('LOG.ERKLAERUNG') ?><br>
<span class="sm-mono"><?= ak_e($ak_p['log']) ?></span></p>
<?php if ($ak_logzeilen) { ?>
<div class="sm-log"><?= ak_e(implode("\n", $ak_logzeilen)) ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= ak_t('LOG.LEER') ?></div>
<?php } ?>

<h2><?= ak_e(ak_t('LOG.H_START')) ?></h2>
<p class="sm-hilfe"><?= ak_t('LOG.START_ERKLAERUNG') ?><br>
<span class="sm-mono"><?= ak_e($ak_p['startlog']) ?></span></p>
<?php if ($ak_startlog) { ?>
<div class="sm-log" style="max-height:220px;"><?= ak_e(implode("\n", $ak_startlog)) ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= ak_t('LOG.LEER') ?></div>
<?php } ?>

<form action="index.php" method="post">
<input data-role="none" type="hidden" name="formtoken" value="<?= ak_e($ak_formtoken) ?>">
<input data-role="none" type="hidden" name="activetab" value="tab-log">
<div class="sm-feld">
  <label style="display:inline-flex;align-items:center;gap:8px;">
    <input data-role="none" type="checkbox" name="log_bestaetigt" value="1">
    <?= ak_e(ak_t('LOG.L_BESTAETIGEN')) ?>
  </label>
  <div class="sm-hilfe"><?= ak_t('LOG.H_BESTAETIGEN') ?></div>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="log_leeren" value="1"><?= ak_e(ak_t('LOG.K_LEEREN')) ?></button>
</div>
</form>
</div>

</div><!-- /sm-wrap -->

<script>
(function () {
	var reiter = document.querySelectorAll('.sm-tab');
	function zeige(id) {
		reiter.forEach(function (r) { r.classList.toggle('sm-active', r.dataset.ziel === id); });
		document.querySelectorAll('.sm-seite').forEach(function (s) { s.classList.toggle('sm-active', s.id === id); });
		document.querySelectorAll('input[name="activetab"]').forEach(function (f) { f.value = id; });
		if (history.replaceState) { history.replaceState(null, '', 'index.php?form=' + id.replace('tab-', '')); }
	}
	reiter.forEach(function (r) {
		/* E2 (seit 0.9.32, wie Docker D22): der Reiter Test laedt die Seite neu (index.php?form=test) - geprueft
		   wird nur dort; die uebrigen Reiter schalten ohne Seitenwechsel um. */
		r.addEventListener('click', function (e) {
			if (r.dataset.ziel === 'tab-test') { return; }
			e.preventDefault(); zeige(r.dataset.ziel);
		});
	});
	/* Gruppe 26: Kopierknopf der Namenstabelle (liest nur). */
	document.querySelectorAll('.sm-kopie').forEach(function (k) {
		k.addEventListener('click', function () {
			var t = k.getAttribute('data-kopie') || '';
			if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t); }
			else { var a = document.createElement('textarea'); a.value = t; document.body.appendChild(a); a.select();
			       try { document.execCommand('copy'); } catch (x) {} document.body.removeChild(a); }
		});
	});
	// Der Server hat sm-active bereits gesetzt; dieser Aufruf richtet nur die
	// versteckten activetab-Felder aus und ist ansonsten wirkungslos.
	zeige(<?= json_encode($ak_tab) ?>);
})();
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>
<?php
if ($ak_rahmen) {
    LBWeb::lbfooter();
}
