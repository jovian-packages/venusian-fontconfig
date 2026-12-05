<?php

declare(strict_types=1);

namespace Jovian\Typography\Fontconfig\Tests\Fixtures;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A temporary directory of written fonts and the fonts.conf that makes fontconfig see only them,
 * with its own cache directory. FONTCONFIG_FILE points at the conf until removeAll().
 */
final class FontDirectory
{
    /** @var list<string> */
    private static array $made = [];

    /**
     * Writes the fonts and the conf, and points FONTCONFIG_FILE at it.
     *
     * @param  array<string, TestFont|list<TestFont>>  $fonts  file name, which may name a subdirectory => one face, or
     *                                                         a collection's faces; a name ending in .bdf is written as
     *                                                         a BDF bitmap font
     * @param  array<string, list<string>>  $aliases  generic family => the families it prefers
     * @param  bool  $rejectBitmaps  whether the conf rejects every face that has no outlines and does not scale, as
     *                               Homebrew's conf.d/70-no-bitmaps-except-emoji.conf does
     */
    public static function make(array $fonts, array $aliases = [], bool $rejectBitmaps = false): string
    {
        $directory = sys_get_temp_dir().'/venusian-fontconfig-'.getmypid().'-'.count(self::$made);
        mkdir("{$directory}/fonts", 0777, true);
        mkdir("{$directory}/cache");
        self::$made[] = $directory;
        foreach ($fonts as $name => $font) {
            is_dir(dirname("{$directory}/fonts/{$name}")) || mkdir(dirname("{$directory}/fonts/{$name}"), 0777, true);
            match (true) {
                is_array($font) => TestFont::collection("{$directory}/fonts/{$name}", $font),
                str_ends_with($name, '.bdf') => $font->bdf("{$directory}/fonts/{$name}"),
                default => $font->write("{$directory}/fonts/{$name}"),
            };
        }
        $rules = '';
        foreach ($aliases as $generic => $families) {
            $prefer = implode('', array_map(fn (string $family) => '<family>'.htmlspecialchars($family).'</family>', $families));
            $rules .= "<alias><family>{$generic}</family><prefer>{$prefer}</prefer></alias>";
        }
        if ($rejectBitmaps) {
            $rules .= '<selectfont><rejectfont><pattern><patelt name="outline"><bool>false</bool></patelt>'
                .'<patelt name="scalable"><bool>false</bool></patelt></pattern></rejectfont></selectfont>';
        }
        file_put_contents("{$directory}/fonts.conf", <<<XML
            <?xml version="1.0"?>
            <!DOCTYPE fontconfig SYSTEM "urn:fontconfig:fonts.dtd">
            <fontconfig><dir>{$directory}/fonts</dir><cachedir>{$directory}/cache</cachedir>{$rules}</fontconfig>
            XML);
        putenv("FONTCONFIG_FILE={$directory}/fonts.conf");

        return "{$directory}/fonts";
    }

    /** Deletes every directory made and unsets FONTCONFIG_FILE. */
    public static function removeAll(): void
    {
        foreach (self::$made as $directory) {
            $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($entries as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($directory);
        }
        self::$made = [];
        putenv('FONTCONFIG_FILE');
    }
}
