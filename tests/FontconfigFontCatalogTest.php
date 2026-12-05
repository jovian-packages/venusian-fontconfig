<?php

declare(strict_types=1);

use Jovian\Typography\Fontconfig\FontconfigFontCatalog;
use Jovian\Typography\Fontconfig\Tests\Fixtures\FontDirectory;
use Jovian\Typography\Fontconfig\Tests\Fixtures\TestFont;
use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;

/*
 * The catalog on fonts the test writes, seen through a fonts.conf of the test's own: each answer
 * is the face fontconfig picks for what the request asked.
 */

/** The fonts most tests ask of, and fontconfig aliases for the three generic families. */
function fonts(): string
{
    $variable = new TestFont('Probe Var', codepoints: [...range(0x41, 0x5A), 0x3A9]);
    $variable->weightAxis = [100, 400, 900];
    $variable->instances = ['Light' => 300, 'Regular' => 400, 'Bold' => 700];

    return FontDirectory::make([
        'sans-regular.ttf' => new TestFont('Probe Sans'),
        'sans-light.ttf' => new TestFont('Probe Sans', 'Light', 300),
        'sans-bold.ttf' => new TestFont('Probe Sans', 'Bold', 700),
        'sans-italic.ttf' => new TestFont('Probe Sans', 'Italic', 400, 'italic'),
        'sans-oblique.ttf' => new TestFont('Probe Sans', 'Oblique', 400, 'oblique'),
        'serif.ttf' => new TestFont('Probe Serif'),
        'mono.ttf' => new TestFont('Probe Mono'),
        'han.ttf' => new TestFont('Probe Han', codepoints: [0x4E2D]),
        'pair.ttc' => [new TestFont('Pair One'), new TestFont('Pair Two')],
        'odd.ttf' => new TestFont('Odd-Name: One, Two'),
        'variable, one.ttf' => $variable,
    ], [
        'sans-serif' => ['Probe Sans'],
        'serif' => ['Probe Serif'],
        'monospace' => ['Probe Mono'],
    ]);
}

it('answers the file and face index fontconfig matches, a face of a collection included', function (): void {
    $fonts = fonts();
    $catalog = new FontconfigFontCatalog();

    expect($catalog->match(new FontRequest(['Pair Two']), 16.0)->key())->toBe("{$fonts}/pair.ttc#1")
        ->and($catalog->match(new FontRequest(['Pair One']), 16.0)->key())->toBe("{$fonts}/pair.ttc#0")
        ->and($catalog->match(new FontRequest(['Probe Serif']), 16.0)->key())->toBe("{$fonts}/serif.ttf#0");
});

it('matches the first of the request\'s families that fontconfig has', function (): void {
    $fonts = fonts();

    expect((new FontconfigFontCatalog())->match(new FontRequest(['No Such Family', 'Probe Mono', 'Probe Serif']), 16.0)->path)
        ->toBe("{$fonts}/mono.ttf");
});

it('refuses a request for families it lists no face of, a generic one included, naming the families it has', function (array $families): void {
    fonts();

    expect(fn () => (new FontconfigFontCatalog())->match(new FontRequest($families), 16.0))->toThrow(
        TypographyException::class,
        'Fontconfig has no OpenType face of '.implode(', ', $families).'; the families it has are '
            .'Odd-Name: One, Two, Pair One, Pair Two, Probe Han, Probe Mono, Probe Sans, Probe Serif, Probe Var.',
    );
})->with([
    'a family it does not have' => [['No Such Family']],
    'a generic family, which fontconfig matches by alias and lists no face of' => [['sans-serif']],
    'two' => [['No Such Family', 'monospace']],
]);

it('matches the face nearest the request\'s weight, converted to fontconfig\'s scale by fontconfig', function (int $weight, string $file): void {
    $fonts = fonts();

    expect((new FontconfigFontCatalog())->match(new FontRequest(['Probe Sans'], $weight), 16.0)->path)->toBe("{$fonts}/{$file}");
})->with([
    [300, 'sans-light.ttf'],
    [400, 'sans-regular.ttf'],
    [700, 'sans-bold.ttf'],
    [900, 'sans-bold.ttf'],
]);

