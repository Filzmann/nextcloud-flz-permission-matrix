# Changelog

## 0.7.10 (unreleased)

- BR-Freigabe-Switch in der Matrix wird wieder aus der BR-Registry (`approved_row_keys`) gerendert statt aus dem abgeleiteten Zeilenstatus: `applyApprovals` stuft serverseitig nur hoch, nie herunter, daher war ein ON-Schalter ohne Registry-Eintrag (z. B. Baseline-APPROVED) nicht umlegbar. `aria-checked` folgt jetzt `approvedRowKeys` (Fallback auf Status, wenn die Option fehlt); `js/main.js` befüllt `state.approvedRowKeys` aus `data.approved_row_keys` und reicht sie an `drawMatrix` durch. Test: `tests/js/approval-switch-smoke.cjs` (neu, red→grün) — `node tests/run-js.mjs` und `php tests/run.php` grün.

## 0.7.9 (unreleased)

- Apps-Tab als kompakte Positivliste der aktivierten Apps: eine Zeile pro App (Name, ID, Version, ggf. gruppenbeschränkt), Details klappen pro App auf; Abdeckungs-Cluster und -Badges entfallen hier (Coverage siehe Matrix). Export der Appsliste als `apps-csv` und `apps-pdf` (neue Formate in ExportService + Config-Allowlist, Buttons im Apps-Tab; PDF als minimales textbasiertes PDF 1.4). 2 neue l10n-Schlüssel. Tests: `tests/unit/ExportServiceTest.php` (apps-csv/apps-pdf, Allowlist-Ablehnung), `tests/js/apps-view-smoke.cjs` (neu, red→grün), render-smoke angepasst — `php tests/run.php` und `node tests/run-js.mjs` grün.

## 0.7.8 (unreleased)

- Nicht änderbare Matrixzellen erzeugen beim Klick ein Erklärungs-Popup: Zellen ohne `data-cell-right` tragen jetzt `data-cell-readonly` mit aria-label („Warum kann dieses Recht nicht geändert werden?“) und öffnen einen Dialog mit dem Grund — entweder fehlende Änderungsberechtigung (kein canManage) oder „wird von der App selbst / nativ von Nextcloud verwaltet“. `cursor: help` für `.pm-cell-readonly`. 4 neue l10n-Schlüssel. Test: `tests/js/readonly-cell-popup.cjs` (red→grün), `node tests/run-js.mjs` und `php tests/run.php` grün.

## 0.7.7 (unreleased)

- Detail-Stufe für die Handler-Durchreichung: neues additives V1-Unter-Interface `DetailedPermissionChangeHandler` (supportsDetailed/grantDetailed/revokeDetailed mit objectType + Permission-Key), damit Apps Matrixzeilen eindeutig identifizieren, die sich ein Objekt-Label teilen (z. B. mehrere Operationen auf „Eigener Monatswert“). Der interne `RightWriterInterface::grant/revoke` erhält optionale Kontextparameter (abwärtskompatibel), `RightChangeService` reicht objectType/permissionType der Zeile durch. `ProviderDelegatingWriter` nutzt die Detail-Methoden, sobald ein Handler sie anbietet. Tests: ProviderDelegatingWriterTest erweitert (Detail-Delegation, Basis-Fallback), `php tests/run.php` grün.

## 0.7.6 (unreleased)

- Detailberechtigungen aus App-PermissionProvidern sind in der Matrix nicht mehr nur read-only: Neue additive V1-Schnittstelle `PermissionChangeHandler` + `RegisterPermissionChangeHandlersEvent` (Fähigkeit `right-change`). Registriert die liefernde App einen Handler, reicht der neue `ProviderDelegatingWriter` grant/revoke an die App durch (Vorher/Nachher kommt vom Handler, Audit-Log und BR-Switch bleiben unverändert); ohne Handler bleibt die Zeile read-only und wird strukturiert abgelehnt. `writableRowKeys()` deckt damit automatisch alle handler-abgedeckten Provider-Zeilen ab. Tests: ProviderDelegatingWriterTest (Delegation, read-only-Fälle, einmalige Discovery, Service-Level writableRowKeys/apply), `php tests/run.php` grün.

## 0.7.5 (unreleased)

- Versions-Bump 0.7.4 → 0.7.5: Ohne Bump käme das JS nach den UI-Änderungen weiter aus dem Browser-Cache (altes main.js gegen neues Template — „Cannot set properties of null (setting 'innerHTML')“). Nächste UI-Änderungen immer mit Bump deployen.

- UI vereinfacht: Erststart in den Einstellungen (bei offenem Erststart nur dieser Tab aktiv, Rest disabled); Abweichungen-Tab entfernt (Diffs bleiben über Matrix-Badges, API und Export sichtbar); Baseline setzen/entfernen in der Snapshots-Ansicht; NEW-Zeilen mit schrägem Ecken-Banner an der Detailzelle; Blocker-Grund am NOT_APPROVED-Badge entfernt (für den BR-Switch zählen NOT_APPROVED und CHANGED gleich). MD/HTML-Export rendern die Hauptmatrix wie die Browser-Matrix (App-Abschnitte, Berechtigung | BR-Freigabe | Gruppenspalten, UI-Glyphen und -Legende).

## 0.7.4 (unreleased)

- Berechtigungen sind einzeln getrennt: Im Gruppen-Berechtigungsmodell V1 hat jede Zeile genau eine Operation (Vertrag fail-closed gegen kombinierte Operationen). Der Adapter projiziert pro Operation eine eigene Matrixzeile (z. B. „Eigene Sprechstunde lesen“ / „… schreiben“ / „… ausführen“) statt einer kombinierten Zeile „lesen/schreiben/ausführen“. DDEV-Verifikation (Snapshot pm-20261229215912-7bb2ed73): brsprechstundenbuch liefert die getrennten Zeilen, je mit X auf der Gremiengruppe. Tests: PermissionProviderAdapterTest angepasst, alle Suiten grün.

- UND-Zellen projizieren als einfaches X: Steht neben einer Gruppe eine weitere Bedingung (z. B. objektbezogene Einladung, app-lokale Admin-Freigabe), formuliert der Detailtext der Zeile das bereits — kein UND/& mehr in der Zelle, keine doppelte Bedingung in der ersten Spalte. Verifiziert per DDEV-Rescan: 0 UND-Zellen im Snapshot, z. B. brsprechstundenbuch »Eingeladene Bearbeiter«/Betriebsrat = X.

- Anzeige in der ersten Spalte (Detail) verschlankt: Die Bedingung wird nicht mehr als Bedingungs-Zeile wiederholt, da die Zeilenbeschreibung sie bereits enthaelt; nur die Quellzeile (Wirkung, Quelle, Sicherheit) bleibt. UND-Zellen rendern wieder als volles Wort UND statt des schmalen & (Legende angepasst).

- Recht entziehen bei Apps mit expliziter Gruppenliste (z. B. activity) reagierte nicht: `before_value`/`after_value` in `flz_pm_right_changes` waren varchar(255), der JSON-Gruppenliste (~800 Zeichen) war zu lang — der Audit-Insert schlug fehl (HTTP 500), nachdem der Writer die AppConfig bereits geändert hatte. Fix: Migration `Version000005Date202612290002` verbreitert beide Spalten auf TEXT; `RightChangeService::apply()` kapselt Writer + Audit-Insert zusätzlich in einer DB-Transaktion (Rollback bei Fehler, Recht und Audit bleiben atomar). Nach erfolgreichem grant/revoke wird automatisch ein Scan ausgelöst und der Zustand neu geladen: "Entziehen" schränkt die App auf die restlichen Gruppen ein — die Zelle zeigt danach sofort "-" statt des alten "X". Anzeige der Änderung als Kurzform „entzogen am 29.12.26 durch user“ / „gewährt am …“ (Overlay pro Zelle und Tab „Änderungen“) — die vollständigen Vorher/Nachher-Werte bleiben serverseitig im Audit-Log (jetzt TEXT). Tests: RightChangeServiceTest (Transaktion commit/rollBack, Fehler propagiert), `php tests/run.php` grün; DDEV-Verifikation per occ-Skript (Revoke IT bei activity: AppConfig und Audit-Eintrag konsistent).

## 0.7.3 (unreleased)

- Kürzel kommen aus flz_organization (2026-12-29, Simon): `GroupCatalogService` liest `shortLabel` aus dem Organisationssnapshot (Rollen + Identitätsgruppen via `identity_groups`) statt aus einer hartkodierten Map; die Map entfällt. `label` = Kürzel, `full_label` = Langform (unverändert). End-to-end per `occ permission-matrix:scan` verifiziert (Snapshot pm-20261229090418-2f3c73fd: BL, PDL, PFK, EB, DSB, BO, BO-Pflege, GF-AS …). Tests: GroupCatalogServiceTest (shortLabel aus Snapshot, DSB via identity_groups); `php tests/run.php`, `node tests/run-js.mjs` grün.

