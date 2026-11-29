# Konzept: Dolibarr-Modul BankImport-MC – Version 1.1.0

Stand: 29.11.2026 – **in Planung**, noch nicht umgesetzt. Erste Entscheidungen getroffen (siehe Abschnitt 4).

Grundlage sind die Konzepte [1.0.1](KONZEPT-1.0.1.md) und [1.0.2](KONZEPT-1.0.2.md). Hier stehen nur die Erweiterungen.

## 1. Ziel: Bankbuchungen Vorgängen zuordnen

Bis Version 1.0.2 legt das Modul nur Bankbuchungen an. Eine Zuordnung zu Rechnungen, Zahlungen oder anderen Vorgängen gibt es nicht.

Ab 1.1.0 sollen importierte Kontoumsätze Vorgängen in Dolibarr zugeordnet werden können.

**Entschieden (29.11.2026) – Umfang 1.1.0:**

- **Kundenrechnungen** (Zahlungseingänge),
- **Lieferantenrechnungen** (Zahlungsausgänge),
- **Sonstige Zahlungen** (Dolibarr-Funktion „Sonstige Zahlungen“ mit Angabe des Buchhaltungskontos) für Umsätze ohne Beleg, z. B. Kontoführungsgebühren, Zinsen, Umbuchungen.

Für spätere Versionen: Gehälter, Sozialabgaben/Steuern, Spesenabrechnungen, Anzahlungen, SEPA-Lastschrifteinzüge (Lastschriftaufträge in Dolibarr).

### Das Problem doppelter Bankbuchungen

In Dolibarr erzeugt **jede erfasste Zahlung** zu einer Rechnung **selbst eine Bankbuchung**. Würde das Modul zuerst eine Bankbuchung importieren und danach eine Zahlung erfasst, stünde derselbe Betrag zweimal im Konto. Die Zuordnung muss deshalb so gebaut sein, dass je Kontoumsatz **genau eine** Bankbuchung existiert.

## 2. Funktionen

### A) Zahlung aus dem Kontoumsatz erstellen

- Zu einer Gutschrift wird eine offene Kundenrechnung gewählt, zu einer Belastung eine offene Lieferantenrechnung (auch mehrere Rechnungen bzw. Teilbeträge).
- Das Modul legt **die Zahlung** in Dolibarr an. Die Bankbuchung entsteht dabei über die Zahlung; das Modul legt für diesen Umsatz **keine** eigene Bankbuchung an.
- Die Importzeile wird mit der entstandenen Bankbuchung verknüpft (`fk_bank`), damit die Dublettenerkennung bei späteren, überlappenden Exporten weiter funktioniert.
- Möglich in der Vorschau vor dem Import und nachträglich für bereits importierte, noch nicht zugeordnete Umsätze.

#### Nachträgliche Zuordnung bereits importierter Buchungen

**Entschieden (29.11.2026): Weg B „Buchung ersetzen“** – vorausgesetzt, die Prüfung des Dolibarr-Quellcodes ergibt nichts Gravierendes dagegen.

1. Die Zahlung wird über die normalen Dolibarr-Funktionen angelegt; dabei entsteht eine neue Bankbuchung mit Datum, Valuta, Betrag und Konto aus dem Kontoumsatz.
2. Die bisher importierte Bankbuchung wird gelöscht.
3. Die Importzeile (`llx_bankimportmc_line.fk_bank`) wird auf die neue Bankbuchung umgehängt, damit die Dublettenerkennung bei späteren, überlappenden Exporten weiter funktioniert.
4. Alles in einer Datenbanktransaktion; bei einem Fehler wird alles zurückgenommen.
5. **Bereits abgeglichene** Bankbuchungen (Kontoauszug-Abgleich in Dolibarr) werden nicht ersetzt, sondern gesperrt; sie müssen erst manuell entabgeglichen werden.

Begründung: Weg B nutzt nur die normalen Dolibarr-Funktionen und ist damit robuster gegenüber künftigen Dolibarr-Versionen als Weg A (Zahlung ohne Bankbuchung anlegen und direkt in den Verknüpfungstabellen mit der vorhandenen Buchung verbinden). Nachteil: Die Bankbuchung erhält eine neue Nummer.

Vor der Umsetzung im Quellcode zu prüfen: Anlage von Zahlungen inkl. Bankbuchung (Kunden-, Lieferanten-, sonstige Zahlungen), Löschen einer Bankbuchung (Abhängigkeiten, Buchhaltungsexport, bereits in die Buchhaltung übertragene Buchungen), Verhalten bei Fremdwährung.

### B) Vorschläge zur Zuordnung

Das Modul schlägt passende Vorgänge vor und bewertet sie. **Gebucht wird nur nach Bestätigung**, nie automatisch.

Merkmale für die Bewertung:

| Merkmal | Gewicht |
|---|---|
| Rechnungsnummer im Verwendungszweck (z. B. „RE-2026-0815“) | hoch |
| End-to-End-Referenz bzw. Mandatsreferenz (SEPA-Lastschrift) passt zum Vorgang | hoch |
| Betrag = offener Restbetrag der Rechnung | mittel |
| IBAN der Gegenpartei = Bankverbindung des Geschäftspartners | mittel |
| Name der Gegenpartei passt zum Geschäftspartner (wortweiser Vergleich wie in 1.0.2) | niedrig |
| Datum plausibel (nach Rechnungsdatum, nahe Fälligkeit) | niedrig |

- Vorschläge werden sortiert angezeigt, mit den Gründen.
- Mehrere Rechnungen in einem Umsatz (Sammelzahlung) und Teilzahlungen sollen möglich sein.
- Abweichungen (Skonto, Gebühren, Überzahlung) werden angezeigt, Behandlung siehe Abschnitt 2 D.

