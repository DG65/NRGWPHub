<?php

declare(strict_types=1);

require_once __DIR__ . '/libs/WPISM8_Text.php';
require_once __DIR__ . '/libs/WPISM8_Protocol.php';
require_once __DIR__ . '/libs/WPISM8_Catalog.php';
require_once __DIR__ . '/libs/WPISM8_Assistant.php';

// ===========================================================================
// NRG-Stack WPHub lokal (Wolf ISM8) -- zweites Geraetemodul der WPHub-Bibliothek.
//
// Das Wolf ISM8i/ISM8e (eBus/Ethernet-Schnittstelle, BM-2 noetig) ist TCP-CLIENT:
// es baut selbst die Verbindung zu einem "Zielserver" auf. Diese Instanz haengt
// deshalb an einem Server Socket (Symcon-I/O), dessen Port der Nutzer in der
// Weboberflaeche des ISM8 als Zielserver-Port eintraegt. Datenfluss nur ueber
// ReceiveData/SendDataToParent (SUITE.md Store-Punkt 20/21), kein eigener Socket.
//
// Protokoll und Datenpunkte: Wolf-Anleitung 3064356_202410 (ab FW 1.90), siehe
// libs/WPISM8_Protocol.php und libs/WPISM8_Catalog.php. Kein Code aus dem
// verwaisten Store-Modul net.lorbetzki.wolfism8 (ohne Lizenz).
//
// Vertraege:
//  - WPISM8_GetFunctions(): heatpump 1.19, je Waermepumpe (bis 4) ein Eintrag.
//    PowerID = Leistungsaufnahme (DP 191/224/237/250), EnergyID daraus
//    hochgerechnet (energyMeasured false). EMS-Stellhebel nur optionalRunID =
//    1x Warmwasserladung (DP 194), failsafeMode 'maxDuration', ab Werk aus.
//  - In derselben Liste ein ventilation-1.1-Eintrag fuer eine CWL (SUITE.md: ein
//    GetFunctions je Modul, jeder Eintrag mit eigenem contractType).
// Gas-/Oelkessel: nur Variablen, der Verbund hat keinen Kesselvertrag.
// ===========================================================================

class WPHubISM8 extends IPSModule
{
    use WPISM8_Assistant;

    private const VERSION = '0.19.2';
    private const NEWS_VERSION = '0.19.2';

    private const SERVER_SOCKET = '{8062CF2B-600E-41D6-AD4B-1BA66C32D6ED}';
    private const TX_DATA_ID = '{C8792760-65CF-4C53-B5C7-A30FCC84FEFE}';

    /** Ohne irgendein Telegramm so lange gilt die Verbindung als verloren: 30-min-Vollzyklus + Reserve */
    private const STALE_SEC = 2100;
    /** Energie-Hochrechnung: laenger als das wird nicht ueberbrueckt */
    private const ENERGY_MAX_GAP_SEC = 2100;

    public function __construct($InstanceID)
    {
        parent::__construct($InstanceID);
        WPISM8_Text::setzen(WPISM8_Text::mitMerkliste(function (string $text): string {
            return $this->Translate($text);
        }));
    }