- Versions-Bump 0.7.2 → 0.7.3: Tooltip-Änderung nach dem 0.7.2-Deploy — ohne Bump käme das JS weiter aus dem Browser-Cache.

- Tooltip mit Langform für abgekürzte Gruppen (2026-12-29, Simon): Abgekürzte Gruppenköpfe (BL, PFK, DSB, Assistent*innen …) tragen die vollständige Bezeichnung als `title`-Tooltip — in der Matrix-Kopfzeile und in der Gruppenansicht; nicht abgekürzte Namen bekommen keinen Tooltip. `groupColumns()` reicht `full_label` jetzt an die normalisierten Spalten durch (vorher fiel es dort ab, deshalb erschien kein title). Test: render-smoke (title vorhanden bei Abkürzung, fehlt ohne); `node tests/run-js.mjs`, `php tests/run.php` grün.

## 0.7.2 (unreleased)

- Versions-Bump 0.7.1 → 0.7.2: Kurzlabels in den Spaltenköpfen kamen nach dem 0.7.1-Deploy hinzu — ohne Bump würden die JS-Assets weiter unter der alten Versions-URL gecacht.

- Kurzlabels in den Matrix-Spaltenköpfen (2026-12-29, Simon): `GroupCatalogService` liefert jetzt pro Katalogeintrag `label` (Kurzform für die schmalen gedrehten Spaltenköpfe) und `full_label` (Langform für Dialoge/Screenreader). Rollen werden über ihre semantischen Schlüssel abgekürzt (BL, stv. BL, BM, BO, EB, PDL, stv. PDL, PFK, GF-AS, GF-Digi, GF-Assistenz Digi, Stab-HR, Stab-QMB); Identitätsgruppen wie „Datenschutzbeauftragte“ → „DSB“; die Assistenzteam-Familie heißt „Assistent*innen“ (Langform „Filzmann Assistenzplanung · Assistenznehmer-Teams“). „Rolle · “-Präfix bleibt entfernt. `render.js` groupLabel() bevorzugt `full_label`, Spaltenköpfe und Filter zeigen die Kurzform. Hinweis: Die Labels leben im persistierten Snapshot — ein neuer Scan (Button „Scan“) ist nötig, damit die Kurzformen live erscheinen. Tests: GroupCatalogServiceTest (Kurzform + full_label + Familie), render-smoke (groupLabel liefert Langform, Header/aria Kurzform); `php tests/run.php`, `node tests/run-js.mjs` grün.

## 0.7.1 (unreleased)

- Versions-Bump 0.7.0 → 0.7.1: Scroll-Snap kam nach dem 0.7.0-Upgrade hinzu — ohne weiteren Bump würden die CSS/JS-Assets wieder unter der alten Versions-URL gecacht.

- Scroll-Snap gegen halb angeschnittene Matrixzeilen (2026-12-29, Simon): Der App-Shell-Scroller (`#permission-matrix-app`) trägt jetzt `scroll-snap-type: y proximity`, jede `tbody tr` (inkl. App-Überschriften) ist Snap-Ziel mit `scroll-snap-align: start` und `scroll-margin-top: var(--pm-header-height)`. `bindStickyMatrixHeader()` setzt `--pm-header-height` (effektive Kopfhöhe inkl. Label-Überstand) am App-Root und räumt sie im Cleanup wieder ab. Beim Scrollen rastet so nie eine halbe Zeile ohne Überschrift stehen — der ganze Block (Überschrift + Detailtext) scrollt weg; durch `proximity` bleibt das Scrollen weich. Tests: scroll-snap-smoke.cjs (CSS-Vertrag), sticky-app-heading-smoke (--pm-header-height gesetzt/entfernt), accessibility-contract (Root-Regel inkl. scroll-snap); `node tests/run-js.mjs`, `php tests/run.php`, UI-Consistency-Vertrag und JS-Laufzeitnachweis grün.

## 0.7.0 (unreleased)

- Versions-Bump 0.6.0 → 0.7.0: BR-Freigabe-Switch, getrennte BR-/DPO-Notizen und Änderungs-Overlay kamen nach dem 0.6.0-Deploy hinzu — ohne Bump liefert Nextcloud die JS/CSS-Assets weiter unter der alten Versions-URL aus dem Browser-Cache (Hard-Reload allein reicht nicht). Bump auf 0.7.0, damit `?v=` in den Asset-URLs wechselt.

- Fix: state() wendet BR-Freigaben jetzt bei jedem Aufruf erneut auf den letzten Snapshot an (2026-12-29, Simon: „Switch bei activity/app-api schaltet nicht“). Vorher wurde `applyApprovals()` nur beim Scan persistiert — ein bereits freigegebener row_key zeigte im UI weiter NOT_APPROVED, der Klick änderte sichtbar nichts. Test: ApiControllerAccessTest (state()-Snapshot trägt APPROVED, approved_row_keys geliefert); ohne Fix rot, mit Fix grün. `php tests/run.php` grün.

## 0.6.0 (unreleased)

- Versions-Bump 0.5.0 → 0.6.0: Die Matrix-UI-Änderungen seit 0.5.0 (gedrehte Header, Spalten 32px, UND→X-Projektion) brauchen den Bump, damit Nextcloud die App-Assets (CSS/JS) nicht aus dem Browser-Cache liefert.

## Unreleased

- BR-Freigabe als Switch + getrennte Notizen + Änderungs-Overlay (2026-12-29, Simon): (1) Spalte „Status“ heißt jetzt „BR-Freigabe“; für BR-Mitglieder rendert sie statt des Badges einen Switch (role="switch") — aus = Zelle rot, an = Zelle grün; andere sehen weiterhin das Badge. (2) Notizen sind getrennt: BR-Klärungsvermerke (neuer `BrRowNoteService`, AppConfig `br_row_notes`, Endpunkte `br_note#save/delete`, assertCanApprove) und DPO-Bewertungsnotizen (bestehend). Gegenseitige Einsicht read-only über ein „i“-Info-Icon in der Zeile. (3) DPO-Rechteänderungen setzen die Freigabe zurück (bestehend) und bleiben über `approved_row_times` nachvollziehbar: `RowApprovalService::changesSinceApprovals()` liefert Änderungen seit letzter Freigabe je Zeile; Zellen mit Änderungen zeigen ein Icon, das ein Overlay mit Datum + Änderung (grant/revoke, Vorher/Nachher, Actor) öffnet. state() liefert `br_notes`, `row_changes` und `cell_notes` jetzt auch für BR. Tests: BrRowNoteServiceTest, RowApprovalServiceTest (Zeitstempel + changesSinceApprovals), render-smoke (Switch, Zellfarben, Info-Icons, Änderungs-Icon), Contract-Routes (16 Schreibendpunkte); `php tests/run.php`, `node tests/run-js.mjs`, L10nCatalogContractTest, UI-Consistency-Vertrag und JS-Laufzeitnachweis grün.

- Nextcloud-Default-Zeilen ohne Aufschlüsselung (2026-12-29, Simon): Bei Kern-Apps mit Abdeckung „Nextcloud-Default“ entfällt in der Matrix die Zeile „1 Berechtigung / App-Verfügbarkeit / App-Nutzung“ — das ergibt sich aus der Abdeckung. App-Name, ID, Badge und Zellen bleiben; „Kein Detailadapter“ (Appstore/Custom ohne Adapter) behält die Detailzeilen. Umsetzung in render.js (`isNextcloudDefaultCoverage()`-Helfer, flache App-Zeile und aufklappbare Zeilen unterdrücken die Detail-Sublines). Test: render-smoke (flache Kern-App ohne Anzahl/Art/Detail, Deck behält sie); `node tests/run-js.mjs`, UI-Consistency-Vertrag und JS-Laufzeitnachweis grün.

- BR-Freigabe direkt am Matrix-Zeilenlabel (2026-12-29, Simon): Bisher war die Freigabe einer Zeile nur abgeleitet (Diff gegen Baseline) und der „Schalter“ die Baseline-Verwaltung (nur DPO/Admin). Jetzt können Betriebsratsmitglieder die Freigabe direkt am Status-Label der Zeile umschalten (neuer Endpunkt `POST /api/row-approval`, CSRF-geschützt, `assertCanApprove` = Mitglied der BR-Gruppe; DPO-Rechteänderungen setzen die Freigabe der betroffenen Zeile zurück). Persistenz als JSON-Liste in AppConfig `approved_row_keys`; neuer `RowApprovalService` (setApproval/reset/applyApprovals, Audit `row.approval`), `ScannerService` wendet Freigaben nach dem Baseline-Abgleich an. UI: Status-Badge wird für BR-Mitglieder zum Button (Zeile freigeben / Freigabe zurücknehmen), `state()` liefert `can_approve` + `approved_row_keys`. Tests: RowApprovalServiceTest, render-smoke (Toggle-Button), ApiControllerAccessTest, AdminWriteContract-Routes/ProviderConsumer (neuer Schreibendpunkt), PageControllerAdminAccessTest; `php tests/run.php`, `node tests/run-js.mjs`, L10nCatalogContractTest, UI-Consistency-Vertrag und JS-Laufzeitnachweis grün.

