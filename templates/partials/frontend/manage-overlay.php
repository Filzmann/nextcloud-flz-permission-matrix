    <?php if ($_['can_manage']): ?>
    <div id="pm-manage-overlay" class="flz-shared-overlay" hidden>
        <div class="flz-shared-overlay__panel" role="dialog" aria-modal="true" aria-labelledby="pm-manage-overlay-title">
            <div class="flz-shared-overlay__head">
                <h2 id="pm-manage-overlay-title">Verwaltung der Berechtigungsmatrix</h2>
                <button type="button" id="pm-manage-overlay-close" aria-label="Schließen" title="Schließen">×</button>
            </div>
            <div class="flz-shared-overlay__content">
                <p>Alle schreibenden Aktionen der Matrix sind hier gebündelt. Sie erfordern die Gruppe „Datenschutzbeauftragte“ und ein explizites Opt-in je Aktion; jede Ausführung wird auditiert. Die Matrix selbst bleibt eine read-only Projektion der nativen Berechtigungsquellen.</p>
                <section class="pm-manage-section" aria-labelledby="pm-manage-scan-h">
                    <h3 id="pm-manage-scan-h">Scan</h3>
                    <p>Aktuellen Berechtigungsstand neu einlesen und als Snapshot speichern.</p>
                    <button type="button" data-manage-action="scan">Scan starten</button>
                </section>
                <section class="pm-manage-section" aria-labelledby="pm-manage-baseline-h">
                    <h3 id="pm-manage-baseline-h">Baseline</h3>
                    <p>Aktuellen Snapshot als Vergleichs-Beline festlegen.</p>
                    <button type="button" data-manage-action="baseline">Baseline setzen</button>
                    <button type="button" data-manage-action="baseline-clear">Baseline entfernen</button>
                </section>
                <section class="pm-manage-section" aria-labelledby="pm-manage-brsetup-h">
                    <h3 id="pm-manage-brsetup-h">BR-Gruppen</h3>
                    <p>Kanonische BR-Gruppen (Mitglieder, Vorsitz, Stellvertretung) im Erststart in den Einstellungen zuweisen.</p>
                    <button type="button" data-manage-action="br-setup">Zum Erststart in den Einstellungen</button>
                </section>
                <section class="pm-manage-section" aria-labelledby="pm-manage-config-h">
                    <h3 id="pm-manage-config-h">Einstellungen</h3>
                    <p>Scan-Intervall, Exportformate und Aufbewahrungsfristen konfigurieren.</p>
                    <button type="button" data-manage-action="settings">Zu den Einstellungen</button>
                </section>
                <section class="pm-manage-section" aria-labelledby="pm-manage-grant-h">
                    <h3 id="pm-manage-grant-h">Admin-Freigaben</h3>
                    <p>Zeitlich begrenzten fachlichen Admin-Vollzugriff (max. 24 Stunden) erteilen oder widerrufen.</p>
                    <button type="button" data-manage-action="admin-access" data-open-admin-access>Freigabesteuerung öffnen</button>
                </section>
            </div>
        </div>
    </div>
    <?php endif; ?>
