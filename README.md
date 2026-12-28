# LoxBerry-Plugin: Anker SOLIX

Bindet **Anker SOLIX** an Loxone an: Solarbank E1600 (Gen 1), Solarbank 2
(Plus/Pro/AC), Solarbank 3 E2700, Anker Smart Meter, MI80-Wechselrichter,
Smart Plugs, Powerstations (C300 bis F3800), Power Panel und Home Energy
System X1.

> **Fassung 0.9.x — ungeprüft.** Das Plugin wurde ohne Anker-Konto und ohne
> Gerät gebaut. Aufbau, Sprachdateien, Endpunkt und Oberfläche sind geprüft;
> ob die Feldnamen der Cloud-Antwort passen und ob die schreibenden Befehle am
> Gerät die erwartete Wirkung haben, ist es **nicht**. Deshalb 0.9.x und nicht
> 1.0.0. Wer es erprobt, findet im Reiter *Test* den Knopf *Rohdaten der Cloud
> ansehen* — dort stehen die tatsächlichen Feldnamen der eigenen Anlage.
>
> **Neu in 0.9.7 und damit besonders unerprobt:** Netzeinspeisung sperren,
> Einspeisegrenze, Notstromreserve und die Begrenzung des Wechselrichters. Sie
> greifen über `set_station_parm` beziehungsweise `set_device_pv_power` ein.

## Neu in 0.9.55

- **Kein Fehlalarm nach einer Pause:** War der LoxBerry oder der Dienst länger aus, genügte bisher ein einziger gescheiterter Abruf für die Meldung, dass die Anker-Cloud nicht antwortet; nach dem Einrichten ebenso. Jetzt läuft die eingestellte Zeit nach jedem Start neu, und die Meldung kommt frühestens nach drei Abruftakten. Der Healthcheck rechnet mit derselben Grenze.
- **Eine Störung wird nur einmal gemeldet:** Eine andauernde Störung der Anker-Cloud steht einmal in den Benachrichtigungen des LoxBerry, bisher kam sie alle sechs Stunden erneut. Auch ein Neustart oder ein späteres Update meldet sie nicht noch einmal; nur beim Umstieg auf diese Fassung kommt eine gerade laufende Störung einmal neu. Endet die Störung um einen Neustart herum, kommt die Entwarnung trotzdem. Das gilt auch, wenn die Speicherkarte zwischendurch voll ist.
- **Jede neue Störung wird gemeldet:** Fällt die Anker-Cloud kurz nach einer Erholung wieder aus, steht auch das in den Benachrichtigungen. Bisher fehlte die zweite Meldung, wenn die erste keine sechs Stunden her war.
- **Dienst angehalten:** Wer den Dienst mit „Dienst anhalten“ beendet und später wieder startet, bekommt eine Störung, die dann noch besteht, neu gemeldet. Ist sie vorbei, kommt auch keine Entwarnung mehr zu der alten Meldung. Ebenso kommt eine laufende Störung neu, wenn Sie „Störungen in den LoxBerry-Benachrichtigungsbereich legen“ während der Störung aus- und wieder einschalten – es sei denn, eine Ansage oder SignalBot hat sie schon gemeldet.
- **Uhr des LoxBerry ging vor:** Wurde eine vorgehende Uhr richtiggestellt, während die Anker-Cloud nicht antwortete, blieb die Meldung so lange aus, wie die Uhr vorgegangen war. Jetzt zählt die Zeit ab der Richtigstellung.
- **Mehrere Schreiber:** Die wählbare LoxBerry-Meldung der Schreiber-Wache kommt nur noch, wenn ein weiterer Schreiber dazukommt. Bisher kam sie bei jeder Unterbrechung derselben Runde erneut. Vergessen werden die Schreiber erst, wenn einen Tag lang nur einer davon Befehle geschickt hat. Schalten Sie die Meldung ein, während schon mehrere Schreiber Befehle schicken, kommt sie jetzt auch; bisher blieb sie aus.
- **Ansagen und SignalBot:** Hat sich eine Störung schon erledigt, bevor die Meldung hinausgeht, wird sie nicht mehr gesendet. Was während einer laufenden Ansage dazukommt, geht gleich danach hinaus und bleibt nicht liegen. Tritt dieselbe Störung nach einer Entwarnung bald wieder ein und hält an, kommt die zweite Meldung, sobald die eingestellte Sperre („Dieselbe Meldung frühestens wieder nach“) vorbei ist; bisher blieb sie aus. Wird eine Meldung eingeschaltet, während die Störung schon besteht, kommt sie nach der üblichen Wartezeit einmal; bisher blieb sie aus. Ist der MQTT-Broker gerade nicht erreichbar, geht die Meldung an SignalBot hinaus, sobald er wieder da ist; bisher ging sie verloren.
- **LoxBerry gerade überlastet:** Nimmt der LoxBerry eine Ansage, eine Nachricht an SignalBot oder eine Benachrichtigung nicht an, etwa kurz nach einem Stromausfall, versucht es das Plugin in wachsendem Abstand erneut, auch nach einem Neustart. Bisher ging die Meldung dann verloren. Antwortet der Webserver des LoxBerry nicht, warten Steuerbefehle nicht mehr auf die Benachrichtigung; bisher bis zu 15 Sekunden.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.

## Neu in 0.9.54

- **Healthcheck in allen Plugins gleich:** Der Healthcheck läuft jetzt über ein gemeinsames Modul. Die Meldungen gibt es in Deutsch und Englisch, ein Fehler nennt den Namen des Plugins, und bricht die Selbstprüfung ab, steht das da statt eines Fragezeichens. Neu geprüft werden ein Konto ohne Anlage (Warnung) und fehlende Haken im MQTT-Gateway V2 (Hinweis).
- Fehlt in der `general.json` die Angabe, ob das MQTT-Gateway von selbst startet (LoxBerry 3.0), gilt es jetzt wie bei LoxBerry selbst als eingeschaltet. Bisher meldete das Plugin dort zu Unrecht, das Gateway sei aus.
- **Healthcheck:** Startet der Dienst nicht, steht das dort jetzt als Fehler; bisher hieß es, er sei angehalten.
- Fehlende oder beschädigte Zugangsdaten holt die Seite des Plugins beim Öffnen aus der Zweitschrift zurück; der Dienst läuft danach von selbst wieder an.
- Ein geändertes Anker-Passwort steht sofort auch in der Zweitschrift, nicht erst nach dem nächsten Update.
- Fehlten die Zugangsdaten beim Update, läuft der Dienst danach von selbst wieder an, sobald sie da sind.
- Während einer Aktualisierung fassen „Starten“ und „Neu starten“ den Dienst nicht an und sagen es. Die Installation startet ihn am Ende selbst, wenn er vorher lief; „Anhalten“ wirkt weiterhin und gilt auch danach.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 0.9.53

- **Neuer Reiter „Schaubild“:** Er zeigt den Energiefluss zwischen Photovoltaik, Speicher, Haus und Netz, den Ladestand mit der Reserve und den Verlauf von Ladestand und Leistung über 24 Stunden. Hauslast, Betriebsart, Entladegrenze und Einspeisegrenze lassen sich dort je Anlage vorgeben; das Schalten ist ab Werk aus. Ein Probelauf nennt vorher, was gesendet würde und was es aufhielte, und die Seite führt die letzten 20 Befehle auf.
- **Berichtigt – Aufträge aus der Warteschlange:** Lässt sich eine Auftragsdatei nicht aus der Warteschlange nehmen (etwa wegen falscher Dateirechte), wird der Auftrag nicht mehr ausgeführt, sondern im Protokoll gemeldet. Bisher wäre er bei jedem Durchgang erneut ausgeführt worden. Ein Auftrag, dessen Alter sich nicht feststellen lässt, wird verworfen.
- **Berichtigt – Entfernen eines anderen Plugins:** LoxBerry ruft beim Entfernen eines Plugins auch die Entfernungsskripte der Plugins auf, deren Name gleich beginnt. Dieses Plugin prüft jetzt, ob es selbst gemeint ist, und tut sonst nichts.
- Das Dienstskript erkennt das LoxBerry-Verzeichnis nur noch an, wenn darin `config/system/general.json` liegt.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 0.9.52

- **Behoben – Hauslast nach einem Wechsel der Betriebsart:** Dieselbe Hauslast binnen 60 Sekunden galt auch dann als unverändert, wenn dazwischen die Betriebsart gewechselt hatte. Ein Wechsel der Betriebsart verwirft jetzt die gemerkte Hauslast.
- **Behoben – Reihenfolge der Befehle:** Warteten mehrere Befehle gleichzeitig, arbeitete der Dienst sie in zufälliger Reihenfolge ab; aus „aus“ und dann „ein“ konnte „aus“ als letzter Befehl werden. Jetzt gilt die Reihenfolge, in der sie kamen.

## Neu in 0.9.51

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.
- In der Oberfläche fehlte an einzelnen Stellen das Leerzeichen zwischen zwei Angaben, weil PHP den Zeilenumbruch hinter `?>` verschluckt (etwa „Zustandaus“ statt „Zustand aus“); berichtigt.

## Neu in 0.9.49

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php` bzw. `haus_bereiche.py` im Dienst.
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.
- Gemeinsames Sicherungsmodul auf 1.3.0 nachgezogen (Einheitlichkeit, wie in der Welle Lade-Beanstandungen); am Verhalten von „Einstellungen sichern“ und „Einstellungen zurückspielen“ ändert sich nichts.

## Neu in 0.9.48

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).
- Meldung bei abgewiesener Anmeldung (wie Skoda Connect NG 0.9.53 und BYD-Autos 0.9.48): Statt bestimmt „Benutzername oder Passwort stimmen nicht“ nennt das Plugin jetzt den Text des Fehlers (Antwort 401/40200 der Anker-Cloud; E-Mail-Adressen unkenntlich, der Teil einer Adresse hinter `?` oder `#` entfernt, eine Zeile, höchstens 200 Zeichen) und das Passwort des Anker-Kontos als einen möglichen Grund unter mehreren. Ob die Anmeldung an den Zugangsdaten oder an einer Änderung bei Anker scheitert, lässt sich aus dem Fehler allein nicht unterscheiden. Wann die Bibliothek diesen Fehler wirft, ist nicht gemessen.

## Neu in 0.9.47

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 0.9.46

