<?php

declare(strict_types=1);

use Jovian\Typography\Fontconfig\FontconfigCatalogDriver;
use Jovian\Typography\Fontconfig\FontconfigFontCatalog;
use Jovian\Typography\Fontconfig\Providers\VenusianFontconfigServiceProvider;
use Jovian\Typography\Fontconfig\Tests\Fixtures\FontDirectory;
use Jovian\Typography\Fontconfig\Tests\Fixtures\TestFont;
use Surface\Core\Providers\TopsideServiceProvider;
use Surface\NutsAndBolts\FontRequest;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;

/** A booted framework core with topside's providers and this package's, reading the given typography config. */
function core(array $typography): RenderedInstance
{
    $app = new RenderedInstance(sys_get_temp_dir());
    $app->registerInstance('config', new Repository([
        'app' => ['name' => 'venusian-fontconfig-tests'],
        'main' => ['title' => 'Fontconfig Tests'],
        'typography' => $typography,
    ]));
    $app->register(TopsideServiceProvider::class);
    $app->register(VenusianFontconfigServiceProvider::class);
    $app->boot();

    return $app;
}

it('registers \'fontconfig\' on the font catalogs manager, handing out one fontconfig catalog', function (): void {
    $fonts = FontDirectory::make(['mono.ttf' => new TestFont('Probe Mono')]);
    $driver = core(['catalog' => 'fontconfig'])->make('typography.catalogs')->driver();

    expect($driver)->toBeInstanceOf(FontconfigCatalogDriver::class)
        ->and($driver->driver())->toBe('fontconfig')
        ->and($driver->catalog())->toBeInstanceOf(FontconfigFontCatalog::class)
        ->and($driver->catalog())->toBe($driver->catalog())
        ->and($driver->catalog()->match(new FontRequest(['Probe Mono']), 16.0)->path)->toBe("{$fonts}/mono.ttf");
});

it('adds the files and directories of typography.files to its catalog', function (): void {
    $shipped = FontDirectory::make(['shipped.ttf' => new TestFont('Probe Shipped'), 'more.ttf' => new TestFont('Probe More')]);
    $alone = FontDirectory::make(['alone.ttf' => new TestFont('Probe Alone')]);
    FontDirectory::make(['mono.ttf' => new TestFont('Probe Mono')]);   // the fonts.conf in force: neither directory above is in it
    $catalog = core(['catalog' => 'fontconfig', 'files' => [$shipped, "{$alone}/alone.ttf"]])->make('typography.catalogs')->driver()->catalog();

    expect($catalog->match(new FontRequest(['Probe Shipped']), 16.0)->path)->toBe("{$shipped}/shipped.ttf")
        ->and($catalog->match(new FontRequest(['Probe More']), 16.0)->path)->toBe("{$shipped}/more.ttf")
        ->and($catalog->match(new FontRequest(['Probe Alone']), 16.0)->path)->toBe("{$alone}/alone.ttf");
});

it('refuses with a TypographyException where ext-fontconfig is not loaded', function (): void {
    // A PHP with no ini loads no extensions: the driver is made there.
    $script = 'require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';'
        .'try { new Jovian\Typography\Fontconfig\FontconfigCatalogDriver(); echo "made"; }'
        .' catch (Surface\Contracts\Typography\TypographyException $e) { echo "refused: ", $e->getMessage(); }';
    $process = proc_open([PHP_BINARY, '-n', '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
    proc_close($process);

    expect($output)->toBe("refused: The 'fontconfig' font catalog needs ext-fontconfig with FcWeightFromOpenTypeDouble, which this PHP has not loaded.");
});