it('matches the face of the request\'s slant', function (FontSlant $slant, string $file): void {
    $fonts = fonts();

    expect((new FontconfigFontCatalog())->match(new FontRequest(['Probe Sans'], slant: $slant), 16.0)->path)->toBe("{$fonts}/{$file}");
})->with([
    [FontSlant::UPRIGHT, 'sans-regular.ttf'],
    [FontSlant::ITALIC, 'sans-italic.ttf'],
    [FontSlant::OBLIQUE, 'sans-oblique.ttf'],
]);

it('finds a family whose name holds the characters fontconfig\'s name syntax reads', function (): void {
    $fonts = fonts();

    expect((new FontconfigFontCatalog())->match(new FontRequest(['Odd-Name: One, Two']), 16.0)->path)->toBe("{$fonts}/odd.ttf");
});

it('answers a variable family by its face and the coordinates fontconfig sets for the request', function (int $weight, string $key): void {
    $fonts = fonts();

    expect((new FontconfigFontCatalog())->match(new FontRequest(['Probe Var'], $weight), 16.0)->key())->toBe("{$fonts}/{$key}");
})->with([
    'a named instance\'s weight' => [700, 'variable, one.ttf#0@wght=700'],
    'the default\'s weight' => [400, 'variable, one.ttf#0@wght=400'],
    'a weight between instances' => [650, 'variable, one.ttf#0@wght=650'],
    'a weight under the lightest instance' => [200, 'variable, one.ttf#0@wght=200'],
]);

it('answers a static family by its face alone, with no variations', function (): void {
    $fonts = fonts();

    expect((new FontconfigFontCatalog())->match(new FontRequest(['Probe Sans'], 700), 16.0)->key())->toBe("{$fonts}/sans-bold.ttf#0");
});

it('covers a codepoint in a variable font with the coordinates fontconfig sets for the request', function (array $families): void {
    $fonts = fonts();

    expect((new FontconfigFontCatalog())->covering(new FontRequest($families, 650), 16.0, 0x3A9)?->key())->toBe("{$fonts}/variable, one.ttf#0@wght=650");
})->with([
    'the request\'s own family' => [['Probe Var']],
    'a family the request did not name' => [['Probe Sans']],
]);

it('throws a TypographyException when fontconfig has no fonts', function (): void {
    FontDirectory::make([]);

    expect(fn () => (new FontconfigFontCatalog())->match(new FontRequest(['Probe Sans']), 16.0))
        ->toThrow(TypographyException::class, 'Fontconfig has no OpenType face of Probe Sans; the families it has are none.');
});

it('answers only faces in OpenType files, passing over a bitmap font of the family asked for', function (): void {
    $fonts = FontDirectory::make([
        'sans.ttf' => new TestFont('Probe Sans'),
        'pixel.bdf' => new TestFont('Probe Pixel', codepoints: [0x41, 0x2603]),
    ]);
    $catalog = new FontconfigFontCatalog();

    expect(fn () => $catalog->match(new FontRequest(['Probe Pixel']), 16.0))
        ->toThrow(TypographyException::class, 'Fontconfig has no OpenType face of Probe Pixel; the families it has are Probe Sans.')
        ->and($catalog->covering(new FontRequest(['Probe Pixel']), 16.0, 0x41)?->path)->toBe("{$fonts}/sans.ttf")
        ->and($catalog->covering(new FontRequest(['Probe Pixel']), 16.0, 0x2603))->toBeNull();
});

