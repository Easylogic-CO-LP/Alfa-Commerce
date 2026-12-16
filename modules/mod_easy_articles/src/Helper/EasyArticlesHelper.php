<?php

/**
 * @package    Easy Articles
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Easy\Module\EasyArticles\Site\Helper;

use Closure;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Categories\Categories;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\PageCache\IsExcludedEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Content\Site\Helper\RouteHelper;
use Joomla\Component\Content\Site\Model\ArticlesModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use LogicException;
use stdClass;
use Throwable;
use UnexpectedValueException;

defined('_JEXEC') or die;

/**
 * Resolves what an articles module shows and renders it.
 *
 * The module IS its tabs: each configured row is one listing of Joomla articles
 * with its own source, categories, order and size, shown as a grid or a slider;
 * one row renders as a plain list, several as a tab strip. The module never
 * queries articles itself: it declares a state on com_content's ArticlesModel (
 * categories, featured filter, ordering, or a ranked id list) and the model
 * applies publishing, access and language exactly as the site's own listings do.
 * The cards render through the module's `_card` layout, so a template override
 * restyles every card at once.
 *
 * @since  1.0.0
 */
final class EasyArticlesHelper
{
    public const SOURCE_ARTICLES = 'articles';
    public const SOURCE_FEATURED = 'featured';
    public const SOURCE_MOST_READ = 'most_read';
    public const SOURCE_RECENTLY_READ = 'recently_read';

    /**
     * @var string Session key of the visitor's recently read articles, shared by
     *             both article editions, so either reads what either recorded.
     * @since  1.0.0
     */
    public const READ_SESSION_KEY = 'easy.recently_read';

    /**
     * The one answer the page cache is given while a visitor's own list is shown ({@see self::keepPageOutOfPageCache()}).
     *
     * @since  2.2.1
     */
    private static ?Closure $keepOut = null;

    /**
     * Orderings the module may hand the model, keyed by the parameter value.
     * `random` is resolved to the database's own random function.
     *
     * @var array<string, array{0: string, 1: string}>
     * @since  1.0.0
     */
    public const ORDERINGS = [
        'a.publish_up DESC' => ['a.publish_up', 'DESC'],
        'a.publish_up ASC' => ['a.publish_up', 'ASC'],
        'a.modified DESC' => ['a.modified', 'DESC'],
        'a.title ASC' => ['a.title', 'ASC'],
        'a.title DESC' => ['a.title', 'DESC'],
        'a.ordering ASC' => ['a.ordering', 'ASC'],
        'a.ordering DESC' => ['a.ordering', 'DESC'],
        'fp.ordering ASC' => ['fp.ordering', 'ASC'],
        'random' => ['', ''],
    ];

    /**
     * @var string Group key prefix of a tab (followed by its row index).
     * @since  1.0.0
     */
    private const TAB_KEY = 'tab-';

    /**
     * @var string Ordering of a row that has none stored.
     * @since  1.0.0
     */
    private const DEFAULT_ORDERING = 'a.publish_up DESC';

    /**
     * @var int Size of a row that has none stored.
     * @since  1.0.0
     */
    private const DEFAULT_LIMIT = 8;

    /**
     * @var int Upper bound of the per-group limit parameter.
     * @since  1.0.0
     */
    private const LIMIT_MAX = 60;

    /**
     * @var int How many read articles the session keeps; the oldest drop off.
     * @since  1.0.0
     */
    private const READ_MAX = 24;

    /**
     * @var array<string, string> Resolved layout paths, one lookup per layout per request.
     * @since  1.0.0
     */
    private static array $layoutPaths = [];

    // Groups

    /**
     * The groups the module renders, in order: one per configured tab row the
     * visitor may see. With several tabs only the first non-empty one carries
     * articles; the rest are read and fetched when opened: a tab strip never
     * pays for cards nobody looks at. A group found empty on the way is dropped
     * rather than offered as a tab that opens on nothing.
     *
     * @param Registry $params Module parameters.
     * @param int $moduleId Module instance id.
     * @param string|null $onlyKey Resolve just this group, with its articles (the on-demand fetch).
     *
     * @return array<int, array{key: string, label: string, items: array|null, lazy: bool, first: bool, link: string, look: array}>
     *
     * @since  1.0.0
     */
    public static function getGroups(Registry $params, int $moduleId, ?string $onlyKey = null): array
    {
        $definitions = self::groupDefinitions($params);
        $lazy = $onlyKey === null && \count($definitions) > 1;
        $groups = [];
        $eagerDone = false;

        foreach ($definitions as $definition) {
            if ($onlyKey !== null && $onlyKey !== $definition['key']) {
                continue;
            }

            if ($lazy && $eagerDone) {
                $groups[] = $definition + ['items' => null, 'lazy' => true, 'first' => false];

                continue;
            }

            $items = self::cachedItems(
                moduleId:    $moduleId,
                params:      $params,
                categoryIds: $definition['categories'],
                source:      $definition['source'],
                limit:       $definition['limit'],
                ordering:    $definition['ordering'],
            );

            if ($items === [] && $onlyKey === null) {
                continue;
            }

            // The first group rendered with the page may hold the page's largest image.
            $groups[] = $definition + ['items' => $items, 'lazy' => false, 'first' => $onlyKey === null && !$eagerDone];
            $eagerDone = true;
        }

        return $groups;
    }

