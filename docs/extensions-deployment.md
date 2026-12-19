# Extension-Deployment

Extensions unter `extensions.<id>` in `config/config.json` konfigurieren.
Ein Beispiel steht in `config/extensions.deployment.example.json`

| Feld | Bedeutung |
| --- | --- |
| `enabled` | Extension aktivieren |
| `path` | Lokaler Checkout als Alternative zu `deployment` |
| `deployment.repository` | Git-URL mit nichtinteraktivem Zugriff |
| `deployment.branch` | Zu verfolgender Branch |
| `deployment.intervalSeconds` | Prüfintervall in Sekunden, Standard und Minimum 60 |
| `deployment.restartCommand` | Optionale Argumentliste für den Dienstneustart |

- `git fetch && ./sync.sh` prüft Core und Extensions im normalen Intervall
- `git fetch && ./sync.sh --push` prüft Core und Extensions sofort
- `./sync.sh --extensions` prüft nur die Extensions sofort

Updates verwenden den vorhandenen Checkout und können Datenbankmigrationen
auslösen. Lokale Änderungen an versionierten Moduldateien blockieren das Update