    public function Create()
    {
        parent::Create();
        $this->RequireParent(self::SERVER_SOCKET);

        // 12004 ist nur eine verbreitete Konvention, Wolf nennt keinen Standardport.
        $this->RegisterPropertyInteger('Port', 12004);
        // Schreiben an das ISM8 (Bedienung durch den Nutzer): ab Werk aus. Das BM-2
        // legt Sollwerte und Programmwahl im EEPROM ab, deshalb nur bei Aenderung und
        // mit Mindestabstand je Datenpunkt.
        $this->RegisterPropertyBoolean('WriteEnabled', false);
        $this->RegisterPropertyInteger('WriteMinGapSec', 300);
        // EMS-Zusatzlauf (1x Warmwasserladung), ab Werk aus.
        $this->RegisterPropertyBoolean('EmsControl', false);
        $this->RegisterPropertyInteger('EmsRunMaxMinutes', 120);
        $this->RegisterPropertyInteger('EmsRunMinGapMinutes', 240);
        $this->RegisterPropertyInteger('EmsWishMinutes', 120);

        $this->RegisterAttributeString('Detection', '{}');
        $this->RegisterAttributeString('ClientIP', '');
        $this->RegisterAttributeInteger('ClientPort', 0);
        $this->RegisterAttributeInteger('ConnectedAt', 0);
        $this->RegisterAttributeInteger('LastSeenAt', 0);
        $this->RegisterAttributeString('LastWrite', '{}');
        $this->RegisterAttributeString('Energy', '{}');
        $this->RegisterAttributeInteger('EmsWishAt', 0);
        $this->RegisterAttributeInteger('EmsRunStartedAt', 0);
        $this->RegisterAttributeInteger('EmsLastStartAt', 0);
        $this->RegisterAttributeString('SeenNews', '');
        // Einrichtungsassistent schon einmal von selbst geoeffnet
        $this->RegisterAttributeInteger('WizardShown', 0);

        $this->RegisterTimer('Tick', 0, 'WPISM8_Tick($_IPS[\'TARGET\']);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetTimerInterval('Tick', 60 * 1000);
        $this->maintainEmsVariable();
        $this->SetStatus(102);
    }

    /** Server Socket als Elternteil (Stolperstein 28: auch ein von Hand verbundener wird als passend erkannt). */
    public function GetCompatibleParents()
    {
        return (string)json_encode(['type' => 'require', 'moduleIDs' => [self::SERVER_SOCKET]]);
    }

    /** Nur die veraenderlichen Werte des Server Sockets (Store-Punkt 24). */
    public function GetConfigurationForParent()
    {
        return (string)json_encode(['Port' => (int)$this->ReadPropertyInteger('Port'), 'Open' => true]);
    }

    // -----------------------------------------------------------------------
    // Empfang
    // -----------------------------------------------------------------------

    public function ReceiveData($JSONString)
    {
        $data = json_decode((string)$JSONString, true);
        if (!is_array($data)) {
            return '';
        }
        $ip = (string)($data['ClientIP'] ?? '');
        $port = (int)($data['ClientPort'] ?? 0);
        $type = (int)($data['Type'] ?? 0);
        $key = 'RX_' . $ip . '_' . $port;

        if ($type === 1) { // ISM8 hat sich verbunden
            $this->SetBuffer($key, '');
            $this->setClient($ip, $port);
            $this->WriteAttributeInteger('ConnectedAt', $this->now());
            $this->SendDebug('Connection', $ip . ':' . $port . ' connected', 0);
            // Nach dem Verbinden alles anfordern (8.5), damit nach einem Symcon-Neustart
            // nicht bis zum naechsten 30-min-Zyklus Werte fehlen.
            $this->send(WPISM8_Protocol::buildRequestAll());
            return '';
        }
        if ($type === 2) { // Verbindung beendet
            $this->SetBuffer($key, '');
            if ($ip === $this->ReadAttributeString('ClientIP') && $port === $this->ReadAttributeInteger('ClientPort')) {
                $this->setClient('', 0);
                $this->WriteAttributeString('Energy', '{}');
            }
            $this->SendDebug('Connection', $ip . ':' . $port . ' disconnected', 0);
            return '';
        }

        $raw = mb_convert_encoding((string)($data['Buffer'] ?? ''), 'ISO-8859-1', 'UTF-8');
        // Lief die Verbindung schon vor dem Modulstart, kam kein Type 1: Absender uebernehmen.
        if ($ip !== '' && ($ip !== $this->ReadAttributeString('ClientIP') || $port !== $this->ReadAttributeInteger('ClientPort'))) {
            $this->setClient($ip, $port);
        }
        $this->processBytes($key, $raw);
        return '';
    }

    /** Puffern, zerlegen, quittieren, auswerten. */
    private function processBytes(string $key, string $raw): void
    {
        $this->SendDebug('RX', bin2hex($raw), 0);
        [$frames, $rest, $dropped] = WPISM8_Protocol::extractFrames($this->GetBuffer($key) . $raw);
        $this->SetBuffer($key, $rest);
        if ($dropped > 0) {
            $this->SendDebug('RX', sprintf('%d bytes without valid ISM8 header discarded', $dropped), 0);
        }
        foreach ($frames as $frame) {
            $this->WriteAttributeInteger('LastSeenAt', $this->now());
            $parsed = WPISM8_Protocol::parseFrame($frame);
            if ($parsed['sub'] === WPISM8_Protocol::SUB_SET_REQ && $parsed['start'] >= 0) {
                // Jedes Req quittieren, auch mit unbekannten Datenpunkten (sonst 5 Wiederholungen).
                $this->send(WPISM8_Protocol::buildAck($parsed['start']));
            }
            if (!$parsed['ok']) {
                $this->SendDebug('RX', 'faulty telegram (' . $parsed['error'] . '): ' . bin2hex($frame), 0);
                continue;
            }
            foreach ($parsed['items'] as $item) {
                $this->handleDatapoint((int)$item['id'], (string)$item['raw']);
            }
        }
    }

    private function handleDatapoint(int $dp, string $raw): void
    {
        $entry = WPISM8_Catalog::get($dp);
        if ($entry === null) {
            // z. B. DP 767 (ab FW 1.8, undokumentiert): still verwerfen.
            $this->SendDebug('DP ' . $dp, 'unknown, ignored: ' . bin2hex($raw), 0);
            return;
        }
        if ($raw === '') {
            return;
        }
        $value = $this->decode($entry['kind'], $raw);
        if ($value === null) {
            $this->SendDebug('DP ' . $dp, 'invalid value: ' . bin2hex($raw), 0);
            return;
        }
        if (WPISM8_Catalog::isDetection($dp)) {
            $det = $this->detection();
            $det[$dp] = (int)$value;
            $this->WriteAttributeString('Detection', (string)json_encode($det));
        }
        if (WPISM8_Catalog::groupPresent($entry['group'], $this->detection()) === false) {
            $this->SendDebug('DP ' . $dp, 'device not detected, ignored', 0);
            return;
        }
        $this->ensureVariable($dp, $entry);
        $this->SetValue($this->ident($dp), $value);
        $this->afterValue($dp, $entry, $value);
    }

    /** Abgeleitete Werte: Energie und thermische Leistung der Waermepumpen, EMS-Zusatzlauf. */
    private function afterValue(int $dp, array $entry, $value): void
    {
        if ($dp === 194) {
            if (!$value && $this->ReadAttributeInteger('EmsRunStartedAt') > 0) {
                $this->WriteAttributeInteger('EmsRunStartedAt', 0);
            }
            $this->updateOptionalRunState();
            return;
        }
        if (!preg_match('/^wp([1-4])$/', $entry['group'], $m)) {
            return;
        }
        $n = (int)$m[1];
        $points = WPISM8_Catalog::heatpumpPoints($n);
        if ($dp === $points['power']) {
            $this->integrateEnergy($n, (float)$value, $this->now());
        }
        if ($dp === $points['heat'] || $dp === $points['cool']) {
            $heat = $this->valueOf($points['heat']);
            $cool = $this->valueOf($points['cool']);
            $ident = 'WP' . $n . '_ThermalPower';
            $this->MaintainVariable($ident, $this->varName('wp' . $n, 'Thermal output (heating + cooling)'), VARIABLETYPE_FLOAT, $this->presentationFor(WPISM8_Catalog::K_POWER, null), 1000 + $n * 10, true);
            $this->SetValue($ident, (float)($heat ?? 0) + (float)($cool ?? 0));
        }
    }

    // -----------------------------------------------------------------------
    // Timer
    // -----------------------------------------------------------------------

    public function Tick(): void
    {
        $now = $this->now();
        if ($this->connected()) {
            foreach ([1, 2, 3, 4] as $n) {
                $p = $this->valueOf(WPISM8_Catalog::heatpumpPoints($n)['power']);
                if ($p !== null) {
                    $this->integrateEnergy($n, (float)$p, $now);
                }
            }
        }
        $this->checkOptionalRun($now);
    }

    /**
     * Energie aus der Leistungsaufnahme hochrechnen (Treppenkurve: der letzte Wert gilt bis
     * zum naechsten). Das ISM8 sendet bei Aenderung und alle 30 min; Luecken ueber 35 min
     * oder ohne Verbindung werden nicht ueberbrueckt.
     */
    private function integrateEnergy(int $n, float $powerW, int $now): void
    {
        $state = json_decode($this->ReadAttributeString('Energy'), true);
        $state = is_array($state) ? $state : [];
        $ident = 'WP' . $n . '_Energy';
        $this->MaintainVariable($ident, $this->varName('wp' . $n, 'Energy consumption (calculated)'), VARIABLETYPE_FLOAT, $this->presentationFor(WPISM8_Catalog::K_ENERGY_KWH, null), 1000 + $n * 10 + 1, true);
        $prev = $state[(string)$n] ?? null;
        if (is_array($prev)) {
            $dt = $now - (int)$prev['t'];
            if ($dt > 0 && $dt <= self::ENERGY_MAX_GAP_SEC && (float)$prev['p'] > 0) {
                $this->SetValue($ident, (float)$this->GetValue($ident) + (float)$prev['p'] * $dt / 3600000.0);
            }
        }
        $state[(string)$n] = ['t' => $now, 'p' => max(0.0, $powerW)];
        $this->WriteAttributeString('Energy', (string)json_encode($state));
    }

    // -----------------------------------------------------------------------
    // Schreiben (Bedienung durch den Nutzer)
    // -----------------------------------------------------------------------

    public function RequestAction($Ident, $Value)
    {
        $ident = (string)$Ident;
        if ($ident === 'OptionalRun') {
            echo $this->requestOptionalRun((bool)$Value);
            return;
        }
        if (preg_match('/^DP(\d+)$/', $ident, $m)) {
            echo $this->writeDatapoint((int)$m[1], $Value, false);
            return;
        }
        throw new Exception('Invalid ident');
    }

    /** Schreibt einen Wert; liefert die sichtbare Rueckmeldung. */
    private function writeDatapoint(int $dp, $value, bool $fromEms): string
    {
        $entry = WPISM8_Catalog::get($dp);
        $rule = WPISM8_Catalog::writeRule($dp);
        if ($entry === null || $rule === null) {
            return WPISM8_Text::t('❌ This value cannot be written.');
        }
        if (!$fromEms && !$this->ReadPropertyBoolean('WriteEnabled')) {
            return WPISM8_Text::t('🔒 Writing to the ISM8 is switched off. Enable it in the instance configuration under "Writing".');
        }
        $encoded = $this->encodeForWrite($entry['kind'], $rule, $value);
        if ($encoded === null) {
            return WPISM8_Text::t('❌ Value out of the permitted range.');
        }
        [$raw, $normalized] = $encoded;
        $current = $this->valueOf($dp);
        if ($current !== null && $this->sameValue($current, $normalized)) {
            return WPISM8_Text::t('ℹ️ Value unchanged, nothing sent.');
        }
        $lastWrite = json_decode($this->ReadAttributeString('LastWrite'), true);
        $lastWrite = is_array($lastWrite) ? $lastWrite : [];
        $gap = max(30, (int)$this->ReadPropertyInteger('WriteMinGapSec'));
        $since = $this->now() - (int)($lastWrite[(string)$dp] ?? 0);
        if (!$fromEms && $since < $gap) {
            return WPISM8_Text::t('⏳ This value was written %d s ago. Minimum interval: %d s (protects the memory of the control unit).', $since, $gap);
        }
        if (!$this->connected()) {
            return WPISM8_Text::t('❌ No connection to the ISM8, nothing sent.');
        }
        if (!$this->send(WPISM8_Protocol::buildIndication($dp, $raw))) {
            return WPISM8_Text::t('❌ Sending to the ISM8 failed.');
        }
        $lastWrite[(string)$dp] = $this->now();
        $this->WriteAttributeString('LastWrite', (string)json_encode($lastWrite));
        $this->ensureVariable($dp, $entry);
        $this->SetValue($this->ident($dp), $normalized);
        $this->afterValue($dp, $entry, $normalized);
        return WPISM8_Text::t('✅ Sent to the ISM8.');
    }

    /** @return array{0:string,1:mixed}|null [Rohbytes, Wert fuer die Variable] */
    private function encodeForWrite(string $kind, array $rule, $value): ?array
    {
        if (isset($rule['values'])) {
            $v = is_bool($value) ? (int)$value : (int)$value;
            if (!in_array($v, $rule['values'], true)) {
                return null;
            }
            return [chr($v), $kind === WPISM8_Catalog::K_BOOL ? ($v === 1) : $v];
        }
        if (!is_numeric($value)) {
            return null;
        }
        $f = (float)$value;
        $step = (float)$rule['step'];
        $f = round($f / $step) * $step;
        if ($f < (float)$rule['min'] - 1e-9 || $f > (float)$rule['max'] + 1e-9) {
            return null;
        }
        return [WPISM8_Protocol::encodeFloat16($f), $f];
    }

    private function sameValue($a, $b): bool
    {
        if (is_float($a) || is_float($b)) {
            return abs((float)$a - (float)$b) < 0.01;
        }
        return $a === $b || (is_bool($a) && (int)$a === (int)$b) || (is_bool($b) && (int)$b === (int)$a);
    }

    // -----------------------------------------------------------------------
    // EMS: 1x Warmwasserladung als Zusatzlauf (heatpump 1.18 optionalRunID)
    //
    // Semantik wie HeishaMon/WPEEBUSHub (SUITE.md, EIGENES_WAERMEPUMPEN_MODUL.md):
    // Schreiben true = Ein-Wunsch, das Modul haelt ihn (EmsWishMinutes) und startet
    // selbst, sobald es darf; ein Start verbraucht den Wunsch. false = Wunsch
    // zuruecknehmen, ein vom EMS gestarteter Lauf wird abgebrochen. Ein von Hand
    // gestarteter Lauf wird nie abgebrochen. Gelesen wird der Ist-Zustand.
    // failsafeMode 'maxDuration': nach EmsRunMaxMinutes beendet das Modul einen
    // selbst gestarteten Lauf, der Konsument schreibt nicht nach.
    // -----------------------------------------------------------------------

    private function requestOptionalRun(bool $on): string
    {
        if (!$this->ReadPropertyBoolean('EmsControl')) {
            return WPISM8_Text::t('🔒 Control by the energy management is not released in this instance.');
        }
        if (!$on) {
            $this->WriteAttributeInteger('EmsWishAt', 0);
            $msg = WPISM8_Text::t('✅ Request withdrawn.');
            if ($this->ReadAttributeInteger('EmsRunStartedAt') > 0 && $this->valueOf(194) === true) {
                $msg = $this->writeDatapoint(194, 0, true);
                $this->WriteAttributeInteger('EmsRunStartedAt', 0);
            }
            $this->updateOptionalRunState();
            return $msg;
        }
        $this->WriteAttributeInteger('EmsWishAt', $this->now());
        $msg = $this->tryStartOptionalRun($this->now());
        $this->updateOptionalRunState();
        return $msg;
    }

    /** Startet einen gehaltenen Wunsch, wenn die Bedingungen erfuellt sind. */
    private function tryStartOptionalRun(int $now): string
    {
        $wishAt = $this->ReadAttributeInteger('EmsWishAt');
        if ($wishAt <= 0) {
            return WPISM8_Text::t('ℹ️ No request pending.');
        }
        if ($this->valueOf(194) === true) {
            // Laeuft bereits (z. B. von Hand gestartet): Wunsch ist erfuellt.
            $this->WriteAttributeInteger('EmsWishAt', 0);
            return WPISM8_Text::t('ℹ️ A one-time hot water charge is already running.');
        }
        $gap = max(0, (int)$this->ReadPropertyInteger('EmsRunMinGapMinutes')) * 60;
        $last = $this->ReadAttributeInteger('EmsLastStartAt');
        if ($last > 0 && $now - $last < $gap) {
            return WPISM8_Text::t('⏳ Request kept: the last start was less than %d min ago.', (int)($gap / 60));
        }
        if (!$this->connected()) {
            return WPISM8_Text::t('⏳ Request kept: no connection to the ISM8 at the moment.');
        }
        $msg = $this->writeDatapoint(194, 1, true);
        if ($this->valueOf(194) === true) {
            $this->WriteAttributeInteger('EmsWishAt', 0);
            $this->WriteAttributeInteger('EmsRunStartedAt', $now);
            $this->WriteAttributeInteger('EmsLastStartAt', $now);
        }
        return $msg;
    }

    private function checkOptionalRun(int $now): void
    {
        if (!$this->ReadPropertyBoolean('EmsControl')) {
            return;
        }
        $wishAt = $this->ReadAttributeInteger('EmsWishAt');
        if ($wishAt > 0 && $now - $wishAt > max(1, (int)$this->ReadPropertyInteger('EmsWishMinutes')) * 60) {
            $this->WriteAttributeInteger('EmsWishAt', 0);
            $this->SendDebug('EMS', 'request expired', 0);
        } elseif ($wishAt > 0) {
            $this->tryStartOptionalRun($now);
        }
        $started = $this->ReadAttributeInteger('EmsRunStartedAt');
        if ($started > 0 && $now - $started >= $this->failsafeSec()) {
            if ($this->valueOf(194) === true) {
                $this->SendDebug('EMS', 'maximum duration reached, ending the hot water charge', 0);
                $this->writeDatapoint(194, 0, true);
            }
            $this->WriteAttributeInteger('EmsRunStartedAt', 0);
        }
        $this->updateOptionalRunState();
    }

    private function failsafeSec(): int
    {
        return max(1, (int)$this->ReadPropertyInteger('EmsRunMaxMinutes')) * 60;
    }

    private function maintainEmsVariable(): void
    {
        $on = $this->ReadPropertyBoolean('EmsControl');
        $this->MaintainVariable('OptionalRun', WPISM8_Text::t('Additional hot water run (energy management)'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], 990, $on);
        if ($on) {
            $this->EnableAction('OptionalRun');
            $this->updateOptionalRunState();
        }
    }

    /** Gelesener Wert = laeuft oder ist eingeplant, nicht der Wunsch des Konsumenten allein. */
    private function updateOptionalRunState(): void
    {
        if (!$this->ReadPropertyBoolean('EmsControl') || @$this->GetIDForIdent('OptionalRun') === false) {
            return;
        }
        $state = $this->valueOf(194) === true || $this->ReadAttributeInteger('EmsWishAt') > 0;
        if ((bool)$this->GetValue('OptionalRun') !== $state) {
            $this->SetValue('OptionalRun', $state);
        }
    }

    // -----------------------------------------------------------------------
    // Vertraege
    // -----------------------------------------------------------------------

    /**
     * heatpump-Vertrag 1.19 (SUITE.md Feldregister): je Waermepumpe ein Eintrag.
     * Kein Netzwerkzugriff, keine Ausnahme.
     */
    public function GetFunctions(): array
    {
        $out = [];
        $reachable = $this->connected();
        $controllable = $this->ReadPropertyBoolean('EmsControl') && $this->varID('OptionalRun') > 0;
        $runAttached = false;
        foreach ($this->presentHeatpumps() as $n) {
            $p = WPISM8_Catalog::heatpumpPoints($n);
            $withRun = $controllable && !$runAttached;
            $runAttached = $runAttached || $withRun;
            $out[] = [
                'Type'                  => 'heatpump',
                'contractType'          => 'heatpump',
                'contractVersion'       => '1.19',
                'Caption'               => $this->heatpumpCaption($n),
                // Leistungsaufnahme laut Waermepumpe (DPT_Power), kein externer Zaehler
                'PowerID'               => $this->dpVar($p['power']),
                'EnergyID'              => $this->varID('WP' . $n . '_Energy'),
                'Measured'              => false,
                'energyMeasured'        => false,
                'unit'                  => 'W',
                'reachable'             => $reachable,
                'outsideTempID'         => $this->dpVar($p['outside'] ?? 0) ?: $this->dpVar(54),
                'mainOutletTempID'      => $this->dpVar($p['flow']),
                'mainInletTempID'       => $this->dpVar($p['return']),
                'dhwTempID'             => $this->dpVar($p['dhw'] ?? 0),
                'dhwTargetTempID'       => $n === 1 ? $this->dpVar(56) : 0,
                'heatOutputPowerID'     => $this->varID('WP' . $n . '_ThermalPower'),
                'internalHeaterStateID' => $this->dpVar($p['heater']),
                'operatingModeID'       => $this->dpVar($p['state']),
                'operatingModeNormID'   => 0,
                'lastSeenAt'            => $this->ReadAttributeInteger('LastSeenAt'),
                'pollInterval'          => 0,
                'managedBy'             => '',
                'optionalRunID'         => $withRun ? $this->varID('OptionalRun') : 0,
                'optionalRunPowerID'    => 0,
                'optionalRunPowerMaxID' => 0,
                'powerLimitID'          => 0,
                'powerLimitActiveID'    => 0,
                'controllable'          => $withRun,
                'failsafeSec'           => $withRun ? $this->failsafeSec() : 0,
                'failsafeMode'          => 'maxDuration',
            ];
        }
        // Lueftung in DERSELBEN Liste (SUITE.md ventilation 1.1: ein GetFunctions je Modul,
        // Konsumenten filtern je Eintrag nach contractType).
        return array_merge($out, $this->ventilationEntries());
    }

    /**
     * ventilation-Vertrag 1.1 fuer eine Wolf CWL (Eintrag in GetFunctions). DP 164/165 bedeuten
     * je Modell etwas anderes (Excellent vs. CWL-2), deshalb keine Temperaturfelder im Vertrag.
     */
    private function ventilationEntries(): array
    {
        if (WPISM8_Catalog::groupPresent('cwl', $this->detection()) === false
            || ($this->dpVar(148) === 0 && $this->dpVar(149) === 0 && $this->dpVar(166) === 0)) {
            return [];
        }
        return [[
            'Type'                     => 'ventilation',
            'contractType'             => 'ventilation',
            'contractVersion'          => '1.1',
            'instanceID'               => $this->InstanceID,
            'Caption'                  => IPS_GetName($this->InstanceID) . ' – ' . WPISM8_Text::t('Ventilation'),
            'Measured'                 => true,
            'unit'                     => '',
            'reachable'                => $this->connected(),
            'outsideTempID'            => 0,
            'supplyTempID'             => 0,
            'extractTempID'            => 0,
            'co2ID'                    => 0,
            'heatRecoveryEfficiencyID' => 0,
            'filterRuntimeHoursID'     => 0,
            'fan1FlowID'               => $this->dpVar(166),
            'fan2FlowID'               => $this->dpVar(167),
            'faultSummaryID'           => $this->dpVar(148),
            'filterWarningID'          => $this->dpVar(192),
            'fanFlowUnit'              => 'm3/h',
            'lastSeenAt'               => $this->ReadAttributeInteger('LastSeenAt'),
            'pollInterval'             => 0,
        ]];
    }

    /** @return list<int> */
    private function presentHeatpumps(): array
    {
        $det = $this->detection();
        $list = [];
        foreach ([1, 2, 3, 4] as $n) {
            $present = WPISM8_Catalog::groupPresent('wp' . $n, $det);
            $p = WPISM8_Catalog::heatpumpPoints($n);
            if ($present === true || ($present === null && ($this->dpVar($p['power']) > 0 || $this->dpVar($p['state']) > 0))) {
                $list[] = $n;
            }
        }
        return $list;
    }

    private function heatpumpCaption(int $n): string
    {
        $type = $this->detection()[WPISM8_Catalog::typeDatapoint($n)] ?? null;
        $label = WPISM8_Text::t('Heat pump %d', $n);
        if ($type !== null && isset(WPISM8_Catalog::HG_TYPES[$type]) && $type !== 0) {
            $label .= ' (' . WPISM8_Catalog::HG_TYPES[$type] . ')';
        }
        return IPS_GetName($this->InstanceID) . ' – ' . $label;
    }

    // -----------------------------------------------------------------------
    // Formular
    // -----------------------------------------------------------------------

    public function GetConfigurationForm()
    {
        $elements = [];
        if ($this->ReadAttributeString('SeenNews') !== self::NEWS_VERSION) {
            $elements[] = [
                'type' => 'ExpansionPanel', 'name' => 'NewsPanel', 'caption' => '🆕 New in this version', 'expanded' => true,
                'items' => [
                    ['type' => 'Label', 'caption' => 'New: setup assistant in four steps (from Symcon 9.1), button in the panel "Connection".'],
                    ['type' => 'Label', 'caption' => 'New module: Wolf ISM8i/ISM8e connected locally. Heat pumps (e.g. BWL-1S, CHA, FHA) provide the NRG-Stack heat pump contract; boilers, mixer circuits, solar and CWL ventilation appear as variables.'],
                    ['type' => 'Label', 'caption' => 'Not yet tested on a real ISM8. Please report errors with the debug output in the forum.'],
                    ['type' => 'Button', 'caption' => 'Got it, hide', 'onClick' => 'WPISM8_AckNews($id);'],
                ],
            ];
        }
        $elements[] = [
            'type' => 'ExpansionPanel', 'caption' => WPISM8_Text::t('📖 Documentation & help (version %s)', self::VERSION),
            'items' => [
                ['type' => 'Label', 'caption' => 'The Wolf ISM8 connects to Symcon by itself. This instance waits on the port below (Server Socket). A Wolf BM-2 control unit is required; the devices on the eBus are detected automatically.'],
                ['type' => 'Label', 'caption' => 'Set up: open the web page of the ISM8 → Network → enter the Symcon address as "target server IP" and the port below as "target server port" → save → restart the ISM8 (power off/on).'],
                ['type' => 'Label', 'caption' => 'Devices added to the eBus later are only detected after a restart of the ISM8.'],
                ['type' => 'Label', 'caption' => 'Values are sent by the ISM8 on change and completely every 30 minutes; after a restart it can take up to 2 minutes until all values are present.'],
            ],
        ];
        $elements[] = [
            'type' => 'ExpansionPanel', 'caption' => '🔌 Connection', 'expanded' => true,
            'items' => array_merge($this->wizardButtons(), [
                ['type' => 'NumberSpinner', 'name' => 'Port', 'caption' => 'Port (target server port in the ISM8)', 'minimum' => 1, 'maximum' => 65535],
                ['type' => 'Label', 'name' => 'ConnectionInfo', 'caption' => $this->connectionInfo()],
                ['type' => 'Label', 'name' => 'DeviceInfo', 'caption' => $this->deviceInfo()],
                ['type' => 'Button', 'caption' => '🔄 Request all values again', 'onClick' => 'echo WPISM8_RequestAllValues($id);'],
            ]),
        ];
        $gasPresent = $this->gasHeatGeneratorPresent();
        $elements[] = [
            'type' => 'ExpansionPanel', 'caption' => '✏️ Writing',
            'items' => [
                ['type' => 'CheckBox', 'name' => 'WriteEnabled', 'caption' => 'Allow writing to the ISM8 (hot water setpoint, program selection, setpoint correction, ventilation)'],
                ['type' => 'NumberSpinner', 'name' => 'WriteMinGapSec', 'caption' => 'Minimum interval per value', 'suffix' => 's', 'minimum' => 30, 'maximum' => 3600],
                ['type' => 'PopupButton', 'caption' => 'Why is writing switched off by default?', 'width' => '470px', 'popup' => [
                    'caption' => 'Why is writing switched off by default?',
                    'items' => [
                        ['type' => 'Label', 'caption' => 'The BM-2 stores setpoints and program selection in its permanent memory, which only tolerates a limited number of write cycles. The module therefore only sends a value when it changes, at most once per minimum interval, and never cyclically.'],
                    ],
                ]],
            ],
        ];
        $emsItems = [
            ['type' => 'CheckBox', 'name' => 'EmsControl', 'caption' => 'Energy management may start a one-time hot water charge (e.g. with PV surplus)'],
            ['type' => 'NumberSpinner', 'name' => 'EmsRunMaxMinutes', 'caption' => 'End a charge started by the energy management after at most', 'suffix' => 'min', 'minimum' => 10, 'maximum' => 480],
            ['type' => 'NumberSpinner', 'name' => 'EmsRunMinGapMinutes', 'caption' => 'Minimum interval between two starts', 'suffix' => 'min', 'minimum' => 30, 'maximum' => 1440],
            ['type' => 'NumberSpinner', 'name' => 'EmsWishMinutes', 'caption' => 'Keep a request that cannot start yet for', 'suffix' => 'min', 'minimum' => 5, 'maximum' => 480],
            ['type' => 'Label', 'caption' => 'Only release this if the hot water is heated by the heat pump. With a gas or oil boiler in the system the charge may be done by the boiler.'],
        ];
        if ($gasPresent) {
            $emsItems[] = ['type' => 'Label', 'caption' => '⚠️ A gas or oil boiler was detected on this ISM8. Check which device heats the hot water before releasing.'];
        }
        $elements[] = ['type' => 'ExpansionPanel', 'caption' => '⚡ Energy management', 'items' => $emsItems];
        $elements = array_merge($elements, $this->wizardElements());
        return (string)json_encode(['elements' => $elements, 'actions' => []]);
    }

    public function AckNews(): void
    {
        $this->WriteAttributeString('SeenNews', self::NEWS_VERSION);
        $this->UpdateFormField('NewsPanel', 'visible', false);
    }

    /** Knopf "Alle Werte neu anfordern" (8.5) */
    public function RequestAllValues(): string
    {
        if (!$this->connected()) {
            return WPISM8_Text::t('❌ No connection to the ISM8 yet.');
        }
        return $this->send(WPISM8_Protocol::buildRequestAll())
            ? WPISM8_Text::t('✅ Request sent. The ISM8 now sends all values (can take up to 2 minutes).')
            : WPISM8_Text::t('❌ Sending to the ISM8 failed.');
    }

    private function connectionInfo(): string
    {
        $port = (int)$this->ReadPropertyInteger('Port');
        $target = WPISM8_Text::t('Enter in the ISM8: target server IP %s, target server port %d.', implode(' / ', $this->symconAddresses()), $port);
        $parent = (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0);
        if ($parent === 0) {
            return WPISM8_Text::t('❌ No Server Socket connected.') . ' ' . $target;
        }
        $ip = $this->ReadAttributeString('ClientIP');
        $seen = $this->ReadAttributeInteger('LastSeenAt');
        if ($ip === '' && $seen === 0) {
            return WPISM8_Text::t('⚠️ No connection yet.') . ' ' . $target;
        }
        if (!$this->connected()) {
            return WPISM8_Text::t('❌ Connection lost (last data %s).', $seen > 0 ? date('d.m.Y H:i', $seen) : '–') . ' ' . $target;
        }
        return WPISM8_Text::t('✅ Connected with ISM8 %s, last data %s.', $ip, date('H:i:s', $seen));
    }

    private function deviceInfo(): string
    {
        $det = $this->detection();
        if ($det === []) {
            return WPISM8_Text::t('Detected devices: not reported yet (requires ISM8 firmware 1.70 or newer).');
        }
        $names = [];
        foreach ([1, 2, 3, 4] as $n) {
            $type = $det[WPISM8_Catalog::typeDatapoint($n)] ?? null;
            if ($type !== null && $type !== 0) {
                $names[] = WPISM8_Text::t('Heat generator %d', $n) . ': ' . (WPISM8_Catalog::HG_TYPES[$type] ?? ('#' . $type));
            } elseif ($type === null && WPISM8_Catalog::groupPresent('hg' . $n, $det) === true) {
                $names[] = WPISM8_Text::t('Heat generator %d', $n);
            }
        }
        foreach (['mk1', 'mk2', 'mk3', 'mm1', 'mm2', 'mm3', 'solar', 'cwl'] as $g) {
            if (WPISM8_Catalog::groupPresent($g, $det) === true) {
                $names[] = WPISM8_Text::t(WPISM8_Catalog::groupLabel($g));
            }
        }
        return WPISM8_Text::t('Detected devices: %s', $names === [] ? '–' : implode(', ', $names));
    }

    /** IPv4-Adressen dieses Symcon-Servers (fuer die Eingabe im ISM8). */
    private function symconAddresses(): array
    {
        $out = [];
        if (function_exists('Sys_GetNetworkInfo')) {
            try {
                foreach ((array)@Sys_GetNetworkInfo() as $adapter) {
                    $ip = (string)($adapter['IP'] ?? '');
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && strpos($ip, '127.') !== 0 && $ip !== '0.0.0.0') {
                        $out[] = $ip;
                    }
                }
            } catch (\Throwable $e) {
                // nur Anzeige
            }
        }
        $out = array_values(array_unique($out));
        return $out === [] ? [WPISM8_Text::t('(address of this Symcon server)')] : $out;
    }

