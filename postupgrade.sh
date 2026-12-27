#!/bin/bash
# Anker SOLIX - postupgrade
# command <TEMPFOLDER> <NAME> <FOLDER> <VERSION> <BASEFOLDER>
#
# Seit 0.9.32 (K9): LoxBerry ruft postinstall.sh bei jedem Einbau selbst
# (plugininstall.pl :1305-1311) und bei einem Upgrade danach dieses Skript
# (:1331-1337). Bis 0.9.31 rief es postinstall.sh ein zweites Mal auf; ein
# Einbaumerker hielt den zweiten Lauf an. Jetzt tut es nur, was ein Upgrade
# zusaetzlich braucht - postinstall.sh hat die Marke "Aktualisierung laeuft"
# beim Beenden schon entfernt:
#
#   1. endpunkt_ein = 1 in die Konfiguration UND ihre Zweitschrift schreiben,
#      wenn eine eingerichtete Datei den Schluessel noch nicht traegt
#      (Entscheidung 2, E-E21): bestehende Anlagen behalten den HTTP-Lesezweig
#      fuer Loxone. Scheitert es, gilt die Lese-Regel ak_uebergang() trotzdem.
#      Geschrieben wird eine Nebendatei (umask 077), die VOR dem Umbenennen
#      geprueft wird (K2: alle Schluessel wie vorher, endpunkt_ein 1), danach
#      0600.
#   2. Die Befehlsbruecke starten, wenn ihre Haken an sind (E-E3) - nach der
#      Marke; solange sie lag, haette sie nicht gestartet. Der Waechter im
#      Minutentakt holt einen ausgelassenen Start binnen 60 s nach.
# [upgrade_daten] Argumente des Installers festhalten und den Baustein laden; am Ende raeumt er den Stand
# [upgrade_daten] fuer den Abbruchfall ab.
UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
[ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"

ARGV3=$3
ARGV5=$5
PFOLDER="${ARGV3:-ankersolix}"
BASE="${ARGV5:-$LBHOMEDIR}"

# Wurzel und Ordnername wie preinstall.sh (Regeln/06): ohne config/plugins,
# data/plugins UND config/system/general.json wird nichts angefasst.
case "$PFOLDER" in
    ''|*/*|.|..) echo "<WARNING> Unzulaessiger Ordnername '$PFOLDER' - nichts ergaenzt."; exit 0 ;;
esac
if [ -z "$BASE" ] || [ ! -d "$BASE/config/plugins" ] || [ ! -d "$BASE/data/plugins" ] \
   || [ ! -f "$BASE/config/system/general.json" ]; then
    echo "<WARNING> Kein LoxBerry-Wurzelverzeichnis erkannt ('$BASE') - nichts ergaenzt."
    exit 0
fi

# ---------- 1. endpunkt_ein festschreiben (E-E21) ----------
if command -v php >/dev/null 2>&1; then
    for CF in "$BASE/config/plugins/$PFOLDER/ankersolix.json" "$BASE/config/plugins/$PFOLDER.backup.ankersolix.json"; do
        [ -f "$CF" ] || continue
        NEU="$CF.neu.$$"
        # Rueckgabe: 0 = Nebendatei geschrieben und geprueft, 1 = nichts zu tun, 2 = Fehler.
        ( umask 077; php -r '
            $roh = @file_get_contents($argv[1]);
            if ($roh === false) { exit(2); }
            $d = json_decode($roh, true);
            if (!is_array($d)) { exit(1); }
            $ein = false;
            foreach (array_keys($d) as $k) { if ((string) $k !== "aktionstoken") { $ein = true; break; } }
            if (!$ein || array_key_exists("endpunkt_ein", $d)) { exit(1); }
            $d["endpunkt_ein"] = 1;
            $j = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($j === false || @file_put_contents($argv[2], $j) !== strlen($j)) { exit(2); }
            $zurueck = json_decode((string) @file_get_contents($argv[2]), true);
            if (!is_array($zurueck) || (int) $zurueck["endpunkt_ein"] !== 1) { exit(2); }
            unset($zurueck["endpunkt_ein"]);
            $alt = $d;
            unset($alt["endpunkt_ein"]);
            exit($zurueck === $alt ? 0 : 2);
        ' -- "$CF" "$NEU" ) 2>/dev/null
        RC=$?
        if [ "$RC" = 0 ] && mv -f "$NEU" "$CF" 2>/dev/null && chmod 600 "$CF" 2>/dev/null; then
            echo "<INFO> Konfiguration ergaenzt: endpunkt_ein=1 in $(basename "$CF") (bestehende Anlage - der"
            echo "<INFO> HTTP-Lesezweig fuer Loxone bleibt erreichbar; abschalten im Reiter Einbindung)."
        elif [ "$RC" = 1 ]; then
            rm -f "$NEU" 2>/dev/null
        else
            rm -f "$NEU" 2>/dev/null
            echo "<WARNING> endpunkt_ein liess sich in $(basename "$CF") nicht ergaenzen - es gilt die"
            echo "<WARNING> Lese-Regel (bestehende Anlage = Lesezweig an)."
        fi
    done
else
    echo "<INFO> php fehlt - endpunkt_ein wird nicht festgeschrieben (die Lese-Regel gilt)."
fi

# ---------- 1b. Konfiguration vervollstaendigen (seit 0.9.41, Regeln/05) ----------
# Fehlende Schluessel einmal mit dem Wert eintragen, den ak_config() liest - ueber
# bin/ak_vervollstaendigen.php und damit ueber ak_lib.php, den einzigen Schreiber.
# Hier und nicht nur beim Dienststart: beim Update startet postinstall.sh den Dienst,
# solange die Marke noch liegt, und waehrend der Marke schreibt die Funktion nichts.
# Hier ist sie fort (trap in postinstall.sh). Aus / heraus, damit kein Arbeitsordner stoert.
AK_VV="$BASE/bin/plugins/$PFOLDER/ak_vervollstaendigen.php"
if command -v php >/dev/null 2>&1 && [ -f "$AK_VV" ] && [ -f "$BASE/config/plugins/$PFOLDER/ankersolix.json" ]; then
    AK_VV_ZEILE=$( (cd / && LBHOMEDIR="$BASE" php "$AK_VV" "$PFOLDER") 2>&1 | tail -n 1)
    case "$AK_VV_ZEILE" in
        *";STAND=ergaenzt;"*)     echo "<OK> Konfiguration vervollstaendigt: ${AK_VV_ZEILE#*SCHLUESSEL=}" ;;
        *";STAND=vollstaendig;"*) echo "<OK> Konfiguration vollstaendig, nichts ergaenzt." ;;
        *";STAND=ohne_merkwort;"*|*";STAND=nicht_eingerichtet;"*|*";STAND=ohne_datei;"*)
            echo "<INFO> Konfiguration nicht vervollstaendigt (noch nicht eingerichtet) - das Speichern in der Oberflaeche schreibt sie vollstaendig." ;;
        *) echo "<WARNING> Konfiguration nicht vervollstaendigt: ${AK_VV_ZEILE:-keine Ausgabe}. Der Dienst versucht es beim naechsten Start erneut." ;;
    esac
fi

# ---------- 2. Die Befehlsbruecke starten (E-E3) ----------
BBSH="$BASE/bin/plugins/$PFOLDER/befehlsbruecke.sh"
if [ -f "$BBSH" ]; then
    BB_AUS=$(timeout 40 bash "$BBSH" start 2>&1 | head -n 1)
    case "$BB_AUS" in
        *gestartet*|*laeuft*) echo "<OK> Befehlsbruecke: $BB_AUS" ;;
        "Haken aus - kein Start.") echo "<INFO> Befehlsbruecke: aus (Reiter MQTT, Haken 'Befehle ueber MQTT annehmen')." ;;
        *) echo "<WARNING> Befehlsbruecke: $BB_AUS - der Minutentakt versucht es erneut." ;;
    esac
fi
# [upgrade_daten] Alles ist zurueckgespielt: den Stand fuer den Abbruchfall abraeumen.
if command -v upgrade_daten_fertig >/dev/null 2>&1; then upgrade_daten_fertig "$UPGD_ORDNER" "$UPGD_WURZEL"; fi
exit 0