    /**
     * What each tab IS, before any article is read: key, label, categories,
     * source, order and size, its "view all" link and its own
     * card look.
     * Categories the visitor may not see are dropped here, so a tab never names
     * a restricted category; a tab whose every category is hidden is dropped
     * with them.
     *
     * @param Registry $params Module parameters.
     *
     * @return array<int, array{key: string, label: string, categories: int[], source: string, limit: int, ordering: string, link: string, look: array}>
     *
     * @since  1.0.0
     */
    private static function groupDefinitions(Registry $params): array
    {
        $definitions = [];

        foreach (self::tabRows($params) as $index => $row) {
            $names = [];

            foreach ($row['categories'] as $categoryId) {
                $name = self::categoryName($categoryId);

                if ($name !== null) {
                    $names[$categoryId] = $name;
                }
            }

            if ($row['categories'] !== [] && $names === []) {
                continue;
            }

            $visible = array_keys($names);

            $definitions[] = [
                'key' => self::TAB_KEY . $index,
                'label' => $row['label'] !== ''
                    ? Text::_($row['label'])
                    : ($names !== [] ? implode(', ', $names) : Text::_('MOD_EASY_ARTICLES_SOURCE_' . strtoupper($row['source']))),
                'categories' => $visible,
                'source' => $row['source'],
                'limit' => $row['limit'],
                'ordering' => $row['ordering'],
                'link' => $row['link'] ? self::viewAllUrl(source: $row['source'], categoryIds: $visible) : '',
                'look' => $row['look'],
            ];
        }

        return $definitions;
    }

    /**
     * Where "view all" of a tab leads: one category = that category's page; a
     * featured tab without categories = the featured articles page. Joomla has
     * no page listing several categories, the most read or a visitor's reading
     * history, so those link nowhere.
     *
     * @param string $source The tab's source.
     * @param int[] $categoryIds The tab's visible categories.
     *
     * @return string A routed URL, or '' when there is nowhere to go.
     *
     * @since  1.0.0
     */
    private static function viewAllUrl(string $source, array $categoryIds): string
    {
        if (\count($categoryIds) === 1) {
            $category = Categories::getInstance('Content')->get((int) $categoryIds[0]);

            return $category ? Route::_(RouteHelper::getCategoryRoute((int) $category->id, $category->language), false) : '';
        }

        if ($categoryIds === [] && $source === self::SOURCE_FEATURED) {
            return Route::_('index.php?option=com_content&view=featured', false);
        }

        return '';
    }

    // Articles

    /**
     * The articles of one group, read through com_content's listing model.
     *
     * Categories include their subcategories as deep as com_content's own
     * "Include Subcategories" option says. Recently read hands the model the
     * visitor's id list and restores its order afterwards, since the model
     * orders only by columns; most read orders by hits.
     *
     * @param int[] $categoryIds The tab's categories (empty = all).
     * @param string $source The tab's source (a SOURCE_* constant).
     * @param int $limit The tab's size.
     * @param string $ordering The tab's ordering (a key of ORDERINGS).
     *
     * @return object[] Articles, in display order.
     *
     * @since  1.0.0
     */
    public static function getItems(array $categoryIds, string $source, int $limit, string $ordering): array
    {
        $source = self::source($source);
        $limit = self::bounded($limit, 1, self::LIMIT_MAX);
        $ranked = $source === self::SOURCE_RECENTLY_READ ? self::recentlyReadIds() : null;

        if ($ranked === []) {
            return [];
        }

        $model = self::createModel();

        if ($categoryIds !== []) {
            $model->setState('filter.category_id', self::withSubcategories($categoryIds));
        }

        switch ($source) {
            case self::SOURCE_FEATURED:
                $model->setState('filter.featured', 'only');
                self::order($model, $ordering);
                break;

            case self::SOURCE_MOST_READ:
                $model->setState('list.ordering', 'a.hits');
                $model->setState('list.direction', 'DESC');
                break;

            case self::SOURCE_RECENTLY_READ:
                $model->setState('filter.article_id', $ranked);
                $model->setState('filter.article_id.include', true);
                self::order($model, self::DEFAULT_ORDERING);
                break;

            case self::SOURCE_ARTICLES:
            default:
                self::order($model, $ordering);
                break;
        }

        $model->setState('list.start', 0);
        $model->setState('list.limit', $ranked !== null ? 0 : $limit);

        try {
            $items = $model->getItems();
        } catch (Throwable $e) {
            self::logError('mod_easy_articles could not read articles: ' . $e->getMessage());

            return [];
        }

        if (!\is_array($items) || $items === []) {
            return [];
        }

        if ($ranked !== null) {
            $rank = array_flip($ranked);

            usort(
                $items,
                static fn (object $a, object $b): int =>
                    ($rank[(int) $a->id] ?? PHP_INT_MAX) <=> ($rank[(int) $b->id] ?? PHP_INT_MAX),
            );

            $items = \array_slice($items, 0, $limit);
        }

        return array_values($items);
    }

