<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\PluginLayoutHelper;
use Alfa\Component\Alfa\Administrator\Service\Setup\ConditionNotice;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * Whether the site template's own product pages print the places the shop's page sections stand at. The component's
 * product page prints every place; a template's override of it (templates/<template>/html/com_alfa/item/<layout>.php,
 * of the default site template, or of the template it inherits from) prints what its author wrote, and a section
 * placed where the override prints nothing is drawn nowhere: a section that holds every shipping method takes them out
 * of the buy box, so they are then shown nowhere at all.
 *
 * The check reads the override's file and its parts (<layout>_<part>.php beside it): it prints the sections under the
 * product when it names the layout item.sections, or PageSections::collect (which builds them); a section placed in the
 * description section stands there too, or where it prints ItemSurface::FullDescription; any other place, when it
 * prints that place's slot, ItemSurface::Price for Under the price. The section form says it for the section's place;
 * the notice in the notifications says it for the places of the published sections, brought in line after a section
 * is saved, deleted or published, and when the setup checklist runs (the template changes outside the shop).
 *
 * @since  2.3.0
 */
final class SectionTemplateCheck
{
    /**
     * The notice's key in the notifications.
     *
     * @since  2.3.0
     */
    public const NOTICE = 'alfa.sections.template';

    /**
     * What the work after a write of the sections does, as the log names it ({@see self::notify()}).
     *
     * @since  2.3.0
     */
    public const NOTICE_FOLLOWED = 'the notice of the places the site template leaves out brought in line after a change of the sections';

    /**
     * The name of a main layout of the product page: not a part (default_images.php), as Joomla names a view's layouts.
     *
     * @since  2.3.0
     */
    private const LAYOUT = '/^[a-z0-9][a-z0-9-]*$/';

    /**
     * The site template's own product pages, by layout: the default site template's override of a layout, else its
     * parent's; each with its file (from the site's root) and the text of the file and of its parts beside it.
     *
     * @return array<string, array{file: string, text: string}>
     *
     * @since  2.3.0
     */
    public static function pages(): array
    {
        $pages = [];
        $folders = array_map(static fn (string $template): string => 'templates/' . $template . '/html/com_alfa/item', PluginLayoutHelper::siteTemplates());

        foreach ($folders as $folder) {
            foreach (glob(JPATH_SITE . '/' . $folder . '/*.php') ?: [] as $path) {
                $layout = basename($path, '.php');

                if (isset($pages[$layout]) || preg_match(self::LAYOUT, $layout) !== 1) {
                    continue;
                }

                $text = (string) @file_get_contents($path);

                foreach ($folders as $partsFolder) {
                    foreach (glob(JPATH_SITE . '/' . $partsFolder . '/' . $layout . '_*.php') ?: [] as $part) {
                        $text .= "\n" . (string) @file_get_contents($part);
                    }
                }

                $pages[$layout] = ['file' => $folder . '/' . $layout . '.php', 'text' => $text];
            }
        }

        ksort($pages);

        return $pages;
    }

    /**
     * Whether a product page's text prints a place. Not shown automatically is no place: no page prints it by itself.
     *
     * @param string $text The page's text, with its parts.
     * @param PageSectionPlacement $placement The place.
     *
     * @since  2.3.0
     */
    public static function prints(string $text, PageSectionPlacement $placement): bool
    {
        $sections = str_contains($text, 'item.sections') || str_contains($text, 'PageSections::collect');

        return match ($placement) {
            PageSectionPlacement::Sections => $sections,
            PageSectionPlacement::FullDescription => $sections || self::printsSlot(text: $text, placement: $placement),
            default => self::printsSlot(text: $text, placement: $placement),
        };
    }

