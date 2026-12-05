---
type: Module
title: Catalog
description: FontconfigCatalogDriver and FontconfigFontCatalog, Typography's fontconfig font catalog.
resource: src/FontconfigFontCatalog.php
tags: [fontconfig, typography, fonts]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-05T12:00:00-05:00 }
sources:
  - id: catalog
    resource: src/FontconfigFontCatalog.php
    title: FontconfigFontCatalog
  - id: fontconfig
    resource: https://gitlab.freedesktop.org/fontconfig/fontconfig/-/tree/2.18.0/src
    title: Fontconfig 2.18.0 and 2.15.0, fccfg.c, fclist.c and fcdir.c
  - id: driver
    resource: src/FontconfigCatalogDriver.php
    title: FontconfigCatalogDriver
  - id: provider
    resource: src/Providers/VenusianFontconfigServiceProvider.php
    title: VenusianFontconfigServiceProvider
---

# Driver

Registered as `fontconfig` on `app('typography.catalogs')`, its creator given the framework core, from whose config it takes `typography.files`.[^provider] The driver answers one `FontconfigFontCatalog`.[^driver] `FontconfigFontCatalog::require()` throws a `TypographyException` unless ext-fontconfig is loaded and has `FcWeightFromOpenTypeDouble`. The constructor loads fontconfig's configuration (`FcInitLoadConfigAndFonts`: `FONTCONFIG_FILE`, or the system's); a failure throws. Then each of the files: a directory through `FcConfigAppFontAddDir`, else `FcConfigAppFontAddFile`; false → "Fontconfig cannot add <path> to its fonts."[^catalog]

A directory is added after a rule that accepts every face in it. Fontconfig reads an added directory through `FcConfigAddCache`, which drops a face a `<rejectfont>` pattern matches unless an `<acceptfont>` pattern matches it first (`FcConfigAcceptFont`, `fccfg.c:2924-2932` at 2.18.0, `:2978-2986` at 2.15.0); an accepted `<glob>` outweighs only a rejected glob (`FcConfigAcceptFilename`, `:2887-2894`), and a system's rule against bitmap faces is a pattern (`outline` false, `scalable` false), so the rule is made of patterns. A pattern's string matches only an equal one, case and blanks aside (`FcListValueListMatchAny`, `fclist.c:124` at 2.18.0, `:133` at 2.15.0), so the rule names each file: the `FC_FILE` of every face in fontconfig's cache of the directory and of each subdirectory, read with `FcDirCacheRead` from the directory as `FcStrCopyFilename` writes it, which is what `FcConfigAppFontAddDir` and `FcConfigAddDirList` read. A face is accepted or not before `FcConfigAddCache` moves it into the directory it is added for (`fccfg.c:448-459` at 2.15.0), so the rule names its file as the cache holds it: a cache made for another directory, read by the name in a directory's `.uuid` file when there is none by its path's MD5 (`FcDirCacheProcess`, `fccache.c:379-437` at 2.15.0), names files in that directory. Fontconfig reads its rules as UTF-8 XML, so a directory holding a file whose path is not UTF-8 has each of its files, where they lie, added alone with `FcConfigAppFontAddFile` instead of the rule and the directory, which adds none twice. The rule, one `<acceptfont>` of `<pattern><patelt name="file">` entries, XML-escaped, is loaded with `FcConfigParseAndLoadFromMemory` into the configuration already built; false → "Fontconfig could not read the rule that accepts the faces in <path>." A file added alone needs no rule: `FcConfigAppFontAddFile` scans it with no `<selectfont>` rule (`FcFileScanFontConfig`, `fcdir.c:133` at 2.18.0, `:117` at 2.15.0). Faces the configuration's own directories hold are rejected as the configuration says.[^catalog][^fontconfig]

# Pattern

