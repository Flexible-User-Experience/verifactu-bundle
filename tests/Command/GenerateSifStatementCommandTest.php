<?php

declare(strict_types=1);

namespace FlexibleUx\VerifactuBundle\Tests\Command;

use FlexibleUx\VerifactuBundle\Command\GenerateSifStatementCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The statement of responsibility in the form the Art. 15.1 of the Orden HAC/1177/2024 sets: its title in capitals, then the letters a) to l) in their order, each datum preceded by the text of its letter, down to the date & place it is subscribed on.
 */
final class GenerateSifStatementCommandTest extends TestCase
{
    private const TITLE = '# DECLARACIÓN RESPONSABLE DEL SISTEMA INFORMÁTICO DE FACTURACIÓN';
    private const SUBSCRIPTION_DATE_PATTERN = '/^- \*\*Fecha en que la entidad productora de este sistema informático suscribe esta declaración responsable del mismo:\*\* (\d{2})\/(\d{2})\/(\d{4})$/mu';
    private const SUBSCRIPTION_PLACE_PATTERN = '/^- \*\*Lugar en que la entidad productora de este sistema informático suscribe esta declaración responsable del mismo:\*\* (.+) – (.+)$/mu';
    private const STATEMENT_CONFIG = [
        'composition' => [
            'Módulo de facturación',
            'Biblioteca josemmo/verifactu-php',
        ],
        'functionalities' => [
            'Generación del código QR tributario',
        ],
        'installation_characteristics' => [
            'Instalación SaaS sobre servidor propio en la UE',
        ],
        'signature_types' => [],
        'typology' => 'Sistema informático de facturación de uso propio',
        'vendor_address' => 'Carrer Major, 1 — 43870 Amposta (Tarragona), España',
        'vendor_type' => 'entity',
    ];
    private const EMPTY_STATEMENT_CONFIG = [
        'composition' => [],
        'functionalities' => [],
        'installation_characteristics' => [],
        'signature_types' => [],
        'typology' => null,
        'vendor_address' => null,
        'vendor_type' => 'entity',
    ];

    private string $outputFilepath;

    protected function setUp(): void
    {
        $this->outputFilepath = sys_get_temp_dir().'/sif-statement-test.md';
    }

    protected function tearDown(): void
    {
        if (file_exists($this->outputFilepath)) {
            unlink($this->outputFilepath);
        }
    }

    public function testStartsWithTheArt15TitleRightBeforeTheFirstLetter(): void
    {
        $statement = $this->generateStatement();
        $this->assertStringStartsWith(self::TITLE."\n\n**1.a) ", $statement);
        $this->assertStringNotContainsString('Emitida al amparo', $statement);
    }

    public function testRendersTheTwelveLettersOfTheArt15InTheirOrder(): void
    {
        $statement = $this->generateStatement();
        $offsets = [];
        foreach (range('a', 'l') as $letter) {
            $this->assertSame(1, substr_count($statement, \sprintf('**1.%s)', $letter)), \sprintf('The letter %s) must be rendered exactly once.', $letter));
            $offsets[$letter] = strpos($statement, \sprintf('**1.%s)', $letter));
        }
        $sortedOffsets = $offsets;
        asort($sortedOffsets);
        $this->assertSame(array_keys($sortedOffsets), array_keys($offsets));
        $this->assertSame(12, preg_match_all('/^\*\*1\.[a-z]\)/mu', $statement), 'Nothing but the letters a) to l) is numbered.');
        $this->assertStringNotContainsString('[PENDIENTE DE COMPLETAR]', $statement);
    }

