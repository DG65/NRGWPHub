<?php

// Pruefstand fuer WPHub (Muster: MeterHub/.tools/test-virtual.php).
// Bildet so viel IP-Symcon nach, dass Modul-Lebenszyklus, Variablenpflege
// und der EMS-Vertrag WIRKLICH ausgefuehrt werden -- php -l allein reicht
// nachweislich nicht (siehe MeterHub-Historie). Kein Netzzugriff: der
// Cloud-Client wird durch eine Attrappe ersetzt.
//
// Aufruf:  php .tools/test-module.php     (0 = alle Pruefungen bestanden)

error_reporting(E_ALL & ~E_DEPRECATED);

$failures = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) {
        echo "  ✅ $name\n";
    } else {
        echo "  ❌ $name" . ($detail !== '' ? " — $detail" : '') . "\n";
        $failures++;
    }
}

// ---------------------------------------------------------------------------
// Mini-IPS: nur was WPHub wirklich benutzt.
// ---------------------------------------------------------------------------

const VARIABLETYPE_BOOLEAN = 0;
const VARIABLETYPE_INTEGER = 1;
const VARIABLETYPE_FLOAT   = 2;
const VARIABLETYPE_STRING  = 3;
const KL_WARNING = 10205;
const KL_NOTIFY  = 10204;

$GLOBALS['ips'] = [
    'profiles'   => [],
    'variables'  => [],   // ident => ['name','type','profile','value','id']
    'nextVarId'  => 10000,
    'properties' => [],
    'log'        => [],
    'debug'      => [],
    // deutsche Tabelle wie Symcon sie aus WPHub/locale.json liest (Standard im Pruefstand)
    'locale'     => json_decode((string)file_get_contents(__DIR__ . '/../WPHub/locale.json'), true)['translations']['de'],
];

function IPS_VariableProfileExists(string $name): bool
{
    return isset($GLOBALS['ips']['profiles'][$name]);
}
function IPS_CreateVariableProfile(string $name, int $type): void
{
    $GLOBALS['ips']['profiles'][$name] = ['type' => $type, 'suffix' => '', 'digits' => 0];
}
function IPS_SetVariableProfileText(string $name, string $prefix, string $suffix): void
{
    $GLOBALS['ips']['profiles'][$name]['suffix'] = $suffix;
}
function IPS_SetVariableProfileDigits(string $name, int $digits): void
{
    $GLOBALS['ips']['profiles'][$name]['digits'] = $digits;
}
function IPS_SetVariableProfileValues(string $name, float $min, float $max, float $step): void
{
    $GLOBALS['ips']['profiles'][$name]['min'] = $min;
    $GLOBALS['ips']['profiles'][$name]['max'] = $max;
    $GLOBALS['ips']['profiles'][$name]['step'] = $step;
}
function IPS_SetVariableProfileAssociation(string $name, float $value, string $valueText, string $valueIcon, int $valueColor): void
{
    $GLOBALS['ips']['profiles'][$name]['associations'][] = $value;
    $GLOBALS['ips']['profiles'][$name]['assocTexts'][(string)$value] = $valueText;
}
function IPS_SetProperty(int $id, string $name, $value): void
{
    $GLOBALS['ips']['properties'][$name] = $value;
}
// Fuer externe SelectVariable-Verknuepfungen (z.B. Ext_PowerVariable): Tests
// tragen simulierte fremde Variablen-IDs hier ein.
function IPS_VariableExists(int $id): bool
{
    if (in_array($id, $GLOBALS['ips']['externalVariables'] ?? [], true)) {
        return true;
    }
    foreach ($GLOBALS['ips']['variables'] as $v) {
        if (($v['id'] ?? null) === $id) {
            return true;
        }
    }
    return false;
}
// Archiv-Control-Instanz + Archivierungsstatus je Variablen-ID. Echte
// IPS-Signatur: beide Funktionen brauchen die Archiv-Instanz-ID als
// ERSTEN Parameter (Vorfall 17.08.2026 -- der Stub hatte urspruenglich
// dieselbe falsche 1-Parameter-Annahme wie der Modulcode und haette den
// Fehler dadurch nie aufgedeckt).
const TEST_ARCHIVE_INSTANCE_ID = 55555;
const TEST_METERHUB_MODULE_GUID = '{BAB8E05C-9150-43B9-9F2B-E5215FA54F0A}';
const TEST_HEISHAMON_MODULE_GUID = '{1919151A-3C0F-4C09-B906-291638EC1469}';
function IPS_GetInstanceListByModuleID(string $moduleID): array
{
    if (!empty($GLOBALS['ips']['noArchive'])) {
        return [];
    }
    if ($moduleID === '{43192F0B-135B-4CE7-A0A7-1475603F3060}') {
        return [TEST_ARCHIVE_INSTANCE_ID];
    }
    if ($moduleID === TEST_METERHUB_MODULE_GUID) {
        return $GLOBALS['ips']['meterHubInstances'] ?? [];
    }
    if ($moduleID === TEST_HEISHAMON_MODULE_GUID) {
        return $GLOBALS['ips']['heishaMonInstances'] ?? [];
    }
    return [];
}
// Attrappe fuer den MeterHub-Vertrag (siehe MeterHub/module.php, MHUB_GetFunctions).
// Tests befuellen $GLOBALS['ips']['meterHubFunctions'][$instanceID] mit der
// JSON-Rueckgabe, die eine echte MeterHub-Instanz liefern wuerde.
function MHUB_GetFunctions(int $id): string
{
    return $GLOBALS['ips']['meterHubFunctions'][$id] ?? json_encode(['assignments' => []]);
}
// Fuer den HeishaMon-Koexistenz-Hinweis: Tests befuellen
// $GLOBALS['ips']['heishaMonInstanceStatus'][$instanceID] mit dem
// InstanceStatus, den eine echte HeishaMon-Instanz haette (102 = aktiv).
function IPS_GetInstance(int $id): array
{
    return ['InstanceStatus' => $GLOBALS['ips']['heishaMonInstanceStatus'][$id] ?? 104];
}
function AC_GetLoggingStatus(int $archiveID, int $variableID): bool
{
    if ($archiveID !== TEST_ARCHIVE_INSTANCE_ID) {
        throw new ArgumentCountError('Unerwartete Archiv-Instanz-ID im Test');
    }
    return $GLOBALS['ips']['archived'][$variableID] ?? false;
}
function AC_SetLoggingStatus(int $archiveID, int $variableID, bool $active): bool
{
    if ($archiveID !== TEST_ARCHIVE_INSTANCE_ID) {
        throw new ArgumentCountError('Unerwartete Archiv-Instanz-ID im Test');
    }
    $GLOBALS['ips']['archived'][$variableID] = $active;
    return true;
}
const OBJECTTYPE_VARIABLE = 2;
function IPS_GetChildrenIDs(int $id): array
{
    return array_map(fn ($v) => $v['id'], array_values($GLOBALS['ips']['variables']));
}
function IPS_GetObject(int $id): array
{
    return ['ObjectType' => OBJECTTYPE_VARIABLE];
}
function IPS_GetVariable(int $id): array
{
    foreach ($GLOBALS['ips']['variables'] as $v) {
        if ($v['id'] === $id) {
            return ['VariableType' => $v['type']];
        }
    }
    return ['VariableType' => -1];
}
function IPS_ApplyChanges(int $id): void
{
    $GLOBALS['ips']['applied'] = true;
}
function GetValue(int $id)
{
    foreach ($GLOBALS['ips']['variables'] as $v) {
        if ($v['id'] === $id) {
            return $v['value'];
        }
    }
    return null;
}

class IPSModule
{
    public $InstanceID = 12345;
    protected $attributes = [];
    protected $timers = [];
    public $status = 0;

    public function __construct($InstanceID = 12345)
    {
    }
    // Symcons Translate(): liest die locale.json des Moduls; hier die deutsche Tabelle (Standard im Pruefstand)
    // oder nichts (Englisch, $GLOBALS['ips']['locale'] = []). Zaehlt die Aufrufe: jeder echte Aufruf
    // kostet in Symcon ein Einlesen der locale.json (SUITE.md Stolperstein 24).
    protected function Translate(string $text): string
    {
        $GLOBALS['ips']['translateCalls'] = ($GLOBALS['ips']['translateCalls'] ?? 0) + 1;
        return ($GLOBALS['ips']['locale'] ?? [])[$text] ?? $text;
    }
    public function Create()
    {
    }
    public function ApplyChanges()
    {
    }
    protected function RegisterPropertyBoolean(string $name, bool $default): void
    {
        if (!isset($GLOBALS['ips']['properties'][$name])) {
            $GLOBALS['ips']['properties'][$name] = $default;
        }
    }
    protected function RegisterPropertyInteger(string $name, int $default): void
    {
        if (!isset($GLOBALS['ips']['properties'][$name])) {
            $GLOBALS['ips']['properties'][$name] = $default;
        }
    }
    protected function RegisterPropertyString(string $name, string $default): void
    {
        if (!isset($GLOBALS['ips']['properties'][$name])) {
            $GLOBALS['ips']['properties'][$name] = $default;
        }
    }
    protected function RegisterAttributeString(string $name, string $default): void
    {
        if (!isset($this->attributes[$name])) {
            $this->attributes[$name] = $default;
        }
    }
    protected function RegisterAttributeInteger(string $name, int $default): void
    {
        if (!isset($this->attributes[$name])) {
            $this->attributes[$name] = $default;
        }
    }
    protected function ReadAttributeInteger(string $name): int
    {
        return (int)($this->attributes[$name] ?? 0);
    }
    protected function WriteAttributeInteger(string $name, int $value): void
    {
        $this->attributes[$name] = $value;
    }
    protected function RegisterAttributeBoolean(string $name, bool $default): void
    {
        if (!isset($this->attributes[$name])) {
            $this->attributes[$name] = $default;
        }
    }
    protected function ReadAttributeBoolean(string $name): bool
    {
        return (bool)($this->attributes[$name] ?? false);
    }
    protected function WriteAttributeBoolean(string $name, bool $value): void
    {
        $this->attributes[$name] = $value;
    }
    protected function RegisterTimer(string $ident, int $interval, string $script): void
    {
        $this->timers[$ident] = $interval;
    }
    protected function SetTimerInterval(string $ident, int $interval): void
    {
        $this->timers[$ident] = $interval;
    }
    public function GetTimerInterval(string $ident): int
    {
        return $this->timers[$ident] ?? -1;
    }
    protected function ReadPropertyBoolean(string $name): bool
    {
        return (bool)$GLOBALS['ips']['properties'][$name];
    }
    protected function ReadPropertyInteger(string $name): int
    {
        return (int)$GLOBALS['ips']['properties'][$name];
    }
    protected function ReadPropertyString(string $name): string
    {
        return (string)$GLOBALS['ips']['properties'][$name];
    }
    protected function ReadAttributeString(string $name): string
    {
        return (string)($this->attributes[$name] ?? '');
    }
    protected function WriteAttributeString(string $name, string $value): void
    {
        $this->attributes[$name] = $value;
    }
    protected function SetStatus(int $status): void
    {
        $this->status = $status;
    }
    protected function GetStatus(): int
    {
        return $this->status;
    }
    protected function SendDebug(string $topic, string $text, int $format): void
    {
        $GLOBALS['ips']['debug'][] = ['topic' => $topic, 'text' => $text];
    }
    protected function LogMessage(string $text, int $type): void
    {
        $GLOBALS['ips']['log'][] = $text;
    }
    protected function UpdateFormField(string $field, string $key, $value): void
    {
        $GLOBALS['ips']['formUpdatesAfterApply'] = ($GLOBALS['ips']['formUpdatesAfterApply'] ?? 0) + (($GLOBALS['ips']['applied'] ?? false) ? 1 : 0);
        $GLOBALS['ips']['formFieldUpdates'][$field][$key] = $value;
    }
    protected function MaintainVariable(string $ident, string $name, int $type, string $profile, int $pos, bool $keep): void
    {
        if (!$keep) {
            unset($GLOBALS['ips']['variables'][$ident]);
            return;
        }
        if (!isset($GLOBALS['ips']['variables'][$ident])) {
            $GLOBALS['ips']['variables'][$ident] = [
                'name'    => $name,
                'type'    => $type,
                'profile' => $profile,
                'value'   => null,
                'id'      => $GLOBALS['ips']['nextVarId']++,
            ];
        } else {
            // wie Symcon: Name und Position bleiben, das Modulprofil wird nachgezogen
            $GLOBALS['ips']['variables'][$ident]['profile'] = $profile;
        }
    }
    protected function SetValue(string $ident, $value): void
    {
        if (isset($GLOBALS['ips']['variables'][$ident])) {
            $GLOBALS['ips']['variables'][$ident]['value'] = $value;
        }
    }
    protected function EnableAction(string $ident): void
    {
        if (isset($GLOBALS['ips']['variables'][$ident])) {
            $GLOBALS['ips']['variables'][$ident]['actionEnabled'] = true;
        }
    }
    protected function DisableAction(string $ident): void
    {
        if (isset($GLOBALS['ips']['variables'][$ident])) {
            $GLOBALS['ips']['variables'][$ident]['actionEnabled'] = false;
        }
    }
    protected function GetIDForIdent(string $ident)
    {
        if (!isset($GLOBALS['ips']['variables'][$ident])) {
            trigger_error("Ident $ident not found", E_USER_WARNING);
            return false;
        }
        return $GLOBALS['ips']['variables'][$ident]['id'];
    }
}

require __DIR__ . '/../WPHub/module.php';

// Cloud-Client-Attrappe: liefert eine Gruppe mit einem Klimageraet (wird
// uebersprungen) und einer Aquarea-Waermepumpe mit Zone + Speicher.
class FakeCC extends WPHUB_ComfortCloudClient
{
    public $groupsResult;
    public $statusResult;
    public $consumptionResult;
    public $rejectFirstGroups = false;       // erste getGroups-Antwort: 4106
    public $agreementRejectFirstGroups = false; // erste getGroups-Antwort: 4103
    public $refreshedVersion = null;    // was refreshAppVersion liefern soll
    public $groupCalls = 0;
    private $fakeRejected = false;
    private $fakeAgreementReq = false;

    public function getGroups(array $bundle): ?array
    {
        $this->groupCalls++;
        if ($this->rejectFirstGroups) {
            $this->rejectFirstGroups = false;
            $this->fakeRejected = true;
            return null;
        }
        if ($this->agreementRejectFirstGroups) {
            $this->agreementRejectFirstGroups = false;
            $this->fakeAgreementReq = true;
            return null;
        }
        $this->fakeRejected = false;
        $this->fakeAgreementReq = false;
        return $this->groupsResult;
    }
    public function agreementRequired(): bool
    {
        return $this->fakeAgreementReq;
    }
    public function versionRejected(): bool
    {
        return $this->fakeRejected;
    }
    public function refreshAppVersion(): ?string
    {
        return $this->refreshedVersion;
    }

    public $documentsByType = [];    // typeId => Liste [['type'=>int,'version'=>str]] | null
    public $documentsAllNull = false; // erzwingt null fuer jeden Typ
    public $putResult = true;        // was putAgreementStatus liefert
    public $putCalls = [];           // aufgezeichnete PUT-Listen

    public $reauthCalls = 0;         // wie oft nach dem PUT neu angemeldet wurde

    public function getAgreementDocuments(array $bundle, ?int $typeId = null): ?array
    {
        if ($this->documentsAllNull) {
            return null;
        }
        return array_key_exists($typeId, $this->documentsByType) ? $this->documentsByType[$typeId] : [];
    }
    public function putAgreementStatus(array $bundle, array $items): bool
    {
        $this->putCalls[] = $items;
        return $this->putResult;
    }
    // Frische Sitzung nach dem PUT -- im Test ohne Netz nachgebildet.
    public function refresh(array $bundle): ?array
    {
        $this->reauthCalls++;
        return $bundle;
    }
    public function accLogin(array &$bundle): bool
    {
        return true;
    }
    public function getDeviceStatus(array $bundle, string $guid): ?array
    {
        return $this->statusResult;
    }
    public function getDeviceConsumptionToday(array $bundle, string $guid): ?array
    {
        return $this->consumptionResult;
    }

    // Steuerung: erfolgreiche/fehlgeschlagene Antwort per Attrappe steuerbar,
    // jeder Aufruf wird mit seinen Parametern aufgezeichnet.
    public $controlResult = true;
    public $controlCalls = [];

    public function setQuietMode(array $bundle, string $guid, int $mode): bool
    {
        $this->controlCalls[] = ['setQuietMode', $guid, $mode];
        return $this->controlResult;
    }
    public function setPowerfulTime(array $bundle, string $guid, int $mode): bool
    {
        $this->controlCalls[] = ['setPowerfulTime', $guid, $mode];
        return $this->controlResult;
    }
    public function setForceDHW(array $bundle, string $guid, bool $on): bool
    {
        $this->controlCalls[] = ['setForceDHW', $guid, $on];
        return $this->controlResult;
    }
    public function setForceHeater(array $bundle, string $guid, bool $on): bool
    {
        $this->controlCalls[] = ['setForceHeater', $guid, $on];
        return $this->controlResult;
    }
    public function setHolidayTimer(array $bundle, string $guid, bool $on): bool
    {
        $this->controlCalls[] = ['setHolidayTimer', $guid, $on];
        return $this->controlResult;
    }
    public function setTankTemperature(array $bundle, string $guid, float $temperature): bool
    {
        $this->controlCalls[] = ['setTankTemperature', $guid, $temperature];
        return $this->controlResult;
    }
    public function setZoneTemperature(array $bundle, string $guid, int $zoneId, float $temperature, string $key): bool
    {
        $this->controlCalls[] = ['setZoneTemperature', $guid, $zoneId, $temperature, $key];
        return $this->controlResult;
    }
    public function getLastError(): string
    {
        return 'Attrappen-Fehler';
    }
}

// Vaillant-Cloud-Client-Attrappe (Block 6) -- liefert eine konfigurierbare
// Anlagenliste + rohe System-JSONs, ohne echten Netzzugriff.
class FakeVaillant extends WPHUB_VaillantClient
{
    public $homesResult = [];              // [['systemId'=>str,'homeName'=>str], ...]
    public $controlIdentifiers = [];       // systemId => 'tli'|'vrc700'|...
    public $systemsById = [];              // systemId => rohes System-Array | null
    public $homesCalls = 0;

    public function getHomes(array $bundle): ?array
    {
        $this->homesCalls++;
        return $this->homesResult;
    }
    public array $controlIdentifierCalls = [];
    public function getControlIdentifier(array $bundle, string $systemId): string
    {
        $this->controlIdentifierCalls[] = $systemId;
        return $this->controlIdentifiers[$systemId] ?? 'tli';
    }
    public function getSystem(array $bundle, string $systemId): ?array
    {
        return $this->systemsById[$systemId] ?? null;
    }
    public array $systemsVrc700ById = [];  // systemId => rohes vrc700-System-Array | null
    public array $vrc700Calls = [];
    public function getSystemVrc700(array $bundle, string $systemId): ?array
    {
        $this->vrc700Calls[] = $systemId;
        return $this->systemsVrc700ById[$systemId] ?? null;
    }
    public function getLastError(): string
    {
        return 'Vaillant-Attrappen-Fehler';
    }
    public $refreshResult = null; // null oder array -- fester Rueckgabewert fuer refresh()
    public int $refreshCalls = 0;
    public function refresh(array $bundle): ?array
    {
        $this->refreshCalls++;
        return $this->refreshResult;
    }
    public $loginResult = null; // null oder array -- fester Rueckgabewert fuer login()
    public function login(string $email, string $password): ?array
    {
        return $this->loginResult;
    }
    public array $emfById = [];   // systemId => rohes EMF-Array | null
    public array $emfCalls = [];
    public ?int $quotaOnFailure = null; // wie failApi() bei HTTP 403: setzt quotaRetryAfterSeconds, wenn ein Abruf null liefert
    public function getCurrentSystemEmf(array $bundle, string $systemId): ?array
    {
        $this->emfCalls[] = $systemId;
        $r = $this->emfById[$systemId] ?? null;
        if ($r === null && $this->quotaOnFailure !== null) {
            $this->quotaRetryAfterSeconds = $this->quotaOnFailure;
        }
        return $r;
    }
    public ?array $bucketsResult = null;   // Fallback-Rueckgabewert, wenn kein passender Eintrag in bucketsByChannel existiert
    public array $bucketsByChannel = [];   // "deviceUuid/operationMode/energyType" => Array|null, hat Vorrang vor bucketsResult
    public array $bucketsCalls = [];       // [['deviceUuid'=>..,'operationMode'=>..,'energyType'=>..], ...]
    public function getDeviceDataBuckets(array $bundle, string $systemId, string $deviceUuid, string $operationMode, string $energyType, string $resolution, \DateTimeImmutable $from, \DateTimeImmutable $to): ?array
    {
        $this->bucketsCalls[] = ['deviceUuid' => $deviceUuid, 'operationMode' => $operationMode, 'energyType' => $energyType, 'resolution' => $resolution, 'from' => $from, 'to' => $to];
        $key = $deviceUuid . '/' . $operationMode . '/' . $energyType;
        $r = array_key_exists($key, $this->bucketsByChannel) ? $this->bucketsByChannel[$key] : $this->bucketsResult;
        if ($r === null && $this->quotaOnFailure !== null) {
            $this->quotaRetryAfterSeconds = $this->quotaOnFailure;
        }
        return $r;
    }
}

// ---------------------------------------------------------------------------
echo "Block 1: Lebenszyklus und Status\n";
// ---------------------------------------------------------------------------

$mod = new WPHub(12345);
$mod->Create();

// Einheitliche Verbund-Status-Kopfzeile (SUITE.md 20.08.2026): vor der
// ersten Geraetesuche zeigt sie den "noch nicht gesucht"-Zustand.
$discoverySummary = new ReflectionMethod(WPHub::class, 'discoverySummaryLine');
$discoverySummary->setAccessible(true);
check('Vor erster Suche: "noch nicht gesucht"', $discoverySummary->invoke($mod) === 'ℹ️ Noch nicht gesucht.');

$mod->ApplyChanges();
check('Inaktiv → Status 104', $mod->status === 104, 'Status ' . $mod->status);

$GLOBALS['ips']['properties']['WPHUB_Active'] = true;
$mod->ApplyChanges();
check('Aktiv ohne Anmeldung → Status 201', $mod->status === 201, 'Status ' . $mod->status);
check('Timer bleibt aus ohne Anmeldung', $mod->GetTimerInterval('WPHUB_UpdateTimer') === 0);

// Doku-Panel liest die Versionsnummer dynamisch aus library.json (Fund
// 13.09.2026: eine frueher fest im form.json eingetragene "0.1.0" war seit
// Build 3 nie mehr aktualisiert worden -- jetzt kann sie nicht mehr veralten).
$realLibraryVersion = json_decode(file_get_contents(__DIR__ . '/../library.json'), true)['version'] ?? null;
$versionInfo = findFormElement(json_decode($mod->GetConfigurationForm(), true)['elements'], 'VersionInfo');
check('Doku-Panel zeigt die echte library.json-Version', $realLibraryVersion !== null && strpos($versionInfo['caption'] ?? '', 'WPHub Version ' . $realLibraryVersion) !== false, $versionInfo['caption'] ?? 'null');

$mod->Update();
check('Update ohne Anmeldung → Status 201, kein Absturz', $mod->status === 201);

// Token-Buendel simulieren (gueltig bis weit in der Zukunft).
$setAttr = new ReflectionMethod(WPHub::class, 'WriteAttributeString');
$setAttr->setAccessible(true);
$setAttr->invoke($mod, 'CC_Token', json_encode([
    'accessToken'  => 'test-token',
    'refreshToken' => 'test-refresh',
    'expiresAt'    => time() + 86400,
    'scope'        => 'openid',
    'clientId'     => 'test-client',
]));
$mod->ApplyChanges();
check('Aktiv mit Token → Status 102', $mod->status === 102, 'Status ' . $mod->status);
check('Timer laeuft (60 s)', $mod->GetTimerInterval('WPHUB_UpdateTimer') === 60000);
check('NRG.Celsius wurde angelegt', IPS_VariableProfileExists('NRG.Celsius'));

// Fremd angelegtes NRG.Celsius darf nicht ueberschrieben werden.
$GLOBALS['ips']['profiles']['NRG.Celsius']['digits'] = 3;
$mod->ApplyChanges();
check('Fremdes NRG.Celsius bleibt unangetastet', $GLOBALS['ips']['profiles']['NRG.Celsius']['digits'] === 3);

// ---------------------------------------------------------------------------
echo "Block 2: Geraeteabruf und Variablenpflege\n";
// ---------------------------------------------------------------------------

// device/group liefert die A2W-Betriebsdaten inline (Struktur wie am echten
// Konto): ein Klimageraet (deviceType 1, mit parameters -> uebersprungen) und
// eine Aquarea-Waermepumpe (deviceType 2, Zonen/Speicher inline).
$fake = new FakeCC();
$fake->groupsResult = ['groupList' => [
    [
        'groupName'  => 'My House',
        'deviceList' => [
            ['deviceGuid' => 'AC-1', 'deviceType' => '1', 'deviceName' => 'Klima Buero', 'parameters' => ['operate' => 1]],
        ],
    ],
    [
        'groupName'  => 'AQUAREA',
        'deviceList' => [
            [
                'deviceGuid'       => 'B270592026',
                'deviceType'       => '2',
                'deviceName'       => 'Heizung',
                'connectionStatus' => 1,
                'operationMode'    => 2,
                'zoneStatus'       => [
                    ['zoneId' => 1, 'operationStatus' => 1, 'temperature' => 19],
                    ['zoneId' => 2], // ungenutzte Zone, keine Temperatur
                ],
                'tankStatus'       => ['operationStatus' => 1, 'temperature' => 43, 'temperatureNow' => 42],
            ],
        ],
    ],
]];

$refresh = new ReflectionMethod(WPHub::class, 'refreshDevices');
$refresh->setAccessible(true);
$devices = $refresh->invoke($mod, ['accessToken' => 'x'], $fake);

check('Genau eine Waermepumpe erkannt (Klimageraet uebersprungen)', is_array($devices) && count($devices) === 1, json_encode($devices));
check('Name aus deviceName uebernommen', $devices[0]['name'] === 'Heizung');
check('Geraet als erreichbar markiert (in device/group vorhanden)', $devices[0]['reachable'] === true);

// Nach erfolgreicher Suche: Kopfzeile zeigt Fund + aktuellen Zeitstempel,
// GetConfigurationForm() spiegelt denselben Text im Label DiscoverySummary.
check('Nach Suche: Kopfzeile "1 Wärmepumpe gefunden"', strpos($discoverySummary->invoke($mod), '✅ 1 Wärmepumpe gefunden (zuletzt ') === 0);
$formAfterSearch = json_decode($mod->GetConfigurationForm(), true);
check('Formular spiegelt dieselbe Kopfzeile', findFormElement($formAfterSearch['elements'], 'DiscoverySummary')['caption'] === $discoverySummary->invoke($mod));

$prefix = $devices[0]['prefix'];
$vars = $GLOBALS['ips']['variables'];
check('Variable Erreichbar = true', ($vars[$prefix . 'Erreichbar']['value'] ?? null) === true);
check('Betriebsart = 2', ($vars[$prefix . 'Betriebsart']['value'] ?? null) === 2);
check('Betriebsart nutzt WPHUB.Betriebsart-Profil', ($vars[$prefix . 'Betriebsart']['profile'] ?? '') === 'WPHUB.Betriebsart');
check('Warmwasser Ist 42 °C (temperatureNow)', ($vars[$prefix . 'Warmwasser']['value'] ?? null) === 42.0);
check('Warmwasser Soll 43 °C (temperature)', ($vars[$prefix . 'WarmwasserSoll']['value'] ?? null) === 43.0);
check('Warmwasser nutzt NRG.Celsius', ($vars[$prefix . 'Warmwasser']['profile'] ?? '') === 'NRG.Celsius');
check('Warmwasser Betrieb = true', ($vars[$prefix . 'WarmwasserBetrieb']['value'] ?? null) === true);
check('Zone 1 Soll 19 °C', ($vars[$prefix . 'Zone1Soll']['value'] ?? null) === 19.0);
check('Zone 1 Betrieb = true', ($vars[$prefix . 'Zone1Betrieb']['value'] ?? null) === true);
check('Zone 2 ohne Temperatur legt KEINE Soll-Variable an', !isset($vars[$prefix . 'Zone2Soll']));

// connectionStatus:0 ist Normalzustand -> weiterhin erreichbar (die Cloud liefert
// aktuelle Werte, die App zeigt das Geraet nie als offline).
$fake->groupsResult['groupList'][1]['deviceList'][0]['connectionStatus'] = 0;
$devices = $refresh->invoke($mod, ['accessToken' => 'x'], $fake);
check('connectionStatus 0 bleibt erreichbar (Normalzustand)', $devices[0]['reachable'] === true);
check('Erreichbar-Variable = true', ($GLOBALS['ips']['variables'][$prefix . 'Erreichbar']['value'] ?? null) === true);

// Cloud-Ausfall: markAllUnreachable() setzt Erreichbar=false, Werte bleiben.
$markAllTmp = new ReflectionMethod(WPHub::class, 'markAllUnreachable');
$markAllTmp->setAccessible(true);
$markAllTmp->invoke($mod);
check('Nach Cloud-Ausfall Erreichbar=false', ($GLOBALS['ips']['variables'][$prefix . 'Erreichbar']['value'] ?? null) === false);
check('Messwerte bleiben trotz Ausfall erhalten', ($GLOBALS['ips']['variables'][$prefix . 'Warmwasser']['value'] ?? null) === 42.0);

// ---------------------------------------------------------------------------
echo "Block 2b: Reichhaltiger A2W-Status (Transfer-Proxy)\n";
// ---------------------------------------------------------------------------

// Antwortform wie am echten Konto ueber getDeviceStatus() (Transfer-Proxy,
// deviceDirect=1/0). $status ist bereits das entpackte 'status'-Objekt.
$fake->statusResult = [
    'operationMode' => 2,
    'direction'     => 1,
    'quietMode'     => 3,
    'powerful'      => 0,
    'forceDHW'      => 1,
    'forceHeater'   => 0,
    'outdoorNow'    => 25,
    'holidayTimer'  => 1,
    'deiceStatus'   => 1,
    'specialStatus' => 2,
    'faultStatus'   => [
        ['errorCode' => 'H12', 'errorMessage' => 'Kommunikationsfehler Außeneinheit'],
    ],
    'zoneStatus'    => [
        ['zoneId' => 1, 'zoneName' => 'HK1', 'temperatureNow' => 18],
    ],
];
$fake->consumptionResult = ['heat' => 3.5, 'cool' => 0.0, 'tank' => 1.2, 'total' => 4.7];
$devices = $refresh->invoke($mod, ['accessToken' => 'x'], $fake);
$vars = $GLOBALS['ips']['variables'];
check('Außentemperatur = 25 °C', ($vars[$prefix . 'Aussentemperatur']['value'] ?? null) === 25.0);
check('Außentemperatur nutzt NRG.Celsius', ($vars[$prefix . 'Aussentemperatur']['profile'] ?? '') === 'NRG.Celsius');
check('Außentemperatur wird NICHT automatisch archiviert (Review 30.10.2026) (eigene Variable)', ($GLOBALS['ips']['archived'][$vars[$prefix . 'Aussentemperatur']['id']] ?? false) === false);
check('Zone 1 Ist = 18 °C (aus zoneStatus/temperatureNow)', ($vars[$prefix . 'Zone1Ist']['value'] ?? null) === 18.0);
check('Zonenname aus Status uebernommen (HK1 statt "Zone 1")', ($vars[$prefix . 'Zone1Ist']['name'] ?? '') === 'Heizung: HK1 Isttemperatur');
check('Flüsterbetrieb = 3 (Stufe 3)', ($vars[$prefix . 'Fluesterbetrieb']['value'] ?? null) === 3);
check('Flüsterbetrieb nutzt WPHUB.Fluesterbetrieb-Profil', ($vars[$prefix . 'Fluesterbetrieb']['profile'] ?? '') === 'WPHUB.Fluesterbetrieb');
check('Leistungsbetrieb = 0 (Aus)', ($vars[$prefix . 'Leistungsbetrieb']['value'] ?? null) === 0);
check('Urlaubstimer = true', ($vars[$prefix . 'Urlaubstimer']['value'] ?? null) === true);
check('Notbetrieb Warmwasser = true (forceDHW=1)', ($vars[$prefix . 'NotbetriebWarmwasser']['value'] ?? null) === true);
check('Not-Heizbetrieb = false (forceHeater=0)', ($vars[$prefix . 'NotHeizbetrieb']['value'] ?? null) === false);
check('Abtaubetrieb = true (deiceStatus=1)', ($vars[$prefix . 'Abtaubetrieb']['value'] ?? null) === true);
check('Betriebsrichtung = 1 (Umwälzpumpe)', ($vars[$prefix . 'Betriebsrichtung']['value'] ?? null) === 1);
check('Eco/Komfort = 2 (Komfort)', ($vars[$prefix . 'EcoKomfort']['value'] ?? null) === 2);
check('Fehleranzahl = 1', ($vars[$prefix . 'Fehleranzahl']['value'] ?? null) === 1);
check('Fehlertext enthält Fehlermeldung', ($vars[$prefix . 'Fehlertext']['value'] ?? '') === 'Kommunikationsfehler Außeneinheit');
check('Energie Heizen heute = 3.5 kWh', ($vars[$prefix . 'EnergieHeizenHeute']['value'] ?? null) === 3.5);
check('Energie Heizen nutzt NRG.kWh', ($vars[$prefix . 'EnergieHeizenHeute']['profile'] ?? '') === 'NRG.kWh');
check('Energie Kühlen heute = 0.0 kWh', ($vars[$prefix . 'EnergieKuehlenHeute']['value'] ?? null) === 0.0);
check('Energie Warmwasser heute = 1.2 kWh', ($vars[$prefix . 'EnergieWarmwasserHeute']['value'] ?? null) === 1.2);
check('Energie gesamt heute = 4.7 kWh', ($vars[$prefix . 'EnergieGesamtHeute']['value'] ?? null) === 4.7);
check('Energie Heizen heute wird NICHT automatisch archiviert (Review 30.10.2026)', ($GLOBALS['ips']['archived'][$vars[$prefix . 'EnergieHeizenHeute']['id']] ?? false) === false);
check('Energie Kühlen heute wird NICHT automatisch archiviert (Review 30.10.2026)', ($GLOBALS['ips']['archived'][$vars[$prefix . 'EnergieKuehlenHeute']['id']] ?? false) === false);
check('Energie Warmwasser heute wird NICHT automatisch archiviert (Review 30.10.2026)', ($GLOBALS['ips']['archived'][$vars[$prefix . 'EnergieWarmwasserHeute']['id']] ?? false) === false);
check('Energie gesamt heute wird NICHT automatisch archiviert (Review 30.10.2026)', ($GLOBALS['ips']['archived'][$vars[$prefix . 'EnergieGesamtHeute']['id']] ?? false) === false);

