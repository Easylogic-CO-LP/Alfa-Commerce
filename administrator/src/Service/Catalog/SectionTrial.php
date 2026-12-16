<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemModel as AdminItemModel;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Alfa\Component\Alfa\Site\Helper\PluginTokens;
use Alfa\Component\Alfa\Site\Model\ItemModel as SiteItemModel;
use Alfa\Component\Alfa\Site\Service\Cart\MethodCategoryScope;
use Alfa\Component\Alfa\Site\Service\Catalog\MethodSurfaces;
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
 * the product ({@see CategoryScope::refusalOf()}; a row of the product that replaces a section which does not
 * reach it is named as not applying), not hidden by the product, with a title, its text showing
 * something once its variables are drawn ({@see PageSections::shows()}), and its placement printed by the site
 * template's own product pages ({@see SectionTemplateCheck}). A method is shown when the buy box offers it
 * ({@see ProductMethods::forCode()}); one that is not is not published, its plugin is off, it is not set to show on the
 * product page, or the one judge of the method lists refuses it ({@see AlfaHelper::methodRefusals()}), each reason named.
 *
 * The page is tried in one of the site's languages ({@see self::languages()}), chosen in the popup beside the product
 * and the visitor, at first the language of the editor tab open when the popup was opened ({@see self::language()}),
 * its texts weighed as the storefront weighs them: the section's title in
 * that language, else in the default one; its body in that language, else in the default one only where the Options
 * show the default language for a missing translation ({@see MultilingualHelper::readAsStorefront()}). The answer names
 * the language, and a section left without text in it is said to be so, never blamed on its variables.
 *
 * The administrator draws the shop's own codes only: Joomla's plugin tags ({loadmodule} and the like) and an
 * extension's codes are drawn on the site, and the answer says so when the text holds them.
 *
 * A section's code prints it whatever its placement, and the answer gives it, {asection 164}, with the call for a
 * template override. A section placed Not shown automatically is placed by no page: the answer says so, and whether
 * the section applies to the product, its text drawn as its code draws it (the section codes inside it taken out). A
 * product's text that writes the section's code is named: the section is printed there too ({@see self::codesOf()}).
 * Each section's code in the text tried that prints nothing says why ({@see self::codeNote()}).
 *
 * The names in the answer of the shop's records that have a name in each language, categories and manufacturers, are
 * those of the language tried, else of the default language, as the storefront names them
 * ({@see self::translatedNames()}).
 *
 * @since  3.0.0
 */
final class SectionTrial
{
    /**
     * How many customers or user groups a refusal names before it says how many more.
     *
     * @since  3.0.0
     */
    private const FEW = 3;

    /**
     * The languages a trial may be asked in, the popup's Language list: the site's published content languages, in
     * Joomla's order, by their editor tab's code, each named for the administrator. A shop of one language has one, and
     * the popup draws no list.
     *
     *   the site in en-GB and el-GR, a Greek screen     -> ['en_gb' => 'Αγγλικά (English)', 'el_gr' => 'Ελληνικά']
     *
     * @return array<string, string> Code (lower-snake) => name.
     *
     * @since  3.0.0
     */
    public static function languages(): array
    {
        $languages = [];

        foreach (MultilingualHelper::publishedLanguages() as $code) {
            $languages[$code] = MultilingualHelper::languageName(langCode: $code);
        }

        return $languages;
    }

    /**
     * The language a trial is asked in, lower-snake: the one posted, the popup's Language, when it is one of
     * languages(), else the shop's default language (a shop of one language draws no list, so nothing is posted).
     *
     *   posted el_gr, the site in el-GR and en-GB       -> el_gr
     *   nothing posted                                  -> the default language
     *   posted fr_fr, not a language of the site        -> the default language
     *
     * @param string $posted The language posted, the editor's (el_gr) or Joomla's form (el-GR); '' for none.
     *
     * @return string The language, lower-snake.
     *
     * @since  3.0.0
     */
    public static function language(string $posted): string
    {
        $tag = MultilingualHelper::normaliseTag(tag: trim($posted));

        return $tag !== '' && \in_array($tag, array_values(MultilingualHelper::publishedLanguages()), true)
            ? $tag
            : MultilingualHelper::getDefaultLanguageTag();
    }

