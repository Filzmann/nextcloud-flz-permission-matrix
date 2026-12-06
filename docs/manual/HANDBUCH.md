# Berechtigungsmatrix

Read-only Berechtigungsmatrix und Positivlisten-Audit fuer Nextcloud-Gruppenrechte.

## Für Anwenderinnen und Anwender

Sie öffnen die App über das App-Menü oben in Nextcloud. Dokumentiert gruppenbezogene App-Verfuegbarkeit, bekannte Berechtigungsquellen, Snapshots, Baselines, Diffs und Exporte ohne Nextcloud-Berechtigungen zu veraendern.

![Hauptansicht mit synthetischen Demo-Daten](screenshots/hauptansicht.png)

Die Matrix zeigt pro App eine Zeile mit der allgemeinen App-Nutzung (die Nextcloud-Berechtigung
zum Öffnen der App). Apps, deren Rechte Nextcloud direkt vorgibt, tragen die Kennzeichnung
„Nextcloud-Default“. Apps mit eigenen Rechten lassen sich aufklappen und zeigen darunter die
Detailzeilen. Die Kopfzeile und die erste Spalte bleiben beim Scrollen stehen.

Die wichtigsten Bedienschritte im Überblick:

![Bedienung mit synthetischen Demo-Daten](screenshots/bedienung.png)

Über „Legende der Zellzeichen“ oben in der Matrix erkläre sich jedes Zeichen: `X` bedeutet
Gruppenrecht vorhanden (Kreuz), `-` bedeutet kein Gruppenrecht, `UND` markiert Bedingungen,
die gemeinsam erfüllt sein müssen, `k. A.` bedeutet, dass die Zeile fachlich nicht auf Gruppen
anwendbar ist. Über die Filter lassen sich Apps, Gruppen, Status und Detailabdeckung eingrenzen;
oben kann die Matrix als JSON, CSV, Markdown oder HTML exportiert werden.

## Für Administratorinnen und Administratoren

Die App wird in der App-Verwaltung von Nextcloud aktiviert und im eigenen
Admin-Bereich der App eingerichtet und konfiguriert.

![Admin-Bereich mit synthetischen Demo-Daten](screenshots/admin.png)

Im Tab „Einstellungen“ stellen Administratorinnen und Administratoren das Scan-Intervall und
weitere Optionen der Matrix ein. Über „Verwaltung“ lassen sich Scans auslösen, Baselines setzen
und temporäre Admin-Freigaben steuern.

Alle Screenshots in diesem Handbuch zeigen ausschließlich synthetische Demo-Daten.