// Keine Fehler: leere Liste -> Fehleranzahl 0, Fehlertext leer.
$fake->statusResult['faultStatus'] = [];
$refresh->invoke($mod, ['accessToken' => 'x'], $fake);
$vars = $GLOBALS['ips']['variables'];
check('Ohne Fehler: Fehleranzahl = 0', ($vars[$prefix . 'Fehleranzahl']['value'] ?? null) === 0);
check('Ohne Fehler: Fehlertext leer', ($vars[$prefix . 'Fehlertext']['value'] ?? null) === '');

// Schlaegt der Zusatzabruf fehl (statusResult=null), bleiben die
// Basisdaten unangetastet und es werden keine Reichdaten-Variablen
// neu angelegt bzw. die vorhandenen bleiben auf dem letzten Stand.
$fake->statusResult = null;
$fake->consumptionResult = null;
$refresh->invoke($mod, ['accessToken' => 'x'], $fake);
$vars = $GLOBALS['ips']['variables'];
check('Ohne Statusabruf bleibt Außentemperatur erhalten (letzter Stand)', ($vars[$prefix . 'Aussentemperatur']['value'] ?? null) === 25.0);
check('Basisdaten (Betriebsart) weiterhin korrekt', ($vars[$prefix . 'Betriebsart']['value'] ?? null) === 2);
check('Ohne Verbrauchsabruf bleibt Energie Heizen erhalten (letzter Stand)', ($vars[$prefix . 'EnergieHeizenHeute']['value'] ?? null) === 3.5);

// ---------------------------------------------------------------------------
echo "Block 3: EMS-Vertrag (GetFunctions)\n";
// ---------------------------------------------------------------------------

// Erneuter Abruf -> Geraet wieder erreichbar fuer den reachable=true-Pfad.
$refresh->invoke($mod, ['accessToken' => 'x'], $fake);

$functions = $mod->GetFunctions();
check('Ein Vertragseintrag', count($functions) === 1);
$f = $functions[0] ?? [];
check('Type = heatpump', ($f['Type'] ?? '') === 'heatpump');
check('contractVersion = 1.19', ($f['contractVersion'] ?? '') === '1.19');
check('contractType = heatpump (1.19, Fremdanbindung) und Alias Type unveraendert', ($f['contractType'] ?? '') === 'heatpump' && ($f['Type'] ?? '') === 'heatpump');
check('Caption = Geraetename', ($f['Caption'] ?? '') === 'Heizung');
check('PowerID = 0 (Cloud liefert keine Leistung)', ($f['PowerID'] ?? -1) === 0);
check('EnergyID = 0 (keine kumulative Energie)', ($f['EnergyID'] ?? -1) === 0);
check('Measured = false', ($f['Measured'] ?? true) === false);
check('unit = W', ($f['unit'] ?? '') === 'W');
check('reachable = true (live aus Variable)', ($f['reachable'] ?? false) === true);
check('lastSeenAt ist ein frischer Zeitstempel (contractVersion 1.13)', ($f['lastSeenAt'] ?? 0) > (time() - 5), $f['lastSeenAt'] ?? 'null');
check('pollInterval = 60 (Standardwert, contractVersion 1.14)', ($f['pollInterval'] ?? 0) === 60);

// pollInterval spiegelt denselben max(30, ...)-Boden wie ApplyChanges().
$GLOBALS['ips']['properties']['WPHUB_Interval'] = 10;
$fUnclamped = $mod->GetFunctions()[0] ?? [];
check('pollInterval nie unter 30 (gleicher Boden wie der echte Timer)', ($fUnclamped['pollInterval'] ?? 0) === 30);
$GLOBALS['ips']['properties']['WPHUB_Interval'] = 60;

// Additive Vertragsfelder (contractVersion 1.3): vorhandene Werte liefern
// die echte Variablen-ID, fehlende (Zone 2 existiert bei diesem Geraet
// nicht) liefern 0 -- nie einen falschen Ident raten.
$vars = $GLOBALS['ips']['variables'];
check('outsideTempID zeigt auf Aussentemperatur-Variable (kanonisch)', ($f['outsideTempID'] ?? 0) === ($vars[$prefix . 'Aussentemperatur']['id'] ?? -1));
check('outdoorTemperatureID zeigt auf dieselbe Variable (deprecated, parallel)', ($f['outdoorTemperatureID'] ?? 0) === ($vars[$prefix . 'Aussentemperatur']['id'] ?? -1));
check('z1WaterTempID zeigt auf Zone1Ist-Variable', ($f['z1WaterTempID'] ?? 0) === ($vars[$prefix . 'Zone1Ist']['id'] ?? -1));
check('z1WaterTargetTempID zeigt auf Zone1Soll-Variable', ($f['z1WaterTargetTempID'] ?? 0) === ($vars[$prefix . 'Zone1Soll']['id'] ?? -1));
check('z2WaterTempID = 0 (Zone 2 nicht vorhanden)', ($f['z2WaterTempID'] ?? -1) === 0);
check('z2WaterTargetTempID = 0 (Zone 2 nicht vorhanden)', ($f['z2WaterTargetTempID'] ?? -1) === 0);
check('dhwTempID zeigt auf Warmwasser-Variable', ($f['dhwTempID'] ?? 0) === ($vars[$prefix . 'Warmwasser']['id'] ?? -1));
check('dhwTargetTempID zeigt auf WarmwasserSoll-Variable', ($f['dhwTargetTempID'] ?? 0) === ($vars[$prefix . 'WarmwasserSoll']['id'] ?? -1));
check('quietModeID zeigt auf Fluesterbetrieb-Variable', ($f['quietModeID'] ?? 0) === ($vars[$prefix . 'Fluesterbetrieb']['id'] ?? -1));
check('ecoComfortModeID zeigt auf EcoKomfort-Variable', ($f['ecoComfortModeID'] ?? 0) === ($vars[$prefix . 'EcoKomfort']['id'] ?? -1));
check('holidayTimerID zeigt auf Urlaubstimer-Variable', ($f['holidayTimerID'] ?? 0) === ($vars[$prefix . 'Urlaubstimer']['id'] ?? -1));
check('operatingModeID zeigt auf Betriebsart-Variable', ($f['operatingModeID'] ?? 0) === ($vars[$prefix . 'Betriebsart']['id'] ?? -1));
check('operatingModeNormID zeigt auf BetriebsartNorm-Variable', ($f['operatingModeNormID'] ?? 0) === ($vars[$prefix . 'BetriebsartNorm']['id'] ?? -1));
// contractVersion 1.11: Tages-Energiezaehler (kein EnergyID-Ersatz, siehe
// Grundregel -- eigene "daily"-Felder, damit kein Konsument sie wie einen
// kumulativen Zaehler behandelt).
check('dailyEnergyHeatingID zeigt auf EnergieHeizenHeute-Variable', ($f['dailyEnergyHeatingID'] ?? 0) === ($vars[$prefix . 'EnergieHeizenHeute']['id'] ?? -1));
check('dailyEnergyCoolingID zeigt auf EnergieKuehlenHeute-Variable', ($f['dailyEnergyCoolingID'] ?? 0) === ($vars[$prefix . 'EnergieKuehlenHeute']['id'] ?? -1));
check('dailyEnergyDHWID zeigt auf EnergieWarmwasserHeute-Variable', ($f['dailyEnergyDHWID'] ?? 0) === ($vars[$prefix . 'EnergieWarmwasserHeute']['id'] ?? -1));
check('dailyEnergyTotalID zeigt auf EnergieGesamtHeute-Variable', ($f['dailyEnergyTotalID'] ?? 0) === ($vars[$prefix . 'EnergieGesamtHeute']['id'] ?? -1));
// Fixture: operationMode=2 (Kühlen) + Warmwasser aktiv -> Verbund-Enum 5 (cooling+dhw).
check('BetriebsartNorm = 5 (Kühlen + Warmwasser)', ($vars[$prefix . 'BetriebsartNorm']['value'] ?? null) === 5);
check('BetriebsartNorm nutzt WPHUB.BetriebsartNorm-Profil', ($vars[$prefix . 'BetriebsartNorm']['profile'] ?? '') === 'WPHUB.BetriebsartNorm');

// Externe Sensoren/Zaehler: ohne Verknuepfung bleibt alles auf 0/false.
check('Ohne externen Zaehler: PowerID = 0', ($f['PowerID'] ?? -1) === 0);
check('Ohne externen Zaehler: EnergyID = 0', ($f['EnergyID'] ?? -1) === 0);
check('Ohne externen Zaehler: Measured = false', ($f['Measured'] ?? true) === false);
check('Ohne externen Fuehler: mainInletTempID = 0', ($f['mainInletTempID'] ?? -1) === 0);
check('Ohne externen Fuehler: mainOutletTempID = 0', ($f['mainOutletTempID'] ?? -1) === 0);
check('Ohne externen Fuehler: bufferTempID = 0', ($f['bufferTempID'] ?? -1) === 0);

// Externe Variablen verknuepfen (z.B. Shelly, MeterHub) -- simuliert als
// fremde IDs, die WPHub selbst nicht kennt/anlegt.
// Heizkreis 1: ohne Verknuepfung bleibt der eigene Wert, Pumpe und Mischer sind 0.
$f1z = $mod->GetFunctions()[0] ?? [];
$ownZ1 = $f1z['z1WaterTempID'] ?? 0;
check('Ohne Verknuepfung: z1WaterTempID ist die eigene Variable Zone1Ist', $ownZ1 > 0);
check('Ohne Verknuepfung: z1PumpID = 0', ($f1z['z1PumpID'] ?? -1) === 0);
check('Ohne Verknuepfung: z1MixingValvePositionID = 0', ($f1z['z1MixingValvePositionID'] ?? -1) === 0);
$GLOBALS['ips']['externalVariables'] = [99001, 99002, 99003, 99004, 99005, 99006, 99007, 99008];
$GLOBALS['ips']['properties']['Ext_Z1WaterTempVariable'] = 99006;
$GLOBALS['ips']['properties']['Ext_Z1PumpVariable'] = 99007;
$GLOBALS['ips']['properties']['Ext_Z1MixingValvePositionVariable'] = 99008;
$GLOBALS['ips']['properties']['Ext_PowerVariable'] = 99001;
$GLOBALS['ips']['properties']['Ext_EnergyVariable'] = 99002;
$GLOBALS['ips']['properties']['Ext_MainInletTempVariable'] = 99003;
$GLOBALS['ips']['properties']['Ext_MainOutletTempVariable'] = 99004;
$GLOBALS['ips']['properties']['Ext_BufferTempVariable'] = 99005;
$f2 = $mod->GetFunctions()[0] ?? [];
check('Verknuepfter Heizkreis-Vorlauf hat Vorrang vor Zone1Ist', ($f2['z1WaterTempID'] ?? 0) === 99006);
check('Verknuepfte Pumpe: z1PumpID = verknuepfte ID', ($f2['z1PumpID'] ?? 0) === 99007);
check('Verknuepfter Mischer: z1MixingValvePositionID = verknuepfte ID', ($f2['z1MixingValvePositionID'] ?? 0) === 99008);
check('Heizkreis 2 bleibt unberuehrt', ($f2['z2WaterTempID'] ?? -1) === ($f1z['z2WaterTempID'] ?? -2));
check('Mit externem Zaehler: PowerID = verknuepfte ID', ($f2['PowerID'] ?? 0) === 99001);
check('Mit externem Zaehler: EnergyID = verknuepfte ID', ($f2['EnergyID'] ?? 0) === 99002);
check('Mit externem Zaehler: Measured = true', ($f2['Measured'] ?? false) === true);
check('Mit externem Fuehler: mainInletTempID = verknuepfte ID', ($f2['mainInletTempID'] ?? 0) === 99003);
check('Mit externem Fuehler: mainOutletTempID = verknuepfte ID', ($f2['mainOutletTempID'] ?? 0) === 99004);
check('Mit externem Fuehler: bufferTempID = verknuepfte ID', ($f2['bufferTempID'] ?? 0) === 99005);

// Verknuepfte Variable wurde geloescht (nicht mehr in externalVariables) ->
// faellt zurueck auf 0, statt eine tote ID zu melden.
$GLOBALS['ips']['externalVariables'] = [];
$f3 = $mod->GetFunctions()[0] ?? [];
check('Geloeschte externe Variable: z1WaterTempID faellt auf die eigene zurueck', ($f3['z1WaterTempID'] ?? 0) === $ownZ1);
check('Geloeschte externe Variable: z1PumpID faellt auf 0 zurueck', ($f3['z1PumpID'] ?? -1) === 0);
check('Geloeschte externe Variable: z1MixingValvePositionID faellt auf 0 zurueck', ($f3['z1MixingValvePositionID'] ?? -1) === 0);
check('Geloeschte externe Variable: PowerID faellt auf 0 zurueck', ($f3['PowerID'] ?? -1) === 0);
check('Geloeschte externe Variable: Measured = false', ($f3['Measured'] ?? true) === false);
check('Geloeschte externe Variable: mainInletTempID faellt auf 0 zurueck', ($f3['mainInletTempID'] ?? -1) === 0);

// Aufraeumen fuer nachfolgende Bloecke.
foreach (['Ext_PowerVariable', 'Ext_EnergyVariable', 'Ext_MainInletTempVariable', 'Ext_MainOutletTempVariable', 'Ext_BufferTempVariable', 'Ext_Z1WaterTempVariable', 'Ext_Z1PumpVariable', 'Ext_Z1MixingValvePositionVariable'] as $extProp) {
    $GLOBALS['ips']['properties'][$extProp] = 0;
}

// Cloud-Ausfall: alle Geraete unerreichbar, Variablen bleiben bestehen.
$lastSeenBeforeOutage = $mod->GetFunctions()[0]['lastSeenAt'] ?? 0;
$markAll = new ReflectionMethod(WPHub::class, 'markAllUnreachable');
$markAll->setAccessible(true);
$markAll->invoke($mod);
$functions = $mod->GetFunctions();
check('Nach Cloud-Ausfall: reachable = false', ($functions[0]['reachable'] ?? true) === false);
check('Nach Cloud-Ausfall: lastSeenAt bleibt eingefroren (letzter echter Wert)', ($functions[0]['lastSeenAt'] ?? 0) === $lastSeenBeforeOutage && $lastSeenBeforeOutage > 0);
check('Variablen bleiben nach Ausfall erhalten', isset($GLOBALS['ips']['variables'][$prefix . 'Warmwasser']));

// ---------------------------------------------------------------------------
echo "Block 3b: Verbund-weit normierte Betriebsart\n";
// ---------------------------------------------------------------------------

$norm = new ReflectionMethod(WPHub::class, 'normalizeOperatingMode');
$norm->setAccessible(true);
check('Aus, kein Warmwasser -> 0 (standby)', $norm->invoke($mod, 0, false) === 0);
check('Heizen, kein Warmwasser -> 1 (heating)', $norm->invoke($mod, 1, false) === 1);
check('Kühlen, kein Warmwasser -> 2 (cooling)', $norm->invoke($mod, 2, false) === 2);
check('Auto Heizen -> 1 (heating, wie Heizen)', $norm->invoke($mod, 3, false) === 1);
check('Auto Kühlen -> 2 (cooling, wie Kühlen)', $norm->invoke($mod, 4, false) === 2);
check('Aus + Warmwasser aktiv -> 3 (dhw)', $norm->invoke($mod, 0, true) === 3);
check('Heizen + Warmwasser aktiv -> 4 (heating+dhw)', $norm->invoke($mod, 1, true) === 4);
check('Kühlen + Warmwasser aktiv -> 5 (cooling+dhw)', $norm->invoke($mod, 2, true) === 5);
check('Auto Heizen + Warmwasser -> 4 (heating+dhw)', $norm->invoke($mod, 3, true) === 4);
check('Auto Kühlen + Warmwasser -> 5 (cooling+dhw)', $norm->invoke($mod, 4, true) === 5);
check('Unbekannter Rohwert -> -1 (unbekannt)', $norm->invoke($mod, 99, false) === -1);
check('Kein Wert (null) -> -1 (unbekannt)', $norm->invoke($mod, null, false) === -1);

// normalizeVaillantEnergyManagerState(): Zuordnung 1:1 an Markus' echtem,
// ueber mehrere Zyklen beobachteten Warmwasser-Ladevorgang bestaetigt
// (Forum-Post #38, 26.09.2026) -- STANDBY/HEATING/DHW sind die einzigen
// bislang live gesehenen Werte, alles andere bleibt -1.
$normVai = new ReflectionMethod(WPHub::class, 'normalizeVaillantEnergyManagerState');
$normVai->setAccessible(true);
check('normalizeVaillantEnergyManagerState(): STANDBY -> 0', $normVai->invoke($mod, 'STANDBY') === 0);
check('normalizeVaillantEnergyManagerState(): HEATING -> 1', $normVai->invoke($mod, 'HEATING') === 1);
check('normalizeVaillantEnergyManagerState(): DHW -> 3', $normVai->invoke($mod, 'DHW') === 3);
check('normalizeVaillantEnergyManagerState(): unbekannter Rohwert -> -1 (kein Rateweg auf "Kühlen")', $normVai->invoke($mod, 'COOLING') === -1);
check('normalizeVaillantEnergyManagerState(): null -> -1', $normVai->invoke($mod, null) === -1);

// ---------------------------------------------------------------------------
echo "Block 4: Client-Hilfsfunktionen (ohne Netz)\n";
// ---------------------------------------------------------------------------

$client = new WPHUB_ComfortCloudClient('1.21.0');

$apiKey = new ReflectionMethod(WPHUB_ComfortCloudClient::class, 'apiKey');
$apiKey->setAccessible(true);
$key = $apiKey->invoke($client, '2026-08-10 12:00:00', 'dummy-token');
check('API-Schluessel: 67 Zeichen', strlen($key) === 67, strlen($key) . ' Zeichen');
check('API-Schluessel: "cfc" an Position 9', substr($key, 9, 3) === 'cfc');
check('API-Schluessel deterministisch', $key === $apiKey->invoke($client, '2026-08-10 12:00:00', 'dummy-token'));

$hidden = new ReflectionMethod(WPHUB_ComfortCloudClient::class, 'parseHiddenInputs');
$hidden->setAccessible(true);
$html = '<form><input type="hidden" name="wa" value="wsignin1.0"/><INPUT type="hidden" name="wresult" value="abc&quot;def"><input type="hidden" name="wctx" value="x=1&amp;y=2"></form>';
$parsed = $hidden->invoke($client, $html);
check('Versteckte Felder: 3 gefunden', count($parsed) === 3, json_encode($parsed));
check('HTML-Entities dekodiert (&quot;)', ($parsed['wresult'] ?? '') === 'abc"def');
check('HTML-Entities dekodiert (&amp;)', ($parsed['wctx'] ?? '') === 'x=1&y=2');

$qp = new ReflectionMethod(WPHUB_ComfortCloudClient::class, 'queryParam');
$qp->setAccessible(true);
check('Query-Parameter aus Redirect-URI', $qp->invoke($client, 'panasonic-iot-cfc://authglb.digital.panasonic.com/android/com.panasonic.ACCsmart/callback?code=ABC123&state=xyz', 'code') === 'ABC123');

$absUrl = new ReflectionMethod(WPHUB_ComfortCloudClient::class, 'absoluteAuthUrl');
$absUrl->setAccessible(true);
check('Relative Location mit Slash', $absUrl->invoke($client, '/login?x=1') === 'https://authglb.digital.panasonic.com/login?x=1');
check('Relative Location ohne Slash', $absUrl->invoke($client, 'login?x=1') === 'https://authglb.digital.panasonic.com/login?x=1');
check('Absolute Location unveraendert', $absUrl->invoke($client, 'https://example.org/a') === 'https://example.org/a');

// ---------------------------------------------------------------------------
echo "Block 4b: App-Version (4106) — automatische Erneuerung\n";
// ---------------------------------------------------------------------------

// Prioritaetskette der Version: Auto-Attribut > Formular-Notnagel > Standard.
$ccClient = new ReflectionMethod(WPHub::class, 'ccClient');
$ccClient->setAccessible(true);
check('Standard-Version ohne alles: 4.4.0', $ccClient->invoke($mod)->getAppVersion() === '4.4.0');
$GLOBALS['ips']['properties']['CC_AppVersion'] = '5.0.1';
check('Formular-Notnagel greift', $ccClient->invoke($mod)->getAppVersion() === '5.0.1');
$setAttr->invoke($mod, 'CC_AppVersionAuto', '6.0.0');
check('Automatisch ermittelte Version hat Vorrang', $ccClient->invoke($mod)->getAppVersion() === '6.0.0');

// Formular: Statuszeile + Feld ein-/ausblenden (SUITE.md "Verbund-Verbindungen
// im Formular sichtbar machen" und "Wert kommt automatisch: Eingabefeld
// ersetzen"). Geprueft am AUSGELIEFERTEN JSON, rekursiv gesucht, je Zustand.
$appStatus = function () use ($mod): array {
    $form = json_decode($mod->GetConfigurationForm(), true);
    $line = findFormElement($form['elements'], 'CC_AppVersionStatus');
    $row = findFormElement($form['elements'], 'CC_AppVersionRow');
    return [$line['caption'] ?? '(Element fehlt)', $row['visible'] ?? null, $line['color'] ?? null];
};
// Zustand: eigene Angabe 5.0.1 UND automatisch 6.0.0 (Cloud hat 5.0.1 abgelehnt)
[$line, $rowVisible, $lineColor] = $appStatus();
check('Zustand ✏️ (eigene Angabe abgelehnt): nennt beide Versionen und Vorrang der automatischen', strpos($line, '✏️') === 0 && strpos($line, '5.0.1') !== false && strpos($line, '6.0.0') !== false && strpos($line, 'Vorrang') !== false, $line);
check('Zustand ✏️: Eingabefeld bleibt sichtbar', $rowVisible === true);
// Zustand: nur automatisch
$GLOBALS['ips']['properties']['CC_AppVersion'] = '';
[$line, $rowVisible, $lineColor] = $appStatus();
check('Zustand 🔗 (automatisch): Zeile "🔗 App-Version: 6.0.0 (automatisch ermittelt, Quelle ...)"', strpos($line, '🔗 App-Version: 6.0.0 (automatisch ermittelt, Quelle:') === 0, $line);
check('Zustand 🔗: Eingabefeld ist AUSGEBLENDET (visible false)', $rowVisible === false);
check('Zustand 🔗: Zeile ist GRUEN (color 0x2E8B3D)', $lineColor === 0x2E8B3D, var_export($lineColor, true));
// Zustand: nur eigene Angabe
$GLOBALS['ips']['properties']['CC_AppVersion'] = '5.0.1';
$setAttr->invoke($mod, 'CC_AppVersionAuto', '');
[$line, $rowVisible, $lineColor] = $appStatus();
check('Zustand ✏️ (eigene Angabe): nennt 5.0.1, Feld sichtbar', strpos($line, '✏️ App-Version: 5.0.1') === 0 && $rowVisible === true, $line);
// Zustand: nichts automatisch
$GLOBALS['ips']['properties']['CC_AppVersion'] = '';
[$line, $rowVisible, $lineColor] = $appStatus();
check('Zustand ℹ️/✏️: Standardfarbe (-1), nie gruen', $lineColor === -1, var_export($lineColor, true));
check('Zustand ℹ️ (nichts automatisch): nennt Modulstandard 4.4.0, Feld sichtbar', strpos($line, 'ℹ️ App-Version: 4.4.0') === 0 && $rowVisible === true, $line);
check('Statuszeile: statischer Platzhalter ersetzt (nicht leer)', $line !== '' && $line !== '(Element fehlt)');
check('Formular: kein statischer Satz "leer = automatisch" mehr', strpos(file_get_contents(__DIR__ . '/../WPHub/form.json'), 'leer = automatisch') === false);
check('Formular: Wert wird nie per UpdateFormField ins Feld geschrieben', !isset($GLOBALS['ips']['formFieldUpdates']['CC_AppVersion']['value']));

// ApplyChanges: neue Nutzereingabe verwirft die automatisch ermittelte Version.
$rdAttr = new ReflectionMethod(WPHub::class, 'ReadAttributeString');
$rdAttr->setAccessible(true);
$setAttr->invoke($mod, 'CC_AppVersionSeen', '#unset');
$setAttr->invoke($mod, 'CC_AppVersionAuto', '6.0.0');
$GLOBALS['ips']['properties']['CC_AppVersion'] = '5.0.1';
$mod->ApplyChanges();
check('ApplyChanges: erster Lauf nach Update merkt den Feldwert, verwirft nichts', $rdAttr->invoke($mod, 'CC_AppVersionAuto') === '6.0.0' && $rdAttr->invoke($mod, 'CC_AppVersionSeen') === '5.0.1');
$GLOBALS['ips']['properties']['CC_AppVersion'] = '5.5.5';
$mod->ApplyChanges();
check('ApplyChanges: NEUE eigene Angabe verwirft die automatische Version (Eingabe gilt sofort)', $rdAttr->invoke($mod, 'CC_AppVersionAuto') === '' && $ccClient->invoke($mod)->getAppVersion() === '5.5.5');
$setAttr->invoke($mod, 'CC_AppVersionAuto', '7.0.0'); // Cloud lehnt 5.5.5 ab, WPHub ermittelt neu
$mod->ApplyChanges();
check('ApplyChanges: unveraendertes Feld laesst die neu ermittelte Version stehen (Selbstheilung)', $rdAttr->invoke($mod, 'CC_AppVersionAuto') === '7.0.0' && $ccClient->invoke($mod)->getAppVersion() === '7.0.0');
$GLOBALS['ips']['properties']['CC_AppVersion'] = '';
$mod->ApplyChanges();
check('ApplyChanges: Feld leeren verwirft die automatische Version NICHT', $rdAttr->invoke($mod, 'CC_AppVersionAuto') === '7.0.0');
$setAttr->invoke($mod, 'CC_AppVersionAuto', '');

// 4106 beim Geraeteabruf: einmal neu ermitteln, dann genau EIN Wiederholungsversuch.
$fake2 = new FakeCC();
$fake2->groupsResult = $fake->groupsResult;
$fake2->statusResult = $fake->statusResult;
$fake2->rejectFirstGroups = true;
$fake2->refreshedVersion = '9.9.9';
$devices2 = $refresh->invoke($mod, ['accessToken' => 'x'], $fake2);
check('Nach 4106: Wiederholung erfolgreich', is_array($devices2) && count($devices2) === 1);
check('Genau zwei getGroups-Aufrufe', $fake2->groupCalls === 2, $fake2->groupCalls . ' Aufrufe');
$getAttr = new ReflectionMethod(WPHub::class, 'ReadAttributeString');
$getAttr->setAccessible(true);
check('Neue Version im Auto-Attribut gemerkt', $getAttr->invoke($mod, 'CC_AppVersionAuto') === '9.9.9');

// 4106, aber Versionsermittlung schlaegt fehl: kein Endlos-Retry, sauberes null.
$fake3 = new FakeCC();
$fake3->groupsResult = $fake->groupsResult;
$fake3->rejectFirstGroups = true;
$fake3->refreshedVersion = null;
$devices3 = $refresh->invoke($mod, ['accessToken' => 'x'], $fake3);
check('Ermittlung fehlgeschlagen → Abruf liefert null', $devices3 === null);
check('Kein zweiter getGroups-Versuch ohne neue Version', $fake3->groupCalls === 1, $fake3->groupCalls . ' Aufrufe');

// ---------------------------------------------------------------------------
echo "Block 4c: Zustimmung zu aktualisierten Bedingungen (4103)\n";
// ---------------------------------------------------------------------------

$sayMessages = [];
$say = function (string $m) use (&$sayMessages) {
    $sayMessages[] = $m;
};
$doAccept = new ReflectionMethod(WPHub::class, 'doAcceptAgreements');
$doAccept->setAccessible(true);

// Je Typ ein Dokument mit Version: Typen 1+2 offen, Typ 3 (Tuerkei) liefert
// nichts. Beide werden in EINEM PUT mit genau diesen Versionen bestaetigt,
// danach laedt die Geraeteliste (102).
$fake4 = new FakeCC();
$fake4->groupsResult = $fake->groupsResult;
$fake4->statusResult = $fake->statusResult;
$fake4->documentsByType = [
    1 => [['type' => 1, 'version' => '2026-05-01']],
    2 => [['type' => 2, 'version' => '2026-05-02']],
    3 => [],
];
$mod->status = 202;
$GLOBALS['ips']['formFieldUpdates'] = [];
$doAccept->invoke($mod, $fake4, ['accessToken' => 'x'], $say);
check('Genau ein PUT mit beiden Dokumenten', count($fake4->putCalls) === 1 && count($fake4->putCalls[0]) === 2, json_encode($fake4->putCalls));
check('PUT enthaelt die gelieferten Versionen', ($fake4->putCalls[0][0]['version'] ?? '') === '2026-05-01' && ($fake4->putCalls[0][1]['version'] ?? '') === '2026-05-02');
check('Gleiche Sitzung nutzt Geraeteliste (keine Erneuerung)', $fake4->reauthCalls === 0, $fake4->reauthCalls . ' Aufrufe');
check('Danach Status 102', $mod->status === 102, 'Status ' . $mod->status);
check('Erfolgsmeldung mit Geraeteliste', strpos(end($sayMessages), 'Heizung') !== false, end($sayMessages));
// SUITE.md-Stolperfalle 12 (20.08.2026): ein bereits geoeffnetes Formular
// aktualisiert sich nicht von selbst -- doAcceptAgreements() muss die
// Kopfzeile per UpdateFormField ins offene Formular schieben.
check('Kopfzeile im offenen Formular aktualisiert', ($GLOBALS['ips']['formFieldUpdates']['DiscoverySummary']['caption'] ?? '') === $discoverySummary->invoke($mod));

// Fallback: erste Geraeteliste nach PUT noch 4103 -> frische Sitzung, 2. Versuch klappt.
$fakeFb = new FakeCC();
$fakeFb->groupsResult = $fake->groupsResult;
$fakeFb->statusResult = $fake->statusResult;
$fakeFb->documentsByType = [1 => [['type' => 1, 'version' => 'v1']], 2 => [], 3 => []];
$fakeFb->agreementRejectFirstGroups = true;
$mod->status = 202;
$sayMessages = [];
$doAccept->invoke($mod, $fakeFb, ['accessToken' => 'x'], $say);
check('Fallback stellt frische Sitzung her', $fakeFb->reauthCalls === 1, $fakeFb->reauthCalls . ' Aufrufe');
check('Fallback laedt Geraeteliste (Status 102)', $mod->status === 102, 'Status ' . $mod->status);
check('Fallback: zwei getGroups-Versuche', $fakeFb->groupCalls === 2, $fakeFb->groupCalls . ' Aufrufe');