    private function gasHeatGeneratorPresent(): bool
    {
        $det = $this->detection();
        foreach ([1, 2, 3, 4] as $n) {
            if (WPISM8_Catalog::groupPresent('gas' . $n, $det) === true
                && isset($det[WPISM8_Catalog::typeDatapoint($n)])) {
                return true;
            }
        }
        return false;
    }

    // -----------------------------------------------------------------------
    // Hilfen
    // -----------------------------------------------------------------------

    private function send(string $bytes): bool
    {
        $ip = $this->ReadAttributeString('ClientIP');
        $port = $this->ReadAttributeInteger('ClientPort');
        if ($ip === '' || !$this->HasActiveParent()) {
            return false;
        }
        $this->SendDebug('TX', bin2hex($bytes), 0);
        try {
            $this->SendDataToParent((string)json_encode([
                'DataID'     => self::TX_DATA_ID,
                'Buffer'     => mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1'),
                'ClientIP'   => $ip,
                'ClientPort' => $port,
                'Type'       => 0,
            ]));
        } catch (\Throwable $e) {
            $this->SendDebug('TX', 'failed: ' . $e->getMessage(), 0);
            return false;
        }
        return true;
    }

    /** Uhr; der Pruefstand stellt sie ueber $GLOBALS['ips']['now'] (Testnaht wie WPHubs Client-Fabriken). */
    private function now(): int
    {
        return isset($GLOBALS['ips']['now']) ? (int)$GLOBALS['ips']['now'] : time();
    }

