<?php

declare(strict_types=1);

// ===========================================================================
// Datenpunktliste des Wolf ISM8i (Anleitung 3064356_202410, Kap. 8.3, 8.7, 8.8).
//
// Je Datenpunkt: Gruppe (welches Geraet), englischer Name (Uebersetzung ueber
// locale.json), Art der Kodierung und ob DIESES Modul ihn schreiben darf. Die
// Anleitung markiert 71 Datenpunkte als "Output / Input"; geschrieben werden hier
// bewusst nur die fuer die Bedienung noetigen (Warmwasser-Soll, Programmwahl,
// Sollwertkorrektur, 1x Warmwasserladung, CWL-Programm/Intensivlueftung/
// Feuchteschutz/Filter-Reset). Zeitprogramme, Sparfaktor, Datums-/Zeitfelder und
// die GLT-Vorgaben der Kessel bleiben lesend.
//
// Zwei Unstimmigkeiten der Anleitung, beide an echter Hardware geklaert
// (marcschmiedchen/wolf_ism8, MIT, Changelog "verified against an ISM8i FW1.90"):
//  - Erkennung Heiz-/Mischerkreise: die Tabelle 8.3 nennt DP 351, der
//    Firmware-Hinweis auf S. 22 DP 251. Gesendet wird 251. Beide werden hier
//    gleich behandelt.
//  - Die Ueberschriften 8.7.6 und 8.7.7 sind vertauscht: die Bits "Dir. Heizkreis,
//    Mischerkreis 1..7" gehoeren zu DP 251, "Dir. Warmwasser, Warmwasser 1..7" zu 358.
// ===========================================================================

final class WPISM8_Catalog
{
    // Kodierungsarten
    public const K_BOOL = 'bool';          // 1.001/1.002/1.003/1.009
    public const K_SCALING = 'scaling';    // 5.001, %
    public const K_U8 = 'u8';              // 5.010
    public const K_U16 = 'u16';            // 7.001
    public const K_TEMP = 'temp';          // 9.001, °C
    public const K_TEMPD = 'tempd';        // 9.002, K
    public const K_PRES = 'pres';          // 9.006, Pa -> bar
    public const K_POWER = 'power';        // 9.024, kW -> W
    public const K_FLOW_LH = 'flow_lh';    // 9.025, l/h
    public const K_TIME = 'time';          // 10.001
    public const K_DATE = 'date';          // 11.001
    public const K_FLOW_M3H = 'flow_m3h';  // 13.002, m³/h
    public const K_ENERGY_WH = 'energy_wh';    // 13.010, Wh -> kWh
    public const K_ENERGY_KWH = 'energy_kwh';  // 13.013, kWh
    public const K_HVACMODE = 'hvacmode';  // 20.102 Programmwahl Heiz-/Mischerkreis (8.7.3)
    public const K_DHWMODE = 'dhwmode';    // 20.103 Programmwahl Warmwasser (8.7.4)
    public const K_CWLMODE = 'cwlmode';    // 20.102 Programmwahl CWL (8.7.5)
    public const K_CONTRMODE = 'contrmode'; // 20.105 Betriebsart Heizgeraet (8.7.1/8.7.2)
    public const K_HGTYPE = 'hgtype';      // 5.010 Heizgeraetetyp (8.7.9)

    /** Heizgeraetetypen 8.7.9 */
    public const HG_TYPES = [
        0 => 'No heat generator', 1 => 'CGB-2', 2 => 'MGK-2', 3 => 'TOB', 4 => 'BWL-1S', 5 => 'FGB', 6 => 'CHA',
        7 => 'COB-2', 8 => 'CGB-2 38/55', 9 => 'CGB-2 38/55', 10 => 'TGB-2', 11 => 'TGB-2',
        12 => 'CGB-2 75/100', 13 => 'CGB-2 75/100', 14 => 'FHA',
    ];
    /** Waermepumpen unter den Typen (BWL-1S, CHA, FHA) */
    public const HG_TYPES_HEATPUMP = [4, 6, 14];

