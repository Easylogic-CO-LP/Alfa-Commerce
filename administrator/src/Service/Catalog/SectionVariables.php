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
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * What the Variables panel beside a page section's editor offers, and how the administrator names a variable: the
 * fields that apply to the section's categories, the details of a product that are not fields, the payment and the
 * shipping methods. Each is put in the text as a variable ({@see TextTokens}) that each product fills with its own.
 *
 * The fields offered are those a product the section reaches may carry: a field that applies to every category, or to
 * one of the section's categories, to a category above one of them, or, while the section reaches the subcategories,
 * to a category below one of them. A section of Clothes with the subcategories offers Material (every category), Fit
 * (Clothes) and Knit gauge (Clothes > Knitwear), not Seat height (Furniture). A section of no category offers every
 * field.
 *
 * @since  2.3.0
 */
final class SectionVariables
{
    /**
     * The variables that name themselves, so a section of one of them alone may go without a title (namesItself(),
     * aloneSource()): a field, a product's detail, the payment or the shipping methods.
     *
     * @var list<string>
     * @since  2.3.0
     */
    private const NAMING = [TextTokens::FIELD, TextTokens::PRODUCT, TextTokens::PAYMENT, TextTokens::SHIPPING];

    /**
     * The details of a product a section offers, in the panel's order, by the language key of their names.
     *
     * @var array<string, string>
     * @since  2.3.0
     */
    public const DETAILS = [
        'weight' => 'COM_ALFA_PAGESECTION_VARIABLE_WEIGHT',
        'dimensions' => 'COM_ALFA_PAGESECTION_VARIABLE_DIMENSIONS',
        'width' => 'COM_ALFA_PAGESECTION_VARIABLE_WIDTH',
        'height' => 'COM_ALFA_PAGESECTION_VARIABLE_HEIGHT',
        'depth' => 'COM_ALFA_PAGESECTION_VARIABLE_DEPTH',
        'name' => 'COM_ALFA_PAGESECTION_VARIABLE_NAME',
        'sku' => 'COM_ALFA_PAGESECTION_VARIABLE_SKU',
        'gtin' => 'COM_ALFA_PAGESECTION_VARIABLE_GTIN',
        'mpn' => 'COM_ALFA_PAGESECTION_VARIABLE_MPN',
        'manufacturer' => 'COM_ALFA_PAGESECTION_VARIABLE_MANUFACTURER',
    ];

    /**
     * The names read in this request, for the sections listed without a title: fields by id, methods by variable and id.
     *
     * @var array<string, array<int, string>>
     * @since  2.3.0
     */
    private static array $names = [];

    /**
     * The published fields that apply to a section of these categories, in the shop's order of the fields, each with
     * its name in the administrator's language and whether it is informational.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $categories The section's categories (none = every field).
     * @param bool $withSubcategories Whether the section reaches the categories below them.
     *
     * @return list<array{id: int, name: string, informational: bool}>
     *
     * @since  2.3.0
     */
    public static function fields(DatabaseInterface $db, array $categories, bool $withSubcategories): array
    {
        $query = $db->getQuery(true)
            ->select($db->quoteName(['a.id', 'a.informational']))
            ->from($db->quoteName('#__alfa_item_fields', 'a'))
            ->where($db->quoteName('a.state') . ' = 1')
            ->order($db->quoteName('a.ordering') . ' ASC, ' . $db->quoteName('a.id') . ' ASC');

        $categories = array_values(array_filter(array_map('intval', $categories), static fn (int $id): bool => $id > 0));

        if ($categories !== []) {
            $scope = static fn (string $alias): string => 'SELECT 1 FROM ' . $db->quoteName('#__alfa_item_field_categories', $alias)
                . ' WHERE ' . $db->quoteName($alias . '.item_field_id') . ' = ' . $db->quoteName('a.id');
            $query->where('(NOT EXISTS (' . $scope('sc') . ') OR EXISTS (' . $scope('sc2') . ' AND ' . $db->quoteName('sc2.category_id')
                . ' IN (' . implode(',', PageSectionRecords::lineage(categoryIds: $categories, withSubcategories: $withSubcategories)) . ')))');
        }

        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_item_fields',
            langPrimaryColumn: 'id_item_field',
            fields:            ['name'],
        );

