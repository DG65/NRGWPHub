<?php

// Pruefstand fuer WPHub lokal (Wolf ISM8), Modul WPHubISM8.
// Prueft Telegrammzerlegung und KNX-Kodierung gegen die Beispiele der Wolf-Anleitung
// 3064356_202410 (Kap. 8.4: DP 110 Req/Res, 8.5: alle anfordern, 8.6.5: -30 °C = 8A24)
// und spielt Modul-Ablaeufe mit einem Mini-Symcon durch (kein Netz, kein Symcon).
//
// Aufruf: php .tools/test-ism8.php   (Rueckgabe 0 = alles bestanden)

declare(strict_types=1);
error_reporting(E_ALL);

$failures = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    echo ($ok ? "  ✅ " : "  ❌ ") . $name . ($ok || $detail === '' ? '' : " — $detail") . "\n";
    if (!$ok) {
        $failures++;
    }
}
function hex(string $s): string
{
    return strtoupper(bin2hex($s));
}
function bytes(string $hexWithSpaces): string
{
    return (string)hex2bin(str_replace(' ', '', $hexWithSpaces));
}

// ---------------------------------------------------------------------------
// Mini-Symcon
// ---------------------------------------------------------------------------
const VARIABLETYPE_BOOLEAN = 0;
const VARIABLETYPE_INTEGER = 1;
const VARIABLETYPE_FLOAT = 2;
const VARIABLETYPE_STRING = 3;
const VARIABLE_PRESENTATION_SWITCH = '{60AE6B26-B3E2-BDB1-A3A9-BE52B4E59EAE}';
const VARIABLE_PRESENTATION_VALUE_PRESENTATION = '{3319437D-7CDE-699D-750A-3C6A3841FA75}';
const VARIABLE_PRESENTATION_SLIDER = '{6B9CAEEC-5958-C223-30F7-BD36569FC57A}';
const VARIABLE_PRESENTATION_ENUMERATION = '{52D9E126-D7D2-2CBB-5E62-4CF7BA7C5D82}';
const KL_WARNING = 10205;
const KR_READY = 10103;

$GLOBALS['ips'] = [];
$GLOBALS['locale'] = json_decode((string)file_get_contents(__DIR__ . '/../WPHubISM8/locale.json'), true)['translations']['de'] ?? [];
$GLOBALS['lang'] = 'de';

function IPS_GetInstance(int $id): array
{
    return ['ConnectionID' => $GLOBALS['ips']['parent'] ?? 4711, 'InstanceStatus' => 102];
}
function IPS_GetName(int $id): string
{
    return 'Wolf ISM8';
}
function IPS_GetKernelRunlevel(): int
{
    return KR_READY;
}
function IPS_GetKernelVersion(): string
{
    return $GLOBALS['ips']['kernel'] ?? '9.0';
}
function Sys_GetNetworkInfo(): array
{
    return [['IP' => '127.0.0.1'], ['IP' => '192.168.10.5']];
}

class IPSModule
{
    public $InstanceID;
    public $props = [];
    public $attrs = [];
    public $buffers = [];
    public $vars = [];       // ident => [name,type,pres,pos,value,id,action]
    public $timers = [];
    public $sent = [];       // gesendete Rohbytes
    public $status = 0;
    public $formUpdates = [];
    public $logs = [];
    private static $nextId = 20000;

    public function __construct($InstanceID)
    {
        $this->InstanceID = $InstanceID;
    }
    public function Create() {}
    public function ApplyChanges() {}
    protected function RequireParent($id) {}
    protected function RegisterPropertyInteger($n, $v) { $this->props[$n] = $v; }
    protected function RegisterPropertyBoolean($n, $v) { $this->props[$n] = $v; }
    protected function RegisterPropertyString($n, $v) { $this->props[$n] = $v; }
    protected function ReadPropertyInteger($n) { return (int)$this->props[$n]; }
    protected function ReadPropertyBoolean($n) { return (bool)$this->props[$n]; }
    protected function RegisterAttributeString($n, $v) { $this->attrs[$n] = $v; }
    protected function RegisterAttributeInteger($n, $v) { $this->attrs[$n] = $v; }
    protected function ReadAttributeString($n) { return (string)$this->attrs[$n]; }
    protected function ReadAttributeInteger($n) { return (int)$this->attrs[$n]; }
    protected function WriteAttributeString($n, $v) { $this->attrs[$n] = $v; }
    protected function WriteAttributeInteger($n, $v) { $this->attrs[$n] = $v; }
    protected function RegisterTimer($n, $i, $s) { $this->timers[$n] = $i; }
    protected function SetTimerInterval($n, $i) { $this->timers[$n] = $i; }
    protected function SetStatus($s) { $this->status = $s; }
    protected function SetBuffer($n, $v) { $this->buffers[$n] = $v; }
    protected function GetBuffer($n) { return $this->buffers[$n] ?? ''; }
    protected function SendDebug($a, $b, $c) {}
    protected function HasActiveParent() { return $GLOBALS['ips']['parentActive'] ?? true; }
    protected function SendDataToParent($json)
    {
        $d = json_decode($json, true);
        if (($d['DataID'] ?? '') !== '{C8792760-65CF-4C53-B5C7-A30FCC84FEFE}') {
            throw new Exception('wrong DataID');
        }
        $this->sent[] = mb_convert_encoding($d['Buffer'], 'ISO-8859-1', 'UTF-8');
        return '';
    }
    protected function Translate($t)
    {
        return $GLOBALS['lang'] === 'de' ? ($GLOBALS['locale'][$t] ?? $t) : $t;
    }
    protected function MaintainVariable($ident, $name, $type, $pres, $pos, $keep)
    {
        if (!$keep) {
            unset($this->vars[$ident]);
            return true;
        }
        if (!isset($this->vars[$ident])) {
            $default = [VARIABLETYPE_BOOLEAN => false, VARIABLETYPE_INTEGER => 0, VARIABLETYPE_FLOAT => 0.0, VARIABLETYPE_STRING => ''][$type];
            $this->vars[$ident] = ['name' => $name, 'type' => $type, 'pres' => $pres, 'pos' => $pos, 'value' => $default, 'id' => self::$nextId++, 'action' => false];
        }
        return true;
    }
    protected function GetIDForIdent($ident)
    {
        if (!isset($this->vars[$ident])) {
            trigger_error('Ident not found', E_USER_WARNING);
            return false;
        }
        return $this->vars[$ident]['id'];
    }
    protected function SetValue($ident, $value)
    {
        $t = $this->vars[$ident]['type'];
        $ok = [VARIABLETYPE_BOOLEAN => 'is_bool', VARIABLETYPE_INTEGER => 'is_int', VARIABLETYPE_FLOAT => fn ($v) => is_float($v) || is_int($v), VARIABLETYPE_STRING => 'is_string'][$t];
        if (!$ok($value)) {
            throw new Exception("SetValue $ident: wrong type " . gettype($value));
        }
        $this->vars[$ident]['value'] = $t === VARIABLETYPE_FLOAT ? (float)$value : $value;
        return true;
    }
    protected function GetValue($ident) { return $this->vars[$ident]['value']; }
    protected function EnableAction($ident) { $this->vars[$ident]['action'] = true; }
    protected function UpdateFormField($f, $p, $v) { $this->formUpdates[] = [$f, $p, $v]; }
    protected function LogMessage($m, $t) { $this->logs[] = $m; }
}

