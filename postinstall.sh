#!/bin/bash
# Anker SOLIX - postinstall
# command <TEMPFOLDER> <NAME> <FOLDER> <VERSION> <BASEFOLDER>
#
# Legt an: Konfigurations-, Daten- und Logordner, die Zugangsdatei mit Rechten
# 0600 und die virtuelle Python-Umgebung samt der Bibliothek anker-solix-api.
#
# WICHTIG (PEP 668): Debian 12/13 kennzeichnen die System-Python-Umgebung als
# extern verwaltet. Ein systemweites "pip3 install" wird mit
# "error: externally-managed-environment" abgewiesen - auch mit --user, auch
# als root. Deshalb eine eigene venv, und der Shebang der Skripte zeigt direkt
# darauf. JEDER Rueckgabewert wird geprueft: eine Installation, die "ALLES
# ERLEDIGT" meldet, obwohl die venv fehlschlug, ist schlimmer als ein Abbruch.

# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): vor allem anderen den Datenordner
# [upgrade_daten] aus der Sicherung von preupgrade.sh zurueckspielen, ohne eine Datei der neuen Installation zu
# [upgrade_daten] ueberschreiben. Ohne Sicherung (Neuinstallation) geschieht still nichts.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_zurueck "$3" "$5" "$(dirname "$0")" || :
else
    echo "<WARNING> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - der Datenordner wurde nicht zurueckgespielt."
fi

ARGV3=$3
ARGV5=$5
PFOLDER="${ARGV3:-ankersolix}"
BASE="${ARGV5:-$LBHOMEDIR}"
if [ -z "$BASE" ] || [ ! -d "$BASE" ]; then
    # Ableitung aus dem eigenen Ablageort - LoxBerry::System taugt hier nicht,
    # weil es den Pluginordner aus dem Aufrufort ableitet und aus
    # postinstall.sh heraus ueberall Leerstring liefert.
    SELF=$(cd "$(dirname "$0")" && pwd)
    BASE=$(cd "$SELF/../.." 2>/dev/null && pwd)
fi

SELFDIR=$(cd "$(dirname "$0")" && pwd)
PBIN="$BASE/bin/plugins/$PFOLDER"
PDATA="$BASE/data/plugins/$PFOLDER"
PLOG="$BASE/log/plugins/$PFOLDER"
PCONFIG="$BASE/config/plugins/$PFOLDER"
VENV="$PBIN/venv"

# ---------- Die Marke "Aktualisierung laeuft" ----------
#
# preupgrade.sh hat sie angelegt; dieses Skript ist das letzte Hakenskript
# dieser Linie (postupgrade.sh ruft nur hierher weiter, ein postroot.sh gibt
# es nicht). Entfernt wird sie ueber einen trap und nicht am Dateiende: dieses
# Skript steigt an sieben Stellen mit "exit 1" aus (Architektur, Python, venv,
# pip, Ladeprobe). Ohne den trap bliebe der Dienst nach einer gescheiterten
# Installation eine Stunde gesperrt, ohne dass irgendwo stuende, warum
# (Regeln/06, Nachtrag vom 17.09.2026). In WSL gemessen am 18.09.2026,
# Fall G3b: Abbruch mit Rueckgabewert 1, Marke danach weg.
#
# Der Rueckgabewert wird gerettet und zurueckgegeben - ein EXIT-trap, der mit
# dem Wert seines letzten Befehls endet, macht aus einem Abbruch eine
# gelungene Installation.
MARKE="$BASE/data/plugins/$PFOLDER.upgrade_laeuft"
ak_marke_weg() {
    ak_rc=$?
    rm -f "$MARKE" 2>/dev/null
    return "$ak_rc"
}
trap ak_marke_weg EXIT

# Fassung der Bibliothek. Auf einen Tag festgenagelt, damit eine Installation
# von heute morgen und eine von heute abend dasselbe ergeben. Der Tag v3.6.3
# ist auf der Release-Seite des Projekts nachgesehen, nicht geraten.
LIBTAG="v3.6.3"