    private function setClient(string $ip, int $port): void
    {
        $this->WriteAttributeString('ClientIP', $ip);
        $this->WriteAttributeInteger('ClientPort', $port);
    }

    private function connected(): bool
    {
        return $this->ReadAttributeString('ClientIP') !== ''
            && $this->now() - $this->ReadAttributeInteger('LastSeenAt') <= self::STALE_SEC;
    }

    /** @return array<int,int> */
    private function detection(): array
    {
        $det = json_decode($this->ReadAttributeString('Detection'), true);
        $out = [];
        foreach (is_array($det) ? $det : [] as $k => $v) {
            $out[(int)$k] = (int)$v;
        }
        return $out;
    }

    private function decode(string $kind, string $raw)
    {
        switch ($kind) {
            case WPISM8_Catalog::K_BOOL:
                $v = WPISM8_Protocol::decodeUnsigned($raw);
                return $v === null ? null : (($v & 1) === 1);
            case WPISM8_Catalog::K_SCALING:
                return WPISM8_Protocol::decodeScaling($raw);
            case WPISM8_Catalog::K_TEMP:
            case WPISM8_Catalog::K_TEMPD:
            case WPISM8_Catalog::K_FLOW_LH:
                return WPISM8_Protocol::decodeFloat16($raw);
            case WPISM8_Catalog::K_PRES:
                $v = WPISM8_Protocol::decodeFloat16($raw);
                return $v === null ? null : round($v / 100000, 3); // Pa -> bar
            case WPISM8_Catalog::K_POWER:
                $v = WPISM8_Protocol::decodeFloat16($raw);
                return $v === null ? null : round($v * 1000, 0); // kW -> W
            case WPISM8_Catalog::K_TIME:
                return WPISM8_Protocol::decodeTimeOfDay($raw);
            case WPISM8_Catalog::K_DATE:
                return WPISM8_Protocol::decodeDate($raw);
            case WPISM8_Catalog::K_FLOW_M3H:
                $v = WPISM8_Protocol::decodeSigned32($raw);
                return $v === null ? null : round($v * 0.0001, 1);
            case WPISM8_Catalog::K_ENERGY_WH:
                $v = WPISM8_Protocol::decodeSigned32($raw);
                return $v === null ? null : $v / 1000.0; // Wh -> kWh
            case WPISM8_Catalog::K_ENERGY_KWH:
                $v = WPISM8_Protocol::decodeSigned32($raw);
                return $v === null ? null : (float)$v;
            default: // u8, u16, Enums
                return WPISM8_Protocol::decodeUnsigned($raw);
        }
    }

