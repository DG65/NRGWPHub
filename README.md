🇬🇧 [English version](README.en.md)

# WPHub — Wärmepumpen-Cloud-Anbindung für Symcon

![Symcon](https://img.shields.io/badge/Symcon-PHPModul-blue)
![Modul Version](https://img.shields.io/badge/Modul_Version-0.19.3-blue)
![Symcon Version](https://img.shields.io/badge/Symcon_Version-9.0%2B-blue)
![License](https://img.shields.io/badge/License-PolyForm_Noncommercial_1.0.0-lightgrey)
[![Check Style](https://github.com/DG65/NRGWPHub/actions/workflows/check-style.yml/badge.svg)](https://github.com/DG65/NRGWPHub/actions/workflows/check-style.yml)
[![PayPal](https://img.shields.io/badge/PayPal-Me-blue?logo=paypal)](https://paypal.me/DietmarGureth)

## Übersicht

WPHub verbindet Symcon mit Wärmepumpen-Herstellerclouds und stellt gefundene Geräte dem NRG-Stack-Verbund (z. B. EMS) über den `WPHUB_GetFunctions()`-Vertrag (`Type=>'heatpump'`) zur Verfügung — konsistent zu [HeishaMon](https://github.com/DG65/NRGHeishaMon), das dieselbe Vertragsform für die lokale/MQTT-Anbindung von Panasonic-Wärmepumpen mit HeishaMon-Platine liefert.

**Unterstützte Hersteller:** Eine Property „Hersteller" wählt je Instanz zwischen **Panasonic Comfort Cloud** (Aquarea), **Vaillant myVAILLANT** (aroTHERM/aroTHERM plus) und **Kronoterm Cloud** (nur lesend, nach einem Beitrag von Dirk Allard, siehe [KRONOTERM.md](KRONOTERM.md)) — als Cloud-Alternative zu HeishaMon für Nutzer ohne HeishaMon-Platine. Weitere Herstellerclouds (Mitsubishi MELCloud, Viessmann, ...) folgen später über die Community, sobald sich Nutzer mit passender Hardware zum Testen finden — anders als bei Modbus-Zählern (MeterHub) hat praktisch jeder Herstellercloud-Anbieter ein eigenes, meist undokumentiertes Auth-/API-Schema, daher „ein Hersteller nach dem anderen" statt eines gemeinsamen Treibers. Lokale Anbindungen ohne Cloud: [WPModbusHub](https://github.com/DG65/NRGWPModbusHub) (Modbus), [HeishaMon](https://github.com/DG65/NRGHeishaMon) (MQTT).

## Voraussetzung

**Symcon 9.0 oder neuer.** Mit älteren Versionen (z. B. 8.1) zeigt der Module Store das Modul nicht an, die Suche meldet dann „Keine Module gefunden“. Erst auf Symcon 9.0 aktualisieren, dann im Store nach dem genauen Namen „NRG-Stack WPHub“ suchen.

## Status

Panasonic läuft seit mehreren Builds an einem echten Konto (Aquarea, Standardadapter STD_ADP-TAW1). Vaillant ist an zwei echten Anlagen von Testern bestätigt (tli-Regler und vrc700-Regler).

- **Anmeldung** an der Panasonic Comfort Cloud (Auth0/PKCE-Handshake wie die offizielle App; Konto wie in der App). Das Passwort gibst du im Anmeldefenster ein (Knopf „Anmelden …“). Es dient nur der einmaligen Anmeldung und wird nicht gespeichert — gespeichert bleibt nur der Zugangsschlüssel (Hinweis: Symcon verschlüsselt Attribute nicht at rest). Konten mit Zwei-Faktor-Authentifizierung werden noch nicht unterstützt.
- **Gerätesuche:** Aquarea-Wärmepumpen des Kontos werden automatisch gefunden; Klimageräte bindet WPHub bewusst nicht ein.
- **Reichhaltige Variablen je Wärmepumpe:** Erreichbarkeit, Betrieb (roh + normiertes Verbund-Enum), Außentemperatur, Warmwasser (Ist/Soll), Heizzonen (Ist/Soll), Flüsterbetrieb, Leistungsbetrieb, Eco-/Komfortmodus, Abtaubetrieb, Urlaubstimer, Notbetrieb, Fehleranzahl/-text sowie Tagesenergie (Heizen/Kühlen/Warmwasser/Gesamt, rein informativ).
- **Steuerhoheit je Gerät** (`managedBy`): koexistiert bewusst mit [HeishaMon](https://github.com/DG65/NRGHeishaMon) an derselben Anlage — je Wärmepumpe wählbar, wer tatsächlich regelt.
- **Heizkreis 1 aus eigener Regelung:** Vorlauftemperatur, Pumpe und Mischerstellung lassen sich mit vorhandenen Symcon-Variablen verknüpfen (Abschnitt „Externe Sensoren & Zähler“, für jeden Hersteller, gilt für die ganze Instanz). Eine verknüpfte Vorlauftemperatur hat Vorrang vor dem Wert aus der Cloud.
- **EMS-Vertrag:** `WPHUB_GetFunctions()` liefert je Gerät einen `Type=>'heatpump'`-Eintrag (contractVersion 1.15). `PowerID`/`EnergyID` bleiben 0, sofern nicht manuell mit einer externen Zähler-Variable (z. B. aus MeterHub) verknüpft — die Comfort Cloud selbst liefert keine Momentanleistung und keine kumulativen Zähler, und nach Verbund-Regel wird Energie nie aus Tageswerten hochgerechnet.
- **Vaillant myVAILLANT:** eigenes Formular-Panel „☁️ Vaillant myVAILLANT", eigener Login (Keycloak/OIDC + PKCE + ALTCHA-Proof-of-Work). Liefert Erreichbarkeit, Außentemperatur, Vorlauf-/Puffertemperatur, Warmwasser (Ist/Soll), Heizkreise 1 und 2, Raumtemperatur/-feuchte, Systemdruck, Betriebszustände sowie Tagesenergie (Strom, Wärmemenge, Umweltenergie) aus der Energie-Schnittstelle des Herstellers (nur alle vier Stunden abgefragt, das Kontingent des Herstellers ist begrenzt). **Bewusst nur lesend** (keine Steuerbefehle). Gebaut nach der aktiv gepflegten Referenz [signalkraft/myPyllant](https://github.com/signalkraft/myPyllant).

- **Kronoterm Cloud:** nur lesend, über die nicht dokumentierte Cloud-Schnittstelle, bisher an einer Anlage getestet. Elektrische Leistung und Energie nur über externe Zähler-Variablen (lokal per Modbus liefert sie der WPModbusHub). Auswählbare Zusatzwerte. Zugangsdaten bleiben als Attribut gespeichert, die Cloud kennt kein Token. Details: [KRONOTERM.md](KRONOTERM.md).

Offen: 2FA-Unterstützung (Panasonic), Steuerung bei Vaillant. Siehe [CLAUDE.md](CLAUDE.md) für den vollständigen Übergabe-Kontext.

## WPHub lokal (Wolf ISM8)

Zweites Modul dieser Bibliothek (Präfix `WPISM8`): bindet die Wolf-Schnittstelle **ISM8i/ISM8e** lokal an, ohne Cloud. Grundlage ist ausschließlich die Wolf-Anleitung „ISM8i – eBus/Ethernet-Schnittstelle, ab FW 1.90“ (3064356, 10/2024).

- **Voraussetzung:** ein Wolf-Bedienmodul BM-2 und ein ISM8i/ISM8e. Geräte z. B.: Wärmepumpen BWL-1S, CHA, FHA; Gas-/Ölgeräte CGB-2, MGK-2, TOB, COB-2, TGB-2; Mischer-, Kaskaden- und Solarmodul; Wohnraumlüftung CWL Excellent/CWL-2. Nicht über das ISM8 erreichbar sind z. B. CHC-Split, BWL-2 und BWS-1.
- **Einrichtung:** Das ISM8 verbindet sich selbst mit Symcon. Die Instanz legt einen Server Socket an (Port einstellbar, Standard 12004, nur eine Konvention). Das Formular zeigt die Symcon-Adresse und den Port, die man in der Weboberfläche des ISM8 als Zielserver-IP und Zielserver-Port einträgt; danach das ISM8 neu starten.
- **Assistent (ab Symcon 9.1):** Der Knopf „Einrichtungsassistent“ im Abschnitt „Verbindung“ führt in vier Schritten durch Vorbereitung, Verbindung, erkannte Geräte und Freigaben. Gespeichert wird erst mit „Änderungen übernehmen“.
- **Geräteerkennung:** Variablen entstehen nur für vorhandene Geräte (Erkennung des BM-2, DP 251/355–361, Gerätetyp je Heizgerät).
- **Schreiben** (Warmwasser-Soll, Programmwahl, Sollwertkorrektur, 1x Warmwasserladung, CWL-Programm, Intensivlüftung, Feuchteschutz, Filter-Reset): ab Werk aus. Das BM-2 legt diese Werte im Dauerspeicher ab, deshalb sendet das Modul nur bei Änderung und höchstens einmal je Mindestabstand (Standard 300 s).
- **Verbund:** `WPISM8_GetFunctions()` liefert je Wärmepumpe (bis 4) einen Eintrag im `heatpump`-Vertrag 1.19. `PowerID` ist die von der Wärmepumpe gemeldete Leistungsaufnahme, `EnergyID` daraus hochgerechnet (`energyMeasured` false). Einziger Stellhebel fürs EMS ist die 1x Warmwasserladung als Zusatzlauf (`optionalRunID`, `failsafeMode` 'maxDuration'), ab Werk aus und nur nach Freigabe in der Instanz. Eine CWL erscheint in derselben Liste als Eintrag im `ventilation`-Vertrag 1.1 (mit Filterwarnung, Luftmengen in m³/h). Gas- und Ölkessel liefern nur Variablen.
- **Status:** noch an keinem echten ISM8 getestet. Der Prüfstand (`php .tools/test-ism8.php`) prüft gegen die Beispieltelegramme der Anleitung.

## Sprachen

Das Modul ist zweisprachig (Deutsch/Englisch): Formular, Meldungen, Hinweise und die Namen neu angelegter Variablen folgen der Symcon-Sprache. Die Quelltexte sind englisch, die deutsche Fassung steht in `.tools/locale-de.json` (`php .tools/locale-bauen.php` schreibt daraus `WPHub/locale.json`). Bereits angelegte Variablen werden nicht umbenannt.

## Verbund

Teil des **NRG-Stack** — dem Energie-Modulverbund von DG65 (Marke, Lizenz, Formular-Stil, Vertragsversionierung und weitere verbindliche Konventionen sind intern dokumentiert).

## Lizenz

PolyForm Noncommercial 1.0.0 — siehe [LICENSE](LICENSE). Privat frei, gewerblich lizenzpflichtig.
