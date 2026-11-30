# Nextpool — Hilfe und Handbuch

## Überblick

Die Aktivität Nextpool spielt xAPI-Pakete in Moodle ab. Das sind Lerninhalte aus Autorenwerkzeugen wie Articulate Storyline, Rise, iSpring oder Adobe Captivate, die ihre Ergebnisse im Format xAPI melden. Aus diesen Ergebnissen berechnet Moodle Abschluss und Bewertung der Aktivität.

Eine Nextpool-Aktivität entsteht auf zwei Wegen. Entweder platzieren Trainer/innen ein xAPI-Paket aus dem Inhaltskatalog eLeDia | Nextpool in ihrem Kurs, oder sie laden selbst ein Paket hoch. Eine leere Nextpool-Aktivität lässt sich nicht anlegen. Neue Versionen eines Pakets aus dem Katalog kommen nach der Aktualisierungsregel des Katalogs in die Aktivität. Ein hochgeladenes Paket tauschen Trainer/innen in den Einstellungen der Aktivität selbst aus. Die Lerndaten speichert der Learning Record Store eLeDia | LRS. Katalog und LRS haben eigene Anleitungen.

## Zielgruppe und Einsatz

| Wer | Was die Person tut | Benötigte Fähigkeit | Standardmäßig bei |
|---|---|---|---|
| Teilnehmer/innen | Inhalt starten und bearbeiten | „Nextpool-Aktivität öffnen und starten“ | Teilnehmer/in, Trainer/in, Manager/in |
| Trainer/innen | xAPI-Paket platzieren oder hochladen, Anzeige, Abschluss und Bewertung einstellen | „Katalog-Inhalte als Nextpool-Aktivität platzieren“ (gilt auch für das Hochladen) | Trainer/in, Manager/in |
| Trainer/innen | Eingesetzte Version und wartende Aktualisierungen sehen | „Version, Änderungsprotokoll und wartende Aktualisierungen einer Nextpool-Aktivität sehen“ | Trainer/in, Trainer/in ohne Bearbeitungsrecht, Manager/in |
| Trainer/innen | Fortschritt der Teilnehmer/innen ansehen | „Lerndaten der Teilnehmer/innen eines Kurses anzeigen“ (aus dem LRS) | Trainer/in, Trainer/in ohne Bearbeitungsrecht, Manager/in |
| Admin-Team | Standardwerte und Grenzen einstellen | Website-Administration | Administrator/in |

Die Aktivität eignet sich für interaktive Lernmodule, die in einem Autorenwerkzeug entstehen und zentral im Katalog gepflegt werden, zum Beispiel ein Onboarding-Modul oder eine Compliance-Schulung, die in vielen Kursen gleich laufen soll.

## Inhalt bearbeiten (Teilnehmer/innen)

### Inhalt starten

Öffnen Sie die Aktivität im Kurs. Mit „Starten“ läuft der Inhalt direkt in der Seite, mit „In neuem Fenster starten“ in einem eigenen Browserfenster. Welche Schaltfläche Sie sehen, legen Ihre Trainer/innen fest.

Über einem eingebetteten Inhalt steht eine Leiste mit drei Schaltflächen. „Übersicht“ führt zur Seite der Aktivität zurück, auf der Sie Ihren Stand sehen. „Vollbild“ zeigt den Inhalt bildschirmfüllend; die Schaltfläche erscheint nur, wenn Ihr Browser das erlaubt. „In neuem Fenster öffnen“ öffnet den Inhalt in einem eigenen Fenster, falls Sie mehr Platz brauchen. Startet der Inhalt in einem neuen Fenster, öffnen Sie ihn dort mit „Inhalt öffnen“. Ihren Stand sehen Sie danach auf der Seite der Aktivität.

Unter den Schaltflächen stehen die Beschreibung des Inhalts und, sofern im Katalog angegeben, die „Lernzeit“. Unter „Ihr Stand“ sehen Sie, was der Inhalt bisher gemeldet hat: begonnen, abgeschlossen oder bestanden, und gegebenenfalls Ihre Bewertung. Unter „Zu diesem Inhalt“ stehen die Lizenz und bei Creative-Commons-Lizenzen die Autor/innen.

![Aktivität Nextpool mit Abschlussvoraussetzung, Schaltfläche Starten, Lizenz, Version und eigenem Stand.](screenshots/de/01-aktivitaet.png)

### Inhalte mit mehreren Lerneinheiten (cmi5)

Manche Inhalte bestehen aus mehreren Lerneinheiten. Das sind Pakete im Format cmi5, einer Variante von xAPI mit festen Regeln für Start und Abschluss. Die Seite der Aktivität zeigt dann unter „Lerneinheiten“ alle Einheiten in der Gliederung des Pakets. Bei jeder Einheit steht, ob sie „Nicht begonnen“, „Begonnen“ oder „Erledigt“ ist, und gegebenenfalls Ihre Punktzahl. Mit der Schaltfläche „Starten“ neben einer Einheit beginnen Sie genau diese.

