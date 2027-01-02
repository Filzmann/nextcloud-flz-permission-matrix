(function() {
    const translate = (typeof window !== 'undefined' && typeof window.t === 'function') ? window.t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)

    const api = window.PermissionMatrix.api;
    const render = window.PermissionMatrix.render;

    // Tablist-Logik (Klick, Pfeiltasten, aria-selected/tabindex, Panel-Umschaltung)
    // kommt aus dem app-lokalen flz_shared-Browser-Bundle (shared/tabs, im Template
    // vor diesem Modul geladen). ArrowUp/ArrowDown ergaenzt der Tablist-Listener hier,
    // weil shared.ui.Tabs nur ArrowLeft/ArrowRight/Home/End abdeckt.
    const sharedUi = () => (window.OCA && window.OCA.FlzPermissionMatrix && window.OCA.FlzPermissionMatrix.Shared && window.OCA.FlzPermissionMatrix.Shared.ui) || null;
    let tabs = null;

    function emptyFilters() {
        return {
            app: '',
            group: '',
            groupMode: 'summary',
            status: '',
            coverage: '',
            text: '',
            collapsedApps: []
        };
    }

    function nextTabIndex(current, key, count) {
        if (count < 1) return null;
        if (key === 'Home') return 0;
        if (key === 'End') return count - 1;
        if (key === 'ArrowRight' || key === 'ArrowDown') return (current + 1) % count;
        if (key === 'ArrowLeft' || key === 'ArrowUp') return (current - 1 + count) % count;
        return null;
    }

    const state = {
        snapshot: null,
        snapshots: [],
        baseline: '',
        canScan: false,
        canManage: false,
        canApprove: false,
        brSetup: null,
        dpoSetup: null,
        cellNotes: {},
        brNotes: {},
        rowChanges: {},
        writableRows: [],
        approvedRowKeys: [],
        changes: [],
        exportFormats: ['md', 'csv', 'json', 'html'],
        filters: emptyFilters()
    };

    function notice(message, type = 'info') {
        const box = render.byId('pm-notice');
        box.textContent = message;
        box.className = `pm-notice pm-notice-${type}`;
        box.setAttribute('role', type === 'error' ? 'alert' : 'status');
        box.hidden = !message;
    }

    async function init() {
        const root = render.byId('permission-matrix-app');
        state.canScan = root.dataset.canScan === '1';
        state.canManage = root.dataset.canManage === '1';
        state.canApprove = root.dataset.canApprove === '1';
        bindEvents();
        await loadState();
    }

    function bindEvents() {
        const Tabs = sharedUi() && sharedUi().Tabs;
        if (Tabs) {
            tabs = new Tabs({ tablistSelector: '.pm-tabs', onChange: syncTabClasses });
            document.querySelector('.pm-tabs').addEventListener('keydown', handleTabKeydown);
        }
        document.querySelectorAll('[data-export]').forEach((button) => {
            button.addEventListener('click', () => {
                window.location.href = api.exportUrl(button.dataset.export, state.snapshot ? state.snapshot.snapshot_id : null);
            });
        });
        const scan = render.byId('pm-run-scan');
        if (scan) {
            scan.addEventListener('click', runScan);
        }
        ['pm-filter-app', 'pm-filter-group', 'pm-filter-status', 'pm-filter-coverage', 'pm-filter-text'].forEach((id) => {
            const element = render.byId(id);
            element.addEventListener('input', updateFilters);
            element.addEventListener('change', updateFilters);
        });
        render.byId('pm-group-mode').addEventListener('change', () => {
            state.filters.groupMode = render.byId('pm-group-mode').value;
            state.filters.group = '';
            render.fillFilters(state.snapshot, state.filters.groupMode);
            updateFilters();
        });
        render.byId('pm-reset-filters').addEventListener('click', resetFilters);
        render.byId('pm-matrix').addEventListener('click', handleMatrixClick);
        render.byId('pm-matrix').addEventListener('keydown', handleMatrixKeydown);
        render.byId('pm-apps').addEventListener('click', handleAppsClick);
        render.byId('pm-changes-load').addEventListener('click', loadChanges);
        render.byId('pm-snapshots').addEventListener('click', async (event) => {
            // Baseline-Aktionen leben in der Snapshots-Ansicht: je Snapshot setzen,
            // an der aktiven Baseline-Zeile entfernen.
            const clear = event.target.closest('[data-clear-baseline]');
            if (clear) {
                await clearBaseline();
                return;
            }
            const button = event.target.closest('[data-baseline-id]');
            if (!button) {
                return;
            }
            await setBaseline(button.dataset.baselineId);
        });
    }

    function handleTabKeydown(event) {
        if (!tabs || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;
        const buttons = tabs.enabledTabs ? tabs.enabledTabs() : tabs.tabs.filter((tab) => !tab.disabled);
        const current = buttons.indexOf(event.target);
        if (current < 0) return;
        const targetIndex = nextTabIndex(current, event.key, buttons.length);
        if (targetIndex === null) return;
        event.preventDefault();
        tabs.activate(buttons[targetIndex], true);
    }

    // Hält die CSS-Klasse .active auf Tabs und Panels synchron (aria-selected,
    // tabindex und panel.hidden setzt shared.ui.Tabs in activate()).
    function syncTabClasses(activeTab) {
        if (!tabs) return;
        tabs.tabs.forEach((button) => {
            button.classList.toggle('active', button === activeTab);
        });
        document.querySelectorAll('.pm-view[role="tabpanel"]').forEach((view) => {
            view.classList.toggle('active', view.id === `pm-view-${activeTab.dataset.tab}`);
        });
    }

    async function loadState() {
        try {
            const data = await api.state();
            state.snapshot = data.snapshot;
            state.baseline = data.baseline_snapshot || '';
            state.canScan = Boolean(data.can_scan);
            state.canManage = Boolean(data.can_manage);
            state.canApprove = Boolean(data.can_approve);
            state.exportFormats = Array.isArray(data.export_formats) ? data.export_formats : state.exportFormats;
            state.brSetup = data.br_setup || null;
            state.dpoSetup = data.dpo_setup || null;
            state.cellNotes = data.cell_notes || {};
            state.brNotes = data.br_notes || {};
            state.rowChanges = data.row_changes || {};
            state.writableRows = data.writable_rows || [];
            state.approvedRowKeys = Array.isArray(data.approved_row_keys) ? data.approved_row_keys : [];
            const snapshots = await api.snapshots();
            state.snapshots = snapshots.snapshots || [];
            render.fillFilters(state.snapshot, state.filters.groupMode);
            draw();
            loadChanges();
            notice('');
        } catch (error) {
            notice(error.message || translate('flz_permission_matrix', 'Daten konnten nicht geladen werden.'), 'error');
        }
    }

    async function runScan() {
        notice(translate('flz_permission_matrix', 'Scan laeuft ...'));
        try {
            const data = await api.scan();
            state.snapshot = data.snapshot;
            const snapshots = await api.snapshots();
            state.snapshots = snapshots.snapshots || [];
            render.fillFilters(state.snapshot, state.filters.groupMode);
            draw();
            notice(translate('flz_permission_matrix', 'Scan abgeschlossen.'), 'success');
        } catch (error) {
            notice(error.message || translate('flz_permission_matrix', 'Scan fehlgeschlagen.'), 'error');
        }
    }

    async function setBaseline(snapshotId) {
        try {
            await api.setBaseline(snapshotId);
            state.baseline = snapshotId;
            const snapshots = await api.snapshots();
            state.snapshots = snapshots.snapshots || [];
            draw();
            notice(translate('flz_permission_matrix', 'Baseline gesetzt.'), 'success');
        } catch (error) {
            notice(error.message || translate('flz_permission_matrix', 'Baseline konnte nicht gesetzt werden.'), 'error');
        }
    }

    async function clearBaseline() {
        try {
            await api.clearBaseline();
            state.baseline = '';
            const snapshots = await api.snapshots();
            state.snapshots = snapshots.snapshots || [];
            draw();
            notice(translate('flz_permission_matrix', 'Baseline entfernt.'), 'success');
        } catch (error) {
            notice(error.message || translate('flz_permission_matrix', 'Baseline konnte nicht entfernt werden.'), 'error');
        }
    }

    function updateFilters() {
        state.filters.app = render.byId('pm-filter-app').value.trim();
        state.filters.group = render.byId('pm-filter-group').value;
        state.filters.groupMode = render.byId('pm-group-mode').value;
        state.filters.status = render.byId('pm-filter-status').value;
        state.filters.coverage = render.byId('pm-filter-coverage').value;
        state.filters.text = render.byId('pm-filter-text').value.trim();
        drawMatrix();
    }

    function resetFilters() {
        state.filters = emptyFilters();
        render.byId('pm-group-mode').value = 'teams';
        render.byId('pm-filter-app').value = '';
        render.byId('pm-filter-group').value = '';
        render.byId('pm-filter-status').value = '';
        render.byId('pm-filter-coverage').value = '';
        render.byId('pm-filter-text').value = '';
        render.fillFilters(state.snapshot, 'teams');
        updateFilters();
    }

    // Apps-Ansicht: Detailbereich pro App auf-/zuklappen.
    function handleAppsClick(event) {
        const toggle = event.target.closest('[data-app-details]');
        if (!toggle) {
            return;
        }
        const panel = render.byId('pm-apps').querySelector(`[data-app-details-panel="${toggle.dataset.appDetails}"]`);
        if (!panel) {
            return;
        }
        const expanded = toggle.getAttribute('aria-expanded') === 'true';
        toggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
        panel.hidden = expanded;
    }

    function handleMatrixClick(event) {
        const appToggle = event.target.closest('[data-app-toggle]');
        if (appToggle) {
            const appId = appToggle.dataset.appToggle;
            const collapsed = new Set(state.filters.collapsedApps);
            collapsed.has(appId) ? collapsed.delete(appId) : collapsed.add(appId);
            state.filters.collapsedApps = Array.from(collapsed);
            updateFilters();
            return;
        }

        const groupFocus = event.target.closest('[data-group-focus]');
        if (groupFocus) {
            const groupSelect = render.byId('pm-filter-group');
            groupSelect.value = state.filters.group === groupFocus.dataset.groupFocus ? '' : groupFocus.dataset.groupFocus;
            updateFilters();
            return;
        }

        const noteButton = event.target.closest('[data-cell-note]');
        if (noteButton) {
            openCellNote(noteButton.dataset.cellNote);
            return;
        }

        const brNoteButton = event.target.closest('[data-br-note]');
        if (brNoteButton) {
            openBrNote(brNoteButton.dataset.brNote);
            return;
        }

        const noteInfo = event.target.closest('[data-note-info]');
        if (noteInfo) {
            showNoteInfo(noteInfo.dataset.noteInfo, noteInfo.dataset.noteRow);
            return;
        }

        const changeIcon = event.target.closest('[data-cell-change]');
        if (changeIcon) {
            openChangeOverlay(changeIcon.dataset.cellChange, changeIcon.dataset.cellChangeGroup);
            return;
        }

        const approvalToggle = event.target.closest('[data-row-approval]');
        if (approvalToggle) {
            toggleRowApproval(approvalToggle);
            return;
        }

        const rightCell = event.target.closest('[data-cell-right]');
        if (rightCell) {
            openRightChange(rightCell.dataset.cellRight, rightCell.dataset.cellGroup);
            return;
        }

        const readonlyCell = event.target.closest('[data-cell-readonly]');
        if (readonlyCell) {
            openReadonlyInfo(readonlyCell.dataset.cellReadonly, readonlyCell.dataset.cellGroup);
            return;
        }

        const action = event.target.closest('[data-matrix-action]');
        if (!action) {
            return;
        }
        state.filters.collapsedApps = action.dataset.matrixAction === 'collapse-all'
            ? Array.from(render.byId('pm-matrix').querySelectorAll('[data-app-toggle]')).map((button) => button.dataset.appToggle)
            : [];
        updateFilters();
    }

    // Erststart-Gate: solange die BR-Gruppen nicht app-lokal konfiguriert sind, bleiben
    // alle Tabs ausser "Einstellungen" deaktiviert (serverseitig initial gesetzt, hier nach
    // jedem Zeichnen/Zustand neu synchronisiert, damit ein abgeschlossener Erststart ohne
    // Reload freischaltet).
    function applySetupGate() {
        if (!state.canManage || !tabs) return;
        const open = !(state.brSetup && state.brSetup.app_configured);
        tabs.tabs.forEach((tab) => {
            if (tab.dataset.tab === 'settings') return;
            tab.disabled = open;
            if (open) {
                tab.setAttribute('aria-disabled', 'true');
            } else {
                tab.removeAttribute('aria-disabled');
            }
        });
    }

    function draw() {
        const summary = state.snapshot ? state.snapshot.summary || {} : {};
        render.byId('pm-status-line').innerHTML = state.snapshot
            ? translate('flz_permission_matrix', 'Scan {date}', {date: render.esc(state.snapshot.created_at)}) + ' ' + render.badge(summary.compliance_status || 'UNKNOWN')
            : translate('flz_permission_matrix', 'Noch kein Scan');
        render.byId('pm-overview').innerHTML = render.renderOverview(state.snapshot);
        drawMatrix();
        render.byId('pm-apps').innerHTML = render.renderApps(state.snapshot);
        render.byId('pm-groups').innerHTML = render.renderGroups(state.snapshot);
        render.byId('pm-snapshots').innerHTML = render.renderSnapshots(state.snapshots, state.baseline, state.canManage);
        const setupBox = render.byId('pm-setup');
        if (setupBox) {
            setupBox.innerHTML = render.renderSetup(state.brSetup);
            bindSetupForm();
        }
        const dpoBox = render.byId('pm-dpo-setup');
        if (dpoBox) {
            dpoBox.innerHTML = render.renderDpoSetup(state.dpoSetup);
            bindDpoSetup();
        }
        document.querySelectorAll('[data-export]').forEach((button) => {
            button.hidden = !state.exportFormats.includes(button.dataset.export);
        });
        applySetupGate();
    }

    function bindSetupForm() {
        const form = render.byId('pm-setup-form');
        if (!form) {
            return;
        }
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const payload = {
                member: form.querySelector('[data-setup-role="member"]')?.value || '',
                chair: form.querySelector('[data-setup-role="chair"]')?.value || '',
                deputy: form.querySelector('[data-setup-role="deputy"]')?.value || '',
            };
            try {
                const data = await api.saveBrSetup(payload);
                state.brSetup = data.setup;
                draw();
                notice(translate('flz_permission_matrix', 'BR-Gruppen gespeichert.'), 'success');
            } catch (error) {
                notice(error.message || translate('flz_permission_matrix', 'BR-Gruppen konnten nicht gespeichert werden.'), 'error');
            }
        });
    }

    function bindDpoSetup() {
        const box = render.byId('pm-dpo-setup');
        if (!box) {
            return;
        }
        box.querySelectorAll('[data-dpo-action]').forEach((button) => {
            button.addEventListener('click', async () => {
                const action = button.dataset.dpoAction;
                const payload = { mode: action };
                if (action === 'select') {
                    payload.group_id = box.querySelector('[name="dpo_group"]')?.value || '';
                }
                try {
                    const data = await api.saveDpoSetup(payload);
                    state.dpoSetup = data.setup;
                    draw();
                    notice(translate('flz_permission_matrix', 'DPO-Rolle gespeichert.'), 'success');
                } catch (error) {
                    notice(error.message || translate('flz_permission_matrix', 'DPO-Rolle konnte nicht gespeichert werden.'), 'error');
                }
            });
        });
    }

    // Bewertungs-Notiz-Editor (BPM-CELL-EDIT): eigener Dialog pro Matrixzeile.
    // Nur app-eigene Bewertungsmetadaten; Ist-Rechte bleiben read-only.
    let cellNoteDialog = null;
    let cellNoteReturnFocus = null;

    function openCellNote(rowKey) {
        if (!rowKey || !state.canManage) {
            return;
        }
        closeCellNote();
        cellNoteReturnFocus = document.activeElement;
        const existing = state.cellNotes[rowKey] || null;
        const dialog = document.createElement('div');
        dialog.className = 'pm-cell-note-dialog';
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-label', translate('flz_permission_matrix', 'Bewertungsnotiz'));
        dialog.innerHTML = `
            <div class="pm-cell-note-panel">
                <h3>${translate('flz_permission_matrix', 'Bewertungsnotiz')}</h3>
                <label for="pm-cell-note-text">${translate('flz_permission_matrix', 'Notiz zur Matrixzeile (max. 2000 Zeichen)')}</label>
                <textarea id="pm-cell-note-text" rows="6" maxlength="2000">${render.esc(existing ? existing.note : '')}</textarea>
                <p class="pm-cell-note-meta">${existing ? render.esc(`${translate('flz_permission_matrix', 'Zuletzt bearbeitet von')} ${existing.updated_by} (${existing.updated_at})`) : ''}</p>
                <div class="pm-cell-note-actions">
                    <button type="button" data-note-action="save">${translate('flz_permission_matrix', 'Notiz speichern')}</button>
                    <button type="button" data-note-action="delete" ${existing ? '' : 'hidden'}>${translate('flz_permission_matrix', 'Notiz löschen')}</button>
                    <button type="button" data-note-action="close">${translate('flz_permission_matrix', 'Schließen')}</button>
                </div>
            </div>`;
        document.body.appendChild(dialog);
        cellNoteDialog = dialog;
        const textarea = dialog.querySelector('#pm-cell-note-text');
        textarea.focus();
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeCellNote();
            }
        });
        dialog.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-note-action]');
            if (!button) {
                return;
            }
            const action = button.dataset.noteAction;
            if (action === 'close') {
                closeCellNote();
                return;
            }
            try {
                if (action === 'save') {
                    const data = await api.saveCellNote(rowKey, textarea.value);
                    state.cellNotes = data.notes || {};
                    drawMatrix();
                    notice(translate('flz_permission_matrix', 'Notiz gespeichert.'), 'success');
                } else if (action === 'delete') {
                    const data = await api.deleteCellNote(rowKey);
                    state.cellNotes = data.notes || {};
                    drawMatrix();
                    notice(translate('flz_permission_matrix', 'Notiz gelöscht.'), 'success');
                }
                closeCellNote();
            } catch (error) {
                notice(error.message || translate('flz_permission_matrix', 'Notiz konnte nicht gespeichert werden.'), 'error');
            }
        });
    }

    async function toggleRowApproval(button) {
        if (!state.canApprove || !button.dataset.rowApproval) {
            return;
        }
        const rowKey = button.dataset.rowApproval;
        const approved = button.getAttribute('aria-checked') === 'true';
        button.disabled = true;
        try {
            const result = await api.setRowApproval(rowKey, !approved);
            if (result && result.ok) {
                await loadState();
            } else {
                notice((result && result.message) || translate('flz_permission_matrix', 'Freigabe konnte nicht geändert werden.'), 'error');
            }
        } catch (error) {
            notice(translate('flz_permission_matrix', 'Freigabe konnte nicht geändert werden.'), 'error');
        } finally {
            button.disabled = false;
        }
    }

    function closeCellNote() {
        if (!cellNoteDialog) {
            return;
        }
        cellNoteDialog.remove();
        cellNoteDialog = null;
        if (cellNoteReturnFocus && typeof cellNoteReturnFocus.focus === 'function') {
            cellNoteReturnFocus.focus();
        }
        cellNoteReturnFocus = null;
    }

    // Generisches Overlay (read-only Info / Änderungsliste), Fokus + Escape wie beim Notiz-Dialog.
    let overlayDialog = null;
    let overlayReturnFocus = null;

    function closeOverlay() {
        if (!overlayDialog) {
            return;
        }
        overlayDialog.remove();
        overlayDialog = null;
        if (overlayReturnFocus && typeof overlayReturnFocus.focus === 'function') {
            overlayReturnFocus.focus();
        }
        overlayReturnFocus = null;
    }

    function openOverlay(label, bodyHtml) {
        closeOverlay();
        overlayReturnFocus = document.activeElement;
        const dialog = document.createElement('div');
        dialog.className = 'pm-cell-note-dialog';
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-label', label);
        dialog.innerHTML = `
            <div class="pm-cell-note-panel">
                <h3>${render.esc(label)}</h3>
                ${bodyHtml}
                <div class="pm-cell-note-actions">
                    <button type="button" data-overlay-action="close">${translate('flz_permission_matrix', 'Schließen')}</button>
                </div>
            </div>`;
        document.body.appendChild(dialog);
        overlayDialog = dialog;
        dialog.querySelector('[data-overlay-action="close"]').focus();
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeOverlay();
            }
        });
        dialog.addEventListener('click', (event) => {
            if (event.target.closest('[data-overlay-action="close"]')) {
                closeOverlay();
            }
        });
    }

    // BR-Klärungsvermerk zur Matrixzeile — getrennt von der DPO-Notiz; der DPO sieht
    // ihn read-only über das Info-Icon (state.brNotes), der BR die DPO-Notiz umgekehrt.
    function openBrNote(rowKey) {
        if (!rowKey || !state.canApprove) {
            return;
        }
        const existing = state.brNotes[rowKey] || null;
        const label = translate('flz_permission_matrix', 'Klärungsvermerk');
        openOverlay(label, `
            <label for="pm-br-note-text">${translate('flz_permission_matrix', 'Klärungsvermerk zur Matrixzeile (max. 2000 Zeichen)')}</label>
            <textarea id="pm-br-note-text" rows="6" maxlength="2000">${render.esc(existing ? existing.note : '')}</textarea>
            <p class="pm-cell-note-meta">${existing ? render.esc(`${translate('flz_permission_matrix', 'Zuletzt bearbeitet von')} ${existing.updated_by} (${existing.updated_at})`) : ''}</p>
            <div class="pm-cell-note-actions">
                <button type="button" data-br-note-action="save">${translate('flz_permission_matrix', 'Notiz speichern')}</button>
                <button type="button" data-br-note-action="delete" ${existing ? '' : 'hidden'}>${translate('flz_permission_matrix', 'Notiz löschen')}</button>
            </div>`);
        const textarea = overlayDialog.querySelector('#pm-br-note-text');
        textarea.focus();
        overlayDialog.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-br-note-action]');
            if (!button) {
                return;
            }
            const action = button.dataset.brNoteAction;
            try {
                if (action === 'save') {
                    const data = await api.saveBrNote(rowKey, textarea.value);
                    state.brNotes = data.notes || {};
                    drawMatrix();
                    notice(translate('flz_permission_matrix', 'Notiz gespeichert.'), 'success');
                } else if (action === 'delete') {
                    const data = await api.deleteBrNote(rowKey);
                    state.brNotes = data.notes || {};
                    drawMatrix();
                    notice(translate('flz_permission_matrix', 'Notiz gelöscht.'), 'success');
                }
                closeOverlay();
            } catch (error) {
                notice(error.message || translate('flz_permission_matrix', 'Notiz konnte nicht gespeichert werden.'), 'error');
            }
        });
    }

    // Read-only-Ansicht der Notiz der Gegenseite (BR sieht DPO-Notiz, DPO sieht BR-Notiz).
    function showNoteInfo(side, rowKey) {
        const notes = side === 'br' ? state.brNotes : state.cellNotes;
        const note = (notes || {})[rowKey];
        if (!note || !note.note) {
            return;
        }
        const label = side === 'br'
            ? translate('flz_permission_matrix', 'BR-Notiz')
            : translate('flz_permission_matrix', 'DPO-Notiz');
        const meta = `${translate('flz_permission_matrix', 'Zuletzt bearbeitet von')} ${note.updated_by || '-'} (${note.updated_at || '-'})`;
        openOverlay(label, `<p class="pm-note-view">${render.esc(note.note)}</p><p class="pm-cell-note-meta">${render.esc(meta)}</p>`);
    }

    // Änderungs-Overlay pro Zelle: alle Rechteänderungen seit der letzten BR-Freigabe
    // dieser Zeile für die betroffene Gruppe — immer mit Datum und Änderung.
    function openChangeOverlay(rowKey, groupKey) {
        const changes = ((state.rowChanges || {})[rowKey] || []).filter((change) => {
            const group = (state.snapshot && state.snapshot.group_catalog || []).find((g) => g.key === groupKey);
            return change.group_key === groupKey || (group && Array.isArray(group.groups) && group.groups.includes(change.group_key));
        });
        const label = translate('flz_permission_matrix', 'Änderungen seit der letzten Freigabe');
        if (!changes.length) {
            openOverlay(label, `<p class="pm-empty">${translate('flz_permission_matrix', 'Keine Änderungen vorhanden.')}</p>`);
            return;
        }
        const items = changes.map((change) => `<li>${render.esc(render.changeInfo(change))}</li>`).join('');
        openOverlay(label, `<ul class="pm-change-list">${items}</ul>`);
    }

    function handleMatrixKeydown(event) {
        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }
        // Native <button>-Steuerungen (Switch, Notiz, Info, Änderung) feuern Enter/Space
        // selbst einen Click — hier nicht zusätzlich behandeln, sonst doppelt getoggelt.
        if (event.target.closest('button')) {
            return;
        }
        const rightCell = event.target.closest('[data-cell-right]');
        if (rightCell) {
            event.preventDefault();
            openRightChange(rightCell.dataset.cellRight, rightCell.dataset.cellGroup);
        }
    }

    async function loadChanges() {
        const from = render.byId('pm-changes-from').value || '';
        const to = render.byId('pm-changes-to').value || '';
        try {
            const data = await api.rightChanges(from, to);
            state.changes = data.changes || [];
            render.byId('pm-changes').innerHTML = render.renderChanges(state.changes);
            notice('');
        } catch (error) {
            notice(error.message || translate('flz_permission_matrix', 'Änderungen konnten nicht geladen werden.'), 'error');
        }
    }

    // Erklärungs-Popup für nicht änderbare Zellen: nennt den Grund, warum die
    // Zeile nicht über die Matrix geändert werden kann.
    function readonlyReason(canManage) {
        return canManage
            ? translate('flz_permission_matrix', 'Diese Berechtigung wird nicht über die Matrix vergeben. Sie wird von der App selbst oder nativ von Nextcloud verwaltet und kann nur dort geändert werden.')
            : translate('flz_permission_matrix', 'Sie verfügen nicht über die Berechtigung, Rechte zu ändern. Nur die freigeschaltete DPO-Administration kann Rechte in der Matrix ändern.');
    }

    function openReadonlyInfo(rowKey, groupKey) {
        const row = ((state.snapshot && state.snapshot.matrix) || []).find((item) => item.row_key === rowKey);
        const rowLabel = row ? (row.detail || row.object || rowKey) : rowKey;
        const label = translate('flz_permission_matrix', 'Recht nicht änderbar');
        openOverlay(label, `
            <p><strong>${render.esc(String(rowLabel))}</strong></p>
            <p>${translate('flz_permission_matrix', 'Gruppe')}: <strong>${render.esc(render.groupLabel(state.snapshot, groupKey))}</strong></p>
            <p>${render.esc(readonlyReason(state.canManage))}</p>`);
    }

    // Grant/Revoke-Dialog (BPM-RIGHT-CHANGE): DPO kann Rechte je Zeile+Gruppe
    // gewähren/entfernen; jede Änderung wird serverseitig revisionssicher festgehalten.
    let rightDialog = null;
    let rightDialogReturnFocus = null;

    function openRightChange(rowKey, group) {
        if (!rowKey || !group || !state.canManage) {
            return;
        }
        closeRightChange();
        rightDialogReturnFocus = document.activeElement;
        const dialog = document.createElement('div');
        dialog.className = 'pm-cell-note-dialog';
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-label', translate('flz_permission_matrix', 'Recht ändern'));
        dialog.innerHTML = `
            <div class="pm-cell-note-panel">
                <h3>${translate('flz_permission_matrix', 'Recht ändern')}</h3>
                <p>${translate('flz_permission_matrix', 'Gruppe')}: <strong>${render.esc(render.groupLabel(state.snapshot, group))}</strong></p>
                <div class="pm-cell-note-actions">
                    <button type="button" data-right-action="grant">${translate('flz_permission_matrix', 'Recht gewähren')}</button>
                    <button type="button" data-right-action="revoke">${translate('flz_permission_matrix', 'Recht entziehen')}</button>
                    <button type="button" data-right-action="close">${translate('flz_permission_matrix', 'Schließen')}</button>
                </div>
            </div>`;
        document.body.appendChild(dialog);
        rightDialog = dialog;
        dialog.querySelector('[data-right-action="grant"]').focus();
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeRightChange();
            }
        });
        dialog.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-right-action]');
            if (!button) {
                return;
            }
            const action = button.dataset.rightAction;
            if (action === 'close') {
                closeRightChange();
                return;
            }
            try {
                await api.applyRightChange(rowKey, group, action);
                closeRightChange();
                notice(translate('flz_permission_matrix', 'Rechteänderung gespeichert.'), 'success');
                // Snapshot neu scannen und Zustand neu laden: Entziehen schränkt die App
                // auf die restlichen Gruppen ein — erst der frische Scan zeigt dafür "-".
                await api.scan();
                await loadState();
            } catch (error) {
                notice(error.message || translate('flz_permission_matrix', 'Rechteänderung konnte nicht gespeichert werden.'), 'error');
            }
        });
    }

    function closeRightChange() {
        if (!rightDialog) {
            return;
        }
        rightDialog.remove();
        rightDialog = null;
        if (rightDialogReturnFocus && typeof rightDialogReturnFocus.focus === 'function') {
            rightDialogReturnFocus.focus();
        }
        rightDialogReturnFocus = null;
    }

    function drawMatrix() {
        const matrix = render.byId('pm-matrix');
        matrix.innerHTML = render.renderMatrix(state.snapshot, state.filters, { canManage: state.canManage, canApprove: state.canApprove, cellNotes: state.cellNotes, brNotes: state.brNotes, rowChanges: state.rowChanges, writableRows: state.writableRows, approvedRowKeys: state.approvedRowKeys });
        render.bindMatrixScrollTrack(matrix);
        render.fitRotatedGroupHeaders(matrix);
        render.bindStickyMatrixHeader(matrix);
    }

    window.PermissionMatrix.navigation = { nextTabIndex, emptyFilters };
    window.PermissionMatrix.readonly = { reason: readonlyReason };
    document.addEventListener('DOMContentLoaded', init);
})();
