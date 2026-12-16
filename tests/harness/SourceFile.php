<?php

/**
 * Source a suite inspects, read so that an absent file is a failure.
 *
 * A negative source assertion ("this owner must not name that class") is only
 * as strong as its read. token_get_all('') is an empty stream, and every
 * "must not contain" check over it passes — so a guard pointed at a file that
 * was renamed, moved or deleted turns green forever while guarding nothing.
 * Reading through here makes a missing, unreadable or empty target a thrown
 * error the runner counts as red: a suite cannot pass on nothing.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

final class SourceFile
{
    /**
     * The full text of a source file the suite means to inspect.
     *
     * @param   string  $path  Absolute path of the file.
     *
     * @return  string
     *
     * @throws  \RuntimeException  When the file is missing, unreadable, or reads back empty.
     */
    public static function read(string $path): string
    {
        if (!is_file($path)) {
            throw new \RuntimeException('SourceFile: no such file — ' . $path);
        }

        if (!is_readable($path)) {
            throw new \RuntimeException('SourceFile: not readable — ' . $path);
        }

        $source = file_get_contents($path);

        if ($source === false || $source === '') {
            throw new \RuntimeException('SourceFile: read nothing from — ' . $path);
        }

        return $source;
    }

    /**
     * Several sources read as one text, for a guard that asks about a directory.
     *
     * A guard that globs a directory and finds nothing is the vacuum a missing
     * file is: the concatenation is empty and every "no owner names that table"
     * check over it passes. An empty list is therefore a failure, not an answer.
     *
     * @param   string[]  $paths  Absolute paths, as a glob answered them.
     *
     * @return  string
     *
     * @throws  \RuntimeException  When the list is empty, or any file cannot be read.
     */
    public static function sources(array $paths): string
    {
        if ($paths === []) {
            throw new \RuntimeException('SourceFile: no sources to read.');
        }

        return implode("\n", array_map([self::class, 'read'], $paths));
    }

    /**
     * The files a pattern answers, refusing an empty answer.
     *
     * A guard that walks a directory and finds nothing would assert over
     * nothing; the directory being gone is a failure, not a clean result.
     *
     * @param   string  $pattern  A glob pattern.
     *
     * @return  string[]
     *
     * @throws  \RuntimeException  When the pattern matches no file.
     */
    public static function glob(string $pattern): array
    {
        $paths = glob($pattern) ?: [];

        if ($paths === []) {
            throw new \RuntimeException('SourceFile: nothing matches — ' . $pattern);
        }

        return $paths;
    }

    /**
     * The PHP token stream of a source file.
     *
     * @param   string  $path  Absolute path of the file.
     *
     * @return  array
     */
    public static function tokens(string $path): array
    {
        return token_get_all(self::read($path));
    }

    /**
     * Source with comments stripped: a docblock naming a class is not a dependency.
     *
     * @param   string  $path  Absolute path of the file.
     *
     * @return  string
     */
    public static function code(string $path): string
    {
        $out = '';

        foreach (self::tokens($path) as $token) {
            if (\is_array($token) && \in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $out .= \is_string($token) ? $token : $token[1];
        }

        return $out;
    }
}
