<?php

/**
 * A LANGUAGE IS LOADED ONLY BY A TAG OF AN INSTALLED LANGUAGE.
 *
 * Joomla makes file names out of the tag it is given: a Language made for a tag runs language/<tag>/localise.php and
 * reads language/<tag>/langmetadata.xml and language/overrides/<tag>.override.ini; a load reads
 * language/<tag>/<extension>.ini. A tag that is a path (../../../tmp/x) reads, or runs, a file outside the language
 * folders. Every place of ours that makes or loads a language with a tag now takes the tag through one check,
 * InstalledLanguage::tag(): Joomla's shape (el-GR) and a language installed on that side of the site. Anything else is
 * never loaded and the place falls back (the application's language, or English). A plugin type posted with a form
 * names a file too (the plugin's params.xml and language file): only a plugin of the group, by its folder, is loaded.
 *
 * Each check plants a language folder outside the site (a localise.php that records it ran, a com_alfa.ini and a
 * joomla.ini with marked words) and gives its path, climbed to from the language folder, where a tag is taken.
 *
 *   [T1] ★ the one check: an installed tag of each side passes as it is; a path, markup, the storage spelling, a tag
 *        of no installed language and the wrong case do not.
 *   [T2] ★ Preview email and Send test (the administrator's lang, the REST API's after its own match): a path or a tag
 *        of no installed language is never loaded, the e-mail is in the application's language; an installed tag
 *        still is, words and lang.
 *   [T3] ★ the default texts of e-mails and documents (one Language made per tag): a path never makes a Language,
 *        its localise.php never runs, the text is English's; an installed tag still answers in its language.
 *   [T4] ★ a notice's own language (the text a staff message keeps, a document's numbers): a path is refused before a
 *        Language is made; the shop's administrator language being a path, the text is said in English; an
 *        installed tag still makes its language.
 *   [T5] ★ a document's numbers: a document whose language is a path, or no installed language, prints English's
 *        separators, never the planted ones; one in an installed language prints that language's.
 *   [T6] the storefront menu items' titles: a path is never loaded, the title is English's; an installed tag still
 *        writes its own.
 *   [T7] ★ a plugin type posted with a payment, shipment or field form: a path loads no params.xml and no language
 *        file; a plugin of the group still loads its settings and its words.
 *   [T8] ★ every place of the component that makes a Language, loads one in a tag, or builds a language file's path
 *        from a value, takes the tag through InstalledLanguage::tag() in the same function, or writes a fixed tag,
 *        or reuses a Language's own (->getTag()).
 *
 * Joomla's libraries and a stand-in application whose language records each load: nothing reaches a database.
 *
 *   php tests/admin/language-tag-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/language-tag-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$layouts = $installed ? $component . '/layouts' : $component . '/administrator/layouts';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($adminSrc . '/Service/Order/EmailService.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's sources: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

foreach ([$docroot . '/administrator/language/el-GR', $docroot . '/language/el-GR'] as $greek) {
    if (!is_file($greek . '/langmetadata.xml')) {
        fwrite(STDERR, "The Greek language is not installed under {$greek}: the suite reads an installed language besides English.\n");
        exit(2);
    }
}

// The site's configuration as this run names it: a database no one listens on, so nothing reaches one.
final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'language_tag_suite';
    public $password = '';
    public $db = 'language_tag_suite';
    public $dbprefix = 'x_';
    public $secret = 'language-tag-suite';
    public $live_site = '';
    public $debug = false;
}

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/Components.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\EmailLayouts;
use Alfa\Component\Alfa\Administrator\Helper\InstalledLanguage;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentRenderer;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Setup\MenuProvisioningService;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;

/**
 * The application's language, recording each load: the extension and the language it was asked in.
 */
final class LanguageTagSuiteLanguage extends Language
{
    /** @var list<array{0: string, 1: string}> */
    public array $loads = [];

