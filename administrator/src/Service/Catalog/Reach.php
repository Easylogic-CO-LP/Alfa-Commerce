<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountReach;
use Alfa\Component\Alfa\Administrator\Service\Pricing\RulePeriod;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * THE REACH OF A DISCOUNT RULE, A PAGE SECTION OR A LABEL: one design for the three. The form of a saved one has the
 * one Reach button on its toolbar ({@see \Alfa\Component\Alfa\Administrator\Toolbar\ReachButton}), whose menu opens
 * one list in the shared window: the products list's Reach layout, alone in its document ({@see self::url()}), the
 * published products the saved record applies to, by the products list's own filter of its kind ({@see self::FILTERS}):
 * a discount rule's products by RuleReach, a page section's by CategoryScope::reachSql() (its categories, less the
 * products that hide it), a label's by ItemLabels::carriesSql() (the products given it one by one, and those its
 * categories reach that do not hide it). The heading counts them with the list's own total, the count its pages are
 * made of: exact, and read once. It says where the record stands ({@see self::standing()}):
 * whether it is published, where its dates stand, and where it is not shown automatically, with the way it is placed
 * by hand there.
 *
 *   a section placed Not shown automatically  -> applies to its products, shown only where its code is put
 *   a label whose card position is Not shown automatically -> on the cards, only where a template override prints it
 *
 * @since  2.3.0
 */
final class Reach
{
    /**
     * A discount rule's reach.
     *
     * @since  2.3.0
     */
    public const DISCOUNT = 'discount';

    /**
     * A page section's reach.
     *
     * @since  2.3.0
     */
    public const SECTION = 'section';

    /**
     * A label's reach (the Labels screen's labels).
     *
     * @since  2.3.0
     */
    public const LABEL = 'label';

    /**
     * The products list's filter of each kind: the list the Reach shows is that filter's, fixed to the record.
     *
     * @var array<string, string>
     * @since  2.3.0
     */
    public const FILTERS = [self::DISCOUNT => 'discount', self::SECTION => 'page_section', self::LABEL => 'label'];

    /**
     * Where a record is not shown automatically: on the product page.
     *
     * @since  2.3.0
     */
    public const ON_PAGE = 'page';

    /**
     * Where a record is not shown automatically: on the product cards of the lists.
     *
     * @since  2.3.0
     */
    public const ON_CARDS = 'cards';

    /**
     * The address of a saved record's Reach list: the products list's Reach layout, alone in its document so the
     * shared window frames it.
     *
     * @param string $kind One of the kinds.
     * @param int $id The record.
     *
     * @since  2.3.0
     */
    public static function url(string $kind, int $id): string
    {
        return Route::link('administrator', 'index.php?option=com_alfa&view=items&layout=reach&tmpl=component&reach=' . $kind . '&id=' . $id, false);
    }

    /**
     * The record whose Reach list this request asks for.
     *
     * @return array{kind: string, id: int}|null Null when the request is not a Reach list of a known kind and record.
     *
     * @since  2.3.0
     */
    public static function request(): ?array
    {
        $input = Factory::getApplication()->getInput();

        if (RequestScalar::cmd($input, 'layout') !== 'reach') {
            return null;
        }

        $kind = RequestScalar::cmd($input, 'reach');
        $id = max(0, RequestScalar::int($input, 'id'));

        return isset(self::FILTERS[$kind]) && $id > 0 ? ['kind' => $kind, 'id' => $id] : null;
    }

    /**
     * Where a saved record stands, as its Reach heading words it: whether it is published, where its dates stand, where
     * it is not shown automatically (ON_PAGE, ON_CARDS), and, for a page section, the code and the call that place it
     * by hand (PageSectionRecords::printedBy()).
     *
     * @param DatabaseInterface $db The database.
     * @param string $kind One of the kinds.
     * @param int $id The record.
     *
     * @return array{published: bool, period: string, manual: list<string>, printed: array{id: int, code: string, call: string}}|null
     *                                                                                                                                Null when the record does not exist.
     *
     * @since  2.3.0
     */
    public static function standing(DatabaseInterface $db, string $kind, int $id): ?array
    {
        if ($kind === self::DISCOUNT) {
            $standing = (new DiscountReach(db: $db))->standing(discountId: $id);

            return $standing === null ? null : $standing + ['manual' => [], 'printed' => PageSectionRecords::printedBy(id: 0)];
        }

        $section = $kind === self::SECTION;
        $row = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName($section ? ['state', 'placement', 'publish_up', 'publish_down'] : ['state', 'list_slot', 'item_slot', 'publish_up', 'publish_down']))
                ->from($db->quoteName($section ? PageSectionRecords::TABLE : '#__alfa_labels'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER),
        )->loadObject();

        if ($row === null) {
            return null;
        }

        $manual = $section
            ? (PageSectionPlacement::of((string) $row->placement)->drawnByItself() ? [] : [self::ON_PAGE])
            : array_keys(array_filter([self::ON_CARDS => (string) $row->list_slot === '', self::ON_PAGE => (string) $row->item_slot === '']));

        return [
            'published' => (int) $row->state === 1,
            'period' => RulePeriod::status(publishUp: $row->publish_up, publishDown: $row->publish_down),
            'manual' => $manual,
            'printed' => PageSectionRecords::printedBy(id: $section ? $id : 0),
        ];
    }
}