it('keeps the bitmap faces of the application\'s files and directories, subdirectories included, where the configuration rejects faces with no outlines', function (): void {
    $pixel = new TestFont('Probe Pixel', codepoints: [0x41, 0x2603]);
    $pixel->strike = 16;
    $nested = new TestFont('Probe Nested Pixel');
    $nested->strike = 8;
    $alone = new TestFont('Probe Alone Pixel');
    $alone->strike = 12;
    $shipped = FontDirectory::make(['pixel.otb' => $pixel, 'more/nested.otb' => $nested]);
    $elsewhere = FontDirectory::make(['alone.otb' => $alone]);
    FontDirectory::make(['sans.ttf' => new TestFont('Probe Sans')], rejectBitmaps: true);
    $catalog = new FontconfigFontCatalog([$shipped, "{$elsewhere}/alone.otb"]);

    expect($catalog->match(new FontRequest(['Probe Pixel']), 16.0)->key())->toBe("{$shipped}/pixel.otb#0")
        ->and($catalog->match(new FontRequest(['Probe Nested Pixel']), 16.0)->key())->toBe("{$shipped}/more/nested.otb#0")
        ->and($catalog->match(new FontRequest(['Probe Alone Pixel']), 16.0)->key())->toBe("{$elsewhere}/alone.otb#0")
        ->and($catalog->covering(new FontRequest(['Probe Sans']), 16.0, 0x2603)?->path)->toBe("{$shipped}/pixel.otb")
        ->and($catalog->describe(new FontSource("{$shipped}/pixel.otb"))->families)->toBe(['Probe Pixel']);
});

it('keeps the bitmap faces of a directory whose path holds what the rule escapes', function (): void {
    $pixel = new TestFont('Probe Pixel');
    $pixel->strike = 16;
    $shipped = FontDirectory::make(['Tom & Jerry\'s <"faces">/pixel.otb' => $pixel]);
    FontDirectory::make(['sans.ttf' => new TestFont('Probe Sans')], rejectBitmaps: true);
    $catalog = new FontconfigFontCatalog(["{$shipped}/Tom & Jerry's <\"faces\">"]);

    expect($catalog->match(new FontRequest(['Probe Pixel']), 16.0)->path)->toBe("{$shipped}/Tom & Jerry's <\"faces\">/pixel.otb");
});

it('keeps the bitmap faces of a directory whose cache fontconfig made for another directory', function (): void {
    // Fontconfig reads a directory's cache by the MD5 of its path and, with none, by the name in the directory's .uuid
    // file (FcDirCacheProcess, fccache.c:379-437 at 2.15.0), under which fontconfig 2.13.0 wrote caches. A directory
    // copied with its .uuid reads the cache made for the first, whose fonts lie in the first, when both were last
    // changed at the same time (FcCacheTimeValid).
    $pixel = new TestFont('Probe Pixel');
    $pixel->strike = 16;
    $shipped = FontDirectory::make(['first/pixel.otb' => $pixel]);
    $fonts = FontDirectory::make(['sans.ttf' => new TestFont('Probe Sans')], rejectBitmaps: true);
    $uuid = '6bb2b1b4-1d36-4f2b-9b8a-0c1d2e3f4a5b';
    touch("{$shipped}/first", 1700000000);
    new FontconfigFontCatalog(["{$shipped}/first"]);
    foreach (glob(dirname($fonts).'/cache/'.md5(FcStrCopyFilename("{$shipped}/first")).'-*') as $made) {
        copy($made, dirname($made).'/'.$uuid.substr(basename($made), 32));
    }
    mkdir("{$shipped}/copy");
    copy("{$shipped}/first/pixel.otb", "{$shipped}/copy/pixel.otb");
    file_put_contents("{$shipped}/copy/.uuid", $uuid);
    touch("{$shipped}/copy", 1700000000);
    $config = FcInitLoadConfigAndFonts();
    $cache = FcDirCacheRead("{$shipped}/copy", false, $config);
    $read = is_null($cache) ? null : FcCacheDir($cache);
    is_null($cache) || FcDirCacheUnload($cache);
    FcConfigDestroy($config);
    $catalog = new FontconfigFontCatalog(["{$shipped}/copy"]);

    expect($read)->toBe("{$shipped}/first")
        ->and($catalog->match(new FontRequest(['Probe Pixel']), 16.0)->path)->toBe("{$shipped}/copy/pixel.otb");
});