- Rollen-Präfix entfernt (2026-12-29, Simon): Gruppen aus dem Organisationsvertrag hatten je nach semantischem Typ ein Präfix („Rolle · …“, „Bereich · …“) — inkonsistent zu den übrigen Gruppen. `GroupCatalogService` setzt das Präfix für Rollen jetzt leer, das Label ist nur noch der kanonische Rollenname (z. B. „Büroleitung“); Bereiche behalten „Bereich · …“. Test: GroupCatalogServiceTest (Label ohne Präfix, Bereich-Präfix bleibt); `php tests/run.php`, `node tests/run-js.mjs` grün.

- Matrix-Dichte und Scroll-Verhalten (2026-12-29, Simon): (1) Gruppen-Spalten sind nur noch 28px breit (quadratische Header-Zelle, Höhe = Breite; 22px war zu gedrängt und die gedrehten Label schnitten an der linken oberen Ecke der Spalte an — Anker jetzt bei `left: calc(50% + 5px)`, damit der Text besser zur Spalte passt) und die Zellen-Padding horizontal auf 2px reduziert. Damit die Spalten trotz voller Fensterbreite exakt 28px bleiben (statt den Überschuss auf alle Spalten zu verteilen), rendert die Matrix-Tabelle per `table-layout: fixed` mit `width: 0` — effektive Breite = Summe der Spalten (230px Berechtigung + 120px Status + 28px je Gruppe), weniger horizontales Scrollen. Im Headless-Chrome gemessen: Gruppenspalte 29px inkl. Border. (2) `fitRotatedGroupHeaders()` setzt zusätzlich `padding-right` auf denselben Überstand — sonst schneidet der Scroll-Wrapper (`overflow-x: auto`) das letzte gedrehte Label am rechten Tabellenrand ab; im Headless-Chrome verifiziert: 0 abgeschnittene Label oben und rechts. Test: rotated-header-smoke (padding-right + Cleanup). (2b) Weiße Dreiecke über den Label-Anfängen („Rolle“ — das zweite „l“ war überdeckt): Jedes 45°-Label überlappt am unteren Ende die weiß hinterlegte Nachbar-`th`, die später im DOM liegt und deshalb das Label übermalte. Gruppen-Kopfzellen (`th.pm-group-col`) sind jetzt transparent; die Deckung der Kopfzeile übernimmt der Backdrop-Streifen (gepinnt, z-index 3) bzw. der Wrap-Hintergrund (unge pinnt) — die linke Sticky-Spalte behält ihren deckenden Hintergrund. Im Headless-Chrome verifiziert: `background` der Gruppen-Kopfzellen `rgba(0,0,0,0)`. (3) Die gepinnte Kopfzeile bekommt einen deckenden Hintergrund: `thead th` mit eigener (höher spezifischer) Hintergrundfarbe plus ein Backdrop-Streifen (`::before` am Scroll-Wrapper), den `bindStickyMatrixHeader()` per `--pm-header-dy/-strip-height/-strip-width` hinter die Kopfzeile inkl. Überstand der gedrehten Label setzt — Content scrollt nicht mehr sichtbar durch die Header-Lücken. (4) App-Überschriftenzeilen mit mehreren Berechtigungen klemmem beim vertikalen Scrollen direkt unterhalb des Tabellenkopfs (neuer Geometrie-Helfer `appHeadingOffset()`, Klemmung am Abschnittsende, Klasse `pm-app-heading-pinned` mit z-index 4 unterhalb des Kopfs). Tests: `tests/js/sticky-app-heading-smoke.cjs` (Helfer-Grenzfälle + gepinnte/rückgesetzte App-Überschrift + Backdrop-Vars via Fake-DOM); `node tests/run-js.mjs` grün.

- Gedrehte Matrix-Header (2026-12-29, Simon): Gruppen-Spaltenköpfe sind quadratisch — Höhe = Breite (48px) — und 45° gegen den Uhrzeigersinn gedreht; das Label läuft per `nowrap` in voller Länge diagonal in die Nachbarzellen hinein (overflow: visible), sodass die Überschriften aneinanderliegen und nichts oben abgeschnitten wird (`fitRotatedGroupHeaders()` setzt am Scroll-Wrapper das nötige `padding-top`, reiner Geometrie-Helfer `rotatedGroupHeaderPadding()`; Nachmessung bei Resize/Schrift-Loading). Keine runden Ecken mehr (Header-Zellen und Tabellen-Wrapper `border-radius: 0`). Erster Stand clippte die Label oben (Formel berücksichtigte die Label-Höhe nicht) — im Headless-Chrome gegen echtes render.js/CSS gemessen und korrigiert: längstes Label jetzt vollständig sichtbar. Label-Verankerung auf der horizontalen Mitte der eigenen Spalte (`left: 50%`), damit jede Überschrift direkt über ihrer Spalte beginnt. UND-Zellen rendern als schmales `&` (neuer `cellGlyph()`-Helfer; Tooltip/aria-label und Exporte behalten „UND“), damit voll aufgeklappte Spalten nicht breiter werden; Legende angepasst. Tests: `tests/js/rotated-header-smoke.cjs` (Padding-Helfer inkl. Label-Höhe + DOM-Fit + Cleanup + No-Op), render-smoke-Assertions für `&`-Zelle und Legende; `node tests/run-js.mjs`, `php tests/run.php`, L10nCatalogContractTest, UI-Consistency-Vertrag und JS-Laufzeitnachweis grün.

- Doppelformulierung entfernt (2026-12-29, Simon): `UND(Gruppe, self)` projiziert jetzt als plain `X` und das Residuum „Eigene Person oder eigenes Objekt“ entfällt — das Zeilenlabel („Eigene …“) trägt die Own-Only-Semantik bereits. Umsetzung: `AccessCondition::describeResidual()` deckt `self` ab, sobald im selben UND eine Gruppe/nextcloud-admin steht (reines `self` ohne Gruppe behält seinen Text); `PermissionProviderAdapter::groupProjection()` liefert `X` statt `AND`, wenn neben Gruppen nur `self` steht (reine Gruppen-UNDs bleiben `AND`/`&`, UND mit object-invite/app-admin-grant bleibt UND + Residuum). Gilt providerübergreifend (alle Apps) und fließt konsistent in UI und Exporte. Tests: AccessRuleTest (mixed → leeres Residuum, self-only → voller Text), PermissionProviderAdapterTest (`['X','-']`, leeres Residuum), ExportServiceTest (kein Residuum in CSV/MD, Zelle X), render-smoke (Fixture + Assertion). `php tests/run.php`, `node tests/run-js.mjs` grün.

- Gedrehte Header nachgebessert (2026-12-29, Simon): (1) Erstes Öffnen nach Reload war zu flach — `fitRotatedGroupHeaders()` misst jetzt zusätzlich nach `document.fonts.ready` und `window.load` nach (neuer Helfer `groupHeaderExtent()` = Zellhöhe + Überstand). (2) „7 Gruppen“ steht inline in derselben Zeile wie der Familienname (CSS `display: inline`), die Nachbar-Überschrift überdeckt es nicht mehr. (3) Beim vertikalen Scrollen lief Content unter den Überschriften durch — `bindStickyMatrixHeader()` klemmt jetzt an der effektiven Header-Höhe (48px Zelle + padding-top des Wraps), damit die gepinnte Kopfzeile die vollen Label fasst; `drawMatrix()` ruft `fitRotatedGroupHeaders` vor dem Sticky-Binding auf. Verifiziert im Headless-Chrome gegen echtes render.js/CSS inkl. Scroll-Simulation (gepinnt: 0 abgeschnittene Label, minHeadTop = App-Root-Top). Tests: rotated-header-smoke (Extent-Helfer, fonts.ready-Wiring), render-smoke (Klemmung mit padding-top: translateY(388px)). `node tests/run-js.mjs`, `php tests/run.php`, L10nCatalogContractTest, UI-Consistency-Vertrag und JS-Laufzeitnachweis grün.

