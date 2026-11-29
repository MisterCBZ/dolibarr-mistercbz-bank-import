# dolibarr-mistercbz-bank-import
Import von Kontotransaktionen im camt-Format

## Aktueller Stand: Feature-Build 1.0.2 (Beta)

> ⚠️ **Beta:** Das Modul befindet sich noch im Beta-Status und muss noch intensiv getestet werden.

Der Code ist noch nicht in diesem Zweig (`main`), sondern liegt in den Feature-Zweigen:

| Version | Zweig | Pull Request |
|---|---|---|
| **1.0.2 (Beta) – aktuell** | [`feature/v1.0.2-beta`](https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import/tree/feature/v1.0.2-beta) | [#2](https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import/pull/2) |
| 1.0.1 (Beta) | [`feature/v1.0.1-beta`](https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import/tree/feature/v1.0.1-beta) | [#1](https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import/pull/1) |

Installation des Feature-Builds 1.0.2 zum Testen (der Ordner muss `bankimportmc` heißen):

```bash
cd /pfad/zu/dolibarr/htdocs/custom
git clone -b feature/v1.0.2-beta https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import.git bankimportmc
```

Ausführlich: [Installationsanleitung im Feature-Build](https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import/blob/feature/v1.0.2-beta/docs/INSTALLATION.md) · [Handbuch](https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import/blob/feature/v1.0.2-beta/docs/HANDBUCH.md)

## Konzepte

- [Version 1.0.1](docs/KONZEPT-1.0.1.md) – umgesetzt (Beta)
- [Version 1.0.2](docs/KONZEPT-1.0.2.md) – umgesetzt (Beta)
- [Version 1.1.0](docs/KONZEPT-1.1.0.md) – in Planung: Zuordnung zu Vorgängen
- [Version 1.1.1](docs/KONZEPT-1.1.1.md) – in Planung: Kleinbeträge als Ertrag (optional)
