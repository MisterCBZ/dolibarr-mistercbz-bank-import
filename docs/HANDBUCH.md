# Benutzerhandbuch BankImport-MC

Version 1.0.2 (Beta)

> **Beta-Version:** Dieses Modul befindet sich noch im Beta-Status und muss noch intensiv getestet werden. Lege vor dem produktiven Einsatz eine Datensicherung an und prüfe die importierten Buchungen sorgfältig, z. B. durch einen Saldenvergleich mit der Bank.

## Inhalt

1. Wofür ist das Modul da?
2. Unterstützte Formate
3. Menü und Berechtigungen
4. Ein Import Schritt für Schritt
5. Kontoerkennung
6. Was die Status in der Vorschau bedeuten
7. Überlappende Exporte und Dublettenerkennung
8. Vorgemerkte Umsätze
9. Wechsel der Importquelle
10. Salden prüfen
11. Sammelbuchungen
12. Zahlungsarten und Geschäftsvorfallcodes (GVC)
13. Einstellungen
14. Importverlauf
15. Hinweise zu StarMoney
16. Häufige Fragen und Fehlermeldungen
17. Grenzen der aktuellen Version

---

## 1. Wofür ist das Modul da?

BankImport-MC importiert Kontoumsätze aus **camt-Dateien** als Bankbuchungen in Dolibarr (Menü **Banken / Kasse**). Typischer Anwendungsfall sind regelmäßige Exporte aus einer Banking-Software wie **StarMoney Business**, deren Zeiträume sich mit früheren Exporten **überschneiden**. Bereits importierte Buchungen werden erkannt und übersprungen – nur fehlende Buchungen werden angelegt.

Das Modul legt **nur Bankbuchungen** an. Es erstellt keine Zahlungen zu Rechnungen und gleicht nichts automatisch ab. Der Kontoabgleich erfolgt wie gewohnt in Dolibarr.

> **Wichtig – ein Weg je Konto:** In Dolibarr erzeugt jede erfasste Zahlung zu einer Rechnung **selbst eine Bankbuchung**. Importiere Kontoumsätze mit BankImport-MC **oder** erfasse Zahlungen zu Rechnungen mit Bankbuchung – nicht beides für dieselben Umsätze, sonst entstehen **doppelte Bankbuchungen**. Die Ähnlichkeitsprüfung (Abschnitt 6) fängt das nur teilweise ab, weil das Zahlungsdatum in Dolibarr oft vom Buchungsdatum der Bank abweicht. Eine Zuordnung von Kontoumsätzen zu Rechnungen ist für eine spätere Version geplant.

## 2. Unterstützte Formate

| Format | Inhalt | Status |
|---|---|---|
| **camt.053.001.08** | Tagesauszug (ISO 20022, Version 2019) | **empfohlen** |
| camt.053.001.02 | Tagesauszug (ältere Version) | unterstützt |
| camt.052.001.08 | untertägige Umsätze | unterstützt, nur gebuchte Einträge |
| camt.052.001.02 | untertägige Umsätze (ältere Version) | unterstützt, nur gebuchte Einträge |
| ZIP-Container | mehrere camt-Dateien | unterstützt |

Andere camt-Versionen (z. B. .04 oder .06) werden versuchsweise gelesen und mit dem Hinweis „Version ungetestet“ angezeigt. **Nicht** unterstützt werden camt.054, MT940/MT942, OFX und CSV.

Wenn deine Bank oder Software mehrere Formate anbietet, wähle **camt.053.001.08**.

## 3. Menü und Berechtigungen

Das Modul findest du im Hauptmenü **Banken / Kasse** im linken Menü unter **Import (camt)**:

- **Neuer Import** – der Importassistent
- **Importverlauf** – alle bisherigen Importe mit Ergebnis
- **Hilfe / Handbuch** – dieses Handbuch und die Installationsanleitung

Die Hilfe ist außerdem über den Link **„Hilfe öffnen“** im Importassistenten und auf der Einstellungsseite sowie über den Reiter **„Hilfe“** in den Einstellungen erreichbar.

Berechtigungen (Benutzer & Gruppen → Berechtigungen → BankImport-MC):

- **Importverlauf und Hilfe ansehen**
- **Kontoumsätze importieren**

Die Einstellungen sind nur für Administratoren zugänglich.