# ---------- Genau einmal je Einbau (K9, seit 0.9.32) ----------
# LoxBerry ruft postinstall.sh bei JEDEM Einbau selbst (plugininstall.pl
# :1305-1311) und bei einem Upgrade danach postupgrade.sh (:1331-1337). Bis
# 0.9.31 rief postupgrade.sh dieses Skript ein zweites Mal auf, und ein Merker
# <ordner>.postinstall_lauf neben dem Datenordner hielt den zweiten Lauf an.
# Seit 0.9.32 tut postupgrade.sh nur noch das Eigene (endpunkt_ein, Bruecke) -
# der zweite Lauf und der Merker entfallen; die Deinstallation raeumt einen
# alten Merker weiter weg.
LIBURL="git+https://github.com/thomluther/anker-solix-api.git@${LIBTAG}"

# Die Warteschlange heisst seit 0.9.32 auftraege/ (N1): befehle/ gehoert der
# Befehlsbruecke, die ihn selbst mit 0700 anlegt.
mkdir -p "$PDATA" "$PLOG" "$PCONFIG" "$PDATA/auftraege" "$PDATA/antworten"          "$PDATA/verlauf" "$PDATA/energie" || {
    echo "<FAIL> Ordner konnten nicht angelegt werden."
    exit 1
}
chmod 755 "$PDATA" "$PLOG" "$PCONFIG" 2>/dev/null

# ---------- Konfiguration ----------
[ -f "$PCONFIG/ankersolix.json" ] || ( umask 077 && echo '{}' > "$PCONFIG/ankersolix.json" )
if [ ! -f "$PCONFIG/zugang.json" ]; then
    ( umask 077 && echo '{}' > "$PCONFIG/zugang.json" )
fi
chmod 600 "$PCONFIG/zugang.json"
# Die Konfiguration traegt das Aktionstoken, die Zweitschrift ebenso: bis
# 0.9.21 entstanden beide mit 0644 (am Geraet gemessen 29.09.2026). Bei jeder
# Installation und jedem Upgrade auf 0600 ziehen - das berichtigt auch
# bestehende Anlagen.
chmod 600 "$PCONFIG/ankersolix.json" 2>/dev/null
[ -f "$BASE/config/plugins/$PFOLDER.backup.ankersolix.json" ] \
    && chmod 600 "$BASE/config/plugins/$PFOLDER.backup.ankersolix.json" 2>/dev/null

# ---------- INHALT statt Anfuehrungszeichen ----------
#
# Wortgleich in preupgrade.sh - ein Hakenskript kann sich nichts aus dem
# Plugin-Ordner holen. "Inhalt" heisst: ein lesbares JSON-Objekt MIT dem
# Geheimnis der Datei - in ankersolix.json das Aktionstoken (ohne es erreicht
# der Miniserver den Endpunkt nicht mehr), in zugang.json das Passwort des
# Anker-Kontos (die Oberflaeche kann es nicht loeschen, nur ersetzen: ein
# leeres Passwortfeld laesst das gespeicherte stehen, ak_zugang_speichern()).
#
# Rueckgabe: 0 = traegt Inhalt, 1 = fehlt, leer oder "{}",
#            3 = da, aber ohne Inhalt (kein gueltiges JSON-Objekt oder ohne
#                das Geheimnis), 2 = NICHT PRUEFBAR (kein php).
ak_inhalt() {   # $1 Datei, $2 Art: konf | zugang
    [ -f "$1" ] || return 1
    command -v php >/dev/null 2>&1 || return 2
    php -r '
        $roh = @file_get_contents($argv[1]);
        if ($roh === false) { exit(3); }
        $t = trim($roh);
        if ($t === "" || $t === "{}") { exit(1); }
        $d = json_decode($t, true);
        if (!is_array($d) || count($d) === 0) { exit(3); }
        if ($argv[2] === "zugang") {
            $ok = isset($d["passwort"]) && is_string($d["passwort"]) && $d["passwort"] !== "";
        } else {
            $ok = isset($d["aktionstoken"]) && is_string($d["aktionstoken"])
                  && trim($d["aktionstoken"]) !== "";
        }
        exit($ok ? 0 : 3);
    ' -- "$1" "$2" 2>/dev/null
    ak_ir=$?
    case "$ak_ir" in 0|1|3) return "$ak_ir" ;; esac
    return 2
}