require __DIR__ . '/../WPHubISM8/module.php';

/** Server-Socket-Paket wie Symcon es an das Kind gibt */
function rx(WPHubISM8 $m, string $raw, int $type = 0, string $ip = '192.168.10.68', int $port = 50123): void
{
    $m->ReceiveData((string)json_encode(['DataID' => '{7A1272A4-CBDB-46EF-BFC6-DCF4A53D2FC7}', 'Buffer' => mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1'),
        'ClientIP' => $ip, 'ClientPort' => $port, 'Type' => $type]));
}
/** Baut ein SetDatapointValue.Req mit beliebig vielen Datenpunkten (Kommando-Byte 03 wie im Beispiel) */
function req(array $points): string
{
    $body = '';
    foreach ($points as [$dp, $raw]) {
        $body .= pack('n', $dp) . "\x03" . chr(strlen($raw)) . $raw;
    }
    $msg = "\xF0\x06" . pack('n', $points[0][0]) . pack('n', count($points)) . $body;
    return "\x06\x20\xF0\x80" . pack('n', 10 + strlen($msg)) . "\x04\x00\x00\x00" . $msg;
}
function ra(WPHubISM8 $m, string $ident, $value): string
{
    ob_start();
    $m->RequestAction($ident, $value);
    return (string)ob_get_clean();
}
/** nur die Schreibtelegramme (DatapointValue.Ind), ohne Quittungen */
function inds(WPHubISM8 $m): array
{
    return array_values(array_filter($m->sent, fn ($s) => substr($s, 10, 2) === "\xF0\xC1"));
}
function ventEntries(WPHubISM8 $m): array
{
    return array_values(array_filter($m->GetFunctions(), fn ($e) => ($e['contractType'] ?? '') === 'ventilation'));
}
function hpEntries(WPHubISM8 $m): array
{
    return array_values(array_filter($m->GetFunctions(), fn ($e) => ($e['contractType'] ?? '') === 'heatpump'));
}
function newModule(): WPHubISM8
{
    $m = new WPHubISM8(12345);
    $m->Create();
    $m->ApplyChanges();
    return $m;
}
function v(WPHubISM8 $m, string $ident)
{
    return $m->vars[$ident]['value'] ?? null;
}

$P = 'WPISM8_Protocol';

// ---------------------------------------------------------------------------
echo "Protokoll gegen die Beispiele der Anleitung\n";
$example = bytes('06 20 F0 80 00 15 04 00 00 00 F0 06 00 6E 00 01 00 6E 03 01 01'); // 8.4
[$frames, $rest, $dropped] = $P::extractFrames($example);
check('8.4: Beispiel-Req ergibt genau ein Telegramm', count($frames) === 1 && $rest === '' && $dropped === 0);
$parsed = $P::parseFrame($frames[0]);
check('8.4: Sub service 06, Start-DP 110', $parsed['ok'] && $parsed['sub'] === 0x06 && $parsed['start'] === 110);
check('8.4: ein Datenpunkt 110, Kommando 03, Wert 01', count($parsed['items']) === 1 && $parsed['items'][0]['id'] === 110
    && $parsed['items'][0]['command'] === 3 && $parsed['items'][0]['raw'] === "\x01");
