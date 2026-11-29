# Konzept: Dolibarr-Modul BankImport-MC – Version 1.1.0

Stand: 29.11.2026 – **in Planung**, noch nicht umgesetzt. Alle fachlichen Fragen entschieden (siehe Abschnitt 4); offen ist nur die Prüfung des Dolibarr-Quellcodes.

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
- Nach Bestätigung wird die vorhandene Buchung mit der Importzeile verknüpft. Optional kann sie mit dem Kontoauszug abgeglichen werden (siehe Abschnitt 2 F).
- Diese Prüfung baut auf der Ähnlichkeitsprüfung aus 1.0.2 auf, erweitert um das Datumsfenster und den Geschäftspartner.

### D) Skonto, Gebühren, Überzahlungen, Guthaben

**Entschieden (29.11.2026)** für Unterzahlung/Skonto, Gebühren und Sammelzahlungen:

- **Unterzahlung / Skonto:** Zahlung mit dem tatsächlichen Betrag anlegen. Danach bietet das Modul an, die Rechnung mit dem Dolibarr-Abschlussgrund „Skonto“ zu schließen (inkl. Steuerkorrektur). Ohne Bestätigung bleibt die Rechnung teilweise bezahlt.
- **Gebühren im Betrag enthalten** (z. B. PayPal): wie Unterzahlung; die Gebühr optional als sonstige Zahlung, falls sie in der Datei getrennt ausgewiesen ist.
- **Sammelzahlung:** Verteilung auf mehrere Rechnungen, Details in Abschnitt 2 E.
- **Überzahlung – entschieden (29.11.2026):**
  Hintergrund: Dolibarr kann einen bei einer Rechnung zu viel erhaltenen Betrag in ein **Guthaben** (absoluten Rabatt) des Geschäftspartners umwandeln, das bei künftigen Rechnungen verrechnet wird, oder es wird eine **Gutschrift** erstellt. Aus einem Guthaben lässt sich in Dolibarr keine Rückzahlung direkt auslösen; soll Geld zurückgezahlt werden, ist die Gutschrift mit Erstattung der sauberere Weg.

  Umsetzung in 1.1.0: Die Entscheidung fällt **je Überzahlung direkt bei der Zuordnung** (Mapping). Die Zahlung wird mit dem vollen Betrag angelegt; übersteigt er den offenen Betrag, erscheint eine Auswahl:

  | Auswahl | Wirkung |
  |---|---|
  | **Guthaben** | Überschuss wird beim Geschäftspartner als verfügbares Guthaben angelegt |
  | **Gutschrift** | für den Überschuss wird eine Gutschrift angelegt (später erstatten oder verrechnen) |
  | **Überzahlung belassen** | Rechnung gilt als bezahlt, der Überschuss bleibt ohne weiteres Dokument stehen (Konto des Geschäftspartners in der Buchhaltung bleibt um den Betrag nicht ausgeglichen) |
  | **Später entscheiden** | nur die Zahlung wird angelegt; Guthaben/Gutschrift danach in der Rechnung in Dolibarr |

  Einstellungen:
  - **Schwellenwert für Kleinbeträge** (z. B. 1,00 €): Überzahlungen bis zu diesem Betrag werden mit „Überzahlung belassen“ vorbelegt.
  - **Vorbelegung für größere Überzahlungen** (Standard: Guthaben).
  - Die Vorbelegung kann je Fall geändert werden.

  Das Buchen von Cent-Differenzen als Ertrag („Weg 2“) folgt optional in [Version 1.1.1](KONZEPT-1.1.1.md).

  Hinweis: Wie Kleinbeträge steuerlich und buchhalterisch zu behandeln sind (als Ertrag ausbuchen oder als Verbindlichkeit stehen lassen), sollte mit dem Steuerberater geklärt werden; das Modul unterstützt beide Wege.

  Im Quellcode zu prüfen: ob eine Zahlung über dem offenen Betrag ohne Weiteres angelegt werden kann und wie Dolibarr die Rechnung dann einstuft; welche Funktionen Guthaben bzw. Gutschrift aus dem Überschuss erzeugen.

### E) Sammelzahlungen (mehrere Rechnungen in einer Überweisung)

**Entschieden (29.11.2026).** Begleicht ein Kunde mehrere Rechnungen mit einer Überweisung, legt das Modul **eine** Dolibarr-Zahlung über mehrere Rechnungen an. Dolibarr unterstützt das: Eine Zahlung kann mehrere Rechnungen desselben Geschäftspartners abdecken, mit einem Betrag je Rechnung. Daraus entsteht genau eine Bankbuchung – passend zum Modell „ein Kontoumsatz, eine Bankbuchung“.

**Rechnungen erkennen**

- **Rechnungsnummern im Verwendungszweck:** Alle Rechnungsnummern im Text werden gesucht (z. B. „RE 2026-0815, 0816 und 0820“). Ergibt die Summe ihrer offenen Beträge den Überweisungsbetrag, ist das ein sehr starker Vorschlag. Dafür gibt es ein einstellbares Muster für das eigene Nummernformat, auch für verkürzte Schreibweisen wie „0815/0816“.
- **Keine Nummern, aber Kunde erkannt** (über IBAN oder Name): Das Modul sucht unter den offenen Rechnungen dieses Kunden Kombinationen, deren Summe genau dem Betrag entspricht. Begrenzung zunächst auf höchstens **5 Rechnungen je Kombination** und wenige Vorschläge. Gibt es mehrere passende Kombinationen, werden alle gezeigt und keine vorausgewählt.

**Betrag verteilen**