    /**
     * A tab's (or a block's) articles through Joomla's module cache, the way the
     * core articles module reads its list: the Advanced tab's Caching and Cache
     * Time decide, Global Configuration must have caching on, and a logged-in
     * visitor always reads fresh. What belongs to one visitor's session (recently
     * read) and a random order are never cached. A page that shows a visitor's
     * own recently read articles is never stored by Joomla's page cache either:
     * the next visitor would be shown them.
     *
     * @param int $moduleId Module instance id.
     * @param Registry $params Module parameters (owncache, cache_time).
     * @param int[] $categoryIds The categories (empty = all).
     * @param string $source The source (a SOURCE_* constant).
     * @param int $limit The size.
     * @param string $ordering The ordering (a key of ORDERINGS).
     *
     * @return object[] Articles, in display order.
     *
     * @since  1.0.0
     */
    public static function cachedItems(int $moduleId, Registry $params, array $categoryIds, string $source, int $limit, string $ordering): array
    {
        $recentlyRead = self::source($source) === self::SOURCE_RECENTLY_READ;

        if ($recentlyRead || $ordering === 'random') {
            $items = self::getItems(categoryIds: $categoryIds, source: $source, limit: $limit, ordering: $ordering);

            if ($items !== [] && $recentlyRead) {
                self::keepPageOutOfPageCache();
            }

            return $items;
        }

        $cache = new stdClass();
        $cache->cachemode = 'id';
        $cache->class = self::class;
        $cache->method = 'getItems';
        $cache->methodparams = [$categoryIds, $source, $limit, $ordering];
        // One entry per module and query; the cache keeps languages apart itself.
        $cache->modeparams = md5(serialize([$moduleId, $categoryIds, $source, $limit, $ordering]));

        // Joomla keeps the entry for the module's cache_time, and for the site's own cache time where the module holds
        // none (the copy the installer makes holds no settings): such a module keeps it for the manifest's default.
        $cacheParams = clone $params;
        $cacheParams->def('cache_time', 900);
        $items = ModuleHelper::moduleCache((object) ['id' => $moduleId, 'module' => 'mod_easy_articles'], $cacheParams, $cache);

        return \is_array($items) ? $items : [];
    }

    /**
     * This request's page is never stored in Joomla's System - Page Cache: the module answers the page cache's own
     * question, onPageCacheIsExcluded (asked after the page is drawn, before anything is stored), on the application's
     * dispatcher, with Joomla's classes alone, so it works wherever the module is installed. One answer per request,
     * however many lists ask. It keeps the page from being stored, never a page stored earlier from being served.
     *
     * @since  2.2.1
     */
    private static function keepPageOutOfPageCache(): void
    {
        $dispatcher = Factory::getApplication()->getDispatcher();
        $answer = self::$keepOut ??= static function (IsExcludedEvent $event): void {
            $event->addResult(true);
        };

        $dispatcher->removeListener('onPageCacheIsExcluded', $answer);
        $dispatcher->addListener('onPageCacheIsExcluded', $answer);
    }

