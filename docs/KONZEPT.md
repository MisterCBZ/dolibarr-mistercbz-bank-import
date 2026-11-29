# Konzept: Dolibarr-Modul BankImport-MC

Stand: 29.11.2026 – Überlegungsphase, noch kein Code.

## 1. Ziel und Umfang

### Modulname

- Anzeigename: **BankImport-MC**
- Technischer Name: **`bankimportmc`** (Verzeichnis `htdocs/custom/bankimportmc`, Modulklasse `modBankImportMC`, Präfix für Konstanten, Rechte und Tabellen `BANKIMPORTMC_` bzw. `llx_bankimportmc_`). Dolibarr erwartet für den technischen Namen Kleinbuchstaben und Ziffern ohne Bindestrich; der Bindestrich bleibt dem Anzeigenamen vorbehalten.
- Modul-ID: **230813** (im Dolibarr-Wiki „List of modules id“ reserviert)
- Startversion: **1.0.1**

### Zweck

Dolibarr-Modul zum Import von Banktransaktionen je Bankkonto aus Dateien. Doppelte Buchungen werden erkannt und übersprungen. Hauptanwendungsfall: regelmäßige Exporte aus **StarMoney**, deren Zeiträume sich mit früheren Exporten überschneiden.

Repository: https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import

### Formate (Version 1)

| Format | Status |
|---|---|
| **camt.053.001.08** | **empfohlen** (aktueller DK-Standard, im Modul so ausgewiesen) |
| camt.053.001.02 | unterstützt (ältere Dateien/Quellen) |
| camt.052.001.08 | unterstützt (untertägige Umsätze; nur gebuchte Einträge werden importiert) |
| camt.052.001.02 | optional, geringer Mehraufwand (gleiche Struktur) |
| ZIP-Container mit camt-Dateien | unterstützt (übliche Lieferform der Banken) |

### Nicht in Version 1

- **MT940** – aus dem Projekt entfernt. Offener Punkt: ggf. später als „Kompatibilitätsformat“, da viele Banking-Programme (MoneyMoney, Hibiscus, Profi cash, StarMoney ohne Business) zwar camt abrufen, aber nur MT940/CSV exportieren.
- **MT942** – entfällt (Nachfolger camt.052).
- **OFX** – ggf. später als Kompatibilitätsformat (relevant v. a. für MoneyMoney). Einschränkungen: SGML/XML-Mischformen, FITID oft nicht stabil, kein Status für vorgemerkte Umsätze, kaum SEPA-Felder, Zeitzonen-/Zeichensatzprobleme, nur Endsaldo.

### Hintergrund

- Die Deutsche Kreditwirtschaft hat MT940/MT942 im November 2025 aus dem Regelwerk entfernt; camt.053.001.08 / camt.052.001.08 sind der Standard (DFÜ-Abkommen, Anlage 3).
- camt-Export in StarMoney ist (nach Recherche) nur in **StarMoney Business** verfügbar: automatischer Export „CAMT/XML“ bzw. bei EBICS Speicherung der Originaldateien. StarMoney Basic/Deluxe 14 bietet ihn offenbar nicht mehr an, StarMoney für Mac nur txt/CSV.
- Exporte aus Banking-Software sind keine Bankoriginale – Version, Referenzen und Zeichensatz hängen vom Hersteller ab.

## 2. Datenmodell

### Eigene Tabellen neben `llx_bank`

- **Importdatei**: Konto, Dateiname, Dateihash (SHA-256), Format/Version, erkannte Quelle, Zeitraum, Zeitpunkt, Benutzer, Ergebnis (neu/übersprungen/vorgemerkt/unsicher).
- **Importzeile**: `fk_bank` (Verknüpfung zur erzeugten Bankbuchung), `fk_account`, Format, Bankreferenzen, Partner-IBAN/BIC/Name, vollständiger Verwendungszweck, Dublettenschlüssel inkl. Version der Schlüsselbildung, Rohdaten.
- Eindeutigkeit über (`fk_account`, Schlüssel, laufende Nummer).

