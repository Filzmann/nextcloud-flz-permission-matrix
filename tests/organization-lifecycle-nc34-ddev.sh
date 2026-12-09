#!/usr/bin/env bash
# BPM-ORGANIZATION-V1-LIFECYCLE (beauftragt 2026-12-08): realer Provider-Lifecycle
# auf Nextcloud 34 in einer isolierten DDEV-Instanz (nicht nextcloud-dev).
# Phasen: A Fresh Install mit Provider (VALID), B flz_organization deaktiviert
# (UNKNOWN + BR verweigert, Matrix/Scan/UI/API verfuegbar), C entfernt,
# D wieder installiert (Recovery VALID). Synthetische Daten nur, Projekt wird
# am Ende zerstoert.
set -uo pipefail
export DDEV_NONINTERACTIVE=true
if [[ -d "${FLZPM_SHIM_BIN:-/home/filzmann/br-compat-gate/bin}" ]]; then export PATH="${FLZPM_SHIM_BIN:-/home/filzmann/br-compat-gate/bin}:$PATH"; fi
WS="${FLZPM_WORKSPACE:-/home/filzmann/projects/br-nextcloud-apps}"
WORK="${FLZPM_COMPAT_WORK:-/home/filzmann/br-compat-gate/work}"
ARCHIVE="${FLZPM_NC34_ARCHIVE:-$WORK/archives/server-v34.0.6.tar.bz2}"
EVID="${FLZPM_LIFECYCLE_EVID:-$WORK/evidence-pm-lifecycle-nc34-20261208}"
LOG=$EVID/lifecycle.log
PROJECT=$WORK/pm-org-lifecycle-nc34
UP_SHA=$(curl -sL --max-time 60 "https://download.nextcloud.com/server/releases/nextcloud-34.0.6.tar.bz2.sha256" | head -1 | cut -d" " -f1)
SHA=$(sha256sum "$ARCHIVE" | cut -d' ' -f1)
[ "$SHA" = "$UP_SHA" ] || { echo "archive sha mismatch" >&2; exit 1; }

rm -rf "$EVID" "$PROJECT"
mkdir -p "$EVID" "$PROJECT/html" "$PROJECT/.ddev"
: > "$LOG"
log() { echo "$*" | tee -a "$LOG"; }
fail() { log "FAIL: $*"; (cd "$PROJECT" && ddev stop --unlist >/dev/null 2>&1); rm -rf "$PROJECT"; exit 1; }

# Server entpacken + DDEV-Config
tar -C "$PROJECT/html" --exclude='./config/config.php' --exclude='./data' --exclude='./custom_apps' -xjf "$ARCHIVE" --strip-components=1
mkdir -p "$PROJECT/html/config" "$PROJECT/html/custom_apps"
cat > "$PROJECT/html/config/compatibility.config.php" <<'PHP'
<?php
$CONFIG = [
    'appstoreenabled' => false,
    'apps_paths' => [
        ['path' => __DIR__ . '/../apps', 'url' => '/apps', 'writable' => false],
        ['path' => __DIR__ . '/../custom_apps', 'url' => '/custom_apps', 'writable' => true],
    ],
];
PHP
cat > "$PROJECT/.ddev/config.yaml" <<YAML
name: pmorglife
type: php
docroot: html
php_version: "8.3"
nodejs_version: "24"
webserver_type: apache-fpm
database:
  type: mariadb
  version: "10.11"
omit_containers:
  - db
use_dns_when_possible: true
project_tld: ddev.site
YAML

# App-Snapshots auf HEAD
for app_id in flz_permission_matrix flz_organization flz_data_protection; do
    path=$(awk -F'\t' -v id="$app_id" '$3==id{print $1}' "$WS/config/workspace-repositories.tsv")
    c=$(git -C "$WS/$path" rev-parse HEAD)
    log "app $app_id $c"
    mkdir -p "$PROJECT/html/custom_apps/$app_id"
    tar -C "$WS/$path" -cf - . | tar -C "$PROJECT/html/custom_apps/$app_id" -xf -
    echo "$c" > "$EVID/app-$app_id.commit"
done

(cd "$PROJECT" && ddev start -y) >> "$LOG" 2>&1 || fail "ddev start"
occ() { (cd "$PROJECT" && ddev exec -d /var/www/html/html php occ "$@") </dev/null >> "$LOG" 2>&1; }

OC_PASS=compat-admin-development-only occ maintenance:install \
    --database=sqlite --admin-user=compat-admin --admin-pass=compat-admin-development-only \
    --no-interaction || fail "maintenance:install"