    /**
     * A fresh listing model that reads nothing from the request: published,
     * visible to this visitor, in the page's language, without tags.
     *
     *
     * @since  1.0.0
     */
    private static function createModel(): ArticlesModel
    {
        $app = Factory::getApplication();
        // com_content's own Articles model, made by its MVC factory as its own listings make it.
        $content = $app->bootComponent('com_content');

        if (!$content instanceof MVCFactoryServiceInterface) {
            throw new UnexpectedValueException('com_content booted as ' . get_debug_type($content) . ', which has no MVC factory.');
        }

        $model = $content->getMVCFactory()->createModel('Articles', 'Site', ['ignore_request' => true]);

        if (!$model instanceof ArticlesModel) {
            throw new UnexpectedValueException(\sprintf('The model %s was asked for; %s came.', ArticlesModel::class, get_debug_type($model)));
        }

        // Under ignore_request populateState() never runs: the state is exactly
        // what is set here and by the caller. The page's language is the site's
        // language filter (the Language Filter plugin turns it on); no other
        // application has one, so there every language shows.
        $model->setState('params', clone ComponentHelper::getParams('com_content'));
        $model->setState('filter.published', 1);
        $model->setState('filter.access', true);
        $model->setState('filter.language', $app instanceof SiteApplication && $app->getLanguageFilter());
        $model->setState('load_tags', false);

        return $model;
    }

    /**
     * Apply one of the allowed orderings to the model; unknown values fall to newest first.
     *
     * @param ArticlesModel $model The listing model.
     * @param string $ordering A key of self::ORDERINGS.
     *
     *
     * @since  1.0.0
     */
    private static function order(ArticlesModel $model, string $ordering): void
    {
        if ($ordering === 'random') {
            $model->setState('list.ordering', Factory::getContainer()->get(DatabaseInterface::class)->createQuery()->rand());
            $model->setState('list.direction', '');

            return;
        }

        [$column, $direction] = self::ORDERINGS[$ordering] ?? self::ORDERINGS[self::DEFAULT_ORDERING];

        $model->setState('list.ordering', $column);
        $model->setState('list.direction', $direction);
    }

    /**
     * The categories with their subcategories, as deep as com_content's
     * "Include Subcategories" option allows (none, a number of levels, or all);
     * only published subcategories this visitor may see.
     *
     * @param int[] $categoryIds The chosen categories.
     *
     * @return int[]
     *
     * @since  1.0.0
     */
    private static function withSubcategories(array $categoryIds): array
    {
        $levels = (int) ComponentHelper::getParams('com_content')->get('show_subcategory_content', 0);

        if ($levels === 0) {
            return $categoryIds;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('sub.id'))
            ->from($db->quoteName('#__categories', 'sub'))
            ->join(
                'INNER',
                $db->quoteName('#__categories', 'this'),
                $db->quoteName('sub.lft') . ' > ' . $db->quoteName('this.lft') . ' AND ' . $db->quoteName('sub.rgt') . ' < ' . $db->quoteName('this.rgt'),
            )
            ->whereIn($db->quoteName('this.id'), $categoryIds)
            ->where($db->quoteName('sub.extension') . ' = ' . $db->quote('com_content'))
            ->where($db->quoteName('sub.published') . ' = 1')
            ->whereIn($db->quoteName('sub.access'), Factory::getApplication()->getIdentity()->getAuthorisedViewLevels());

        if ($levels > 0) {
            $query->where($db->quoteName('sub.level') . ' <= ' . $db->quoteName('this.level') . ' + :levels')
                ->bind(':levels', $levels, ParameterType::INTEGER);
        }

        try {
            $children = (array) $db->setQuery($query)->loadColumn();
        } catch (Throwable $e) {
            self::logError('mod_easy_articles could not read subcategories: ' . $e->getMessage());
            $children = [];
        }

        return array_values(array_unique(array_map('intval', array_merge($categoryIds, $children))));
    }

    /**
     * The application serving this web request: the document, the input and the session the module reads are a web
     * application's. The module runs only while one serves a page, the module's edit screen or a tab's fetch; anywhere
     * else this stops with an error that says so, instead of calling a method the application does not have.
     *
     * @param CMSApplicationInterface|null $app The application the caller holds (a dispatcher's), or null for Joomla's.
     *
     *
     * @throws LogicException When it is not a web application (a command-line run).
     *
     * @since  2.3.0
     */
    public static function webApplication(?CMSApplicationInterface $app = null): CMSWebApplicationInterface
    {
        $app ??= Factory::getApplication();

        if (!$app instanceof CMSWebApplicationInterface) {
            throw new LogicException('This runs while a web request is served; the application is ' . get_debug_type($app) . '.');
        }

        return $app;
    }

    // Recently read

    /**
     * Record the article on screen, if this page is one: its id moves to the
     * front of the visitor's session list. Joomla keeps no reading history, so
     * the article modules keep it, on the article pages they are published on.
     *
     *
     * @since  1.0.0
     */
    public static function recordRead(): void
    {
        $app = self::webApplication();
        $input = $app->getInput();

        if ($input->getCmd('option') !== 'com_content' || $input->getCmd('view') !== 'article') {
            return;
        }

        $id = $input->getInt('id', 0);

        if ($id <= 0) {
            return;
        }

        $ids = array_values(array_diff(self::readIds(), [$id]));
        array_unshift($ids, $id);

        $app->getSession()->set(self::READ_SESSION_KEY, \array_slice($ids, 0, self::READ_MAX));
    }