    /** Programmwahl Heiz-/Mischerkreis: KNX-Wert => Wolf-Bedeutung (8.7.3) */
    public const HVACMODE_TEXT = [0 => 'Automatic mode', 1 => 'Heating mode', 2 => 'Standby', 3 => 'Economy mode', 4 => 'Permanent cooling'];
    /** Programmwahl Warmwasser (8.7.4); 1 und 3 haben bei Wolf keine Aktion */
    public const DHWMODE_TEXT = [0 => 'Automatic mode', 2 => 'Continuous mode', 4 => 'Standby'];
    /** Programmwahl CWL (8.7.5) */
    public const CWLMODE_TEXT = [0 => 'Automatic mode', 1 => 'Nominal ventilation', 3 => 'Reduced ventilation', 4 => 'Humidity protection'];
    /** Betriebsart Heizgeraet: KNX-Wert (DPT_HVACContrMode); Wolf fasst mehrere Zustaende je Wert zusammen (8.7.1/8.7.2) */
    public const CONTRMODE_TEXT = [
        0 => 'Auto (chimney sweep / anti-legionella)', 1 => 'Heating, hot water or run-on', 2 => 'Preheating',
        3 => 'Active cooling', 6 => 'Standby', 7 => 'Test / building management', 11 => 'Frost protection or defrosting',
        15 => 'Calibration',
    ];

    /** Schreibgrenzen nach 8.8 fuer die Datenpunkte, die dieses Modul schreibt */
    private const WRITE_RULES = [
        'dhwset'  => ['min' => 20.0, 'max' => 80.0, 'step' => 1.0],
        'hvac'    => ['values' => [0, 1, 2, 3]],
        'dhw'     => ['values' => [0, 2, 4]],
        'corr'    => ['min' => -4.0, 'max' => 4.0, 'step' => 0.5],
        'switch'  => ['values' => [0, 1]],
        'cwl'     => ['values' => [0, 1, 3]],
    ];

    /** @var array<int, array{group:string,name:string,kind:string,write:?string}>|null */
    private static $list = null;