# Sicherung zurueckspielen (uebersteht Update UND Neuinstallation)
#
# Bis 0.9.18 entschied hier  [ ! -s "$CF" ] || ! grep -q '"' "$CF"  - also
# nur, ob IRGENDWO ein Anfuehrungszeichen steht. Eine abgeschnittene Datei hat
# eines, ein {"email":"","passwort":""} ebenso: beide galten als Inhalt, und
# die heile Sicherung kam nicht zurueck. Gemessen: Bestand-2026-09-18/klasse-C,
# Fall 13; Pruefung-AnkerSolix-0.9.19, Faelle C1-C3. Umgekehrt wurde eine
# Sicherung, die selbst nur "{}" traegt, eingespielt und als
# "wiederhergestellt" gemeldet (Fall C7).
#
# Eingespielt wird nur, wenn die Datei KEINEN Inhalt traegt UND die Sicherung
# einen. Ein verdraengter Stand, der nicht bloss leer war, bleibt als
# <datei>.kaputt (0600) liegen. Kopiert wird in eine Nebendatei, die dann
# umbenannt wird; gemeldet wird, was nachgelesen wurde, nicht der
# Rueckgabewert von cp.
#
# Zurueckgespielt wird nur bei einer AKTUALISIERUNG, also wenn die Marke aus
# preupgrade.sh dieses Vorgangs liegt (Befund Installer 1): bis 0.9.21 holte
# eine Neuinstallation Kontopasswort, altes Aktionstoken und die Freigabe
# schreibender Befehle aus liegengebliebenen Zweitschriften zurueck. Ohne
# Marke werden sie nach <name>.alt verschoben - auch damit die Selbstheilung
# der Oberflaeche (ak_config) sie nicht mehr findet - und einmal gemeldet.
# Seit dem B-Nachzug (01.10.2026, X-1) legt sie schon preinstall.sh beiseite,
# BEVOR Oberflaeche und Cron-Datei da sind; dieser Schritt bleibt als
# Rueckfall (etwa wenn preinstall.sh eine Datei nicht verschieben konnte).
BEISEITE=""
for f in ankersolix.json zugang.json; do
    BK="$BASE/config/plugins/$PFOLDER.backup.$f"
    CF="$PCONFIG/$f"
    [ -f "$BK" ] || continue
    case "$f" in zugang.json) ART=zugang ;; *) ART=konf ;; esac
    ak_inhalt "$CF" "$ART"; CF_RC=$?
    [ "$CF_RC" = 0 ] && continue
    if [ ! -f "$MARKE" ]; then
        if mv -f "$BK" "$BK.alt" 2>/dev/null; then
            chmod 600 "$BK.alt" 2>/dev/null
            BEISEITE="$BEISEITE $BK.alt"
        else
            echo "<WARNING> $BK liess sich nicht beiseitelegen und wurde NICHT eingespielt."
        fi
        continue
    fi
    if [ "$CF_RC" = 2 ]; then
        # Ohne php laeuft die Oberflaeche nicht, der Dienst meldet nichts.
        # Wie bis 0.9.18 wird dann nur eine leere Datei ersetzt - ohne Zusage.
        if [ ! -s "$CF" ] || [ "$(tr -d ' \t\r\n' < "$CF" 2>/dev/null)" = "{}" ]; then
            cp -p "$BK" "$CF" 2>/dev/null
            echo "<WARNING> php fehlt - $f wurde UNGEPRUEFT aus der Sicherung kopiert."
        else
            echo "<WARNING> php fehlt - ob $f oder die Sicherung brauchbar ist, liess"
            echo "<WARNING> sich nicht pruefen. Nichts eingespielt; die Sicherung liegt unter $BK."
        fi
        continue
    fi
    ak_inhalt "$BK" "$ART"
    if [ "$?" != 0 ]; then
        echo "<WARNING> Die Sicherung $BK traegt selbst keinen Inhalt"
        echo "<WARNING> (kein gueltiges JSON mit $( [ "$ART" = zugang ] && echo Passwort || echo Aktionstoken ))."
        echo "<WARNING> $f wurde deshalb NICHT daraus zurueckgespielt."
        continue
    fi
    if [ "$CF_RC" = 3 ] && [ ! -e "$CF.kaputt" ]; then
        ( umask 077 && cp "$CF" "$CF.kaputt" ) 2>/dev/null && chmod 600 "$CF.kaputt" 2>/dev/null
    fi
    NEU="$CF.neu.$$"
    # K2 (seit 0.9.32): erst vergleichen, dann umbenennen - bis 0.9.31 stand
    # cmp hinter dem mv: scheiterte der Vergleich, war die Datei schon ersetzt
    # und die Meldung "NICHT zurueckgespielt" falsch.
    if ( umask 077; cp -p "$BK" "$NEU" ) 2>/dev/null && cmp -s "$BK" "$NEU" && mv -f "$NEU" "$CF" 2>/dev/null; then
        echo "<OK> $f aus Sicherung wiederhergestellt."
    else
        rm -f "$NEU" 2>/dev/null
        echo "<WARNING> $f liess sich NICHT aus der Sicherung zurueckspielen."
        echo "<WARNING> Die Sicherung liegt unveraendert unter $BK."
    fi