    /**
     * The section as the trial reads it from its form's data, filtered as a save filters it (dates in UTC): its number
     * (0 while new), its title and body in the language tried and in the shop's default language, its placement,
     * state, access level, dates and categories.
     *
     * @param array $data The form's data, filtered, with the texts per language (title_<language>, body_<language>).
     * @param string $language The language tried, lower-snake ({@see self::language()}).
     *
     * @return array{id: int, key: string, placement: string, state: int, access: int, publish_up: ?string, publish_down: ?string, with_subcategories: bool, categories: list<int>, excluded: list<int>, title: string, body: string, default_title: string, default_body: string}
     *
     * @since  3.0.0
     */
    public static function sectionOf(array $data, string $language): array
    {
        $default = MultilingualHelper::getDefaultLanguageTag();
        $text = static fn (string $field, string $tag): string => (string) ($data[MultilingualHelper::buildLangFieldKey($field, $tag)] ?? '');
        $ids = static fn (mixed $values): array => array_values(array_unique(array_filter(array_map('intval', (array) $values), static fn (int $id): bool => $id > 0)));
        $moment = static function (mixed $value): ?string {
            $value = trim((string) $value);

            return $value === '' || (int) $value <= 0 ? null : substr($value, 0, 19);
        };
        $access = (int) ($data['access'] ?? 0);

        return [
            'id' => max(0, (int) ($data['id'] ?? 0)),
            'key' => PageSectionRecords::key((string) ($data['section_key'] ?? '')),
            'placement' => PageSectionPlacement::of((string) ($data['placement'] ?? ''))->value,
            'state' => (int) ($data['state'] ?? 0),
            'access' => $access > 0 ? $access : (int) Factory::getApplication()->get('access', 1),
            'publish_up' => $moment($data['publish_up'] ?? null),
            'publish_down' => $moment($data['publish_down'] ?? null),
            'with_subcategories' => (string) ($data['with_subcategories'] ?? '1') !== '0',
            'categories' => $ids($data['categories'] ?? []),
            'excluded' => $ids($data['excluded_categories'] ?? []),
            'title' => $text('title', $language),
            'body' => $text('body', $language),
            'default_title' => $text('title', $default),
            'default_body' => $text('body', $default),
        ];
    }

    /**
     * The answer: whether the product's page in the language tried shows the section to the visitor and why not; and,
     * only when it does, the section as it stands there (its title, and its body drawn), its methods, and the notes on
     * what the administrator does not draw. A section the page does not show has nothing under its reasons: its title
     * alone would read as if the page showed it.
     *
     *   shown                    -> reasons [], title, body, methods, notes
     *   not shown (no English)   -> reasons [It has no text in English, ...], title '', body '', methods [], notes []
     *   every placement          -> code {id, code, call}, and manual, whether it is placed Not shown automatically:
     *                               shown then says it applies
     *
     * @param DatabaseInterface $db The database.
     * @param array $section The section ({@see self::sectionOf()}).
     * @param int $itemId The product.
     * @param User $visitor The visitor ({@see SectionTrialVisitor::of()}).
     * @param string $visitorName The visitor in words: Not logged in, or the group's name.
     * @param string $language The language tried, lower-snake ({@see self::language()}).
     *
     * @return array{product: string, visitor: string, language: string, opened: bool, shown: bool, reasons: list<string>, title: string, body: string, methods: list<array{kind: string, name: string, shown: bool, reasons: list<string>}>, notes: list<string>, code: array{id: int, code: string, call: string}, manual: bool}
     *
     * @since  3.0.0
     */
    public static function run(DatabaseInterface $db, array $section, int $itemId, User $visitor, string $visitorName, string $language): array
    {
        $groups = PriceContext::customerGroups(customer: $visitor);
        $answer = [
            'product' => AdminItemModel::nameForStaff(itemId: $itemId),
            'visitor' => $visitorName,
            'language' => MultilingualHelper::languageName(langCode: $language),
            'opened' => false,
            'shown' => false,
            'reasons' => [],
            'title' => '',
            'body' => '',
            'methods' => [],
            'notes' => [],
            'code' => PageSectionRecords::printedBy(id: $section['id']),
            'manual' => !PageSectionPlacement::of($section['placement'])->drawnByItself(),
        ];

        $closed = self::productClosed(db: $db, itemId: $itemId, groups: $groups, visitorName: $visitorName, now: ActiveDateCondition::now(), language: $language);

        if ($closed !== []) {
            $answer['reasons'] = $closed;

            return $answer;
        }

        $answer['opened'] = true;
        $override = MultilingualHelper::getContentLanguageOverride();
        $pageProduct = PageProduct::get();

        // The page's own words (the methods' headings a section of {ashipping} alone is titled with, the blocks the
        // variables draw) are the storefront's; the administrator's are put back over them, so the answer's words, and
        // a key both catalogues carry, read as the administrator says them.
        $words = Factory::getApplication()->getLanguage();
        $words->load('com_alfa', JPATH_SITE);
        $words->load('com_alfa', JPATH_ADMINISTRATOR, null, true);

        // The page in the language tried, its content texts weighed as the storefront weighs them.
        MultilingualHelper::setContentLanguage($language);
        $storefront = MultilingualHelper::readAsStorefront(true);

        try {
            $item = self::item(itemId: $itemId, visitor: $visitor);
            PageProduct::set($item);

            $answer = self::judge(db: $db, section: $section, item: $item, visitor: $visitor, groups: $groups, language: $language, answer: $answer);
        } finally {
            PageProduct::set($pageProduct);
            MultilingualHelper::readAsStorefront($storefront);
            MultilingualHelper::setContentLanguage($override);
        }

        return $answer;
    }