    /** @return array<int, array{group:string,name:string,kind:string,write:?string}> */
    public static function all(): array
    {
        if (self::$list !== null) {
            return self::$list;
        }
        $l = [];
        $add = function (int $dp, string $group, string $name, string $kind, ?string $write = null) use (&$l): void {
            $l[$dp] = ['group' => $group, 'name' => $name, 'kind' => $kind, 'write' => $write];
        };
        // Heizgeraete 1-4 (Gas/Oel: TOB, CGB-2, MGK-2, COB-2, TGB-2), DP 1-52
        for ($n = 1; $n <= 4; $n++) {
            $b = ($n - 1) * 13;
            $g = 'gas' . $n;
            $add($b + 1, $g, 'Fault', self::K_BOOL);
            $add($b + 2, $g, 'Operating state', self::K_CONTRMODE);
            $add($b + 3, $g, 'Modulation level / burner output', self::K_SCALING);
            $add($b + 4, $g, 'Boiler temperature', self::K_TEMP);
            $add($b + 5, $g, 'Header temperature', self::K_TEMP);
            $add($b + 6, $g, 'Return temperature', self::K_TEMP);
            $add($b + 7, $g, 'Hot water temperature', self::K_TEMP);
            $add($b + 8, $g, 'Outdoor temperature', self::K_TEMP);
            $add($b + 9, $g, 'Burner / flame', self::K_BOOL);
            $add($b + 10, $g, 'Heating circuit pump', self::K_BOOL);
            $add($b + 11, $g, 'Cylinder charging pump', self::K_BOOL);
            $add($b + 12, $g, '3-way diverter valve', self::K_BOOL);
            $add($b + 13, $g, 'System pressure', self::K_PRES);
            // GLT-Datenpunkte 197-208 (ab FW 1.50): nur lesend
            $c = 197 + ($n - 1) * 3;
            $add($c, $g, 'Flue gas temperature', self::K_TEMP);
            $add($c + 1, $g, 'Output specification (building management)', self::K_SCALING);
            $add($c + 2, $g, 'Boiler setpoint specification (building management)', self::K_TEMP);
            // Kesselsolltemperatur lesen 364-367 (ab FW 1.80), fuer Gas und WP
            $add(363 + $n, 'hg' . $n, 'Boiler setpoint temperature', self::K_TEMP);
        }
        // Systembedienmodul: direkter Heizkreis + direktes Warmwasser, DP 53-66
        $add(53, 'bm', 'Fault', self::K_BOOL);
        $add(54, 'bm', 'Outdoor temperature', self::K_TEMP);
        $add(55, 'bm', 'Room temperature', self::K_TEMP);
        $add(56, 'bm', 'Hot water setpoint', self::K_TEMP, 'dhwset');
        $add(57, 'bm', 'Heating circuit program', self::K_HVACMODE, 'hvac');
        $add(58, 'bm', 'Hot water program', self::K_DHWMODE, 'dhw');
        $add(59, 'bm', 'Heating circuit time program 1', self::K_BOOL);
        $add(60, 'bm', 'Heating circuit time program 2', self::K_BOOL);
        $add(61, 'bm', 'Heating circuit time program 3', self::K_BOOL);
        $add(62, 'bm', 'Hot water time program 1', self::K_BOOL);
        $add(63, 'bm', 'Hot water time program 2', self::K_BOOL);
        $add(64, 'bm', 'Hot water time program 3', self::K_BOOL);
        $add(65, 'bm', 'Setpoint correction', self::K_TEMPD, 'corr');
        $add(66, 'bm', 'Economy factor', self::K_TEMPD);
        $add(194, 'bm', 'One-time hot water charge', self::K_BOOL, 'switch');
        $add(368, 'bm', 'Flow setpoint temperature', self::K_TEMP);
        // Mischerkreise 1-3 + Warmwasser 1-3: DP 68-79, 81-92, 94-105
        for ($n = 1; $n <= 3; $n++) {
            $b = 68 + ($n - 1) * 13;
            $g = 'mk' . $n;
            $add($b, $g, 'Room temperature', self::K_TEMP);
            $add($b + 1, $g, 'Hot water setpoint', self::K_TEMP, 'dhwset');
            $add($b + 2, $g, 'Mixer circuit program', self::K_HVACMODE, 'hvac');
            $add($b + 3, $g, 'Hot water program', self::K_DHWMODE, 'dhw');
            $add($b + 4, $g, 'Mixer time program 1', self::K_BOOL);
            $add($b + 5, $g, 'Mixer time program 2', self::K_BOOL);
            $add($b + 6, $g, 'Mixer time program 3', self::K_BOOL);
            $add($b + 7, $g, 'Hot water time program 1', self::K_BOOL);
            $add($b + 8, $g, 'Hot water time program 2', self::K_BOOL);
            $add($b + 9, $g, 'Hot water time program 3', self::K_BOOL);
            $add($b + 10, $g, 'Setpoint correction', self::K_TEMPD, 'corr');
            $add($b + 11, $g, 'Economy factor', self::K_TEMPD);
            $add(368 + $n, $g, 'Mixer setpoint temperature', self::K_TEMP);
        }
        // Kaskadenmodul DP 106-113, Vorgaben 209-211 (nur lesend)
        $add(106, 'km', 'Fault', self::K_BOOL);
        $add(107, 'km', 'Header temperature', self::K_TEMP);
        $add(108, 'km', 'Total modulation level', self::K_SCALING);
        $add(109, 'km', 'Mixer circuit flow temperature', self::K_TEMP);
        $add(110, 'km', 'Mixer circuit pump', self::K_BOOL);
        $add(111, 'km', 'Output A1', self::K_BOOL);
        $add(112, 'km', 'Input E1', self::K_TEMP);
        $add(113, 'km', 'Input E2', self::K_TEMP);
        $add(209, 'km', 'Total modulation level specification', self::K_SCALING);
        $add(210, 'km', 'Header setpoint specification', self::K_TEMP);
        $add(211, 'km', 'Heating/cooling mode', self::K_BOOL);
        // Mischermodule 1-3, DP 114-134
        for ($n = 1; $n <= 3; $n++) {
            $b = 114 + ($n - 1) * 7;
            $g = 'mm' . $n;
            $add($b, $g, 'Fault', self::K_BOOL);
            $add($b + 1, $g, 'Hot water temperature', self::K_TEMP);
            $add($b + 2, $g, 'Mixer circuit flow temperature', self::K_TEMP);
            $add($b + 3, $g, 'Mixer circuit pump', self::K_BOOL);
            $add($b + 4, $g, 'Output A1', self::K_BOOL);
            $add($b + 5, $g, 'Input E1', self::K_TEMP);
            $add($b + 6, $g, 'Input E2', self::K_TEMP);
        }
        // Solarmodul DP 135-147, 195-196
        $add(135, 'solar', 'Fault', self::K_BOOL);
        $add(136, 'solar', 'Hot water temperature solar 1', self::K_TEMP);
        $add(137, 'solar', 'Collector temperature 1', self::K_TEMP);
        $add(138, 'solar', 'Input E1', self::K_TEMP);
        $add(139, 'solar', 'Input E2 (flow rate)', self::K_FLOW_LH);
        $add(140, 'solar', 'Input E3', self::K_TEMP);
        $add(141, 'solar', 'Solar circuit pump SKP1', self::K_BOOL);
        $add(142, 'solar', 'Output A1', self::K_BOOL);
        $add(143, 'solar', 'Output A2', self::K_BOOL);
        $add(144, 'solar', 'Output A3', self::K_BOOL);
        $add(145, 'solar', 'Output A4', self::K_BOOL);
        $add(146, 'solar', 'Flow rate', self::K_FLOW_LH);
        $add(147, 'solar', 'Current output', self::K_POWER);
        $add(195, 'solar', 'Yield today', self::K_ENERGY_WH);
        $add(196, 'solar', 'Total yield', self::K_ENERGY_KWH);
        // Wohnraumlueftung CWL Excellent / CWL-2, DP 148-175, 192-193
        $add(148, 'cwl', 'Fault', self::K_BOOL);
        $add(149, 'cwl', 'Program', self::K_CWLMODE, 'cwl');
        $add(150, 'cwl', 'Time program 1', self::K_BOOL);
        $add(151, 'cwl', 'Time program 2', self::K_BOOL);
        $add(152, 'cwl', 'Time program 3', self::K_BOOL);
        $add(153, 'cwl', 'Temporary intensive ventilation', self::K_BOOL, 'switch');
        $add(154, 'cwl', 'Intensive ventilation start date', self::K_DATE);
        $add(155, 'cwl', 'Intensive ventilation end date', self::K_DATE);
        $add(156, 'cwl', 'Intensive ventilation start time', self::K_TIME);
        $add(157, 'cwl', 'Intensive ventilation end time', self::K_TIME);
        $add(158, 'cwl', 'Temporary humidity protection', self::K_BOOL, 'switch');
        $add(159, 'cwl', 'Humidity protection start date', self::K_DATE);
        $add(160, 'cwl', 'Humidity protection end date', self::K_DATE);
        $add(161, 'cwl', 'Humidity protection start time', self::K_TIME);
        $add(162, 'cwl', 'Humidity protection end time', self::K_TIME);
        $add(163, 'cwl', 'Ventilation level', self::K_SCALING);
        $add(164, 'cwl', 'Extract air (CWL Excellent) / exhaust air (CWL-2) temperature', self::K_TEMP);
        $add(165, 'cwl', 'Outdoor air (CWL Excellent) / supply air (CWL-2) temperature', self::K_TEMP);
        $add(166, 'cwl', 'Supply air flow', self::K_FLOW_M3H);
        $add(167, 'cwl', 'Extract air flow', self::K_FLOW_M3H);
        $add(168, 'cwl', 'Bypass initialisation', self::K_BOOL);
        $add(169, 'cwl', 'Bypass opening/open', self::K_BOOL);
        $add(170, 'cwl', 'Bypass closing/closed', self::K_BOOL);
        $add(171, 'cwl', 'Bypass fault', self::K_BOOL);
        $add(172, 'cwl', 'Frost status: initialisation/waiting', self::K_BOOL);
        $add(173, 'cwl', 'Frost status: no frost', self::K_BOOL);
        $add(174, 'cwl', 'Frost status: preheater', self::K_BOOL);
        $add(175, 'cwl', 'Frost status: fault/unbalanced', self::K_BOOL);
        $add(192, 'cwl', 'Filter warning active', self::K_BOOL);
        $add(193, 'cwl', 'Reset filter warning', self::K_BOOL, 'switch');
        // Waermepumpe 1 (BWL-1S, CHA, FHA), DP 176-191
        $add(176, 'wp1', 'Fault', self::K_BOOL);
        $add(177, 'wp1', 'Operating state', self::K_CONTRMODE);
        $add(178, 'wp1', 'Heating output', self::K_POWER);
        $add(179, 'wp1', 'Cooling output', self::K_POWER);
        $add(180, 'wp1', 'Boiler temperature', self::K_TEMP);
        $add(181, 'wp1', 'Header temperature', self::K_TEMP);
        $add(182, 'wp1', 'Return temperature', self::K_TEMP);
        $add(183, 'wp1', 'Hot water temperature', self::K_TEMP);
        $add(184, 'wp1', 'Outdoor temperature', self::K_TEMP);
        $add(185, 'wp1', 'Heating circuit pump', self::K_BOOL);
        $add(186, 'wp1', 'Feeder/heating circuit pump', self::K_BOOL);
        $add(187, 'wp1', '3-way diverter valve heating/hot water', self::K_BOOL);
        $add(188, 'wp1', '3-way diverter valve heating/cooling', self::K_BOOL);
        $add(189, 'wp1', 'Electric heater', self::K_BOOL);
        $add(190, 'wp1', 'System pressure', self::K_PRES);
        $add(191, 'wp1', 'Power consumption', self::K_POWER);
        // Waermepumpen 2-4, DP 212-250 (ab FW 1.90)
        for ($n = 2; $n <= 4; $n++) {
            $b = 212 + ($n - 2) * 13;
            $g = 'wp' . $n;
            $add($b, $g, 'Fault', self::K_BOOL);
            $add($b + 1, $g, 'Operating state', self::K_CONTRMODE);
            $add($b + 2, $g, 'Heating output', self::K_POWER);
            $add($b + 3, $g, 'Cooling output', self::K_POWER);
            $add($b + 4, $g, 'Boiler temperature', self::K_TEMP);
            $add($b + 5, $g, 'Return temperature', self::K_TEMP);
            $add($b + 6, $g, 'Heating circuit pump', self::K_BOOL);
            $add($b + 7, $g, 'Feeder/heating circuit pump', self::K_BOOL);
            $add($b + 8, $g, '3-way diverter valve heating/hot water', self::K_BOOL);
            $add($b + 9, $g, '3-way diverter valve heating/cooling', self::K_BOOL);
            $add($b + 10, $g, 'Electric heater', self::K_BOOL);
            $add($b + 11, $g, 'System pressure', self::K_PRES);
            $add($b + 12, $g, 'Power consumption', self::K_POWER);
        }
        // BM-2: Geraeteerkennung (ab FW 1.70) und letzter Stoercode (ab FW 1.80)
        $add(251, 'sys', 'Detected heating and mixer circuits', self::K_U8);
        $add(351, 'sys', 'Detected heating and mixer circuits', self::K_U8);
        $add(355, 'sys', 'Detected devices 1', self::K_U16);
        $add(356, 'sys', 'Detected devices 2', self::K_U16);
        $add(357, 'sys', 'Type of heat generator 1', self::K_HGTYPE);
        $add(358, 'sys', 'Detected hot water circuits', self::K_U8);
        $add(359, 'sys', 'Type of heat generator 2', self::K_HGTYPE);
        $add(360, 'sys', 'Type of heat generator 3', self::K_HGTYPE);
        $add(361, 'sys', 'Type of heat generator 4', self::K_HGTYPE);
        $add(372, 'sys', 'Last active fault code', self::K_U8);
        ksort($l);
        self::$list = $l;
        return $l;
    }