// PUT von der Cloud abgelehnt: sauberer Abbruch mit Fehlermeldung, kein 102.
$fake5 = new FakeCC();
$fake5->documentsByType = [1 => [['type' => 1, 'version' => 'v9']]];
$fake5->putResult = false;
$mod->status = 202;
$sayMessages = [];
$doAccept->invoke($mod, $fake5, ['accessToken' => 'x'], $say);
check('Ablehnung bricht ab (ein PUT-Versuch)', count($fake5->putCalls) === 1);
check('Status bleibt 202', $mod->status === 202, 'Status ' . $mod->status);
check('Fehlermeldung ausgegeben', strpos(end($sayMessages), '❌') === 0, end($sayMessages));

// Kein Typ abrufbar (alle null): Abbruch, gar kein PUT.
$fake6 = new FakeCC();
$fake6->documentsAllNull = true;
$mod->status = 202;
$sayMessages = [];
$doAccept->invoke($mod, $fake6, ['accessToken' => 'x'], $say);
check('Ohne Dokumente kein PUT', count($fake6->putCalls) === 0);
check('Fehlermeldung ausgegeben', strpos(end($sayMessages), '❌') === 0, end($sayMessages));

// ---------------------------------------------------------------------------
echo "Block 4d: Steuerung (RequestAction)\n";
// ---------------------------------------------------------------------------
// applyControl() ist der testbare Kern von RequestAction() (Client per
// Parameter injizierbar, wie bei refreshDevices()). Die Variablen existieren
// bereits aus Block 2/2b (gleicher $prefix).

$applyControl = new ReflectionMethod(WPHub::class, 'applyControl');
$applyControl->setAccessible(true);
$ctrl = new FakeCC();
$bundle = ['accessToken' => 'x'];
$devHeat = ['guid' => 'B270592026', 'operationMode' => 1, 'prefix' => $prefix]; // Heizen -> heatSet
$devCool = ['guid' => 'B270592026', 'operationMode' => 2, 'prefix' => $prefix]; // Kuehlen -> coolSet

$applyControl->invoke($mod, $prefix . 'Fluesterbetrieb', 'Fluesterbetrieb', 2, $devCool, $bundle, $ctrl);
check('Flüsterbetrieb: Variable auf neuen Wert gesetzt', ($GLOBALS['ips']['variables'][$prefix . 'Fluesterbetrieb']['value'] ?? null) === 2);
check('Flüsterbetrieb: setQuietMode mit Modus 2 aufgerufen', end($ctrl->controlCalls) === ['setQuietMode', 'B270592026', 2]);

$applyControl->invoke($mod, $prefix . 'Leistungsbetrieb', 'Leistungsbetrieb', 1, $devCool, $bundle, $ctrl);
check('Leistungsbetrieb: Variable gesetzt', ($GLOBALS['ips']['variables'][$prefix . 'Leistungsbetrieb']['value'] ?? null) === 1);
check('Leistungsbetrieb: setPowerfulTime aufgerufen', end($ctrl->controlCalls) === ['setPowerfulTime', 'B270592026', 1]);

$applyControl->invoke($mod, $prefix . 'Urlaubstimer', 'Urlaubstimer', true, $devCool, $bundle, $ctrl);
check('Urlaubstimer: Variable gesetzt', ($GLOBALS['ips']['variables'][$prefix . 'Urlaubstimer']['value'] ?? null) === true);
check('Urlaubstimer: setHolidayTimer(true) aufgerufen', end($ctrl->controlCalls) === ['setHolidayTimer', 'B270592026', true]);

$applyControl->invoke($mod, $prefix . 'NotbetriebWarmwasser', 'NotbetriebWarmwasser', true, $devCool, $bundle, $ctrl);
check('Notbetrieb Warmwasser: setForceDHW(true) aufgerufen', end($ctrl->controlCalls) === ['setForceDHW', 'B270592026', true]);

$applyControl->invoke($mod, $prefix . 'NotHeizbetrieb', 'NotHeizbetrieb', false, $devCool, $bundle, $ctrl);
check('Not-Heizbetrieb: setForceHeater(false) aufgerufen', end($ctrl->controlCalls) === ['setForceHeater', 'B270592026', false]);

$applyControl->invoke($mod, $prefix . 'WarmwasserSoll', 'WarmwasserSoll', 45.0, $devCool, $bundle, $ctrl);
check('Warmwasser Soll: Variable auf 45.0 gesetzt', ($GLOBALS['ips']['variables'][$prefix . 'WarmwasserSoll']['value'] ?? null) === 45.0);
check('Warmwasser Soll: setTankTemperature(45.0) aufgerufen', end($ctrl->controlCalls) === ['setTankTemperature', 'B270592026', 45.0]);

// Zonen-Solltemperatur: je nach aktueller Betriebsart heatSet oder coolSet.
$applyControl->invoke($mod, $prefix . 'Zone1Soll', 'Zone1Soll', 21.0, $devCool, $bundle, $ctrl);
check('Zone Soll (Kühlen=2): coolSet verwendet', end($ctrl->controlCalls) === ['setZoneTemperature', 'B270592026', 1, 21.0, 'coolSet']);

$applyControl->invoke($mod, $prefix . 'Zone1Soll', 'Zone1Soll', 21.0, $devHeat, $bundle, $ctrl);
check('Zone Soll (Heizen=1): heatSet verwendet', end($ctrl->controlCalls) === ['setZoneTemperature', 'B270592026', 1, 21.0, 'heatSet']);

// Fehlschlag: Variable bleibt auf dem letzten bekannten Stand, Protokollzeile erklärt warum.
$ctrl->controlResult = false;
$GLOBALS['ips']['log'] = [];
$applyControl->invoke($mod, $prefix . 'Fluesterbetrieb', 'Fluesterbetrieb', 0, $devCool, $bundle, $ctrl);
check('Fehlschlag: Variable bleibt auf altem Wert (2, nicht 0)', ($GLOBALS['ips']['variables'][$prefix . 'Fluesterbetrieb']['value'] ?? null) === 2);
check('Fehlschlag: Protokollzeile mit Fehlertext', count($GLOBALS['ips']['log']) === 1 && strpos($GLOBALS['ips']['log'][0], 'Attrappen-Fehler') !== false);

// Unbekanntes Feld: kein Cloud-Aufruf, kein SetValue, nur eine Protokollzeile.
$ctrl->controlResult = true;
$ctrl->controlCalls = [];
$GLOBALS['ips']['log'] = [];
$applyControl->invoke($mod, $prefix . 'UnbekanntesFeld', 'UnbekanntesFeld', 1, $devCool, $bundle, $ctrl);
check('Unbekanntes Feld: kein Client-Aufruf', count($ctrl->controlCalls) === 0);
check('Unbekanntes Feld: Protokollzeile', count($GLOBALS['ips']['log']) === 1);

// Dietmars Vorrang-Entscheidung (13.09.2026, mit EMS auf "je Geraet"
// praezisiert): steht managedBy fuer DIESES Geraet auf 'heishamon', steuert
// WPHub nicht mehr, unabhaengig vom Feld. Variable bleibt auf dem letzten
// Stand (2, aus dem allerersten Aufruf oben), kein Cloud-Aufruf.
$GLOBALS['ips']['properties']['DeviceManagedBy'] = json_encode([$prefix => 'heishamon']);
$ctrl->controlCalls = [];
$GLOBALS['ips']['log'] = [];
$applyControl->invoke($mod, $prefix . 'Fluesterbetrieb', 'Fluesterbetrieb', 0, $devCool, $bundle, $ctrl);
check('managedBy=heishamon: kein Cloud-Aufruf', count($ctrl->controlCalls) === 0);
check('managedBy=heishamon: Variable bleibt auf altem Wert (2, nicht 0)', ($GLOBALS['ips']['variables'][$prefix . 'Fluesterbetrieb']['value'] ?? null) === 2);
check('managedBy=heishamon: Protokollzeile erklärt Blockade', count($GLOBALS['ips']['log']) === 1 && strpos($GLOBALS['ips']['log'][0], 'blockiert') !== false);

// Ein ANDERES Geraet (anderer Praefix) desselben Kontos bleibt unberuehrt --
// genau der Kern von "je Geraet, nicht global".
$devOtherUnit = ['guid' => 'OTHER-GUID', 'operationMode' => 1, 'prefix' => 'HPOTHER_'];
$GLOBALS['ips']['variables']['HPOTHER_Fluesterbetrieb'] = ['name' => 'Andere WP: Flüsterbetrieb', 'type' => VARIABLETYPE_INTEGER, 'profile' => 'WPHUB.Fluesterbetrieb', 'value' => 0, 'id' => 88888];
$ctrl->controlCalls = [];
$ctrl->controlResult = true;
$applyControl->invoke($mod, 'HPOTHER_Fluesterbetrieb', 'Fluesterbetrieb', 1, $devOtherUnit, $bundle, $ctrl);
check('Anderes Geraet (managedBy weiterhin wphub): Cloud-Aufruf geht durch', count($ctrl->controlCalls) === 1);
check('Anderes Geraet: Variable wird gesetzt', ($GLOBALS['ips']['variables']['HPOTHER_Fluesterbetrieb']['value'] ?? null) === 1);

$resetOwner = function ($m): void {
    $w = new ReflectionMethod(WPHub::class, 'WriteAttributeString');
    $w->setAccessible(true);
    $w->invoke($m, 'DeviceManagedByMap', '');
};
$GLOBALS['ips']['properties']['DeviceManagedBy'] = '{}'; $resetOwner($mod);

// ---------------------------------------------------------------------------
echo "Block 4e: MeterHub-Erkennung (Funktionszuordnung \"Waermepumpe\")\n";
// ---------------------------------------------------------------------------

function findFormElement(array $items, string $name): ?array
{
    foreach ($items as $item) {
        if (($item['name'] ?? null) === $name) {
            return $item;
        }
        if (isset($item['items']) && is_array($item['items'])) {
            $found = findFormElement($item['items'], $name);
            if ($found !== null) {
                return $found;
            }
        }
    }
    return null;
}

// Herstellerwahl: die Abschnitte erscheinen sofort, nichts wird gespeichert.
$manSelect = findFormElement(json_decode((string)file_get_contents(__DIR__ . '/../WPHub/form.json'), true)['elements'], 'Manufacturer');
check('Herstellerauswahl meldet die Aenderung ans Modul', ($manSelect['onChange'] ?? '') === 'WPHUB_OnChangeManufacturer($id, $Manufacturer);');
$manUpdates = function (string $m) use ($mod): array {
    $GLOBALS['ips']['formFieldUpdates'] = [];
    $mod->OnChangeManufacturer($m);
    return $GLOBALS['ips']['formFieldUpdates'];
};
$propsBeforeChange = $GLOBALS['ips']['properties'];
$u = $manUpdates('vaillant');
check('Herstellerwahl Vaillant: nur der Vaillant-Abschnitt sichtbar', $u['VaillantPanel']['visible'] === true && $u['PanasonicPanel']['visible'] === false && $u['KronotermPanel']['visible'] === false);
$u = $manUpdates('kronoterm');
check('Herstellerwahl Kronoterm: Abschnitt sichtbar, ueberfluessige Fuehlerfelder weg, Hinweistext passt', $u['KronotermPanel']['visible'] === true
    && $u['Ext_BufferTempVariable']['visible'] === false && $u['ExtSensorsInfoButton']['visible'] === false && strpos($u['ExtSensorsHelp']['caption'], 'Kronoterm') === 0);
check('Herstellerwahl Kronoterm: die Felder fuer Heizkreis 1 bleiben sichtbar', !isset($u['Ext_Z1WaterTempVariable']) && !isset($u['Ext_Z1PumpVariable'])
    && !isset($u['Ext_Z1MixingValvePositionVariable']) && !isset($u['Z1Help']));
check('Herstellerwahl speichert nichts', $GLOBALS['ips']['properties'] === $propsBeforeChange);
$layoutBefore = $GLOBALS['ips']['properties']['FormLayout'] ?? '[]';
$GLOBALS['ips']['properties']['FormLayout'] = json_encode([['Key' => 'vaillant', 'Hidden' => true]]);
check('im Aufbau ausgeblendeter Abschnitt bleibt ausgeblendet', !isset($manUpdates('vaillant')['VaillantPanel']));
$GLOBALS['ips']['properties']['FormLayout'] = $layoutBefore;
$GLOBALS['ips']['formFieldUpdates'] = [];

$meterHubDetect = new ReflectionMethod(WPHub::class, 'meterHubHeatpumpAssignment');
$meterHubDetect->setAccessible(true);

// Kein MeterHub installiert -> keine Zuordnung.
$GLOBALS['ips']['meterHubInstances'] = [];
$GLOBALS['ips']['meterHubFunctions'] = [];
check('Ohne MeterHub-Instanz: keine Zuordnung', $meterHubDetect->invoke($mod) === null);

// MeterHub installiert, aber kein Zaehler mit Funktion "heatpump" zugeordnet.
$GLOBALS['ips']['meterHubInstances'] = [77001];
$GLOBALS['ips']['meterHubFunctions'][77001] = json_encode([
    'instanceID'  => 77001,
    'assignments' => [
        ['function' => 'pv', 'label' => 'PV-Erzeugung', 'powerID' => 88001, 'energyImportID' => 0, 'energyExportID' => 88002],
    ],
]);
check('MeterHub ohne Waermepumpen-Zuordnung: keine Zuordnung', $meterHubDetect->invoke($mod) === null);

// MeterHub mit Waermepumpen-Zuordnung (Leistung + Energie).
$GLOBALS['ips']['meterHubFunctions'][77001] = json_encode([
    'instanceID'  => 77001,
    'assignments' => [
        ['function' => 'pv', 'label' => 'PV-Erzeugung', 'powerID' => 88001, 'energyImportID' => 0, 'energyExportID' => 88002],
        ['function' => 'heatpump', 'label' => 'Wärmepumpe — Wirkarbeit Bezug', 'powerID' => 88010, 'energyImportID' => 88011, 'energyExportID' => 0],
    ],
]);
$found = $meterHubDetect->invoke($mod);
check('MeterHub-Zuordnung gefunden', $found !== null);
check('Gefundene powerID stimmt', ($found['powerID'] ?? null) === 88010);
check('Gefundene energyID stimmt (energyImportID)', ($found['energyID'] ?? null) === 88011);
check('Gefundenes label stimmt', ($found['label'] ?? '') === 'Wärmepumpe — Wirkarbeit Bezug');
check('Gefundene instanceID stimmt', ($found['instanceID'] ?? null) === 77001);

// GetConfigurationForm() zeigt den Vorschlag an, solange Ext_PowerVariable/
// Ext_EnergyVariable noch 0 sind (kein Ueberreden nach manueller Verknuepfung).
$formJson = json_decode($mod->GetConfigurationForm(), true);
$suggestion = findFormElement($formJson['elements'], 'MeterHubSuggestion');
$adoptBtn   = findFormElement($formJson['elements'], 'MeterHubAdoptButton');
check('Vorschlag sichtbar', ($suggestion['visible'] ?? false) === true);
check('Vorschlag nennt den MeterHub-Zaehlernamen', strpos($suggestion['caption'] ?? '', 'Wärmepumpe — Wirkarbeit Bezug') !== false);
check('Uebernehmen-Schaltflaeche sichtbar', ($adoptBtn['visible'] ?? false) === true);

// Uebernahme per Klick -> Store-Review-Fund (HeishaMon, 28.09.2026):
// IPS_SetProperty()+ApplyChanges() gefolgt von UpdateFormField() ist
// wirkungslos (ApplyChanges laedt das offene Formular neu). Deshalb jetzt
// NUR noch ein Vorschlag im offenen Formular (UpdateFormField 'value'),
// keine automatische Persistierung mehr -- der Nutzer speichert selbst per
// "Änderungen übernehmen" (Ext_PowerVariable/Ext_EnergyVariable sind echte
// RegisterProperty-Felder, der generische Knopf kann sie also speichern).
$GLOBALS['ips']['applied'] = false;
$GLOBALS['ips']['formFieldUpdates'] = [];
$mod->AdoptMeterHubAssignment();
check('Ext_PowerVariable NICHT automatisch persistiert (nur Formularvorschlag)', ($GLOBALS['ips']['properties']['Ext_PowerVariable'] ?? 0) === 0);
check('Ext_EnergyVariable NICHT automatisch persistiert (nur Formularvorschlag)', ($GLOBALS['ips']['properties']['Ext_EnergyVariable'] ?? 0) === 0);
check('Kein IPS_ApplyChanges() mehr (Store-Review-Fund)', ($GLOBALS['ips']['applied'] ?? false) === false);
check('Ext_PowerVariable-Wert im offenen Formular vorgeschlagen', ($GLOBALS['ips']['formFieldUpdates']['Ext_PowerVariable']['value'] ?? null) === 88010);
check('Ext_EnergyVariable-Wert im offenen Formular vorgeschlagen', ($GLOBALS['ips']['formFieldUpdates']['Ext_EnergyVariable']['value'] ?? null) === 88011);
check('Erfolgsmeldung im Formular', strpos($GLOBALS['ips']['formFieldUpdates']['MeterHubResult']['caption'] ?? '', '✅') === 0);
check('Erfolgsmeldung verweist auf "Änderungen übernehmen"', strpos($GLOBALS['ips']['formFieldUpdates']['MeterHubResult']['caption'] ?? '', 'Änderungen übernehmen') !== false);
check('Vorschlag nach Uebernahme ausgeblendet', ($GLOBALS['ips']['formFieldUpdates']['MeterHubSuggestion']['visible'] ?? true) === false);

// Formular zeigt den Vorschlag weiterhin an, solange die Properties nicht
// tatsaechlich per "Änderungen übernehmen" gespeichert wurden (anders als
// vorher, wo AdoptMeterHubAssignment() selbst schon persistiert hatte).
$formJson2 = json_decode($mod->GetConfigurationForm(), true);
$suggestion2 = findFormElement($formJson2['elements'], 'MeterHubSuggestion');
check('Vorschlag bleibt sichtbar, bis der Nutzer selbst speichert', ($suggestion2['visible'] ?? false) === true);

// Erst die tatsaechliche (simulierte) Speicherung durch den Nutzer laesst
// den Vorschlag beim naechsten Formular-Aufbau verschwinden.
$GLOBALS['ips']['properties']['Ext_PowerVariable'] = 88010;
$GLOBALS['ips']['properties']['Ext_EnergyVariable'] = 88011;
$formJson2b = json_decode($mod->GetConfigurationForm(), true);
$suggestion2b = findFormElement($formJson2b['elements'], 'MeterHubSuggestion');
check('Kein erneuter Vorschlag nach tatsaechlicher Speicherung', ($suggestion2b['visible'] ?? false) === false);

// Aufraeumen fuer nachfolgende Bloecke.
foreach (['Ext_PowerVariable', 'Ext_EnergyVariable'] as $extProp) {
    $GLOBALS['ips']['properties'][$extProp] = 0;
}

// Nur Energie zugeordnet (kein Momentanleistungs-Kanal) -> nur EnergyID-Feld
// im offenen Formular vorgeschlagen, PowerVariable-Feld unangetastet.
$GLOBALS['ips']['meterHubFunctions'][77001] = json_encode([
    'instanceID'  => 77001,
    'assignments' => [
        ['function' => 'heatpump', 'label' => 'Wärmepumpe', 'powerID' => 0, 'energyImportID' => 88020, 'energyExportID' => 0],
    ],
]);
$GLOBALS['ips']['formFieldUpdates'] = [];
$mod->AdoptMeterHubAssignment();
check('Nur Energie: Ext_PowerVariable-Feld NICHT vorgeschlagen (keine Momentanleistung gefunden)', !isset($GLOBALS['ips']['formFieldUpdates']['Ext_PowerVariable']));
check('Nur Energie: Ext_EnergyVariable-Wert im offenen Formular vorgeschlagen', ($GLOBALS['ips']['formFieldUpdates']['Ext_EnergyVariable']['value'] ?? null) === 88020);
foreach (['Ext_PowerVariable', 'Ext_EnergyVariable'] as $extProp) {
    $GLOBALS['ips']['properties'][$extProp] = 0;
}

// Keine Zuordnung (mehr) gefunden -> Fehlermeldung statt Aenderung.
$GLOBALS['ips']['meterHubInstances'] = [];
$GLOBALS['ips']['formFieldUpdates'] = [];
$mod->AdoptMeterHubAssignment();
check('Ohne Fund: keine Property geaendert', ($GLOBALS['ips']['properties']['Ext_PowerVariable'] ?? 0) === 0);
check('Ohne Fund: Fehlermeldung im Formular', strpos($GLOBALS['ips']['formFieldUpdates']['MeterHubResult']['caption'] ?? '', '❌') === 0);

// Aufraeumen fuer nachfolgende Bloecke.
$GLOBALS['ips']['meterHubInstances'] = [];
$GLOBALS['ips']['meterHubFunctions'] = [];

// ---------------------------------------------------------------------------
echo "Block 4f: HeishaMon-Koexistenz -- Hinweis + Steuersperre (13.09.2026)\n";
// ---------------------------------------------------------------------------

$heishaWarning = new ReflectionMethod(WPHub::class, 'heishaMonCoexistenceWarning');
$heishaWarning->setAccessible(true);

// Keine HeishaMon-Instanz im System -> kein Hinweis.
$GLOBALS['ips']['heishaMonInstances'] = [];
$GLOBALS['ips']['heishaMonInstanceStatus'] = [];
check('Ohne HeishaMon-Instanz: kein Hinweis', $heishaWarning->invoke($mod) === null);

// HeishaMon-Instanz vorhanden, aber inaktiv (InstanceStatus 104) -> kein Hinweis.
$GLOBALS['ips']['heishaMonInstances'] = [99401];
$GLOBALS['ips']['heishaMonInstanceStatus'] = [99401 => 104];
check('Inaktive HeishaMon-Instanz: kein Hinweis', $heishaWarning->invoke($mod) === null);

// HeishaMon-Instanz aktiv (InstanceStatus 102) -> reiner Vorschlag (ℹ️, seit
// der EMS-Praezisierung KEINE eigene Blockade mehr) mit Instanz-ID.
$GLOBALS['ips']['heishaMonInstanceStatus'] = [99401 => 102];
$warning = $heishaWarning->invoke($mod);
check('Aktive HeishaMon-Instanz: Hinweis erscheint', $warning !== null && strpos($warning, 'ℹ️') === 0, $warning ?? 'null');
check('Hinweis nennt die Instanz-ID', strpos($warning ?? '', '#99401') !== false, $warning ?? 'null');

// GetConfigurationForm() zeigt den Hinweis ganz oben (vor allen anderen Elementen).
$formWithWarning = json_decode($mod->GetConfigurationForm(), true);
check('Hinweis steht an erster Stelle im Formular', ($formWithWarning['elements'][0]['caption'] ?? '') === $warning);
$GLOBALS['ips']['heishaMonInstances'] = [];
$GLOBALS['ips']['heishaMonInstanceStatus'] = [];

// ---------------------------------------------------------------------------
echo "Block 4g: Steuerhoheit je Geraet (managedBy, contractVersion 1.19)\n";
// ---------------------------------------------------------------------------

$deviceManagedBy = new ReflectionMethod(WPHub::class, 'deviceManagedBy');
$deviceManagedBy->setAccessible(true);

$resetOwner($mod);
// Unbekannt/leer -> Standard 'wphub'.
$GLOBALS['ips']['properties']['DeviceManagedBy'] = '{}'; $resetOwner($mod);
check('deviceManagedBy() ohne Eintrag: Standard wphub', $deviceManagedBy->invoke($mod, $prefix) === 'wphub');

// Ungueltiger Wert -> faellt sicher auf Standard zurueck (kein Fremdwort haengt fest).
$GLOBALS['ips']['properties']['DeviceManagedBy'] = json_encode([$prefix => 'irgendwas']);
check('deviceManagedBy() mit ungueltigem Wert: Standard wphub', $deviceManagedBy->invoke($mod, $prefix) === 'wphub');

// Bestand: die alte Eigenschaft gilt, solange nichts ueber das Formular gesetzt wurde.
$GLOBALS['ips']['properties']['DeviceManagedBy'] = json_encode([$prefix => 'other']);
check('Bestand: ohne Attribut gilt die alte Eigenschaft DeviceManagedBy', $deviceManagedBy->invoke($mod, $prefix) === 'other');
$GLOBALS['ips']['applied'] = false;
$propertyBefore = $GLOBALS['ips']['properties']['DeviceManagedBy'];
// SetManagedBy() persistiert einen gueltigen Wert.
$mod->SetManagedBy($prefix, 'heishamon');
check('SetManagedBy() persistiert gueltigen Wert', $deviceManagedBy->invoke($mod, $prefix) === 'heishamon');
check('SetManagedBy() schreibt keine Eigenschaft und ruft kein ApplyChanges auf (Store-Richtlinie)', ($GLOBALS['ips']['applied'] ?? false) === false && $GLOBALS['ips']['properties']['DeviceManagedBy'] === $propertyBefore);

// SetManagedBy() mit ungueltigem Wert faellt auf den Standard zurueck, statt
// Muell in die Property zu schreiben.
$mod->SetManagedBy($prefix, 'quatsch');
check('SetManagedBy() mit ungueltigem Wert: faellt auf Standard zurueck', $deviceManagedBy->invoke($mod, $prefix) === 'wphub');

// GetFunctions() liefert managedBy je Geraet, contractVersion 1.19.
$mod->SetManagedBy($prefix, 'heishamon');
$fManaged = $mod->GetFunctions()[0] ?? [];
check('contractVersion = 1.19', ($fManaged['contractVersion'] ?? '') === '1.19');
check('GetFunctions() liefert managedBy=heishamon', ($fManaged['managedBy'] ?? '') === 'heishamon');
$mod->SetManagedBy($prefix, 'wphub');
$fDefault = $mod->GetFunctions()[0] ?? [];
check('GetFunctions() liefert managedBy=wphub (Standard)', ($fDefault['managedBy'] ?? '') === 'wphub');

// Steuersperre: maintainDeviceVariables() deaktiviert die Steuerelemente
// (DisableAction statt EnableAction), wenn managedBy != 'wphub' fuer DIESES
// Geraet, und aktiviert sie wieder, sobald es zurueckgesetzt wird.
$maintainVars = new ReflectionMethod(WPHub::class, 'maintainDeviceVariables');
$maintainVars->setAccessible(true);
$statusFixture = ['quietMode' => 1, 'powerful' => 0];
$mod->SetManagedBy($prefix, 'heishamon');
$maintainVars->invoke($mod, $prefix, 'Heizung', ['tankStatus' => null], true, $statusFixture, null);
check('managedBy=heishamon: Flüsterbetrieb-Steuerung deaktiviert', ($GLOBALS['ips']['variables'][$prefix . 'Fluesterbetrieb']['actionEnabled'] ?? true) === false);

$mod->SetManagedBy($prefix, 'wphub');
$maintainVars->invoke($mod, $prefix, 'Heizung', ['tankStatus' => null], true, $statusFixture, null);
check('managedBy=wphub: Flüsterbetrieb-Steuerung wieder aktiviert', ($GLOBALS['ips']['variables'][$prefix . 'Fluesterbetrieb']['actionEnabled'] ?? false) === true);

// GetConfigurationForm() zeigt das Steuerhoheit-Panel je bekanntem Geraet,
// mit dem aktuellen Wert vorausgewaehlt und korrektem onChange-Aufruf.
$formManaged = json_decode($mod->GetConfigurationForm(), true);
$managedByPanel = findFormElement($formManaged['elements'], 'ManagedByPanel');
check('Steuerhoheit-Panel erscheint, sobald ein Geraet bekannt ist', $managedByPanel !== null);
$managedBySelect = findFormElement($formManaged['elements'], 'ManagedBy_' . $prefix);
check('Select fuer das bekannte Geraet vorhanden', $managedBySelect !== null);
check('Select zeigt den aktuellen Wert (wphub)', ($managedBySelect['value'] ?? null) === 'wphub');
check('Select-onChange ruft SetManagedBy mit dem richtigen Praefix', strpos($managedBySelect['onChange'] ?? '', 'WPHUB_SetManagedBy($id, "' . $prefix . '"') === 0, $managedBySelect['onChange'] ?? 'null');

// EMS/Dietmar-Bitte 14.09.2026: Feld-Hilfestellung fuer die vier
// Steuerhoheit-Optionen (bislang nur eine reine Info-Zeile ohne PopupButton,
// im Gegensatz zu den anderen Panels). PopupButton traegt keinen 'name',
// daher direkt im rohen Panel-JSON suchen statt ueber findFormElement().
$managedByPanelJson = json_encode($managedByPanel);
check('Steuerhoheit-Panel hat eine Feldhilfe (PopupButton) zu den vier Optionen', strpos($managedByPanelJson, 'Was bedeuten die vier Steuerhoheit-Optionen?') !== false);

// HeishaMon-Fund 13.09.2026 (live an Instanz #57727 bestaetigt): aktive
// HeishaMon-Instanz + noch nicht explizit gesetzte Steuerhoheit ist eine
// stille Luecke -- muss deutlich markiert werden, nicht nur intern auf
// 'wphub' zurueckfallen.
$deviceManagedByIsExplicit = new ReflectionMethod(WPHub::class, 'deviceManagedByIsExplicit');
$deviceManagedByIsExplicit->setAccessible(true);
$managedByNeedsAttention = new ReflectionMethod(WPHub::class, 'managedByNeedsAttention');
$managedByNeedsAttention->setAccessible(true);

$GLOBALS['ips']['properties']['DeviceManagedBy'] = '{}'; $resetOwner($mod);
check('Ohne gesetzten Wert: deviceManagedByIsExplicit() = false', $deviceManagedByIsExplicit->invoke($mod, $prefix) === false);
$mod->SetManagedBy($prefix, 'wphub');
check('Nach explizitem Setzen (auch auf Standard): deviceManagedByIsExplicit() = true', $deviceManagedByIsExplicit->invoke($mod, $prefix) === true);
$GLOBALS['ips']['properties']['DeviceManagedBy'] = '{}'; $resetOwner($mod);

// Ohne aktive HeishaMon-Instanz: keine Luecke, auch wenn nichts gesetzt ist.
check('managedByNeedsAttention() ohne HeishaMon: leer', $managedByNeedsAttention->invoke($mod) === []);

// Aktive HeishaMon-Instanz + ungesetzte Steuerhoheit -> Geraet erscheint in der Liste.
$GLOBALS['ips']['heishaMonInstances'] = [99401];
$GLOBALS['ips']['heishaMonInstanceStatus'] = [99401 => 102];
$attention = $managedByNeedsAttention->invoke($mod);
check('managedByNeedsAttention() findet das ungesetzte Geraet', $attention === ['Heizung'], json_encode($attention));

// Formular markiert genau dieses Geraet sichtbar.
$formAttention = json_decode($mod->GetConfigurationForm(), true);
$selectAttention = findFormElement($formAttention['elements'], 'ManagedBy_' . $prefix);
check('Select-Caption warnt bei ungesetzter Steuerhoheit', strpos($selectAttention['caption'] ?? '', '⚠️ Noch nicht zugeordnet') === 0, $selectAttention['caption'] ?? 'null');

// Explizit gesetzt (auch auf 'wphub') -> keine Luecke mehr, keine Markierung.
$GLOBALS['ips']['formFieldUpdates'] = [];
$mod->SetManagedBy($prefix, 'wphub');
check('Nach explizitem Setzen: managedByNeedsAttention() leer', $managedByNeedsAttention->invoke($mod) === []);
$formResolved = json_decode($mod->GetConfigurationForm(), true);
$selectResolved = findFormElement($formResolved['elements'], 'ManagedBy_' . $prefix);
check('Select-Caption ohne Warnung nach explizitem Setzen', strpos($selectResolved['caption'] ?? '', '⚠️') === false, $selectResolved['caption'] ?? 'null');

// Ohne ApplyChanges() laedt das Formular nicht neu, die Beschriftung wird deshalb direkt nachgezogen.
check('SetManagedBy() aktualisiert die Beschriftung im offenen Formular', strpos($GLOBALS['ips']['formFieldUpdates']['ManagedBy_' . $prefix]['caption'] ?? '', '⚠️') === false && isset($GLOBALS['ips']['formFieldUpdates']['ManagedBy_' . $prefix]));

$GLOBALS['ips']['heishaMonInstances'] = [];
$GLOBALS['ips']['heishaMonInstanceStatus'] = [];
$GLOBALS['ips']['properties']['DeviceManagedBy'] = '{}'; $resetOwner($mod);