**Vorauswahl – entschieden (29.11.2026):** Einstellung „Eindeutige Vorschläge vorauswählen“, **ein- und ausschaltbar**. Eindeutig heißt: Rechnungsnummer im Verwendungszweck **und** Betrag gleich offenem Betrag **und** nur ein Kandidat. Bestätigt wird trotzdem immer über den Knopf. Die Funktion wird in der Beta-Phase getestet; bei zu vielen Problemen wird später entschieden, sie wieder ganz zu entfernen.

### C) Bereits erfasste Zahlungen erkennen

- Wurde eine Zahlung schon manuell in Dolibarr erfasst, gibt es bereits eine Bankbuchung.
- Das Modul legt dann **keine** neue Bankbuchung an, sondern erkennt die vorhandene: gleicher Betrag, gleicher Geschäftspartner (IBAN/Name), Datum in einem Fenster von einigen Tagen, da das Zahlungsdatum in Dolibarr oft vom Buchungsdatum der Bank abweicht.
- Nach Bestätigung wird die vorhandene Buchung mit der Importzeile verknüpft. Optional kann sie mit dem Kontoauszug abgeglichen werden (siehe Abschnitt 2 E).
- Diese Prüfung baut auf der Ähnlichkeitsprüfung aus 1.0.2 auf, erweitert um das Datumsfenster und den Geschäftspartner.

### D) Skonto, Gebühren, Überzahlungen, Guthaben

Vorschlag (noch nicht entschieden):

- **Unterzahlung / Skonto:** Zahlung mit dem tatsächlichen Betrag anlegen. Danach bietet das Modul an, die Rechnung mit dem Dolibarr-Abschlussgrund „Skonto“ zu schließen (inkl. Steuerkorrektur). Ohne Bestätigung bleibt die Rechnung teilweise bezahlt.
- **Gebühren im Betrag enthalten** (z. B. PayPal): wie Unterzahlung; die Gebühr optional als sonstige Zahlung, falls sie in der Datei getrennt ausgewiesen ist.
- **Sammelzahlung:** Verteilung auf mehrere Rechnungen; die Summe muss genau stimmen.
- **Überzahlung:** Dolibarr kann einen bei einer Rechnung zu viel erhaltenen Betrag in ein **Guthaben** (absoluten Rabatt) des Kunden umwandeln, das bei künftigen Rechnungen verrechnet wird – alternativ wird eine Gutschrift erstellt. Für Lieferanten gibt es das Gegenstück (zu viel gezahlt). Einschränkung: Aus einem so entstandenen Guthaben lässt sich in Dolibarr keine Rückzahlung direkt auslösen; soll Geld zurückgezahlt werden, ist der Weg über eine Gutschrift mit Erstattung sauberer.
  Mögliche Umsetzung in 1.1.0: Die Zahlung wird mit dem vollen Betrag angelegt, danach bietet das Modul an, den Überschuss in ein Guthaben umzuwandeln. Alternativ: Überzahlungen in 1.1.0 nur anzeigen und manuell in Dolibarr klären.

### E) Abgleich mit dem Kontoauszug

**Entschieden (29.11.2026):** Der Abgleich erfolgt **manuell** in Dolibarr. Option „Nach dem Import als abgeglichen markieren“ in den Einstellungen, **Standard: aus**. Begründung: Exporte aus Banking-Software sind keine offiziellen Kontoauszüge, ihre Auszugsnummern sind oft nicht aussagekräftig. Sinnvoll ist die Option bei camt.053 direkt von der Bank mit echter Auszugsnummer.

## 3. Auswirkungen

- Berührt mehrere Dolibarr-Module (Rechnungen, Lieferantenrechnungen, Zahlungen, Geschäftspartner) – deutlich größerer Umfang als 1.0.2, deshalb eigene Version.
- Neue Rechte, z. B. „Kontoumsätze Vorgängen zuordnen“; zusätzlich gelten die Dolibarr-Rechte für Zahlungen.
- Erweiterung von `llx_bankimportmc_line` um einen Zuordnungsstatus (offen / zugeordnet / ignoriert) und Verweise auf die Vorgänge.
- Neue Seite „Offene Kontoumsätze“ zum nachträglichen Zuordnen.
- Neue Einstellungen: „Eindeutige Vorschläge vorauswählen“ (ein/aus), „Nach dem Import als abgeglichen markieren“ (Standard aus), Buchhaltungskonten für sonstige Zahlungen.
- Handbuch: neuer Abschnitt zur Zuordnung; der Hinweis zum Arbeitsweg „entweder importieren oder Zahlungen erfassen“ aus 1.0.2 wird angepasst.

## 4. Offene Fragen

- Behandlung von Überzahlungen: Überschuss als Guthaben anbieten oder nur anzeigen (Abschnitt 2 D)? Skonto- und Gebührenregel bestätigen.
- Ergebnis der Quellcode-Prüfung zu Weg B (Abschnitt 2 A).

### Entschieden am 29.11.2026

- Umfang 1.1.0: Kunden-, Lieferantenrechnungen und sonstige Zahlungen (Abschnitt 1).
- Nachträgliche Zuordnung: Weg B „Buchung ersetzen“, sofern der Quellcode nichts Gravierendes dagegen zeigt (Abschnitt 2 A).
- Vorauswahl eindeutiger Vorschläge: per Einstellung ein-/ausschaltbar, in der Beta testen, ggf. später entfernen (Abschnitt 2 B).
- Abgleich mit dem Kontoauszug: manuell, Option „als abgeglichen markieren“ standardmäßig aus (Abschnitt 2 E).
