<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaSearch\Site\Helper;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Search\CatalogSearchHit;
use Alfa\Component\Alfa\Administrator\Service\Search\CatalogSearchRequest;
use Alfa\Component\Alfa\Administrator\Service\Search\CatalogSearchResults;
use Alfa\Component\Alfa\Administrator\Service\Search\CatalogSearchService;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchEntity;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchSuggestion;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Response\JsonResponse;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Throwable;

\defined('_JEXEC') or die;

/**
 * AJAX transport for mod_alfa_search.
 *
 * TRANSPORT AND PRESENTATION ONLY. Searching the catalogue is a component capability
 * ({@see CatalogSearchService}): this class maps THIS module's parameters onto a request,
 * renders THIS module's layout, and speaks HTTP. That split is what lets a second
 * presentation package (another search module) and the storefront filter
 * input offer the same search without reimplementing it or reaching into this module.
 *
 * Reached by convention, not by a reference: `com_ajax` resolves
 * `option=com_ajax&module=alfa_search&method=get` to `getAjax()` on this class. Grep will
 * therefore never show a caller; renaming or moving it breaks the endpoint silently.
 *
 * @since  1.0.0
 */
class AlfaSearchHelper
{
    /**
     * Maximum execution time in seconds
     */
    private const MAX_EXECUTION_TIME = 25;

    /**
     * Answer a search as the shopper types, with the settings of the module that asks. A refusal is answered in its own
     * sentence, with its own status, and is no error; a failure is answered in plain words and its reason is logged.
     *
     * @return void
     * @since  1.0.0
     */
    public static function getAjax()
    {
        try {
            // Set the execution time limit to prevent server hanging
            @set_time_limit(self::MAX_EXECUTION_TIME);

            $app = Factory::getApplication();
            $app->getLanguage()->load('mod_alfa_search', JPATH_SITE);

            $params = self::instanceParams((int) self::requestValue(input: $app->getInput(), name: 'module_id', filter: 'int', default: 0));
            $query = self::requestValue(input: $app->getInput(), name: 'query', filter: 'string', default: '');
            $keyword = self::getAndValidateKeyword((string) $query, $params);

            $results = CatalogSearchService::create()->search(
                self::request(keyword: $keyword, lang: $app->getLanguage()->getTag(), params: $params),
            );

            self::renderAndSend($keyword, $results, $params);
        } catch (RefusedException $e) {
            self::sendError($e->refusal->sentence, $e->refusal->status);
        } catch (Throwable $e) {
            self::logError('AJAX request failed', [
                'message' => ErrorText::of($e),
                'code' => $e->getCode(),
            ]);
            self::sendError(Text::_('MOD_ALFA_SEARCH_ERROR_GENERAL'), 500);
        }
    }

