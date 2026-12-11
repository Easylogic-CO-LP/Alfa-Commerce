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
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use InvalidArgumentException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;

/**
 * The payment and shipping methods a page section's text names ({apayment}, {ashipping 2}), and what its form says of
 * them before anyone opens a product page: a product page shows a method only when the shop published it and its
 * plugin is installed and switched on; a kind named whole ({apayment}) shows only those set to show on the product
 * page, and a method named by its number shows whatever that switch says. A text whose methods none of that holds
 * shows nothing for them.
 *
 * @since  2.3.0
 */
final class SectionMethods
{
    /**
     * The payment methods, as the method lists name the kind.
     *
     * @since  2.3.0
     */
    public const PAYMENT = 'payment';

    /**
     * The shipping methods, as the method lists name the kind.
     *
     * @since  2.3.0
     */
    public const SHIPMENT = 'shipment';

    /**
     * The variable of each kind.
     *
     * @since  2.3.0
     */
    public const VARIABLES = [self::PAYMENT => TextTokens::PAYMENT, self::SHIPMENT => TextTokens::SHIPPING];

    /**
     * The methods each kind's variables name in these texts: every method of the kind, for a variable without a
     * method's number ({ashipping}, {ashipping show=label}), and the numbers named ({ashipping 2}). Only the kinds the
     * texts name.
     *
     * @param list<string> $texts The texts, HTML: a section's body in each language.
     *
     * @return array<string, array{all: bool, ids: list<int>}>
     *
     * @since  2.3.0
     */
    public static function named(array $texts): array
    {
        $named = [];

        foreach (self::VARIABLES as $kind => $variable) {
            foreach ($texts as $text) {
                foreach (TextTokens::of(text: (string) $text, names: [$variable]) as $token) {
                    $named[$kind] ??= ['all' => false, 'ids' => []];

                    if ($token->id > 0) {
                        $named[$kind]['ids'][$token->id] = $token->id;
                    } else {
                        $named[$kind]['all'] = true;
                    }
                }
            }
        }

        foreach ($named as $kind => $methods) {
            $named[$kind]['ids'] = array_values($methods['ids']);
        }

        return $named;
    }

    /**
     * Every method of one kind, published or not, in the shop's order, by number: its name in the content language
     * (#3 for one without), whether the shop published it, whether its plugin is installed and switched on (as the
     * method lists ask it, {@see \Alfa\Component\Alfa\Site\Helper\AlfaHelper::getPublishedMethods()}), and whether it
     * is set to show on the product page.
     *
     * @param DatabaseInterface $db The database.
     * @param string $kind {@see self::PAYMENT} or {@see self::SHIPMENT}.
     *
     * @return array<int, array{id: int, name: string, published: bool, available: bool, show_on_product: bool}>
     *
     * @since  2.3.0
     */
    public static function read(DatabaseInterface $db, string $kind): array
    {
        $kind = $kind === self::SHIPMENT ? self::SHIPMENT : self::PAYMENT;
        $table = '#__alfa_' . $kind . 's';
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.state', 'a.type', 'a.show_on_product']))
            ->from($db->quoteName($table, 'a'))
            ->order($db->quoteName('a.ordering') . ' ASC, ' . $db->quoteName('a.id') . ' ASC');

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     $table,
            langPrimaryColumn: 'id_' . $kind,
            fields:            ['name'],
        );

        $plugins = AlfaPluginHelper::get();
        $methods = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $id = (int) $row->id;

            try {
                $available = $plugins->isAvailable(PluginId::from('alfa-' . $kind . 's', (string) $row->type));
            } catch (InvalidArgumentException) {
                $available = false;
            }

            $methods[$id] = [
                'id' => $id,
                'name' => trim((string) ($row->name ?? '')) ?: '#' . $id,
                'published' => (int) $row->state === 1,
                'available' => $available,
                'show_on_product' => (int) $row->show_on_product === 1,
            ];
        }

        return $methods;
    }

    /**
     * What the section form warns of the methods these texts name: of a kind named whole, that no method of it is
     * published with its plugin switched on, or that none of those is set to show on the product page; of a method
     * named by its number, that none has the number, or that it is not published or its plugin is off (its switch for
     * the product page is no reason: a method named by its number shows whatever it says). Each warning once, with the
     * address of the kind's list.
     *
     * @param DatabaseInterface $db The database.
     * @param list<string> $texts The texts, HTML: a section's body in each language.
     *
     * @return list<array{text: string, link: string, list: string}>
     *
     * @since  2.3.0
     */
    public static function warnings(DatabaseInterface $db, array $texts): array
    {
        $shown = Text::_('COM_ALFA_PAYMENTS_FORM_LBL_SHOW_ON_PRODUCT');
        $warnings = [];

        foreach (self::named(texts: $texts) as $kind => $named) {
            $methods = self::read(db: $db, kind: $kind);
            $usable = array_filter($methods, static fn (array $method): bool => $method['published'] && $method['available']);
            $upper = strtoupper($kind);
            $link = Route::link('administrator', 'index.php?option=com_alfa&view=' . $kind . 's', false);
            $list = Text::_('COM_ALFA_PAGESECTION_METHODS_LIST_' . $upper);
            $lines = [];

            if ($named['all'] && $usable === []) {
                $lines[] = Text::_('COM_ALFA_PAGESECTION_METHODS_NONE_' . $upper);
            } elseif ($named['all'] && array_filter($usable, static fn (array $method): bool => $method['show_on_product']) === []) {
                $lines[] = Text::plural('COM_ALFA_PAGESECTION_METHODS_NONE_SHOWN_' . $upper, \count($usable), $shown);
            }

            foreach ($named['ids'] as $id) {
                $method = $methods[$id] ?? null;
                $variable = '{' . self::VARIABLES[$kind] . ' ' . $id . '}';

                $lines[] = match (true) {
                    $method === null => Text::sprintf('COM_ALFA_PAGESECTION_METHOD_MISSING_' . $upper, $variable, $id),
                    !$method['published'] => Text::sprintf('COM_ALFA_PAGESECTION_METHOD_UNPUBLISHED', $variable, $method['name']),
                    !$method['available'] => Text::sprintf('COM_ALFA_PAGESECTION_METHOD_PLUGIN_OFF', $variable, $method['name']),
                    default => '',
                };
            }

            foreach (array_unique(array_filter($lines)) as $text) {
                $warnings[] = ['text' => $text, 'link' => $link, 'list' => $list];
            }
        }

        return $warnings;
    }
}