    public function load($extension = 'joomla', $basePath = JPATH_BASE, $lang = null, $reload = false, $default = true)
    {
        $this->loads[] = [(string) $extension, (string) ($lang ?: $this->lang)];

        return parent::load($extension, $basePath, $lang, $reload, $default);
    }
}

/**
 * The planted folders whose localise.php ran: a Language was made for a tag that climbs to them.
 */
final class LanguageTagSuitePlanted
{
    /** @var list<string> */
    public static array $ran = [];
}

/**
 * The administrator application, as a layout and the e-mail ask it: its language, its template, its settings' defaults.
 */
final class LanguageTagSuiteApplication
{
    public function __construct(public Language $language)
    {
    }

    public function getLanguage(): Language
    {
        return $this->language;
    }

    public function getTemplate(bool $params = false): object|string
    {
        return $params ? (object) ['template' => 'atum', 'params' => new \Joomla\Registry\Registry(), 'inheritable' => 0, 'parent' => ''] : 'atum';
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return $default;
    }

    public function isClient(string $client): bool
    {
        return $client === 'administrator';
    }

    public function getName(): string
    {
        return 'administrator';
    }
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};
$setStatic = static function (string $class, string $property, mixed $value): void {
    $reflection = new ReflectionProperty($class, $property);
    $reflection->setValue(null, $value);
};
$attempt = static function (callable $call): mixed {
    try {
        return $call();
    } catch (Throwable $e) {
        return 'threw ' . $e::class;
    }
};

echo "A language is loaded only by a tag of an installed language\n" . str_repeat('=', 70) . "\n";

// ── The planted languages ───────────────────────────────────────────────────
require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
// One folder per place, so each place's own localise.php tells whether it ran there.
$planted = sys_get_temp_dir() . '/alfa-language-tag-suite-' . getmypid();
$plant = static function (string $place) use ($planted): string {
    $folder = $planted . '/' . $place;
    @mkdir($folder . '/params', 0777, true);
    $ran = "<?php\nLanguageTagSuitePlanted::\$ran[] = " . var_export($place, true) . ";\n";
    file_put_contents($folder . '/localise.php', $ran);
    file_put_contents($folder . '/langmetadata.xml', '<?xml version="1.0" encoding="utf-8"?><metafile client="administrator"><name>Planted</name><metadata><name>Planted</name><tag>xx-XX</tag></metadata></metafile>');
    file_put_contents($folder . '/joomla.ini', "DECIMALS_SEPARATOR=\"PLANTED\"\nTHOUSANDS_SEPARATOR=\"PLANTED\"\n");
    file_put_contents($folder . '/com_alfa.ini', "COM_ALFA_ORDEREMAIL_VIEW_ORDER=\"PLANTED\"\nCOM_ALFA_SETUP_MENU_TITLE_SHOP=\"PLANTED\"\n");
    file_put_contents($folder . '/params/params.xml', '<?xml version="1.0" encoding="utf-8"?><form><fields name="paymentsparams"><fieldset name="planted"><field name="planted_field" type="text"/></fieldset></fields></form>');

    // The folder as a tag climbs to it from any language folder: past the root, then down.
    return str_repeat('../', 24) . ltrim($folder, '/');
};
$ran = static fn (string $place): bool => \in_array($place, LanguageTagSuitePlanted::$ran, true);
$ini = static fn (string $file, string $key): ?string => (parse_ini_file($file) ?: [])[$key] ?? null;

// The e-mail's layouts from this copy, the component enabled as Joomla's layouts ask, the shop's default content
// language as English.
$setStatic(EmailLayouts::class, 'paths', [$layouts]);
Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);
$setStatic(MultilingualHelper::class, 'defaultLanguage', ['configured' => 'en-GB', 'used' => 'en-GB', 'valid' => true, 'read' => true, 'published' => true]);
$application = static function (string $tag) use ($setStatic): LanguageTagSuiteLanguage {
    $language = new LanguageTagSuiteLanguage($tag);
    Factory::$language = $language;
    // The stand-in application, which is no CMSApplicationInterface: only what a layout and the e-mail ask.
    $setStatic(Factory::class, 'application', new LanguageTagSuiteApplication($language));

    return $language;
};
$application('en-GB');
$guarded = class_exists(InstalledLanguage::class);