`pattern($request, $size, $more)`: the families in order, each escaped (`\`, `-`, `,`, `:`), `:weight=` the request's weight through `FcWeightFromOpenTypeDouble`, `:slant=` `FC_SLANT_ROMAN`, `ITALIC` or `OBLIQUE`, `:fontwrapper=SFNT`, then `$more`; `FcNameParse`; the font's size as `FC_PIXEL_SIZE` with `FcPatternAddDouble`; `FcConfigSubstitute(FcMatchPattern)`, `FcDefaultSubstitute`. Fontconfig ranks pixel size right after the family and keeps each strike's pixel size of a face that does not scale, so a bitmap family's sizes, one file a size since every shaper advances a glyph by `hmtx`, are each reached at their own size. A face answered is checked again for `FC_FONT_WRAPPER` `SFNT`: 'CFF' or absent is any other kind of file.[^catalog]

`list($name, $objects)`: `FcNameParse` with no substitution, an `FcObjectSet` of the objects, `FcFontList`; the caller destroys the set. Listing compares an integer by equality and a string by equality ignoring case and blanks, and ranks nothing.[^catalog]

# Match and covering

A size that is not finite and above 0 → "A font's size is a finite number above 0, got <size>.", before anything is asked. `match($request, $size)`: each family listed with `<family>:fontwrapper=SFNT`, kept by family; none with a face → "Fontconfig has no OpenType face of <families>; the families it has are <every OpenType face's first family, sorted, or none>." A generic family is an alias, listed by nothing. Then `FcFontMatch`; null → "Fontconfig has no font to match <key>: its configuration found no fonts." `covering($request, $size, $codepoint, $skip)`: `FcFontSort` untrimmed, with the coverage of the whole list; a codepoint outside that coverage is null at once, else the face after `$skip` earlier OpenType ones whose `FC_CHARSET` has it, or null. A trimmed list would drop a face whose characters the faces before it already have, and that earlier face may lack the size. Both end in `instance()`.[^catalog]

# Describe

`describe($source)`: `FcConfigAppFontAddFile` of its path; false → "Fontconfig cannot read <key>." Then `list(':file=<path>:index=<index>:variable=false', family, weight, slant)`: a variable font also lists a variable face at the same index, whose weight is a range. No face → "Fontconfig lists no face <index> in <path>." The first face listed: `FC_FAMILY` 0; `FC_WEIGHT` through `FcPatternGetDouble` and `FcWeightToOpenTypeDouble`, rounded (400 when absent); `FC_SLANT` to `UPRIGHT`, `ITALIC` or `OBLIQUE`. The source's variations are not read.[^catalog]

# Variable fonts

`instance($request, $font)`: the font's file is asked again with the request's pattern plus `:file=<file>:variable=true`. An answer carrying `FC_FONT_VARIATIONS` (`wght=650,wdth=100`) is the source: that file, the variable face's index, the coordinates. No such answer → the first face's file and `FC_INDEX`, unless that index has instance bits (above 0xFFFF), which throws: a named instance is never answered as it stands.[^catalog]

Why two asks: `variable=true` on the first ask ranks above the family. Why not `namedinstance=false`: it lands on the variable font's default face, with no coordinates.

# Kept

By request key: the match and the sorted list. By request, codepoint and skip: the fallback. By family: whether it is listed. By request and file: the re-ask. All for the catalog's life; the patterns and font sets are destroyed with it.[^catalog]

# Measured

macOS, fontconfig 2.18.3, about 2,000 faces:

* `Helvetica:weight=200` unconverted matches Bold: 200 is `FC_WEIGHT_BOLD` on fontconfig's scale.
* `variable=true` on the first ask: Helvetica Neue and Menlo both matched ZitherIndia.otf.
* Of the 2,034 faces sorted for sans-serif, 1,136 are named instances of variable fonts; their `FC_INDEX` packs the instance into the high 16 bits.
* Helvetica Neue at 700 → `HelveticaNeue.ttc#1`. SF Pro at 650 → `SF-Pro.ttf#0@opsz=12,wdth=100,wght=650`. U+6F22 for Helvetica Neue → `Arial Unicode.ttf#0`.
* Skia at 700 → `wght=100,wdth=1.3`: fontconfig's computation, passed through.
* 2.18.3, the test's fonts: `FcFontSort` ranks two families the request did not name in an order of its own; a test states only what does not depend on it.
* 2.18.3: a variable font whose `wght` default is 600 lists a face at index 0 with `variable` false and weight 600, and a variable one whose weight is a range.
* Cost: configuration load 25 ms (NTS), 8 ms (ZTS); a new match 5.3 ms (two `FcFontMatch`), kept 1 µs; the first covering for a request 5.5 ms; a new codepoint in a file already asked 2 µs.

[^catalog]: FontconfigFontCatalog
[^driver]: FontconfigCatalogDriver
[^provider]: VenusianFontconfigServiceProvider
[^fontconfig]: Fontconfig 2.18.0 and 2.15.0, fccfg.c, fclist.c and fcdir.c
