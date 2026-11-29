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
- **Keine Nummern, aber Kunde erkannt** (über IBAN oder Name): Das Modul sucht unter den offenen Rechnungen dieses Kunden Kombinationen, deren Summe genau dem Betrag entspricht. Gibt es mehrere passende Kombinationen, werden alle gezeigt und keine vorausgewählt.

**Grenzen der Kombinationssuche – entschieden (29.11.2026)**

- Einstellung **„Max. Rechnungen je Kombination“**: Standard **5**, einstellbar von **1 bis 10**.
- Schutzgrenzen, damit auch hohe Werte sicher bleiben:
  - Einstellung **„Max. berücksichtigte offene Rechnungen“**: es werden die ältesten offenen Rechnungen des Geschäftspartners berücksichtigt, Standard **15**, einstellbar bis höchstens **30** (entschieden 29.11.2026);
  - **Zeitlimit** von etwa 1 Sekunde je Kontoumsatz (fest); danach Abbruch mit Hinweis „Suche abgebrochen, bitte Rechnungen manuell wählen“;
  - höchstens **5 Vorschläge** je Kontoumsatz (fest).
- Begründung für die Maxima: Die Zahl der Kombinationen wächst sehr schnell, und mit mehr Rechnungen ergeben öfter zufällig verschiedene Kombinationen denselben Betrag. Größenordnung:

  | Berücksichtigte Rechnungen | bis 5 je Kombination | bis 10 je Kombination |
  |---|---|---|
  | 15 (Standard) | ca. 5.000 | ca. 31.000 |
  | 30 (Maximum) | ca. 174.000 | ca. 53 Mio. |

  Mit den Standardwerten (15 / 5) ist die Suche unkritisch; bei 30 / 10 greift im Zweifel das Zeitlimit.
- **Hinweis in den Einstellungen** direkt beim Feld (Wortlaut-Vorschlag):
  > Werte **über 5** können sich **deutlich auf die Geschwindigkeit** der Vorschau auswirken, besonders bei Geschäftspartnern mit vielen offenen Rechnungen. Höhere Werte finden zwar mehr Kombinationen, liefern aber öfter mehrdeutige Vorschläge. Empfohlen: 5.
- Wird ein Wert über 5 gespeichert, erscheint zusätzlich einmalig eine Warnung beim Speichern.
- Entsprechender Hinweis beim Feld „Max. berücksichtigte offene Rechnungen“: Werte über 15 können die Vorschau verlangsamen, vor allem zusammen mit mehr als 5 Rechnungen je Kombination. Empfohlen: 15.
- Die Erkennung über Rechnungsnummern und die manuelle Zuordnung sind von dieser Grenze nicht betroffen.
- Die Werte der Schutzgrenzen werden in der Beta-Phase anhand echter Daten überprüft.

**Manuelle Zuordnung mehrerer Rechnungen – entschieden (29.11.2026)**

Passen die Vorschläge nicht oder wurde nichts gefunden, werden die Rechnungen manuell zugeordnet:

1. **Geschäftspartner wählen**, falls nicht erkannt: Suche nach Name, Kundennummer oder IBAN. Option „IBAN beim Geschäftspartner speichern“ – die IBAN aus dem Kontoumsatz wird als Bankverbindung des Geschäftspartners hinterlegt, damit er künftig automatisch erkannt wird.
2. **Rechnungen hinzufügen:** Liste aller offenen Rechnungen des Geschäftspartners (Nummer, Datum, Fälligkeit, offener Betrag), filterbar nach Nummer, Betrag und Zeitraum; beliebig viele anhakbar. Zusätzlich direkte Eingabe einer Rechnungsnummer (mit Hinweis, falls die Rechnung nicht offen ist).
3. **Beträge verteilen:** Vorbelegung mit dem offenen Betrag je Rechnung, älteste Fälligkeit zuerst; Betrag je Rechnung änderbar; laufende Summe und Differenz; Differenzen nach denselben Regeln (Skonto je Rechnung, Überzahlungsregel, abgezogene Gutschriften).
4. **Bestätigen:** erst möglich, wenn die Differenz 0 oder geklärt ist; es entsteht eine Zahlung über alle gewählten Rechnungen.

Möglich in der Vorschau vor dem Import und auf der Seite „Offene Kontoumsätze“ (nachträglich, mit Weg B „Buchung ersetzen“). Ein Vorschlag kann als Ausgangspunkt übernommen und um Rechnungen ergänzt oder gekürzt werden. Rechnungen verschiedener Geschäftspartner lassen sich auch manuell erst ab 1.1.1 kombinieren.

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

