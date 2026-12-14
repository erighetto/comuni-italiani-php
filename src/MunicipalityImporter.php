<?php

declare(strict_types=1);

namespace Wcs\Municipality;

use JsonException;
use RuntimeException;
use XMLReader;
use ZipArchive;

class MunicipalityImporter
{
    public const DEFAULT_SOURCE_URL = 'https://www.istat.it/storage/codici-unita-amministrative/Elenco-comuni-italiani.xlsx';

    private const KEY_NAME = 'Denominazione in italiano';
    private const KEY_OTHER_LANGUAGE_NAME = 'Denominazione altra lingua';
    private const KEY_PROVINCE = "Denominazione dell'Unità territoriale sovracomunale (valida a fini statistici)";
    private const KEY_PROVINCE_CODE = 'Sigla automobilistica';
    private const KEY_REGION = 'Denominazione Regione';

    public function downloadXlsx(string $sourceUrl = self::DEFAULT_SOURCE_URL): string
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => 30,
                'user_agent' => 'wcs-municipality-importer/1.0',
            ],
        ]);

        $data = @file_get_contents($sourceUrl, false, $context);
        if ($data === false || $data === '') {
            throw new RuntimeException(sprintf('Unable to download XLSX from "%s".', $sourceUrl));
        }

        return $data;
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    public function xlsxToArray(string $xlsxPath): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension (ZipArchive) is required to read XLSX files.');
        }

        if (!is_file($xlsxPath) || !is_readable($xlsxPath)) {
            throw new RuntimeException(sprintf('XLSX file "%s" does not exist or is not readable.', $xlsxPath));
        }

        $zip = new ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            throw new RuntimeException(sprintf('Unable to open XLSX archive "%s".', $xlsxPath));
        }

        try {
            $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');

            if ($sheetXml === false) {
                throw new RuntimeException(sprintf('Worksheet "xl/worksheets/sheet1.xml" not found in "%s".', $xlsxPath));
            }

            $sharedStrings = $sharedStringsXml !== false
                ? $this->parseSharedStrings($sharedStringsXml)
                : [];

            return $this->parseWorksheet($sheetXml, $sharedStrings);
        } finally {
            $zip->close();
        }
    }

    /**
     * @throws JsonException
     */
    public function xlsxToJson(string $xlsxPath): string
    {
        return json_encode(
            $this->xlsxToArray($xlsxPath),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * @return array<int, string>
     */
    private function parseSharedStrings(string $xml): array
    {
        $reader = new XMLReader();
        if (!$reader->XML($xml)) {
            throw new RuntimeException('Unable to parse XLSX sharedStrings.xml.');
        }

        $strings = [];
        $inSi = false;
        $inT = false;
        $current = '';

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->name === 'si') {
                    $inSi = true;
                    $current = '';
                } elseif ($inSi && $reader->name === 't') {
                    $inT = !$reader->isEmptyElement;
                }
            } elseif (
                $inSi
                && $inT
                && ($reader->nodeType === XMLReader::TEXT
                    || $reader->nodeType === XMLReader::CDATA
                    || $reader->nodeType === XMLReader::SIGNIFICANT_WHITESPACE)
            ) {
                $current .= $reader->value;
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->name === 't') {
                    $inT = false;
                } elseif ($reader->name === 'si') {
                    $strings[] = $current;
                    $inSi = false;
                }
            }
        }

        $reader->close();

        return $strings;
    }

    /**
     * @param array<int, string> $sharedStrings
     * @return array<int, array<string, string|null>>
     */
    private function parseWorksheet(string $xml, array $sharedStrings): array
    {
        $reader = new XMLReader();
        if (!$reader->XML($xml)) {
            throw new RuntimeException('Unable to parse XLSX worksheet XML.');
        }

        /** @var array<string, string>|null $columnMap */
        $columnMap = null;
        $records = [];

        /** @var array<string, string> $currentRow */
        $currentRow = [];
        $currentCol = '';
        $currentType = '';
        $inV = false;
        $inIsT = false;
        $cellValue = '';

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->name === 'row') {
                    $currentRow = [];
                } elseif ($reader->name === 'c') {
                    $ref = (string) $reader->getAttribute('r');
                    $currentCol = $this->extractColumnLetters($ref);
                    $currentType = (string) $reader->getAttribute('t');
                    $cellValue = '';
                } elseif ($reader->name === 'v') {
                    $inV = !$reader->isEmptyElement;
                    $cellValue = '';
                } elseif ($currentType === 'inlineStr' && $reader->name === 't') {
                    $inIsT = !$reader->isEmptyElement;
                }
            } elseif (
                ($inV || $inIsT)
                && ($reader->nodeType === XMLReader::TEXT
                    || $reader->nodeType === XMLReader::CDATA
                    || $reader->nodeType === XMLReader::SIGNIFICANT_WHITESPACE)
            ) {
                $cellValue .= $reader->value;
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->name === 'v') {
                    $inV = false;
                } elseif ($reader->name === 't') {
                    $inIsT = false;
                } elseif ($reader->name === 'c' && $currentCol !== '') {
                    if ($currentType === 's' && $cellValue !== '') {
                        $currentRow[$currentCol] = $sharedStrings[(int) $cellValue] ?? '';
                    } else {
                        $currentRow[$currentCol] = $cellValue;
                    }
                    $currentCol = '';
                    $currentType = '';
                } elseif ($reader->name === 'row' && $currentRow !== []) {
                    if ($columnMap === null) {
                        $columnMap = $this->buildHeaderMap($currentRow);
                    } else {
                        $record = $this->mapRowToRecord($currentRow, $columnMap);
                        if (($record['name'] ?? '') !== '') {
                            $records[] = $record;
                        }
                    }
                }
            }
        }

        $reader->close();

        if ($columnMap === null) {
            throw new RuntimeException('XLSX worksheet has no header row.');
        }

        usort(
            $records,
            static function (array $a, array $b): int {
                $nameCmp = mb_strtolower((string) $a['name'], 'UTF-8')
                    <=> mb_strtolower((string) $b['name'], 'UTF-8');

                if ($nameCmp !== 0) {
                    return $nameCmp;
                }

                return (string) ($a['province_code'] ?? '') <=> (string) ($b['province_code'] ?? '');
            }
        );

        return $records;
    }

    /**
     * @param array<string, string> $headerRow
     * @return array<string, string>
     */
    private function buildHeaderMap(array $headerRow): array
    {
        $map = [];
        foreach ($headerRow as $col => $header) {
            $clean = trim(str_replace(["\r", "\n"], '', $header));
            if ($clean !== '') {
                $map[$clean] = $col;
            }
        }

        return $map;
    }

    /**
     * @param array<string, string> $row
     * @param array<string, string> $columnMap
     * @return array<string, string|null>
     */
    private function mapRowToRecord(array $row, array $columnMap): array
    {
        $get = static function (string $headerName) use ($row, $columnMap): ?string {
            if (!isset($columnMap[$headerName])) {
                return null;
            }

            return $row[$columnMap[$headerName]] ?? '';
        };

        return [
            'name' => $get(self::KEY_NAME),
            'other_language_name' => $get(self::KEY_OTHER_LANGUAGE_NAME),
            'province' => $get(self::KEY_PROVINCE),
            'province_code' => $get(self::KEY_PROVINCE_CODE),
            'region' => $get(self::KEY_REGION),
        ];
    }

    private function extractColumnLetters(string $cellRef): string
    {
        return preg_replace('/[^A-Z]/', '', strtoupper($cellRef)) ?? '';
    }
}