Es ist immer nur eine Lerneinheit einer Aktivität gleichzeitig geöffnet. Starten Sie eine andere Einheit, während eine noch läuft, gilt die erste als abgebrochen. Was sie bis dahin gemeldet hat, bleibt erhalten. Die Aktivität ist abgeschlossen, wenn jede Lerneinheit die Regel erfüllt, die das Paket für sie vorgibt, zum Beispiel „abgeschlossen und bestanden“.

Manche Einheiten öffnen sich in einem neuen Fenster, weil das Paket es so verlangt. Das steht dann unter der Einheit. Wird eine Einheit von einem anderen Server geladen, steht unter ihr „Wird geladen von“ mit dem Namen des Servers. Beenden Sie eine Einheit über ihre eigene Schaltfläche zum Verlassen, kehren Sie zur Seite der Aktivität zurück.

Bei sehr großen Paketen mit mehr als 200 Lerneinheiten zeigt die Seite zuerst die Abschnitte des Pakets. Ein Klick auf einen Abschnitt öffnet dessen Lerneinheiten.

### Wie lange ein Start gilt

Beim Start erhält der Inhalt eine persönliche Berechtigung, mit der er Ihre Ergebnisse speichern darf. Sie gilt nur für diese Aktivität und endet, sobald Sie sich abmelden, auch wenn Sie sich auf einem anderen Gerät abmelden. Spätestens endet sie nach der Dauer, die Ihr Admin-Team eingestellt hat, standardmäßig nach 2 Stunden. Lädt ein Inhalt nach einer längeren Pause nicht weiter, starten Sie die Aktivität einfach neu. Ihr bisheriger Stand bleibt erhalten, sofern der Inhalt ihn speichert.

Jeder neue Start löst ältere Berechtigungen für dieselbe Aktivität ab. Höchstens drei bleiben gleichzeitig gültig, etwa wenn Sie den Inhalt in einem zweiten Fenster offen haben. Ein noch älteres Fenster kann danach nicht mehr speichern.

### Wenn der Inhalt aktualisiert wurde

Haben Ihre Trainer/innen eine neue Version übernommen, während Sie einen Durchgang noch nicht abgeschlossen hatten, beginnt der Inhalt beim nächsten Start von vorn. Sie sehen dann den Hinweis „Der Inhalt wurde aktualisiert. Sie beginnen von vorn.“ Abgeschlossene Durchgänge, Ihr Abschluss und Ihre Bewertung bleiben erhalten.

Läuft der Inhalt in einem eigenen Fenster und wurde inzwischen eine neue Version übernommen, zeigt die Seite der Aktivität beim Zurückkehren „Eine neue Version dieses Inhalts ist verfügbar. Bitte laden Sie diese Seite neu, bevor Sie wieder starten.“ Klicken Sie dann auf „Seite neu laden“.

## Aktivität einstellen (Trainer/innen)

### Aktivität hinzufügen: zwei Wege

Wählen Sie im Kurs beim Hinzufügen einer Aktivität „Nextpool“. Es öffnet sich eine Seite „Quelle“ mit zwei Wegen:

- **„Aus dem Katalog“**: Sie gelangen zum Inhaltskatalog Ihres Kurses. Wie Sie dort einen Inhalt platzieren, steht weiter unten. Der Inhalt bleibt mit seinem Katalogeintrag verbunden.
- **„Inhalte hochladen“**: Es öffnet sich die Upload-Seite. Sie laden ein xAPI- oder SCORM-Paket, eine H5P-Datei oder eine einzelne Datei hoch. Daraus entsteht ein Katalogeintrag, der nur in Ihrem Kurs verfügbar ist. Die Katalogredaktion kann ihn sehen und für weitere Kurse freigeben.

Über „Quelle ändern“ kommen Sie zurück zur Auswahl, über „Abbrechen“ zurück zum Kurs.

Die Seite „Quelle“ sehen Sie nur, wenn beide Wege möglich sind. Hat das Admin-Team keinen Speicherort für Direkt-Uploads eingerichtet, öffnet „Nextpool“ wie bisher gleich den Katalog. Fehlt Ihnen das Recht, im Katalog zu stöbern, öffnet sich gleich die Upload-Seite. Beim Bearbeiten einer bestehenden Aktivität erscheint die Seite nicht.

### Inhalte hochladen

1. Wählen Sie „Inhalte hochladen“.
2. Wählen Sie unter „Datei“ ein xAPI- oder SCORM-Paket (.zip), eine H5P-Datei (.h5p) oder eine einzelne Datei wie PDF, Video oder Dokument. Die Upload-Grenze Ihres Kurses gilt auch hier.
3. Klicken Sie auf „Datei prüfen“. Moodle erkennt den Inhalt und zeigt, welche Aktivität daraus entsteht: „Nextpool“ für xAPI, „Lernpaket“ für SCORM, „H5P“ oder „Datei“. Enthält ein Paket sowohl xAPI als auch SCORM, wählen Sie den gewünschten Inhaltstyp. Bei einem Fehler steht der Grund direkt am Dateifeld.
4. Prüfen Sie „Name“ und „Beschreibung“. Leere Felder werden aus dem Paket oder dem Dateinamen vorbelegt. Wählen Sie unter „Verfügbarkeit“, ob die Aktivität angezeigt oder verborgen angelegt wird.
5. Wählen Sie die „Lizenz“ und prüfen Sie „Autor/in“. Solange Ihr Name unverändert bleibt, sind Sie mit Ihrem Moodle-Konto als Autor/in eingetragen. Ein anderer Name wird als Text gespeichert.
6. Bei xAPI legen Sie Anzeige, erforderlichen Status und Bewertungsregel fest. Für die anderen Typen gelten die Grundeinstellungen der jeweiligen Moodle-Aktivität. Weitere Einstellungen ändern Sie anschließend in der Aktivität.
7. Klicken Sie auf „Speichern und zum Kurs“. Wenn Sie die Datei nach der Prüfung austauschen, müssen Sie die neue Datei erst wieder prüfen.