**Hinweis für das Handbuch (Falle bei manueller Erledigung):** Wird eine importierte Bankbuchung gelöscht und der Vorgang stattdessen von Hand in Dolibarr erfasst (z. B. zwei Zahlungen für zwei Geschäftspartner), gilt der Umsatz beim nächsten überlappenden Export wieder als **neu** – die Dublettenerkennung zählt nur Importzeilen, deren Bankbuchung existiert, und die Ähnlichkeitsprüfung schlägt bei abweichenden Beträgen nicht an. Bis zum Status „manuell erledigt“ ([1.1.1](KONZEPT-1.1.1.md)) solche Umsätze **nicht löschen**, sondern unzugeordnet lassen, oder den nächsten Export erst nach dem Datum dieses Umsatzes beginnen lassen.

### F) Abgleich mit dem Kontoauszug

**Entschieden (29.11.2026):** Der Abgleich erfolgt **manuell** in Dolibarr. Option „Nach dem Import als abgeglichen markieren“ in den Einstellungen, **Standard: aus**. Begründung: Exporte aus Banking-Software sind keine offiziellen Kontoauszüge, ihre Auszugsnummern sind oft nicht aussagekräftig. Sinnvoll ist die Option bei camt.053 direkt von der Bank mit echter Auszugsnummer.

## 3. Einstellungen und Hinweistexte

Neue Einstellungen in 1.1.0 (Einstellungsseite des Moduls, eigener Abschnitt „Zuordnung zu Vorgängen“). Der Hinweistext steht jeweils direkt beim Feld.

| Einstellung | Standard | Bereich | Hinweistext beim Feld |
|---|---|---|---|
| Muster für Rechnungsnummern | Nummernformat der Kundenrechnungen aus Dolibarr | regulärer Ausdruck | Wird im Verwendungszweck gesucht, um Rechnungen zu erkennen. Verkürzte Schreibweisen wie „0815/0816“ werden mit erkannt. |
| Max. Rechnungen je Kombination | 5 | 1–10 | Werte **über 5** können sich **deutlich auf die Geschwindigkeit** der Vorschau auswirken, besonders bei Geschäftspartnern mit vielen offenen Rechnungen. Höhere Werte finden zwar mehr Kombinationen, liefern aber öfter mehrdeutige Vorschläge. Empfohlen: 5. |
| Max. berücksichtigte offene Rechnungen | 15 | 1–30 | Es werden die ältesten offenen Rechnungen des Geschäftspartners berücksichtigt. Werte **über 15** können die Vorschau **verlangsamen**, vor allem zusammen mit mehr als 5 Rechnungen je Kombination. Empfohlen: 15. |
| Eindeutige Vorschläge vorauswählen | aus | ein/aus | Wählt einen Vorschlag nur vor, wenn alle Rechnungsnummern im Verwendungszweck gefunden wurden, die Summe genau stimmt und es nur einen Kandidaten gibt. Bestätigt wird trotzdem immer über den Knopf. Funktion in Erprobung (Beta). |
| Schwellenwert für Kleinbeträge bei Überzahlung | 1,00 € | ab 0,00 € | Überzahlungen bis zu diesem Betrag werden mit „Überzahlung belassen“ vorbelegt. Die steuerliche Behandlung kleiner Beträge bitte mit dem Steuerberater klären. |
| Vorbelegung bei größeren Überzahlungen | Guthaben | Guthaben / Gutschrift / belassen / später | Kann bei jeder Zuordnung geändert werden. |
| Buchhaltungskonten für sonstige Zahlungen | leer | Konten aus dem Kontenplan | Vorschlag für Gebühren, Zinsen und Umbuchungen; kann je Buchung geändert werden. |
| Nach dem Import als abgeglichen markieren | aus | ein/aus | Nur einschalten, wenn die Dateien direkt von der Bank kommen und echte Auszugsnummern enthalten. Exporte aus Banking-Software sind keine offiziellen Kontoauszüge. |

Warnungen beim Speichern:

- „Max. Rechnungen je Kombination“ **über 5** → einmalige Warnung: „Werte über 5 können die Vorschau deutlich verlangsamen. Wirklich speichern?“
- „Max. berücksichtigte offene Rechnungen“ **über 15** → einmalige Warnung: „Werte über 15 können die Vorschau verlangsamen. Wirklich speichern?“
- **Beide** Werte erhöht → eine gemeinsame Warnung mit dem Zusatz: „Zusammen können diese Werte die Vorschau stark verlangsamen; bei sehr vielen Kombinationen bricht die Suche nach etwa 1 Sekunde je Kontoumsatz ab.“