    private function ident(int $dp): string
    {
        return 'DP' . $dp;
    }

    private function varName(string $group, string $name): string
    {
        return WPISM8_Text::t(WPISM8_Catalog::groupLabel($group)) . ': ' . WPISM8_Text::t($name);
    }

    private function ensureVariable(int $dp, array $entry): void
    {
        $ident = $this->ident($dp);
        if (@$this->GetIDForIdent($ident) !== false) {
            return;
        }
        $types = [
            WPISM8_Catalog::K_BOOL => VARIABLETYPE_BOOLEAN, WPISM8_Catalog::K_U8 => VARIABLETYPE_INTEGER,
            WPISM8_Catalog::K_U16 => VARIABLETYPE_INTEGER, WPISM8_Catalog::K_TIME => VARIABLETYPE_STRING,
            WPISM8_Catalog::K_DATE => VARIABLETYPE_STRING, WPISM8_Catalog::K_HVACMODE => VARIABLETYPE_INTEGER,
            WPISM8_Catalog::K_DHWMODE => VARIABLETYPE_INTEGER, WPISM8_Catalog::K_CWLMODE => VARIABLETYPE_INTEGER,
            WPISM8_Catalog::K_CONTRMODE => VARIABLETYPE_INTEGER, WPISM8_Catalog::K_HGTYPE => VARIABLETYPE_INTEGER,
        ];
        $type = $types[$entry['kind']] ?? VARIABLETYPE_FLOAT;
        $this->MaintainVariable($ident, $this->varName($entry['group'], $entry['name']), $type, $this->presentationFor($entry['kind'], WPISM8_Catalog::writeRule($dp), $entry['name'] === 'Fault'), $dp, true);
        if (WPISM8_Catalog::writeRule($dp) !== null) {
            $this->EnableAction($ident);
        }
    }

