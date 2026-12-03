<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemModel as AdminItemModel;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Model\ItemModel as SiteItemModel;
use Alfa\Component\Alfa\Site\Service\Cart\MethodCategoryScope;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;
use Alfa\Component\Alfa\Site\Service\Content\TextVariables;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * A page section's Try on a product: whether the product's page shows the section, as its form holds it, to a visitor
 * who is not logged in or to a customer of one user group ({@see SectionTrialVisitor}), and why not; and, of the payment
 * and shipping methods its text names, which the page shows and why each other one is left out. Asked before anything
 * is saved, in the shop's default language.
 *
 * The page is the storefront's own: the product is read by the site's product model for the visitor (its categories,
 * its own sections, the methods its buy box offers him), so the answer is the page's, judged by the same rules. First
 * the visitor must be able to open the product's page at all (published, within its dates, its access lists admitting
 * him). Then the section: published, within its dates, its access level one of the visitor's, its categories reaching
 * the product ({@see PageSectionRecords::refusalOf()}), not hidden by the product, with a title, its text showing
 * something once its variables are drawn ({@see PageSections::shows()}), and its placement printed by the site
 * template's own product pages ({@see SectionTemplateCheck}). A method is shown when the buy box offers it
 * ({@see ProductMethods::of()}); one that is not is not published, its plugin is off, it is not set to show on the
 * product page, or the one judge of the method lists refuses it ({@see AlfaHelper::methodRefusals()}), each reason named.
 *
 * The administrator draws the shop's variables only: the cards of products, categories and manufacturers ({aitem},
 * {acategory}, {amanufacturer}) and Joomla's plugin tags ({loadmodule} and the like) are drawn on the site, and the
 * answer says so when the text holds them.
 *
 * @since  2.3.0
 */
final class SectionTrial
{
    /**
     * The section as the trial reads it from its form's data, filtered as a save filters it (dates in UTC): its number
     * (0 while new), its title and body in the shop's default language, its placement, state, access level, dates and
     * categories.
     *
     * @param array $data The form's data, filtered, with the texts per language (title_<language>, body_<language>).
     *
     * @return array{id: int, placement: string, state: int, access: int, publish_up: ?string, publish_down: ?string, with_subcategories: bool, categories: list<int>, excluded: list<int>, title: string, body: string, default_title: string, default_body: string}
     *
     * @since  2.3.0
     */
    public static function sectionOf(array $data): array
    {
        $tag = MultilingualHelper::getDefaultLanguageTag();
        $title = (string) ($data[MultilingualHelper::buildLangFieldKey('title', $tag)] ?? '');
        $body = (string) ($data[MultilingualHelper::buildLangFieldKey('body', $tag)] ?? '');
        $ids = static fn (mixed $values): array => array_values(array_unique(array_filter(array_map('intval', (array) $values), static fn (int $id): bool => $id > 0)));
        $moment = static function (mixed $value): ?string {
            $value = trim((string) $value);

            return $value === '' || (int) $value <= 0 ? null : substr($value, 0, 19);
        };
        $access = (int) ($data['access'] ?? 0);

        return [
            'id' => max(0, (int) ($data['id'] ?? 0)),
            'placement' => PageSectionPlacement::of((string) ($data['placement'] ?? ''))->value,
            'state' => (int) ($data['state'] ?? 0),
            'access' => $access > 0 ? $access : (int) Factory::getApplication()->get('access', 1),
            'publish_up' => $moment($data['publish_up'] ?? null),
            'publish_down' => $moment($data['publish_down'] ?? null),
            'with_subcategories' => (string) ($data['with_subcategories'] ?? '1') !== '0',
            'categories' => $ids($data['categories'] ?? []),
            'excluded' => $ids($data['excluded_categories'] ?? []),
            'title' => $title,
            'body' => $body,
            'default_title' => $title,
            'default_body' => $body,
        ];
    }

