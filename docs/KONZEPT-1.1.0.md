# Konzept: Dolibarr-Modul BankImport-MC – Version 1.1.0

Stand: 29.11.2026 – **Idee / in Planung**, noch nicht umgesetzt.

Grundlage sind die Konzepte [1.0.1](KONZEPT-1.0.1.md) und [1.0.2](KONZEPT-1.0.2.md). Hier stehen nur die Erweiterungen.

## 1. Ziel: Bankbuchungen Vorgängen zuordnen

Bis Version 1.0.2 legt das Modul nur Bankbuchungen an. Eine Zuordnung zu Rechnungen, Zahlungen oder anderen Vorgängen gibt es nicht.

Ab 1.1.0 sollen importierte Kontoumsätze Vorgängen in Dolibarr zugeordnet werden können, vor allem:

- Kundenrechnungen (Zahlungseingänge),
- Lieferantenrechnungen (Zahlungsausgänge),
- später ggf. weitere: Gehälter, Sozialabgaben/Steuern, Spesenabrechnungen, Anzahlungen.

### Das Problem doppelter Bankbuchungen

In Dolibarr erzeugt **jede erfasste Zahlung** zu einer Rechnung **selbst eine Bankbuchung**. Würde das Modul zuerst eine Bankbuchung importieren und danach eine Zahlung erfasst, stünde derselbe Betrag zweimal im Konto. Die Zuordnung muss deshalb so gebaut sein, dass je Kontoumsatz **genau eine** Bankbuchung existiert.

## 2. Funktionen

### A) Zahlung aus dem Kontoumsatz erstellen

- Zu einer Gutschrift wird eine offene Kundenrechnung gewählt, zu einer Belastung eine offene Lieferantenrechnung (auch mehrere Rechnungen bzw. Teilbeträge).
- Das Modul legt **die Zahlung** in Dolibarr an. Die Bankbuchung entsteht dabei über die Zahlung; das Modul legt für diesen Umsatz **keine** eigene Bankbuchung an.
- Die Importzeile wird mit der entstandenen Bankbuchung verknüpft (`fk_bank`), damit die Dublettenerkennung bei späteren, überlappenden Exporten weiter funktioniert.
- Möglich in der Vorschau vor dem Import und nachträglich für bereits importierte, noch nicht zugeordnete Umsätze.

Offen: Wie wird eine bereits importierte Bankbuchung nachträglich einer Zahlung zugeordnet, ohne eine zweite Bankbuchung zu erzeugen (Zahlung anlegen und bestehende Buchung ersetzen bzw. verknüpfen)? Muss anhand der Dolibarr-Klassen für Zahlungen geprüft werden.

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
- Abweichungen (Skonto, Gebühren, Überzahlung) werden angezeigt; wie sie verbucht werden, ist offen.

### C) Bereits erfasste Zahlungen erkennen

- Wurde eine Zahlung schon manuell in Dolibarr erfasst, gibt es bereits eine Bankbuchung.
- Das Modul legt dann **keine** neue Bankbuchung an, sondern erkennt die vorhandene: gleicher Betrag, gleicher Geschäftspartner (IBAN/Name), Datum in einem Fenster von einigen Tagen, da das Zahlungsdatum in Dolibarr oft vom Buchungsdatum der Bank abweicht.
- Nach Bestätigung wird die vorhandene Buchung mit der Importzeile verknüpft. Optional kann sie mit dem Kontoauszug abgeglichen werden.
- Diese Prüfung baut auf der Ähnlichkeitsprüfung aus 1.0.2 auf, erweitert um das Datumsfenster und den Geschäftspartner.

## 3. Auswirkungen

- Berührt mehrere Dolibarr-Module (Rechnungen, Lieferantenrechnungen, Zahlungen, Geschäftspartner) – deutlich größerer Umfang als 1.0.2, deshalb eigene Version.
- Neue Rechte, z. B. „Kontoumsätze Vorgängen zuordnen“; zusätzlich gelten die Dolibarr-Rechte für Zahlungen.
- Erweiterung von `llx_bankimportmc_line` um einen Zuordnungsstatus (offen / zugeordnet / ignoriert) und Verweise auf die Vorgänge.
- Neue Seite „Offene Kontoumsätze“ zum nachträglichen Zuordnen.
- Handbuch: neuer Abschnitt zur Zuordnung; der Hinweis zum Arbeitsweg „entweder importieren oder Zahlungen erfassen“ aus 1.0.2 wird angepasst.

## 4. Offene Fragen

- Welche Vorgangsarten zuerst (nur Kunden- und Lieferantenrechnungen)?
- Umgang mit Skonto, Bankgebühren und Überzahlungen.
- Nachträgliche Zuordnung bereits importierter Buchungen ohne doppelte Bankbuchung (siehe 2 A).
- Sollen Vorschläge mit sehr hoher Bewertung vorausgewählt sein (bestätigt wird trotzdem)?
- Abgleich mit dem Kontoauszug (Dolibarr-„Abgleich“) automatisch oder manuell?