    /**
     * Why the visitor cannot open the product's page at all, as the storefront's product model refuses it; empty when
     * he can: the product does not exist, is not published, its dates do not hold the moment, its access lists (its
     * own, else its main category's) do not admit him ({@see self::audienceRefusals()}), or none of its categories
     * opens to him while the Options hide such products (Products of an unpublished category).
     *
     * @param DatabaseInterface $db The database.
     * @param int $itemId The product.
     * @param list<int> $groups The visitor's user groups.
     * @param string $visitorName The visitor in words.
     * @param string $now The moment, UTC.
     * @param string $language The language tried, lower-snake: the main category's name is in it.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function productClosed(DatabaseInterface $db, int $itemId, array $groups, string $visitorName, string $now, string $language): array
    {
        $row = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['state', 'publish_up', 'publish_down']))
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $itemId, ParameterType::INTEGER),
        )->loadObject();

        if ($row === null) {
            return [Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_MISSING', $itemId)];
        }

        $start = self::moment($row->publish_up);
        $end = self::moment($row->publish_down);
        $closed = match (true) {
            (int) $row->state !== 1 => Text::_('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_UNPUBLISHED'),
            $start !== null && $start > $now => Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_NOT_STARTED', self::date($start)),
            $end !== null && $end < $now => Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_ENDED', self::date($end)),
            default => null,
        };

        if ($closed !== null) {
            return [$closed];
        }

        $policy = new CatalogAccessPolicy(userId: 0, groups: $groups, db: $db);
        $refused = self::audienceRefusals(db: $db, audience: $policy->itemAudience($itemId), visitorName: $visitorName, language: $language);

        if ($refused !== []) {
            return $refused;
        }

        return $policy->canSeeItem($itemId) ? [] : [Text::_('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_CATEGORIES_HIDDEN')];
    }

    /**
     * Why the product's access lists turn the visitor away, as the catalogue's rule decides it for him
     * ({@see CatalogAccessPolicy::itemAudience()}, the conditions its queries ask): for each list that does not admit
     * him, whose list it is (the product's own, or its main category's, by name) and whom it holds (the user groups by
     * title, the customers by name, a few, then how many more). Empty when both admit him.
     *
     *   own user groups Super Users, tried as Not logged in
     *     -> The product has its own user groups: Super Users. The visitor Not logged in is in none of them.
     *   no lists of its own, its main category Wholesale for six customers, tried as Registered
     *     -> The product follows the customers of its main category, Wholesale: Anna, Maria, Nikos and 3 more. The
     *        visitor Registered is not one of them.
     *
     * @param DatabaseInterface $db The database.
     * @param array{category: int, users: array{from: string, ids: list<int>, admits: bool}, groups: array{from: string, ids: list<int>, admits: bool}}|null $audience
     *                                                                                                                                                                 The product's audience for the visitor; null for a product that does not exist.
     * @param string $visitorName The visitor in words.
     * @param string $language The language tried, lower-snake: the main category's name is in it.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function audienceRefusals(DatabaseInterface $db, ?array $audience, string $visitorName, string $language): array
    {
        $reasons = [];

        foreach (['groups' => ['#__usergroups', 'title'], 'users' => ['#__users', 'name']] as $dimension => [$table, $column]) {
            $list = $audience[$dimension] ?? null;

            if ($list === null || $list['admits'] || $list['from'] === 'none') {
                continue;
            }

            $names = self::few(names: self::names(db: $db, table: $table, key: 'id', column: $column, ids: $list['ids']), ids: $list['ids']);
            $category = (int) $audience['category'];
            $categoryName = $list['from'] === 'category' ? self::list(self::categoryNames(db: $db, ids: [$category], language: $language), [$category]) : '';

            $reasons[] = match ($dimension . ' ' . $list['from']) {
                'groups category' => Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_CATEGORY_GROUPS', $categoryName, $names, $visitorName),
                'users category' => Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_CATEGORY_USERS', $categoryName, $names, $visitorName),
                'groups own' => Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_OWN_GROUPS', $names, $visitorName),
                default => Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_OWN_USERS', $names, $visitorName),
            };
        }

        return $reasons;
    }

    /**
     * Rows named for a sentence, in the order of their names: a few, then how many more (Anna, Maria, Nikos and 3
     * more); a row with no name by its number.
     *
     * @param array<int, string> $names The names by number.
     * @param list<int> $ids The numbers.
     *
     * @since  3.0.0
     */
    private static function few(array $names, array $ids): string
    {
        $named = array_map(static fn (int $id): string => ($names[$id] ?? '') !== '' ? $names[$id] : '#' . $id, $ids);
        sort($named, SORT_NATURAL | SORT_FLAG_CASE);
        $shown = implode(', ', \array_slice($named, 0, self::FEW));
        $more = \count($named) - self::FEW;

        return $more > 0 ? Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_MORE', $shown, $more) : $shown;
    }