done
if [ -n "$BEISEITE" ]; then
    echo "<WARNING> Einstellungen einer frueheren Installation wurden nicht uebernommen (keine Aktualisierung), sondern beiseitegelegt:$BEISEITE"
fi
# Rechte NACH jeder Wiederherstellung (K2, seit 0.9.32; Gedaechtnis
# chmod-vor-cp-p): cp -p traegt die Rechte der Quelle mit - ein chmod davor ist
# wirkungslos. Beide Dateien und beide Zweitschriften tragen ein Geheimnis.
chmod 600 "$PCONFIG/zugang.json" "$PCONFIG/ankersolix.json" 2>/dev/null
for f in ankersolix.json zugang.json; do
    [ -f "$BASE/config/plugins/$PFOLDER.backup.$f" ] && chmod 600 "$BASE/config/plugins/$PFOLDER.backup.$f" 2>/dev/null
done

# ---------- Python suchen ----------
# Die Bibliothek verlangt Python 3.12 oder neuer (pyproject: requires-python
# >= 3.12). Auf einem LoxBerry mit Debian 12 (Bookworm) ist das System-Python
# 3.11 - dann gibt es hier KEINE stille Notloesung, sondern eine klare Ansage.
PY=""
for k in python3.14 python3.13 python3.12; do
    if command -v "$k" >/dev/null 2>&1; then PY="$k"; break; fi
done
if [ -z "$PY" ] && command -v python3 >/dev/null 2>&1; then
    if python3 -c 'import sys; sys.exit(0 if sys.version_info >= (3,12) else 1)'; then
        PY="python3"
    fi
fi
if [ -z "$PY" ]; then
    HAVE=$(python3 -V 2>&1 || echo "kein python3")
    echo "<FAIL> Es wurde kein Python 3.12 oder neuer gefunden (gefunden: $HAVE)."
    echo "<FAIL> Die Bibliothek anker-solix-api setzt Python >= 3.12 voraus."
    echo "<FAIL> Abhilfe: LoxBerry auf eine Debian-Fassung mit Python 3.12+ heben"
    echo "<FAIL> (Debian 13 liefert 3.13) oder Python 3.12 zusaetzlich installieren"
    echo "<FAIL> (z. B. Paket python3.12 aus den Backports)."
    echo "<FAIL> Das Plugin bleibt installiert, der Dienst kann aber nicht starten."
    exit 1
fi
echo "<INFO> Verwendetes Python: $PY ($($PY -V 2>&1))"

# ---------- virtuelle Umgebung ----------
BRAUCHBAR=0
if [ -x "$VENV/bin/python3" ]; then
    if "$VENV/bin/python3" -c 'import sys; sys.exit(0 if sys.version_info >= (3,12) else 1)' 2>/dev/null; then
        BRAUCHBAR=1
    fi
