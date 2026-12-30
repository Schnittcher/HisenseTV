# Projektregeln

Lies zuerst das zentrale Regelwerk `E:\IP-Symcon\KI\AGENTS.md` und die für die Aufgabe relevanten Dokumente unter `E:\IP-Symcon\KI\standards\`. Es gilt für dieses Repository.

## Projektspezifischer Kontext

- Zweck: Steuert Hisense-Fernseher mit VIDAA OS über deren lokalen MQTT-Broker.
- Relevante Module: `HisenseTV`, `HisenseDiscovery`
- Projektkontext: [`PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md)

## Ergänzungen oder Abweichungen

- Client-Zertifikat, privater Schlüssel, Kennungen und Tokens werden nie versioniert. Der Ordner `.certs/` ist lokal und steht im `.gitignore`.