check('8.4: Antwort SetDatapointValue.Res byte-genau', hex($P::buildAck(110)) === '0620F080001104000000F086006E000000', hex($P::buildAck(110)));
check('8.5: Alle-anfordern-Telegramm byte-genau', hex($P::buildRequestAll()) === '0620F080001604000000F0D0');
check('8.6.5: 8A24 = -30 °C', $P::decodeFloat16("\x8A\x24") === -30.0);
check('8.6.5: -30 °C kodiert zu 8A24', hex($P::encodeFloat16(-30.0)) === '8A24', hex($P::encodeFloat16(-30.0)));
check('9.xxx: 7FFF = ungueltig, Kodierer erzeugt es nie', $P::decodeFloat16("\x7F\xFF") === null && hex($P::encodeFloat16(670760.96)) === '7FFE');
$roundtrip = true;
foreach ([0.0, 21.5, 55.0, -4.0, 4.0, 0.5, -0.5, 80.0, 20.0, 1.23, 150.0, 600000.0, -273.0] as $x) {
    $back = $P::decodeFloat16($P::encodeFloat16($x));
    $tol = max(0.01, abs($x) * 0.001);
    if ($back === null || abs($back - $x) > $tol) {
        $roundtrip = false;
        echo "     $x -> $back\n";
    }
}
check('9.xxx: Hin- und Rueckweg fuer typische Werte', $roundtrip);
check('5.001: 255 = 100 %, 128 = 50,2 %', $P::decodeScaling("\xFF") === 100.0 && $P::decodeScaling("\x80") === 50.2);
check('10.001: 14:35', $P::decodeTimeOfDay("\x0E\x23\x00") === '14:35');
check('11.001: 24.12.26', $P::decodeDate("\x18\x0C\x1A") === '2026-12-24');
check('13.xxx: Zweierkomplement', $P::decodeSigned32("\xFF\xFF\xFF\xFE") === -2 && $P::decodeSigned32("\x00\x00\x01\x00") === 256);
$ind = $P::buildIndication(56, $P::encodeFloat16(50.0));
check('Ind: DatapointValue.Ind fuer DP 56 = 50 °C', hex($ind) === '0620F080001604000000F0C1003800010038000214E2', hex($ind));

echo "Zerlegung des Datenstroms\n";
$two = $example . req([[194, "\x00"]]);
[$frames] = $P::extractFrames($two);
check('zwei Telegramme in einem Paket', count($frames) === 2);
$buf = '';
$got = [];
foreach (str_split($example, 7) as $chunk) {
    [$f, $buf] = $P::extractFrames($buf . $chunk);
    $got = array_merge($got, $f);
}
check('Telegramm in drei Stuecken: erst am Ende vollstaendig', count($got) === 1 && $got[0] === $example && $buf === '');
[$f, $rest, $dropped] = $P::extractFrames("\x00\x11junk" . $example);
check('Muell vor dem Kopf wird verworfen', count($f) === 1 && $dropped === 6);
[$f, $rest] = $P::extractFrames("\x06\x20\xF0\x80\x00\x02" . $example);
check('unsinnige Laenge: neu aufsetzen', count($f) === 1 && $f[0] === $example);
[$f, $rest] = $P::extractFrames(substr($example, 0, 5));
check('halber Kopf bleibt im Puffer', $f === [] && $rest === substr($example, 0, 5));
[$f, $rest] = $P::extractFrames(str_repeat('x', 70000));
check('Puffer waechst nicht unbegrenzt', strlen($rest) <= 3);
$p = $P::parseFrame(substr(req([[1, "\x01"], [2, "\x01"]]), 0, -1) . '');
check('abgeschnittenes Telegramm faellt in der Laengenpruefung auf', !$p['ok']);
$bad = bytes('06 20 F0 80 00 15 04 00 00 00 F0 06 00 6E 00 02 00 6E 03 01 01'); // meldet 2 DPs, hat 1
$p = $P::parseFrame($bad);
check('fehlerhaftes Req: nicht ok, Start-DP trotzdem lesbar (fuer die Quittung)', !$p['ok'] && $p['start'] === 110 && $p['sub'] === 6);

// ---------------------------------------------------------------------------
echo "Modul: Verbindung, Quittung, Variablen\n";
$GLOBALS['ips']['now'] = 1800000000;
$m = newModule();
check('Timer laeuft (60 s)', ($m->timers['Tick'] ?? 0) === 60000);
check('Status 102', $m->status === 102);
check('GetConfigurationForParent: Port 12004, Open', json_decode($m->GetConfigurationForParent(), true) === ['Port' => 12004, 'Open' => true]);
check('GetCompatibleParents: Server Socket', strpos($m->GetCompatibleParents(), '8062CF2B-600E-41D6-AD4B-1BA66C32D6ED') !== false);
rx($m, '', 1);
check('Verbinden: alle Werte angefordert', count($m->sent) === 1 && hex($m->sent[0]) === '0620F080001604000000F0D0');
$m->sent = [];
rx($m, substr($example, 0, 9));
check('halbes Telegramm: noch keine Quittung', $m->sent === []);
rx($m, substr($example, 9));
check('Rest kommt: genau eine Quittung, byte-genau wie 8.4', count($m->sent) === 1 && hex($m->sent[0]) === '0620F080001104000000F086006E000000');
check('DP 110 als Variable, Wert An', v($m, 'DP110') === true && strpos($m->vars['DP110']['name'], 'Kaskadenmodul') === 0, $m->vars['DP110']['name'] ?? '-');
$m->sent = [];
rx($m, req([[767, "\x01"]]));
check('unbekannter DP 767: quittiert, keine Variable', count($m->sent) === 1 && !isset($m->vars['DP767']));
$m->sent = [];
rx($m, $bad);
check('fehlerhaftes Req wird trotzdem quittiert', count($m->sent) === 1 && hex($m->sent[0]) === '0620F080001104000000F086006E000000');