    public static function get(int $dp): ?array
    {
        return self::all()[$dp] ?? null;
    }

    /** Datenpunkte der Waermepumpe n (1..4): Rolle => DP */
    public static function heatpumpPoints(int $n): array
    {
        if ($n === 1) {
            return ['fault' => 176, 'state' => 177, 'heat' => 178, 'cool' => 179, 'flow' => 180, 'return' => 182,
                'dhw' => 183, 'outside' => 184, 'heater' => 189, 'pressure' => 190, 'power' => 191];
        }
        $b = 212 + ($n - 2) * 13;
        return ['fault' => $b, 'state' => $b + 1, 'heat' => $b + 2, 'cool' => $b + 3, 'flow' => $b + 4, 'return' => $b + 5,
            'heater' => $b + 10, 'pressure' => $b + 11, 'power' => $b + 12];
    }

    /** DP der Typkennung je Heizgeraet (8.7.9) */
    public static function typeDatapoint(int $n): int
    {
        return [1 => 357, 2 => 359, 3 => 360, 4 => 361][$n];
    }

    /**
     * Ist die Gruppe laut Geraeteerkennung vorhanden? true/false, oder null, solange
     * die Erkennung (noch) nichts dazu sagt (aeltere Firmware, Daten noch nicht da).
     * Unbekannt gilt als vorhanden: das ISM8 sendet ohnehin nur Datenpunkte der
     * Komponenten, die im System sind (8.5).
     *
     * @param array<int,int> $det Rohwerte der Erkennungs-Datenpunkte (251/351/355-361)
     */
    public static function groupPresent(string $group, array $det): ?bool
    {
        $bit = function (int $dp, int $b) use ($det): ?bool {
            return isset($det[$dp]) ? ((($det[$dp] >> $b) & 1) === 1) : null;
        };
        if (preg_match('/^(gas|wp|hg)([1-4])$/', $group, $m)) {
            $n = (int)$m[2];
            $type = $det[self::typeDatapoint($n)] ?? null;
            if ($type !== null) {
                if ($type === 0) {
                    return false;
                }
                if ($m[1] === 'hg') {
                    return true;
                }
                $isHeatpump = in_array($type, self::HG_TYPES_HEATPUMP, true);
                return $m[1] === 'wp' ? $isHeatpump : !$isHeatpump;
            }
            return $bit(355, 7 + $n); // Heizgeraet 1-4 = Bit 8-11
        }
        if (preg_match('/^mm([1-3])$/', $group, $m)) {
            return $bit(355, (int)$m[1]);
        }
        if (preg_match('/^mk([1-3])$/', $group, $m)) {
            $n = (int)$m[1];
            $answers = [$bit(251, $n), $bit(351, $n), $bit(358, $n)];
            if (in_array(true, $answers, true)) {
                return true;
            }
            return in_array(false, $answers, true) ? false : null;
        }
        if ($group === 'solar') {
            $answers = [$bit(355, 13), $bit(356, 9), $bit(356, 10)];
            if (in_array(true, $answers, true)) {
                return true;
            }
            return in_array(false, $answers, true) ? false : null;
        }
        if ($group === 'cwl') {
            return $bit(356, 6);
        }
        return null; // bm, km, sys: keine eigene Erkennung
    }

