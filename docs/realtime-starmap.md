# Starmap Realtime

PHP erzeugt Zugriffstokens, speichert Sensor-Coverage in Redis und veröffentlicht
Bewegungen. Ein separater Node-Prozess liefert die Ereignisse per WebSocket aus

## Konfiguration

Einstellungen unter `realtime` in `config/config.json`:

| Feld | Bedeutung |
| --- | --- |
| `host`, `port` | Bind-Adresse des Node-Dienstes |
| `path` | WebSocket-Endpunkt |
| `webSocketUrl` | Vom Browser erreichbare WebSocket-URL |
| `secret` | Eigener Signaturschlüssel der Sternenkarte je Spielinstanz |
| `redisNamespace` | Präfix für Bewegungsstream und Coverage; Standard `stu` |
| `coverageReloadMs` | Coverage-Aktualisierung; Standard 60000 ms |

Redis-Verbindung über `cache.redis_socket` beziehungsweise
`cache.redis_host` und `cache.redis_port`. PHP und Node müssen dieselbe
Redis-Instanz und denselben Namespace verwenden

## Betrieb

Start über `npm run realtime:starmap`; Prozessüberwachung separat.
Ein Reverse-Proxy muss WebSocket-Upgrades unterstützen, unter HTTPS ist WSS nötig

PHP und Node benötigen für dieselbe Instanz denselben zufälligen Signaturschlüssel
mit mindestens 32 Zeichen. Für jede Instanz einen eigenen Wert erzeugen, etwa mit
`openssl rand -hex 32`, und unter `realtime.secret` in der privaten Konfiguration
eintragen. Die Pfade der vorhandenen Kartenbilder bleiben dabei unverändert

`STU_REALTIME_SECRET` hat in beiden Prozessen Vorrang vor `realtime.secret`.
Nur wenn beide fehlen, gilt der bisherige Wert aus `game.map.encryptionKey`.
Ein ausdrücklich gesetzter leerer oder ungültiger Schlüssel führt zu einem Fehler

Node liest `STU_CONFIG_PATH` oder `config/config.json`, ersatzweise
`config/config.dist.json`. PHP verwendet seine zusammengeführten
Konfigurationsdateien. Beide Dienste müssen denselben wirksamen Schlüssel erhalten.
Ohne gültigen Schlüssel startet der Node-Dienst nicht und PHP stellt keine Tokens aus

Zum Wechsel PHP und Node mit dem neuen Wert neu starten und die Karte neu öffnen.
Alte Tokens sind anschließend ungültig. Getrennte Installationen benötigen
getrennte Namespaces, Signaturschlüssel und bei gemeinsamem Host unterschiedliche
Bind-Adressen beziehungsweise Ports

Nach Änderungen am Namensraum Node neu starten und die Karte neu öffnen.
Die Redis-Daten bleiben erhalten. Den PHP-Cache trennt der eigene Namensraum
`<Datenbank>:cache:`. Beim Leeren des Caches bleiben die Echtzeitdaten erhalten

Optionale Module: [Extension-Deployment](extensions-deployment.md)
