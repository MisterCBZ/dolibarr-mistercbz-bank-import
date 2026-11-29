# Konzept: Dolibarr-Modul BankImport-MC – Version 1.1.1

Stand: 29.11.2026 – **in Planung**, noch nicht umgesetzt.

Grundlage ist das Konzept [1.1.0](KONZEPT-1.1.0.md) (Zuordnung von Kontoumsätzen zu Vorgängen). Hier stehen nur die Erweiterungen.

## 1. Kleinbeträge bei Überzahlungen als Ertrag buchen („Weg 2“)

### Ausgangslage (1.1.0)

Überzahlungen bis zum Schwellenwert werden mit „Überzahlung belassen“ vorbelegt: Die Rechnung gilt als bezahlt, der Überschuss bleibt ohne weiteres Dokument stehen. Das Konto des Geschäftspartners in der Buchhaltung ist dadurch um wenige Cent nicht ausgeglichen.

### Erweiterung

Neue Auswahl bei der Zuordnung: **„Differenz als Ertrag buchen“**.

- Die Zahlung zur Rechnung wird nur über den **offenen Betrag** angelegt.
- Die Differenz wird als **sonstige Zahlung** auf ein einstellbares **Ertragskonto** (bzw. bei Unterzahlungen ggf. Aufwandskonto) gebucht.
- Aus **einem** Kontoumsatz entstehen damit **zwei** Bankbuchungen, deren Summe dem Kontoumsatz entspricht.

### Nur optional

- Einstellung „Kleinbeträge als Ertrag buchen“, **Standard: aus**. Nur wenn eingeschaltet, erscheint die Auswahl.
- Wenn eingeschaltet, kann sie für Überzahlungen bis zum Schwellenwert als Vorbelegung gewählt werden (statt „Überzahlung belassen“).
- Einstellung für das Buchhaltungskonto der Differenz.

Hinweis: Ob Kleinbeträge als Ertrag ausgebucht werden dürfen, sollte mit dem Steuerberater geklärt werden.

## 2. Auswirkungen

- **Datenmodell:** Bisher ist jede Importzeile mit genau einer Bankbuchung verknüpft (`llx_bankimportmc_line.fk_bank`). Für Weg 2 wird eine Verknüpfung **einer Importzeile mit mehreren Bankbuchungen** nötig (z. B. neue Tabelle `llx_bankimportmc_line_bank` oder Haupt-/Nebenbuchung).
- **Dublettenerkennung:** Der Zählabgleich zählt weiterhin **Importzeilen**, nicht Bankbuchungen. Eine Importzeile gilt als vorhanden, solange **mindestens eine** ihrer Bankbuchungen existiert. Das muss mit Tests abgesichert werden.
- **Ähnlichkeitsprüfung:** Die Teilbuchungen dürfen nicht als „ähnliche Buchungen“ anderer Umsätze erscheinen; sie werden über die Verknüpfung ausgeschlossen.
- **Saldenprüfung:** Die Summe der Teilbuchungen muss dem Kontoumsatz entsprechen.
- **Ersetzen von Buchungen** (Weg B aus 1.1.0): Beim Ersetzen müssen alle Teilbuchungen berücksichtigt werden.
- **Handbuch:** Abschnitt zur Überzahlung ergänzen.

## 3. Offene Fragen

- Soll dieselbe Funktion auch für **Unterzahlungen** (Cent-Differenzen zu Lasten) angeboten werden, als Alternative zu „mit Skonto schließen“?
- Eigenes Konto für Erträge und Aufwendungen aus Differenzen oder ein gemeinsames?