echo "Modul: Geraeteerkennung\n";
// DP 355: Heizgeraet 1 (Bit 8) + Mischermodul 1 (Bit 1); DP 357: Typ 6 = CHA; DP 356: CWL (Bit 6) + BM-2 (Bit 11)
rx($m, req([[355, "\x01\x02"], [356, "\x08\x40"], [357, "\x06"], [359, "\x00"], [251, "\x03"], [358, "\x01"]]));
$det = json_decode($m->attrs['Detection'], true);
check('Erkennung gespeichert', ($det['355'] ?? null) === 0x0102 && ($det['357'] ?? null) === 6);
rx($m, req([[4, $P::encodeFloat16(60.0)], [17, $P::encodeFloat16(55.0)], [121, "\x00"]]));
check('Gasblock HG1 verworfen (HG1 ist eine CHA)', !isset($m->vars['DP4']));
check('HG2 (Typ 0) verworfen, Mischermodul 2 nicht erkannt', !isset($m->vars['DP17']) && !isset($m->vars['DP121']));
rx($m, req([[114, "\x00"], [68, $P::encodeFloat16(21.0)], [81, $P::encodeFloat16(20.0)]]));
check('Mischermodul 1 und Mischerkreis 1 angelegt, Mischerkreis 2 nicht', isset($m->vars['DP114']) && isset($m->vars['DP68']) && !isset($m->vars['DP81']));

echo "Modul: Waermepumpe und Vertrag heatpump 1.19\n";
rx($m, req([[176, "\x00"], [177, "\x01"], [178, $P::encodeFloat16(4.5)], [179, $P::encodeFloat16(0.0)], [180, $P::encodeFloat16(35.2)],
    [182, $P::encodeFloat16(30.1)], [183, $P::encodeFloat16(48.5)], [184, $P::encodeFloat16(-3.5)], [189, "\x00"],
    [190, $P::encodeFloat16(150000.0)], [191, $P::encodeFloat16(1.5)], [56, $P::encodeFloat16(50.0)], [194, "\x00"]]));
check('Leistungsaufnahme 1,5 kW = 1500 W', v($m, 'DP191') === 1500.0);
check('Anlagendruck 150000 Pa = 1,5 bar', abs((float)v($m, 'DP190') - 1.5) < 0.01, (string)v($m, 'DP190'));
check('Thermische Leistung abgeleitet (4500 W)', v($m, 'WP1_ThermalPower') === 4500.0);
$f = $m->GetFunctions();
check('ein heatpump-Eintrag', count($f) === 1);
$e = $f[0] ?? [];
check('Pflichtfelder', ($e['Type'] ?? '') === 'heatpump' && ($e['contractType'] ?? '') === 'heatpump' && ($e['contractVersion'] ?? '') === '1.19'
    && ($e['unit'] ?? '') === 'W' && ($e['reachable'] ?? null) === true);
check('PowerID = Leistungsaufnahme', ($e['PowerID'] ?? 0) === $m->vars['DP191']['id']);
check('EnergyID hochgerechnet, energyMeasured false', ($e['EnergyID'] ?? 0) === $m->vars['WP1_Energy']['id'] && ($e['energyMeasured'] ?? null) === false);
check('Temperaturen verdrahtet', $e['outsideTempID'] === $m->vars['DP184']['id'] && $e['mainOutletTempID'] === $m->vars['DP180']['id']
    && $e['mainInletTempID'] === $m->vars['DP182']['id'] && $e['dhwTempID'] === $m->vars['DP183']['id'] && $e['dhwTargetTempID'] === $m->vars['DP56']['id']);
check('pollInterval 0, lastSeenAt gesetzt', $e['pollInterval'] === 0 && $e['lastSeenAt'] === 1800000000);
check('ohne Freigabe: nicht steuerbar', $e['controllable'] === false && $e['optionalRunID'] === 0 && $e['failsafeSec'] === 0 && $e['failsafeMode'] === 'maxDuration');
check('Caption mit Geraetetyp', strpos($e['Caption'], 'CHA') !== false, $e['Caption']);
// Energie: 1500 W eine Stunde lang, im Minutentakt
for ($i = 1; $i <= 60; $i++) {
    $GLOBALS['ips']['now'] = 1800000000 + $i * 60;
    rx($m, req([[767, "\x01"]])); // Lebenszeichen
    $m->Tick();
}
check('Energie nach 1 h bei 1,5 kW = 1,5 kWh', abs((float)v($m, 'WP1_Energy') - 1.5) < 0.001, (string)v($m, 'WP1_Energy'));
$GLOBALS['ips']['now'] += 3 * 3600; // 3 h nichts
rx($m, req([[191, $P::encodeFloat16(2.0)]]));
check('Luecke ueber 35 min wird nicht ueberbrueckt', abs((float)v($m, 'WP1_Energy') - 1.5) < 0.001, (string)v($m, 'WP1_Energy'));

echo "Modul: Schreiben\n";
$out = ra($m, 'DP56', 52);
check('Schreiben ab Werk aus', strpos($out, 'ausgeschaltet') !== false && count(array_filter($m->sent, fn ($s) => substr($s, 10, 2) === "\xF0\xC1")) === 0, $out);
$m->props['WriteEnabled'] = true;
$m->sent = [];
$out = ra($m, 'DP56', 52);
check('Warmwasser-Soll 52 °C gesendet', count($m->sent) === 1 && hex($m->sent[0]) === hex($P::buildIndication(56, $P::encodeFloat16(52.0))) && v($m, 'DP56') === 52.0, $out);
$GLOBALS['ips']['now'] += 10;
$out = ra($m, 'DP56', 53);
check('Mindestabstand je Datenpunkt', count($m->sent) === 1 && strpos($out, 'Mindestabstand') !== false, $out);
$GLOBALS['ips']['now'] += 400;
$out = ra($m, 'DP56', 52);
check('unveraenderter Wert wird nicht gesendet', count($m->sent) === 1, $out);
$out = ra($m, 'DP56', 85);
check('ausserhalb 20-80 °C abgelehnt', count($m->sent) === 1, $out);
$out = ra($m, 'DP57', 4);
check('Programmwahl 4 (nicht erlaubt nach 8.8) abgelehnt', count($m->sent) === 1, $out);
$out = ra($m, 'DP65', 1.3);
check('Sollwertkorrektur auf 0,5 K gerundet (1,5 K)', count($m->sent) === 2 && v($m, 'DP65') === 1.5, $out);
$out = ra($m, 'DP191', 1);
check('Lesewert ist nicht schreibbar', count($m->sent) === 2, $out);