- Header-Messung gegen verstecktes Tab-Panel abgesichert (2026-12-29, Simon): Beim Start ist der Tab „Übersicht“ aktiv, das Matrix-Panel `hidden` — das erste `drawMatrix()` maß daher 0px und setzte kein `padding-top` (Header wirkte abgeschnitten, Pinning griff nicht richtig). `fitRotatedGroupHeaders()` hängt jetzt einen ResizeObserver an Wrap und thead: Sobald das Panel sichtbar wird, wird erneut gemessen. Reproduziert und verifiziert im Headless-Chrome (Panel hidden → einblenden → padding-top 134px; gescrollt: 0 abgeschnittene Label). Test: rotated-header-smoke (ResizeObserver-Wiring inkl. Cleanup). `node tests/run-js.mjs` grün.

- Matrix-Spalten verschlankt + Stacking gefixt (2026-12-29, Simon): Gruppen-Spaltenköpfe jetzt 32×32px (statt 48px), Zellen (`td.pm-cell`) kompakter (padding 7px 4px, zentriert) — deutlich weniger Horizontal-Scroll, die gedrehten Überschriften liegen dichter aneinander. „7 Gruppen“ (längstes Label) treibt das padding-top der Kopfzeile und bleibt vollständig sichtbar. Stacking: `.pm-table-wrap` eigener Stacking-Context (`position: relative; z-index: 0` + Hintergrund), gepinnte Kopfzellen `z-index: 5` über allen Körperzellen — die gedrehten Label laufen nicht mehr über Shell-Inhalte darüber. Verifiziert im Headless-Chrome (10 Spalten in 1600px ohne Scroll; gescrollt 0 Clipping). `node tests/run-js.mjs`, `php tests/run.php`, L10nCatalogContractTest, UI-Consistency-Vertrag und JS-Laufzeitnachweis grün.

