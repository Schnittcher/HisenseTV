# Projektkontext

## Zweck und Benutzer

- Projektzweck: Hisense-Fernseher mit VIDAA OS ohne Cloud und ohne externen Broker steuern.
- Nicht im Umfang: Weitergabe des Client-Zertifikats.

## Unterstützte Plattform

- Symcon: 9.0, PHP: 8.5
- Geräte: VIDAA OS, geprüft mit Protokollversion 3290. Ältere Verfahren nur gegen die Beschreibung und mit Tests geprüft

## Einstiegspunkte

| Bereich | Datei oder Verzeichnis | Bedeutung |
| --- | --- | --- |
| Modul | `HisenseTV/module.php` | Verbindung, Kopplung, Variablen und Aktionen |
| Suche | `HisenseDiscovery/module.php` | Fernseher per UPnP finden und Instanzen anbieten |
| Kachel | `HisenseTV/module.html` | Status und Bedienung in der Kachel-Visualisierung |
| MQTT | `libs/HisenseMQTT.php` | Pakete bauen und zerlegen |
| Anmeldung | `libs/HisenseCredentials.php` | Zugangsdaten je Verfahren und deren Reihenfolge |

## Architektur und Datenfluss

Client Socket (TLS, bei neueren Fernsehern mit Client-Zertifikat, Port 36669) und Modul. Das Modul gibt die Konfiguration des Sockets über `GetConfigurationForParent()` vor, ändert dessen Eigenschaften aber nie selbst (Store-Richtlinie 13). Symcon überträgt die Vorgabe nicht bei jeder Änderung der Instanz. Weicht der Socket ab, steht der Status auf 205 und der Benutzer überträgt sie mit dem Knopf "Verbindung einrichten". Meldet der Socket den Status 102, sendet das Modul MQTT CONNECT mit frisch berechneten Zugangsdaten. Der MQTT Client von Symcon scheidet aus, weil er diese Zugangsdaten nicht neu berechnen kann.

- Neu verbunden wird mit MQTT DISCONNECT: Der Fernseher trennt, der Client Socket verbindet sich von selbst neu. Gemessen auf `symcon-dev`: erster Versuch nach 60 Sekunden, nach Fehlversuchen wachsen die Abstände (2, 4, 7, 9 Minuten). Beim Aufwecken wäre das zu langsam. Nur dort ruft das Modul deshalb `IPS_ApplyChanges` für den Client Socket auf, ohne eine Eigenschaft zu ändern (`reopenParent()`).
- Vier Anmeldeverfahren nach pyvidaa: STATIC (feste Zugangsdaten, kein Token), LEGACY und MIDDLE (andere Berechnung, danach Anmeldung mit Token), MODERN (ab 3290). Die Reihenfolge ergibt sich aus der Protokollversion der Gerätebeschreibung. Nur CONNACK 4 und 5 führen zum nächsten Verfahren, ein gekoppelter Fernseher behält seines.
- STATIC: Die PIN erscheint bei jeder Abfrage eines unbekannten Geräts. Vor der Kopplung sendet das Modul deshalb keine Abfragen. Der Stand der Kopplung steht im Attribut `Login`.
- LEGACY: `gettvstate` und `getvolume` öffnen auch nach der Kopplung einen PIN-Dialog und werden nicht gesendet.
- Sammelabonnements lehnt der Fernseher ab. Ob das Gerät gekoppelt ist, zeigt die Antwort (SUBACK) auf das Statusthema.
- Eine gekoppelte Kennung darf sich ohne Token anmelden. Das Token wird trotzdem nach der halben Laufzeit erneuert, damit die Kopplung gültig bleibt.
- `KEY_POWER` und `KEY_MUTE` schalten nur um und werden deshalb nur bei abweichendem Zustand gesendet.
- Befehle, zwischen denen der Fernseher Zeit braucht (Senderwahl, Text, Ziel nach dem Einschalten), laufen über eine Warteschlange mit Timer. So bleibt der Empfang frei.
- Ein Ziel nach dem Einschalten steht im Puffer `Pending` und wird geöffnet, sobald der Fernseher einen Zustand außerhalb des Standby meldet.
- App-Symbole: Der Fernseher meldet die Adressen in `httpIcon`. Geladen wird nur per HTTPS von `vidaahub.com`, in Gruppen zu 8 über einen Timer. Gespeichert werden sie auf 64 Pixel verkleinert im Attribut `Icons`. An die Kachel gehen sie als eigene Nachricht, getrennt vom Zustand.

