# Roadmap – Berechtigungsmatrix

Diese Datei enthält ausschließlich offene Adapter, Exportziele,
Produktentscheidungen und Freigabegates. Der aktuelle Coverage-Stand steht in
`README.md`, erledigte Änderungen in `CHANGELOG.md` und geltende
Architektur in `docs/architecture.md`.

## Schreibender Verwaltungsvertrag (DP-10)

### BPM-WRITE-UI – Schreibende Matrix-Bedienoberfläche nach ADR-0003-Erweiterung

Freigegeben 27.11.2026 (Parent `docs/change-report-2026-11-27.md`,
ADR 0003 „Erweiterung 2026-11-27"): Änderungen an Berechtigungen nimmt
ausschließlich die native Nextcloud-Gruppe „Datenschutzbeauftragte“ vor;
Owner-/Source-of-Truth-Matrix je Berechtigungsquelle; öffentlicher opt-in
Verwaltungsvertrag mit CSRF, app-lokalem Audit und Allow-/Deny-/Manipulations-
sowie Lifecycle-Tests; UI gebündelt in einem zugänglichen Overlay.

## Nextcloud-Kompatibilitätsgate

### BPM-ORGANIZATION-V1-LIFECYCLE – realen Provider-Lifecycle belegen

Erledigt 2026-12-08 (beauftragter Runtime-Lauf, Evidence
`docs/compatibility-evidence-2026-12-08.md`, Rohdaten in
`/home/filzmann/br-compat-gate/work/evidence-pm-lifecycle-nc34-20261208/`):
auf NC 34.0.6 (sha256-verifiziert) in isolierter DDEV-Instanz — Fresh Install
mit Provider (org VALID, BR-Snapshot valid), Deaktivierung und Entfernung von
flz_organization (jeweils org MISSING, semantische Gruppen leer/UNKNOWN,
BR-Zugriff verweigert, Matrix/Scan/UI/API weiterhin 200), Reinstall (wieder
VALID). Runner: `tests/organization-lifecycle-nc34-ddev.sh`.

### BPM-NC-COMPAT – RC-Kompatibilität und optionale Adapter getrennt belegen

Erledigt 2026-12-08 (beauftragt, RC=0): volle Matrix über alle 18 Apps —
fresh 33/34/35/36 + upgrade 33→34, 34→35, 35→36, alle Stages grün (Evidence
`docs/compatibility-evidence-2026-12-08.md`, Rohdaten
`/home/filzmann/br-compat-gate/work/evidence-rc-20261208/`). Deklarierte
Range 33–35 vollständig nachgewiesen; NC36-master grün als Zukunftsobergrenze
(`max-version` bleibt 35 bis zur offiziellen NC-36-Freigabe). `min-version`
bleibt 33. Der regelmäßige Entwicklungsruntime-Check ist davon getrennt und
ersetzt keinen RC-Nachweis. Die private Groupfolders-Ausnahme wurde mit FR-06
entfernt; auf unbekannten Kombinationen liefern unbekannte Apps sichtbar
`UNKNOWN` oder `UNSUPPORTED`.

## Priorisierte offene Adapter

### BPM-NEXTCLOUD-NATIVE-PERMISSIONS – Files und Calendar vervollständigen

- Die eigene PermissionProvider-Projektion bei jeder relevanten Weiterentwicklung
  gegen neue oder geänderte Berechtigungen und Scopes abgleichen.
- Files Access Control, externe Speicher und weitere öffentliche
  Files-Verträge als getrennte Quellen bewerten.
- Metadaten und Rechte nur über öffentliche Files-Verträge erfassen;
  Dateiinhalte bleiben ausgeschlossen.
- Für Calendar Scan-Scope, Principal-Auswahl, Eigentümer-, Share- und
  Public-Link-Semantik sowie die Vollständigkeitsgrenze auf Basis von
  `OCP\Calendar\IManager` festlegen.
  - Teilstand 2026-12-07: `CalendarAdapter` (DP-06, freigegeben 28.11.2026) projiziert
    Kalender je Principal über `OCP\Calendar\IManager::getCalendarsForPrincipal` +
    `ICalendar::getPermissions` (READ-Bit), plus Datenschutzgrenzen-Zeile „Termininhalte".
    Festgelegte Vollständigkeitsgrenze: Gruppen-Freigaben (Shares) und Public Links von
    Kalendern sind über `IManager` nicht auslesbar und bleiben als `UNKNOWN` mit Warnung
    sichtbar; max. 50 Kalenderzeilen, danach Truncation-Warnung. Registriert in
    `MatrixBuilder` und `AdapterCatalogService` (`calendar` ist damit implementiert).
    TDD: `tests/unit/CalendarAdapterTest.php` (Red→Green: deaktivierte App, Zeilen/Status/
    Zellen, Truncation). Verbleibend offen: Eigentümer-/Share-Detailtiefe über weitere
    öffentliche Verträge (z. B. Share-Manager für Kalender-Shares), wenn ein öffentlicher
    Vertrag nachweisbar ausreicht.
- Ausschließlich öffentliche OCP-Verträge verwenden; private DAV-Backends,
  fremde Tabellen oder Reflection bleiben ausgeschlossen.

### BPM-FOLDER-RIGHTS – weitere konkrete Ordnerrechte

- Evaluiert 2026-12-08 (Simon: BPM-FOLDER-RIGHTS beauftragt): NC 33–35 bietet
  **keinen öffentlichen OCP-Vertrag** weder für `files_accesscontrol`-ACL-Regeln
  noch für `files_external`-Mounts (kein `OCP\Files\External` in lib/public;
  private Backends, fremde Tabellen und Reflection bleiben ausgeschlossen).
  Ergebnis: fail-closed by design — neuer `ExternalStorageAdapter` +
  präzisierter `FilesAccessControlAdapter`, beide liefern bei aktiver App eine
  UNKNOWN-Zeile (confidence low, PARTIAL) mit sichtbarem Warning und behaupten
  keine Rechte; deaktiviert liefern sie leer. Tests:
  `tests/unit/FolderRightsAdaptersTest.php` (aktiv/deaktiviert, UNKNOWN, Zellen
  nur `?`, Warning, supports). PHP-/JS-Suiten grün.
- Offen bleibt ein **versionierter read-only OCP-Vertrag** (Regelgruppen/Mounts,
  Aktionen read/update/create/delete/share getrennt, Pfadredaktion, keine
  Dateiinhalte), sobald Nextcloud einen solchen anbietet — dann Adapter auf
  PARTIAL→vollständig heben.

### BPM-THIRD-PARTY-COVERAGE – Fremd-App-Coverage kontrolliert bewerten

- Nach den nativen Quellen aktivierte Fremd-Apps nach Zweck,
  Berechtigungsmodell und offizieller öffentlicher Schnittstelle
  inventarisieren.
- Fehlende oder unvollständige Verträge sichtbar fail-closed behandeln.
- Einen versionsgebundenen Adapter nur nach separater Risiko-, Datenschutz-,
  Update- und Releaseentscheidung implementieren.
- Scan-Befund DDEV (05.12.2026): Als Fremd-Apps installiert sind nur `guests`
  und `twofactor_webauthn` (beide deaktiviert; `localbase` ist aufgelöst).
  `guests` besitzt ein öffentlich über `OCP\IAppConfig` auslesbares
  Berechtigungsmodell (`create_restricted_to_group` als Gruppenliste,
  `usewhitelist`/`whitelist` für Gast-Apps, `allow_external_storage`,
  `hide_users`, `guest_quota`) – das ist derselbe öffentliche Vertrag, den der
  GenericAppAdapter bereits für `core-app-config` nutzt; im deaktivierten
  Zustand existieren keine Laufzeitwerte (`oc_appconfig` ohne `guests`-Zeilen),
  daher bleibt die App aktuell `UNSUPPORTED`. `twofactor_webauthn` hat kein
  eigenes Gruppen-/Berechtigungsmodell (nur Provider-Registrierung, keine
  Capabilities, keine Gruppenlogik). App-API/Office sind shipped und fallen
  damit unter die nativen Quellen. Ein `guests`-Adapter bleibt eine separate
  Entscheidung nach den obigen Gate-Regeln.

## Staging und weitere Produkte

- Viewer-, Admin-, Export- und Auditgrenzen positiv und negativ prüfen.
- Danach Detailadapter für Deck, Collectives, Tables, Talk, Contacts, Forms,
  Notes, Richdocuments, OnlyOffice, LDAP und Two-Factor einzeln bewerten.
- XLSX- und PDF-Export erst nach geklärtem Datenschutz-,
  Dokumenterzeugungs- und Aufbewahrungsvertrag ergänzen.

Vor jedem neuen Adapter sind Eigentümer, Coverage, Unknown-/Unsupported-
Fallback, Allow-/Deny-Fälle, Personenbezug und Pfadredaktion festzulegen.

## Bewusst zurückgestellt – niedrigste Priorität

### BPM-L10N – Matrix und Exporte lokalisieren

Status seit 17. September 2026: Die Umsetzung beginnt erst nach allen höher
priorisierten Roadmap-Aufgaben und einer erneuten ausdrücklichen Freigabe des
Root-Vorhabens `ZM-06`. Neue Funktionen und Codeänderungen berücksichtigen
die spätere Lokalisierbarkeit an den jeweils berührten Stellen, lösen aber
keine flächige Umstellung oder Übersetzungsimplementierung aus.

Bei der späteren Umsetzung dürfen sichtbare Meldungen lokalisiert werden;
Berechtigungsschlüssel, Effekte, Scope-IDs, Snapshotdaten und Adapterstatus
bleiben sprachneutral. Eine Exportlocale muss reproduzierbar sein.

## Marktanalyse 2026-12-06 (Quelle: Parent docs/market-analysis/, siehe roadmap-empfehlungen.md, produkte/flz_permission_matrix.md, review-2026-12-06.md)

### MKT-PM-02 – Store-Upload und Compliance-Bundle planen

- Aufgabe: Store-Upload nach Freigabe; Compliance-Bundle mit flz_data_protection + flz_organization planen (Permission-Audit + Art.-15-Auskunft als Paket für Behörden/KMU, NC-Store-Nische schwach besetzt).
- Begründung: P2-Empfehlung Compliance-Bundle (organization + permission_matrix + data_protection) für Behörden/KMU mit schwach besetzter NC-Store-Nische (Parent `docs/market-analysis/roadmap-empfehlungen.md`, `docs/market-analysis/produkte/flz_permission_matrix.md`).
- Status: offen. Stand 08.12.2026: Zertifikats-PR nextcloud/app-certificate-requests#1571 gestellt (Branch `cert-flz_permission_matrix`, DCO grün, AI-Section im Template vollständig) — wartet auf Review/Merge; danach crt holen + signierten Kandidaten bauen + Store-Upload (Freigabe Simon).
- Gate: Freigabe Simon

### MKT-PM-03 – DP-10 schreibende Matrix-Oberfläche weiterführen

- Aufgabe: DP-10 schreibende Matrix-Oberfläche (BPM-WRITE-UI) gemäß ADR-0003-Erweiterung weiterführen.
- Begründung: Der freigegebene schreibende Verwaltungsvertrag differenziert das Compliance-Angebot gegenüber reinen Audit-Apps im Marktvergleich (Parent `docs/market-analysis/produkte/flz_permission_matrix.md`, `docs/market-analysis/review-2026-12-06.md`).
- Status: umgesetzt und gebündelt 2026-12-08 — schreibende Aktionen (Scan, Baseline, BR-Gruppen/Erststart, Einstellungen, Admin-Freigaben) sind vollständig im zugänglichen Verwaltungs-Overlay (`pm-manage-overlay`) gebündelt; alle Schreibendpunkte erzwingen serverseitig `AdminWriteService::assertOptIn` (explizites Opt-in, keine truthy-Koercion) + app-lokales Audit mit Alt-/Neuwerten. JS-Smoke deckt alle fünf Overlay-Aktionen ab. Verbleibend offen: realer Provider-Lifecycle auf NC 34 (BPM-ORGANIZATION-V1-LIFECYCLE) und RC-Kompatibilitätsmatrix (BPM-NC-COMPAT) — beide erfordern beauftragte Runtime-Läufe.
