# Log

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
