# Konzept: Dolibarr-Modul BankImport-MC – Version 1.0.2

Stand: 29.11.2026 – Version 1.0.2 (Beta) **umgesetzt**. **Beta-Status: Das Modul muss noch intensiv getestet werden.**

Grundlage ist das Konzept der Version 1.0.1 ([KONZEPT-1.0.1.md](KONZEPT-1.0.1.md)). Hier stehen nur die Änderungen und Erweiterungen gegenüber 1.0.1.

## 1. Verbesserte Ähnlichkeitsprüfung

### Ausgangslage (1.0.1)

Eine laut Dublettenschlüssel neue Buchung wird als **„unsicher“** markiert, wenn es in Dolibarr bereits eine Buchung mit **gleichem Konto, gleichem Buchungsdatum und gleichem Betrag** gibt, die nicht aus den Zeilen der aktuellen Datei stammt. Die Prüfung soll Dubletten aus **anderen Quellen** abfangen: manuell erfasste Buchungen, Buchungen aus anderen Importmodulen oder aus einer früheren anderen Importquelle.

Schwäche: Zwei verschiedene Zahlungen mit gleichem Betrag am selben Tag (z. B. zwei Kunden zahlen je 50 €) erzeugen Fehlalarme.

### Entscheidung: Absender als zusätzliches Merkmal, nicht als Pflichtbedingung

Den Absender (Gegenpartei) zur **Pflichtbedingung** zu machen, würde das Sicherheitsnetz genau dort schwächen, wo es gebraucht wird:

- Manuell erfasste Buchungen haben in Dolibarr meist keinen oder einen frei formulierten Absender.
- Andere Importmodule legen den Namen teils in der Bezeichnung statt im Feld „Auftraggeber/Empfänger“ ab oder gar nicht.
- Unterschiedliche Quellen schreiben denselben Namen unterschiedlich (gekürzt, Großbuchstaben, ersetzte Umlaute, z. B. „PayPal Europe S.a.r.l. et Cie S.C.A“ und „PAYPAL“).
- `llx_bank` speichert keine IBAN der Gegenpartei; ein sicherer Vergleich ist nur bei Buchungen möglich, die über dieses Modul importiert wurden.

Deshalb wird der Absender für eine **abgestufte Bewertung** genutzt.

### Abgestufte Bewertung

Gleiches Konto, gleiches Datum und gleicher Betrag vorausgesetzt. Die **IBAN der Gegenpartei hat Vorrang**: Wo sie auf beiden Seiten vorliegt, entscheidet sie; der Name wird nur verwendet, wo die IBAN auf einer Seite fehlt.

| Vergleich | Ergebnis in der Vorschau | Standard beim Import |
|---|---|---|
| IBAN auf beiden Seiten vorhanden und **gleich** | **wahrscheinlich Dublette** (deutlich hervorgehoben) | nicht importieren |
| IBAN auf beiden Seiten vorhanden und **verschieden** | **keine Dublette** – Hinweis „ähnliche Buchung mit anderer IBAN“ | importieren, wenn Option „verschiedene IBAN als neu behandeln“ aktiv (Standard: an), sonst „unsicher“ |
| IBAN fehlt auf einer Seite, **Name passt** (gleiche Wörter) | **wahrscheinlich Dublette** | nicht importieren |
| IBAN fehlt auf einer Seite, **Name ähnlich** (ein Name enthält alle Wörter des anderen) | **unsicher (ähnlicher Name)** | nicht importieren |
| IBAN fehlt auf einer Seite, **Name fehlt** beim vorhandenen Eintrag | **unsicher** (Absender kann nicht ausgeschlossen werden) | nicht importieren |
| IBAN fehlt auf einer Seite, **Name eindeutig verschieden** | **unsicher (anderer Absender)**, schwächer markiert | nicht importieren, optional als „neu“ behandelbar (Einstellung) |

Alle nicht importierten Fälle können wie bisher in der Vorschau einzeln angehakt und damit importiert werden; umgekehrt kann eine wegen verschiedener IBAN als neu behandelte Buchung abgewählt werden. Der Grund wird beim Status angezeigt.

### Warum die IBAN Vorrang hat, aber nicht allein reicht