it('keeps the bitmap faces of a directory holding a file whose path is not UTF-8, adding each file alone', function (): void {
    $pixel = new TestFont('Probe Pixel');
    $pixel->strike = 16;
    $other = new TestFont('Probe Other Pixel');
    $other->strike = 16;
    $shipped = FontDirectory::make(['plain/other.otb' => $other]);
    set_error_handler(static fn (): bool => true);
    $named = file_put_contents("{$shipped}/plain/pixel-\xFF.otb", '');
    restore_error_handler();
    if ($named === false) {
        test()->markTestSkipped('This file system takes no file name that is not UTF-8.');
    }
    $pixel->write("{$shipped}/plain/pixel-\xFF.otb");
    FontDirectory::make(['sans.ttf' => new TestFont('Probe Sans')], rejectBitmaps: true);
    $catalog = new FontconfigFontCatalog(["{$shipped}/plain"]);

    $covering = array_map(
        static fn (int $skip): ?string => $catalog->covering(new FontRequest(['Probe Other Pixel']), 16.0, 0x41, $skip)?->path,
        [0, 1, 2, 3],
    );

    // Each of the three faces with 'A' once: none of the directory's is added twice.
    expect($catalog->match(new FontRequest(['Probe Pixel']), 16.0)->path)->toBe("{$shipped}/plain/pixel-\xFF.otb")
        ->and($catalog->match(new FontRequest(['Probe Other Pixel']), 16.0)->path)->toBe("{$shipped}/plain/other.otb")
        ->and(count(array_unique(array_filter($covering))))->toBe(3)
        ->and($covering[3])->toBeNull();
});

it('covers a codepoint with a bitmap face and then with the face after it, which a trimmed list drops', function (): void {
    // The setter asks each face it is handed for its sizes; it asks for the next when the first lacks the font's, so
    // the second must be reachable though it adds no character to the first.
    $pixel = new TestFont('Probe Pixel');
    $pixel->strike = 16;
    $shipped = FontDirectory::make(['pixel.otb' => $pixel]);
    $fonts = FontDirectory::make(['sans.ttf' => new TestFont('Probe Sans')], rejectBitmaps: true);
    $catalog = new FontconfigFontCatalog([$shipped]);
    $request = new FontRequest(['Probe Pixel']);

    expect($catalog->covering($request, 16.0, 0x41, 0)?->path)->toBe("{$shipped}/pixel.otb")
        ->and($catalog->covering($request, 16.0, 0x41, 1)?->path)->toBe("{$fonts}/sans.ttf")
        ->and($catalog->covering($request, 16.0, 0x41, 2))->toBeNull();
});

it('accepts only the application\'s bitmap faces, leaving the configuration\'s own rejected', function (): void {
    $pixel = new TestFont('Probe Pixel');
    $pixel->strike = 16;
    $system = new TestFont('Probe System Pixel');
    $system->strike = 16;
    $shipped = FontDirectory::make(['pixel.otb' => $pixel]);
    FontDirectory::make(['sans.ttf' => new TestFont('Probe Sans'), 'system.otb' => $system], rejectBitmaps: true);
    $catalog = new FontconfigFontCatalog([$shipped]);

    expect($catalog->match(new FontRequest(['Probe Pixel']), 16.0)->path)->toBe("{$shipped}/pixel.otb")
        ->and(fn () => $catalog->match(new FontRequest(['Probe System Pixel']), 16.0))
        ->toThrow(TypographyException::class, 'Fontconfig has no OpenType face of Probe System Pixel; the families it has are Probe Pixel, Probe Sans.');
});

it('covers a codepoint with the first face in fontconfig\'s order for the request that has it', function (array $families, int $weight, int $codepoint, string $file): void {
    $fonts = fonts();

    expect((new FontconfigFontCatalog())->covering(new FontRequest($families, $weight), 16.0, $codepoint)?->path)->toBe("{$fonts}/{$file}");
})->with([
    'the request\'s own face' => [['Probe Sans'], 700, 0x41, 'sans-bold.ttf'],
    'the request\'s family first' => [['Probe Serif'], 400, 0x41, 'serif.ttf'],
    'a face the request did not name' => [['Probe Sans'], 400, 0x4E2D, 'han.ttf'],
]);

