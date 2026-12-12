# Comuni italiani

Converte la lista dei comuni https://www.istat.it/storage/codici-unita-amministrative/Elenco-comuni-italiani.csv
da CSV a una collection di oggetti [Municipality](./src/Municipality.php).

## Usage
Includi la libreria con Composer:

```php
use Wcs\Municipality\MunicipalityRepository;

$municipalityRepository = new MunicipalityRepository();

$municipalities = $municipalityRepository->getAll();
foreach ($municipalities as $municipality) {
    echo $municipality->getName();
}

// Ricerca case-insensitive per nome (UTF-8)
$municipality = $municipalityRepository->getSingle('Agliè');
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
