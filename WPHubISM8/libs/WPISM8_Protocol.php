<?php

declare(strict_types=1);

// ===========================================================================
// Wolf ISM8i/ISM8e: Telegrammaufbau und KNX-Datentypen.
//
// Einzige Grundlage ist die Wolf-Anleitung "ISM8i - eBus/Ethernet-Schnittstelle,
// ab FW 1.90" (3064356_202410), Kapitel 8.2 (Protokoll), 8.4/8.5 (Beispiele) und
// 8.6 (Datentypen). Gegengeprueft mit marcschmiedchen/wolf_ism8 (MIT), ohne Code
// daraus zu uebernehmen.
//
// Aufbau eines Telegramms (8.2):
//   06 20 F0 80        KNXnet/IP-Header: Header size, Version, ObjectServer request
//   xx xx              Frame size = 6 + 4 + Laenge der ObjectServer-Nachricht
//   04 00 00 00        Connection header
//   F0 ss ...          ObjectServer-Nachricht (Main service F0, Sub service ss)
//
// Sub services: 06 SetDatapointValue.Req (ISM8 -> Symcon, muss IMMER mit 86
// SetDatapointValue.Res beantwortet werden, sonst wiederholt das ISM8 es 5x),
// C1 DatapointValue.Ind (Symcon -> ISM8, schreibt einen Input-Datenpunkt),
// D0 alle Datenpunkte anfordern (8.5).
//
// TCP liefert Bytestroeme, keine Telegramme: ein ReceiveData() kann ein halbes,
// ein ganzes oder mehrere Telegramme enthalten. Genau daran ist das alte
// Store-Modul gescheitert ("Undefined array key 10"). Deshalb wird hier
// gepuffert und strikt nach Frame size zerlegt.
// ===========================================================================

final class WPISM8_Protocol
{
    public const HEADER = "\x06\x20\xF0\x80";
    public const CONNECTION_HEADER = "\x04\x00\x00\x00";
    public const MAIN_SERVICE = 0xF0;
    public const SUB_SET_REQ = 0x06;
    public const SUB_SET_RES = 0x86;
    public const SUB_IND = 0xC1;
    public const SUB_REQUEST_ALL = 0xD0;

    /** kleinstes sinnvolles Telegramm: 10 Byte Kopf + Main/Sub service */
    public const MIN_FRAME = 12;
    /** Schutz gegen Datenmuell: groesser wird kein ISM8-Telegramm */
    public const MAX_FRAME = 8192;
    /** Puffer, der ohne vollstaendiges Telegramm darueber waechst, wird verworfen */
    public const MAX_BUFFER = 65536;

    /**
     * Zerlegt den Puffer in vollstaendige Telegramme.
     *
     * @return array{0: list<string>, 1: string, 2: int} [Telegramme, Rest fuer den naechsten Aufruf, verworfene Bytes]
     */
    public static function extractFrames(string $buffer): array
    {
        $frames = [];
        $dropped = 0;
        while (true) {
            $pos = strpos($buffer, self::HEADER);
            if ($pos === false) {
                // Kein Kopf im Puffer: die letzten 3 Byte koennten der Anfang eines Kopfs sein.
                $keep = min(3, strlen($buffer));
                $dropped += strlen($buffer) - $keep;
                $buffer = $keep > 0 ? substr($buffer, -$keep) : '';
                break;
            }
            if ($pos > 0) {
                $dropped += $pos;
                $buffer = substr($buffer, $pos);
            }
            if (strlen($buffer) < 6) {
                break; // Frame size noch nicht da
            }
            $size = (ord($buffer[4]) << 8) | ord($buffer[5]);
            if ($size < self::MIN_FRAME || $size > self::MAX_FRAME) {
                // Unsinnige Laenge: diesen Kopf ueberspringen und neu aufsetzen.
                $dropped += 1;
                $buffer = substr($buffer, 1);
                continue;
            }
            if (strlen($buffer) < $size) {
                break; // Rest des Telegramms kommt mit dem naechsten Paket
            }
            $frames[] = substr($buffer, 0, $size);
            $buffer = (string)substr($buffer, $size);
        }
        if (strlen($buffer) > self::MAX_BUFFER) {
            $dropped += strlen($buffer);
            $buffer = '';
        }
        return [$frames, $buffer, $dropped];
    }