fi
if [ "$BRAUCHBAR" -eq 0 ]; then
    rm -rf "$VENV"
    if ! "$PY" -m venv "$VENV"; then
        echo "<FAIL> Virtuelle Umgebung konnte nicht angelegt werden ($VENV)."
        echo "<FAIL> Dafuer wird das Paket python3-venv gebraucht. Es steht in"
        echo "<FAIL> dpkg/apt und wird von LoxBerry als root eingespielt - wenn"
        echo "<FAIL> das nicht geschehen ist, war waehrend der Installation die"
        echo "<FAIL> Paketquelle nicht erreichbar. Abhilfe von Hand:"
        echo "<FAIL>     sudo apt-get update && sudo apt-get install python3-venv"
        exit 1
    fi
    echo "<OK> Virtuelle Umgebung angelegt: $VENV"
fi
if [ ! -x "$VENV/bin/python3" ]; then
    echo "<FAIL> $VENV/bin/python3 fehlt - Abbruch."
    exit 1
fi

timeout 900 "$VENV/bin/python3" -m pip install --disable-pip-version-check --upgrade pip setuptools wheel >/dev/null 2>&1 || \
    echo "<INFO> pip liess sich nicht aktualisieren - wird mit der vorhandenen Fassung versucht."

# Auf 32-Bit-ARM (aeltere Raspberry Pi) gibt es fuer manche Abhaengigkeiten
# kein fertiges Wheel; pip uebersetzt dann selbst und braucht dafuer einen
# C-Uebersetzer. Fehlt er, bricht die Installation mit einer Fehlerwand ab, in
# der die eigentliche Ursache untergeht. Deshalb vorher nachsehen und es
# benennen - abgebrochen wird nicht, denn mit --prefer-binary geht es auf den
# meisten Geraeten trotzdem.
BOGEN=$(dpkg --print-architecture 2>/dev/null || uname -m)
if ! command -v cc >/dev/null 2>&1 && ! command -v gcc >/dev/null 2>&1; then
    echo "<INFO> Architektur $BOGEN, aber kein C-Uebersetzer vorhanden."
    echo "<INFO> Sollte die naechste Zeile mit einem Uebersetzungsfehler abbrechen,"
    echo "<INFO> hilft:  sudo apt install build-essential python3-dev"
fi

if ! command -v git >/dev/null 2>&1; then
    echo "<INFO> git ist nicht vorhanden. anker-solix-api steht NICHT auf PyPI und"
    echo "<INFO> wird mit pip install git+https://... geholt - ohne git bricht der"
    echo "<INFO> naechste Schritt ab. Das Paket steht in dpkg/apt; wurde es nicht"
    echo "<INFO> eingespielt, war die Paketquelle nicht erreichbar."
fi

# ---------- Abhaengigkeiten der Bibliothek ----------
# anker-solix-api bringt seine Abhaengigkeiten NICHT im Paket mit. Die
# pyproject.toml setzt dynamic = ["dependencies"] und fuehrt die Liste unter
# [tool.poetry.dependencies] mit package-mode = false. Gebaut wird das Paket
# aber von setuptools, und das kennt den Poetry-Abschnitt nicht: das fertige
# Wheel traegt KEINE einzige Requires-Dist-Zeile. Nachgemessen am 12.09.2026
# in der dist-info des Geraets - dort steht nur Name, Version und
# Requires-Python.
#
# Folge: "pip install git+..." meldet Erfolg und installiert nur den nackten
# Paketordner. Beim ersten Laden bricht es mit "No module named 'aiohttp'" ab.
# Genau das ist bei der Installation vom 11.09.2026 16:40 geschehen.
#
# Die fuenf Namen und ihre Untergrenzen sind aus der pyproject.toml des Tags
# $LIBTAG abgeschrieben, nicht geraten. python-dotenv wird vom Paket heute
# nicht eingelesen (nur von den Beispielskripten des Projekts) - es steht
# trotzdem hier, weil es zur erklaerten Liste der Bibliothek gehoert.
#
# paho-mqtt seit 0.9.32 nach oben begrenzt (N10): der Dienst benutzt es jetzt
# selbst (Abraeumen mit Ruecklesen, Abnehmer haus/strompreis), und paho 2.0
# brach die Rueckrufe - eine kuenftige 3.x kaeme sonst ungeprueft mit der
# naechsten Installation. Die Liste wird gewollt an Leerzeichen geteilt (fuenf
# Argumente); "<" und "," sind dabei keine Steuerzeichen der Schale.
LIBDEPS="aiohttp>=3.10.11 aiofiles>=25.1.0 cryptography>=3.4.8 paho-mqtt>=2.1.0,<3 python-dotenv>=1.2.1"
echo "<INFO> Installiere die Abhaengigkeiten der Bibliothek ..."
if ! timeout 2400 "$VENV/bin/python3" -m pip install --disable-pip-version-check --no-cache-dir --prefer-binary $LIBDEPS; then
    echo "<FAIL> Die Abhaengigkeiten der Bibliothek liessen sich nicht installieren."
    echo "<FAIL> Betroffen: $LIBDEPS"
    echo "<FAIL> Haeufigste Ursachen: keine Internetverbindung, oder fuer diese"
    echo "<FAIL> Architektur gibt es kein fertiges Wheel und es fehlt der"
    echo "<FAIL> Uebersetzer. Abhilfe von Hand:"
    echo "<FAIL>     sudo apt install build-essential python3-dev"
    exit 1
