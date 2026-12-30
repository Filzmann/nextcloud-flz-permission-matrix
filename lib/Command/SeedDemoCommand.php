<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Command;

use OCA\FlzPermissionMatrix\Service\PermissionMatrixDemoPackService;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Zweck: Stellt den synthetischen Berechtigungsmatrix-Demo-Pack für automatisierte Staging-Setups bereit. */
final class SeedDemoCommand extends Command {
    public function __construct(private PermissionMatrixDemoPackService $demoPack, private ?IL10N $l10n = null) { parent::__construct(); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    protected function configure(): void {
        $this->setName('permission-matrix:demo:seed')
            ->setDescription($this->t('Erzeugt zwei synthetische Demokonten in den realen Rollengruppen BR-Vorsitzende und BR-Mitglieder für die Berechtigungsmatrix.'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $result = $this->demoPack->install();
        $output->writeln('<info>' . implode(', ', $result['groups']) . ' ' . $this->t('wurde als Demo-Gruppe mit Demokonten angelegt.') . '</info>');
        return self::SUCCESS;
    }
}
