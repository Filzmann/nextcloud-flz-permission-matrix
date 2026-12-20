<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Listener;

use OCA\FlzPermissionMatrix\Service\PermissionMatrixDemoPackService;
use OCA\FlzPermissionMatrix\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Zweck: Bildet das gemeinsame DemoContentStateChangedEvent (DC-01, z. B. über die
 * Gruppe 'Datenschutzbeauftragte' in der zentralen Steuerung ausgelöst) 1:1 auf den
 * app-eigenen Demo-Content-Status ab. Serverseitige Admin-/Berechtigungsprüfungen
 * bleiben massgeblich; der Listener setzt ausschliesslich den AppConfig-Status des
 * eigenen Packs und fasst keine fachlichen Daten an.
 *
 * @template-implements IEventListener<DemoContentStateChangedEvent>
 */
final class DemoContentStateChangedListener implements IEventListener {
    public function __construct(private PermissionMatrixDemoPackService $demoPack) {}

    public function handle(Event $event): void {
        if (!$event instanceof DemoContentStateChangedEvent) {
            return;
        }
        $this->demoPack->setActive($event->isActive());
    }
}