- **Verschiedene IBAN** auf beiden Seiten ist die verlässlichste Aussage der ganzen Prüfung: Es handelt sich mit großer Sicherheit um verschiedene Buchungen.
- **Gleiche IBAN** macht eine Dublette wahrscheinlich, beweist sie aber nicht: Bei PayPal, Amazon, Versicherungen oder einem Kunden, der zwei gleich hohe Rechnungen am selben Tag bezahlt, haben verschiedene Buchungen dieselbe IBAN.
- **Die IBAN fehlt oft** – und zwar gerade bei den Buchungen, für die die Ähnlichkeitsprüfung gedacht ist: `llx_bank` speichert keine Gegenpartei-IBAN, sie liegt nur für Buchungen vor, die über dieses Modul importiert wurden. Manuell erfasste oder fremd importierte Buchungen haben keine. Außerdem haben Kartenzahlungen, Bargeld, Gebühren, Zinsen und Sammelbuchungen häufig keine Gegenpartei-IBAN, und manche Exporte lassen sie weg.
- Ohne Namen als Rückfallebene würde die Prüfung deshalb die wichtigsten Fälle gar nicht mehr erkennen.

### Vergleich des Absenders

- **IBAN vor Name:** Stammt die vorhandene Buchung aus diesem Modul, wird die IBAN der Gegenpartei aus `llx_bankimportmc_line` verglichen (normalisiert: ohne Leerzeichen, Großbuchstaben). Liegt die IBAN auf beiden Seiten vor, entscheidet sie allein; der Name wird dann nicht mehr betrachtet.
- **Namen werden wortweise verglichen**, nicht als Zeichenkette. Ein reines „enthalten in“ mit Mindestlänge ist ungeeignet: Ein kurzer Name wie „Mustermann“ wäre in „Mustermann Bau“ **und** in „Mustermann Metall“ enthalten – unabhängig davon, wie lang er ist.
- **Normalisierung für den Namensvergleich:** Großschreibung und Umlaute vereinheitlicht wie beim Dublettenschlüssel, aber **Wortgrenzen bleiben erhalten**. Satzzeichen trennen Wörter.
- **Unwichtige Wörter werden ignoriert:** Rechtsformen und Füllwörter (z. B. GmbH, mbH, AG, KG, Co, UG, OHG, eV, Inh, und, &) sowie Wörter mit weniger als 3 Zeichen. Die Liste ist im Code hinterlegt.
- **Bewertung** (Beispiele mit erfundenen Namen):

| Vergleich der Wörter | Beispiel | Ergebnis |
|---|---|---|
| gleiche Wörter | „Mustermann Bau GmbH“ ↔ „MUSTERMANN BAU“ | Name **passt** → wahrscheinlich Dublette |
| ein Name enthält alle Wörter des anderen, aber nicht umgekehrt | „Mustermann“ ↔ „Mustermann Bau“ | Name **ähnlich** → höchstens **unsicher**, nie „wahrscheinlich Dublette“ |
| beide Namen haben eigene Wörter | „Mustermann Bau“ ↔ „Mustermann Metall“ | Name **verschieden** |
| nach dem Ignorieren bleibt bei einem Namen kein Wort übrig | „GmbH & Co KG“ | wie **Name fehlt** behandeln |

- Verglichen wird mit dem Feld **„Auftraggeber/Empfänger“** der vorhandenen Buchung. Ist es leer, wird die **Bezeichnung** („Name – Verwendungszweck“) verwendet: Dann müssen **alle Wörter des neuen Namens** in der Bezeichnung vorkommen, sonst gilt der Name als verschieden. Beispiel: „Mustermann Metall“ passt nicht zu „Mustermann Bau – RE 123“, weil „metall“ fehlt. Weil die Bezeichnung zusätzliche Wörter aus dem Verwendungszweck enthält, ergibt dieser Vergleich höchstens „Name ähnlich“, nicht „Name passt“.
- Ein gemeinsames Wort allein reicht also nie für „wahrscheinlich Dublette“.
- **„Name eindeutig verschieden“** gilt nur, wenn bei der vorhandenen Buchung ein Name vorhanden ist und die Wörter verschieden sind.

### Neue Einstellung „Ähnlichkeitsprüfung“

Ersetzt die bisherige Checkbox „Ähnliche Buchungen als unsicher markieren“:

| Stufe | Verhalten |
|---|---|
| aus | keine Ähnlichkeitsprüfung |
| **Datum + Betrag (abgestuft)** | wie oben beschrieben – **Standard** |
| Datum + Betrag + Absender (streng) | nur Fälle mit gleicher IBAN bzw. (bei fehlender IBAN) passendem Namen werden markiert; geeignet, wenn ausschließlich mit einer Quelle gearbeitet wird |

Zusätzliche Optionen:

- „Ähnliche Buchungen mit **verschiedener IBAN** als neu behandeln“ (Standard: **an**)
- „Ähnliche Buchungen mit **eindeutig anderem Namen** als neu behandeln“ (Standard: aus, weil Namen je Quelle unterschiedlich geschrieben werden)

Bestehende Installationen: Ist die alte Checkbox aktiv, wird beim Update die Stufe „Datum + Betrag (abgestuft)“ gesetzt, sonst „aus“. Umgesetzt beim (erneuten) Aktivieren des Moduls; bis dahin wird die alte Einstellung gelesen.

### Option: Datumstoleranz (optional, Standard aus)

Bei einem Wechsel der Quelle weichen Buchungs- und Valutadatum gelegentlich um einen Tag ab. Optional kann die Prüfung eine Toleranz von **±1 oder ±2 Tagen** verwenden. Treffer mit abweichendem Datum werden immer höchstens als „unsicher“ markiert, nie als „wahrscheinlich Dublette“.

Nachteil: mehr Fehlalarme. Deshalb nur als Option.

## 2. Handbuch: Hinweis auf doppelte Bankbuchungen

In Dolibarr erzeugt jede erfasste Zahlung zu einer Rechnung selbst eine Bankbuchung. Wer Kontoumsätze mit diesem Modul importiert **und** zusätzlich Zahlungen mit Bankkonto erfasst, hat dieselbe Zahlung zweimal im Konto. Die Ähnlichkeitsprüfung fängt das nur teilweise ab, weil das Zahlungsdatum in Dolibarr oft vom Buchungsdatum der Bank abweicht.

Bis zur Zuordnungsfunktion (geplant für [Version 1.1.0](KONZEPT-1.1.0.md)) wird im Handbuch (Abschnitte 1 und 17) und im Importassistenten (Hinweis beim Upload) ergänzt:

> **Ein Weg je Konto:** Entweder Kontoumsätze mit BankImport-MC importieren **oder** Zahlungen zu Rechnungen mit Bankbuchung erfassen – nicht beides für dieselben Umsätze, sonst entstehen doppelte Bankbuchungen.

## 3. Auswirkungen

- **Dublettenschlüssel:** unverändert, die Schlüsselversion bleibt 1. Bereits importierte Daten bleiben gültig.
- **Datenbank:** keine neuen Tabellen; die Prüfung nutzt `llx_bank` (Absender, Bezeichnung) und `llx_bankimportmc_line` (IBAN). Für den neuen Zähler im Importverlauf kommt die Spalte `nb_probable` in `llx_bankimportmc_file` hinzu (beim Aktivieren ergänzt).
- **Vorschau:** neuer Status „wahrscheinlich Dublette“, Grund jeweils am Status sichtbar, Zähler entsprechend erweitert. Fälle „wahrscheinlich Dublette“ werden **nicht eingeklappt**, sondern wie alle anderen Buchungen vollständig angezeigt, damit sie geprüft werden können (entschieden 29.11.2026).
- **Importverlauf:** zusätzlicher Zähler für „wahrscheinlich Dublette“.
- **Handbuch:** Abschnitte 6 (Status), 9 (Quellwechsel) und 13 (Einstellungen) anpassen, Hinweis aus Abschnitt 2 ergänzen.
- **Tests:** Fälle für gleiche/verschiedene IBAN, fehlende IBAN auf einer Seite, gleiche/ähnliche/verschiedene/leere Namen, Namen nur aus Rechtsformen, Vergleich mit der Bezeichnung, beide Optionen und Datumstoleranz ergänzen.

## 4. Offene Fragen

- Keine. (Entschieden 29.11.2026: Mindestlänge beim Namensvergleich ersetzt durch wortweisen Vergleich.)
