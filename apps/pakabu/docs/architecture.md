# Pakabu – Architektur

Stand: 0.5 (26.12.2026)

## Zweck und Grundlagen

Pakabu ist eine Vano-App für private Werkzeuge. Die einzelnen Funktionsbereiche bleiben Bestandteil derselben App. Die Startseite ist öffentlich; HEMS ist unter `/hems` verfügbar und erfordert den gemeinsamen Familienzugang. Aktuell besteht HEMS ausschließlich aus Anzeigen, ohne Steuerung der Hausinstallation.

Die Anwendung nutzt den Vano-Core 13.9 einschließlich der gleitenden Sitzungen auf Installationsebene. Die zentrale Vano-Dokumentation bleibt für die Framework-Funktionen maßgeblich. Pakabu verwendet PHP 8.4 auf dem Webserver, UIkit für das responsive Layout und Poppins als gemeinsame Schriftart. Die ältere Symcon-4-Installation benötigt PHP-5.x-kompatible Skripte.

## Anmeldung und Betrieb

- Entwicklungsadresse: `https://pakabu.local`; Produktivadresse: `https://pakabu.de`. Der Webroot zeigt auf `public/`.
- Der gemeinsame Familienbenutzer erhält die Rechte `pakabu.access` und `hems.view` über die App-Rollen. Login und Logout nutzen Vano Auth und Session; das öffentliche Startlayout bleibt vom HEMS-Layout getrennt.
- Die Zugangsdaten stehen in `apps/pakabu/pakabu.ini` unter `[login]` (`username`, `passwordHash`). Der Passwortwert wird als Hash gespeichert.
- Die Sitzungsdauer wird in `config/installation.ini` über `[session] lifetime` eingestellt. Vorgesehen sind sieben Tage (604800 Sekunden) mit gleitender Verlängerung. Die tatsächliche Laufzeit hängt von der installierten Konfiguration ab.
- Die Zugangsdaten sowie der API-Key sind lokal und produktiv zu konfigurieren. Sie gehören nicht in die Dokumentation oder öffentliche Assets. Die automatische Wiederanmeldung nach einem vollständigen Browserneustart ist noch praktisch zu prüfen.

## HEMS: Datenfluss und Verantwortlichkeiten

Symcon 4 und Symcon 9 senden über HTTPS an `POST /symcon/sync`. Der Webserver empfängt und validiert die Daten, speichert den letzten Stand und stellt diesen für die Oberfläche bereit. Es gibt keine Datenbank, keinen direkten Zugriff des Webservers auf das Heimnetz und keine dauerhafte Messwert-Historie in Pakabu. Berechnungen und Aggregationen erfolgen in Symcon.

Die Übertragung ist über einen gemeinsamen API-Key im Header `X-API-Key` geschützt. Der Schlüssel steht serverseitig in der App-INI unter `[symcon] apiKey` und ist vom Familienlogin unabhängig. Der Endpunkt verlangt JSON und begrenzt die Nachricht auf 65.536 Bytes.

### Sync-Protokoll (Version 1)

Die Hülle enthält `version` (1), `source` (`symcon4` oder `symcon9`), `timestamp` (Unix-Sekunden des Senders) und `widgets` (JSON-Objekt). Auch ein leeres Widget-Objekt dient als Heartbeat. Die Quelle ist derzeit optional für ältere v1-Sender; ohne Quelle erfolgt keine Aktualisierung des Verbindungsstatus.

`widgets.energy` enthält fünf benannte Reihen: `solar`, `consumption`, `grid`, `battery` und `ev`. Wertepaare enthalten einen minutengenauen Unix-Zeitstempel in Sekunden und Leistung in Watt. Pro Reihe sind bis zu 16 Punkte über maximal 15 Minuten zulässig. Die fünf Reihen werden nur gemeinsam mit übereinstimmender letzter Minute übernommen. Einzelne fehlende Minuten werden beim Lesen als null bereitgestellt. Ein späterer vollständiger Stand ersetzt den vorherigen; verspätete Lieferungen dürfen keine neueren Daten überschreiben.

`widgets.battery` enthält unabhängig davon den aktuellen Batteriezustand:

