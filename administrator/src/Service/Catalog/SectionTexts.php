<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\Database\DatabaseInterface;

/**
 * The titles and bodies of sections, the page sections ({@see PageSectionRecords}) and a product's own
 * ({@see ItemSections}), in the page's language and in the shop's default language apart, as the product page weighs
 * them: a product's section that writes only a Greek title must not hide the English title of the page section it
 * replaces on an English page, so which text stands is decided over both languages of both sections, not by one read
 * that already fell back to the default language.
 *
 * One statement per language table read (the page's language and the default one, those the site has), whatever the
 * number of sections.
 *
 * @since  2.3.0
 */
final class SectionTexts
{
    /**
     * The texts of these sections: title and body in the page's language, default_title and default_body in the
     * shop's default language ('' where a language has none; the same pair twice when the page is in the default
     * language).
     *
     * @param DatabaseInterface $db The database.
     * @param string $table The base of the language tables ({@see PageSectionRecords::TABLE}, {@see ItemSections::TABLE}).
     * @param string $langPk The language tables' column of the section's id.
     * @param list<int> $ids The sections.
     *
     * @return array<int, array{title: string, body: string, default_title: string, default_body: string}>
     *
     * @since  2.3.0
     */
    public static function of(DatabaseInterface $db, string $table, string $langPk, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        $out = array_fill_keys($ids, ['title' => '', 'body' => '', 'default_title' => '', 'default_body' => '']);

        if ($ids === []) {
            return $out;
        }

        $page = MultilingualHelper::normaliseTag(tag: MultilingualHelper::getCurrentLanguageTag());
        $default = MultilingualHelper::normaliseTag(tag: MultilingualHelper::getDefaultLanguageTag());

        foreach (array_unique([$page, $default]) as $tag) {
            if ($tag === '' || !MultilingualHelper::hasLanguageTable(tableName: $table, langTag: $tag)) {
                continue;
            }

            // Every column, so a language table that lacks the body column yet reads as an empty body.
            $rows = $db->setQuery(
                $db->getQuery(true)
                    ->select('*')
                    ->from($db->quoteName($table . '_' . $tag))
                    ->whereIn($db->quoteName($langPk), $ids),
            )->loadAssocList() ?: [];

            foreach ($rows as $row) {
                $id = (int) ($row[$langPk] ?? 0);

                if (!isset($out[$id])) {
                    continue;
                }

                $title = trim((string) ($row['title'] ?? ''));
                $body = (string) ($row['body'] ?? '');

                if ($tag === $page) {
                    $out[$id]['title'] = $title;
                    $out[$id]['body'] = $body;
                }

                if ($tag === $default) {
                    $out[$id]['default_title'] = $title;
                    $out[$id]['default_body'] = $body;
                }
            }
        }

        return $out;
    }
}
