<?php

declare(strict_types=1);

namespace Wcs\Municipality\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Wcs\Municipality\MunicipalityImporter;
use ZipArchive;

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

    public function testConvertsXlsxWithSharedStringsAndSortsAscending(): void
    {
        $xlsxPath = $this->tempDir . '/sample.xlsx';
        $sharedStrings = [
            'Denominazione in italiano',
            'Denominazione altra lingua',
            'Denominazione Regione',
            "Denominazione dell'Unità territoriale sovracomunale \n(valida a fini statistici)",
            'Sigla automobilistica',
            'Zuglio',
            '',
            'Friuli-Venezia Giulia',
            'Udine',
            'UD',
            'Castro',
            'Puglia',
            'Lecce',
            'LE',
            'Lombardia',
            'Bergamo',
            'BG',
            "Savogna d'Isonzo",
            'Sovodnje ob Soči',
            'Gorizia',
            'GO',
        ];

        $sharedStringsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        foreach ($sharedStrings as $str) {
            $sharedStringsXml .= '<si><t>' . htmlspecialchars($str, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
        }
        $sharedStringsXml .= '</sst>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . '<row r="1">'
            . '<c r="A1" t="s"><v>0</v></c>'
            . '<c r="B1" t="s"><v>1</v></c>'
            . '<c r="C1" t="s"><v>2</v></c>'
            . '<c r="D1" t="s"><v>3</v></c>'
            . '<c r="E1" t="s"><v>4</v></c>'
            . '</row>'
            . '<row r="2">'
            . '<c r="A2" t="s"><v>5</v></c>'
            . '<c r="B2" t="s"><v>6</v></c>'
            . '<c r="C2" t="s"><v>7</v></c>'
            . '<c r="D2" t="s"><v>8</v></c>'
            . '<c r="E2" t="s"><v>9</v></c>'
            . '</row>'
            . '<row r="3">'
            . '<c r="A3" t="s"><v>10</v></c>'
            . '<c r="B3" t="s"><v>6</v></c>'
            . '<c r="C3" t="s"><v>11</v></c>'
            . '<c r="D3" t="s"><v>12</v></c>'
            . '<c r="E3" t="s"><v>13</v></c>'
            . '</row>'
            . '<row r="4">'
            . '<c r="A4" t="s"><v>10</v></c>'
            . '<c r="B4" t="s"><v>6</v></c>'
            . '<c r="C4" t="s"><v>14</v></c>'
            . '<c r="D4" t="s"><v>15</v></c>'
            . '<c r="E4" t="s"><v>16</v></c>'
            . '</row>'
            . '<row r="5">'
            . '<c r="A5" t="s"><v>17</v></c>'
            . '<c r="B5" t="s"><v>18</v></c>'
            . '<c r="C5" t="s"><v>7</v></c>'
            . '<c r="D5" t="s"><v>19</v></c>'
            . '<c r="E5" t="s"><v>20</v></c>'
            . '</row>'
            . '</sheetData></worksheet>';

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $importer = new MunicipalityImporter();
        $json = $importer->xlsxToJson($xlsxPath);
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([
            [
                'name' => 'Castro',
                'other_language_name' => '',
                'province' => 'Bergamo',
                'province_code' => 'BG',
                'region' => 'Lombardia',
            ],
            [
                'name' => 'Castro',
                'other_language_name' => '',
                'province' => 'Lecce',
                'province_code' => 'LE',
                'region' => 'Puglia',
            ],
            [
                'name' => "Savogna d'Isonzo",
                'other_language_name' => 'Sovodnje ob Soči',
                'province' => 'Gorizia',
                'province_code' => 'GO',
                'region' => 'Friuli-Venezia Giulia',
            ],
            [
                'name' => 'Zuglio',
                'other_language_name' => '',
                'province' => 'Udine',
                'province_code' => 'UD',
                'region' => 'Friuli-Venezia Giulia',
            ],
        ], $decoded);
    }

    public function testThrowsWhenXlsxFileDoesNotExist(): void
    {
        $importer = new MunicipalityImporter();

        $this->expectException(RuntimeException::class);
        $importer->xlsxToArray($this->tempDir . '/missing.xlsx');
    }

    public function testThrowsWhenWorksheetIsMissingFromArchive(): void
    {
        $xlsxPath = $this->tempDir . '/empty.xlsx';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('dummy.txt', 'hello');
        $zip->close();

        $importer = new MunicipalityImporter();

        $this->expectException(RuntimeException::class);
        $importer->xlsxToArray($xlsxPath);
    }
}