Beim Speichern prüft Moodle Datei und Speicherort erneut. Schlägt etwas fehl, wird der Upload zurückgenommen. Bei Erfolg entstehen ein veröffentlichter, kursgebundener Katalogeintrag mit Version 1 und die passende Aktivität im gewählten Kursabschnitt.

xAPI-Inhalte erfassen Lerndaten im Lerndatenspeicher von Nextpool. Für Lernpakete, H5P und Dateien gelten die Abschluss- und Bewertungsregeln der jeweiligen Moodle-Aktivität; deren Berichte zeigen den Lernstand. Die Fortschrittsübersicht von Nextpool steht dafür nicht zur Verfügung.

Fehlen benötigte H5P-Bibliotheken, kann das Admin-Team den Inhalt bereitstellen. Ohne das Recht zum Installieren der Bibliotheken wird die Datei mit einem Hinweis abgelehnt. Unbekannte ZIP-Dateien und fehlerhafte Pakete werden nicht als einzelne Datei abgelegt. Office-Dokumente wie `.docx` und `.xlsx` können Sie als Datei hochladen.

Sie sind für den Inhalt verantwortlich, auch für seine Barrierefreiheit. Das Formular weist Sie darauf hin.
![Upload-Seite „Inhalte hochladen“ mit Dateiauswahl, „Datei prüfen“ und „Abbrechen“.](screenshots/de/03-hochladen.png)

### Neue Version einer hochgeladenen Datei, H5P-Datei oder eines Lernpakets

Öffnen Sie in der Aktivität „Neue Version hochladen“, oder verwenden Sie das Upload-Symbol unter „Kataloginhalte in diesem Kurs“. Wählen Sie eine Datei desselben Inhaltstyps, beschreiben Sie die Änderungen und speichern Sie.

Moodle veröffentlicht die neue Version und wendet sie an, wenn die Aktualisierungsregeln des Typs es erlauben. Verhindern etwa unfertige SCORM-Versuche oder eine andere H5P-Hauptbibliothek das Update, bleibt die bisherige Fassung im Kurs. Die neue Version wird auf der Platzierungsseite mit dem Grund angeboten. Lerndaten werden dabei erhalten.

„Inhalt im Kurs geändert“ zeigt an, dass die Datei in den Einstellungen der Moodle-Aktivität von der angewendeten Katalogversion abweicht. Beim Anwenden einer neuen Version werden diese Änderungen ersetzt.

Gibt die Redaktion den Eintrag für weitere Kurse frei, läuft eine neue Fassung über „Neue Version vorschlagen“. Für xAPI-Pakete bleibt der Abschnitt „Paket“ in den Aktivitätseinstellungen der Einstieg; siehe unten.

### xAPI-Paket aus dem Katalog platzieren

1. Öffnen Sie im Kurs den Reiter „Inhaltskatalog“, oder wählen Sie beim Hinzufügen einer Aktivität „Nextpool“ und dann „Aus dem Katalog“. Gibt es auf Ihrer Website keinen Speicherort für Direkt-Uploads, heißt der Eintrag der Aktivitätsauswahl „Inhalt aus dem Katalog“.
2. Suchen Sie das xAPI-Paket und klicken Sie auf „Im Kurs platzieren“.
3. Wählen Sie Abschnitt und Aktualisierungsregel wie bei jedem Kataloginhalt.
4. Legen Sie zusätzlich fest:
   - **„Anzeige“**: „Eingebettet in die Seite“ (Standard) oder „In neuem Fenster“. Eingebettet läuft der Inhalt in der Seite der Aktivität, sonst in einem eigenen Browserfenster.
   - **„Erforderlicher Status“**: „Abgeschlossen oder bestanden“ (Standard), „Abgeschlossen“ oder „Bestanden“. Ist im Kurs die Abschlussverfolgung aktiv, gilt die Aktivität als abgeschlossen, sobald der Inhalt diesen Status meldet.
   - **„Bewertung aus“**: „Höchste Punktzahl“ (Standard), „Letzte Punktzahl“ oder „Erste Punktzahl“.
5. Bestätigen Sie mit „Im Kurs platzieren“.

Die Punktzahl des Inhalts (0 bis 100 %) wird auf die „Höchstbewertung“ umgerechnet, standardmäßig 100. Mit der Höchstbewertung 0 wird die Aktivität nicht bewertet. Es zählen nur Ergebnisse, die der Inhalt selbst bei einem Start aus dieser Aktivität sendet. Zieht ein Inhalt ein Ergebnis zurück, rechnet die Aktivität Abschluss und Bewertung neu.