    public function testPrecedesEachDatumWithTheTextOfItsLetter(): void
    {
        $statement = $this->generateStatement();
        $this->assertStringContainsString("**1.a) Nombre del sistema informático a que se refiere esta declaración responsable:**\n\nMy Software SIF\n", $statement);
        $this->assertStringContainsString("**1.b) Código identificador del sistema informático a que se refiere el apartado a) de esta declaración responsable:**\n\n01\n", $statement);
        $this->assertStringContainsString("**1.c) Identificador completo de la versión concreta del sistema informático a que se refiere esta declaración responsable:**\n\n1.0.0\n", $statement);
        $this->assertStringContainsString("**1.d) Componentes, hardware y software, de que consta el sistema informático a que se refiere esta declaración responsable, junto con una breve descripción de lo que hace dicho sistema informático y de sus principales funcionalidades:**\n\nSistema informático de facturación de uso propio\n", $statement);
        $this->assertStringContainsString("**1.e) Indicación de si el sistema informático a que se refiere esta declaración responsable se ha producido de tal manera que, a los efectos de cumplir con el Reglamento, solo pueda funcionar exclusivamente como «VERI\\*FACTU»:**\n\nS - Sí\n", $statement);
        $this->assertStringContainsString("**1.f) Indicación de si el sistema informático a que se refiere esta declaración responsable permite ser usado por varios obligados tributarios o por un mismo usuario para dar soporte a la facturación de varios obligados tributarios:**\n\nN - No\n", $statement);
        $this->assertStringContainsString("**1.g) Tipos de firma utilizados para firmar los registros de facturación y de evento en el caso de que el sistema informático a que se refiere esta declaración responsable no sea utilizado como «VERI\\*FACTU»:**\n\nDado que ", $statement);
        $this->assertStringContainsString("**1.h) Razón social de la entidad productora del sistema informático a que se refiere esta declaración responsable:**\n\nVendor Name SL\n", $statement);
        $this->assertStringContainsString("**1.i) Número de identificación fiscal (NIF) español de la entidad productora del sistema informático a que se refiere esta declaración responsable:**\n\nB12345678\n", $statement);
        $this->assertStringContainsString("**1.j) Dirección postal completa de contacto de la entidad productora del sistema informático a que se refiere esta declaración responsable:**\n\nCarrer Major, 1 — 43870 Amposta (Tarragona), España\n", $statement);
        $this->assertStringContainsString("**1.l)**\n\n- **Fecha en que la entidad productora de este sistema informático suscribe esta declaración responsable del mismo:** 14/08/2026\n- **Lugar en que la entidad productora de este sistema informático suscribe esta declaración responsable del mismo:** Barcelona – España\n", $statement);
    }

    public function testRendersTheDescriptionOfTheSystemWithinTheLetterD(): void
    {
        $letterD = $this->extractLetter($this->generateStatement(), 'd');
        foreach ([
            "Sistema informático de facturación de uso propio\n\nComponentes:\n\n- Módulo de facturación\n- Biblioteca josemmo/verifactu-php\n",
            "Principales funcionalidades:\n\n- Emisión de facturas verificables (\"VERI*FACTU\") como única modalidad de funcionamiento",
            '- Uso por un único obligado tributario, el sistema no permite su uso por varios obligados tributarios.',
            '- Generación del código QR tributario',
            "Características de la instalación:\n\n- Número de instalación: INST-001.\n- Obligados tributarios que la utilizan: uno.\n- Instalación SaaS sobre servidor propio en la UE",
        ] as $content) {
            $this->assertStringContainsString($content, $letterD);
        }
    }

    #[DataProvider('provideComputerSystemFlags')]
    public function testAnswersTheLettersEAndFFromTheComputerSystemFlags(bool $onlySupportsVerifactu, bool $supportsMultipleTaxpayers, string $letterE, string $letterF): void
    {
        $statement = $this->generateStatement(
            onlySupportsVerifactu: $onlySupportsVerifactu,
            statementConfig: ['signature_types' => ['XAdES Enveloped Signature']] + self::STATEMENT_CONFIG,
            supportsMultipleTaxpayers: $supportsMultipleTaxpayers,
        );
        $this->assertStringEndsWith(":**\n\n".$letterE, $this->extractLetter($statement, 'e'));
        $this->assertStringEndsWith(":**\n\n".$letterF, $this->extractLetter($statement, 'f'));
    }

    public static function provideComputerSystemFlags(): iterable
    {
        yield 'only VERI*FACTU, single taxpayer' => [true, false, 'S - Sí', 'N - No'];
        yield 'only VERI*FACTU, several taxpayers' => [true, true, 'S - Sí', 'S - Sí'];
        yield 'dual mode, single taxpayer' => [false, false, 'N - No', 'N - No'];
        yield 'dual mode, several taxpayers' => [false, true, 'N - No', 'S - Sí'];
    }

