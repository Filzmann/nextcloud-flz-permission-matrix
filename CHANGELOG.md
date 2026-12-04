# Changelog

## Unreleased – DP-10 Verwaltungsvertrag V1 (04.12.2026)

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

## Unreleased

- Browser-Bundle `js/shared` auf `flz_shared` 0.4.0 neu gebaut (Lock inkl. `tabs.js`, `l10n.js`, `pdfjs-loader.js`; Rebuild via `php scripts/build-app-bundle.php --app-id=flz_permission_matrix --app-namespace=FlzPermissionMatrix --component=browser --target=.../js/shared` aus `flz_shared`).
- B-api: `js/modules/api.js` nutzt fuer den Transport `shared.api.ApiClient` (`window.OCA.FlzPermissionMatrix.Shared.api`, Template lädt `shared/api-client` vor `modules/api` in `index.php` und `admin.php`). Endpoint-Methoden `window.PermissionMatrix.api.*` bleiben; `post()` sendet weiterhin form-urlencoded (`URLSearchParams`-Body, Content-Type via `options.headers`), die `data.ok === false`-Prüfung bei 200-Antworten bleibt in der Fassade, die übersetzte Fallback-Meldung liefert die `errorMessage`-Option. Neuer Smoke `tests/js/api-smoke.cjs`.
- B-esc: lokale `esc()`-Kopie in `js/modules/render.js` entfernt; HTML-Escaping kommt aus `shared.ui.esc` (Template lädt `shared/ui` vor `modules/render`). `render-smoke.cjs` lädt das Bundle entsprechend.
- B-tabs: Tab-Logik in `js/main.js` durch `shared.ui.Tabs` (`tablistSelector: '.pm-tabs'`) ersetzt (Template lädt `shared/tabs` vor `main.js`). Verhalten identisch: Klick, ArrowLeft/ArrowRight/Home/End inkl. Fokus sowie ArrowUp/ArrowDown (Ergänzung im Tablist-Listener, da `shared.ui.Tabs` nur horizontal abdeckt), `aria-selected`/`tabindex`-Roving, Panel-`hidden` und CSS-Klasse `.active` (über `onChange`). Vertragstests (`accessibility-contract.cjs`, `shared-bundle-runtime-smoke.cjs`) auf Bundle 0.4.0/Dateiliste/`tabs.js` angepasst.
- Migration auf das zentrale Kategorie-A-Modul `SuiteNavigation` aus `flz_shared` 0.5.0 (orgsuite-SuiteMenuCapability-Consumer-Regel Simon 2026-12-01): Vendor-Bundle `vendor/flz-shared` neu gebaut (Lock-Version 0.5.0, inkl. `SuiteNavigation/StandaloneNavigationListener` und `SuiteMenuReader` mit korrekter NC-Schnittstelle `OCP\INavigationManager`, `TYPE_APPS === 'link'`). `lib/Listener/StandaloneNavigationListener.php` ist jetzt eine dünne Subklasse des Vendor-Listeners (app-lokal nur App-ID `flz_permission_matrix`, Suite `flz` und der exakte Navigationseintrag: id/app `flz_permission_matrix`, Order 85, Name „Berechtigungsmatrix“, Route `flz_permission_matrix.page.index`); die DI-Registrierung in `Application.php` übergibt die Parameter inkl. `OCP\Capabilities\ICapabilitiesManager` (mit Fallback auf leere Capabilities) für den Vendor-`SuiteMenuReader`. Ein app-lokaler `SuiteMenuGateway` existierte nicht. Tests auf die Vendor-Klassen umgebogen (`tests/unit/StandaloneNavigationListenerTest.php` mit allen Szenarien inkl. `menu_apps.flz`-Fallback und exaktem Entry-Vergleich); `php tests/run.php` und `node tests/run-js.mjs` grün.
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

## 0.2.2

- Bestehender Entwicklungsstand der Berechtigungsmatrix bei Einführung
  dieses Changelogs.
- Der aktuelle Funktions- und Coverage-Stand steht in `README.md`.