## 4. Ein Import Schritt für Schritt

### Schritt 1: Datei hochladen

1. **Banken / Kasse → Import (camt) → Neuer Import**
2. Datei auswählen (`.xml` oder `.zip`).
3. Optional eine **Quelle** eintragen, z. B. „StarMoney Business“. Die Quelle wird je Konto gespeichert und dient der Warnung bei einem Quellwechsel (siehe Abschnitt 9). Verwende für dieselbe Quelle immer dieselbe Bezeichnung.
4. **Hochladen und Vorschau anzeigen** klicken.

Beim Hochladen wird noch nichts gebucht.

### Schritt 2: Vorschau prüfen

Für jeden Kontoauszug in der Datei zeigt die Vorschau:

- Format der Datei (camt.053.001.08 ist mit „empfohlen“ gekennzeichnet)
- **Konto in der Datei** (IBAN oder andere Kennung) und das **Zielkonto in Dolibarr**
- Zeitraum, Stichtag (falls gesetzt) und die **Saldenprüfung**
- die Anzahl der Buchungen je Status und die Liste aller Buchungen

Prüfe insbesondere:

- Ist das **richtige Zielkonto** ausgewählt? Du kannst es jederzeit ändern. Nach einer Änderung **„Aktualisieren“** klicken, damit die Dublettenprüfung für das neue Konto neu berechnet wird.
- Gibt es Buchungen mit **Auswahlfeld**? „Unsichere“ und „wahrscheinliche Dubletten“ werden nur importiert, wenn du sie anhakst; neue Buchungen mit Hinweis auf eine ähnliche Buchung sind angehakt und können abgewählt werden (siehe Abschnitt 6). Nach Änderungen an der Auswahl „Aktualisieren“ klicken, damit die Zähler stimmen.
- Gibt es Warnungen, z. B. zu einem Quellwechsel oder einer Saldenabweichung?

### Schritt 3: Importieren

**Jetzt importieren** klicken. Importiert werden alle Buchungen mit Status „neu“ (außer abgewählten) und alle angehakten „unsicheren“ bzw. „wahrscheinlichen Dubletten“. Tritt ein Fehler auf, wird der **gesamte Import zurückgenommen** – es entsteht kein halber Import.

Danach öffnet sich der Importverlauf mit den importierten Buchungen und Links auf die Bankbuchungen in Dolibarr.

Die hochgeladene Datei wird nach dem Import gelöscht. Nicht importierte Uploads werden nach 24 Stunden automatisch entfernt.

## 5. Kontoerkennung

Das Zielkonto wird möglichst automatisch erkannt. **Eine manuelle Auswahl ist immer möglich.**

| Fall | Verhalten |
|---|---|
| IBAN in der Datei passt zu genau einem Konto in Dolibarr | Konto wird automatisch vorbelegt |
| Für die Kennung gibt es eine gespeicherte Zuordnung | Konto wird über die Zuordnung vorbelegt |
| Keine IBAN in der Datei (z. B. Kreditkarte, PayPal), keine Zuordnung | Konto muss manuell gewählt werden |
| IBAN passt zu keinem oder zu mehreren Konten | Konto muss manuell gewählt werden |

Bei manueller Auswahl kann die Zuordnung mit **„Zuordnung für künftige Importe merken“** gespeichert werden. Gespeicherte Zuordnungen siehst und löschst du unter **Einstellungen → Konten**.

Weicht das gewählte Konto von dem über die IBAN erkannten Konto ab, erscheint eine Warnung. Passt die Währung der Datei nicht zur Währung des Kontos, wird dieser Auszug nicht importiert.

Voraussetzung für die automatische Erkennung: Bei den Bankkonten in Dolibarr ist die **IBAN hinterlegt**.

Eine Datei kann mehrere Kontoauszüge (auch für verschiedene Konten) enthalten. Jeder Auszug wird getrennt zugeordnet.

## 6. Was die Status in der Vorschau bedeuten

