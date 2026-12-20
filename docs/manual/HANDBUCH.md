# Filzmann Berechtigungsmatrix

Die Berechtigungsmatrix ist die zentrale Übersicht über alle BR- und FLZ-Berechtigungen:
Wer darf was in welcher App? Sie ist eine eigenständige Kategorie-B-App im Portfolio
IKT/Datenschutz und wird nicht in die Datenschutz-App verschmolzen.

## Für Anwenderinnen und Anwender

### Matrix (Hauptansicht)

Die Hauptansicht zeigt die Berechtigungsmatrix: Zeilen sind Rollen und Personen,
Spalten sind Apps und Berechtigungen; farbige Zellen zeigen erteilte Rechte. Über
die Tabs wechseln Sie zwischen Matrix und Übersicht; die Menütabs sind per Tastatur
bedienbar.

![Hauptansicht (Matrix) mit synthetischen Demo-Daten](screenshots/hauptansicht.png)

### Übersicht und Bedienung

Die Übersicht tab listet Rollen mit ihren Regeln und Bedingungen; über die
Menütabs blättern Sie durch die App-Bereiche. Änderungen an der Matrix erfolgen
serverseitig geprüft und versioniert (Baseline, Diff, Export, Scan).

![Bedienung (Übersicht) mit synthetischen Demo-Daten](screenshots/bedienung.png)

## Für Administratorinnen und Administratoren

### Einrichtung und Betrieb

Aktivieren Sie die App. Über `occ permission-matrix:scan` / `:status` / `:diff` /
`:export` / `permission-matrix:baseline:set|show` pflegen Sie die Matrix; die
`AdminWriteContract`-Schnittstelle erlaubt kontrollierte Admin-Schreibzugriffe.
Fach-Apps registrieren ihre Berechtigungen über `RegisterPermissionProvidersEvent`
(V1) und liefern Rollen-Snapshots (`BrRoleSnapshot`).

![Admin-Bereich mit synthetischen Demo-Daten](screenshots/admin.png)

### Demo-Content

`occ permission-matrix:demo:seed` / `occ permission-matrix:demo:cleanup`; zentral
(de-)aktivierbar über `flz_organization`.

### Querverträge zu anderen Apps

- **brtop** konsumiert `BrRoleSnapshot` (V1), um BR-Rollen in Sitzungen abzubilden;
  **brsprechstundenbuch** und **brstunden** dokumentieren ihre Berechtigungen über die
  eigenen PermissionProvider, die die Matrix einsammelt. Es ist ratsam, die Matrix
  zusammen mit den BR-Apps zu betreiben, damit Rollen konsistent bleiben.
- **flz_data_protection** bündelt die datenschutzseitige Sicht (Auskunft,
  Retention).

## Anhang für Entwicklerinnen und Entwickler: offene Verträge (V1)

Öffentliche V1-Grenze (kanonisch: `lib/PublicApi/V1/`, Vertragsdoku
`docs/br-role-snapshot-v1.md` in der App):

- `BrRoleSnapshot` / `BrRoleSnapshotService`, `PermissionProvider`,
  `RegisterPermissionProvidersEvent`, `AdminWriteContract` — mit `contractVersion`
  in den Payloads.
- `ProductFamilyCapability` (Version 1.0), Produktfamilie `flz`.
- Demo-Content-Vertrag DC-01: `permission-matrix:demo:seed` / `:demo:cleanup`.
- Fail-closed, additive Änderungen, deny by default — siehe
  `docs/contracts/public-v1-registry.md` (Parent).

Alle Screenshots in diesem Handbuch zeigen ausschließlich synthetische Demo-Daten.