| Fall | Behandlung |
|---|---|
| Betrag = Summe der gewählten Rechnungen | jede Rechnung voll bezahlt |
| Betrag **kleiner** | Vorbelegung: älteste Fälligkeit zuerst, letzte Rechnung teilweise; Beträge je Rechnung änderbar, „mit Skonto schließen“ je Rechnung möglich |
| Betrag **größer** | Überzahlungsregel aus Abschnitt 2 D: Guthaben, Gutschrift, belassen oder später |
| Kunde hat eine **Gutschrift abgezogen** | offenes Guthaben bzw. Gutschrift in die Verteilung einbeziehen; Dolibarr verrechnet sie vorher mit der Rechnung |

In der Vorschau: Liste der Rechnungen mit Haken und Betragsfeld, laufende Summe und Differenz zum Überweisungsbetrag. Importiert wird erst, wenn die Differenz 0 ist oder über Skonto bzw. die Überzahlungsregel geklärt wurde.

**Vorauswahl:** Eine Sammelzahlung wird nur vorausgewählt, wenn **alle** Rechnungsnummern im Verwendungszweck gefunden wurden **und** die Summe genau stimmt – und nur bei eingeschalteter Einstellung „Eindeutige Vorschläge vorauswählen“. Treffer aus der Kombinationssuche werden nie vorausgewählt. Bestätigt wird immer über den Knopf.

**Nicht in 1.1.0** (verschoben nach [1.1.1](KONZEPT-1.1.1.md), weil mehrere Bankbuchungen je Kontoumsatz nötig sind):

- Rechnungen **verschiedener Geschäftspartner** in einer Überweisung – in 1.1.0 nur ein Hinweis, manuell klären.
- **Sammelbuchung der Bank** bei der Einstellung „eine Buchung“ (mehrere Zahler hinter einem Umsatz). Mit „in Einzelposten aufteilen“ wird schon in 1.1.0 jeder Posten einzeln zugeordnet.

**Fremdwährung** (Rechnung und Konto in verschiedenen Währungen): in 1.1.0 nicht vorgesehen; bei der Quellcode-Prüfung klären.

### F) Abgleich mit dem Kontoauszug

**Entschieden (29.11.2026):** Der Abgleich erfolgt **manuell** in Dolibarr. Option „Nach dem Import als abgeglichen markieren“ in den Einstellungen, **Standard: aus**. Begründung: Exporte aus Banking-Software sind keine offiziellen Kontoauszüge, ihre Auszugsnummern sind oft nicht aussagekräftig. Sinnvoll ist die Option bei camt.053 direkt von der Bank mit echter Auszugsnummer.

## 3. Auswirkungen

- Berührt mehrere Dolibarr-Module (Rechnungen, Lieferantenrechnungen, Zahlungen, Geschäftspartner) – deutlich größerer Umfang als 1.0.2, deshalb eigene Version.
- Neue Rechte, z. B. „Kontoumsätze Vorgängen zuordnen“; zusätzlich gelten die Dolibarr-Rechte für Zahlungen.
- Erweiterung von `llx_bankimportmc_line` um einen Zuordnungsstatus (offen / zugeordnet / ignoriert) und Verweise auf die Vorgänge.
- Neue Seite „Offene Kontoumsätze“ zum nachträglichen Zuordnen.
- Neue Einstellungen: Muster für Rechnungsnummern, „Eindeutige Vorschläge vorauswählen“ (ein/aus), „Nach dem Import als abgeglichen markieren“ (Standard aus), Buchhaltungskonten für sonstige Zahlungen, Schwellenwert für Kleinbeträge und Vorbelegung bei Überzahlungen.
- Handbuch: neuer Abschnitt zur Zuordnung; der Hinweis zum Arbeitsweg „entweder importieren oder Zahlungen erfassen“ aus 1.0.2 wird angepasst.

## 4. Offene Fragen

- Ergebnis der Quellcode-Prüfung zu Weg B (Abschnitt 2 A), zu Überzahlungen, Guthaben und Gutschriften (Abschnitt 2 D) sowie zu Zahlungen über mehrere Rechnungen und Fremdwährung (Abschnitt 2 E).
- Grenze der Kombinationssuche (zunächst 5 Rechnungen) in der Beta-Phase überprüfen.

### Entschieden am 29.11.2026

- Umfang 1.1.0: Kunden-, Lieferantenrechnungen und sonstige Zahlungen (Abschnitt 1).
- Nachträgliche Zuordnung: Weg B „Buchung ersetzen“, sofern der Quellcode nichts Gravierendes dagegen zeigt (Abschnitt 2 A).
- Vorauswahl eindeutiger Vorschläge: per Einstellung ein-/ausschaltbar, in der Beta testen, ggf. später entfernen (Abschnitt 2 B).
- Abgleich mit dem Kontoauszug: manuell, Option „als abgeglichen markieren“ standardmäßig aus (Abschnitt 2 F).
- Unterzahlung/Skonto: Zahlung mit tatsächlichem Betrag, danach optional „mit Skonto schließen“; Gebühren im Betrag wie Unterzahlung, optional als sonstige Zahlung (Abschnitt 2 D).
- Sammelzahlungen: eine Zahlung über mehrere Rechnungen desselben Geschäftspartners, Erkennung über Rechnungsnummern bzw. Kombinationssuche (bis 5 Rechnungen), Verteilung mit Differenzanzeige, Vorauswahl nur bei eindeutigem Treffer; verschiedene Geschäftspartner und Bank-Sammelbuchungen „als eine Buchung“ nach 1.1.1 (Abschnitt 2 E).
- Überzahlungen: Auswahl je Fall bei der Zuordnung (Guthaben / Gutschrift / belassen / später), Vorbelegung und Schwellenwert für Kleinbeträge in den Einstellungen (Abschnitt 2 D). Buchen von Cent-Differenzen als Ertrag optional in 1.1.1.
