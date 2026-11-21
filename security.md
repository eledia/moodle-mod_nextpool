# Sicherheitsgrenzen des Players

Stand: 2026-11-15. Dies beschreibt die implementierten Sicherheitsgrenzen und Betriebsanforderungen; es ist keine Produktions- oder Konformitätsfreigabe. Verbindliche Datenschutzentscheidungen und offene Abnahmen stehen in [Datenschutzkonzept](../../local/eledia_lrs/docs/11-datenschutzkonzept-lrs.md) und [Tasks](../../local/nextpool/docs/04-tasks.md).

## Aktive Pakete und Startberechtigung

xAPI-Pakete sind aktiver Fremdcode. Ein Start erfordert Login, Kurszugang, Fähigkeit und eine gültige Platzierung. Das Paket läuft ohne Moodle-Cookies in einer CSP-Sandbox ohne `allow-same-origin`. Dateien werden nur mit gültigem Startschlüssel derselben Aktivität ausgeliefert; gecachte Zielauflösung ersetzt diese Prüfung nicht. Die gestartete Version bleibt gebunden. HTML wird nicht gespeichert (`private,no-store`), unveränderliche Assets dürfen privat gecacht werden. Bereits geladene Assets bleiben nach Ablauf oder Widerruf im Browser lesbar.

Das Paket erhält seinen LRS-Zugang und kann in dessen Scope Lerndaten senden. Score, Abschluss und Antworten sind clientseitige Angaben. Die Sandbox bietet keinen Schutz vor manipulierten eigenen Lernergebnissen und keine garantierte vollständige Netzwerksperre. Vor der Veröffentlichung aktive Inhalte fachlich und technisch prüfen.

## URLs, Logs und Vorschau

`content.php` trägt den Startschlüssel im Pfad und weitere Zugangsdaten in der Query. Für Content-, Vorschau- und SCORM-Endpunkte geheime Pfadteile, Query und Authorization-Header in Webserver-/Proxy-/Fehlerlogs redigieren oder die Anfragen nicht protokollieren. Nur Query-Strings zu entfernen reicht nicht. HTTPS, `Referrer-Policy:no-referrer` und geschützter Logzugriff sind Betriebsanforderungen. Beispiele: [Administration](docs/02-user-doc.de.md#webserver-protokolle).

Die Vorschau ist eine eigene anonyme Bearer-Berechtigung (HMAC-SHA256, `mod_nextpool/previewsecret`), an Version/Kurs gebunden und höchstens 2 Stunden bzw. eine Moodle-Sitzungsdauer gültig. Keine Nutzerkennung im Token, keine LRS-Zugänge, Statements, State oder Versuche. Wer eine gültige URL besitzt, kann im verbleibenden Zeitraum die gebundene Vorschau abrufen. Ein Neuladen beginnt neu. Gemeinsam bereitgestellte Paketdateien enthalten keine Vorschau-Lerndaten. Das Core-Ereignis `item_previewed` und betriebliche Zugriffsdaten bleiben personenbezogen.

## Experimenteller SCORM-2004-Player

Standardmäßig deaktiviert; keine Produktions-, Zertifizierungs- oder vollständige Sequencing-Freigabe. Er braucht eine eigene HTTPS-Content-Origin außerhalb der Moodle- und Cookie-Domain. Wildcard-DNS/TLS, eng begrenztes Routing, Token-Redaktion und reale Browser-/Proxy-Abnahmen bleiben zwingend. Vollständiger Vertrag und offene Nachweise: [SCORM-Integration](docs/13-scorm2004-integration.md). Die zustandslose Katalogvorschau gibt diesen Prototyp nicht frei.

## Care result-query integration (task180, 2026-11-15)

The opt-in Care result query uses the existing progress-report capability in the module context plus `is_visible_learner()` (activity separate groups) and requires the current viewer. Only affected activities already visible to the learner are considered. Older hooks and ordinary queries never read attempts. No new endpoint, write, capability or public learner disclosure.