    /**
     * The settings of the module that asks, read by its id among the published ones this visitor may see, whatever page
     * it is assigned to: the request names no page. A request that names none, as a template's own layout may send it,
     * has the settings of the first search module Joomla gives it, or the default ones.
     *
     * @param int $moduleId The module's id, 0 when the request names none.
     *
     * @throws RefusedException When the id is no such module.
     *
     * @since  3.0.0
     */
    private static function instanceParams(int $moduleId): Registry
    {
        if ($moduleId === 0) {
            return new Registry(ModuleHelper::getModule('mod_alfa_search')->params ?? '');
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $now = Factory::getDate()->toSql();
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__modules'))
            ->where([
                $db->quoteName('id') . ' = :id',
                $db->quoteName('module') . ' = ' . $db->quote('mod_alfa_search'),
                $db->quoteName('published') . ' = 1',
                $db->quoteName('client_id') . ' = 0',
                '(' . $db->quoteName('publish_up') . ' IS NULL OR ' . $db->quoteName('publish_up') . ' <= :up)',
                '(' . $db->quoteName('publish_down') . ' IS NULL OR ' . $db->quoteName('publish_down') . ' >= :down)',
            ])
            ->bind(':id', $moduleId, ParameterType::INTEGER)
            ->bind([':up', ':down'], $now)
            ->whereIn($db->quoteName('access'), array_map('intval', Factory::getApplication()->getIdentity()->getAuthorisedViewLevels()));
        $params = $db->setQuery($query)->loadResult();

        if ($params === null) {
            throw RefusedException::notFound(code: 'module_not_found', sentence: Text::_('MOD_ALFA_SEARCH_ERROR_MODULE_NOT_FOUND'));
        }

        return new Registry($params);
    }

    /**
     * Map this module's parameters onto a component search request.
     *
     * The mapping is explicit rather than a factory on the request, so the component never
     * has to know that a parameter called `show_categories` exists anywhere.
     *
     * `withLayouts: false` keeps this a data-only lookup: the dropdown shows name, sku and
     * price, so rendering item-field selectors and cart layouts would be work thrown away.
     * A results page that renders add-to-cart controls passes true. `withImage: true` loads
     * each product's media as the catalogue's cards read it (the shop's placeholder for a
     * product with none, when the shop shows one), so a result shows the product's picture.
     *
     * @param string $keyword Validated keyword.
     * @param string $lang Current language tag.
     * @param Registry $params Module parameters.
     *
     *
     * @since  2.0.0
     */
    private static function request(string $keyword, string $lang, Registry $params): CatalogSearchRequest
    {
        return new CatalogSearchRequest(
            keyword: $keyword,
            lang: $lang,
            withCategories: (bool) $params->get('show_categories', 0),
            categoryLimit: (int) $params->get('categories_limit', 6),
            withManufacturers: (bool) $params->get('show_manufacturers', 0),
            manufacturerLimit: (int) $params->get('manufacturers_limit', 6),
            withSuggestions: (bool) $params->get('show_suggestions', 1),
            suggestionLimit: max(1, (int) $params->get('suggestions_limit', 8)),
            withLayouts: false,
            withImage: true,
        );
    }

    /**
     * Get and validate search keyword
     *
     * The MINIMUM is this module's call (a dropdown that fires on one character is noise),
     * so it is enforced here. The hard upper ceiling is the component's, because it exists
     * to protect the server rather than to shape the UX, but it is still reported with
     * this module's own message.
     *
     * @param string $query The request's query, one value.
     * @param Registry $params Module parameters
     *
     * @return string Validated keyword
     * @throws RefusedException
     * @since  1.0.0
     */
    private static function getAndValidateKeyword(string $query, Registry $params): string
    {
        $keyword = CatalogSearchService::sanitize($query);

        // FLOOR OF TWO, whatever the merchant configured: the search service refuses a
        // keyword below its own minimum outright (one character is a search intent it
        // cannot yet answer honestly, and answering it with the unfiltered catalogue was
        // the defect that closed the question). A module set to 1 would accept the
        // keystroke here and then have nothing to show for it, so the too-short message
        // is the truthful answer rather than an empty dropdown.
        $minCharacters = max(2, (int) $params->get('minCharacters', 2));

        if (empty($keyword)) {
            throw self::refused(code: 'keyword_empty', sentence: Text::_('MOD_ALFA_SEARCH_ERROR_EMPTY'));
        }

        if (mb_strlen($keyword) < $minCharacters) {
            throw self::refused(code: 'keyword_short', sentence: Text::sprintf('MOD_ALFA_SEARCH_ERROR_TOO_SHORT', $minCharacters));
        }

        if (mb_strlen($keyword) > CatalogSearchService::MAX_KEYWORD_LENGTH) {
            throw self::refused(code: 'keyword_long', sentence: Text::_('MOD_ALFA_SEARCH_ERROR_TOO_LONG'));
        }

        return $keyword;
    }

    /**
     * A request the module does not answer, as a refusal with status 400.
     *
     * @param string $code The stable code.
     * @param string $sentence What the shopper reads.
     *
     * @since  3.0.0
     */
    private static function refused(string $code, string $sentence): RefusedException
    {
        return new RefusedException(new Refusal(code: $code, sentence: $sentence, status: 400));
    }

    /**
     * Render layout and send JSON response
     *
     * @param string $keyword Search keyword
     * @param CatalogSearchResults $results Search results
     * @param Registry $params Module parameters
     *
     * @since  1.0.0
     */
    private static function renderAndSend(string $keyword, CatalogSearchResults $results, Registry $params): void
    {
        try {
            // The result layout as Joomla finds a module's layout: the active template's
            // html/mod_alfa_search/result.php when there is one, else the module's own.
            $path = ModuleHelper::getLayoutPath('mod_alfa_search', 'result');
            $layout = new FileLayout(basename($path, '.php'), \dirname($path));

            // THIS MODULE'S WIRE AND MARKUP ARE ITS OWN MINI-CONTRACT and deliberately did
            // NOT adopt the typed shapes when the service did: the layout keeps rendering
            // the models' rows and the wire keeps plain suggestion strings, byte-identical
            // to what shipped. The typed result is unwrapped here, at the presentation
            // boundary, which is exactly where entity-specific rendering belongs.
            $rowsFor = static fn (SearchEntity $entity): array => array_map(
                static fn (CatalogSearchHit $hit): object => $hit->row,
                $results->section($entity)->hits ?? [],
            );

            $suggestionTexts = array_map(
                static fn (SearchSuggestion $suggestion): string => $suggestion->text,
                array_values($results->suggestions),
            );

            $html = $layout->render([
                'params' => $params,
                'products' => $rowsFor(SearchEntity::ITEM),
                'categories' => $rowsFor(SearchEntity::CATEGORY),
                'manufacturers' => $rowsFor(SearchEntity::MANUFACTURER),
                'suggestions' => $suggestionTexts,
                // The products' search could not read every product while the shop builds its search index.
                'partial' => $results->partial,
            ]);

            $totalCount = $results->total();

            $data = [
                'query' => $keyword,
                'html' => $html,
                'count' => $totalCount,
                'suggestions' => $suggestionTexts,
            ];

            header('Content-Type: application/json; charset=utf-8');

            $message = $totalCount > 0
                ? Text::sprintf('MOD_ALFA_SEARCH_SUCCESS_COUNT', $totalCount)
                : Text::_('MOD_ALFA_SEARCH_NO_RESULTS');

            $response = new JsonResponse($data, $message, false);
            echo $response;

            Factory::getApplication()->close();
        } catch (Throwable $e) {
            // A template override renders here too: an Error it raises is answered as the module's own error.
            self::logError('Render failed', ['error' => ErrorText::of($e)]);
            self::sendError(Text::_('MOD_ALFA_SEARCH_ERROR_RENDER'), 500);
        }
    }

    /**
     * Send error response
     *
     * @param string $message Error message
     * @param int $statusCode HTTP status code
     *
     * @since  1.0.0
     */
    private static function sendError(string $message, int $statusCode = 500): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');

        $response = new JsonResponse(null, $message, true);
        echo $response;

        Factory::getApplication()->close();
    }

