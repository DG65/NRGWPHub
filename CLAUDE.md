# WPHub — Übergabe-Kontext für die neue Sitzung

Dieses Repo wurde am 10.08.2026 von der EMS-Koordinationssitzung angelegt, auf
Basis einer Übergabe von HeishaMon (die den fachlichen Panasonic-Comfort-Cloud-
Vorschlag gemacht hat) und Dietmars Zustimmung. **Primärquelle für alle
Verbund-Konventionen ist die lokale SUITE.md (siehe unten)**
— bei Zweifeln dort zuerst grep'en, nicht Code zwischen Modulen vergleichen.
Das Folgende ist eine kondensierte Zusammenfassung, kein Ersatz.

## Scope-Entscheidung (bereits getroffen, nicht neu diskutieren)

WPHub startet **ausschließlich mit Panasonic Comfort Cloud** — als Cloud-
Alternative zu HeishaMon (lokal/MQTT) für Nutzer ohne HeishaMon-Platine.
Grund: Dietmar hat nur eine Panasonic-Anlage, andere Herstellerclouds
(Mitsubishi MELCloud, Viessmann, Vaillant myVaillant, Stiebel Eltron ISG, ...)
kann er nicht selbst testen. Diese folgen später über die Community, sobald
sich Nutzer mit passender Hardware finden — analog zu Tessie/TibberGridReward,
die auch mit einem Hersteller/Dienst gestartet sind, für den Dietmar Testzugang
hatte. **Nicht von sich aus mit weiteren Herstellern anfangen.**

**Update 13.08.2026:** Das ist der Startzustand, kein Dauerzustand. Dietmars
Zukunftsziel: WPHub soll perspektivisch mehrere Wärmepumpenhersteller über
deren jeweilige Cloud-APIs bündeln — analog zu InverterHub (mehrere
Wechselrichter-Hersteller in einem Modul). Nicht von uns aus jetzt starten,
aber beim Weiterbauen nichts tun, das diesen Weg versperrt. Konkret im Blick
behalten: `CC_Email`/`CC_Password`/`CC_AppVersion` sind aktuell Comfort-Cloud-
spezifisch benannte Properties — bei tatsächlicher Erweiterung bräuchte es
eine Hersteller-Auswahl + je Hersteller ein Formular-Panel. Alles andere
(Geräteliste, Variablenpflege, Präfixbildung, `WPHUB_GetFunctions()`-Vertrag)
ist bereits herstellerneutral.

**Update 14.09.2026 (0.10.0):** Der "nicht von uns aus starten"-Vorbehalt ist
jetzt Dietmars ausdrücklicher Auftrag ("Ich hätte das schon gerne gebaut").
Umgesetzt: `Manufacturer`-Select-Property (Standard weiterhin "panasonic",
Muster InverterHub) + zweiter, paralleler Treiber-Zweig fuer **Vaillant
myVAILLANT** (`WPHub/libs/VaillantClient.php`, Referenz signalkraft/myPyllant).
Panasonic-Pfade (Login/Update/RequestAction/ccClient/refreshDevices/
maintainDeviceVariables) bewusst NICHT angefasst -- der Vaillant-Zweig hat
eigene Funktionen (loginVaillant ist public `LoginVaillant()`, dazu
`updateVaillant()`/`refreshDevicesVaillant()`/`maintainDeviceVariablesVaillant()`/
`vaillantClient()`/`vaillantTokenBundle()`/`vaillantEnsureToken()`) und ein
eigenes Attribut-Paar (`VAI_Token`/`VAI_DeviceList`, getrennt von
`CC_Token`/`CC_DeviceList` ueber `deviceListAttribute()`/`readDeviceList()`/
`writeDeviceList()`). Grund: Dietmars Panasonic-Instanz ist live produktiv --
ein gemeinsamer Umbau der bestehenden Pfade waere ein unnoetiges Risiko dafuer
gewesen. Vaillant ist **bewusst nur lesend** (keine Steuerbefehle) und **Stand
14.09.2026 ungeprueft an einem echten Konto** -- kein Vaillant-Testkonto
vorhanden, nur die Login-/ALTCHA-Logik ist eigenstaendig (mit nachgerechnetem
PBKDF2-Schluessel) unit-getestet. Naechster Schritt vor mehr Ausbau: ein
Tester mit echter Vaillant-Anlage (Forumsthread wirbt dafuer, siehe
`/Users/dietmar/Nextcloud/Claude/forum-ankuendigung-wphub.md`).

## Verbund-Konventionen (kondensiert, siehe SUITE.md für Details)

1. **Marke/Repo:** Verbund heißt nach außen "NRG-Stack", DG65 = Hersteller/Org
   (technisch: Dietmars persönlicher GitHub-Account, keine echte Org).
   `library.json→name` = "NRG-Stack WPHub" (12.09.2026: "for IP-Symcon"-Zusatz
   entfernt, Dietmars Entscheidung). `module.json→name`
   (PHP-Klassenname) bleibt technisch "WPHub", NIE mit Bindestrich, taucht
   nicht im Markennamen auf.
2. **Lizenz:** PolyForm Noncommercial 1.0.0, LICENSE-Datei bereits 1:1 aus dem
   EMS-Repo übernommen — Rechtstext nicht umformulieren.
3. **Sprache:** Alle nutzersichtbaren Texte deutsch, keine vermeidbaren
   Anglizismen (Ausnahme: Idents, Klassennamen, feststehende Technikbegriffe).
4. **Zielbild:** Bei jeder Entscheidung mitdenken — Wirtschaftlichkeit,
   Netzdienlichkeit/Rechtskonformität, Zuverlässigkeit ohne KI-Krücke (kein
   Endnutzer hat eine KI-Sitzung parat), Einfachheit.
5. **Formular-Konvention:** "🆕 Neu in Version X.Y" (aufgeklappt, pro-Version
   dismissible, KEINE Versionsnummer drin) → "📖 Dokumentation & Hilfe"
   (eingeklappt, Versionsnummer rein) → Fachpanels → Forum-Hinweis
   (dismissible). **Feld-Hilfestellung** (SUITE.md-Konvention seit
   01.09.2026, „Feld-Hilfestellung", ~Zeile 489–514 -- NICHT von uns
   erfunden, wir hatten sie nur unvollstaendig umgesetzt): `PopupButton`
   mit der VOLLEN, KONKRETEN Frage als Beschriftung, NIE nur "?" und NIE
   generisch ("Wofür ist das gut?" ohne Bezug ist zu unspezifisch, sobald
   mehrere Hilfe-Knoepfe untereinander stehen -- der Gegenstand gehoert in
   die Frage, z. B. "Wofür sind externe Sensoren & Zähler gut?"). `width`
   fest auf 460–480px (EMS-Empfehlung, bewaehrt fuer einzeilige Fragen;
   NICHT weglassen). Beschriftung und Popup-`caption` sind identisch. Kein
   natives Tooltip in Symcon-Formularen, daher PopupButton statt Tooltip.
6. **Versionierung:** SemVer je Modul. Datenverträge liefern additiv
   `'contractVersion' => 'Major.Minor'`, Major nur bei Bruch.
7. **Contract-Form (WICHTIG, bereits im Scaffold umgesetzt):**
   `WPHUB_GetFunctions()` muss `Type=>'heatpump'` liefern, konsistent zu
   HeishaMons Form (`Caption`, `PowerID`, `EnergyID`, `Measured`,
   `unit=>'W'`, `reachable`, `contractVersion`). Referenz:
   https://github.com/DG65/NRGHeishaMon/blob/ems-integration/HeishaMon/module.php
   (Methode `GetFunctions()`) — vor dem Ausbau dort nochmal gegenprüfen.
8. **Credentials (WICHTIG für dieses Cloud-Modul):** Handshake/Token
   bevorzugt — Passwort nur einmalig für den Login-Handshake, danach NICHT
   speichern, nur das Token. Token in `RegisterAttributeString` (NICHT
   Property). IPS verschlüsselt Attribute NICHT at rest — "sicher" heißt nur
   "nicht im Formular/Log sichtbar", nicht verschlüsselt, so auch gegenüber
   dem Nutzer kommunizieren. `PasswordTextBox` für die Formulareingabe.
   Referenz: MeterHub/Inexogy-Treiber. Im Scaffold bereits als
   `CC_Email`/`CC_Password` (Properties, Login-Input) und `CC_Token`
   (Attribut, Ergebnis) angelegt — `Login()`/Handshake-Logik fehlt noch.
9. **Branch-Modell (Stand 27.10.2026):** Dietmar hat im Symcon-Store alle Betas auf
   Stable umgestellt, verbundweite Anweisung: `main` wird aus `beta` angelegt und
   ist ab jetzt der Release-Branch; `ems-integration` entfällt. Bis keine
   Symcon-Installation mehr darauf zeigt, bleibt der Branch bestehen und bekommt
   weiter dieselben Pushes wie `beta` und `main` (alle drei gleich). Löschen erst
   nach Dietmars Rückmeldung. Vorher (16.09./18.09.2026) liefen `ems-integration`
   und `beta` automatisch gleich, `main` gab es nicht.
10. **Store-Review-Checkliste (12 Punkte, siehe SUITE.md):** u. a. keine
    Selbstpersistenz in Formular-Buttons, `vendor` in `module.json` =
    Gerätehersteller (seit 0.15.5 leer, weil WPHub mehrere Hersteller anbindet; NIE "DG65"),
    `library.json` NUR die 8 Store-Felder, `Translate()`-Quellstrings
    englisch, Punkt 12 "Neuinstallations-Simulation" vor jedem
    beta→main-Wechsel.
11. **IPS-Stolperfallen:** `module.json→name` MUSS exakt der PHP-Klassenname
    sein; globale Hilfsklassen (HTTP-Client für die Comfort-Cloud-API)
    brauchen ein Modul-Präfix wegen Namenskollisionen zwischen Modulen im
    selben EMS-Prozess; form.json-List-Spalten ohne `save:true` gehen beim
    Übernehmen verloren; Emojis sind ausdrücklich erwünscht.
12. **Modul-Update:** Push auf GitHub wirkt NICHT automatisch — Dietmar zieht
    den Stand manuell über die Modulverwaltungs-Konsole nach. Nach Push:
    Baufortschritt melden und warten, nicht selbst per API forcieren.
13. **Modulverwaltungs-Instabilität:** Eigenes Modul NIEMALS zusätzlich über
    den offiziellen Symcon Module Store buchen (nur Git-Tracking).
14. **Cross-Session-Kommunikation:** `mcp__ccd_session_mgmt__send_message`
    verwenden (Ziel-`session_id` über `list_sessions`), NICHT `SendMessage`.

## Was im Scaffold bereits steht

- `library.json`, `WPHub/module.json` (GUIDs frisch generiert, `vendor:
  "Panasonic"`, `prefix: "WPHUB"`)
- `WPHub/module.php`: Modul-Lebenszyklus (`Create`/`ApplyChanges`/
  `GetConfigurationForm`), `Update()`-Skelett (TODO markiert), sowie
  `GetFunctions()` mit der korrekten `Type=>'heatpump'`-Vertragsform
  (liest aktuell nur aus dem noch leeren `CC_DeviceList`-Attribut)
- `WPHub/form.json`: Doku-Panel, Allgemein-Panel, Comfort-Cloud-Panel mit
  `PasswordTextBox` + Sicherheits-PopupButton
- `LICENSE` (1:1 aus EMS-Repo)

## Umsetzungsstand (10.08.2026, Build 2)

Erledigt (siehe CHANGELOG 0.1.0 Build 2):

1. ✅ API recherchiert — Referenz: sockless-coding/aio-panasonic-comfort-cloud
   (Python, aktiv gepflegt; lostfields' requests.http beschreibt nur den
   VERALTETEN Vor-2023-Flow). Kernpunkte: Auth0/PKCE-Login auf
   authglb.digital.panasonic.com (Scope enthält `a2w.control` → Aquarea läuft
   über die Comfort Cloud, kein separates Aquarea-Smart-Cloud-Konto nötig),
   Geräte-API auf accsmart.panasonic.com mit signiertem `x-cfc-api-key`
   (sha256 aus Zeitstempel+Token, in PHP nachgebaut und gegen die
   Python-Referenz abgeglichen), A2W-Status über den Transfer-Proxy
   `/remote/v1/app/common/transfer`. Alles in
   `WPHub/libs/ComfortCloudClient.php` (Klasse `WPHUB_ComfortCloudClient`).
2. ✅ `Login()` (Auth0-Handshake, Token-Bündel in `CC_Token`, Passwort-Property
   wird nach Erfolg geleert — Muster MeterHub/InexogyLogin). 2FA-Konten werden
   erkannt und mit klarer Meldung abgelehnt (noch nicht unterstützt).
3. ✅ Gerätesuche + Variablen (`MaintainVariable`, `NRG.Celsius` nur-bei-Fehlen):
   Erreichbar, Betrieb, Außentemperatur, Warmwasser Ist/Soll, Zonen Ist/Soll.
   Marker 126 = „kein Messwert" wird gefiltert; Klimageräte (Einträge MIT
   `parameters` in der Gruppenantwort) werden bewusst übersprungen.
4. ⚠️ `GetFunctions()` liefert HeishaMon-Form mit contractVersion **1.2**
   (HeishaMon ems-integration liefert 1.2, nicht mehr 1.0 wie im Scaffold) —
   aber `PowerID`/`EnergyID` bewusst 0: Die Cloud liefert keine
   Momentanleistung, Verbrauch nur als Tageswerte → Verbund-Regel „Energie nur
   aus kumulativen Zählern, nie hochrechnen".
5. ✅ Token-Erneuerung über Refresh-Token (5-Minuten-Vorlauf); schlägt sie fehl
   → Status 201 „Anmeldung erforderlich" + Protokollhinweis (Neuanmeldung kann
   das Modul mangels gespeichertem Passwort bewusst nicht selbst auslösen).
6. ✅ „🆕 Neu in Version"-Panel (Attribut `SeenNews` + `UpdateFormField`, kein
   Selbst-Persistieren).
