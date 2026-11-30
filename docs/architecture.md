# Architektur – Berechtigungsmatrix

## Verantwortung

Die Berechtigungsmatrix ist eine eigenständige read-only App im Portfolio
IKT/Datenschutz. Sie inventarisiert und bewertet Berechtigungsquellen, ändert
aber weder Nextcloud-Rechte noch Konfigurationen anderer Apps.

## Quellen und Coverage

- Scanner, Matrixaufbau, Baseline/Diff, Export, Zugriffskontrolle und
  Persistenz bleiben getrennte Komponenten.
- App-eigene Berechtigungen werden ausschließlich über öffentliche
  Permission-Provider gelesen. Native Nextcloud-Rechte und optionale
  Fremd-App-Adapter bleiben getrennte Quellen.
- Semantische Rollen und Bereiche stammen ausschließlich aus
  `OCA\\FlzOrganization\\PublicApi\\V1`. Die Matrix prüft App-Aktivierung und
  Vertragsversion vor der Nutzung; das Provider-DTO verantwortet
  Gültigkeit, eindeutige Gruppenabbildungen und Prüfsumme.
- Die für den App-Zugriff maßgebliche BR-Mitgliedergruppe stammt aus dem
  `identityGroups['works_council_member']`-Eintrag desselben
  `OCA\FlzOrganization\PublicApi\V1`-Organisationssnapshots. Der Consumer
  prüft Aktivierung, Vertrags- und Definitionsversion sowie Gültigkeit; nur
  ein gültiger Stand darf die BR-Lese-, Export- und Scanrechte erteilen.
- Fehlende, mehrdeutige oder inkompatible Quellen liefern `UNKNOWN`,
  `UNSUPPORTED` oder eine sichtbar partielle Coverage und niemals eine
  vermutete Freigabe.
- Die ehemalige private Groupfolders-22.x-Ausnahme wurde mit FR-06 entfernt
  (Mindest-Nextcloud 33+); `groupfolders`/`files_groupfolders` werden wie jede
  andere fremde App über den GenericAppAdapter sichtbar als `UNSUPPORTED`
  geführt, unbekannte Kombinationen bleiben `UNKNOWN`.

Der Matrixsnapshot hält den flz_organization-Status als `VALID`, `MISSING`,
`INVALID`, `INCOMPATIBLE` oder `UNAVAILABLE` fest. Nur `VALID` liefert
semantische Zuordnungen. flz_organization bleibt eine optionale Laufzeit-App; ihr
Fehlen verhindert weder Installation noch Scan oder Darstellung der
Berechtigungsmatrix.

## Datenschutz und Rechte

Die sechs app-eigenen Fachrechte werden zusätzlich über den öffentlichen
V1-`PermissionProvider` registriert. Dieser projiziert ausschließlich den
bereits vorhandenen `PermissionMatrixAccessAdapter`, einschließlich
fehlender BR-Identitäten und der kombinierten Admin-/Freigabebedingung.
Der lokale Matrixaufbau verwendet weiterhin diesen nativen Adapter und
überspringt seine öffentliche Projektion, damit dieselben Regeln nicht
doppelt erscheinen. Der Provider führt keine Berechtigungsänderung aus.

Standardscans und Exporte vermeiden Benutzerlisten, Secrets, Dateiinhalte und
personenbezogene Pfade. Viewer-, Administrations-, Baseline-, Scan- und
Exportrechte werden serverseitig geprüft. Native Administration allein
erteilt keinen fachlichen Vollzugriff.

Die sechs App-Rechte bleiben getrennt: Kanonische BR-Mitglieder und
`Datenschutzbeauftragte` dürfen Matrix lesen, exportieren und manuell scannen.
Nur `Datenschutzbeauftragte` dürfen Baselines und App-Konfiguration ändern
oder temporäre Adminfreigaben steuern. Eine aktive temporäre Freigabe erteilt
einem nativen Nextcloud-Admin den davon getrennten fachlichen Vollzugriff.
BR-Leserechte sind keine frei konfigurierbare App-Gruppenzuordnung.
Die technische Konfiguration wird für berechtigte Datenschutzbeauftragte im
Fachapp-Tab `Einstellungen` und für den technischen Kontext im nativen
Adminbereich aus demselben Template und demselben `ConfigService` gerendert.

Die app-lokale Freigabesteuerung liegt rollenabhängig im Haupteinstieg und
nicht im technischen Nextcloud-Adminbereich. Nur Mitglieder der kanonischen
Gruppe `Datenschutzbeauftragte` dürfen Historie, Erteilung und Widerruf
verwenden; Ziel bleibt ein aktuelles natives Administrationskonto. Ein
kombiniertes Admin-/Datenschutzkonto ohne eigene aktive Freigabe erhält einen
direkten Link zur Steuerung, während die Matrixdaten weiterhin getrennt
serverseitig geschützt bleiben. Freigabezeiträume bilden zugleich den
minimalen Auditnachweis.

Der statische Processing-Katalog in `resources/privacy-processing.json` ist
die app-eigene Policyquelle für Snapshot/Matrix, Export, Audit und temporäre
Adminfreigaben. Er wird über den öffentlichen
`OCA\FlzDataProtection\PublicApi\V1`-Vertrag lazy registriert und enthält
keine Laufzeitdatensätze. PersonalData- und Retention-Provider lesen weiterhin
nur app-eigene Laufzeitdaten; sie werden nicht durch den Katalog ersetzt.
Die fachliche Verantwortung für Matrix-, Snapshot-, Export- und Auditdaten
bleibt offen; IKT-Betrieb ersetzt keinen Data Owner. Datenschutzbeauftragte
verantworten dagegen die Policy der temporären Adminfreigaben und begründete
Holds.

Für Exportmetadaten und Auditdatensätze ist vollständige Löschung nach 180
Tagen ohne Restbestand das beschlossene Ziel. Die laufende V1-Schnittstelle
bleibt dennoch `REVIEW`, bis app-lokale Ausführung, Restore, Holds,
Nebenläufigkeit und Fehlerpfade vollständig getestet sind. Die Matrix bleibt
fachlich read-only. Adminfreigabehistorien werden sechs Monate nach dem
tatsächlichen Ende vollständig gelöscht und durch Restore nie reaktiviert.
Offene Rechtsgrundlagen, Fachverantwortung der Matrixdaten, Backup- und
Einschränkungsfragen bleiben `PRIVACY-DECISION-REQUIRED`; die Policy behauptet
weder rechtliche Freigabe noch bereits produktive Löschvollständigkeit.

## CSV als passive Tabellenansicht

Gruppenkennungen und andere Snapshottexte gelten beim Export als fremde
Eingaben. CSV-Zeichenketten, die nach optionalen ASCII-Steuer- oder Leerzeichen
mit `=`, `+`, `-` oder `@` beginnen, erhalten vor dem CSV-Quoting ein
Apostrophpräfix. CSV verwendet ausschließlich verdoppelte Anführungszeichen
und kein zusätzliches Backslash-Escape; Trennzeichen, Anführungszeichen und
Zeilenumbrüche in fremden Werten bleiben dadurch innerhalb derselben Zelle.
Das verhindert ihre automatische Formelauswertung in
Tabellenprogrammen. Das Präfix ist Teil der CSV-Präsentation und darf beim
Weiterverarbeiten nicht ungeprüft entfernt werden. Für verlustfreie
maschinelle Weiterverarbeitung dient JSON; Snapshot und JSON behalten die
Originalwerte. Die bestehenden Pfadredaktions- und Zugriffsregeln gelten
für beide Formate unverändert.