Nicht einstellbar (fest): Zeitlimit der Kombinationssuche (ca. 1 Sekunde je Kontoumsatz) und höchstens 5 Vorschläge je Kontoumsatz. Beide werden im Hilfetext der Einstellungsseite erwähnt.

## 4. Auswirkungen

- Berührt mehrere Dolibarr-Module (Rechnungen, Lieferantenrechnungen, Zahlungen, Geschäftspartner) – deutlich größerer Umfang als 1.0.2, deshalb eigene Version.
- Neue Rechte, z. B. „Kontoumsätze Vorgängen zuordnen“; zusätzlich gelten die Dolibarr-Rechte für Zahlungen.
- Erweiterung von `llx_bankimportmc_line` um einen Zuordnungsstatus (offen / zugeordnet / ignoriert) und Verweise auf die Vorgänge.
- Neue Seite „Offene Kontoumsätze“ zum nachträglichen Zuordnen.
- Neue Einstellungen: Muster für Rechnungsnummern, „Max. Rechnungen je Kombination“ (Standard 5, 1–10), „Max. berücksichtigte offene Rechnungen“ (Standard 15, bis 30), „Eindeutige Vorschläge vorauswählen“ (ein/aus), „Nach dem Import als abgeglichen markieren“ (Standard aus), Buchhaltungskonten für sonstige Zahlungen, Schwellenwert für Kleinbeträge und Vorbelegung bei Überzahlungen.
- Handbuch: neuer Abschnitt zur Zuordnung; der Hinweis zum Arbeitsweg „entweder importieren oder Zahlungen erfassen“ aus 1.0.2 wird angepasst.

## 5. Offene Fragen

- Ergebnis der Quellcode-Prüfung zu Weg B (Abschnitt 2 A), zu Überzahlungen, Guthaben und Gutschriften (Abschnitt 2 D) sowie zu Zahlungen über mehrere Rechnungen und Fremdwährung (Abschnitt 2 E).
- Werte der Schutzgrenzen der Kombinationssuche (Standard 15 Rechnungen, 1 Sekunde, 5 Vorschläge) in der Beta-Phase überprüfen.

### Entschieden am 29.11.2026

- Umfang 1.1.0: Kunden-, Lieferantenrechnungen und sonstige Zahlungen (Abschnitt 1).
- Nachträgliche Zuordnung: Weg B „Buchung ersetzen“, sofern der Quellcode nichts Gravierendes dagegen zeigt (Abschnitt 2 A).
- Vorauswahl eindeutiger Vorschläge: per Einstellung ein-/ausschaltbar, in der Beta testen, ggf. später entfernen (Abschnitt 2 B).
- Abgleich mit dem Kontoauszug: manuell, Option „als abgeglichen markieren“ standardmäßig aus (Abschnitt 2 F).
- Unterzahlung/Skonto: Zahlung mit tatsächlichem Betrag, danach optional „mit Skonto schließen“; Gebühren im Betrag wie Unterzahlung, optional als sonstige Zahlung (Abschnitt 2 D).
- Sammelzahlungen: eine Zahlung über mehrere Rechnungen desselben Geschäftspartners, Erkennung über Rechnungsnummern bzw. Kombinationssuche (bis 5 Rechnungen), Verteilung mit Differenzanzeige, Vorauswahl nur bei eindeutigem Treffer; verschiedene Geschäftspartner und Bank-Sammelbuchungen „als eine Buchung“ nach 1.1.1 (Abschnitt 2 E).
- Kombinationssuche: Standard 5 Rechnungen je Kombination, einstellbar 1–10; berücksichtigte offene Rechnungen Standard 15, einstellbar bis 30; Zeitlimit und Zahl der Vorschläge fest (Abschnitt 2 E).
- Manuelle Zuordnung mehrerer Rechnungen eines Geschäftspartners in Vorschau und „Offene Kontoumsätze“, inkl. „IBAN beim Geschäftspartner speichern“ (Abschnitt 2 E).
- Status „manuell erledigt“ für Importzeilen: nach 1.1.1 verschoben, seltener Anwendungsfall; bis dahin Hinweis im Handbuch (Abschnitt 2 E).
- Überzahlungen: Auswahl je Fall bei der Zuordnung (Guthaben / Gutschrift / belassen / später), Vorbelegung und Schwellenwert für Kleinbeträge in den Einstellungen (Abschnitt 2 D). Buchen von Cent-Differenzen als Ertrag optional in 1.1.1.
