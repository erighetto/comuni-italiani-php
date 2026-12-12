<?php

declare(strict_types=1);

namespace Wcs\Municipality;

class Municipality
{
    protected readonly ?string $name;

    protected readonly ?string $otherLanguageName;

    protected readonly ?string $province;

    protected readonly ?string $provinceCode;

    protected readonly ?string $region;

    /**
     * @param array<string, mixed> $definition
     */
    public function __construct(array $definition)
    {
        $this->name = isset($definition['name']) ? (string) $definition['name'] : null;
        $this->otherLanguageName = isset($definition['other_language_name'])
            ? (string) $definition['other_language_name']
            : null;
        $this->province = isset($definition['province']) ? (string) $definition['province'] : null;
        $this->provinceCode = isset($definition['province_code']) ? (string) $definition['province_code'] : null;
        $this->region = isset($definition['region']) ? (string) $definition['region'] : null;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getOtherLanguageName(): ?string
    {
        return $this->otherLanguageName;
    }

    public function getProvince(): ?string
    {
        return $this->province;
    }

    public function getProvinceCode(): ?string
    {
        return $this->provinceCode;
    }

    public function getRegion(): ?string
    {
        return $this->region;
    }
}