occ config:system:set trusted_domains 1 --value="pmorglife.ddev.site"
occ user:add --password-from-env --display-name="Compat target" compat-target <<< "" 2>/dev/null || true
(cd "$PROJECT" && ddev exec -d /var/www/html/html env OC_PASS=compat-target-development-only php occ user:add --password-from-env --display-name="Compat target" compat-target) </dev/null >> "$LOG" 2>&1

for app_id in flz_organization flz_data_protection flz_permission_matrix; do
    occ app:enable "$app_id" || fail "app:enable $app_id"
done

# Seed: BR-Gruppen, DPO-Gruppe, Organization-Definition, DPO-Bestaetigung, compat-admin in Datenschutzbeauftragte + BR-Vorsitzende
cat > "$PROJECT/html/lifecycle-seed.php" <<'PHP'
<?php
declare(strict_types=1);
define('OC_CONSOLE', true);
require __DIR__ . '/lib/base.php';
$uid = 'compat-admin';
$config = \OCP\Server::get(\OCP\IAppConfig::class);
$groups = \OCP\Server::get(\OCP\IGroupManager::class);
$users = \OCP\Server::get(\OCP\IUserManager::class);
$user = $users->get($uid);
if ($user === null) { fwrite(STDERR, "admin missing\n"); exit(1); }
foreach (['BR-Mitglieder', 'BR-Vorsitzende', 'BR-Stellvertreter', 'Datenschutzbeauftragte'] as $gid) {
    if ($groups->get($gid) === null) { $groups->createGroup($gid); echo "group-created\t$gid\n"; }
}
foreach (['BR-Vorsitzende', 'Datenschutzbeauftragte'] as $gid) {
    $g = $groups->get($gid);
    if ($g !== null && !$g->inGroup($user)) { $g->addUser($user); echo "member-added\t$gid\n"; }
}
if (trim($config->getValueString('flz_organization', 'organization_definition', '')) === '') {
    $definition = \OCA\FlzOrganization\Organization\OrganizationDefinition::defaults();
    $config->setValueString('flz_organization', 'organization_definition', json_encode($definition->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    echo "organization-definition-seeded\n";
}
try {
    $repo = \OCP\Server::get(\OCA\FlzDataProtection\Db\RiskScopeAuthorizationRepositoryInterface::class);
    if (!$repo->hasConfirmedDpoAuthorization()) {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $repo->appendIfCurrent([
            'schemaVersion' => \OCA\FlzDataProtection\PublicApi\V1\ScopeAuthorizationQueryEvent::CONTRACT_VERSION,
            'scopeId' => \OCA\FlzDataProtection\PublicApi\V1\ScopeAuthorizationQueryEvent::FLZROOMS_SECRETARIAT_FOREIGN_BOOKING_INTERVENTION,
            'enabled' => true, 'policyRevision' => 'lifecycle-seed-1', 'authorizationReference' => 'lifecycle-seed-1',
            'effectiveAt' => $now->format(DATE_ATOM), 'expiresAt' => $now->modify('+10 years')->format(DATE_ATOM),
            'dpoConfirmed' => true, 'createdAt' => $now->format(DATE_ATOM),
        ], 0);
        echo "dpo-confirmed-seeded\n";
    }
} catch (\Throwable $e) { fwrite(STDERR, 'dpo-seed-error: ' . $e->getMessage() . "\n"); }
PHP
(cd "$PROJECT" && ddev exec -d /var/www/html/html php lifecycle-seed.php) </dev/null >> "$LOG" 2>&1 || fail "seed"
rm -f "$PROJECT/html/lifecycle-seed.php"

# Probe-Helfer: HTTP-Status + Organization-Snapshot-Status + BR-Rollen-Vertrag
cat > "$PROJECT/html/lifecycle-probe.php" <<'PHP'
<?php
declare(strict_types=1);
define('OC_CONSOLE', true);
require __DIR__ . '/lib/base.php';
$users = \OCP\Server::get(\OCP\IUserManager::class);
\OCP\Server::get(\OCP\IUserSession::class)->setUser($users->get('compat-admin'));
$org = \OCP\Server::get(\OCA\FlzPermissionMatrix\Service\OrganizationSnapshotService::class)->snapshot();
$br = null;
try {
    $br = \OCP\Server::get(\OCA\FlzPermissionMatrix\PublicApi\V1\BrRoleSnapshotService::class)->snapshot();
} catch (\Throwable $e) {
    $br = null;
}
$matrix = \OCP\Server::get(\OCA\FlzPermissionMatrix\Service\MatrixBuilder::class);
echo json_encode([
    'org_status' => $org['status'],
    'org_roles' => count($org['roles'] ?? []),
    'org_identity_groups' => count($org['identity_groups'] ?? []),
    'br_snapshot_valid' => $br !== null && $br->isValid(),
    'matrix_groups' => count($matrix->build()['groups'] ?? []),
], JSON_UNESCAPED_SLASHES), PHP_EOL;
PHP
probe() {
    local phase="$1"
    local ui
    ui=$(curl -s --insecure --user compat-admin:compat-admin-development-only -o /dev/null -w '%{http_code}' "https://pmorglife.ddev.site/index.php/apps/flz_permission_matrix/")
    local state
    state=$(curl -s --insecure --user compat-admin:compat-admin-development-only -o /dev/null -w '%{http_code}' "https://pmorglife.ddev.site/index.php/apps/flz_permission_matrix/api/state")
    local snap
    snap=$(cd "$PROJECT" && ddev exec -d /var/www/html/html php lifecycle-probe.php 2>/dev/null | tail -1)
    log "phase=$phase ui=$ui api_state=$state probe=$snap"
    echo "$phase	$ui	$state	$snap" >> "$EVID/probes.tsv"
}

log "=== Phase A: Fresh Install mit Provider ==="
probe A
snap=$(tail -1 "$EVID/probes.tsv" | cut -f4)
echo "$snap" | grep -q '"org_status":"VALID"' || fail "Phase A: org_status nicht VALID ($snap)"
echo "$snap" | grep -q '"br_snapshot_valid":true' || fail "Phase A: BR-Snapshot nicht valid ($snap)"

log "=== Phase B: flz_organization deaktiviert ==="
occ app:disable flz_organization || fail "app:disable flz_organization"
probe B
snap=$(tail -1 "$EVID/probes.tsv" | cut -f4)
echo "$snap" | grep -qE '"org_status":"(MISSING|UNAVAILABLE|INVALID|INCOMPATIBLE)"' || fail "Phase B: org_status nicht UNKNOWN-seitig ($snap)"
echo "$snap" | grep -q '"org_roles":0' || fail "Phase B: roles nicht leer ($snap)"
echo "$snap" | grep -q '"br_snapshot_valid":false' || fail "Phase B: BR-Zugriff nicht verweigert ($snap)"
line=$(tail -1 "$EVID/probes.tsv"); [[ "$line" == B$'\t'200$'\t'200* ]] || fail "Phase B: UI/API nicht verfuegbar ($line)"

log "=== Phase C: flz_organization entfernt ==="
occ app:disable flz_organization 2>/dev/null
rm -rf "$PROJECT/html/custom_apps/flz_organization"
occ app:list 2>/dev/null | grep -q "flz_organization" && log "app:list meldet flz_organization noch (expected: nur deaktiviert)" || log "flz_organization nicht mehr gelistet"
probe C
snap=$(tail -1 "$EVID/probes.tsv" | cut -f4)
echo "$snap" | grep -qE '"org_status":"(MISSING|UNAVAILABLE)"' || fail "Phase C: org_status nicht MISSING/UNAVAILABLE ($snap)"
echo "$snap" | grep -q '"br_snapshot_valid":false' || fail "Phase C: BR-Zugriff nicht verweigert ($snap)"
line=$(tail -1 "$EVID/probes.tsv"); [[ "$line" == C$'\t'200$'\t'200* ]] || fail "Phase C: UI/API nicht verfuegbar ($line)"

log "=== Phase D: flz_organization wieder installiert ==="
mkdir -p "$PROJECT/html/custom_apps/flz_organization"
tar -C "$WS/flz_organization" -cf - . | tar -C "$PROJECT/html/custom_apps/flz_organization" -xf -
occ app:enable flz_organization || fail "app:enable flz_organization (reinstall)"
probe D
snap=$(tail -1 "$EVID/probes.tsv" | cut -f4)
echo "$snap" | grep -q '"org_status":"VALID"' || fail "Phase D: org_status nicht VALID nach Reinstall ($snap)"
echo "$snap" | grep -q '"br_snapshot_valid":true' || fail "Phase D: BR-Snapshot nicht valid nach Reinstall ($snap)"
line=$(tail -1 "$EVID/probes.tsv"); [[ "$line" == D$'\t'200$'\t'200* ]] || fail "Phase D: UI/API nicht verfuegbar ($line)"

log "=== Scan mit Provider (Phase A-Zustand wiederhergestellt) ==="
scan=$(curl -s --insecure --user compat-admin:compat-admin-development-only -X POST -H "OCS-APIRequest: true" -H "Content-Type: application/json" -d '{"opt_in":"true"}' "https://pmorglife.ddev.site/index.php/apps/flz_permission_matrix/api/scan")
echo "$scan" | grep -q '"ok":true' || fail "Scan ohne gueltigen Opt-in/Provider fehlgeschlagen: $scan"
log "scan ok"

log "LIFECYCLE OK"
(cd "$PROJECT" && ddev stop --unlist) >> "$LOG" 2>&1
rm -rf "$PROJECT"
log "projekt zerstoert, Evidence: $EVID"