    /**
     * Log error with context, in the module's own log file (administrator/logs/mod_alfa_search.php). The module
     * registers its category itself, each time before it writes, as its request may not boot the component;
     * registering again with the same options is one registration.
     *
     * @param string $message Error message
     * @param array $context Additional context
     *
     * @since  1.0.0
     */
    private static function logError(string $message, array $context = []): void
    {
        try {
            $contextString = !empty($context) ? ' | ' . json_encode($context) : '';
            Log::addLogger(['text_file' => 'mod_alfa_search.php'], AlfaLog::priorities(), ['mod_alfa_search']);
            Log::add($message . $contextString, Log::ERROR, 'mod_alfa_search');
        } catch (Throwable $e) {
            error_log('mod_alfa_search: ' . $message);
        }
    }

    /**
     * One value of the request, through Joomla's filter. A list in its place is refused before any use: handed on to
     * a typed parameter it fails with an error page that names a file of the site.
     *
     * @param Input $input The request.
     * @param string $name The value's name.
     * @param string $filter Joomla's filter: int, cmd or string.
     * @param int|string $default The value when the request carries none.
     *
     * @throws RefusedException
     *
     * @since  2.2.1
     */
    private static function requestValue(Input $input, string $name, string $filter, int|string $default): mixed
    {
        if (\is_array($input->get($name, null, 'raw'))) {
            throw self::refused(code: 'request_value', sentence: Text::_('MOD_ALFA_SEARCH_ERROR_REQUEST_VALUE'));
        }

        return $input->get($name, $default, $filter);
    }
}
