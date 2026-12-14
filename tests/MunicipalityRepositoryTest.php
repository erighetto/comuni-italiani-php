<?php

declare(strict_types=1);

namespace Wcs\Municipality\Tests;

use PHPUnit\Framework\TestCase;
use Wcs\Municipality\Municipality;
use Wcs\Municipality\MunicipalityRepository;

class MunicipalityRepositoryTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/comuni_italiani_repo_test_' . uniqid('', true);
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $dataFile = $this->tempDir . '/data.json';
        if (is_file($dataFile)) {
            unlink($dataFile);
        }
        if (is_dir($this->tempDir)) {
            rmdir($this->tempDir);
        }
    }

    public function testLoadsDefaultDatasetAndFindsAccentedMunicipality(): void
    {
        $repository = new MunicipalityRepository();
        $all = $repository->getAll();

        $this->assertNotEmpty($all);
        $this->assertInstanceOf(Municipality::class, $all[0]);

        $aglie = $repository->getSingle('AGLIÈ');
        $this->assertNotNull($aglie);
        $this->assertSame('Agliè', $aglie->getName());
        $this->assertSame('TO', $aglie->getProvinceCode());
        $this->assertSame('Piemonte', $aglie->getRegion());

        $duino = $repository->getSingle('Duino Aurisina');
        $this->assertNotNull($duino);
        $this->assertSame('Devin Nabrežina', $duino->getOtherLanguageName());

        $sanFloriano = $repository->getSingle('San Floriano del Collio');
        $this->assertNotNull($sanFloriano);
        $this->assertSame('Števerjan', $sanFloriano->getOtherLanguageName());

        $savogna = $repository->getSingle("Savogna d'Isonzo");
        $this->assertNotNull($savogna);
        $this->assertSame('Sovodnje ob Soči', $savogna->getOtherLanguageName());

        $olbia = $repository->getSingle('Olbia');
        $this->assertNotNull($olbia);
        $this->assertSame('Gallura Nord-Est Sardegna', $olbia->getProvince());
        $this->assertSame('OT', $olbia->getProvinceCode());
    }

    public function testHandlesHomonymousMunicipalitiesByNameAndProvinceCode(): void
    {
        $repository = new MunicipalityRepository();

        $castroMatches = $repository->getByName('castro');
        $this->assertCount(2, $castroMatches);

        $castroBg = $repository->getSingle('Castro', 'bg');
        $this->assertNotNull($castroBg);
        $this->assertSame('BG', $castroBg->getProvinceCode());
        $this->assertSame('Lombardia', $castroBg->getRegion());

        $castroLe = $repository->getSingle('Castro', 'LE');
        $this->assertNotNull($castroLe);
        $this->assertSame('LE', $castroLe->getProvinceCode());
        $this->assertSame('Puglia', $castroLe->getRegion());

        $this->assertNull($repository->getSingle('Castro', 'MI'));
        $this->assertSame([], $repository->getByName('ComuneInesistente'));
    }

    public function testLoadsNormalizedJsonWithoutTrailingSlashInPath(): void
    {
        file_put_contents($this->tempDir . '/data.json', json_encode([
            [
                'name' => 'Forlì',
                'other_language_name' => '',
                'province' => 'Forlì-Cesena',
                'province_code' => 'FC',
                'region' => 'Emilia-Romagna',
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $repository = new MunicipalityRepository($this->tempDir);
        $all = $repository->getAll();

        $this->assertCount(1, $all);
        $found = $repository->getSingle('forlì');
        $this->assertNotNull($found);
        $this->assertSame('Forlì', $found->getName());
        $this->assertSame('Forlì-Cesena', $found->getProvince());
        $this->assertSame('FC', $found->getProvinceCode());
        $this->assertSame('Emilia-Romagna', $found->getRegion());
        $this->assertNull($repository->getSingle('NonExistent'));
    }

    public function testLoadsLegacyIstatJsonFormat(): void
    {
        file_put_contents($this->tempDir . '/data.json', json_encode([
            [
                'Denominazione in italiano' => 'Bolzano',
                'Denominazione altra lingua' => 'Bozen',
                "Denominazione dell'Unità territoriale sovracomunale \n(valida a fini statistici)" => 'Bolzano',
                'Sigla automobilistica' => 'BZ',
                'Denominazione Regione' => 'Trentino-Alto Adige/Südtirol',
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $repository = new MunicipalityRepository($this->tempDir . '/');
        $bolzano = $repository->getSingle('bolzano');

        $this->assertNotNull($bolzano);
        $this->assertSame('Bolzano', $bolzano->getName());
        $this->assertSame('Bozen', $bolzano->getOtherLanguageName());
        $this->assertSame('BZ', $bolzano->getProvinceCode());
        $this->assertSame('Trentino-Alto Adige/Südtirol', $bolzano->getRegion());
    }

    public function testReturnsEmptyArrayWhenFileIsMissing(): void
    {
        $repository = new MunicipalityRepository($this->tempDir);

        $this->assertSame([], $repository->getAll());
        $this->assertNull($repository->getSingle('Roma'));
    }

    public function testReturnsEmptyArrayWhenJsonIsCorrupted(): void
    {
        file_put_contents($this->tempDir . '/data.json', '{invalid-json');
        $repository = new MunicipalityRepository($this->tempDir);

        $this->assertSame([], $repository->getAll());
        $this->assertNull($repository->getSingle('Roma'));
    }
}