    /**
     * The visitor's recently read ids, most recent first, without the article
     * on screen, which a "recently read" strip on its own page must not repeat.
     *
     * @return int[]
     *
     * @since  1.0.0
     */
    private static function recentlyReadIds(): array
    {
        $input = Factory::getApplication()->getInput();
        $current = ($input->getCmd('option') === 'com_content' && $input->getCmd('view') === 'article')
            ? $input->getInt('id', 0)
            : 0;

        $ids = self::readIds();

        return $current > 0 ? array_values(array_diff($ids, [$current])) : $ids;
    }

    /**
     * The recorded ids, most recent first.
     *
     * @return int[]
     *
     * @since  1.0.0
     */
    private static function readIds(): array
    {
        $app = self::webApplication();

        $ids = $app->getSession()->get(self::READ_SESSION_KEY, []);

        return array_values(array_filter(array_map('intval', (array) $ids)));
    }

    // Rendering

    /**
     * Render one group (a grid or a slider of cards) through the module's group
     * layout, template overrides included. Used by the page render and by the
     * on-demand tab fetch alike, so both produce the same markup. A tab with its
     * own card look hands it to its cards here.
     *
     * @param object $module The module instance (id, params, layout).
     * @param Registry $params Module parameters.
     * @param array $group A group as getGroups() builds it, with its articles.
     *
     *
     * @since  1.0.0
     */
    public static function renderGroup(object $module, Registry $params, array $group): string
    {
        $path = self::layoutPath($params, '_group');

        if ($path === '') {
            return '';
        }

        $moduleId = (int) $module->id;
        $display = self::displayOptions($params);
        // The tab: the module's settings, then its own, a grid or a slider, the slider's
        // settings on every screen, and its cards, named after their place.
        $screens = Screens::of($params);
        $resolved = CardLook::resolve(levels: [$display['level'], $group['look'] ?? []], screens: $screens);
        $display['mode'] = $resolved['']['display'];
        $display['bands'] = CardLook::bands(resolved: $resolved, screens: $screens);
        $display['card'] = CardLook::shown($resolved) + ['place' => $moduleId . '-' . $group['key']];

        ob_start();

        try {
            include $path;

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Render one article card through the module's `_card` layout.
     *
     * @param object $article An article from getItems().
     * @param Registry $params Module parameters (the layout choice).
     * @param array $card The card of its place (card()).
     * @param bool $eager Load the image with the page: the first card of the page's first group.
     *
     *
     * @since  1.0.0
     */
    public static function renderCard(object $article, Registry $params, array $card, bool $eager = false): string
    {
        $path = self::layoutPath($params, '_card');

        if ($path === '') {
            return '';
        }

        $view = self::cardData($article, $card);

        ob_start();

        try {
            include $path;

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * What a card shows, prepared for the layout: link, image with its intrinsic
     * size, date, category, author, a plain-text teaser and the data attributes
     * of its look.
     *
     * The image source is made root-relative: a tab fetched on demand is JSON, which
     * the SEF plugin never rewrites, so a relative path would break on nested URLs.
     *
     * @param object $article An article from getItems().
     * @param array $card Card options.
     *
     * @return array{title: string, link: string, image: array{src: string, alt: string, width: int, height: int}|null, date: array{iso: string, text: string}|null, category: string, author: string, intro: string, attributes: string}
     *
     * @since  1.0.0
     */
    public static function cardData(object $article, array $card): array
    {
        $image = null;

        if ($card['image'] !== 'none') {
            $images = json_decode((string) ($article->images ?? ''), true) ?: [];
            $keys = $card['image'] === 'full' ? ['image_fulltext'] : ['image_intro', 'image_fulltext'];

            foreach ($keys as $key) {
                $src = trim((string) ($images[$key] ?? ''));

                if ($src === '') {
                    continue;
                }

                $clean = HTMLHelper::_('cleanImageURL', $src);
                $url = (string) $clean->url;

                if (!preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|/)#i', $url)) {
                    $url = Uri::root(true) . '/' . $url;
                }

                $image = [
                    'src' => $url,
                    // The title beside it names the card; an image without its own text is decorative.
                    'alt' => trim((string) ($images[$key . '_alt'] ?? '')),
                    'width' => (int) $clean->attributes['width'],
                    'height' => (int) $clean->attributes['height'],
                ];

                break;
            }
        }

        $intro = '';

        if ($card['showIntro'] && $card['intro'] > 0) {
            // Plain text: no markup to break when cut, no plugin tags left behind.
            $text = preg_replace('/\{[a-z][^{}]*\}/i', '', strip_tags((string) ($article->introtext ?? ''))) ?? '';
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            $intro = $text !== '' ? (string) HTMLHelper::_('string.truncate', $text, $card['intro'], true, false) : '';
        }

        $published = (string) ($article->publish_up ?? '');

        return [
            'title' => (string) $article->title,
            'link' => Route::_(RouteHelper::getArticleRoute($article->id . ':' . $article->alias, (int) $article->catid, $article->language), false),
            'image' => $image,
            'date' => $card['date'] && $published !== ''
                ? ['iso' => HTMLHelper::_('date', $published, 'c'), 'text' => HTMLHelper::_('date', $published, Text::_('DATE_FORMAT_LC3'))]
                : null,
            'category' => $card['category'] ? (string) ($article->category_title ?? '') : '',
            'author' => $card['author'] ? (string) ($article->author ?? '') : '',
            'intro' => $intro,
            'attributes' => ($card['place'] ?? '') !== '' ? ' data-look="' . htmlspecialchars((string) $card['place'], ENT_QUOTES, 'UTF-8') . '"' : '',
        ];
    }

    /**
     * The module's own settings (CardLook), on each of its screens: how a
     * tab shows its cards (a grid or a slider, its columns or cards per view, its gap)
     * and how the cards look. A tab lays its own over them.
     *
     * @param Registry $params Module parameters.
     *
     * @return array{level: array{base: array, bp: array}}
     *
     * @since  1.0.0
     */
    public static function displayOptions(Registry $params): array
    {
        return ['level' => CardLook::level($params->toArray())];
    }

    /**
     * The card rules of a module instance (CardLook::css): one place per tab, fetched
     * yet or not, so a tab opened later finds its rules in the page.
     *
     * @param int $moduleId Module instance id.
     * @param Registry $params Module parameters.
     * @param array $groups The module's groups (getGroups()).
     *
     * @return string CSS.
     *
     * @since  1.0.0
     */
    public static function lookCss(int $moduleId, Registry $params, array $groups): string
    {
        $level = self::displayOptions($params)['level'];
        $screens = Screens::of($params);
        $places = [];

        foreach ($groups as $group) {
            $places[$moduleId . '-' . $group['key']] = CardLook::resolve(levels: [$level, $group['look'] ?? []], screens: $screens);
        }

        return CardLook::css(places: $places, screens: $screens);
    }

    /**
     * The per-instance CSS of the grids: every tab's gap and columns, then what changes on
     * each of the module's other screens (per tab, since a tab may set its own).
     *
     * @param int $moduleId Module instance id.
     * @param Registry $params Module parameters.
     * @param array $groups The module's groups (getGroups()).
     *
     * @return string CSS.
     *
     * @since  1.0.0
     */
    public static function responsiveCss(int $moduleId, Registry $params, array $groups): string
    {
        $level = self::displayOptions($params)['level'];
        $screens = Screens::of($params);
        $rules = [];

        foreach ($groups as $group) {
            // The child combinator: a panel of this module's own, never one of a module nested inside it.
            $selector = '.mod-easy-articles-' . $moduleId . ' > [data-panel="' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $group['key']) . '"]';
            $resolved = CardLook::resolve(levels: [$level, $group['look'] ?? []], screens: $screens);
            $declared = [];

            foreach ($screens as $screen) {
                $there = $resolved[$screen['key']];
                $now = ['--mod-easy-articles-gap' => (int) $there['gap'] . 'px', '--mod-easy-articles-columns' => (string) (int) $there['columns']];
                $rule = '';

                foreach (array_diff_assoc($now, $declared[$screen['parent']] ?? []) as $property => $value) {
                    $rule .= $property . ':' . $value . ';';
                }

                // Tabs that say the same share the rule.
                if ($rule !== '') {
                    $rules[$screen['key']][rtrim($rule, ';')][] = $selector;
                }

                $declared[$screen['key']] = $now;
            }
        }

        $out = '';

        foreach ($screens as $screen) {
            $css = '';

            foreach ($rules[$screen['key']] ?? [] as $body => $selectors) {
                $css .= implode(',', $selectors) . '{' . $body . '}';
            }

            $out .= Screens::onwards($screen, $css);
        }

        return $out;
    }

    /**
     * The per-instance CSS of the sliders: the arrows and the dots are hidden on each screen a slider lists as going
     * without them (the slider's layout). The same for every slider of the module, fetched yet or not, and for no
     * other module's. A module with no other screens draws neither where they are not wanted.
     *
     * @param int $moduleId Module instance id.
     * @param Registry $params Module parameters.
     *
     * @return string CSS.
     *
     * @since  3.0.0
     */
    public static function sliderCss(int $moduleId, Registry $params): string
    {
        $screens = Screens::of($params);

        if (\count($screens) === 1 || !self::usesSlider($params)) {
            return '';
        }

        // A slider is this module's by its cards: one of a module nested inside it has others.
        $rule = '.mod-easy-articles-' . $moduleId . '[data-mod-easy-articles] .slider[data-no-%s~="%s"]:where(:has([data-look^="' . $moduleId . '-"])) > %s';
        $out = '';

        foreach ($screens as $screen) {
            $name = $screen['key'] === '' ? 'desktop' : $screen['key'];
            $out .= Screens::alone($screen, sprintf($rule, 'arrows', $name, '.arrow') . ',' . sprintf($rule, 'dots', $name, '.dots') . '{display:none}');
        }

        return $out;
    }

    /**
     * Whether any tab is a slider: decides whether the slider library is
     * loaded with the page. A tab still to be fetched counts, since it will be.
     *
     * @param Registry $params Module parameters.
     *
     *
     * @since  1.0.0
     */
    public static function usesSlider(Registry $params): bool
    {
        $level = self::displayOptions($params)['level'];

        foreach (self::tabRows($params) as $row) {
            if (CardLook::resolve(levels: [$level, $row['look']], screens: [Screens::ALL])['']['display'] === 'slider') {
                return true;
            }
        }

        return false;
    }

    /**
     * The on-demand tab endpoint for a module instance; the script appends the group key.
     *
     * @param int $moduleId Module instance id.
     *
     * @return string A rooted, SEF-aware URL.
     *
     * @since  1.0.0
     */
    public static function lazyUrl(int $moduleId): string
    {
        return Route::_(
            'index.php?option=com_ajax&module=easy_articles&method=getTab&format=json&module_id=' . $moduleId,
            false,
        );
    }

    /**
     * A layout file of this module for the instance's chosen layout, template
     * overrides first; resolved once per request.
     *
     * @param Registry $params Module parameters.
     * @param string $suffix The sub-layout suffix, e.g. `_card`.
     *
     * @return string The path, or '' when no such layout exists.
     *
     * @since  1.0.0
     */
    private static function layoutPath(Registry $params, string $suffix): string
    {
        $name = (string) $params->get('layout', 'default') . $suffix;

        if (!isset(self::$layoutPaths[$name])) {
            $path = ModuleHelper::getLayoutPath('mod_easy_articles', $name);
            self::$layoutPaths[$name] = is_file($path) ? $path : '';
        }

        return self::$layoutPaths[$name];
    }

    // On-demand tab (com_ajax)

    /**
     * AJAX endpoint: render one group of a published module instance and return
     * it as JSON. The instance is resolved by id and gated by its access level,
     * so a tab can only ever show what the page itself would.
     *
     *
     * @since  1.0.0
     */
    public function getTabAjax(): void
    {
        $app = Factory::getApplication();
        $input = $app->getInput();

        header('Content-Type: application/json');

        $app->getLanguage()->load('mod_easy_articles', JPATH_SITE);

        $moduleId = self::requestValue(input: $input, name: 'module_id', filter: 'int', default: 0);
        $key = self::requestValue(input: $input, name: 'tab', filter: 'cmd', default: '');

        if ($moduleId === null || $key === null) {
            self::refuseRequestValue();

            return;
        }

        $module = self::loadModule((int) $moduleId);

        if (!$module || $key === '') {
            echo new JsonResponse(null, Text::_('MOD_EASY_ARTICLES_ERROR_NOT_FOUND'), true);
            $app->close();
        }

        $params = new Registry($module->params);
        $groups = self::getGroups(params: $params, moduleId: $moduleId, onlyKey: $key);
        $group = $groups[0] ?? ['key' => $key, 'label' => '', 'items' => [], 'lazy' => false, 'first' => false, 'link' => '', 'look' => []];

        echo new JsonResponse(['html' => self::renderGroup(module: $module, params: $params, group: $group)]);

        $app->close();
    }

    /**
     * A published site instance of this module the current visitor may see.
     *
     * @param int $moduleId Module instance id.
     *
     * @return object|null id, module, params, or null.
     *
     * @since  1.0.0
     */
    private static function loadModule(int $moduleId): ?object
    {
        if ($moduleId <= 0) {
            return null;
        }

        $app = Factory::getApplication();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $levels = array_map('intval', (array) $app->getIdentity()->getAuthorisedViewLevels());
        $now = Factory::getDate()->toSql();

        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'module', 'params']))
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('module') . ' = ' . $db->quote('mod_easy_articles'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('client_id') . ' = 0')
            ->where('(' . $db->quoteName('publish_up') . ' IS NULL OR ' . $db->quoteName('publish_up') . ' <= :up)')
            ->where('(' . $db->quoteName('publish_down') . ' IS NULL OR ' . $db->quoteName('publish_down') . ' >= :down)')
            ->bind(':id', $moduleId, ParameterType::INTEGER)
            ->bind(':up', $now, ParameterType::STRING)
            ->bind(':down', $now, ParameterType::STRING);