// ---------------------------------------------------------------------------
echo "Block 4h: Formular-Konvention (\"Wozu dieses Modul?\" + \"Über dieses Modul\")\n";
// ---------------------------------------------------------------------------
// SUITE.md "Einheitliche Formular-Optik" Punkt 0 + 5, EMS-Anstoss 14.09.2026.

$formPurpose = json_decode($mod->GetConfigurationForm(), true);
$purposePanel = findFormElement($formPurpose['elements'], 'PurposeIntroPanel');
check('"Wozu dieses Modul?"-Panel vorhanden', $purposePanel !== null);
check('Panel ist standardmaessig aufgeklappt', ($purposePanel['expanded'] ?? false) === true);
check('Panel-Caption korrekt', ($purposePanel['caption'] ?? '') === '👋  Wozu dieses Modul?');
check('Panel steht vor dem "Neu in Version"-Panel', array_search('PurposeIntroPanel', array_column($formPurpose['elements'], 'name'), true)
    < array_search('NewsPanel', array_column($formPurpose['elements'], 'name'), true));

$mod->AckPurposeIntro();
$getAttrBool = new ReflectionMethod(WPHub::class, 'ReadAttributeBoolean');
$getAttrBool->setAccessible(true);
check('AckPurposeIntro() setzt PurposeIntroGone', $getAttrBool->invoke($mod, 'PurposeIntroGone') === true);
$formAfterAck = json_decode($mod->GetConfigurationForm(), true);
check('Panel erscheint nach Bestaetigen nicht mehr', findFormElement($formAfterAck['elements'], 'PurposeIntroPanel') === null);

// "Über dieses Modul" -- ganz unten, nicht dismissible, eingeklappt.
$licenseHint = end($formAfterAck['elements']);
check('"Über dieses Modul" steht ganz unten', ($licenseHint['caption'] ?? '') === '🧡  Über dieses Modul');
check('"Über dieses Modul" ist eingeklappt', ($licenseHint['expanded'] ?? true) === false);
check('"Über dieses Modul" hat kein "name" (nicht dismissible)', !isset($licenseHint['name']));
$licenseButton = null;
$paypalButton = null;
foreach ($licenseHint['items'] as $item) {
    if (($item['caption'] ?? '') === 'Lizenztext ansehen') {
        $licenseButton = $item;
    }
    if (($item['caption'] ?? '') === '☕  Spenden via PayPal') {
        $paypalButton = $item;
    }
}
check('Lizenz-Knopf vorhanden mit link=true (Stolperfalle 01.09.2026)', $licenseButton !== null && ($licenseButton['link'] ?? false) === true);
check('Lizenz-Knopf-onClick ist ein echo (nicht die URL direkt in link)', strpos($licenseButton['onClick'] ?? '', "echo 'https://github.com/DG65/NRGWPHub/blob/main/LICENSE'") === 0, $licenseButton['onClick'] ?? 'null');
check('PayPal-Knopf vorhanden mit link=true', $paypalButton !== null && ($paypalButton['link'] ?? false) === true);
check('PayPal-Knopf-onClick ist ein echo', strpos($paypalButton['onClick'] ?? '', "echo 'https://paypal.me/DietmarGureth'") === 0, $paypalButton['onClick'] ?? 'null');

// Forum-Hinweis -- seit 16.09.2026 live (echter Thread-Link), einmalig
// dismissible, steht nach den Fachpanels und vor "Über dieses Modul".
$formForum = json_decode($mod->GetConfigurationForm(), true);
$forumPanel = findFormElement($formForum['elements'], 'ForumHintPanel');
check('Forum-Hinweis-Panel vorhanden', $forumPanel !== null);
check('Forum-Hinweis-Caption korrekt', ($forumPanel['caption'] ?? '') === '💬  Feedback im Symcon-Forum');
$forumIndex = array_search('ForumHintPanel', array_column($formForum['elements'], 'name'), true);
check('Forum-Hinweis steht vor "Über dieses Modul" (letztes Element)', $forumIndex !== false && $forumIndex < count($formForum['elements']) - 1);
$forumButton = null;
foreach (($forumPanel['items'] ?? []) as $item) {
    if (($item['caption'] ?? '') === 'Zum Forums-Thread') {
        $forumButton = $item;
    }
}
check('Forum-Knopf vorhanden mit link=true', $forumButton !== null && ($forumButton['link'] ?? false) === true);
check('Forum-Knopf-onClick ist ein echo auf den echten Thread-Link', strpos($forumButton['onClick'] ?? '', "echo 'https://community.symcon.de/t/modul-nrg-stack-wphub-") === 0, $forumButton['onClick'] ?? 'null');

$mod->AckForumHint();
check('AckForumHint() setzt ForumHintGone', $getAttrBool->invoke($mod, 'ForumHintGone') === true);
$formAfterForumAck = json_decode($mod->GetConfigurationForm(), true);
check('Forum-Hinweis-Panel erscheint nach Bestaetigen nicht mehr', findFormElement($formAfterForumAck['elements'], 'ForumHintPanel') === null);

// ---------------------------------------------------------------------------
echo "Block 4i: Formular-Aufbau (SUITE.md 3a)\n";
// ---------------------------------------------------------------------------
$layoutNames = fn (array $form) => array_values(array_filter(array_column($form['elements'], 'name'), fn ($n) => $n !== null));
$GLOBALS['ips']['properties']['Manufacturer'] = 'panasonic';
$GLOBALS['ips']['properties']['FormLayout'] = '[]';
$setAttr->invoke($mod, 'CC_DeviceList', '[]');
$setAttr->invoke($mod, 'VAI_DeviceList', '[]');
$fLayoutStd = json_decode($mod->GetConfigurationForm(), true);
$stdNames = $layoutNames($fLayoutStd);
check('Aufbau: Standardreihenfolge der Fachpanels (ohne Geraet kein Steuerhoheit-Panel)', array_slice($stdNames, array_search('GeneralPanel', $stdNames, true), 6) === ['GeneralPanel', 'ManufacturerPanel', 'PanasonicPanel', 'VaillantPanel', 'KronotermPanel', 'ExtSensorsPanel'], json_encode($stdNames));
$posLayout = array_search('LayoutPanel', $stdNames, true);
check('Aufbau: Panel "Formular: Aufbau" steht direkt nach den Fachpanels', $posLayout === array_search('ExtSensorsPanel', $stdNames, true) + 1, json_encode($stdNames));
$layoutPanel = findFormElement($fLayoutStd['elements'], 'LayoutPanel');
check('Aufbau: Panel ist eingeklappt', ($layoutPanel['expanded'] ?? true) === false);
$forumIdx = array_search('ForumHintPanel', array_column($fLayoutStd['elements'], 'name'), true);
$layoutIdx = array_search('LayoutPanel', array_column($fLayoutStd['elements'], 'name'), true);
check('Aufbau: Panel steht VOR dem Forum-Hinweis', $forumIdx === false || $layoutIdx < $forumIdx);
$lastEl = end($fLayoutStd['elements']);
check('Aufbau: "Über dieses Modul" bleibt ganz unten', ($lastEl['caption'] ?? '') === '🧡  Über dieses Modul');
$dokuAt = null;
$generalAt = null;
foreach ($fLayoutStd['elements'] as $i => $el) {
    if (($el['caption'] ?? '') === '📖 Documentation & help') {
        $dokuAt = $i;
    }
    if (($el['name'] ?? null) === 'GeneralPanel') {
        $generalAt = $i;
    }
}
check('Aufbau: Doku-Panel bleibt oben vor den Fachpanels', $dokuAt !== null && $generalAt !== null && $dokuAt < $generalAt, json_encode([$dokuAt, $generalAt]));
$layoutList = findFormElement($fLayoutStd['elements'], 'FormLayout');
check('Aufbau: Liste hat eine Zeile je Fachpanel (6 ohne Geraet)', count($layoutList['values'] ?? []) === 6, (string)count($layoutList['values'] ?? []));
check('Aufbau: Schluesselspalte unsichtbar mit save:true', ($layoutList['columns'][1]['name'] ?? '') === 'Key' && ($layoutList['columns'][1]['save'] ?? false) === true && ($layoutList['columns'][1]['visible'] ?? true) === false);
check('Aufbau: Standard-Position je Zeile = laufende Nummer', array_column($layoutList['values'], 'Pos') === [1, 2, 3, 4, 5, 6]);

// Position: Zeile "ext" nach vorn, "general" ans Ende
$GLOBALS['ips']['properties']['FormLayout'] = json_encode([
    ['Key' => 'ext', 'Panel' => 'x', 'Opened' => false, 'Closed' => false, 'Hidden' => false, 'Pos' => 1],
    ['Key' => 'general', 'Panel' => 'x', 'Opened' => false, 'Closed' => false, 'Hidden' => false, 'Pos' => 50],
]);
$fMoved = json_decode($mod->GetConfigurationForm(), true);
$movedNames = $layoutNames($fMoved);
$firstFach = array_values(array_filter($movedNames, fn ($n) => in_array($n, ['GeneralPanel', 'ManufacturerPanel', 'PanasonicPanel', 'VaillantPanel', 'KronotermPanel', 'ExtSensorsPanel'], true)));
check('Aufbau: Position 1 zieht ein Panel nach vorn, Position 50 ans Ende', $firstFach[0] === 'ExtSensorsPanel' && end($firstFach) === 'GeneralPanel', json_encode($firstFach));

// Aufklapp-Zustand
$GLOBALS['ips']['properties']['FormLayout'] = json_encode([
    ['Key' => 'general', 'Opened' => false, 'Closed' => true, 'Hidden' => false, 'Pos' => 1],
    ['Key' => 'ext', 'Opened' => true, 'Closed' => false, 'Hidden' => false, 'Pos' => 5],
]);
$fOpen = json_decode($mod->GetConfigurationForm(), true);
check('Aufbau: "Zugeklappt" klappt ein standardmaessig aufgeklapptes Panel zu', findFormElement($fOpen['elements'], 'GeneralPanel')['expanded'] === false);
check('Aufbau: "Aufgeklappt" klappt ein standardmaessig zugeklapptes Panel auf', findFormElement($fOpen['elements'], 'ExtSensorsPanel')['expanded'] === true);
check('Aufbau: ohne Haken bleibt der Standard (Hersteller-Panel weiter aufgeklappt)', findFormElement($fOpen['elements'], 'ManufacturerPanel')['expanded'] === true);

// Ausgeblendet = visible:false, Panel bleibt im Formular
$GLOBALS['ips']['properties']['FormLayout'] = json_encode([
    ['Key' => 'ext', 'Opened' => false, 'Closed' => false, 'Hidden' => true, 'Pos' => 5],
]);
$fHidden = json_decode($mod->GetConfigurationForm(), true);
$hiddenExt = findFormElement($fHidden['elements'], 'ExtSensorsPanel');
check('Aufbau: Ausgeblendet heisst visible:false, Panel bleibt im Formular', $hiddenExt !== null && ($hiddenExt['visible'] ?? true) === false);
check('Aufbau: Felder eines ausgeblendeten Panels bleiben erhalten (Ext_PowerVariable)', findFormElement($fHidden['elements'], 'Ext_PowerVariable') !== null);
check('Aufbau: Caption zaehlt ausgeblendete Bereiche', strpos(findFormElement($fHidden['elements'], 'LayoutPanel')['caption'], '(1 ausgeblendet)') !== false);
$layoutItems = findFormElement($fHidden['elements'], 'LayoutPanel')['items'];
check('Aufbau: Hinweiszeile nennt den ausgeblendeten Bereich', strpos($layoutItems[0]['caption'] ?? '', 'Externe Sensoren') !== false, $layoutItems[0]['caption'] ?? 'null');

// Widerspruch: ausgeblendet vor zugeklappt vor aufgeklappt
$GLOBALS['ips']['properties']['FormLayout'] = json_encode([
    ['Key' => 'general', 'Opened' => true, 'Closed' => true, 'Hidden' => true, 'Pos' => 1],
    ['Key' => 'ext', 'Opened' => true, 'Closed' => true, 'Hidden' => false, 'Pos' => 5],
]);
$fConflict = json_decode($mod->GetConfigurationForm(), true);
check('Aufbau: Widerspruch -> ausgeblendet gewinnt', (findFormElement($fConflict['elements'], 'GeneralPanel')['visible'] ?? true) === false);
check('Aufbau: Widerspruch zugeklappt/aufgeklappt -> zugeklappt gewinnt', findFormElement($fConflict['elements'], 'ExtSensorsPanel')['expanded'] === false);

// Rueckfall: unbekannte Schluessel/kaputte Eintraege
$GLOBALS['ips']['properties']['FormLayout'] = json_encode([['Key' => 'gibt-es-nicht', 'Hidden' => true, 'Pos' => 1], 'kaputt', ['ohneKey' => 1]]);
$fFallback = json_decode($mod->GetConfigurationForm(), true);
check('Aufbau: unbekannte Schluessel fallen auf Standardreihenfolge zurueck', $layoutNames($fFallback) === $stdNames, json_encode($layoutNames($fFallback)));
$GLOBALS['ips']['properties']['FormLayout'] = 'kein json';
$fBroken = json_decode($mod->GetConfigurationForm(), true);
check('Aufbau: ungueltiges JSON in der Property -> Standard, kein Absturz', $layoutNames($fBroken) === $stdNames);

// Zusammenspiel mit der Hersteller-Wahl: ausgeblendet darf nie zeigen, was der Hersteller ausblendet
$GLOBALS['ips']['properties']['FormLayout'] = '[]';
$GLOBALS['ips']['properties']['Manufacturer'] = 'vaillant';
$fVai = json_decode($mod->GetConfigurationForm(), true);
check('Aufbau: Hersteller Vaillant -> Panasonic-Panel bleibt unsichtbar', (findFormElement($fVai['elements'], 'PanasonicPanel')['visible'] ?? true) === false);
check('Aufbau: Hersteller Vaillant -> Vaillant-Panel sichtbar', (findFormElement($fVai['elements'], 'VaillantPanel')['visible'] ?? true) === true);
$GLOBALS['ips']['properties']['FormLayout'] = json_encode([['Key' => 'vaillant', 'Hidden' => true, 'Pos' => 4], ['Key' => 'panasonic', 'Opened' => true, 'Pos' => 3]]);
$fVaiHidden = json_decode($mod->GetConfigurationForm(), true);
check('Aufbau: Vaillant-Panel ausgeblendet -> unsichtbar', (findFormElement($fVaiHidden['elements'], 'VaillantPanel')['visible'] ?? true) === false);
check('Aufbau: "Aufgeklappt" macht ein durch den Hersteller ausgeblendetes Panel NICHT sichtbar', (findFormElement($fVaiHidden['elements'], 'PanasonicPanel')['visible'] ?? true) === false);
$GLOBALS['ips']['properties']['Manufacturer'] = 'panasonic';

// Steuerhoheit-Panel nimmt am Aufbau teil, sobald ein Geraet bekannt ist
$GLOBALS['ips']['properties']['FormLayout'] = '[]';
$setAttr->invoke($mod, 'CC_DeviceList', json_encode([['guid' => 'g1', 'name' => 'WP', 'prefix' => 'HPAUFB_', 'reachable' => true]]));
$fManaged = json_decode($mod->GetConfigurationForm(), true);
check('Aufbau: mit Geraet erscheint "Steuerhoheit" als siebtes Fachpanel in der Liste', count(findFormElement($fManaged['elements'], 'FormLayout')['values']) === 7);
check('Aufbau: Steuerhoheit steht direkt hinter "Allgemein"', array_search('ManagedByPanel', $layoutNames($fManaged), true) === array_search('GeneralPanel', $layoutNames($fManaged), true) + 1);
$setAttr->invoke($mod, 'CC_DeviceList', '[]');

// Reset-Knopf: Klartext, setzt Liste per UpdateFormField, keine Selbstpersistenz
$GLOBALS['ips']['formFieldUpdates'] = [];
$GLOBALS['ips']['applied'] = false;
$propsBeforeReset = $GLOBALS['ips']['properties']['FormLayout'];
$resetText = $mod->ResetFormLayout();
check('Aufbau: ResetFormLayout() gibt Klartext mit Hinweis auf "Übernehmen" zurueck', strpos($resetText, 'Übernehmen') !== false, $resetText);
$resetRows = json_decode($GLOBALS['ips']['formFieldUpdates']['FormLayout']['values'] ?? '[]', true);
check('Aufbau: Reset setzt alle Zeilen auf Standard (keine Haken, Position 1..n)', count($resetRows) === 6 && array_column($resetRows, 'Pos') === [1, 2, 3, 4, 5, 6] && !array_filter($resetRows, fn ($r) => $r['Opened'] || $r['Closed'] || $r['Hidden']));
check('Aufbau: Reset speichert nichts selbst (Property unveraendert, kein ApplyChanges)', $GLOBALS['ips']['properties']['FormLayout'] === $propsBeforeReset && $GLOBALS['ips']['applied'] === false);
check('Aufbau: Reset-Knopf im Panel ruft WPHUB_ResetFormLayout auf', (function () use ($fLayoutStd) {
    foreach (findFormElement($fLayoutStd['elements'], 'LayoutPanel')['items'] as $it) {
        if (($it['type'] ?? '') === 'Button') {
            return $it['onClick'] === 'echo WPHUB_ResetFormLayout($id);';
        }
    }
    return false;
})());
$GLOBALS['ips']['properties']['FormLayout'] = '[]';
check('Aufbau: "Neu"-Panel nennt den Formular-Aufbau', (function () use ($mod) {
    $f = json_decode($mod->GetConfigurationForm(), true);
    $n = findFormElement($f['elements'], 'NewsPanel');
    return $n !== null && strpos(json_encode($n, JSON_UNESCAPED_UNICODE), 'Formular-Aufbau selbst wählen') !== false;
})());

// ---------------------------------------------------------------------------
echo "Block 6: Hersteller-Auswahl (Manufacturer) + Vaillant myVAILLANT\n";
// ---------------------------------------------------------------------------
// Dietmar-Anstoss 14.09.2026 "andere WP-Hersteller mitnehmen": Manufacturer-
// Select schaltet Formular-Panel + Treiber-Logik um (Muster InverterHub).
// Vaillant ist ein paralleler, bewusst schmaler Zweig (nur lesend, siehe
// VaillantClient.php) -- eigene Geraeteliste/eigenes Token, Panasonic bleibt
// dabei unangetastet (Block 1-4 oben liefen bereits alle unveraendert gruen).

$isVaillant = new ReflectionMethod(WPHub::class, 'isVaillant');
$isVaillant->setAccessible(true);
$readDeviceList = new ReflectionMethod(WPHub::class, 'readDeviceList');
$readDeviceList->setAccessible(true);
$refreshDevicesVaillant = new ReflectionMethod(WPHub::class, 'refreshDevicesVaillant');
$refreshDevicesVaillant->setAccessible(true);
$maintainVarsVaillant = new ReflectionMethod(WPHub::class, 'maintainDeviceVariablesVaillant');
$maintainVarsVaillant->setAccessible(true);
$vaillantTokenBundle = new ReflectionMethod(WPHub::class, 'vaillantTokenBundle');
$vaillantTokenBundle->setAccessible(true);

check('Manufacturer-Standard ist Panasonic', $GLOBALS['ips']['properties']['Manufacturer'] === 'panasonic');
check('isVaillant() ist bei Panasonic-Standard false', $isVaillant->invoke($mod) === false);

// Geraetelisten sind je Hersteller getrennt -- Umschalten verliert nichts
// und mischt nichts (kein gemeinsames Attribut).
$setAttr->invoke($mod, 'CC_DeviceList', json_encode([['prefix' => 'HPPANA01_', 'name' => 'Panasonic-WP']]));
$setAttr->invoke($mod, 'VAI_DeviceList', json_encode([['prefix' => 'HPVAI001_', 'name' => 'Vaillant-WP']]));
check('readDeviceList() liest bei Panasonic CC_DeviceList', $readDeviceList->invoke($mod)[0]['name'] === 'Panasonic-WP');
$GLOBALS['ips']['properties']['Manufacturer'] = 'vaillant';
check('isVaillant() ist nach Umschalten true', $isVaillant->invoke($mod) === true);
check('readDeviceList() liest bei Vaillant VAI_DeviceList (getrennt von Panasonic)', $readDeviceList->invoke($mod)[0]['name'] === 'Vaillant-WP');

// GetConfigurationForm() zeigt nur das zum Hersteller passende Anmelde-Panel.
$formVai = json_decode($mod->GetConfigurationForm(), true);
check('Bei Vaillant: VaillantPanel sichtbar', findFormElement($formVai['elements'], 'VaillantPanel')['visible'] === true);
check('Bei Vaillant: PanasonicPanel ausgeblendet', findFormElement($formVai['elements'], 'PanasonicPanel')['visible'] === false);
$GLOBALS['ips']['properties']['Manufacturer'] = 'panasonic';
$formPana = json_decode($mod->GetConfigurationForm(), true);
check('Bei Panasonic: PanasonicPanel sichtbar', findFormElement($formPana['elements'], 'PanasonicPanel')['visible'] === true);
check('Bei Panasonic: VaillantPanel ausgeblendet', findFormElement($formPana['elements'], 'VaillantPanel')['visible'] === false);
$GLOBALS['ips']['properties']['Manufacturer'] = 'vaillant';

// ALTCHA-Loeser (myVAILLANT-Login-Huerde) -- synthetische Challenge mit
// kleinem Kostenfaktor + 1-Byte-Praefix, damit der Test schnell bleibt.
// Erfolg wird durch tatsaechliches Nachrechnen bestaetigt, nicht nur durch
// "kein Fehler".
$vaiClientForAltcha = new FakeVaillant('germany');
$challenge = [
    'parameters' => [
        'algorithm' => 'PBKDF2/SHA-256', 'cost' => 50, 'keyLength' => 8,
        'keyPrefix' => '00', 'nonce' => bin2hex('test-nonce-123456'), 'salt' => bin2hex('test-salt'),
    ],
    'signature' => 'fake-signature-fuer-den-test',
];
$solved = $vaiClientForAltcha->solveAltchaChallenge($challenge);
check('solveAltchaChallenge() liefert eine Loesung', $solved !== null);
if ($solved !== null) {
    $payload = json_decode(base64_decode($solved), true);
    check('Loesung ist gueltiges JSON mit counter/derivedKey', is_array($payload) && isset($payload['solution']['counter'], $payload['solution']['derivedKey']));
    // Nachrechnen: der gemeldete counter muss WIRKLICH einen Schluessel mit
    // dem geforderten Praefix ergeben (Korrektheit, nicht nur Plausibilitaet).
    $nonce = hex2bin($challenge['parameters']['nonce']);
    $salt = hex2bin($challenge['parameters']['salt']);
    $recomputed = bin2hex(hash_pbkdf2('sha256', $nonce . pack('N', $payload['solution']['counter']), $salt, 50, 8, true));
    check('Nachgerechneter Schluessel beginnt mit dem geforderten Praefix (00)', strpos($recomputed, '00') === 0, $recomputed);
    check('Nachgerechneter Schluessel stimmt mit der gemeldeten derivedKey ueberein', $recomputed === $payload['solution']['derivedKey']);
}

// firstValidTemperature(): reine Auswahllogik direkt getestet -- der erste
// GUELTIGE Kandidat gewinnt, in der uebergebenen Reihenfolge (tli vor
// vrc700), ungueltige/fehlende Kandidaten werden uebersprungen.
$firstValidTemp = new ReflectionMethod(WPHub::class, 'firstValidTemperature');
$firstValidTemp->setAccessible(true);
check('firstValidTemperature(): erster Kandidat gewinnt, wenn mehrere gueltig sind', $firstValidTemp->invoke($mod, [11.0, 22.0]) === 11.0);
check('firstValidTemperature(): null-Kandidat wird uebersprungen, naechster gueltiger gewinnt', $firstValidTemp->invoke($mod, [null, 22.0]) === 22.0);
check('firstValidTemperature(): ungueltiger (ausserhalb Temperaturbereich) Kandidat wird uebersprungen', $firstValidTemp->invoke($mod, [999.0, 22.0]) === 22.0);
check('firstValidTemperature(): kein gueltiger Kandidat -> null', $firstValidTemp->invoke($mod, [null, 999.0]) === null);

// listEntryAt(): direkte Auswahl per Array-Position (Heizkreis 2 = Index 1),
// nicht ueber das 'index'-Feld im Element selbst (siehe Kommentar an der
// Methode -- 'index' kann fachlich etwas anderes sein, z. B. dhw[0].index=255).
$listEntryAt = new ReflectionMethod(WPHub::class, 'listEntryAt');
$listEntryAt->setAccessible(true);
$firstListEntry = new ReflectionMethod(WPHub::class, 'firstListEntry');
$firstListEntry->setAccessible(true);
$twoCircuits = ['state' => ['circuits' => [['index' => 0, 'v' => 'erster'], ['index' => 1, 'v' => 'zweiter']]]];
check('listEntryAt(): Index 0 liefert das erste Element', $listEntryAt->invoke($mod, $twoCircuits, 0, 'state', 'circuits')['v'] === 'erster');
check('listEntryAt(): Index 1 liefert das zweite Element (nicht ueber dessen "index"-Feld gesucht)', $listEntryAt->invoke($mod, $twoCircuits, 1, 'state', 'circuits')['v'] === 'zweiter');
check('listEntryAt(): Index ausserhalb der Liste liefert leeres Array, keine Exception', $listEntryAt->invoke($mod, $twoCircuits, 5, 'state', 'circuits') === []);
check('firstListEntry() bleibt Kurzform fuer listEntryAt() mit Index 0', $firstListEntry->invoke($mod, $twoCircuits, 'state', 'circuits')['v'] === 'erster');

// Variablenpflege einer Vaillant-Anlage -- Fixture 1:1 aus Markus'
// (m_rothenpieler) echtem tli-Rohsystem (VRC720-Kaskade, Forum-Post #30,
// 25.09.2026: state.dhw[]/state.circuits[]/state.zones[] als eigene Listen,
// NICHT als flache state.system.*-Felder). Gleiche Idents wie bei Panasonic
// (Aussentemperatur/Warmwasser/Zone1Ist/Zone1Soll), damit
// GetFunctions()/contractFieldID() unveraendert funktioniert.
$vaiSystem = [
    'configuration' => [
        'dhw' => [
            ['index' => 255, 'tapping_setpoint' => 50],
        ],
    ],
    'state' => [
        'system' => [
            'outdoor_temperature' => 12.6015625,
            'system_flow_temperature' => 33.4375,
            'cylinder_temperature_sensor_top_c_h' => 33.4375,
            'system_water_pressure' => 2,
            'energy_manager_state' => 'HEATING',
        ],
        'dhw' => [
            ['index' => 255, 'current_dhw_temperature' => 49, 'current_special_function' => 'REGULAR'],
        ],
        'circuits' => [
            ['index' => 0, 'current_circuit_flow_temperature' => 29.5625, 'heating_circuit_flow_setpoint' => 30, 'circuit_state' => 'HEATING', 'calculated_energy_manager_state' => 'HEATING_ACTIVE'],
        ],
        'zones' => [
            ['index' => 0, 'current_room_temperature' => 20.1, 'current_room_humidity' => 53],
        ],
    ],
];
$maintainVarsVaillant->invoke($mod, 'HPVAITST_', 'Test-Wärmepumpe', $vaiSystem, true);
check('Vaillant: Aussentemperatur uebernommen', ($GLOBALS['ips']['variables']['HPVAITST_Aussentemperatur']['value'] ?? null) === 12.6015625);
check('Vaillant: Vorlauftemperatur uebernommen', ($GLOBALS['ips']['variables']['HPVAITST_Vorlauftemperatur']['value'] ?? null) === 33.4375);
check('Vaillant: Puffertemperatur uebernommen (identisch zu Vorlauf -- echtes API-Verhalten bei Markus, kein Bug)', ($GLOBALS['ips']['variables']['HPVAITST_Puffertemperatur']['value'] ?? null) === 33.4375);
check('Vaillant: Warmwasser aus state.dhw[0].current_dhw_temperature (FIX 25.09.2026, alter Pfad existierte nie)', ($GLOBALS['ips']['variables']['HPVAITST_Warmwasser']['value'] ?? null) === 49.0);
check('Vaillant: WarmwasserSoll aus configuration.dhw[0].tapping_setpoint (NEU)', ($GLOBALS['ips']['variables']['HPVAITST_WarmwasserSoll']['value'] ?? null) === 50.0);
check('Vaillant: Zone1Ist aus state.circuits[0].current_circuit_flow_temperature (NEU)', ($GLOBALS['ips']['variables']['HPVAITST_Zone1Ist']['value'] ?? null) === 29.5625);
check('Vaillant: Zone1Soll aus state.circuits[0].heating_circuit_flow_setpoint (NEU)', ($GLOBALS['ips']['variables']['HPVAITST_Zone1Soll']['value'] ?? null) === 30.0);
check('Vaillant: Raumtemperatur aus state.zones[0].current_room_temperature (NEU, Zusatzwert)', ($GLOBALS['ips']['variables']['HPVAITST_Raumtemperatur']['value'] ?? null) === 20.1);
check('Vaillant: Raumfeuchte aus state.zones[0].current_room_humidity (NEU, Zusatzwert)', ($GLOBALS['ips']['variables']['HPVAITST_Raumfeuchte']['value'] ?? null) === 53.0);
check('Vaillant: Raumfeuchte nutzt NRG.Percent', ($GLOBALS['ips']['variables']['HPVAITST_Raumfeuchte']['profile'] ?? '') === 'NRG.Percent');
check('Vaillant: Systemdruck uebernommen (Panasonic-loses Feld)', ($GLOBALS['ips']['variables']['HPVAITST_Systemdruck']['value'] ?? null) === 2.0);
check('Vaillant: Erreichbar uebernommen', ($GLOBALS['ips']['variables']['HPVAITST_Erreichbar']['value'] ?? null) === true);
check('Vaillant: Systemstatus (Rohwert) aus state.system.energy_manager_state (NEU, Forum-Post #34)', ($GLOBALS['ips']['variables']['HPVAITST_Systemstatus']['value'] ?? null) === 'HEATING');
check('Vaillant: BetriebsartNorm = 1 (Heizen) aus energy_manager_state=HEATING (NEU, Forum-Post #38, an echtem Zyklus bestaetigt)', ($GLOBALS['ips']['variables']['HPVAITST_BetriebsartNorm']['value'] ?? null) === 1);
check('Vaillant: BetriebsartNorm nutzt das gemeinsame WPHUB.BetriebsartNorm-Profil (wie bei Panasonic)', ($GLOBALS['ips']['variables']['HPVAITST_BetriebsartNorm']['profile'] ?? '') === 'WPHUB.BetriebsartNorm');
check('Vaillant: Heizkreis1Status (Rohwert) aus state.circuits[0].circuit_state (NEU)', ($GLOBALS['ips']['variables']['HPVAITST_Heizkreis1Status']['value'] ?? null) === 'HEATING');
check('Vaillant: Heizkreis1Betriebszustand (Rohwert) aus state.circuits[0].calculated_energy_manager_state (NEU)', ($GLOBALS['ips']['variables']['HPVAITST_Heizkreis1Betriebszustand']['value'] ?? null) === 'HEATING_ACTIVE');
check('Vaillant: WarmwasserSonderfunktion (Rohwert) aus state.dhw[0].current_special_function (NEU)', ($GLOBALS['ips']['variables']['HPVAITST_WarmwasserSonderfunktion']['value'] ?? null) === 'REGULAR');
check('Vaillant: Zone2Ist bleibt unangelegt bei nur einem Heizkreis (Markus\' Kaskade, keine Exception)', !isset($GLOBALS['ips']['variables']['HPVAITST_Zone2Ist']));
check('Vaillant: Heizkreis2Status bleibt unangelegt bei nur einem Heizkreis (keine Exception)', !isset($GLOBALS['ips']['variables']['HPVAITST_Heizkreis2Status']));

// Randfall: fehlende dhw/circuits/zones-Listen (aeltere/andere Vaillant-
// Konten) duerfen nicht knallen -- firstListEntry() faengt das ab.
$maintainVarsVaillant->invoke($mod, 'HPVAILEER_', 'Leere Anlage', ['state' => ['system' => ['outdoor_temperature' => 1.0]]], true);
check('Vaillant: ohne dhw/circuits/zones bleibt Warmwasser unangelegt (keine Exception)', !isset($GLOBALS['ips']['variables']['HPVAILEER_Warmwasser']));
check('Vaillant: ohne dhw/circuits/zones bleibt Zone1Ist unangelegt (keine Exception)', !isset($GLOBALS['ips']['variables']['HPVAILEER_Zone1Ist']));

