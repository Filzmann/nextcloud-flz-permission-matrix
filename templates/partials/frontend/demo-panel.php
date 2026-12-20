<section id="pm-demo" class="pm-demo flz-box" aria-labelledby="pm-demo-heading">
    <h3 id="pm-demo-heading"><?php p($l->t('Demo-Content')); ?></h3>
    <p><?php p($l->t('Das Demo-Pack legt die synthetische Gruppe „flz-demo-matrix“ mit zwei Demokonten an. Die Gruppe erscheint in der schreibgeschützten Matrix; Berechtigungen werden nicht verändert.')); ?></p>
    <p><?php p($l->t('Fremde Konten und Gruppen werden vor der ersten Änderung abgewiesen.')); ?></p>
    <p id="pm-demo-status" class="pm-notice" role="status" aria-live="polite" aria-atomic="true"><?php p(($_['demoActive'] ?? false) ? $l->t('Demo-Pack ist aktiv.') : $l->t('Demo-Pack ist nicht aktiv.')); ?></p>
    <p id="pm-demo-notice" class="pm-notice" role="status" aria-live="polite" aria-atomic="true" hidden></p>
    <p>
        <label><input id="pm-demo-confirm" type="checkbox"> <?php p($l->t('Ich bestätige die Installation synthetischer Demodaten.')); ?></label>
        <button id="pm-demo-install" type="button" class="primary" disabled><?php p($l->t('Berechtigungsmatrix-Demo-Pack installieren')); ?></button>
    </p>
    <p>
        <label><input id="pm-demo-cleanup-confirm" type="checkbox"> <?php p($l->t('Ich bestätige die Entfernung der synthetischen Demodaten.')); ?></label>
        <button id="pm-demo-cleanup" type="button" disabled><?php p($l->t('Berechtigungsmatrix-Demo-Pack entfernen')); ?></button>
    </p>
</section>
