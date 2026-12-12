<?php

declare(strict_types=1);

namespace Wcs\Municipality\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Wcs\Municipality\MunicipalityImporter;

class MunicipalityImporterTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/comuni_italiani_imp_test_' . uniqid('', true);
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->tempDir)) {
            rmdir($this->tempDir);
        }
    }

    public function testConvertsCsvWithMultilineHeadersAndBomToCompactJson(): void
    {
        $csvPath = $this->tempDir . '/sample.csv';
        $csvContent = "\xEF\xBB\xBF"
            . "Codice Regione;\"Denominazione in italiano\";\"Denominazione altra lingua\";Denominazione Regione;\"Denominazione dell'Unità territoriale sovracomunale \n(valida a fini statistici)\";Sigla automobilistica\n"
            . "01;Agliè;;Piemonte;Torino;TO\n"
            . "\n"
            . "04;Bolzano;Bozen;Trentino-Alto Adige/Südtirol;Bolzano;BZ\n";

        file_put_contents($csvPath, $csvContent);

        $importer = new MunicipalityImporter();
        $json = $importer->csvToJson($csvPath);
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([
            [
                'name' => 'Agliè',
                'other_language_name' => '',
                'province' => 'Torino',
                'province_code' => 'TO',
                'region' => 'Piemonte',
            ],
            [
                'name' => 'Bolzano',
                'other_language_name' => 'Bozen',
                'province' => 'Bolzano',
                'province_code' => 'BZ',
                'region' => 'Trentino-Alto Adige/Südtirol',
            ],
        ], $decoded);
    }

    public function testNormalizesWindows1252EncodingToUtf8(): void
    {
        $importer = new MunicipalityImporter();
        $windows1252 = "Devin Nabre\x9eina;\x8ateverjan";

        $this->assertSame('Devin Nabrežina;Števerjan', $importer->normalizeEncoding($windows1252));
    }

    public function testThrowsWhenCsvFileDoesNotExist(): void
    {
        $importer = new MunicipalityImporter();

        $this->expectException(RuntimeException::class);
        $importer->csvToArray($this->tempDir . '/missing.csv');
    }

    public function testThrowsWhenRowColumnCountMismatchesHeader(): void
    {
        $csvPath = $this->tempDir . '/malformed.csv';
        file_put_contents(
            $csvPath,
            "Denominazione in italiano;Sigla automobilistica\nRoma\n"
        );

        $importer = new MunicipalityImporter();

        $this->expectException(RuntimeException::class);
        $importer->csvToArray($csvPath);
    }
}
