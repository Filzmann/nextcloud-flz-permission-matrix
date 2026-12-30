# Manuelles Abnahmeformular – Berechtigungsmatrix

Dieses Formular dokumentiert die fachliche, visuelle und sicherheitsbezogene
Abnahme der read-only Berechtigungsmatrix auf einem realitätsnahen
Staging-System. Pro Prüffall wird genau ein Ergebnis markiert und unter
„Warum/Beleg/Abweichung“ knapp festgehalten, was beobachtet wurde.

Keine Passwörter, Tokens, privaten Schlüssel, Dateiinhalte, personenbezogenen
Echtdaten oder vollständigen internen Pfade eintragen. Ausschließlich neutrale
Testgruppen, synthetische Snapshots und redigierte Belege verwenden.

## Kopfdaten

| Feld | Eintrag |
|---|---|
| Datum und Uhrzeit | |
| Prüfer*in | |
| Umgebung und URL | |
| App-Version | |
| Nextcloud-Version | |
| Browser und Version | |
| Fenstergröße / Zoom | |
| Neutrale BR-, Datenschutz-, Admin- und Deny-Konten | |
| Getesteter Snapshot / Baseline | |

Ergebniskennzeichnung: `[ ] erfolgreich` / `[ ] nicht erfolgreich` /
`[ ] nicht geprüft`. Bei „nicht erfolgreich“ oder „nicht geprüft“ ist eine
Begründung verpflichtend.

## A. Zugriff und read-only Grundvertrag

| ID | Was wird geprüft? | Auszuführende Schritte | Erwartetes Ergebnis | Ergebnis | Warum/Beleg/Abweichung |
|---|---|---|---|---|---|
| A1 | BR-Zugriff | Mit einem Konto aus der kanonischen BR-Mitgliedergruppe die App öffnen, exportieren und einen manuellen Scan starten. | Matrix, erlaubte Exporte und Scan sind verfügbar; Baseline und Konfiguration bleiben serverseitig verweigert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| A2 | Datenschutzverwaltung | Mit einem Konto aus `Datenschutzbeauftragte` die App öffnen, einen Scan starten, eine Baseline setzen und die Konfiguration ändern. | Die sechs getrennten Rechte werden wie vorgesehen serverseitig erlaubt und nachvollziehbar. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| A3 | Nextcloud-Admin | Dieselben Verwaltungswege zuerst ohne und danach mit aktiver app-lokaler Freigabe prüfen. | Nativer Adminstatus allein legt keine Matrixdaten offen; erst die höchstens 24 Stunden gültige, UID-genaue Freigabe erlaubt den vorgesehenen fachlichen Zugriff. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| A4 | Nicht berechtigtes Konto | App, Snapshot, Export und Scan mit einem Konto außerhalb aller erlaubten Gruppen direkt aufrufen. | Alle Wege werden serverseitig verweigert; keine Matrixdaten werden offengelegt und kein Scan gestartet. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| A5 | Keine Rechteänderung | Vor und nach Scan, Filterung, Baseline und Export eine vorbereitete Nextcloud-Berechtigung vergleichen. | Die Quellberechtigung bleibt unverändert; die App schreibt ausschließlich ihre eigenen Matrixdaten. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| A6 | Eigenständige Navigation | App über ihren eigenen Nextcloud-Haupteinstieg öffnen und denselben Pfad mit einem nicht berechtigten Konto direkt aufrufen. | Der Einstieg erscheint nur für berechtigte Konten; der direkte Aufruf bleibt zusätzlich serverseitig geschützt und es gibt keinen OrgSuite-/BR-Einstieg. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |

## B. Scan und Matrixdarstellung