    public function testLetterGDeclaresNoExpressSignatureWhenTheSystemOnlyWorksAsVerifactu(): void
    {
        $tester = $this->makeCommandTester(onlySupportsVerifactu: true, statementConfig: ['signature_types' => ['XAdES Enveloped Signature']] + self::STATEMENT_CONFIG);
        $tester->execute(['place' => 'Barcelona', '--signed-at' => '2026-08-14']);
        $tester->assertCommandIsSuccessful();
        $letterG = $this->extractLetter($tester->getDisplay(), 'g');
        $this->assertStringContainsString('Dado que el sistema informático solo puede funcionar en la modalidad «VERI\*FACTU», no realiza una firma electrónica expresa de los registros de facturación que genera', $letterG);
        $this->assertStringContainsString('que la normativa considera firmados al ser remitidos correctamente a los servicios electrónicos de la Agencia Estatal de Administración Tributaria con la debida autenticación mediante certificado electrónico cualificado.', $letterG);
        $this->assertStringNotContainsString('XAdES Enveloped Signature', $letterG, 'A system that only works as "VERI*FACTU" signs no record, whatever the signature_types option holds.');
        $this->assertStringNotContainsString('[PENDIENTE DE COMPLETAR]', $tester->getDisplay());
        $this->assertStringNotContainsString('The generated draft is incomplete', $tester->getDisplay());
    }

    public function testLetterGListsTheConfiguredSignatureTypesWhenTheSystemDoesNotOnlyWorkAsVerifactu(): void
    {
        $tester = $this->makeCommandTester(onlySupportsVerifactu: false, statementConfig: ['signature_types' => ['XAdES Enveloped Signature (ETSI EN 319 132)', 'Certificado electrónico cualificado del obligado tributario']] + self::STATEMENT_CONFIG);
        $tester->execute(['place' => 'Girona', '--signed-at' => '2026-08-14']);
        $tester->assertCommandIsSuccessful();
        $letterG = $this->extractLetter($tester->getDisplay(), 'g');
        $this->assertStringEndsWith(":**\n\n- XAdES Enveloped Signature (ETSI EN 319 132)\n- Certificado electrónico cualificado del obligado tributario", $letterG);
        $this->assertStringNotContainsString('no realiza una firma electrónica expresa', $letterG);
        $this->assertStringContainsString('funcionamiento en modalidad de no remisión de los registros de facturación', $tester->getDisplay());
        $this->assertStringNotContainsString('[PENDIENTE DE COMPLETAR]', $tester->getDisplay());
        $this->assertStringNotContainsString('The generated draft is incomplete', $tester->getDisplay());
    }

    public function testLetterGIsMarkedAsPendingWhileTheSignatureTypesAreMissingAndTheSystemDoesNotOnlyWorkAsVerifactu(): void
    {
        $tester = $this->makeCommandTester(onlySupportsVerifactu: false);
        $tester->execute(['place' => 'Girona', '--signed-at' => '2026-08-14']);
        $tester->assertCommandIsSuccessful();
        $this->assertStringEndsWith(":**\n\n**[PENDIENTE DE COMPLETAR]** _rellene la opción de configuración `flexible_ux_verifactu.statement_of_responsibility.signature_types`._", $this->extractLetter($tester->getDisplay(), 'g'));
        $this->assertStringContainsString('The generated draft is incomplete', $tester->getDisplay());
        $this->assertStringContainsString('  * flexible_ux_verifactu.statement_of_responsibility.signature_types', $tester->getDisplay());
    }

    public function testNamesTheProducerAsAnEntityByDefault(): void
    {
        $statementConfig = self::STATEMENT_CONFIG;
        unset($statementConfig['vendor_type']);
        $statement = $this->generateStatement(statementConfig: $statementConfig);
        $this->assertStringContainsString('**1.h) Razón social de la entidad productora del sistema informático', $statement);
        $this->assertStringContainsString('**1.k)** La entidad productora del sistema informático a que se refiere esta declaración responsable hace constar que dicho sistema informático, en la versión indicada en ella, cumple con lo dispuesto en el artículo 29.2.j) de la Ley 58/2003, de 17 de diciembre, General Tributaria', $statement);
        $this->assertStringContainsString('aprobado por el Real Decreto 1007/2023, de 5 de diciembre, en la Orden HAC/1177/2024, de 17 de octubre, y en la sede electrónica de la Agencia Estatal de Administración Tributaria para todo aquello que complete las especificaciones de dicha orden.', $statement);
        $this->assertStringNotContainsString('persona productora', $statement);
        $this->assertStringNotContainsString('DECLARA, BAJO SU RESPONSABILIDAD', $statement);
    }