### Vorschau im Katalog

Bevor Sie ein xAPI- oder SCORM-Paket platzieren, können Sie es im Katalog über „Vorschau“ ansehen und durchklicken. Enthält ein SCORM-Paket mehrere Lerneinheiten, wählen Sie sie in der Vorschau einzeln aus. In der Vorschau werden Lernfortschritt, Versuche, Abschluss und Bewertung nicht gespeichert; es entstehen keine Lerndaten. Die Vorschau gilt höchstens 2 Stunden, bei einer kürzeren Sitzungsdauer der Website entsprechend kürzer. Erscheint „Die Vorschau ist abgelaufen. Bitte öffnen Sie sie erneut.“, öffnen Sie sie im Katalog neu.

### Später ändern

In den Einstellungen der Aktivität ändern Sie Name, Beschreibung, Anzeige, Höchstbewertung, „Bewertung aus“ und den erforderlichen Status. Moodle berechnet die Bewertungen danach neu.

### Neue Version eines hochgeladenen Pakets

Haben Sie das Paket selbst hochgeladen, tauschen Sie es in den Einstellungen der Aktivität aus. Der Abschnitt „Paket“ ist dort aufgeklappt. Er zeigt unter „Aktuelles Paket“ die Version und den Dateinamen, zum Beispiel „Version 1: brandschutz.zip“.

1. Wählen Sie unter „Neue Version hochladen“ die ZIP-Datei mit dem neuen Stand. Lassen Sie das Feld leer, bleibt das aktuelle Paket.
2. Beschreiben Sie bei Bedarf unter „Änderungen in dieser Version“, was sich geändert hat. Der Text steht im Versionsverlauf des Katalogeintrags.
3. Speichern Sie die Aktivität.

Die neue Version gilt sofort und ohne Prüfung durch die Redaktion. Teilnehmende nutzen sie ab dem nächsten Start. Abschluss, Bewertungen und bisherige Ergebnisse bleiben erhalten. Wer einen Durchgang noch nicht abgeschlossen hat, beginnt wie bei jeder neuen Version von vorn (siehe „Wenn der Inhalt aktualisiert wurde“).

Moodle lehnt die Datei am Feld ab, wenn sie kein gültiges Paket ist oder wenn sie mit der letzten Version übereinstimmt (gleicher Inhalt und gleicher Dateiname). Beschreibt das neue Paket eine andere xAPI-Aktivität als bisher, nennt die Meldung die alte und die neue Aktivitäts-ID. Die Ergebnisse gehören dann zur alten ID und passen unter Umständen nicht mehr zum Inhalt. Wollen Sie das Paket trotzdem verwenden, kreuzen Sie „Paket mit der anderen Aktivitäts-ID verwenden“ an und speichern Sie erneut. Das Kästchen erscheint erst nach der ersten Meldung.

**Wann Sie kein neues Paket hochladen können.** Hat die Redaktion den Katalogeintrag für weitere Kurse oder die ganze Website freigegeben, oder gehört er zu einem anderen Kurs, zum Beispiel nach einer Kurskopie, gehört der Inhalt nicht mehr allein Ihrem Kurs. Statt des Felds sehen Sie dann einen Hinweis: „Der Katalogeintrag dieser Aktivität ist auch außerhalb dieses Kurses verfügbar oder gehört zu einem anderen Kurs. Sie können hier kein neues Paket mehr hochladen. Neue Versionen werden im Katalog geprüft.“ Über den Link „Neue Version vorschlagen“ laden Sie das neue Paket als Vorschlag hoch. Prüfende sehen ihn sich an, und erst nach der Veröffentlichung kommt die neue Version in die Kurse. Ihre Vorschläge sehen Sie im Inhaltskatalog Ihres Kurses unter „Meine Vorschläge“. Gibt die Prüfung einen Vorschlag mit Begründung zurück, ändern Sie ihn dort und reichen ihn erneut ein. Bei Fragen oder Hinweisen zu einem Katalogeintrag nutzen Sie den Bereich „Feedback“ des Eintrags. Beides beschreibt die Anleitung des Katalogs unter „Rückmeldung zu einem Eintrag geben“ und „Neue Version oder neuen Eintrag vorschlagen“.

### Sicherung, Wiederherstellung und Duplizieren

Ein hochgeladenes Paket reist mit der Kurssicherung. Stellen Sie den Kurs auf derselben oder einer anderen Website wieder her, bleibt die Aktivität einsatzbereit.