    /** Erkennungs-Datenpunkte */
    public static function isDetection(int $dp): bool
    {
        return in_array($dp, [251, 351, 355, 356, 357, 358, 359, 360, 361], true);
    }

    /** @return array{min?:float,max?:float,step?:float,values?:list<int>}|null */
    public static function writeRule(int $dp): ?array
    {
        $e = self::get($dp);
        if ($e === null || $e['write'] === null) {
            return null;
        }
        return self::WRITE_RULES[$e['write']];
    }

    /** Englische Bezeichnung der Gruppe (Uebersetzung ueber locale.json) */
    public static function groupLabel(string $group): string
    {
        if (preg_match('/^(gas|hg)([1-4])$/', $group, $m)) {
            return 'Heat generator ' . $m[2];
        }
        if (preg_match('/^wp([1-4])$/', $group, $m)) {
            return 'Heat pump ' . $m[1];
        }
        if (preg_match('/^mk([1-3])$/', $group, $m)) {
            return 'Mixer circuit ' . $m[1];
        }
        if (preg_match('/^mm([1-3])$/', $group, $m)) {
            return 'Mixer module ' . $m[1];
        }
        return [
            'bm' => 'Direct circuit', 'km' => 'Cascade module', 'solar' => 'Solar module',
            'cwl' => 'Ventilation', 'sys' => 'BM-2 system',
        ][$group] ?? $group;
    }
}