| ID | Was wird geprüft? | Auszuführende Schritte | Erwartetes Ergebnis | Ergebnis | Warum/Beleg/Abweichung |
|---|---|---|---|---|---|
| B1 | Manueller Scan | Mit BR- oder Datenschutzrecht einen Scan starten und nach Abschluss Übersicht, Apps, Gruppen und Snapshotliste öffnen. | Ein neuer Snapshot erscheint mit konsistenten Zählwerten und verständlichem Status. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| B2 | Nicht unterstützte App | Eine aktivierte App ohne Detailadapter in den Scan aufnehmen. | Sie wird als `UNSUPPORTED` beziehungsweise mit fehlender Detailabdeckung sichtbar und niemals still als freigegeben dargestellt. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| B3 | Unklare Quelle | Eine ausschließlich für Tests vorbereitete nicht eindeutig auslesbare Rechtequelle prüfen. | Die betroffenen Werte erscheinen als `UNKNOWN`; aus Unsicherheit entsteht keine Freigabe. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| B4 | App-Sortierung und Klappen | Apps einzeln sowie gemeinsam ein- und ausklappen. | Matrixzeilen bleiben streng nach App gegliedert; Klappen verändert nur die Darstellung. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| B5 | Gruppenansichten | Zwischen Teams, Gruppenfamilien und Rohgruppen wechseln. | Gruppierung ist nachvollziehbar; Rohgruppen bleiben erhalten und gemischte Teilbelegungen werden nicht zu einem Einzelrecht verschmolzen. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| B6 | Filter | Nach App, Gruppe, Status, Detailabdeckung und Text einzeln sowie kombiniert filtern und zurücksetzen. | Nur passende Matrixwerte erscheinen; Rücksetzen stellt den vollständigen Snapshot wieder her. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| B7 | Fokus auf Gruppe | Eine Gruppenüberschrift anklicken beziehungsweise per Tastatur aktivieren. | Die passende Spalte wird fokussiert und verständlich markiert, ohne Daten zu filtern oder Rechte zu ändern. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |

## C. Baseline, Diff und Strict Mode

| ID | Was wird geprüft? | Auszuführende Schritte | Erwartetes Ergebnis | Ergebnis | Warum/Beleg/Abweichung |
|---|---|---|---|---|---|
| C1 | Baseline setzen | Einen synthetischen freigegebenen Snapshot als Baseline markieren und neu laden. | Genau dieser Snapshot bleibt als Baseline erkennbar. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| C2 | Erweiterte Berechtigung | Eine neutrale Testberechtigung in der Quelle erweitern, neu scannen und den Diff öffnen. | Die Erweiterung wird gegenüber der Baseline sichtbar und nicht als unverändert dargestellt. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| C3 | Entfernte Berechtigung | Die Testberechtigung wieder entfernen und erneut scannen. | Die Entfernung wird mit korrekter Richtung ausgewiesen; historische Snapshots bleiben unverändert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| C4 | Strict Mode | Strict Mode aktivieren und einen neuen oder nicht vollständig adaptergestützten Wert scannen. | Der Wert wird compliance-relevant beziehungsweise nicht freigegeben bewertet, nicht still akzeptiert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| C5 | Unberechtigte Baseline | Als BR-Mitglied eine Baseline über UI und direkten Request setzen. | Beide Wege werden abgewiesen; die bestehende Baseline bleibt unverändert. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |

## D. Exporte und Datenschutz

| ID | Was wird geprüft? | Auszuführende Schritte | Erwartetes Ergebnis | Ergebnis | Warum/Beleg/Abweichung |
|---|---|---|---|---|---|
| D1 | Erlaubte Formate | Den gleichen Snapshot als JSON, CSV, Markdown und HTML exportieren und die Kernaussagen vergleichen. | Alle erlaubten Formate sind lesbar und bilden Snapshot, Status und Gruppen konsistent ab. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| D2 | Serverseitige Formatgrenze | Ein in der Administration nicht erlaubtes Format über einen direkten Request anfordern. | Der Export wird serverseitig abgewiesen und es entsteht keine Ausgabedatei. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| D3 | Standardredaktion | Mit `include_users=false`, `redact_paths=true` und `include_share_metadata=false` exportieren. | Keine Benutzerlisten, Share-Metadaten, Dateiinhalte, Secrets oder vollständigen personenbezogenen Pfade sind enthalten. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| D4 | Bewusste Zusatzdaten | Ausschließlich mit synthetischen Testdaten Benutzerlisten beziehungsweise Share-Metadaten administrativ aktivieren und erneut exportieren. | Nur ausdrücklich aktivierte Daten erscheinen; die Änderung erweitert weder Scan- noch App-Zugriffsrechte. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| D5 | Viewer-Exportgrenze | Als Viewer ein erlaubtes und ein nicht erlaubtes Format versuchen; als unberechtigtes Konto denselben Download direkt aufrufen. | Viewer erhält nur erlaubte Exporte; das unberechtigte Konto erhält keine Daten. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |

## E. Audit, Administration und Bedienbarkeit