- **Duplizieren im selben Kurs:** Original und Duplikat nutzen denselben Katalogeintrag. Eine neue Version, die Sie in einer der beiden Aktivitäten hochladen, gilt für beide.
- **Kurskopie und Import in einen anderen Kurs:** Die Aktivität nutzt weiter den Katalogeintrag des Originals, auch wenn er in ihrem Kurs nicht verfügbar ist. In der Kopie sperrt der Hinweis oben das Hochladen neuer Versionen. Die Redaktion pflegt den Eintrag.
- **Wiederherstellung auf einer anderen Website:** Dort entsteht ein neuer Katalogeintrag, der nur im wiederhergestellten Kurs verfügbar ist, mit derselben Versionsnummer. Autor/innen kommen als Namen mit, Lizenz und Sprache nur, wenn die Zielwebsite sie kennt. Sonst gilt deren Standard. Fehlen in der Sicherung die Namen, werden Sie als wiederherstellende Person Autor/in. Lerndaten kommen nicht mit.
- **Kein Speicherort für Direkt-Uploads auf der Zielwebsite:** Moodle legt das Paket im ersten Moodle-Dateispeicher ab und vermerkt das im Wiederherstellungsprotokoll. Gibt es auch den nicht, oder fehlt das Paket in der Sicherung, wird die Aktivität ohne Katalogeintrag wiederhergestellt, und das Protokoll nennt den Grund. Sie zeigt dann „Dieser Inhalt ist nicht verfügbar.“ Laden Sie das Paket neu hoch oder platzieren Sie es aus dem Katalog.

Auf der Seite der Aktivität sehen Sie als Trainer/in zusätzlich die eingesetzte Version mit ihrem Änderungsprotokoll. Wartet bei „Vorher fragen“ eine neuere Version, führt der Link „Aktualisierungen ansehen“ direkt zur Entscheidung.

### Kurs zurücksetzen

Wählen Sie beim Zurücksetzen des Kurses „Alle Bewertungen löschen“, löscht Nextpool zusätzlich die Lerndaten seiner Aktivitäten: die Ergebnisse und Zwischenstände, die die Inhalte gesendet haben. Im Bericht nach dem Zurücksetzen heißt diese Zeile „Alle Bewertungen und Lerndaten löschen“. Teilnehmer/innen beginnen danach von vorn.

## Lernbegleitung (Trainer/innen)

In einer xAPI-Aktivität führt der Reiter „Fortschritt“ in der Navigation der Aktivität zum Lernstand aller aktiv eingeschriebenen Teilnehmer/innen, die Sie im Kurs sehen dürfen. Auf der Seite der Aktivität steht zusätzlich eine Kurzfassung, zum Beispiel „3 von 12 begonnen · 2 abgeschlossen · 1 bestanden“, mit Link zur Übersicht. In getrennten Gruppen sehen Sie nur Ihre Gruppen, wenn Sie nicht auf alle Gruppen zugreifen dürfen. Die Übersicht zeigt oben, wie viele begonnen, abgeschlossen oder bestanden haben, und darunter je Person Status, Fortschritt, Ergebnis, Punktzahl, Versuche, Lernzeit, Version und letzten Zugriff. Mit „Lernende anzeigen“ filtern Sie nach Status, zum Beispiel auf „Nicht begonnen“. Sie können die Versuche einer Person öffnen und ausgewählten Personen mit „Mitteilung an die Ausgewählten senden“ über den Moodle-Mitteilungsdialog schreiben. Ein Download und einzelne Antworten sind nicht vorgesehen.

Die Übersicht braucht das Recht zum Anzeigen der Kurs-Lerndaten, aber keine Freigabe detaillierter Lernnachweise. Inhalte senden die Ergebnisse selbst: xAPI-Punktzahlen sind Angaben des Lerninhalts, keine unabhängig geprüften Leistungsmessungen. Fehlende Ergebnisse bedeuten, dass der Inhalt sie nicht gemeldet hat.

Wenn Ihr Admin-Team die entsprechenden Moodle-Lernanalysemodelle aktiviert und LernHive Care eingerichtet hat, erscheinen dort Hinweise „Fortschritt stockt“ nach sieben Tagen oder „Nicht bestanden“. Nextpool zeigt dafür keine eigene Hinweisliste. Care regelt, wer Hinweise sehen darf; daraus folgen keine automatischen Maßnahmen.

Unterstützt die installierte Care-Version Ergebnisabfragen, kann sie im Verlauf einer Person den letzten Versuch einer Aktivität hinter einem Hinweis anzeigen. Dafür gelten Ihre Berichtsrechte und die Gruppen der Aktivität. Ohne passende Care-Version bleiben die bisherigen Hinweisdetails unverändert.

Ein Strich bedeutet, dass kein Wert vorliegt: Die Person hat noch nicht begonnen oder der Inhalt meldet diesen Wert nicht.

![Fortschrittsübersicht mit Zusammenfassung, Filter und Tabelle je Teilnehmer/in mit Status, Ergebnis, Punktzahl, Lernzeit und Version.](screenshots/de/02-fortschritt.png)


## Pakete vorbereiten (Katalogredaktion)

Nextpool spielt TinCan-Pakete und cmi5-Pakete ab. TinCan heißt der xAPI-Export in den meisten Autorenwerkzeugen („Tin Can API“ oder „xAPI“); cmi5 ist eine Variante mit festen Regeln für Start und Abschluss, die viele Werkzeuge ebenfalls anbieten. In beiden Fällen bekommt der Eintrag im Katalog den Inhaltstyp „xAPI-Paket“; beim Hochladen zeigt die Prüfung „xAPI-Paket (cmi5)“ an.