- **Neu – Prüfzeile „Ist die Systemuhr synchron?“ (gemeinsames Uhrmodul):** Der Reiter „Test“ vergleicht die Systemuhr des LoxBerry mit der Kopfzeile Date der Antworten von der Anker-Cloud und meldet nur: Haken bis 30 s Abweichung, gelber Punkt darüber, ohne Messung „nicht feststellbar“. `timedatectl` steht nur als Hinweis dabei. Die letzte Abweichung liegt in `data/plugins/ankersolix/uhr.json`; dafür liest das Plugin bei den Anfragen der Sitzung des Dienstes (aiohttp) die Kopfzeile Date mit, am Abruf selbst ändert sich nichts. Ob eine falsche Uhr die Anmeldung bricht, ist nicht gemessen. Gemessen auf dem Arbeitsrechner: Selbsttest des Moduls unter PHP 7.4, 8.4 und 8.5 und mit Python, Kreuzprobe PHP/Python, Syntax aller geänderten Dateien; der Weg über aiohttp gegen einen Gegenserver in WSL (aiohttp 3.14.5); die Messung gegen die echte Cloud und am Gerät ist nicht gemessen.

## Neu in 0.9.45

- **Behoben – Takt lief während des Updates:** Während einer Aktualisierung ruht jetzt der Minutentakt, bevor irgendetwas angelegt wird. Bis 0.9.44 lief er in der Lücke zwischen dem Löschen der alten Fassung und `postinstall.sh` und legte im Datenordner `befehle/` neu an. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 0.9.44

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (3 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 0.9.43

- **Verhalten geändert – Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.9 statt 1.2.2:**
  - Eine Sicherungsdatei, die ein Editor mit einer unsichtbaren Markierung am Anfang (UTF-8-BOM) gespeichert hat, wird jetzt gelesen wie ohne sie. Bis 0.9.42 wurde sie als nicht lesbare Sicherung abgewiesen.
  - Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weiter weg, werden jetzt aber mit ihrem Namen genannt, nie mit ihrem Wert. Bis 0.9.42 fielen sie still weg.
  - Jede unbekannte Einstellung wird in der Meldung genau einmal genannt.
  - Die übrigen Neuerungen der Modulfassungen bis 1.2.9 betreffen Fähigkeiten, die dieses Plugin nicht nutzt; an ihm ändert sich dadurch nichts.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Sicherungen der früheren Fassungen werden weiter angenommen wie bisher; gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt und 3 Vorfassungen zurückspielt. Am Gerät nicht gemessen.

## Neu in 0.9.42

- **Verhalten geändert – Einstellungen sichern und zurückspielen nach der gemeinsamen Vorlage:** Die Knöpfe „Einstellungen sichern“ und „Einstellungen zurückspielen“ arbeiten jetzt mit demselben Sicherungsmodul (1.2.2) wie die übrigen Plugins dieser Reihe.
  - Die Sicherungsdatei trägt im Kopf das Kennzeichen des Plugins (`_plugin` = `LoxBerry-Plugin-AnkerSolix`) und die Fassung (`_fassung`). Eine Datei eines anderen Plugins und eine Datei ohne Kennzeichen werden als Ganzes abgewiesen. Sicherungen von 0.9.21 bis 0.9.41 werden an ihrem Kopf `_hinweis` erkannt, deutsch wie englisch, und weiter angenommen; die Meldung sagt das. Sicherungen von 0.9.10 bis 0.9.20 hatten keinen Kopf und werden abgewiesen (bis 0.9.41 angenommen).
  - Die Anker-Zugangsdaten stehen in der Sicherungsdatei jetzt im Block `zugang` (E-Mail, Passwort); bis 0.9.41 standen sie flach oben in der Datei. Ältere Sicherungen werden beim Zurückspielen in diese Form gebracht. Die Zugangsdaten gehen wie bisher in `zugang.json` (Rechte 0600), nicht in die Konfiguration.
  - Eine Einstellung, die diese Fassung nicht kennt, wird nicht übernommen und mit ihrem Namen gemeldet, nie mit ihrem Wert – oben in der Datei, in den Blöcken der Sprachansagen und im Block `zugang`. Die übrigen Einstellungen werden zurückgespielt. Bisher wies ein unbekannter Name die ganze Datei ab.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden, auch nicht die E-Mail-Adresse; der bisherige Wert bleibt, und die Meldung nennt den Namen.
  - Fehlt einer Sicherung eine Einstellung, die ihre Fassung noch nicht kannte, behält diese ihren geltenden Wert, und die Meldung nennt sie – jetzt auch die Sprachansagen, die bisher still den geltenden Wert behielten.
  - Die Meldung sagt, was mit dem Abrufdienst geschieht: Er liest die Einstellungen in jedem Durchlauf neu und wird nicht neu gestartet. Bringt die Sicherung andere Zugangsdaten oder ein anderes Land, sagt sie dazu, dass der Dienst beides nur beim Start liest und bis zu einem Neustart mit der bisherigen Anmeldung arbeitet. Bisher sagte die Meldung nichts über den Dienst.
- **Verhalten geändert – Zurückspielen nur mit Haken:** Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Einstellungen zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es. Haken, Text und die Prüfung der hochgeladenen Datei (über das Formular gekommen, höchstens 256 KB) kommen aus dem gemeinsamen Sicherungsmodul und sind in allen Plugins dieser Reihe gleich.
- **Reiter *Einbindung in Loxone* und Hilfe:** Die Texte sagten, das MQTT-Gateway lege die Virtuellen Eingänge in Loxone an. Sie sagen jetzt: die Virtuellen Eingänge in Loxone Config mit genau dem Titel aus der Tabelle anlegen; das Gateway ordnet nur über den Namen zu.
- Unverändert: Eine Datei mit einem unzulässigen Wert ändert gar nichts, alle Beanstandungen werden genannt. Aktionstoken und Zugangsdaten gehören in die Datei, die Sprechtoken nicht; eine Datei mit Sprechtoken wird abgewiesen. Die Zweitschrift zieht mit; verlassene MQTT-Präfixe werden abgeräumt und die Befehlsbrücke wird geschaltet wie beim Speichern im Reiter MQTT.
- Am Gerät nicht gemessen. Gemessen wurde mit einem Prüfstand unter PHP 7.4 und 8.4 auf dem Arbeitsrechner, der über einen Webserver die echten Knöpfe drückt, mit den Sicherungen aller 32 Vorfassungen von 0.9.10 bis 0.9.41.

## Neu in 0.9.41

- **Konfiguration wird nach einem Update vervollständigt:** Fehlen in `ankersolix.json` Einstellungen, die eine neuere Fassung mitbringt, werden sie jetzt einmal in die Datei eingetragen – beim Update durch `postupgrade.sh` und bei jedem Start des Dienstes, bevor er die Konfiguration liest (neu: `bin/ak_vervollstaendigen.php`, geschrieben wird über `ak_lib.php`). Das Protokoll `ankersolix.log` nennt die ergänzten Namen, keine Werte. Bisher ergänzten Oberfläche und Dienst fehlende Einstellungen nur beim Lesen; in die Datei kamen sie erst beim nächsten Speichern in der Oberfläche. Für `mqtt_ein` und `endpunkt_ein` gilt dabei wie bisher die Regel für eingerichtete Bestandsdateien (0 bzw. 1), nicht die Vorgabe einer Neuinstallation: MQTT bleibt aus, wo es aus war, der Lesezweig für Loxone bleibt offen.
- Geschrieben werden die Werte aus der Datei, wie sie dort stehen, plus die fehlenden Vorgaben; Schlüssel, die das Plugin nicht kennt, bleiben stehen, die Zweitschrift zieht mit. Leere Objekte (`{}`) bleiben dabei leere Objekte, oben wie verschachtelt, und werden nicht zu einer leeren Liste (`[]`). Nicht angefasst werden eine fehlende, leere oder unlesbare Datei, eine ohne gültiges Aktionstoken, eine, die außer dem Aktionstoken noch nichts trägt, und jede Datei, solange eine Aktualisierung läuft. Gemessen im Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, dazu ein echter Lauf des Dienststarts (der Abruf bei Anker durch eine Attrappe ersetzt) und von `postupgrade.sh`; am Gerät ist es noch nicht gemessen.

## Neu in 0.9.40

- **Ansage-Brücke des Dienstes:** `bin/ak_ansage.php` nimmt eine LoxBerry-Wurzel nur noch an, wenn `config/plugins`, `data/plugins` und `config/system/general.json` vorhanden sind; sonst antwortet es mit `KENNUNG=WURZEL` und Rückgabewert 1.
- **Gemeinsames Sprachmodul 1.4.3:** Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 0.9.39

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 0.9.38

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Dienst:** Ein unbekannter Schalter von Hand startet nicht mehr den Dauerdienst.
- **Formular:** Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.

## Neu in 0.9.37

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 0.9.36

* **Ansagen auch auf den offenen Dashboard-Tafeln, ab Werk an.** Mit Dashboard ab 0.9.40 und einer offenen Tafel kommt jede Ansage dieses Plugins auch dort an: Gong, Sprache und der Text groß. Ohne Dashboard oder ohne offene Tafel wird das Ziel ohne Fehler übergangen. Ausschalten: Reiter *Einstellungen*, Haken „Auch auf offenen Dashboard-Tafeln ansagen“; ein gespeichertes Aus bleibt. Es gelten dieselben Regeln wie für die Lautsprecher.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 0.9.35

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt *Sprachansagen*, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** die Anker-Cloud antwortet seit längerem nicht und wieder da (nur nach einer angesagten Störung), Rückfall der Betriebsart, weil kein Sollwert mehr kam; nachts schweigt alles davon.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Abschnitt *Sprachansagen* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; dieses Plugin hat nichts Dringendes), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt. Die Testansage spricht immer. Ausgabeart, Ziele und Regeln reisen in der Sicherung mit, das Sprechtoken nie.
* **Der Minutenlauf wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.
* **Berichtigt:** Die Zeilen der Befehlsbrücke im Protokoll tragen das Wort „Befehlsbruecke“ nur noch einmal. Der Leser der Haus-Themen hat jetzt auch beim Lesen eines Pakets eine feste Frist.


## Version 0.9.34

Bilder der Einbindung erneuert: Das Bild der Seite „AnkerSolix“ (Werte) zeigt die neu angeordnete Seite. Sonst keine Änderung gegen 0.9.33.

## Version 0.9.33

Pflegefassung der Nachtwelle (29.10.2026), ohne neue Funktion und ohne Änderung am Verhalten:

* **Befehlsbrücke 1.0.2** (gemeinsame Stammfassung). Die Vorlage „AnkerSolix steuern (MQTT)“ (`VQ_ankersolix_steuern.xml`) baut das Plugin selbst;
  sie kommt jetzt wie die Ausfuhren der Loxone Config mit Windows-Zeilenenden (CRLF). Titel, Adresse und
  Befehle sind unverändert, ein Neuimport ist nicht nötig.
* **Reiter Test, neue Zeile „Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?“** Unter MQTT-Gateway V2
  liest das Plugin `config/system/subscriptions.json` und nennt jeden Datenpunkt der Hakenliste (Reiter MQTT, Anlage 1),
  der dort nicht angehakt ist, und jeden, bei dem „Noncached“ nicht stimmt (`status/ok` braucht es, die übrigen nicht).
  Unter Gateway V1 und bei ausgeschalteter MQTT-Veröffentlichung heißt die Zeile „trifft nicht zu“.