Hinweis: Im Dolibarr-Core läuft PR #42993 (offen, Nov. 2026) zu einer Tabelle für Auszugszeilen (`llx_bank_import` → geplant `llx_bank_statement` / `llx_bank_statement_det`), bisher nur Schema, keine Parser/UI. Das eigene Modell sollte sich daran anlehnen, um später umstellen zu können.

### Feldzuordnung camt → Dolibarr

| Zielfeld | camt.052/053 | `llx_bank` |
|---|---|---|
| Konto | `Acct/Id/IBAN` | `fk_account` (über IBAN in `llx_bank_account`) |
| Auszugsnummer | `ElctrncSeqNb` / `LglSeqNb` | `num_releve` |
| Buchungsdatum | `BookgDt/Dt` (bzw. `DtTm`) | `dateo` |
| Valuta | `ValDt/Dt` | `datev` |
| Betrag | `Amt` + `CdtDbtInd` | `amount` (mit Vorzeichen) |
| Status | `Sts` (.02) / `Sts/Cd` (.08): BOOK/PDNG/INFO | nur Importsteuerung |
| Bankreferenz | `AcctSvcrRef` / `NtryRef` | Importzeile |
| End-to-End/Mandat | `Refs/EndToEndId`, `MndtId` | Importzeile / `note` |
| Geschäftsvorfall | `BkTxCd/Prtry/Cd` (DK-GVC), Domain/Family | `fk_type` über einstellbare Zuordnungstabelle |
| Partnername | `RltdPties/Dbtr\|Cdtr/Nm` (.08 auch `Pty/Nm`) | `emetteur` / `label` |
| Partner-IBAN/BIC | `RltdPties/…Acct/Id/IBAN`, `RltdAgts/…/BICFI` (.02: `BIC`) | Importzeile |
| Verwendungszweck | `RmtInf/Ustrd` (mehrfach) | `label` (gekürzt), vollständig in `note` |
| Salden | `Bal` mit OPBD/CLBD/ITBD | Prüfung |

### Weitere Entscheidungen zum Modell

- **Sammelbuchungen** (ein `Ntry` mit mehreren `TxDtls`): als Einstellung – eine Zeile (passend zum Kontoauszug) oder mehrere (passend zur Rechnungszuordnung).
- **GVC → `fk_type`**: einstellbare Tabelle mit sinnvoller Vorbelegung (z. B. 105/107/108 → PRE, 116/166/159 → VIR, 004–006 → CB).

## 3. Kontozuordnung

Das Zielkonto in Dolibarr wird nach Möglichkeit automatisch aus der Importdatei ermittelt. Eine **manuelle Auswahl bzw. Änderung des Kontos ist immer möglich**, auch wenn die automatische Erkennung ein Konto gefunden hat.

### Erkennbarkeit je Format

| Format | Kontokennung in der Datei | Automatisch zuordenbar? | Anmerkung |
|---|---|---|---|
| camt.053.001.08 | `Stmt/Acct/Id/IBAN` | **ja** | Bei Konten ohne IBAN (z. B. Kreditkarte, PayPal) steht `Acct/Id/Othr/Id` – dann nur über gespeicherte Zuordnung. |
| camt.053.001.02 | `Stmt/Acct/Id/IBAN` | **ja** | wie oben |
| camt.052.001.08 | `Rpt/Acct/Id/IBAN` | **ja** | wie oben |
| camt.052.001.02 | `Rpt/Acct/Id/IBAN` | **ja** | wie oben |
| ZIP-Container | je enthaltener Datei | **ja** | jede Datei wird einzeln zugeordnet; ein ZIP kann mehrere Konten enthalten |
| MT940 (zurückgestellt) | `:25:` | **teilweise** | mal IBAN, mal BLZ/Kontonummer, bei Software-Exporten teils Platzhalter; aus BLZ/Kontonummer lässt sich die IBAN für deutsche Konten meist berechnen |
| OFX (zurückgestellt) | `BANKACCTFROM/BANKID` + `ACCTID` | **teilweise / unzuverlässig** | je nach Programm IBAN, BLZ/Kontonummer oder interner Wert; bei Kreditkarten (`CCACCTFROM`) oft nur maskierte Kartennummer |