- Das Paket ist eine ZIP-Datei mit `tincan.xml` im obersten Ordner. Darin beschreibt genau eine Aktivität eine Startdatei, zum Beispiel `index.html` oder `story.html`. Weitere Aktivitäten ohne Startdatei, etwa Fragen oder Lernziele, sind erlaubt.
- Die Startdatei liegt im Paket und ist relativ angegeben, also ohne `/` am Anfang, ohne `..` und ohne `https://`. Auch alle anderen Dateien müssen im Paket bleiben.
- Das Paket enthält höchstens 2000 Dateien.
- Das entpackte Paket darf nicht größer sein als die maximale Uploadgröße der Website. Ist dort „Server-Limit“ eingestellt, gilt stattdessen die Einstellung „Größtes entpacktes Paket (MB)“, standardmäßig 500 MB.
- Pakete, die Trainer/innen in einem Kurs hochladen, prüft Nextpool nach denselben Regeln wie einen Import aus dem Speicherort. Ein ungültiges Paket wird mit Grund abgelehnt und nie eine Version.
- Ändert eine neue Version die Aktivitäts-ID in `tincan.xml`, übernehmen Kurse sie nicht automatisch, weil die Ergebnisse sonst zu einer anderen Aktivität gehörten. Behalten Sie die ID deshalb bei, wenn Sie ein Paket überarbeiten.

Für cmi5-Pakete gilt zusätzlich:

- Das Paket ist eine ZIP-Datei mit `cmi5.xml` im obersten Ordner. Enthält es außerdem `tincan.xml`, gilt es als cmi5-Paket.
- `cmi5.xml` muss dem Schema der cmi5-Kursstruktur entsprechen. Jede Kennung darf nur einmal vorkommen, und jede Lerneinheit mit relativer Adresse braucht ihre Startdatei im Paket.
- Die Abschlussregel jeder Lerneinheit kommt aus dem Paket („moveOn“). Trainer/innen sehen sie in den Einstellungen der Aktivität, können sie dort aber nicht ändern. Fehlt die Regel, gilt eine Einheit als erledigt, sobald die Person sie gestartet hat.
- Lerneinheiten, die auf einem anderen Server liegen, nimmt Nextpool nur an, wenn ihre Adresse mit https beginnt und auf der Liste „Erlaubte Adressen für externe cmi5-Lerneinheiten“ steht. Sonst lehnt die Prüfung das Paket mit der Adresse als Grund ab.
- Statt einer ZIP-Datei können Sie auch nur die Datei `cmi5.xml` hochladen, wenn alle Lerneinheiten auf erlaubten Servern liegen.
- Eine neue Version darf Lerneinheiten ergänzen, entfernen oder vom TinCan-Format zu cmi5 wechseln. Lerneinheiten werden über ihre Kennung wiedererkannt; behalten Sie Kennungen deshalb bei, wenn Sie eine Einheit überarbeiten. Ein erreichter Abschluss bleibt erhalten.
- Titel und Beschreibungen in mehreren Sprachen sind erlaubt. Angezeigt wird die Sprache der Person, sonst die erste Sprache im Paket.

**Barrierefreiheit:** Nextpool prüft die Barrierefreiheit des Inhalts im Paket nicht und kann sie nicht verbessern, weil das Paket in einem abgeschotteten Rahmen läuft. Bitte prüfen Sie Pakete vor dem Veröffentlichen selbst. Dazu gehören mindestens die vollständige Bedienung per Tastatur, ein sichtbarer Fokus, ausreichender Kontrast, Alternativtexte für Bilder, Untertitel und Transkripte für Video und Ton, Bedienbarkeit bei Vergrößerung sowie Rückmeldungen, die auch ohne Farbe erkennbar sind.

## Voraussetzungen und Einrichtung (Admin-Team)

### Voraussetzungen

- Für den Weg „Inhalte hochladen“ gibt es einen Speicherort für Direkt-Uploads. Sie wählen ihn im Katalog im Reiter „Speicherorte“ (siehe Anleitung eLeDia | Nextpool).
- Moodle 5.1 oder neuer und PHP 8.2 oder neuer.
- Der Katalog eLeDia | Nextpool und der Learning Record Store eLeDia | LRS sind installiert, und in den LRS-Einstellungen ist „xAPI-Endpunkt aktiviert“ eingeschaltet.
- Der Webserver reicht Pfadangaben hinter `.php` weiter, und die Einstellung `slasharguments` ist eingeschaltet. Die Statusprüfung „Dateipfade in URLs für xAPI-Inhalte“ unter „Website-Administration“ > „Berichte“ > „Systemstatus“ warnt, wenn das nicht der Fall ist.

### Einstellungen

Unter „Website-Administration“ > „Plugins“ > „Aktivitäten“ > „Nextpool“ legen Sie fest:

- die „Standardwerte für neue Platzierungen“ für „Anzeige“, „Erforderlicher Status“ und „Bewertung aus“. Trainer/innen können sie beim Platzieren und später in der Aktivität ändern.
- die „Höhe des eingebetteten Inhalts“ in Pixeln. In kleineren Fenstern passt sich der Rahmen an das Fenster an.
- „Größtes entpacktes Paket (MB)“, standardmäßig 500. Der Wert gilt nur, wenn die maximale Uploadgröße der Website auf „Server-Limit“ steht; 0 bedeutet ohne Grenze.
- „Erlaubte Adressen für externe cmi5-Lerneinheiten“, standardmäßig leer. Tragen Sie je Zeile eine https-Adresse ein, zum Beispiel `https://content.example.com/kurse`. Ein Eintrag erlaubt den Server mit allen Pfaden unterhalb des angegebenen Pfads. Jeder Server auf der Liste erhält beim Start die Kennung der Person auf Ihrer Website und für die Dauer der Sitzung Zugriff auf ihre Lerndaten in dieser Aktivität. Tragen Sie deshalb nur Anbieter ein, mit denen eine Rechtsgrundlage besteht, in der Regel ein Vertrag zur Auftragsverarbeitung. Nehmen Sie eine Adresse wieder heraus, starten die betroffenen Lerneinheiten nicht mehr; bisherige Ergebnisse bleiben erhalten.

Wie lange ein Start gilt, stellen Sie im LRS mit „Gültigkeitsdauer von Startzugängen“ ein.

### Webserver-Protokolle

Beim Start eines TinCan-Pakets steht der Startzugang in der Adresse `/mod/nextpool/content.php/…`, weil die gängigen Autorenwerkzeuge das so verlangen. Bei cmi5-Paketen ist das nicht so: Die Lerneinheit holt sich ihren Zugang einmalig über eine eigene Adresse, und in der Startadresse steht nur eine Sitzungskennung ohne Zugriff auf Lerndaten. Moodle protokolliert ihn nicht, Ihr Webserver aber in seinem Zugriffsprotokoll. Redigieren Sie für diesen Endpunkt den gesamten geheimen Pfadteil und die Query-Strings oder lassen Sie diese Anfragen im Zugriffsprotokoll aus. Nur die Query zu entfernen reicht nicht. Dasselbe gilt für signierte Vorschau-Adressen (`preview_content.php`, `preview_lrs.php`) und den SCORM-Content-Endpunkt. Prüfen Sie auch Reverse-Proxy- und Fehlerlogs. Technische Grenzen stehen in [security.md](../security.md).

Beispiele für das Auslassen der xAPI-Content-Anfragen:

- **Apache:** `SetEnvIf Request_URI "^/mod/nextpool/content\.php" nextpool_content` und beim bestehenden `CustomLog` die Bedingung `env=!nextpool_content` ergänzen.
- **nginx:** `map $uri $np_loggable { ~^/mod/nextpool/content\.php 0; default 1; }` und beim bestehenden `access_log` die Bedingung `if=$np_loggable` ergänzen.

### Upgrade von Nextpool 1

Gibt es auf Ihrer Website noch Aktivitäten der früheren Nextpool-Version (eine einzelne Nextcloud-Datei), bricht das Upgrade auf Nextpool 2 mit einer Meldung ab und löscht nichts. Löschen Sie diese Aktivitäten vorher oder ersetzen Sie sie durch Inhalte aus dem Katalog. Nextcloud-Zugänge richten Sie seit Nextpool 2 als Speicherort im Katalog ein.

## Datenschutz

Die Paketdateien laufen in einem abgeschotteten Rahmen ohne Zugriff auf die Cookies und die Seiten von Moodle. Ein Paket kann deshalb weder die Moodle-Sitzung übernehmen noch andere Daten der Person lesen.

Die Ergebnisse, die ein Paket sendet, speichert der LRS. Sie enthalten keine Namen oder E-Mail-Adressen; die Person wird über ihre Nutzernummer erkannt. Jede Person sieht ihre eigenen Lerndaten im Profil unter „Meine Lerndaten“. Der Startzugang, mit dem ein Paket speichern darf, gilt nur für eine Person und eine Aktivität und endet mit dem Abmelden oder nach der eingestellten Gültigkeitsdauer.

Die Vorschau im Katalog läuft über signierte, zeitlich begrenzte Adressen ohne Moodle-Cookies. Sie legt keinen Start an und speichert keine Lerndaten; was ein Paket in der Vorschau sendet, wird verworfen.

Laden Trainer/innen ein Paket hoch, speichert der Katalog den Namen der Autor/innen am Katalogeintrag, entweder als Moodle-Konto oder als Text. Das Paket liegt im Speicherort für Direkt-Uploads. Es ist sichtbar für die Katalogredaktion und, solange der Eintrag nur im eigenen Kurs gilt, für niemanden sonst außerhalb dieses Kurses.

Beim Zurücksetzen eines Kurses mit „Alle Bewertungen löschen“ werden auch die Lerndaten der Nextpool-Aktivitäten gelöscht. Die Aktivität ist an die Datenschutz-API von Moodle angebunden; Anfragen auf Auskunft und Löschung über die Datenschutz-Verwaltung von Moodle umfassen damit auch diese Daten.

## Grenzen