## Öffentliche und persistente Verträge

- Properties: `Host`, `MACAddress`, `Certificate`, `PrivateKey`, `UseTLS`, `Channels` (Liste aus `Number` und `Name`), `Scenes` (Liste aus `Name`, `Target` als `Source|ID`, `Channel|Nummer`, `App|Name` oder leer, `Volume`, `SleepTimer`), `AppList` und `SourceList` (Listen aus `ID` und `Visible`), `AppIcons`
- Attribute: `UUID`, `Token`, `Login`, `DeviceInfo`, `Sources`, `Apps`, `Icons`, `SleepUntil`
- Idents: `Power`, `State`, `Volume`, `Mute`, `Source`, `App`, `Channel`, `Favorite`, `Scene`, `Key`, `SleepTimer`
- Funktionen: siehe `HisenseTV/README.md`

## Prüfung und Veröffentlichung

- Lokale Prüfungen: `symcon-check`, PHPUnit in `tests/` (Client Socket als Fixture, Timer lösen die Stubs nicht aus)
- Praxistests: `symcon-dev` mit einem echten Fernseher
- Store-Bundle-ID: `schnittcher.info.ips.hisensetv`
- Forum-Thread: https://community.symcon.de/t/modul-hisensetv-vidaa/145389
- Webseite: veröffentlicht, https://deinsmarthome.info/module/hisensetv/

## Bekannte Risiken und offene Fragen

- Mit externer Soundanlage (ARC) ignoriert der Fernseher `changevolume`. `SetVolume()` nähert sich dann mit den Lautstärketasten.
- Nach gut 5 Minuten Standby meldet der Fernseher `tvsleep` und verlässt das Netz. Geweckt wird er dann wie in der VIDAA-App (Port 33129, 108 Bytes, mehrfach), Wake-on-LAN muss am Fernseher eingeschaltet sein.
- Verhalten nach Ablauf des Tokens zum Erneuern (30 Tage) ist nicht geprüft.
- Texteingabe (`actions/input` mit `Lit_<Zeichen>`) ist im TV-Browser geprüft, auch mit Umlauten. Das Thema `broadcast/platform_service/actions/bwsinputdata` meldet den Inhalt des Textfelds und eignet sich zum Nachprüfen. Apps mit eigener Bildschirmtastatur sind nicht geprüft.
- Etwa 3 Sekunden nach jedem Umschalten meldet der Fernseher `sourceswitch` mit der Quelle TV statt `livetv`. Das Modul behält dann Zustand und Sender.
- Für `KEY_OK_LONG_PRESS`, `KEY_CHANNELDOT`, `KEY_ZOOMIN` und `KEY_ZOOMOUT` gibt der Fernseher keine Rückmeldung, ihre Wirkung ist nicht bestätigt.
- STATIC, LEGACY und MIDDLE sind an keinem echten Gerät geprüft. Offen ist auch, ob der Client Socket die TLS-Versionen sehr alter Fernseher noch annimmt.
- `IPS_ApplyChanges` beim Aufwecken weicht von Store-Richtlinie 13 ab. Richtlinie 7 erlaubt das nach Absprache, die Begründung steht im Code. Die Zustimmung von Symcon steht noch aus. Weder Senden noch Trennen der Instanz stößt den Socket an.
- Szenen, App-Symbole und das Neuverbinden sind am Fernseher geprüft. Mit externer Soundanlage kann die Lautstärke einer Szene leicht abweichen (Ziel 8, erreicht 10).