### Ablauf

1. **Automatische Erkennung**: Die Kontokennung aus der Datei wird normalisiert (Leerzeichen entfernen, Großbuchstaben) und mit den IBANs der Bankkonten in Dolibarr verglichen. Genau ein Treffer → Konto wird vorbelegt.
2. **Gespeicherte Zuordnung**: Wurde eine Kontokennung früher bereits manuell einem Konto zugeordnet, wird diese Zuordnung verwendet.
3. **Pflicht zur manuellen Auswahl**, wenn keine zuverlässige Erkennung möglich ist:
   - kein Treffer oder mehrere Treffer,
   - keine IBAN in der Datei (z. B. `Othr/Id`, Platzhalter) ohne gespeicherte Zuordnung,
   - Formate mit unzuverlässiger Kontokennung (MT940, OFX): hier wird ein erkanntes Konto nur **vorgeschlagen** und muss bestätigt werden.
   Die manuelle Zuordnung kann optional gespeichert werden („Kontokennung → Dolibarr-Konto“), damit sie beim nächsten Import automatisch greift.
4. **Manuelle Änderung immer möglich**: In der Vorschau kann das Zielkonto jederzeit geändert werden. Weicht die Auswahl von der erkannten IBAN ab, erscheint ein Warnhinweis.
5. **Mehrere Konten in einer Datei**: Mehrere `Stmt`/`Rpt`-Blöcke werden getrennt zugeordnet und in der Vorschau je Konto angezeigt.
6. **Währungsprüfung**: `Acct/Ccy` wird mit der Währung des Dolibarr-Kontos verglichen; bei Abweichung Warnung statt Import.

### Hinweis für die Anleitung

> Für die automatische Kontoerkennung muss bei den Bankkonten in Dolibarr die IBAN hinterlegt sein. Konten ohne IBAN (z. B. Kreditkarten) werden beim ersten Import manuell ausgewählt; die Zuordnung kann gespeichert werden.

## 4. Dublettenerkennung bei überlappenden Exporten

Anforderung: Exporte mit beliebig überlappenden Zeiträumen müssen importiert werden können; bereits vorhandene Buchungen werden ignoriert.

### Schlüssel je Buchung

1. Bankreferenz, wenn zuverlässig vorhanden (`AcctSvcrRef`, sonst `EndToEndId` ≠ `NOTPROVIDED`).
2. Rückfall: Inhalts-Hash aus Konto, Buchungsdatum, Valuta, Betrag mit Vorzeichen, Partner-IBAN, normalisiertem Verwendungszweck.

Ob StarMoney die Bankreferenzen im Export erhält, ist noch zu prüfen (Beispieldatei). Bis dahin ist der Hash der Hauptweg.

### Zählabgleich für echte Doppelbuchungen

Pro Konto und Schlüssel: Anzahl in der neuen Datei vs. Anzahl bereits importiert. Nur die Differenz wird importiert. So bleiben echte gleiche Buchungen (z. B. zweimal derselbe Betrag beim selben Händler am selben Tag) erhalten, und Überschneidungen erzeugen keine Dubletten.

### Normalisierung vor dem Hashen

- Leerzeichen/Zeilenumbrüche zusammenfassen, Groß-/Kleinschreibung angleichen.
- Umlaute transliterieren (camt v08 ersetzt Umlaute je nach Quelle).
- Nur Datum, keine Uhrzeit/Zeitzone.
- Instabile Felder weglassen (Auszugsnummer, Saldo, Kategorie, softwareinterne IDs).
- Verwendungszweck ggf. kürzen oder weglassen, wenn IBAN + EndToEndId vorhanden.
- Schlüsselbildung **versioniert** speichern, damit Regeländerungen nicht zu Massendubletten führen.

### Vorgemerkte Umsätze

