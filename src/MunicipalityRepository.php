<?php

declare(strict_types=1);

namespace Wcs\Municipality;

use JsonException;

class MunicipalityRepository
{
    private const LEGACY_KEY_PROVINCE = "Denominazione dell'Unità territoriale sovracomunale (valida a fini statistici)";

    /**
     * @var Municipality[]|null
     */
    private ?array $definitions = null;

    /**
     * @var array<string, Municipality[]>
     */
    private array $indexByName = [];

    private string $definitionPath;

    public function __construct(?string $definitionPath = null)
    {
        $basePath = ($definitionPath !== null && $definitionPath !== '')
            ? $definitionPath
            : __DIR__ . '/..';

        $this->definitionPath = rtrim($basePath, "/\\") . DIRECTORY_SEPARATOR;
    }

    /**
     * @return array<mixed>
     */
    protected function loadDefinitions(): array
    {
        $filename = $this->definitionPath . 'data.json';

        if (!is_file($filename) || !is_readable($filename)) {
            return [];
        }

        $rawDefinition = file_get_contents($filename);
        if ($rawDefinition === false || $rawDefinition === '') {
            return [];
        }

        try {
            $decoded = json_decode($rawDefinition, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return Municipality[]
     */
    public function getAll(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $this->definitions = [];
        $this->indexByName = [];

        foreach ($this->loadDefinitions() as $definition) {
            if (!is_array($definition)) {
                continue;
            }

            $municipality = $this->createMunicipalityFromDefinitions(
                $this->normalizeDefinitionKeys($definition)
            );

            $this->definitions[] = $municipality;

            $name = $municipality->getName();
            if ($name !== null && $name !== '') {
                $this->indexByName[mb_strtolower($name, 'UTF-8')][] = $municipality;
            }
        }

        return $this->definitions;
    }

    /**
     * @return Municipality[]
     */
    public function getByName(string $name): array
    {
        $this->getAll();

        return $this->indexByName[mb_strtolower($name, 'UTF-8')] ?? [];
    }

    public function getSingle(string $name, ?string $provinceCode = null): ?Municipality
    {
        $matches = $this->getByName($name);
        if ($matches === []) {
            return null;
        }

        if ($provinceCode === null || $provinceCode === '') {
            return $matches[0];
        }

        $targetProvinceCode = mb_strtolower($provinceCode, 'UTF-8');
        foreach ($matches as $municipality) {
            $code = $municipality->getProvinceCode();
            if ($code !== null && mb_strtolower($code, 'UTF-8') === $targetProvinceCode) {
                return $municipality;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $definition
     */
    protected function createMunicipalityFromDefinitions(array $definition): Municipality
    {
        if (array_key_exists('name', $definition)) {
            return new Municipality($definition);
        }

        return new Municipality([
            'name' => $definition['Denominazione in italiano'] ?? null,
            'other_language_name' => $definition['Denominazione altra lingua'] ?? null,
            'province' => $definition[self::LEGACY_KEY_PROVINCE] ?? null,
            'province_code' => $definition['Sigla automobilistica'] ?? null,
            'region' => $definition['Denominazione Regione'] ?? null,
        ]);
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private function normalizeDefinitionKeys(array $definition): array
    {
        $normalized = [];
        foreach ($definition as $key => $value) {
            $cleanKey = str_replace(["\r", "\n"], '', (string) $key);
            $normalized[$cleanKey] = $value;
        }

        return $normalized;
    }
}
