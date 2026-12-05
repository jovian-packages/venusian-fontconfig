<?php

namespace Jovian\Typography\Fontconfig;

use FcCharSet;
use FcConfig;
use FcFontSet;
use FcObjectSet;
use FcPattern;
use Surface\Contracts\Typography\FontCatalog;
use Surface\Contracts\Typography\FontSlant;
use Surface\Contracts\Typography\TypographyException;
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;

/**
 * Topside's font catalog answered by fontconfig, through ext-fontconfig. Fontconfig does the
 * matching by its own rules and the configuration it loads (FONTCONFIG_FILE, or the system's
 * fonts.conf): its font directories, its aliases for generic families, its substitutions.
 *
 * The files and directories an application ships are added to fontconfig's own (FcConfigAppFontAddFile,
 * FcConfigAppFontAddDir), a directory's after a rule that accepts every face in it, so a configuration that rejects
 * faces with no outlines keeps the application's bitmap faces. Only OpenType files are answered: fontconfig's FC_FONT_WRAPPER 'SFNT'.
 *
 * A request becomes a fontconfig pattern: its families in order, its weight converted to
 * fontconfig's scale by fontconfig (FcWeightFromOpenTypeDouble), its slant, and the font's size as
 * FC_PIXEL_SIZE, which fontconfig ranks right after the family: a bitmap family's sizes are files, one
 * a size, and fontconfig keeps each strike's pixel size of a face that does not scale. match() is
 * fontconfig's FcFontMatch, once FcFontList lists a face of one of the families: FcFontMatch answers a
 * face for any request. covering() walks fontconfig's sorted list (FcFontSort) untrimmed and takes the
 * face after $skip earlier ones whose charset has the codepoint. describe() lists the one face of the
 * source's file and index that is not variable, with its family, weight and slant.
 *
 * The face found is then asked again, pinned to its file, with variable=true. In a variable font
 * fontconfig answers the variable face and the coordinates it sets for the request
 * (FC_FONT_VARIATIONS, e.g. "wght=650,wdth=100,opsz=12"), which become the source's variations: a
 * named instance or the font's default face is never answered as it stands. In a static font the
 * file pins the same face, which has no variations.
 */
final class FontconfigFontCatalog implements FontCatalog
{
    private FcConfig $config;

    /** @var array<string, FontSource> request key|size => matched source */
    private array $matched = [];

    /** @var array<string, array{FcFontSet, list<FcPattern>, FcCharSet|null}> request key|size => sorted set, its fonts, its coverage */
    private array $sorted = [];

    /** @var array<string, FontSource|null> request key|size|codepoint|skip => covering source */
    private array $covering = [];

    /** @var array<string, bool> family => whether fontconfig lists an OpenType face of it */
    private array $families = [];

    /**
     * What the request asked again in a file answers: request key|size|file => the variable face and
     * its coordinates, or null for a static file. Many codepoints fall back on one file.
     *
     * @var array<string, FontSource|null>
     */
    private array $variable = [];

    /**
     * Loads fontconfig's configuration and its fonts, and adds the application's, a directory's after a rule that
     * accepts every face in it.
     *
     * @param list<string> $files font files and directories the application ships: typography.files
     *
     * @throws TypographyException When ext-fontconfig is not loaded, lacks the calls this catalog
     *                             makes, fontconfig cannot load its configuration, cannot add a
     *                             file or directory, or cannot read the rule that accepts a
     *                             directory's faces.
     */
    public function __construct(array $files = [])
    {
        self::require();
        $config = FcInitLoadConfigAndFonts();
        if (is_null($config)) {
            throw new TypographyException('Fontconfig could not load its configuration (FcInitLoadConfigAndFonts failed).');
        }
        $this->config = $config;
        foreach ($files as $file) {
            $added = is_dir($file) ? $this->addDirectory($file) : FcConfigAppFontAddFile($config, $file);
            if (! $added) {
                throw new TypographyException("Fontconfig cannot add {$file} to its fonts.");
            }
        }
    }

    public function __destruct()
    {
        foreach ($this->sorted as [$set, , $coverage]) {
            FcFontSetDestroy($set);
            if (! is_null($coverage)) {
                FcCharSetDestroy($coverage);
            }
        }
        FcConfigDestroy($this->config);
    }

