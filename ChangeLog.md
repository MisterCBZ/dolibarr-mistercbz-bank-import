# Änderungen BankImport-MC

## 1.0.2 (Beta) – 29.11.2026

**Beta-Status – muss noch intensiv getestet werden.** Konzept: `docs/KONZEPT-1.0.2.md`.

- Ähnlichkeitsprüfung überarbeitet: IBAN der Gegenpartei hat Vorrang, sonst wortweiser Namensvergleich (Rechtsformen und Füllwörter werden ignoriert)
- Neuer Status „wahrscheinlich Dublette“ (wird nur nach Anhaken importiert, nicht eingeklappt)
- Ähnliche Buchungen mit verschiedener IBAN gelten standardmäßig als neu, können aber abgewählt werden
- Link auf die ähnliche vorhandene Buchung in der Vorschau
- Neue Einstellungen: Ähnlichkeitsprüfung (aus / abgestuft / streng), verschiedene IBAN bzw. anderer Name als neu behandeln, Datumstoleranz (0–2 Tage)
- Hinweis auf doppelte Bankbuchungen durch zusätzlich erfasste Zahlungen (Importassistent und Handbuch)
- Importverlauf mit Zähler „wahrscheinlich Dublette“
- Update: neue Spalte `nb_probable`, Übernahme der bisherigen Einstellung zur Ähnlichkeitsprüfung

## 1.0.1 (Beta) – 29.11.2026

Erste Version. **Beta-Status – muss noch intensiv getestet werden.**

- Import von camt.053.001.08 (empfohlen), camt.053.001.02, camt.052.001.08, camt.052.001.02 und ZIP-Containern
- Importassistent mit Vorschau, Bestätigung und vollständiger Rücknahme bei Fehlern
- Automatische Kontoerkennung über IBAN, gespeicherte Zuordnungen, manuelle Auswahl
- Dublettenerkennung mit Zählabgleich für überlappende Exporte
- Vorgemerkte Umsätze werden übersprungen
- Stichtag je Konto, Warnung bei Quellwechsel, Ähnlichkeitsprüfung („unsicher“)
- Saldenprüfung
- Sammelbuchungen als eine Buchung oder aufgeteilt
- Zahlungsart über GVC-Zuordnung bzw. ISO-Code
- Importverlauf, Einstellungen, Handbuch und Installationsanleitung im Modul