| Feld | Inhalt |
|---|---|
| `soc` | Ist-Ladestand, 0 bis 100 Prozent |
| `watts` | Momentanleistung als Integer in Watt |
| `targetSoc` | Mindest-Ladestand als Integer, 0 bis 100 Prozent oder null außerhalb der Ladeplanung |
| `remainingMinutes` | Mindestrestladezeit als nichtnegative Ganzzahl in Minuten oder null |
 
Die beiden Planungsfelder sind optional. Ungültige Batteriewerte verhindern die Übernahme des Batteriewidgets, nicht die separat gültige Energielieferung. Unbekannte Widgets bzw. Reihen werden ignoriert. Die Sync-Antwort enthält `success`, `updated`, `ignored` und `invalid`. Eine komplette Energielieferung samt Batterie ergibt regelmäßig `updated: 6`. Ein reiner Heartbeat ergibt `updated: 0`.

### Speicherung

`SymconSyncService` verwaltet unter `apps/pakabu/states/`:

- `energy.json`: letzte vollständige Energielieferung je Reihe mit Mess- und Empfangszeit.
- `battery.json`: letzter Batteriezustand einschließlich Planungswerten und Messzeit.
- `connections.json`: letzte serverseitige Empfangszeit je Symcon-Instanz.
- `energy.lock`: gemeinsame Dateisperre für Schreib- und Lesevorgänge; JSON-Dateien werden über temporäre Dateien atomar ersetzt.

Der Zustand ist nicht öffentlich und wird weder in Git noch im Prod-Abbild mitgeliefert.

### Anzeige

Der angemeldete Browser ruft `GET /hems/data` alle 10 Sekunden ab. Der Endpunkt liefert einen gemeinsamen Snapshot mit Serverzeit, Verbindungsstatus und Widgets; bei fehlender Berechtigung antwortet er mit 401 bzw. 403. Bei verstecktem Browser-Tab wird nicht weiter gepollt. Ein fehlgeschlagener Abruf oder alte Messwerte werden sichtbar gekennzeichnet. Die Verbindungsanzeige und der Batteriestatus verwenden eine Altersgrenze von 135 Sekunden.

`hems.js` verteilt den Snapshot über das Ereignis `hems:update`. Widget-spezifische Darstellung befindet sich in `hems-energy.js` und `hems-battery.js`; ein zusätzlicher Abruf pro Widget ist nicht vorgesehen.

Das Dashboard nutzt ein separates kompaktes HEMS-Layout ohne Footer. Auf großen Bildschirmen erhält der Energieverlauf fünf Sechstel, die Hausbatterie ein Sechstel der oberen Zeile. Die untere, getrennte UIkit-Gridreihe enthält vorläufige Platzhalter mit reduzierter Mindesthöhe von 95 px (regulär 185 px). Auf kleinen Bildschirmen werden die Karten responsiv angeordnet.

## Widget Energieverlauf

ApexCharts (8.10.1) zeigt die fünf Reihen in einer gemeinsamen Zeitachse. Der Server stellt 16 Minutenmesspunkte zur Verfügung; die Anzeige verwendet zentral über `pointCount = 12` die letzten zwölf Punkte (11 Minuten Zeitspanne). Die Reihen werden bei einer neuen gemeinsamen Messminute aktualisiert. Der Browser berechnet keine Mittelwerte.

Vorzeichenkonvention:

- Negativ: Solarproduktion, Netzbezug, Batterieentladung.
- Positiv: Hausverbrauch, Netzeinspeisung, Batterieladung, Autoladung.

Die Netzleistung wird bereits beim Versand aus Symcon invertiert. Die fünf Farben sind als CSS-Variablen `--hems-green`, `--hems-red`, `--hems-gray`, `--hems-orange` und `--hems-blue` in `hems.css` definiert. Solar und Hausverbrauch nutzen gegenläufige Flächenverläufe. Netz ist grau, EV blau.

Die Darstellung nutzt native ApexCharts-Labels und Animationen. Bei eng beieinanderliegenden Reihen können Labels weiterhin dicht stehen oder ausgeblendet werden. Die Aktualisierung beim Minutenwechsel ist nicht vollständig fließend; dieser Stand ist für 0.5 akzeptiert.

## Widget Hausbatterie

Die Batterie hat 20 Zellen à 5 Prozent. Gefüllt werden abgeschlossene 5-Prozent-Schritte von unten nach oben. Die Zellen und die prominente Ist-Prozentzahl verwenden dieselbe Farbe:

| Ladestand | Farbe |
|---|---|
| unter 10 % | Rot |
| 10 bis unter 25 % | Orange |
| 25 bis unter 80 % | Blau |
| ab 80 % | Grün |

Das seitliche Dreieck in Rahmenfarbe zeigt mit seiner Spitze den kontinuierlichen Mindest-Sollwert unabhängig von der Zellteilung an. Ohne Sollwert bleibt es ausgeblendet. Die Leistungsanzeige zeigt Laden (grün, Dreieck nach oben), Entladen (rot, Dreieck nach unten) oder Stillstand (grau, Querbalken), jeweils mit vorzeichenbehaftetem Leistungswert. Darunter steht kleiner die theoretische Mindestrestladezeit im Format `min. H:MM h`. Fehlende oder alte Messwerte werden nicht als Stillstand dargestellt.

## Symcon-4-Ladeplanung und Sender

Die Berechnung erfolgt im eigenständigen Skript 10171. Seine JSON-Ausgabe ist Teil der internen Schnittstelle: Skript 10169 ruft es mit `IPS_RunScriptWait(10171)` auf, übernimmt den Mindestwert und die Restladezeit und sendet diese zusammen mit den Batterie-Istwerten. Es ist kein zusätzlicher Timer oder API-Aufruf für das Batteriewidget erforderlich.

### Datenquellen in Symcon 4

| Wert | ID |
|---|---:|
| Archiv | 36744 |
| Solarproduktion | 39878 |
| Hausverbrauch | 10349 |
| Netzleistung (beim Senden invertieren) | 33777 |
| Batterieleistung | 21732 |
| EV-Ladeleistung | 21707 |
| Batterie-Ist-Ladestand | 14958 |
| Sonnenuntergang | 47187 |
| Batterie-Soll-Ladestand (Integer, beschreibbar durch 10171) | 29100 |

Die IDs gehören zur aktuellen Symcon-4-Installation; bei einer Migration sind sie individuell zuzuordnen. In Symcon 4 liest Skript 13106 in regelmäßigen Abständen die Gerätewerte, stößt Skript 15567 an und reicht die Information zur zeitgesteuerten Übertragung weiter. Skript 15567 berechnet die Energiewerte und startet bei zeitgesteuertem Durchlauf den Sender 10169. Symcon 9 sendet momentan eigenständige Heartbeats alle 45 Sekunden.

### Ladeplanung

Grundlage ist eine minutenbezogene PV-Kurve für die Zeit vor Sonnenuntergang aus Messwerten eines klaren Dezembertages. Die Originaldaten der letzten Stunde sind einzeln pflegbar; davor gilt der konstante Wert 4.030 W, der aus dem ursprünglichen Plateau stammt. Einzelne Werte können im Skript überschrieben werden. Das Modell nimmt idealen Solarertrag an.

Konfigurierbare Werte:

- Nutzbare Batteriekapazität: 6.000 Wh.
- Angenommene Hauslast: 1.000 W.
- Effektive Ladeleistung: 2.000 W bis unter 97 %, 1.000 W ab 97 %, 500 W ab 98 %, 300 W ab 99 %.

Der Sollwert wird ausgehend von 100 Prozent rückwärts pro verbleibender voller Minute berechnet. Verfügbare Ladeleistung ist der positive PV-Überschuss nach Abzug der Hauslast, begrenzt durch die jeweilige Ladestufe. Übergänge zwischen Ladestufen berücksichtigen die verbleibende Zeit innerhalb der Minute. Die Rechnung endet bei 0 Prozent. Das Ergebnis wird für die Steuerungsvariable auf den nächsten ganzen Prozentwert aufgerundet. Nach Sonnenuntergang ist der Plan nicht mehr aktiv: Die Variable 29100 wird auf 0 gesetzt, im übertragenen Widget ist `targetSoc` null.

Die Mindestrestladezeit addiert die theoretischen Ladezeiten für die noch fehlende Energie je Ladestufe bei maximaler effektiver Ladeleistung und rundet auf volle Minuten auf. Sie ist keine Prognose der tatsächlichen Ladezeit bei begrenztem Solarüberschuss. Die Sollkurve ist ebenfalls keine Garantie für eine Vollladung, insbesondere bei Bewölkung oder zusätzlicher Last. Eine Wallboxregelung auf Basis dieses Modells ist noch nicht implementiert.