    /**
     * @throws TypographyException When ext-fontconfig is not loaded, or is one without
     *                             FcWeightFromOpenTypeDouble.
     */
    public static function require(): void
    {
        if (! extension_loaded('fontconfig') || ! function_exists('FcWeightFromOpenTypeDouble')) {
            throw new TypographyException("The 'fontconfig' font catalog needs ext-fontconfig with FcWeightFromOpenTypeDouble, which this PHP has not loaded.");
        }
    }

    public function match(FontRequest $request, float $size): FontSource
    {
        self::checkSize($size);
        $key = $request->key().'|'.$size;
        if (isset($this->matched[$key])) {
            return $this->matched[$key];
        }
        if (array_filter($request->families, $this->has(...)) === []) {
            $listed = $this->listedFamilies();
            throw new TypographyException(sprintf('Fontconfig has no OpenType face of %s; the families it has are %s.',
                implode(', ', $request->families), $listed === [] ? 'none' : implode(', ', $listed)));
        }
        $font = $this->matchPattern($this->pattern($request, $size));
        if (is_null($font)) {
            throw new TypographyException("Fontconfig has no font to match {$key}: its configuration found no fonts.");
        }
        if (! self::openType($font)) {
            FcPatternDestroy($font);
            throw new TypographyException("Fontconfig has no OpenType font to match {$key}: the fonts its configuration found are of other kinds.");
        }
        try {
            return $this->matched[$key] = $this->instance($request, $size, $font);
        } finally {
            FcPatternDestroy($font);
        }
    }

    public function covering(FontRequest $request, float $size, int $codepoint, int $skip = 0): ?FontSource
    {
        self::checkSize($size);
        $key = $request->key().'|'.$size.'|'.$codepoint.'|'.$skip;
        if (array_key_exists($key, $this->covering)) {
            return $this->covering[$key];
        }
        [, $fonts, $coverage] = $this->sorted($request, $size);
        if (is_null($coverage) || ! FcCharSetHasChar($coverage, $codepoint)) {
            return $this->covering[$key] = null;
        }
        $passed = 0;
        foreach ($fonts as $font) {
            if (self::openType($font) && FcPatternGetCharSet($font, FC_CHARSET, 0, $charset) === FcResultMatch && FcCharSetHasChar($charset, $codepoint)) {
                if ($passed === $skip) {
                    return $this->covering[$key] = $this->instance($request, $size, $font);
                }
                $passed++;
            }
        }

        return $this->covering[$key] = null;
    }

    /**
     * The family, weight and slant of the source's face as fontconfig reads its tables: the file
     * added to fontconfig's fonts, then the one face listed whose file and index are the source's
     * and that is not variable. A variable font also lists a variable face at the same index, which
     * carries no single weight. The weight is converted back by FcWeightToOpenTypeDouble.
     *
     * @throws TypographyException When fontconfig cannot read the file, or lists no such face.
     */
    public function describe(FontSource $source): FontRequest
    {
        if (! FcConfigAppFontAddFile($this->config, $source->path)) {
            throw new TypographyException("Fontconfig cannot read {$source->key()}.");
        }
        $set = $this->list(':file='.self::escaped($source->path).":index={$source->index}:variable=false", [FC_FAMILY, FC_WEIGHT, FC_SLANT]);
        try {
            $face = $set->fonts[0] ?? null;
            if (is_null($face) || FcPatternGetString($face, FC_FAMILY, 0, $family) !== FcResultMatch) {
                throw new TypographyException("Fontconfig lists no face {$source->index} in {$source->path}.");
            }
            $weight = FcPatternGetDouble($face, FC_WEIGHT, 0, $fcWeight) === FcResultMatch
                ? (int) round(FcWeightToOpenTypeDouble($fcWeight))
                : 400;
            $slant = FcPatternGetInteger($face, FC_SLANT, 0, $fcSlant) === FcResultMatch ? $fcSlant : FC_SLANT_ROMAN;

            return new FontRequest([$family], $weight, match ($slant) {
                FC_SLANT_ITALIC => FontSlant::ITALIC,
                FC_SLANT_OBLIQUE => FontSlant::OBLIQUE,
                default => FontSlant::UPRIGHT,
            });
        } finally {
            FcFontSetDestroy($set);
        }
    }