## Version 0.9.32

**Werte und Befehle über das MQTT-Gateway** – die Hausform der übrigen Plugins. Der HTTP-Endpunkt bleibt für
bestehende Anlagen.

* **MQTT ab Werk an** für Neuinstallationen; eine bestehende Anlage behält ihren Stand (ist MQTT aus, sagt es
  die Installation).
* **Lebenszeichen** `status/zaehler`, `status/ok`, `status/alter`, `status/fehler` fest jede Minute – auch
  während die Cloud schweigt. `ok`, `ts` und `fehler` an der Wurzel gehen noch eine Fassung weiter und
  entfallen danach.
* **Ohne Aussage -1** bei Zahlen und `-` bei Texten statt gar nichts; fällt `status/ok` auf 0, gehen die
  Messwerte einmal als -1 hinaus. Neu: `anlageN/monat/*` und `anlageN/jahr/*`.
* **Namenstabelle** im Reiter *Einbindung in Loxone* mit den Titeln der Virtuellen Eingänge (in Loxone Config mit genau diesem Titel anlegen; das Gateway ordnet nur über den Namen zu)
  (`ankersolix_status_ok`, `ankersolix_anlage1_soc` …), Kopierknopf und der Liste der 25 Haken für Gateway V2.
* **Befehle über MQTT** (Befehlsbrücke 1.0.1): Haken „Befehle über MQTT annehmen“ im Reiter MQTT, ab Werk aus;
  `ankersolix/befehl/hauslast`, `modus`, `reserve`, `einspeisung`, `einspeisegrenze`, `notstromreserve`
  (Anlage 2–9: `…/befehl/<nr>/…`) und `abruf`, Antwort unter `…/quittung`. Dieselben Prüfungen wie der HTTP-Weg;
  der Schreiber heißt `mqtt`. Vorlage `VQ_ankersolix_steuern.xml` (ohne Token), die HTTP-Vorlage heißt jetzt
  `VQ_ankersolix_steuern_HTTP.xml` und kennt die Betriebsart **Zeitfenster**.
* **Die Hauslast wirkt bei Solarbank 2 und 3 nur in der Betriebsart Manuell (oder Steckdosen).** Erst
  „modus manuell“, dann die Hauslast – das Plugin lehnt sonst ab und sagt warum (`MODUS_<n>: …`), statt einen
  wirkungslosen Befehl als gesendet zu melden.
* **HTTP-Lesezweig** (`status`, `energie`, `geraet`, `anlagen`, `roh`) nur mit dem Haken
  „HTTP-Lesezweig für Loxone annehmen“ – nach einem Update an, bei einer Neuinstallation aus.
* **Abräumen mit Rücklesen:** beim Ausschalten von MQTT, bei einem neuen Präfix, beim Zurückspielen und bei der
  Deinstallation räumt das Plugin seine zurückbehaltenen Themen am Broker ab und liest nach – auch wenn MQTT
  schon aus war.
* **Strompreis (Anzeige):** Abnehmer von `haus/strompreis` (Reiter Einstellungen, ab Werk aus) – Preis jetzt,
  Rang der Stunde und die günstigsten Stunden neben der Betriebsart „Zeitfenster“. Gesteuert wird damit nichts.
* **LoxBerry-Healthcheck** (`bin/healthcheck`): Zugangsdaten, Dienst, letzter Abruf, Konto ohne Anlage, Wächter, Befehlsbrücke – ohne Cloud.
* Berichtigt: Rechte der Zweitschrift beim Update (0600), Grenzen je Anlage 0–5000 W und gegen den geltenden
  Wert, Protokoll leeren mit Bestätigungshäkchen (beide Logdateien), Hilfelink auf die eigene Wikiseite,
  Tagwahl bleibt im Reiter, Wurzel und Archivschutz der Bibliothek, Port des Webservers für die Selbstprüfung,
  `.kaputt`-Abschrift 0600, Endpunkt ohne PHP-Meldungen und ohne Zwischenspeicher, Deinstallation mit
  Wurzelprüfung, Trockenlauf aller sieben Befehle (PPS „nur lesend“), Wächter legt den Logordner an,
  Zählwerk zählt jede Cloud-Anfrage, Selbstprüfung nur im geöffneten Reiter Test.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät gemessen (im Haus gibt es kein Anker-Gerät).

## Version 0.9.31

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt): der Reiter
„Einbindung in Loxone“ zeigt zwei Baustein-Listen – Werte, Meldungen und Bilanz sowie die
Hauslast-Regelung mit den Einstellungen aus der App – mit zwei Bildern und einer
Schritt-für-Schritt-Anleitung.

* **Befehlsnamen ohne „%“:** In der Vorlage der Steuerbefehle heißen „Entladegrenze setzen (%)“
  und „Notstromreserve setzen (%)“ jetzt „Entladegrenze setzen (Proz)“ und „Notstromreserve
  setzen (Proz)“ (englisch „(pct)“), weil Loxone Config aus „%“ im Namen „_“ macht. Wer die
  Ausgangsvorlage schon eingelesen hat: die beiden Befehle in Config umbenennen oder die Vorlage
  neu einlesen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Version 0.9.30

Baustein-Liste in der Schreibweise des Leitungswerkzeugs.

* **Baustein-Liste (Reiter Einbindung in Loxone):** Die Spalte „Eingänge verbinden mit“ schreibt
  die Verbindungen ohne Pfeil: `#7` statt „I ← #7“ (erster Eingang), `I1 = #9, I2 = #10` statt
  „I1 ← #9, I2 ← #10“, am Analogspeicher `Input = #21, Trigger = #22`. Nur #26 verweist weiter
  in Worten auf die Eingänge aus Schritt 4. Gleiche Bausteine, gleiche Verbindungen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Version 0.9.29

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Die Statuskacheln über den Reitern (Dienst, letzter Abruf, Anlagen, MQTT, Steuerung) bleiben, wie sie sind.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Version 0.9.28

Eingaben mit angehängtem Zeilenumbruch werden abgewiesen (Verbesserungsliste Anker-k1).
Gemessen am ganzen Endpunkt, an der Oberfläche über
`php -S` und an den Bibliotheksfunktionen, je unter PHP 7.4 und 8.5 (Windows, eigene Attrappen); nicht am Gerät,
nicht an einer Anlage.

* **Ein Wert mit angehängtem Zeilenumbruch wird abgewiesen.** Bisher ging z. B. `watt=100%0A` als 100 durch, weil
  die Muster des Endpunkts auf `$` endeten; das passt auch vor einem abschließenden Zeilenumbruch. Jetzt antwortet der
  Endpunkt mit HTTP 400 `FEHLER;OK=0;GRUND=PARAMETER`, wie bei jedem anderen Wert außerhalb des Musters. Das gilt für
  alle sechs Parameter: `anlage`, `sn`, `watt`, `prozent`, `wert`, `zeitraum`.
* Gültige Werte antworten unverändert, Byte für Byte gleich wie vorher (gemessen an sechs Adressen).
* **Auch im Reiter Test** wird ein Wert mit angehängtem Zeilenumbruch abgewiesen und das Feld markiert, statt den
  Befehl einzureihen. Bisher ging z. B. `eigenverbrauch` mit Zeilenumbruch als Betriebsart in die Warteschlange.
  Das gilt für Anlage, Watt, Prozent und Modus.
* Dieselbe Strenge gilt für die übrigen Prüfungen der Oberfläche und der Bibliothek: Verlaufstag, Vorlagennummer,
  Einstellungen, gespeicherte Merker und Dateinamen. Dort ändert sich für den Nutzer nichts, weil die Werte schon
  vorher getrimmt wurden oder keinen Umbruch tragen können.

**In Loxone:** Nichts zu ändern; eine Adresse, die Loxone selbst zusammensetzt, trägt keinen Zeilenumbruch.

## Version 0.9.27

Schreiber-Wache (Energie-1, Entscheidung 25).
Gemessen mit Attrappen unter PHP 7.4 und 8.5 sowie mit echtem Dienst in WSL; nicht am Gerät, nicht an einer echten Anlage.

* **Kennung des Schreibers:** Sollwert-Befehle nehmen ein optionales `&von=<kennung>` an, die Vorlage sendet `von=loxone`. Eine ungültige Kennung wird mit 400 `GRUND=VON` abgewiesen, dabei wird nichts eingereiht.
* **Schreiber-Wache, ab Werk an:** Schreiben innerhalb von 15 Minuten mehrere Schreiber, meldet das Plugin es im Protokoll, im Reiter Test (24 h) und in der Antwort mit `;SCHREIBER=n`. Eine LoxBerry-Meldung dazu ist wählbar und ab Werk aus.
* **„Fremde Schreiber abweisen“, ab Werk aus:** Eingeschaltet antwortet ein nicht erlaubter Schreiber mit 409 `GRUND=FREMDSCHREIBER`, nichts wird eingereiht. Die Rücknahme `modus=eigenverbrauch` wird nie abgewiesen.
* **Merker nicht nutzbar:** Der Befehl geht trotzdem, die Antwort trägt `;WACHE=MERKER`.
* Gleichwert-Bremse, Schrittweite und Rückfall sind unverändert, es gibt kein neues MQTT-Thema.

**In Loxone:** nichts zu tun. Wer die Vorlage neu einliest, bekommt `von=loxone` an den Befehlen.

## Version 0.9.26

Entscheidung 22 (Verbesserungsliste `Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`).
Gemessen an einer Cloud-Attrappe unter PHP 8.3; nicht am Speicher.

* **Rückfall berichtigt:** Der Rückfall (ab Werk aus) misst jetzt die Zeit seit
  dem letzten gültigen Sollwert von Loxone. Auch ein Aufruf mit `UNVERAENDERT=1`
  (gleicher Wert innerhalb 60 s oder innerhalb der Schrittweite) zählt. Bisher
  griff der Rückfall bei gleichbleibendem Sollwert, obwohl Loxone lebte – etwa
  mit den Takt-Bausteinen der Loxone-Vorlage.
* Abgewiesene Aufrufe, Reiter Test und Trockenlauf ohne Senden zählen nicht;
  gesendet wird nichts zusätzlich.
* Ist der Merker unbrauchbar, gilt das bisherige Verhalten: der Rückfall greift
  eher zu früh als nie. Der Reiter Test zeigt das Alter des Merkers.

## Version 0.9.25

Entscheidung 21 (Verbesserungsliste `Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`).
Gemessen an einer Cloud-Attrappe unter PHP 8.3; nicht am Speicher.