- Importiert werden nur Einträge mit Status **BOOK**. **PDNG** und **INFO** werden übersprungen und in der Vorschau separat ausgewiesen.
- Fehlender Status: bei camt.053 als gebucht behandeln, bei camt.052 überspringen.
- Hinweis StarMoney Business (automatischer Export): Export von Vormerkposten abschalten, da sonst der spätere gebuchte Umsatz ggf. nicht mehr exportiert wird (bekanntes Verhalten der „exportiert“-Markierung).

### Weitere Absicherungen

- **Vorschau vor dem Import**: gefunden / schon vorhanden / neu / vorgemerkt / vor Stichtag / unsicher – erst dann bestätigen.
- **Unsichere Fälle** (gleiches Datum und gleicher Betrag, abweichender Hash): gesondert anzeigen, Standard „überspringen“, manuell übernehmbar.
- **Ähnlichkeitsprüfung gegen ganz `llx_bank`** (auch Buchungen ohne Importschlüssel, z. B. manuell oder fremd importiert) → „möglicherweise schon vorhanden“.
- **Dateihash**: identische Datei erneut hochgeladen → sofortiger Hinweis.
- **Saldenprüfung**: Anfangssaldo + Umsätze = Endsaldo; Anfangssaldo passt zum Stand in Dolibarr → erkennt unvollständige Dateien und Lücken zwischen Exporten.

## 5. Wechsel der Importquelle

Dubletten werden nur innerhalb derselben Quelle zuverlässig erkannt, weil unterschiedliche Quellen dieselbe Buchung mit anderen Referenzen und anderer Textformatierung liefern.

Im Modul:

- **Stichtag je Konto** („Import ab Buchungsdatum“): Buchungen davor werden übersprungen.
- **Warnung bei Quellwechsel**: Das Modul merkt sich je Konto die erkannte Quelle (Format, Absender/Software); bei Wechsel mit Zeitraumüberschneidung deutlicher Hinweis und Vorschlag, den Stichtag zu setzen.
- Wechsel möglichst an ganzen Tagen, idealerweise zum Monats- oder Auszugsende, danach Saldenprüfung.

### Text für die Anleitung

> **Wechsel der Importquelle**
> Doppelte Buchungen werden nur innerhalb derselben Quelle zuverlässig erkannt, etwa bei wiederholten Exporten aus StarMoney. Wechselst du die Quelle – zum Beispiel vom Bank-Export zu einer Banking-Software oder umgekehrt, oder von einem anderen Importmodul bzw. manueller Erfassung zu diesem Modul –, dürfen sich die Zeiträume nicht überschneiden. Setze dazu im Konto den Stichtag „Import ab Buchungsdatum“ auf den Tag nach der letzten Buchung der bisherigen Quelle. Vergleiche nach dem ersten Import den Kontostand in Dolibarr mit dem der Bank.

## 6. Offene Punkte

- Welche StarMoney-Edition wird genutzt (camt-Export nur in Business)?
- Beispieldatei aus StarMoney (anonymisiert) prüfen: camt-Version, vorhandene Referenzen, Datei pro Tag oder pro Export, Status-Angaben, Salden.
- MT940 und OFX später als Kompatibilitätsformate aufnehmen? (Bei OFX vorher testen, ob FITIDs zwischen zwei Exporten stabil bleiben.)
- Entwicklung von Dolibarr-Core-PR #42993 beobachten bzw. dort mitwirken.
- Parser selbst schreiben oder Bibliothek nutzen (z. B. `genkgo/camt`)? Lizenz, Pflegezustand und Abdeckung der DK-Ausprägung von camt.053.001.08 prüfen.
- Vorgabe für Sammelbuchungen (eine oder mehrere Zeilen).

## 7. Quellen

- DFÜ-Abkommen, Anlage 3 – Spezifikation der Datenformate (ebics.de)
- Dolibarr PR #42993: https://github.com/Dolibarr/dolibarr/pull/42993
- StarMoney Hilfe: Automatisierter Export von Umsatzdaten in StarMoney Business
- DATEV: Umstellung Kontoumsätze auf camt.053