    public function testNamesTheProducerAsAPersonFromTheLetterHOnwards(): void
    {
        $statement = $this->generateStatement(statementConfig: ['vendor_type' => 'person'] + self::STATEMENT_CONFIG);
        $this->assertStringContainsString("**1.h) Nombre y apellidos de la persona productora del sistema informático a que se refiere esta declaración responsable:**\n\nVendor Name SL\n", $statement);
        $this->assertStringContainsString('**1.i) Número de identificación fiscal (NIF) español de la persona productora del sistema informático', $statement);
        $this->assertStringContainsString('**1.j) Dirección postal completa de contacto de la persona productora del sistema informático', $statement);
        $this->assertStringContainsString('**1.k)** La persona productora del sistema informático a que se refiere esta declaración responsable hace constar', $statement);
        $this->assertStringContainsString('- **Fecha en que la persona productora de este sistema informático suscribe esta declaración responsable del mismo:** 14/08/2026', $statement);
        $this->assertStringContainsString('- **Lugar en que la persona productora de este sistema informático suscribe esta declaración responsable del mismo:** Barcelona – España', $statement);
        $this->assertStringNotContainsString('entidad productora', $statement);
        $this->assertStringNotContainsString('Razón social', $statement);
    }

    public function testSubscribesTheStatementWithTheFullDateAndThePlaceWithItsCountry(): void
    {
        $statement = $this->generateStatement(place: 'Amposta', signedAt: '2026-03-07');
        $this->assertSame(1, preg_match(self::SUBSCRIPTION_DATE_PATTERN, $statement, $date));
        $this->assertSame(['07', '03', '2026'], \array_slice($date, 1), 'The date is complete and gives the day, the month and the year, in that order.');
        $this->assertSame(1, preg_match(self::SUBSCRIPTION_PLACE_PATTERN, $statement, $place));
        $this->assertSame(['Amposta', 'España'], \array_slice($place, 1), 'The place gives the locality and the country, in that order.');
    }

    public function testSubscribesTheStatementInAnotherCountryThroughTheCountryOption(): void
    {
        $tester = $this->makeCommandTester(onlySupportsVerifactu: true);
        $tester->execute(['place' => 'Andorra la Vella', '--country' => 'Andorra', '--signed-at' => '2026-08-14']);
        $tester->assertCommandIsSuccessful();
        $this->assertSame(1, preg_match(self::SUBSCRIPTION_PLACE_PATTERN, $tester->getDisplay(), $place));
        $this->assertSame(['Andorra la Vella', 'Andorra'], \array_slice($place, 1));
        $this->assertStringNotContainsString('España', $this->extractLetter($tester->getDisplay(), 'l'));
    }

    public function testCarriesNoSignatureLineNorDraftNotice(): void
    {
        $statement = $this->generateStatement();
        $this->assertStringEndsWith("suscribe esta declaración responsable del mismo:** Barcelona – España\n", $statement, 'The place of the letter l) closes the statement.');
        foreach (['Fdo.', '___', 'Lugar, fecha y firma', 'borrador', 'antes de firmarlo', '```'] as $signatureLeftover) {
            $this->assertStringNotContainsString($signatureLeftover, $statement);
        }
        $this->assertDoesNotMatchRegularExpression('/\bfirma\b/iu', $this->extractLetter($statement, 'l'));
    }

    public function testDeclaresTheVersionUnderTheLetterC(): void
    {
        $statement = $this->generateStatement();
        $this->assertSame(1, preg_match('/\*\*1\.c\)[^*]*\*\*\s*(\S+)/u', $statement, $matches));
        $this->assertSame('1.0.0', $matches[1]);
        $this->assertStringNotContainsString('**Versión:**', $statement, 'The pre 1.0.0 version line is gone, see the CHANGELOG.');
    }

