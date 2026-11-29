# BankImport-MC – camt-Bankimport für Dolibarr

> ⚠️ **Beta-Version 1.0.2:** Dieses Modul befindet sich noch im Beta-Status und muss noch intensiv getestet werden. Vor dem produktiven Einsatz bitte eine Datensicherung anlegen und die importierten Buchungen sorgfältig prüfen. Rückmeldungen und Fehlerberichte bitte als [Issue](https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import/issues).

Dolibarr-Modul zum Import von Kontoumsätzen aus **camt-Dateien** (ISO 20022) je Bankkonto. Bereits importierte Buchungen werden erkannt und übersprungen – auch bei **überlappenden Exportzeiträumen**, z. B. aus StarMoney Business.

| | |
|---|---|
| Modulname | BankImport-MC (technisch `bankimportmc`) |
| Modul-ID | 230813 |
| Version | 1.0.2 (Beta) |
| Kategorie | Finanzmodule |
| Menü | Banken / Kasse → Import (camt) |
| Dolibarr | ab 18.0 |
| PHP | ab 7.4 |
| Lizenz | GPL-3.0-or-later |

## Funktionen

- Formate: **camt.053.001.08 (empfohlen)**, camt.053.001.02, camt.052.001.08, camt.052.001.02, ZIP-Container
- Automatische Kontoerkennung über die IBAN, gespeicherte Zuordnungen, manuelle Auswahl immer möglich
- Dublettenerkennung mit Zählabgleich: überlappende Exporte ohne doppelte Buchungen, echte gleiche Buchungen bleiben erhalten
- Vorgemerkte Umsätze werden übersprungen
- Stichtag je Konto und Warnung bei Wechsel der Importquelle
- Saldenprüfung (Datei und Dolibarr)
- Vorschau vor dem Import, „unsichere“ Buchungen und „wahrscheinliche Dubletten“ nur nach Bestätigung
- Ähnlichkeitsprüfung mit IBAN-Vorrang und wortweisem Namensvergleich
- Zuordnung der Zahlungsart über Geschäftsvorfallcodes (GVC)
- Importverlauf, Hilfe im Modul (Menü, Importassistent, Einstellungen)

## Dokumentation

- [Installationsanleitung](docs/INSTALLATION.md)
- [Benutzerhandbuch](docs/HANDBUCH.md)
- [Konzept Version 1.0.1](docs/KONZEPT-1.0.1.md)
- [Konzept Version 1.0.2](docs/KONZEPT-1.0.2.md)
- [Konzept Version 1.1.0 (in Planung: Zuordnung zu Vorgängen)](docs/KONZEPT-1.1.0.md)
- [Konzept Version 1.1.1 (in Planung: Kleinbeträge als Ertrag, optional)](docs/KONZEPT-1.1.1.md)
- [Änderungen](ChangeLog.md)

## Schnellstart

```bash
cd /pfad/zu/dolibarr/htdocs/custom
git clone https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import.git bankimportmc
```

Danach in Dolibarr unter **Einstellungen → Module/Anwendungen → Finanzmodule** „BankImport-MC“ aktivieren. Details in der [Installationsanleitung](docs/INSTALLATION.md).

## Lizenz

Copyright (C) 2026 Christoph Sareng (MisterCBZ)

Dieses Programm ist freie Software: Sie können es unter den Bedingungen der GNU General Public License, wie von der Free Software Foundation veröffentlicht, weitergeben und/oder modifizieren, entweder gemäß Version 3 der Lizenz oder (nach Ihrer Wahl) jeder späteren Version. Die Veröffentlichung erfolgt OHNE JEDE GEWÄHRLEISTUNG. Details in der Datei [LICENSE](LICENSE).