    /**
     * The product as the storefront's product model reads it for the visitor: its categories, its own sections and the
     * methods its buy box offers him, each method of a block with core's row, as the page's view collects them
     * ({@see MethodSurfaces::collect()}), so a section that prints a whole block ({ashipping}) draws it as the page
     * does. No plugin draws its parts for it here (plugin.layouts off, no method's plugin asked): the trial asks what
     * the page shows of the section, not how the fields' and the methods' plugins draw the buy box.
     *
     * @param int $itemId The product.
     * @param User $visitor The visitor.
     *
     * @throws RuntimeException When the model cannot be made.
     *
     * @since  3.0.0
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

        // The methods' rows the page's view collects before its texts are drawn, each with its picture; the block's
        // layout draws nothing without them.
        $images = [];

        foreach ([ProductMethods::PAYMENT, ProductMethods::SHIPMENT] as $kind) {
            foreach (ProductMethods::of(kind: $kind, item: $item) as $method) {
                if (\is_object($method->image ?? null)) {
                    $images[$kind][(int) $method->id] = $method->image;
                }
            }
        }

        $item->surfaces = new SurfaceMap(MethodSurfaces::collect(
            item: $item,
            slots: (array) ($item->surfaces ?? []),
            images: $images,
            ask: static function (string $group, string $type, object $event): void {
            },
            sellsOnline: (bool) ($item->sellsOnline ?? true),
        )['slots']);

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
     * @param string $language The language tried, lower-snake.
     * @param array $answer The answer so far.
     *
     * @return array The answer.
     *
     * @since  3.0.0
     */
    private static function judge(DatabaseInterface $db, array $section, object $item, User $visitor, array $groups, string $language, array $answer): array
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

        $refusal = CategoryScope::sections()->refusalOf(record: $section, categoryIds: array_map('intval', array_keys((array) ($item->categories ?? []))));

        if ($refusal !== null && $refusal['excluded'] !== []) {
            $reasons[] = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_EXCLUDED', self::list(self::categoryNames(db: $db, ids: $refusal['excluded'], language: $language), $refusal['excluded']));
        } elseif ($refusal !== null) {
            $reasons[] = Text::sprintf($section['with_subcategories'] ? 'COM_ALFA_PAGESECTION_TRIAL_NOT_IN_BELOW' : 'COM_ALFA_PAGESECTION_TRIAL_NOT_IN', self::list(self::categoryNames(db: $db, ids: $refusal['named'], language: $language), $refusal['named']));
        }

        // A row of the product that replaces this section stands only where the section applies to the product's
        // categories: where it does not, the row neither shows nor hides anything, and the answer says so.
        if ($refusal !== null && self::replacedByProduct(item: $item, sectionId: $section['id'])) {
            $reasons[] = Text::_('COM_ALFA_PAGESECTION_TRIAL_REPLACEMENT_NOT_APPLYING');
        }

        $standing = PageSections::section(item: $item, general: $section);

        if ($standing === null) {
            $answer['reasons'] = $refusal === null ? [...$reasons, Text::_('COM_ALFA_PAGESECTION_TRIAL_HIDDEN')] : $reasons;

            return $answer;
        }

