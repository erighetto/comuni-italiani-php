<?php

declare(strict_types=1);

namespace Wcs\Municipality\Tests;

use PHPUnit\Framework\TestCase;
use Wcs\Municipality\Municipality;

class MunicipalityTest extends TestCase
{
    public function testConstructsWithAllFields(): void
    {
        $municipality = new Municipality([
            'name' => 'Agliè',
            'other_language_name' => '',
            'province' => 'Torino',
            'province_code' => 'TO',
            'region' => 'Piemonte',
        ]);

        $this->assertSame('Agliè', $municipality->getName());
        $this->assertSame('', $municipality->getOtherLanguageName());
        $this->assertSame('Torino', $municipality->getProvince());
        $this->assertSame('TO', $municipality->getProvinceCode());
        $this->assertSame('Piemonte', $municipality->getRegion());
    }

    public function testConstructsSafelyWithMissingKeys(): void
    {
        $municipality = new Municipality([]);

        $this->assertNull($municipality->getName());
        $this->assertNull($municipality->getOtherLanguageName());
        $this->assertNull($municipality->getProvince());
        $this->assertNull($municipality->getProvinceCode());
        $this->assertNull($municipality->getRegion());
    }
}
