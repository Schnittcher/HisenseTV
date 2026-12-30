# HisenseTV
Steuert einen Hisense-Fernseher mit VIDAA OS und zeigt seinen Zustand. Die Verbindung läuft über einen eigenen Client Socket.

## Inhaltsverzeichnis
- [HisenseTV](#hisensetv)
  - [Inhaltsverzeichnis](#inhaltsverzeichnis)
  - [1. Konfiguration](#1-konfiguration)
    - [1.1 Kopplung](#11-kopplung)
    - [1.2 Lieblingssender](#12-lieblingssender)
    - [1.3 Szenen](#13-szenen)
    - [1.4 Apps und Quellen auswählen](#14-apps-und-quellen-auswählen)
    - [1.5 Statusmeldungen](#15-statusmeldungen)
  - [2. Kachel](#2-kachel)
  - [3. Variablen](#3-variablen)
  - [4. Funktionen](#4-funktionen)
    - [4.1 Bedienung](#41-bedienung)
    - [4.2 Einrichtung und Verbindung](#42-einrichtung-und-verbindung)
    - [4.3 Tasten](#43-tasten)
    - [4.4 Beispiele](#44-beispiele)
  - [5. Spenden](#5-spenden)
  - [6. Lizenz](#6-lizenz)

## 1. Konfiguration

Feld | Beschreibung
------------ | ----------------
Host | IP-Adresse oder Hostname des Fernsehers
MAC-Adresse (optional) | Zum Einschalten per Wake-on-LAN. Normalerweise bleibt das Feld leer: Das Modul nutzt die Adressen, die der Fernseher nach der Kopplung selbst meldet, und eine hier eingetragene Adresse zusätzlich.
Client-Zertifikat (PEM) | Client-Zertifikat im PEM-Format. Ab Protokollversion 3290 erforderlich, bei älteren Fernsehern meist nicht nötig.
Privater Schlüssel (PEM) | Privater Schlüssel zum Client-Zertifikat
Verschlüsselte Verbindung (TLS) | Normalerweise eingeschaltet. Nur ausschalten, wenn ein älterer Fernseher keine verschlüsselte Verbindung annimmt.
Lieblingssender | Liste mit Sendernummer und Name, siehe [1.2 Lieblingssender](#12-lieblingssender)
Szenen | Eigene Abläufe für einen Knopfdruck, siehe [1.3 Szenen](#13-szenen)
Apps anzeigen und sortieren | Auswahl und Reihenfolge der Apps, siehe [1.4 Apps und Quellen auswählen](#14-apps-und-quellen-auswählen)
Quellen anzeigen und sortieren | Auswahl und Reihenfolge der Quellen, siehe [1.4 Apps und Quellen auswählen](#14-apps-und-quellen-auswählen)
App-Symbole für die Kachel aus dem Internet laden | Lädt die Symbole der angezeigten Apps einmalig vom Server des Herstellers (`vidaahub.com`) und speichert sie in der Instanz. Ausgeschaltet zeigt die Kachel nur die Namen.

Client-Zertifikat und privater Schlüssel sind aus rechtlichen Gründen nicht im Modul enthalten. Sie müssen selbst beschafft werden, siehe [README der Bibliothek](../README.md#13-client-zertifikat).

"Verbindung einrichten" überträgt Host, Verschlüsselung und Zertifikat in den Client Socket der Instanz und öffnet ihn. Der Knopf erscheint nur, wenn der Client Socket nicht zu den Einstellungen passt, zum Beispiel nach dem Anlegen oder nach einem Wechsel von Host oder Zertifikat. Das Modul ändert die Einstellungen des Client Sockets nie von selbst.

Bricht die Verbindung ab, verbindet sich der Client Socket nach etwa einer Minute neu. Ist der Fernseher länger nicht erreichbar, versucht er es in immer größeren Abständen. Wird der Fernseher nach langer Pause mit der Fernbedienung eingeschaltet, kann es deshalb 10 Minuten oder länger dauern, bis sein Zustand erscheint. Beim Einschalten über Symcon öffnet das Modul die Verbindung sofort neu.

"Quellen und Apps aktualisieren" liest die Listen des Fernsehers neu ein. Das geschieht auch bei jeder neuen Verbindung.

### 1.1 Kopplung
Den Fernseher einschalten und "Kopplung starten" anklicken. Der Fernseher zeigt eine PIN mit 4 Ziffern, die innerhalb von 60 Sekunden eingegeben und mit "PIN senden" bestätigt wird. Die Kopplung bleibt gespeichert und verlängert sich von selbst. War der Fernseher längere Zeit (etwa 30 Tage) nicht erreichbar, kann eine neue Kopplung nötig sein.

Welche Anmeldung der Fernseher braucht, ermittelt das Modul selbst. Lehnt er einen Versuch ab, folgt der nächste mit einer neuen Verbindung. Die erste Verbindung kann deshalb bei älteren Fernsehern einige Minuten dauern.

### 1.2 Lieblingssender
Die Senderliste lässt sich vom Fernseher nicht abrufen. Deshalb werden die gewünschten Sender hier von Hand eingetragen, mit der Nummer, unter der sie am Fernseher gespeichert sind. Ohne Namen zeigt das Modul die Nummer an. Die Reihenfolge der Liste gilt auch für die Variable und die Kachel.

### 1.3 Szenen
Eine Szene schaltet den Fernseher bei Bedarf ein und stellt alles Weitere selbst ein, zum Beispiel "Filmabend" mit HDMI3 und Lautstärke 20.

Spalte | Beschreibung
------------ | ----------------
Name | Name der Szene. Jeder Name darf nur einmal vorkommen.
Ziel | Quelle, Lieblingssender oder App. "Nur einschalten" lässt das laufende Programm unverändert.
Lautstärke | 0 bis 100, bei -1 bleibt die Lautstärke unverändert
Ausschalttimer | Minuten bis zum Ausschalten. Bei 0 startet kein Timer, ein laufender läuft weiter.

Zur Auswahl stehen die eingetragenen Lieblingssender und die Apps und Quellen, die angezeigt werden. Neue Lieblingssender erscheinen dort erst, wenn die Änderungen übernommen sind und die Konfiguration neu geöffnet wurde.

### 1.4 Apps und Quellen auswählen
Die Listen zeigen, was der Fernseher gemeldet hat. Ohne Häkchen bei "Anzeigen" fehlt der Eintrag in Kachel und Variable. Die Reihenfolge lässt sich durch Ziehen ändern. Neue Apps des Fernsehers erscheinen automatisch am Ende.

Ausgeblendete Einträge lassen sich über die Funktionen weiterhin öffnen. Läuft gerade eine ausgeblendete App oder Quelle, zeigt die Variable "-" an, der gespeicherte Wert und die Kachel stimmen trotzdem.

### 1.5 Statusmeldungen

Code | Bedeutung | Was zu tun ist
------------ | ------------ | ----------------
102 | Der Fernseher ist gekoppelt. Der Status bleibt auch bei ausgeschaltetem Fernseher bestehen. | Nichts
104 | Der Host fehlt. | Host eintragen
201 | Zertifikat und Schlüssel sind ungültig oder passen nicht zusammen, oder eines von beiden fehlt. | Zusammengehöriges Zertifikat und Schlüssel im PEM-Format auswählen
202 | Der Fernseher ist nicht gekoppelt. | Fernseher einschalten und die Kopplung starten
203 | Der Fernseher hat alle passenden Anmeldungen abgelehnt. | Datum und Uhrzeit am Fernseher und auf dem Symcon-Server prüfen
204 | Der Fernseher verlangt Client-Zertifikat und privaten Schlüssel. | Beide Dateien auswählen, siehe [README der Bibliothek](../README.md#13-client-zertifikat)
205 | Der Client Socket passt nicht zu den Einstellungen der Instanz. | "Verbindung einrichten" anklicken

## 2. Kachel
In der Kachel-Visualisierung zeigt die Instanz eine eigene Kachel. Oben stehen immer der Zustand, die aktive App, Quelle oder der Sender, die Restzeit des Ausschalttimers, die Ein/Aus-Taste und die Lautstärke. Darunter liegen diese Ansichten:

Ansicht | Inhalt
------------ | ----------------
Fernbedienung | Steuerkreuz, OK, Zurück, Startseite, Menü, Beenden und Wiedergabetasten
Szenen | eigene Szenen, nur sichtbar, wenn welche eingetragen sind
Apps | die angezeigten Apps mit Symbol
Quellen | die angezeigten Quellen
Sender | Lieblingssender, Sender vor und zurück, Zifferntasten
Mehr | Ausschalttimer, Texteingabe und Farbtasten

Szenen, Apps, Quellen und Lieblingssender lassen sich auch bei ausgeschaltetem Fernseher antippen, er schaltet sich dann ein. Die zuletzt gewählte Ansicht merkt sich der Browser.

Die maximierte Ansicht der Kachel braucht Symcon 9.1. Unter Symcon 9.0 steht nur die normale Kachel zur Verfügung.

## 3. Variablen
Die Auswahl von Quelle und App füllt sich nach der ersten Verbindung mit den Einträgen des Fernsehers.

Variable | Ident | Typ | Beschreibung
------------ | ------------ | ------------ | ----------------
Ein/Aus | `Power` | Ja/Nein | Steuerbar. Einschalten aus dem Standby oder per Wake-on-LAN, das dafür am Fernseher eingeschaltet sein muss. Ein nicht erreichbarer Fernseher gilt als ausgeschaltet.
Zustand | `State` | Text | Aus, Ein, Standby, Schaltet ein, Startbildschirm, Fernsehen, Externer Eingang, App, Einstellungen
Lautstärke | `Volume` | Ganzzahl (0 bis 100) | Steuerbar. Mit externer Soundanlage nimmt der Fernseher unter Umständen keinen direkten Wert an. Dann stellt das Modul die Lautstärke schrittweise ein, je nach Anlage in Schritten von mehr als 1.
Stumm | `Mute` | Ja/Nein | Steuerbar
Quelle | `Source` | Text | Steuerbar. Leer, solange keine Quelle aktiv ist. Schaltet den Fernseher bei Bedarf ein.
App | `App` | Text | Steuerbar. Leer, solange keine App aktiv ist. Schaltet den Fernseher bei Bedarf ein.
Sender | `Channel` | Text | Name des Senders beim Fernsehen
Lieblingssender | `Favorite` | Text | Steuerbar. Nur vorhanden, wenn Lieblingssender eingetragen sind. Schaltet den Fernseher bei Bedarf ein.
Szene | `Scene` | Text | Startet eine Szene. Nur vorhanden, wenn Szenen eingetragen sind. Der Wert bleibt leer, weil sich der Zustand danach jederzeit ändern kann.
Taste | `Key` | Text | Steuerbar. Sendet eine Taste der Fernbedienung.
Ausschalttimer | `SleepTimer` | Ganzzahl (0 bis 180) | Steuerbar. Restzeit in Minuten, 0 bricht den Timer ab. Wird der Fernseher vorher ausgeschaltet, endet auch der Timer.

## 4. Funktionen
Wenn nicht anders angegeben, liefern die Funktionen `true`, wenn der Befehl angenommen wurde. Ob der Fernseher ihn ausgeführt hat, zeigen die Variablen.

### 4.1 Bedienung

`bool HISENSE_SetPower(integer $InstanzID, bool $State);`
Schaltet den Fernseher ein oder aus.

`bool HISENSE_SetVolume(integer $InstanzID, integer $Volume);`
Setzt die Lautstärke (0 bis 100).

`bool HISENSE_SetMute(integer $InstanzID, bool $Mute);`
Schaltet den Ton stumm oder wieder an.

`bool HISENSE_SetSource(integer $InstanzID, string $Source);`
Wechselt die Quelle. Erlaubt sind die ID (zum Beispiel `HDMI1`) und der am Fernseher vergebene Name.

`bool HISENSE_LaunchApp(integer $InstanzID, string $App);`
Startet eine App über ihren Namen, zum Beispiel `Netflix`.

`bool HISENSE_SetChannel(integer $InstanzID, string $Channel);`
Wechselt zum Fernsehempfang und wählt den Sender. Erlaubt sind die Sendernummer und der Name aus der Liste der Lieblingssender.

`bool HISENSE_StartScene(integer $InstanzID, string $Scene);`
Startet eine Szene über ihren Namen, siehe [1.3 Szenen](#13-szenen).

`SetSource`, `LaunchApp`, `SetChannel` und `StartScene` schalten einen ausgeschalteten Fernseher zuerst ein und öffnen das Ziel, sobald er bereit ist. Kommt innerhalb von 90 Sekunden keine Verbindung zustande, verfällt das Ziel.

`bool HISENSE_SetSleepTimer(integer $InstanzID, integer $Minutes);`
Schaltet den Fernseher nach der angegebenen Zeit (höchstens 180 Minuten) aus. 0 bricht den Timer ab. Bei ausgeschaltetem Fernseher lässt sich kein Timer starten.

`bool HISENSE_SendText(integer $InstanzID, string $Text);`
Gibt bis zu 200 Zeichen in das Textfeld ein, das am Fernseher ausgewählt ist, zum Beispiel in einer Suche. `"\n"` bestätigt die Eingabe, `"\x08"` löscht ein Zeichen. Apps mit einer eigenen Bildschirmtastatur nehmen den Text möglicherweise nicht an.

`bool HISENSE_SendKey(integer $InstanzID, string $Key);`
Sendet eine Taste, siehe [4.3 Tasten](#43-tasten).

### 4.2 Einrichtung und Verbindung

`bool HISENSE_StartPairing(integer $InstanzID);`
Fordert die Kopplung an, der Fernseher zeigt eine PIN.

`bool HISENSE_SendPIN(integer $InstanzID, string $PIN);`
Sendet die angezeigte PIN.

`bool HISENSE_UpdateLists(integer $InstanzID);`
Liest Quellen, Apps, Lautstärke und Geräteinformationen neu ein.

`void HISENSE_CheckConnection(integer $InstanzID);`
Prüft die Verbindung. Wird alle 20 Sekunden automatisch aufgerufen.

`void HISENSE_Reconnect(integer $InstanzID);`
Trennt die Verbindung zum Fernseher. Der Client Socket baut sie innerhalb von etwa einer Minute neu auf. Geschieht bei Bedarf automatisch.

### 4.3 Tasten

Bereich | Tasten
------------ | ----------------
Navigation | `KEY_UP`, `KEY_DOWN`, `KEY_LEFT`, `KEY_RIGHT`, `KEY_OK`, `KEY_OK_LONG_PRESS`, `KEY_RETURNS` (Zurück), `KEY_HOME`, `KEY_MENU`, `KEY_EXIT`
Ton | `KEY_VOLUMEUP`, `KEY_VOLUMEDOWN`, `KEY_MUTE`
Sender | `KEY_CHANNELUP`, `KEY_CHANNELDOWN`, `KEY_0` bis `KEY_9`, `KEY_CHANNELDOT` (Punkt)
Wiedergabe | `KEY_PLAY`, `KEY_PAUSE`, `KEY_STOP`, `KEY_FORWARDS`, `KEY_BACKS`, `KEY_SUBTITLE`
Farben | `KEY_RED`, `KEY_GREEN`, `KEY_YELLOW`, `KEY_BLUE`
Bild | `KEY_ZOOMIN`, `KEY_ZOOMOUT`

Welche Tasten wirken, hängt vom Fernseher und von der geöffneten App ab.

### 4.4 Beispiele
`12345` steht für die ID der Instanz.

```php
<?php
// Fernseher einschalten und direkt Netflix öffnen
HISENSE_LaunchApp(12345, 'Netflix');

// Sender über den Namen aus der Liste der Lieblingssender wählen
HISENSE_SetChannel(12345, 'arte');

// Eine Szene aus der Konfiguration starten
HISENSE_StartScene(12345, 'Filmabend');

// Fernseher in 45 Minuten ausschalten
HISENSE_SetSleepTimer(12345, 45);

// Suchbegriff eingeben und bestätigen, das Suchfeld ist am Fernseher bereits ausgewählt
HISENSE_SendText(12345, "Tatort\n");
```

## 5. Spenden
Dieses Modul ist für die nicht kommerzielle Nutzung kostenlos, Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal](https://img.shields.io/badge/PayPal-Spenden-00457C?logo=paypal&logoColor=white&style=for-the-badge)](https://www.paypal.com/donate?hosted_button_id=EK4JRP87XLSHW) [![Amazon Wunschzettel](https://img.shields.io/badge/Amazon-Wunschzettel-FF9900?logo=amazon&logoColor=white&style=for-the-badge)](https://www.amazon.de/hz/wishlist/ls/3JVWED9SZMDPK?ref_=wl_share)

## 6. Lizenz

[CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/)