    public function testMarksTheMissingArt15MandatoryContentAsPending(): void
    {
        $tester = $this->makeCommandTester(onlySupportsVerifactu: true, statementConfig: self::EMPTY_STATEMENT_CONFIG);
        $tester->execute(['place' => 'Amposta', '--signed-at' => '2026-08-14']);
        $tester->assertCommandIsSuccessful();
        $display = $tester->getDisplay();
        foreach (['vendor_address', 'typology', 'composition', 'functionalities', 'installation_characteristics'] as $configKey) {
            $this->assertStringContainsString(\sprintf('**[PENDIENTE DE COMPLETAR]** _rellene la opción de configuración `flexible_ux_verifactu.statement_of_responsibility.%s`._', $configKey), $display);
            $this->assertStringContainsString(\sprintf('  * flexible_ux_verifactu.statement_of_responsibility.%s', $configKey), $display);
        }
        $this->assertStringContainsString('The generated draft is incomplete', $display);
        $this->assertStringContainsString('- Número de instalación: INST-001.', $display);
        $this->assertStringNotContainsString('statement_of_responsibility.signature_types', $display, 'A system that only works as "VERI*FACTU" has no signature type to declare.');
    }

    public function testWarnsAboutTheMissingArt15MandatoryContentThroughTheErrorOutput(): void
    {
        $tester = $this->makeCommandTester(onlySupportsVerifactu: true, statementConfig: self::EMPTY_STATEMENT_CONFIG);
        $tester->execute(['place' => 'Amposta', '--signed-at' => '2026-08-14'], ['capture_stderr_separately' => true]);
        $tester->assertCommandIsSuccessful();
        $this->assertStringContainsString('The generated draft is incomplete', $tester->getErrorOutput());
        $this->assertStringNotContainsString('The generated draft is incomplete', $tester->getDisplay());
    }

    public function testWritesStatementDocumentToFile(): void
    {
        $tester = $this->makeCommandTester(onlySupportsVerifactu: true);
        $tester->execute(['place' => 'Barcelona', '--signed-at' => '2026-08-14', '--output' => $this->outputFilepath]);
        $tester->assertCommandIsSuccessful();
        $this->assertStringContainsString('review it carefully before making it available to the users of your system', $tester->getDisplay());
        $this->assertStringNotContainsString('signing', $tester->getDisplay());
        $this->assertFileExists($this->outputFilepath);
        $this->assertStringStartsWith(self::TITLE."\n", (string) file_get_contents($this->outputFilepath));
    }

    private function generateStatement(bool $onlySupportsVerifactu = true, array $statementConfig = self::STATEMENT_CONFIG, bool $supportsMultipleTaxpayers = false, string $place = 'Barcelona', string $signedAt = '2026-08-14'): string
    {
        $tester = $this->makeCommandTester($onlySupportsVerifactu, $statementConfig, $supportsMultipleTaxpayers);
        $tester->execute(['place' => $place, '--signed-at' => $signedAt], ['capture_stderr_separately' => true]);
        $tester->assertCommandIsSuccessful();

        return $tester->getDisplay();
    }

    /**
     * Returns the statement text from the given letter up to the next one, trimmed.
     */
    private function extractLetter(string $statement, string $letter): string
    {
        $offset = strpos($statement, \sprintf('**1.%s)', $letter));
        $this->assertNotFalse($offset, \sprintf('The letter %s) is missing.', $letter));
        $nextOffset = 'l' === $letter ? false : strpos($statement, \sprintf('**1.%s)', \chr(\ord($letter) + 1)), $offset);

        return trim(false === $nextOffset ? substr($statement, $offset) : substr($statement, $offset, $nextOffset - $offset));
    }

    private function makeCommandTester(bool $onlySupportsVerifactu, array $statementConfig = self::STATEMENT_CONFIG, bool $supportsMultipleTaxpayers = false): CommandTester
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2).'/templates', 'FlexibleUxVerifactu');

        return new CommandTester(new GenerateSifStatementCommand(
            [
                'vendor_name' => 'Vendor Name SL',
                'vendor_nif' => 'B12345678',
                'name' => 'My Software SIF',
                'id' => '01',
                'version' => '1.0.0',
                'installation_number' => 'INST-001',
                'only_supports_verifactu' => $onlySupportsVerifactu,
                'supports_multiple_taxpayers' => $supportsMultipleTaxpayers,
                'has_multiple_taxpayers' => false,
            ],
            $statementConfig,
            new Environment($loader)
        ));
    }
}
