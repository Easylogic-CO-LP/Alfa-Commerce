<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaCart\Site\Helper;

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Site\Helper\PriceSettings;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Service\Cart\CartService;
use Alfa\Component\Alfa\Site\Service\Cart\CartSnapshot;
use Alfa\Component\Alfa\Site\Service\Cart\CheckoutAddress;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Input\Input;
use Joomla\Registry\Registry;

defined('_JEXEC') or die;

class AlfaCartHelper
{
    /**
     * AJAX endpoint: the drawer's lines and totals, read when the visitor opens it, or while it is open and another
     * surface changed the cart (AlfaCartHelper::reading()). A look: nothing is changed.
     *
     * @throws Exception
     * @since  1.0.0
     */
    public static function reloadAjax()
    {
        $app = Factory::getApplication();

        if (!$params = self::instanceParams($app->getInput())) {
            return;
        }

        self::refuseInCatalogueOnly();

        $priceSettings = self::buildPriceSettings($params);

        $lang = $app->getLanguage();
        $lang->load('mod_alfa_cart');
        $lang->load('com_alfa');

        $snapshot = self::reading();

        $displayData = [
            'snapshot' => $snapshot,
            'priceSettings' => $priceSettings,
        ];

        $result = self::renderItems($displayData);
        $response_data = [
            'tmpl' => $result,
            'total_quantity' => $snapshot->quantity ?? 0,
            'total_items' => $snapshot->itemCount ?? 0,
            'priceSettings' => $priceSettings,
        ];

        // Send the response as JSON
        header('Content-Type: application/json');
        $response = new JsonResponse($response_data, 'Module cart layout loaded!', false);
        echo $response;

        $app->close();
    }
    /**
     * AJAX endpoint: how much the cart holds, for a drawer that is closed when another surface changes the cart: the
     * drawer as the page draws it (counted from the cart's rows, AlfaCartHelper::counts(), its lines and totals read
     * when it is opened) and the toggler's figures. Nothing is priced, no plugin is asked and nothing is changed.
     *
     * @throws Exception
     * @since  3.0.0
     */
    public static function countAjax()
    {
        $app = Factory::getApplication();

        if (!$params = self::instanceParams($app->getInput())) {
            return;
        }

        self::refuseInCatalogueOnly();

        $lang = $app->getLanguage();
        $lang->load('mod_alfa_cart');
        $lang->load('com_alfa');

        $counts = self::counts();
        $result = self::renderItems([
            'snapshot' => null,
            'counts' => $counts,
            'priceSettings' => self::buildPriceSettings($params),
        ]);

        header('Content-Type: application/json');
        echo new JsonResponse([
            'tmpl' => $result,
            'total_quantity' => $counts['quantity'],
            'total_items' => $counts['lines'],
        ], 'Module cart counted!', false);

        $app->close();
    }