| ID | Was wird geprüft? | Auszuführende Schritte | Erwartetes Ergebnis | Ergebnis | Warum/Beleg/Abweichung |
|---|---|---|---|---|---|
| E1 | Auditierbare Aktionen | App-Aufruf, Export, Scan und Baseline-Aktion mit neutralen Konten ausführen und den Auditstand administrativ prüfen. | Zeitpunkt, Benutzer-ID, Aktion, Export-Flag und gegebenenfalls Snapshot-ID werden erfasst, ohne sensible Inhalte zu protokollieren. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| E2 | Adminvalidierung | Manipulierte `viewer_groups`-/`admin_groups`-Parameter direkt an den Speicherendpunkt senden und Scanintervalle, Aufbewahrungswerte sowie Exportformate ungültig setzen. | Freie Gruppenparameter verändern die feste BR-/Datenschutz-Zuordnung nicht; ungültige technische Werte werden verständlich und ohne Teilkonfiguration abgewiesen. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| E3 | CSRF-Schutz | Einen schreibenden Scan-, Baseline- oder Konfigurationsrequest ohne gültiges Requesttoken senden. | Der Request wird abgewiesen und verändert keinen Zustand. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| E4 | Tastatur und Fokus | Tabs, Filter, Klappsteuerung, Matrix, Snapshotliste und Adminformular nur mit Tastatur bedienen. | Alle Funktionen sind erreichbar, Fokus ist sichtbar und Status wird nicht ausschließlich farblich vermittelt. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| E5 | Große Matrix und dauerhaft erreichbarer Horizontal-Track | Eine Matrix mit vielen Apps und Gruppen bei höchstens 360 CSS-Pixel Breite und 200&nbsp;% Zoom öffnen. Vertikal bis in eine tiefe Matrixzeile scrollen; prüfen, dass der Horizontal-Track am unteren sichtbaren Rand des Matrix-Viewports bleibt. Den Track per Tab fokussieren und mit Tastatur horizontal bewegen; danach am App-Root vertikal weiter scrollen. Beide Scrollrichtungen abwechselnd verwenden und die fixierte Tabellenkopfzeile sowie die erste Kontextspalte prüfen. | Der fokussierte Track ist sichtbar markiert und bleibt bei horizontalem Überlauf erreichbar, ohne einen vertikalen Scrollbereich zu erzeugen. Horizontaler Track und Tabellenwrapper bleiben synchron; der App-Root bleibt vertikal bedienbar. Tabellenkopf und Kontextspalte bleiben beim kombinierten Scrollen verständlich. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| E6 | Datensparsame Abnahme | Formular, Screenshots, Exporte und Auditbelege prüfen. | Es wurden nur synthetische beziehungsweise redigierte Daten dokumentiert; keine Secrets oder Dateiinhalte sind enthalten. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| E7 | Datenschutz-REVIEW-Fristen | Für Exportmetadaten und Auditprotokolle unterschiedliche Fristen speichern und die Art.-15-Auskunft mit synthetischen alten Datensätzen öffnen. | Beide Werte bleiben unabhängig erhalten; fällige Datensätze erscheinen als `REVIEW erforderlich`, ohne dass ein Datensatz gelöscht wird. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| E8 | DPO-gesteuerte Adminfreigabe | Mit Datenschutzbeauftragten-Konto ohne nativen Adminstatus Historie lesen, einem aktuellen Test-Admin maximal 24 Stunden Zugriff erteilen und widerrufen; dieselben Requests als nativer Admin allein, gewöhnliches Konto und mit manipuliertem Ziel wiederholen. | Nur die Datenschutzrolle kann steuern; ungültige und unberechtigte Fälle bleiben mutationsfrei, Schreibrequests ohne CSRF-Token werden abgewiesen, und die Freigabehistorie nennt Beginn, Ende sowie handelnde UIDs. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |
| E9 | Erststart: kanonische BR-Gruppen | App mit verwaltendem Konto öffnen, solange `br_group_member` nicht app-lokal gesetzt ist; Erststart-Tab ist initial aktiv, Mitglieder-Auswahl ist Pflichtfeld, erkannte Kandidaten (Organisationsvertrag, Namensabgleich) sind vorausgewählt; speichern und danach `GET /api/br-setup` sowie `occ config:app:get flz_permission_matrix br_group_member` prüfen. Danach mit BR-Mitglieder-Konto ohne Verwaltungsrecht erneut öffnen und `GET /api/br-setup` sowie POST ohne Opt-in senden. | Erststart-Tab initial bei offenem Erststart; nach dem Speichern `app_configured=true`, app-lokal `app-config` als Quelle; Nur-Lese-Konto sieht keinen Erststart-Tab, erhält `br_setup=null` und HTTP 403; POST ohne Opt-in liefert HTTP 400 ohne Zustandsänderung. | [ ] erfolgreich [ ] nicht erfolgreich [ ] nicht geprüft | |