fi

echo "<INFO> Installiere anker-solix-api $LIBTAG (benoetigt eine Internetverbindung) ..."
# --prefer-binary: lieber ein fertiges Wheel als selbst uebersetzen. Auf
# 32-Bit-ARM (aeltere Raspberry Pi) fehlen fuer manche Abhaengigkeiten die
# vorgebauten Pakete, und ohne Uebersetzer bricht die Installation ab.
if ! timeout 2400 "$VENV/bin/python3" -m pip install --disable-pip-version-check --no-cache-dir --prefer-binary "$LIBURL"; then
    echo "<INFO> Feste Fassung $LIBTAG nicht installierbar - versuche den Hauptzweig."
    if ! timeout 2400 "$VENV/bin/python3" -m pip install --disable-pip-version-check --no-cache-dir --prefer-binary \
        "git+https://github.com/thomluther/anker-solix-api.git@main"; then
        echo "<FAIL> anker-solix-api konnte nicht installiert werden."
        echo "<FAIL> Haeufigste Ursachen: keine Internetverbindung, GitHub nicht"
        echo "<FAIL> erreichbar, oder git fehlt. git steht in dpkg/apt und wird von"
        echo "<FAIL> LoxBerry als root eingespielt. Abhilfe von Hand:"
        echo "<FAIL>     sudo apt-get update && sudo apt-get install git"
        exit 1
    fi
    # Ersatzweg gegangen - und angezeigt, sonst wird aus dem Ersatz unbemerkt
    # der Normalfall.
    echo "<INFO> ERSATZWEG: Es wurde der Hauptzweig statt $LIBTAG installiert."
fi

