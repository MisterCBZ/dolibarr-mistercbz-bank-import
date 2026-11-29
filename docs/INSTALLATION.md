# Installationsanleitung BankImport-MC

> **Beta-Version:** Dieses Modul befindet sich noch im Beta-Status und muss noch intensiv getestet werden. Lege vor der Installation und vor dem ersten Import eine **vollständige Datensicherung** (Datenbank und Dokumentenverzeichnis) an.

## 1. Voraussetzungen

| | Mindestens |
|---|---|
| Dolibarr | 18.0 |
| PHP | 7.4 (getestet mit 8.3) |
| PHP-Erweiterungen | `dom`/`xml` (Pflicht), `zip` (für ZIP-Container), `mbstring` (empfohlen) |
| Dolibarr-Module | **Banken / Kasse** muss aktiviert sein |

Außerdem muss in der `conf/conf.php` von Dolibarr das Verzeichnis `custom` aktiviert sein (Standard bei neueren Installationen):

```php
$dolibarr_main_url_root_alt = '/custom';
$dolibarr_main_document_root_alt = '/pfad/zu/dolibarr/htdocs/custom';
```

## 2. Installation

Das Modul muss im Verzeichnis **`htdocs/custom/bankimportmc`** liegen. Der Verzeichnisname `bankimportmc` ist zwingend – er weicht vom Namen des GitHub-Repositorys ab.

### Variante A: mit Git (empfohlen für Tests)

```bash
cd /pfad/zu/dolibarr/htdocs/custom
git clone https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import.git bankimportmc
```

Aktualisieren später mit:

```bash
cd /pfad/zu/dolibarr/htdocs/custom/bankimportmc
git pull
```

### Variante B: als ZIP über die Dolibarr-Oberfläche

1. ZIP-Paket erzeugen (im Repository): `./build/makezip.sh` – es entsteht `module_bankimportmc-1.0.2.zip` mit dem Ordner `bankimportmc/`.
   Das von GitHub angebotene „Download ZIP“ ist **nicht** direkt geeignet, weil der Ordner darin `dolibarr-mistercbz-bank-import-main` heißt.
2. In Dolibarr: **Start → Einstellungen → Module/Anwendungen → Reiter „Externes Modul bereitstellen/installieren“**, ZIP-Datei hochladen.

### Variante C: manuell

Dateien des Repositorys in den Ordner `htdocs/custom/bankimportmc/` kopieren, sodass dort z. B. `htdocs/custom/bankimportmc/core/modules/modBankImportMC.class.php` liegt. Der Webserver-Benutzer braucht Leserechte.

## 3. Aktivieren

1. **Start → Einstellungen → Module/Anwendungen**
2. Im Bereich **Finanzmodule** das Modul **BankImport-MC** suchen und aktivieren.
   Beim Aktivieren werden die Tabellen `llx_bankimportmc_file`, `llx_bankimportmc_line`, `llx_bankimportmc_accountmap` und `llx_bankimportmc_accountcfg` angelegt.
3. Über das Zahnrad-Symbol die **Einstellungen** öffnen und prüfen (siehe Handbuch, Abschnitt „Einstellungen“).

## 4. Berechtigungen vergeben

Unter **Benutzer & Gruppen → Benutzer/Gruppe → Berechtigungen → BankImport-MC**:

| Berechtigung | Wirkung |
|---|---|
| Importverlauf und Hilfe ansehen | Menüpunkte „Importverlauf“ und „Hilfe / Handbuch“ |
| Kontoumsätze importieren | Menüpunkt „Neuer Import“, Buchungen anlegen |

Wer importiert, braucht in der Regel auch die Dolibarr-Berechtigungen für Banken (Buchungen anlegen). Die Einstellungsseiten sind nur für Administratoren sichtbar.

## 5. Bankkonten vorbereiten

Damit das Konto beim Import automatisch erkannt wird, muss bei jedem Bankkonto in Dolibarr (**Banken / Kasse → Konto → Bearbeiten**) die **IBAN** eingetragen sein. Konten ohne IBAN (z. B. Kreditkarten, PayPal) werden beim ersten Import einmal manuell ausgewählt; die Zuordnung kann gespeichert werden.

## 6. Erster Test

1. **Banken / Kasse → Import (camt) → Neuer Import**
2. Eine camt-Datei mit wenigen Buchungen hochladen und die Vorschau prüfen.
3. Importieren und das Ergebnis im Bankkonto kontrollieren.
4. Dieselbe Datei erneut hochladen: Alle Buchungen müssen als „bereits vorhanden“ erscheinen.

## 7. Aktualisieren

1. Dateien ersetzen (`git pull` oder neues ZIP).
2. Modul **deaktivieren und wieder aktivieren**, damit eventuelle Datenbankänderungen ausgeführt werden. Daten und Einstellungen bleiben erhalten.

Hinweise zum Update von 1.0.1 auf 1.0.2:

- Beim erneuten Aktivieren wird die Spalte `nb_probable` in `llx_bankimportmc_file` ergänzt.
- Die bisherige Einstellung „Ähnliche Buchungen als unsicher markieren“ wird in die neue Einstellung „Ähnlichkeitsprüfung“ übernommen (an → abgestuft, aus → aus). Bitte die neuen Einstellungen danach kurz prüfen.
- Die Dublettenerkennung ist unverändert; bereits importierte Buchungen werden weiter erkannt.

## 8. Deinstallieren

1. Modul deaktivieren. Die importierten Bankbuchungen bleiben in Dolibarr erhalten, ebenso die Tabellen des Moduls.
2. Ordner `htdocs/custom/bankimportmc` löschen.
3. Optional die Tabellen des Moduls entfernen (nur wenn das Modul nie wieder genutzt werden soll – damit geht die Dublettenerkennung für bereits importierte Buchungen verloren):

```sql
DROP TABLE llx_bankimportmc_line;
DROP TABLE llx_bankimportmc_file;
DROP TABLE llx_bankimportmc_accountmap;
DROP TABLE llx_bankimportmc_accountcfg;
```

(Tabellenpräfix `llx_` ggf. an die eigene Installation anpassen.)

## 9. Tests für Entwickler

Die Parser- und Logiktests laufen ohne Dolibarr:

```bash
php tests/run_tests.php
php tests/run_db_tests.php   # benötigt pdo_sqlite
```