| Status | Bedeutung | Wird importiert? |
|---|---|---|
| **neu** | Buchung ist noch nicht vorhanden | ja |
| **neu** mit Hinweis | neu, es gibt aber eine ähnliche Buchung mit **anderer IBAN** (bzw. anderem Namen, falls eingestellt) | ja – kann **abgewählt** werden |
| **bereits vorhanden** | Buchung wurde schon importiert | nein |
| **vorgemerkt** | Status PDNG/INFO in der Datei (noch nicht gebucht) | nein, nie |
| **vor Stichtag** | Buchungsdatum liegt vor dem Stichtag des Kontos | nein |
| **unsicher** | laut Schlüssel neu, es gibt aber Hinweise auf eine mögliche Dublette | nur wenn angehakt |
| **wahrscheinlich Dublette** | laut Schlüssel neu, aber es gibt eine Buchung mit gleichem Datum, Betrag und gleicher IBAN bzw. gleichem Namen | nur wenn angehakt |

Fahre mit der Maus über das Info-Symbol neben dem Status, um den Grund zu sehen. Bei unsicheren Fällen und wahrscheinlichen Dubletten führt der Link **„vorhandene Buchung … ansehen“** direkt zur ähnlichen Buchung in Dolibarr. Prüfe sie, bevor du etwas anhakst. Alle Buchungen werden vollständig angezeigt, auch wahrscheinliche Dubletten.

### Bankreferenz

Eine Buchung wird **unsicher**, wenn bereits eine Buchung mit derselben **Bankreferenz** importiert wurde, der Inhalt aber abweicht.

### Ähnlichkeitsprüfung

Die Ähnlichkeitsprüfung sucht in Dolibarr Buchungen mit **gleichem Konto, gleichem Betrag und gleichem Datum** (optional ± 1–2 Tage), die **nicht** aus den Zeilen der aktuellen Datei stammen – z. B. manuell erfasst, mit einem anderen Modul importiert, aus einer anderen Quelle oder über eine Zahlung zu einer Rechnung entstanden.

Gefundene Buchungen werden so bewertet (Standard-Einstellung „abgestuft“):

| Vergleich mit der vorhandenen Buchung | Ergebnis |
|---|---|
| **IBAN** der Gegenpartei auf beiden Seiten vorhanden und **gleich** | wahrscheinlich Dublette |
| IBAN auf beiden Seiten vorhanden und **verschieden** | neu mit Hinweis (abwählbar) – bzw. unsicher, wenn die Option ausgeschaltet ist |
| IBAN fehlt auf einer Seite, **Name gleich** | wahrscheinlich Dublette |
| IBAN fehlt, **Name ähnlich** | unsicher |
| IBAN fehlt, **kein Name** bei der vorhandenen Buchung | unsicher |
| IBAN fehlt, **Name eindeutig verschieden** | unsicher – bzw. neu mit Hinweis, wenn die Option eingeschaltet ist |
| Treffer nur mit abweichendem Datum (Datumstoleranz) | höchstens unsicher |

Die **IBAN hat Vorrang**: Wo sie auf beiden Seiten vorliegt, entscheidet sie allein. Eine IBAN der Gegenpartei kennt Dolibarr allerdings nur bei Buchungen, die mit diesem Modul importiert wurden; bei manuell erfassten Buchungen wird deshalb der Name verwendet.

**Namen werden wortweise verglichen.** Groß-/Kleinschreibung und Umlaute spielen keine Rolle, Rechtsformen und Füllwörter (GmbH, AG, KG, Co, e.V., und, …) sowie Wörter mit weniger als 3 Zeichen werden ignoriert. Beispiele mit erfundenen Namen:

| Neue Buchung | Vorhandene Buchung | Name |
|---|---|---|
| Mustermann Bau GmbH | MUSTERMANN BAU | gleich |
| Mustermann | Mustermann Bau | ähnlich |
| Mustermann Bau | Mustermann Metall | verschieden |

Ist bei der vorhandenen Buchung kein Auftraggeber/Empfänger eingetragen, wird ihre Bezeichnung verwendet: Kommen dort alle Wörter des neuen Namens vor, gilt der Name als „ähnlich“, sonst als „verschieden“.

Mit der Einstellung **„streng“** werden nur gleiche IBAN bzw. gleiche Namen als wahrscheinliche Dublette markiert; alles andere gilt als neu. Das passt nur, wenn ausschließlich mit einer Quelle gearbeitet wird.

## 7. Überlappende Exporte und Dublettenerkennung

Du kannst Exporte mit **beliebig überlappenden Zeiträumen** importieren. Für jede Buchung bildet das Modul einen Schlüssel aus