        // A section placed Not shown automatically is drawn as its code draws it: the section codes of its text taken out.
        $manual = !PageSectionPlacement::of($section['placement'])->drawnByItself();
        $raw = $manual ? TextTokens::strip(text: $standing['raw'], names: [TextTokens::SECTION]) : $standing['raw'];
        // Drawn, then settled as the page settles its output: the sign of a block the text printed goes
        // (PageSections::settle()); a section's text holds no place of the buy box, so nothing is added.
        $body = $raw === '' ? '' : PageSections::settle(
            output: TextVariables::prepare(text: $raw, context: TextVariables::PRODUCT_CONTEXT),
            item: $item,
            block: static fn (string $variable): string => '',
        );

        $reasons = [...$reasons, ...self::textReasons(
            language: $language,
            title: $standing['title'],
            hasText: $standing['raw'] !== '',
            shows: PageSections::shows(title: $standing['title'], body: $body),
            fallsBack: MultilingualHelper::contentTextFallsBack(),
            defaultHasText: ItemSections::hasContent([$section['default_body']]),
        )];

        $reasons = [...$reasons, ...SectionTemplateCheck::lines(gaps: SectionTemplateCheck::gaps(placements: [PageSectionPlacement::of($section['placement'])]))];

        $answer['shown'] = $reasons === [];
        $answer['reasons'] = $reasons;

        if (!$answer['shown']) {
            return $answer;
        }

        // A product's text that writes this section's code: the section is printed there, whatever its placement.
        foreach (self::codesOf(item: $item, section: $section) as $typed) {
            $answer['notes'][] = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_CODE_WRITTEN', $typed);
        }

        // Each section's code in the text that prints nothing, and why.
        foreach (TextTokens::of(text: $standing['raw'], names: [TextTokens::SECTION]) as $token) {
            $note = $manual
                ? Text::sprintf('COM_ALFA_PAGESECTION_CODE_NESTED', $token->typed)
                : self::codeNote(db: $db, item: $item, token: $token);

            if ($note !== '') {
                $answer['notes'][] = $note;
            }
        }

        if ($standing['source'] === 'product') {
            $answer['notes'][] = Text::_('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_TEXT');
        }

        $answer['title'] = $standing['title'];
        $answer['body'] = $body;
        $answer['methods'] = self::methods(db: $db, text: $standing['raw'], item: $item, visitor: $visitor, groups: $groups, language: $language);

        // The codes of the product taken out, a code no reader of Alfa Commerce draws here stays (an extension's own,
        // or a field of another product), so the note below names it with Joomla's plugin tags.
        $plain = TextVariables::strip(text: $standing['raw']);

        if (PluginTokens::holdsAny(html: $plain)) {
            $answer['notes'][] = Text::_('COM_ALFA_PAGESECTION_TRIAL_PLUGIN_TAGS');
        }

