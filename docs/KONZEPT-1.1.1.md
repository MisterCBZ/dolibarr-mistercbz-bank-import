# Konzept: Dolibarr-Modul BankImport-MC – Version 1.1.1

Stand: 29.11.2026 – **in Planung**, noch nicht umgesetzt.

Grundlage ist das Konzept [1.1.0](KONZEPT-1.1.0.md) (Zuordnung von Kontoumsätzen zu Vorgängen). Hier stehen nur die Erweiterungen: Kleinbeträge als Ertrag (optional), Sammelzahlungen mit mehreren Bankbuchungen je Kontoumsatz und der Status „manuell erledigt“.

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

## 2. Mehrere Bankbuchungen je Kontoumsatz bei Sammelzahlungen

Aus [1.1.0](KONZEPT-1.1.0.md) (Abschnitt 2 E) hierher verschoben, weil beide Fälle dasselbe Datenmodell wie Weg 2 brauchen: **eine Importzeile, mehrere Bankbuchungen**.

### Rechnungen verschiedener Geschäftspartner in einer Überweisung

Beispiel: Eine Muttergesellschaft bezahlt Rechnungen mehrerer Tochtergesellschaften mit einer Überweisung. Eine Dolibarr-Zahlung gehört nach bisherigem Kenntnisstand zu einem Geschäftspartner (im Quellcode zu prüfen).

- Je Geschäftspartner wird eine eigene Zahlung angelegt; jede erzeugt eine Bankbuchung.
- Die Summe der Zahlungen muss genau dem Kontoumsatz entsprechen; Differenzen wie in 1.1.0 (Skonto, Überzahlungsregel).
- Die Auswahl der Rechnungen erfolgt wie bei Sammelzahlungen in 1.1.0, nur ohne Beschränkung auf einen Geschäftspartner; die Kombinationssuche bleibt auf den erkannten Geschäftspartner beschränkt, weitere werden manuell hinzugefügt.

### Sammelbuchung der Bank bei der Einstellung „eine Buchung“

Beispiel: Ein Lastschrifteinzug über viele Kunden steht als ein Umsatz mit mehreren Einzelposten (`TxDtls`) in der camt-Datei.

- Bei „in Einzelposten aufteilen“ wird schon in 1.1.0 jeder Posten einzeln zugeordnet.
- Bei „eine Buchung“ kann in 1.1.1 jeder Einzelposten einer Rechnung bzw. einem Geschäftspartner zugeordnet werden; je Zahlung entsteht eine Bankbuchung, die Importzeile bleibt eine.

### Status „manuell erledigt“ für Importzeilen

Aus 1.1.0 hierher verschoben (seltener Anwendungsfall).

Problem: Wird eine importierte Bankbuchung gelöscht und der Vorgang von Hand in Dolibarr erfasst, gilt der Umsatz beim nächsten überlappenden Export wieder als neu und würde erneut importiert.

- Neuer Status **„manuell erledigt“** für Importzeilen. So markierte Umsätze gelten bei der Dublettenerkennung **immer als vorhanden**, auch ohne eigene Bankbuchung, und werden nie erneut importiert.
- Optional werden die von Hand angelegten Zahlungen bzw. Bankbuchungen als Verweis an der Importzeile vermerkt (nutzt die Verknüpfung „eine Importzeile, mehrere Bankbuchungen“).
- Der Status kann auf der Seite „Offene Kontoumsätze“ gesetzt und wieder aufgehoben werden.

## 3. Auswirkungen

- **Datenmodell:** Bisher ist jede Importzeile mit genau einer Bankbuchung verknüpft (`llx_bankimportmc_line.fk_bank`). Für Weg 2 wird eine Verknüpfung **einer Importzeile mit mehreren Bankbuchungen** nötig (z. B. neue Tabelle `llx_bankimportmc_line_bank` oder Haupt-/Nebenbuchung).
- Gilt für alle Fälle dieses Konzepts (Abschnitte 1 und 2).
- **Dublettenerkennung:** Der Zählabgleich zählt weiterhin **Importzeilen**, nicht Bankbuchungen. Eine Importzeile gilt als vorhanden, solange **mindestens eine** ihrer Bankbuchungen existiert **oder** sie als „manuell erledigt“ markiert ist. Das muss mit Tests abgesichert werden.
- **Ähnlichkeitsprüfung:** Die Teilbuchungen dürfen nicht als „ähnliche Buchungen“ anderer Umsätze erscheinen; sie werden über die Verknüpfung ausgeschlossen.
- **Saldenprüfung:** Die Summe der Teilbuchungen muss dem Kontoumsatz entsprechen.
- **Ersetzen von Buchungen** (Weg B aus 1.1.0): Beim Ersetzen müssen alle Teilbuchungen berücksichtigt werden.
- **Handbuch:** Abschnitt zur Überzahlung ergänzen.

## 4. Offene Fragen

- Soll dieselbe Funktion auch für **Unterzahlungen** (Cent-Differenzen zu Lasten) angeboten werden, als Alternative zu „mit Skonto schließen“?
- Eigenes Konto für Erträge und Aufwendungen aus Differenzen oder ein gemeinsames?
- Optional einschaltbar wie Weg 2, oder immer verfügbar (Abschnitt 2)?