- Zielkonto,
- Buchungsdatum und Valutadatum,
- Betrag und Währung,
- IBAN der Gegenpartei,
- Verwendungszweck (normalisiert: ohne Leerzeichen und Satzzeichen, Groß-/Kleinschreibung egal, Umlaute vereinheitlicht).

**Echte gleiche Buchungen** – z. B. zweimal 4,99 € beim selben Anbieter am selben Tag – haben denselben Schlüssel. Deshalb wird **gezählt**: Enthält die Datei eine Buchung dreimal und sind zwei davon schon importiert, wird genau eine neu angelegt. So entstehen bei Überschneidungen keine Dubletten, und echte Mehrfachbuchungen gehen nicht verloren.

Auch innerhalb eines Uploads wird gezählt: Enthält ein ZIP mehrere Dateien mit überlappenden Zeiträumen, wird jede Buchung nur einmal angelegt.

**Gelöschte Bankbuchungen:** Löschst du eine importierte Buchung in Dolibarr, gilt sie beim nächsten Import wieder als „neu“. So lässt sich ein Fehler durch Löschen und erneuten Import korrigieren.

**Wichtig:** Die Dublettenerkennung funktioniert zuverlässig nur **innerhalb derselben Quelle**, weil unterschiedliche Programme dieselbe Buchung unterschiedlich darstellen. Siehe Abschnitt 9.

## 8. Vorgemerkte Umsätze

Vorgemerkte Umsätze (Status PDNG oder INFO) werden **immer übersprungen** und in der Vorschau als „vorgemerkt“ angezeigt. Sie werden importiert, sobald sie in einem späteren Export als **gebucht** erscheinen.

Fehlt der Status in der Datei, gilt bei camt.053 „gebucht“, bei camt.052 wird die Buchung vorsichtshalber übersprungen.

## 9. Wechsel der Importquelle

> **Doppelte Buchungen werden nur innerhalb derselben Quelle zuverlässig erkannt**, etwa bei wiederholten Exporten aus StarMoney. Wechselst du die Quelle – zum Beispiel vom Bank-Export zu einer Banking-Software oder umgekehrt, oder von einem anderen Importmodul bzw. manueller Erfassung zu diesem Modul –, **dürfen sich die Zeiträume nicht überschneiden**. Setze dazu unter **Einstellungen → Konten** den Stichtag **„Import ab Buchungsdatum“** auf den Tag nach der letzten Buchung der bisherigen Quelle. Vergleiche nach dem ersten Import den Kontostand in Dolibarr mit dem der Bank.

Empfehlungen:

- Wechsel möglichst an ganzen Tagen, am besten zum Monats- oder Auszugsende.
- Für dieselbe Quelle immer dieselbe Bezeichnung im Feld „Quelle“ verwenden.
- Das Modul warnt in der Vorschau, wenn sich die Quelle eines Kontos ändert und im Zeitraum der Datei bereits Buchungen vorhanden sind.
- Zusätzlich markiert die Ähnlichkeitsprüfung Buchungen mit gleichem Datum und Betrag als „unsicher“ oder „wahrscheinlich Dublette“ (Abschnitt 6). Sie ersetzt den Stichtag aber nicht. Bei einem Quellwechsel kann die **Datumstoleranz** (Abschnitt 13) helfen, wenn die Quellen das Buchungsdatum um einen Tag unterschiedlich angeben.

## 10. Salden prüfen

Enthält die Datei Salden, zeigt die Vorschau:

- **Salden laut Datei:** Anfangssaldo + gebuchte Umsätze = Endsaldo. „stimmt nicht“ deutet auf eine unvollständige Datei hin.
- **Saldo in Dolibarr vor dem ersten Buchungstag** im Vergleich zum Anfangssaldo der Datei. Eine Abweichung deutet auf eine Lücke zwischen zwei Exporten, auf Dubletten oder auf manuelle Buchungen hin.

Viele Exporte aus Banking-Software enthalten keine Salden – dann entfällt die Prüfung. Vergleiche in diesem Fall den Kontostand in Dolibarr regelmäßig mit der Bank.

## 11. Sammelbuchungen

Eine Sammelbuchung ist eine Buchung auf dem Konto mit mehreren Einzelposten (z. B. ein Lastschrifteinzug über mehrere Kunden). Einstellung unter **Einstellungen → Sammelbuchungen**:

- **als eine Buchung** (Standard): wie auf dem Kontoauszug; die Verwendungszwecke der Einzelposten werden zusammengefasst.
- **in Einzelposten aufteilen:** eine Bankbuchung je Einzelposten, sofern die Datei alle Einzelbeträge enthält und sie sich zum Gesamtbetrag addieren. Sonst bleibt es bei einer Buchung.

> Ändere diese Einstellung nach dem ersten Import nicht mehr, sonst werden bei überlappenden Exporten Dubletten nicht erkannt.

## 12. Zahlungsarten und Geschäftsvorfallcodes (GVC)

Jede Bankbuchung in Dolibarr hat eine Zahlungsart (z. B. VIR = Überweisung, PRE = Lastschrift, CB = Karte, LIQ = Bargeld). Das Modul ermittelt sie in dieser Reihenfolge:

1. über den deutschen **Geschäftsvorfallcode (GVC)** aus der Datei und die Zuordnungstabelle in den Einstellungen (z. B. `105=PRE`),
2. über den ISO-Code der Buchung (Domain/Family, z. B. PMNT/RCDT → VIR),
3. über die **Standard-Zahlungsart** für Gutschriften bzw. Belastungen.

Die Vorbelegung der GVC-Tabelle ist ein Vorschlag – **bitte an die eigene Bank anpassen**. Es sind nur Codes aus dem Dolibarr-Wörterbuch „Zahlungsarten“ erlaubt. Bei Kassenkonten wird immer LIQ verwendet.

Die Buchung erhält in Dolibarr außerdem:

- **Bezeichnung:** Gegenpartei – Verwendungszweck (max. 255 Zeichen)
- **Auftraggeber/Empfänger:** Name der Gegenpartei
- **Buchungs- und Valutadatum** aus der Datei
- optional die **Auszugsnummer** (Einstellung)

Weitere Angaben (IBAN/BIC der Gegenpartei, End-to-End-Referenz, Mandatsreferenz, vollständiger Verwendungszweck, Bankreferenz) speichert das Modul in seiner eigenen Tabelle; sie sind im Importverlauf sichtbar.

## 13. Einstellungen

**Start → Einstellungen → Module/Anwendungen → BankImport-MC → Zahnrad**

Reiter **Einstellungen**:

| Einstellung | Bedeutung | Standard |
|---|---|---|
| Sammelbuchungen | eine Buchung oder Einzelposten (Abschnitt 11) | eine Buchung |
| Standard-Zahlungsart Gutschriften / Belastungen | wenn kein GVC/ISO-Code passt | VIR / VIR |
| Zuordnung GVC → Zahlungsart | eine Zeile je Code, z. B. `166=VIR` | Vorbelegung |
| Verwendungszweck im Dublettenschlüssel | 0 = ganzer Text, Zahl = so viele Zeichen, -1 = nicht verwenden | 0 |
| Ähnlichkeitsprüfung | aus / abgestuft / streng (Abschnitt 6) | abgestuft |
| Ähnliche Buchungen mit verschiedener IBAN als neu behandeln | neu mit Hinweis statt unsicher | an |
| Ähnliche Buchungen mit eindeutig anderem Namen als neu behandeln | neu mit Hinweis statt unsicher (nur ohne IBAN) | aus |
| Datumstoleranz der Ähnlichkeitsprüfung | keine / ± 1 Tag / ± 2 Tage; Treffer mit anderem Datum höchstens „unsicher“ | keine |
| Auszugsnummer aus der Datei übernehmen | ElctrncSeqNb/LglSeqNb als Kontoauszugsnummer | aus |
| Maximale Dateigröße | Upload-Grenze in MB | 20 |

> „Sammelbuchungen“ und „Verwendungszweck im Dublettenschlüssel“ verändern die Dublettenerkennung. Möglichst vor dem ersten Import festlegen und danach nicht mehr ändern.

Wann „Verwendungszweck im Dublettenschlüssel“ anpassen? Wenn deine Software den Verwendungszweck zwischen zwei Exporten unterschiedlich lang ausgibt (z. B. nach einem Update gekürzt), kann eine feste Zeichenzahl (z. B. 27) helfen. Mit -1 werden nur Datum, Betrag und IBAN verglichen – dann werden mehr Buchungen als gleich angesehen.

Reiter **Konten**:

- **Stichtag je Konto** („Import ab Buchungsdatum“) – Abschnitt 9
- letzte Quelle und letzter Import je Konto
- **gespeicherte Kontozuordnungen** – Abschnitt 5

Reiter **Hilfe** und **Über** – dieses Handbuch, Version und Lizenz.

## 14. Importverlauf

**Banken / Kasse → Import (camt) → Importverlauf** zeigt alle Importe mit Datum, Datei, Format, Quelle, Benutzer und den Zählern. Ein Klick auf das Datum zeigt die importierten Buchungen mit Link auf die Bankbuchung. Gelöschte Bankbuchungen sind als „in Dolibarr gelöscht“ markiert.

## 15. Hinweise zu StarMoney

- Ein camt-Export ist nach unserem Kenntnisstand nur in **StarMoney Business** möglich (automatischer Export mit dem Format „CAMT/XML“, bei EBICS auch Speichern der Originaldateien der Bank). StarMoney Basic/Deluxe und StarMoney für Mac bieten derzeit keinen camt-Export.
- Beim **automatischen Export** in StarMoney Business den **Export von vorgemerkten Umsätzen abschalten**. Sonst kann es passieren, dass StarMoney die spätere gebuchte Fassung nicht mehr exportiert, weil die vorgemerkte schon als „exportiert“ markiert ist – die Buchung fehlt dann in Dolibarr.
- Exportiere manuell lieber einen etwas größeren Zeitraum (z. B. die letzten 14 Tage). Überschneidungen sind unproblematisch.
- Verwende im Feld „Quelle“ immer dieselbe Bezeichnung, z. B. „StarMoney Business“.

## 16. Häufige Fragen und Fehlermeldungen

**Es wurden Buchungen doppelt importiert.**
Meist wurde die Quelle gewechselt, eine Einstellung zur Dublettenerkennung geändert oder es wurden zusätzlich Zahlungen zu Rechnungen mit Bankbuchung erfasst (Abschnitt 1). Doppelte Bankbuchungen in Dolibarr löschen, Stichtag setzen (Abschnitt 9) und Salden prüfen.

**Eine Buchung fehlt.**
Prüfe, ob sie in der Datei als „vorgemerkt“ oder „vor Stichtag“ markiert war, und ob sie in einem späteren Export als gebucht enthalten ist.

**„Konto konnte nicht zuverlässig erkannt werden“**
IBAN beim Bankkonto in Dolibarr eintragen oder das Konto manuell wählen und die Zuordnung merken.

**„Die Währung der Datei passt nicht zur Währung des Kontos“**
Falsches Zielkonto gewählt oder Fremdwährungskonto – passendes Konto auswählen.

**„enthält eine DOCTYPE-Deklaration“**
camt-Dateien enthalten nie DOCTYPE-Angaben; die Datei wird aus Sicherheitsgründen abgelehnt.

**„camt.054 wird nicht unterstützt“**
camt.054 enthält nur Einzelposten zu Sammelbuchungen, keine Kontoumsätze. Importiere stattdessen camt.053.

**„Die hochgeladene Datei ist nicht mehr vorhanden“**
Die Vorschau wurde nach dem Import erneut abgeschickt oder der Upload ist älter als 24 Stunden. Datei neu hochladen – bereits importierte Buchungen werden übersprungen.

**„Genau diese Datei wurde bereits importiert“**
Nur ein Hinweis. Ein erneuter Import ist gefahrlos, vorhandene Buchungen werden übersprungen.

## 17. Grenzen der aktuellen Version

- Beta-Version, noch nicht mit Dateien vieler Banken und Programme getestet.
- Kein MT940, MT942, OFX oder CSV (ggf. in späteren Versionen).
- Keine automatische Zuordnung zu Rechnungen oder Zahlungen (geplant für eine spätere Version) – siehe Hinweis „ein Weg je Konto“ in Abschnitt 1.
- Kein „Import rückgängig“-Knopf: Fehlerhafte Buchungen werden in Dolibarr gelöscht; beim nächsten Import gelten sie wieder als neu.
- Die Ähnlichkeitsprüfung erkennt Buchungen aus Zahlungen zu Rechnungen nur, wenn das Datum (im Rahmen der Toleranz) übereinstimmt.

Fehler und Verbesserungsvorschläge bitte als Issue melden: https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import/issues