echo "Modul: EMS-Zusatzlauf (1x Warmwasserladung)\n";
$m->props['EmsControl'] = true;
$m->ApplyChanges();
check('Variable OptionalRun angelegt, schaltbar', isset($m->vars['OptionalRun']) && $m->vars['OptionalRun']['action'] === true);
$e = hpEntries($m)[0];
check('mit Freigabe: optionalRunID, controllable, failsafeSec 7200', $e['optionalRunID'] === $m->vars['OptionalRun']['id'] && $e['controllable'] === true && $e['failsafeSec'] === 7200);
$m->props['WriteEnabled'] = false; // EMS-Freigabe gilt unabhaengig vom Schreiben fuer die Bedienung
$m->sent = [];
$t0 = $GLOBALS['ips']['now'];
$out = ra($m, 'OptionalRun', true);
check('Ein-Wunsch startet DP 194 = 1', count($m->sent) === 1 && hex($m->sent[0]) === hex($P::buildIndication(194, "\x01")) && v($m, 'OptionalRun') === true, $out);
$out = ra($m, 'OptionalRun', true);
check('zweiter Wunsch waehrend des Laufs: nichts gesendet', count($m->sent) === 1, $out);
$GLOBALS['ips']['now'] = $t0 + 7200;
rx($m, req([[767, "\x01"]]));
$m->sent = [];
$m->Tick();
check('nach failsafeSec beendet das Modul den Lauf selbst (DP 194 = 0)', count($m->sent) === 1 && hex($m->sent[0]) === hex($P::buildIndication(194, "\x00")) && v($m, 'OptionalRun') === false);
$m->sent = [];
$out = ra($m, 'OptionalRun', true);
check('Mindestabstand zwischen zwei Starts: Wunsch wird gehalten', $m->sent === [] && v($m, 'OptionalRun') === true && $m->attrs['EmsWishAt'] > 0, $out);
$GLOBALS['ips']['now'] += 3 * 3600; // Wunsch laeuft nach 120 min ab
rx($m, req([[767, "\x01"]]));
$m->Tick();
check('gehaltener Wunsch verfaellt', $m->attrs['EmsWishAt'] === 0 && inds($m) === [] && v($m, 'OptionalRun') === false);
// Von Hand gestarteter Lauf wird nie abgebrochen
rx($m, req([[194, "\x01"]]));
$m->sent = [];
$out = ra($m, 'OptionalRun', false);
check('Zuruecknehmen bricht einen Handlauf nicht ab', $m->sent === [], $out);
rx($m, req([[194, "\x00"]]));
$m->props['EmsControl'] = false;
$m->ApplyChanges();
check('Freigabe aus: Variable entfernt, Vertrag ohne Steuerung', !isset($m->vars['OptionalRun']) && hpEntries($m)[0]['controllable'] === false);

echo "Modul: Lueftung (ventilation 1.0)\n";
check('ohne CWL-Werte: kein Eintrag', ventEntries($m) === []);
rx($m, req([[148, "\x00"], [149, "\x00"], [163, "\x80"], [166, pack('N', 1500000)], [167, pack('N', 1450000)], [192, "\x00"]]));
$vent = ventEntries($m);
check('CWL-Eintrag in GetFunctions, ventilation 1.1', count($vent) === 1 && $vent[0]['contractType'] === 'ventilation' && $vent[0]['Type'] === 'ventilation' && $vent[0]['contractVersion'] === '1.1');
check('filterWarningID = DP 192, fanFlowUnit m3/h', $vent[0]['filterWarningID'] === $m->vars['DP192']['id'] && $vent[0]['fanFlowUnit'] === 'm3/h');
$all = $m->GetFunctions();
check('heatpump-Eintraege zuerst, jeder Eintrag mit eigenem contractType', count($all) === 2 && $all[0]['contractType'] === 'heatpump' && $all[1]['contractType'] === 'ventilation');
check('keine zweite Vertragsfunktion', !method_exists($m, 'GetVentilationFunctions'));
check('Luftmengen 150/145 m³/h', v($m, 'DP166') === 150.0 && v($m, 'DP167') === 145.0 && $vent[0]['fan1FlowID'] === $m->vars['DP166']['id']);
check('mehrdeutige Temperaturen nicht im Vertrag', $vent[0]['outsideTempID'] === 0 && $vent[0]['supplyTempID'] === 0 && $vent[0]['extractTempID'] === 0);

echo "Modul: Verbindung verloren\n";
$GLOBALS['ips']['now'] += 3600;
check('ohne Daten seit 1 h: nicht erreichbar', hpEntries($m)[0]['reachable'] === false);
rx($m, '', 2);
check('Verbindungsende: kein Client mehr', $m->attrs['ClientIP'] === '');
$out = $m->RequestAllValues();
check('Knopf ohne Verbindung meldet das sichtbar', stripos($out, 'keine Verbindung') !== false, $out);