it('covers a codepoint no face has with null', function (): void {
    fonts();

    expect((new FontconfigFontCatalog())->covering(new FontRequest(['Probe Sans']), 16.0, 0x1F600))->toBeNull();
});

it('keeps each request\'s and each codepoint\'s answer apart in one catalog', function (): void {
    $fonts = fonts();
    $catalog = new FontconfigFontCatalog();
    $sans = new FontRequest(['Probe Sans']);
    $serif = new FontRequest(['Probe Serif']);

    expect($catalog->covering($sans, 16.0, 0x41)?->path)->toBe("{$fonts}/sans-regular.ttf")
        ->and($catalog->covering($sans, 16.0, 0x4E2D)?->path)->toBe("{$fonts}/han.ttf")
        ->and($catalog->covering($sans, 16.0, 0x3A9)?->key())->toBe("{$fonts}/variable, one.ttf#0@wght=400")
        ->and($catalog->covering($serif, 16.0, 0x41)?->path)->toBe("{$fonts}/serif.ttf")
        ->and($catalog->covering($sans, 16.0, 0x41)?->path)->toBe("{$fonts}/sans-regular.ttf");
});

it('covers a codepoint with the face after $skip earlier ones that have it, over fontconfig\'s list untrimmed', function (int $codepoint, int $skip, ?string $file): void {
    $fonts = FontDirectory::make([
        'han.ttf' => new TestFont('Probe Han', codepoints: [0x4E2D]),
        'sans.ttf' => new TestFont('Probe Sans'),
        'also.ttf' => new TestFont('Probe Also', codepoints: [0x4E2D]),
    ]);

    expect((new FontconfigFontCatalog())->covering(new FontRequest(['Probe Han']), 16.0, $codepoint, $skip)?->path)
        ->toBe(is_null($file) ? null : "{$fonts}/{$file}");
})->with([
    'the first' => [0x4E2D, 0, 'han.ttf'],
    // a trimmed list drops 'Probe Also': 'Probe Han' before it already has every character it has
    'the second, which adds no character to the face before it' => [0x4E2D, 1, 'also.ttf'],
    'past the last' => [0x4E2D, 2, null],
    'the first for another codepoint' => [0x41, 0, 'sans.ttf'],
    'past the only one for it' => [0x41, 1, null],
]);

it('describes a face by the family, weight and slant its tables declare', function (string $file, int $index, array $described): void {
    $fonts = fonts();
    $request = (new FontconfigFontCatalog())->describe(new FontSource("{$fonts}/{$file}", $index));

    expect([$request->families, $request->weight, $request->slant])->toBe($described);
})->with([
    'a static face' => ['sans-bold.ttf', 0, [['Probe Sans'], 700, FontSlant::UPRIGHT]],
    'a light one' => ['sans-light.ttf', 0, [['Probe Sans'], 300, FontSlant::UPRIGHT]],
    'an italic one' => ['sans-italic.ttf', 0, [['Probe Sans'], 400, FontSlant::ITALIC]],
    'an oblique one' => ['sans-oblique.ttf', 0, [['Probe Sans'], 400, FontSlant::OBLIQUE]],
    'a face of a collection' => ['pair.ttc', 1, [['Pair Two'], 400, FontSlant::UPRIGHT]],
    'a variable font, by its face that is not variable' => ['variable, one.ttf', 0, [['Probe Var'], 400, FontSlant::UPRIGHT]],
]);

it('describes a variable font by its face that is not variable, at its default weight, not the variable face\'s range', function (): void {
    $heavy = new TestFont('Probe Heavy', weight: 600);
    $heavy->weightAxis = [100, 600, 900];
    $fonts = FontDirectory::make(['heavy.ttf' => $heavy]);
    $request = (new FontconfigFontCatalog())->describe(new FontSource("{$fonts}/heavy.ttf"));

    expect([$request->families, $request->weight])->toBe([['Probe Heavy'], 600]);
});