    /**
     * Adds a directory's faces so that no rule of the configuration drops one: a system's configuration may reject
     * every face that has no outlines and does not scale, as Homebrew's conf.d/70-no-bitmaps-except-emoji.conf does.
     *
     * A directory added for the application is read through FcConfigAddCache, which drops a face that a <rejectfont>
     * pattern matches unless an <acceptfont> pattern matches it first (FcConfigAcceptFont, fccfg.c:2924-2932 at 2.18.0
     * and :2978-2986 at 2.15.0). An accepted <glob> outweighs only a rejected glob (FcConfigAcceptFilename,
     * fccfg.c:2887-2894), so the rule is made of patterns. A pattern's string matches a face's only when the two are
     * equal, case and blanks aside (FcListValueListMatchAny, fclist.c:124 at 2.18.0 and :133 at 2.15.0), so the rule
     * names each face's file, and the directory is then added whole. A face is accepted or not before FcConfigAddCache
     * moves it into the directory it is added for (fccfg.c:448-459 at 2.15.0), so the rule names its file as its cache
     * holds it, which for a cache made for another directory lies there. A file added alone needs no rule:
     * FcConfigAppFontAddFile reads it with no <selectfont> rule (FcFileScanFontConfig, fcdir.c:133 at 2.18.0 and :117
     * at 2.15.0). A rule is XML, which fontconfig reads as UTF-8, so a directory holding a file whose path is not UTF-8
     * has each of its files added alone instead, which adds none of them twice.
     *
     * @throws TypographyException When fontconfig cannot read the rule.
     */
    private function addDirectory(string $directory): bool
    {
        $files = $this->filesIn($directory);
        if (array_filter($files, static fn (array $file): bool => preg_match('//u', $file[0]) !== 1) !== []) {
            foreach (array_unique(array_column($files, 1)) as $file) {
                if (! FcConfigAppFontAddFile($this->config, $file)) {
                    return false;
                }
            }

            return true;
        }
        if ($files !== []) {
            $patterns = '';
            foreach (array_unique(array_column($files, 0)) as $file) {
                $patterns .= '<pattern><patelt name="file"><string>'.htmlspecialchars($file, ENT_XML1 | ENT_QUOTES).'</string></patelt></pattern>';
            }
            if (! FcConfigParseAndLoadFromMemory($this->config, "<fontconfig><selectfont><acceptfont>{$patterns}</acceptfont></selectfont></fontconfig>", true)) {
                throw new TypographyException("Fontconfig could not read the rule that accepts the faces in {$directory}.");
            }
        }

        return FcConfigAppFontAddDir($this->config, $directory);
    }

    /**
     * Each face's file in the directory and its subdirectories, as its cache holds it and where it lies: the FC_FILE of
     * each face in their caches, read with FcDirCacheRead as FcConfigAddDirList reads them, from the directory as
     * FcStrCopyFilename writes it, which is how FcConfigAppFontAddDir adds it. A cache made for another directory holds
     * its fonts and subdirectories there, and they lie in this one, as FcConfigAddCache moves them.
     *
     * @return list<array{string, string}>
     */
    private function filesIn(string $directory): array
    {
        $files = [];
        $directories = [FcStrCopyFilename($directory) ?? $directory];
        while ($directories !== []) {
            $at = array_pop($directories);
            $cache = FcDirCacheRead($at, false, $this->config);
            if (is_null($cache)) {
                continue;
            }
            $moved = FcCacheDir($cache) !== $at;
            $set = FcCacheCopySet($cache);
            foreach ($set?->fonts ?? [] as $font) {
                if (FcPatternGetString($font, FC_FILE, 0, $file) === FcResultMatch) {
                    $files[] = [$file, $moved ? $at.'/'.basename($file) : $file];
                }
            }
            if (! is_null($set)) {
                FcFontSetDestroy($set);
            }
            for ($i = 0, $count = FcCacheNumSubdir($cache); $i < $count; $i++) {
                $subdirectory = FcCacheSubdir($cache, $i);
                if (! is_null($subdirectory)) {
                    $directories[] = $moved ? $at.'/'.basename($subdirectory) : $subdirectory;
                }
            }
            FcDirCacheUnload($cache);
        }

        return $files;
    }

