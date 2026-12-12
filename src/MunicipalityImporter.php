<?php

declare(strict_types=1);

namespace Wcs\Municipality;

use JsonException;
use RuntimeException;

class MunicipalityImporter
{
    public const DEFAULT_SOURCE_URL = 'https://www.istat.it/storage/codici-unita-amministrative/Elenco-comuni-italiani.csv';

    private const KEY_NAME = 'Denominazione in italiano';
    private const KEY_OTHER_LANGUAGE_NAME = 'Denominazione altra lingua';
    private const KEY_PROVINCE = "Denominazione dell'Unità territoriale sovracomunale (valida a fini statistici)";
    private const KEY_PROVINCE_CODE = 'Sigla automobilistica';
    private const KEY_REGION = 'Denominazione Regione';

    public function downloadCsv(string $sourceUrl = self::DEFAULT_SOURCE_URL): string
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => 30,
                'user_agent' => 'wcs-municipality-importer/1.0',
            ],
        ]);

        $data = @file_get_contents($sourceUrl, false, $context);
        if ($data === false || $data === '') {
            throw new RuntimeException(sprintf('Unable to download CSV from "%s".', $sourceUrl));
        }

        return $this->normalizeEncoding($data);
    }

    public function normalizeEncoding(string $data): string
    {
        if (!mb_check_encoding($data, 'UTF-8')) {
            $data = mb_convert_encoding($data, 'UTF-8', 'Windows-1252');
        }

        return $this->stripUtf8Bom($data);
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    public function csvToArray(string $csvPath): array
    {
        if (!is_file($csvPath) || !is_readable($csvPath)) {
            throw new RuntimeException(sprintf('CSV file "%s" does not exist or is not readable.', $csvPath));
        }

        $fp = fopen($csvPath, 'rb');
        if ($fp === false) {
            throw new RuntimeException(sprintf('Unable to open CSV file "%s".', $csvPath));
        }

        try {
            $rawHeaders = fgetcsv($fp, 0, ';', '"', '');
            if ($rawHeaders === false) {
                throw new RuntimeException(sprintf('CSV file "%s" is empty or has no header.', $csvPath));
            }

            $headers = $this->normalizeHeaders($rawHeaders);
            $headerCount = count($headers);
            $records = [];

            while (($row = fgetcsv($fp, 0, ';', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }

                if (count($row) !== $headerCount) {
                    throw new RuntimeException(
                        sprintf('CSV row column count (%d) does not match header count (%d).', count($row), $headerCount)
                    );
                }

                /** @var array<string, string|null> $combined */
                $combined = array_combine($headers, $row);
                $records[] = [
                    'name' => $combined[self::KEY_NAME] ?? null,
                    'other_language_name' => $combined[self::KEY_OTHER_LANGUAGE_NAME] ?? null,
                    'province' => $combined[self::KEY_PROVINCE] ?? null,
                    'province_code' => $combined[self::KEY_PROVINCE_CODE] ?? null,
                    'region' => $combined[self::KEY_REGION] ?? null,
                ];
            }

            return $records;
        } finally {
            fclose($fp);
        }
    }

    /**
     * @throws JsonException
     */
    public function csvToJson(string $csvPath): string
    {
        return json_encode(
            $this->csvToArray($csvPath),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * @param array<int, string|null> $rawHeaders
     * @return array<int, string>
     */
    private function normalizeHeaders(array $rawHeaders): array
    {
        $headers = [];
        foreach ($rawHeaders as $index => $header) {
            $clean = trim(str_replace(["\r", "\n"], '', (string) $header));
            if ($index === 0) {
                $clean = $this->stripUtf8Bom($clean);
            }
            $headers[] = $clean;
        }

        return $headers;
    }

    private function stripUtf8Bom(string $content): string
    {
        return str_starts_with($content, "\xEF\xBB\xBF")
            ? substr($content, 3)
            : $content;
    }
}