    /**
     * The site template's product pages that leave out one of these places, each with the places it leaves out. A
     * section placed Not shown automatically is printed by its code or an override, wherever they stand, so no page
     * leaves it out and it is not weighed.
     *
     * @param list<PageSectionPlacement> $placements The places.
     *
     * @return list<array{file: string, places: list<PageSectionPlacement>}>
     *
     * @since  2.3.0
     */
    public static function gaps(array $placements): array
    {
        $gaps = [];
        $placed = array_filter($placements, static fn (PageSectionPlacement $placement): bool => $placement->drawnByItself());

        foreach ($placed === [] ? [] : self::pages() as $page) {
            $missing = array_values(array_filter($placed, static fn (PageSectionPlacement $placement): bool => !self::prints(text: $page['text'], placement: $placement)));

            if ($missing !== []) {
                $gaps[] = ['file' => $page['file'], 'places' => $missing];
            }
        }

        return $gaps;
    }

    /**
     * The gaps in words, one line a page: the file, then the places it leaves out by their names.
     *
     * @param list<array{file: string, places: list<PageSectionPlacement>}> $gaps The gaps ({@see self::gaps()}).
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public static function lines(array $gaps): array
    {
        return array_map(
            static fn (array $gap): string => Text::sprintf(
                'COM_ALFA_PAGESECTION_TEMPLATE_LEAVES_OUT',
                $gap['file'],
                implode(', ', array_map(static fn (PageSectionPlacement $placement): string => Text::_($placement->text()), $gap['places'])),
            ),
            $gaps,
        );
    }

    /**
     * Bring the notice in line with the places of the published sections ({@see ConditionNotice::follow()}): its facts
     * are each place a product page of the site template leaves out, by the page's file (file:place). A place newly
     * left out raises it again, unread, even after it was dismissed; a place no longer left out brings it up to date in
     * place, its read and dismissed state kept; none left out withdraws it. The same gaps found again leave a dismissed
     * notice dismissed.
     *
     * @param DatabaseInterface $db The database.
     *
     * @since  2.3.0
     */
    public static function notify(DatabaseInterface $db): void
    {
        $placements = [];

        foreach (PageSectionRecords::published(db: $db) as $section) {
            $placement = PageSectionPlacement::of((string) ($section['placement'] ?? ''));
            $placements[$placement->value] = $placement;
        }

        $gaps = self::gaps(placements: array_values($placements));
        $facts = [];

        foreach ($gaps as $gap) {
            foreach ($gap['places'] as $placement) {
                $facts[] = $gap['file'] . ':' . $placement->value;
            }
        }

        ConditionNotice::follow(key: self::NOTICE, facts: $facts, push: static fn () => self::push(gaps: $gaps));
    }

    /**
     * The notice naming the template's pages and the places each leaves out, in the reader's language; it opens the
     * Page sections list.
     *
     * @param list<array{file: string, places: list<PageSectionPlacement>}> $gaps The gaps ({@see self::gaps()}).
     *
     * @since  2.3.0
     */
    private static function push(array $gaps): void
    {
        $sentences = [NotificationText::key('COM_ALFA_NOTIFY_SECTIONS_TEMPLATE_MESSAGE')];

        foreach ($gaps as $gap) {
            $sentences[] = NotificationText::key(
                'COM_ALFA_PAGESECTION_TEMPLATE_LEAVES_OUT',
                $gap['file'],
                NotificationText::join(items: array_map(static fn (PageSectionPlacement $placement): array => NotificationText::key($placement->text()), $gap['places']), separator: ', '),
            );
        }

        NotificationHelper::push(
            dedupKey: self::NOTICE,
            title: NotificationText::of('COM_ALFA_NOTIFY_SECTIONS_TEMPLATE_TITLE'),
            options: [
                'group' => NotificationHelper::GROUP_SETUP,
                'severity' => 'warning',
                'message' => NotificationText::sentences(...$sentences),
                'url' => 'index.php?option=com_alfa&view=pagesections',
                'dismissible' => true,
                'view' => ['action' => 'alfa.pagesections.view', 'asset' => 'com_alfa'],
            ],
        );
    }

    /**
     * Whether a page's text prints the slot of a place placed in one ({@see PageSectionPlacement::surface()}).
     *
     * @param string $text The page's text.
     * @param PageSectionPlacement $placement The place.
     *
     * @since  2.3.0
     */
    private static function printsSlot(string $text, PageSectionPlacement $placement): bool
    {
        $surface = $placement->surface();

        return $surface !== null && preg_match('/ItemSurface::' . $surface->name . '\b/', $text) === 1;
    }
}