- Nextpool spielt TinCan- und cmi5-Pakete ab. Bei cmi5 fehlen bewusst das Erlassen einzelner Lerneinheiten durch Trainer/innen und der Startmodus „Review“ (Ansehen nach dem Abschluss ohne neue Wertung). Wenn Sie das brauchen, melden Sie sich bei uns; wir prüfen es dann für eine spätere Version.
- SCORM-Pakete platzieren Sie über den Katalog als „Lernpaket (SCORM)“; sie laufen dann in der Moodle-Aktivität „Lernpaket“. Ein eigener SCORM-2004-Player in Nextpool ist als Prototyp enthalten, standardmäßig ausgeschaltet und nicht für den Produktivbetrieb freigegeben.
- Die Aktivität hat keine eigene Anbindung an die Moodle App.
- Zwischenstände, die ein Paket nur im Browser ablegt statt im LRS, gelten nur bis zum Schließen des Inhalts.
- Die Barrierefreiheit des Paketinhalts liegt bei der Redaktion, nicht bei der Aktivität.

Brauchen Sie eine dieser Funktionen, sprechen Sie Ihre Ansprechperson bei eLeDia an. Wir sagen Ihnen dann, wann sie verfügbar ist, oder erstellen Ihnen ein Angebot.

## Fehlerbehebung

**„Dieser Inhalt ist nicht verfügbar.“**
Die Aktivität ist mit keinem Katalogeintrag mehr verbunden, zum Beispiel nach einer Wiederherstellung auf einer Website, die den Eintrag nicht hat. Trainer/innen sehen darunter die Ursache und einen Link: „Inhaltskatalog öffnen“, um den Inhalt neu zu platzieren, oder „Kataloginhalte in diesem Kurs öffnen“, um eine andere Version anzuwenden. Teilnehmer/innen sehen darunter nur den Hinweis „Versuchen Sie es später erneut oder wenden Sie sich an Ihre Lehrkraft.“

**„Das Paket hat keine tincan.xml im obersten Ordner.“ oder eine Meldung zur Startdatei**
Das Paket ist kein TinCan-Paket, oder die Startdatei fehlt beziehungsweise liegt außerhalb des Pakets. Exportieren Sie das Paket im Autorenwerkzeug als „Tin Can API“ oder „xAPI“.

**Beim Prüfen oder Speichern erscheint eine Meldung am Feld „Datei“, „Paket“ oder „Neue Version hochladen“.**
Der Text nennt den Grund: keine ZIP-Datei, kein gültiges TinCan-Paket, zu viele Dateien im Paket, ein unverändertes Paket oder ein nicht erreichbarer Speicherort. Auf der Upload-Seite erscheint „Prüfen Sie die gewählte Datei vor dem Speichern. Prüfen Sie sie erneut, wenn Sie die Datei ausgetauscht haben.“, wenn Sie ohne „Datei prüfen“ speichern oder die Datei nach der Prüfung ausgetauscht haben. Bei „Die Datei ist keine ZIP-Datei.“ wählen Sie die Exportdatei des Autorenwerkzeugs, nicht den entpackten Ordner. Bei einem nicht erreichbaren Speicherort wenden Sie sich an das Admin-Team.

**Beim Hinzufügen fehlt der Weg „Inhalte hochladen“.**
Das Admin-Team hat noch keinen Speicherort für Direkt-Uploads gewählt, oder der gewählte Speicherort ist deaktiviert oder nicht beschreibbar. Dann können Sie nur Inhalte aus dem Katalog platzieren.

**„Das entpackte Paket ist größer als …“**
Das Paket überschreitet die erlaubte Höchstgröße. Das Admin-Team kann die maximale Uploadgröße oder „Größtes entpacktes Paket (MB)“ anpassen.

**Der Inhalt startet, aber Abschluss und Bewertung bleiben leer.**
Prüfen Sie, ob das Paket „abgeschlossen“, „bestanden“ oder eine Punktzahl meldet, ob im Kurs die Abschlussverfolgung aktiv ist und ob der „Erforderliche Status“ zum Paket passt. Manche Pakete melden nur „bestanden“; dann passt „Abgeschlossen oder bestanden“.

**Der Inhalt lädt nach einer längeren Pause nicht weiter.**
Der Startzugang ist abgelaufen. Starten Sie die Aktivität neu. Dasselbe gilt für ein älteres Fenster, wenn der Inhalt inzwischen mehrfach neu gestartet wurde.

**„Der Inhalt wird gerade von einer anderen Anfrage entpackt. Versuchen Sie es in einer Minute erneut.“**
Eine neue Version wird beim ersten Start gerade vorbereitet. Starten Sie nach einer Minute erneut.

**Der Inhalt lädt keine Dateien, die Seite bleibt leer.**
Der Webserver reicht Pfade hinter `.php` nicht weiter, oder `slasharguments` ist ausgeschaltet. Das Admin-Team prüft die Statusprüfung „Dateipfade in URLs für xAPI-Inhalte“.

**„Diese Version des Inhalts ist nicht mehr verfügbar. Bitte starten Sie die Aktivität neu.“**
Die Version, mit der Sie gestartet haben, gibt es nicht mehr. Wählen Sie „Zurück zur Aktivität“ und starten Sie neu. Auch im eingebetteten Inhalt führt der Link zurück zur Seite der Aktivität.

**„Der Inhalt konnte nicht gestartet werden.“**
Personen, die die Aktivität verwalten, sehen darunter den Grund. Teilnehmer/innen wenden sich an ihre Trainer/innen.