        return $answer;
    }

    /**
     * Whether the product has a row on its Sections tab that replaces this page section, to hide it or to show its own
     * title and text in its place.
     *
     * @param object $item The product, as the storefront reads it (sections).
     * @param int $sectionId The page section.
     *
     * @since  3.0.0
     */
    private static function replacedByProduct(object $item, int $sectionId): bool
    {
        foreach ((array) ($item->sections ?? []) as $row) {
            if ($sectionId > 0 && (int) (((object) $row)->{ItemSections::REPLACES} ?? 0) === $sectionId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Why the page leaves the section out for its texts, in the language tried, the texts weighed as the storefront
     * weighs them ({@see PageSections::section()}); empty when they show. In this order:
     *
     *   no text in that language (nor in the default one, where the Options show it for a missing translation)
     *     -> It has no text in English, so the page leaves it out.
     *        (and, the default language's text not standing in for it as the Options say: Its text in Greek does not
     *        stand in for it, as the Options say for a missing translation: Leave it empty.)
     *   no title, in that language nor in the default one, and a text that is not one variable alone
     *     -> It has no title in English nor in the shop's default language, Greek, ...
     *   a text whose variables show nothing on this product
     *     -> Its text shows nothing on this product: each variable in it has nothing to show here, ...
     *
     * @param string $language The language tried, lower-snake.
     * @param string $title The title the page names it with.
     * @param bool $hasText Whether a text stands for it in that language, as the storefront weighs them.
     * @param bool $shows Whether its text, drawn, shows something ({@see PageSections::shows()}).
     * @param bool $fallsBack Whether the default language's text stands in for a missing translation.
     * @param bool $defaultHasText Whether the section has a text in the default language.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function textReasons(string $language, string $title, bool $hasText, bool $shows, bool $fallsBack, bool $defaultHasText): array
    {
        $default = MultilingualHelper::getDefaultLanguageTag();
        $named = MultilingualHelper::languageName(langCode: $language);
        $other = $language !== $default;

        if (!$hasText) {
            if ($other && $fallsBack) {
                return [Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_NO_TEXT_EITHER', $named, MultilingualHelper::languageName(langCode: $default))];
            }

            $reasons = [Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_NO_TEXT', $named)];

            if ($other && $defaultHasText) {
                $reasons[] = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_NO_TEXT_OPTION', MultilingualHelper::languageName(langCode: $default), Text::_('COM_ALFA_CONFIG_MISSING_TEXT_TRANSLATION_EMPTY'));
            }

            return $reasons;
        }

        if ($title === '') {
            return [$other
                ? Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_NO_TITLE_EITHER', $named, MultilingualHelper::languageName(langCode: $default))
                : Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_NO_TITLE', $named)];
        }

        return $shows ? [] : [Text::_('COM_ALFA_PAGESECTION_TRIAL_EMPTY')];
    }

    /**
     * Why a section's code in a section's text prints nothing on this product, '' when it prints the section
     * ({@see PageSections::forCode()}), whatever its placement: no published section has the number or the key it
     * names, or the product no own section of that number; it does not apply to the product; the product hides it; or
     * it has nothing to show in the language tried.
     *
     *   {asection 12}, section 12 for other categories -> {asection 12} prints nothing on this product: that section does not apply to it, ...
     *
     * @param DatabaseInterface $db The database.
     * @param object $item The product as the page read it.
     * @param TextToken $token The code.
     *
     * @since  3.0.0
     */
    private static function codeNote(DatabaseInterface $db, object $item, TextToken $token): string
    {
        if (PageSections::forCode(item: $item, token: $token) !== null) {
            return '';
        }

        $typed = $token->typed;
        $named = $token->id > 0 ? (string) $token->id : $token->detail;

        // The product's own section of that number is there: it has nothing to show in this language.
        if (preg_match('/^own-(\d+)$/', $named, $own) === 1) {
            foreach ((array) ($item->sections ?? []) as $row) {
                $row = (object) $row;

                if ((int) ($row->{ItemSections::REPLACES} ?? 0) === 0 && (int) ($row->id ?? 0) === (int) $own[1]) {
                    return Text::sprintf('COM_ALFA_PAGESECTION_CODE_EMPTY', $typed);
                }
            }

            return Text::sprintf('COM_ALFA_PAGESECTION_CODE_UNKNOWN', $typed);
        }

        foreach (PageSectionRecords::published(db: $db) as $general) {
            if ($token->id > 0 ? $general['id'] !== $token->id : $general['key'] !== $token->detail) {
                continue;
            }

            if (!\in_array($general['id'], array_map(static fn (mixed $shown): int => (int) (((array) $shown)['id'] ?? 0), (array) ($item->pageSections ?? [])), true)) {
                return Text::sprintf('COM_ALFA_PAGESECTION_CODE_NOT_HERE', $typed);
            }

            foreach ((array) ($item->sections ?? []) as $row) {
                $row = (object) $row;

                if ((int) ($row->{ItemSections::REPLACES} ?? 0) === $general['id'] && !empty($row->{ItemSections::HIDDEN})) {
                    return Text::sprintf('COM_ALFA_PAGESECTION_CODE_HIDDEN', $typed);
                }
            }

            return Text::sprintf('COM_ALFA_PAGESECTION_CODE_EMPTY', $typed);
        }

        return Text::sprintf('COM_ALFA_PAGESECTION_CODE_UNKNOWN', $typed);
    }

    /**
     * The codes of this section that the product's own texts write, each once as typed: its description, its short
     * description and the texts of its own sections, by the section's number or its key; the section is printed where
     * each stands, whatever its placement. None for a section not saved.
     *
     * @param object $item The product as the page read it.
     * @param array $section The section tried ({@see self::sectionOf()}).
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function codesOf(object $item, array $section): array
    {
        if ($section['id'] <= 0) {
            return [];
        }

        $texts = [(string) ($item->full_desc ?? ''), (string) ($item->short_desc ?? '')];

        foreach ((array) ($item->sections ?? []) as $row) {
            $texts[] = (string) (((object) $row)->body ?? '');
        }

        $found = [];

        foreach ($texts as $text) {
            foreach (TextTokens::of(text: $text, names: [TextTokens::SECTION]) as $token) {
                if ($token->id === $section['id'] || ($token->detail !== '' && $token->detail === $section['key'])) {
                    $found[$token->typed] = true;
                }
            }
        }

        return array_keys($found);
    }

    /**
     * The methods the text names, each kind in turn: those the buy box shows, and why each other one is left out.
     *
     * @param DatabaseInterface $db The database.
     * @param string $text The text standing on the page.
     * @param object $item The product as the page read it.
     * @param User $visitor The visitor.
     * @param list<int> $groups The visitor's user groups.
     * @param string $language The language tried, lower-snake: the names of categories and manufacturers are in it.
     *
     * @return list<array{kind: string, name: string, shown: bool, reasons: list<string>}>
     *
     * @since  3.0.0
     */
    private static function methods(DatabaseInterface $db, string $text, object $item, User $visitor, array $groups, string $language): array
    {
        $out = [];
        $line = ProductMethods::line($item);

        foreach (SectionMethods::named(texts: [$text]) as $kind => $named) {
            $every = SectionMethods::read(db: $db, kind: $kind);
            $applying = ProductMethods::of(kind: $kind, item: $item);
            $ids = static fn (array $methods): array => array_map(static fn (object $method): int => (int) $method->id, $methods);
            $loaded = AlfaHelper::getPublishedMethods($kind);

            foreach ($named['all'] ? array_keys($every) : $named['ids'] as $id) {
                $method = $every[$id] ?? null;
                // A method named by its number shows while it applies, whatever its switch for the product page; one
                // the text names only with its kind shows while it is also in the block (set to show on the product
                // page).
                $byNumber = \in_array($id, $named['ids'], true);
                $shown = $ids($byNumber ? $applying : ProductMethods::inBlock($applying));

                if (\in_array($id, $shown, true)) {
                    $out[] = ['kind' => $kind, 'name' => (string) ($method['name'] ?? '#' . $id), 'shown' => true, 'reasons' => []];

                    continue;
                }

                $reasons = $method === null
                    ? [Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_MISSING')]
                    : self::methodReasons(db: $db, kind: $kind, method: $method, loaded: $loaded[$id] ?? null, line: $line, visitor: $visitor, groups: $groups, language: $language, switchCounts: !$byNumber);

                $out[] = ['kind' => $kind, 'name' => $method === null ? '#' . $id : $method['name'], 'shown' => false, 'reasons' => $reasons];
            }
        }

        return $out;
    }

    /**
     * Why the page leaves a method out: not published, its plugin off, not set to show on the product page (for a
     * method the text names only with its kind: one named by its number shows whatever that switch), then every reason
     * the one judge of the method lists gives, with the categories, manufacturers, groups and customers it names.
     *
     * @param DatabaseInterface $db The database.
     * @param string $kind payment or shipment.
     * @param array{id: int, name: string, published: bool, available: bool, show_on_product: bool} $method The method.
     * @param object|null $loaded The method as the storefront loads it (published, plugin on); null when it does not.
     * @param array{categories: int[], manufacturers: int[], shipments: int[], payments: int[]} $line The product.
     * @param User $visitor The visitor.
     * @param list<int> $groups The visitor's user groups.
     * @param string $language The language tried, lower-snake: the names of categories and manufacturers are in it.
     * @param bool $switchCounts Whether the method's switch for the product page is a reason: no for a method the text
     *                           names by its number.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function methodReasons(DatabaseInterface $db, string $kind, array $method, ?object $loaded, array $line, User $visitor, array $groups, string $language, bool $switchCounts = true): array
    {
        $reasons = [];

        if (!$method['published']) {
            $reasons[] = Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_UNPUBLISHED');
        }

        if (!$method['available']) {
            $reasons[] = Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_PLUGIN_OFF');
        }

        if ($switchCounts && !$method['show_on_product']) {
            $reasons[] = Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_NOT_SHOWN', Text::_('COM_ALFA_PAYMENTS_FORM_LBL_SHOW_ON_PRODUCT'));
        }

        if ($loaded !== null) {
            $codes = AlfaHelper::methodRefusals(method: $loaded, baseTable: $kind, lines: [$line], usergroups: $groups, userId: (int) $visitor->id);

            foreach ($codes as $code) {
                $reasons[] = self::refusalText(db: $db, kind: $kind, code: $code, method: $loaded, line: $line, language: $language);
            }
        }

        return $reasons === [] ? [Text::_('COM_ALFA_PAGESECTION_TRIAL_METHOD_NOT_OFFERED')] : $reasons;
    }

    /**
     * One reason of the judge of the method lists in words, with what the method names.
     *
     * @param DatabaseInterface $db The database.
     * @param string $kind 'payment' or 'shipment': a product's own list of that kind is the one that leaves it out.
     * @param string $code The reason ({@see AlfaHelper}::REFUSED_*).
     * @param object $method The method as the storefront loads it.
     * @param array{categories: int[], manufacturers: int[], shipments: int[], payments: int[]} $line The product.
     * @param string $language The language tried, lower-snake: the names of categories and manufacturers are in it.
     *
     * @since  3.0.0
     */
    private static function refusalText(DatabaseInterface $db, string $kind, string $code, object $method, array $line, string $language): string
    {
        $ids = static fn (mixed $list): array => array_values(array_filter(array_map('intval', explode(',', (string) $list)), static fn (int $id): bool => $id > 0));

        switch ($code) {
            case AlfaHelper::REFUSED_CATEGORIES:
                $why = MethodCategoryScope::of($method)->refusalOf($line['categories']);

                return $why['excluded'] !== []
                    ? Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_EXCLUDED', self::list(self::categoryNames(db: $db, ids: $why['excluded'], language: $language), $why['excluded']))
                    : Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_CATEGORIES', self::list(self::categoryNames(db: $db, ids: $why['served'], language: $language), $why['served']));

            case AlfaHelper::REFUSED_MANUFACTURERS:
                $manufacturers = $ids($method->manufacturers ?? '');

                return Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_MANUFACTURERS', self::list(self::translatedNames(db: $db, table: '#__alfa_manufacturers', key: 'id_manufacturer', ids: $manufacturers, language: $language), $manufacturers));

            case AlfaHelper::REFUSED_USERGROUPS:
                $usergroups = $ids($method->usergroups ?? '');

                return Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_GROUPS', self::list(self::names(db: $db, table: '#__usergroups', key: 'id', column: 'title', ids: $usergroups), $usergroups));

            case AlfaHelper::REFUSED_USERS:
                $users = $ids($method->users ?? '');

                return Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_METHOD_USERS', self::list(self::names(db: $db, table: '#__users', key: 'id', column: 'name', ids: $users), $users));

            case AlfaHelper::REFUSED_ITEM:
                return Text::_($kind === 'payment' ? 'COM_ALFA_PAGESECTION_TRIAL_PAYMENT_ITEM' : 'COM_ALFA_PAGESECTION_TRIAL_METHOD_ITEM');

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
     * @since  3.0.0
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
     * Names of records that have one in each language, the shop's categories and manufacturers, as the storefront names
     * them on a page in the language tried: each in that language, else, where it has none there, in the default
     * language. A name always falls back so, whatever the Options say for a missing translation of a text.
     *
     *   category 20, Δωροκάρτες in Greek, Gift cards in English, tried in Greek  -> [20 => 'Δωροκάρτες']
     *   category 21, no Greek name, Digital in English, tried in Greek           -> [21 => 'Digital']
     *
     * @param DatabaseInterface $db The database.
     * @param string $table The base of the language tables, #__alfa_categories.
     * @param string $key Its number's column.
     * @param list<int> $ids The numbers.
     * @param string $language The language tried, lower-snake.
     *
     * @return array<int, string>
     *
     * @since  3.0.0
     */
    private static function translatedNames(DatabaseInterface $db, string $table, string $key, array $ids, string $language): array
    {
        $named = [];

        foreach (array_unique([$language, MultilingualHelper::getDefaultLanguageTag()]) as $tag) {
            $missing = array_values(array_filter($ids, static fn (int $id): bool => ($named[$id] ?? '') === ''));

            if ($missing === []) {
                break;
            }

            $named += array_filter(self::names(db: $db, table: $table . '_' . $tag, key: $key, column: 'name', ids: $missing), static fn (string $name): bool => $name !== '');
        }

        return $named;
    }

    /**
     * The categories' names in the language tried, else in the default language ({@see self::translatedNames()}).
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $ids The categories.
     * @param string $language The language tried, lower-snake.
     *
     * @return array<int, string>
     *
     * @since  3.0.0
     */
    private static function categoryNames(DatabaseInterface $db, array $ids, string $language): array
    {
        return self::translatedNames(db: $db, table: '#__alfa_categories', key: 'id_category', ids: $ids, language: $language);
    }

    /**
     * Rows named, joined: each by its name, else by its number.
     *
     * @param array<int, string> $names The names by number.
     * @param list<int> $ids The numbers, in order.
     *
     * @since  3.0.0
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
     * @since  3.0.0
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
     * @since  3.0.0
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
     * @since  3.0.0
     */
    private static function date(string $utc): string
    {
        return (string) HTMLHelper::_('date', $utc, Text::_('DATE_FORMAT_LC2'));
    }
}