## Automatisierter Integrationsnachweis vom 17. November 2026

Der öffentliche `flz_organization`-V1-Consumer wurde mit einem gültigen
synthetischen Snapshot über die unveränderte Providerauflösung geprüft. Der
vorherige Adapter aus dem geprüften Git-Stand verwendete weiterhin LocalBase
und scheiterte mit Exit 255 an der erwarteten Organisations- und BR-Identität;
der aktuelle Adapter bestand mit Exit 0. Die app-lokalen Tests decken zusätzlich
fehlende, ungültige, inkompatible und fehlerhafte Provider sowie manipulierte
Gruppenkennungen ohne Rechtefreigabe ab.

In der lokalen Nextcloud lieferten die real über `OCP\\Server` aufgelösten
Organisations- und BR-Mitgliedschaftsdienste jeweils `VALID`. Dieser Nachweis
prüft Dependency Injection und die aktuellen Providerdaten, aber weder den
Browser noch eine Neuinstallation oder den vollständigen Provider-Lifecycle.
Die weiterhin offene Lifecycle-Aufgabe bleibt in `ROADMAP.md` benannt.

Der ursprüngliche zeitliche Red–Green-Ablauf der übernommenen Adapteränderung
ist nicht rekonstruierbar. Die nachträglich reproduzierte Verhaltensregression
und die Runtime-Probe sichern den aktuellen Stand; die fehlende historische
Reihenfolge bleibt ausdrücklich eine begründete TDD-Abweichung.

## Bedienungsregression (Release-Gate)

Verbindliches Prinzip ab 2026-12-04: „Was funktioniert, darf bleiben“. Vor
jedem Release ist eine nachvollziehbare Auswirkungsanalyse des erlernten
Bedienablaufs zu dokumentieren; unbegründete Bedienungsregressionen oder
fehlende verpflichtende Nachweise blockieren die reguläre Freigabe. Details
stehen im lokalen Skill `work-in-nextcloud-app` (Abschnitt „UI and
accessibility contract“).

Dokumentierter Referenzstand bei Einführung (2026-12-04): kein freigegebener Tag vorhanden; Entwicklungsreferenzstand `05b30f8` (HEAD), Nextcloud 35.0.3 (lokale DDEV-Runtime) – als Entwicklungsstand, nicht als freigegeben, kennzeichnen.

Automatisierter semantischer Browser-Smoke (lokales DDEV, synthetischer Testnutzer `flz-smoke`, 2026-12-04, Stand `05b30f8`, Nextcloud 35.0.3, synthetische Daten, keine Pixelvergleiche): BESTANDEN – HTTP 200; App-Root sichtbar, Bezeichnung „Berechtigungsmatrix“ korrekt. Flow: `tests/js/browser-ddev-smoke.mjs` über `scripts/browser-ddev-smoke.sh` (Parent).

Automatisierter semantischer Browser-Smoke (lokales DDEV, Testnutzer `admin`, 2026-12-06, Arbeitsstand mit deutscher Matrix-Anzeige, Nextcloud 35.0.3, synthetische Daten, keine Pixelvergleiche): BESTANDEN – 17 UI-Checks grün: keine englischen Rohwerte in Badges/Zellen/Labels; Detailspalte 250px mit Umbruch und ohne Zell-Ueberlaeufe; Apps ohne Detailabdeckung als flache Sektionen ohne Aufklapp-Button mit X direkt in der Zeile; eigene Apps durchgehend „Vollständig“ ohne „?“/„Unklar“; Legende erklaert X/-/-/k. A.; Kopfzeile klebt beim vertikalen Scrollen am App-Root (pinned, translateY), erste Spalte klebt per sticky left beim horizontalen Scrollen; Zellstatistik X=2729, -=12229, ?=0, k. A.=76 (nur files/files_sharing), UND=200. Screenshots: pm-01-top.png, pm-02-scrolled.png, pm-03-hscroll.png. Ad-hoc-Flow (nicht eingecheckt): /tmp/pm-ui-flow.mjs über `scripts/browser-ddev-smoke.sh` (Parent).

