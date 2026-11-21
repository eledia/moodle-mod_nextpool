# Nextpool Player (`mod_nextpool`)

Aktivität für Nextpool: xAPI-Player mit Fortschrittsübersicht und optionalen Analytics-Modellen für LernHive Care. Einstieg über den Katalog oder per Direkt-Upload von xAPI, SCORM, H5P und Datei; die letzten drei Typen erzeugen Core-Aktivitäten. Vorschau ohne Lerndaten im Katalog. Abschluss und Bewertung des xAPI-Players aus den Lerndaten des LRS. Der SCORM-2004-Prototyp ist standardmäßig gesperrt.

Teil der Nextpool-Suite; Repository-Überblick und Entwicklung: [local_nextpool](../../local/nextpool/README.md).

## Requirements

- Moodle 5.1 or later (`2025100600`), tested on 5.1 and 5.2; SCORM prototype tests target Moodle 5.2
- PHP 8.2 or later
- `local_nextpool` and `local_eledia_lrs`

## Documentation

- Features und Ist-Architektur: [docs/01-features.md](docs/01-features.md), [docs/03-dev-doc.md](docs/03-dev-doc.md); Rollen, ADRs, Tasks und Qualität im [Master der Suite](../../local/nextpool/docs/00-master.md)
- Anleitung: [docs/02-user-doc.de.md](docs/02-user-doc.de.md)
- Betriebs- und Sicherheitsgrenzen: [security.md](security.md); SCORM-2004-Prototyp: [docs/13-scorm2004-integration.md](docs/13-scorm2004-integration.md)

## License

GPL v3 or later — see [LICENSE](LICENSE).