// ---------------------------------------------------------------------------
echo "Darstellung und Store-Regeln\n";
$allowed = [
    VARIABLE_PRESENTATION_SWITCH => ['PRESENTATION'],
    VARIABLE_PRESENTATION_VALUE_PRESENTATION => ['PRESENTATION', 'SUFFIX', 'DIGITS', 'OPTIONS', 'INTERVALS_ACTIVE', 'INTERVALS'],
    VARIABLE_PRESENTATION_SLIDER => ['PRESENTATION', 'MIN', 'MAX', 'STEP_SIZE', 'SUFFIX', 'DIGITS'],
    VARIABLE_PRESENTATION_ENUMERATION => ['PRESENTATION', 'OPTIONS'],
];
// alle Datenpunkte einmal anlegen
$all = newModule();
rx($all, '', 1);
foreach (WPISM8_Catalog::all() as $dp => $entry) {
    $raw = ['bool' => "\x01", 'scaling' => "\x80", 'u8' => "\x01", 'u16' => "\x00\x01", 'time' => "\x0E\x23\x00", 'date' => "\x18\x0C\x1A",
        'flow_m3h' => "\x00\x00\x01\x00", 'energy_wh' => "\x00\x00\x01\x00", 'energy_kwh' => "\x00\x00\x01\x00"][$entry['kind']] ?? null;
    if ($raw === null) {
        $raw = in_array($entry['kind'], ['hvacmode', 'dhwmode', 'cwlmode', 'contrmode', 'hgtype'], true) ? "\x00" : $P::encodeFloat16(21.0);
    }
    if (WPISM8_Catalog::isDetection($dp)) {
        continue; // sonst blendet die Erkennung Gruppen aus
    }
    rx($all, req([[$dp, $raw]]));
}
$presOk = true;
$typeOk = true;
foreach ($all->vars as $ident => $var) {
    $pres = $var['pres'];
    $keys = array_keys($pres);
    if (!isset($allowed[$pres['PRESENTATION']]) || array_diff($keys, $allowed[$pres['PRESENTATION']]) !== []) {
        $presOk = false;
        echo "     $ident: " . implode(',', $keys) . "\n";
    }
    if (isset($pres['OPTIONS']) && $pres['PRESENTATION'] === VARIABLE_PRESENTATION_VALUE_PRESENTATION && $var['type'] !== VARIABLETYPE_BOOLEAN) {
        $presOk = false; // Store-Punkt 22
        echo "     $ident: OPTIONS bei Zahl\n";
    }
    if (isset($pres['OPTIONS'])) {
        foreach (json_decode($pres['OPTIONS'], true) as $o) {
            $want = $pres['PRESENTATION'] === VARIABLE_PRESENTATION_ENUMERATION ? 'Color' : 'ColorValue';
            if (!array_key_exists($want, $o) || ($want === 'Color' && isset($o['ColorValue'])) || isset($o['Icon'])) {
                $presOk = false; // Store-Punkt 16
                echo "     $ident: Farbschluessel\n";
            }
        }
    }
    if ($pres['PRESENTATION'] === VARIABLE_PRESENTATION_SLIDER && ($var['type'] !== VARIABLETYPE_FLOAT || !is_float($pres['MIN']) || !is_float($pres['MAX']) || !is_float($pres['STEP_SIZE']))) {
        $typeOk = false; // Store-Punkt 18
    }
}
check('Darstellungs-Schluessel je Art erlaubt (Punkte 9i, 16, 22)', $presOk);
check('Slider-Grenzen passen zum Variablentyp (Punkt 18)', $typeOk);
check('alle ' . (count(WPISM8_Catalog::all()) - 9) . ' Datenpunkte ohne Erkennung angelegt', count(array_filter(array_keys($all->vars), fn ($i) => strpos($i, 'DP') === 0)) === count(WPISM8_Catalog::all()) - 9);
$writable = array_keys(array_filter($all->vars, fn ($v) => $v['action']));
sort($writable);
$expected = ['DP104', 'DP149', 'DP153', 'DP158', 'DP193', 'DP194', 'DP56', 'DP57', 'DP58', 'DP65', 'DP69', 'DP70', 'DP71', 'DP78', 'DP82', 'DP83', 'DP84', 'DP91', 'DP95', 'DP96', 'DP97'];
sort($expected);
check('genau die vorgesehenen 21 Datenpunkte schaltbar', $writable === $expected, implode(',', $writable));
$names = array_column($all->vars, 'name');
check('Variablennamen eindeutig', count($names) === count(array_unique($names)), implode(' | ', array_diff_assoc($names, array_unique($names))));

$code = (string)file_get_contents(__DIR__ . '/../WPHubISM8/module.php') . file_get_contents(__DIR__ . '/../WPHubISM8/libs/WPISM8_Assistant.php') . file_get_contents(__DIR__ . '/../WPHubISM8/libs/WPISM8_Catalog.php') . file_get_contents(__DIR__ . '/../WPHubISM8/libs/WPISM8_Protocol.php');
foreach (['IPS_LogMessage', 'IPS_SetProperty', 'IPS_ApplyChanges', 'CustomProfile', 'CustomPresentation', 'AC_SetLoggingStatus', 'fsockopen', 'IPS_DeleteVariable', 'IPS_CreateCategory'] as $forbidden) {
    check("kein $forbidden im Code", strpos($code, $forbidden) === false);
}
$moduleJson = json_decode((string)file_get_contents(__DIR__ . '/../WPHubISM8/module.json'), true);
check('module.json: name = Klassenname, vendor Wolf, Praefix WPISM8', $moduleJson['name'] === 'WPHubISM8' && $moduleJson['vendor'] === 'Wolf' && $moduleJson['prefix'] === 'WPISM8');
$lib = json_decode((string)file_get_contents(__DIR__ . '/../library.json'), true);
check('library.json: nur die 8 Store-Felder', array_diff(array_keys($lib), ['id', 'author', 'name', 'url', 'compatibility', 'version', 'build', 'date']) === []);
check('module.json gehoert zur WPHub-Bibliothek', $moduleJson['library'] === $lib['id']);
check('Modulversion = library.json', strpos($code, "VERSION = '" . $lib['version'] . "'") !== false);


