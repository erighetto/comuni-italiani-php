# Comuni italiani

Converte la lista dei comuni https://www.istat.it/storage/codici-unita-amministrative/Elenco-comuni-italiani.xlsx
da XLSX a una collection di oggetti [Municipality](./src/Municipality.php).

## Usage
Includi la libreria con Composer:

```console
composer require erighetto/comuni-italiani-php
```

```php
use Wcs\Municipality\MunicipalityRepository;

$municipalityRepository = new MunicipalityRepository();

$municipalities = $municipalityRepository->getAll();
foreach ($municipalities as $municipality) {
    echo $municipality->getName() . ' (' . $municipality->getProvinceCode() . ') - ' . $municipality->getRegion();
}

// Ricerca case-insensitive per nome (UTF-8)
$municipality = $municipalityRepository->getSingle('Agliè');

// Gestione comuni omonimi (es. Castro, Samone, Livo, Peglio, San Teodoro)
$allCastro = $municipalityRepository->getByName('Castro');
$castroBergamo = $municipalityRepository->getSingle('Castro', 'BG');
$castroLecce = $municipalityRepository->getSingle('Castro', 'LE');
```

### Update source data
```console
php bin/minicli update
```
Oppure tramite Docker:
```console
make update
```

### Quality checks & tests
```console
composer check
```
Esegue in sequenza:
- `./vendor/bin/phpcs` (standard PSR-12)
- `./vendor/bin/phpstan analyse src tests --level=8`
- `./vendor/bin/phpunit`
