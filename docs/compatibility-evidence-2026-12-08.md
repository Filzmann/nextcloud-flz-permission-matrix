# Compatibility-Evidenz 2026-12-08 (BPM-ORGANIZATION-V1-LIFECYCLE + BPM-NC-COMPAT)

Beide ROADMAP-Runtime-Läufe wurden am 2026-12-08 beauftragt und ausgeführt.
Roh-Evidenz liegt außerhalb der App-Repos unter
`/home/filzmann/br-compat-gate/work/` (siehe Evidence-Contract des Skills
`verify-nextcloud-future-compatibility`).

## 1. BPM-ORGANIZATION-V1-LIFECYCLE — realer Provider-Lifecycle auf Nextcloud 34

Runner: `tests/organization-lifecycle-nc34-ddev.sh` (isolierte DDEV-Instanz
`pmorglife`, wird am Ende gestoppt und entfernt; berührt nicht `nextcloud-dev`).

Umgebung (alles synthetisch, sha256 gegen upstream verifiziert):

- Server: `nextcloud-34.0.6.tar.bz2`, Tag `v34.0.6`, Commit `d8ccb997…`, sha256 `1ecede06…`
- Apps auf HEAD: flz_permission_matrix `0678a7c`, flz_organization `38dfd87`, flz_data_protection `c370f87`
- Evidence: `work/evidence-pm-lifecycle-nc34-20261208/` (lifecycle.log, probes.tsv, app-*.commit)

Ergebnis (alle Phasen bestanden, `LIFECYCLE OK`):

| Phase | Aktion | UI | API `/api/state` | org_status | semantische Gruppen | BR-Snapshot |
| --- | --- | --- | --- | --- | --- | --- |
| A | Fresh Install mit Provider | 200 | 200 | VALID | 20 Rollen / 3 Identitätsgruppen | valid |
| B | `app:disable flz_organization` | 200 | 200 | MISSING | 0 (UNKNOWN-seitig) | verweigert |
| C | App-Dateien entfernt | 200 | 200 | MISSING | 0 | verweigert |
| D | Reinstall + `app:enable` | 200 | 200 | VALID | 20 / 3 | valid |

Zusätzlich: Scan mit explizitem Opt-in nach Recovery OK. Ohne gültigen
Provider bleiben Matrix, Scan, Oberfläche und API verfügbar; semantische
Gruppen fallen auf `UNKNOWN`/leer zurück und der BR-Zugriff ist verweigert
(fail-closed) — wie im ROADMAP-Eintrag gefordert.

## 2. BPM-NC-COMPAT — RC-Kompatibilitätsmatrix (Majors 33–35 + NC36-master)

Runner: `scripts/verify-nextcloud-compatibility` mit Driver
`scripts/run-nextcloud-ddev-compatibility-stage`, Apps = Provider-Kette
(flz_permission_matrix, flz_organization, flz_data_protection) auf HEAD.
Server: neueste stabile Patch-Tags v33.0.11 / v34.0.6 / v35.0.3 (sha256 gegen
`download.nextcloud.com` verifiziert) + NC36 `master` als Zukunftsobergrenze.
Evidence: `work/evidence-pm-20261208/` (manifest.tsv, results/ je Major).

Ergebnis: **grün, RC=0** (`work/gate-pm-20261208.log`, Gate-Ende
2026-12-07T21:30:46Z). Alle 7 Stages `green`: fresh 33/34/35/36 und
upgrade 33→34, 34→35, 35→36 — je Stage DI, Provider-Scan, Permission-V1-,
Asset- und UI-Probes aller 18 registrierten Apps (die api-ok:false-Einträge
bei flz_akut sind die erwarteten pre-grant-Verweigerungen). Getestete
App-Commits siehe `work/evidence-rc-20261208/manifest.tsv` (flz_permission_matrix
`0678a7c`, flz_organization `38dfd87`, flz_data_protection `c370f87`).
Höchstes lückenlos grünes Major: **36** (master) — `max-version` 35 bleibt
bis zur offiziellen NC-36-Freigabe unverändert; die deklarierte Range 33–35
ist vollständig nachgewiesen. Zwei Test-Infrastruktur-Fixes waren nötig:
Drift-Check-Pfade müssen das flache Compat-Layout (`flzrooms`) kennen
(flzplaner `ab3a917`, flzcalendar `fc91455`), und der Runtime-Seed markiert
flz_akut-Erststart als abgeschlossen (Parent `7094b0e`).