// vrc700-Fixture 1:1 aus cbehams echtem Rohsystem (VRC700, Forum-Post #32,
// 25.09.2026): state.dhw[] hat KEINE Temperatur (nur current_special_function/
// index), Puffer-/Warmwassertemperatur stecken hier als FLACHE Systemfelder
// mit eigenem Namen (nicht die tli-Feldnamen) -- genau der Fall, den
// firstValidTemperature() abfangen muss.
$vaiSystemVrc700 = [
    'configuration' => [
        'dhw' => [
            ['index' => 255, 'tapping_setpoint' => 52],
        ],
    ],
    'state' => [
        'system' => [
            'outdoor_temperature' => 9.4375,
            'system_flow_temperature' => 35.25,
            'cylinder_temperature_sensor_top_central_heating' => 29,
            'cylinder_temperature_sensor_bottom_central_heating' => 35.125,
            'cylinder_temperature_sensor_top_dhw' => 57.125,
            'cylinder_temperature_sensor_bottom_dhw' => 54.375,
            'system_water_pressure' => 2.2,
            'energy_manager_state' => 'STANDBY',
        ],
        'dhw' => [
            ['index' => 255, 'current_special_function' => 'NONE'],
        ],
        'circuits' => [
            ['index' => 0, 'current_circuit_flow_temperature' => 25.5, 'heating_circuit_flow_setpoint' => 25.705233, 'circuit_state' => 'HEATING', 'calculated_energy_manager_state' => 'HEATING_ACTIVE'],
            ['index' => 1, 'current_circuit_flow_temperature' => 33.1875, 'heating_circuit_flow_setpoint' => 32.17296, 'circuit_state' => 'HEATING', 'calculated_energy_manager_state' => 'HEATING_ACTIVE'],
        ],
        'zones' => [
            ['index' => 0, 'current_room_temperature' => 23.4375, 'current_room_humidity' => 50],
            ['index' => 1, 'current_room_temperature' => 22.0, 'current_room_humidity' => 52],
        ],
    ],
];
$maintainVarsVaillant->invoke($mod, 'HPVAIVRC_', 'Test-vrc700-Wärmepumpe', $vaiSystemVrc700, true);
check('vrc700: Puffertemperatur ueber den vrc700-eigenen Feldnamen gefunden (FIX 25.09.2026, cbeham Forum-Post #32)', ($GLOBALS['ips']['variables']['HPVAIVRC_Puffertemperatur']['value'] ?? null) === 29.0);
check('vrc700: Warmwasser ueber den flachen Systemfeld-Fallback gefunden (state.dhw[] hat bei cbeham keine Temperatur)', ($GLOBALS['ips']['variables']['HPVAIVRC_Warmwasser']['value'] ?? null) === 57.125);
check('vrc700: WarmwasserSoll unveraendert aus configuration.dhw[0].tapping_setpoint', ($GLOBALS['ips']['variables']['HPVAIVRC_WarmwasserSoll']['value'] ?? null) === 52.0);
check('vrc700: Zone1Ist unveraendert aus state.circuits[0] (erster Kreis, nicht der zweite)', ($GLOBALS['ips']['variables']['HPVAIVRC_Zone1Ist']['value'] ?? null) === 25.5);
check('vrc700: Systemstatus (Rohwert) -- bei cbeham "STANDBY", obwohl Heizkreis 1 aktiv heizt (interessant fuer Markus\' Beobachtung, kein Bug)', ($GLOBALS['ips']['variables']['HPVAIVRC_Systemstatus']['value'] ?? null) === 'STANDBY');
check('vrc700: BetriebsartNorm = 0 (Standby) aus energy_manager_state=STANDBY', ($GLOBALS['ips']['variables']['HPVAIVRC_BetriebsartNorm']['value'] ?? null) === 0);
check('vrc700: Zone2Ist aus state.circuits[1] (NEU, Forum-Post #36, cbehams echter Zweikreis-Anlage)', ($GLOBALS['ips']['variables']['HPVAIVRC_Zone2Ist']['value'] ?? null) === 33.1875);
check('vrc700: Zone2Soll aus state.circuits[1].heating_circuit_flow_setpoint (NEU)', ($GLOBALS['ips']['variables']['HPVAIVRC_Zone2Soll']['value'] ?? null) === 32.17296);
check('vrc700: Heizkreis2Status (Rohwert) aus state.circuits[1].circuit_state (NEU)', ($GLOBALS['ips']['variables']['HPVAIVRC_Heizkreis2Status']['value'] ?? null) === 'HEATING');
check('vrc700: Heizkreis2Betriebszustand (Rohwert) aus state.circuits[1].calculated_energy_manager_state (NEU)', ($GLOBALS['ips']['variables']['HPVAIVRC_Heizkreis2Betriebszustand']['value'] ?? null) === 'HEATING_ACTIVE');

// Randfall: cbehams ZWEITEM Rohdump (26.09.2026, 12:05:42) zufolge steht
// heating_circuit_flow_setpoint bei einem NICHT aktiven Kreis auf 0 (nicht
// fehlend) -- das ist wohl ein "kein Sollwert waehrend Bereitschaft"-
// Platzhalter. Bewusst NICHT gefiltert: der Rohwert 0.0 kommt unveraendert
// durch, zusammen mit dem zugehoerigen Status "STANDBY" zur Einordnung.
$vaiSystemVrc700Standby = $vaiSystemVrc700;
$vaiSystemVrc700Standby['state']['circuits'][0] = ['index' => 0, 'current_circuit_flow_temperature' => 25.25, 'heating_circuit_flow_setpoint' => 0, 'circuit_state' => 'STANDBY', 'calculated_energy_manager_state' => 'HEATING_STANDBY'];
$maintainVarsVaillant->invoke($mod, 'HPVAISTBY2_', 'Test-vrc700-Standby-Kreis', $vaiSystemVrc700Standby, true);
check('vrc700: Heizkreis-Sollwert 0.0 waehrend Bereitschaft wird NICHT gefiltert (Rohwert bleibt 0.0, keine Interpretation)', ($GLOBALS['ips']['variables']['HPVAISTBY2_Zone1Soll']['value'] ?? null) === 0.0);
check('vrc700: zugehoeriger Heizkreis1Status zeigt "STANDBY" zur Einordnung von Zone1Soll=0', ($GLOBALS['ips']['variables']['HPVAISTBY2_Heizkreis1Status']['value'] ?? null) === 'STANDBY');
check('vrc700: WarmwasserSonderfunktion (Rohwert) = NONE bei inaktiver Warmwasserbereitung', ($GLOBALS['ips']['variables']['HPVAIVRC_WarmwasserSonderfunktion']['value'] ?? null) === 'NONE');

// Randfall: circuit_state fehlt (z. B. ein Standby-Heizkreis liefert bei
// Markus laut seinem ERSTEN Rohdump nur calculated_energy_manager_state,
// gar kein circuit_state) -- darf nicht knallen, Heizkreis1Betriebszustand
// muss trotzdem gesetzt werden, Heizkreis1Status bleibt einfach unangelegt.
$vaiSystemStandbyCircuit = $vaiSystem;
unset($vaiSystemStandbyCircuit['state']['circuits'][0]['circuit_state']);
$vaiSystemStandbyCircuit['state']['circuits'][0]['calculated_energy_manager_state'] = 'HEATING_STANDBY';
$maintainVarsVaillant->invoke($mod, 'HPVAISTBY_', 'Test-Standby-Heizkreis', $vaiSystemStandbyCircuit, true);
check('Vaillant: Heizkreis1Status bleibt unangelegt, wenn circuit_state fehlt (keine Exception)', !isset($GLOBALS['ips']['variables']['HPVAISTBY_Heizkreis1Status']));
check('Vaillant: Heizkreis1Betriebszustand wird trotzdem gesetzt, wenn nur calculated_energy_manager_state vorliegt', ($GLOBALS['ips']['variables']['HPVAISTBY_Heizkreis1Betriebszustand']['value'] ?? null) === 'HEATING_STANDBY');

