<?php
/**
 * WHAT 3.0.0 TELLS EXTENSION, PLUGIN AND TEMPLATE DEVELOPERS IS IN THE CODE: EVERY CALL, EVENT, NAME AND PLACE THE
 * CHANGELOG GIVES THEM IS THERE AS WRITTEN, AND EVERY ONE IT REMOVES IS GONE.
 *
 * The changelog's entries for developers name classes, methods, constants, events and manifest elements. A developer
 * writes against them, so each is a promise the code must keep. This suite holds the code to each: it loads the
 * component's classes by their namespace, as Joomla's autoloader does, and reads them by reflection; it calls the few
 * that need nothing of a site (the price settings builder, an unpriced price result, the cart service's guard, the
 * field layout resolver); and it reads the install SQL, the component's manifest and the bundled extensions'
 * manifests. Joomla is not booted: its vendor folder answers its framework classes. Nothing is read from or written to
 * a database; the one folder the run makes (the layout files of [DC20]) is removed on every exit.
 *
 * What it cannot say: how the code behaves in a shop (when an event is announced, what a listener's write does). The
 * suite named beside an arm proves that part where one does.
 *
 *   [DC1]  ★ (changelog: onAlfaPricesChanged when a price period begins; onAlfaPricesChanged without the rows the index
 *          prepares) onAlfaPricesChanged has the cause of a price period beginning (PricesChangedEvent::CAUSE_WINDOW,
 *          window) and of a prepared generation's switch (CAUSE_SET, set).
 *   [DC2]  ★ PriceContributionBuilder::suppliesBase() is public and chains; PriceContribution carries suppliesBase,
 *          false by default, and withSource() keeps it and names the field the line is of.
 *   [DC3]  ★ (changelog: price builder names, former synonyms refused) PriceSettings::ALIASES is gone;
 *          PriceSettings::make()->show() and hide() take each figure's one name and refuse a former synonym, or a name
 *          written with capitals, spaces or hyphens, with an InvalidArgumentException that lists the seven names.
 *   [DC4]  ★ (changelog: ProjectionInterface's syncItemsOrFail() and deleteForItems()) ProjectionInterface declares
 *          syncItemsOrFail(array $itemIds) and deleteForItems(array $itemIds), and every projection the component ships
 *          implements both.
 *   [DC5]  ★ (changelog: one price index row per pricing context) the price index holds one row per pricing context,
 *          product, combination and period: the install SQL makes #__alfa_price_contexts and keys
 *          #__alfa_items_price_index by (context_id, item_id, combination_id, valid_from), its context_id a pricing
 *          context's.
 *   [DC6]  ★ (changelog: a plugin draws on the storefront only through a place) a storefront event draws only through
 *          its places: no event of the component that offers a place (a public method answering a SurfaceBuilder) has
 *          setLayout(), setLayoutData(), setLayoutPluginType() or setLayoutPluginName(), its own or inherited, and the
 *          places the entry names are there: paymentMethods() and shipmentMethods() on the product page and in the
 *          cart, orderProcess(), orderComplete(), and buyForm() of a field's product page and list events.
 *   [DC7]  ★ (changelog: setCartLayout() and setCartChildLayout()) a product field changes the add to cart area through
 *          setCartLayout() and setCartChildLayout(), each chaining, on the field events of the product page and of the
 *          list.
 *   [DC8]  ★ (changelog: Alfa Commerce records a new order's parcel itself; a parcel's settle writes the plugin data;
 *          ShipmentsPlugin::shipmentByReference()) the shipping plugin's onOrderAfterPlace event hands over the parcel
 *          core recorded (getShipmentId(): int); ShipmentsPlugin offers shipmentUpdate(int),
 *          shipmentByReference(string) and settleAttempt(); the parcel's update builder stages plugin data
 *          (pluginData(), removePluginData()) and saves its verdict against the status it expects
 *          (saveVerdict(string)). What shipmentByReference() finds is proven by orders/shipment-reference-suite.php.
 *   [DC9]  ★ (changelog: CartService::read() refuses a mode that creates) CartService::read() refuses every mode that
 *          may create a cart (Mutable, Fresh) with an InvalidArgumentException before it reads anything, and Current
 *          and Named may not create. It is the one reading of the cart that takes a mode: every other public method
 *          that takes one is named here, so a new reading is asked the same.
 *   [DC10] ★ (changelog: an order page override draws gatewayBlock) the cart view hands an order page's payment block
 *          to its template as gatewayBlock and sets no event for a template to read.
 *   [DC11] ★ (changelog: InventoryService::receive(), transfer() and expireDueReservations() removed; the
 *          onInventoryBefore events run inside the transaction) InventoryService has no receive(), transfer() or
 *          expireDueReservations() and keeps adjust(); InventoryCommands is there; there is no
 *          InventoryTransferredEvent and nothing names onInventoryTransferred; the three before-events say they run
 *          inside the transaction of the work that moves the stock.
 *   [DC12] ★ Storage::root(), PageCache::excludeResponse() and CatalogueRevision::current() are public and static; the
 *          site items model gives getFacetKey(), getFacetStamp(), FACET_STATES and getAvailableDiscounts(). The entry
 *          on MultilingualText's hint_from is proven by modules/module-title-suite.php [MT1], the field not shown
 *          on a site of one content language and MultilingualHelper::textOrFallback() by its [MT6] and [MT4].
 *   [DC13] ★ (changelog: an event addressed to one plugin alone; no onAlfaProductAfterSave in the Sync plugin) there is
 *          no TargetedHandlersInterface, getTargetedHandlers() or TARGETED_EVENTS in the component or its bundled
 *          plugins; TransactionState::driver() takes a DatabaseInterface and answers a DatabaseDriver; System - Alfa
 *          Commerce Sync names no onAlfaProductAfterSave.
 *   [DC14] ★ (changelog: the methods deprecated in 2.2.1 removed) the payment, shipping and field action events have no
 *          setModalTitle() or getModalTitle(); PaymentResponseEvent, PaymentWebhookEvent, ShipmentResponseEvent and
 *          ShipmentWebhookEvent have no getOrder(); PluginAction has no modal() or hasResponseLayout(), and no
 *          response_layout, modal_title or modal_size.
 *   [DC15] ★ (changelog: EmailService::sendForStatusChange() removed; getShowonStateMap() removed) EmailService has no
 *          sendForStatusChange() and has deliverForStatus(); ItemFieldsAdminHelper has no getShowonStateMap() and has
 *          getShowonDisplay().
 *   [DC16] ★ (changelog: AlfaInstallerGate::refusal() removed) AlfaInstallerGate has no refusal() and has
 *          rangeRefusal(); every Alfa plugin and module the component's manifest bundles declares <alfacore min="3.0"
 *          max="3.0"/>.
 *   [DC17] ★ (changelog: PriceResult::isPriced(); applyPriceIndexJoin() with pricedOnly) an unpriced PriceResult says
 *          so (isPriced() false, pricedFrom() the quantity from which a price applies) and its money getters throw
 *          instead of answering zero; the site items model's applyPriceIndexJoin() takes a second parameter, bool
 *          $pricedOnly = false.
 *   [DC18] ★ (changelog: Transition, PaymentLedger and LinePricing hold the REST verbs' rules)
 *          Transition::leavesCancelledFamily(), PaymentLedger::staffSettle(), LinePricing::fromPayload() and the
 *          administrator's ItemModel::withoutUnsentStock() are public.
 *   [DC19] ★ (changelog: onAlfaRelatedResolve; an applied cart rule carries lineShares) RelatedResolveEvent gives
 *          itemId(), links(), add(), remove() and replaceWith(), and no limit() since the page shows every related
 *          product; Currency::published() is public and static; AppliedCartRule carries
 *          lineShares, and RuleLineShare is a class; BundledLibraries names PDF and PHONE and answers unavailable() and
 *          available().
 *   [DC20] ★ (changelog: a field's display layout read as the picker stores it) a field's display layout is read as the
 *          layout picker stores it: <template>:<layout> from that template's override, _:<layout> from the plugin's own
 *          layouts, and a bare layout name is not read (the default layout is drawn), on layout files of the run's own.
 *   [DC21] ★ (changelog: a method plugin's display events are optional and asked only where its own class implements
 *          them; the owner's decision 1d of 11 Dec) onItemView and onCartView are no longer abstract: their defaults
 *          are empty; the core asks onItemView, onCartView, onCartViewAssets and the order pages' events through
 *          AlfaPluginHelper::draws(), which asks the plugin's own implementation (this suite stands the helper in for
 *          [DC20]: what implementsOwn() answers is proven by item/method-surfaces-suite.php [MS6]); a place an event
 *          does not offer stays out of a plugin's reach.
 *   [DC22] ★ (changelog: PrepareForCartEvent::setWords()) a field's plugin says in words what the customer chose where
 *          it prepares the composition for the cart: setWords() takes one text or a text by language tag, and
 *          getWords() gives them by the tag the order keeps. What the pages print of them is proven by
 *          orders/line-choices-suite.php.
 *   [DC23] ★ a field's actions are drawn by a screen for the rows GetFieldActionsEvent says, the variants and the
 *          options, and for no other; the REST API takes all four.
 *
 * It runs in the repository and on a site alike: in the repository the classes are beside it, on a site in the
 * component's folders. A part it cannot find stops the run with one line naming it.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/plugins/developer-contract-suite.php
 *   php tests/plugins/developer-contract-suite.php joomla=<docroot>     (from the repository)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
namespace {
    PHP_SAPI === 'cli' or exit;
    define('_JEXEC', 1);
    $options = [];
    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }
    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
    $vendor = $docroot . '/libraries/vendor/autoload.php';
    if (!is_file($vendor)) {
        fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }
    require_once $vendor;

    require_once \dirname(__DIR__) . '/harness/InstallCompare.php';

    // Where each part is: beside this suite in the repository (tests/plugins, two folders below the repository's
    // root), in the component's and the extensions' folders on a site. The first that exists is read.
    $repository = \dirname(__DIR__, 2);
    $first = static function (string $what, array $candidates): string {
        foreach ($candidates as $candidate) {
            if (file_exists($candidate)) {
                return $candidate;
            }
        }
        fwrite(STDERR, "{$what} was not found: looked in " . implode(', ', $candidates) . ".\n");
        exit(2);
    };
    $adminSrc = $first('The component\'s administrator classes', [$repository . '/administrator/src', $docroot . '/administrator/components/com_alfa/src']);
    $siteSrc = $first('The component\'s site classes', [$repository . '/site/src', $docroot . '/components/com_alfa/src']);
    $installSql = $first('The install SQL', [$repository . '/administrator/sql/install.mysql.utf8.sql', $docroot . '/administrator/components/com_alfa/sql/install.mysql.utf8.sql']);
    $manifest = $first('The component\'s manifest', [$repository . '/alfa.xml', $docroot . '/administrator/components/com_alfa/alfa.xml']);
    $extensionRoot = static function (string $relative) use ($repository, $docroot): string {
        // A bundled plugin or module keeps the same path under the repository's root and under a site's root.
        return is_dir($repository . '/administrator/src') ? $repository . '/' . $relative : $docroot . '/' . $relative;
    };

    // The component's classes, each loaded by its namespace when first asked for, from the folders above. Joomla's
    // framework classes come from its vendor folder.
    $component = [
        'Alfa\\Component\\Alfa\\Site\\' => $siteSrc,
        'Alfa\\Component\\Alfa\\Administrator\\' => $adminSrc,
    ];
    spl_autoload_register(static function (string $class) use ($component): void {
        foreach ($component as $prefix => $folder) {
            if (str_starts_with($class, $prefix)) {
                $file = $folder . '/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }

                return;
            }
        }
    });

    // The run's own folder, for [DC20]: the paths the field layout resolver builds from JPATH_SITE and JPATH_PLUGINS
    // lead into it, so the files it finds are the run's alone. Removed on every exit, a failure's included.
    $scratch = sys_get_temp_dir() . '/alfa-developer-contract-' . getmypid() . '-' . bin2hex(random_bytes(4));
    define('JPATH_ROOT', $scratch);
    define('JPATH_SITE', $scratch);
    define('JPATH_PLUGINS', $scratch . '/plugins');
    define('JPATH_ADMINISTRATOR', $scratch . '/administrator');
    require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
    ProcessEnd::folder($scratch);

    $pass = 0;
    $fail = 0;
    $check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
        if ($got === $want) {
            $pass++;
            echo "  ok   {$label}\n";

            return;
        }

        $fail++;
        echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    };

    // A class's method as a developer finds it, its own or inherited: [public, static, its return type as written]
    // when it is there, null when it is not. A class that does not load answers 'no class'.
    $method = static function (string $class, string $name): mixed {
        try {
            if (!class_exists($class) && !interface_exists($class) && !trait_exists($class)) {
                return 'no class';
            }
        } catch (Throwable $e) {
            return 'no class: ' . $e->getMessage();
        }
        $reflection = new ReflectionClass($class);
        if (!$reflection->hasMethod($name)) {
            return null;
        }
        $found = $reflection->getMethod($name);
        $type = $found->getReturnType();

        return [$found->isPublic() ? 'public' : ($found->isProtected() ? 'protected' : 'private'), $found->isStatic(), $type === null ? '' : (string) $type];
    };
    $has = static fn (string $class, string $name): bool => \is_array($method($class, $name));
    $short = static fn (?string $type): string => $type === null ? '' : preg_replace('/^.*\\\\/', '', ltrim($type, '?')) . (str_starts_with($type, '?') ? ' (nullable)' : '');

    // Every PHP file under a folder, sorted, for the scans of [DC6], [DC11] and [DC13].
    $files = static function (string $folder): array {
        $found = [];
        if (!is_dir($folder)) {
            return $found;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $found[] = $file->getPathname();
            }
        }
        sort($found);

        return $found;
    };

    $admin = 'Alfa\\Component\\Alfa\\Administrator\\';
    $site = 'Alfa\\Component\\Alfa\\Site\\';

    echo "What 3.0.0 tells developers is in the code\n" . str_repeat('=', 70) . "\n";

    // == [DC1] the causes of onAlfaPricesChanged =============================================================
    $prices = $admin . 'Event\\Catalog\\PricesChangedEvent';
    $check('[DC1] PricesChangedEvent::CAUSE_WINDOW is window, a price period that begins (changelog: onAlfaPricesChanged when a price period begins)', \defined($prices . '::CAUSE_WINDOW') ? \constant($prices . '::CAUSE_WINDOW') : null, 'window');
    $check('[DC1] PricesChangedEvent::CAUSE_SET is set, a prepared generation switched in (changelog: onAlfaPricesChanged without the rows the index prepares)', \defined($prices . '::CAUSE_SET') ? \constant($prices . '::CAUSE_SET') : null, 'set');

    // == [DC2] a contribution that is the whole price ========================================================
    $builder = $site . 'Service\\Pricing\\PriceContributionBuilder';
    $contribution = $site . 'Service\\Pricing\\PriceContribution';
    $check('[DC2] PriceContributionBuilder::suppliesBase() is public and chains (static)', $method($builder, 'suppliesBase'), ['public', false, 'static']);
    $made = new $contribution(code: 'run', label: 'Run', operation: 'add', amount: 1.0);
    $whole = new $contribution(code: 'run', label: 'Run', operation: 'add', amount: 1.0, suppliesBase: true);
    $check('[DC2] a PriceContribution supplies no base unless told, and withSource() keeps suppliesBase and names the field', [
        $made->suppliesBase,
        $made->fieldId,
        $whole->withSource('plg_alfa-item-fields_run')->suppliesBase,
        $whole->withSource('plg_alfa-item-fields_run', 5)->source,
        $whole->withSource('plg_alfa-item-fields_run', 5)->fieldId,
    ], [false, 0, true, 'plg_alfa-item-fields_run', 5]);

    // == [DC3] the price builder's names =====================================================================
    $settings = $site . 'Helper\\PriceSettings';
    $names = ['base_price', 'base_price_with_discounts', 'discount_amount', 'tax_amount', 'base_price_with_tax', 'final_price', 'price_breakdown'];
    $check('[DC3] PriceSettings::ALIASES is removed', \defined($settings . '::ALIASES'), false);
    $taken = [];
    foreach ($names as $name) {
        try {
            $settings::make()->show($name)->hide($name);
            $taken[] = $name;
        } catch (Throwable $e) {
            $taken[] = $name . ': ' . $e::class . ' ' . $e->getMessage();
        }
    }
    $check('[DC3] show() and hide() take each figure\'s one name', $taken, $names);
    $refusals = [];
    foreach (['base', 'subtotal', 'discount', 'tax', 'final', 'total', 'price', 'breakdown', 'Final_Price', 'final price', 'final-price', 'FINAL_PRICE'] as $synonym) {
        foreach (['show', 'hide'] as $verb) {
            try {
                $settings::make()->{$verb}($synonym);
                $refusals[] = "{$verb}({$synonym}) taken";
            } catch (InvalidArgumentException $e) {
                $missing = array_values(array_filter($names, static fn (string $name): bool => !str_contains($e->getMessage(), $name)));
                if ($missing !== []) {
                    $refusals[] = "{$verb}({$synonym}) refused without naming " . implode(', ', $missing);
                }
            } catch (Throwable $e) {
                $refusals[] = "{$verb}({$synonym}) " . $e::class;
            }
        }
    }
    $check('[DC3] a former synonym or a name with capitals, spaces or hyphens is refused, the refusal listing the seven names', $refusals, []);

    // == [DC4] a projection's batch methods ==================================================================
    $projection = $admin . 'Service\\Projection\\ProjectionInterface';
    $signature = static function (string $class, string $name): string {
        if (!method_exists($class, $name)) {
            return 'missing';
        }
        $found = new ReflectionMethod($class, $name);
        $parameters = array_map(static fn (ReflectionParameter $p): string => ((string) $p->getType()) . ' $' . $p->getName(), $found->getParameters());

        return $name . '(' . implode(', ', $parameters) . '): ' . $found->getReturnType();
    };
    $check('[DC4] ProjectionInterface declares syncItemsOrFail(array $itemIds) and deleteForItems(array $itemIds)', [
        $signature($projection, 'syncItemsOrFail'),
        $signature($projection, 'deleteForItems'),
    ], ['syncItemsOrFail(array $itemIds): void', 'deleteForItems(array $itemIds): void']);
    $projections = [];
    $lacking = [];
    foreach (array_merge($files($adminSrc), $files($siteSrc)) as $file) {
        if (!preg_match('/\bimplements\b[^{]*\bProjectionInterface\b/', (string) file_get_contents($file))) {
            continue;
        }
        $base = str_starts_with($file, $adminSrc) ? [$adminSrc, $admin] : [$siteSrc, $site];
        $class = $base[1] . str_replace('/', '\\', substr($file, \strlen($base[0]) + 1, -4));
        $projections[] = $class;
        $reflection = new ReflectionClass($class);
        foreach (['syncItemsOrFail', 'deleteForItems'] as $name) {
            if (!$reflection->hasMethod($name) || $reflection->getMethod($name)->isAbstract()) {
                $lacking[] = $class . '::' . $name;
            }
        }
    }
    $check('[DC4] the component ships at least one projection', $projections !== [], true);
    $check('[DC4] every projection it ships implements both', $lacking, []);

    // == [DC5] the price index per pricing context ===========================================================
    $sql = (string) file_get_contents($installSql);
    $table = static function (string $name) use ($sql): string {
        return preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($name, '/') . '` \((.*?)\n\)[^;]*;/s', $sql, $m) ? $m[1] : '';
    };
    $index = $table('#__alfa_items_price_index');
    $check('[DC5] the install SQL makes #__alfa_price_contexts', $table('#__alfa_price_contexts') !== '', true);
    $check('[DC5] the price index is keyed by context, product, combination and period', (bool) preg_match('/PRIMARY KEY \(`context_id`,\s*`item_id`,\s*`combination_id`,\s*`valid_from`\)/', $index), true);
    $check('[DC5] its context_id is a pricing context\'s', (bool) preg_match('/FOREIGN KEY \(`context_id`\) REFERENCES `#__alfa_price_contexts` \(`id`\)/', $index), true);

    // == [DC6] a storefront event draws through its places only ==============================================
    $removed = ['setLayout', 'setLayoutData', 'setLayoutPluginType', 'setLayoutPluginName'];
    $placeEvents = [];
    $kept = [];
    foreach ($files($adminSrc . '/Event') as $file) {
        $class = $admin . str_replace('/', '\\', substr($file, \strlen($adminSrc) + 1, -4));
        try {
            if (!class_exists($class)) {
                continue;
            }
        } catch (Throwable $e) {
            $kept[] = $class . ' does not load: ' . $e->getMessage();
            continue;
        }
        $reflection = new ReflectionClass($class);
        $places = [];
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $public) {
            $type = $public->getReturnType();
            if ($type instanceof ReflectionNamedType && str_ends_with($type->getName(), '\\SurfaceBuilder')) {
                $places[] = $public->getName();
            }
        }
        if ($places === [] || $reflection->isAbstract()) {
            continue;
        }
        $placeEvents[$reflection->getShortName() . ' (' . basename(\dirname($file)) . ')'] = $places;
        foreach ($removed as $name) {
            if ($reflection->hasMethod($name)) {
                $kept[] = $class . '::' . $name . '()';
            }
        }
    }
    $check('[DC6] no event that offers a place has setLayout(), setLayoutData(), setLayoutPluginType() or setLayoutPluginName()', $kept, []);
    $named = [
        ['Payments\\CartViewEvent', 'paymentMethods'],
        ['Payments\\ItemViewEvent', 'paymentMethods'],
        ['Shipments\\CartViewEvent', 'shipmentMethods'],
        ['Shipments\\ItemViewEvent', 'shipmentMethods'],
        ['Payments\\OrderProcessViewEvent', 'orderProcess'],
        ['Payments\\OrderCompleteViewEvent', 'orderComplete'],
        ['ItemFields\\ItemViewEvent', 'buyForm'],
        ['ItemFields\\ItemListPrepareEvent', 'buyForm'],
    ];
    $missingPlaces = [];
    foreach ($named as [$event, $place]) {
        $found = $method($admin . 'Event\\' . $event, $place);
        if (!\is_array($found) || $found[0] !== 'public' || $short($found[2]) !== 'SurfaceBuilder') {
            $missingPlaces[] = $event . '::' . $place . '() ' . json_encode($found);
        }
    }
    $check('[DC6] the places the entry names are there, each answering a SurfaceBuilder', $missingPlaces, []);
    echo '       events with places: ' . \count($placeEvents) . "\n";

    // == [DC7] the add to cart area of a field ===============================================================
    $cartLayouts = [];
    foreach (['ItemFields\\ItemViewEvent', 'ItemFields\\ItemListPrepareEvent'] as $event) {
        foreach (['setCartLayout', 'setCartChildLayout'] as $name) {
            $found = $method($admin . 'Event\\' . $event, $name);
            $cartLayouts[] = $event . '::' . $name . ' ' . (\is_array($found) ? $found[0] . ' ' . $found[2] : 'missing');
        }
    }
    $check('[DC7] setCartLayout() and setCartChildLayout() are public and chain, on the product page\'s and the list\'s field events', $cartLayouts, [
        'ItemFields\\ItemViewEvent::setCartLayout public static',
        'ItemFields\\ItemViewEvent::setCartChildLayout public static',
        'ItemFields\\ItemListPrepareEvent::setCartLayout public static',
        'ItemFields\\ItemListPrepareEvent::setCartChildLayout public static',
    ]);

    // == [DC8] the parcel core records, and the plugin's part ================================================
    $shipments = $admin . 'Plugin\\ShipmentsPlugin';
    $check('[DC8] OrderAfterPlaceEvent::getShipmentId() hands the parcel core recorded (changelog: Alfa Commerce records a new order\'s parcel itself)', $method($admin . 'Event\\Shipments\\OrderAfterPlaceEvent', 'getShipmentId'), ['public', false, 'int']);
    $check('[DC8] ShipmentsPlugin::shipmentUpdate(int) gives the parcel\'s update builder (changelog: Alfa Commerce records a new order\'s parcel itself)', [$method($shipments, 'shipmentUpdate')[0] ?? null, $short($method($shipments, 'shipmentUpdate')[2] ?? null)], ['protected', 'ShipmentLedger']);
    $check('[DC8] ShipmentsPlugin::shipmentByReference(string) answers a parcel or null (changelog: ShipmentsPlugin::shipmentByReference())', [$method($shipments, 'shipmentByReference')[0] ?? null, $short($method($shipments, 'shipmentByReference')[2] ?? null)], ['protected', 'Shipment (nullable)']);
    $check('[DC8] ShipmentsPlugin::settleAttempt() is there (changelog: a parcel\'s settle writes the plugin data)', $has($shipments, 'settleAttempt'), true);
    $ledger = $admin . 'Service\\Order\\ShipmentLedger';
    $check('[DC8] the update builder stages plugin data and saves its verdict against the status it expects (changelog: a parcel\'s settle writes the plugin data)', [
        $has($ledger, 'pluginData'),
        $has($ledger, 'removePluginData'),
        $signature($ledger, 'saveVerdict'),
    ], [true, true, 'saveVerdict(string $expectedStatus): int']);

    // == [DC9] a read never creates a cart ===================================================================
    $resolution = $admin . 'Service\\Cart\\CartResolution';
    $cartService = $site . 'Service\\Cart\\CartService';
    $mayCreate = [];
    foreach ($resolution::cases() as $case) {
        $mayCreate[$case->name] = $case->mayCreate();
    }
    $check('[DC9] the modes that may create a cart are Mutable and Fresh alone', $mayCreate, ['Current' => false, 'Mutable' => true, 'Named' => false, 'Fresh' => true]);
    // An instance made without its constructor has no database or session: a guard that reads anything before it
    // refuses would fail with an Error here, never with the InvalidArgumentException the entry promises.
    $service = (new ReflectionClass($cartService))->newInstanceWithoutConstructor();
    $guards = [];
    $readings = [];
    foreach ((new ReflectionClass($cartService))->getMethods(ReflectionMethod::IS_PUBLIC) as $reading) {
        foreach ($reading->getParameters() as $parameter) {
            if ((string) $parameter->getType() === ltrim($resolution, '\\') && (string) $reading->getReturnType() === $site . 'Service\\Cart\\CartSnapshot') {
                $readings[] = $reading->getName();
            }
        }
    }
    foreach ($readings as $verb) {
        foreach ([$resolution::Mutable, $resolution::Fresh] as $mode) {
            try {
                $service->{$verb}($mode);
                $guards[] = "{$verb}({$mode->name}) answered";
            } catch (InvalidArgumentException) {
                $guards[] = "{$verb}({$mode->name}) refused";
            } catch (Throwable $e) {
                $guards[] = "{$verb}({$mode->name}) " . $e::class;
            }
        }
    }
    $check('[DC9] read(), the one reading that takes a mode, refuses Mutable and Fresh with an InvalidArgumentException before reading anything', $guards, ['read(Mutable) refused', 'read(Fresh) refused']);

    // == [DC10] the payment block of an order page ===========================================================
    $cartView = $site . 'View\\Cart\\HtmlView';
    $viewSource = (string) file_get_contents($siteSrc . '/View/Cart/HtmlView.php');
    $gatewayBlock = (new ReflectionClass($cartView))->hasProperty('gatewayBlock') ? (string) (new ReflectionProperty($cartView, 'gatewayBlock'))->getType() : null;
    $check('[DC10] the cart view hands the payment block as gatewayBlock and sets no event for a template', [
        $gatewayBlock,
        (new ReflectionClass($cartView))->hasProperty('event'),
        (bool) preg_match('/\$this->event\s*=/', $viewSource),
    ], ['?array', false, false]);

    // == [DC11] stock moves through the commands, inside the work's transaction ==============================
    $inventory = $admin . 'Service\\Inventory\\InventoryService';
    $check('[DC11] InventoryService has no receive(), transfer() or expireDueReservations(), and keeps adjust() (changelog: InventoryService::receive(), transfer() and expireDueReservations() removed)', [
        $has($inventory, 'receive'),
        $has($inventory, 'transfer'),
        $has($inventory, 'expireDueReservations'),
        $has($inventory, 'adjust'),
    ], [false, false, false, true]);
    $check('[DC11] InventoryCommands is there (changelog: InventoryService::receive(), transfer() and expireDueReservations() removed)', class_exists($admin . 'Service\\Inventory\\InventoryCommands'), true);
    $transferred = [];
    foreach (array_merge($files($adminSrc), $files($siteSrc)) as $file) {
        $text = (string) file_get_contents($file);
        if (str_contains($text, 'InventoryTransferredEvent') || str_contains($text, 'onInventoryTransferred')) {
            $transferred[] = substr($file, \strlen(\dirname($adminSrc, 2)) + 1);
        }
    }
    $check('[DC11] no InventoryTransferredEvent, and nothing names onInventoryTransferred (changelog: InventoryService::receive(), transfer() and expireDueReservations() removed)', $transferred, []);
    $inside = [];
    foreach (['Reserve', 'Commit', 'Release'] as $kind) {
        $doc = (string) (new ReflectionClass($admin . 'Event\\Inventory\\InventoryBefore' . $kind . 'Event'))->getDocComment();
        $inside[$kind] = (bool) preg_match('/inside\s+(?:\*\s+)?the\s+(?:\*\s+)?transaction/', $doc);
    }
    $check('[DC11] the three before-events say they run inside the transaction of the work that moves the stock (changelog: the onInventoryBefore events run inside the transaction)', $inside, ['Reserve' => true, 'Commit' => true, 'Release' => true]);

    // == [DC12] the general tools ============================================================================
    $check('[DC12] Storage::root() is public and static', \array_slice((array) $method($admin . 'Service\\Download\\Storage', 'root'), 0, 2), ['public', true]);
    $check('[DC12] PageCache::excludeResponse() is public and static', \array_slice((array) $method($site . 'Helper\\PageCache', 'excludeResponse'), 0, 2), ['public', true]);
    $check('[DC12] CatalogueRevision::current() is public and static', \array_slice((array) $method($admin . 'Service\\Catalog\\CatalogueRevision', 'current'), 0, 2), ['public', true]);
    $items = $site . 'Model\\ItemsModel';
    $facetStates = \defined($items . '::FACET_STATES') ? \constant($items . '::FACET_STATES') : null;
    $check('[DC12] the site items model gives getFacetKey(), getFacetStamp(), FACET_STATES and getAvailableDiscounts() (changelog: CatalogueRevision::current())', [
        $method($items, 'getFacetKey')[0] ?? null,
        $method($items, 'getFacetStamp')[0] ?? null,
        \is_array($facetStates) && $facetStates !== [],
        $method($items, 'getAvailableDiscounts')[0] ?? null,
    ], ['public', 'public', true, 'public']);

    // == [DC13] events to one plugin, the transaction driver, the sync plugin ================================
    $targeted = [];
    // The bundled plugins are those the component's manifest lists: another one a site has is not judged.
    $inRepository = is_dir($repository . '/administrator/src');
    $bundledPlugins = InstallCompare::ownFolders(root: $inRepository ? $repository : $docroot, repository: $inRepository, kind: 'plugins');
    foreach ([$adminSrc, $siteSrc, ...$bundledPlugins] as $folder) {
        foreach ($files($folder) as $file) {
            $text = (string) file_get_contents($file);
            foreach (['TargetedHandlersInterface', 'getTargetedHandlers', 'TARGETED_EVENTS'] as $word) {
                if (str_contains($text, $word)) {
                    $targeted[] = $word . ' in ' . basename($file);
                }
            }
        }
    }
    $check('[DC13] no TargetedHandlersInterface, getTargetedHandlers() or TARGETED_EVENTS in the component or its bundled plugins (changelog: an event addressed to one plugin alone)', $targeted, []);
    $driver = new ReflectionMethod($admin . 'Helper\\TransactionState', 'driver');
    $check('[DC13] TransactionState::driver() is public and static, takes a DatabaseInterface and answers a DatabaseDriver', [
        $driver->isPublic() && $driver->isStatic(),
        $short((string) $driver->getParameters()[0]->getType()),
        $short((string) $driver->getReturnType()),
    ], [true, 'DatabaseInterface', 'DatabaseDriver']);
    $sync = $first('System - Alfa Commerce Sync', [$extensionRoot('plugins/system/alfasync/src/Extension/Alfasync.php')]);
    $check('[DC13] System - Alfa Commerce Sync names no onAlfaProductAfterSave (changelog: no onAlfaProductAfterSave in the Sync plugin)', str_contains((string) file_get_contents($sync), 'onAlfaProductAfterSave'), false);

    // == [DC14] the removed action and response methods ======================================================
    $modal = [];
    foreach (['ItemFields\\ExecuteFieldActionEvent', 'ItemFields\\GetFieldActionsEvent', 'Payments\\ExecutePaymentActionEvent', 'Payments\\GetPaymentActionsEvent', 'Shipments\\ExecuteShipmentActionEvent', 'Shipments\\GetShipmentActionsEvent'] as $event) {
        foreach (['setModalTitle', 'getModalTitle'] as $name) {
            if ($method($admin . 'Event\\' . $event, $name) !== null) {
                $modal[] = $event . '::' . $name . ' ' . json_encode($method($admin . 'Event\\' . $event, $name));
            }
        }
    }
    $check('[DC14] no action event of payment, shipping or field plugins has setModalTitle() or getModalTitle()', $modal, []);
    $orders = [];
    foreach (['Payments\\PaymentResponseEvent', 'Payments\\PaymentWebhookEvent', 'Shipments\\ShipmentResponseEvent', 'Shipments\\ShipmentWebhookEvent'] as $event) {
        if ($method($admin . 'Event\\' . $event, 'getOrder') !== null) {
            $orders[] = $event . ' ' . json_encode($method($admin . 'Event\\' . $event, 'getOrder'));
        }
    }
    $check('[DC14] the response and webhook events of payments and parcels have no getOrder()', $orders, []);
    $action = $admin . 'Plugin\\PluginAction';
    $check('[DC14] PluginAction has no modal(), hasResponseLayout(), response_layout, modal_title or modal_size', [
        $has($action, 'modal'),
        $has($action, 'hasResponseLayout'),
        property_exists($action, 'response_layout'),
        property_exists($action, 'modal_title'),
        property_exists($action, 'modal_size'),
    ], [false, false, false, false, false]);

    // == [DC15] the removed e-mail and visibility helpers ====================================================
    $check('[DC15] EmailService has no sendForStatusChange() and has deliverForStatus() (changelog: EmailService::sendForStatusChange() removed)', [
        $has($admin . 'Service\\Order\\EmailService', 'sendForStatusChange'),
        $has($admin . 'Service\\Order\\EmailService', 'deliverForStatus'),
    ], [false, true]);
    $check('[DC15] ItemFieldsAdminHelper has no getShowonStateMap() and has getShowonDisplay() (changelog: getShowonStateMap() removed)', [
        $has($admin . 'Helper\\ItemFieldsAdminHelper', 'getShowonStateMap'),
        $has($admin . 'Helper\\ItemFieldsAdminHelper', 'getShowonDisplay'),
    ], [false, true]);

    // == [DC16] the lines an extension is built for ==========================================================
    $gate = $admin . 'Service\\Setup\\AlfaInstallerGate';
    $check('[DC16] AlfaInstallerGate has no refusal() and has rangeRefusal(), public and static', [$has($gate, 'refusal'), \array_slice((array) $method($gate, 'rangeRefusal'), 0, 2)], [false, ['public', true]]);
    $bundled = simplexml_load_file($manifest);
    $declared = [];
    $notAlfa = [];
    foreach ($bundled->plugins->plugin ?? [] as $plugin) {
        $group = (string) $plugin['group'];
        $element = (string) $plugin['plugin'];
        $declared["plugin {$group}/{$element}"] = $extensionRoot("plugins/{$group}/{$element}/{$element}.xml");
    }
    foreach ($bundled->modules->module ?? [] as $module) {
        $element = (string) $module['module'];
        $file = $extensionRoot("modules/{$element}/{$element}.xml");
        $own = is_file($file) ? simplexml_load_file($file) : false;
        // An Alfa module is one of an Alfa\ namespace, as Options > About knows it; another module the package carries
        // is not built on Alfa Commerce's lines, and Tools > Extensions judges none of the bundled ones.
        if ($own !== false && !str_starts_with(ltrim((string) ($own->namespace ?? ''), '\\'), 'Alfa\\')) {
            $notAlfa[] = $element;
            continue;
        }
        $declared["module {$element}"] = $file;
    }
    $ranges = [];
    foreach ($declared as $name => $file) {
        $xml = is_file($file) ? simplexml_load_file($file) : false;
        $core = $xml === false ? null : ($xml->alfacore[0] ?? null);
        $ranges[$name] = $core === null ? 'none' : ((string) $core['min'] . '..' . (string) $core['max']);
    }
    $check('[DC16] the component bundles Alfa plugins and modules', \count($ranges) >= 10, true);
    $check('[DC16] every Alfa plugin and module it bundles declares <alfacore min="3.0" max="3.0"/>', array_filter($ranges, static fn (string $range): bool => $range !== '3.0..3.0'), []);
    if ($notAlfa !== []) {
        echo '       note: not an Alfa module, so not held to the lines: ' . implode(', ', $notAlfa) . "\n";
    }

    // == [DC17] a result with no price =======================================================================
    $currency = $site . 'Service\\Pricing\\Currency';
    $euro = $currency::fromDatabase((object) ['id' => 1, 'name' => 'Euro', 'code' => 'EUR', 'number' => 978, 'symbol' => '€', 'decimal_place' => 2]);
    $unpriced = ($site . 'Service\\Pricing\\PriceResult')::notPriced($euro, 1, 5);
    try {
        $unpriced->getPrice();
        $thrown = 'answered';
    } catch (LogicException) {
        $thrown = 'thrown';
    }
    $check('[DC17] an unpriced result: isPriced() false, pricedFrom() 5, getPrice() throws (changelog: PriceResult::isPriced())', [$unpriced->isPriced(), $unpriced->pricedFrom(), $thrown], [false, 5, 'thrown']);
    $join = new ReflectionMethod($items, 'applyPriceIndexJoin');
    $pricedOnly = $join->getParameters()[1] ?? null;
    $check('[DC17] applyPriceIndexJoin() takes bool $pricedOnly = false (changelog: applyPriceIndexJoin() with pricedOnly)', $pricedOnly === null ? null : [$pricedOnly->getName(), (string) $pricedOnly->getType(), $pricedOnly->isDefaultValueAvailable() ? $pricedOnly->getDefaultValue() : 'no default'], ['pricedOnly', 'bool', false]);

    // == [DC18] the rules the REST verbs hold, the unsent stock =============================================
    $check('[DC18] Transition::leavesCancelledFamily(), PaymentLedger::staffSettle(), LinePricing::fromPayload() are public (changelog: Transition, PaymentLedger and LinePricing hold the REST verbs\' rules)', [
        $method($admin . 'Service\\Order\\Transition', 'leavesCancelledFamily')[0] ?? null,
        $method($admin . 'Service\\Order\\PaymentLedger', 'staffSettle')[0] ?? null,
        $method($admin . 'Service\\Order\\LinePricing', 'fromPayload')[0] ?? null,
    ], ['public', 'public', 'public']);
    $check('[DC18] the administrator\'s ItemModel::withoutUnsentStock() is public', $method($admin . 'Model\\ItemModel', 'withoutUnsentStock')[0] ?? null, 'public');

    // == [DC19] the developer entries of the screens' rows ==================================================
    $related = $admin . 'Event\\Catalog\\RelatedResolveEvent';
    $check('[DC19] RelatedResolveEvent gives itemId(), links(), add(), remove() and replaceWith(), no limit() (changelog: onAlfaRelatedResolve)', [$has($related, 'itemId'), $has($related, 'links'), $has($related, 'add'), $has($related, 'remove'), $has($related, 'replaceWith'), $has($related, 'limit')], [true, true, true, true, true, false]);
    $check('[DC19] Currency::published() is public and static, answering a list', $method($currency, 'published'), ['public', true, 'array']);
    $applied = $site . 'Service\\CartRules\\AppliedCartRule';
    $check('[DC19] AppliedCartRule carries lineShares, and RuleLineShare is a class (changelog: an applied cart rule carries lineShares)', [
        property_exists($applied, 'lineShares') && (new ReflectionProperty($applied, 'lineShares'))->isPublic(),
        class_exists($site . 'Service\\CartRules\\RuleLineShare'),
    ], [true, true]);
    $libraries = $admin . 'Service\\Setup\\BundledLibraries';
    $check('[DC19] BundledLibraries names PDF and PHONE and answers unavailable() and available()', [
        \defined($libraries . '::PDF') && \is_array(\constant($libraries . '::PDF')),
        \defined($libraries . '::PHONE') && \is_array(\constant($libraries . '::PHONE')),
        $method($libraries, 'unavailable')[0] ?? null,
        $method($libraries, 'available')[0] ?? null,
    ], [true, true, 'public', 'public']);

    // == [DC20] a field's display layout as the picker stores it ============================================
    // The run's own layouts: a template override named grid, the plugin's own grid and default (as the stand-in
    // plugin helper below finds them), and the plugin's default.php under JPATH_PLUGINS for the last resort.
    $layouts = [
        'override' => $scratch . '/templates/runtpl/html/plg_alfa-form-fields_runfield/grid.php',
        'own grid' => $scratch . '/own-layouts/grid.php',
        'own default' => $scratch . '/own-layouts/default.php',
        'plugin default' => $scratch . '/plugins/alfa-form-fields/runfield/tmpl/default.php',
    ];
    foreach ($layouts as $path) {
        is_dir(\dirname($path)) || mkdir(\dirname($path), 0o700, true);
        file_put_contents($path, "<?php\n");
    }
    \Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper::$folder = $scratch . '/own-layouts';
    $resolve = new ReflectionMethod($admin . 'Helper\\FieldsHelper', 'resolveLayoutPath');
    $read = [];
    foreach (['runtpl:grid', '_:grid', 'grid', ''] as $stored) {
        $path = $resolve->invoke(null, $stored, 'runfield');
        $read[$stored === '' ? '(empty)' : $stored] = array_search($path, $layouts, true) ?: $path;
    }
    $check('[DC20] <template>:<layout> is the override, _:<layout> the plugin\'s own, a bare name and an empty one the default', $read, [
        'runtpl:grid' => 'override',
        '_:grid' => 'own grid',
        'grid' => 'own default',
        '(empty)' => 'own default',
    ]);

    // == [DC21] a method plugin's display events: optional, asked only of its own implementation ==================
    $plugin = new ReflectionClass(\Alfa\Component\Alfa\Administrator\Plugin\Plugin::class);
    $check('[DC21] ★ onItemView and onCartView are optional: their defaults in the base are empty, not abstract', [
        $plugin->getMethod('onItemView')->isAbstract(), $plugin->getMethod('onCartView')->isAbstract(), $plugin->getMethod('onCartViewAssets')->isAbstract(),
    ], [false, false, false]);
    $askers = [
        'product page' => [$siteSrc . '/View/Item/HtmlView.php', ['$plugins->draws($plugin, $event->getName())']],
        'cart' => [$siteSrc . '/Service/Cart/CartPluginDispatch.php', ["\$plugins->draws(\$plugin, 'onCartView')", "\$plugins->draws(\$plugin, 'onCartViewAssets')"]],
        'order pages' => [$siteSrc . '/Service/Order/GatewayOfRecord.php', ['$plugins->draws($gateway, $event->getName())']],
    ];
    $asked = [];
    foreach ($askers as $where => [$file, $calls]) {
        $text = (string) file_get_contents($file);
        // A display event asked through declares(), which a base's empty default answers too (the cart asks its
        // carrier's quote, no display event, through declares(), as it should).
        $asked[$where] = array_map(static fn (string $call): bool => str_contains($text, $call), $calls)
            + ['declares' => (bool) preg_match("/declares\\([^)]*(?:'onItemView'|'onCartView'|'onCartViewAssets'|\\\$event->getName\\(\\))/", $text)];
    }
    $check('[DC21] ★ the core asks the display events through draws(), never through declares(): the product page, the cart (its panels and its assets), the order pages', $asked, [
        'product page' => [true, 'declares' => false],
        'cart' => [true, true, 'declares' => false],
        'order pages' => [true, 'declares' => false],
    ]);
    $places = new ReflectionMethod(\Alfa\Component\Alfa\Administrator\Event\ItemFields\Concern\HasSurfaces::class, 'surfaceFor');
    $check('[DC21] a place an event does not offer stays out of a plugin\'s reach: the place maker is protected, and the product page event of a method offers no buy form or sections place', [
        $places->isProtected(),
        method_exists(\Alfa\Component\Alfa\Administrator\Event\Payments\ItemViewEvent::class, 'buyForm'),
        method_exists(\Alfa\Component\Alfa\Administrator\Event\Shipments\ItemViewEvent::class, 'sections'),
    ], [true, false, false]);

    // == [DC22] the customer's choice in words ================================================================
    $prepare = new \Alfa\Component\Alfa\Administrator\Event\ItemFields\PrepareForCartEvent('onPrepareForCart', ['item' => new stdClass(), 'field' => new stdClass(), 'payload' => '{}']);
    $unsaid = $prepare->getWords();
    $prepare->setWords(['en-GB' => ' 3 letters ', 'el_gr' => '3 γράμματα', 'fr-FR' => '']);
    $bySaid = $prepare->getWords();
    $prepare->setWords(['en-GB' => '<b>Ada</b>']);
    $taken = explode('|', (string) (new ReflectionMethod($prepare, 'setWords'))->getParameters()[0]->getType());
    sort($taken);
    // == [DC23] who draws a field's actions ==================================================================
    $drawn = [];
    foreach ([\dirname($adminSrc) . '/tmpl', \dirname($adminSrc) . '/layouts'] as $folder) {
        foreach ($files($folder) as $file) {
            preg_match_all("/getItemFieldActions\\(.*?scope:\\s*'(\\w+)'/s", (string) file_get_contents($file), $scopes);
            array_push($drawn, ...$scopes[1]);
        }
    }
    sort($drawn);
    $said = (string) file_get_contents($adminSrc . '/Event/ItemFields/GetFieldActionsEvent.php');
    $check('[DC23] ★ the variants\' and the options\' screens draw a field\'s actions, no screen a product\'s or an order line\'s, as the event says; the REST API takes all four', [
        $drawn,
        preg_match("/'combination'[^']*draws.*'option'[^']*draws.*'item'[^']*no screen draws them, the REST API.*'order'[^']*no screen draws them, the REST API/s", $said),
        \Alfa\Component\Alfa\Administrator\Service\ItemFields\ItemFieldActions::SCOPES,
    ], [['combination', 'option'], 1, ['item', 'combination', 'option', 'order']]);

    $check('[DC22] ★ PrepareForCartEvent::setWords() takes one text or a text by language and getWords() gives them by the tag the order keeps, as they were typed; said again, they replace what was said; none until the plugin says some', [
        $unsaid, $bySaid, $prepare->getWords(), $taken,
    ], [[], ['en_gb' => '3 letters', 'el_gr' => '3 γράμματα'], ['en_gb' => '<b>Ada</b>'], ['array', 'string']]);

    echo "\ndeveloper contract: {$pass} passed, {$fail} failed\n";

    exit($fail === 0 ? 0 : 1);
}

namespace Alfa\Component\Alfa\Administrator\Plugin {
    /**
     * Stand-in for the plugin registry in [DC20]: the field layout resolver asks it for a plugin's own layout of a
     * name, and it answers the run's own folder, so no plugin, template or site is read. The real registry boots with
     * the site; this suite does not boot one.
     *
     * @since  3.0.0
     */
    final class AlfaPluginHelper
    {
        /**
         * The folder of the plugin's own layouts, the run's.
         *
         * @var string
         * @since  3.0.0
         */
        public static string $folder = '';

        /**
         * The one registry.
         *
         * @return self The stand-in.
         *
         * @since  3.0.0
         */
        public static function get(): self
        {
            return new self();
        }

        /**
         * A plugin's own layout of a name, in the run's folder.
         *
         * @param PluginId $id The plugin.
         * @param string $layout The layout's name.
         *
         * @return string Its path.
         *
         * @since  3.0.0
         */
        public function layoutPath(PluginId $id, string $layout): string
        {
            return self::$folder . '/' . $layout . '.php';
        }
    }
}