| Feld | Eintrag |
|---|---|
| Referenzstand (Release/Tag/Commit) | Entwicklungsreferenzstand `05b30f8` (2026-12-04), nicht freigegeben |
| Plattformversion (Nextcloud) | 35.0.3 (lokale DDEV-Runtime) |
| Referenzstand freigegeben? | [ ] ja [x] nein – dann eindeutig als Entwicklungsreferenzstand kennzeichnen, nicht als freigegeben ausgeben |
| Betroffene Rollen | BR-Mitglieder (Matrix lesen, exportieren, manueller Scan); Datenschutzbeauftragte / Admin mit aktiver Freigabe (Verwaltung, Baseline, Einstellungen) |
| Betroffene Kernabläufe | Matrix lesen und scrollen (R2), Apps auf-/einklappen und filtern (R2), Exporte (R4), Scan/Baseline/Einstellungen (R5); Zugriff/read-only-Grundvertrag (R1) und Diff-Anzeige (R3) nur labelseitig berührt |

Impact-Analyse 2026-12-06 (Änderungsstand nach `05b30f8`, von Simon in dieser Sitzung beauftragt und freigegeben): Die Matrix zeigt durchgehend deutsche Bezeichnungen (auch Werte aus Data-Providern), die Detailspalte ist schmaler und überlappt nicht mehr, Apps ohne Detailabdeckung erscheinen als eine fusionierte Zeile (App-Nutzung erste Zeile jeder App, X direkt in der Zeile), Kern-Apps ohne Detailadapter tragen „Nextcloud-Default“ statt „Nicht unterstützt“, Kopfzeile und erste Spalte bleiben beim Scrollen sichtbar, die Zellzeichen-Legende erklärt X / - / k. A. / ? / UND. Navigation (eigener App-Einstieg, Tabs Übersicht/Matrix/Apps/Gruppen/Abweichungen/Snapshots/Einstellungen), Reihenfolge der Bedienelemente und Standardwerte sind unverändert; die sichtbaren Änderungen haben konkreten Nutzen (Fachsprache Deutsch, Barrierefreiheit/Überlappungsfreiheit, fachliche Klarheit der Zellzeichen) und erfolgten als kleinste wirksame Änderung.

Kernabläufe anhand stabiler semantischer Merkmale prüfen: notwendige Aktionen
auffindbar, Bezeichnungen und Reihenfolge nachvollziehbar, Navigation und
Kernabläufe erhalten, Berechtigungsgrenzen korrekt; bei relevanter Änderung
zusätzlich Tastatur/Fokus, responsive Ansicht, Fehlersituationen und fachliche
Standardwerte. Visuelle Vergleiche nur mit synthetischen Testdaten und nach
bewusster Prüfung. Ergebnis je Kernablauf dokumentieren (bestanden /
fehlgeschlagen / nicht geprüft / nicht betroffen mit Begründung); die
projektspezifischen Statusbegriffe dieses Formulars haben Vorrang.

