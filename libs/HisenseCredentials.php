<?php

declare(strict_types=1);

//Zugangsdaten für VIDAA-Fernseher. Welches Verfahren gilt, hängt von der Protokollversion des Fernsehers ab.
//Die Verfahren stammen aus der Dokumentation von pyvidaa (https://github.com/warrenrees/pyvidaa, MIT-Lizenz).
//Außer bei STATIC muss die Uhrzeit von Symcon und Fernseher übereinstimmen, sonst wird die Anmeldung abgelehnt.
class HisenseCredentials
{
    //Feste Zugangsdaten, der Fernseher vergibt kein Token
    public const STATIC = 'static';
    public const LEGACY = 'legacy';
    public const MIDDLE = 'middle';
    public const MODERN = 'modern';

    //Ab dieser Protokollversion verlangt der Fernseher das Client-Zertifikat.
    public const PROTOCOL_MODERN = 3290;
    private const PROTOCOL_MIDDLE = 3000;

    private const STATIC_USERNAME = 'hisenseservice';
    private const STATIC_PASSWORD = 'multimqttservice';

    private const PATTERN = '38D65DC30F45109A369A86FCE866A85B';
    private const SUFFIX_LEGACY = 'h*i&s%e!r^v0i1c9';
    private const SUFFIX_MODERN = 'h!i@s#$v%i^d&a*a';
    private const TIME_MASK = 0x569814772B03A968;
    private const BRAND = 'his';

    //Alle Verfahren in der Reihenfolge, in der sie zu dieser Protokollversion passen. 0 steht für unbekannt.
    public static function methods(int $Protocol): array
    {
        if ($Protocol === 0 || $Protocol >= self::PROTOCOL_MODERN) {
            return [self::MODERN, self::MIDDLE, self::LEGACY, self::STATIC];
        }
        return $Protocol >= self::PROTOCOL_MIDDLE
            ? [self::MIDDLE, self::MODERN, self::LEGACY, self::STATIC]
            : [self::STATIC, self::LEGACY, self::MIDDLE, self::MODERN];
    }

    //Die Kennung ist frei wählbar, sieht aber aus wie eine MAC-Adresse. Der Fernseher merkt sie sich beim Koppeln.
    public static function createUUID(): string
    {
        $bytes = random_bytes(6);
        $bytes[0] = chr((ord($bytes[0]) & 0xFC) | 0x02);
        return implode(':', str_split(bin2hex($bytes), 2));
    }

    public static function clientID(string $Method, string $UUID): string
    {
        if ($Method === self::STATIC) {
            return 'Symcon' . str_replace(':', '', $UUID);
        }
        return $UUID . '$' . self::BRAND . '$' . substr(self::hash(self::PATTERN . '$' . $UUID), 0, 6) . '_vidaacommon_001';
    }

    public static function username(string $Method, int $Time): string
    {
        return match ($Method) {
            self::STATIC => self::STATIC_USERNAME,
            self::LEGACY => self::BRAND . '$' . $Time,
            default      => self::BRAND . '$' . ($Time ^ self::TIME_MASK)
        };
    }

    public static function password(string $Method, int $Time): string
    {
        if ($Method === self::STATIC) {
            return self::STATIC_PASSWORD;
        }
        $suffix = $Method === self::MODERN ? self::SUFFIX_MODERN : self::SUFFIX_LEGACY;
        $digit = array_sum(str_split((string) $Time)) % 10;
        return self::hash($Time . '$' . substr(self::hash(self::BRAND . $digit . $suffix), 0, 6));
    }

    private static function hash(string $Text): string
    {
        return strtoupper(md5($Text));
    }
}
