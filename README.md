[![Version](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
![Version](https://img.shields.io/badge/Symcon%20Version-9.0%20%3E-blue.svg)
[![License](https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-green.svg)](https://creativecommons.org/licenses/by-nc-sa/4.0/)
[![Check Style](https://github.com/Schnittcher/HisenseTV/actions/workflows/style.yml/badge.svg)](https://github.com/Schnittcher/HisenseTV/actions/workflows/style.yml)
[![Tests](https://github.com/Schnittcher/HisenseTV/actions/workflows/tests.yml/badge.svg)](https://github.com/Schnittcher/HisenseTV/actions/workflows/tests.yml)

# HisenseTV
Steuert Hisense-Fernseher mit VIDAA OS lokal im eigenen Netzwerk, ohne Cloud und ohne zusätzlichen MQTT-Broker. Aus dem Internet lädt das Modul nur die App-Symbole für die Kachel, das lässt sich abschalten.

> **Beta-Version:** Neuere Fernseher (Protokollversion ab 3290) sind an einem Gerät geprüft, ältere noch nicht. Neuere Fernseher verlangen ein Client-Zertifikat, das **nicht im Modul enthalten** ist, siehe [1.3 Client-Zertifikat](#13-client-zertifikat). Rückmeldungen sind im Symcon-Forum willkommen.

Das Modul ist ein privates Projekt und steht in keiner Verbindung zu Hisense oder VIDAA. Die genannten Marken gehören ihren Inhabern.

## Inhaltsverzeichnis
- [HisenseTV](#hisensetv)
  - [Inhaltsverzeichnis](#inhaltsverzeichnis)
  - [Screenshots](#screenshots)
  - [1. Voraussetzungen](#1-voraussetzungen)
    - [1.1 Unterstützte Fernseher](#11-unterstützte-fernseher)
    - [1.2 Einstellungen am Fernseher](#12-einstellungen-am-fernseher)
    - [1.3 Client-Zertifikat](#13-client-zertifikat)
  - [2. Funktionsumfang](#2-funktionsumfang)
  - [3. Enthaltene Module](#3-enthaltene-module)
  - [4. Installation](#4-installation)
  - [5. Konfiguration in Symcon](#5-konfiguration-in-symcon)
  - [6. Spenden](#6-spenden)
  - [7. Lizenz](#7-lizenz)

## Screenshots

![Kachel mit Status und Fernbedienung](docs/screenshots/fernbedienung.png)

![Kachel mit eigenen Szenen](docs/screenshots/szenen.png)

![Kachel mit der App-Auswahl](docs/screenshots/apps.png)

![Kachel mit Lieblingssendern und Zifferntasten](docs/screenshots/sender.png)

![Kachel mit Ausschalttimer, Texteingabe und Farbtasten](docs/screenshots/mehr.png)

## 1. Voraussetzungen

* mindestens Symcon Version 9.0
* Hisense-Fernseher mit VIDAA OS
* Client-Zertifikat und privater Schlüssel. Beides liefert das Modul nicht mit, siehe [1.3 Client-Zertifikat](#13-client-zertifikat). Ältere Fernseher brauchen es meist nicht.

### 1.1 Unterstützte Fernseher
Je nach Alter verlangt der Fernseher eine andere Anmeldung. Das Modul erkennt sie an der Protokollversion und probiert bei einer Ablehnung die übrigen Verfahren durch. Die Protokollversion steht in der Liste der Instanz [HisenseDiscovery](HisenseDiscovery/README.md).

Protokollversion | Client-Zertifikat | Stand
------------ | ------------ | ----------------
ab 3290 | erforderlich | am Gerät geprüft
3000 bis 3289 | je nach Fernseher | nicht am Gerät geprüft
unter 3000 | meist nicht nötig | nicht am Gerät geprüft

Hisense-Fernseher mit Google TV, Android TV, Fire TV oder Roku werden nicht unterstützt.

### 1.2 Einstellungen am Fernseher
* **Netzwerk:** Fernseher und Symcon sind im selben Netzwerk, der Fernseher hat eine feste IP-Adresse.
* **Uhrzeit:** Datum und Uhrzeit werden am Fernseher und auf dem Symcon-Server automatisch gestellt. Weichen sie voneinander ab, lehnt der Fernseher die Anmeldung ab.
* **Wake-on-LAN:** Wake-on-LAN (bei WLAN: Wake-on-WLAN) ist eingeschaltet. Etwa 5 Minuten nach dem Ausschalten verlässt der Fernseher das Netzwerk und lässt sich ohne diese Einstellung nicht mehr einschalten.

### 1.3 Client-Zertifikat
Fernseher ab Protokollversion 3290 nehmen nur Verbindungen an, die sich mit einem Client-Zertifikat ausweisen. Das Modul braucht dafür zwei Dateien im PEM-Format: das Zertifikat und den privaten Schlüssel.

Beide Dateien sind **nicht im Modul enthalten** und werden auch auf Anfrage nicht weitergegeben. Diese Dokumentation beschreibt nicht, wie man an sie kommt: Das muss jeder selbst suchen und auch selbst prüfen, ob die Nutzung erlaubt ist. Bitte keine Zertifikate, Schlüssel oder Download-Links dazu im Forum oder auf GitHub posten.

In der Instanz "HisenseTV" wird die eine Datei als "Client-Zertifikat (PEM)" und die andere als "Privater Schlüssel (PEM)" ausgewählt, danach die Änderungen übernehmen. Symcon speichert den Inhalt in der Instanz, die Dateien werden danach nicht mehr gebraucht.

Die Dateien gelten für alle Fernseher im Haushalt. Der private Schlüssel gehört nicht in fremde Hände.

Bei älteren Fernsehern bleiben beide Felder zunächst leer. Erst wenn keine Verbindung zustande kommt, wird das Zertifikat auch dort eingetragen.

## 2. Funktionsumfang
* Neue und ältere Fernseher, die passende Anmeldung wird automatisch ermittelt
* Fernseher im Netzwerk automatisch finden
* Ein- und Ausschalten, auch per Wake-on-LAN
* Lautstärke und Stummschaltung
* Quellen und Apps auswählen, die Listen kommen vom Fernseher
* Sender über die Nummer oder eine eigene Liste von Lieblingssendern wählen
* Mit einem Befehl einschalten und direkt App, Quelle oder Sender öffnen
* Szenen aus Ziel, Lautstärke und Ausschalttimer
* Apps und Quellen auswählen, die angezeigt werden, und ihre Reihenfolge festlegen
* Ausschalttimer
* Tasten der Fernbedienung senden und Text in Suchfelder eingeben
* Zustand, Quelle, App und Sender anzeigen
* Kachel für die Kachel-Visualisierung mit Status und Bedienung
* Kopplung mit PIN direkt in der Konfiguration der Instanz

Was die einzelnen Instanzen können, steht unter [3. Enthaltene Module](#3-enthaltene-module) und in der README des jeweiligen Moduls.

## 3. Enthaltene Module

* [HisenseDiscovery](HisenseDiscovery/README.md)
  * Sucht Hisense-Fernseher im Netzwerk und legt auf Wunsch die passende Instanz an.
* [HisenseTV](HisenseTV/README.md)
  * Steuert einen Fernseher und zeigt seinen Zustand in Variablen und einer eigenen Kachel.
  * Bietet Lieblingssender, Szenen, Ausschalttimer und Funktionen für Skripte.
  * Nutzt einen eigenen Client Socket, der per Knopfdruck eingerichtet wird.

## 4. Installation
Die Installation erfolgt über den Symcon Module Store.

## 5. Konfiguration in Symcon
1. Den Fernseher vorbereiten, siehe [1.2 Einstellungen am Fernseher](#12-einstellungen-am-fernseher), und einschalten.
2. Client-Zertifikat und privaten Schlüssel bereitlegen, siehe [1.3 Client-Zertifikat](#13-client-zertifikat). Bei älteren Fernsehern entfällt das meist.
3. Eine Instanz "HisenseDiscovery" anlegen, den gefundenen Fernseher auswählen und erstellen. Alternativ von Hand eine Instanz "HisenseTV" anlegen und den Host eintragen.
4. In der Instanz "HisenseTV" beide Dateien auswählen und die Änderungen übernehmen.
5. "Verbindung einrichten" anklicken und bestätigen. Das überträgt die Einstellungen in den Client Socket der Instanz.
6. "Kopplung starten" anklicken und die PIN, die der Fernseher anzeigt, innerhalb von 60 Sekunden eingeben. Danach zeigt die Instanz "Fernseher ist gekoppelt".
7. Optional Lieblingssender und Szenen eintragen und festlegen, welche Apps und Quellen angezeigt werden.
8. Optional die Instanz als Kachel in die Kachel-Visualisierung aufnehmen.

Für jeden weiteren Fernseher wird eine eigene Instanz "HisenseTV" angelegt. Das Zertifikat ist für alle dasselbe.

## 6. Spenden
Dieses Modul ist für die nicht kommerzielle Nutzung kostenlos, Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal](https://img.shields.io/badge/PayPal-Spenden-00457C?logo=paypal&logoColor=white&style=for-the-badge)](https://www.paypal.com/donate?hosted_button_id=EK4JRP87XLSHW) [![Amazon Wunschzettel](https://img.shields.io/badge/Amazon-Wunschzettel-FF9900?logo=amazon&logoColor=white&style=for-the-badge)](https://www.amazon.de/hz/wishlist/ls/3JVWED9SZMDPK?ref_=wl_share)

## 7. Lizenz

[CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/)

Die Anmeldeverfahren stammen aus dem Projekt [pyvidaa](https://github.com/warrenrees/pyvidaa) (MIT-Lizenz, Copyright (c) 2024 Warren Rees).
