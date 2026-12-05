# jovian/venusian-fontconfig

Fontconfig for Venusian Topside's Typography: the `fontconfig` font catalog. Fontconfig finds the fonts, matches a request to a face, picks fallbacks and describes a face, by its own rules, the configuration it loads and the files the application ships. It answers OpenType files only.

## Requirements

- Linux or macOS, PHP 8.4+.
- [ext-fontconfig](https://github.com/php-io-extensions/fontconfig) 0.11 with `FcWeightFromOpenTypeDouble`, `FcWeightToOpenTypeDouble`, `FcConfigAppFontAddFile`, `FcConfigAppFontAddDir`, `FcFontList`, the `FcObjectSet` calls and `FcPatternGetDouble`, built against fontconfig 2.15 or later.
- A fontconfig configuration: the system's `fonts.conf`, or the file `FONTCONFIG_FILE` names.

## Install

```bash
composer require jovian/venusian-fontconfig
```

The provider registers `fontconfig` on Typography's font catalogs manager. Name it in `config/typography.php`, with any font files and directories the application ships:

```php
'catalog' => 'fontconfig',
'files' => ['/srv/app/resources/fonts', '/srv/app/resources/Brand-Bold.otf'],
```

## Usage

Nothing changes in application code. A font named in `config/typography.php` is found by fontconfig:

```php
use Surface\Typography\Typography;

$text = Typography::set('Hello', Typography::font('body'));
```

A catalog on its own:

```php
use Surface\NutsAndBolts\FontRequest;
use Surface\NutsAndBolts\FontSource;

$catalog = app('typography.catalogs')->driver('fontconfig')->catalog();

$catalog->match(new FontRequest(['Helvetica Neue'], 700), 16.0)->key();     // /System/Library/Fonts/HelveticaNeue.ttc#1
$catalog->match(new FontRequest(['SF Pro'], 650), 16.0)->key();             // /Library/Fonts/SF-Pro.ttf#0@opsz=12,wdth=100,wght=650
$catalog->covering(new FontRequest(['Helvetica Neue']), 16.0, 0x6F22)?->key();      // the first face fontconfig sorts that has 漢
$catalog->covering(new FontRequest(['Helvetica Neue']), 16.0, 0x6F22, 1)?->key();   // the face after it that has 漢
$catalog->describe(new FontSource('/srv/app/resources/Brand-Bold.otf'));   // the family, weight and slant its tables declare
```

## Behaviour

- **The fonts are fontconfig's, and the application's.** Its font directories and its substitutions decide what is found, and each file and directory of `typography.files` is added to them (`FcConfigAppFontAddFile`, `FcConfigAppFontAddDir`).
- **The application's bitmap faces are kept.** A configuration may reject faces with no outlines that do not scale, as Homebrew's `conf.d/70-no-bitmaps-except-emoji.conf` does, and fontconfig applies such a rule when it reads a directory. Before a directory of `typography.files` is added, the catalog reads fontconfig's cache of it and of its subdirectories (`FcDirCacheRead`) and loads a rule (`FcConfigParseAndLoadFromMemory`) whose `<acceptfont>` names each file in them as the cache holds it, which fontconfig checks before what it rejects. A file named alone is read with no such rule, so it needs none, and a directory holding a file whose path is not UTF-8, which an XML rule cannot name, has each of its files added alone instead. Faces the configuration finds itself are rejected as before.
- **OpenType files only.** Every pattern asks for fontconfig's `fontwrapper` `SFNT`, and a face of any other kind is passed over: one file is found by the catalog, shaped by the shaper and read by the face.
- **`match()`.** It first asks `FcFontList` for an OpenType face of each family the request names, compared as fontconfig compares names. When none has one, it refuses, naming the families fontconfig lists, since `FcFontMatch` answers a face for any request. A generic family such as `sans-serif` is an alias fontconfig matches by, not a family it lists, so a request of only generic families is refused. Then the request becomes a fontconfig pattern: its families in order, its weight converted to fontconfig's scale by `FcWeightFromOpenTypeDouble`, its slant, and the font's size as `FC_PIXEL_SIZE` (`FcPatternAddDouble`), which fontconfig ranks right after the family. A bitmap family's sizes are files, one a size, since every shaper advances a glyph by `hmtx`, and fontconfig keeps each strike's pixel size of a face that does not scale. Fontconfig's substitutions run, then `FcFontMatch`. The answer is the face's file and index.
- **`covering()`.** Fontconfig's sorted list for the request (`FcFontSort`, untrimmed) is walked, and the face after `$skip` earlier ones whose character set has the codepoint is answered, or null when there is none. Untrimmed, the list keeps a face whose characters the faces before it already have: an earlier one may lack the size.
- **`describe()`.** The source's file is added to fontconfig's fonts, then `FcFontList` lists the one face whose file and index are the source's and that is not variable: a variable font also lists a variable face at the same index, which carries no single weight. Its family, its weight through `FcWeightToOpenTypeDouble`, and its slant are answered.
- **Variable fonts.** The face found is asked again, pinned to its file, with `variable=true`. A variable font then answers its variable face and the coordinates fontconfig sets for the request (`FC_FONT_VARIATIONS`), which become the source's variations. A named instance, or a variable font's default face when the request asked otherwise, is never answered as it stands. A static font answers its face, with no variations.
- **Kept answers.** For the catalog's life, each by the request and the size: its match, its sorted list, each codepoint and skip's fallback, and its re-ask of a file; and each family's listing.
- **Refusals.** A `TypographyException` when ext-fontconfig is missing or has no `FcWeightFromOpenTypeDouble`, when fontconfig cannot load its configuration, add a file of `typography.files` or read the rule that accepts a directory's faces, when it lists no OpenType face of the families asked for, and when it cannot read a file to describe or lists no such face in it.

## Limits

- **Width and optical size are fontconfig's defaults.** A `FontRequest` has no width and no size, so every pattern carries width normal (`wdth=100` where a font has the axis) and size 12 (`opsz=12`).
- **Coordinates are fontconfig's.** On macOS, Skia answers `wght=100,wdth=1.3` at weight 700. That is fontconfig's computation for that font, passed through.
- **Collections holding several variable faces** are not tested.

## Testing

See [.okf/runbooks/testing.md](.okf/runbooks/testing.md). The tests write their own fonts and a `fonts.conf` of their own, so they do not depend on the machine's fonts.

## License

MIT. See [LICENSE](LICENSE).