    /**
     * AJAX endpoint: add the requested item/quantity to the cart, then return the re-rendered cart-items
     * layout plus totals as JSON. Closes the application after responding.
     *
     * @return void
     *
     * @throws Exception
     * @since  1.0.0
     */
    public static function setQuantityAjax()
    {
        $app = WebApp::of(Factory::getApplication());
        $input = $app->getInput();

        if (!$params = self::instanceParams($input)) {
            return;
        }

        self::refuseInCatalogueOnly();

        // CSRF: this mutates the cart, so a forged cross-site request must be rejected.
        if (!Session::checkToken('post')) {
            header('Content-Type: application/json');
            echo new JsonResponse(null, Text::_('JINVALID_TOKEN_NOTICE'), true);
            $app->close();
        }

        $lang = $app->getLanguage();
        $lang->load('mod_alfa_cart');
        $lang->load('com_alfa');

        $app->getSession()->set('application.queue', $app->getMessageQueue());

        $lineId = self::requestValue(input: $input, name: 'id_line', filter: 'int', default: 0);
        $quantity = self::requestValue(input: $input, name: 'quantity', filter: 'int', default: 1);

        if ($lineId === null || $quantity === null) {
            self::refuseRequestValue();

            return;
        }

        $priceSettings = self::buildPriceSettings($params);

        // Line-based SET (not add): the quantity is clamped to stock and the
        // line removed when it reaches 0, and ownership is scoped to this cart.
        // What comes back is the verdict and a reading of the cart the change
        // left behind, never the thing that made it.
        $outcome = CartService::ambient()->setLineQuantity((int) $lineId, (int) $quantity, self::place());
        $errorOccurred = !$outcome->succeeded;
        // The cart the change left, its money settled as the cart page settles it (none for a cart left empty), so the
        // drawer's totals stay the cart page's.
        $snapshot = $outcome->snapshot;

        // The drawer answers every change, a refused one included, with the
        // cart as it stands and what the cart said about the change inside it,
        // taken off the queue so it is said once.
        $displayData = [
            'snapshot' => $snapshot,
            'priceSettings' => $priceSettings,
            'messages' => WebApp::of($app)->getMessageQueue(true),
        ];

        $result = self::renderItems($displayData);

        $response_data = [
            'tmpl' => $result,
            'total_quantity' => $snapshot->quantity ?? 0,
            'total_items' => $snapshot->itemCount ?? 0,
        ];

        header('Content-Type: application/json');
        $response = new JsonResponse(
            $response_data,
            $errorOccurred ? Text::_('MOD_ALFA_CART_UPDATE_FAILED') : Text::_('MOD_ALFA_CART_UPDATE_SUCCESS'),
            $errorOccurred,
        );
        echo $response;

        $app->close();
    }

    /**
     * The drawer's items, drawn by the file the module's page draws them with: the template's override of default_items
     * (html/mod_alfa_cart) first, else the module's own, as ModuleHelper::getLayoutPath() finds it.
     *
     * @param array $displayData What the layout reads.
     *
     * @return string The items' markup.
     *
     * @since  3.0.0
     */
    private static function renderItems(array $displayData): string
    {
        $path = ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_items');

        return (new FileLayout(basename($path, '.php'), \dirname($path)))->render($displayData);
    }

    /**
     * How much the visitor's cart holds, counted from its rows (CartService::counts()): what the page draws the drawer
     * from. No product is read, nothing is priced, no plugin is asked and no carrier quotes, so a page whose drawer
     * stays closed costs one lookup and one count; a visitor who cannot have a cart yet costs nothing.
     *
     * @return array{lines: int, quantity: int}
     *
     * @since  3.0.0
     */
    public static function counts(): array
    {
        return CartService::ambient()->counts();
    }

    /**
     * The drawer's reading, taken when the visitor opens it: the cart opened for checkout and its money settled as the
     * cart page settles it, at the delivery place the checkout holds for this visitor (CheckoutCart::settleMoney()):
     * the chosen methods reconciled and their contributions counted, so the drawer's totals are the cart page's, figure
     * for figure. No method plugin is asked what to show, as the drawer shows no method; the lines' own surfaces,
     * which the drawer draws, are read with the lines. An empty cart, or a visitor who cannot have one yet, has no
     * reading: the empty drawer is drawn from nothing.
     *
     * @return CartSnapshot|null The reading, or null when there is nothing to read.
     *
     * @since  3.0.0
     */
    public static function reading(): ?CartSnapshot
    {
        $service = CartService::ambient();

        if (!$service->canHaveCart()) {
            return null;
        }

        $checkout = $service->openCheckout();

        return $checkout->isEmpty() ? null : $checkout->settleMoney(self::place());
    }

    /**
     * Where the checkout holds that this visitor's cart is going, as the cart page's model asks it.
     *
     * @since  3.0.0
     */
    private static function place(): ?int
    {
        return CheckoutAddress::place(userId: (int) Factory::getApplication()->getIdentity()?->id);
    }

