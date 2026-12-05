# Log

## 2026-12-05

* **`match()` and `covering()` take the font's size**, by topside's proposal 28, and ask fontconfig with it as `FC_PIXEL_SIZE` (`FcPatternAddDouble`), which fontconfig ranks right after the family. A bitmap family's sizes are files, one a size; each kept answer is keyed by the size too. New cases: a family as a 10 and a 12 pixel file, added in either order; a heavier face at the size before one of the weight at another; a face that scales answered at 11; sizes refused. 56 passed and 1 skipped on Homebrew PHP 8.4 NTS and ZTS, fontconfig 2.18.3; 57 passed on Debian trixie aarch64, PHP 8.4 ZTS, fontconfig 2.15.0. Without `FC_PIXEL_SIZE` the two ranking cases fail. [catalog](architecture/catalog.md)

* **A moved cache's faces are kept, and a path that is not UTF-8 is not passed over.** The accept rule named each file of a cache made for another directory where it lies, but fontconfig accepts or rejects a face before it moves it, by the file its cache names, so such a directory's bitmap faces were rejected; the rule now names each file as its cache holds it. A directory holding a file whose path is not UTF-8, which `htmlspecialchars()` turned into nothing, has each of its files added alone instead. New cases: a directory whose path the rule escapes, a cache read by a directory's `.uuid`, a path that is not UTF-8 (skipped where the file system takes no such name, as macOS's does), and a bitmap face and then the face after it that a trimmed list drops, which `covering()` answers at `$skip` 0 and 1. 49 passed and 1 skipped on Homebrew PHP 8.4 NTS and ZTS, fontconfig 2.18.3; 50 passed on Debian trixie, PHP 8.4 ZTS, fontconfig 2.15.0. The moved cache's case failed before the change, and both `$skip` cases fail on a trimmed list. [catalog](architecture/catalog.md)
* **The application's bitmap faces are kept** where the configuration rejects faces with no outlines that do not scale. Before a directory of `typography.files` is added, the catalog reads fontconfig's cache of it and its subdirectories and loads an `<acceptfont>` rule of a pattern for each file, with `FcConfigParseAndLoadFromMemory`: fontconfig checks accepted patterns before rejected ones, an accepted glob does not outweigh a rejected pattern, and a pattern's string matches only an equal one. A file named alone is scanned with no such rule. `TestFont` writes a face of bitmaps only (`EBLC`, `EBDT`), and `FontDirectory` a conf that rejects bitmap faces, as Homebrew's does. 46 passed on Homebrew PHP 8.4 NTS and ZTS, fontconfig 2.18.3; without the rule the two new tests fail. [catalog](architecture/catalog.md) [testing](runbooks/testing.md)

## 2026-12-04

* **The catalog to topside's typography contracts.** `FontRequest` and `FontSource` from `Surface\NutsAndBolts`. OpenType files only: every pattern asks for `fontwrapper` `SFNT` and a face of any other kind is passed over. [catalog](architecture/catalog.md)
* **`typography.files`**: each file and directory is added to fontconfig's fonts when the catalog is made; the provider's creator reads them from the framework core's config. [catalog](architecture/catalog.md)
* **`match()` refuses families it lists no OpenType face of**, naming the families it has, since `FcFontMatch` answers a face for any request. A generic family is an alias fontconfig lists nothing for, so a request of only generic families is refused: the test of aliases is now the test of that refusal. [catalog](architecture/catalog.md)
* **`covering()` takes `$skip`**, over `FcFontSort` untrimmed: a face whose characters the faces before it already have stays in the list. [catalog](architecture/catalog.md)
* **`describe()`**: the file added, then `FcFontList` of its face at the index that is not variable, its weight through `FcWeightToOpenTypeDouble`. [catalog](architecture/catalog.md)
* **Tests**: the driver test boots a framework core with topside's providers and this package's, as `venusian-blend2d`'s do, so `venusian/framework` is a dev requirement. `TestFont::bdf()`'s spread call no longer fails to compile. 44 passed on Homebrew PHP 8.4 NTS and ZTS, fontconfig 2.18.3, each new piece broken once first. [testing](runbooks/testing.md)

## 2026-11-17

* Created the bundle. README and SECURITY.md in the house style; `.github/workflows/tests.yml`. The suite runs in a workbench, never the repo root: `composer.dev.json` and the repo's own `vendor/` are gone. [testing](runbooks/testing.md)
* Linux: 28 passed on the Pi (Debian 13, fontconfig 2.15) and Ubuntu 24.04 (2.15), as on Homebrew PHP 8.4 NTS and ZTS (2.18.3). [testing](runbooks/testing.md)

## 2026-11-16

* **0.11.0**: the `fontconfig` font catalog for Topside's Typography, on ext-fontconfig. Weights go through `FcWeightFromOpenTypeDouble`: fontconfig's weight scale is 0..215, not CSS's 1..1000. [catalog](architecture/catalog.md)
* **Variable fonts answer coordinates**: the face found is asked again with `:file=<its file>:variable=true`, and `FC_FONT_VARIATIONS` becomes the source's variations. [catalog](architecture/catalog.md)
* **Re-asks are kept** by request and file: a new codepoint in a file already asked costs microseconds. [catalog](architecture/catalog.md)