# Rueckgabewert allein genuegt nicht - es wird nachgesehen, ob sich die
# Bibliothek auch laden laesst.
#
# ACHTUNG beim Namen: die Verteilung heisst "anker-solix-api", der Paketordner
# darin heisst schlicht "api" (top_level.txt der dist-info, nachgemessen am
# 12.09.2026). Bis 0.9.14 stand hier "from anker_solix_api.api import ..." -
# ein Name, den es nie gab. Die Pruefung schlug damit bei JEDER Installation
# fehl, auch bei einer vollstaendig geglueckten.
#
# Die Fehlermeldung wird angezeigt statt verworfen: "laesst sich nicht laden"
# ohne Grund war 0.9.14s zweiter Fehler - die eigentliche Ursache
# (ModuleNotFoundError: aiohttp) stand hinter 2>/dev/null.
if ! LADEFEHLER=$("$VENV/bin/python3" -c 'import aiohttp
from api.api import AnkerSolixApi' 2>&1); then
    echo "<FAIL> anker-solix-api ist installiert, laesst sich aber nicht laden."
    echo "<FAIL> Meldung von Python:"
    echo "$LADEFEHLER" | sed 's/^/<FAIL>     /'
    exit 1
fi
LIBVER=$("$VENV/bin/python3" -c 'import importlib.metadata as m; print(m.version("anker-solix-api"))' 2>/dev/null || echo "unbekannt")
echo "<OK> anker-solix-api geladen, Fassung $LIBVER"
# Die Fassungen der Abhaengigkeiten werden nicht festgenagelt, sondern nur
# nach unten begrenzt - sonst gibt es auf einer Architektur ohne fertiges
# Wheel keinen Weg mehr. Damit eine Installation trotzdem nachvollziehbar
# bleibt, steht hier im Protokoll, was tatsaechlich eingespielt wurde.
echo "<INFO> Eingespielte Abhaengigkeiten:"
"$VENV/bin/python3" -m pip list --format=freeze 2>/dev/null     | grep -iE '^(aiohttp|aiofiles|cryptography|paho-mqtt|python-dotenv)=='     | sed 's/^/<INFO>     /'


# ---------- Rechte ----------
chmod 755 "$PBIN/ankersolix.py" 2>/dev/null
chmod 755 "$PBIN/dienst.sh" 2>/dev/null
# ak_notify.php wird vom Dienst ueber "php <pfad>" aufgerufen, braucht also
# kein Ausfuehrungsrecht - lesbar muss es sein.
chmod 644 "$PBIN/ak_notify.php" 2>/dev/null
# K6/E8 (seit 0.9.32): kein chmod mehr auf uninstall/uninstall im
# Auspackordner und kein chown -R. Der Installer kopiert uninstall/uninstall*
# VOR diesem Skript nach data/system/uninstall/<name> und setzt dort selbst 755
# (plugininstall.pl :1152-1168); chown lief als loxberry ohnehin ins Leere.
chmod 600 "$PCONFIG/zugang.json"

# ---------- Dienst wieder anwerfen ----------
# Der Merker stammt aus preupgrade.sh und sagt, dass der Dienst vor dem
# Upgrade laufen sollte. Bis 0.9.13 gab es ihn nicht: nach jedem Update lag
# das Plugin still, bis jemand von Hand auf "Dienst starten" drueckte - und
# weil `soll_laufen` im abgeraeumten Datenordner lag, griff auch der
# minuetliche Waechter nicht. Uebernommen von Weissware 0.9.18.
#
# Die Marke liegt hier noch - sie faellt erst mit dem trap, also NACH diesem
# Start. Das ist Absicht: waehrend dieser Sekunde kann der Minutentakt laufen,
# und er soll genau jetzt nichts anfangen. "--trotz-marke" ist die Ausnahme
# fuer diesen einen Aufruf. Waere die Marke stattdessen vor dem Start
# entfernt worden, faende ein Waechterlauf zwischen dem "touch" auf
# soll_laufen und dem Erscheinen des Prozesses keinen Dienst und legte einen
# zweiten an. Gemessen am 18.09.2026, Fall G7a: 200 Waechterlaeufe waehrend
# der Installation, danach genau ein Dienst.
LIEF="$BASE/config/plugins/$PFOLDER.backup.lief"
DIENST_LIEF=0
# Nur ein Merker aus DIESEM Vorgang zaehlt (Regeln/06, Ergaenzung 17.09.):
# ohne Upgrade-Marke stammt er aus einer frueheren Installation und startet
# nichts.
if [ -f "$LIEF" ] && [ ! -f "$MARKE" ]; then
    rm -f "$LIEF"
    echo "<INFO> Ein alter Merker \"Dienst lief\" aus einer frueheren Installation"
    echo "<INFO> wurde entfernt; der Dienst wird nicht von selbst gestartet."
fi
if [ -f "$LIEF" ]; then
    DIENST_LIEF=1
    : > "$PDATA/soll_laufen"   # fehlen die Zugangsdaten, macht dienst.sh daraus wartet_auf_zugang
    if [ -x "$PBIN/dienst.sh" ] && "$PBIN/dienst.sh" start --trotz-marke >/dev/null 2>&1; then
        echo "<OK> Der Dienst wurde wieder gestartet."
    else
        echo "<INFO> Der Dienst lief vor dem Upgrade, liess sich aber nicht"
        echo "<INFO> starten. Bitte im Reiter Einstellungen nachsehen."
        rm -f "$PDATA/soll_laufen"
    fi
    rm -f "$LIEF"
fi

# ---------- Befehlsbruecke (seit 0.9.32, E-E3) ----------
# Nur bei einer Neuinstallation - bei einem Update liegt die Marke noch, und
# postupgrade.sh startet nach ihrem Entfernen. Ab Werk ist der Haken aus; dann
# sagt befehlsbruecke.sh "Haken aus".
if [ ! -f "$MARKE" ]; then
    BBSH="$PBIN/befehlsbruecke.sh"
    if [ -f "$BBSH" ]; then
        BB_AUS=$(timeout 40 bash "$BBSH" start 2>&1 | head -n 1)
        case "$BB_AUS" in
            *gestartet*|*laeuft*) echo "<OK> Befehlsbruecke: $BB_AUS" ;;
            "Haken aus - kein Start.") echo "<INFO> Befehlsbruecke: aus (Reiter MQTT, Haken 'Befehle ueber MQTT annehmen')." ;;
            *) echo "<WARNING> Befehlsbruecke: $BB_AUS - der Minutentakt versucht es erneut." ;;
        esac
    fi