try {
    // ── T1 ──────────────────────────────────────────────────────────────────────
    echo "T1 the one check\n";
    $path = $plant('check');
    $tag = static fn (string $tag, string $client = 'administrator'): ?string => $guarded ? InstalledLanguage::tag(tag: $tag, client: $client) : 'no check';
    $check('[T1] ★ an installed tag of each side passes as it is', [$tag('en-GB'), $tag('el-GR'), $tag('en-GB', 'site'), $tag('el-GR', 'site')], ['en-GB', 'el-GR', 'en-GB', 'el-GR']);
    $check('[T1] ★ a path, markup, the storage spelling, no installed language, the wrong case and nothing do not', [
        $tag($path),
        $tag($path, 'site'),
        $tag('../../../tmp'),
        $tag('el-GR"><b>x</b>'),
        $tag('el_gr'),
        $tag('xx-XX'),
        $tag('EL-gr'),
        $tag(''),
    ], [null, null, null, null, null, null, null, null]);

    // ── T2 ──────────────────────────────────────────────────────────────────────
    echo "T2 Preview email and Send test\n";
    $mailPath = $plant('mail');
    $render = static function (string $emailTag) use ($application): array {
        $language = $application('en-GB');
        $html = (string) (new ReflectionMethod(EmailService::class, 'renderEmailHtml'))->invoke(
            null,
            ['intro' => '<p>Your order changed its status.</p>'],
            [],
            'emails.order.default',
            ['langTag' => $emailTag, 'recipient' => 'customer', 'orderUrl' => 'https://shop.example/order/12', 'items' => [], 'payments' => [], 'shipments' => [], 'downloads' => []],
        );
        preg_match('~<html\b[^>]*\blang="([^"]*)"~', $html, $lang);
        $tags = array_values(array_unique(array_column(array_filter($language->loads, static fn (array $load): bool => $load[0] === 'com_alfa'), 1)));

        return ['lang' => $lang[1] ?? null, 'loaded' => $tags, 'planted' => str_contains($html, 'PLANTED')];
    };
    $check('[T2] ★ a path asked for: never loaded, its words never printed, the e-mail in the application\'s language', $render($mailPath), ['lang' => 'en-GB', 'loaded' => ['en-GB'], 'planted' => false]);
    $check('[T2] ★ a tag of no installed language (xx-XX): never loaded, the e-mail in the application\'s language', $render('xx-XX'), ['lang' => 'en-GB', 'loaded' => ['en-GB'], 'planted' => false]);
    $check('[T2] an installed tag (el-GR) is still loaded: the e-mail\'s words and lang are Greek', $render('el-GR'), ['lang' => 'el-GR', 'loaded' => ['en-GB', 'el-GR'], 'planted' => false]);
    $check('[T2] no planted file ran', $ran('mail'), false);

    // ── T3 ──────────────────────────────────────────────────────────────────────
    echo "T3 the default texts of e-mails and documents\n";
    $defaultsPath = $plant('defaults');
    $application('en-GB');
    $english = $ini(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini', 'COM_ALFA_SETUP_MENU_TITLE_SHOP');
    $greek = $ini(JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini', 'COM_ALFA_SETUP_MENU_TITLE_SHOP');
    $first = static fn (string $tag): string => (string) $attempt(static fn (): string => MultilingualHelper::firstTranslated(key: 'COM_ALFA_SETUP_MENU_TITLE_SHOP', langTag: $tag));
    $check('[T3] ★ a path never makes a Language: its localise.php never runs, the text is English\'s', [$first($defaultsPath), $ran('defaults')], [$english, false]);
    // What the arm saw, said whatever it decides (build 86: red on the demo alone, with no override there): the key,
    // the text firstTranslated() answered and the shipped Greek and English texts, each by a prefix; whether Alfa takes
    // el-GR for an installed administrator language; and the files a Language of el-GR made as the helper makes it
    // loaded com_alfa from, each with whether it was loaded.
    // The helper is asked once for el-GR, here, so that what it threw is kept with where (build 88, the demo: "threw
    // Error"): the first Language made of a tag runs the tag's localise.php, which require_once never runs again, so a
    // second asking, or the Language below, may not throw. The localise files the asking ran are named too.
    $thrownBy = '';
    $includedBefore = get_included_files();

    try {
        $answered = MultilingualHelper::firstTranslated(key: 'COM_ALFA_SETUP_MENU_TITLE_SHOP', langTag: 'el-GR');
    } catch (Throwable $e) {
        $answered = 'threw ' . $e::class;
        $thrownBy = '; it threw ' . $e::class . ': ' . $e->getMessage() . ' at ' . str_replace(JPATH_ROOT . '/', '', $e->getFile()) . ':' . $e->getLine()
            . ', called from ' . implode(' < ', array_map(
                static fn (array $frame): string => basename($frame['file'] ?? '?') . ':' . ($frame['line'] ?? '?'),
                \array_slice($e->getTrace(), 0, 3),
            ));
    }

    $localiseRan = array_values(array_filter(
        array_diff(get_included_files(), $includedBefore),
        static fn (string $file): bool => str_contains(basename($file), 'localise'),
    ));
    $thrownBy .= '; the asking ran ' . ($localiseRan === [] ? 'no localise file' : implode(', ', str_replace(JPATH_ROOT . '/', '', $localiseRan)));
    $prefix = static fn (?string $text): string => $text === null ? '(none)' : '"' . mb_substr($text, 0, 40) . '"';
    $loadedFrom = $attempt(static function (): array {
        $greekLanguage = Factory::getContainer()->get(LanguageFactoryInterface::class)->createLanguage('el-GR');
        $greekLanguage->load(extension: 'com_alfa', basePath: JPATH_ADMINISTRATOR);
        $files = [];

        foreach ($greekLanguage->getPaths('com_alfa') as $file => $loaded) {
            $files[] = str_replace(JPATH_ROOT . '/', '', (string) $file) . ($loaded ? ' (loaded)' : ' (not loaded)');
        }

        return ['files' => $files, 'says' => $greekLanguage->_('COM_ALFA_SETUP_MENU_TITLE_SHOP')];
    });
    echo '  note [T3] key COM_ALFA_SETUP_MENU_TITLE_SHOP: answered ', $prefix($answered), ', shipped el-GR ', $prefix($greek), ', shipped en-GB ', $prefix($english),
        '; InstalledLanguage::tag(el-GR) ', var_export($tag('el-GR'), true), '; a Language of el-GR loaded com_alfa from ',
        \is_array($loadedFrom) ? (implode(', ', $loadedFrom['files']) ?: 'no file') . ' and says ' . $prefix((string) $loadedFrom['says']) : (string) $loadedFrom, $thrownBy, "\n";
    $check('[T3] an installed tag (el-GR) still answers in its language', [$answered === $greek, $greek !== null && $greek !== $english], [true, true]);

    // ── T4 ──────────────────────────────────────────────────────────────────────
    echo "T4 a notice's own language\n";
    $noticePath = $plant('notice');
    $own = $attempt(static fn (): string => NotificationText::own(tag: $noticePath)->getTag());
    $check('[T4] ★ a path is refused before a Language is made: its localise.php never runs', [$own, $ran('notice')], ['threw InvalidArgumentException', false]);
    $administratorPath = $plant('administrator');
    $setStatic(NotificationText::class, 'administrator', $administratorPath);
    $said = $attempt(static fn (): array => NotificationText::snapshotWithLanguage(text: NotificationText::of('COM_ALFA_TITLE_ORDERS')));
    $check('[T4] ★ the shop\'s administrator language being a path, the text is said in English, nothing planted ran', [$said[1] ?? $said, $ran('administrator')], ['en-GB', false]);
    $setStatic(NotificationText::class, 'administrator', 'en-GB');
    $check('[T4] an installed tag still makes its own language', $attempt(static fn (): string => NotificationText::own(tag: 'el-GR')->getTag()), 'el-GR');

    // ── T5 ──────────────────────────────────────────────────────────────────────
    echo "T5 a document's numbers\n";
    $documentPath = $plant('document');
    $separators = static fn (string $tag): mixed => $attempt(static fn (): array => DocumentRenderer::separators((object) ['language' => $tag]));
    $englishSeparators = [
        'decimal' => $ini(JPATH_ADMINISTRATOR . '/language/en-GB/joomla.ini', 'DECIMALS_SEPARATOR'),
        'thousands' => $ini(JPATH_ADMINISTRATOR . '/language/en-GB/joomla.ini', 'THOUSANDS_SEPARATOR'),
    ];
    $greekSeparators = [
        'decimal' => $ini(JPATH_ADMINISTRATOR . '/language/el-GR/joomla.ini', 'DECIMALS_SEPARATOR'),
        'thousands' => $ini(JPATH_ADMINISTRATOR . '/language/el-GR/joomla.ini', 'THOUSANDS_SEPARATOR'),
    ];
    $check('[T5] ★ a document whose language is a path prints English\'s separators; nothing planted is read or run', [$separators($documentPath), $ran('document')], [$englishSeparators, false]);
    $check('[T5] a document in no installed language (xx-XX) prints English\'s separators', $separators('xx-XX'), $englishSeparators);
    $check('[T5] a document in an installed language (el-GR) prints that language\'s', $separators('el-GR'), $greekSeparators);

    // ── T6 ──────────────────────────────────────────────────────────────────────
    echo "T6 the storefront menu items' titles\n";
    $menuPath = $plant('menu');
    $title = static fn (string $tag): mixed => $attempt(static fn (): string => (string) (new ReflectionMethod(MenuProvisioningService::class, 'title'))->invoke(null, 'COM_ALFA_SETUP_MENU_TITLE_SHOP', $tag));
    $check('[T6] a path is never loaded: the title is English\'s, nothing planted ran', [$title($menuPath), $ran('menu')], [$english, false]);
    $check('[T6] an installed tag (el-GR) still writes its own title', $title('el-GR'), $greek);

    // ── T7 ──────────────────────────────────────────────────────────────────────
    echo "T7 a plugin type posted with a form\n";
    $pluginPath = $plant('plugin');
    $pluginForm = static function (string $posted) use ($application): array {
        $language = $application('en-GB');
        $form = new Form('language-tag-suite-' . md5($posted));
        $form->load('<form><fieldset name="main"><field name="type" type="text"/></fieldset></form>');
        AlfaHelper::addPluginForm(form: $form, data: ['type' => $posted], values: [], type: 'payments');
        $xml = (string) $form->getXml()->asXML();
        $plugins = array_values(array_unique(array_filter(array_column($language->loads, 0), static fn (string $extension): bool => str_starts_with($extension, 'plg_'))));

        return ['planted' => str_contains($xml, 'planted_field'), 'settings' => str_contains($xml, 'paymentsparams'), 'words' => $plugins];
    };
    $check('[T7] ★ a path as the type: no params.xml and no language file are loaded, nothing planted ran', [$pluginForm($pluginPath), $ran('plugin')], [['planted' => false, 'settings' => false, 'words' => []], false]);
    $check('[T7] a plugin of the group (standard) still loads its settings and its words', $pluginForm('standard'), ['planted' => false, 'settings' => true, 'words' => ['plg_alfa-payments_standard']]);
    $check('[T7] a plugin\'s folder only for a plugin\'s names: the item field screen\'s value.xml likewise', [
        $attempt(static fn (): ?string => AlfaHelper::pluginFolder(group: 'alfa-payments', element: 'standard')) === JPATH_ROOT . '/plugins/alfa-payments/standard',
        $attempt(static fn (): ?string => AlfaHelper::pluginFolder(group: 'alfa-item-fields', element: '../../' . ltrim($planted, '/'))),
        $attempt(static fn (): ?string => AlfaHelper::pluginFolder(group: 'alfa-payments', element: 'nosuchplugin')),
        AlfaHelper::loadPluginLanguage(group: 'alfa-payments', element: '../../../tmp'),
    ], [true, null, null, false]);
} finally {
    // The planted folders go, whatever the checks found.
    ProcessEnd::removeTree($planted);
}

// ── T8 ──────────────────────────────────────────────────────────────────────
echo "T8 every place that loads a language\n";

/**
 * A PHP file with its comments blanked, its lines kept, so a comment naming a call is not read and offsets keep lines.
 */
$code = static function (string $source): string {
    $kept = '';

    foreach (token_get_all($source) as $token) {
        if (\is_array($token) && \in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $kept .= str_repeat("\n", substr_count($token[1], "\n"));

            continue;
        }

        $kept .= \is_array($token) ? $token[1] : $token;
    }

    return $kept;
};

/**
 * The arguments of the call whose ( is at $open: each as written, split at its own commas.
 *
 * @return list<string>
 */
$arguments = static function (string $source, int $open): array {
    $depth = 0;
    $quote = null;
    $current = '';
    $out = [];

    for ($i = $open, $n = \strlen($source); $i < $n; $i++) {
        $char = $source[$i];

        if ($quote !== null) {
            $current .= $char;
            $quote = $char === $quote && $source[$i - 1] !== '\\' ? null : $quote;

            continue;
        }

        if ($char === "'" || $char === '"') {
            $quote = $char;
            $current .= $char;
        } elseif ($char === '(' || $char === '[') {
            $depth++;
            $current .= $depth === 1 ? '' : $char;
        } elseif ($char === ')' || $char === ']') {
            $depth--;

            if ($depth === 0) {
                $out[] = trim($current);

                break;
            }

            $current .= $char;
        } elseif ($char === ',' && $depth === 1) {
            $out[] = trim($current);
            $current = '';
        } else {
            $current .= $char;
        }
    }

    return array_values(array_filter($out, static fn (string $argument): bool => $argument !== ''));
};

// The tag argument of a call: by name (lang:, tag:), else by its place; null for a call that names no language.
$tagArgument = static function (array $arguments, int $place, array $names): ?string {
    foreach ($arguments as $argument) {
        if (preg_match('/^(\w+):(?!:)\s*(.+)$/s', $argument, $named)) {
            if (\in_array($named[1], $names, true)) {
                return trim($named[2]);
            }

            continue;
        }
    }

    $positional = array_values(array_filter($arguments, static fn (string $argument): bool => !preg_match('/^\w+:(?!:)/', $argument)));

    return $positional[$place] ?? null;
};

$folders = $installed
    ? array_merge(
        [$component, $docroot . '/components/com_alfa', $docroot . '/api/components/com_alfa'],
        array_map(static fn (string $plugin): string => $docroot . '/plugins/' . $plugin, [
            'alfa-form-fields/choice', 'alfa-form-fields/country', 'alfa-form-fields/tel', 'alfa-form-fields/text', 'alfa-form-fields/textarea',
            'alfa-item-fields/choice', 'alfa-payments/standard', 'alfa-shipments/standard', 'console/alfa', 'actionlog/alfa', 'privacy/alfa', 'system/alfasync', 'webservices/alfa',
        ]),
    )
    : [$component . '/administrator', $component . '/site', $component . '/api', $component . '/plugins'];
// The release tool's export: the tags of the installed extensions' manifests on disk, copied into a package, never a
// request's or a record's value, and never a language loaded.
$exempt = ['/PackageHelper.php'];
$sites = [];
$open = [];

foreach ($folders as $folder) {
    if (!is_dir($folder)) {
        continue;
    }

    // Linked folders followed: a docroot that links the component's folders in is read as an installed one.
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS)) as $file) {
        $path = $file->getPathname();

        if (!str_ends_with($path, '.php') || str_contains($path, '/tests/') || str_contains($path, '/vendor/')) {
            continue;
        }

        $source = $code((string) file_get_contents($path));
        $name = substr($path, \strlen($folder) - \strlen(basename($folder)));
        $languageClass = (bool) preg_match('/\bextends\s+Language\b/', $source);
        $found = [];

        // Calls that make a Language, or load one, with a tag.
        preg_match_all('/(createLanguage|new\s+Language|Language::getInstance|LanguageHelper::getMetadata|LanguageHelper::exists|parent::__construct|->load)\s*\(/', $source, $calls, PREG_OFFSET_CAPTURE);

        foreach ($calls[1] as $index => [$call, $offset]) {
            $arguments_ = $arguments($source, $calls[0][$index][1] + \strlen($calls[0][$index][0]) - 1);

            if ($call === '->load') {
                $named = (bool) preg_grep('/^lang:\s/', $arguments_);
                $basePath = isset($arguments_[1]) && preg_match('/JPATH_|basePath|\$base/', $arguments_[1]);

                if (!$named && !(\count($arguments_) >= 3 && $basePath)) {
                    continue;
                }

                $tagged = $tagArgument($arguments_, 2, ['lang']);
            } elseif ($call === 'parent::__construct') {
                if (!$languageClass) {
                    continue;
                }

                $tagged = $tagArgument($arguments_, 0, ['lang']);
            } else {
                $tagged = $tagArgument($arguments_, 0, ['lang', 'tag']);
            }

            $found[] = [$offset, $tagged ?? ''];
        }

        // Paths of language files built from a value.
        preg_match_all('~language/(?:overrides/)?\'\s*\.\s*\$~', $source, $paths, PREG_OFFSET_CAPTURE);

        foreach ($paths[0] as [$match, $offset]) {
            if (!array_filter($exempt, static fn (string $exempted): bool => str_ends_with($path, $exempted))) {
                $found[] = [$offset, 'a path'];
            }
        }

        foreach ($found as [$offset, $tagged]) {
            if ($tagged === 'null' || preg_match('/^\'[a-z]{2,3}-[A-Z]{2}\'$/', $tagged) || preg_match('/^\$\w+(->\w+)*->getTag\(\)$/', $tagged)) {
                continue;
            }

            // The function the call is in, up to the call: the check must come first, in that function.
            $before = substr($source, 0, $offset);
            $start = preg_match_all('/(?<![$\w>])function\b/', $before, $functions, PREG_OFFSET_CAPTURE) ? (int) end($functions[0])[1] : 0;
            preg_match('/function\s+(\w+)/', substr($source, $start, 200), $function);
            $site = $name . ':' . (substr_count($before, "\n") + 1) . ' ' . ($function[1] ?? 'closure');
            $sites[] = $site;

            if (!str_contains(substr($before, $start), 'InstalledLanguage::tag(')) {
                $open[] = $site . ' (' . ($tagged === '' ? 'no tag read' : $tagged) . ')';
            }
        }
    }
}

$sites = array_values(array_unique($sites));
$check('[T8] ★ every language made, loaded in a tag, or found by a path from a value takes its tag through the one check (' . \count($sites) . ' places)', array_values(array_unique($open)), []);
$within = static fn (string $file, string $function): bool => (bool) array_filter($sites, static fn (string $site): bool => str_contains($site, $file . ':') && str_ends_with($site, ' ' . $function));
$check('[T8] the places this suite runs are among them', [
    $within('Order/EmailService.php', 'renderEmailHtml'),
    $within('Helper/MultilingualHelper.php', 'translateInLanguage'),
    $within('Helper/NotificationText.php', '__construct'),
    $within('Document/DocumentRenderer.php', 'render'),
    $within('Setup/MenuProvisioningService.php', 'title'),
    $within('Model/FormfieldModel.php', 'columnName'),
], [true, true, true, true, true, true]);

echo "\nlanguage tag: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
