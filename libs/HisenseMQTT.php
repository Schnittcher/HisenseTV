<?php

declare(strict_types=1);

//Kleiner MQTT-3.1.1-Baukasten (nur QoS 0 beim Senden) für die Verbindung über den Client Socket.
//Der MQTT Client von Symcon scheidet aus, weil der Fernseher bei jeder Anmeldung neu berechnete Zugangsdaten verlangt.
class HisenseMQTT
{
    public const CONNACK = 2;
    public const PUBLISH = 3;
    public const SUBACK = 9;
    public const PINGRESP = 13;

    public static function connect(string $ClientID, string $Username, string $Password, int $KeepAlive): string
    {
        //0xC2: Benutzername, Passwort, neue Sitzung
        return self::packet(0x10, self::text('MQTT') . chr(4) . chr(0xC2) . pack('n', $KeepAlive)
            . self::text($ClientID) . self::text($Username) . self::text($Password));
    }

    public static function subscribe(int $PacketID, string $Topic): string
    {
        return self::packet(0x82, pack('n', $PacketID) . self::text($Topic) . chr(0));
    }

    public static function publish(string $Topic, string $Payload): string
    {
        return self::packet(0x30, self::text($Topic) . $Payload);
    }

    public static function puback(int $PacketID): string
    {
        return self::packet(0x40, pack('n', $PacketID));
    }

    public static function disconnect(): string
    {
        return "\xE0\x00";
    }

    public static function ping(): string
    {
        return self::packet(0xC0, '');
    }

    //Löst alle vollständigen Pakete aus dem Puffer. Ein angefangenes Paket bleibt im Puffer stehen.
    public static function parse(string &$Buffer): array
    {
        $packets = [];
        while (strlen($Buffer) >= 2) {
            $length = 0;
            $pos = 1;
            do {
                if ($pos > 4) {
                    throw new UnexpectedValueException('Invalid MQTT packet length');
                }
                if (!isset($Buffer[$pos])) {
                    return $packets;
                }
                $byte = ord($Buffer[$pos]);
                $length |= ($byte & 127) << (7 * ($pos - 1));
                $pos++;
            } while ($byte & 128);
            if (strlen($Buffer) < $pos + $length) {
                break;
            }
            $packets[] = ['Type' => ord($Buffer[0]) >> 4, 'Flags' => ord($Buffer[0]) & 15, 'Body' => substr($Buffer, $pos, $length)];
            $Buffer = substr($Buffer, $pos + $length);
        }
        return $packets;
    }

    //Zerlegt den Inhalt eines PUBLISH-Pakets. PacketID ist nur bei QoS 1 und 2 gesetzt.
    public static function parsePublish(int $Flags, string $Body): ?array
    {
        if (strlen($Body) < 2) {
            return null;
        }
        $length = unpack('n', $Body)[1];
        $offset = 2 + $length;
        $packetID = 0;
        if ($Flags & 6) {
            if (strlen($Body) < $offset + 2) {
                return null;
            }
            $packetID = unpack('n', $Body, $offset)[1];
            $offset += 2;
        }
        return ['Topic' => substr($Body, 2, $length), 'Payload' => substr($Body, $offset), 'PacketID' => $packetID];
    }

    private static function text(string $Text): string
    {
        return pack('n', strlen($Text)) . $Text;
    }

    private static function packet(int $Header, string $Body): string
    {
        $length = strlen($Body);
        $size = '';
        do {
            $byte = $length & 127;
            $length >>= 7;
            $size .= chr($length > 0 ? $byte | 128 : $byte);
        } while ($length > 0);
        return chr($Header) . $size . $Body;
    }
}