    /** Standarddarstellung beim Anlegen (Store-Punkt 28: nie eine benutzerdefinierte). */
    private function presentationFor(string $kind, ?array $rule, bool $isFault = false): array
    {
        $value = function (string $suffix, int $digits): array {
            return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => $suffix, 'DIGITS' => $digits];
        };
        switch ($kind) {
            case WPISM8_Catalog::K_BOOL:
                if ($rule !== null) {
                    return ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH];
                }
                $on = $isFault ? 'Fault' : 'On';
                $off = $isFault ? 'OK' : 'Off';
                return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'OPTIONS' => (string)json_encode([
                    ['Value' => true, 'Caption' => WPISM8_Text::t($on), 'IconActive' => false, 'IconValue' => '', 'ColorActive' => false, 'ColorValue' => -1],
                    ['Value' => false, 'Caption' => WPISM8_Text::t($off), 'IconActive' => false, 'IconValue' => '', 'ColorActive' => false, 'ColorValue' => -1],
                ])];
            case WPISM8_Catalog::K_TEMP:
            case WPISM8_Catalog::K_TEMPD:
                $suffix = $kind === WPISM8_Catalog::K_TEMP ? ' °C' : ' K';
                if ($rule !== null) {
                    return ['PRESENTATION' => VARIABLE_PRESENTATION_SLIDER, 'MIN' => (float)$rule['min'], 'MAX' => (float)$rule['max'],
                        'STEP_SIZE' => (float)$rule['step'], 'SUFFIX' => $suffix, 'DIGITS' => 1];
                }
                return $value($suffix, 1);
            case WPISM8_Catalog::K_SCALING:
                return $value(' %', 0);
            case WPISM8_Catalog::K_PRES:
                return $value(' bar', 2);
            case WPISM8_Catalog::K_POWER:
                return $value(' W', 0);
            case WPISM8_Catalog::K_FLOW_LH:
                return $value(' l/h', 1);
            case WPISM8_Catalog::K_FLOW_M3H:
                return $value(' m³/h', 1);
            case WPISM8_Catalog::K_ENERGY_WH:
            case WPISM8_Catalog::K_ENERGY_KWH:
                return $value(' kWh', 2);
            case WPISM8_Catalog::K_HVACMODE:
                return $this->enumPresentation(WPISM8_Catalog::HVACMODE_TEXT, $rule);
            case WPISM8_Catalog::K_DHWMODE:
                return $this->enumPresentation(WPISM8_Catalog::DHWMODE_TEXT, $rule);
            case WPISM8_Catalog::K_CWLMODE:
                return $this->enumPresentation(WPISM8_Catalog::CWLMODE_TEXT, $rule);
            case WPISM8_Catalog::K_CONTRMODE:
                return $this->enumPresentation(WPISM8_Catalog::CONTRMODE_TEXT, null);
            case WPISM8_Catalog::K_HGTYPE:
                // Geraetenamen bleiben unuebersetzt, nur "kein Heizgeraet" wird uebersetzt.
                $types = WPISM8_Catalog::HG_TYPES;
                $types[0] = WPISM8_Text::t($types[0]);
                return $this->enumPresentation($types, null, false);
            default:
                return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION];
        }
    }

    /** Schreibbar: Auswahl (ENUMERATION, nur die nach 8.8 erlaubten Werte). Nur lesend: Intervalle (Store-Punkt 22). */
    private function enumPresentation(array $texts, ?array $rule, bool $translate = true): array
    {
        if ($rule !== null) {
            $options = [];
            foreach ($texts as $v => $text) {
                if (in_array($v, $rule['values'], true)) {
                    $options[] = ['Value' => $v, 'Caption' => WPISM8_Text::t($text), 'IconActive' => false, 'IconValue' => '', 'Color' => -1];
                }
            }
            return ['PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION, 'OPTIONS' => (string)json_encode($options)];
        }
        $intervals = [];
        foreach ($texts as $v => $text) {
            $intervals[] = ['IntervalMinValue' => $v, 'IntervalMaxValue' => $v, 'ConstantActive' => true,
                'ConstantValue' => $translate ? WPISM8_Text::t($text) : $text, 'ConversionFactor' => 1, 'PrefixActive' => false,
                'SuffixActive' => false, 'DigitsActive' => false, 'IconActive' => false, 'IconValue' => '',
                'ColorActive' => false, 'ColorValue' => -1];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'INTERVALS_ACTIVE' => true, 'INTERVALS' => (string)json_encode($intervals)];
    }

    private function varID(string $ident): int
    {
        $id = @$this->GetIDForIdent($ident);
        return $id === false ? 0 : (int)$id;
    }

    private function dpVar(int $dp): int
    {
        return $dp > 0 ? $this->varID($this->ident($dp)) : 0;
    }

    /** aktueller Wert eines Datenpunkts oder null, solange keine Variable existiert */
    private function valueOf(int $dp)
    {
        return $this->dpVar($dp) > 0 ? $this->GetValue($this->ident($dp)) : null;
    }
}