echo "Einrichtungsassistent (ab Symcon 9.1)\n";
$walk = function ($node, callable $f) use (&$walk): void {
    if (is_array($node)) {
        $f($node);
        foreach ($node as $child) {
            $walk($child, $f);
        }
    }
};
$findAll = function ($node, string $key, $value) use ($walk): array {
    $out = [];
    $walk($node, function (array $n) use (&$out, $key, $value) {
        if (($n[$key] ?? null) === $value) {
            $out[] = $n;
        }
    });
    return $out;
};
$GLOBALS['ips']['kernel'] = '9.0';
$old = newModule();
$formOld = json_decode($old->GetConfigurationForm(), true);
check('unter 9.1: kein Assistent, kein Knopf, Formular wie bisher', $findAll($formOld, 'name', 'Wizard') === [] && strpos((string)json_encode($formOld), 'WPISM8_Wizard') === false);
foreach (['9.1', '10.0'] as $kv) {
    $GLOBALS['ips']['kernel'] = $kv;
    check("ab Symcon $kv: Assistent im Formular", count($findAll(json_decode(newModule()->GetConfigurationForm(), true), 'name', 'Wizard')) === 1);
}
$GLOBALS['ips']['kernel'] = '9.1';
$w = newModule();
$first = $findAll(json_decode($w->GetConfigurationForm(), true), 'name', 'Wizard')[0];
$second = $findAll(json_decode($w->GetConfigurationForm(), true), 'name', 'Wizard')[0];
check('noch nie verbunden: oeffnet sich genau einmal von selbst', $first['visible'] === true && $second['visible'] === false);
$seen = newModule();
rx($seen, req([[1, "\x00"]]));
check('schon verbunden: oeffnet sich nicht von selbst', $findAll(json_decode($seen->GetConfigurationForm(), true), 'name', 'Wizard')[0]['visible'] === false);
$pages = $first['popup']['pages'];
check('vier Seiten in fester Folge', array_column($pages, 'name') === ['prepare', 'connection', 'devices', 'release'] && $first['popup']['initialPage'] === 'prepare');
check('Weiter wird nie gesperrt (kein validate), nur die letzte Seite uebernimmt und schliesst', array_column($pages, 'validate') === []
    && array_keys(array_filter($pages, fn ($p) => isset($p['onConfirm']))) === [3] && array_keys(array_filter($pages, fn ($p) => isset($p['nextPage']))) === [3] && $pages[3]['nextPage'] === -1);

// Jeder Skriptaufruf: Funktion vorhanden, genaue Parameterzahl (Symcon 10), nur Variablen der eigenen Seite.
$scripts = [];
$bad = [];
$checkScript = function (string $script, array $ownFields, string $where) use (&$bad, &$scripts): void {
    $scripts[] = $script;
    preg_match_all('/WPISM8_([A-Za-z]+)\(([^()]*(?:\([a-z]+\)[^()]*)*)\)/', $script, $calls, PREG_SET_ORDER);
    if ($calls === []) {
        $bad[] = "$where: kein Aufruf erkannt: $script";
    }
    foreach ($calls as $c) {
        if (!method_exists('WPHubISM8', $c[1])) {
            $bad[] = "$where: WPISM8_$c[1] fehlt";
            continue;
        }
        $given = count(explode(',', $c[2]));
        $want = (new ReflectionMethod('WPHubISM8', $c[1]))->getNumberOfParameters() + 1;
        if ($given !== $want) {
            $bad[] = "$where: WPISM8_$c[1] mit $given statt $want";
        }
    }
    preg_match_all('/\$([A-Za-z_]+)/', $script, $vars);
    foreach ($vars[1] as $v) {
        if ($v !== 'id' && !in_array($v, $ownFields, true)) {
            $bad[] = "$where: \$$v ist kein Feld dieser Seite";
        }
    }
};
$labels = [];
foreach ($pages as $p) {
    $items = $w->WizardItems($p['name']);
    $names = array_values(array_filter(array_column($items, 'name')));
    $labels[$p['name']] = $items;
    foreach (['items', 'onConfirm'] as $k) {
        if (isset($p[$k])) {
            $checkScript($p[$k], $names, $p['name'] . '.' . $k);
        }
    }
    foreach ($items as $i) {
        if (isset($i['onClick'])) {
            $checkScript($i['onClick'], $names, $p['name'] . ' Knopf');
        }
    }
}
$walk(json_decode($w->GetConfigurationForm(), true), function (array $n) use ($checkScript) {
    if (isset($n['onClick']) && is_string($n['onClick']) && strpos($n['onClick'], 'Wizard') !== false) {
        $checkScript($n['onClick'], [], 'Formularknopf');
    }
});
check(count($scripts) . ' Skriptaufrufe: Funktion da, Parameterzahl genau, nur eigene Felder', $bad === [] && count($scripts) >= 8, implode(' | ', $bad));
check('Seite 1 zeigt Symcon-Adresse und gespeicherten Port und dass das Modul ungetestet ist', strpos((string)json_encode($labels['prepare'], JSON_UNESCAPED_UNICODE), '192.168.10.5') !== false
    && strpos((string)json_encode($labels['prepare']), '12004') !== false && strpos((string)json_encode($labels['prepare'], JSON_UNESCAPED_UNICODE), 'Noch nicht an einem echten ISM8 getestet') !== false);