        $out = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $name = trim((string) ($row->name ?? ''));
            $out[] = [
                'id' => (int) $row->id,
                'name' => $name !== '' ? $name : '#' . (int) $row->id,
                'informational' => (int) $row->informational === 1,
            ];
        }

        return $out;
    }

    /**
     * The published methods of one kind, in the shop's order, each with its name in the administrator's language and
     * whether it is set to show on the product page.
     *
     * @param DatabaseInterface $db The database.
     * @param string $variable {@see TextTokens::PAYMENT} or {@see TextTokens::SHIPPING}.
     *
     * @return list<array{id: int, name: string, show_on_product: bool}>
     *
     * @since  2.3.0
     */
    public static function methods(DatabaseInterface $db, string $variable): array
    {
        $methods = SectionMethods::read(db: $db, kind: $variable === TextTokens::SHIPPING ? SectionMethods::SHIPMENT : SectionMethods::PAYMENT);
        $out = [];

        foreach ($methods as $method) {
            if ($method['published']) {
                $out[] = ['id' => $method['id'], 'name' => $method['name'], 'show_on_product' => $method['show_on_product']];
            }
        }

        return $out;
    }

    /**
     * The name a section is listed by when it has no title: for a body that is one variable, the variable's name in
     * the administrator's language (a field's name, Weight, Shipping methods, a method's name); '' for any other body.
     *
     * @param DatabaseInterface $db The database.
     * @param string $body The section's body in the shop's default language.
     *
     * @since  2.3.0
     */
    public static function untitled(DatabaseInterface $db, string $body): string
    {
        $token = TextTokens::single($body);

        if ($token === null) {
            return '';
        }

        return match ($token->name) {
            TextTokens::FIELD => self::fieldName(db: $db, fieldId: $token->id),
            TextTokens::PRODUCT => isset(self::DETAILS[$token->detail]) ? Text::_(self::DETAILS[$token->detail]) : '',
            TextTokens::PAYMENT, TextTokens::SHIPPING => self::methodName(db: $db, variable: $token->name, id: $token->id),
            default => '',
        };
    }

    /**
     * Whether a section's body in the shop's default language may stand without a title: one variable alone that the
     * page names ({@see self::untitled()}): a field, a product's detail, the payment or the shipping methods.
     *
     * @param string $body The body.
     *
     * @since  2.3.0
     */
    public static function namesItself(string $body): bool
    {
        $token = TextTokens::single($body);

        return $token !== null && \in_array($token->name, self::NAMING, true);
    }

    /**
     * The browser's form of namesItself(), for the edit screen to drop the title's required mark as the text is written:
     * a pattern (JavaScript and PCRE alike, read case-insensitive) the editor's HTML matches when it is one variable
     * alone with nothing but tags, spaces and &nbsp; around it. <p>{ashipping}</p> and <p>{afield 3}</p> match;
     * <p>Delivery {ashipping}</p>, two variables and an empty text do not. Looser than namesItself(), which also reads
     * the variable's options and what else would show, so the browser never refuses what the save takes: the save asks
     * namesItself() and has the last word.
     *
     * @return string The pattern, without delimiters.
     *
     * @since  2.3.0
     */
    public static function aloneSource(): string
    {
        $around = '(?:\\s|&nbsp;|<[^>]*>)*';

        return '^' . $around . '\\{(?:' . implode('|', self::NAMING) . ')\\b[^{}]*\\}' . $around . '$';
    }

    /**
     * A field's name in the administrator's language, '' when it does not exist.
     *
     * @param DatabaseInterface $db The database.
     * @param int $fieldId The field.
     *
     * @since  2.3.0
     */
    private static function fieldName(DatabaseInterface $db, int $fieldId): string
    {
        self::$names[TextTokens::FIELD] ??= array_column(self::fields(db: $db, categories: [], withSubcategories: false), 'name', 'id');

        return self::$names[TextTokens::FIELD][$fieldId] ?? '';
    }

    /**
     * The name of the methods of a section of methods alone: the block's for all of them, the method's for one.
     *
     * @param DatabaseInterface $db The database.
     * @param string $variable {@see TextTokens::PAYMENT} or {@see TextTokens::SHIPPING}.
     * @param int $id The method, 0 for all.
     *
     * @since  2.3.0
     */
    private static function methodName(DatabaseInterface $db, string $variable, int $id): string
    {
        if ($id === 0) {
            return Text::_($variable === TextTokens::SHIPPING ? 'COM_ALFA_PAGESECTION_VARIABLE_SHIPPING' : 'COM_ALFA_PAGESECTION_VARIABLE_PAYMENT');
        }

        self::$names[$variable] ??= array_column(self::methods(db: $db, variable: $variable), 'name', 'id');

        return self::$names[$variable][$id] ?? '';
    }
}
