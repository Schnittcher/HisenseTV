# HisenseDiscovery
Sucht Hisense-Fernseher mit VIDAA OS im Netzwerk und legt auf Wunsch die passende Instanz [HisenseTV](../HisenseTV/README.md) an.

## Inhaltsverzeichnis
- [HisenseDiscovery](#hisensediscovery)
  - [Inhaltsverzeichnis](#inhaltsverzeichnis)
  - [1. Konfiguration](#1-konfiguration)
  - [2. Hinweise](#2-hinweise)
  - [3. Spenden](#3-spenden)
  - [4. Lizenz](#4-lizenz)

## 1. Konfiguration
Die Instanz braucht keine Einstellungen. Beim Öffnen startet die Suche, nach einigen Sekunden erscheinen die gefundenen Fernseher in der Liste.

Spalte | Beschreibung
------------ | ----------------
Host | IP-Adresse des Fernsehers
Name | Name, der am Fernseher vergeben ist
MAC-Adresse | Wird in die neue Instanz übernommen und dient zum Einschalten und Wiedererkennen
Protokollversion | Ab 3290 braucht der Fernseher ein [Client-Zertifikat](../README.md#13-client-zertifikat), das nicht im Modul enthalten ist. 0 bedeutet, dass er keine Version meldet.

Die neue Instanz erhält Host und MAC-Adresse. Client-Zertifikat, privater Schlüssel, "Verbindung einrichten" und die Kopplung per PIN folgen [dort](../HisenseTV/README.md#1-konfiguration). Bereits angelegte Fernseher ordnet die Liste ihrer Instanz zu.

## 2. Hinweise
* Gefunden werden nur Fernseher, die eingeschaltet oder erst kurz im Standby sind. Danach verlassen sie das Netzwerk.
* Symcon und Fernseher müssen im selben Netzwerk sein, die UPnP-Suche geht nicht über einen Router hinweg.
* Auch ältere Fernseher lassen sich anlegen. Welche Voraussetzungen gelten, steht in der [README der Bibliothek](../README.md#11-unterstützte-fernseher).
* Hat der Fernseher eine neue IP-Adresse, erkennt die Suche die Instanz an der MAC-Adresse wieder, sofern sie dort eingetragen ist.

## 3. Spenden
Dieses Modul ist für die nicht kommerzielle Nutzung kostenlos, Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal](https://img.shields.io/badge/PayPal-Spenden-00457C?logo=paypal&logoColor=white&style=for-the-badge)](https://www.paypal.com/donate?hosted_button_id=EK4JRP87XLSHW) [![Amazon Wunschzettel](https://img.shields.io/badge/Amazon-Wunschzettel-FF9900?logo=amazon&logoColor=white&style=for-the-badge)](https://www.amazon.de/hz/wishlist/ls/3JVWED9SZMDPK?ref_=wl_share)

## 4. Lizenz

[CC BY-NC-SA 4.0](https://creativecommons.org/licenses/by-nc-sa/4.0/)
