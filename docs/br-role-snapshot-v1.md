# Öffentlicher BR-Rollen-Snapshot V1

Provider app ID: `flz_permission_matrix`  
Namespace: `OCA\FlzPermissionMatrix\PublicApi\V1`  
Contract version: `1.0`

Consumer check first native app activation, then
`class_exists(BrRoleSnapshotService::class)`, then resolve the service. A
missing, disabled, or incompatible provider must be handled as
`valid=false` with all group IDs `null` — a controlled unavailable state
without fatal error and without any fallback to private configuration of
another app.

## BrRoleSnapshotService

`BrRoleSnapshotService::snapshot()` returns a `BrRoleSnapshot`: the read-only,
data-minimized projection of the canonical works-council role identities
(member, chair, deputy). Precedence: the app-local configuration of
`flz_permission_matrix` (First-Start page) over the activation- and
version-checked `flz_organization` V1 organization definition. Any error
resolves fail-closed to an invalid snapshot.

## BrRoleSnapshot

Immutable value object with `CONTRACT_VERSION = '1.0'`:

- `valid()` — `false` means the condition is not fulfilled; then
  `definitionRevision`, `memberGroupId`, `chairGroupId`, and
  `deputyGroupId` are forced to `0`/`null`.
- `definitionVersion()` / `definitionRevision()` — positive ints, at least 1
  when valid; invalid constructor values throw `InvalidArgumentException`.
- `memberGroupId()` / `chairGroupId()` / `deputyGroupId()` — the resolved
  group IDs, or `null` when invalid or unconfigured.

The snapshot contains group IDs only — no member lists, no personal data.
An invalid snapshot grants no authorization; consumers must treat
`valid=false` as deny. Known consumers: `brtop`, `brstunden`,
`brsprechstundenbuch` (e.g. `BrRoleGateway`).

## Compatibility

V1 changes are additive. A breaking semantic or type change requires a new
major public namespace and consumer migration.
