<?php

declare(strict_types=1);

namespace FlexibleUx\VerifactuBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

#[AsCommand(
    name: 'flexible-ux:verifactu:generate-sif-statement',
    description: 'Generate the SIF statement of responsibility document ("declaración responsable", Art. 13 RD 1007/2023 & Art. 15 Orden HAC/1177/2024) from the configured computer system',
)]
final class GenerateSifStatementCommand extends Command
{
    /**
     * Content required by the Art. 15.1 Orden HAC/1177/2024 that no AEAT record carries, so it can only be filled through the statement_of_responsibility config options, in the order the statement renders it.
     */
    private const MANDATORY_STATEMENT_CONFIG_KEYS = [
        'typology',
        'composition',
        'functionalities',
        'installation_characteristics',
        self::SIGNATURE_TYPES_STATEMENT_CONFIG_KEY,
        'vendor_address',
    ];
    /**
     * The letter g) only asks for the signature types of a system that can be used out of "VERI*FACTU".
     */
    private const SIGNATURE_TYPES_STATEMENT_CONFIG_KEY = 'signature_types';
    private const DEFAULT_COUNTRY = 'España';

    public function __construct(
        private readonly array $computerSystemConfig,
        private readonly array $statementConfig,
        private readonly Environment $twig,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('place', InputArgument::REQUIRED, 'Locality where the producer subscribes the statement (e.g. "Barcelona")')
            ->addOption('country', null, InputOption::VALUE_REQUIRED, 'Country of that locality, rendered after it (e.g. "Barcelona – España")', self::DEFAULT_COUNTRY)
            ->addOption('signed-at', null, InputOption::VALUE_REQUIRED, 'Date the producer subscribes the statement on in "YYYY-MM-DD" format, defaults to today')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Write the Markdown document to this file instead of printing it')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $document = $this->twig->render('@FlexibleUxVerifactu/statement_of_responsibility.md.twig', [
            'computer_system' => $this->computerSystemConfig,
            'statement' => $this->statementConfig,
            'place' => $input->getArgument('place'),
            'country' => $input->getOption('country'),
            'signed_at' => new \DateTimeImmutable((string) ($input->getOption('signed-at') ?? 'now')),
        ]);
        $outputFilepath = $input->getOption('output');
        if (null !== $outputFilepath) {
            (new Filesystem())->dumpFile($outputFilepath, $document);
            $output->writeln(\sprintf('SIF statement of responsibility written to "%s", review it carefully before making it available to the users of your system.', $outputFilepath));
        } else {
            $output->write($document);
        }
        $this->warnAboutMissingStatementConfigKeys($output);

        return Command::SUCCESS;
    }

    private function warnAboutMissingStatementConfigKeys(OutputInterface $output): void
    {
        $missingKeys = $this->collectMissingStatementConfigKeys();
        if ([] === $missingKeys) {
            return;
        }
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorOutput->writeln('<comment>The generated draft is incomplete, the Art. 15 Orden HAC/1177/2024 requires the missing content of these config options:</comment>');
        foreach ($missingKeys as $missingKey) {
            $errorOutput->writeln(\sprintf('<comment>  * flexible_ux_verifactu.statement_of_responsibility.%s</comment>', $missingKey));
        }
    }

    /**
     * @return string[]
     */
    private function collectMissingStatementConfigKeys(): array
    {
        $missingKeys = [];
        foreach (self::MANDATORY_STATEMENT_CONFIG_KEYS as $configKey) {
            if (self::SIGNATURE_TYPES_STATEMENT_CONFIG_KEY === $configKey && true === ($this->computerSystemConfig['only_supports_verifactu'] ?? false)) {
                continue;
            }
            $configValue = $this->statementConfig[$configKey] ?? null;
            if (\is_array($configValue) ? [] === $configValue : '' === trim((string) $configValue)) {
                $missingKeys[] = $configKey;
            }
        }

        return $missingKeys;
    }
}