    /**
     * Liest ein vollstaendiges Telegramm. Ergebnis:
     *   ['ok' => bool, 'error' => string, 'sub' => int, 'start' => int, 'items' => list<{id,command,raw}>]
     * Bei SetDatapointValue.Req (06) stehen die Datenpunkte in 'items'. Ein in sich
     * fehlerhaftes Req liefert ok=false, aber 'sub' und 'start', soweit lesbar: auch
     * dann wird quittiert (sonst wiederholt das ISM8 dasselbe kaputte Telegramm 5x).
     */
    public static function parseFrame(string $frame): array
    {
        $result = ['ok' => false, 'error' => '', 'sub' => -1, 'start' => -1, 'items' => []];
        if (strlen($frame) < self::MIN_FRAME || substr($frame, 0, 4) !== self::HEADER) {
            $result['error'] = 'header';
            return $result;
        }
        $size = (ord($frame[4]) << 8) | ord($frame[5]);
        if ($size !== strlen($frame)) {
            $result['error'] = 'frame size';
            return $result;
        }
        if (substr($frame, 6, 4) !== self::CONNECTION_HEADER) {
            $result['error'] = 'connection header';
            return $result;
        }
        if (ord($frame[10]) !== self::MAIN_SERVICE) {
            $result['error'] = 'main service';
            return $result;
        }
        $result['sub'] = ord($frame[11]);
        $msg = substr($frame, 10);
        if (strlen($msg) >= 4) {
            $result['start'] = (ord($msg[2]) << 8) | ord($msg[3]);
        }
        if ($result['sub'] !== self::SUB_SET_REQ) {
            // Andere Dienste (z. B. die Res des ISM8 auf ein Ind) tragen keine Werte.
            $result['ok'] = true;
            return $result;
        }
        if (strlen($msg) < 6) {
            $result['error'] = 'truncated';
            return $result;
        }
        $count = (ord($msg[4]) << 8) | ord($msg[5]);
        $p = 6;
        for ($i = 0; $i < $count; $i++) {
            if ($p + 4 > strlen($msg)) {
                $result['error'] = 'truncated';
                return $result;
            }
            $id = (ord($msg[$p]) << 8) | ord($msg[$p + 1]);
            $command = ord($msg[$p + 2]);
            $len = ord($msg[$p + 3]);
            if ($p + 4 + $len > strlen($msg)) {
                $result['error'] = 'truncated';
                return $result;
            }
            $result['items'][] = ['id' => $id, 'command' => $command, 'raw' => (string)substr($msg, $p + 4, $len)];
            $p += 4 + $len;
        }
        $result['ok'] = true;
        return $result;
    }

    /** SetDatapointValue.Res (8.2/8.4): Start-Datenpunkt wie im Req, Anzahl 0, Fehlercode 0. */
    public static function buildAck(int $startDatapoint): string
    {
        return self::frame(chr(self::MAIN_SERVICE) . chr(self::SUB_SET_RES) . pack('n', $startDatapoint) . "\x00\x00" . "\x00");
    }

    /**
     * Alle Datenpunkte anfordern (8.5). Bewusst Byte fuer Byte wie in der Anleitung:
     * 06 20 F0 80 00 16 04 00 00 00 F0 D0. Die dort angegebene Frame size 0x16 (22)
     * passt nicht zu den 12 gezeigten Bytes; wolf_ism8 sendet dieselben 12 Bytes, das
     * ISM8 nimmt sie so an. Nicht "korrigieren", solange kein Geraet etwas anderes zeigt.
     */
    public static function buildRequestAll(): string
    {
        return self::HEADER . "\x00\x16" . self::CONNECTION_HEADER . chr(self::MAIN_SERVICE) . chr(self::SUB_REQUEST_ALL);
    }

    /** DatapointValue.Ind (8.2) fuer genau einen Datenpunkt; State-Byte ist immer 00. */
    public static function buildIndication(int $datapoint, string $raw): string
    {
        return self::frame(chr(self::MAIN_SERVICE) . chr(self::SUB_IND) . pack('n', $datapoint) . "\x00\x01"
            . pack('n', $datapoint) . "\x00" . chr(strlen($raw)) . $raw);
    }