    /**
     * Each line's picture, by line id: a variant's own first picture when it has one, else its product's first (the
     * shop's placeholder where the product has none, as the product lists show it). The products' pictures come with
     * the lines (the cart reads its products as the lists do); the variants' are read here, in one query for every
     * line.
     *
     * @param object[] $lines The reading's lines.
     *
     * @return array<int, string> The picture's address by line id; a line with none is absent.
     *
     * @since  3.0.0
     */
    public static function pictures(array $lines): array
    {
        $combinations = array_values(array_unique(array_filter(array_map(
            static fn (object $line): int => (int) ($line->combination_id ?? 0),
            $lines,
        ))));
        $own = $combinations === [] ? [] : MediaHelper::getMediaData(origin: 'combination', itemIDs: $combinations);
        $pictures = [];

        foreach ($lines as $line) {
            $media = $own[(int) ($line->combination_id ?? 0)][0] ?? $line->data->medias[0] ?? null;
            $url = (string) ($media->thumbnail_url ?? '');

            if ($url !== '') {
                $pictures[(int) $line->id] = $url;
            }
        }

        return $pictures;
    }

    /**
     * The prices this instance shows: what the visitor's user group sees on the product page (PriceSettings::get()),
     * with the instance's own Show or Hide over it, setting by setting, by the shop's one rule for putting own choices
     * over a display (PriceSettings::merge()). A setting left at "As the visitor's user group" is stored empty and
     * follows the group.
     *
     * @param Registry $params The instance's settings.
     *
     * @return array Every price setting, each 0 or 1.
     * @since  1.0.0
     */
    public static function buildPriceSettings(Registry $params): array
    {
        return PriceSettings::merge(own: $params->toArray(), base: PriceSettings::get());
    }

    /**
     * The settings of the instance that asked: an AJAX answer redraws the drawer of the instance whose script sent it
     * (module_id), so two instances on one page each keep their own prices. Read by its id among the cart modules
     * published now that this visitor may see, whatever page they are assigned to (an AJAX request names no page); a
     * request that names none, or one that is not such a module, is answered for the first cart module of the page.
     *
     * @param Input $input The request.
     *
     * @return Registry|null The settings, or null when no cart module is published.
     *
     * @since  3.0.0
     */
    public static function instanceParams(Input $input): ?Registry
    {
        $id = \is_array($input->get('module_id', null, 'raw')) ? 0 : $input->getInt('module_id', 0);

        if ($id > 0) {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $now = Factory::getDate()->toSql();
            $query = $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__modules'))
                ->where([
                    $db->quoteName('id') . ' = :id',
                    $db->quoteName('module') . ' = ' . $db->quote('mod_alfa_cart'),
                    $db->quoteName('published') . ' = 1',
                    $db->quoteName('client_id') . ' = 0',
                    '(' . $db->quoteName('publish_up') . ' IS NULL OR ' . $db->quoteName('publish_up') . ' <= :up)',
                    '(' . $db->quoteName('publish_down') . ' IS NULL OR ' . $db->quoteName('publish_down') . ' >= :down)',
                ])
                ->bind(':id', $id, ParameterType::INTEGER)
                ->bind([':up', ':down'], $now)
                ->whereIn($db->quoteName('access'), array_map('intval', Factory::getApplication()->getIdentity()->getAuthorisedViewLevels()));
            $params = $db->setQuery($query)->loadResult();

            if (\is_string($params)) {
                return new Registry($params);
            }
        }

        $module = ModuleHelper::getModule('mod_alfa_cart');

        return $module && $module->id ? new Registry($module->params) : null;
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
     * Answer 403 with the catalogue-only sentence when the shop shows its catalogue only: the drawer is not
     * drawn, so neither its reading nor its quantity change is served.
     *
     * @since  3.0.0
     */
    private static function refuseInCatalogueOnly(): void
    {
        if (ShopMode::sellsOnline()) {
            return;
        }

        // A com_ajax request runs no module dispatcher, and the entry points load this module's language only after this
        // refusal: its sentence is loaded here.
        Factory::getApplication()->getLanguage()->load('mod_alfa_cart');
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo new JsonResponse(null, Text::_('MOD_ALFA_CART_CATALOGUE_ONLY_NOTICE'), true);
        Factory::getApplication()->close();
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
        echo new JsonResponse(null, Text::_('MOD_ALFA_CART_ERROR_REQUEST_VALUE'), true);
        Factory::getApplication()->close();
    }
}