- UI-Fixes (2026-12-29, Simon): (1) de/de_DE-l10n-Kataloge waren nicht Identity — 35 Schlüssel lieferten englische Texte (u. a. der Recht-ändern-Dialog); jetzt deutsch. (2) Der Grant/Revoke-Dialog zeigt statt des Roh-Schlüssels (`family:...`) das menschenlesbare Gruppen-Label (neuer `render.groupLabel()`-Helfer); die Assistenzteam-Familie heißt jetzt kurz „Assistenten“ (`GroupCatalogService`). (3) Matrix-Header: Gruppen-Spaltenköpfe sind 45° gegen den Uhrzeigersinn gedreht (`th.pm-group-col` + `rotate(-45deg)` am Button; die sticky-Verschiebung bleibt am th), die Tabelle wird nicht mehr auf volle Breite gezogen (`#pm-matrix-table { width:auto }`), Statusspalte schmal. Tests: render-smoke (pm-group-col, groupLabel), GroupCatalogServiceTest (Label „Assistenten"), ExportServiceTest; PHP/JS/l10n, UI-Consistency-Vertrag und JS-Laufzeitnachweis grün; Parent-l10n-Gate für diese App sauber.

- Gruppen-Berechtigungsmodell V1 konsumiert (flz_shared 0.10.0, systemweit beauftragt 2026-12-29, Simon): `PermissionProviderResult` traegt additiv ein optionales serialisiertes Modell (`groupPermissionModel`, Array-Form des flz_shared-Vertrags `flz_shared/group-permission-model`); `PermissionCondition::fromArray()` ergaenzt (additiv, fail-closed); `PermissionProviderAdapter` wandelt jede own/group/foreign-Zeile in eine Matrixzeile um (Operationen als Berechtigungsart, z. B. „lesen/schreiben/löschen“, Scope maschinenlesbar in der Regel, Zellenprojektion wie bestehende Regeln; unbekannter Scope/Operation/Version -> fail-closed UNKNOWN-Zeile, nie Fantasie-Recht). Vendor-Bundle auf flz_shared 0.10.0 neu gebaut. Tests: `PermissionProviderAdapterTest` (own/group/foreign-Zeilen + Negativfall), l10n-Kataloge ergaenzt. `php tests/run.php`, `node tests/run-js.mjs`, `L10nCatalogContractTest` exit 0.

- Store-Zertifikat (2026-12-28): Zertifikats-PR nextcloud/app-certificate-requests#1571 gemerged 2026-12-10T16:20:07Z (mgallien); `flz_permission_matrix.crt` aus upstream master nach `~/.nextcloud/certificates/` geholt (SHA-256 `a16b6f546e9d427120c86743be0b09ad81a397b0fdc80105cec9361c01c66d93`) und verifiziert — CN=flz_permission_matrix, Issuer NC Code Signing Intermediate, gültig bis 2037-03-17, key↔cert-Pubkey-Match OK. Signierter Store-Kandidat und Upload folgen nach Freigabe (MKT-PM-02).

- DPO-Erststart (BPM-DPO-FIRSTSTART, 2026-12-28): Neuer `DpoSetupService` + `DpoSetupController` (`GET/POST /api/dpo-setup`, Domäne `config` des AdminWriteContract V1, additiv; CSRF am Schreibendpunkt, `assertCanManage` + Opt-in + Audit). Kanonische Gruppe `Datenschutzbeauftragte`, app-lokale Pinne `dpo_group`, `first_start_done`; Modi: `select` (vorhandene Gruppe pinnen), `spawn` (kanonische Gruppe idempotent via flz_shared `GroupProvisioningService::ensureGroups` anlegen + pinnen), `defer`. State auch in `api#state`/`page#index` (`dpo_setup`), DPO-Block im Erststart-Tab (`renderDpoSetup`, `bindDpoSetup`), l10n-Kataloge ergänzt. TDD: `DpoSetupServiceTest` (9 Fälle inkl. Ablehnung fehlender/ungültiger Gruppen, Idempotenz, Defer ohne Spawn) und `DpoSetupControllerTest` (403-Deny, 400 ohne Opt-in, 400 rejected, erfolgreicher Spawn mit Audit); Vertragstests `AdminWriteContractRoutesTest`/`AdminWriteContractProviderConsumerTest` auf zehn Schreibendpunkte erweitert. `php tests/run.php` und `node tests/run-js.mjs` exit 0.

- Zell-Bewertungen (BPM-CELL-EDIT, 2026-12-28): Matrixzellen bleiben read-only (Ist-Rechte aus Scans); editierbar sind ausschließlich app-eigene Bewertungs-Notizen pro Matrixzeile. Neue Tabelle `flz_pm_cell_notes` (Zeilenschlüssel = `MatrixRow::key()`, Notiz ≤ 2000 Zeichen, `updated_by`/`updated_at`), additive idempotente Migration `Version000003Date202612280001` mit Versions-Bump 0.3.0→0.4.0. Neuer `CellNoteService` + `CellNoteController` (`GET /api/cell-notes`, `POST /api/cell-note`, `DELETE /api/cell-note/{rowKey}`) unter neuer AdminWriteContract-Domäne `cell_note` (additiv, V1-kompatibel): `assertCanManage`, CSRF am Schreibpfad, Opt-in, Audit mit Alt-/Neuwerten. Notizen in `api#state` als `cell_notes` (nur `can_manage`); UI: Notiz-Button je Matrixzeile (`pm-cell-note`, nur `canManage`) mit Dialog-Editor in `main.js` (`api.saveCellNote`/`api.deleteCellNote`). TDD: `CellNoteServiceTest`, `CellNoteControllerTest` (403-Deny, 400 ohne Opt-in, 400 rejected, Save/Delete mit Audit), Vertragstests auf zwölf Schreibendpunkte und fünf Domänen erweitert; L10nCatalogContractTest grün (fehlende DPO-Schlüssel nachgezogen). `php tests/run.php`, `node tests/run-js.mjs`, `tests/Ui/L10nCatalogContractTest.php` exit 0.

- Rechteänderungen mit BR-Prüfpfad (BPM-RIGHT-CHANGE, 2026-12-29, beauftragt Simon 2026-12-28): Die DPO kann Rechte gewähren/entziehen — `POST /api/right-change` (neue AdminWriteContract-Domäne `right_change`, additiv V1-kompatibel; `assertCanManage` + CSRF + Opt-in + Audit). Die Ist-Änderung läuft über eine Writer-Registry (`RightWriterInterface`); erster Writer `AppGroupWriter` für App-Gruppenrechte über die native AppConfig-Ablage `enabled` der jeweiligen App. Zeilen ohne Writer werden strukturiert mit 400 abgelehnt, nichts wird geändert. Jede erfolgreiche Änderung wird revisionssicher in `flz_pm_right_changes` festgehalten (row_key, Objekt, Gruppe, grant/revoke, Vorher/Nachher, Actor, Zeitstempel) — Migration `Version000004Date202612290001`, Versions-Bump 0.4.0→0.5.0. BR-Prüfung: neuer Tab „Änderungen“ mit Von/Bis-Zeitraumfilter, lesbar für alle View-Berechtigten (`GET /api/right-changes`, `assertCanView`); Grant→Revoke-Sequenzen je Zeile+Gruppe innerhalb des Zeitraums werden markiert. UI: schreibbare Zellen (nur `can_manage`, `writable_rows` aus `api#state`) mit Grant/Revoke-Dialog. TDD: `AppGroupWriterTest`, `RightChangeServiceTest` (inkl. No-Writer-Ablehnung und No-Op-Fälle), `RightChangeControllerTest` (403/400-Opt-in/400-not-supported/erfolgreich mit Audit); Vertragstests auf 13 Schreibendpunkte und 6 Domänen erweitert. AGENTS.md angepasst (Entscheidung Simon 2026-12-28): Die DPO legt alle Rechte fest, die native Administration nicht mehr über diese App. `php tests/run.php`, `node tests/run-js.mjs`, `L10nCatalogContractTest` exit 0.

- Matrix-Spalten zusammengelegt (2026-12-29, Simon): „Berechtigung“, „Detail“ und „Art“ sind eine Spalte — Objekt, Typ, Art und Detail/Regeln stehen gemeinsam in der Zeilenüberschrift; App-Trennung und Aufklappbarkeit bleiben. Außerdem DI-Fix: `RightWriterRegistry` wird in `Application.php` explizit mit dem `AppGroupWriter` registriert (Auto-Wire lieferte zuvor ein leeres Writer-Array, daher war `writable_rows` leer und die Bearbeiten-Affordanz in der Matrix unsichtbar). `node tests/run-js.mjs` und `php tests/run.php` exit 0.

- Familienansicht korrigiert (2026-12-29, Simon): In der Modus-„Gruppenfamilie“ (Summary) erscheint jede Familie — Assistenz-Teams, EB-Rollen, gemischte Kombinationen gleichermaßen — als GENAU EINE aggregierte Spalte; die einzelnen Teams/Büros sind dort keine eigenen Spalten mehr. Aggregation bleibt prüfbar: gleiche Werte bleiben unverändert, Teilbelegung als `X (n/m)`, Konflikte als `gemischt (n/m)`, Rohwerte je Gruppe im Tooltip/aria-label. Einzelgruppen bleiben über den Modus „Einzelgruppen“ (Rohmatrix) sowie im Gruppen-Tab über „Rohgruppen anzeigen“ erreichbar. Export (Markdown/HTML) aggregiert die Hauptmatrix identisch; die Rohmatrix bleibt vollständig. `js/modules/render.js`, `lib/Service/ExportService.php`, Tests angepasst; `node tests/run-js.mjs`, `php tests/run.php`, `L10nCatalogContractTest` exit 0.

- FR-02 Teil 4 (2026-12-20): Öffentlicher V1-Handshake vollständig — neue `lib/PublicApi/V1/Contract.php` (APP_ID/VERSION `1.0`/`supports()`), `ProductFamilyCapability` deklariert additiv `version = Contract::VERSION`; bestehende Vertragskonstanten (`CONTRACT_VERSION`) an `Contract::VERSION` gekoppelt. Test: `tests/Contract/ProductFamilyCapabilityV1ContractTest.php` (Handshake, Version im Payload, exakte V1-Schlüsselmenge); PHP-Suite grün.

- DP-10 Lifecycle ergaenzt (2026-12-19, ADR 0003 Erweiterung Owner-/Source-of-Truth-Matrix): Die schreibende Matrix-Oberflaeche erhaelt den fehlenden Lifecycle-Schritt „Entfernen“ — neuer Schreibendpunkt `DELETE /api/baseline` (`api#clearBaseline`, Domäne `baseline`), serverseitig deny-by-default (`AccessService::assertCanManage`), CSRF-geschützt (kein `NoCSRFRequired`), mit explizitem Opt-in (`AdminWriteService::assertOptIn`, keine truthy-Koercion) und Audit-Eintrag inkl. Alt-/Neuwert (`api.baseline.clear`). `AdminWriteContract::WRITE_ROUTES['baseline']` wirbt additiv `POST ... | DELETE ...` (VERSION und Domänen bleiben V1-kompatibel, ADR 0005); DC-01 Demo-Pack bleibt außerhalb des Vertrags. UI: „Baseline entfernen“ im Verwaltungs-Overlay (`data-manage-action="baseline-clear"`) und als Header-Button (`pm-clear-baseline`, nur `can_manage`); `api.clearBaseline()` als DELETE mit `opt_in=true`. TDD Red-Green: `tests/unit/AdminWriteLifecycleTest.php` (Allow/Deny/Manipulations/Lifecycle inkl. Fremdobjekt-404 und idempotentem Entfernen) und `tests/unit/AdminWriteContractProviderConsumerTest.php` (Provider: Vertrag↔Routen inkl. DELETE; Consumer: Opt-in-Deny je Domäne + Audit-Detailform); `AdminWriteContractRoutesTest` auf neun Schreibendpunkte erweitert; JS-Smokes `api-smoke.cjs`/`manage-overlay-smoke.cjs` ergänzt; l10n `en`/`en_GB` um die zwei neuen UI-Texte ergänzt. `php tests/run.php` und `node tests/run-js.mjs` grün.

- DC-01 Demo-Content neu aufgesetzt: `PermissionMatrixDemoPackService` implementiert den flz_shared-Vertrag V1 `DemoContentPackInterface` (Pack-ID `flz_permission_matrix-demo`, AppConfig-Status `demo_content_active`) und legt ausschliesslich synthetische Demo-Daten an — die Demo-Gruppe `flz-demo-matrix` mit den Demokonten `flz-demo-matrix-reviewer` und `flz-demo-matrix-viewer` über `DemoAccountProvisioningService` (gemeinsame Suite-Registry). `cleanup()` ist idempotent und fasst Fremddaten nicht an. DP-10 wird nicht vorweggenommen: Das Pack schreibt keine Matrixzellen, Snapshots oder Adminfreigaben. Dazu `DemoAdminController` (serverseitiger Admin-Check, CSRF, `confirmed===true` sonst 400, 403 für Nicht-Admins; Routen `POST /api/admin/demo-pack/install|cleanup`), occ-Commands `permission-matrix:demo:seed`/`permission-matrix:demo:cleanup`, `DemoContentStateChangedListener` (Event → `setActive()` 1:1) und eine Demo-Sektion in der Admin-Oberflaeche (Statusanzeige, bestätigte Install/Cleanup-Buttons, aria-live). Vendor-Bundle `vendor/flz-shared` neu gerollt (flz_shared 0.9.3 inkl. `DemoContent`/`Event`, Lock aktualisiert). TDD: `tests/unit/DemoPackContractTest.php`, `DemoAdminControllerTest.php`, `DemoContentStateChangedListenerTest.php`, `DemoRegistrationContractTest.php`, `tests/js/admin-demo-smoke.cjs`; `AdminWriteContractRoutesTest` um die Demo-Schreibendpunkte erweitert (CSRF + Admin-Check, keine AdminWriteContract-Domäne).

- BR-Gruppen-Erkennung: eigene Namensmuster entfernt; `BrGroupConfigService` nutzt den kanonischen `BrRoleGroupDetector` (flz_shared 0.6.0) für Kandidaten (organization zuerst, dann name-match). Ausgabeform unverändert. Vendor-Bundle auf 0.6.0 aktualisiert.

- BPM-FOLDER-RIGHTS evaluiert (2026-12-08): neuer `ExternalStorageAdapter` (files_external) und präzisierter `FilesAccessControlAdapter` — NC 33–35 hat keinen öffentlichen OCP-Vertrag für ACL-Regeln/External-Mounts, daher fail-closed UNKNOWN (confidence low, PARTIAL) mit sichtbarem Warning statt behaupteter Rechte; deaktiviert leer. Registriert in `MatrixBuilder`; Test `tests/unit/FolderRightsAdaptersTest.php` (aktiv/deaktiviert, UNKNOWN, Zellen `?`, supports); PHP-/JS-Suiten grün.
- BPM-ORGANIZATION-V1-LIFECYCLE bestanden (2026-12-08, beauftragter Runtime-Lauf auf NC 34.0.6 in isolierter DDEV-Instanz): Fresh Install mit Provider (org VALID, BR valid), Deaktivierung/Entfernung von flz_organization (org MISSING, semantische Gruppen UNKNOWN/leer, BR-Zugriff verweigert, Matrix/Scan/UI/API verfügbar), Reinstall (VALID). Runner `tests/organization-lifecycle-nc34-ddev.sh`, Evidence `docs/compatibility-evidence-2026-12-08.md`. BPM-NC-COMPAT bestanden (RC=0, 2026-12-08): volle Matrix fresh 33/34/35/36 + Upgrades 33→34/34→35/35→36 über alle 18 Apps grün; deklarierte Range 33–35 voll nachgewiesen, NC36-master als Ceiling grün. Evidence `docs/compatibility-evidence-2026-12-08.md` + `work/evidence-rc-20261208/`.

- DP-10 BPM-WRITE-UI vervollständigt (2026-12-08): Das Verwaltungs-Overlay bündelt jetzt alle fünf schreibenden Aktionen — Scan, Baseline, BR-Gruppen (Erststart-Tab), Einstellungen und Admin-Freigaben; `manage-overlay.js` routet `br-setup` auf den Erststart-Tab. JS-Smoke `manage-overlay-smoke.cjs` deckt alle Overlay-Aktionen inkl. Baseline und BR-Gruppen ab. Serverseitig erzwingen alle Schreibendpunkte unverändert das explizite Opt-in (`AdminWriteService::assertOptIn`) plus Audit mit Alt-/Neuwerten.

- Calendar-Adapter (DP-06, nur öffentliche OCP-Verträge): `lib/Adapter/CalendarAdapter.php` projiziert native Kalenderrechte über `OCP\Calendar\IManager::getCalendarsForPrincipal` + `ICalendar::getPermissions` — eine Zeile je Kalender des Principals (READ-Bit entscheidet NEW/UNKNOWN, Gruppenzellen `?` weil Shares über IManager nicht auslesbar), Datenschutzgrenzen-Zeile „Termininhalte“ sowie explizite Share/Public-Link-Zeile `UNKNOWN` mit Vollständigkeitsgrenzen-Warnung; max. 50 Kalenderzeilen + Truncation-Warnung. Registriert in `MatrixBuilder` und `AdapterCatalogService` (`calendar` jetzt implementiert, aus `unsupportedApps` entfernt). TDD: `tests/unit/CalendarAdapterTest.php` (Red→Green); `GenericAppAdapterTest` angepasst. PHP-/JS-Suiten grün.
- Browser-Bundle `js/shared` auf `flz_shared` 0.4.0 neu gebaut (Lock inkl. `tabs.js`, `l10n.js`, `pdfjs-loader.js`; Rebuild via `php scripts/build-app-bundle.php --app-id=flz_permission_matrix --app-namespace=FlzPermissionMatrix --component=browser --target=.../js/shared` aus `flz_shared`).
- B-api: `js/modules/api.js` nutzt fuer den Transport `shared.api.ApiClient` (`window.OCA.FlzPermissionMatrix.Shared.api`, Template lädt `shared/api-client` vor `modules/api` in `index.php` und `admin.php`). Endpoint-Methoden `window.PermissionMatrix.api.*` bleiben; `post()` sendet weiterhin form-urlencoded (`URLSearchParams`-Body, Content-Type via `options.headers`), die `data.ok === false`-Prüfung bei 200-Antworten bleibt in der Fassade, die übersetzte Fallback-Meldung liefert die `errorMessage`-Option. Neuer Smoke `tests/js/api-smoke.cjs`.
- B-esc: lokale `esc()`-Kopie in `js/modules/render.js` entfernt; HTML-Escaping kommt aus `shared.ui.esc` (Template lädt `shared/ui` vor `modules/render`). `render-smoke.cjs` lädt das Bundle entsprechend.
- B-tabs: Tab-Logik in `js/main.js` durch `shared.ui.Tabs` (`tablistSelector: '.pm-tabs'`) ersetzt (Template lädt `shared/tabs` vor `main.js`). Verhalten identisch: Klick, ArrowLeft/ArrowRight/Home/End inkl. Fokus sowie ArrowUp/ArrowDown (Ergänzung im Tablist-Listener, da `shared.ui.Tabs` nur horizontal abdeckt), `aria-selected`/`tabindex`-Roving, Panel-`hidden` und CSS-Klasse `.active` (über `onChange`). Vertragstests (`accessibility-contract.cjs`, `shared-bundle-runtime-smoke.cjs`) auf Bundle 0.4.0/Dateiliste/`tabs.js` angepasst.
- Migration auf das zentrale Kategorie-A-Modul `SuiteNavigation` aus `flz_shared` 0.5.0 (orgsuite-SuiteMenuCapability-Consumer-Regel Simon 2026-12-01): Vendor-Bundle `vendor/flz-shared` neu gebaut (Lock-Version 0.5.0, inkl. `SuiteNavigation/StandaloneNavigationListener` und `SuiteMenuReader` mit korrekter NC-Schnittstelle `OCP\INavigationManager`, `TYPE_APPS === 'link'`). `lib/Listener/StandaloneNavigationListener.php` ist jetzt eine dünne Subklasse des Vendor-Listeners (app-lokal nur App-ID `flz_permission_matrix`, Suite `flz` und der exakte Navigationseintrag: id/app `flz_permission_matrix`, Order 85, Name „Berechtigungsmatrix“, Route `flz_permission_matrix.page.index`); die DI-Registrierung in `Application.php` übergibt die Parameter inkl. `OCP\Capabilities\ICapabilitiesManager` (mit Fallback auf leere Capabilities) für den Vendor-`SuiteMenuReader`. Ein app-lokaler `SuiteMenuGateway` existierte nicht. Tests auf die Vendor-Klassen umgebogen (`tests/unit/StandaloneNavigationListenerTest.php` mit allen Szenarien inkl. `menu_apps.flz`-Fallback und exaktem Entry-Vergleich); `php tests/run.php` und `node tests/run-js.mjs` grün.
- Sicherheitskorrektur: CSV-Exporte neutralisieren Formelpräfixe in
  Gruppenüberschriften und allen Datenzellen mit einem vorangestellten
  Apostroph. Das ursprüngliche Snapshot-/JSON-Datum bleibt unverändert; die
  CSV-Darstellung ist ausdrücklich für die passive Tabellenansicht bestimmt.
  CSV-Anführungszeichen werden durch Verdopplung codiert; Backslashes bleiben
  wörtlich, damit fremde Werte keine zusätzlichen Zellen erzeugen.

- App-eigenen öffentlichen PermissionProvider aus dem bestehenden
  Rechteadapter abgeleitet und nativ registriert. Sechs Rechte und ihre
  Deny-/Partial-Grenzen bleiben erhalten; der lokale Matrixaufbau vermeidet
  die doppelte Aufnahme dieser Projektion.
- Vollständige leere Providerinventare werden nicht mehr als unvollständig
  gewarnt; explizit partielle Ergebnisse bleiben sichtbar unvollständig.

- FR-06: Die private Groupfolders-22.x-Ausnahme (Adapter, Sources, Provider,
  Quellgate-Skript) wurde entfernt; `groupfolders`/`files_groupfolders` sind
  wie andere fremde Apps über den GenericAppAdapter sichtbar `UNSUPPORTED`.

- min-version auf Nextcloud 33 angehoben: NC 29–32 sind offiziell EOL (25.11.2026); der RC-Kompatibilitätsgate zeigte auf NC 29 eine nicht vorhandene private API (`AppManager::getEnabledApps()`).
- L10N-Migration (ZM-06): sichtbare Texte über Nextcloud-l10n (deutsche Quelltexte, Kataloge `l10n/en.*` + `l10n/en_GB.*`), inkl. `tests/Ui/L10nCatalogContractTest.php` und `docs/l10n-inventory.md`.

- Organisationsproviderfehler werden mit ihrer technischen Exceptionklasse
  protokolliert; Exceptionobjekt und interne Details gelangen nicht ins Log.
  Der bestehende Verhaltenstest wurde dafür zuerst rot und nach der Korrektur
  grün ausgeführt.
- Der Adminzugriffs-Smoke ordnet seine VM-Ausführung über den absoluten Pfad
  der gelesenen JavaScript-Datei der Coverage zu.
- Organisationsidentität und App-Rechte sind getrennt: Die kanonische
  BR-Mitgliedergruppe aus dem öffentlichen
  `OCA\\FlzOrganization\\PublicApi\\V1`-Organisationssnapshot erhält
  unveränderlich Matrix-, Export- und manuelle Scanrechte;
  `Datenschutzbeauftragte` erhalten zusätzlich Baseline- und
  Konfigurationsrechte. Fehlende, deaktivierte, inkompatible oder ungültige
  Providerstände erteilen fail-closed keine BR-Rechte.
- Die technische App-Konfiguration ist für Datenschutzbeauftragte im eigenen
  semantischen Einstellungstab erreichbar; der native Adminbereich verwendet
  dasselbe Formular und keine zweite Konfigurationsquelle.
- Für breite Matrizen bleibt der synchronisierte horizontale Scroll-Track im
  sichtbaren Matrix-Viewport fokussierbar; das Abnahmeformular beschreibt die
  Prüfung kleiner Viewports, Tastaturfokus sowie kombiniertes Scrollen.
- Technische App-Identität auf `flz_permission_matrix` und
  `OCA\\FlzPermissionMatrix` umgestellt. App-eigene Tabellen und Indizes
  verwenden für den vereinbarten Fresh-Install-Neustart das Präfix `flz_pm`;
  die sichtbare Filzmann-Produktbezeichnung bleibt erhalten.
- Temporäre fachliche Adminfreigaben aus dem technischen Adminbereich in den
  rollenabhängigen App-Einstieg verschoben. Nur Mitglieder von
  `Datenschutzbeauftragte` können die Historie lesen und für aktuelle native
  Administrationskonten höchstens 24 Stunden gültige Freigaben erteilen oder
  widerrufen; native Administration allein bleibt ohne Steuerungsrecht.
- DPO-Freigaberechte, Audit-/Art.-15-Projektion und Processing-Metadaten an
  die serverseitig getestete Allow-, Deny- und Manipulationspolicy angepasst.
- App-eigenen Processing-Metadata-Katalog für Snapshot/Matrix, Export, Audit
  und temporäre Adminfreigaben über den optionalen V1-Vertrag des
  Datenschutz-Centers veröffentlicht.
- Organisationsconsumer vom bisherigen LocalBase-Vertrag auf den öffentlichen
  `OCA\\FlzOrganization\\PublicApi\\V1`-Vertrag umgestellt. Semantische Rollen,
  Bereiche und die kanonische BR-Mitgliedergruppe stammen damit aus demselben
  validierten Snapshot.
- Die optionale Providerklasse wird erst nach Aktivierungs-, Versions- und
  Klassenprüfung über `OCP\\Server` aufgelöst. Fehlende, deaktivierte,
  inkompatible, ungültige und nicht verfügbare Providerzustände bleiben
  kontrolliert und erteilen keine BR-Rechte.
- Standalone-Testlauf von benachbarten Repositories entkoppelt, JavaScript-
  Tests für ESM-Hostprojekte als CommonJS gekennzeichnet und das
  Groupfolders-Quellgate um einen `grep`-Fallback für Images ohne `rg`
  ergänzt.
- Dokumentations- und Steuerungsstruktur vereinheitlicht.

## Unreleased – Roadmap-Hygiene (2026-12-06)

- Der vormals uncommittete Arbeitsstand (36 Dateien, u. a. BR-Erststart-Seite `6f03977`, BrSetupController/BrGroupConfigService) ist committed; Worktree clean. MKT-PM-01 damit abgeschlossen und aus der ROADMAP entfernt (verbleibend: MKT-PM-02 Store-Upload + Compliance-Bundle).

## Unreleased – Bedingungstext als Residuum (nur Nicht-Zellen-Anteile)

- `PermissionProviderAdapter::groupProjection()` projiziert den Operator
  `nextcloud-admin` als X auf die native `admin`-Gruppe. Bei UND-Verknuepfungen
  projizieren die gruppen-/admin-Anteile weiterhin als AND, auch wenn weitere
  nicht projizierbare Kinder (self, object-invite, app-admin-grant) hinzukommen.
- Neues Residuums-Modell: `AccessCondition::describeResidual()` streicht die durch
  Zellen gedeckten Anteile (Gruppe, nextcloud-admin); `AccessRule::toArray()`
  serialisiert zusaetzlich `condition_text_residual`. UI (`js/modules/render.js`)
  und Exporte (`ExportService::accessRuleText()`) zeigen nur noch das Residuum —
  reine Gruppen-/Admin-Bedingungen erzeugen keine „Bedingung“-Zeile mehr, bei
  UND mit self/object-invite bleibt z. B. nur „Eigene Person oder eigenes Objekt“.
  Maschinenlesbare `condition`/`condition_text` in `access_rules`/JSON bleiben
  vollstaendig erhalten. Die UND-Kombination `all([nextcloud-admin,
  app-admin-grant])` projiziert als UND in der admin-Spalte plus Grant-Residuum
  (Vertrag: nie aus einer Bedingung allein abgeleitet).

## Unreleased – Gruppenfamilien aus dem Organisationsvertrag

- `OrganizationSnapshotService` projiziert zusätzlich `definition` aus dem
  öffentlichen `flz_organization` V1-Snapshot und bleibt fail-closed: Ein Snapshot
  ohne `definition()`-Accessor wird `INCOMPATIBLE`, alle nicht-VALID-Zustände liefern
  `definition: []`. `GroupCatalogService` liest das Team-Gruppenpräfix kanonisch aus
  `definition.teamGroupPrefix` (nicht hartkodiert) und bildet bei `VALID` die Familie
  `family:flzplaner_assistance_teams` („Assistenznehmer-Teams“) als `KNOWN` über alle
  `ASN-*`-Gruppen; ohne Präfix bleiben die Gruppen einzeln `UNKNOWN`.
- Standard-Gruppenansicht der Matrix ist jetzt „Gruppenfamilien"
  (`groupMode: 'summary'` in `js/main.js` und `templates/index.php`), sodass
  ASN-A/ASN-B/… als eine Spalte mit aggregierter Zelle (X / UND / k. A. /
  „gemischt (n/m)“ über die Familienmitglieder) erscheinen; „Teams“ und
  „Rohgruppen“ bleiben wählbar.

- info.xml: Marketing-Positionierung (DSGVO/Self-Hosted/AGPL, Filzmann-Brand) in name/summary/description; website/bugs-URL ergänzt; l10n-Kataloge synchronisiert.

## Unreleased – Erststart: kanonische BR-Gruppen (app-lokal > Organisationsvertrag)

- Neuer Service `BrGroupConfigService`: kanonische BR-Rollen (Mitglieder, Vorsitz,
  Stellvertretung) mit Vorrang **app-lokale AppConfig (`br_group_*`, gesetzt über die
  Erststart-Seite) > `flz_organization` V1 `identity_groups` > keine Auflösung
  (fail-closed)**. Automatische Erkennung vorhandener Gruppen: zuerst die
  Org-Identität (`detected_via: organization`), dann Namensabgleich
  (`detected_via: name-match`); alle vorhandenen nativen Gruppen stehen als Optionen.
  Existenz wird gegen den nativen `IGroupManager` geprüft, Format zentral über
  `ConfigService::isValidGroupIdFormat()`.
- Erststart-Seite: verwaltende Personen landen bei offenem Erststart
  (`app_configured=false`) initial im Tab „Erststart“ und legen die kanonischen
  BR-Gruppen fest (`renderSetup` in `js/modules/render.js`, `#pm-setup`).
  `configured` (wirksam, beliebige Quelle) und `app_configured` (app-lokal gepinnt)
  bleiben getrennte Zustände.
- Neuer `BrSetupController` mit `GET/POST /api/br-setup`: nur mit Verwaltungsrecht
  (`assertCanManage`), Schreiben nur mit explizitem Opt-in (Domäne `config`) und
  CSRF-Schutz, Audit inkl. Alt-/Neuwerten; Fehler 403/400/500 mit `.denied`/`.rejected`/
  `.opt_in_missing`/`.failed`. `AdminWriteContractRoutesTest` erweitert.
- `ApiController::state()` und `PageController` liefern `br_setup` nur bei
  Verwaltungsrecht; Nur-Lese-Nutzer erhalten `null` bzw. keinen Erststart-Tab.
- `BrMembershipService` und `PublicApi\V1\BrRoleSnapshotService` lösen BR-Rollen
  über `BrGroupConfigService` auf; alle Suite-Apps folgen damit automatisch der
  app-lokalen Festlegung (First-Start-Prinzip). Contract: `docs/architecture.md`.
- Tests: `BrGroupConfigServiceTest`, `BrSetupControllerTest` (Allow/Deny/Opt-in/
  Validierung/Allowlist/Audit/500), `BrMembershipServiceTest`,
  `BrRoleSnapshotServiceTest`, `renderSetup`-Assertions in `tests/js/render-smoke.cjs`,
  Tab-Contract in `tests/js/accessibility-contract.cjs`, l10n-Kataloge (175 Keys).
- DDEV-Verifikation (Browser): Erststart-Tab initial bei offenem Erststart,
  Kandidaten-Vorauswahl (BR-Mitglieder via Organisationsvertrag, BR-Vorsitzende via
  Namensabgleich), Speichern persistiert `br_group_*` (member=BR-Mitglieder,
  chair=BR-Vorsitzende, deputy=BR-Stellvertreter), POST ohne Opt-in -> 400,
  Nur-Lese-Nutzer (br-demo-1): kein Tab, `br_setup=null`, GET -> 403.

## 0.3.0 (2026-12-06) – DP-10 Verwaltungsvertrag V1 (04.12.2026)

- `AdminWriteService` + `PublicApi\V1\AdminWriteContract` V1: versionierter opt-in
  Verwaltungsvertrag für die Domänen config, baseline, scan, admin_grant; explizites
  Opt-in (bool true / 'true', keine truthy-Koercion), HTTP 400 ohne Opt-in ohne
  Zustandsänderung, CSRF unberührt, Audit mit Domäne und Alt-/Neuwert (Config).
- Contract-Tests: `AdminWriteContractTest` (Allow/Deny/Manipulation/Lifecycle),
  `AdminWriteContractRoutesTest` (Routen <-> Domänen, CSRF-Attribut), Scan/Baseline-
  Opt-in-Fälle in `ApiControllerAccessTest`.
- UI (`js/modules/api.js`) sendet `opt_in` bei allen Schreibaufrufen.
- Verwaltungs-Overlay (`js/manage-overlay.js`): Button `pm-open-manage` bündelt
  Scan, Baseline, Einstellungen und Admin-Freigaben in einem zugänglichen
  Dialog (Shared.ui.Overlay; Fokus, Escape, aria-expanded, Aktions-Weiterleitung;
  `tests/js/manage-overlay-smoke.cjs`).
- Owner-/Source-of-Truth-Matrix in `docs/architecture.md` dokumentiert.

### Matrix-Anzeige deutsch, schmalere Detailspalte, fusionierte App-Zeilen (05.–06.12.2026)

- UI zeigt keine englischen Begriffe mehr: Status-/Abdeckungs-Badges, Wirkungen
  (Erlaubt/Verweigert), Vertrauensstufen, Zellensymbole (`k. A.` statt `n/a`),
  Objekttypen, Diff-Typen, App-Quellen, Status-Filter und aria-Labels werden über
  `displayLabel()` in `js/modules/render.js` deutsch beschriftet – auch Werte aus
  Data-Providern; CSS-Klassen, Filter und Datenattribute behalten die Rohwerte.
  „Details“ heißt jetzt „Detailabdeckung“; Einstellungen: „Strenger Modus“,
  „Snapshot-Aufbewahrung“, „Freigabe-Metadaten aufnehmen“, „Datenschutz-Überprüfung“.
- `adapterCoverage()` wertet `SUPPORTED` (vollständiger PermissionProvider) als
  `IMPLEMENTED`: eigene Apps mit Provider zeigten bisher fälschlich „Details UNKNOWN“.
- Apps ohne Detailabdeckung (nicht `IMPLEMENTED`/`PARTIAL`, nur eine Zeile) werden
  ohne Aufklapp-Schalter direkt mit ihren X-Zellen in der Zeile angezeigt
  (`pm-app-section-flat`); Auf-/Einklappen betrifft nur noch Apps mit Detailbereich.
- Detail-Spalte schmaler: `.pm-detail-col`/`.pm-detail-cell` (max. 250px, Umbruch)
  in `css/style.css`. Dabei Textueberlagerungen behoben: `.pm-table td` setzte
  `white-space: nowrap` mit hoeherer Spezifitaet als `.pm-detail-cell`, sodass lange
  Detailtexte in die Nachbarspalte liefen; die Detailzellen tragen jetzt
  `.pm-table td.pm-detail-cell { white-space: normal; overflow-wrap: break-word }`.
- Zellzeichen semantics geklaert und bereinigt: `X` = Gruppenrecht vorhanden (Kreuz),
  `-` = kein Gruppenrecht (kein Kreuz), `k. A.` = Zeile fachlich nicht auf Gruppen
  anwendbar (nur noch Datenschutzgrenzen wie Dateiinhalte), `?` = technisch nicht
  eindeutig auslesbar. UI-Legende (`pm-legend`) und Export-Legende erlaeutern das.
- `PermissionProviderAdapter` projiziert nicht gruppenbezogene Akteursbedingungen
  (`self`, `authenticated`, Admin+Freigabe) jetzt auf `-` statt `n/a`: Es ist kein
  Gruppenrecht, also kein Kreuz. `CoreAdapter` markiert Subadmins (personenbezogene
  Delegationen, kein Gruppenrecht) ebenfalls mit `-` statt `?` — damit hat der ganze
  Snapshot keine `?`-Zellen mehr. Verifiziert per `occ permission-matrix:scan`
  (Snapshot pm-20261206174551-f32280c2): eigene Apps enthalten nur noch
  X/-/-/UND/A-Zellen, alle eigenen PermissionProvider melden `SUPPORTED`/hoch —
  keine `Unklar`-Badges mehr.
- Neuer V1-Operator `object-invite` (`PermissionCondition::objectInvite()`,
  `AccessCondition::objectInvite()`): objektbezogene Einladung, fachlich kein
  Gruppenrecht; projiziert auf `-`-Zellen. In `docs/permission-provider-v1.md`
  dokumentiert, Contract-Test angepasst.
- Bedingungstexte der Access-Regeln sind deutsch, z. B.
  `(Gruppe BR-Mitglieder UND Gruppe br_dpo)` und
  `(Gruppe BR-Mitglieder UND Objektbezogene Einladung (kein Gruppenrecht))`;
  die Provider `brtop` (`brtop.br_dpo`, gruppenbasiert über `br_dpo`) und
  `brsprechstundenbuch` (`brsprechstundenbuch.sprechstunde.write-invited`) liefern
  jetzt `complete: true` und erscheinen als `SUPPORTED` (Änderungen in deren Repos).
- Erste Zeile jeder App ist die generelle App-Nutzung über die Nextcloud-Berechtigung:
  Zeilen sortieren innerhalb der App mit App-Nutzung zuerst (`isAppUsageRow`).
- Apps ohne Detailabdeckung: graue Kopfzeile und App-Nutzungs-Zeile zu einer einzigen
  Zeile fusioniert (`flatRow`) — App-Titel, App-ID, Abdeckung und die Detail-Subline
  („App-Nutzung“) in der ersten Spalte, X-Zellen direkt in der grauen Zeile; keine
  doppelte App-Zeile, kein Leerraum.
- Kern-Apps (Quelle „Nextcloud-Kern“) ohne Detailadapter zeigen „Nextcloud-Default“
  statt „Nicht unterstützt“ (`coverageBadge`); Fremd-Apps ohne Adapter bleiben
  „Nicht unterstützt“. Neuer l10n-Schlüssel `Nextcloud-Default` (160 Schlüssel).
- Matrix-Kopfzeile bleibt beim vertikalen Scrollen immer sichtbar: Der App-Root ist
  der vertikale Scrollcontainer, der Wrap scrollt nur horizontal — daher klebt
  `position: sticky` am thead nicht am App-Root-Scroll. `bindStickyMatrixHeader()`
  in `js/modules/render.js` verschiebt die Kopfzellen per Transform, geklemmt auf den
  Tabellenboden (erste Spalte bleibt wie bisher per sticky left sichtbar); Drahtung in
  `main.js` `drawMatrix()`, Schatten-Klasse `.pm-table-head-pinned`.
- `DiffService` beschriftet Zellensymbole und Diff-Typen in Meldungen deutsch
  (`erlaubt`/`verweigert`/`k. A.`, `Neue App` statt `NEW_APP` usw.) und verwendet
  `vorhanden`/`entfernt` statt `present`/`removed`.
- `InventoryService` löst App-Anzeigenamen deterministisch über die `de`-L10N der
  jeweiligen App auf (`getAppInfo`-Quelltext „Activity“ → „Aktivität“); neues
  `tests/unit/InventoryServiceTest.php`. Damit Snapshots auch per CLI/Cron deutsch
  bleiben, muss die Instanz `default_language => 'de'` gesetzt haben (DDEV gesetzt am
  06.12.2026; in `docs/architecture.md` dokumentiert). Verifiziert per
  `occ permission-matrix:scan`: Provider-Texte und App-Namen im Snapshot deutsch.
- l10n-Kataloge (de/de_DE/en/en_GB, json+js) für alle neuen Schlüssel ergänzt;
  dabei fünf seit FR-06 fehlende `BrRoleSnapshot`-Schlüssel nachgetragen, sodass
  `tests/Ui/L10nCatalogContractTest.php` erstmals wieder grün ist (159 Schlüssel).
- `tests/js/render-smoke.cjs` um eine SUPPORTED-Provider-App (`flztest`)
  erweitert: deckt flache und aufklappbare Sektionen, SUPPORTED→IMPLEMENTED und
  die deutschen Labels ab. `php tests/run.php`, `node tests/run-js.mjs` und der
  L10n-Katalogtest sind grün.

## 0.2.2

- Bestehender Entwicklungsstand der Berechtigungsmatrix bei Einführung
  dieses Changelogs.
- Der aktuelle Funktions- und Coverage-Stand steht in `README.md`.