    /**
     * The answer: whether the product's page shows the section to the visitor, why not, the section as it stands there
     * (its title, and its body drawn), its methods, and the notes on what the administrator does not draw.
     *
     * @param DatabaseInterface $db The database.
     * @param array $section The section ({@see self::sectionOf()}).
     * @param int $itemId The product.
     * @param User $visitor The visitor ({@see SectionTrialVisitor::of()}).
     * @param string $visitorName The visitor in words: Not logged in, or the group's name.
     *
     * @return array{product: string, visitor: string, opened: bool, shown: bool, reasons: list<string>, title: string, body: string, methods: list<array{kind: string, name: string, shown: bool, reasons: list<string>}>, notes: list<string>}
     *
     * @since  2.3.0
     */
    public static function run(DatabaseInterface $db, array $section, int $itemId, User $visitor, string $visitorName): array
    {
        $groups = PriceContext::customerGroups(customer: $visitor);
        $answer = [
            'product' => AdminItemModel::nameForStaff(itemId: $itemId),
            'visitor' => $visitorName,
            'opened' => false,
            'shown' => false,
            'reasons' => [],
            'title' => '',
            'body' => '',
            'methods' => [],
            'notes' => [],
        ];

        $closed = self::productClosed(db: $db, itemId: $itemId, groups: $groups, now: ActiveDateCondition::now());

        if ($closed !== null) {
            $answer['reasons'][] = $closed;

            return $answer;
        }

        $answer['opened'] = true;
        $override = MultilingualHelper::getContentLanguageOverride();
        $pageProduct = PageProduct::get();

        // The page's own words (the methods' headings a section of {ashipping} alone is titled with, the blocks the
        // variables draw) are the storefront's; the administrator's are put back over them, so the answer's words, and
        // a key both catalogues carry, read as the administrator says them.
        $language = Factory::getApplication()->getLanguage();
        $language->load('com_alfa', JPATH_SITE);
        $language->load('com_alfa', JPATH_ADMINISTRATOR, null, true);

        // The page in the shop's default language, the language of the form's texts the trial reads.
        MultilingualHelper::setContentLanguage(MultilingualHelper::getDefaultLanguageTag());

        try {
            $item = self::item(itemId: $itemId, visitor: $visitor);
            PageProduct::set($item);

            $answer = self::judge(db: $db, section: $section, item: $item, visitor: $visitor, groups: $groups, answer: $answer);
        } finally {
            PageProduct::set($pageProduct);
            MultilingualHelper::setContentLanguage($override);
        }

        return $answer;
    }