    /**
     * Fontconfig's sorted list for the request, untrimmed, so a face whose characters an earlier
     * face already has stays in it; and the coverage of the whole list. Kept until the catalog
     * goes.
     *
     * @return array{FcFontSet, list<FcPattern>, FcCharSet|null}
     */
    private function sorted(FontRequest $request, float $size): array
    {
        $key = $request->key().'|'.$size;
        if (isset($this->sorted[$key])) {
            return $this->sorted[$key];
        }
        $pattern = $this->pattern($request, $size);
        $set = FcFontSort($this->config, $pattern, false, $coverage, $result);
        FcPatternDestroy($pattern);
        if (is_null($set)) {
            if (! is_null($coverage)) {
                FcCharSetDestroy($coverage);
            }
            throw new TypographyException("Fontconfig could not sort its fonts for {$key}.");
        }

        return $this->sorted[$key] = [$set, $set->fonts, $coverage];
    }

    /**
     * The face fontconfig found for the request, as a source: the request asked again in the
     * face's file with variable=true, so that a variable font answers its variable face and
     * fontconfig's coordinates for the request. FC_FILE outranks every other property in
     * fontconfig's matching, and it compares the path exactly, so the answer is in that file. A
     * static font answers the face found.
     *
     * @throws TypographyException When the face found is a named instance and fontconfig answers
     *                             no variable face in its file.
     */
    private function instance(FontRequest $request, float $size, FcPattern $font): FontSource
    {
        $file = self::file($font);
        $key = $request->key().'|'.$size.'|'.$file;
        if (! array_key_exists($key, $this->variable)) {
            $this->variable[$key] = null;
            $variable = $this->matchPattern($this->pattern($request, $size, ':file='.self::escaped($file).':variable=true'));
            if (! is_null($variable)) {
                try {
                    if (FcPatternGetString($variable, FC_FONT_VARIATIONS, 0, $variations) === FcResultMatch) {
                        $this->variable[$key] = new FontSource($file, self::index($variable), self::coordinates($variations));
                    }
                } finally {
                    FcPatternDestroy($variable);
                }
            }
        }
        if (! is_null($this->variable[$key])) {
            return $this->variable[$key];
        }
        $index = self::index($font);
        if ($index > 0xFFFF) {
            throw new TypographyException("Fontconfig found a named instance in {$file} (index {$index}) but no variable face to give its coordinates.");
        }

        return new FontSource($file, $index);
    }

    /** Whether fontconfig lists an OpenType face of the family, compared as fontconfig compares names. */
    private function has(string $family): bool
    {
        if (! array_key_exists($family, $this->families)) {
            $set = $this->list(self::escaped($family).':fontwrapper=SFNT', [FC_FAMILY]);
            $this->families[$family] = $set->nfont > 0;
            FcFontSetDestroy($set);
        }

        return $this->families[$family];
    }

    /**
     * The first family name of each OpenType face fontconfig lists, sorted, once each.
     *
     * @return list<string>
     */
    private function listedFamilies(): array
    {
        $set = $this->list(':fontwrapper=SFNT', [FC_FAMILY]);
        $families = [];
        foreach ($set->fonts as $font) {
            if (FcPatternGetString($font, FC_FAMILY, 0, $family) === FcResultMatch) {
                $families[$family] = true;
            }
        }
        FcFontSetDestroy($set);
        $families = array_keys($families);
        sort($families, SORT_STRING);

        return $families;
    }

    /**
     * FcFontList of the pattern, in fontconfig's name syntax, with no substitution: each face
     * whose values equal the pattern's, with the objects asked for. The caller destroys the set.
     *
     * @param list<string> $objects
     *
     * @throws TypographyException When fontconfig cannot read the pattern or list.
     */
    private function list(string $name, array $objects): FcFontSet
    {
        $pattern = FcNameParse($name);
        if (is_null($pattern)) {
            throw new TypographyException("Fontconfig could not read '{$name}' as a pattern.");
        }
        $set = null;
        $wanted = FcObjectSetCreate();
        try {
            if ($wanted instanceof FcObjectSet) {
                foreach ($objects as $object) {
                    FcObjectSetAdd($wanted, $object);
                }
                $set = FcFontList($this->config, $pattern, $wanted);
            }
        } finally {
            FcPatternDestroy($pattern);
            if ($wanted instanceof FcObjectSet) {
                FcObjectSetDestroy($wanted);
            }
        }

        return $set ?? throw new TypographyException("Fontconfig could not list its fonts for '{$name}'.");
    }