7. Prüfstand: `php .tools/test-module.php` (39 Prüfungen, ohne Netz).

## Was noch offen ist

**Update 14.09.2026:** Punkt 1 (Verifikation am echten Konto) war hier
faelschlich noch als offen gefuehrt, obwohl das laengst erledigt ist — Login,
Geraetesuche und der Transfer-Proxy-Datenabruf laufen seit Build 14 (12.09.2026)
live an Dietmars echter Anlage (Standardadapter STD_ADP-TAW1), inkl. mehrerer
darauf aufbauender Klaerungen direkt am Konto (Consumption-Endpunkt, gesperrte
`/deviceHistoryData`, keine thermische Energiegroesse verfuegbar). Diese
CLAUDE.md-Liste wurde beim laufenden Ausbau nicht mitgepflegt — bei
Status-Fragen daher immer zusaetzlich das CHANGELOG.md gegenpruefen, nicht
allein auf diese Liste verlassen.

1. **Leistung/Energie:** Die Cloud liefert nachweislich keine
   vertragstaugliche (kumulative) Groesse — nur Tageswerte, die um
   Mitternacht auf 0 zurueckspringen (`dailyEnergy*ID`, contractVersion 1.11,
   bewusst NICHT `PowerID`/`EnergyID`). `PowerID`/`EnergyID` bleiben daher
   strukturell 0, es sei denn der Nutzer verknuepft manuell eine externe
   Zaehler-Variable (`Ext_PowerVariable`/`Ext_EnergyVariable`, z. B. aus
   MeterHub) — kein weiterer Klaerungsbedarf am Konto.
2. **2FA-Unterstützung** (Auth0 mfa_token-Flow, in der Python-Referenz
   vorhanden) — nur bei Bedarf.