fi

# ---------- Schlusszeile ----------
# Dieses Skript laeuft bei der Erstinstallation UND bei jedem Upgrade
# (plugininstall.pl uebergibt kein Kennzeichen). Bis 0.9.19 stand hier nach
# jedem Upgrade "Anker-Zugangsdaten eintragen", obwohl sie oben
# zurueckgespielt worden waren - wer das liest, haelt sie fuer verloren, und
# der Fall, in dem sie es wirklich sind, sieht genauso aus.
# Entschieden wird nach dem INHALT von zugang.json nach dem Zurueckspielen,
# mit derselben Pruefung wie die Sicherung (ak_inhalt: Passwort vorhanden),
# nicht nach der Upgrade-Marke - die sagt "Upgrade", nicht "Zugangsdaten
# sind da". Ist die Rueckholung gescheitert, erscheint die Anleitung. Ohne php
# (Rueckgabe 2) ist das nicht pruefbar; dann steht sie ebenfalls.
# Gemessen am 24.09.2026: Pruefung-AnkerSolix-0.9.20/postinstall_hinweis.md.
#
# "Einstellungen uebernommen" nur, wenn AUCH die Konfiguration Inhalt traegt
# (Befund Installer 5): bis 0.9.21 stand die Zeile auch dann, wenn das
# Aktionstoken verloren war.
ak_inhalt "$PCONFIG/zugang.json" zugang; ZG_RC=$?
ak_inhalt "$PCONFIG/ankersolix.json" konf; KF_RC=$?
if [ "$ZG_RC" = 0 ] && [ "$KF_RC" = 0 ]; then
    echo "<OK> Aktualisierung abgeschlossen, Einstellungen uebernommen (Anker-Zugangsdaten vorhanden)."
    if [ "$DIENST_LIEF" = 0 ]; then
        echo "<INFO> Der Dienst lief vor dem Upgrade nicht und wurde nicht gestartet"
        echo "<INFO> (Reiter Einstellungen)."
    fi
elif [ "$ZG_RC" = 0 ]; then
    echo "<WARNING> Aktualisierung abgeschlossen, aber die Konfiguration wurde NICHT uebernommen (kein Aktionstoken)."
    echo "<WARNING> Beim naechsten Oeffnen der Oberflaeche entsteht ein neues Aktionstoken -"
    echo "<WARNING> die Adressen im Miniserver muessen dann neu eingetragen werden."
    if [ "$DIENST_LIEF" = 0 ]; then
        echo "<INFO> Der Dienst lief vor dem Upgrade nicht und wurde nicht gestartet"
        echo "<INFO> (Reiter Einstellungen)."
    fi
else
    echo "<OK> Installation abgeschlossen."
    echo "<INFO> Bitte die Plugin-Oberflaeche oeffnen, Anker-Zugangsdaten eintragen"
    echo "<INFO> und den Dienst im Reiter Einstellungen starten."
fi
exit 0