it('describes a face in a file fontconfig did not know, adding it first', function (): void {
    $elsewhere = FontDirectory::make(['bold.ttf' => new TestFont('Probe Elsewhere', 'Bold', 700)]);
    fonts();
    $request = (new FontconfigFontCatalog())->describe(new FontSource("{$elsewhere}/bold.ttf"));

    expect([$request->families, $request->weight])->toBe([['Probe Elsewhere'], 700]);
});

it('refuses to describe a file that is not a font, and a face the file does not have', function (): void {
    $fonts = fonts();
    file_put_contents("{$fonts}/../text.ttf", 'not a font at all');
    $catalog = new FontconfigFontCatalog();

    expect(fn () => $catalog->describe(new FontSource("{$fonts}/../text.ttf")))->toThrow(TypographyException::class, 'Fontconfig cannot read')
        ->and(fn () => $catalog->describe(new FontSource("{$fonts}/serif.ttf", 3)))->toThrow(TypographyException::class, 'Fontconfig lists no face 3 in');
});

it('answers a family written as a file a size with the file of the size asked for, whichever was added first', function (): void {
    $ten = new TestFont('Probe Cells');
    $ten->strike = 10;
    $twelve = new TestFont('Probe Cells');
    $twelve->strike = 12;
    $shipped = FontDirectory::make(['ten.otb' => $ten, 'twelve.otb' => $twelve]);
    FontDirectory::make(['sans.ttf' => new TestFont('Probe Sans')], rejectBitmaps: true);
    $request = new FontRequest(['Probe Cells']);

    foreach ([["{$shipped}/ten.otb", "{$shipped}/twelve.otb"], ["{$shipped}/twelve.otb", "{$shipped}/ten.otb"]] as $files) {
        $catalog = new FontconfigFontCatalog($files);
        expect($catalog->match($request, 12.0)->path)->toBe("{$shipped}/twelve.otb")
            ->and($catalog->match($request, 10.0)->path)->toBe("{$shipped}/ten.otb")
            ->and($catalog->covering($request, 10.0, 0x41, 0)?->path)->toBe("{$shipped}/ten.otb")
            ->and($catalog->covering($request, 10.0, 0x41, 1)?->path)->toBe("{$shipped}/twelve.otb")
            ->and($catalog->covering($request, 12.0, 0x41, 0)?->path)->toBe("{$shipped}/twelve.otb");
    }
});

it('ranks a face by its size before its weight, and a face that scales as having every size', function (): void {
    $regular = new TestFont('Probe Cells');
    $regular->strike = 10;
    $bold = new TestFont('Probe Cells', 'Bold', 700);
    $bold->strike = 12;
    $shipped = FontDirectory::make(['regular10.otb' => $regular, 'bold12.otb' => $bold]);
    $outlines = FontDirectory::make(['outlines.ttf' => new TestFont('Probe Cells')]);
    FontDirectory::make(['sans.ttf' => new TestFont('Probe Sans')], rejectBitmaps: true);
    $request = new FontRequest(['Probe Cells']);

    // The heavier face at 12 is 0 from the size and 300 from the weight; the face of the weight asked for is 2 from it.
    $catalog = new FontconfigFontCatalog([$shipped]);
    expect($catalog->match($request, 12.0)->path)->toBe("{$shipped}/bold12.otb");

    $catalog = new FontconfigFontCatalog([$shipped, $outlines]);
    expect($catalog->match($request, 11.0)->path)->toBe("{$outlines}/outlines.ttf")
        ->and($catalog->match($request, 10.0)->path)->toBe("{$shipped}/regular10.otb");
});

it('refuses a size that is not finite and above 0', function (float $size): void {
    $catalog = new FontconfigFontCatalog();
    $request = new FontRequest(['Probe Sans']);
    fonts();

    expect(fn () => $catalog->match($request, $size))->toThrow(TypographyException::class, "A font's size is a finite number above 0")
        ->and(fn () => $catalog->covering($request, $size, 0x41))->toThrow(TypographyException::class, "A font's size is a finite number above 0");
})->with([0.0, -1.0, NAN, INF, -INF]);
