<?php

declare(strict_types=1);

// ===========================================================================
// Uebersetzung fuer WPHub lokal (Wolf ISM8). Quelltexte englisch im Code, die
// deutsche Fassung in WPHubISM8/locale.json. Symcons Translate() liest bei jedem
// Aufruf die locale.json (SUITE.md Stolperstein 24); deshalb fragt jeder Text
// Symcon hoechstens einmal je Prozess und wird gemerkt (Muster WPHUB_Text).
// Eigene Klasse statt WPHUB_Text: das Cloud-Modul hat eine eigene locale.json.
// ===========================================================================

final class WPISM8_Text
{
    /** @var callable|null */
    private static $uebersetzer = null;
    /** @var array<string,string> */
    private static $gemerkt = [];
    /** Zaehler fuer den Pruefstand */
    public static $anfragen = 0;

    public static function setzen(?callable $uebersetzer): void
    {
        self::$uebersetzer = $uebersetzer;
    }

    public static function mitMerkliste(callable $translate): callable
    {
        return function (string $text) use ($translate): string {
            if (!isset(self::$gemerkt[$text])) {
                self::$anfragen++;
                try {
                    self::$gemerkt[$text] = (string)$translate($text);
                } catch (\Throwable $e) {
                    return $text;
                }
            }
            return self::$gemerkt[$text];
        };
    }

    /** Merkliste leeren (Pruefstand: Sprache wechseln) */
    public static function vergessen(): void
    {
        self::$gemerkt = [];
    }

    /** Text uebersetzen; mit Argumenten wie sprintf. */
    public static function t(string $text, ...$args): string
    {
        $uebersetzt = self::$uebersetzer !== null ? (string)(self::$uebersetzer)($text) : $text;
        if ($args === []) {
            return $uebersetzt;
        }
        $aus = @vsprintf($uebersetzt, array_map(function ($a) {
            return is_scalar($a) || $a === null ? (string)$a : (string)json_encode($a);
        }, $args));
        return $aus === false ? $uebersetzt : $aus;
    }
}