// GetFunctions() ist bereits herstellerneutral (contractFieldID() loest nur
// Idents auf) -- Vaillants eigene Vorlauf-/Puffertemperatur muessen ohne
// jede Ext_*-Verknuepfung im Vertrag auftauchen.
// GetFunctions() baut aus CC_DeviceList/VAI_DeviceList -- Testgeraet dafuer eintragen.
$setAttr->invoke($mod, 'VAI_DeviceList', json_encode([['prefix' => 'HPVAITST_', 'name' => 'Test-Wärmepumpe']]));
$functionsVai = $mod->GetFunctions();
check('GetFunctions() liefert genau ein Vaillant-Geraet', is_array($functionsVai) && count($functionsVai) === 1);
if (is_array($functionsVai) && count($functionsVai) === 1) {
    check('GetFunctions(): mainOutletTempID zeigt auf die eigene Vorlauftemperatur (ohne Ext_*-Link)', ($functionsVai[0]['mainOutletTempID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAITST_Vorlauftemperatur']['id']);
    check('GetFunctions(): bufferTempID zeigt auf die eigene Puffertemperatur (ohne Ext_*-Link)', ($functionsVai[0]['bufferTempID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAITST_Puffertemperatur']['id']);
    check('GetFunctions(): outsideTempID (gleicher Ident wie Panasonic) funktioniert unveraendert', ($functionsVai[0]['outsideTempID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAITST_Aussentemperatur']['id']);
    check('GetFunctions(): dhwTempID zeigt auf die gefixte Warmwasser-Variable', ($functionsVai[0]['dhwTempID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAITST_Warmwasser']['id']);
    check('GetFunctions(): dhwTargetTempID zeigt auf die neue WarmwasserSoll-Variable', ($functionsVai[0]['dhwTargetTempID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAITST_WarmwasserSoll']['id']);
    check('GetFunctions(): z1WaterTempID zeigt auf die neue Zone1Ist-Variable (Heizkreis-Vorlauf)', ($functionsVai[0]['z1WaterTempID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAITST_Zone1Ist']['id']);
    check('GetFunctions(): z1WaterTargetTempID zeigt auf die neue Zone1Soll-Variable', ($functionsVai[0]['z1WaterTargetTempID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAITST_Zone1Soll']['id']);
    check('GetFunctions(): contractVersion ist 1.19', ($functionsVai[0]['contractVersion'] ?? null) === '1.19');
}

// refreshDevicesVaillant(): "tli" UND "vrc700" werden verarbeitet (Fund
// 25.09.2026, cbeham/Forum-Post #22: vrc700 hat eine eigene Basis-URL, siehe
// VaillantClient::getSystemVrc700()) -- nur "scf" bleibt uebersprungen.
$fakeVai = new FakeVaillant('germany');
$fakeVai->homesResult = [
    ['systemId' => 'sys-tli-1', 'homeName' => 'Zuhause'],
    ['systemId' => 'sys-vrc700-1', 'homeName' => 'Altbau'],
    ['systemId' => 'sys-scf-1', 'homeName' => 'iQconnect'],
];
$fakeVai->controlIdentifiers = ['sys-tli-1' => 'tli', 'sys-vrc700-1' => 'vrc700', 'sys-scf-1' => 'scf'];
$fakeVai->systemsById = [
    'sys-tli-1' => ['connected' => true, 'state' => ['system' => ['outdoor_temperature' => 5.0]]],
];
$fakeVai->systemsVrc700ById = [
    'sys-vrc700-1' => ['connected' => true, 'state' => ['system' => ['outdoor_temperature' => 3.5]]],
];
$vaiBundle = ['accessToken' => 'tok', 'refreshToken' => 'ref', 'expiresAt' => time() + 3600];
$vaiDevices = $refreshDevicesVaillant->invoke($mod, $vaiBundle, $fakeVai);
check('refreshDevicesVaillant() liefert tli- UND vrc700-Anlage, scf bleibt aussen vor', is_array($vaiDevices) && count($vaiDevices) === 2, json_encode($vaiDevices));
$tliDebugFund = null;
foreach ($GLOBALS['ips']['debug'] as $d) {
    if ($d['topic'] === 'Vaillant/tli-Rohdaten') {
        $tliDebugFund = $d;
    }
}
check('refreshDevicesVaillant(): tli-Rohdaten gehen per SendDebug raus (Fund m_rothenpieler, Forum-Post #26)', $tliDebugFund !== null && strpos($tliDebugFund['text'], 'outdoor_temperature') !== false, json_encode($tliDebugFund));
check('refreshDevicesVaillant() uebernimmt den Anlagennamen', ($vaiDevices[0]['name'] ?? null) === 'Zuhause');
check('refreshDevicesVaillant() ruft getSystemVrc700() fuer die vrc700-Anlage auf', $fakeVai->vrc700Calls === ['sys-vrc700-1']);
check('refreshDevicesVaillant() schreibt VAI_DeviceList (getrennt von CC_DeviceList)', count($readDeviceList->invoke($mod)) === 2);
$vrc700Device = null;
foreach ($vaiDevices as $d) {
    if (($d['guid'] ?? null) === 'sys-vrc700-1') {
        $vrc700Device = $d;
    }
}
check('vrc700-Anlage: erkannt, erreichbar und mit Namen "Altbau"', $vrc700Device !== null && $vrc700Device['reachable'] === true && $vrc700Device['name'] === 'Altbau', json_encode($vrc700Device));
check('vrc700-Anlage: Aussentemperatur uebernommen (dieselbe Feldlogik wie tli)', $vrc700Device !== null && ($GLOBALS['ips']['variables'][$vrc700Device['prefix'] . 'Aussentemperatur']['value'] ?? null) === 3.5, json_encode($GLOBALS['ips']['variables'][($vrc700Device['prefix'] ?? '') . 'Aussentemperatur'] ?? null));

// vaillantSystemsCache() (Fund 26.09.2026, m_rothenpieler, Forum-Post #38):
// getHomes()/getControlIdentifier() sollen NICHT bei jedem Zyklus erneut
// aufgerufen werden -- der obige erste refreshDevicesVaillant()-Aufruf hat
// bereits einen Cache angelegt, jetzt pruefen: erster Aufruf = genau 1x
// getHomes() + 1x getControlIdentifier() je Anlage (3 Anlagen), ein
// SOFORT folgender zweiter Aufruf darf beides NICHT erneut aufrufen.
check('vaillantSystemsCache(): erster Aufruf ruft getHomes() genau einmal auf', $fakeVai->homesCalls === 1);
check('vaillantSystemsCache(): erster Aufruf ruft getControlIdentifier() je Anlage auf (3x, auch fuer die uebersprungene scf-Anlage)', $fakeVai->controlIdentifierCalls === ['sys-tli-1', 'sys-vrc700-1', 'sys-scf-1']);
$homesCallsBeforeSecondRun = $fakeVai->homesCalls;
$controlIdentifierCallsBeforeSecondRun = count($fakeVai->controlIdentifierCalls);
$refreshDevicesVaillant->invoke($mod, $vaiBundle, $fakeVai);
check('vaillantSystemsCache(): zweiter Aufruf (Cache noch frisch) ruft getHomes() NICHT erneut auf', $fakeVai->homesCalls === $homesCallsBeforeSecondRun);
check('vaillantSystemsCache(): zweiter Aufruf (Cache noch frisch) ruft getControlIdentifier() NICHT erneut auf', count($fakeVai->controlIdentifierCalls) === $controlIdentifierCallsBeforeSecondRun);
check('vaillantSystemsCache(): getSystem()/getSystemVrc700() laufen trotz Cache-Treffer weiter jeden Zyklus (Messwerte selbst)', count($fakeVai->vrc700Calls) === 2, json_encode($fakeVai->vrc700Calls));

// Abgelaufener Cache (aeltere als VAI_SYSTEMS_CACHE_TTL_SECONDS) loest einen
// frischen Abruf aus -- simuliert durch das Attribut direkt in die
// Vergangenheit zu schreiben (kein Warten auf die echte TTL im Test).
$writeAttrInt = new ReflectionMethod(WPHub::class, 'WriteAttributeInteger');
$writeAttrInt->setAccessible(true);
$writeAttrInt->invoke($mod, 'VAI_SystemsCacheAt', time() - 100000);
$refreshDevicesVaillant->invoke($mod, $vaiBundle, $fakeVai);
check('vaillantSystemsCache(): abgelaufener Cache loest erneuten getHomes()-Aufruf aus', $fakeVai->homesCalls === $homesCallsBeforeSecondRun + 1);

// LoginVaillant() erzwingt eine frische Anlagenliste, auch wenn der Cache
// noch innerhalb der TTL waere (z. B. neu hinzugefuegte Anlage im
// myVAILLANT-Konto zwischen zwei manuellen Anmeldungen) -- Cache absichtlich
// "warm" vorbelegen, um zu pruefen, dass LoginVaillant() ihn trotzdem verwirft.
$loginVaillant = new ReflectionMethod(WPHub::class, 'LoginVaillantWithPassword');
$loginVaillant->setAccessible(true);
$GLOBALS['ips']['properties']['VAI_Email'] = 'test@example.com';
$GLOBALS['ips']['properties']['VAI_Password'] = '';
$fakeVaiLogin = new FakeVaillant('germany');
$fakeVaiLogin->loginResult = ['accessToken' => 'tok', 'refreshToken' => 'ref', 'expiresAt' => time() + 3600];
$fakeVaiLogin->homesResult = [['systemId' => 'sys-login-1', 'homeName' => 'Login-Test']];
$fakeVaiLogin->controlIdentifiers = ['sys-login-1' => 'tli'];
$fakeVaiLogin->systemsById = ['sys-login-1' => ['connected' => true, 'state' => ['system' => ['outdoor_temperature' => 1.0]]]];
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiLogin) {
    return $fakeVaiLogin;
};
$writeAttrInt->invoke($mod, 'VAI_SystemsCacheAt', time()); // Cache "gerade eben" aufgefrischt
$GLOBALS['ips']['applied'] = false;
$GLOBALS['ips']['formUpdatesAfterApply'] = 0;
$GLOBALS['ips']['formFieldUpdates'] = [];
$propsBeforeLogin = $GLOBALS['ips']['properties'];
$GLOBALS['ips']['properties']['Manufacturer'] = 'vaillant';
$GLOBALS['ips']['properties']['WPHUB_Active'] = true;
$loginVaillant->invoke($mod, 'Vai-Geheim-77');
check('LoginVaillant() ruft getHomes() trotz warmem Cache auf (erzwungene Neusuche)', $fakeVaiLogin->homesCalls === 1);
// Store-Richtlinie: das Modul schreibt keine Eigenschaften; das Passwort kommt aus dem Eingabefeld
// und wird nirgends gespeichert. Den Takt setzte frueher ApplyChanges(), jetzt die Anmeldung selbst.
check('Anmeldung: keine Eigenschaft geschrieben, kein ApplyChanges()', ($GLOBALS['ips']['properties']['VAI_Password'] ?? null) === '' && ($GLOBALS['ips']['applied'] ?? false) === false);
$attrs = new ReflectionProperty($mod, 'attributes');
$attrs->setAccessible(true);
check('Anmeldung: das Passwort steht in keinem Attribut und keiner Eigenschaft', strpos(json_encode([$attrs->getValue($mod), $GLOBALS['ips']['properties']]), 'Vai-Geheim-77') === false);
check('Anmeldung: der Aktualisierungs-Takt läuft danach (früher über ApplyChanges)', $mod->GetTimerInterval('WPHUB_UpdateTimer') > 0, (string)$mod->GetTimerInterval('WPHUB_UpdateTimer'));
check('Anmeldung: Eingabefeld wird geleert, Ergebnis steht auch im Anmeldefenster', ($GLOBALS['ips']['formFieldUpdates']['VAI_LoginPassword']['value'] ?? null) === '' && strpos($GLOBALS['ips']['formFieldUpdates']['VAI_LoginResult']['caption'] ?? '', '✅') === 0);
$formV = json_decode($mod->GetConfigurationForm(), true);
$vis = fn (string $area, string $n) => findFormElement($formV[$area], $n)['visible'] ?? null;
$popup = findFormElement($formV['elements'], 'VAI_LoginPopup');
check('Formular: Anmeldefenster im Vaillant-Abschnitt, Passwort geht als Parameter an die Anmeldung', $popup !== null && ($popup['type'] ?? '') === 'PopupButton'
    && strpos(json_encode($popup['popup']['items'] ?? []), 'WPHUB_LoginVaillantWithPassword($id, $VAI_LoginPassword);') !== false && ($formV['actions'] ?? []) === []);
check('Formular: ohne altes gespeichertes Passwort kein Passwortfeld in den Einstellungen', $vis('elements', 'VAI_Password') === false);
$GLOBALS['ips']['properties']['VAI_Password'] = 'alt';
$formV = json_decode($mod->GetConfigurationForm(), true);
check('Formular: ein altes gespeichertes Passwort wird zum Löschen angezeigt', (findFormElement($formV['elements'], 'VAI_Password')['visible'] ?? null) === true);
$GLOBALS['ips']['properties'] = $propsBeforeLogin;
unset($GLOBALS['ips']['vaillantClientFactory']);
// Aufraeumen: LoginVaillant() hat VAI_Token/VAI_SystemsCache* gesetzt, das
// wuerde sonst nachfolgende Tests (z. B. "vaillantTokenBundle() ohne Token")
// aus dem falschen Grund bestehen lassen.
$setAttr->invoke($mod, 'VAI_Token', '');
$writeAttrInt->invoke($mod, 'VAI_SystemsCacheAt', 0);

// TestEmfEndpoint() (Forum-Post #48/#49, m_rothenpieler: Energiedaten-
// Wunsch) -- AUSSCHLIESSLICH manuell, NIE Teil des normalen Update()-
// Zyklus. Reine Verkabelungs-Pruefung, keine echten EMF-Feldnamen (die
// kennt noch niemand, siehe VaillantClient::getCurrentSystemEmf()-Kommentar).
$GLOBALS['ips']['debug'] = [];
$setAttr->invoke($mod, 'VAI_Token', '');
$mod->TestEmfEndpoint();
$emfResultNoLogin = $GLOBALS['ips']['formFieldUpdates']['VAI_EmfResult']['caption'] ?? null;
check('TestEmfEndpoint() ohne Anmeldung: Fehlermeldung statt Absturz', $emfResultNoLogin !== null && strpos($emfResultNoLogin, '❌') === 0, $emfResultNoLogin ?? 'null');
check('TestEmfEndpoint() ohne Anmeldung: kein EMF-Debug-Eintrag', !array_filter($GLOBALS['ips']['debug'], fn ($d) => $d['topic'] === 'Vaillant/emf-currentSystem-Rohdaten'));

$setAttr->invoke($mod, 'VAI_Token', json_encode(['accessToken' => 'tok', 'refreshToken' => 'ref', 'expiresAt' => time() + 3600]));
$setAttr->invoke($mod, 'VAI_DeviceList', '[]');
$GLOBALS['ips']['formFieldUpdates'] = [];
$fakeVaiEmfNoDevices = new FakeVaillant('germany');
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiEmfNoDevices) {
    return $fakeVaiEmfNoDevices;
};
$mod->TestEmfEndpoint();
$emfResultNoDevices = $GLOBALS['ips']['formFieldUpdates']['VAI_EmfResult']['caption'] ?? null;
check('TestEmfEndpoint() ohne bekannte Anlage: Fehlermeldung', $emfResultNoDevices !== null && strpos($emfResultNoDevices, '❌') === 0, $emfResultNoDevices ?? 'null');
check('TestEmfEndpoint() ohne bekannte Anlage: ruft getCurrentSystemEmf() gar nicht erst auf', $fakeVaiEmfNoDevices->emfCalls === []);

// emfDeviceRoles(): direkt getestet mit einer 1:1-Fixture aus m_rothenpielers
// echter Kaskaden-Antwort (Forum-Post, 29.09.2026) -- primary_heat_generator/
// electric_backup_heater als einzelne Objekte, secondary_heat_generators als
// Liste, gateway/solar_station/ventilation als null (muessen rausfallen).
$emfDeviceRoles = new ReflectionMethod(WPHub::class, 'emfDeviceRoles');
$emfDeviceRoles->setAccessible(true);
$realEmfFixture = [
    'system_type' => 'HEATPUMP_CASCADE',
    'gateway' => null,
    'solar_station' => null,
    'ventilation' => null,
    'has_emf_capable_devices' => true,
    'electric_backup_heater' => [
        'device_uuid' => '69c224b0-a96a-53b5-86f5-27e83bc58cad',
        'device_type' => 'ELECTRIC_AUXILIARY_HEATER',
        'product_name' => 'Hydraulic station',
        'data' => [
            ['operation_mode' => 'DOMESTIC_HOT_WATER', 'value_type' => 'CONSUMED_ELECTRICAL_ENERGY', 'calculated' => false],
            ['operation_mode' => 'HEATING', 'value_type' => 'CONSUMED_ELECTRICAL_ENERGY', 'calculated' => false],
            ['operation_mode' => 'DOMESTIC_HOT_WATER', 'value_type' => 'HEAT_GENERATED', 'calculated' => false],
            ['operation_mode' => 'HEATING', 'value_type' => 'HEAT_GENERATED', 'calculated' => false],
        ],
    ],
    'primary_heat_generator' => [
        'device_uuid' => '24ebf2ce-aaa2-5ce4-8ad5-540451164f8f',
        'device_type' => 'HEATPUMP',
        'product_name' => 'aroTHERM',
        'data' => [
            ['operation_mode' => 'DOMESTIC_HOT_WATER', 'value_type' => 'CONSUMED_ELECTRICAL_ENERGY', 'calculated' => false],
            ['operation_mode' => 'HEATING', 'value_type' => 'CONSUMED_ELECTRICAL_ENERGY', 'calculated' => false],
            ['operation_mode' => 'DOMESTIC_HOT_WATER', 'value_type' => 'EARNED_ENVIRONMENT_ENERGY', 'calculated' => false],
            ['operation_mode' => 'HEATING', 'value_type' => 'EARNED_ENVIRONMENT_ENERGY', 'calculated' => false],
            ['operation_mode' => 'HEATING', 'value_type' => 'HEAT_GENERATED', 'calculated' => true],
            ['operation_mode' => 'DOMESTIC_HOT_WATER', 'value_type' => 'HEAT_GENERATED', 'calculated' => true],
        ],
    ],
    'secondary_heat_generators' => [
        [
            'device_uuid' => '133bf9e8-9090-52d3-8366-bd5609e348b2',
            'device_type' => 'HEATPUMP',
            'product_name' => 'aroTHERM',
            'data' => [
                ['operation_mode' => 'HEATING', 'value_type' => 'CONSUMED_ELECTRICAL_ENERGY', 'calculated' => false],
                ['operation_mode' => 'HEATING', 'value_type' => 'EARNED_ENVIRONMENT_ENERGY', 'calculated' => false],
                ['operation_mode' => 'HEATING', 'value_type' => 'HEAT_GENERATED', 'calculated' => true],
            ],
        ],
    ],
];
$roles = $emfDeviceRoles->invoke($mod, $realEmfFixture);
check('emfDeviceRoles(): findet primary_heat_generator', ($roles['primary_heat_generator']['device_uuid'] ?? null) === '24ebf2ce-aaa2-5ce4-8ad5-540451164f8f');
check('emfDeviceRoles(): findet electric_backup_heater', ($roles['electric_backup_heater']['device_uuid'] ?? null) === '69c224b0-a96a-53b5-86f5-27e83bc58cad');
check('emfDeviceRoles(): findet secondary_heat_generators[0] mit Index-Schluessel', ($roles['secondary_heat_generators[0]']['device_uuid'] ?? null) === '133bf9e8-9090-52d3-8366-bd5609e348b2');
check('emfDeviceRoles(): null-Rollen (gateway/solar_station/ventilation) fallen raus', !isset($roles['gateway']) && !isset($roles['solar_station']) && !isset($roles['ventilation']));
check('emfDeviceRoles(): genau drei echte Geraete gefunden, nicht mehr/weniger', count($roles) === 3, json_encode(array_keys($roles)));

$setAttr->invoke($mod, 'VAI_DeviceList', json_encode([['guid' => 'sys-emf-1', 'prefix' => 'HPEMF_', 'name' => 'Test-Wärmepumpe']]));
$GLOBALS['ips']['formFieldUpdates'] = [];
$GLOBALS['ips']['debug'] = [];
$fakeVaiEmfOk = new FakeVaillant('germany');
$fakeVaiEmfOk->emfById = ['sys-emf-1' => $realEmfFixture];
$fakeVaiEmfOk->bucketsResult = ['start_date' => '2026-09-26T00:00:00Z', 'end_date' => '2026-09-29T00:00:00Z', 'resolution' => 'DAY', 'total_consumption' => 1000, 'data' => []]; // Aufbau seit 29.09.2026 an Markus' echter Antwort bestaetigt, hier nur fuer die Verkabelungspruefung
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiEmfOk) {
    return $fakeVaiEmfOk;
};
$mod->TestEmfEndpoint();
check('TestEmfEndpoint() erfolgreich: ruft getCurrentSystemEmf() fuer die bekannte Anlage auf', $fakeVaiEmfOk->emfCalls === ['sys-emf-1']);
$emfResultOk = $GLOBALS['ips']['formFieldUpdates']['VAI_EmfResult']['caption'] ?? null;
check('TestEmfEndpoint() erfolgreich: Erfolgsmeldung', $emfResultOk !== null && strpos($emfResultOk, '✅') === 0, $emfResultOk ?? 'null');
$emfDebugEntry = null;
foreach ($GLOBALS['ips']['debug'] as $d) {
    if ($d['topic'] === 'Vaillant/emf-currentSystem-Rohdaten') {
        $emfDebugEntry = $d;
    }
}
check('TestEmfEndpoint() erfolgreich: currentSystem-Rohdaten gehen per SendDebug raus', $emfDebugEntry !== null && strpos($emfDebugEntry['text'], 'aroTHERM') !== false, json_encode($emfDebugEntry));

// Buckets-Stufe: fuer JEDEN Kanal aller drei Geraete aufgerufen (4+6+3 = 13
// Kanaele in der echten Fixture), mit dem jeweils richtigen operationMode/
// energyType, und die Rohantwort geht ebenfalls per SendDebug raus.
check('TestEmfEndpoint(): ruft getDeviceDataBuckets() fuer alle 13 Kanaele der drei Geraete auf', count($fakeVaiEmfOk->bucketsCalls) === 13, count($fakeVaiEmfOk->bucketsCalls));
check('TestEmfEndpoint(): Buckets-Aufruf nutzt HOUR-Aufloesung (Fund 30.09.2026: DAY war bei UTC-Tag-uebergreifendem Fenster nicht geclippt)', $fakeVaiEmfOk->bucketsCalls[0]['resolution'] === 'HOUR', $fakeVaiEmfOk->bucketsCalls[0]['resolution']);
check('TestEmfEndpoint(): Buckets-Aufruf uebernimmt operationMode/energyType unveraendert aus dem Kanal', $fakeVaiEmfOk->bucketsCalls[0]['operationMode'] === 'DOMESTIC_HOT_WATER' && $fakeVaiEmfOk->bucketsCalls[0]['energyType'] === 'CONSUMED_ELECTRICAL_ENERGY');
$bucketsDebugEntries = array_values(array_filter($GLOBALS['ips']['debug'], fn ($d) => $d['topic'] === 'Vaillant/emf-buckets-Rohdaten'));
check('TestEmfEndpoint(): Buckets-Rohdaten gehen per SendDebug raus, einer je Kanal (13x)', count($bucketsDebugEntries) === 13, count($bucketsDebugEntries));
check('TestEmfEndpoint(): Buckets-Debug-Eintrag nennt Geraeterolle/Kanal im Text', strpos($bucketsDebugEntries[0]['text'] ?? '', 'primary_heat_generator/') === 0, $bucketsDebugEntries[0]['text'] ?? 'null');
check('TestEmfEndpoint(): Erfolgsmeldung nennt die Anzahl erfolgreicher Buckets-Abrufe', $emfResultOk !== null && strpos($emfResultOk, '13 Energiekanal') !== false, $emfResultOk ?? 'null');

// Fund 30.09.2026 (m_rothenpieler): TestEmfEndpoint() nutzte vorher ein
// eigenes "letzte 3 Tage"-Fenster (immer volle UTC-Tage) -- das konnte den
// UTC/Ortszeit-Randfall, der die falsche "Heizen heute"-Zahl verursacht hat,
// gar nicht zeigen. Jetzt exakt dasselbe Fenster wie der echte Energie-Takt
// (vaillantTodayWindowUtc()): Ortszeit-Mitternacht, NICHT "vor 3 Tagen".
$vaillantTodayWindowUtc = new ReflectionMethod(WPHub::class, 'vaillantTodayWindowUtc');
$vaillantTodayWindowUtc->setAccessible(true);
[$expectedTestFrom] = $vaillantTodayWindowUtc->invoke($mod);
check('TestEmfEndpoint(): Buckets-Fenster beginnt an Ortszeit-Mitternacht wie der echte Energie-Takt (kein eigenes 3-Tage-Fenster mehr)', $fakeVaiEmfOk->bucketsCalls[0]['from']->format('Y-m-d\TH:i:s') === $expectedTestFrom->format('Y-m-d\TH:i:s'), $fakeVaiEmfOk->bucketsCalls[0]['from']->format('c') . ' vs. erwartet ' . $expectedTestFrom->format('c'));

$GLOBALS['ips']['formFieldUpdates'] = [];
$fakeVaiEmfFail = new FakeVaillant('germany');
$fakeVaiEmfFail->emfById = ['sys-emf-1' => null];
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiEmfFail) {
    return $fakeVaiEmfFail;
};
$mod->TestEmfEndpoint();
$emfResultFail = $GLOBALS['ips']['formFieldUpdates']['VAI_EmfResult']['caption'] ?? null;
check('TestEmfEndpoint() bei Fehlschlag: Fehlermeldung statt stiller Leere', $emfResultFail !== null && strpos($emfResultFail, '❌') === 0, $emfResultFail ?? 'null');
unset($GLOBALS['ips']['vaillantClientFactory']);

// VaillantCapabilities() (Markus' Wunsch, Forum-Post 30.09.2026: reine
// Parameter-/Faehigkeitsuebersicht VOR jeder Schreibfunktion, ausdruecklich
// OHNE jeden POST/PUT/PATCH-Aufruf). Verkabelungs-Pruefung wie bei
// TestEmfEndpoint(): kein Login/keine Anlage -> Fehlermeldung, kein API-
// Aufruf; Erfolg -> SendDebug + Erfolgsmeldung, Inhalte anhand von Markus'
// echter tli-Fixture ($vaiSystem, oben) und cbehams echter vrc700-Fixture
// ($vaiSystemVrc700, oben) gegengeprueft.
$GLOBALS['ips']['debug'] = [];
$GLOBALS['ips']['formFieldUpdates'] = [];
$setAttr->invoke($mod, 'VAI_Token', '');
$mod->VaillantCapabilities();
$capResultNoLogin = $GLOBALS['ips']['formFieldUpdates']['VAI_CapabilitiesResult']['caption'] ?? null;
check('VaillantCapabilities() ohne Anmeldung: Fehlermeldung statt Absturz', $capResultNoLogin !== null && strpos($capResultNoLogin, '❌') === 0, $capResultNoLogin ?? 'null');
check('VaillantCapabilities() ohne Anmeldung: kein Debug-Eintrag', !array_filter($GLOBALS['ips']['debug'], fn ($d) => $d['topic'] === 'Vaillant/steuerungsfaehigkeiten'));

$setAttr->invoke($mod, 'VAI_Token', json_encode(['accessToken' => 'tok', 'refreshToken' => 'ref', 'expiresAt' => time() + 3600]));
$writeAttrInt->invoke($mod, 'VAI_SystemsCacheAt', 0);
$GLOBALS['ips']['formFieldUpdates'] = [];
$fakeVaiCapNoHomes = new FakeVaillant('germany');
$fakeVaiCapNoHomes->homesResult = [];
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiCapNoHomes) {
    return $fakeVaiCapNoHomes;
};
$mod->VaillantCapabilities();
$capResultNoHomes = $GLOBALS['ips']['formFieldUpdates']['VAI_CapabilitiesResult']['caption'] ?? null;
check('VaillantCapabilities() ohne bekannte Anlage: Fehlermeldung', $capResultNoHomes !== null && strpos($capResultNoHomes, '❌') === 0, $capResultNoHomes ?? 'null');

$writeAttrInt->invoke($mod, 'VAI_SystemsCacheAt', 0);
$GLOBALS['ips']['debug'] = [];
$GLOBALS['ips']['formFieldUpdates'] = [];
$fakeVaiCapOk = new FakeVaillant('germany');
$fakeVaiCapOk->homesResult = [
    ['systemId' => 'sys-cap-tli', 'homeName' => 'Testhaus tli'],
    ['systemId' => 'sys-cap-vrc700', 'homeName' => 'Testhaus vrc700'],
];
$fakeVaiCapOk->controlIdentifiers = ['sys-cap-tli' => 'tli', 'sys-cap-vrc700' => 'vrc700'];
$fakeVaiCapOk->systemsById = ['sys-cap-tli' => $vaiSystem];
$fakeVaiCapOk->systemsVrc700ById = ['sys-cap-vrc700' => $vaiSystemVrc700];
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiCapOk) {
    return $fakeVaiCapOk;
};
$mod->VaillantCapabilities();
$capResultOk = $GLOBALS['ips']['formFieldUpdates']['VAI_CapabilitiesResult']['caption'] ?? null;
check('VaillantCapabilities() erfolgreich: Erfolgsmeldung, nichts geschrieben', $capResultOk !== null && strpos($capResultOk, '✅') === 0 && strpos($capResultOk, 'NICHTS geschrieben') !== false, $capResultOk ?? 'null');
// $vaiSystem (tli): 1 Zone + 1 Heizkreis + 1 Warmwasser = 3 Elemente.
// $vaiSystemVrc700: 2 Zonen + 2 Heizkreise + 1 Warmwasser = 5 Elemente.
check('VaillantCapabilities() erfolgreich: Elementzahl beider Anlagen zusammen (3+5=8) in der Meldung', strpos($capResultOk, '8 Element') !== false, $capResultOk);
check('VaillantCapabilities() erfolgreich: 2 Anlagen in der Meldung', strpos($capResultOk, 'aus 2 Anlage') !== false, $capResultOk);

$capDebugEntries = array_values(array_filter($GLOBALS['ips']['debug'], fn ($d) => $d['topic'] === 'Vaillant/steuerungsfaehigkeiten'));
check('VaillantCapabilities() erfolgreich: ein Debug-Eintrag je Anlage (2x)', count($capDebugEntries) === 2, count($capDebugEntries));
$capTextTli = ($capDebugEntries[0]['text'] ?? '') . "\n" . ($capDebugEntries[1]['text'] ?? '');
check('VaillantCapabilities(): Warmwasser-Sollwert-Wert (50, aus tapping_setpoint) im Text', strpos($capTextTli, 'Warmwasser-Sollwert: aktueller Wert 50') !== false, $capTextTli);
check('VaillantCapabilities(): echtes index-Feld (255) fuer Warmwasser im Text, NICHT die Array-Position', strpos($capTextTli, 'echtes index-Feld: 255') !== false, $capTextTli);
check('VaillantCapabilities(): Heizkurve als "NICHT vorhanden" markiert (Fixtures haben kein heating_curve-Feld)', strpos($capTextTli, 'Heizkurve: in dieser Antwort NICHT vorhanden') !== false, $capTextTli);
check('VaillantCapabilities(): tli-Schreib-Endpunkt-Referenz fuer die Heizkurve im Text', strpos($capTextTli, 'PATCH circuit/{i}/heating-curve {heatingCurve}') !== false, $capTextTli);
check('VaillantCapabilities(): DHW-Sollwert-Bereich als API-Feld deklariert, aber als fehlend markiert (keine min_setpoint/max_setpoint in den Fixtures)', strpos($capTextTli, 'von der API selbst geliefert, aber min_setpoint/max_setpoint in dieser Antwort nicht vorhanden') !== false, $capTextTli);
unset($GLOBALS['ips']['vaillantClientFactory']);

// logVaillantCapabilities(): state/configuration-Merge-Reihenfolge direkt
// getestet -- bei einem ueberlappenden Feldnamen (hier bewusst konstruiert,
// in den echten Fixtures oben gibt es keine Ueberlappung) muss der
// state-Wert (Ist-/Live-Wert) gewinnen, nicht der configuration-Wert, siehe
// Kommentar an logVaillantCapabilities().
$logVaillantCapabilities = new ReflectionMethod(WPHub::class, 'logVaillantCapabilities');
$logVaillantCapabilities->setAccessible(true);
$GLOBALS['ips']['debug'] = [];
$overlapSystem = [
    'configuration' => ['dhw' => [['index' => 255, 'tapping_setpoint' => 999]]],
    'state' => ['dhw' => [['index' => 255, 'tapping_setpoint' => 50]]],
];
$logVaillantCapabilities->invoke($mod, 'sys-overlap', 'tli', $overlapSystem);
$overlapDebug = array_values(array_filter($GLOBALS['ips']['debug'], fn ($d) => $d['topic'] === 'Vaillant/steuerungsfaehigkeiten'));
check('logVaillantCapabilities(): bei ueberlappendem Feld gewinnt state (50) vor configuration (999)', isset($overlapDebug[0]) && strpos($overlapDebug[0]['text'], 'Warmwasser-Sollwert: aktueller Wert 50') !== false, $overlapDebug[0]['text'] ?? 'null');

// Fix 0.15.2 (Markus' Dump vom 29.09.2026 + seine echte tli-Rohantwort
// vom 25.09.2026): Zonen-Heizparameter stehen VERSCHACHTELT in
// configuration.zones[i].heating, Wertebereich Warmwasser + is_active in
// properties.* -- bis 0.15.1 beides faelschlich als "NICHT vorhanden"
// gemeldet. Fixture 1:1 (gekuerzt) aus vaillant_tli_2026-09-25_210547_raw.json.
$GLOBALS['ips']['debug'] = [];
$nestedSystem = [
    'state' => [
        'zones' => [
            ['index' => 0, 'current_special_function' => 'NONE', 'desired_room_temperature_setpoint_heating' => 20],
            ['index' => 1],
        ],
        'dhw' => [['index' => 255, 'current_special_function' => 'REGULAR']],
    ],
    'configuration' => [
        'zones' => [
            ['index' => 0, 'heating' => ['manual_mode_setpoint_heating' => 20, 'operation_mode_heating' => 'MANUAL', 'set_back_temperature' => 18]],
            ['index' => 1, 'heating' => []],
        ],
        'dhw' => [['index' => 255, 'tapping_setpoint' => 50, 'operation_mode_dhw' => 'TIME_CONTROLLED']],
    ],
    'properties' => [
        'zones' => [
            ['index' => 0, 'is_active' => true],
            ['index' => 1, 'is_active' => false],
        ],
        'dhw' => [['index' => 255, 'max_setpoint' => 70, 'min_setpoint' => 35]],
    ],
];
$logVaillantCapabilities->invoke($mod, 'sys-nested', 'tli', $nestedSystem);
$nestedDebug = array_values(array_filter($GLOBALS['ips']['debug'], fn ($d) => $d['topic'] === 'Vaillant/steuerungsfaehigkeiten'));
$nestedText = $nestedDebug[0]['text'] ?? '';
check('Capabilities (0.15.2): Betriebsart Heizen aus configuration.zones[0].heating gefunden', strpos($nestedText, 'Betriebsart Heizen: aktueller Wert "MANUAL" (Rohfeld heating.operation_mode_heating)') !== false, $nestedText);
check('Capabilities (0.15.2): manueller Sollwert aus heating.manual_mode_setpoint_heating (nicht aus dem wirksamen Sollwert)', strpos($nestedText, 'Manueller Sollwert (Raumtemperatur): aktueller Wert 20 (Rohfeld heating.manual_mode_setpoint_heating)') !== false, $nestedText);
check('Capabilities (0.15.2): Absenktemperatur 18 aus heating.set_back_temperature', strpos($nestedText, 'Absenktemperatur: aktueller Wert 18 (Rohfeld heating.set_back_temperature)') !== false, $nestedText);
check('Capabilities (0.15.2): Quick Veto zeigt die Sonderfunktion der Zone (NONE)', strpos($nestedText, 'aktueller Wert "NONE" (Rohfeld current_special_function)') !== false, $nestedText);
check('Capabilities (0.15.2): DHW-Wertebereich 35–70 aus properties.dhw gelesen', strpos($nestedText, 'von der API selbst geliefert: 35–70') !== false, $nestedText);
check('Capabilities (0.15.2): aktive Zone als aktiv markiert', strpos($nestedText, 'echtes index-Feld: 0 -- aktiv: ja ---') !== false, $nestedText);
check('Capabilities (0.15.2): inaktive Zone (properties.is_active=false) als NICHT aktiv markiert', strpos($nestedText, 'echtes index-Feld: 1 -- aktiv: NEIN') !== false, $nestedText);

$readAttrInt = new ReflectionMethod(WPHub::class, 'ReadAttributeInteger');
$readAttrInt->setAccessible(true);

// maintainDeviceEnergyVaillant()/maintainDailyEnergyVariable(): Aggregation
// ueber ALLE drei Geraete von $realEmfFixture, mit Wh-Werten grob nach
// Markus' echter Buckets-Antwort (29.09.2026), aber auf glatte Vielfache von
// 1000 Wh gerundet (exakte Float-Vergleiche in den Pruefungen unten, keine
// Rundungsfragen). electric_backup_heater hat laut echter Antwort GAR KEINEN
// EARNED_ENVIRONMENT_ENERGY-Kanal (reiner Widerstandsheizer, keine Umwelt-
// energie) -- secondary_heat_generators[0] hat KEINE DOMESTIC_HOT_WATER-
// Kanaele (nur der Haupt-Waermeerzeuger bereitet Warmwasser). Beides bewusst
// in der Fixture nachgebildet, keine erfundene Symmetrie.
$maintainDeviceEnergyVaillant = new ReflectionMethod(WPHub::class, 'maintainDeviceEnergyVaillant');
$maintainDeviceEnergyVaillant->setAccessible(true);

// Fund 30.09.2026 (Markus + Dashboard-Sitzung, echter Rohdump "dump (7).txt"):
// total_consumption ist bei einem Fenster, das mehrere UTC-Tage beruehrt,
// NICHT auf das Fenster geclippt -- die Fixtures bilden das jetzt nach
// (siehe Klassenkommentar an maintainDeviceEnergyVaillant()): 'data'-Eintraege
// mit echtem start_date statt eines einzelnen total_consumption-Werts, ein
// Kanal bewusst mit einem "Gift"-Eintrag VOR dem Fenster (muss rausgefiltert
// werden) UND einem irrefuehrend hohen total_consumption (muss ignoriert
// werden).
$vaillantTodayWindowUtcForFixture = new ReflectionMethod(WPHub::class, 'vaillantTodayWindowUtc');
$vaillantTodayWindowUtcForFixture->setAccessible(true);
[$fixtureFrom] = $vaillantTodayWindowUtcForFixture->invoke($mod);
$fixtureNow = $fixtureFrom->modify('+1 hour');
$fixtureBeforeWindow = $fixtureFrom->modify('-1 day');
function vaiHourBucket(float $valueWh, \DateTimeImmutable $start, ?float $misleadingTotalConsumption = null): array
{
    return [
        'total_consumption' => $misleadingTotalConsumption ?? $valueWh,
        'data' => [['start_date' => $start->format('Y-m-d\TH:i:s\Z'), 'value' => $valueWh]],
    ];
}
$fakeVaiEnergy = new FakeVaillant('germany');
$fakeVaiEnergy->bucketsByChannel = [
    // Absichtlich mit einem Eintrag VOR dem Fenster (5000 Wh, muss raus-
    // gefiltert werden) UND einer irrefuehrenden total_consumption (7000,
    // muss ignoriert werden) -- erwartete Summe bleibt 2000 (nur der
    // Eintrag ab $from), exakt das Muster aus dem echten Fund.
    '24ebf2ce-aaa2-5ce4-8ad5-540451164f8f/HEATING/CONSUMED_ELECTRICAL_ENERGY' => [
        'total_consumption' => 7000,
        'data' => [
            ['start_date' => $fixtureBeforeWindow->format('Y-m-d\TH:i:s\Z'), 'value' => 5000],
            ['start_date' => $fixtureFrom->format('Y-m-d\TH:i:s\Z'), 'value' => 2000],
        ],
    ],
    '24ebf2ce-aaa2-5ce4-8ad5-540451164f8f/DOMESTIC_HOT_WATER/CONSUMED_ELECTRICAL_ENERGY' => vaiHourBucket(3000, $fixtureNow),
    '24ebf2ce-aaa2-5ce4-8ad5-540451164f8f/HEATING/EARNED_ENVIRONMENT_ENERGY' => vaiHourBucket(10000, $fixtureNow),
    '24ebf2ce-aaa2-5ce4-8ad5-540451164f8f/DOMESTIC_HOT_WATER/EARNED_ENVIRONMENT_ENERGY' => vaiHourBucket(8000, $fixtureNow),
    '24ebf2ce-aaa2-5ce4-8ad5-540451164f8f/HEATING/HEAT_GENERATED' => vaiHourBucket(12000, $fixtureNow),
    '24ebf2ce-aaa2-5ce4-8ad5-540451164f8f/DOMESTIC_HOT_WATER/HEAT_GENERATED' => vaiHourBucket(11000, $fixtureNow),
    '69c224b0-a96a-53b5-86f5-27e83bc58cad/DOMESTIC_HOT_WATER/CONSUMED_ELECTRICAL_ENERGY' => vaiHourBucket(0, $fixtureNow),
    '69c224b0-a96a-53b5-86f5-27e83bc58cad/HEATING/CONSUMED_ELECTRICAL_ENERGY' => vaiHourBucket(1000, $fixtureNow),
    '69c224b0-a96a-53b5-86f5-27e83bc58cad/DOMESTIC_HOT_WATER/HEAT_GENERATED' => vaiHourBucket(0, $fixtureNow),
    '69c224b0-a96a-53b5-86f5-27e83bc58cad/HEATING/HEAT_GENERATED' => vaiHourBucket(1000, $fixtureNow),
    '133bf9e8-9090-52d3-8366-bd5609e348b2/HEATING/CONSUMED_ELECTRICAL_ENERGY' => vaiHourBucket(8000, $fixtureNow),
    '133bf9e8-9090-52d3-8366-bd5609e348b2/HEATING/EARNED_ENVIRONMENT_ENERGY' => vaiHourBucket(30000, $fixtureNow),
    '133bf9e8-9090-52d3-8366-bd5609e348b2/HEATING/HEAT_GENERATED' => vaiHourBucket(38000, $fixtureNow),
];
$setAttr->invoke($mod, 'VAI_Token', json_encode(['accessToken' => 'tok', 'refreshToken' => 'ref', 'expiresAt' => time() + 3600]));
$energyBundle = ['accessToken' => 'tok', 'refreshToken' => 'ref', 'expiresAt' => time() + 3600];
$maintainDeviceEnergyVaillant->invoke($mod, 'HPVAIEN_', 'Test-Energie-Wärmepumpe', $fakeVaiEnergy, $energyBundle, 'sys-energy-1', $realEmfFixture);
check('Energie: EnergieHeizenHeute = 11.0 kWh (2000+1000+8000 Wh ueber alle Geraete)', ($GLOBALS['ips']['variables']['HPVAIEN_EnergieHeizenHeute']['value'] ?? null) === 11.0);
check('Energie: EnergieWarmwasserHeute = 3.0 kWh (nur primary_heat_generator liefert DHW)', ($GLOBALS['ips']['variables']['HPVAIEN_EnergieWarmwasserHeute']['value'] ?? null) === 3.0);
check('Energie: EnergieGesamtHeute = 14.0 kWh (Heizen+Warmwasser)', ($GLOBALS['ips']['variables']['HPVAIEN_EnergieGesamtHeute']['value'] ?? null) === 14.0);
check('Energie: WaermeHeizenHeute = 51.0 kWh (erzeugte Waerme, alle drei Geraete)', ($GLOBALS['ips']['variables']['HPVAIEN_WaermeHeizenHeute']['value'] ?? null) === 51.0);
check('Energie: WaermeWarmwasserHeute = 11.0 kWh', ($GLOBALS['ips']['variables']['HPVAIEN_WaermeWarmwasserHeute']['value'] ?? null) === 11.0);
check('Energie: UmweltenergieHeizenHeute = 40.0 kWh (electric_backup_heater hat KEINEN EARNED-Kanal, faellt korrekt raus)', ($GLOBALS['ips']['variables']['HPVAIEN_UmweltenergieHeizenHeute']['value'] ?? null) === 40.0);
check('Energie: UmweltenergieWarmwasserHeute = 8.0 kWh (nur primary_heat_generator)', ($GLOBALS['ips']['variables']['HPVAIEN_UmweltenergieWarmwasserHeute']['value'] ?? null) === 8.0);
check('Energie: alle Variablen nutzen NRG.kWh', ($GLOBALS['ips']['variables']['HPVAIEN_EnergieHeizenHeute']['profile'] ?? '') === 'NRG.kWh');
check('Energie: EnergieHeizenHeute wird NICHT automatisch archiviert (Review 30.10.2026)', ($GLOBALS['ips']['archived'][$GLOBALS['ips']['variables']['HPVAIEN_EnergieHeizenHeute']['id']] ?? false) === false);
check('Energie: ruft getDeviceDataBuckets() fuer alle 13 Kanaele der drei Geraete auf (kein Kanal ausgelassen/doppelt)', count($fakeVaiEnergy->bucketsCalls) === 13, count($fakeVaiEnergy->bucketsCalls));
check('Energie: Buckets-Aufruf nutzt HOUR-Aufloesung (Fund 30.09.2026: DAY war bei UTC-Tag-uebergreifendem Fenster nicht geclippt)', $fakeVaiEnergy->bucketsCalls[0]['resolution'] === 'HOUR', $fakeVaiEnergy->bucketsCalls[0]['resolution']);
check('Energie: "Gift"-Eintrag VOR dem Fenster (5000 Wh) wird rausgefiltert, irrefuehrende total_consumption (7000) ignoriert', ($GLOBALS['ips']['variables']['HPVAIEN_EnergieHeizenHeute']['value'] ?? null) === 11.0);

// Fund 30.09.2026 (m_rothenpieler, 0,03 statt 0,9 kWh "Heizen heute"): die
// Rohdaten des ECHTEN automatischen Energie-Takts waren bisher gar nicht
// einsehbar, nur der manuelle TestEmfEndpoint()-Knopf hat sie per SendDebug
// rausgegeben (Topic 'Vaillant/emf-buckets-Rohdaten'). Neuer, eigener Topic
// 'Vaillant/emf-energie-buckets-Rohdaten' fuer den echten Takt, damit sich
// so ein Fund kuenftig ohne Extra-Klick nachvollziehen laesst.
$echterTaktDebugEntries = array_values(array_filter($GLOBALS['ips']['debug'], fn ($d) => $d['topic'] === 'Vaillant/emf-energie-buckets-Rohdaten'));
check('Energie: Buckets-Rohdaten des ECHTEN Takts gehen per SendDebug raus, einer je Kanal (13x)', count($echterTaktDebugEntries) === 13, count($echterTaktDebugEntries));
check('Energie: Debug-Eintrag des echten Takts nennt Geraeterolle/Kanal im Text', strpos($echterTaktDebugEntries[0]['text'] ?? '', 'primary_heat_generator/') === 0, $echterTaktDebugEntries[0]['text'] ?? 'null');

// Fund 29.09.2026 (Markus, Forum-Post): das Zeitfenster muss auf ORTSZEIT-
// Mitternacht starten, nicht UTC-Mitternacht -- sonst faellt der Tageswechsel
// je nach Sommer-/Winterzeit auf 01:00/02:00 Uhr Ortszeit statt Mitternacht.
// Pruefung: das tatsaechlich angefragte 'from' entspricht Ortszeit-Mitternacht
// (nach UTC gewandelt), nicht UTC-Mitternacht.
$berlinNow = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
$expectedLocalMidnightUtc = $berlinNow->setTime(0, 0, 0)->setTimezone(new DateTimeZone('UTC'));
$utcMidnight = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTime(0, 0, 0);
$actualFrom = $fakeVaiEnergy->bucketsCalls[0]['from'];
check('Energie: Zeitfenster beginnt an Ortszeit-Mitternacht (nach UTC gewandelt), nicht an UTC-Mitternacht', $actualFrom->format('Y-m-d\TH:i:s') === $expectedLocalMidnightUtc->format('Y-m-d\TH:i:s'), $actualFrom->format('c') . ' vs. erwartet ' . $expectedLocalMidnightUtc->format('c'));
if ($berlinNow->getOffset() !== 0) {
    // Nur aussagekraeftig, wenn Berlin ueberhaupt einen UTC-Versatz hat (immer
    // der Fall, CET=+1h/CEST=+2h) -- Gegenprobe, dass der alte UTC-Mitternacht-
    // Fehler nicht wieder einschleicht.
    check('Energie: Zeitfenster ist NICHT mehr UTC-Mitternacht (Regressionsschutz fuer den CET/CEST-Fund)', $actualFrom->format('Y-m-d\TH:i:s') !== $utcMidnight->format('Y-m-d\TH:i:s'));
}

// vaillantLocalTimezone(): direkt getestet -- Vereinigtes Koenigreich bekommt
// eine eigene Zeitzone (GMT/BST, abweichend von CET/CEST), alle anderen
// VAILLANT_COUNTRIES teilen sich Europe/Berlin (identische EU-weite
// Umstellungstermine).
$vaillantLocalTimezone = new ReflectionMethod(WPHub::class, 'vaillantLocalTimezone');
$vaillantLocalTimezone->setAccessible(true);
$GLOBALS['ips']['properties']['VAI_Country'] = 'germany';
check('vaillantLocalTimezone(): Deutschland -> Europe/Berlin', $vaillantLocalTimezone->invoke($mod)->getName() === 'Europe/Berlin');
$GLOBALS['ips']['properties']['VAI_Country'] = 'austria';
check('vaillantLocalTimezone(): Oesterreich -> Europe/Berlin (dieselbe CET/CEST-Zone)', $vaillantLocalTimezone->invoke($mod)->getName() === 'Europe/Berlin');
$GLOBALS['ips']['properties']['VAI_Country'] = 'unitedkingdom';
check('vaillantLocalTimezone(): Vereinigtes Koenigreich -> Europe/London (eigene Zone)', $vaillantLocalTimezone->invoke($mod)->getName() === 'Europe/London');
$GLOBALS['ips']['properties']['VAI_Country'] = 'germany';

// GetFunctions(): dailyEnergyHeatingID/-DHWID/-TotalID sind dieselben Idents
// wie bei Panasonic, bereits herstellerneutral -- keine eigene Verkabelung
// fuer Vaillant noetig, hier nur gegengeprueft.
$setAttr->invoke($mod, 'VAI_DeviceList', json_encode([['guid' => 'sys-energy-1', 'prefix' => 'HPVAIEN_', 'name' => 'Test-Energie-Wärmepumpe']]));
$functionsEnergy = $mod->GetFunctions();
check('GetFunctions(): dailyEnergyHeatingID zeigt auf EnergieHeizenHeute', is_array($functionsEnergy) && count($functionsEnergy) === 1 && ($functionsEnergy[0]['dailyEnergyHeatingID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAIEN_EnergieHeizenHeute']['id']);
check('GetFunctions(): dailyEnergyDHWID zeigt auf EnergieWarmwasserHeute', is_array($functionsEnergy) && ($functionsEnergy[0]['dailyEnergyDHWID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAIEN_EnergieWarmwasserHeute']['id']);
check('GetFunctions(): dailyEnergyTotalID zeigt auf EnergieGesamtHeute', is_array($functionsEnergy) && ($functionsEnergy[0]['dailyEnergyTotalID'] ?? 0) === $GLOBALS['ips']['variables']['HPVAIEN_EnergieGesamtHeute']['id']);
check('GetFunctions(): dailyEnergyCoolingID bleibt 0 (keine Kuehl-Kanaele bei Vaillant bekannt)', ($functionsEnergy[0]['dailyEnergyCoolingID'] ?? -1) === 0);

// Randfall: keinerlei Kanal liefert einen Wert -> KEINE Variablen angelegt
// (gleiche Linie wie alle anderen optionalen Vaillant-Felder), kein Absturz.
$emptyEmfFixture = ['primary_heat_generator' => ['device_uuid' => 'dev-leer', 'data' => []], 'gateway' => null, 'solar_station' => null, 'ventilation' => null, 'secondary_heat_generators' => []];
$fakeVaiEnergyEmpty = new FakeVaillant('germany');
$maintainDeviceEnergyVaillant->invoke($mod, 'HPVAILEER2_', 'Leere Energie-Anlage', $fakeVaiEnergyEmpty, $energyBundle, 'sys-energy-leer', $emptyEmfFixture);
check('Energie: ohne jeden Kanal keine EnergieHeizenHeute-Variable (kein Rateweg, kein Platzhalterwert)', !isset($GLOBALS['ips']['variables']['HPVAILEER2_EnergieHeizenHeute']));
check('Energie: ohne jeden Kanal auch keine EnergieGesamtHeute-Variable', !isset($GLOBALS['ips']['variables']['HPVAILEER2_EnergieGesamtHeute']));

// updateVaillantEnergy(): eigener, viel selterer Takt als der Haupt-Zyklus --
// erster Aufruf holt Daten, ein SOFORT folgender zweiter Aufruf (TTL noch
// frisch) ruft getCurrentSystemEmf() NICHT erneut auf.
$updateVaillantEnergy = new ReflectionMethod(WPHub::class, 'updateVaillantEnergy');
$updateVaillantEnergy->setAccessible(true);
$writeAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt', 0);
$setAttr->invoke($mod, 'VAI_DeviceList', json_encode([['guid' => 'sys-energy-2', 'prefix' => 'HPVAIEN2_', 'name' => 'Takt-Test-Wärmepumpe']]));
$fakeVaiEnergyTakt = new FakeVaillant('germany');
$fakeVaiEnergyTakt->emfById = ['sys-energy-2' => $realEmfFixture];
$fakeVaiEnergyTakt->bucketsResult = ['total_consumption' => 500];
$updateVaillantEnergy->invoke($mod, $energyBundle, $fakeVaiEnergyTakt);
check('updateVaillantEnergy(): erster Aufruf ruft getCurrentSystemEmf() auf', $fakeVaiEnergyTakt->emfCalls === ['sys-energy-2']);
check('updateVaillantEnergy(): erster Aufruf setzt VAI_EnergyRefreshedAt', $readAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt') > 0);
$emfCallsBeforeSecondRun = count($fakeVaiEnergyTakt->emfCalls);
$updateVaillantEnergy->invoke($mod, $energyBundle, $fakeVaiEnergyTakt);
check('updateVaillantEnergy(): zweiter Aufruf (Takt noch frisch) ruft getCurrentSystemEmf() NICHT erneut auf', count($fakeVaiEnergyTakt->emfCalls) === $emfCallsBeforeSecondRun);

// Abgelaufener Takt (aelter als VAI_ENERGY_REFRESH_INTERVAL_SECONDS) loest
// einen frischen Abruf aus.
$writeAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt', time() - 100000);
$updateVaillantEnergy->invoke($mod, $energyBundle, $fakeVaiEnergyTakt);
check('updateVaillantEnergy(): abgelaufener Takt loest erneuten getCurrentSystemEmf()-Aufruf aus', count($fakeVaiEnergyTakt->emfCalls) === $emfCallsBeforeSecondRun + 1);

// Kontingent-Fehler beim Energie-Abruf setzt dieselbe Sperrfrist wie der
// Haupt-Refresh (gleiches Konto/Kontingent) -- verhindert, dass der naechste
// Haupt-Zyklus sofort erneut in dieselbe Sperre laeuft. Kein Crash, kein
// Einfluss auf bereits gesetzte Temperaturwerte.
$writeAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt', 0);
$writeAttrInt->invoke($mod, 'VAI_RetryNotBefore', 0);
$fakeVaiEnergyQuota = new FakeVaillant('germany');
$fakeVaiEnergyQuota->emfById = ['sys-energy-2' => null];
$fakeVaiEnergyQuota->quotaOnFailure = 77;
$writeAttrInt->invoke($mod, 'VAI_EnergyRetryNotBefore', 0);
$updateVaillantEnergy->invoke($mod, $energyBundle, $fakeVaiEnergyQuota);
check('updateVaillantEnergy(): Kontingent-Fehler setzt die EIGENE Energie-Sperrfrist', $readAttrInt->invoke($mod, 'VAI_EnergyRetryNotBefore') >= time() + 77);
check('updateVaillantEnergy(): Kontingent-Fehler laesst die Haupt-Sperrfrist unberuehrt (Fund 02.10.2026: TLI lief bei Energie-403 weiter)', $readAttrInt->invoke($mod, 'VAI_RetryNotBefore') === 0);
check('updateVaillantEnergy(): Kontingent-Fehler setzt VAI_EnergyRefreshedAt NICHT (naechster Zyklus versucht es wieder)', $readAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt') === 0);

// Fund 02.10.2026 (m_rothenpieler, dump (10)): currentSystem kam mit 200, der
// ERSTE Bucket-Abruf mit 403 "Quota will be replenished in 2.17:16:57" -- danach
// wurden trotzdem alle weiteren 12 Buckets abgefragt. Jetzt: nach dem ersten
// Kontingent-Fehler sofort abbrechen, keine Teilsummen schreiben, Energie-
// Sperrfrist setzen (die Haupt-Sperrfrist bleibt unberuehrt).
$writeAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt', 0);
$writeAttrInt->invoke($mod, 'VAI_EnergyRetryNotBefore', 0);
$writeAttrInt->invoke($mod, 'VAI_RetryNotBefore', 0);
$setAttr->invoke($mod, 'VAI_DeviceList', json_encode([['guid' => 'sys-energy-3', 'prefix' => 'HPVAIEN3_', 'name' => 'Kontingent-Test']]));
$fakeVaiBucketQuota = new FakeVaillant('germany');
$fakeVaiBucketQuota->emfById = ['sys-energy-3' => $realEmfFixture];
$fakeVaiBucketQuota->bucketsResult = null;
$fakeVaiBucketQuota->quotaOnFailure = 235027;
$updateVaillantEnergy->invoke($mod, $energyBundle, $fakeVaiBucketQuota);
check('Energie-Kontingent: nach dem ersten 403 wird NICHT weiter abgefragt (1 statt 13 Bucket-Abrufe)', count($fakeVaiBucketQuota->bucketsCalls) === 1, count($fakeVaiBucketQuota->bucketsCalls));
check('Energie-Kontingent: Energie-Sperrfrist aus der API-Angabe gesetzt (2 Tage 17 h)', $readAttrInt->invoke($mod, 'VAI_EnergyRetryNotBefore') >= time() + 235000);
check('Energie-Kontingent: Haupt-Sperrfrist bleibt 0 (TLI darf weiterlaufen)', $readAttrInt->invoke($mod, 'VAI_RetryNotBefore') === 0);
check('Energie-Kontingent: keine Teilsummen geschrieben (Variable bleibt unangelegt)', !isset($GLOBALS['ips']['variables']['HPVAIEN3_EnergieHeizenHeute']));
check('Energie-Kontingent: VAI_EnergyRefreshedAt bleibt 0', $readAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt') === 0);
$emfCallsBeforeLocked = count($fakeVaiBucketQuota->emfCalls);
$updateVaillantEnergy->invoke($mod, $energyBundle, $fakeVaiBucketQuota);
check('Energie-Kontingent: waehrend der Energie-Sperrfrist kein einziger API-Aufruf', count($fakeVaiBucketQuota->emfCalls) === $emfCallsBeforeLocked && count($fakeVaiBucketQuota->bucketsCalls) === 1);

// Zwei Anlagen: nach dem Kontingent-Fehler der ersten wird die zweite gar nicht
// mehr angefragt (gleiches Konto, gleiche Sperre).
$writeAttrInt->invoke($mod, 'VAI_EnergyRetryNotBefore', 0);
$writeAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt', 0);
$setAttr->invoke($mod, 'VAI_DeviceList', json_encode([['guid' => 'sys-q-a', 'prefix' => 'HPVAIQA_', 'name' => 'A'], ['guid' => 'sys-q-b', 'prefix' => 'HPVAIQB_', 'name' => 'B']]));
$fakeVaiTwoSys = new FakeVaillant('germany');
$fakeVaiTwoSys->emfById = ['sys-q-a' => null, 'sys-q-b' => $realEmfFixture];
$fakeVaiTwoSys->quotaOnFailure = 600;
$updateVaillantEnergy->invoke($mod, $energyBundle, $fakeVaiTwoSys);
check('Energie-Kontingent: zweite Anlage wird nach dem Fehler der ersten nicht mehr angefragt', $fakeVaiTwoSys->emfCalls === ['sys-q-a'], json_encode($fakeVaiTwoSys->emfCalls));
$setAttr->invoke($mod, 'VAI_DeviceList', json_encode([['guid' => 'sys-energy-3', 'prefix' => 'HPVAIEN3_', 'name' => 'Kontingent-Test']]));

// Takt 4 Stunden: nach 3 h noch frisch, nach 5 h faellig.
$writeAttrInt->invoke($mod, 'VAI_EnergyRetryNotBefore', 0);
$fakeVaiTakt4h = new FakeVaillant('germany');
$fakeVaiTakt4h->emfById = ['sys-energy-3' => $realEmfFixture];
$fakeVaiTakt4h->bucketsResult = ['total_consumption' => 1, 'data' => []];
$writeAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt', time() - 3 * 3600);
$updateVaillantEnergy->invoke($mod, $energyBundle, $fakeVaiTakt4h);
check('Energie-Takt: nach 3 h noch kein neuer Abruf', $fakeVaiTakt4h->emfCalls === []);
$writeAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt', time() - 5 * 3600);
$updateVaillantEnergy->invoke($mod, $energyBundle, $fakeVaiTakt4h);
check('Energie-Takt: nach 5 h neuer Abruf', $fakeVaiTakt4h->emfCalls === ['sys-energy-3']);

// Aufraeumen fuer nachfolgende Bloecke.
$writeAttrInt->invoke($mod, 'VAI_RetryNotBefore', 0);
$writeAttrInt->invoke($mod, 'VAI_EnergyRetryNotBefore', 0);
$writeAttrInt->invoke($mod, 'VAI_EnergyRefreshedAt', 0);
$setAttr->invoke($mod, 'VAI_Token', '');
$setAttr->invoke($mod, 'VAI_DeviceList', '[]');

// snakeCaseKeysDeep(): reine Konvertierungslogik direkt getestet, mit
// realistischem camelCase wie es die echte myVAILLANT-API liefert (Quelltext
// myPyllant.utils.dict_to_snake_case gegengelesen 25.09.2026).
$snakeCase = new ReflectionMethod(WPHUB_VaillantClient::class, 'snakeCaseKeysDeep');
$snakeCase->setAccessible(true);
$camel = [
    'outdoorTemperature' => 7.5,
    'systemFlowTemperature' => 38.2,
    // Akronym DHW: JEDER Grossbuchstabe bekommt einen eigenen Unterstrich
    // (Python-Regex trennt nicht nach Wortgruppen) -- deshalb "d_h_w", nicht
    // "dhw". Das ist genau die Schreibweise, die maintainDeviceVariablesVaillant()
    // fuer tli-Anlagen bereits erwartet.
    'cylinderTemperatureSensorTopDHW' => 48.5,
    'nestedList' => [
        ['zoneIndex' => 0, 'currentRoomTemperature' => 21.0],
        ['zoneIndex' => 1, 'currentRoomTemperature' => 19.5],
    ],
];
$snaked = $snakeCase->invoke(null, $camel);
check('snakeCaseKeysDeep(): einfaches camelCase korrekt konvertiert', array_key_exists('outdoor_temperature', $snaked) && $snaked['outdoor_temperature'] === 7.5, json_encode($snaked));
check('snakeCaseKeysDeep(): Akronym DHW wird buchstabenweise getrennt (d_h_w, nicht dhw)', array_key_exists('cylinder_temperature_sensor_top_d_h_w', $snaked), json_encode(array_keys($snaked)));
check('snakeCaseKeysDeep(): verschachtelte Listen-Elemente werden ebenfalls konvertiert', ($snaked['nested_list'][0]['current_room_temperature'] ?? null) === 21.0 && ($snaked['nested_list'][1]['zone_index'] ?? null) === 1, json_encode($snaked['nested_list'] ?? null));

// getSystemVrc700(): Base-URL ist eigenstaendig (NICHT API_BASE_TLI mit
// anderem Pfad) und der domesticHotWater/DomesticHotWater-Ersatz laeuft VOR
// dem JSON-Dekodieren (1:1 myPyllant.api.get_systems()).
check('API_BASE_VRC700 ist eine eigene Basis-URL, nicht API_BASE_TLI-basiert', WPHUB_VaillantClient::API_BASE_VRC700 === 'https://api.vaillant-group.com/service-connected-control/vrc700/v1' && strpos(WPHUB_VaillantClient::API_BASE_VRC700, WPHUB_VaillantClient::API_BASE_TLI) === false);

// parseTliBody()/parseVrc700Body(): reine Dekodierfunktionen direkt mit
// vorgefertigtem JSON-Body getestet, ohne echtes HTTP (Muster: WPBsbLan
// parseResponseBody()).
$tliBody = json_encode(['connected' => true, 'state' => ['system' => ['outdoorTemperature' => 6.5]]]);
$parsedTli = WPHUB_VaillantClient::parseTliBody($tliBody);
check('parseTliBody(): camelCase wird zu snake_case konvertiert', ($parsedTli['state']['system']['outdoor_temperature'] ?? null) === 6.5, json_encode($parsedTli));
check('parseTliBody(): ungueltiges JSON liefert NULL', WPHUB_VaillantClient::parseTliBody('kein json') === null);

$vrc700Body = json_encode(['connected' => true, 'state' => ['system' => ['domesticHotWaterTemperature' => 47.5, 'DomesticHotWaterTargetTemperature' => 50.5]]]);
$parsedVrc700 = WPHUB_VaillantClient::parseVrc700Body($vrc700Body);
check('parseVrc700Body(): domesticHotWater wird VOR der Konvertierung zu dhw ersetzt', ($parsedVrc700['state']['system']['dhw_temperature'] ?? null) === 47.5 && ($parsedVrc700['state']['system']['dhw_target_temperature'] ?? null) === 50.5, json_encode($parsedVrc700));
check('parseVrc700Body(): ungueltiges JSON liefert NULL', WPHUB_VaillantClient::parseVrc700Body('kein json') === null);

// parseQuotaRetrySeconds(): Fund 25.09.2026 (m_rothenpieler, Forum-Post #24) --
// "Out of call volume quota. Quota will be replenished in 00:02:51."
check('parseQuotaRetrySeconds(): Vaillants genauer Wortlaut wird erkannt (2:51 + 10s Puffer)', WPHUB_VaillantClient::parseQuotaRetrySeconds('Out of call volume quota. Quota will be replenished in 00:02:51.') === (2 * 60 + 51 + 10));
check('parseQuotaRetrySeconds(): zweistellige Stunden werden korrekt erfasst', WPHUB_VaillantClient::parseQuotaRetrySeconds('replenished in 01:02:03') === (3600 + 120 + 3 + 10));
check('parseQuotaRetrySeconds(): Tage-Praefix "2.17:16:57" (Fund 02.10.2026, EMF-Buckets) wird erfasst', WPHUB_VaillantClient::parseQuotaRetrySeconds('Out of call volume quota. Quota will be replenished in 2.17:16:57.') === (2 * 86400 + 17 * 3600 + 16 * 60 + 57 + 10));
check('parseQuotaRetrySeconds(): ohne erkennbares Zeitmuster ein sicherer Standardwert (5 min)', WPHUB_VaillantClient::parseQuotaRetrySeconds('irgendein anderer 403-Text') === 300);

// failApi() (privat): setzt quotaRetryAfterSeconds NUR bei HTTP 403, direkt
// am echten Client geprueft (keine Attrappe -- das ist die Verdrahtung, die
// die Attrappe selbst umgeht).
$realVaiClient = new WPHUB_VaillantClient('germany');
$failApi = new ReflectionMethod(WPHUB_VaillantClient::class, 'failApi');
$failApi->setAccessible(true);
check('failApi(): quotaRetryAfterSeconds ist anfangs NULL', $realVaiClient->quotaRetryAfterSeconds === null);
$failApi->invoke($realVaiClient, 'Testaufruf', ['status' => 500, 'body' => 'Serverfehler']);
check('failApi(): HTTP 500 setzt quotaRetryAfterSeconds NICHT', $realVaiClient->quotaRetryAfterSeconds === null);
$failApi->invoke($realVaiClient, 'Testaufruf', ['status' => 403, 'body' => 'Out of call volume quota. Quota will be replenished in 00:00:30.']);
check('failApi(): HTTP 403 setzt quotaRetryAfterSeconds aus dem Antworttext', $realVaiClient->quotaRetryAfterSeconds === 40, (string)$realVaiClient->quotaRetryAfterSeconds);
check('failApi(): HTTP 403 MIT Kontingent-Wortlaut ist keine Firewall-Meldung', $realVaiClient->blockIsFirewall === false);
// Fund 17.11.2026 (cbeham): ganze HTML-Seite der Vaillant-Web-Firewall statt Kontingent-Meldung
$firewallPage = "<!doctype html>\n<html lang=\"en\">\n<head>\n  <meta charset=\"utf-8\">\n  <title>Vaillant Group | Ooops. Something went wrong.</title>\n  <meta name=\"author\" content=\"Team Trixie\">\n<link rel=\"stylesheet\" href=\"https://dspwaf.blob.c";
$realVaiFw = new WPHUB_VaillantClient('germany');
$failApi->invoke($realVaiFw, 'Token renewal', ['status' => 403, 'body' => $firewallPage]);
check('failApi(): HTTP 403 mit HTML-Seite ohne Kontingent-Wortlaut gilt als Firewall-Sperre', $realVaiFw->blockIsFirewall === true);
check('failApi(): auch die Firewall-Sperre behaelt die sichere Pause (300 s)', $realVaiFw->quotaRetryAfterSeconds === 300, (string)$realVaiFw->quotaRetryAfterSeconds);
check('failApi(): die Fehlerzeile zeigt den Seitentitel statt der HTML-Tags', strpos($realVaiFw->getLastError(), 'Ooops. Something went wrong.') !== false && strpos($realVaiFw->getLastError(), '<') === false && strpos($realVaiFw->getLastError(), 'doctype') === false, $realVaiFw->getLastError());
check('compactBody(): Text ohne HTML bleibt unveraendert (bis 300 Zeichen)', WPHUB_VaillantClient::compactBody('Serverfehler') === 'Serverfehler');
check('compactBody(): HTML ohne <title> wird auf den Text ohne Tags reduziert', WPHUB_VaillantClient::compactBody('<html><body><h1>Gesperrt</h1><script>x()</script></body></html>') === 'Gesperrt');

// Token-Attribut ist eigenstaendig (VAI_Token, nicht CC_Token).
check('vaillantTokenBundle() ohne Token: null', $vaillantTokenBundle->invoke($mod) === null);
$setAttr->invoke($mod, 'VAI_Token', json_encode(['accessToken' => 'tok', 'refreshToken' => 'ref', 'expiresAt' => time() + 3600]));
check('vaillantTokenBundle() mit gesetztem VAI_Token: liefert Buendel', ($vaillantTokenBundle->invoke($mod)['accessToken'] ?? null) === 'tok');

// updateVaillant(): waehrend einer Kontingent-Sperrfrist wird GAR NICHTS
// versucht (keine erneute Anfrage, kein Status-Wechsel) -- sonst wuerde
// jeder Zyklus die Sperre nur verlaengern (Fund m_rothenpieler, s.o.).
$updateVaillant = new ReflectionMethod(WPHub::class, 'updateVaillant');
$updateVaillant->setAccessible(true);
$getStatus = new ReflectionMethod(WPHub::class, 'GetStatus');
$getStatus->setAccessible(true);
$setStatus = new ReflectionMethod(WPHub::class, 'SetStatus');
$setStatus->setAccessible(true);
$writeRetry = new ReflectionMethod(WPHub::class, 'WriteAttributeInteger');
$writeRetry->setAccessible(true);
// Gueltiges, nicht ablaufendes Token hinterlegen, damit vaillantEnsureToken()
// sofort durchreicht und updateVaillant() bis zum eigentlichen API-Aufruf kommt.
$setAttr->invoke($mod, 'VAI_Token', json_encode(['accessToken' => 'tok', 'refreshToken' => 'ref', 'expiresAt' => time() + 3600]));
$fakeVaiQuota = new FakeVaillant('germany');
$fakeVaiQuota->homesResult = null; // simuliert einen fehlgeschlagenen Abruf
$fakeVaiQuota->quotaRetryAfterSeconds = 45;
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiQuota) {
    return $fakeVaiQuota;
};

// VAI_SystemsCache aus fruehreren Testblock-Laeufen desselben $mod zuruecksetzen
// (dieselbe Randfalle wie bei VAI_RetryNotBefore weiter unten: ein warmer Cache
// wuerde getHomes() der Attrappe gar nicht erst aufrufen und die folgenden
// Pruefungen aus dem falschen Grund bestehen lassen).
$writeRetry->invoke($mod, 'VAI_SystemsCacheAt', 0);
$setStatus->invoke($mod, 999); // Wachposten-Wert, den nur ein echter Durchlauf aendern wuerde
$writeRetry->invoke($mod, 'VAI_RetryNotBefore', time() + 120);
$logCountBeforeBlocked = count($GLOBALS['ips']['log']);
$updateVaillant->invoke($mod);
check('updateVaillant() waehrend der Sperrfrist: Status bleibt unangetastet (kein Versuch)', $getStatus->invoke($mod) === 999);
check('updateVaillant() waehrend der Sperrfrist: protokolliert nichts (kein Log-Eintrag)', count($GLOBALS['ips']['log']) === $logCountBeforeBlocked);
check('updateVaillant() waehrend der Sperrfrist: ruft getHomes() der Attrappe gar nicht erst auf', $fakeVaiQuota->homesCalls === 0);

$writeRetry->invoke($mod, 'VAI_RetryNotBefore', time() - 5); // Sperrfrist bereits abgelaufen
$readRetry = new ReflectionMethod(WPHub::class, 'ReadAttributeInteger');
$readRetry->setAccessible(true);
$before = time();
$updateVaillant->invoke($mod);
check('updateVaillant() nach Ablauf der Sperrfrist: unternimmt wieder einen Versuch', $fakeVaiQuota->homesCalls === 1);
$newRetry = $readRetry->invoke($mod, 'VAI_RetryNotBefore');
check('updateVaillant() setzt bei einem Kontingent-Fehler eine NEUE Sperrfrist aus quotaRetryAfterSeconds', $newRetry >= $before + 45 && $newRetry <= $before + 47, $newRetry . ' vs. ' . ($before + 45));
$lastLog = end($GLOBALS['ips']['log']);
check('updateVaillant() protokolliert den Kontingent-Fehler klar erkennbar', strpos($lastLog, 'Kontingent') !== false, $lastLog);
unset($GLOBALS['ips']['vaillantClientFactory']);

// vaillantEnsureToken(): dieselbe Kontingent-Sperrfrist gilt auch, wenn die
// TOKEN-ERNEUERUNG (nicht der Datenabruf) am Kontingent scheitert -- Fund
// 25.09.2026, m_rothenpieler/Forum-Post #28: vorher wurde das wie ein
// kaputter Zugangsschluessel behandelt und der Aktualisierungstimer ganz
// abgeschaltet, obwohl es nur eine voruebergehende Sperre war. Ein
// ABGELAUFENES Token hinterlegen, damit vaillantEnsureToken() tatsaechlich
// refresh() aufruft.
$writeRetry->invoke($mod, 'VAI_RetryNotBefore', 0); // Sperrfrist aus dem vorigen Test zuruecksetzen
$setAttr->invoke($mod, 'VAI_Token', json_encode(['accessToken' => 'alt', 'refreshToken' => 'ref', 'expiresAt' => time() - 10]));
$setTimerInterval = new ReflectionMethod(WPHub::class, 'SetTimerInterval');
$setTimerInterval->setAccessible(true);

$fakeVaiRefreshQuota = new FakeVaillant('germany');
$fakeVaiRefreshQuota->refreshResult = null; // Erneuerung schlaegt fehl
$fakeVaiRefreshQuota->quotaRetryAfterSeconds = 33;
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiRefreshQuota) {
    return $fakeVaiRefreshQuota;
};
$setTimerInterval->invoke($mod, 'WPHUB_UpdateTimer', 600000); // wie Markus' 600s-Intervall
$before2 = time();
$updateVaillant->invoke($mod);
check('vaillantEnsureToken(): ruft refresh() der Attrappe tatsaechlich auf', $fakeVaiRefreshQuota->refreshCalls === 1);
check('vaillantEnsureToken(): Kontingent-Fehler bei der Erneuerung setzt eine Sperrfrist', $readRetry->invoke($mod, 'VAI_RetryNotBefore') >= $before2 + 33);
check('vaillantEnsureToken(): der Aktualisierungstimer bleibt AN (nicht wie bei einem echten Login-Fehler abgeschaltet)', $mod->GetTimerInterval('WPHUB_UpdateTimer') === 600000);
$lastLog2 = end($GLOBALS['ips']['log']);
check('vaillantEnsureToken(): Protokollzeile nennt "Kontingent", nicht "bitte neu anmelden"', strpos($lastLog2, 'Kontingent') !== false && strpos($lastLog2, 'neu anmelden') === false, $lastLog2);

// Fund 17.11.2026 (cbeham): dieselbe Erneuerung scheitert an einer Firewall-Seite -- die Meldung darf NICHT
// "Kontingent aufgebraucht" sagen, die Pause und der laufende Timer bleiben wie beim Kontingent.
$writeRetry->invoke($mod, 'VAI_RetryNotBefore', 0);
$setAttr->invoke($mod, 'VAI_Token', json_encode(['accessToken' => 'alt', 'refreshToken' => 'ref', 'expiresAt' => time() - 10]));
$fakeVaiRefreshFw = new FakeVaillant('germany');
$fakeVaiRefreshFw->refreshResult = null;
$fakeVaiRefreshFw->quotaRetryAfterSeconds = 300;
$fakeVaiRefreshFw->blockIsFirewall = true;
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiRefreshFw) {
    return $fakeVaiRefreshFw;
};
$setTimerInterval->invoke($mod, 'WPHUB_UpdateTimer', 600000);
$beforeFw = time();
$updateVaillant->invoke($mod);
$logFw = end($GLOBALS['ips']['log']);
check('Firewall-Sperre bei der Token-Erneuerung: Protokoll nennt die Firewall und NICHT "Kontingent aufgebraucht"', strpos($logFw, 'Firewall') !== false && strpos($logFw, 'Kontingent aufgebraucht') === false, $logFw);
check('Firewall-Sperre bei der Token-Erneuerung: Pause gesetzt und Timer bleibt an', $readRetry->invoke($mod, 'VAI_RetryNotBefore') >= $beforeFw + 300 && $mod->GetTimerInterval('WPHUB_UpdateTimer') === 600000);
$writeRetry->invoke($mod, 'VAI_RetryNotBefore', 0);

// Gegenprobe: eine ECHTE Erneuerungs-Fehlermeldung (kein Kontingent-Muster)
// schaltet den Timer weiterhin ab, wie vor diesem Fix -- keine Regression.
$writeRetry->invoke($mod, 'VAI_RetryNotBefore', 0); // Sperrfrist aus dem Kontingent-Fall oben zuruecksetzen
$setAttr->invoke($mod, 'VAI_Token', json_encode(['accessToken' => 'alt', 'refreshToken' => 'abgelaufen', 'expiresAt' => time() - 10]));
$fakeVaiRefreshBroken = new FakeVaillant('germany');
$fakeVaiRefreshBroken->refreshResult = null;
$fakeVaiRefreshBroken->quotaRetryAfterSeconds = null; // KEIN Kontingent-Fehler
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiRefreshBroken) {
    return $fakeVaiRefreshBroken;
};
$setTimerInterval->invoke($mod, 'WPHUB_UpdateTimer', 600000);
$updateVaillant->invoke($mod);
check('vaillantEnsureToken(): ein ECHTER Erneuerungs-Fehler (kein Kontingent) schaltet den Timer weiterhin ab', $mod->GetTimerInterval('WPHUB_UpdateTimer') === 0);
unset($GLOBALS['ips']['vaillantClientFactory']);

// Aufraeumen fuer eventuelle spaetere Bloecke.
$GLOBALS['ips']['properties']['Manufacturer'] = 'panasonic';
$setAttr->invoke($mod, 'VAI_Token', '');
$setAttr->invoke($mod, 'CC_DeviceList', '[]');
$setAttr->invoke($mod, 'VAI_DeviceList', '[]');

// ---------------------------------------------------------------------------
echo "Block 9: Logging nur auf Klick (Symcon-Review 30.10.2026)\n";
// ---------------------------------------------------------------------------
// Das Modul darf Variablen nicht von selbst archivieren -- nur ueber den
// Formular-Knopf, den der Nutzer bewusst klickt.
$floatIds = [];
$otherIds = [];
foreach ($GLOBALS['ips']['variables'] as $v) {
    if ($v['type'] === VARIABLETYPE_FLOAT) {
        $floatIds[] = $v['id'];
    } else {
        $otherIds[] = $v['id'];
    }
}
check('Logging: Testbasis hat Messwert-Variablen', count($floatIds) > 0, (string)count($floatIds));
check('Logging: nach allen Update-Zyklen ist NICHTS automatisch archiviert', array_filter($GLOBALS['ips']['archived'] ?? []) === []);
$enableText = $mod->EnableArchiving();
check('Logging: Klick schaltet alle Messwerte ein', count(array_filter($floatIds, fn ($id) => ($GLOBALS['ips']['archived'][$id] ?? false) === true)) === count($floatIds));
check('Logging: Klick fasst Status-/Schaltvariablen nicht an', count(array_filter($otherIds, fn ($id) => ($GLOBALS['ips']['archived'][$id] ?? false) === true)) === 0);
check('Logging: Rueckmeldung nennt die Zahl der Messwerte', strpos($enableText, '✅') === 0 && strpos($enableText, 'für ' . count($floatIds) . ' Messwert') !== false, $enableText);
$enableAgain = $mod->EnableArchiving();
check('Logging: zweiter Klick meldet "schon eingeschaltet" und schaltet nichts doppelt', strpos($enableAgain, 'für 0 Messwert') !== false && strpos($enableAgain, 'waren schon eingeschaltet') !== false, $enableAgain);
$GLOBALS['ips']['noArchive'] = true;
check('Logging: ohne Archiv-Instanz klare Fehlermeldung', strpos($mod->EnableArchiving(), '❌') === 0);
unset($GLOBALS['ips']['noArchive']);
$savedVars = $GLOBALS['ips']['variables'];
$GLOBALS['ips']['variables'] = [];
check('Logging: ohne Messwerte ein Hinweis statt Erfolgsmeldung', strpos($mod->EnableArchiving(), 'ℹ️') === 0);
$GLOBALS['ips']['variables'] = $savedVars;
$formJson = json_decode(file_get_contents(__DIR__ . '/../WPHub/form.json'), true);
$archButton = null;
foreach ($formJson['elements'] as $el) {
    if (($el['name'] ?? null) === 'GeneralPanel') {
        foreach ($el['items'] as $it) {
            if (($it['type'] ?? '') === 'Button' && strpos($it['onClick'] ?? '', 'WPHUB_EnableArchiving($id)') !== false) {
                $archButton = $it;
            }
        }
    }
}
check('Logging: Formular bietet den Knopf im Bereich Allgemein an', $archButton !== null);

// ---------------------------------------------------------------------------
echo "Block 10: Zweisprachigkeit (Deutsch/Englisch) und Translate()-Kosten\n";
// ---------------------------------------------------------------------------

$localeText = (string)file_get_contents(__DIR__ . '/../WPHub/locale.json');
$deTable = json_decode($localeText, true)['translations']['de'] ?? [];
$deQuelle = json_decode((string)file_get_contents(__DIR__ . '/locale-de.json'), true)['translations']['de'] ?? [];
check('locale.json: gültig, deutsche Tabelle vorhanden', count($deTable) > 200, (string)count($deTable));
check('WPHub/locale.json = .tools/locale-de.json (php .tools/locale-bauen.php)', $deTable === $deQuelle);

// Alle englischen Quelltexte einsammeln: t()-Aufrufe (per Tokenizer, nur Literale zaehlen) und form.json.
$srcTexts = [];
$dynamischeAufrufe = [];
$deutscherCode = [];
$deutschWort = '/[äöüÄÖÜß]|\b(und|oder|nicht|wird|werden|kein|keine|bitte|zuerst|für|noch|wurde|ist|sind|Wärme\w*|Fehler|Anlagen?|Konto|Zugangs\w+|Passwort|Gerät\w*|angemeldet|Aktualisierung|Heizkreis\w*|Warmwasser\w*)\b/u';
$ausnahmen = ['Vaillant/Geräte', 'Geräte']; // Debug-Themen (Kennungen), bewusst unveraendert
foreach (array_merge([__DIR__ . '/../WPHub/module.php'], glob(__DIR__ . '/../WPHub/libs/*.php')) as $file) {
    if (basename($file) === 'WPHUB_Text.php') {
        continue;
    }
    $tokens = array_values(array_filter(token_get_all((string)file_get_contents($file)), function ($t) {
        return !(is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true));
    }));
    foreach ($tokens as $i => $t) {
        if (!is_array($t)) {
            continue;
        }
        if ($t[0] === T_STRING && $t[1] === 'WPHUB_Text' && ($tokens[$i + 1][1] ?? '') === '::' && in_array(($tokens[$i + 2][1] ?? ''), ['t', 'quelle'], true) && ($tokens[$i + 3] ?? '') === '(') {
            $arg = $tokens[$i + 4] ?? null;
            if (is_array($arg) && $arg[0] === T_CONSTANT_ENCAPSED_STRING) {
                $lit = $arg[1];
                $srcTexts[$lit[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], substr($lit, 1, -1)) : stripcslashes(substr($lit, 1, -1))] = basename($file);
            } else {
                $dynamischeAufrufe[] = basename($file) . ':' . $t[2];
            }
        }
        // deutscher Text im Code (ausserhalb von t()): Umlaute, oder Saetze mit deutschen Woertern
        if (in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
            $s = $t[1];
            if (in_array(trim($s, "'\""), $ausnahmen, true)) {
                continue;
            }
            if (preg_match('/[äöüÄÖÜß]/u', $s) === 1 || (strpos(trim($s, "'\""), ' ') !== false && preg_match($deutschWort, $s) === 1)) {
                $deutscherCode[] = basename($file) . ':' . $t[2] . ' ' . mb_substr($s, 0, 50);
            }
        }
    }
}
$walkForm = function ($node, string $src) use (&$walkForm, &$srcTexts): void {
    foreach ((array)$node as $k => $v) {
        if (in_array($k, ['caption', 'confirm', 'label'], true) && is_string($v) && $v !== '') {
            $srcTexts[$v] = $src;
        } elseif (is_array($v)) {
            $walkForm($v, $src);
        }
    }
};
$walkForm(json_decode((string)file_get_contents(__DIR__ . '/../WPHub/form.json'), true), 'form.json');
// Typ-Spalte (SUITE.md): der Modulname aus module.json zaehlt als Quelltext.
$srcTexts[(string)json_decode((string)file_get_contents(__DIR__ . '/../WPHub/module.json'), true)['name']] = 'module.json';
// Kronoterm-Registertabelle: Beschreibungen, Codetexte, Bitbedeutungen und Hinweise sind englische Quelltexte in einer
// PHP-Tabelle (kein t()-Aufruf) und werden zur Laufzeit mit ausFormular() uebersetzt. Fund Store-Review 20./23.11.2026:
// Variablennamen der Kronoterm-Anbindung waren nicht lokalisiert. Deshalb zaehlen sie hier als Quelltexte.
$krDefs = require __DIR__ . '/../WPHub/libs/KronotermModbusDefinitions.php';
$krDefTexte = 0;
foreach ($krDefs as $krDef) {
    foreach (array_merge([$krDef['label'] ?? ''], array_values($krDef['choices'] ?? []), array_values($krDef['bits'] ?? []), [$krDef['note'] ?? '']) as $krText) {
        if (is_string($krText) && $krText !== '') {
            $srcTexts[$krText] = 'KronotermModbusDefinitions.php';
            $krDefTexte++;
        }
    }
}
check('Kronoterm-Registertabelle: Beschreibungen, Codetexte und Bitbedeutungen als Quelltexte erfasst', $krDefTexte > 400, (string)$krDefTexte);
// Verhalten, nicht nur Tabelle: die Texte erscheinen in der Symcon-Sprache (hier Deutsch)
check('Kronoterm-Variablenname erscheint deutsch (Register 2001)', WPHUB_KronotermModbusProfiles::variableLabel('main.ModbusReg[2001]') === 'Kronoterm: Aktive Betriebsfunktion (R2001)', WPHUB_KronotermModbusProfiles::variableLabel('main.ModbusReg[2001]'));
check('Kronoterm-Codetext erscheint deutsch (Register 2001, Code 1 = Warmwasser)', WPHUB_KronotermModbusProfiles::codeText('main.ModbusReg[2001]', 1) === 'Warmwasser', (string)WPHUB_KronotermModbusProfiles::codeText('main.ModbusReg[2001]', 1));
check('Kronoterm-Bitbedeutung erscheint deutsch (Register 2002, Bit 0)', strpos((string)WPHUB_KronotermModbusProfiles::bitfieldText('main.ModbusReg[2002]', 1), 'Zusatzquelle freigegeben') !== false, (string)WPHUB_KronotermModbusProfiles::bitfieldText('main.ModbusReg[2002]', 1));
check('Kronoterm-Variablenname bleibt auch bei laengerer Beschreibung kuerzbar (Zeichen statt Bytes)', mb_strlen(WPHUB_KronotermModbusProfiles::variableLabel('main.ModbusReg[2361]')) < 130);
check('Quelltexte gefunden (t()-Aufrufe und form.json)', count($srcTexts) > 200, (string)count($srcTexts));
check('Jeder t()-Aufruf hat einen Text als Literal (sonst fehlt er in der Prüfung)', $dynamischeAufrufe === [], implode(', ', array_slice($dynamischeAufrufe, 0, 5)));
check('Kein deutscher Text im Code ausserhalb von t() (Umlaute, deutsche Sätze)', $deutscherCode === [], implode(' | ', array_slice($deutscherCode, 0, 4)) . ' (' . count($deutscherCode) . ')');