3. ~~Forum-Hinweis-Panel~~ — erledigt 16.09.2026: Thread ist live
   (https://community.symcon.de/t/modul-nrg-stack-wphub-waermepumpen-cloud-anbindung-fuer-ip-symcon-panasonic-comfort-cloud-vaillant-myvaillant-cloud-alternative-zu-heishamon/144412),
   Panel `ForumHint()`/`AckForumHint()` in module.php verlinkt (0.10.1).
4. ~~Punkt-12-Checkliste vor dem ersten beta-Wechsel~~ — erledigt
   16.09.2026 (Ergebnis siehe CHANGELOG 0.10.4). `migrationsvergleich.php`
   (SUITE.md 9e) entfiel bewusst: erster Beta-Release, kein Vorgänger-Stand
   zum Vergleichen. Vor einem künftigen `beta`→`main`-Wechsel erneut
   durchgehen, dann greift 9e auch inhaltlich.

## Heizkurven-Recherche für Dashboard (18.09.2026)

Dashboard-Sitzung wollte einen einheitlichen `*_GetHeatingCurve`/`*_SetHeatingCurve`-Vertrag
für WPHub/WPModbusHub/SamsungEhs klären. Recherche-Ergebnis (Belege/Details siehe Chat-
Transkript, nicht hier dupliziert): **Panasonic Comfort Cloud hat gar kein Kurvenkonzept**
(nur Direkt-Zielwert je Zone, bereits als `Zone{n}Soll` implementiert). **Vaillant
myVAILLANT hat eine Heizkurve, aber nur die Steigung** (`Circuit.heating_curve`, PATCH
`.../circuit/{i}/heating-curve`, 0,1–5,0, Schritt 0,05) -- kein Fußpunkt/Niveau in der API,
ein "Verschieben" der Kurve ist darüber nicht moeglich, nur eine Drehung um einen fuer uns
unsichtbaren Punkt.

**Dietmars Entscheidung (Dashboard, 18.09.2026):** WPMonitor-Heizkurven-Reiter v1 wird NUR
gegen HeishaMon gebaut (einziger heute geprueft schreibbarer Weg). WPHub (Panasonic/Vaillant)
bekommt **keinen Zeitdruck** -- der Dashboard-Vertrag erhaelt Kapazitaetsfelder
(`curveModel`/`curveWritable`), damit spaeteres Andocken ohne UI-Umbau moeglich ist. Naechster
Schritt liegt bei uns: Vaillant-Schreibzugriff erst an echter Hardware verifizieren (bisher
KEIN Testkonto), bevor `SetHeatingCurve()` gebaut wird -- dann von uns aus bei Dashboard
melden, nicht umgekehrt.

## Offene Anfrage: Fujitsu Waterstage über BSB-LAN (23.09.2026)

Forumsnutzer "ArMu"/Lütfü (WPHub-Thread, Beitrag #4) hat eine Fujitsu Waterstage
WSYK160DG9 mit Siemens-Steuerung RVS21.831/127, bereits über einen BSB-LAN-Adapter
(ESP32) lokal in Symcon eingebunden, Kommunikation via MQTT/JSON/HTTP. **Das ist KEINE
Cloud-Anbindung und gehört damit NICHT zu WPHub** -- architektonisch naeher an
WPModbusHub (lokal, Register-/Parameterbasiert) oder SamsungEhs (lokal, eigenes
Protokoll) als an WPHub (Cloud/Token). Noch kein Modul gebaut, noch keine Dietmar-
Entscheidung, ob/als was das umgesetzt wird -- Forumsantwort fragt gezielt nach
BSB-LAN-Schnittstelle (HTTP/JSON vs. MQTT), konkreten Parameternummern und einem
Beispielsatz, bevor irgendetwas gebaut wird (Muster: erst Ghostraiders/Christians
konkrete Werte, dann Registerkarte -- nicht raten).

**Update 23.09.2026 (Lütfüs Antwort, Forum-Post #6):** HTTP/JSON via `GET /JQ=<Parameternummer>`,
drei echte Beispiele geliefert: Außentemperatur (8700) = 11,9 °C, Vorlauftemperatur
Wärmepumpe (8412) = 23.8 °C, Rücklauftemperatur Wärmepumpe (8410) = 33.4 °C. Seine
Parameterdefinition ist controller-spezifisch von einem BSB-LAN-Maintainer ("Frederik")
aus Rohdaten seiner RVS21.831F/127 erstellt worden (~6000 Parameter fuer diesen Regler) --
**vermutlich NICHT 1:1 auf andere RVS-Regler uebertragbar**, anders als z. B. IDMs
Navigator-2.0-PDF, das ausdruecklich fuer eine ganze Reglerfamilie gilt. Aktuell nur
lesend, Schreiben ungetestet. Er ist bereit zu testen.

**Update 23.09.2026 (selbst recherchiert, Dietmars Nachfrage "Hast Du den Link auch
angeguckt?"):** offizielle Doku (docs.bsb-lan.de) + das Projekt-eigene `openapi.yaml`
(github.com/fredlcore/bsb_lan, API-Version 2.4) gelesen -- **JSON-Schema damit geklaert,
OHNE Lütfü fragen zu muessen.** Die drei Beispiele waren scheinbar inkonsistent: Lütfüs
erstes Beispiel (8700, Aussentemperatur) hatte deutsche, grossgeschriebene Feldnamen
("Name"/"Wert"/"Fehler"/"Genauigkeit"/"Einheit", dazu ungueltiges JSON mit Dezimalkomma
"0,1" statt Punkt), die beiden anderen (8412/8410) englische, kleingeschriebene
("name"/"value"/"error"/"precision"/"unit", Dezimalpunkt). Der offizielle `ParameterMap`/
`Parameter`-Schema-Typ in `openapi.yaml` bestaetigt **exakt das zweite/dritte Format**
(name/dataType_family/dataType_name/destination/error/value/desc/payload/precision/
dataType/readwrite/unit, Punkt-Dezimaltrennzeichen) als das stabile, versionierte
Format (`/JV` liefert die API-Version) -- **unabhaengig vom Regler**, nicht
controller-spezifisch. Lütfüs erstes Beispiel war offenbar keine echte API-Antwort
(vermutlich aus der deutschen Web-Oberflaeche abgetippt/uebersetzt beim Posten). Dietmar-
Hinweis (23.09.2026): Lütfü ist vermutlich kein Programmierer -- deshalb NICHT nach dem
Schema-Unterschied gefragt (koennte er kaum beantworten), stattdessen selbst geklaert und
nur noch simple, ohne Technikwissen beantwortbare Fragen gestellt (Parameternummern im
Webinterface ablesen).

**Weitere Erkenntnisse aus der offiziellen Doku, relevant fuers spaetere Modul:**
- `/JK=<Kategorie>`/`/JC=<Parameter,...>` liefern `ParameterDefinition` inkl. `name`,
  `unit`, `possibleValues` (Enum-Beschreibungen), `dataType` -- BSB-LAN ist teilweise
  SELBSTBESCHREIBEND, anders als unsere Modbus-Registerkarten (WPMBHUB_Drivers), die alles
  statisch vorhalten muessen. Koennte die Registerkarte deutlich schlanker machen (Namen/
  Einheiten vom Geraet lesen statt hart im Code).
- `/JS` (Schreiben) und `/JB` ("Liste aller schreibbaren Parameter") existieren offiziell --
  Schreiben waere hier protokollseitig vorgesehen, anders als bei WPModbusHub (v1 bewusst
  nur lesend) faellt die Grundsatzfrage "geht das ueberhaupt" schon mal weg, falls spaeter
  gewuenscht (v1 bliebe trotzdem nur lesend, analog zu allen anderen WP-Modulen).
- `/Q` liefert die geraetespezifische Parameterliste direkt vom BSB-LAN-Geraet als
  Download -- das waere die verlaesslichste Quelle fuer Lütfüs konkrete Parameternummern,
  noch besser als einzelne Beispiele oder Frederiks Datei aus zweiter Hand.
- Transportarten: HTTP/JSON-Polling (wie hier angefragt) ODER MQTT (von BSB-LAN offiziell
  EMPFOHLEN, Topic-Schema `<Topic>/<Geraete-ID>/<Kategorie>/<Parameter>` mit /status,/set,
  /poll). Fuer ein erstes Modul spricht HTTP/JSON-Polling trotzdem dafuer: kein zusaetzlicher
  MQTT-Broker als Voraussetzung noetig, konsistent mit dem Zyklus-Poll-Muster von
  WPModbusHub/SamsungEhs -- MQTT waere ein moeglicher spaeterer Ausbau, kein v1-Blocker.

**Update 23.09.2026 (zweite Recherche, Dietmars Hinweis "gibt es ein Forum fuer
Waermepumpen und Heizungen"):** Websuche (haustechnikdialog, GitHub, diverse Blogs) ergab
einen Blog eines ANDEREN Fujitsu-Waterstage/RVS21-Besitzers mit BSB-LAN
(mattstech.info/posts/fujitsu-bsblan-monitoring/ + .../fujitsu-waterstage-domotica/),
der eine vollstaendige Parameterliste fuer genau diese Baureihe veroeffentlicht hat.
**Starke Gegenprobe:** seine dort gelisteten Vorlauf-/Ruecklauf-Parameter (8412/8410)
stimmen EXAKT mit Lütfüs eigenen, bereits bestaetigten Werten ueberein -- deutlicher
Hinweis, dass der Rest der Liste ebenfalls fuer seine Anlage passt:

| Ident | Parameter | Quelle |
|---|---|---|
| Aussentemperatur | 8700 | mattstech.info, deckt sich mit Lütfüs eigenem Beispiel |
| Vorlauftemperatur | 8412 | mattstech.info, EXAKT identisch mit Lütfüs eigenem Wert |
| Ruecklauftemperatur | 8410 | mattstech.info, EXAKT identisch mit Lütfüs eigenem Wert |
| Warmwasser Ist | 8830 ("DHW temp actual value top") | mattstech.info, NOCH NICHT von Lütfü bestaetigt |
| Warmwasser Soll | 8831 ("DHW temp current setpoint", aktuell wirksam) bzw. 1610 ("DHW temp nominal setpoint", Komfort-Vorgabe) -- welches der Vertrag will, noch offen | mattstech.info, NOCH NICHT von Lütfü bestaetigt |
| Betriebsart | 700 | mattstech.info UND BSB-LANs eigenes offizielles Doku-Beispiel (homeautomation.html, "Parameter 700 = Betriebsart Heizkreis 1") -- zwei unabhaengige Quellen |

**Update 23.09.2026 (Lütfüs Bestaetigung, Forum-Post #8) -- ALLE SECHS Werte live
bestaetigt:** "Die Werte sind identisch mit den Werten, die die Anlage auf dem Display
anzeigt." Damit ist die komplette Basisregisterkarte an echter Hardware verifiziert:

| Ident | Parameter | Bestaetigter Wert (23.09.2026) |
|---|---|---|
| Aussentemperatur | 8700 | 11,9 °C (Lütfüs eigenes erstes Beispiel) |
| Vorlauftemperatur | 8412 | 23,8 °C |
| Ruecklauftemperatur | 8410 | 33,4 °C |
| Warmwasser Ist | 8830 ("Trinkwassertemperatur-Istwert Oben (B3)") | 52,5 °C |
| Warmwasser Soll | 8831 ("Trinkwassertemperatur-Sollwert aktuell") | 55,0 °C |
| Betriebsart | 700 (ENUM) | 0 = "Schutzbetrieb" |

Betriebsart (700) ist ein ENUM mit `desc`-Klartext direkt von BSB-LAN mitgeliefert
("Schutzbetrieb" bei Wert 0) -- muss NICHT wie bei anderen Herstellern lokal in eine
Klartext-Tabelle uebersetzt werden, BSB-LAN liefert die Beschreibung schon mit.

**Damit ist genug fuer einen ersten Modulentwurf da.** Bekannte Einschraenkung bleibt:
Lütfüs Parameterdefinition ist von einem BSB-LAN-Maintainer aus seinen eigenen Rohdaten
erstellt -- ob dieselben Parameternummern 1:1 auf ANDERE RVS21-Anlagen (andere
Konfiguration/Firmware-Stand) uebertragbar sind, ist damit noch nicht gesagt, nur fuer
Lütfüs eigene Anlage bestaetigt (Muster: IDM-PDF gilt fuer eine ganze Reglerfamilie, das
hier vorerst nur fuer EIN Geraet) -- deshalb im neuen Modul frei editierbare
Parameternummern statt einer festen Registerkarte.

**Update 23.09.2026 -- Dietmar-Entscheidung "Ja, bauen" (AskUserQuestion), umgesetzt.**
Neues, eigenes Repo **WPBsbLan** (`DG65/NRGWPBsbLan`, Praefix `WPBSBL`, lokal
`/Users/dietmar/Nextcloud/Claude/WPBsbLan/`), NICHT Teil von WPHub -- siehe eigene
CLAUDE.md dort fuer Architektur/Details. Version 0.1.0 gepusht (`ems-integration` +
`beta`, Commit `3be1b05`), 58-Pruefungen-Pruefstand, neun Mutationen geprueft. Fuenfter
Baustein der Waermepumpen-Vertikale neben WPHub/HeishaMon/WPModbusHub+Gateway/SamsungEhs.
Noch offen: Forumsantwort an Lütfü mit dem Ergebnis, Forumsthread fuer WPBsbLan selbst
(noch keiner -- `ForumHint()` liefert bewusst `null` bis dahin).

## Vaillant: camelCase-Fix + vrc700-Anlauf (0.11.0, 25.09.2026)

cbeham hat sich im Thread gemeldet (Beitrag #19/#20/#22): WPHub installiert, nur
"Panasonic" sichtbar (veraltete Store-Version, Vaillant ist seit 0.10.0 im Code --
Update-Hinweis gepostet), danach als echter myVAILLANT-Kontoinhaber getestet
(Vaillant LWP VWF117 + recoVair365/4-Lueftung). Login klappte ("Angemeldet,
Zugangsschluessel gespeichert"), aber "im Konto wurde keine Anlage gefunden" --
Debug-Screenshot zeigte die Ursache: `Vaillant/Geraete: Uebersprungen (Regler-Typ
"vrc700" noch nicht unterstuetzt)`.

**Zwei Funde beim Nachlesen des myPyllant-Quelltexts (github.com/signalkraft/myPyllant,
25.09.2026, NICHT geraten):**

1. **Bug im bestehenden "tli"-Pfad, unabhaengig von cbehams Anlage.** Die rohe
   Vaillant-API liefert camelCase-Feldnamen (z. B. `outdoorTemperature`), myPyllant
   wandelt das selbst per `dict_to_snake_case()` (Regex `(?<!^)(?=[A-Z])`, Unterstrich
   vor JEDEM Grossbuchstaben) in snake_case um -- WPHub hatte diesen Konvertierungsschritt
   nie gebaut, sondern gleich die snake_case-Namen aus myPyllants eigenen (bereits
   konvertierten) Pydantic-Modellen als vermeintliche Roh-Feldnamen uebernommen. Ohne
   Konvertierung waeren bei JEDER tli-Anlage (nicht nur bei cbeham) alle Temperaturfelder
   leer geblieben -- nie aufgefallen, weil noch kein Tester bis zu den echten Werten kam.
   Fix: `WPHUB_VaillantClient::snakeCaseKeysDeep()`, 1:1-Nachbau der Python-Regex,
   angewendet in `parseTliBody()`.
2. **vrc700 hat eine EIGENE Basis-URL**, nicht die tli-Basis mit anderem Pfad-Suffix
   (`.../vrc700/v1` statt `.../end-user-app-api/v1`, aus `myPyllant.const.API_URL_BASE`).
   Dazu ein Textersatz VOR dem JSON-Dekodieren (`domesticHotWater`->`dhw`,
   `DomesticHotWater`->`Dhw`) -- 1:1 aus `myPyllant.api.get_systems()`. Neu:
   `getSystemVrc700()`/`parseVrc700Body()`, `refreshDevicesVaillant()` ruft das jetzt
   auf statt zu ueberspringen. `scf`/iQconnect bleibt uebersprungen (laut Referenz-
   Kommentar strukturell ohne aggregiertes System).

**Bewusst NICHT geraten:** welche Feldnamen eine echte vrc700-Anlage nach der
Konvertierung tatsaechlich liefert (Akronym-Handling wie bei DHW macht das Ergebnis
NICHT 1:1 identisch mit tli, z. B. `_dhw` statt `_d_h_w`) -- `maintainDeviceVariablesVaillant()`
liest weiterhin nur die bei tli bestaetigten Feldnamen; findet sie keinen Treffer, bleibt
die Anlage erreichbar/erkannt, aber ohne Werte. Das komplette Roh-System geht zusaetzlich
per `SendDebug('Vaillant/vrc700-Rohdaten', ...)` raus, um von cbeham die echten
Feldnamen zu bekommen -- naechster Schritt nach seinem Update auf 0.11.0.

Pruefstand: 299 Pruefungen (vorher 288), sechs neue Mutationen (`snakeCaseKeysDeep()`
nicht angewendet, DHW-Ersatz fehlt, vrc700-Basis-URL falsch, vrc700 wieder uebersprungen
-- je einmal fuer tli und vrc700) alle gefangen.

## Vaillant: API-Kontingent-Sperrfrist (0.11.1, 25.09.2026)

m_rothenpieler (Forum-Post #24, 2x aroTHERM split 7,5 kW Kaskade, sensoCOMFORT ueber
VR920 -- vermutlich "tli", nicht "vrc700") meldete: Login/Erreichbar funktionierte, aber
keine weiteren Werte, und nach mehreren 60s-Zyklen `GET /v1/homes -> HTTP 403
"Out of call volume quota. Quota will be replenished in 00:02:51."`, danach Erreichbar
auf Alarm. Er hat das Modul wieder entfernt. Seine Vermutung ("Datenstruktur stimmt nicht")
deckt sich vermutlich mit dem gerade erst gefundenen camelCase-Bug (siehe Abschnitt oben,
0.11.0) -- die Kontingent-Sperre ist aber ein ZWEITES, unabhaengiges Problem: WPHub fragt
bislang JEDEN Zyklus ungebremst erneut an, auch direkt nach einem 403, was die Sperre nur
verlaengert haben duerfte.

**Fix:** `WPHUB_VaillantClient::parseQuotaRetrySeconds()` liest Vaillants eigene Angabe
("Quota will be replenished in HH:MM:SS") aus der Fehlerantwort, `failApi()` setzt das
oeffentliche `$client->quotaRetryAfterSeconds`, sobald HTTP 403 kommt (Fallback 5 Minuten,
falls das Zeitmuster mal fehlt). `updateVaillant()` legt daraus eine Sperrfrist
(`VAI_RetryNotBefore`-Attribut) an und ueberspringt waehrend dieser Zeit den kompletten
Zyklus -- kein weiterer API-Aufruf, keine weitere Protokollzeile, bis die Sperrfrist um ist.
**Noch NICHT geloest:** ob das Kontingent pro Konto oder GETEILT ueber den oeffentlichen,
festen `SUBSCRIPTION_KEY` (alle myPyllant-/WPHub-Nutzer weltweit) gilt, ist unbekannt --
falls Letzteres, hilft eine laengere Pause nur bedingt. Kein Anlass, den Subscription-Key
zu aendern (oeffentlich, aus myPyllant selbst, keine Alternative bekannt).

Testbarkeit: `vaillantClient()` hat jetzt denselben `$GLOBALS['ips']['vaillantClientFactory']`-
Testseam wie WPBsbLan (`bsbClientFactory`) -- vorher liess sich `updateVaillant()` gar
nicht ohne echten Netzzugriff pruefen. Pruefstand 305 -> 311, sechs neue Mutationen
gefangen (inkl. der Verdrahtung in `failApi()`, direkt am echten Client statt nur an der
Attrappe getestet).

## Erste echte Vaillant-Bestaetigung + offene Datenluecken (0.11.2, Forum-Post #26, 25.09.2026)

Markus (m_rothenpieler) hat 0.11.1 installiert: **Login funktioniert, erste Werte kommen
an** -- Erreichbarkeit OK, Aussentemperatur 14,4 °C, Vorlauftemperatur 31,2 °C,
Puffertemperatur oben 31,2 °C, Systemdruck 1,90 bar. Damit ist der camelCase-Fix (0.11.0)
UND die Kontingent-Sperrfrist (0.11.1) an echter Hardware bestaetigt -- der erste
tatsaechlich funktionierende Vaillant-Login im gesamten Modul.

**Zwei offene Punkte, NICHT geraten geloest:**
1. **Vorlauf- und Puffertemperatur sind bei ihm exakt identisch und aendern sich synchron.**
   Koennte an seiner Anlagentopologie liegen (Kaskade mit hydraulischer Weiche/Puffer, wo
   Systemvorlauf = Puffer-oben-Temperatur physikalisch plausibel gleich sein KOENNTE) oder
   an einer falschen Feldzuordnung im Code. Ohne sein rohes System-JSON nicht zu klaeren.
2. **Warmwasser/Betriebszustaende/Energie/Kaskaden-Einzelgeraete fehlen komplett**, obwohl
   in der myVAILLANT-App teilweise sichtbar. Beim Nachlesen im myPyllant-Datenmodell
   (models.py, 25.09.2026): DHW steckt in `System.domestic_hot_water` (eigene LISTE,
   eigene Klasse `DomesticHotWater` mit `current_dhw_temperature`/`tapping_setpoint`/
   `operation_mode_dhw`), Kreise in `System.circuits` (Liste), Kaskaden-Einzelgeraete in
   `System.devices` (Liste, `System.primary_heat_generator`), Energie ueber
   `Device.data`/`DeviceData`-Klassen (eigene History-Buckets). **WPHub liest bislang nur
   flache `state.system.*`-Felder** -- die reichhaltigeren Listen-Strukturen sind noch NICHT
   angebunden. Das ist ein groesserer Ausbau als die bisherigen Fixes (mehrere neue
   Unterstrukturen, nicht nur ein Feldname), noch keine Dietmar-Entscheidung dazu.

**Sofortmassnahme:** tli-Rohdaten gehen jetzt ebenso wie vrc700 per
`SendDebug('Vaillant/tli-Rohdaten', ...)` raus (vorher nur vrc700) -- Markus um seinen
Dump gebeten, um beide Punkte an echten Daten statt an weiteren Vermutungen zu klaeren
(genau das Muster, das bei IDM/Proxon/SamsungEhs/WPBsbLan schon funktioniert hat).
Pruefstand 311 -> 312.

## Fix: Timer blieb nach Kontingent-Fehler bei der Token-Erneuerung stehen (0.11.3, Forum-Post #28, 25.09.2026)

Markus (m_rothenpieler) meldete nach 0.11.2-Update: Instanz haengt auf "Erreichbar =
Alarm", 20+ Minuten ohne neue Werte UND ohne weitere Debug-Eintraege trotz 600s-
Intervall -- Vermutung: Timer laeuft nach der Kontingent-Pause nicht wieder an.

**Ursache gefunden (eigener Bug in 0.11.1):** Die Sperrfrist aus 0.11.1 deckt nur
`refreshDevicesVaillant()` (den Datenabruf) ab. `vaillantEnsureToken()` ruft bei einem
abgelaufenen Access-Token separat `client->refresh()` auf -- schlaegt DAS am selben
Kontingent-Fehler fehl (plausibel: gleiche Vaillant-API, gleiches Kontingent), griff
bisher der ALTE Code: "Zugangsschluessel kaputt" -> `SetTimerInterval('WPHUB_UpdateTimer',
0)` -- Timer komplett aus, keine automatische Erholung, egal wie lange man wartet.

**Fix:** `vaillantEnsureToken()` prueft jetzt genau wie `updateVaillant()` selbst
`$client->quotaRetryAfterSeconds` nach einem `refresh()`-Fehlschlag -- bei einem
Kontingent-Fehler gilt dieselbe Sperrfrist (Timer bleibt an), nur ein ECHTER
Erneuerungsfehler (falscher/widerrufener Refresh-Token) schaltet den Timer weiterhin ab
wie bisher (keine Regression, extra Testfall dafuer).

Pruefstand 312 -> 317 (inkl. `FakeVaillant::refresh()`, vorher fehlte diese Attrappen-
Methode komplett -- `updateVaillant()` haette bei einem abgelaufenen Test-Token echten
Netzzugriff versucht). Eine neue Mutation gefangen.

## Fix: Warmwasser + neue Heizkreis-1-/Raumklima-Felder anhand echter Rohdaten (0.11.4, Forum-Post #30, 25.09.2026)

Markus (m_rothenpieler) hat auf meine Bitte in der 0.11.2-Antwort (Punkt 1 oben, "ohne
sein rohes System-JSON nicht zu klaeren") seine komplette tli-Rohantwort geschickt
(VRC720-Kaskade, Datei `vaillant_tli_2026-09-25_210547_raw.json`). Damit sind beide
offenen Punkte aus 0.11.2 geklaert -- diesmal an echten Daten, nicht an der
myPyllant-Doku/den Modellnamen geraten:

**Punkt 1 (Vorlauf=Puffer) ist KEIN Bug.** `state.system.system_flow_temperature` und
`state.system.cylinder_temperature_sensor_top_c_h` sind in seiner echten Rohantwort
buchstaeblich derselbe Wert (`33.4375`) -- die Vaillant-API selbst liefert das so auf
seiner Anlage. Code unveraendert gelassen.

**Punkt 2 (Warmwasser/Kreise/Raumklima) -- echter Fix, kein Rateweg mehr noetig:**
Das rohe JSON zeigt exakt die Listen-Struktur, die schon in 0.11.2 aus
`myPyllant/models.py` erwartet wurde, jetzt aber wirklich mit echten Werten belegt:
- `state.dhw[0].current_dhw_temperature` = 49 (Warmwasser Ist) -- der bisherige Pfad
  `state.system.cylinder_temperature_sensor_top_d_h_w` kommt in der echten Antwort an
  KEINER Stelle vor, Warmwasser war deshalb bei jedem Vaillant-Nutzer immer leer.
- `configuration.dhw[0].tapping_setpoint` = 50 (Warmwasser Soll, komplett neu).
- `state.circuits[0].current_circuit_flow_temperature` = 29.5625 /
  `heating_circuit_flow_setpoint` = 30 -- eigener Heizkreis-1-Vorlauf, getrennt vom
  System-Vorlauf. Als `Zone1Ist`/`Zone1Soll` uebernommen (gleicher Ident wie Panasonic),
  damit fuellt `GetFunctions()` `z1WaterTempID`/`z1WaterTargetTempID` automatisch --
  diese Vertragsfelder standen bei jeder Vaillant-Anlage bisher permanent auf 0.
- `state.zones[0].current_room_temperature`/`current_room_humidity` = 20.1 °C / 53 % --
  als Raumtemperatur/Raumfeuchte uebernommen, reiner Zusatzwert wie Systemdruck, kein
  eigenes Vertragsfeld (der Verbund kennt keine Raumklima-*ID).
- `dhw`/`circuits`/`zones` liegen als Index-0-Element einer Liste vor (nicht als
  Zone-`index`, Markus' `dhw[0].index` ist z. B. 255) -- neue private Hilfsfunktion
  `firstListEntry()` holt defensiv das erste Element, liefert `[]` wenn die Liste fehlt
  oder leer ist (kein Fatal Error bei anderen Kontostrukturen).

**Weiterhin offen, bewusst NICHT angegangen:** Energie- und Kaskaden-Einzelgeraetewerte
fehlen laut Markus' eigener Durchsicht in dieser tli-Antwort komplett -- dafuer waere der
separate `Device`/`DeviceData`-Endpunkt noetig (siehe 0.11.2-Abschnitt oben), den WPHub
noch nicht anspricht. Kein Feld dafuer geraten oder vorbereitet.

Pruefstand 317 -> 329 (Fixture 1:1 aus Markus' echtem JSON nachgebaut, inkl. Randfall
fehlender dhw/circuits/zones-Listen). Zwoelf neue Mutationen gefangen (jeder neue
Feldname + jeder `firstListEntry()`-Pfad + ein falscher Listen-Index).

## Fix: Puffer/Warmwasser fehlten bei vrc700-Anlagen (0.11.5, Forum-Post #32, 25.09.2026)

cbeham (VRC700-Kaskade, dieselbe Anlage aus Forum-Post #22/0.11.0) hat nach dem
0.11.4-Update die Instanz-Konfiguration und die Rohdaten-Debugausgabe gepostet:
Variablenliste zeigt Erreichbar/Aussentemperatur/Vorlauftemperatur/WarmwasserSoll/
Zone1Ist/Zone1Soll/Systemdruck/Raumtemperatur/Raumfeuchte -- aber **weder
Puffertemperatur NOCH Warmwasser (Ist)** sind ueberhaupt als Variable angelegt.

**Ursachenfindung an seinem echten vrc700-Rohdump (nicht geraten):** tli und vrc700
sind keine reinen Feldnamen-Synonyme, sondern zwei unterschiedliche Vaillant-
Datenmodelle:
- Puffer oben: tli nennt das Feld `cylinder_temperature_sensor_top_c_h`, vrc700
  dagegen `cylinder_temperature_sensor_top_central_heating` (voll ausgeschriebener
  Name, kein Kuerzel). 0.11.4 kannte nur die tli-Schreibweise.
- Warmwasser Ist: bei tli in `state.dhw[0].current_dhw_temperature` (eigene Liste,
  siehe 0.11.4-Abschnitt oben). Bei vrc700 enthaelt `state.dhw[]` laut cbehams
  Rohdaten NUR `current_special_function`/`index`, keine Temperatur -- die
  Warmwassertemperatur steckt stattdessen als flaches Systemfeld
  `cylinder_temperature_sensor_top_dhw` (und `_bottom_dhw`, ungenutzt) in
  `state.system`, genau wie beim Puffer-Sensor-Namensschema.

**Fix:** neue private Hilfsfunktion `firstValidTemperature(array $candidates): ?float`
probiert eine Liste moeglicher Rohwerte der Reihe nach durch (erster gueltiger
Kandidat gewinnt) -- fuer Puffertemperatur und Warmwasser Ist wird jetzt zuerst der
tli-Pfad, dann der vrc700-Pfad versucht. Markus' tli-Zuordnung (0.11.4) bleibt dadurch
unveraendert, kein Regressionsrisiko fuer seine Anlage.

Pruefstand 329 -> 337 (neue vrc700-Fixture 1:1 aus cbehams echtem Rohdump, direkter
Test von `firstValidTemperature()` inkl. Prioritaets-/Ueberspring-Verhalten). Sechs
neue Mutationen gefangen.

## Neu: vier Vaillant-Rohstatus-Werte (0.11.6, Forum-Post #34, 26.09.2026)

Markus (m_rothenpieler) hat 0.11.4 bestaetigt (Warmwasser Ist/Soll, Zone1 Ist/Soll,
Raumtemperatur/-feuchte -- alles korrekt gefuellt) und einen konkreten Anschluss-
wunsch formuliert: Fuer die Symcon-Visualisierung will er erkennen, ob die Anlage
gerade heizt, Warmwasser bereitet oder in Bereitschaft ist. Aus seinem tli-Rohdatensatz
kennt er bereits vier Kandidatenfelder, weiss aber selbst noch nicht, welches davon
eine aktive Warmwasserbereitung eindeutig anzeigt -- das will er anhand echter
Zyklen (naechste Warmwasserbereitung) selbst beobachten.

**Bewusst KEIN Rateweg:** Statt jetzt zu raten, welcher der vier Rohwerte "aktive
Warmwasserbereitung" bedeutet (und daraus verfrueht `operatingModeNormID` zu bauen),
gehen alle vier unveraendert als eigene String-Variablen raus:
- `Systemstatus` <- `state.system.energy_manager_state`
- `Heizkreis1Status` <- `state.circuits[0].circuit_state`
- `Heizkreis1Betriebszustand` <- `state.circuits[0].calculated_energy_manager_state`
- `WarmwasserSonderfunktion` <- `state.dhw[0].current_special_function`

**Wichtiger Unterschied zwischen den beiden Heizkreis-Feldern, bereits an echten
Daten beobachtet:** In Markus' allererstem Rohdump (Forum-Post #30) hatten die
NICHT aktiven Heizkreise (`circuits[1]`/`circuits[2]`) nur `calculated_energy_
manager_state` ("HEATING_STANDBY"), aber GAR KEIN `circuit_state`-Feld. `circuit_state`
scheint also nur bei aktivem Kreis ueberhaupt vorhanden zu sein, waehrend
`calculated_energy_manager_state` immer da ist -- deshalb werden beide unabhaengig
voneinander gepflegt (jedes mit eigenem `isset()`), keines haengt vom anderen ab.

Bei cbehams vrc700-Anlage (Forum-Post #32-Rohdump) faellt zusaetzlich auf:
`energy_manager_state` stand bei ihm auf `"STANDBY"`, obwohl beide Heizkreise
gleichzeitig `"circuit_state":"HEATING"` meldeten -- vermutlich ein Bereitschafts-
zustand des Waermeerzeugers trotz laufender Umwaelzung, aber bewusst nicht
interpretiert, genau der Fall, den Markus jetzt an echten Zyklen beobachten will.

Pruefstand 337 -> 345 (beide echten Rohdatensaetze um die vier Statusfelder ergaenzt,
plus Randfall "circuit_state fehlt, calculated_energy_manager_state trotzdem da").
Fuenf neue Mutationen gefangen.

## Neu: Heizkreis 2 aus echtem Zweikreis-Rohdump (0.11.7, Forum-Post #36, 26.09.2026)

cbeham hat einen frischen vrc700-Rohdump gepostet (12:05:42, als Antwort auf die
0.11.6-Bitte um Bestaetigung). Zwei Dinge fielen auf, die ueber den reinen Bugfix-
Umfang hinausgehen:

**1. Sein System hat ZWEI eigenstaendige, unterschiedlich aktive Heizkreise.**
`state.circuits[1]` ("GASTWOHNUNG") ist ein komplett separater Kreis von
`state.circuits[0]` ("EG UND OG") -- bisher wurde nur circuits[0] gelesen (Zone1Ist/
Zone1Soll/Heizkreis1Status/Heizkreis1Betriebszustand), Kreis 2 war unsichtbar. Neu:
`Zone2Ist`/`Zone2Soll` + `Heizkreis2Status`/`Heizkreis2Betriebszustand`, exakt
dieselbe Feldlogik wie fuer Kreis 1, nur an Array-Position 1 statt 0. Ident bewusst
"Zone2Ist"/"Zone2Soll" wie bei SamsungEhs, damit `GetFunctions()` sie automatisch ueber
`z2WaterTempID`/`z2WaterTargetTempID` auflöst -- keine Aenderung an `GetFunctions()`
noetig, exakt dasselbe Muster wie bei Zone1 (0.11.4).

**Wichtige Klarstellung zur Array-Position:** `firstListEntry()` (0.11.4) nahm bisher
IMMER Position 0. Fuer Kreis 2 wurde daraus `listEntryAt($system, $index, ...$path)`
generalisiert (Index als Parameter), `firstListEntry()` ist jetzt nur noch die
Kurzform mit Index 0. Die Array-POSITION (0/1) ist dabei bewusst NICHT dasselbe wie
das `index`-Feld IM Element (das kann fachlich etwas anderes sein, siehe Markus'
`dhw[0].index == 255`) -- direkt mit einem Unit-Test gegen genau diese Verwechslung
abgesichert.

**2. Beobachtung, bewusst NICHT interpretiert:** In cbehams zweitem Rohdump ist
`circuits[0]` inzwischen im Bereitschaftsmodus (`circuit_state: "STANDBY"`) statt
aktiv heizend wie im ersten Dump. Dabei faellt auf: `heating_circuit_flow_setpoint`
steht dann auf `0` (nicht fehlend/null) -- vermutlich ein "kein Sollwert waehrend
Bereitschaft"-Platzhalter, keine echte 0-°C-Vorgabe. Bewusst NICHT herausgefiltert
(waere eine Interpretation ohne weitere Bestaetigung an mehreren Anlagen) -- der
Rohwert 0.0 geht unveraendert durch, mit einem erklaerenden Codekommentar direkt an
der Stelle. Gilt fuer Kreis 1 ebenso (latent seit 0.11.4, jetzt erstmals an echten
Daten beobachtet und dokumentiert statt still hingenommen).

Pruefstand 345 -> 357 (Zone2-Fixture aus cbehams beiden echten Rohdumps, Randfall
"nur ein Heizkreis" mit Markus' Anlage, direkter Unit-Test fuer `listEntryAt()`
inkl. Abgrenzung von dessen `index`-Feld-Verwechslungsgefahr). Vier neue Mutationen
gefangen.

## Vaillant BetriebsartNorm endlich befuellt (0.12.0, Forum-Post #38, 26.09.2026)

Markus hat genau das geliefert, worum in 0.11.6 gebeten wurde: einen ueber mehrere
Zyklen beobachteten echten Warmwasser-Ladevorgang, mit `state.system.
energy_manager_state` als Tabelle protokolliert (Warmwasser-Ist stieg dabei von
45,0 auf 51,5 °C):

| Uhrzeit | Systemstatus | Heizkreisstatus |
|---|---|---|
| 13:24-13:34 | DHW (Warmwasserbereitung laeuft) | STANDBY |
| 13:44 | HEATING | HEATING |
| ab 14:04 | STANDBY | STANDBY |

Drei Werte, alle drei jetzt real bestaetigt -- kein Rateweg mehr noetig fuer genau
diese Zuordnung. Bemerkenswert: waehrend der Warmwasserbereitung selbst steht der
Heizkreis auf STANDBY (kein Widerspruch -- der Heizkreis heizt in dem Moment
tatsaechlich nicht den Raum, das macht die Zuordnung erst eindeutig). `normalizeVaillantEnergyManagerState()` bildet STANDBY->0,
HEATING->1, DHW->3 auf das bestehende `WPHUB.BetriebsartNorm`-Profil ab (dasselbe
Profil/Enum wie bei Panasonic ueber `normalizeOperatingMode()`, contractVersion
1.4 seit HeishaMon-Abstimmung 13.08.2026) -- `GetFunctions()`s
`operatingModeNormID => contractFieldID($prefix, 'BetriebsartNorm')` ist bereits
herstellerneutral, keine Aenderung dort noetig.

**Bewusst NICHT auf "Kuehlen" erweitert:** Kein einziger Vaillant-Tester hat bisher
einen Kuehl-Zustand gemeldet, deshalb bleibt jeder unbekannte Rohwert -1 (Unbekannt)
statt geraten einem der Kuehl-Enum-Werte (2/4/5) zugeordnet zu werden.

**Nebenbefund, den Markus selbst explizit macht:** `current_special_function`
(Warmwasser-Sonderfunktion, seit 0.11.6 als reiner Rohwert gepflegt) blieb waehrend
der GESAMTEN Warmwasserbereitung auf `REGULAR` stehen -- damit ist klar, dass dieses
Feld NICHT die urspruenglich vermutete Anzeige fuer "Warmwasserbereitung aktiv" ist.
Bleibt unnormalisiert, keine Vertragsanbindung dafuer gebaut.

**Zurueckgestellt, nicht umgesetzt:** Markus schlaegt vor, `client->getHomes()` nicht
mehr bei JEDEM Zyklus aufzurufen (aktuell in `refreshDevicesVaillant()` unbedingt),
sondern die bekannte systemId zu cachen, um API-Kontingent zu sparen -- er nennt es
selbst "bei Gelegenheit". Nicht in dieser Version umgesetzt: das ist eine echte
Architekturaenderung an der Kernabruf-Schleife (wie oft neu abrufen? wie neue/
entfernte Anlagen erkennen? Wechselwirkung mit VAI_DeviceList, das aktuell jeden
Zyklus aus `getHomes()` neu geschrieben wird), an der Kontingent-Code-Pfad schon
zweimal echte Bugs hatte (0.11.1/0.11.3) -- verdient eigene, sorgfaeltige Planung
statt eines schnellen Nebenbei-Fixes. Als Idee dokumentiert, noch keine Umsetzung.

Pruefstand 357 -> 365 (direkter Unit-Test fuer `normalizeVaillantEnergyManagerState()`
mit allen drei bestaetigten Werten + unbekanntem Rohwert, beide bestehenden Vaillant-
Fixtures um die BetriebsartNorm-Erwartung ergaenzt). Sechs neue Mutationen gefangen.

## Vaillant: Anlagenliste/Regler-Typ gecacht (0.12.1, Forum-Post #38, 26.09.2026)

Umsetzung der zuvor zurueckgestellten Idee (siehe 0.12.0-Abschnitt oben), diesmal
nach genauerer Analyse und mit Dietmars ausdruecklicher Freigabe ("Ja, umsetzen"
nach einer separat vorgelegten Skizze).

**Genauer als urspruenglich angenommen:** `refreshDevicesVaillant()` machte nicht
EINEN, sondern DREI API-Calls je Zyklus -- `getHomes()` (1x insgesamt), dazu
`getControlIdentifier()` UND `getSystem()`/`getSystemVrc700()` JE ANLAGE. Bei einem
Ein-Anlagen-Konto (Normalfall) also 3 Calls, nicht 1 -- Markus' eigene Vermutung war
sogar zu vorsichtig.

**Umsetzung:** neue Methode `vaillantSystemsCache(array $bundle, WPHUB_VaillantClient
$client): ?array`, davor in `refreshDevicesVaillant()` geschoben:
- Neue Attribute `VAI_SystemsCache` (JSON: `[{systemId, homeName,
  controlIdentifier}, ...]`) + `VAI_SystemsCacheAt` (Zeitstempel).
- Cache juenger als `VAI_SYSTEMS_CACHE_TTL_SECONDS` (24 h) -> direkt verwenden,
  `getHomes()`/`getControlIdentifier()` entfallen komplett.
- Cache leer/abgelaufen -> `getHomes()` + `getControlIdentifier()` je Anlage wie
  bisher, Ergebnis in den Cache schreiben.
- `getSystem()`/`getSystemVrc700()` bleiben UNVERAENDERT jeden Zyklus bestehen (das
  sind die eigentlichen Messwerte, kein Caching-Kandidat).
- Ein Fehler beim Neu-Abruf (Kontingent oder sonstiger Fehlschlag von `getHomes()`)
  wird weiterhin als NULL nach oben gereicht -- dieselbe, bereits zweimal gebuggte
  `VAI_RetryNotBefore`-Sperrfrist-Logik in `updateVaillant()` deckt also unveraendert
  BEIDE Pfade ab (kein separater Fehlerpfad noetig).
- `LoginVaillant()` setzt `VAI_SystemsCacheAt` auf 0, BEVOR es `refreshDevicesVaillant()`
  aufruft -- eine manuelle (Neu-)Anmeldung erzwingt damit immer eine frische
  Anlagenliste, auch wenn der Cache noch innerhalb der TTL waere (z. B. eine neu
  hinzugefuegte Anlage im myVAILLANT-Konto).

**Bewusst NICHT umgesetzt (siehe Skizze, mit Dietmar abgestimmt):** kein Versuch,
eine entfernte Anlage vorzeitig ueber den HTTP-Statuscode von `getSystem()` zu
erkennen -- dafuer gibt es noch keinen beobachteten Fall, das waere ein Rateweg.
Eine entfernte Anlage faellt spaetestens nach Ablauf der 24h-TTL automatisch weg,
sofort nach einer erneuten manuellen Anmeldung.

**Testaufwand:** `FakeVaillant` um `controlIdentifierCalls` (Liste der angefragten
systemIds) und `loginResult`/`login()`-Override erweitert (Letzteres war fuer
`LoginVaillant()` bislang komplett ungetestet, da `login()` sonst einen echten
ALTCHA-Loesungsversuch + Netzzugriff ausgeloest haette). Direkte Tests: erster
Aufruf ruft `getHomes()`/`getControlIdentifier()` auf, ein SOFORT folgender zweiter
Aufruf NICHT mehr, ein abgelaufener Cache loest erneut aus, `getSystem()`/
`getSystemVrc700()` laufen trotz Cache-Treffer weiter, `LoginVaillant()` erzwingt
einen frischen Abruf trotz warmem Cache. Wie schon beim `VAI_RetryNotBefore`-Fund
im selben Testfile: der gemeinsam genutzte `$mod` haette einen aus einem fruehreren
Testblock uebrig gebliebenen warmen Cache sonst in die Kontingent-Tests
durchgereicht und deren Erwartungen aus dem falschen Grund bestehen lassen --
deshalb `VAI_SystemsCacheAt` dort jetzt explizit vor dem Testblock zurueckgesetzt.

Pruefstand 365 -> 374, fuenf neue Mutationen gefangen.

## Fix: ApplyChanges()+UpdateFormField()-Antipattern (0.12.2, HeishaMon-Fund, 28.09.2026)

HeishaMon hat sich per Cross-Session-Nachricht gemeldet: Symcon hat deren v1.33.0 im
Store-Review abgelehnt, weil `AdoptMeterHubAssignment()` (dort wie bei uns benannt)
`IPS_SetProperty()`+`IPS_ApplyChanges($this->InstanceID)` aufruft und DANACH
`UpdateFormField()` auf dieselbe (dadurch bereits neu geladene) Formular-Session --
Reviewer-Zitat: "Das funktioniert so nicht. Bei ApplyChanges wird das Formular neu
geladen und die UpdateFormField gehen verloren." HeishaMon hat daraufhin bei uns
denselben Fund gemacht und weitergegeben (Prinzip "keine fremden Arbeitsverzeichnisse"
-- Fund melden statt selbst im fremden Repo zu aendern, genau wie wir es umgekehrt
schon mehrfach gehandhabt haben).

**Zwei betroffene Stellen, zwei unterschiedliche Ausgangslagen:**

1. **`AdoptMeterHubAssignment()`** -- `Ext_PowerVariable`/`Ext_EnergyVariable` sind
   ECHTE `RegisterPropertyInteger()`-Felder. Der generische "Änderungen übernehmen"-
   Knopf am Formularende kann sie also selbst speichern, sobald ihr `value` im
   offenen Formular gesetzt ist. Fix (1:1 wie HeishaMons eigener, bereits umgesetzter
   Fix an derselben Stelle): `IPS_SetProperty()`/`IPS_ApplyChanges()` komplett
   entfernt, nur noch `UpdateFormField(..., 'value', ...)` -- der Nutzer prueft den
   Vorschlag und speichert selbst. Die Erfolgsmeldung weist jetzt explizit darauf hin
   ("...zum Speichern unten „Änderungen übernehmen" klicken").
   Kleine, bewusste Abweichung von HeishaMons Fix: die `if ($found['powerID'] > 0)`-
   Wache blieb bestehen (bei HeishaMon schreibt die neue Version unbedingt, auch bei
   0) -- so wird ein bereits im offenen (noch ungespeicherten) Formular eingetragener
   Wert nicht durch eine "nichts gefunden"-0 ueberschrieben, wenn nur EINER der beiden
   Kanaele (Leistung/Energie) eine MeterHub-Zuordnung hat.

2. **`SetManagedBy()`** -- grundlegend anders: `ManagedBy_<prefix>` ist ein rein
   SYNTHETISCHES Formularfeld (kein eigenes `RegisterProperty`), die echte Property
   `DeviceManagedBy` ist ein EINZELNES JSON-Objekt fuer ALLE Geraete. Der generische
   "Übernehmen"-Knopf kennt dieses Feld gar nicht -- `IPS_SetProperty()`+
   `IPS_ApplyChanges()` bleibt hier der EINZIGE Persistenzweg, anders als bei
   `AdoptMeterHubAssignment()`. Der fruehere Kommentar an dieser Stelle ("zulaessig,
   weil echte Nutzeraktion") war deshalb in der Sache richtig, hat aber die eigentliche
   Reviewer-Kritik nicht getroffen: Der mechanische Effekt (UpdateFormField nach
   ApplyChanges wirkungslos) gilt UNABHAENGIG davon, ob die Persistenz legitim ist.
   Analyse ergab: `GetConfigurationForm()` berechnet die Select-Beschriftung
   (`managedBySelectCaption()`) bereits bei JEDEM Aufbau frisch aus der Property --
   der automatische Formular-Reload nach `ApplyChanges()` liefert die korrekte
   Beschriftung also von selbst. Die vormals nachfolgenden `UpdateFormField()`-Aufrufe
   waren damit bereits vorher tote, wirkungslose Last (kein funktionaler Bug fuer den
   Nutzer, aber exakt das Code-Muster, das der Reviewer pattern-matcht) -- einfach
   entfernt, keine Verhaltensaenderung.

**Nicht uebernommen (Feedback der HeishaMon-Nachricht, aber nicht unser Fund):** zwei
weitere generische Store-Review-Punkte (Archiv-Default aus statt an; sortierbare
Listen mit echter Objektbaum-Position) wurden an EMS/SUITE.md weitergegeben, betreffen
WPHub aber nicht direkt genug fuer eine eigene Aenderung in dieser Version.

Pruefstand 374 -> 378 (beide Funktionen komplett neu durchgetestet: kein
`IPS_SetProperty`/kein `IPS_ApplyChanges` mehr bei `AdoptMeterHubAssignment()`, nur
noch Formular-Vorschlag; `SetManagedBy()` ruft nachweislich kein `UpdateFormField()`
fuer die Caption mehr auf, die Korrektheit nach Reload bleibt ueber den bereits
bestehenden frischen-`GetConfigurationForm()`-Test abgesichert). Vier neue Mutationen
gefangen.

## Neu: manueller EMF-Energiedaten-Test (0.13.0, Forum-Post #48/#49, 29.09.2026)

Markus (m_rothenpieler) hat den naechsten, laengst angekuendigten Wunsch konkretisiert:
Stromverbrauch (Heizung/Warmwasser getrennt) und erzeugte Waermemenge, so wie es die
myVAILLANT-App bereits anzeigt. Seine eigene Vermutung aus Forum-Post #38 ("das kommt
vermutlich ueber /emf/v2/...") am myPyllant-Quelltext verifiziert (28.09.2026, KEIN
Rateweg):

- `get_data_by_device()` -> `GET {base}/emf/v2/{systemId}/devices/{deviceUuid}/buckets`
  mit Query `resolution`/`operationMode`/`energyType`/`startDate`/`endDate` -- die
  eigentlichen Verbrauchs-/Ertragswerte.
- `get_systems()` (currentSystem-Teil) -> `GET {base}/emf/v2/{systemId}/currentSystem`,
  keine Query-Parameter -- liefert laut Quelltext eine Geraeteuebersicht (`devices[]`)
  mit den je Geraet verfuegbaren Energiekanaelen (`data[].operation_mode`/`value_type`).

**Nur der zweite (einfachere, parameterlose) Endpunkt wurde gebaut.** Der erste braucht
Kanal-Angaben, die erst aus einer echten `currentSystem`-Antwort hervorgehen -- welche
`operationMode`/`energyType`-Werte Markus' Anlage tatsaechlich liefert, ist unbekannt,
ein Rateweg waere hier fehl am Platz (gleiche Disziplin wie beim gesamten Vaillant-Zweig
seit dem ersten camelCase-Fund). `VaillantClient::getCurrentSystemEmf()` ruft den
Endpunkt ab und parst mit der bereits vorhandenen `parseTliBody()`
(snake_case-Konvertierung identisch zu allen anderen tli-Endpunkten).

**Neuer Knopf "🔋 Energiedaten testweise abrufen"** im Vaillant-Formular
(`TestEmfEndpoint()`), AUSSCHLIESSLICH manuell -- Markus hat in Post #48 ausdruecklich
gebeten, das nicht in den 300/600s-Takt zu haengen ("Für Energie reichen aus meiner
Sicht deutlich größere Intervalle vollkommen aus"). Dumpt die Rohantwort per SendDebug
(Topic "Vaillant/emf-currentSystem-Rohdaten"), baut aber noch KEINE eigenen Variablen --
naechster Schritt ist, Markus (und ggf. cbeham fuer vrc700) um den Knopfdruck + die
Debug-Ausgabe zu bitten, dann erst den `buckets`-Endpunkt mit den echten Kanal-Werten
bauen.

**Regler-Typ-Unsicherheit dokumentiert, nicht geraten:** myPyllants `get_api_base()`
faellt beim `currentSystem`-Aufruf ohne expliziten `control_identifier`-Parameter auf
"tli" zurueck -- ob der Endpunkt bei einer reinen vrc700-Anlage (cbeham) ueberhaupt
funktioniert, ist aus dem gegengelesenen Quelltext nicht sicher zu sagen. Ueber
`API_BASE_TLI` implementiert wie im Referenzprojekt, Unsicherheit im Code dokumentiert
statt stillschweigend als "funktioniert ueberall" angenommen.

Pruefstand 378 -> 386 (Verkabelung von `TestEmfEndpoint()`: kein Login -> Fehlermeldung
ohne Debug-Eintrag, keine bekannte Anlage -> Fehlermeldung ohne API-Aufruf, Erfolg ->
SendDebug + Erfolgsmeldung mit Zaehler, Fehlschlag -> Fehlermeldung statt stiller Leere;
`getCurrentSystemEmf()` selbst nur ueber `FakeVaillant` getestet, wie alle anderen
HTTP-basierten Client-Methoden dieser Klasse). Drei neue Mutationen gefangen.

## EMF-Struktur bestaetigt + Buckets-Testabruf (0.13.1, Forum-Post, 29.09.2026)

Markus hat den in 0.13.0 gebauten Testknopf gedrueckt und die ECHTE `currentSystem`-
Antwort seiner sensoCOMFORT-Kaskade gepostet -- damit war die aus dem myPyllant-
Quelltext abgeleitete Vermutung ("liefert vermutlich ein `devices[]`-Array") WIDERLEGT,
nicht bestaetigt. Die echte Struktur:

```
{
  "system_type": "HEATPUMP_CASCADE",
  "gateway": null, "solar_station": null, "ventilation": null,
  "has_emf_capable_devices": true,
  "electric_backup_heater": { "device_uuid": "...", "product_name": "Hydraulic station",
    "data": [ {"operation_mode": "...", "value_type": "...", "calculated": bool, "from": "...", "to": "..."}, ... ] },
  "primary_heat_generator": { "device_uuid": "...", "product_name": "aroTHERM", "data": [...] },
  "secondary_heat_generators": [ { "device_uuid": "...", "product_name": "aroTHERM", "data": [...] } ]
}
```

Benannte Geraete-ROLLEN (Objekt oder Liste), kein generisches Array -- neue Methode
`emfDeviceRoles()` liest genau diese fuenf bekannten Schluessel aus (die drei
Einzel-Objekte + die Liste), laesst `null`-Rollen (bei ihm gateway/solar_station/
ventilation) automatisch raus.

**Reale Kanal-Werte, jetzt bestaetigt statt vermutet:**
- `operation_mode`: `HEATING`, `DOMESTIC_HOT_WATER`.
- `value_type`: `CONSUMED_ELECTRICAL_ENERGY`, `HEAT_GENERATED`, `EARNED_ENVIRONMENT_ENERGY`
  -- genau die drei Kategorien, die Markus urspruenglich wollte (Stromverbrauch,
  erzeugte Waermemenge, Umweltenergie).
- `calculated`: bei der Waermepumpe selbst ist `HEAT_GENERATED` `calculated: true`
  (ein abgeleiteter Wert, keine rohe Messung) -- bei `electric_backup_heater` dagegen
  `calculated: false` fuer alle vier Kanaele. Fuer eine spaetere Variablen-Praesentation
  relevant (ggf. kennzeichnen, dass ein Wert berechnet statt gemessen ist), aber noch
  keine Entscheidung dazu.
- Bei ihm insgesamt 13 Kanaele: 4 am Zusatzheizer, 6 an der Haupt-Waermepumpe (inkl.
  Umweltenergie fuer beide Betriebsarten), 3 an der zweiten Kaskaden-Waermepumpe (nur
  Heizen, keine Warmwasserbeteiligung -- plausibel, dass nur die Haupt-Waermepumpe
  Warmwasser bereitet).

**TestEmfEndpoint() zweistufig erweitert:** nach `currentSystem` wird fuer JEDEN in
`emfDeviceRoles()` gefundenen Kanal zusaetzlich ein `getDeviceDataBuckets()`-Testabruf
gemacht (Aufloesung `DAY`, festes 3-Tage-Fenster statt der vollen verfuegbaren Historie
aus `data[].from` -- haelt die Testantwort klein). Bewusst mehrere API-Aufrufe in einem
Klick (bei Markus 13) -- die Kontingent-Sorge betraf ausdruecklich den automatischen
Takt, nicht einen seltenen, bewussten Debug-Klick. Response-AUFBAU eines einzelnen
Buckets-Eintrags weiterhin unbestaetigt, deshalb weiterhin nur SendDebug, keine eigenen
Variablen -- naechster Schritt braucht Markus' Rueckmeldung zu DIESER Debugausgabe.

Pruefstand 386 -> 397 (`emfDeviceRoles()` direkt getestet mit einer 1:1-Fixture aus
Markus' echter Antwort inkl. Randfall "null-Rollen fallen raus"; `TestEmfEndpoint()`
um die vollstaendige Buckets-Schleife erweitert getestet: alle 13 Kanaele aufgerufen,
richtige operationMode/energyType/Aufloesung je Aufruf, SendDebug je Kanal). Sechs neue
Mutationen gefangen.

## Vaillant-Energiedaten automatisch befuellt (0.14.0, Forum-Post, 29.09.2026)

Markus hat den 0.13.1-Testknopf gedrueckt und die KOMPLETTE Buckets-Debugausgabe als Datei
geschickt (alle 13 Kanaele) -- damit war der Response-AUFBAU endlich bestaetigt, nicht mehr
nur die Anfrage-Seite:

```
{
  "start_date": "...", "end_date": "...", "resolution": "DAY",
  "operation_mode": "...", "energy_type": "...",
  "total_consumption": <Zahl, Wh, Summe ueber das gesamte Zeitfenster>,
  "data": [ {"start_date": "...", "end_date": "...", "value": <Zahl, Wh>}, ... ]
}
```

**Physik-Gegenprobe an Markus' echten Zahlen bestanden** (wichtiger als jede Doku): fuer
jedes Geraet und jede Betriebsart gilt exakt `CONSUMED_ELECTRICAL_ENERGY +
EARNED_ENVIRONMENT_ENERGY = HEAT_GENERATED` (z. B. primary_heat_generator/HEATING:
2000 + 10000 = 12000 Wh). Bestaetigt: Werte sind in Wh, `total_consumption` ist bereits
korrekt aufsummiert -- kein manuelles Aufsummieren der `data[]`-Eintraege noetig, wenn das
angefragte Zeitfenster (hier: heute 00:00 UTC bis jetzt) ohnehin nur einen Bucket ergibt.

**Nebenbefund aus Markus' echten Daten, wichtig fuer die Aggregation:**
- `electric_backup_heater` hat GAR KEINEN `EARNED_ENVIRONMENT_ENERGY`-Kanal (reiner
  Widerstandsheizer, keine Umweltenergie) -- nur CONSUMED/HEAT_GENERATED fuer beide
  Betriebsarten.
- `secondary_heat_generators[0]` hat KEINE `DOMESTIC_HOT_WATER`-Kanaele ueberhaupt (nur
  der Haupt-Waermeerzeuger bereitet bei ihm Warmwasser).
- Der Zusatzheizer lief bei Markus nur mit ~0,24 kWh/3 Tage (~70 Wh/Tag) -- Markus selbst
  hat das treffend als Elektronik-/Hydraulikstation-Standby eingeordnet, kein echter
  Heizstabeinsatz. Keine Interpretation dazu im Code, nur der Rohwert flieszt in die
  Summe ein.

**Umsetzung:** `updateVaillantEnergy()` (eigener Takt, `VAI_ENERGY_REFRESH_INTERVAL_
SECONDS` = 1 Stunde, `VAI_EnergyRefreshedAt`-Attribut) wird von `updateVaillant()` NACH
dem erfolgreichen Haupt-Refresh aufgerufen -- ein Fehlschlag dort (auch Kontingent)
beeinflusst niemals den Haupt-Zyklus-Status, nur die Energie-Variablen bleiben beim letzten
Stand. `maintainDeviceEnergyVaillant()` summiert je (operation_mode, energy_type)-Kombination
ueber ALLE `emfDeviceRoles()`-Geraete (Markus' eigener Wunsch, Forum-Post: "eine Aufteilung
auf die beiden einzelnen Wärmepumpen wäre für mich gar nicht zwingend nötig") und befuellt:
- `EnergieHeizenHeute`/`EnergieWarmwasserHeute`/`EnergieGesamtHeute` -- DIESELBEN Idents wie
  bei Panasonic (`dailyEnergyHeatingID`/`-DHWID`/`-TotalID` in `GetFunctions()`, bereits
  herstellerneutral) -- keine Vertragsaenderung noetig.
- `WaermeHeizenHeute`/`WaermeWarmwasserHeute`/`UmweltenergieHeizenHeute`/
  `UmweltenergieWarmwasserHeute` -- NEU, (noch) kein Verbund-Vertragsfeld dafuer (kein
  SUITE.md-Eintrag), reine Zusatzwerte wie Systemdruck/Raumtemperatur.

Zeitfenster bewusst "heute 00:00 UTC bis jetzt" (nicht lokale Mitternacht) -- passt zu den
UTC-ausgerichteten Bucket-Grenzen der API selbst, einfacher als Zeitzonenumrechnung, minimale
Ungenauigkeit (1-2h Versatz zur deutschen Mitternacht durch CET/CEST).

Pruefstand 397 -> 419 (Aggregation ueber drei Geraete direkt getestet, inkl. der beiden
Luecken-Faelle "kein EARNED-Kanal beim Zusatzheizer"/"kein DHW-Kanal beim Zweit-
Waermeerzeuger"; GetFunctions()-Verkabelung gegengeprueft; Takt-Gating (frisch/abgelaufen)
und Kontingent-Fehlerpfad der neuen updateVaillantEnergy() einzeln getestet). Sieben neue
Mutationen gefangen.

## Fix: Tageswechsel lief auf UTC- statt Ortszeit-Mitternacht (0.14.1, Forum-Post, 29.09.2026)

Markus hat direkt nach dem 0.14.0-Release (noch bevor er ueberhaupt echte Werte
gegengeprueft hat) beim Lesen der Bucket-Rohdaten selbst bemerkt: das "heute"-Zeitfenster
begann bei "UTC-Mitternacht bis jetzt" -- fuer ihn (Deutschland, CET/CEST) haette der
Tageswechsel damit um 01:00 Uhr (Winterzeit) bzw. 02:00 Uhr (Sommerzeit) Ortszeit
stattgefunden, nicht um Mitternacht. Aufmerksame Frage, kein von mir selbst gefundener Bug --
genau die Art Detail, die nur an echten Daten aus der richtigen Zeitzone auffaellt.

**Fix:** neue Methode `vaillantLocalTimezone()` leitet aus `VAI_Country` (demselben Feld,
das auch fuer den Realm bei der Anmeldung verwendet wird) eine passende IANA-Zeitzone ab --
"Europe/Berlin" fuer alle `VAILLANT_COUNTRIES` ausser dem Vereinigten Koenigreich (das
gesamte CET/CEST-Gebiet hat identische EU-weite Umstellungstermine, "Europe/Berlin" ist
dafuer keine Naeherung, sondern zutreffend), "Europe/London" fuer das Vereinigte Koenigreich
(GMT/BST, andere Zeitzone). `maintainDeviceEnergyVaillant()` berechnet jetzt Ortszeit-
Mitternacht und wandelt SIE nach UTC (nicht umgekehrt) -- `getDeviceDataBuckets()` selbst
bleibt unveraendert (erwartet weiterhin UTC-Instanzen, formatiert mit literalem "Z"-Suffix).

Pruefstand 419 -> 424 (Regressionsschutz: Zeitfenster ist nachweislich NICHT mehr
UTC-Mitternacht; `vaillantLocalTimezone()` direkt getestet fuer Deutschland/Oesterreich
[Europe/Berlin] und das Vereinigte Koenigreich [Europe/London]). Zwei neue Mutationen
gefangen.

## Vaillant: "Heizen heute" weiterhin falsch nach 0.14.1 — Diagnose vorbereitet, Ursache offen (0.14.2, Forum-Post, 30.09.2026)

Markus (m_rothenpieler) hat nach dem 0.14.1-Update (lokale statt UTC-Mitternacht)
eine echte Gegenprobe gemacht (myVAILLANT-App vs. WPHub, ca. 11:30 Uhr): Heizung
0,9 kWh (App) vs. 0,03 kWh (WPHub), Warmwasser 1,0 vs. 1,00 kWh (passt exakt).
Seine eigene, unbestaetigte Vermutung: der Abfragebeginn liegt zwar jetzt korrekt
an Ortszeit-Mitternacht, aber `resolution=DAY`-Buckets werden von der API
moeglicherweise weiterhin nur je aktuellem UTC-Tagesbucket ausgewertet -- im
deutschen Sommer faellt "heute ab Mitternacht" bis 02:00 Uhr Ortszeit noch in den
GESTRIGEN UTC-Bucket (22:00-24:00 UTC), dessen Beitrag zu `total_consumption`
dann fehlen koennte.

**Bewusst NICHT sofort "repariert"** -- ob das ueberhaupt die Ursache ist, ist
unbestaetigt, und eine Aggregationsaenderung ins Blaue waere genau der Rateweg,
den dieser Vaillant-Zweig seit dem allerersten camelCase-Fund konsequent
vermeidet. Stattdessen zwei Vorbereitungsschritte, damit die naechste Rueckmeldung
die Ursache tatsaechlich zeigt:

1. **`vaillantTodayWindowUtc()`** (neue private Methode, Ortszeit-Mitternacht ->
   UTC, wie schon 0.14.1) wird jetzt an BEIDEN Stellen verwendet, die ein
   "heute"-Fenster brauchen: `maintainDeviceEnergyVaillant()` (der echte Takt,
   unveraendertes Verhalten, nur extrahiert) UND `TestEmfEndpoint()` (der manuelle
   Testknopf, der vorher ein eigenes, unabhaengiges "letzte 3 Tage"-Fenster nutzte
   -- IMMER volle UTC-Tage, konnte den UTC/Ortszeit-Randfall also strukturell gar
   nicht reproduzieren). Ein Klick auf den Testknopf zeigt jetzt exakt dasselbe
   Fenster wie der naechste automatische Zyklus.
2. **Neuer SendDebug-Topic `Vaillant/emf-energie-buckets-Rohdaten`** in
   `maintainDeviceEnergyVaillant()` selbst -- vorher gab nur der manuelle Testknopf
   (`Vaillant/emf-buckets-Rohdaten`) Rohdaten aus, der echte stuendliche Takt lief
   bisher unsichtbar. Damit laesst sich der naechste automatische Zyklus direkt
   auswerten, ohne auf einen erneuten Klick angewiesen zu sein.

**Naechster Schritt liegt bei Markus:** entweder den (jetzt fensterkorrekten)
Testknopf erneut druecken, oder den naechsten automatischen Zyklus abwarten, und
die rohe `HEATING/CONSUMED_ELECTRICAL_ENERGY`-Bucket-Antwort (Topic
`Vaillant/emf-energie-buckets-Rohdaten` oder `Vaillant/emf-buckets-Rohdaten`)
teilen -- erst danach eine echte Aggregations-/API-Verhaltensursache klaeren,
statt zu raten.

Pruefstand 424 -> 425 (Fensterabgleich Testknopf <-> echter Takt direkt per
Reflection gegengeprueft; neuer Debug-Topic im echten Takt mit Kanalzahl/Textform
abgesichert). Drei neue Mutationen gefangen (altes Testknopf-3-Tage-Fenster,
altes UTC-Mitternacht-Fenster im echten Takt, vertippter Debug-Topic).

## Erster Schritt Richtung Vaillant-Steuerung: reine Faehigkeitsuebersicht (0.15.0, Forum-Post, 30.09.2026)

Markus (m_rothenpieler) hat sich auf die fruehere "Frage Markus"-Anfrage
(siehe Forum-Draft `forum-antwort-mrothenpieler-steuerung-anfrage.md`)
gemeldet -- nicht nur mit "ja, ich teste", sondern mit einem durchdachten,
konservativen Ablauf fuer eine kuenftige Schreibfunktion: erst Faehigkeiten/
Parameter erkennen, dann sichern (Initial-Snapshot), dann Leitplanken
(Schreibfunktionen standardmaessig aus, Komfortfunktionen nur mit
Bestaetigung, Sollwerte/Heizkurve erst nach PIN, alter->neuer Wert anzeigen,
Wertebereich/Enum pruefen, nur bei echter Aenderung schreiben, nach jedem
Write zuruecklesen, protokollieren, bei Fehlern/unbekanntem Zustand sperren,
anfangs nur manuell ausgeloest, Kontingent-Cooldown). Dietmar hat dem ersten
(rein lesenden) Schritt zugestimmt, ausdruecklich noch keiner Schreibfunktion.

**Auf Dietmars Nachfrage ("guck doch mal bei anderen SmartHomes/im
Haustechnik-Portal, damit wir gleich alle Funktionen haben") zusaetzlich zu
myPyllant eine ZWEITE, unabhaengige Quelle gegengelesen:**
github.com/TA2k/ioBroker.vaillant (`main.js`, `onStateChange()`) -- eine vom
myPyllant-Projekt komplett unabhaengige Implementierung, deren Endpunkt-
Zuordnung laut eigenen Code-Kommentaren an ECHTER vrc700-Hardware
nachgebessert wurde (Issue #112). Beide Quellen stimmen im Kern ueberein
(dieselben Endpunkte/Koerperfelder fuer Zone-Betriebsart, Sollwerte, Quick
Veto, Heizkurve, Warmwasser-Sollwert/-Betriebsart/-Boost, Lueftung, Urlaub),
bestaetigen aber UNABHAENGIG voneinander einen wichtigen Stolperstein:

**Index-Falle (dokumentiert, fuer eine spaetere Schreibfunktion wichtig):**
myPyllants `System.merge_object()` fasst `state`/`configuration`/
`properties` je Zone/Heizkreis/Warmwasser-Eintrag ueber deren EIGENES
`index`-Feld zusammen, NICHT ueber die Array-Position. Der ioBroker-Adapter
bestaetigt das unabhaengig mit einem eigenen, hardwaregetesteten Fix: die
Array-Position entspricht NICHT zuverlaessig dem numerischen Index, den ein
Schreib-Endpunkt in der URL erwartet, und der Zusammenhang unterscheidet
sich zwischen tli und vrc700 (bei vrc700 teils 0-basiert mit Sonderfall
fuer den ersten Eintrag, bei tli bislang 1:1). Bei Warmwasser ist der reale
Index haeufig der Sonderwert 255 (an Markus' echten Rohdaten, siehe
0.11.4-Abschnitt oben, UND am ioBroker-Adapter unabhaengig bestaetigt), NIE
0. **Jede kuenftige Schreibfunktion MUSS das echte `index`-Feld aus den
Rohdaten verwenden, niemals die Array-Position** -- WPHubs bisheriger
Lesecode (`listEntryAt()`) nutzt bewusst die Array-Position (empirisch
stabil fuer reines Lesen, siehe 0.11.7-Abschnitt), das gilt NICHT
automatisch fuer Schreibzugriffe.

**Umsetzung (0.15.0):** neuer Knopf "🔎 Steuerungsfähigkeiten anzeigen" im
Vaillant-Formular, `VaillantCapabilities()`. Macht **keinen einzigen**
POST/PUT/PATCH/DELETE-Aufruf -- nutzt ausschliesslich `getSystem()`/
`getSystemVrc700()` (dieselben Lesemethoden wie der normale Takt, ueber den
bestehenden `vaillantSystemsCache()`). Fuer jede gefundene Zone/jeden
Heizkreis/Warmwasser-Eintrag (Array-Position UND echtes `index`-Feld beide
ausgegeben, klar als solche benannt) zeigt `logVaillantCapabilities()`:
welche der aus miPyllant/ioBroker bekannten Rohfelder in DIESER Antwort
tatsaechlich vorhanden sind (mit aktuellem Wert), welcher Schreib-Endpunkt
(tli/vrc700 getrennt) dafuer existieren wuerde, und der Wertebereich -- klar
gekennzeichnet, ob der von der API selbst geliefert wird (bislang nur fuer
Warmwasser `min_setpoint`/`max_setpoint` bestaetigt, siehe DomesticHotWater-
Modell in myPyllant) oder nur aus der Referenz-Implementierung stammt und an
KEINER Anlage in diesem Forum bislang bestaetigt ist. `state` und
`configuration` werden fuers Anzeigen defensiv zusammengefuehrt (state
gewinnt bei ueberlappenden Feldnamen), da unklar ist, in welcher Sektion ein
bestimmtes Feld tatsaechlich steht.

**Noch NICHT umgesetzt, bewusst:** kein einziger Schreibaufruf, keine
Leitplanken-Logik (PIN, Bestaetigung, Read-Back, Cooldown) -- das war
ausdruecklich nur Schritt 1 von Markus' eigenem Ablauf. Naechster Schritt
liegt bei Markus: den Knopf an seiner echten Anlage druecken und das
Ergebnis teilen, dann gemeinsam mit Dietmar entscheiden, ob/wie es zu einer
echten Schreibfunktion weitergeht.

Pruefstand 425 -> 438 (Verkabelung wie bei `TestEmfEndpoint()`: kein Login/
keine Anlage -> Fehlermeldung ohne API-Aufruf; Erfolg an Markus' echter
tli-Fixture UND cbehams echter vrc700-Fixture gleichzeitig getestet, inkl.
Pruefung, dass das echte `index`-Feld [255] und nicht die Array-Position im
Text steht, und eines direkten Tests fuer die state/configuration-Merge-
Reihenfolge). Fuenf neue Mutationen gefangen.

## Fix: "Heizen heute" -- Ursache endlich bestaetigt, DAY-Buckets nicht geclippt (0.15.1, Forum-Post + Dashboard-Weiterleitung, 30.09.2026)

Die seit 0.14.1 offene 0,03-/2,10-vs-0,9-/1,0-kWh-Diskrepanz (siehe 0.14.2-
Abschnitt oben, "noch nicht bestaetigt") ist jetzt geklaert -- Markus UND die
Dashboard-Sitzung (Forum-Fund weitergereicht) haben unabhaengig denselben
echten Rohdump geliefert (`dump (7).txt`, 30.09.2026, ueber den mit 0.14.2
neu eingefuehrten `Vaillant/emf-buckets-Rohdaten`-Debug-Weg gewonnen).

**Root Cause, am Rohdump bestaetigt, kein Rateweg mehr:** Bei `resolution=DAY`
ist `total_consumption` schlicht die Summe ALLER `data[]`-Tages-Buckets, die
das Anfragefenster ueberhaupt BERUEHRT -- NICHT auf das Fenster geclippt.
Da unser "heute"-Fenster an Ortszeit-Mitternacht beginnt (in Deutschland z. B.
22:00 UTC des Vortags), beruehrt es IMMER auch den kompletten vorherigen
UTC-Tag. Konkreter Beleg aus dem Dump (primary_heat_generator/HEATING/
CONSUMED_ELECTRICAL_ENERGY, Fenster 28.09. 22:00 UTC bis 29.09. 11:52 UTC):

```
data: [
  {start: 2026-09-28T00:00:00Z, end: 2026-09-29T00:00:00Z, value: 2000},
  {start: 2026-09-29T00:00:00Z, end: 2026-09-30T00:00:00Z, value: 0}
]
total_consumption: 2000
```

Der GANZE 28.09. (2000 Wh) floss ein, obwohl von ihm nur die letzten 2 Stunden
(ab 22:00 Uhr) zu "heute" (Ortszeit) gehoeren -- exakt der Mechanismus, den
Markus in seiner allerersten Nachricht (0.14.2-Abschnitt) vermutet hatte,
nur mit staerkerer Auswirkung als zunaechst angenommen (nicht nur ein
fehlendes Stueck, sondern ein KOMPLETT ZUSAETZLICHER, ungeclippter Tag).

**Fix:** `resolution` von `DAY` auf `HOUR` umgestellt (sowohl im echten Takt
als auch im manuellen `TestEmfEndpoint()`-Knopf, weiterhin dieselbe Stelle
`vaillantTodayWindowUtc()` fuer beide). Alle bisher unterstuetzten Laender
(`VAILLANT_COUNTRIES`, siehe `vaillantLocalTimezone()`) haben einen
GANZZAHLIGEN Stunden-Versatz zu UTC (CET/CEST +1/+2, GMT/BST +0/+1) --
Ortszeit-Mitternacht faellt deshalb IMMER exakt auf eine UTC-Stunden-Grenze,
es gibt bei HOUR-Aufloesung also (anders als bei DAY) keinen Bucket mehr, der
das Fenster nur TEILWEISE beruehrt. Zusaetzlich wird `total_consumption`
grundsaetzlich NICHT mehr vertraut (haette bei DAY genau das Problem
verursacht) -- `maintainDeviceEnergyVaillant()` summiert stattdessen die
einzelnen `data[]`-Eintraege selbst, defensiv zusaetzlich auf `start_date >=
$from` gefiltert (`parseVaillantIsoInstant()`, neu) -- ein Sicherheitsnetz
fuer den Fall, dass ein kuenftiges Land/eine Sonderregel doch mal einen
Bucket VOR dem Fenster mitliefert, genau das Muster, das bei DAY beobachtet
wurde.

**Store-Sync-Nebenfund (Dashboard-Weiterleitung, dasselbe Forum-Update):**
Markus meldete zusaetzlich, der Symcon-Store zeige zwar 0.15.0/Build 90 an,
seine Instanz bleibe aber auf 0.14.2/#89 (neuer Knopf fehlt, "Erneut
installieren" ohne Wirkung). Gegengeprueft: `origin/beta` UND
`origin/ems-integration` hatten zum Meldezeitpunkt bereits korrekt 0.15.0/
Build 90 samt neuem `VAI_CapabilitiesButton` in `form.json` -- kein Fehler
auf unserer Seite, sondern das laengst bekannte Muster aus
[[nrg-stack-modulverwaltung-instabilitaet]] (Symcon-seitiger Sync-Fehler,
NICHT durch uns behebbar; betrifft Markus' eigene Installation, nicht
Dietmars System -- die dortigen MC_-Diagnosebefehle laufen nur lokal bei
Dietmar).

Pruefstand 438 -> 440 (Fixtures auf echte `data[]`-Buckets umgestellt statt
eines einzelnen `total_consumption`-Werts, inkl. eines bewusst "vergifteten"
Kanals mit einem Eintrag VOR dem Fenster [5000 Wh, muss rausgefiltert werden]
und einer irrefuehrend hohen `total_consumption` [7000, muss ignoriert
werden] -- erwartete Summe bleibt 2000, exakt das Muster aus dem echten
Fund). Vier neue Mutationen gefangen (Aufloesung an beiden Stellen,
`total_consumption` wieder vertraut, Clip-Filter entfernt).

## Fix: Steuerungsfähigkeiten-Übersicht las verschachtelte/properties-Felder nicht (0.15.2, Forum-Post, 29.09.2026)

Markus' erster Knopfdruck (`dump (8).txt`): aktive Zone #0 ohne Betriebsart/Absenktemperatur,
DHW-Wertebereich „nicht vorhanden“. Am echten tli-Rohdump vom 25.09.
(`vaillant_tli_2026-09-25_210547_raw.json`) gegengeprüft: **unser Fehler, nicht seine Anlage.**
Zonen-Heizparameter liegen verschachtelt in `configuration.zones[i].heating.{operation_mode_heating,
manual_mode_setpoint_heating, set_back_temperature}` (myPyllant `ZoneHeating`), Wertebereich
Warmwasser (`min_setpoint`/`max_setpoint` 35/70) und `is_active` in `properties.*`. Fix:
`valueAtDotPath()`, Referenzzeilen mit `fields`-Kandidatenliste, `properties` im Merge,
`aktiv:`-Angabe je Element. „Manueller Sollwert“ zeigte vorher `desired_room_temperature_setpoint_heating`
(gerade WIRKSAMER Sollwert, bei Markus am 29.09. = 0) -- falsch zugeordnet. Quick-Veto-Zeile
zeigt jetzt `current_special_function` der Zone.

Fachlich festgehalten (myPyllant-Circuit gegengelesen): `min_flow_temperature_setpoint` (Ziel des
PATCH-Endpunkts) ist ein ANDERES Feld als `heating_flow_temperature_minimum_setpoint`/`_maximum_setpoint`
(bei Markus 30/50 vorhanden) -- bewusst NICHT gleichgesetzt. Zonen/Kreise #1/#2 sind bei ihm
`is_active=false` → leere Werte dort sind normal. Markus' Leitlinie für Schreibzugriffe: nur Parameter,
die seine Anlage lesend liefert.

## Energie-Kontingent: getrennte Sperrfrist, Abbruch beim ersten 403 (0.15.3, Forum-PN, 02.10.2026)

Markus: Energiedaten seit dem Vortag nicht mehr aktualisiert, normale Werte laufen.
`dump (10).txt`: Token/TLI/`currentSystem` = 200, erster Bucket-Abruf = 403
"Out of call volume quota. Quota will be replenished in 2.17:16:57", alle weiteren
12 Buckets ebenfalls 403 (wurden trotzdem abgefragt).

**Befunde:** (1) Das EMF-Kontingent ist von TLI getrennt (TLI zeitgleich 200) -- die
bisherige Annahme "gleiches Konto, gleiches Kontingent" (gemeinsames
`VAI_RetryNotBefore`) war falsch; eine Energie-Sperre von 2 Tagen 17 h haette den
Haupt-Takt blockiert. (2) Vaillant schreibt die Sperrzeit als .NET-TimeSpan, bei
>24 h mit Tage-Praefix `D.HH:MM:SS`; `parseQuotaRetrySeconds()` kannte das nicht
(Fallback 5 min). (3) 13 Abrufe/h bei einer Kaskade haben das Energie-Kontingent in
rund zwei Tagen aufgebraucht.

**Umsetzung:** eigenes Attribut `VAI_EnergyRetryNotBefore`; `maintainDeviceEnergyVaillant()`
liefert bei Kontingent-Fehler die Sperrsekunden zurueck (Abbruch, keine Teilsummen),
`updateVaillantEnergy()` setzt die Energie-Sperrfrist, bricht auch weitere Anlagen ab
und loggt einmal. Parser versteht `D.HH:MM:SS`. Energie-Takt 1 h -> 4 h. Offen/nicht
geaendert: das genaue Kontingentfenster ist unbekannt; `HEAT_GENERATED` liesse sich
physikalisch aus Strom + Umweltenergie ableiten (spart 5 von 13 Abrufen), wurde aber
nicht gebaut.

## Formular: Aufbau (0.16.0, SUITE.md 3a, 29.10.2026)

Verbund-Konvention auf Dietmars Auftrag (Referenz Batteriewächter). WPHub zählt sechs
wählbare Fachpanels (`FACH_PANELS` in module.php: general, managedby, manufacturer,
panasonic, vaillant, ext). Das Formular bleibt weiter überwiegend statisches `form.json`;
`applyFormLayout()` ordnet die fertig zusammengesetzten Panels in `GetConfigurationForm()`
nach der Property `FormLayout` neu, setzt `expanded`/`visible:false` und fügt das Panel
`LayoutPanel` direkt vor dem Forum-Hinweis ein. Das Steuerhoheit-Panel gibt es nur, sobald
ein Gerät bekannt ist, die Liste hat dann sechs statt fünf Zeilen. Zusammenspiel mit der
Herstellerwahl: `visible:false` durch den Hersteller wird nie durch „Aufgeklappt“
überschrieben. Neues Fachpanel später: Schlüssel in `FACH_PANELS` ergänzen, fehlende
Schlüssel in gespeicherten Listen fallen automatisch auf Standard zurück.

## Logging nur auf Klick (Symcon-Review 30.10.2026)

Symcon-Review (SamsungEhs und WPBsbLan): Das Modul hatte für seine Messwerte automatisch
das Logging im Archiv eingeschaltet (`ensureArchived()` im Variablen-Zyklus). Entfernt.
Stattdessen gibt es die öffentliche Funktion `EnableArchiving(): string` mit Knopf in „Allgemein“,
die das Logging für alle Fließkomma-Variablen der Instanz einschaltet, nie etwas ausschaltet und
das Ergebnis im Klartext zurückgibt. Schon eingeschaltetes Logging bleibt bei Bestandsinstanzen
bestehen. Gleiches Muster in allen vier WP-Modulen (WPHub, WPModbusHub samt Gateway, WPBsbLan,
SamsungEhs). Neue Module: nie `AC_SetLoggingStatus()` ohne Nutzerklick aufrufen.

## Zweisprachig Deutsch/Englisch (0.17.0, 05.11.2026)

Verbundregel SUITE.md Konvention 9, Dietmars Auftrag nach dem Muster WPModbusHub 0.8.0:

- **Quelltexte englisch** (Code, `form.json`), Deutsch in `.tools/locale-de.json`; `php .tools/locale-bauen.php` schreibt
  `WPHub/locale.json` (Symcon liest `locale.json` nur im Modulordner). Die `locale.json` nie von Hand ändern, der Prüfstand vergleicht.
- **`WPHub/libs/WPHUB_Text.php`** (`WPHUB_Text::t()`, `::ausFormular()`, `::mitMerkliste()`; seit 0.17.1 übersetzt Symcon statische Formulartexte selbst, Store-Punkt 25): Clients und Hilfsfunktionen haben kein
  `$this->Translate()`; der Konstruktor von `WPHub` setzt den Übersetzer. Symcon wird je Text höchstens **einmal je Prozess**
  gefragt (Stolperstein 24, Automat-Fehler). Der Übersetzer ist prozessweit: ein neu gebautes Modul-Objekt ersetzt ihn.
- **Unverändert:** Idents, Properties, Attribute, Funktions- und Vertragsnamen, Debug-Themen (`Vaillant/steuerungsfaehigkeiten`,
  `Vaillant/emf-…-Rohdaten`, `Geräte`). Rohwerte aus der Cloud (Herstellermeldungen, Gerätenamen) bleiben unübersetzt. Variablennamen
  (`$name . ': ' . WPHUB_Text::t('Reachable')`) und Profiltexte werden nur beim Anlegen gesetzt, vorhandene bleiben.
- Jeder Text steht nur einmal in der Tabelle: zwei deutsche Fassungen mit demselben englischen Quelltext gehen nicht (Beispiel
  „Warmwasser Sollwert“ ↔ „Warmwasser-Sollwert“ → die Fähigkeitenzeile heißt englisch „Hot water tapping setpoint“).
- Neue Texte: englisch in Code/`form.json`, deutsch in `.tools/locale-de.json`, `locale-bauen.php`, Prüfstand Block 10 (Vollständigkeit,
  Platzhalter, verwaiste Einträge, kein Deutsch im Code außerhalb von `t()`, englische Ausgaben ohne deutsche Reste, Translate()-Kosten).
- **Vor dem Store-Release live messen** (Stolperstein 24): Laufzeit von `WPHUB_Update`, `IPS_GetConfigurationForm`, Timer `NextRun`.
  Englisch nie in einer echten Konsole gesehen (nur Prüfstand).

## Verbund-Kontakt

Bei Rückfragen zur Kontraktform: HeishaMon-Sitzung direkt anschreiben
(`mcp__ccd_session_mgmt__send_message`, deren `session_id` über
`list_sessions` finden). Bei Verbund-weiten Architekturfragen: EMS-
Koordinationssitzung.


## Verbund-Manifest SUITE.md — Bezugsquelle (geändert 31.08.2026)

SUITE.md liegt seit 31.08.2026 NICHT mehr in einem GitHub-Repo (die
Modul-Repos sind öffentlich, SUITE.md enthält das komplette Architektur-/
Debugging-Know-how des Verbunds — Dietmars Entscheidung). Primärquelle ist
ausschließlich die lokale Datei `/Users/dietmar/Nextcloud/Claude/SUITE.md`
auf Dietmars Maschine, versioniert in einem eigenen lokalen Git-Repo ohne
Remote. Frühere Kopien dieses Dokuments wurden zusätzlich aus der Historie
aller Modul-Repos entfernt (`git filter-repo` + Force-Push). Kein
Fallback-Link mehr — ohne lokalen Zugriff auf Dietmars Maschine ist SUITE.md
nicht einsehbar.

## Kronoterm-Cloud (0.18.0, 13.11.2026)

Dirk Allard (Forum: dallard) lieferte am 13.11.2026 eine Kronoterm-Cloud-Anbindung als Gesamtpatch gegen 0.17.1 (Paket `NRGWPHub_Original_zu_Kronoterm_v5_Gesamtpaket.zip`, Prüfsumme des Patches 7cf6a6ce…). Dietmar („Ja, so vorgehen, beide Wege bauen“): Patch als **Vorlage**, nicht 1:1; er steht unverändert als erster Commit im Zweig `kronoterm` (Commit 55ab16f), darauf die Überarbeitung. Beschreibung und Änderungsliste: `KRONOTERM.md`.

- Eigener Zweig im Modul: Trait `WPHub/libs/WPHUB_KronotermTrait.php` (Login `WPHUB_KronotermLogin`, Abruf, Zusatzwerte, Profile), Klassen `Kronoterm*.php`, Testnaht `$GLOBALS['ips']['kronotermClientFactory']`. Panasonic-/Vaillant-Pfade unberührt.
- **Passwort als Attribut `KR_Credentials`** (Ausnahme von „nur Token“, weil die Cloud keins hat); Property `KR_Password` ist nur Eingabe und wird nach der Anmeldung geleert. Cookies nur im Speicher (curl-Share).
- Texte: Tabellenbezeichnungen mit `WPHUB_Text::quelle('…')` markieren, später mit `ausFormular()` übersetzen; der Prüfstand zählt `quelle()` wie `t()`.
- BMS-Registertabelle (`KronotermModbusDefinitions.php`) mit **eigenen** englischen Formulierungen: das Kronoterm-Handbuch trägt einen Urheberrechtshinweis, Registernummern/Faktoren/Codes sind Fakten, Texte nicht wörtlich übernehmen.
- Lokaler Weg: Kronoterm-Karte im WPModbusHub (RS485/Modbus, liefert Leistung/Energie). Elektrische Leistung/Energie kommen hier nur aus `Ext_PowerVariable`/`Ext_EnergyVariable`.
- Offen: Test an weiteren Anlagen; Abfragegrenzen der Cloud unbekannt (Sperrfrist bei 403/429 wie bei Vaillant bisher nicht eingebaut, falls Dirk Grenzen meldet nachziehen).

## Zweites Modul: WPHub lokal (Wolf ISM8) (0.19.0, 22.11.2026)

Dietmar-Entscheidung 22.11.2026 (Bericht `Wolf-Anbindungen.md`, Variante A): kein eigenes Wolf-Repo, sondern
Modul `WPHubISM8` (Präfix `WPISM8`, Anzeigename „WPHub lokal (Wolf ISM8)“, vendor Wolf) in dieser Bibliothek,
nach dem Muster WPModbusHub + Gateway. Eigene Ordner `WPHubISM8/` mit eigener `locale.json` und `libs/`
(`WPISM8_Protocol`, `WPISM8_Catalog`, `WPISM8_Text`); das Cloud-Modul `WPHub/` ist unberührt.

- Quelle NUR Wolf-Anleitung 3064356_202410 (lokal: `Hersteller-Doku/Wolf/ISM8i_3064356_202410.*` im Projektordner,
  Überblick über die Anbindungen in `Wolf-Anbindungen.md` ebenfalls dort). Gegenprüfen mit marcschmiedchen/wolf_ism8 (MIT). **Kein Code** aus lorbetzki (keine Lizenz),
  openHAB (EPL), ism7mqtt/ebusd (GPL).
- Zwei Fehler der Anleitung, an Hardware geklärt (wolf_ism8): Heizkreis-Erkennung kommt als DP 251, nicht 351;
  Überschriften 8.7.6/8.7.7 vertauscht. Das Telegramm „alle anfordern“ (8.5) hat Frame size 0x16 bei 12 Bytes:
  bewusst wie in der Anleitung gesendet.
- Offene Annahmen für die Tester: ob DP 194 nach der Ladung selbst auf 0 geht (Modul beendet einen eigenen
  Lauf spätestens nach `EmsRunMaxMinutes`); Skalierung DP 166/167 (wolf_ism8 meldet teils unskalierte Werte ab
  FW 1.9); Bedeutung „Kesseltemperatur“ bei der WP (als Vorlauf in `mainOutletTempID` verdrahtet).
- `ventilation` 1.1 (EMS-Entscheid 22.11., SUITE.md c99ad09): KEINE zweite Funktion, der CWL-Eintrag steht in
  `WPISM8_GetFunctions` hinter den heatpump-Einträgen, jeder mit eigenem `contractType`; `filterWarningID` = DP 192,
  `fanFlowUnit` 'm3/h'. Mehrdeutige Temperaturen 164/165 bleiben 0. Konsumenten geprüft: EMS/Partners.php filtert nach
  `contractType`, Dashboard HeatSchema/WPMonitor nach `Type === 'heatpump'`, kennen WPISM8 aber noch nicht (feste
  GUID-Liste, Modul-GUID {4DDDDDF9-339A-4CA6-9270-DDE40DF5FBF3} müsste dort ergänzt werden).
- Tester: dixi00 u. a., Forumstext postet Dietmar selbst (Entwurf im Bericht).

**Nachtrag 22.11.2026 (Rückmeldungen Wolf-Sitzung und RLTHub):**
- **Smartset-Cloud kommt später als Herstellerzweig in `WPHub`** (wie Kronoterm). Wolf-Fakten, die beide Wege brauchen
  (Gerätetypen `HG_TYPES`, Programmwahl-/Betriebsart-Texte), liegen als reine Konstanten in
  `WPHubISM8/libs/WPISM8_Catalog.php` und sind per `require_once __DIR__ . '/../WPHubISM8/libs/WPISM8_Catalog.php'`
  mitnutzbar; beim Bau des Cloud-Zweigs ggf. in eine gemeinsame Klasse verschieben (Klassenname mit Präfix lassen).
  `operatingModeNormID` liefert das ISM8 bewusst nicht (KNX „Heat“ deckt Heizen UND Warmwasser ab, kein Raten).
  `deviceSerial`: das ISM8-Protokoll liefert keine Seriennummer der Wärmepumpe; erst die Cloud kann eine liefern.
- **ventilation (RLTHub einverstanden):** `contractType`/`contractVersion` mitgeben ist richtig (RLTHub zieht nach),
  0 bei den mehrdeutigen Temperaturen 164/165 ok (später optional Property „CWL-Modell“). Ergebnis der
  EMS-Abstimmung siehe oben (ventilation 1.1, eine Liste).
- **Darstellungen und Vorlagen (EMS-Regel, Dietmar 23.11.2026, SUITE.md dd38163):** WPISM8 setzt schon nur
  Darstellungen, keine eigenen Profile. Beim nächsten Release (nicht vorher, Vorher/Nachher-Vergleich) prüfen, wo
  eine Symcon-Vorlage `VARIABLE_TEMPLATE_*` passt (Temperaturen, Leistung, Energie, Druck) und `presentationFor()`
  darauf umstellen. Falle laut SUITE.md: `IPS_GetVariablePresentation` liefert TEMPLATE nicht mit.
