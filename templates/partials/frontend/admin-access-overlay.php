<?php if (($_['showMissingAdminGrant'] ?? false) || ($_['canManageAdminAccess'] ?? false)): ?>
<?php
// Admin-Access-Overlay als shared UI-Element (flz_shared php-runtime 0.9.1, ADR 0004).
// Texte, IDs und Klassen bleiben app-spezifisch und werden hier als Config uebergeben.
$adminAccessOverlayHtml = \OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Ui\AdminAccessOverlay::render([
    'id_prefix' => 'pm',
    'title' => 'Zeitlich begrenzter Admin-Vollzugriff',
    'close_label' => 'Schließen',
    'button_class' => '',
    'warning_html' => '<strong>Kein zeitlich begrenzter fachlicher Vollzugriff aktiv.</strong><p>Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff. Mitglieder der Gruppe Datenschutzbeauftragte können eine app-lokale Freigabe von höchstens 24 Stunden erteilen.</p>',
    'section_id' => '',
    'section_class' => 'pm-access-card flz-box',
    'form_class' => 'pm-access-form',
    'manage_heading' => 'Freigabesteuerung',
    'manage_text' => 'Ausschließlich Mitglieder der Gruppe Datenschutzbeauftragte dürfen aktuellen Nextcloud-Administrationskonten fachlichen Vollzugriff erteilen. Maximal 24 Stunden sind zulässig.',
    'field_uid_label' => 'Admin-Benutzerkennung',
    'field_duration_label' => 'Dauer',
    'duration_options' => ['60' => '1 Stunde', '240' => '4 Stunden', '480' => '8 Stunden', '1440' => '24 Stunden'],
    'field_enabled_label' => 'Vollzugriff für diesen Zeitraum aktivieren',
    'submit_label' => 'Freigabe aktivieren',
    'table_wrap_class' => 'pm-table-wrap pm-access-history flz-table-wrap',
    'table_wrap_extra_attrs' => ' tabindex="0" role="region" aria-label="Protokollierte Admin-Vollzugriffszeiträume"',
    'table_class' => 'pm-table flz-table',
    'table_caption' => 'Protokollierte Admin-Vollzugriffszeiträume',
    'table_headers' => ['Ziel-Admin', 'Freigegeben von', 'Von', 'Geplant bis', 'Tatsächlich bis / Status', 'Aktion'],
    'table_loading' => 'Freigaben werden geladen.',
], (bool)($_['showMissingAdminGrant'] ?? false), (bool)($_['canManageAdminAccess'] ?? false));
echo $adminAccessOverlayHtml;
?>
<?php endif; ?>