$fehlt = [];
$platz = [];
foreach ($srcTexts as $text => $quelle) {
    if (!isset($deTable[$text])) {
        $fehlt[] = $quelle . ': ' . $text;
        continue;
    }
    $n1 = preg_match_all('/%(?:\d+\$)?[0-9]*[sdX]/', str_replace('%%', '', (string)$text));
    $n2 = preg_match_all('/%(?:\d+\$)?[0-9]*[sdX]/', str_replace('%%', '', $deTable[$text]));
    if ($n1 !== $n2) {
        $platz[] = $text;
    }
}
check('jeder Quelltext hat eine deutsche Fassung', $fehlt === [], implode(' | ', array_slice($fehlt, 0, 5)) . ' (' . count($fehlt) . ')');
check('Platzhalter: englischer und deutscher Text haben gleich viele', $platz === [], implode(' | ', array_slice($platz, 0, 5)));
$ueberzaehlig = array_diff(array_keys($deTable), array_keys($srcTexts));
check('locale.json hat keine Einträge ohne Quelltext (verwaist)', $ueberzaehlig === [], implode(' | ', array_slice($ueberzaehlig, 0, 5)));
$umlautQuelle = array_filter(array_keys($srcTexts), function ($t) {
    return preg_match('/[äöüÄÖÜß]/u', $t) === 1;
});
check('englische Quelltexte enthalten keine Umlaute', $umlautQuelle === [], implode(' | ', array_map(function ($t) { return mb_substr($t, 0, 50); }, array_slice($umlautQuelle, 0, 3))));
$gleich = array_filter(array_keys($srcTexts), function ($t) use ($deTable) {
    return isset($deTable[$t]) && $deTable[$t] === $t && preg_match('/[a-z]{4,} [a-z]{3,}/', $t) === 1;
});
check('deutsche Fassung ist nirgends nur eine Kopie des englischen Satzes', $gleich === [], implode(' | ', array_map(function ($t) { return mb_substr($t, 0, 50); }, array_slice($gleich, 0, 3))));

