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

Ergebnis: siehe `work/gate-pm-20261208.log` — Matrix komplett
(fresh je Major 33/34/35/36, upgrade je benachbartem Paar) mit DI-,
Provider-Scan-, Permission-V1-, Asset- und UI-Probes. Stand und Details
werden nach Gate-Abschluss in ROADMAP/CHANGELOG nachgetragen.