    /** FcFontMatch on the pattern, which it then destroys. Null when fontconfig has no font. */
    private function matchPattern(FcPattern $pattern): ?FcPattern
    {
        $font = FcFontMatch($this->config, $pattern, $result);
        FcPatternDestroy($pattern);

        return $font;
    }

    /**
     * The request as a substituted fontconfig pattern: families, weight and slant, then any more
     * properties (in fontconfig's name syntax), the size as FC_PIXEL_SIZE (FcPatternAddDouble), the
     * configuration's substitutions and fontconfig's defaults.
     */
    private function pattern(FontRequest $request, float $size, string $more = ''): FcPattern
    {
        $families = implode(',', array_map(self::escaped(...), $request->families));
        $weight = FcWeightFromOpenTypeDouble((float) $request->weight);
        $slant = match ($request->slant) {
            FontSlant::UPRIGHT => FC_SLANT_ROMAN,
            FontSlant::ITALIC => FC_SLANT_ITALIC,
            FontSlant::OBLIQUE => FC_SLANT_OBLIQUE,
        };
        $pattern = FcNameParse("{$families}:weight={$weight}:slant={$slant}:fontwrapper=SFNT{$more}");
        if (is_null($pattern)) {
            throw new TypographyException("Fontconfig could not read the request {$request->key()} as a pattern.");
        }
        if (! FcPatternAddDouble($pattern, FC_PIXEL_SIZE, $size)) {
            FcPatternDestroy($pattern);
            throw new TypographyException("Fontconfig could not add the size {$size} to the request {$request->key()}.");
        }
        if (! FcConfigSubstitute($this->config, $pattern, FcMatchPattern)) {
            FcPatternDestroy($pattern);
            throw new TypographyException("Fontconfig could not substitute the request {$request->key()}.");
        }
        FcDefaultSubstitute($pattern);

        return $pattern;
    }

    /** @throws TypographyException When the size is not a finite number above 0. */
    private static function checkSize(float $size): void
    {
        if (! is_finite($size) || $size <= 0.0) {
            throw new TypographyException("A font's size is a finite number above 0, got ".(is_nan($size) ? 'NAN' : $size).'.');
        }
    }

    /**
     * A name or value as fontconfig's name syntax reads it: a backslash before each character the
     * syntax gives a meaning ('\', '-', ',', ':').
     */
    private static function escaped(string $text): string
    {
        return addcslashes($text, '\\-,:');
    }

    /**
     * Whether the font is an OpenType file: fontconfig's FC_FONT_WRAPPER is 'SFNT' for a face FreeType reads as SFNT
     * in a file that is not WOFF, and is 'CFF' or absent for every other kind.
     */
    private static function openType(FcPattern $font): bool
    {
        return FcPatternGetString($font, FC_FONT_WRAPPER, 0, $wrapper) === FcResultMatch && $wrapper === 'SFNT';
    }

    /** @throws TypographyException When the font names no file. */
    private static function file(FcPattern $font): string
    {
        if (FcPatternGetString($font, FC_FILE, 0, $file) !== FcResultMatch) {
            throw new TypographyException('Fontconfig answered a font that names no file.');
        }

        return $file;
    }

    /** FC_INDEX, or 0 when the font has none, as fontconfig reads it. */
    private static function index(FcPattern $font): int
    {
        return FcPatternGetInteger($font, FC_INDEX, 0, $index) === FcResultMatch ? $index : 0;
    }

    /**
     * FC_FONT_VARIATIONS ("wght=650,wdth=100,opsz=12") as axis tag => value.
     *
     * @return array<string, float>
     *
     * @throws TypographyException When a setting is not a four-character tag and a number.
     */
    private static function coordinates(string $variations): array
    {
        $coordinates = [];
        foreach (explode(',', $variations) as $setting) {
            if (preg_match('/^([\x20-\x7E]{4})=(.+)$/', $setting, $parts) !== 1 || ! is_numeric($parts[2])) {
                throw new TypographyException("Fontconfig answered variations a font source cannot read: '{$variations}'.");
            }
            $coordinates[$parts[1]] = (float) $parts[2];
        }

        return $coordinates;
    }
}
