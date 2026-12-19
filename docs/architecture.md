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
  Gültigkeit, eindeutige Gruppenabbildungen und Prüfsumme. Die
  Organisations-`definition` (u. a. `teamGroupPrefix`) wird ebenfalls
  projiziert und ist bei `VALID` die kanonische Quelle der
  Gruppenfamilien im `group_catalog`; ohne gültigen Stand bleiben alle
  Gruppen einzeln `UNKNOWN`.
- Die für den App-Zugriff maßgebliche BR-Mitgliedergruppe stammt aus dem
  `identityGroups['works_council_member']`-Eintrag desselben
  `OCA\FlzOrganization\PublicApi\V1`-Organisationssnapshots. Der Consumer
  prüft Aktivierung, Vertrags- und Definitionsversion sowie Gültigkeit; nur
  ein gültiger Stand darf die BR-Lese-, Export- und Scanrechte erteilen.
- Kanonische BR-Gruppen (app-übergreifend einheitlich): Die Rollen **Mitglieder,
  Vorsitz, Stellvertretung** werden von `BrGroupConfigService` mit der Vorrangfolge
  **app-lokale AppConfig (`br_group_member`/`br_group_chair`/`br_group_deputy`,
  gesetzt über die Erststart-Seite der Matrix) > flz_organization-V1-Identitäten
  (`works_council_member`/`works_council_chair`/`works_council_deputy`) > keine
  Auflösung (fail-closed)** aufgelöst. Die Erststart-Seite erkennt vorhandene
  Gruppen automatisch (Org-Identität zuerst, dann Namensabgleich) und bietet alle
  vorhandenen nativen Gruppen als Optionen; die Existenz wird gegen den nativen
  `IGroupManager` geprüft. `BrMembershipService` und der öffentliche
  `PublicApi\V1\BrRoleSnapshotService` konsumieren dieselbe Auflösung, sodass
  alle Suite-Apps dieselben BR-Gruppen nutzen. `configured` (wirksam über eine
  beliebige Quelle) und `app_configured` (app-lokal gepinnt) sind getrennte
  Zustände; erst `app_configured=true` schließt den Erststart ab.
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

## Sprache der Snapshotdaten

Snapshots speichern deutsche Quelltexte, damit Anzeige und Exporte locale-unabhängig
reproduzierbar sind. App-Anzeigenamen löst `InventoryService` deterministisch über die
`de`-L10N der jeweiligen App auf. Provider-Klartexte hängen vom Scan-Locale ab: Die
Instanz muss `default_language => 'de'` setzen (DDEV: `occ config:system:set
default_language --value=de`), damit CLI- und Hintergrund-Scans die Provider-`t()`-Texte
nicht ins Englische auflösen. Maschinenwerte (Status, Effekt, Scope-IDs, Permission-Keys)
bleiben sprachneutral; die UI beschriftet sie über `displayLabel()` deutsch.

## Owner- und Source-of-Truth-Matrix (DP-10, ADR 0003 Erweiterung 2026-11-27)

Jede Berechtigungsquelle und jede schreibbare Domäne hat genau einen fachlichen Owner;
die Matrix bleibt read-only Projektion und führt keine zweite Datenwahrheit.

| Domäne / Quelle | Fachlicher Owner | Source of Truth | Rolle der Matrix |
| --- | --- | --- | --- |
| Native Nextcloud-Rechte (Files, Shares, Calendar, App-Verfügbarkeit) | Nextcloud-Core bzw. jeweilige Core-App | native Tabellen/OCP-APIs | read-only Projektion via Adapter |
| App-eigene Fachrechte | Datenschutzbeauftragte (Gruppe) | öffentlicher V1-PermissionProvider | Projektion, keine Änderung |
| App-Konfiguration (Config) | Datenschutzbeauftragte | app-eigene AppConfig | schreibend über Vertrag V1 (opt-in), Audit mit Alt-/Neuwert |
| Baseline-Snapshot | Datenschutzbeauftragte | app-eigene Baseline-Tabelle | schreibend über Vertrag V1 (opt-in), Audit |
| Temporäre Admin-Freigaben | Datenschutzbeauftragte | app-eigene Grant-Tabelle | schreibend über Vertrag V1 (opt-in), Audit |
| Manueller Scan | BR-Mitglieder (Scan-Recht) + Datenschutzbeauftragte | native Quellen, Snapshot in app-eigener Tabelle | auslösend über Vertrag V1 (opt-in), Audit |
| Matrix-/Snapshotdaten | fachliche Verantwortung offen (`PRIVACY-DECISION-REQUIRED`) | app-eigene Tabellen | read-only, nie manuell editierbar |