check('unbekannte Seite: leer statt Fehler', $w->WizardItems('gibtsnicht') === []);

$boxes = fn (array $items) => array_column(array_values(array_filter($items, fn ($i) => $i['type'] === 'CheckBox')), 'value', 'name');
check('Freigaben ab Werk aus vorbelegt', $boxes($w->WizardItems('release')) === ['WizWrite' => false, 'WizEms' => false]);
$w->props['WriteEnabled'] = true;
check('gespeicherte Freigabe wird vorbelegt (zweiter Durchlauf stellt nichts still um)', $boxes($w->WizardItems('release')) === ['WizWrite' => true, 'WizEms' => false]);
$gas = fn (array $items) => strpos((string)json_encode($items, JSON_UNESCAPED_UNICODE), '⚠️') !== false;
check('ohne erkannten Kessel keine Warnung', !$gas($w->WizardItems('release')));
$w->attrs['Detection'] = (string)json_encode(['355' => 0x0100, '357' => 1]); // Heizgeraet 1 = CGB-2 (Gas)
check('mit erkanntem Gaskessel Warnung auf der Freigabeseite', $gas($w->WizardItems('release')));
$w->attrs['Detection'] = '{}';

$w->formUpdates = [];
$propsBefore = $w->props;
$msg = $w->WizardApply(true, true);
check('Uebernahme: nur die zwei Haekchen im Formular, keine Eigenschaft geschrieben', $w->formUpdates === [['WriteEnabled', 'value', true], ['EmsControl', 'value', true]] && $w->props === $propsBefore);
check('Uebernahme: Hinweis "Änderungen übernehmen"', strpos($msg, 'Änderungen übernehmen') !== false, $msg);
check('unveraendert: Meldung sagt das', strpos($w->WizardApply(true, false), 'bleiben') !== false);
$w->formUpdates = [];
$w->WizardRefresh('connection');
$w->WizardRefresh('devices');
$w->WizardRefresh('release');
check('Erneut pruefen aktualisiert nur das Label der eigenen Seite', array_column($w->formUpdates, 0) === ['WizConnection', 'WizDevices']);
$w->formUpdates = [];
$w->WizardOpen();
check('Knopf oeffnet den Assistenten auf Seite 1', $w->formUpdates === [['Wizard', 'popup.initialPage', 'prepare'], ['Wizard', 'visible', true]]);
$GLOBALS['ips']['kernel'] = '9.0';

echo "Zweisprachigkeit\n";
$texts = [];
preg_match_all("/WPISM8_Text::t\\('((?:[^'\\\\]|\\\\.)*)'/", $code, $mm);
foreach ($mm[1] as $t) {
    $texts[] = stripslashes($t);
}
preg_match_all("/'(?:caption|label)'\\s*=>\\s*'((?:[^'\\\\]|\\\\.)*)'/", $code, $mm);
foreach ($mm[1] as $t) {
    $texts[] = stripslashes($t);
}
foreach (WPISM8_Catalog::all() as $entry) {
    $texts[] = $entry['name'];
    $texts[] = WPISM8_Catalog::groupLabel($entry['group']);
}
foreach ([WPISM8_Catalog::HVACMODE_TEXT, WPISM8_Catalog::DHWMODE_TEXT, WPISM8_Catalog::CWLMODE_TEXT, WPISM8_Catalog::CONTRMODE_TEXT] as $tab) {
    $texts = array_merge($texts, array_values($tab));
}
$texts = array_merge($texts, ['Fault', 'OK', 'On', 'Off', 'No heat generator', 'Thermal output (heating + cooling)', 'Energy consumption (calculated)', 'Heat generator %d']);
$texts = array_values(array_unique($texts));
$missing = array_values(array_filter($texts, fn ($t) => !isset($GLOBALS['locale'][$t])));
check(count($texts) . ' Quelltexte haben eine deutsche Fassung', $missing === [], implode(' | ', array_slice($missing, 0, 15)) . (count($missing) > 15 ? ' …' : ''));
$german = array_values(array_filter($texts, fn ($t) => preg_match('/[äöüÄÖÜß]/u', $t) && strpos($t, 'm³') === false));
check('keine deutschen Quelltexte im Code', $german === [], implode(' | ', $german));
$unused = array_diff(array_keys($GLOBALS['locale']), $texts);
check('keine verwaisten Eintraege in locale.json', $unused === [], implode(' | ', array_slice($unused, 0, 10)));
$GLOBALS['lang'] = 'en';
WPISM8_Text::vergessen();
$en = newModule();
$form = json_decode($en->GetConfigurationForm(), true);
check('Formular erzeugt (Englisch)', is_array($form) && count($form['elements']) >= 5);
$GLOBALS['lang'] = 'de';
WPISM8_Text::vergessen();
$form = json_decode(newModule()->GetConfigurationForm(), true);
$conn = '';
array_walk_recursive($form, function ($v, $k) use (&$conn) {
    if ($k === 'caption' && is_string($v) && strpos($v, 'Zielserver') !== false) {
        $conn = $v;
    }
});
check('Formular zeigt Symcon-IP und Port fuer das ISM8 und "noch keine Verbindung"', strpos($conn, '192.168.10.5') !== false && strpos($conn, '12004') !== false
    && strpos($conn, 'Noch keine Verbindung') !== false && strpos($conn, '127.0.0.1') === false, $conn);

echo "\n" . ($failures === 0 ? "Alle Pruefungen bestanden.\n" : "$failures Pruefung(en) fehlgeschlagen.\n");
exit($failures === 0 ? 0 : 1);