        if ($levels !== []) {
            $query->whereIn($db->quoteName('access'), $levels);
        }

        return $db->setQuery($query)->loadObject() ?: null;
    }

    // Parameter readers

    /**
     * A row's source, defaulting to plain articles.
     *
     * @param string $source The stored value.
     *
     * @return string One of the SOURCE_* constants.
     *
     * @since  1.0.0
     */
    private static function source(string $source): string
    {
        return \in_array($source, [
            self::SOURCE_ARTICLES,
            self::SOURCE_FEATURED,
            self::SOURCE_MOST_READ,
            self::SOURCE_RECENTLY_READ,
        ], true) ? $source : self::SOURCE_ARTICLES;
    }

    /**
     * The tab rows, normalised: label, source, category ids, ordering, size,
     * its link and its own card
     * look (none while it follows the module). Row order is tab order.
     *
     * @param Registry $params Module parameters.
     *
     * @return array<int, array{label: string, source: string, categories: int[], limit: int, ordering: string, link: bool, look: array{base: array, bp: array}}>
     *
     * @since  1.0.0
     */
    private static function tabRows(Registry $params): array
    {
        $rows = [];

        foreach ((array) $params->get('tabs', []) as $row) {
            $row = (array) $row;
            $ordering = (string) ($row['ordering'] ?? '');

            $rows[] = [
                'label' => trim((string) ($row['label'] ?? '')),
                'source' => self::source((string) ($row['source'] ?? '')),
                'categories' => array_values(array_unique(array_filter(array_map('intval', (array) ($row['categories'] ?? []))))),
                'limit' => self::bounded($row['limit'] ?? self::DEFAULT_LIMIT, 1, self::LIMIT_MAX),
                'ordering' => isset(self::ORDERINGS[$ordering]) ? $ordering : self::DEFAULT_ORDERING,
                'link' => (bool) ($row['show_link'] ?? false),
                'look' => CardLook::level($row),
            ];
        }

        return $rows;
    }

    /**
     * A category's title, or null when this visitor may not see it
     * (unpublished, or outside their access levels).
     *
     * @param int $categoryId Category id.
     *
     *
     * @since  1.0.0
     */
    private static function categoryName(int $categoryId): ?string
    {
        $category = Categories::getInstance('Content')->get($categoryId);

        return $category ? (string) $category->title : null;
    }

    /**
     * An integer parameter clamped to a range.
     *
     * @param mixed $value The stored value.
     * @param int $min Lower bound.
     * @param int $max Upper bound.
     *
     *
     * @since  1.0.0
     */
    private static function bounded(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }

    /**
     * One value of the request, through Joomla's filter, or null when the request sends a list in its place: a
     * list handed on to a typed parameter fails with an error page that names a file of the site, so it is refused
     * before any use.
     *
     * @param Input $input The request.
     * @param string $name The value's name.
     * @param string $filter Joomla's filter: int, cmd or string.
     * @param int|string $default The value when the request carries none.
     *
     * @since  2.2.1
     */
    private static function requestValue(Input $input, string $name, string $filter, int|string $default): mixed
    {
        if (\is_array($input->get($name, null, 'raw'))) {
            return null;
        }

        return $input->get($name, $default, $filter);
    }

    /**
     * Write an error line to the module's own log file (administrator/logs/mod_easy_articles.php). The module registers
     * its category itself, each time before it writes: no other extension knows it, and the page and the tab asked for
     * on demand reach this line alike. Registering again with the same options is one registration.
     *
     * @param string $message The line.
     *
     * @since  2.3.0
     */
    private static function logError(string $message): void
    {
        Log::addLogger(['text_file' => 'mod_easy_articles.php'], Log::ALL, ['mod_easy_articles']);
        Log::add($message, Log::ERROR, 'mod_easy_articles');
    }

    /**
     * Answer a request that sent a list where one value is expected: 400, with this module's sentence and no file of the
     * site named.
     *
     * @since  2.2.1
     */
    private static function refuseRequestValue(): void
    {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo new JsonResponse(null, Text::_('MOD_EASY_ARTICLES_ERROR_REQUEST_VALUE'), true);
        Factory::getApplication()->close();
    }
}