    /**
     * Why the visitor cannot open the product's page at all, as the storefront's product model refuses it; null when he
     * can: the product does not exist, is not published, its dates do not hold the moment, its access lists (its
     * own, else its main category's) do not admit him ({@see CatalogAccessPolicy::canSeeItem()}), or none of its
     * categories opens to him while the Options hide such products (Products of an unpublished category).
     *
     * @param DatabaseInterface $db The database.
     * @param int $itemId The product.
     * @param list<int> $groups The visitor's user groups.
     * @param string $now The moment, UTC.
     *
     * @since  2.3.0
     */
    private static function productClosed(DatabaseInterface $db, int $itemId, array $groups, string $now): ?string
    {
        $row = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['state', 'publish_up', 'publish_down']))
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $itemId, ParameterType::INTEGER),
        )->loadObject();

        if ($row === null) {
            return Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_MISSING', $itemId);
        }

        $start = self::moment($row->publish_up);
        $end = self::moment($row->publish_down);
        $policy = new CatalogAccessPolicy(userId: 0, groups: $groups, db: $db);

        return match (true) {
            (int) $row->state !== 1 => Text::_('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_UNPUBLISHED'),
            $start !== null && $start > $now => Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_NOT_STARTED', self::date($start)),
            $end !== null && $end < $now => Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_ENDED', self::date($end)),
            !$policy->canSeeItem($itemId, CatalogAccessPolicy::CATEGORIES_NOT_ASKED) => Text::_('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_RESTRICTED'),
            !$policy->canSeeItem($itemId) => Text::_('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_CATEGORIES_HIDDEN'),
            default => null,
        };
    }

    /**
     * The product as the storefront's product model reads it for the visitor: its categories, its own sections and the
     * methods its buy box offers him. No plugin draws its parts for it here (plugin.layouts off): the trial asks what
     * the page shows of the section, not how the fields' plugins draw the buy box.
     *
     * @param int $itemId The product.
     * @param User $visitor The visitor.
     *
     * @throws RuntimeException When the model cannot be made.
     *
     * @since  2.3.0
     */
    private static function item(int $itemId, User $visitor): object
    {
        $model = Models::create(SiteItemModel::class, ['ignore_request' => true]);
        $model->setState('plugin.layouts', false);
        $model->setCurrentUser($visitor);
        $item = $model->getItem($itemId);

        if (!\is_object($item)) {
            throw new RuntimeException('The storefront\'s product model did not read product ' . $itemId . '.');
        }

        return $item;
    }

    /**
     * The section judged on the product's page, and its methods.
     *
     * @param DatabaseInterface $db The database.
     * @param array $section The section.
     * @param object $item The product as the page read it.
     * @param User $visitor The visitor.
     * @param list<int> $groups The visitor's user groups.
     * @param array $answer The answer so far.
     *
     * @return array The answer.
     *
     * @since  2.3.0
     */
    private static function judge(DatabaseInterface $db, array $section, object $item, User $visitor, array $groups, array $answer): array
    {
        $now = ActiveDateCondition::now();
        $reasons = [];

        if ($section['state'] !== 1) {
            $reasons[] = Text::_('COM_ALFA_PAGESECTION_TRIAL_UNPUBLISHED');
        }

        if ($section['publish_up'] !== null && $section['publish_up'] > $now) {
            $reasons[] = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_NOT_STARTED', self::date($section['publish_up']));
        }

        if ($section['publish_down'] !== null && $section['publish_down'] < $now) {
            $reasons[] = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_ENDED', self::date($section['publish_down']));
        }

        if (!\in_array($section['access'], array_map('intval', $visitor->getAuthorisedViewLevels()), true)) {
            $reasons[] = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_ACCESS', self::levelName(db: $db, id: $section['access']));
        }

        $refusal = PageSectionRecords::refusalOf(section: $section, categoryIds: array_map('intval', array_keys((array) ($item->categories ?? []))));

        if ($refusal !== null && $refusal['excluded'] !== []) {
            $reasons[] = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_EXCLUDED', self::list(CategoryPickerPolicy::names($refusal['excluded']), $refusal['excluded']));
        } elseif ($refusal !== null) {
            $reasons[] = Text::sprintf($section['with_subcategories'] ? 'COM_ALFA_PAGESECTION_TRIAL_NOT_IN_BELOW' : 'COM_ALFA_PAGESECTION_TRIAL_NOT_IN', self::list(CategoryPickerPolicy::names($refusal['named']), $refusal['named']));
        }

        $standing = PageSections::section(item: $item, general: $section);

        if ($standing === null) {
            $answer['reasons'] = [...$reasons, Text::_('COM_ALFA_PAGESECTION_TRIAL_HIDDEN')];

            return $answer;
        }

        if ($standing['source'] === 'product') {
            $answer['notes'][] = Text::_('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_TEXT');
        }

        $body = $standing['raw'] === '' ? '' : TextVariables::prepare(text: $standing['raw'], context: TextVariables::PRODUCT_CONTEXT);

        if ($standing['title'] === '') {
            $reasons[] = Text::_('COM_ALFA_PAGESECTION_TRIAL_NO_TITLE');
        } elseif (!PageSections::shows(title: $standing['title'], body: $body)) {
            $reasons[] = Text::_('COM_ALFA_PAGESECTION_TRIAL_EMPTY');
        }

        $reasons = [...$reasons, ...SectionTemplateCheck::lines(gaps: SectionTemplateCheck::gaps(placements: [PageSectionPlacement::of($section['placement'])]))];

        $answer['shown'] = $reasons === [];
        $answer['reasons'] = $reasons;
        $answer['title'] = $standing['title'];
        $answer['body'] = $body;
        $answer['methods'] = self::methods(db: $db, text: $standing['raw'], item: $item, visitor: $visitor, groups: $groups);

        if (TextTokens::of(text: $standing['raw'], names: [TextTokens::ITEM, TextTokens::CATEGORY, TextTokens::MANUFACTURER]) !== []) {
            $answer['notes'][] = Text::_('COM_ALFA_PAGESECTION_TRIAL_CARDS');
        }

        $plain = TextTokens::strip(text: $standing['raw']);

        if (AlfaHelper::withoutPluginTokens($plain) !== $plain) {
            $answer['notes'][] = Text::_('COM_ALFA_PAGESECTION_TRIAL_PLUGIN_TAGS');
        }

        return $answer;
    }

    /**
     * The methods the text names, each kind in turn: those the buy box shows, and why each other one is left out.
     *
     * @param DatabaseInterface $db The database.
     * @param string $text The text standing on the page.
     * @param object $item The product as the page read it.
     * @param User $visitor The visitor.
     * @param list<int> $groups The visitor's user groups.
     *
     * @return list<array{kind: string, name: string, shown: bool, reasons: list<string>}>
     *
     * @since  2.3.0
     */
    private static function methods(DatabaseInterface $db, string $text, object $item, User $visitor, array $groups): array
    {
        $out = [];
        $line = ProductMethods::line($item);

        foreach (SectionMethods::named(texts: [$text]) as $kind => $named) {
            $every = SectionMethods::read(db: $db, kind: $kind);
            $shown = array_map(static fn (object $method): int => (int) $method->id, ProductMethods::of(kind: $kind, item: $item));
            $loaded = AlfaHelper::getPublishedMethods($kind);

            foreach ($named['all'] ? array_keys($every) : $named['ids'] as $id) {
                $method = $every[$id] ?? null;

                if (\in_array($id, $shown, true)) {
                    $out[] = ['kind' => $kind, 'name' => (string) ($method['name'] ?? '#' . $id), 'shown' => true, 'reasons' => []];

                    continue;
                }

                $reasons = $method === null
                    ? [Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_MISSING')]
                    : self::methodReasons(db: $db, kind: $kind, method: $method, loaded: $loaded[$id] ?? null, line: $line, visitor: $visitor, groups: $groups);

                $out[] = ['kind' => $kind, 'name' => $method === null ? '#' . $id : $method['name'], 'shown' => false, 'reasons' => $reasons];
            }
        }

        return $out;
    }

    /**
     * Why the buy box leaves a method out: not published, its plugin off, not set to show on the product page, then
     * every reason the one judge of the method lists gives, with the categories, manufacturers, groups and customers
     * it names.
     *
     * @param DatabaseInterface $db The database.
     * @param string $kind payment or shipment.
     * @param array{id: int, name: string, published: bool, available: bool, show_on_product: bool} $method The method.
     * @param object|null $loaded The method as the storefront loads it (published, plugin on); null when it does not.
     * @param array{categories: int[], manufacturers: int[], shipments: int[]} $line The product as one line.
     * @param User $visitor The visitor.
     * @param list<int> $groups The visitor's user groups.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    private static function methodReasons(DatabaseInterface $db, string $kind, array $method, ?object $loaded, array $line, User $visitor, array $groups): array
    {
        $reasons = [];

        if (!$method['published']) {
            $reasons[] = Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_UNPUBLISHED');
        }

        if (!$method['available']) {
            $reasons[] = Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_PLUGIN_OFF');
        }

        if (!$method['show_on_product']) {
            $reasons[] = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_NOT_SHOWN', Text::_('COM_ALFA_PAYMENTS_FORM_LBL_SHOW_ON_PRODUCT'));
        }

        if ($loaded !== null) {
            $codes = AlfaHelper::methodRefusals(method: $loaded, baseTable: $kind, lines: [$line], usergroups: $groups, userId: (int) $visitor->id);

            foreach ($codes as $code) {
                $reasons[] = self::refusalText(db: $db, code: $code, method: $loaded, line: $line);
            }
        }

        return $reasons === [] ? [Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_NOT_OFFERED')] : $reasons;
    }

    /**
     * One reason of the judge of the method lists in words, with what the method names.
     *
     * @param DatabaseInterface $db The database.
     * @param string $code The reason ({@see AlfaHelper}::REFUSED_*).
     * @param object $method The method as the storefront loads it.
     * @param array{categories: int[], manufacturers: int[], shipments: int[]} $line The product as one line.
     *
     * @since  2.3.0
     */
    private static function refusalText(DatabaseInterface $db, string $code, object $method, array $line): string
    {
        $ids = static fn (mixed $list): array => array_values(array_filter(array_map('intval', explode(',', (string) $list)), static fn (int $id): bool => $id > 0));

        switch ($code) {
            case AlfaHelper::REFUSED_CATEGORIES:
                $why = MethodCategoryScope::of($method)->refusalOf($line['categories']);

                return $why['excluded'] !== []
                    ? Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_EXCLUDED', self::list(CategoryPickerPolicy::names($why['excluded']), $why['excluded']))
                    : Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_CATEGORIES', self::list(CategoryPickerPolicy::names($why['served']), $why['served']));

            case AlfaHelper::REFUSED_MANUFACTURERS:
                $manufacturers = $ids($method->manufacturers ?? '');

                return Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_MANUFACTURERS', self::list(self::names(db: $db, table: '#__alfa_manufacturers_' . MultilingualHelper::getDefaultLanguageTag(), key: 'id_manufacturer', column: 'name', ids: $manufacturers), $manufacturers));

            case AlfaHelper::REFUSED_USERGROUPS:
                $usergroups = $ids($method->usergroups ?? '');

                return Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_GROUPS', self::list(self::names(db: $db, table: '#__usergroups', key: 'id', column: 'title', ids: $usergroups), $usergroups));

            case AlfaHelper::REFUSED_USERS:
                $users = $ids($method->users ?? '');

                return Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_USERS', self::list(self::names(db: $db, table: '#__users', key: 'id', column: 'name', ids: $users), $users));

            case AlfaHelper::REFUSED_ITEM:
                return Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_ITEM');

            default:
                return Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_NOT_OFFERED');
        }
    }

    /**
     * Names of rows by number, in one read.
     *
     * @param DatabaseInterface $db The database.
     * @param string $table The table.
     * @param string $key Its number's column.
     * @param string $column Its name's column.
     * @param list<int> $ids The numbers.
     *
     * @return array<int, string>
     *
     * @since  2.3.0
     */
    private static function names(DatabaseInterface $db, string $table, string $key, string $column, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName([$key, $column], ['id', 'name']))
                ->from($db->quoteName($table))
                ->whereIn($db->quoteName($key), $ids),
        )->loadObjectList() ?: [] as $row) {
            $names[(int) $row->id] = trim((string) $row->name);
        }

        return $names;
    }

    /**
     * Rows named, joined: each by its name, else by its number.
     *
     * @param array<int, string> $names The names by number.
     * @param list<int> $ids The numbers, in order.
     *
     * @since  2.3.0
     */
    private static function list(array $names, array $ids): string
    {
        return implode(', ', array_map(static fn (int $id): string => ($names[$id] ?? '') !== '' ? $names[$id] : '#' . $id, $ids));
    }

    /**
     * An access level's name.
     *
     * @param DatabaseInterface $db The database.
     * @param int $id The level.
     *
     * @since  2.3.0
     */
    private static function levelName(DatabaseInterface $db, int $id): string
    {
        $name = trim((string) (self::names(db: $db, table: '#__viewlevels', key: 'id', column: 'title', ids: [$id])[$id] ?? ''));

        return $name === '' ? '#' . $id : Text::_($name);
    }

    /**
     * A stored date as the trial compares it, UTC `Y-m-d H:i:s`; null for none.
     *
     * @param mixed $value The stored value.
     *
     * @since  2.3.0
     */
    private static function moment(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' || (int) $value <= 0 ? null : substr($value, 0, 19);
    }

    /**
     * A moment in the staff member's time zone, in words.
     *
     * @param string $utc The moment, UTC.
     *
     * @since  2.3.0
     */
    private static function date(string $utc): string
    {
        return (string) HTMLHelper::_('date', $utc, Text::_('DATE_FORMAT_LC2'));
    }
}
