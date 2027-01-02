(function() {
    const translate = (typeof window !== 'undefined' && typeof window.t === 'function') ? window.t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)

    // HTML-Escaping kommt aus dem app-lokalen flz_shared-Browser-Bundle (shared/ui,
    // im Template vor diesem Modul geladen); die lokale Kopie entfaellt.
    const shared = (typeof window !== 'undefined' && window.OCA && window.OCA.FlzPermissionMatrix && window.OCA.FlzPermissionMatrix.Shared) || {};
    const esc = shared.ui.esc;

    function byId(id) {
        return document.getElementById(id);
    }

    // Anzeigetexte: Maschinenwerte aus Scan und Data-Providern (Status, Abdeckung,
    // Wirkung, Vertrauensstufe, Zellensymbole, Diff-Typen, App-Quellen) werden nur
    // als deutsche Beschriftung ausgegeben; CSS-Klassen, Filter und Datenattribute
    // behalten die sprachneutralen Rohwerte.
    const LABELS = {
        NEW: translate('flz_permission_matrix', 'Neu'),
        APPROVED: translate('flz_permission_matrix', 'Freigegeben'),
        NOT_APPROVED: translate('flz_permission_matrix', 'Nicht freigegeben'),
        CHANGED: translate('flz_permission_matrix', 'Geändert'),
        UNKNOWN: translate('flz_permission_matrix', 'Unklar'),
        UNSUPPORTED: translate('flz_permission_matrix', 'Kein Detailadapter'),
        IMPLEMENTED: translate('flz_permission_matrix', 'Vollständig'),
        SUPPORTED: translate('flz_permission_matrix', 'Vollständig'),
        PARTIAL: translate('flz_permission_matrix', 'Teilweise'),
        AVAILABILITY_ONLY: translate('flz_permission_matrix', 'Nur App-Sichtbarkeit'),
        BASELINE: translate('flz_permission_matrix', 'Baseline'),
        VALID: translate('flz_permission_matrix', 'Gültig'),
        KNOWN: translate('flz_permission_matrix', 'Bekannt'),
        green: translate('flz_permission_matrix', 'Grün'),
        yellow: translate('flz_permission_matrix', 'Gelb'),
        red: translate('flz_permission_matrix', 'Rot'),
        allow: translate('flz_permission_matrix', 'Erlaubt'),
        deny: translate('flz_permission_matrix', 'Verweigert'),
        high: translate('flz_permission_matrix', 'Hoch'),
        medium: translate('flz_permission_matrix', 'Mittel'),
        low: translate('flz_permission_matrix', 'Niedrig'),
        'n/a': translate('flz_permission_matrix', 'k. A.'),
        AND: translate('flz_permission_matrix', 'UND'),
        Admin: translate('flz_permission_matrix', 'Administration'),
        AppPermission: translate('flz_permission_matrix', 'App-Berechtigung'),
        SharingPolicy: translate('flz_permission_matrix', 'Teilungsrichtlinie'),
        SharedFolder: translate('flz_permission_matrix', 'Geteilter Ordner'),
        ExternalStorage: translate('flz_permission_matrix', 'Externer Speicher'),
        Other: translate('flz_permission_matrix', 'Sonstiges'),
        NEW_APP: translate('flz_permission_matrix', 'Neue App'),
        PERMISSION_ADDED: translate('flz_permission_matrix', 'Berechtigung hinzugefügt'),
        PERMISSION_CHANGED: translate('flz_permission_matrix', 'Berechtigung geändert'),
        PERMISSION_REMOVED: translate('flz_permission_matrix', 'Berechtigung entfernt'),
        APP_GROUP_EXPANDED: translate('flz_permission_matrix', 'App-Gruppe erweitert'),
        DISABLED_APP: translate('flz_permission_matrix', 'App deaktiviert'),
        UNKNOWN_PERMISSION_SOURCE: translate('flz_permission_matrix', 'Unbekannte Rechtequelle'),
        present: translate('flz_permission_matrix', 'vorhanden'),
        removed: translate('flz_permission_matrix', 'entfernt'),
        critical: translate('flz_permission_matrix', 'Kritisch'),
        warning: translate('flz_permission_matrix', 'Warnung'),
        info: translate('flz_permission_matrix', 'Info'),
        shipped: translate('flz_permission_matrix', 'Nextcloud-Kern'),
        custom: translate('flz_permission_matrix', 'Lokal installiert'),
        appstore: translate('flz_permission_matrix', 'App-Store'),
        unknown: translate('flz_permission_matrix', 'Unbekannt')
    };

    function displayLabel(raw) {
        const value = String(raw ?? '');
        const label = LABELS[value];
        return label !== undefined ? label : value;
    }

    // Zell-Glyph: UND bleibt als Wort stehen (kein schmales &), damit die
    // Bedingung nicht kryptisch abgekuerzt wird. Tooltip/aria-label bleiben gleich.
    // Zellzeichen bleiben kompakt, damit schmale Gruppenspalten nicht mit langen
    // Woertern ueberlaufen; die Langform bleibt in title/aria-label erhalten.
    function cellGlyph(value) {
        const allowed = translate('flz_permission_matrix', 'Erlaubt');
        const denied = translate('flz_permission_matrix', 'Verweigert');
        const v = String(value || '');
        if (v === allowed) {
            return 'X';
        }
        if (v === denied) {
            return '✗';
        }
        if (v.startsWith(`${allowed} (`)) {
            return `X (${v.slice(allowed.length + 2)}`;
        }
        if (v.startsWith(`${denied} (`)) {
            return `✗ (${v.slice(denied.length + 2)}`;
        }
        return displayLabel(v);
    }

    function badge(value) {
        const raw = String(value || 'UNKNOWN');
        const key = raw.toLowerCase().replace(/[^a-z0-9_-]/g, '-');
        return `<span class="pm-badge pm-badge-${esc(key)}">${esc(displayLabel(raw))}</span>`;
    }

    /**
     * Status-Badge einer Matrixzeile. NOT_APPROVED und CHANGED werden bewusst nicht
     * mit Grund unterschieden: Fuer den BR-Switch zaehlen beide als „nicht
     * freigegeben“, der Blocker-Grund wird nicht angezeigt.
     */
    function statusBadge(row, options) {
        const status = String(row.status || 'UNKNOWN');
        // BR-Mitglieder schalten die Freigabe als Switch direkt in der Status-Spalte um
        if (options && options.canApprove && ['APPROVED', 'NOT_APPROVED', 'CHANGED'].includes(status)) {
            const label = displayLabel(status);
            // Schalter-Zustand kommt aus der BR-Registry (approvedRowKeys), nicht aus
            // dem abgeleiteten Status: applyApprovals stuft serverseitig nur hoch,
            // daher wuerde ein ON-Schalter ohne Registry-Eintrag nie umlegbar sein.
            const on = options && Array.isArray(options.approvedRowKeys)
                ? options.approvedRowKeys.includes(row.row_key)
                : status === 'APPROVED';
            const actionLabel = on
                ? translate('flz_permission_matrix', 'Freigabe zurücknehmen')
                : translate('flz_permission_matrix', 'Zeile freigeben');
            const hint = translate('flz_permission_matrix', 'Betriebsratsmitglieder können die Freigabe direkt an dieser Zeile schalten. Eine Rechteänderung durch den Datenschutzbeauftragten setzt die Freigabe zurück.');
            const info = `${label} — ${hint}`;
            return `<button type="button" role="switch" aria-checked="${on}" class="pm-switch${on ? ' pm-switch-on' : ' pm-switch-off'} pm-approval-toggle" data-row-approval="${esc(row.row_key || '')}" title="${esc(info)}" aria-label="${esc('BR-Freigabe: ' + actionLabel)}"><span class="pm-switch-knob" aria-hidden="true"></span></button>`;
        }
        return badge(status);
    }

    function empty(message) {
        return `<p class="pm-empty">${esc(message)}</p>`;
    }

    function groupCountLabel(count) {
        return count === 1 ? translate('flz_permission_matrix', '{count} Gruppe', {count: count}) : translate('flz_permission_matrix', '{count} Gruppen', {count: count});
    }

    function permissionCountLabel(count) {
        return count === 1 ? translate('flz_permission_matrix', '{count} Berechtigung', {count: count}) : translate('flz_permission_matrix', '{count} Berechtigungen', {count: count});
    }

    function renderOverview(snapshot) {
        if (!snapshot) {
            return empty(translate('flz_permission_matrix', 'Noch kein Snapshot vorhanden.'));
        }
        const summary = snapshot.summary || {};
        const organization = (snapshot.metadata || {}).organization_snapshot || {};
        const stats = [
            [translate('flz_permission_matrix', 'Nextcloud-Version'), snapshot.nextcloud_version],
            [translate('flz_permission_matrix', 'Letzter Scan'), formatTimestamp(snapshot.created_at)],
            [translate('flz_permission_matrix', 'Organisationsvertrag'), `${displayLabel(organization.status || 'UNKNOWN')} · v${organization.contract_version || 0} · Definition ${organization.definition_version || 0}`],
            [translate('flz_permission_matrix', 'Organisationsprüfsumme'), organization.checksum || translate('flz_permission_matrix', 'nicht verfügbar')],
            [translate('flz_permission_matrix', 'Gruppen'), summary.group_count],
            [translate('flz_permission_matrix', 'Gruppenfamilien'), summary.group_family_count],
            [translate('flz_permission_matrix', 'Aktivierte Apps'), summary.app_count],
            [translate('flz_permission_matrix', 'Gruppenbeschraenkte Apps'), summary.restricted_app_count],
            [translate('flz_permission_matrix', 'Berechtigungsobjekte'), summary.object_count],
            [translate('flz_permission_matrix', 'Warnungen'), summary.warning_count],
            [translate('flz_permission_matrix', 'Apps ohne Detailadapter'), summary.unsupported_count]
        ];

        return `
            <div class="pm-compliance">${badge(summary.compliance_status || 'UNKNOWN')}</div>
            <div class="pm-stats">
                ${stats.map(([label, value]) => `<div class="pm-stat flz-box"><span>${esc(label)}</span><strong>${esc(value ?? '-')}</strong></div>`).join('')}
            </div>
            <div class="pm-warning-list">${renderWarnings(snapshot)}</div>
            <p class="pm-hint">${translate('flz_permission_matrix', 'Apps ohne Detailadapter sind in der Übersicht der Abdeckungs-Cluster im Tab „Apps“ gruppiert.')}</p>
        `;
    }

    function renderWarnings(snapshot) {
        // "Kein Detailadapter" ist offene Abdeckung (siehe Abdeckungs-Cluster im
        // Apps-Tab) und keine Warnung — auch nicht in älteren Bestands-Snapshots.
        const warnings = [...(snapshot.warnings || [])]
            .filter((warning) => !/kein Detailadapter vorhanden\.?$/i.test(String(warning)));
        if (!warnings.length) {
            return '';
        }

        return `<h2>Warnungen</h2><ul>${warnings.map((warning) => `<li>${esc(warning)}</li>`).join('')}</ul>`;
    }

    /** Zeitstempel sprachabhaengig lesbar (de: 05.07.2026, 12:00). */
    function formatTimestamp(value) {
        const raw = String(value ?? '');
        const date = new Date(raw);
        if (raw === '' || Number.isNaN(date.getTime())) {
            return raw || '-';
        }
        const locale = (typeof document !== 'undefined' && document.documentElement?.lang)
            || (typeof navigator !== 'undefined' && navigator.language)
            || 'de';
        return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(date);
    }

    /**
     * Abdeckungs-Cluster je App. Vertrag: Detailabdeckung wird nur behauptet, wenn
     * ein echter Adapter oder PermissionProvider existiert; fremde Apps ohne Adapter
     * bleiben ehrlich "Kein Detailadapter" (offen), Kern-Apps "Nextcloud-Default".
     */
    const CLUSTER_ORDER = ['implemented', 'partial', 'nextcloud-default', 'availability', 'unsupported', 'unknown'];

    function coverageCluster(snapshot, appId) {
        const coverage = adapterCoverage(snapshot, appId);
        if ((coverage === 'UNSUPPORTED' || coverage === 'UNKNOWN') && appSource(snapshot, appId) === 'shipped') {
            return 'nextcloud-default';
        }
        if (coverage === 'IMPLEMENTED') {
            return 'implemented';
        }
        if (coverage === 'PARTIAL') {
            return 'partial';
        }
        if (coverage === 'UNSUPPORTED') {
            return 'unsupported';
        }
        const statuses = (snapshot.adapter_status || [])
            .filter((entry) => String(entry.app_id) === String(appId))
            .map((entry) => String(entry.status || 'UNKNOWN'));
        if (statuses.length > 0 && statuses.every((status) => status === 'AVAILABILITY_ONLY')) {
            return 'availability';
        }
        return 'unknown';
    }

    function clusterLabel(cluster) {
        return {
            implemented: translate('flz_permission_matrix', 'Vollständig abgedeckt (eigener Adapter/Provider)'),
            partial: translate('flz_permission_matrix', 'Teilweise abgedeckt'),
            'nextcloud-default': translate('flz_permission_matrix', 'Nextcloud-Default (Kern-Apps)'),
            availability: translate('flz_permission_matrix', 'Nur App-Sichtbarkeit'),
            unsupported: translate('flz_permission_matrix', 'Kein Detailadapter (offen)'),
            unknown: translate('flz_permission_matrix', 'Unklar'),
        }[cluster] || cluster;
    }

    function renderCoverageClusters(snapshot) {
        const apps = snapshot.apps || [];
        const clusters = new Map(CLUSTER_ORDER.map((cluster) => [cluster, []]));
        apps.forEach((app) => {
            const cluster = coverageCluster(snapshot, app.app_id);
            clusters.get(clusters.has(cluster) ? cluster : 'unknown').push(app);
        });
        const rows = CLUSTER_ORDER
            .map((cluster) => ({ cluster, apps: clusters.get(cluster) || [] }))
            .filter((entry) => entry.apps.length > 0);
        if (!rows.length) {
            return '';
        }

        return `
            <h2>${translate('flz_permission_matrix', 'Abdeckungs-Cluster')}</h2>
            <p>${translate('flz_permission_matrix', 'Für diese Apps ist noch keine Detailquelle angebunden, sofern kein Adapter/Provider existiert. Geplant ist je App ein eigener Adapter, ein Scan app-eigener Berechtigungsmechanismen oder die native Nextcloud-Gruppenzuweisung.')}</p>
            <div class="pm-table-wrap flz-table-wrap" tabindex="0" role="region" aria-label="${esc(translate('flz_permission_matrix', 'Apps nach Abdeckungs-Cluster gruppiert'))}">
                <table class="pm-table pm-cluster-table flz-table">
                    <thead><tr><th scope="col">${translate('flz_permission_matrix', 'Cluster')}</th><th scope="col">${translate('flz_permission_matrix', 'Anzahl')}</th><th scope="col">${translate('flz_permission_matrix', 'Apps')}</th></tr></thead>
                    <tbody>
                        ${rows.map(({ cluster, apps: clusterApps }) => `
                            <tr>
                                <th scope="row">${esc(clusterLabel(cluster))}</th>
                                <td>${clusterApps.length}</td>
                                <td>${clusterApps.map((app) => `<span class="pm-app-chip">${coverageBadge(snapshot, app.app_id)} ${esc(app.display_name || app.app_id)}</span>`).join(' ')}</td>
                            </tr>`).join('')}
                    </tbody>
                </table>
            </div>`;
    }

    /**
     * Zweck: Trennt die Abdeckung app-spezifischer Detailrechte vom Status einzelner Matrixzeilen.
     *
     * Vertrag:
     * - AVAILABILITY_ONLY belegt nur die bekannte App-Sichtbarkeit und ist kein Detailadapter.
     * - SUPPORTED (vollständiger PermissionProvider) und IMPLEMENTED (spezialisierter Adapter)
     *   bedeuten beide vollständige Detailabdeckung; eigene Apps mit Provider liefern SUPPORTED.
     */
    function adapterCoverage(snapshot, appId) {
        const statuses = (snapshot.adapter_status || [])
            .filter((entry) => String(entry.app_id) === String(appId) && entry.status !== 'AVAILABILITY_ONLY')
            .map((entry) => String(entry.status || 'UNKNOWN'));
        if (statuses.includes('IMPLEMENTED') || statuses.includes('SUPPORTED')) return 'IMPLEMENTED';
        if (statuses.includes('PARTIAL')) return 'PARTIAL';
        if (statuses.includes('UNSUPPORTED')) return 'UNSUPPORTED';
        return 'UNKNOWN';
    }

    /**
     * Zweck: Zeigt die technische Zugriffsbedingung mit Quelle und Aussagesicherheit.
     *
     * Spiegelung:
     * - PHP: AccessRule::toArray() liefert condition_text, source und confidence.
     */
    function renderRuleList(row) {
        const rules = Array.isArray(row.access_rules) ? row.access_rules : [];
        if (!rules.length) {
            return '';
        }

        return `<ul class="pm-rule-list">${rules.map((rule) => {
            // Die Bedingung wird nicht erneut in der ersten Spalte formuliert: die
            // Zeilenbeschreibung (detail) enthaelt sie bereits, die Zellen tragen die
            // Gruppenanteile. Hier bleibt nur die Quellzeile mit Wirkung und Sicherheit.
            return `
            <li><small>${esc(displayLabel(rule.effect || 'allow'))} · ${esc(rule.source || row.source || '')} · ${esc(displayLabel(rule.confidence || row.confidence || 'low'))}</small>
            </li>`;
        }).join('')}</ul>`;
    }

    /**
     * Zweck: App-Quelle aus dem Snapshot-Inventar (shipped/custom/appstore).
     */
    function appSource(snapshot, appId) {
        const apps = Array.isArray(snapshot.apps) ? snapshot.apps : [];
        const hit = apps.find((app) => String(app.app_id) === String(appId));
        return hit ? String(hit.source || '') : '';
    }

    /**
     * Zweck: Abdeckungs-Badge je App. Mit Nextcloud ausgelieferte Kern-Apps ohne
     * Detailadapter bedeuten fachlich "Nextcloud-Default" (App-Verfügbarkeit über die
     * Nextcloud-App-Konfiguration), nicht "Kein Detailadapter".
     */
    function isNextcloudDefaultCoverage(snapshot, appId) {
        const coverage = adapterCoverage(snapshot, appId);
        return (coverage === 'UNSUPPORTED' || coverage === 'UNKNOWN') && appSource(snapshot, appId) === 'shipped';
    }

    function coverageBadge(snapshot, appId) {
        if (isNextcloudDefaultCoverage(snapshot, appId)) {
            return `<span class="pm-badge pm-badge-nextcloud-default">${esc(translate('flz_permission_matrix', 'Nextcloud-Default'))}</span>`;
        }
        return badge(adapterCoverage(snapshot, appId));
    }

    /**
     * Zweck: Ordnet gefilterte Berechtigungszeilen strikt nach App und innerhalb der App nach Fachbegriff.
     *
     * Vertrag:
     * - Jede Matrixzeile erscheint genau in einem App-Abschnitt; die App-Anzeige stammt bevorzugt
     *   aus dem Snapshot-Inventar und faellt sonst auf die App-ID zurueck.
     * - Die App-Nutzung über die Nextcloud-Berechtigung (object_type App / Detail App-Nutzung)
     *   sortiert innerhalb der App an erster Stelle.
     */
    function isAppUsageRow(row) {
        return row.object_type === 'App' || row.detail === 'App-Nutzung';
    }

    function matrixSections(snapshot, filters) {
        const labels = new Map((snapshot.apps || []).map((app) => [String(app.app_id), String(app.display_name || app.app_id)]));
        const appFilter = String(filters.app || '').toLowerCase();
        const textFilter = String(filters.text || '').toLowerCase();
        const rows = (snapshot.matrix || []).filter((row) => {
            const appId = String(row.app_id || '');
            const appLabel = labels.get(appId) || appId;
            if (appFilter && !`${appId} ${appLabel}`.toLowerCase().includes(appFilter)) {
                return false;
            }
            if (filters.status && row.status !== filters.status) {
                return false;
            }
            if (filters.coverage && adapterCoverage(snapshot, appId) !== filters.coverage) {
                return false;
            }
            if (textFilter) {
                const rules = (row.access_rules || []).flatMap((rule) => [rule.condition_text, rule.source, rule.permission, rule.scope]);
                const haystack = [row.object_type, appId, appLabel, row.object, row.detail, row.permission_type, row.status, ...rules].join(' ').toLowerCase();
                if (!haystack.includes(textFilter)) {
                    return false;
                }
            }
            return true;
        }).sort((a, b) => {
            const appComparison = String(a.app_id).localeCompare(String(b.app_id), 'de', { numeric: true, sensitivity: 'base' });
            if (appComparison !== 0) {
                return appComparison;
            }
            // Die generelle App-Nutzung (Nextcloud-Berechtigung) steht innerhalb jeder App an erster Stelle.
            const usageA = isAppUsageRow(a) ? 0 : 1;
            const usageB = isAppUsageRow(b) ? 0 : 1;
            if (usageA !== usageB) {
                return usageA - usageB;
            }
            return `${a.object_type} ${a.object}`.localeCompare(`${b.object_type} ${b.object}`, 'de', { numeric: true, sensitivity: 'base' });
        });

        const sections = [];
        rows.forEach((row) => {
            const appId = String(row.app_id || translate('flz_permission_matrix', 'unbekannt'));
            let section = sections[sections.length - 1];
            if (!section || section.appId !== appId) {
                section = { appId, label: labels.get(appId) || appId, rows: [] };
                sections.push(section);
            }
            section.rows.push(row);
        });

        return sections;
    }

    function renderMatrix(snapshot, filters, options = {}) {
        if (!snapshot) {
            return empty(translate('flz_permission_matrix', 'Keine Matrixdaten vorhanden.'));
        }
        const groupFilter = filters.group || '';
        const availableColumns = groupColumns(snapshot, filters.groupMode || 'summary');
        const groups = groupFilter
            ? availableColumns.filter((column) => column.key === groupFilter)
            : availableColumns;
        const sections = matrixSections(snapshot, filters);
        const collapsedApps = new Set(filters.collapsedApps || []);
        const columnCount = 2 + groups.length;

        if (!sections.length) {
            return empty(translate('flz_permission_matrix', 'Keine Matrixzeilen fuer diese Filter.'));
        }

        const groupCells = (row) => groups.map((group) => {
            const cell = aggregateCell(row.cells || {}, group);
            const accessibleValue = group.type === 'family'
                ? `${group.label}: ${cell.value}. ${translate('flz_permission_matrix', 'Einzelwerte')}: ${cell.title}`
                : `${group.label}: ${cell.value}`;
            const writable = options.canManage && (options.writableRows || []).includes(row.row_key);
            const rightAttrs = writable
                ? ` data-cell-right="${esc(row.row_key)}" data-cell-group="${esc(group.key)}" role="button" tabindex="0" aria-label="${esc(translate('flz_permission_matrix', 'Recht für diese Gruppe ändern'))}"`
                : '';
            // Nicht änderbare Zellen bleiben klickbar und öffnen das Erklärungs-Popup.
            const readonlyAttrs = (!writable && row.row_key)
                ? ` data-cell-readonly="${esc(row.row_key)}" data-cell-group="${esc(group.key)}" role="button" tabindex="0" aria-label="${esc(translate('flz_permission_matrix', 'Warum kann dieses Recht nicht geändert werden?'))}"`
                : '';
            // Änderungs-Icon nur wenn seit der letzten BR-Freigabe Änderungen für diese
            // Zeile + Gruppe vorliegen (bei Familien: Änderung einer Mitgliedgruppe).
            const rowChanges = (options.rowChanges || {})[row.row_key] || [];
            const cellChanges = rowChanges.filter((change) => change.group_key === group.key
                || (Array.isArray(group.groups) && group.groups.includes(change.group_key)));
            const changeIcon = cellChanges.length
                ? `<button type="button" class="pm-cell-change" data-cell-change="${esc(row.row_key)}" data-cell-change-group="${esc(group.key)}" title="${esc(translate('flz_permission_matrix', 'Änderungen seit der letzten Freigabe anzeigen'))}" aria-label="${esc(translate('flz_permission_matrix', 'Änderungen seit der letzten Freigabe anzeigen'))}">!</button>`
                : '';
            return `<td class="pm-cell pm-cell-${cell.className}${writable ? ' pm-cell-writable' : ' pm-cell-readonly'}"${rightAttrs}${readonlyAttrs} title="${esc(cell.title)}" aria-label="${esc(accessibleValue)}">${esc(cellGlyph(cell.value))}${changeIcon}</td>`;
        }).join('');

        // Status-Spalte: BR sieht einen Switch (an = grün, aus = rot); andere nur das Badge.
        const statusCellAttrs = (row) => {
            const status = String(row.status || 'UNKNOWN');
            if (options.canApprove && ['APPROVED', 'NOT_APPROVED', 'CHANGED'].includes(status)) {
                return status === 'APPROVED' ? ' class="pm-status-cell pm-freigabe-on"' : ' class="pm-status-cell pm-freigabe-off"';
            }
            return ' class="pm-status-cell"';
        };

        // Notizen sind getrennt: DPO-Bewertungsnotizen (cellNotes) und BR-Klärungsvermerke
        // (brNotes). Jeder sieht die eigene Ablage als Editor-Button und die andere
        // Seite read-only über ein Info-Icon („i“), sobald dort eine Notiz existiert.
        const statusActions = (row) => {
            const rowKey = row.row_key || '';
            if (!rowKey) {
                return '';
            }
            const dpoNotes = options.cellNotes || {};
            const brNotes = options.brNotes || {};
            const parts = [];
            if (options.canManage) {
                const note = dpoNotes[rowKey];
                const hasNote = Boolean(note && note.note);
                const label = translate('flz_permission_matrix', hasNote ? 'Notiz bearbeiten' : 'Notiz hinzufügen');
                parts.push(`<button type="button" class="pm-cell-note${hasNote ? ' pm-cell-note-set' : ''}" data-cell-note="${esc(rowKey)}" title="${esc(label)}" aria-label="${esc(label)}">${esc(translate('flz_permission_matrix', 'Notiz'))}</button>`);
                if (brNotes[rowKey] && brNotes[rowKey].note) {
                    const infoLabel = translate('flz_permission_matrix', 'BR-Notiz anzeigen');
                    parts.push(`<button type="button" class="pm-note-info" data-note-info="br" data-note-row="${esc(rowKey)}" title="${esc(infoLabel)}" aria-label="${esc(infoLabel)}">i</button>`);
                }
            } else if (options.canApprove) {
                const note = brNotes[rowKey];
                const hasNote = Boolean(note && note.note);
                const label = translate('flz_permission_matrix', hasNote ? 'Klärungsvermerk bearbeiten' : 'Klärungsvermerk hinzufügen');
                parts.push(`<button type="button" class="pm-cell-note${hasNote ? ' pm-cell-note-set' : ''}" data-br-note="${esc(rowKey)}" title="${esc(label)}" aria-label="${esc(label)}">${esc(translate('flz_permission_matrix', 'Klärung'))}</button>`);
                if (dpoNotes[rowKey] && dpoNotes[rowKey].note) {
                    const infoLabel = translate('flz_permission_matrix', 'DPO-Notiz anzeigen');
                    parts.push(`<button type="button" class="pm-note-info" data-note-info="dpo" data-note-row="${esc(rowKey)}" title="${esc(infoLabel)}" aria-label="${esc(infoLabel)}">i</button>`);
                }
            }
            return parts.join('');
        };

        // Eine Spalte zeigt nur die fachliche Beschreibung der Berechtigung (detail).
        // Objektname, Typ/Art und die technische Quellzeile (Wirkung · Quelle · Sicherheit)
        // sind Wiederholung bzw. für Nutzer uninteressant und entfallen (Entscheidung Simon).
        // Ohne anzeigbares Detail (z. B. Nextcloud-Default-Zeilen) bleibt der Objektname als Zeilenanker.
        const matrixRow = (row, suppressDetail) => `
            <tr>
                <th scope="row" class="pm-permission-cell${row.status === 'NEW' ? ' pm-cell-new' : ''}">
                    ${row.status === 'NEW' ? '<span class="pm-new-ribbon" aria-hidden="true"></span>' : ''}
                    ${suppressDetail ? esc(row.object) : esc(row.detail || '-')}
                </th>
                <td${statusCellAttrs(row)}>${statusBadge(row, options)}${statusActions(row)}</td>
                ${groupCells(row)}
            </tr>`;

        // App ohne Detailabdeckung: eine einzige Zeile, die App-Kopf UND die App-Nutzung
        // (mit ihren X-Zellen) vereint — keine doppelte App-Zeile, kein Leerraum.
        // Bei Nextcloud-Default (Kern-Apps) entfaellt die Aufschlüsselung
        // „1 Berechtigung / App-Verfügbarkeit / App-Nutzung“ — sie ergibt sich aus der Abdeckung.
        const flatRow = (section) => {
            const row = section.rows[0];
            const nextcloudDefault = isNextcloudDefaultCoverage(snapshot, section.appId);
            return `
            <tr class="pm-app-heading pm-app-heading-flat">
                <th scope="row" class="pm-permission-cell">
                    <span class="pm-app-heading-label">
                        <strong>${esc(section.label)}</strong>
                        <span class="pm-coverage">${translate('flz_permission_matrix', 'Detailabdeckung')} ${coverageBadge(snapshot, section.appId)}</span>
                        ${nextcloudDefault ? '' : `<small>${esc(permissionCountLabel(section.rows.length))}</small>`}
                    </span>
                    ${nextcloudDefault ? '' : `<small class="pm-row-subline">${esc(displayLabel(row.permission_type))}</small>
                    <small class="pm-row-subline">${esc(row.detail || '')}${renderRuleList(row)}</small>`}
                </th>
                <td${statusCellAttrs(row)}>${statusBadge(row, options)}${statusActions(row)}</td>
                ${groupCells(row)}
            </tr>`;
        };

        return `
            <div class="pm-matrix-toolbar flz-buttonset" aria-label="Matrixdarstellung steuern">
                <button type="button" data-matrix-action="expand-all">Alle Apps aufklappen</button>
                <button type="button" data-matrix-action="collapse-all">Alle Apps einklappen</button>
                <span>${esc(sections.length)} Apps · Gruppenueberschrift anklicken, um eine Gruppe zu fokussieren</span>
            </div>
            <details class="pm-legend flz-details">
                <summary>${translate('flz_permission_matrix', 'Legende der Zellzeichen')}</summary>
                <ul>
                    <li><strong>X</strong> – ${translate('flz_permission_matrix', 'Recht vorhanden (grün): Gruppenrecht oder Richtlinienwirkung „Erlaubt“')}</li>
                    <li><strong>✗</strong> – ${translate('flz_permission_matrix', 'explizite Richtlinienwirkung „Verweigert“ (rot)')}</li>
                    <li><strong>-</strong> – ${translate('flz_permission_matrix', 'kein Recht')}</li>
                    <li><strong>k. A.</strong> – ${translate('flz_permission_matrix', 'Zeile fachlich nicht auf Gruppen anwendbar (z. B. Datenschutzgrenze Dateiinhalte)')}</li>
                    <li><strong>?</strong> – ${translate('flz_permission_matrix', 'technisch nicht eindeutig auslesbar')}</li>
                    <li><strong>UND</strong> – ${translate('flz_permission_matrix', 'markierte Gruppenbedingungen müssen gemeinsam erfüllt sein')}</li>
                    <li><strong>R/W/C/D/S/A</strong> – ${translate('flz_permission_matrix', 'Datei-Rechte: Lesen, Schreiben/Bearbeiten, Erstellen/Hochladen, Löschen, Teilen/Freigeben, Administrieren/Verwalten')}</li>
                    <li><strong>X (n/m)</strong> – ${translate('flz_permission_matrix', 'bei Gruppenfamilien: nur n von m Gruppen haben dieses Recht (gilt auch für ✗)')}</li>
                    <li><strong>gemischt (x/y)</strong> – ${translate('flz_permission_matrix', 'bei Gruppenfamilien: unterschiedliche Rechte über die Einzelgruppen (Details im Tooltip)')}</li>
                </ul>
            </details>
            <div class="pm-matrix-scroll-track" data-pm-matrix-scroll-track tabindex="0" role="region" aria-label="Berechtigungsmatrix horizontal scrollen" aria-controls="pm-matrix-table" hidden><div data-pm-matrix-scroll-spacer></div></div>
            <div class="pm-table-wrap flz-table-wrap" data-pm-matrix-scroll tabindex="0" aria-label="${esc(translate('flz_permission_matrix', 'Berechtigungsmatrix, horizontal scrollen'))}">
                <table id="pm-matrix-table" class="pm-table flz-table">
                    <thead><tr>
                        <th scope="col">Berechtigung</th><th scope="col">${translate('flz_permission_matrix', 'BR-Freigabe')}</th>
                        ${groups.map((group) => `<th scope="col" class="pm-group-col"><button type="button" class="pm-group-head" data-group-focus="${esc(group.key)}" aria-pressed="${groupFilter === group.key ? 'true' : 'false'}"${groupTitleAttr(group)}>${esc(group.label)}${group.type === 'family' ? `<small>${groupCountLabel(group.count)}</small>` : ''}</button></th>`).join('')}
                    </tr></thead>
                    ${sections.map((section) => {
                        const coverage = adapterCoverage(snapshot, section.appId);
                        // Apps ohne Detailabdeckung bleiben ohne aufklappbaren Bereich:
                        // Ihre Zeile (mit den X-Zellen) wird direkt angezeigt.
                        const collapsible = coverage === 'IMPLEMENTED' || coverage === 'PARTIAL' || section.rows.length > 1;
                        const collapsed = collapsible && collapsedApps.has(section.appId);
                        if (!collapsible) {
                            return `<tbody class="pm-app-section pm-app-section-flat" data-app-section="${esc(section.appId)}">${flatRow(section)}
                            </tbody>`;
                        }
                        return `<tbody class="pm-app-section" data-app-section="${esc(section.appId)}">
                            <tr class="pm-app-heading">
                                <th colspan="${columnCount}">
                                    <button type="button" data-app-toggle="${esc(section.appId)}" aria-expanded="${collapsed ? 'false' : 'true'}">
                                        <span aria-hidden="true">${collapsed ? '▸' : '▾'}</span>
                                        <strong>${esc(section.label)}</strong>
                                        <span class="pm-coverage">${translate('flz_permission_matrix', 'Detailabdeckung')} ${coverageBadge(snapshot, section.appId)}</span>
                                        <small>${esc(permissionCountLabel(section.rows.length))}</small>
                                    </button>
                                </th>
                            </tr>
                            ${collapsed ? '' : section.rows.map((row) => matrixRow(row, isNextcloudDefaultCoverage(snapshot, section.appId))).join('')}
                        </tbody>`;
                    }).join('')}
                </table>
            </div>
        `;
    }

    // Apps-Ansicht: kompakte Positivliste der aktivierten Apps; Details klappen pro
    // App auf, Export als CSV/PDF. Die Detailabdeckung bleibt der Matrix vorbehalten.
    function renderApps(snapshot) {
        if (!snapshot) {
            return empty(translate('flz_permission_matrix', 'Keine Appdaten vorhanden.'));
        }
        const apps = snapshot.apps || [];
        if (!apps.length) {
            return empty(translate('flz_permission_matrix', 'Keine aktivierten Apps vorhanden.'));
        }
        return `
            <div class="pm-apps-toolbar">
                <h2>${translate('flz_permission_matrix', 'Aktivierte Apps')} (${apps.length})</h2>
                <div class="pm-apps-export">
                    <button type="button" data-export="apps-csv">CSV</button>
                    <button type="button" data-export="apps-pdf">PDF</button>
                </div>
            </div>
            <ul class="pm-list pm-apps-list">
                ${apps.map((app) => `
                    <li class="pm-list-item flz-box pm-app-item">
                        <button type="button" class="pm-app-toggle" data-app-details="${esc(app.app_id)}" aria-expanded="false">
                            <strong>${esc(app.display_name || app.app_id)}</strong>
                            <small>${esc(app.app_id)} · ${esc(app.version || '')}</small>
                            ${app.restricted ? `<span class="pm-badge">${esc(translate('flz_permission_matrix', 'gruppenbeschränkt'))}</span>` : ''}
                        </button>
                        <dl class="pm-app-details" data-app-details-panel="${esc(app.app_id)}" hidden>
                            <dt>App-ID</dt><dd>${esc(app.app_id)}</dd>
                            <dt>Version</dt><dd>${esc(app.version)}</dd>
                            <dt>Quelle</dt><dd>${esc(displayLabel(app.source))}</dd>
                            <dt>${translate('flz_permission_matrix', 'Gruppenbeschraenkt')}</dt><dd>${esc(app.restricted ? translate('flz_permission_matrix', 'ja') : translate('flz_permission_matrix', 'nein'))}</dd>
                            <dt>${translate('flz_permission_matrix', 'Gruppen')}</dt><dd>${esc(app.groups && app.groups.length ? app.groups.join(', ') : translate('flz_permission_matrix', 'global'))}</dd>
                        </dl>
                    </li>
                `).join('')}
            </ul>
        `;
    }

    /**
     * Zweck: First-Start-Seite — kanonische BR-Gruppen (Mitglieder/Vorsitz/Stellvertretung)
     * auswählen. Vorhandene Gruppen werden als Optionen angeboten, erkannte Kandidaten
     * (Organisationsvertrag bzw. Namensabgleich) sind vorausgewählt.
     */
    function renderDpoSetup(dpo) {
        if (!dpo) {
            return empty(translate('flz_permission_matrix', 'Kein Erststart-Stand verfügbar.'));
        }
        const t = (text, params) => translate('flz_permission_matrix', text, params);
        const done = Boolean(dpo.first_start_done);
        const effective = dpo.effective_group || '—';
        const groups = Array.isArray(dpo.groups) ? dpo.groups : [];
        const options = groups.map((gid) => `<option value="${esc(gid)}"${gid === dpo.pinned_group ? ' selected' : ''}>${esc(gid)}</option>`).join('');
        return `<section class="pm-dpo-setup" aria-labelledby="pm-dpo-heading">
            <h3 id="pm-dpo-heading">${esc(t('DPO-Rolle (Datenschutzbeauftragte)'))}</h3>
            <p>${esc(t('Beim Erststart wird die Rolle des Datenschutzbeauftragten eingerichtet, sofern keine vergleichbare Rolle gewählt wurde.'))}</p>
            <p role="status">${esc(t('Status:'))} ${done ? esc(t('Erststart abgeschlossen')) : esc(t('Erststart offen'))} · ${esc(t('Effektive DPO-Gruppe:'))} <strong>${esc(effective)}</strong></p>
            <label class="pm-setup-field">${esc(t('Vorhandene Gruppe als DPO-Rolle verwenden'))}
                <select name="dpo_group" data-dpo-group>${options ? `<option value="">—</option>${options}` : ''}</select>
            </label>
            <div class="pm-dpo-actions">
                <button type="button" data-dpo-action="select">${esc(t('Ausgewählte Gruppe verwenden'))}</button>
                <button type="button" data-dpo-action="spawn">${esc(t('Datenschutzbeauftragte neu anlegen'))}</button>
                <button type="button" data-dpo-action="defer">${esc(t('Später einrichten'))}</button>
            </div>
        </section>`;
    }

    function renderSetup(setup) {
        if (!setup || !setup.roles) {
            return empty(translate('flz_permission_matrix', 'Kein Erststart-Stand verfügbar.'));
        }
        const roleLabels = {
            member: translate('flz_permission_matrix', 'BR-Mitglieder (kanonische Gruppe)'),
            chair: translate('flz_permission_matrix', 'BR-Vorsitzende'),
            deputy: translate('flz_permission_matrix', 'BR-Stellvertretende'),
        };
        const sourceLabels = {
            'app-config': translate('flz_permission_matrix', 'app-lokal festgelegt'),
            organization: translate('flz_permission_matrix', 'aus dem Organisationsvertrag übernommen'),
            none: translate('flz_permission_matrix', 'noch nicht festgelegt'),
        };
        const detectedLabels = {
            organization: translate('flz_permission_matrix', 'Organisationsvertrag'),
            'name-match': translate('flz_permission_matrix', 'Namensabgleich'),
        };
        const groups = Array.isArray(setup.groups) ? setup.groups : [];
        const adminUrl = (window.OC && typeof window.OC.generateUrl === 'function')
            ? window.OC.generateUrl('/settings/admin/flz_permission_matrix')
            : '/settings/admin/flz_permission_matrix';
        const roleSelect = (role, required) => {
            const resolved = setup.roles[role] || { group_id: null, source: 'none', candidates: [] };
            const candidates = Array.isArray(resolved.candidates) ? resolved.candidates : [];
            const selected = resolved.group_id || (candidates[0] && candidates[0].group_id) || '';
            // Fehlende Gruppen (z. B. Vertragsgruppe, die auf der Instanz noch nicht
            // existiert) werden als Neuanlage-Vorschlag "new:<name>" angeboten; das
            // Anlegen erfolgt erst beim expliziten Speichern.
            const options = groups.map((gid) => `<option value="${esc(gid)}"${gid === selected ? ' selected' : ''}>${esc(gid)}</option>`).join('')
                + candidates.filter((c) => !groups.includes(c.group_id)).map((c) => `<option value="new:${esc(c.group_id)}"${c.group_id === selected ? ' selected' : ''}>${esc(c.group_id)} (${esc(translate('flz_permission_matrix', 'neu anlegen'))})</option>`).join('');
            const sources = candidates.map((c) => detectedLabels[c.detected_via] || c.detected_via).join(', ');
            const hint = [
                sourceLabels[resolved.source] || resolved.source,
                candidates.length ? translate('flz_permission_matrix', 'Vorschläge erkannt über: {sources}', { sources }) : '',
            ].filter(Boolean).join(' · ');
            return `<label class="pm-setup-field">${esc(roleLabels[role])}
                <select name="${esc(role)}" data-setup-role="${esc(role)}"${required ? ' required' : ''}>${required ? '' : '<option value="">—</option>'}${options}</select>
                <small>${esc(hint)}</small>
            </label>`;
        };

        const setupDone = Boolean(setup.app_configured ?? setup.configured ?? false);
        const incompleteNotice = setupDone ? '' : `
                <p class="pm-notice pm-notice-warning" role="status">${esc(translate('flz_permission_matrix', 'Die Ersteinrichtung ist noch nicht abgeschlossen.'))}
                    <a href="${esc(adminUrl)}">${esc(translate('flz_permission_matrix', 'Zum Adminbereich'))}</a>
                </p>`;

        return `
            <section class="pm-setup-panel flz-box" aria-labelledby="pm-setup-heading">
                <h2 id="pm-setup-heading">${esc(translate('flz_permission_matrix', 'Erststart: BR-Gruppen festlegen'))}</h2>
                ${incompleteNotice}
                <p>${esc(translate('flz_permission_matrix', 'Legen Sie die kanonischen Gruppen für Betriebsratsmitglieder, Vorsitzende und Stellvertretende fest. Alle Apps der Suite nutzen dieselben Gruppen; vorhandene Gruppen werden erkannt und vorgeschlagen, fehlende Gruppen können hier neu angelegt werden.'))}</p>
                <form id="pm-setup-form" class="pm-setup-form">
                    ${roleSelect('member', true)}${roleSelect('chair', false)}${roleSelect('deputy', false)}
                    <button type="submit" data-setup-save>${esc(translate('flz_permission_matrix', 'Grundeinstellungen speichern'))}</button>
                </form>
            </section>`;
    }

    function renderGroups(snapshot) {
        if (!snapshot) {
            return empty(translate('flz_permission_matrix', 'Keine Gruppendaten vorhanden.'));
        }
        return `
            <div class="pm-list">
                ${groupColumns(snapshot, 'summary').map((entry) => {
                    const active = (snapshot.matrix || []).filter((row) => {
                        const cell = aggregateCell(row.cells || {}, entry);
                        return !['-', 'n/a'].includes(cell.value);
                    });
                    const unknown = active.filter((row) => {
                        const cell = aggregateCell(row.cells || {}, entry);
                        return ['unknown', 'mixed'].includes(cell.className) || ['UNKNOWN', 'UNSUPPORTED'].includes(row.status);
                    });
                    return `
                        <article class="pm-list-item flz-box">
                            <h2${groupTitleAttr(entry)}>${esc(entry.label)}</h2>
                            <dl>
                                <dt>${translate('flz_permission_matrix', 'Typ')}</dt><dd>${entry.type === 'family' ? translate('flz_permission_matrix', 'Gruppenfamilie') : translate('flz_permission_matrix', 'Einzelgruppe')}</dd>
                                <dt>${translate('flz_permission_matrix', 'Bedeutung')}</dt><dd>${badge(entry.meaning_status || 'UNKNOWN')}</dd>
                                <dt>Enthaltene Gruppen</dt><dd>${esc(entry.count)}</dd>
                                <dt>Relevante Rechte</dt><dd>${esc(active.length)}</dd>
                                <dt>Unklare Bereiche</dt><dd>${esc(unknown.length)}</dd>
                            </dl>
                            ${entry.type === 'family' ? `<details class="flz-details"><summary>${translate('flz_permission_matrix', 'Rohgruppen anzeigen')}</summary><ul>${entry.groups.map((group) => `<li>${esc(group)}</li>`).join('')}</ul></details>` : ''}
                        </article>
                    `;
                }).join('')}
            </div>
        `;
    }

    function renderSnapshots(items, baselineId, canManage) {
        if (!items || !items.length) {
            return empty(translate('flz_permission_matrix', 'Keine Snapshots vorhanden.'));
        }
        return `
            <div class="pm-table-wrap flz-table-wrap" tabindex="0" aria-label="${esc(translate('flz_permission_matrix', 'Snapshotliste, horizontal und vertikal scrollen'))}">
                <table class="pm-table flz-table">
                    <thead><tr><th scope="col">Snapshot</th><th scope="col">Stand</th><th scope="col">Status</th><th scope="col">Objekte</th><th scope="col">Warnungen</th><th scope="col">Aktion</th></tr></thead>
                    <tbody>
                        ${items.map((item) => `
                            <tr>
                                <th scope="row">${esc(item.snapshot_id)}${item.snapshot_id === baselineId ? ' ' + badge('BASELINE') : ''}</th>
                                <td>${esc(item.created_at)}</td>
                                <td>${badge(item.compliance_status)}</td>
                                <td>${esc(item.object_count)}</td>
                                <td>${esc(item.warning_count)}</td>
                                <td>${canManage ? `<button type="button" data-baseline-id="${esc(item.snapshot_id)}">${esc(translate('flz_permission_matrix', 'Baseline'))}</button>` : ''}${canManage && item.snapshot_id === baselineId ? ` <button type="button" data-clear-baseline>${esc(translate('flz_permission_matrix', 'Baseline entfernen'))}</button>` : ''}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>
        `;
    }

    function fillFilters(snapshot, mode = 'summary') {
        if (!snapshot) {
            return;
        }
        const groupSelect = byId('pm-filter-group');
        const statusSelect = byId('pm-filter-status');
        const selectedStatus = statusSelect.value;
        const statuses = Array.from(new Set((snapshot.matrix || []).map((row) => row.status))).sort();
        groupSelect.innerHTML = '<option value="">' + translate('flz_permission_matrix', 'Alle') + '</option>' + groupColumns(snapshot, mode).map((group) => `<option value="${esc(group.key)}">${esc(group.label)}${group.type === 'family' ? ` (${group.count})` : ''}</option>`).join('');
        statusSelect.innerHTML = '<option value="">' + translate('flz_permission_matrix', 'Alle') + '</option>' + statuses.map((status) => `<option value="${esc(status)}">${esc(displayLabel(status))}</option>`).join('');
        if (statuses.includes(selectedStatus)) {
            statusSelect.value = selectedStatus;
        }
    }

    function cellClass(value) {
        const raw = String(value || 'none').toLowerCase();
        if (raw === '?') {
            return 'unknown';
        }
        if (raw === '-') {
            return 'none';
        }
        if (raw === 'n/a') {
            return 'na';
        }

        return raw.replace(/[^a-z0-9_-]/g, '-');
    }

    /**
     * Zweck: Uebersetzt Rohgruppen oder den serverseitigen Gruppenkatalog in darstellbare Spalten.
     *
     * Zusammenspiel:
     * - GroupCatalogService erzeugt snapshot.group_catalog; Matrix, Gruppenansicht und Filter
     *   verwenden hier dieselbe normalisierte Spaltenstruktur.
     */
    /**
     * Team-Familien (Assistenznehmer-Teams) bekommen keine eigene aggregierte
     * Spalte: Um einen Assistenznehmer gruppieren sich die Rollen (Assistenten,
     * je eine Einsatzbegleitung, eine Pflegefachkraft), und die Berechtigung ist
     * teambezogen (z. B. Kollegen des Teams sehen, Plaene des Teams bearbeiten/
     * loeschen) — nicht familienbezogen. Daher erscheinen die Einzelgruppen
     * (pro Team/Rolle) als Spalten.
     */
    /**
     * Liefert das menschenlesbare Label zu einem Gruppenschlüssel (Familie oder
     * Einzelgruppe/Mitglied) aus dem Gruppenkatalog; unbekannte Schlüssel fallen
     * auf den Schlüssel selbst zurück (sichtbar, nie leer).
     */
    function groupLabel(snapshot, key) {
        const wanted = String(key ?? '');
        const catalog = Array.isArray(snapshot?.group_catalog) ? snapshot.group_catalog : [];
        for (const entry of catalog) {
            if (String(entry.key) === wanted) {
                // Dialoge und Screenreader-Labels nutzen die Langform, die schmalen
                // Spaltenköpfe dagegen entry.label (Kurzform, 2026-12-29 Simon).
                return String(entry.full_label || entry.label || entry.key);
            }
            const members = Array.isArray(entry.members) ? entry.members : [];
            const hit = members.find((member) => String(member.group) === wanted);
            if (hit) {
                return String(hit.label || hit.group);
            }
        }
        return wanted;
    }

    /**
     * Tooltip-Attribut für abgekürzte Gruppennamen: Sobald full_label von der
     * Kurzform abweicht, wird die Langform als title ausgegeben (2026-12-29, Simon).
     */
    function groupTitleAttr(entry) {
        const full = String(entry?.full_label ?? '');
        const label = String(entry?.label ?? '');
        return full !== '' && full !== label ? ` title="${esc(full)}"` : '';
    }

    function groupColumns(snapshot, mode = 'summary') {
        if (mode === 'summary' && Array.isArray(snapshot.group_catalog) && snapshot.group_catalog.length > 0) {
            const columns = [];
            snapshot.group_catalog.forEach((entry) => {
                // Bereichsgruppen (z. B. Bereich Nordost/West/Sued) bekommen keine
                // eigenen Spalten: Bereichsrechte sind pro Bereich gestaffelt und
                // schraenken nur ein, wen ein Team sieht (z. B. darf Buero Nordost
                // Teams von Nordost, aber nicht von West sehen). Rollengruppen
                // (Bueroorganisation, Buerolleitung, Einsatzbegleitung) bleiben Spalten.
                if (String(entry.semantic_type || '') === 'area') {
                    return;
                }
                if (entry.type === 'family') {
                    // Familienansicht: eine aggregierte Spalte pro Familie — die
                    // einzelnen Teams/Büros sind in dieser Ansicht NICHT als eigene
                    // Spalten sichtbar (Einzelansicht ueber Modus "Einzelgruppen").
                    columns.push({
                        key: String(entry.key),
                        label: String(entry.label || entry.key),
                        full_label: String(entry.full_label || entry.label || entry.key),
                        type: 'family',
                        groups: Array.isArray(entry.groups) ? entry.groups.map(String) : [],
                        count: Number(entry.count || (entry.groups || []).length || 1)
                    });
                    return;
                }
                columns.push({
                    key: String(entry.key),
                    label: String(entry.label || entry.key),
                    full_label: String(entry.full_label || entry.label || entry.key),
                    type: entry.type === 'family' ? 'family' : 'group',
                    groups: Array.isArray(entry.groups) ? entry.groups.map(String) : [],
                    count: Number(entry.count || (entry.groups || []).length || 1)
                });
            });
            return columns;
        }
        if (mode === 'teams' && Array.isArray(snapshot.group_catalog) && snapshot.group_catalog.length > 0) {
            const members = new Map();
            snapshot.group_catalog.forEach((entry) => {
                (Array.isArray(entry.members) ? entry.members : []).forEach((member) => {
                    members.set(String(member.group), member);
                });
            });
            const roleOrder = { assistant: 0, vacation: 1, eb: 2, pfk: 3 };
            return (snapshot.groups || []).map((group) => {
                const raw = String(group);
                const member = members.get(raw) || {};
                return {
                    key: raw,
                    label: String(member.label || raw),
                    type: 'group',
                    groups: [raw],
                    count: 1,
                    team: member.team ? String(member.team) : '',
                    role: member.role ? String(member.role) : ''
                };
            }).sort((a, b) => {
                if (a.team && !b.team) return -1;
                if (!a.team && b.team) return 1;
                const teamComparison = a.team.localeCompare(b.team, 'de', { numeric: true, sensitivity: 'base' });
                if (teamComparison !== 0) return teamComparison;
                const roleComparison = (roleOrder[a.role] ?? 99) - (roleOrder[b.role] ?? 99);
                return roleComparison !== 0 ? roleComparison : a.label.localeCompare(b.label, 'de', { numeric: true, sensitivity: 'base' });
            });
        }
        return (snapshot.groups || []).map((group) => ({
            key: String(group), label: String(group), type: 'group', groups: [String(group)], count: 1
        }));
    }

    /**
     * Zweck: Verdichtet Rohzellen einer Gruppenfamilie, ohne Teilbelegungen zu verbergen.
     *
     * Spiegelung:
     * - PHP: ExportService::aggregateCell() bildet denselben Vertrag fuer Markdown und HTML ab.
     *
     * Vertrag:
     * - Einheitliche Werte bleiben unveraendert, Teilbelegungen tragen n/m und Konflikte werden
     *   als gemischt markiert; title enthaelt weiterhin jeden Rohwert.
     */
    function aggregateCell(cells, column) {
        const values = column.groups.map((group) => String(cells[group] ?? '-'));
        const unique = Array.from(new Set(values));
        const title = column.groups.map((group, index) => `${group}: ${displayLabel(values[index])}`).join('; ');
        if (unique.length === 1) {
            return { value: displayLabel(unique[0]), className: cellClass(unique[0]), title };
        }
        const relevant = values.filter((value) => !['-', 'n/a'].includes(value));
        if (relevant.length === 0) {
            return { value: '-', className: 'none', title };
        }
        const relevantUnique = Array.from(new Set(relevant));
        if (relevantUnique.length === 1) {
            return {
                value: `${displayLabel(relevantUnique[0])} (${relevant.length}/${values.length})`,
                className: cellClass(relevantUnique[0]),
                title
            };
        }
        return { value: translate('flz_permission_matrix', 'gemischt ({shown}/{total})', {shown: relevant.length, total: values.length}), className: 'mixed', title };
    }

    /**
     * Hält den dauerhaft sichtbaren horizontalen Track mit der breiten Matrix synchron.
     * Der Track besitzt keinen vertikalen Scrollbereich; vertikal scrollt ausschließlich
     * der App-Root. Bei jedem Matrix-Render wird die vorherige Bindung sauber entfernt.
     */
    function bindMatrixScrollTrack(root) {
        root.__pmMatrixScrollCleanup?.();

        const tableWrap = root.querySelector('[data-pm-matrix-scroll]');
        const track = root.querySelector('[data-pm-matrix-scroll-track]');
        const spacer = track?.querySelector('[data-pm-matrix-scroll-spacer]');
        if (!tableWrap || !track || !spacer) {
            return () => {};
        }

        const appRoot = root.closest?.('#permission-matrix-app');
        let syncing = false;
        const setTrackVisibility = () => {
            const hasOverflow = tableWrap.scrollWidth > tableWrap.clientWidth;
            let visible = hasOverflow;
            if (typeof tableWrap.getBoundingClientRect === 'function' && typeof window.innerHeight === 'number') {
                const tableBounds = tableWrap.getBoundingClientRect();
                const appBounds = appRoot?.getBoundingClientRect?.();
                const top = Math.max(tableBounds.top, appBounds?.top ?? 0);
                const bottom = Math.min(tableBounds.bottom, appBounds?.bottom ?? window.innerHeight);
                visible = hasOverflow && bottom > 0 && top < window.innerHeight;
                if (visible) {
                    track.style.left = `${Math.max(tableBounds.left, appBounds?.left ?? 0)}px`;
                    track.style.width = `${Math.min(tableBounds.width, appBounds?.width ?? tableBounds.width)}px`;
                    track.style.bottom = `${Math.max(0, window.innerHeight - (appBounds?.bottom ?? window.innerHeight))}px`;
                }
            }
            track.hidden = !visible;
            track.classList?.toggle('pm-matrix-scroll-track-active', visible);
        };
        const syncDimensions = () => {
            spacer.style.width = `${tableWrap.scrollWidth}px`;
            setTrackVisibility();
        };
        const syncFromTable = () => {
            if (syncing) return;
            syncing = true;
            track.scrollLeft = tableWrap.scrollLeft;
            syncing = false;
        };
        const syncFromTrack = () => {
            if (syncing) return;
            syncing = true;
            tableWrap.scrollLeft = track.scrollLeft;
            syncing = false;
        };

        tableWrap.addEventListener('scroll', syncFromTable);
        track.addEventListener('scroll', syncFromTrack);
        appRoot?.addEventListener('scroll', setTrackVisibility);
        window.addEventListener?.('resize', syncDimensions);
        const ResizeObserverClass = window.ResizeObserver;
        const resizeObserver = ResizeObserverClass ? new ResizeObserverClass(syncDimensions) : null;
        resizeObserver?.observe(tableWrap);
        resizeObserver?.observe(appRoot || root);
        syncDimensions();
        syncFromTable();

        const cleanup = () => {
            tableWrap.removeEventListener('scroll', syncFromTable);
            track.removeEventListener('scroll', syncFromTrack);
            appRoot?.removeEventListener('scroll', setTrackVisibility);
            window.removeEventListener?.('resize', syncDimensions);
            resizeObserver?.disconnect();
            if (root.__pmMatrixScrollCleanup === cleanup) {
                delete root.__pmMatrixScrollCleanup;
            }
        };
        root.__pmMatrixScrollCleanup = cleanup;
        return cleanup;
    }

    /**
     * Reiner Geometrie-Helfer für die gedrehten Gruppen-Spaltenköpfe: Ein um
     * 45° gedrehtes Label-Box (Breite w, Höhe h) ragt um (w + h) * sin(45°) über
     * den Zellboden hinaus. Die Header-Zelle ist quadratisch (Höhe = Breite =
     * cellHeight), also braucht nur der Anteil über cellHeight Platz oberhalb
     * der Kopfzeile, damit der Text in voller Länge sichtbar bleibt.
     */
    function rotatedGroupHeaderPadding(labelBoxes, cellHeight) {
        const maxExtent = (labelBoxes || []).reduce((max, box) => Math.max(max, ((box?.width || 0) + (box?.height || 0)) * Math.SQRT1_2), 0);
        return Math.max(0, Math.ceil(maxExtent - (cellHeight || 0)));
    }

    /**
     * Effektive Höhe der gepinnten Kopfzeile: Zellhöhe plus Überstand der
     * gedrehten Überschriften. bindStickyMatrixHeader() klemmt daran, damit
     * beim vertikalen Scrollen kein Content unter den Überschriften durchläuft.
     */
    function groupHeaderExtent(labelBoxes, cellHeight) {
        return (cellHeight || 0) + rotatedGroupHeaderPadding(labelBoxes, cellHeight);
    }

    /**
     * Reiner Geometrie-Helfer für sticky App-Überschriftenzeilen: Wie weit
     * darf die Überschrift eines App-Abschnitts (tbody.pm-app-section) nach
     * unten verschoben werden, damit sie an der Klemmkante stickTop klebt,
     * ohne den eigenen Abschnitt zu verlassen? Der Versatz ist auf
     * sectionBottom - headingHeight - sectionTop begrenzt, damit die
     * Überschrift nie über die letzte Berechtigungszeile des Apps hinausragt.
     */
    function appHeadingOffset(sectionTop, sectionBottom, headingHeight, stickTop) {
        const maxOffset = (sectionBottom - sectionTop) - (headingHeight || 0);
        if (maxOffset <= 0) {
            return 0;
        }
        return Math.max(0, Math.min(stickTop - sectionTop, maxOffset));
    }

    /**
     * Misst die gerenderten Gruppen-Header und setzt am horizontalen Scroll-Wrapper
     * genau so viel padding-top, dass die 45° gedrehten Überschriften in voller
     * Länge sichtbar sind und nicht am oberen Rand abgeschnitten werden. Die
     * Label laufen dabei in die Nachbarspalten hinein (overflow: visible), sodass
     * die Überschriften diagonal aneinanderliegen. Misst erneut bei Resize und
     * nachgeladenen Schriften; Cleanup stellt den alten padding-top-Wert wieder her.
     */
    function fitRotatedGroupHeaders(root) {
        root.__pmRotatedHeaderCleanup?.();
        const tableWrap = root.querySelector('[data-pm-matrix-scroll]');
        const thead = root.querySelector('#pm-matrix-table thead');
        if (!tableWrap || !thead || !tableWrap.style) {
            return () => {};
        }
        let previous = tableWrap.style.paddingTop || '';
        let previousRight = tableWrap.style.paddingRight || '';
        const apply = () => {
            const cells = Array.from(thead.querySelectorAll('th.pm-group-col'));
            const heads = Array.from(thead.querySelectorAll('th.pm-group-col .pm-group-head'));
            const cellHeight = cells[0]?.offsetHeight || 0;
            const boxes = heads.map((head) => ({ width: head.offsetWidth || 0, height: head.offsetHeight || 0 }));
            const padding = rotatedGroupHeaderPadding(boxes, cellHeight);
            tableWrap.style.paddingTop = padding > 0 ? `${padding}px` : '';
            // gleiches padding rechts: das letzte gedrehte Label ragt um denselben
            // Betrag über die letzte Spalte hinaus und darf nicht am Wrap-Rand
            // (overflow-x) abgeschnitten werden
            tableWrap.style.paddingRight = padding > 0 ? `${padding}px` : '';
        };
        apply();
        window.addEventListener?.('resize', apply);
        window.addEventListener?.('load', apply);
        const fonts = document.fonts;
        const onFonts = () => apply();
        fonts?.addEventListener?.('loadingdone', onFonts);
        fonts?.ready?.then?.(onFonts);
        // Erstes Rendern kann in einem versteckten Tab-Panel passieren (Maße = 0):
        // Sobald der Wrap sichtbar wird, feuert der ResizeObserver und misst nach.
        const ResizeObserverClass = window.ResizeObserver;
        const resizeObserver = ResizeObserverClass ? new ResizeObserverClass(() => apply()) : null;
        resizeObserver?.observe(tableWrap);
        if (thead) {
            resizeObserver?.observe(thead);
        }
        const cleanup = () => {
            window.removeEventListener?.('resize', apply);
            window.removeEventListener?.('load', apply);
            fonts?.removeEventListener?.('loadingdone', onFonts);
            resizeObserver?.disconnect();
            tableWrap.style.paddingTop = previous;
            tableWrap.style.paddingRight = previousRight;
            if (root.__pmRotatedHeaderCleanup === cleanup) {
                delete root.__pmRotatedHeaderCleanup;
            }
        };
        root.__pmRotatedHeaderCleanup = cleanup;
        return cleanup;
    }

    /**
     * Haelt die Kopfzeile der Matrix beim vertikalen Scrollen sichtbar.
     *
     * Zusammenspiel:
     * - Der App-Root ist der vertikale Scrollcontainer, der innere Wrap scrollt nur
     *   horizontal. position:sticky am thead kann daher den App-Root-Scroll nicht
     *   verfolgen; das Uebersetzen der Kopfzellen per Transform leistet das, geklemmt
     *   auf den Tabellenboden. Die erste Spalte bleibt ueber ihr sticky left im Wrap
     *   sichtbar.
     * - Bei jedem Matrix-Render wird die vorherige Bindung sauber entfernt.
     */
    function bindStickyMatrixHeader(root) {
        root.__pmStickyHeaderCleanup?.();

        const tableWrap = root.querySelector('[data-pm-matrix-scroll]');
        const table = root.querySelector('#pm-matrix-table');
        const thead = table?.querySelector('thead');
        const appRoot = root.closest?.('#permission-matrix-app');
        if (!tableWrap || !table || !thead || !appRoot) {
            return () => {};
        }

        const headerCells = Array.from(thead.querySelectorAll('th'));
        // Aufklappbare App-Abschnitte (ohne Flat-Zeilen): Deren Überschriftenzeile
        // klemmt beim vertikalen Scrollen direkt unterhalb des Tabellenkopfs.
        const appSections = Array.from(table.querySelectorAll?.('tbody.pm-app-section:not(.pm-app-section-flat)') || [])
            .map((section) => ({ section, heading: section.querySelector('tr.pm-app-heading th') }))
            .filter((entry) => entry.heading);
        const clear = () => {
            headerCells.forEach((cell) => { cell.style.transform = ''; });
            appSections.forEach(({ heading }) => {
                heading.style.transform = '';
                heading.classList?.remove('pm-app-heading-pinned');
            });
            table.classList?.remove('pm-table-head-pinned');
            tableWrap.style?.removeProperty?.('--pm-header-dy');
            tableWrap.style?.removeProperty?.('--pm-header-strip-height');
            tableWrap.style?.removeProperty?.('--pm-header-strip-width');
            appRoot.style?.removeProperty?.('--pm-header-height');
        };
        const update = () => {
            clear();
            if (typeof tableWrap.getBoundingClientRect !== 'function' || typeof appRoot.getBoundingClientRect !== 'function') {
                return;
            }
            // Effektive Header-Höhe inkl. Überstand der gedrehten Überschriften
            // (padding-top des Wraps), damit gepinnte Kopfzeile die ganzen Label
            // fasst und kein Content unter den Überschriften durchscrollt.
            const headerHeight = (thead.offsetHeight || headerCells[0]?.offsetHeight || 0)
                + (parseFloat(tableWrap.style?.paddingTop) || 0);
            if (!headerHeight) {
                return;
            }
            const appRect = appRoot.getBoundingClientRect();
            const wrapRect = tableWrap.getBoundingClientRect();
            const desiredTop = Math.min(Math.max(appRect.top, wrapRect.top), wrapRect.bottom - headerHeight);
            const dy = Math.round(desiredTop - wrapRect.top);
            if (dy > 0) {
                headerCells.forEach((cell) => { cell.style.transform = `translateY(${dy}px)`; });
                table.classList?.add('pm-table-head-pinned');
                // Deckender Streifen hinter die gepinnte Kopfzeile (inkl. des
                // Überstands der gedrehten Label), damit kein Content durch die
                // transparenten Bereiche hindurchscheint.
                tableWrap.style?.setProperty?.('--pm-header-dy', `${dy}px`);
                tableWrap.style?.setProperty?.('--pm-header-strip-height', `${headerHeight}px`);
                tableWrap.style?.setProperty?.('--pm-header-strip-width', `${tableWrap.scrollWidth || 0}px`);
            }
            // Effektive Kopfhöhe als scroll-margin-top für das Zeilensnapping
            // (scroll-snap-align: start auf den tbody-Zeilen), damit keine Zeile
            // halb unter der gepinnten Kopfzeile stehen bleibt.
            appRoot.style?.setProperty?.('--pm-header-height', `${headerHeight}px`);
            // App-Überschriften klemmem direkt unterhalb des (gepinnten oder
            // natürlichen) Tabellenkopfs, solange ihre Berechtigungszeilen
            // durchlaufen.
            const stickTop = desiredTop + headerHeight;
            appSections.forEach(({ section, heading }) => {
                const rect = section.getBoundingClientRect();
                const offset = appHeadingOffset(rect.top, rect.bottom, heading.offsetHeight || 0, stickTop);
                if (offset > 0) {
                    heading.style.transform = `translateY(${offset}px)`;
                    heading.classList?.add('pm-app-heading-pinned');
                }
            });
        };

        appRoot.addEventListener('scroll', update, { passive: true });
        window.addEventListener?.('resize', update);
        const ResizeObserverClass = window.ResizeObserver;
        const resizeObserver = ResizeObserverClass ? new ResizeObserverClass(update) : null;
        resizeObserver?.observe(tableWrap);
        resizeObserver?.observe(appRoot);
        update();

        const cleanup = () => {
            appRoot.removeEventListener('scroll', update);
            window.removeEventListener?.('resize', update);
            resizeObserver?.disconnect();
            clear();
            if (root.__pmStickyHeaderCleanup === cleanup) {
                delete root.__pmStickyHeaderCleanup;
            }
        };
        root.__pmStickyHeaderCleanup = cleanup;
        return cleanup;
    }

    // Kurzform eines Änderungseintrags: „entzogen am 29.12.26 durch user“.
    // Die vollständigen Vorher/Nachher-Werte bleiben serverseitig im Audit-Log.
    function changeInfo(change) {
        const actionLabel = change.action === 'grant'
            ? translate('flz_permission_matrix', 'gewährt')
            : translate('flz_permission_matrix', 'entzogen');
        const date = String(change.created_at || '').slice(0, 10).split('-');
        const shortDate = date.length === 3 ? `${date[2]}.${date[1]}.${String(date[0]).slice(2)}` : String(change.created_at || '');
        return translate('flz_permission_matrix', '{action} am {date} durch {user}')
            .replace('{action}', actionLabel)
            .replace('{date}', shortDate)
            .replace('{user}', String(change.actor || '-'));
    }

    // Änderungen-Tab (BPM-RIGHT-CHANGE): revisionssichere Liste aller
    // Rechteänderungen im Zeitraum; Grant/Revoke-Wechsel je Zeile+Gruppe
    // werden als Sequenz markiert, damit der BR sie prüfen kann.
    function renderChanges(changes) {
        if (!Array.isArray(changes) || !changes.length) {
            return empty(translate('flz_permission_matrix', 'Keine Rechteänderungen im Zeitraum.'));
        }
        const seen = new Set();
        const rows = changes.map((change) => {
            const seqKey = change.row_key + '|' + change.group_key;
            const sequence = seen.has(seqKey);
            seen.add(seqKey);
            const actionLabel = change.action === 'grant'
                ? translate('flz_permission_matrix', 'gewährt')
                : translate('flz_permission_matrix', 'entzogen');
            const badgeClass = change.action === 'grant' ? 'pm-badge-green' : 'pm-badge-red';
            const seqNote = sequence
                ? `<small>${esc(translate('flz_permission_matrix', ' Teil einer Sequenz (gewährt/entzogen innerhalb des Zeitraums)'))}</small>`
                : '';
            return `<tr class="pm-change-row${sequence ? ' pm-change-sequence' : ''}">
                <td>${esc(change.created_at)}</td>
                <td>${esc(change.actor)}</td>
                <td>${esc(change.object)} <small>(${esc(change.object_type)}${change.app_id ? ' · ' + esc(change.app_id) : ''})</small></td>
                <td>${esc(change.group_key)}</td>
                <td><span class="pm-badge ${badgeClass}">${esc(actionLabel)}</span>${seqNote}</td>
                <td>${esc(changeInfo(change))}</td>
            </tr>`;
        }).join('');

        return `<div class="pm-table-wrap flz-table-wrap"><table class="pm-table flz-table">
            <thead><tr>
                <th scope="col">${translate('flz_permission_matrix', 'Zeitpunkt')}</th>
                <th scope="col">${translate('flz_permission_matrix', 'Actor')}</th>
                <th scope="col">${translate('flz_permission_matrix', 'Objekt')}</th>
                <th scope="col">${translate('flz_permission_matrix', 'Gruppe')}</th>
                <th scope="col">${translate('flz_permission_matrix', 'Aktion')}</th>
                <th scope="col">${translate('flz_permission_matrix', 'Info')}</th>
            </tr></thead>
            <tbody>${rows}</tbody>
        </table></div>`;
    }

    window.PermissionMatrix = window.PermissionMatrix || {};
    window.PermissionMatrix.render = {
        byId,
        esc,
        badge,
        statusBadge,
        displayLabel,
        renderOverview,
        renderMatrix,
        renderChanges,
        changeInfo,
        renderApps,
        renderGroups,
        renderSnapshots,
        renderSetup,
        renderDpoSetup,
        fillFilters,
        formatTimestamp,
        adapterCoverage,
        coverageCluster,
        renderCoverageClusters,
        matrixSections,
        groupColumns,
        groupLabel,
        aggregateCell,
        bindMatrixScrollTrack,
        bindStickyMatrixHeader,
        rotatedGroupHeaderPadding,
        groupHeaderExtent,
        appHeadingOffset,
        fitRotatedGroupHeaders
    };
})();