    private static function frame(string $objectServerMessage): string
    {
        return self::HEADER . pack('n', 10 + strlen($objectServerMessage)) . self::CONNECTION_HEADER . $objectServerMessage;
    }

    // -----------------------------------------------------------------------
    // KNX-Datentypen (8.6)
    // -----------------------------------------------------------------------

    /** 9.xxx KNX-Float (2 Byte): Wert = 0,01 * M * 2^E, M 12 Bit Zweierkomplement; 7FFF = ungueltig. */
    public static function decodeFloat16(string $raw): ?float
    {
        if (strlen($raw) !== 2) {
            return null;
        }
        $v = (ord($raw[0]) << 8) | ord($raw[1]);
        if ($v === 0x7FFF) {
            return null;
        }
        $exponent = ($v >> 11) & 0x0F;
        $mantissa = $v & 0x07FF;
        if (($v & 0x8000) !== 0) {
            $mantissa -= 0x0800; // Vorzeichenbit + 11 Bit = 12-Bit-Zweierkomplement
        }
        return round(0.01 * $mantissa * (1 << $exponent), 2);
    }

    /** Gegenstueck zu decodeFloat16 (Rechenweg wie im Beispiel 8.6.5: -30 -> 8A24). */
    public static function encodeFloat16(float $value): string
    {
        $mantissa = (int)round($value * 100);
        $exponent = 0;
        while (($mantissa < -2048 || $mantissa > 2047) && $exponent < 15) {
            $mantissa = (int)round($mantissa / 2);
            $exponent++;
        }
        $v = ($exponent << 11) | ($mantissa & 0x07FF);
        if ($mantissa < 0) {
            $v |= 0x8000;
        }
        if ($v === 0x7FFF) {
            $v = 0x7FFE; // 7FFF heisst "ungueltig", der groesste gueltige Wert ist 7FFE
        }
        return chr(($v >> 8) & 0xFF) . chr($v & 0xFF);
    }

    /** 5.001 DPT_Scaling: 0..255 -> 0..100 % */
    public static function decodeScaling(string $raw): ?float
    {
        return strlen($raw) === 1 ? round(ord($raw) * 100 / 255, 1) : null;
    }

    /** vorzeichenlose Ganzzahl (1.xxx: 0/1, 5.010, 7.001, 20.xxx) */
    public static function decodeUnsigned(string $raw): ?int
    {
        if ($raw === '' || strlen($raw) > 4) {
            return null;
        }
        $v = 0;
        for ($i = 0; $i < strlen($raw); $i++) {
            $v = ($v << 8) | ord($raw[$i]);
        }
        return $v;
    }

    /** 13.xxx: 4 Byte Zweierkomplement */
    public static function decodeSigned32(string $raw): ?int
    {
        if (strlen($raw) !== 4) {
            return null;
        }
        $v = (int)unpack('N', $raw)[1];
        return $v >= 0x80000000 ? $v - 0x100000000 : $v;
    }

    /** 10.001 DPT_TimeOfDay: Tag/Stunde, Minute, Sekunde -> "HH:MM" (Wolf wertet nur Stunde und Minute aus). */
    public static function decodeTimeOfDay(string $raw): ?string
    {
        if (strlen($raw) !== 3) {
            return null;
        }
        $hour = ord($raw[0]) & 0x1F;
        $minute = ord($raw[1]) & 0x3F;
        if ($hour > 23 || $minute > 59) {
            return null;
        }
        return sprintf('%02d:%02d', $hour, $minute);
    }

    /** 11.001 DPT_Date: Tag, Monat, Jahr (0..99) -> "JJJJ-MM-TT" */
    public static function decodeDate(string $raw): ?string
    {
        if (strlen($raw) !== 3) {
            return null;
        }
        $day = ord($raw[0]) & 0x1F;
        $month = ord($raw[1]) & 0x0F;
        $year = ord($raw[2]) & 0x7F;
        if ($day < 1 || $month < 1 || $month > 12) {
            return null;
        }
        // KNX 11.001: 90..99 = 1990..1999, 0..89 = 2000..2089
        return sprintf('%04d-%02d-%02d', $year >= 90 ? 1900 + $year : 2000 + $year, $month, $day);
    }
}