| ID | Kernablauf | Geprüfte semantische Merkmale | Ergebnis | Warum/Beleg/Abweichung |
|---|---|---|---|---|
| R1 | Abschnitt A: Zugriff und read-only Grundvertrag | Serverseitige View-/Manage-/Scan-Prüfung unverändert; App-Root nach Login erreichbar (HTTP 200) | [x] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | AccessService nicht geändert; PHP-Contract-Tests (ApiControllerAccessTest, AdminWriteContract) grün; Browser-Login als admin 2026-12-06 OK |
| R2 | Abschnitt B: Scan und Matrixdarstellung | Matrix rendert (67 Apps), App-Nutzung erste Zeile je App, flache Apps eine Zeile mit X-Zellen, „Nextcloud-Default“ bei Kern-Apps, eigene Apps „Vollständig“ ohne „?“/„Unklar“, Kopfzeile klebt beim Scrollen, erste Spalte klebt horizontal, keine Zell-Überläufe, Legende deutsch | [x] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | Browser-Smoke 2026-12-06: 17 UI-Checks + 7 Flach/Nextcloud-Default-Checks grün (admin, DDEV, synthetische Daten); render-smoke.cjs inkl. neuer Sortier-/Fusions-Assertions grün; Screenshots pm-01..pm-06 |
| R3 | Abschnitt C: Baseline, Diff und Strict Mode | Diff-Typen und Zellzeichen in Meldungen deutsch („Neue App“, „vorhanden“/„entfernt“, „erlaubt“/„verweigert“) | [x] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | Nur Anzeige-Labels geändert (DiffService), keine Logik; render-smoke.cjs prüft „App-Gruppe erweitert“; PHP-Tests grün |
| R4 | Abschnitt D: Exporte und Datenschutz | Export-Legende deutsch, Export-Formate (JSON/CSV/Markdown/HTML) oben erreichbar | [x] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | ExportService nur Legendentext; ExportServiceTest grün; Export-Buttons im Browser-Screenshot sichtbar |
| R5 | Abschnitt E: Audit, Administration und Bedienbarkeit | Tabs und Reihenfolge unverändert, Einstellungen-Tab mit deutschen Labels (Scan-Intervall, Strenger Modus), aria-Labels deutsch, Tastatur/Fokus über accessibility-contract.cjs | [x] bestanden [ ] fehlgeschlagen [ ] nicht geprüft [ ] nicht betroffen | admin.png (Einstellungen) 2026-12-06; manage-overlay-smoke.cjs und accessibility-contract.cjs grün; Browser-Check „keine englischen Rohwerte in aria-Labels“ grün |

## Abschlussentscheidung

| Feld | Eintrag |
|---|---|
| Anzahl erfolgreich | |
| Anzahl nicht erfolgreich | |
| Anzahl nicht geprüft | |
| Kritische Abweichungen / Ticketreferenzen | |
| Erneute Prüfung erforderlich bis | |
| Gesamtentscheidung | [ ] abgenommen [ ] mit Auflagen abgenommen [ ] nicht abgenommen |
| Begründung der Gesamtentscheidung | |
| Name / Datum | |

## DDEV-Abnahmelauf 2026-12-19 (maschinell prüfbarer Anteil)

Maschinell geprüft in diesem Lauf (DDEV `nextcloud-dev`, Nextcloud 35.0.3.2, `occ status`: maintenance false, needsDbUpgrade false):

- App ist enabled (`occ config:app:get flz_permission_matrix enabled` = yes).
- PHP-Suite `php tests/run.php`: OK. JS-Suite `node tests/run-js.mjs`: OK.
- Browser (headless Chrome, synthetischer Account `brwcheck`): `GET /index.php/apps/flz_permission_matrix/` → HTTP 200, App-Root vorhanden; keine JS-Konsolenfehler außer den umgebungsbedingten Theming-Favicon-500ern (appdata-Theming in DDEV nicht schreibbar) und fachlich erwarteten 403s (fehlende Berechtigung des synthetischen Accounts).

- `tests/organization-lifecycle-nc34-ddev.sh`: nicht ausgeführt (NC34-Compat-Lifecycle, nicht zutreffend für NC35-DDEV). Admin-Sektion `/settings/admin/flz_permission_matrix`: 200, Inhalt vorhanden.


Manuelle Browser-Feinschritte (Tastatur/Fokus im Detail, reale Smartphone-Ansicht) bleiben außerhalb dieses Laufs und sind — soweit nicht oben als bestanden belegt — als „nicht geprüft“ zu werten.

---

## Automatisierte Abnahme (DDEV)

Die oben aufgeführten Fälle werden – soweit automatisierbar – per DDEV abgenommen:

```bash
# im Parent-Workspace (br-nextcloud-apps), alle Apps:
bash scripts/check-manual-acceptance-ddev.sh
# nur diese App:
bash scripts/check-manual-acceptance-ddev.sh flz_permission_matrix
```

App-spezifische Prüfschritte liegen in `tests/acceptance-ddev.cases.sh` dieser App
(`handle_case <ID> ...`, Rückgabe 0 = automatisiert bestanden, 2 = manuell).
Rein fachliche UI-/API-Flows (Anlegen/Bearbeiten/Löschen von Fachobjekten,
Berechtigungsworkflows mit mehreren Akteuren) bleiben manuelle Abnahmefälle;
der Lauf weist sie als „manuell ausstehend" aus und schlägt nur bei echten
Fehlern (FAIL) fehl. Synthetische Akzeptanz-Konten (`flz-accept-*`) werden
vor dem Lauf angelegt und danach entfernt.