Der versionierte Verwaltungsvertrag V1 (`OCA\FlzPermissionMatrix\PublicApi\V1\AdminWriteContract`,
`AdminWriteService`) erzwingt pro Domäne ein explizites Opt-in; ohne Opt-in oder ohne
DPO-Recht ändert sich kein Zustand (HTTP 400 bzw. 403, auditiert).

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

## Suite-Navigation

`lib/Listener/StandaloneNavigationListener.php` ist eine dünne Subklasse des
Kategorie-A-Moduls `SuiteNavigation` aus dem app-lokalen Vendor-Bundle
`flz_shared` 0.5.0 (`OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\SuiteNavigation`).
Ohne aktive OrgSuite registriert die App ihren eigenen Hauptnavigationseintrag
(id/app `flz_permission_matrix`, Order 85, Name „Berechtigungsmatrix“, Route
`flz_permission_matrix.page.index`); bei aktiver OrgSuite entscheidet der
öffentliche `SuiteMenuCapability`-Vertrag (verbindliche Fallback-Regel Simon
2026-12-01: eigener Eintrag auch bei `menu_enabled === false` oder wenn die
eigene App-ID in `menu_apps.ds` fehlt — die Matrix gehört zur Datenschutz-Suite (ds), nicht zur FLZ-Suite). Gelesen wird die Capability
ausschließlich über den Vendor-`SuiteMenuReader` von der öffentlichen
OCP-Capabilities-API (`OCP\Capabilities\ICapabilitiesManager`); private
Nextcloud-APIs werden nicht verwendet. Die korrekte NC-Schnittstelle ist
`OCP\INavigationManager` (`TYPE_APPS === 'link'`). Navigation erteilt keine
Rechte; die serverseitige View-Prüfung (`AccessService`) bleibt alleinige
Autorität.

## Browser-Bundle (flz_shared)

`js/shared/` ist die committable, app-lokale Kopie des Kategorie-A-Browser-Pakets
`flz_shared` (Lock: `js/shared/flz-shared.lock.json`, zuletzt 0.4.0 inkl.
`tabs.js`, `l10n.js`, `pdfjs-loader.js`). Rebuild nach einer neuen
flz_shared-Version (aus dem flz_shared-Checkout):

```bash
rm -rf js/shared
php scripts/build-app-bundle.php --app-id=flz_permission_matrix --app-namespace=FlzPermissionMatrix --component=browser --target=$PWD/js/shared
```

Das Bundle exponiert `window.OCA.FlzPermissionMatrix.Shared` und wird in den
Templates per `script()` vor den eigenen Modulen geladen: `shared/api-client`
vor `modules/api` (index.php und admin.php), `shared/ui` vor `modules/render`,
`shared/tabs` vor `main.js` (index.php).

Verwendung in den App-Modulen:

- `js/modules/api.js` ist die app-spezifische Endpoint-Fassade; der Transport
  (URL-Erzeugung, requesttoken, fetch, JSON-Parsing, Fehler) läuft über
  `shared.api.ApiClient`. Die Fassade behält die `data.ok === false`-Prüfung
  bei 200-Antworten, sendet `post()` weiterhin form-urlencoded
  (`URLSearchParams`-Body, Content-Type über `options.headers`) und nutzt die
  `errorMessage`-Option für die übersetzte Fallback-Meldung.
- `js/modules/render.js` nutzt `shared.ui.esc` statt einer lokalen Kopie.
- `js/main.js` nutzt `shared.ui.Tabs` (`tablistSelector: '.pm-tabs'`) für Klick,
  Pfeiltasten (horizontal via Bundle, ArrowUp/ArrowDown als Tablist-Ergänzung),
  `aria-selected`/`tabindex`-Roving und Panel-Umschaltung; die CSS-Klasse
  `.active` wird über `onChange` synchron gehalten.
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
