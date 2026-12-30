<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\Command;

use OCA\FlzPermissionMatrix\Service\PermissionMatrixDemoPackService;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Zweck: Räumt den synthetischen Berechtigungsmatrix-Demo-Pack vollständig wieder auf (Demo-Gruppe und registrierte Demokonten). */
final class CleanupDemoCommand extends Command {
    public function __construct(private PermissionMatrixDemoPackService $demoPack, private ?IL10N $l10n = null) { parent::__construct(); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    protected function configure(): void {
        $this->setName('permission-matrix:demo:cleanup')
            ->setDescription($this->t('Entfernt die Demokonten in den realen Rollengruppen BR-Vorsitzende und BR-Mitglieder vollständig wieder.'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $result = $this->demoPack->cleanup();
        $output->writeln('<info>' . $result['packId'] . ' ' . $this->t('wurde entfernt.') . '</info>');
        $output->writeln((string)$result['deletedUsers'] . ' ' . $this->t('Demokonten und') . ' ' . (string)$result['deletedGroups'] . ' ' . $this->t('Demogruppen entfernt.'));
        return self::SUCCESS;
    }
}