* **Hauslast innerhalb der Schrittweite:** Liegt ein neuer Hauslast-Sollwert nur
  innerhalb der Schrittweite neben dem gesetzten, antwortet der Endpunkt
  `SET;OK=1;AKTION=hauslast;UNVERAENDERT=1` mit HTTP 200 statt bisher `OK=0` mit
  HTTP 500. Gesendet wird weiterhin nichts. Das gilt auch, während die
  Schreibbremse greift.
* Ein Wert außerhalb der Schrittweite geht wie bisher hinaus; echte Fehler (Cloud
  lehnt ab, Grenzen, Schreibbremse bei anderem Wert) bleiben Fehler.
* Reiter Test und Trockenlauf zeigen diesen Fall als „nichts gesendet“ statt als
  Ablehnung.

## Version 0.9.24

Verbesserungen aus dem Durchgang (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`, Entscheidungen 16 und 19).
Gemessen an einer Anker-Cloud-Attrappe unter PHP 7.4, 8.3 und 8.5; nicht am Speicher.

* **Neuinstallation:** Alte Zweitschriften werden schon vor dem Kopieren der
  Oberfläche beiseitegelegt (`preinstall.sh`, `.alt`). Bisher galt das alte
  Aktionstoken nach einer Neuinstallation weiter.
* Der Endpunkt schreibt die Konfiguration nie mehr aus der Zweitschrift zurück.
* **Befehlsbremse:** Derselbe Sollwert (modus, reserve, einspeisung,
  einspeisegrenze, notstromreserve, pvlimit, hauslast) je Anlage innerhalb von
  60 s wird nicht erneut gesendet; die Antwort ist `UNVERAENDERT=1` mit HTTP 200
  statt bisher einer Wiederholung oder HTTP 500. Die Schreibbremse bleibt.
* **Nach einer Beanstandung wird nichts gespeichert:** Benutzername und Land werden
  nicht mehr still gekürzt, ein Passwort als Liste wird beanstandet.
* Vorlagenkopf mit Umlaut („überschreibt“).

## Version 0.9.23

Verbesserungen aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen an Attrappen
für Anker-Cloud und Broker unter PHP 7.4, 8.3 und 8.5; nicht am Gerät.

* **Ein Neustart während einer Cloud-Störung behält Anlagen und Geräte.** Bis
  0.9.22 war die Liste danach leer, und der Endpunkt antwortete
  `ANLAGE_UNBEKANNT`. Jetzt gibt es die bekannten Werte mit `OK=0` und ihrem Alter.
  Die Deinstallation räumt alle retained Themen ab (vorher nur eines).
* **Abrufbremse:** `aktion=abruf` höchstens alle 30 s, sonst HTTP 429 mit
  `WARTEN_S`. Der Knopf im Reiter Test geht durch dieselbe Bremse. Ist der
  Merker nicht nutzbar, antwortet der Endpunkt mit 503, statt ungebremst
  weiterzumachen.
* Der Endpunkt protokolliert Abweisungen und schaltende Befehle mit Absender,
  gebremst und mit Zähler, nie mit dem Token.
* Parameter als Liste (`?token[]=…`, `aktion[]=…`) werden sauber mit 403 bzw.
  400 abgewiesen. Unter PHP 8.5 mit eingeschalteter Fehleranzeige kam bis 0.9.22
  HTTP 200 mit PHP-Warnungen; geschaltet wurde auch damals nichts.
* Die Prüfzeilen „Themenliste gegen Sendecode“ und „Suchmuster eindeutig“
  messen jetzt wirklich am Code, statt nur Dateien zu vergleichen.
* Die Kommentare in den Loxone-Vorlagen sind höchstens 40 Zeichen lang, damit
  die Kachelnamen nicht abgeschnitten werden.
* Nach einer Beanstandung stehen die eingetippten Werte wieder im Formular, das
  Feld ist rot umrandet; das Passwort kommt nie zurück. „Einstellungen sichern“
  warnt gelb, wenn die Sicherung beim Zurückspielen abgewiesen würde.

## Version 0.9.22 — Zustände bleiben im Broker, OK merkt einen stehenden Dienst

- **Zustände gehen retained hinaus.** Anlagenzahl, Anlagenname, Betriebsart, Sollwerte, Reserve, Einspeiseschalter
  und -grenze, Firmware und die Erreichbarkeit eines Geräts (`online`) bleiben im Broker stehen; nach einem Neustart von
  Miniserver oder Gateway sind sie sofort wieder da. Messwerte, Tages- und Zählerwerte, Prognose, `ok`, `ts` und `fehler`
  gehen nie retained hinaus. Welche Themen retained sind, zeigt der Reiter MQTT in einer eigenen Spalte; der Reiter Test
  prüft die Tabelle. Bis 0.9.21 ging kein Thema retained hinaus, obwohl der Hinweis das behauptete.
- **Die Deinstallation räumt die zurückbehaltenen Themen ab** (nur unter dem eingestellten Präfix, nur wenn MQTT
  eingeschaltet war; drei Durchgänge, weil der UDP-Eingang des Gateways unter Last Pakete verwirft — bestätigt wird das
  Abräumen nicht).
- **`OK` am Endpunkt ist 0, sobald `ALTER` das Dreifache des Abruftakts übersteigt.** Bisher blieb `OK=1` stehen, auch
  wenn der Dienst seit Stunden nicht mehr lief. `ALTER` ist unverändert. Der Reiter Test benutzt dieselbe Grenze.
- `online` wird nicht mehr als 0 gemeldet, wenn die Cloud den Wert gar nicht liefert; er wird dann nicht gesendet.

**Für bestehende Anlagen:** In Loxone muss nichts geändert werden. Wer den Anzeigenamen der OK-Eingänge in einer neuen
Vorlage sehen will, importiert neu (Loxone Config legt dann neue Bausteine an und überschreibt nichts).

## Version 0.9.21 — volle Karte, Sicherung, Zähler und ein Neustart jede Minute

Durchsicht vom 29.09.2026 mit vier Prüfern (Code, Oberfläche, Installer, MQTT); jeder Punkt ist gemessen
und hat eine Gegenprobe, die an 0.9.20 rot und an 0.9.21 grün ist.

- **Bei voller Speicherkarte gingen alle Einstellungen verloren.** Ein abgeschnitten geschriebener Stand
  galt als Erfolg; danach waren Konfiguration und Zweitschrift unlesbar, das Aktionstoken neu gewürfelt
  (jede Adresse im Miniserver antwortete 403) und das Anker-Passwort leer. Jetzt gilt nur, was ganz
  geschrieben ist und sich so zurücklesen lässt; die Zweitschrift wird erst danach erneuert.
- **Konfiguration und Zweitschrift sind nur noch für das Plugin lesbar (0600).** Beide trugen das
  Aktionstoken und standen mit 0644 da; das Update berichtigt bestehende Anlagen.
- **Das Zurückspielen einer Sicherung prüft jeden Wert** wie das Formular: Typ, Grenzen, Themen-Präfix,
  Aktionstoken. Bisher wurde ein Token als Liste zu `Array` und ein leeres Token still neu gewürfelt. Die
  Sicherung trägt jetzt auch die Anker-Zugangsdaten (wie der Hinweis am Knopf immer schon sagte) und einen
  lesbaren Kopf.
- **Zähler fallen nicht mehr.** Die Energiezähler waren die Summe des Aufbewahrungsfensters und fielen,
  wenn ein Tag herausfiel, ein Tageswert berichtigt oder das Fenster verkleinert wurde — ein Zähler-Baustein
  in Loxone rechnete daraus negative Energie. Jetzt wird nur das Plus fortgeschrieben; bestehende Zähler
  springen nicht.
- **`ALTER` vor dem ersten gelungenen Abruf ist -1**, nicht die Uhrzeit in Sekunden seit 1970, und `OK` ist
  dann 0.
- **Kein Neustart jede Minute ohne Zugangsdaten.** „Dienst starten" vor dem Eintragen der Zugangsdaten
  setzte den Sollmerker, und der Wächter versuchte es jede Minute. Außerdem verhindert eine Startsperre, dass
  Knopf und Wächter gleichzeitig zwei Dienste starten.
- **MQTT:** `anlageN/prognose` wurde nie gesendet (falscher Schlüssel), jetzt schon. Mit „nur Änderungen
  senden" geht alle 30 Minuten der volle Satz hinaus. Ein leerer Text geht als `-` hinaus, nicht leer. Ein
  ungültiges Themen-Präfix wird abgewiesen, statt still gesäubert oder durch `ankersolix` ersetzt zu werden.
- **Die Oberfläche leitet nach jedem Absenden um.** F5 schickte bisher den letzten Knopf noch einmal, etwa
  einen zweiten Schaltbefehl an die Solarbank. Die Meldung reist als Einmalmeldung und erscheint genau
  einmal. Die Zugangsdaten werden nur noch gespeichert, wenn auch alle übrigen Felder gültig sind.
- **Installation und Deinstallation:** eine Neuinstallation spielt keine Zweitschriften einer früheren
  Installation mehr ein (sie werden beiseitegelegt und genannt); das Upgrade meldet den Dienst genau einmal;
  die Deinstallation hält den Dienst an, bevor sie auf Eigenverbrauch zurückstellt, bricht eine hängende
  Rückstellung nach 120 s mit Meldung ab und erkennt `steuerung_ein` auch als `true`.
- **Die Loxone-Vorlage** trägt Einheit, Grenzen und den Kopf, den Loxone Config selbst schreibt; die Titel
  der Eingänge sind unverändert.
- PHP 8.5 meldet keine Verfallswarnungen mehr.

**Für bestehende Anlagen:** Wer die Eingangsvorlage neu importiert, bekommt neue Bausteine neben den alten
(Loxone Config überschreibt nichts); die Titel sind gleich geblieben, nur Einheit und Anzeigename sind neu.

## Version 0.9.20 — die Kachel „MQTT" zeigt das Plugin

- **Die Kachel „MQTT" zeigt jetzt, ob dieses Plugin veröffentlicht.** Bis 0.9.19
  stand dort als großer Wert der Autostart des MQTT-Gateways von LoxBerry, und
  „MQTT ein" las sich, als sende das Plugin — auch wenn es im Reiter MQTT
  ausgeschaltet war. Der Autostart des Gateways steht jetzt klein darunter;
  fehlt der MQTT-Abschnitt in der LoxBerry-Konfiguration, heißt er dort
  „nicht feststellbar" statt „aus".
- **Nach einem Upgrade verlangt das Installationsprotokoll die Zugangsdaten
  nicht mehr neu.** Bis 0.9.19 endete es jedes Mal mit „Anker-Zugangsdaten
  eintragen", auch wenn sie gerade zurückgespielt worden waren; jetzt steht die
  Anleitung nur noch, wenn `zugang.json` danach kein Passwort trägt
  (Erstinstallation oder gescheiterte Rückholung), sonst „Aktualisierung
  abgeschlossen, Einstellungen übernommen".

## Version 0.9.19 — die Sicherung wird nach Inhalt beurteilt, und das Plugin schreibt nur aus der Installation

Gemessen am 18.09.2026 in einem Wegwerfbaum unter Linux (81 Fälle, Prüfstand
`Pruefung-AnkerSolix-0.9.19`; am veröffentlichten Stand 0.9.18 waren 34 davon
rot, jetzt keiner).

**Sichern und Zurückspielen.** Ob eine Datei „Inhalt" trägt, entschieden die
Hakenskripte bisher danach, ob irgendwo ein Anführungszeichen steht. Eine
abgeschnittene Datei hat eines, ein `{"email":"","passwort":""}` ebenso.

- `postinstall.sh` spielte die heile Sicherung deshalb nicht zurück, wenn
  `ankersolix.json` oder `zugang.json` abgeschnitten war oder kein Passwort
  trug. Jetzt heißt Inhalt: ein lesbares JSON-Objekt **mit** Aktionstoken
  bzw. **mit** Passwort. Zurückgespielt wird nur eine Sicherung, die selbst
  Inhalt trägt; ein verdrängter Stand bleibt als `<datei>.kaputt` (0600)
  liegen. Eine Sicherung, die nur `{}` enthält, wird nicht mehr als
  „wiederhergestellt" gemeldet.
- `preupgrade.sh` kopierte ungeprüft **direkt auf** die Sicherung. Eine
  abgeschnittene oder passwortlose Datei verdrängte so die heile Sicherung,
  und ein beim Schreiben abgebrochenes `cp` (volle Karte) hinterließ weder die
  alte noch eine vollständige neue. Jetzt wird nur ein Stand mit Inhalt
  gesichert, über eine Nebendatei, die nachgelesen und dann umbenannt wird.
- `preupgrade.sh` meldet, was geschah: „angehalten" nur, wenn `dienst.sh stop`
  das sagt; die Zusage „wird nach dem Upgrade wieder gestartet" nur, wenn der
  Merker dafür wirklich liegt; die Schlusszeile ist eine Warnung, sobald eine
  Sicherung nicht geschrieben werden konnte.

**Wurzel und Ordnername.** `bin/dienst.sh` rechnete die LoxBerry-Wurzel aus
dem eigenen Ablageort und legte bei **jedem** Aufruf, auch bei `status`, den
Daten- und den Logordner an. Aus einem Prüfarchiv unter
`<Wurzel>/pruefung/ankersolix/bin` entstanden so in der laufenden Anlage die
Ordner `data/plugins/bin` und `log/plugins/bin`; aus einer Kopie des ganzen
Baums lief ein zweiter Dienst am selben Anker-Konto an. Jetzt wird die Wurzel
aus `$LBHOMEDIR` gelesen (sonst aufwärts gesucht, erst zuletzt gerechnet),
angelegt wird nur beim Start, und `start`, `stop`, `restart` und `waechter`
arbeiten nur, wenn das Skript unter `<Wurzel>/bin/plugins/<ordner>` liegt.
`bin/ankersolix.py` hatte dieselbe Rechnung (`SELF.parents[2]`) und ist
ebenso umgestellt; `--selbsttest` läuft weiterhin überall, legt außerhalb der
Installation aber nichts an.

**Zweitinstallation.** Liegt eine zweite Installation unter einem anderen
Ordnernamen (etwa `ankersolix01`) und fehlt ihr Konfigurationsordner — genau
das ist in der Lücke einer Aktualisierung der Fall —, fiel die Oberfläche auf
den Ordner `ankersolix` zurück. Die Sperre während der Aktualisierung sah
dann auf die fremde Marke, und ein Speichern schrieb in die Zugangsdaten des
**anderen** Plugins (die E-Mail des Anker-Kontos war danach leer). In der
Installationslage gilt jetzt allein der eigene Ordnername.

## Version 0.9.18 — während einer Aktualisierung kostete ein Klick das Anker-Passwort

Zwischen `preupgrade.sh` und `postinstall.sh` liegt eine Lücke von rund einer
Minute. In dieser Zeit hat der Installer `config/plugins/ankersolix/` bereits
abgeräumt, die Oberfläche ist aber erreichbar, und der Minutentakt läuft weiter.
Was das für dieses Plugin bedeutet, ist am 18.09.2026 in einem Wegwerfbaum unter
Linux gemessen worden (66 Fälle, Prüfstand `Pruefung-AnkerSolix-0.9.18`):

- Die Oberfläche zeigte in dieser Zeit **zwei leere Kontofelder** an, weil die
  Zugangsdatei gerade gelöscht war. Wer dort auf *Einstellungen speichern*
  drückte, schrieb eine `zugang.json` **ohne Passwort** — und `postinstall.sh`
  spielte die Sicherung danach nicht mehr ein, weil die Datei ja „Inhalt" hatte.
  Das Anker-Kontopasswort war nach dem Update fort (Fall L4d).
- Direkt danach ließ sich der Dienst über den Knopf *Dienst starten* mitten in
  der Aktualisierung anwerfen — mit ebendieser leeren Zugangsdatei (Fall L5b).
- Dasselbe Speichern **außerhalb** der Lücke ist unauffällig (Fall G8c). Der
  Schaden hängt an der Lücke, nicht am Knopf.

`preupgrade.sh` legt deshalb jetzt als **Erstes** die Marke
`data/plugins/ankersolix.upgrade_laeuft` mit der Unixzeit an — neben dem
Datenordner, weil der Installer den Ordner selbst löscht. Solange sie gilt,

- startet `bin/dienst.sh` den Dienst nicht und meldet den Grund,
- zeigt die Oberfläche nur einen Hinweis und nimmt nichts entgegen.

Eine Marke, die älter als eine Stunde ist, aus der Zukunft stammt oder keine
lesbare Zeit enthält, gilt **nicht** — eine abgebrochene Installation darf das
Plugin nicht dauerhaft stilllegen. Lässt sich die Uhr nicht lesen, gilt sie
dagegen sehr wohl: ein Schutz fällt geschlossen aus. `postinstall.sh` entfernt
sie über einen `trap`, also auch nach einem Abbruch, und startet den Dienst als
letzten Schritt ausdrücklich mit `--trotz-marke`; dadurch kann der Minutentakt
in genau dieser Sekunde keinen zweiten Dienst danebenstellen (Fall G7a: 200
Wächterläufe während der Installation, danach genau ein Dienst).

`uninstall/uninstall` räumt die Marke weg und dazu den Merker
`config/plugins/ankersolix.backup.lief`, der bisher liegenblieb und eine spätere
**Neu**installation den Dienst hätte anwerfen lassen.

Der unangemeldete Endpunkt für den Miniserver sperrt **nicht**: er weist
schreibende Befehle ohnehin ab, solange kein Dienst läuft, und ein zusätzlich
abgewiesener Befehl ginge still verloren — ein Virtueller Ausgang wertet die
Antwort nicht aus (Fall L6b).

Im Reiter *Test* steht eine neue Zeile: liegt eine Marke, und wie alt ist sie?
Sie ist nur zu sehen, wenn die Marke nicht mehr gilt — sonst hält die Seite
schon am Eingang an.

Geändert: `preupgrade.sh`, `postinstall.sh`, `uninstall/uninstall`,
`bin/dienst.sh`, `webfrontend/html/ak_lib.php`,
`webfrontend/htmlauth/index.php`, `webfrontend/htmlauth/ak_test.php` und beide
Sprachdateien. Die argumentweise Diensterkennung (0.9.17) und die Rückstellung
der Anlage auf Eigenverbrauch beim Deinstallieren (0.9.16) sind unverändert und
mitgemessen.

## Version 0.9.17 — „angehalten" traf den Falschen und ließ den Richtigen stehen

Das Plugin erkannte seinen eigenen Dienst an einer **Teilzeichenkette** der
Befehlszeile (`grep -qa "ankersolix.py" /proc/<nummer>/cmdline`). Das trifft
jeden Prozess, in dem der Name irgendwo vorkommt — einen Editor mit der Datei
offen, ein Sicherungsskript, das den Ordner durchsucht, den Einmallauf der
eigenen Oberfläche. Und es sah immer nur **eine** Nummer an, nämlich die aus
`data/plugins/ankersolix/dienst.pid`.

Beides ist am 18.09.2026 in einem Wegwerfbaum unter Linux gemessen worden:

- Stand die Nummer eines **fremden** Prozesses in der PID-Datei, meldete
  `dienst.sh status` „laeuft", und `dienst.sh stop` beendete ihn. Dieselbe
  Stelle steckte im Rückfallweg von `preupgrade.sh`, in `uninstall/uninstall`
  und in der Kachel „Dienst läuft" der Oberfläche.
- Liefen **zwei** eigene Dienste — einer ohne PID-Datei, wie ihn der
  Minutenwächter starten kann, während der Installer den Datenordner gerade
  abgeräumt hat —, dann meldete `stop` „angehalten", und einer lief weiter.

Ein Prozess gilt jetzt nur dann als eigener Dienst, wenn seine Befehlszeile aus
**genau zwei** Argumenten besteht: einem Python-Interpreter und dem vollen Pfad
der eigenen `ankersolix.py`. Die Einmalläufe (`--einmal`, `--selbsttest`,
`--vorgaben`, `--freigeben`) haben ein drittes Argument und werden dadurch nicht
mehr getroffen. Gesucht wird zusätzlich über `/proc`, begrenzt auf den Benutzer
des Dienstes, damit auch ein Dienst ohne PID-Datei mitgeht; vor **jedem** Signal
— auch vor dem harten — wird neu nachgesehen, weil Prozessnummern
wiederverwendet werden. `stop` sagt am Ende nicht mehr „angehalten", weil es
etwas geschickt hat, sondern weil danach keiner mehr läuft; sonst nennt es die
Nummern, die stehen geblieben sind.

Geändert: `bin/dienst.sh`, `preupgrade.sh`, `uninstall/uninstall` und
`webfrontend/html/ak_lib.php`. Die Rückstellung der Anlage auf Eigenverbrauch
beim Deinstallieren (0.9.16) ist unverändert.

## Version 0.9.16 — die Deinstallation stellte die Anlage nicht zurück

Der LoxBerry-Installer legt das Deinstallationsskript unter
`data/system/uninstall/ankersolix` ab und übergibt ihm Ordnernamen und
LoxBerry-Wurzel als Argumente. Das Skript leitete den Ordnernamen aber aus
seinem eigenen Ablageort ab und kam dort auf `system` statt `ankersolix`.
Damit lief bei einer Deinstallation **nichts** von dem, wofür es da ist:

- die Rückstellung der Solarbank auf Eigenverbrauch entfiel still, weil die
  Konfiguration nicht gefunden wurde — ein gesetzter Hauslast-Sollwert wäre
  stehen geblieben;
- der Dienst wurde nicht angehalten;
- die Sicherungen neben dem Konfigurationsordner blieben liegen, darunter
  `ankersolix.backup.zugang.json` mit dem Kontopasswort im Klartext.

Ordnername und Wurzel kommen jetzt aus den Argumenten des Installers. Gefunden
am Govee-Plugin, dort am Gerät nachgerechnet; hier im Prüfstand so aufgerufen
wie vom Installer nachgemessen.

Die fünf Symbole tragen wieder die Fassung aus 0.9.15: in 0.9.16 war ein
Herkunftsvermerk (C2PA) eingebettet, die Bildpunkte waren unverändert.

## Version 0.9.15 — die Bibliothek war nie ladbar

**Das Plugin konnte in keiner Fassung vor dieser einen einzigen Wert holen.**
Die Installation vom 11.09.2026 hat es gezeigt: `<FAIL> anker-solix-api ist
installiert, laesst sich aber nicht laden.` Zwei Fehler stecken darin, und
jeder allein hätte genügt.

**Erstens der Name.** Die Verteilung heißt `anker-solix-api`, der Paketordner
darin heißt schlicht `api`. Das Plugin schrieb an drei Stellen
`from anker_solix_api.api import AnkerSolixApi` — ein Name, den es in keiner
Fassung der Bibliothek gab. Nachgemessen in der `top_level.txt` der
`dist-info` am Gerät.

**Zweitens die Abhängigkeiten.** `anker-solix-api` bringt sie nicht mit. Die
`pyproject.toml` führt sie unter `[tool.poetry.dependencies]` mit
`package-mode = false` und setzt `dynamic = ["dependencies"]`; gebaut wird das
Paket aber von setuptools, das den Poetry-Abschnitt nicht kennt. Das fertige
Wheel trägt **keine einzige** `Requires-Dist`-Zeile. `pip install git+…` meldet
darum Erfolg und spielt nur den nackten Paketordner ein. Die erste Zeile von
`api/api.py` lautet `from aiohttp import ClientSession` — und aiohttp war nie
da. `postinstall.sh` installiert jetzt die fünf von der Bibliothek erklärten
Pakete (aiohttp, aiofiles, cryptography, paho-mqtt, python-dotenv) mit den
Untergrenzen aus ihrer eigenen `pyproject.toml`.

**Die Ursache stand hinter `2>/dev/null`.** Die Ladeprüfung verwarf die
Meldung von Python und sagte nur, es gehe nicht. Der eigentliche Satz —
`ModuleNotFoundError: No module named 'aiohttp'` — hätte den Fehler sofort
benannt. Er steht jetzt im Installationsprotokoll, eingerückt unter `<FAIL>`.
Ebenso steht dort, welche Fassungen der Abhängigkeiten tatsächlich eingespielt
wurden: festgenagelt sind sie nicht, sonst gäbe es auf einer Architektur ohne
fertiges Wheel keinen Weg mehr.

`api` ist ein sehr gewöhnlicher Paketname, und der Ordner des Dienstskripts
steht als erster im Suchweg. Legt jemand eine `api.py` daneben, verdeckt sie
die Bibliothek lautlos. Der Selbsttest meldet deshalb nicht mehr nur, **dass**
geladen wurde, sondern **woher** — und nennt aiohttp mit seiner Fassung.

**Und dahinter lag noch ein Fehlalarm.** Kaum lud die Bibliothek zum ersten
Mal, meldete der Selbsttest zwei Einstellungen als wirkungslos: *Pause
zwischen Anfragen* und *Zeitschranke*. Beide werden zur Laufzeit sehr wohl
gesetzt — `drosselung_setzen()` fragt das fertige Objekt, und dort gibt es
`apisession`. Der Selbsttest fragte die **Klasse**, die den Namen nicht kennt,
fiel deshalb immer auf `object` zurück und fand nichts. Er sieht jetzt dort
nach, wo die beiden Wege wohnen: an `AnkerSolixClientSession`. Zwölf von zwölf
Wegen grün, am Gerät gemessen.

Gegengeprüft in einer eigenen venv am Gerät: mit den fünf Paketen und dem
richtigen Namen lädt `AnkerSolixApi`, alle zwölf geprüften Wege sind
vorhanden. Ohne sie nicht. **Am Verhalten gegenüber einer echten Anlage ändert das nichts — hier
steht weiterhin kein Anker-Gerät zum Messen.**

## Version 0.9.14 — der Dienst kommt nach dem Update von selbst zurück

**Das Plugin stand nach jedem Update still.** `dienst.sh stop` entfernt den
Sollmerker `soll_laufen`, der Installer räumt gleich darauf den ganzen
Datenordner ab, und `postinstall.sh` rief an keiner Stelle `start`. Der
minütliche Wächter findet ohne Sollmerker nichts zu tun; die Installation
meldete Erfolg, und die Oberfläche zeigte „gestoppt", als hätte der Betreiber
selbst angehalten. Wer das Plugin nach einem Auto-Update für tot hielt, lag
nicht falsch — es war still abgeschaltet.

`preupgrade.sh` merkt sich jetzt **vor** dem Anhalten, ob der Dienst laufen
sollte, und legt den Merker **neben** den Konfigurationsordner (alles darin und
im Datenordner ist nach `purge_installation` weg). `postinstall.sh` startet ihn
danach wieder und sagt es. Denselben Weg gehen Bewässerung seit 0.9.19 und
Weißware seit 0.9.18.

**Und das Protokoll behauptete etwas, das nicht stimmte.** „Laufender Dienst
angehalten." stand bedingungslos da — auch wenn gar keiner lief. `anhalten()`
gibt in diesem Fall „laeuft nicht" und 0 zurück, und die Antwort ging nach
`/dev/null`. Dasselbe im Rückfallweg, wo eine liegengebliebene PID-Datei
genügte. Beides hängt jetzt an der Tatsache statt am Aufruf.

Geprüft mit `Werkzeuge/preupgrade_meldung_pruefen.py`, das `preupgrade.sh` mit
einer Dienst-Attrappe wirklich ausführt: gegen 0.9.14 grün, gegen 0.9.13 rot.
**Am Verhalten des Dienstes selbst ändert sich nichts.**

## Version 0.9.12 — die zehn Steuerbefehle tragen einen Namen

- **Der Reiter Test sagt jetzt, ob die MQTT-Veröffentlichung dieses Plugins
  eingeschaltet ist.** Bis 0.9.11 stand dort nur der Zustand des MQTT-Gateways
  von LoxBerry — das ist eine Aussage über den LoxBerry, nicht über dieses
  Plugin. Wer die Veröffentlichung ausgeschaltet hatte, sah trotzdem einen
  grünen Haken und konnte am Reiter nicht erkennen, dass nichts an den Broker
  geht. Die neue Zeile steht vor der Gateway-Zeile und ist **grau**, wenn
  ausgeschaltet — das ist eine Entscheidung, kein Fehler. Anlass: derselbe
  Befund an BatterieBMS 0.9.17, dort am Gerät gemessen (`Regeln/04`).

Bis 0.9.11 lieferte die Vorlage der Steuerbefehle **zehn Ausgänge ohne
Beschriftung**.

Loxone Config nimmt den `Comment` einer Vorlage als **Anzeigenamen**. Stand
dort nichts, zeigte Config den Titel. Jetzt steht dort ein Name mit
Gerätevorsatz — die Bausteinsuche des Miniservers kennt den Geräteknoten
nicht, und „Automatik" gibt es auch im Batterie-Plugin.

**Die Titel sind unverändert geblieben** — ein geänderter Titel legt beim
erneuten Import neue Ausgänge **neben** die alten. Wer die Vorlage neu
einliest, bekommt dieselben Ausgänge, nur mit Namen.

Der Vorsatz nennt die **Anlagennummer**, weil bei zwei Speichern sonst
zweimal dieselben zehn Namen in der Bausteinsuche stünden:
`Hauslast setzen (W)` → **SOLIX 1: Hauslast setzen (W)**.

Gemessen: 10 von 10 Titeln und Befehlen byteweise wie in 0.9.11, 0 Ausgänge
ohne Beschriftung (vorher 10), längster Anzeigename 35 Zeichen. Übersetzt
wird nichts Neues — die Beschriftung ist derselbe Text wie im Titel. Im Kopf
der Vorlage steht jetzt außerdem, dass Loxone Config beim Import neu anlegt
und nichts überschreibt.

### Der Dienst konnte sein Protokoll verlieren, ohne dass es auffiel

`log/plugins` liegt auf einer Ramdisk (`/dev/zram0`). Wird sie geleert — beim
Neustart, durch LoxBerrys `log_maint`, oder von Hand —, ist die Datei fort. Ein
`RotatingFileHandler`, der sie beim Start **einmal** geöffnet hat, schreibt
danach bis zum nächsten Neustart in einen gelöschten Inode: keine
Fehlermeldung, keine Datei, kein Hinweis. Auch die Rotation greift dann nicht
mehr.

Diese Fassung benutzt deshalb `WachsameRotation` in `bin/ankersolix.py` — einen
umlaufenden Handler, der vor jeder Zeile Gerätenummer und Inode vergleicht und
nötigenfalls neu öffnet. Die Standardbibliothek hat für den einen Fall den
`WatchedFileHandler` und für den anderen den `RotatingFileHandler`, aber
nichts, was beides kann; deshalb die eigene Klasse.

Auf dem LoxBerry geeicht, vier Prüfungen und in beide Richtungen: schreiben,
nach dem Löschen weiterschreiben, Umlauf bei Überlänge, nach dem Umlauf erneut
löschen. Mit dem alten Handler ist die Zeile nach dem Löschen verloren und
bleibt es, mit dem neuen steht sie in der wieder angelegten Datei. Auf einem
Windows-Arbeitsplatz lässt sich das nicht messen — dort kann eine offene Datei
gar nicht gelöscht werden.

Aufgefallen ist die Bauart am Heimkino-Plugin, dessen Dienst sieben Stunden
ohne Protokolldatei lief, und am laufenden Gerät belegt: der
Midea2Lox-Dienst hielt `midea2lox.log (deleted)` offen, während unter
demselben Namen längst eine neue Datei fortgeschrieben wurde — von außen sah
das Plugin gesund aus. Elf Linien tragen dieselbe Bauart; alle elf sind am
06.09.2026 nachgezogen worden.


## Was sich gegenüber 0.9.6 geändert hat

Reparaturen zuerst — sie betreffen Zusagen, die 0.9.6 gemacht und nicht
gehalten hat:

* **`ALTER` misst jetzt den Abstand zum letzten *erfolgreichen* Abruf.** Bis
  0.9.6 wurde der Zeitstempel in jedem Durchlauf neu gesetzt, auch nach einer
  Fehlerantwort der Cloud. Die Ausfallerkennung, die der Reiter *Einbindung in
  Loxone* beschreibt (Schwelle 300 s), konnte damit **nie** ansprechen: bei
  einer drei Tage langen Störung blieb `ALTER` unter 60.
* **Die Oberfläche braucht kein JavaScript mehr.** `sm-active` setzt jetzt der
  Server. Vorher tat das ausschließlich das Skript am Seitenende — und weil
  `.sm-seite` auf `display: none` steht, war die Seite ohne JavaScript
  vollständig leer.
* **Die Anfragegrenze wirkt.** Das Plugin setzte ein Attribut `endpoint_limit`,
  das es in `anker-solix-api` nicht gibt (dort heißt es `_endpoint_limit`,
  gesetzt wird über die Methode `endpointLimit()`). Das Eingabefeld war ohne
  Wirkung, und ein `except AttributeError: pass` versteckte es. Jetzt wird der
  Weg benannt — und wenn keiner passt, steht das im Protokoll.
* **Die Befehlserkennung zum Abschreiben trägt das führende Semikolon.** Die
  erzeugte Importdatei hatte es, die Tabelle daneben nicht. Ohne Semikolon
  findet `LADEN=` auch die Stelle in `ENTLADEN=`.
* **Der Knopf für die Rohdaten zeigt die Rohdaten.** Bis 0.9.6 zeigte er das
  bereits umgesetzte Abbild mit den Namen dieses Plugins — also genau nicht
  das, was Hilfe und README versprachen.
* **`dpkg/apt` und `uninstall/uninstall`** gibt es jetzt. Ersteres lässt
  LoxBerry `python3-venv` und `git` als root einspielen (`postinstall.sh` läuft
  als Benutzer `loxberry` und kann das nicht); letzteres räumt die Sicherung
  mit dem Anker-Passwort weg, die eine Ebene über dem Konfigurationsordner
  liegt und eine Deinstallation sonst überlebt.
* **Formulare tragen ein Merkmal gegen fremde Absender**, geprüft an einer
  zentralen Stelle vor allen Handlern.
* Beschädigte Konfiguration wird als Fehler behandelt und bleibt als `.kaputt`
  liegen; geschrieben wird über eine Nebendatei mit `rename()`; die Rechte der
  Zugangsdatei entstehen beim Anlegen, nicht hinterher.

Dazu neue Funktionen:

* **Rückfall in eine sichere Betriebsart.** Anker kennt keinen Watchdog. Kommt
  längere Zeit kein Sollwert mehr, stellt das Plugin die Betriebsart selbst
  zurück. Ab Werk **aus**.
* **Schreibbremse und Schrittweite** gegen einen Regelkreis, der die Cloud in
  die 429-Sperre treibt. Verworfene Befehle werden gemeldet, nicht geschluckt.
* **Grenzen je Anlage** statt einer gemeinsamen Ober- und Untergrenze.
* **Abrufumfang einstellbar**: Details, Energiestatistik und Prognose lassen
  sich einzeln abschalten — die wirksamste Bremse gegen HTTP 429.
* **Solarprognose** (Rest-Ertrag des Tages) als eigener Wert.
* **Tagesenergien werden fortgeschrieben**: daraus Monats- und Jahressummen und
  fortlaufende Zählerstände für den Loxone-Energiemonitor. Die Cloud liefert
  nur „heute“, und um Mitternacht fällt der Wert auf 0 zurück.
* **Einspeisung sperren, Einspeisegrenze, Notstromreserve, Wechselrichter
  begrenzen** — die vier neuen, unerprobten Befehle.
* **Trockenlauf** im Reiter *Test*: was der Befehl täte, ohne ihn abzusetzen.
* **Benachrichtigungen** in den LoxBerry-Meldebereich bei anhaltender Störung.
* **Verlauf mit Tagesauswahl** und ein Balkenbild der Tagesenergien. Bis 0.9.6
  hielt der Dienst bis zu 90 Tage vor und zeigte immer nur heute.
* **Vorlagen für alles**: Leistungswerte, Energiewerte, je Gerät, Virtueller
  Ausgang mit den Steuerbefehlen — einzeln oder als ZIP.
* Der Reiter *Test* **ruft den eigenen Endpunkt wirklich auf** und prüft
  zusätzlich, ob Oberfläche, Dienst und Anleitung noch zusammenpassen.

## Anker hat keine lokale API

Anders als beim Marstek-Speicher, dem dieses Plugin nachgebaut ist, gibt es
bei Anker SOLIX **keine lokale Schnittstelle**. Weder die Solarbank noch der
Smart Meter beantworten Anfragen aus dem Heimnetz; sämtliche Werte laufen über
die Anker-Cloud beziehungsweise deren MQTT-Server. Das Plugin meldet sich
deshalb mit den Anker-Zugangsdaten an.

Daraus folgen drei Unterschiede, die man kennen sollte:

* **Zugangsdaten nötig.** Sie liegen in `config/plugins/ankersolix/zugang.json`
  mit den Rechten 0600 — nicht in der Konfiguration, die die Oberfläche
  anzeigt, und nie in der Loxone-Projektdatei.
* **Anfragegrenzen.** Die Energiestatistik ist auf etwa 10–12 Abfragen je
  Minute gedrosselt; darüber antwortet die Cloud mit HTTP 429. Ein Takt unter
  60 s bringt nichts, weil das Gerät die Cloud selbst nur ein- bis alle fünf
  Minuten auffrischt. Wie oft abgewiesen wurde, steht im Reiter *Test*.
* **Kein Watchdog.** Der Marstek-Passivmodus stoppt den Speicher, wenn Loxone
  schweigt. Anker kennt nichts Vergleichbares: ein gesetzter Sollwert bleibt
  stehen. Seit 0.9.7 kann das Plugin die Betriebsart nach einer einstellbaren
  Zeit selbst zurückstellen — das muss man aber ausdrücklich einschalten.

## Aufbau

    bin/ankersolix.py         Abrufdienst (Python, eigene venv)
    bin/ak_notify.php         Meldeweg in den LoxBerry-Meldebereich
    bin/dienst.sh             Start, Stopp, Wächter
    cron/cron.01min           minütlicher Wächter
    dpkg/apt                  python3-venv und git, von LoxBerry als root
    uninstall/uninstall       gibt die Anlage frei und räumt die Sicherungen weg
    webfrontend/htmlauth/     Bedienoberfläche (fünf Reiter)
    webfrontend/html/         Endpunkt für den Miniserver + gemeinsame Bibliothek

Drei Aufgaben, drei Dateien: Die Oberfläche bedient, der Dienst ruft ab, der
Endpunkt bedient den Miniserver. Weder Oberfläche noch Endpunkt sprechen je
selbst mit der Anker-Cloud — sie lesen den Zwischenspeicher und legen Befehle
in einer Warteschlange ab.

## Voraussetzungen

* **Python 3.12 oder neuer.** Die Bibliothek `anker-solix-api` verlangt das
  (`requires-python = ">=3.12"`). Auf Debian 12 (Bookworm) ist das System-Python
  3.11 — dort schlägt die Installation mit einer klaren Meldung fehl, statt
  stillschweigend ein totes Plugin zu hinterlassen. Debian 13 liefert 3.13.
* **Internetverbindung bei der Installation.** `anker-solix-api` steht nicht auf
  PyPI und wird von GitHub geholt (Tag `v3.6.3`), also wird `git` gebraucht.
  Es steht in `dpkg/apt` und wird von LoxBerry als root eingespielt.
* **`python3-venv`.** Systemweites `pip3 install` scheitert auf Debian 12/13 an
  PEP 668 (`externally-managed-environment`); deshalb eine eigene venv unter
  `bin/plugins/ankersolix/venv`. Steht ebenfalls in `dpkg/apt`.
* MQTT-Gateway eingeschaltet, wenn die Werte per MQTT kommen sollen. Es ist seit
  LoxBerry 3 Bestandteil des Systems und wird unter *System → MQTT Gateway*
  aktiviert, nicht nachinstalliert.

## Endpunkte für Loxone

Seit 0.9.32 ist der HTTP-Endpunkt der Weg für **bestehende** Anlagen: Werte kommen über MQTT, Befehle über
die Befehlsbrücke (unten). Der Lesezweig (`status`, `energie`, `geraet`, `anlagen`, `roh`) antwortet nur mit dem
Haken „HTTP-Lesezweig für Loxone annehmen“ (`endpunkt_ein`; nach einem Update an, bei einer Neuinstallation aus),
sonst HTTP 403 `ANKER;OK=0;GRUND=ENDPUNKT_AUS`. `selftest` und die schaltenden Aufrufe mit Token bleiben offen.

Alle Aufrufe brauchen das Token aus dem Reiter *Einbindung in Loxone*. Wie die Bausteine in
Loxone Config verdrahtet werden, zeigt derselbe Reiter mit zwei Baustein-Listen und Bildern aus
dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt).

| Aufruf | Zweck |
|---|---|
| `?token=T&aktion=selftest` | Token prüfen, **ohne dass etwas geschieht** |
| `?token=T&aktion=status&anlage=N` | `ANKER;OK=..;SOC=..;PV=..;LADEN=..;ENTLADEN=..;BATP=..;AUSGANG=..;HAUS=..;NETZBEZUG=..;NETZEINSP=..;SOLL=..;MODUS=..;RESERVE=..;EINSPEISUNG=..;GRENZE=..;PROGNOSE=..;GERAETE=..;ALTER=..` |
| `?token=T&aktion=energie&anlage=N[&zeitraum=tag\|monat\|jahr]` | Tages-, Monats- oder Jahreswerte, dazu die fortlaufenden Zählerstände |
| `?token=T&aktion=geraet&sn=SN` | Werte eines einzelnen Geräts |
| `?token=T&aktion=anlagen` | Liste der erkannten Anlagen |
| `?token=T&aktion=roh` | umgesetztes Abbild als JSON |
| `?token=T&aktion=hauslast&watt=W` | Ausgangsleistung setzen |
| `?token=T&aktion=modus&wert=…` | `eigenverbrauch`, `steckdosen`, `manuell`, `zeitplan`, `smart`, `zeitfenster` |
| `?token=T&aktion=reserve&prozent=P` | Entladegrenze setzen |
| `?token=T&aktion=einspeisung&wert=ein\|aus` | Netzeinspeisung freigeben oder sperren |
| `?token=T&aktion=einspeisegrenze&watt=W` | Einspeisegrenze setzen |
| `?token=T&aktion=notstromreserve&prozent=P` | Notstromreserve setzen |
| `?token=T&aktion=pvlimit&sn=SN&watt=W` | Wechselrichter begrenzen (MI80, 0–800 W) |
| `?token=T&aktion=abruf` | sofort abrufen statt auf den Takt zu warten |
| `…&von=<kennung>` | an jedem Sollwert-Befehl oben optional: Herkunft für die Schreiber-Wache (siehe unten) |

**Ein Strich als Wert** heißt: die Cloud hat dieses Feld nicht geliefert. Es
wird bewusst keine 0 gesendet — eine 0 wäre eine stille Falschaussage. Loxone
behält dann den letzten gültigen Wert; deshalb gehören `ALTER` und `OK` immer
mit ausgewertet.

Schaltende Aufrufe antworten mit `SET;OK=…`: `1` erledigt, `0` abgelehnt (mit
Grund), `2` eingereiht, aber innerhalb der Wartezeit ohne Antwort — also
Ergebnis unbekannt. Ein Erfolg, den niemand geprüft hat, wird nie gemeldet.

Derselbe Sollwert (`hauslast`, `modus`, `reserve`, `einspeisung`,
`einspeisegrenze`, `notstromreserve`, `pvlimit`, je Anlage und Seriennummer)
wird innerhalb von 60 s **nicht erneut gesendet**; die Antwort lautet dann
`SET;OK=1;AKTION=…;UNVERAENDERT=1;SEIT_S=…`. Gemerkt wird nur ein Befehl, den
der Dienst bestätigt hat (`OK=1`). Ein anderer Wert geht sofort hinaus,
Schreibbremse und Schrittweite des Dienstes gelten weiter. Befehle aus dem
Reiter *Test* werden nie unterdrückt.

Liegt ein `hauslast`-Wert nur innerhalb der eingestellten **Schrittweite**
neben dem gesetzten Sollwert, sendet der Dienst ebenfalls nichts. Das ist kein
Fehler: die Antwort lautet `SET;OK=1;AKTION=hauslast;UNVERAENDERT=1;MELDUNG=…`
(HTTP 200, ohne `SEIT_S`), auch während die Schreibbremse greift.

Der **Rückfall** greift seit 0.9.38 **einmal je Ausfall**, auch über einen Neustart des Dienstes hinweg. Was Sie danach in der Anker-App einstellen, bleibt, bis wieder ein Sollwert von Loxone kam oder das Plugin einen Schreibbefehl gesendet hat; erst der nächste Ausfall löst ihn wieder aus. Scheitert er an der Cloud, versucht er es im selben Abstand erneut, nur für die Speicher, die noch ausstehen.

Der **Rückfall** (Reiter *Einstellungen*, ab Werk aus) misst die Zeit seit dem
letzten gültigen Sollwert von Loxone, nicht nur seit dem letzten gesendeten:
auch eine Antwort mit `UNVERAENDERT=1` (gleicher Wert innerhalb 60 s oder
innerhalb der Schrittweite) zählt. Abgewiesene Aufrufe (Token, Parameter,
Grenzen, Schreibbremse, Steuerung aus) zählen nicht, ebenso wenig Reiter *Test*
und Trockenlauf, solange sie nichts senden; ein gesendeter Befehl setzt den
Rückfall wie bisher zurück. Gesendet wird dadurch nichts zusätzlich. Lässt sich
der Merker `sollwert_empfangen` nicht lesen oder schreiben, misst der Rückfall
wie bisher nur am letzten gesendeten Befehl – er greift dann eher zu früh als
nie. Die Zeile *Rückfall* im Reiter *Test* nennt das Alter des Merkers.

### Schreiber-Wache

Jeder Sollwert-Befehl (`hauslast`, `modus`, `reserve`, `einspeisung`,
`einspeisegrenze`, `notstromreserve`, `pvlimit`) darf `&von=<kennung>` tragen
(1 bis 32 Zeichen aus Buchstaben, Ziffern, `_` und `-`); die Loxone-Vorlage
setzt `von=loxone`. Bekannte Kennungen der übrigen Hausplugins sind
`einspeisebremse`, `awattar` und `evcc`. Der Endpunkt merkt sich je Anlage
Kennung und Absenderadresse. Eine ungültige Kennung (auch leer oder als Liste)
wird mit HTTP 400 `SET;OK=0;AKTION=…;GRUND=VON` abgewiesen, und nichts wird
eingereiht; eine Adresse ohne `von` geht immer und erscheint als „ohne
Kennung“. `aktion=abruf` und die lesenden Aufrufe beachten `von` nicht.

* **Melden (ab Werk an):** Schicken innerhalb des Zeitfensters (ab Werk 15 min,
  einstellbar 1–120) mehrere Schreiber Befehle an dieselbe Anlage, steht das
  gebremst im Protokoll, im Reiter *Test* (Tabelle „Schreiber der letzten 24
  Stunden“) und in jeder weiteren Antwort als `;SCHREIBER=n`. Abgewiesen wird
  nichts. Auf Wunsch kommt eine LoxBerry-Meldung dazu, sobald neue Schreiber
  hinzukommen (ab Werk aus).
* **Fremde Schreiber abweisen (ab Werk aus):** Befehle eines Schreibers, der
  nicht in der Liste der erlaubten Schreiber steht, bekommen HTTP 409
  `SET;OK=0;AKTION=…;GRUND=FREMDSCHREIBER`; nichts wird eingereiht, und der
  Rückfall zählt sie nicht als Sollwert von Loxone. Die Liste nennt je Eintrag
  eine Kennung, eine Adresse oder Kennung@Adresse. Die Rücknahme
  `modus=eigenverbrauch` (die Solarbank regelt wieder selbst) wird nie
  abgewiesen. Erst einschalten, wenn der Reiter *Test* eine Woche lang nur die
  erwarteten Schreiber zeigt.
* Lässt sich der Merker (`data/plugins/<ordner>/schreiber_anlage<N>.json`)
  nicht schreiben, geht der Befehl trotzdem weiter; die Antwort trägt dann
  `;WACHE=MERKER`. Gleichwert-Unterdrückung, Schrittweite und Rückfall bleiben,
  wie sie waren. Ein neues MQTT-Thema gibt es nicht. Nach einer Aktualisierung
  beginnt die Wache leer.
* Eine ältere Vorlage ohne `von=loxone` arbeitet weiter. Es genügt, an die
  bestehenden Befehle des virtuellen Ausgangs `&von=loxone` anzuhängen; ein
  zweiter Import legte die Bausteine doppelt an.

Die **Rohdaten der Cloud** mit den echten Feldnamen gibt der Endpunkt bewusst
**nicht** heraus: sie tragen die Kontokennung, und der Endpunkt liegt im
unangemeldeten Bereich. Sie stehen im Reiter *Test*.

## Was das Plugin über MQTT sendet

Seit 0.9.32 ist MQTT der Regelweg (Präfix ab Werk `ankersolix`, über den UDP-Eingang des MQTT-Gateways). Die
Namen in Loxone bildet das Gateway aus Präfix und Thema: `ankersolix_status_ok`, `ankersolix_anlage1_soc` –
die Namenstabelle im Reiter *Einbindung in Loxone* nennt alle.

| Thema | Wert | zurückbehalten |
|---|---|---|
| `status/zaehler` | Lebenszeichen, 0–999, jede Minute +1 – auch wenn die Cloud schweigt | nein |
| `status/ok` | 1 = letzter Abruf erfolgreich und nicht älter als drei Takte, sonst 0 (Gateway V2: „Noncached“) | nein |
| `status/alter` | Sekunden seit dem letzten erfolgreichen Abruf, -1 noch nie | nein |
| `status/fehler` | Klartext der letzten Störung, `-` keine | nein |
| `anlageN/soc`, `pv`, `laden`, `entladen`, `batp`, `ausgang`, `haus`, `netzbezug`, `netzeinspeisung`, `prognose` | Messwerte, -1 ohne Aussage | nein |
| `anlageN/sollwert`, `modus`, `reserve`, `einspeisung`, `einspeisegrenze`, `name` | Zustände, -1 bzw. `-` ohne Aussage | ja |
| `anlageN/energie/*`, `zaehler/*`, `monat/*`, `jahr/*` | heute, Zählerstand, laufender Monat, laufendes Jahr (kWh) | nein |
| `geraet/<SN>/…` | je Gerät, die Seriennummer steht im Namen | teils |
| `ok`, `ts`, `fehler` | alt, gehen noch eine Fassung weiter | nein |

Fehlt ein Wert in der Antwort der Cloud, geht -1 (Zahl) bzw. `-` (Text) hinaus – nie eine erfundene Null und
kein stehengebliebener alter Wert. Fällt `status/ok` auf 0, gehen die Messwerte einmal als -1 hinaus; die
Zustände bleiben stehen. Beim Ausschalten von MQTT, bei einem neuen Präfix, beim Zurückspielen und bei der
Deinstallation räumt das Plugin seine zurückbehaltenen Themen am Broker ab und liest zurück.

**Befehle** (Haken „Befehle über MQTT annehmen“, ab Werk aus; zusätzlich „Schreibende Befehle zulassen“):
`publish ankersolix/befehl/hauslast <W>`, `modus eigenverbrauch|steckdosen|manuell|zeitplan|smart|zeitfenster`,
`reserve <Proz>`, `einspeisung 1|0`, `einspeisegrenze <W>`, `notstromreserve <Proz>`, `abruf 1`; Anlage 2–9 unter
`ankersolix/befehl/<nr>/…`. Nie retained. Die Antwort steht unter `…/quittung`, das Lebenszeichen der Brücke
unter `ankersolix/status/befehle`. `pvlimit` bleibt beim HTTP-Weg (es braucht die Seriennummer).

**Strompreis:** Mit dem Haken „Strompreis vom Spotpreis-Plugin anzeigen“ liest der Dienst `haus/strompreis/*`
über eine Dauerverbindung am Broker (Frist 120 s am Zähler des Anbieters) und zeigt Preis, Rang und die
günstigsten Stunden an. Er schreibt nichts unter `haus/` und steuert damit nichts.

## Datenschutz

Es sind keine persönlichen Daten im Plugin enthalten. Zugangsdaten und alle
Einstellungen liegen ausschließlich in der lokalen Konfiguration. Verbindungen
gibt es zur Anker-Cloud und – für das Abräumen mit Rücklesen und die Strompreis-Anzeige – zum MQTT-Broker
des LoxBerry (Zugang aus general.json, das Kennwort steht in keiner Befehlszeile). Die Deinstallation entfernt
auch die Sicherung außerhalb des Plugin-Ordners, in der die Zugangsdaten liegen.

## Lizenz

MIT — siehe [LICENSE](LICENSE). Die Cloud-Anbindung nutzt
[anker-solix-api](https://github.com/thomluther/anker-solix-api) von thomluther
(ebenfalls MIT). Das ist keine amtliche Anker-Schnittstelle und kann sich
jederzeit ändern.