$germanLeft = function (string $text): bool {
    return preg_match('/[äöüÄÖÜß]|\b(und|nicht|oder|wird|kein|keine|bitte|zuerst|für|noch|Wärme\w*|Fehler|Anlagen?|Konto|Zugangs\w+|Passwort|Gerät\w*|angemeldet|aktiv|Heizkreis\w*|Warmwasser\w*|Sollwert|Erreichbar)\b/u', $text) === 1;
};
$captionsOf = function (array $node) use (&$captionsOf): array {
    $out = [];
    foreach ($node as $k => $v) {
        if (in_array($k, ['caption', 'confirm', 'label'], true) && is_string($v)) {
            $out[] = $v;
        } elseif (is_array($v)) {
            $out = array_merge($out, $captionsOf($v));
        }
    }
    return $out;
};
$refreshPan = new ReflectionMethod(WPHub::class, 'refreshDevices');
$refreshPan->setAccessible(true);
$ensureProfiles = new ReflectionMethod(WPHub::class, 'ensureSharedProfiles');
$ensureProfiles->setAccessible(true);
$bundleX = ['accessToken' => 'x'];

// --- Deutsch: Variablennamen, Profile, Formular, Meldungen (Standard im Pruefstand)
$GLOBALS['ips']['locale'] = $deTable;
$GLOBALS['ips']['profiles'] = [];
$GLOBALS['ips']['variables'] = [];
$de = new WPHub(12345);
$de->Create();
$ensureProfiles->invoke($de);
$devDe = $refreshPan->invoke($de, $bundleX, $fake);
$pfx = $devDe[0]['prefix'];
check('Deutsch: Variablenname "Erreichbar" und "Warmwasser"', ($GLOBALS['ips']['variables'][$pfx . 'Erreichbar']['name'] ?? '') === 'Heizung: Erreichbar' && ($GLOBALS['ips']['variables'][$pfx . 'Warmwasser']['name'] ?? '') === 'Heizung: Warmwasser', json_encode(array_column($GLOBALS['ips']['variables'], 'name'), JSON_UNESCAPED_UNICODE));
check('Deutsch: Profiltexte (Betriebsart "Kühlen", Flüsterbetrieb "Stufe 2")', ($GLOBALS['ips']['profiles']['WPHUB.Betriebsart']['assocTexts']['2'] ?? '') === 'Kühlen' && ($GLOBALS['ips']['profiles']['WPHUB.Fluesterbetrieb']['assocTexts']['2'] ?? '') === 'Stufe 2', json_encode($GLOBALS['ips']['profiles']['WPHUB.Betriebsart']['assocTexts'] ?? null, JSON_UNESCAPED_UNICODE));
$formDe = json_decode($de->GetConfigurationForm(), true);
$formDeText = json_encode($formDe, JSON_UNESCAPED_UNICODE);
check('Formular: statische Texte bleiben englischer Quelltext (Symcon übersetzt sie selbst, Store-Punkt 25); Listenzeilen des Aufbau-Panels sind übersetzt', strpos($formDeText, '"Panel":"🔧 Allgemein"') !== false && strpos($formDeText, '📈 Logging für die Messwerte einschalten') === false && strpos($formDeText, '📈 Enable logging for the measured values') !== false);
check('Deutsch: "Neu"-Banner nennt die Zweisprachigkeit', strpos($formDeText, 'Das Modul ist jetzt zweisprachig') !== false);
check('Deutsch: Kopfzeile "1 Wärmepumpe gefunden"', strpos($discoverySummary->invoke($de), '✅ 1 Wärmepumpe gefunden (zuletzt ') === 0, $discoverySummary->invoke($de));
check('Deutsch: Caption in GetFunctions ist der Gerätename', ($de->GetFunctions()[0]['Caption'] ?? '') === 'Heizung');

// --- Englisch: keine deutschen Reste
$GLOBALS['ips']['locale'] = [];
$GLOBALS['ips']['profiles'] = [];
$GLOBALS['ips']['variables'] = [];
$GLOBALS['ips']['log'] = [];
$GLOBALS['ips']['debug'] = [];
$en = new WPHub(12345);
$en->Create();
$ensureProfiles->invoke($en);
$devEn = $refreshPan->invoke($en, $bundleX, $fake);
$namesEn = array_column($GLOBALS['ips']['variables'], 'name');
check('Englisch: Variablennamen "Reachable" und "Hot water"', in_array('Heizung: Reachable', $namesEn, true) && in_array('Heizung: Hot water', $namesEn, true), json_encode($namesEn));
$namenDeutsch = array_values(array_filter($namesEn, function ($n) use ($germanLeft) { return $germanLeft(preg_replace('/^Heizung: /', '', $n)); }));
check('Englisch: alle Variablennamen ohne deutsche Reste', $namenDeutsch === [], implode(' | ', $namenDeutsch));
$assocEn = [];
foreach ($GLOBALS['ips']['profiles'] as $pname => $p) {
    if (strpos($pname, 'WPHUB.') === 0) {
        $assocEn = array_merge($assocEn, array_values($p['assocTexts'] ?? []));
    }
}
check('Englisch: Profiltexte englisch', in_array('Cooling', $assocEn, true) && in_array('Level 2', $assocEn, true) && count(array_filter($assocEn, $germanLeft)) === 0, implode(', ', $assocEn));
$formEn = json_decode($en->GetConfigurationForm(), true);
$restForm = array_values(array_filter($captionsOf($formEn), $germanLeft));
check('Englisch: Formular ohne deutsche Reste', $restForm === [], implode(' | ', array_map(function ($t) { return mb_substr($t, 0, 70); }, array_slice($restForm, 0, 4))) . ' (' . count($restForm) . ')');
$formEnText = json_encode($formEn);
check('Englisch: "Neu"-Banner nennt die Zweisprachigkeit', strpos($formEnText, 'The module is now bilingual') !== false);
check('Englisch: Länderliste (Vaillant) englisch', strpos($formEnText, '"Germany"') !== false && strpos($formEnText, '"Austria"') !== false);
check('Englisch: Kopfzeile "1 heat pump found"', strpos($discoverySummary->invoke($en), '✅ 1 heat pump found (last at ') === 0, $discoverySummary->invoke($en));
$GLOBALS['ips']['archived'] = [];
$archEn = $en->EnableArchiving();
check('Englisch: EnableArchiving-Meldung englisch', strpos($archEn, '✅ Logging enabled for ') === 0 && !$germanLeft($archEn), $archEn);
$GLOBALS['ips']['noArchive'] = true;
$noArch = $en->EnableArchiving();
unset($GLOBALS['ips']['noArchive']);
check('Englisch: Meldung ohne Archiv-Instanz englisch', strpos($noArch, '❌ No archive instance found') === 0, $noArch);
$GLOBALS['ips']['formFieldUpdates'] = [];
$setAttr->invoke($en, 'VAI_Token', '');
$en->TestEmfEndpoint();
$emfNoLogin = $GLOBALS['ips']['formFieldUpdates']['VAI_EmfResult']['caption'] ?? '';
check('Englisch: TestEmfEndpoint ohne Anmeldung englisch', strpos($emfNoLogin, '❌ Not logged in') === 0 && !$germanLeft($emfNoLogin), $emfNoLogin);

// Vaillant englisch: Variablennamen, Fähigkeitenübersicht
$GLOBALS['ips']['variables'] = [];
$maintainVarsVaillant->invoke($en, 'HPVAIEN_', 'Test-Heatpump', $vaiSystem, true);
$namesVaiEn = array_column($GLOBALS['ips']['variables'], 'name');
check('Englisch (Vaillant): Variablennamen englisch', in_array('Test-Heatpump: Outdoor temperature', $namesVaiEn, true) && in_array('Test-Heatpump: Heating circuit 1 flow temperature', $namesVaiEn, true) && in_array('Test-Heatpump: System pressure', $namesVaiEn, true), json_encode($namesVaiEn));
$vaiDeutsch = array_values(array_filter($namesVaiEn, function ($n) use ($germanLeft) { return $germanLeft(preg_replace('/^Test-Heatpump: /', '', $n)); }));
check('Englisch (Vaillant): alle Variablennamen ohne deutsche Reste', $vaiDeutsch === [], implode(' | ', $vaiDeutsch));
$GLOBALS['ips']['debug'] = [];
$GLOBALS['ips']['formFieldUpdates'] = [];
$fakeVaiEn = new FakeVaillant('germany');
$fakeVaiEn->homesResult = [['systemId' => 'sys-cap-tli', 'homeName' => 'Testhaus tli']];
$fakeVaiEn->controlIdentifiers = ['sys-cap-tli' => 'tli'];
$fakeVaiEn->systemsById = ['sys-cap-tli' => $vaiSystem];
$GLOBALS['ips']['vaillantClientFactory'] = function () use ($fakeVaiEn) {
    return $fakeVaiEn;
};
$setAttr->invoke($en, 'VAI_Token', json_encode(['accessToken' => 'tok', 'refreshToken' => 'ref', 'expiresAt' => time() + 3600]));
$writeAttrInt->invoke($en, 'VAI_SystemsCacheAt', 0);
$en->VaillantCapabilities();
$capEn = $GLOBALS['ips']['formFieldUpdates']['VAI_CapabilitiesResult']['caption'] ?? '';
$capDebugEn = implode("\n", array_column(array_filter($GLOBALS['ips']['debug'], fn ($d) => $d['topic'] === 'Vaillant/steuerungsfaehigkeiten'), 'text'));
unset($GLOBALS['ips']['vaillantClientFactory']);
check('Englisch: Fähigkeiten-Meldung englisch', strpos($capEn, '✅ 3 element(s) from 1 system(s) logged') === 0 && strpos($capEn, 'NOTHING was written') !== false, $capEn);
check('Englisch: Fähigkeiten-Übersicht englisch (Zeilen, Wertebereich, Rohfeld)', strpos($capDebugEn, 'Hot water tapping setpoint: current value 50 (raw field tapping_setpoint)') !== false && strpos($capDebugEn, 'real index field: 255') !== false && strpos($capDebugEn, 'Value range:') !== false, $capDebugEn);
$capDeutsch = array_values(array_filter(explode("\n", preg_replace('/\{[^}]*\}/', '', $capDebugEn)), $germanLeft));
check('Englisch: Fähigkeiten-Übersicht ohne deutsche Reste', $capDeutsch === [], implode(' | ', array_map(function ($t) { return mb_substr($t, 0, 90); }, array_slice($capDeutsch, 0, 3))));

// Cloud-Clients: Fehlertexte in beiden Sprachen (Meldungen ohne Netz erzeugen)
$ccClient = new WPHUB_ComfortCloudClient();
$vaiClient = new WPHUB_VaillantClient('germany');
$failApi = function ($client, string $what, ?array $r): string {
    $m = new ReflectionMethod($client, 'failApi');
    $m->setAccessible(true);
    $m->invoke($client, $what, $r);
    return $client->getLastError();
};
$ccEn = [
    $ccClient->refresh(['refreshToken' => '']) === null ? $ccClient->getLastError() : '',
    $failApi($ccClient, WPHUB_Text::t('Device list (device/group)'), ['status' => 500, 'body' => 'boom']),
    $failApi($ccClient, WPHUB_Text::t('Device list (device/group)'), ['status' => 401, 'body' => '{"code":4106}']),
    $failApi($ccClient, WPHUB_Text::t('Device list (device/group)'), ['status' => 401, 'body' => '{"code":4103}']),
];
$vaiEn = [
    $vaiClient->refresh(['refreshToken' => '']) === null ? $vaiClient->getLastError() : '',
    $failApi($vaiClient, WPHUB_Text::t('System list (homes)'), ['status' => 500, 'body' => 'boom']),
];
check('Englisch (Cloud-Clients): Fehlertexte englisch und vollständig', $ccEn[0] === 'No refresh token available — new login required'
    && $ccEn[1] === 'Device list (device/group) failed (HTTP 500): boom'
    && strpos($ccEn[2], 'too old for the cloud (code 4106)') !== false && strpos($ccEn[3], 'Accept updated terms') !== false
    && $vaiEn[0] === 'No refresh token available -- new login required' && $vaiEn[1] === 'System list (homes) failed (HTTP 500): boom', json_encode([$ccEn, $vaiEn]));
check('Englisch (Cloud-Clients): keine deutschen Reste in den Fehlertexten', count(array_filter(array_merge($ccEn, $vaiEn), $germanLeft)) === 0, json_encode(array_values(array_filter(array_merge($ccEn, $vaiEn), $germanLeft)), JSON_UNESCAPED_UNICODE));

// Deutsch: dieselben Texte wie vor der Umstellung (Wortlaut unveraendert)
$GLOBALS['ips']['locale'] = $deTable;
$de2 = new WPHub(12345);
$de2->Create();
$ccDe = [
    $ccClient->refresh(['refreshToken' => '']) === null ? $ccClient->getLastError() : '',
    $failApi($ccClient, WPHUB_Text::t('Device list (device/group)'), ['status' => 500, 'body' => 'boom']),
    $failApi($ccClient, WPHUB_Text::t('Device list (device/group)'), ['status' => 401, 'body' => '{"code":4106}']),
    $failApi($ccClient, WPHUB_Text::t('Device list (device/group)'), ['status' => 401, 'body' => '{"code":4103}']),
];
$vaiDe = [
    $vaiClient->refresh(['refreshToken' => '']) === null ? $vaiClient->getLastError() : '',
    $failApi($vaiClient, WPHUB_Text::t('System list (homes)'), ['status' => 500, 'body' => 'boom']),
];
check('Deutsch (Cloud-Clients): Fehlertexte wie bisher', $ccDe[0] === 'Kein Refresh-Token vorhanden — Neuanmeldung erforderlich'
    && $ccDe[1] === 'Geraeteliste (device/group) fehlgeschlagen (HTTP 500): boom'
    && strpos($ccDe[2], 'Geraeteliste (device/group): Die verwendete App-Version') === 0 && strpos($ccDe[3], 'Schaltflaeche „Aktualisierte Bedingungen akzeptieren"') !== false
    && $vaiDe[0] === 'Kein Refresh-Token vorhanden -- Neuanmeldung erforderlich' && $vaiDe[1] === 'Anlagenliste (homes) fehlgeschlagen (HTTP 500): boom', json_encode([$ccDe, $vaiDe], JSON_UNESCAPED_UNICODE));

// --- Kosten: Symcons Translate() liest bei jedem Aufruf die locale.json -- hoechstens einmal je Text und Prozess
$GLOBALS['ips']['locale'] = $deTable;
$cost = new WPHub(12345);
$cost->Create();
$GLOBALS['ips']['translateCalls'] = 0;
$runCycle = function () use ($cost, $refreshPan, $fake, $bundleX, $maintainVarsVaillant, $vaiSystem, $discoverySummary) {
    $refreshPan->invoke($cost, $bundleX, $fake);
    $maintainVarsVaillant->invoke($cost, 'HPVAICO_', 'Kosten', $vaiSystem, true);
    $cost->GetFunctions();
    $discoverySummary->invoke($cost);
};
$runCycle();
$afterFirst = $GLOBALS['ips']['translateCalls'];
for ($i = 0; $i < 20; $i++) {
    $runCycle();
}
check('Translate-Kosten: Messzyklus (Panasonic + Vaillant) samt Vertragsabfrage fragt Symcon nur beim ersten Mal', $GLOBALS['ips']['translateCalls'] === $afterFirst && $afterFirst < 120, "erste Runde $afterFirst Aufrufe, nach 21 Runden " . $GLOBALS['ips']['translateCalls']);
$GLOBALS['ips']['translateCalls'] = 0;
$cost->GetConfigurationForm();
$formFirst = $GLOBALS['ips']['translateCalls'];
$GLOBALS['ips']['translateCalls'] = 0;
for ($i = 0; $i < 10; $i++) {
    $cost->GetConfigurationForm();
}
check('Translate-Kosten: Formular fragt jeden Text höchstens einmal (danach 0 Aufrufe)', $GLOBALS['ips']['translateCalls'] === 0 && $formFirst <= count($srcTexts), "erstes Formular $formFirst Aufrufe, weitere zehn: " . $GLOBALS['ips']['translateCalls']);
// Meldungsläufe (Platzhalter, Protokollzeilen) dürfen die Kosten nicht treiben
$errCycle = function () use ($cost, $writeAttrInt, $setAttr) {
    $setAttr->invoke($cost, 'VAI_Token', '');
    $cost->TestEmfEndpoint();
    $cost->VaillantCapabilities();
    $cost->EnableArchiving();
};
$GLOBALS['ips']['translateCalls'] = 0;
$errCycle();
$errCycle(); // der zweite Klick auf "Logging" meldet "schon eingeschaltet": ein anderer Text
$errFirst = $GLOBALS['ips']['translateCalls'];
$GLOBALS['ips']['translateCalls'] = 0;
for ($i = 0; $i < 10; $i++) {
    $errCycle();
}
check('Translate-Kosten: auch Meldungsläufe fragen Symcon nur beim ersten Mal', $GLOBALS['ips']['translateCalls'] === 0, "erster Lauf $errFirst, danach " . $GLOBALS['ips']['translateCalls']);
// Ein Uebersetzer, der wirft (Instanz weg), darf den Zyklus nicht abbrechen
WPHUB_Text::setzen(WPHUB_Text::mitMerkliste(function (string $t): string { throw new RuntimeException('Instanz weg'); }));
check('Übersetzer wirft: Quelltext bleibt stehen, nichts bricht ab', WPHUB_Text::t('Hot water') === 'Hot water' && WPHUB_Text::t('%s failed', 'X') === 'X failed');
$GLOBALS['ips']['locale'] = $deTable;
new WPHub(12345); // Uebersetzer zurueck auf die Instanz

// ---------------------------------------------------------------------------
echo "Block 13: Kronoterm-Cloud (Vorlage Dirk Allard, nach NRG-Stack-Konventionen ueberarbeitet)\n";
// ---------------------------------------------------------------------------

// Reine Klassen (Client, Mapper, Puffer, Energie, Inventar) als Unterprozesse
foreach (['client', 'mapper', 'buffer', 'energy', 'cloud-inventory'] as $krTest) {
    $krOut = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/kronoterm/test-' . $krTest . '.php') . ' 2>&1', $krOut, $krCode);
    check('Kronoterm-Klassentest ' . $krTest, $krCode === 0, implode(' | ', array_slice($krOut, -2)));
}

// Seiten der Kronoterm-Cloud als Attrappe (nur Lesen)
$krCalls = [];
$krState = ['mode' => 'ok'];
$krTransport = function (array $o) use (&$krCalls, &$krState): array {
    $krCalls[] = $o['method'] . ' ' . $o['url'];
    if ($krState['mode'] === 'denied') {
        return ['status' => 401, 'body' => ''];
    }
    if ($krState['mode'] === 'down') {
        return ['status' => 503, 'body' => ''];
    }
    $url = $o['url'];
    if (str_contains($url, 'Menu=1')) {
        return ['status' => 200, 'body' => json_encode(['hp_id' => '4711'])];
    }
    if (str_contains($url, 'TopPage=5') && str_contains($url, 'Subpage=3')) {
        return ['status' => 200, 'body' => json_encode(['ModbusReg' => [
            ['address' => 2103, 'value' => '-3.5'], ['address' => 2101, 'value' => '31.5'],
            ['address' => 2104, 'value' => '38.0'], ['address' => 2001, 'value' => 0], ['address' => 2006, 'value' => 0],
        ]])];
    }
    if (str_contains($url, 'TopPage=1') && str_contains($url, 'Subpage=1')) {
        return ['status' => 200, 'body' => json_encode(['TemperaturesAndConfig' => ['reservoir_temp' => '33.3 °C']])];
    }
    return ['status' => 404, 'body' => ''];
};
$GLOBALS['ips']['kronotermClientFactory'] = fn (string $u, string $p) => new WPHUB_KronotermClient($u, $p, $krTransport);

$krLogin = new ReflectionMethod(WPHub::class, 'KronotermLogin');
$krLogin->setAccessible(true);
$readAttrMethod = new ReflectionMethod(WPHub::class, 'ReadAttributeString');
$readAttrMethod->setAccessible(true);
$readAttr = new class($readAttrMethod) {
    public function __construct(private ReflectionMethod $m) {}
    public function invoke($obj, string $name) { return $this->m->invoke($obj, $name); }
};
$krStatus = function () use ($mod): int { $p = new ReflectionProperty($mod, 'status'); $p->setAccessible(true); return $p->getValue($mod); };
$GLOBALS['ips']['properties']['Manufacturer'] = 'kronoterm';
$GLOBALS['ips']['properties']['WPHUB_Active'] = true;
$GLOBALS['ips']['properties']['KR_Username'] = 'dirk@example.invalid';
$GLOBALS['ips']['properties']['KR_Password'] = 'Geheim-4711';
$GLOBALS['ips']['variables'] = [];
$GLOBALS['ips']['log'] = [];
$GLOBALS['ips']['debug'] = [];
$setAttr->invoke($mod, 'KR_Credentials', '');

// falsche Zugangsdaten: nichts wird gespeichert, das Passwortfeld bleibt zum Korrigieren
$krState['mode'] = 'denied';
$krLogin->invoke($mod);
check('Kronoterm: abgelehnte Anmeldung speichert keine Zugangsdaten', $readAttr->invoke($mod, 'KR_Credentials') === '');
check('Kronoterm: bei abgelehnter Anmeldung bleibt das Passwortfeld stehen (zum Korrigieren)', ($GLOBALS['ips']['properties']['KR_Password'] ?? '') === 'Geheim-4711');

// richtige Zugangsdaten: Attribut statt Property, Passwortfeld leer, kein UpdateFormField nach ApplyChanges
$krState['mode'] = 'ok';
$GLOBALS['ips']['applied'] = false;
$GLOBALS['ips']['formUpdatesAfterApply'] = 0;
$krLogin->invoke($mod);
$krCred = json_decode((string)$readAttr->invoke($mod, 'KR_Credentials'), true);
check('Kronoterm: Zugangsdaten stehen im Attribut KR_Credentials', ($krCred['u'] ?? '') === 'dirk@example.invalid' && ($krCred['p'] ?? '') === 'Geheim-4711');
check('Kronoterm: keine Eigenschaft geschrieben, kein ApplyChanges', ($GLOBALS['ips']['properties']['KR_Password'] ?? null) === 'Geheim-4711' && ($GLOBALS['ips']['applied'] ?? false) === false);
check('Kronoterm: Takt läuft nach der Anmeldung', $mod->GetTimerInterval('WPHUB_UpdateTimer') > 0);
$GLOBALS['ips']['properties']['KR_Password'] = '';
$setAttr->invoke($mod, 'KR_Credentials', '');
$mod->KronotermLoginWithPassword('Feld-Passwort-9');
$krCred2 = json_decode((string)$readAttr->invoke($mod, 'KR_Credentials'), true);
check('Kronoterm: Anmeldung mit dem Passwort aus dem Eingabefeld, Eigenschaft bleibt leer', ($krCred2['p'] ?? '') === 'Feld-Passwort-9' && $GLOBALS['ips']['properties']['KR_Password'] === '');
$krVars = array_keys($GLOBALS['ips']['variables']);
$krFind = fn (string $suffix) => array_values(array_filter($krVars, fn ($k) => str_ends_with((string)$k, $suffix)))[0] ?? null;
check('Kronoterm: Anmeldung liest die Anlage (Aussentemperatur -3,5, Puffer 33,3)', $krFind('Aussentemperatur') !== null && $GLOBALS['ips']['variables'][$krFind('Aussentemperatur')]['value'] === -3.5
    && $krFind('Puffertemperatur') !== null && $GLOBALS['ips']['variables'][$krFind('Puffertemperatur')]['value'] === 33.3);
check('Kronoterm: das Passwort steht in keinem Protokoll- oder Debugeintrag', strpos(json_encode([$GLOBALS['ips']['log'], $GLOBALS['ips']['debug']]), 'Geheim-4711') === false);
check('Kronoterm: nur lesende Anfragen (GET; POST nur Anmeldeformular und Verbrauchsseite)', count(array_filter($krCalls, fn ($c) => !(str_starts_with($c, 'GET ') || (str_starts_with($c, 'POST ') && (str_contains($c, 'TopPage=4') || str_contains($c, '?login=1')))))) === 0, implode(' | ', array_slice($krCalls, 0, 3)));

// Vertrag: Messwerte ueber contractFieldID, Leistung/Energie nur aus externen Variablen
$krFn = $mod->GetFunctions();
check('Kronoterm: Vertrag nennt WP-Eintritt, WP-Austritt und Puffer, PowerID/EnergyID bleiben ohne externe Zaehler 0', ($krFn[0]['mainInletTempID'] ?? 0) > 0 && ($krFn[0]['mainOutletTempID'] ?? 0) > 0
    && ($krFn[0]['bufferTempID'] ?? 0) > 0 && ($krFn[0]['PowerID'] ?? -1) === 0 && ($krFn[0]['EnergyID'] ?? -1) === 0, json_encode($krFn[0] ?? null));
$krIntervalVorher = $GLOBALS['ips']['properties']['WPHUB_Interval'];
$krIntervale = [];
foreach ([30, 60, 120, 600] as $krI) {
    $GLOBALS['ips']['properties']['WPHUB_Interval'] = $krI;
    $krIntervale[$krI] = $mod->GetFunctions()[0]['pollInterval'] ?? null;
}
$GLOBALS['ips']['properties']['WPHUB_Interval'] = $krIntervalVorher;
check('Kronoterm: Abfrageintervall gilt wie eingestellt, Boden 60 s (30 -> 60, 120 -> 120, 600 -> 600)', $krIntervale === [30 => 60, 60 => 60, 120 => 120, 600 => 600], json_encode($krIntervale));

// Ausfall der Cloud: nicht erreichbar, Status 201, alte Werte bleiben
$krState['mode'] = 'down';
$mod->Update();
check('Kronoterm: Cloud-Ausfall setzt Erreichbar auf false und Status 201', $GLOBALS['ips']['variables'][$krFind('Erreichbar')]['value'] === false && $krStatus() === 201);
check('Kronoterm: Cloud-Ausfall loescht keinen Messwert', $GLOBALS['ips']['variables'][$krFind('Aussentemperatur')]['value'] === -3.5);

// Cloud wieder da
$krState['mode'] = 'ok';
$mod->Update();
check('Kronoterm: nach dem Ausfall wieder erreichbar, Status 102', $GLOBALS['ips']['variables'][$krFind('Erreichbar')]['value'] === true && $krStatus() === 102);

// Betriebsart (normiert): eigenes Verbund-Profil, nicht das des Rohregisters 2001 (dort bedeutet 1 = Warmwasser).
// Fund Dirk 01.01.2027: Wert 1 (Heizen) wurde als "Warmwasser" angezeigt.
$krNorm = $krFind('BetriebsartNorm');
$krRoh = $krFind('KTBetriebsfunktion');
check('Kronoterm: BetriebsartNorm = 1 (Heizen) aus Register 2001 = 0', $krNorm !== null && $GLOBALS['ips']['variables'][$krNorm]['value'] === 1);
check('Kronoterm: BetriebsartNorm nutzt WPHUB.BetriebsartNorm, nicht das Registerprofil', $krNorm !== null && $GLOBALS['ips']['variables'][$krNorm]['profile'] === 'WPHUB.BetriebsartNorm', (string)($GLOBALS['ips']['variables'][$krNorm]['profile'] ?? ''));
check('Kronoterm: der Rohwert der Betriebsfunktion behaelt das Registerprofil', $krRoh !== null && str_ends_with($GLOBALS['ips']['variables'][$krRoh]['profile'], '.Integer'), (string)($GLOBALS['ips']['variables'][$krRoh]['profile'] ?? ''));
// Bestand aus 0.18.x/0.19.x: die Variable traegt noch das falsche Profil, der naechste Abruf stellt es richtig
$GLOBALS['ips']['variables'][$krNorm]['profile'] = $GLOBALS['ips']['variables'][$krRoh]['profile'];
$mod->Update();
check('Kronoterm: eine vorhandene Variable mit falschem Profil wird beim naechsten Abruf berichtigt', $GLOBALS['ips']['variables'][$krNorm]['profile'] === 'WPHUB.BetriebsartNorm');

// Archivierung nur auf Klick: kein Logging-Aufruf, keine Sichtbarkeitsaenderung durch den Kronoterm-Zweig
check('Kronoterm: der Zweig schaltet kein Logging ein', array_reduce(array_keys($GLOBALS['ips']['variables']), fn ($c, $k) => $c && (($GLOBALS['ips']['archived'][$GLOBALS['ips']['variables'][$k]['id']] ?? false) === false), true));
unset($GLOBALS['ips']['kronotermClientFactory']);
$GLOBALS['ips']['properties']['Manufacturer'] = 'panasonic';
$setAttr->invoke($mod, 'KR_Credentials', '');
$setAttr->invoke($mod, 'KR_DeviceList', '[]');

// ---------------------------------------------------------------------------
echo "Block 5: Vollstaendigkeit der Methodenaufrufe\n";
// ---------------------------------------------------------------------------
// Lehre aus Build 2: login() rief $this->resetCookies() auf, die Methode
// fehlte aber -- der Pruefstand deckt Netzpfade nicht aus, php -l sieht
// undefinierte Methoden nicht. Deshalb hier statisch: jeder $this->x()-
// Aufruf muss in der Klasse (oder ihrer Basis) existieren.

foreach ([
    ['WPHub/libs/ComfortCloudClient.php', WPHUB_ComfortCloudClient::class],
    ['WPHub/libs/VaillantClient.php', WPHUB_VaillantClient::class],
    ['WPHub/module.php', WPHub::class],
] as [$file, $class]) {
    $src = file_get_contents(__DIR__ . '/../' . $file);
    preg_match_all('/\$this->([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $src, $m);
    $missing = [];
    foreach (array_unique($m[1]) as $method) {
        if (!method_exists($class, $method)) {
            $missing[] = $method;
        }
    }
    check("Alle \$this->…()-Aufrufe in $file definiert", count($missing) === 0, 'fehlt: ' . implode(', ', $missing));
}

// ---------------------------------------------------------------------------
echo "\n";
if ($failures === 0) {
    echo "Alle Pruefungen bestanden.\n";
    exit(0);
}
echo "$failures Pruefung(en) FEHLGESCHLAGEN.\n";
exit(1);
