<?php

/**
 * AN ALIAS IS MADE BY THE RULES OF THE LANGUAGE ITS TEXT IS IN, ONE WAY FOR A SAVE AND FOR THE SEO PREVIEW.
 *
 *   AL1  ★ one alias maker: the save's (the resolver of a row's alias in MultilingualHelper) and the SEO preview's
 *        (SeoController::generateAlias) answer what MultilingualHelper::aliasOf() answers, in every case below, and
 *        the helper transliterates in that one place only;
 *   AL2  ★ a site of one language whose site language is not a published content language (el-GR, its texts kept in
 *        the en_gb row): the default row takes the site language's rules, so its Greek name makes the alias Joomla
 *        makes of it for its own content of all languages (sakos-mixanis), not the row's language's; a Latin name
 *        stays as it is; with no site language set, the row's own rules;
 *   AL3  ★ Joomla's language filter on: each row by its own language's rules; on a site of one language a row other
 *        than the default language's keeps its own language's rules too;
 *   AL4  ★ Unicode Aliases on: the text keeps its own script, in lowercase, in every row;
 *   AL5  ★ the SEO preview: an alias left empty shows the alias the save makes in the tab's row, never one made by
 *        the administrator's language; with no language given, the default content language's row; the alias check
 *        takes the lowercase letters and digits of every script with Unicode Aliases on and a to z and digits with
 *        them off, and neither takes a capital letter or a comma;
 *   AL6  ★ the preview's request names the tab's language: the layout gives it to the script, the script sends it and
 *        the controller reads it.
 *
 * Reads and computes only: the site language, the default content language and Joomla's two switches are set in
 * this process alone (the helper's kept reading of the languages, the application's configuration, the language
 * filter's flag) and put back at the end; nothing is written to the database. The Greek arms compare with Joomla's
 * el-GR pack, whose transliterator makes the Greek forms: without the pack they are skipped, naming it.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/alias-language-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/Languages.php';

use Alfa\Component\Alfa\Administrator\Controller\SeoController;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got:  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n        want: " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n";
};
$skip = static function (string $what, string $why): void {
    echo "  SKIP  {$what}: {$why}\n";
};

$greek = Languages::packInstalled('el-GR');
$noGreek = "Joomla's el-GR language pack is not installed here, whose transliterator makes the Greek forms";

// The settings this process changes, as they are, to be put back.
$state = new ReflectionProperty(MultilingualHelper::class, 'defaultLanguage');
$keptState = $state->getValue();
Multilanguage::isEnabled($app);
$keptFilter = Multilanguage::$enabled;
$keptUnicode = $app->get('unicodeslugs');

/**
 * The languages as the helper reads them: the configured site language and the default content language it uses.
 */
$languagesAre = static function (string $site, string $default) use ($state): void {
    $state->setValue(null, ['configured' => $site, 'used' => $default, 'valid' => $site === $default, 'read' => true, 'published' => true]);
};
$filter = static function (bool $on): void {
    Multilanguage::$enabled = $on;
};
$unicode = static function (bool $on) use ($app): void {
    $app->set('unicodeslugs', $on ? 1 : 0);
};

$resolver = new ReflectionMethod(MultilingualHelper::class, 'resolveSlugValue');
$rulesOf = new ReflectionMethod(MultilingualHelper::class, 'aliasLanguage');
$rules = static fn (string $row): string => (string) $rulesOf->invokeArgs(null, ['langCode' => $row]);
$controller = new SeoController();
$preview = new ReflectionMethod(SeoController::class, 'generateAlias');

// What each of the three makes of a name for a row: the save's resolver, the preview's maker, the helper.
$three = static function (string $name, string $row) use ($resolver, $preview, $controller): array {
    return [
        (string) $resolver->invokeArgs(null, ['rawValue' => '', 'fields' => ['name' => $name], 'langCode' => $row]),
        (string) $preview->invokeArgs($controller, ['text' => $name, 'language' => $row]),
        MultilingualHelper::aliasOf(text: $name, langCode: $row),
    ];
};

$name = 'Σάκος μηχανής';
$elGr = OutputFilter::stringURLSafe($name, 'el-GR');
$enGb = OutputFilter::stringURLSafe($name, 'en-GB');

try {
    // ── AL1 ───────────────────────────────────────────────────────────────────
    echo "AL1 one alias maker\n";
    $cases = [];

    foreach ([[false, false], [true, false], [false, true]] as [$on, $unicodeOn]) {
        $filter($on);
        $unicode($unicodeOn);

        foreach ([['el_gr', 'en_gb'], ['en_gb', 'en_gb']] as [$site, $default]) {
            $languagesAre($site, $default);

            foreach (['en_gb', 'el_gr'] as $row) {
                foreach ([$name, 'Leather Jacket'] as $text) {
                    $made = $three($text, $row);
                    $cases[] = \count(array_unique($made)) === 1;
                }
            }
        }
    }

    $filter(false);
    $unicode(false);
    $check('AL1 ★ the save and the SEO preview make the alias the helper makes, in each of the ' . \count($cases) . ' cases', array_unique($cases), [true]);
    $helperSource = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Helper/MultilingualHelper.php');
    $seoSource = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/SeoController.php');
    $check(
        'AL1 ★ the helper transliterates in one place, and the SEO preview not at all',
        [substr_count($helperSource, 'OutputFilter::stringURLSafe('), substr_count($helperSource, 'OutputFilter::stringUrlUnicodeSlug('), str_contains($seoSource, 'OutputFilter::')],
        [1, 1, false],
    );

    // ── AL2 ───────────────────────────────────────────────────────────────────
    echo "AL2 a site of one language, its language kept in another row\n";
    $filter(false);
    $languagesAre('el_gr', 'en_gb');
    $routed = [$rules('en_gb'), $rules('el_gr'), $rules('de_de')];
    $languagesAre('', 'en_gb');
    $routed[] = $rules('en_gb');
    $languagesAre('el_gr', 'en_gb');
    $check('AL2 ★ the default row by the site language\'s rules, every other row and a site with no language set by the row\'s own', $routed, ['el-GR', 'el-GR', 'de-DE', 'en-GB']);

    if ($greek) {
        $check('AL2 ★ the default row\'s Greek name: the alias Joomla makes of it by the site language, not the row\'s', [$elGr, MultilingualHelper::aliasOf(text: $name, langCode: 'en_gb'), $elGr !== $enGb], ['sakos-mixanis', 'sakos-mixanis', true]);
    } else {
        $skip('AL2 the default row\'s Greek name', $noGreek);
    }

    $check('AL2 ★ a Latin name stays as it is', MultilingualHelper::aliasOf(text: 'Leather Jacket', langCode: 'en_gb'), 'leather-jacket');

    // ── AL3 ───────────────────────────────────────────────────────────────────
    echo "AL3 each row by its own language\n";

    $filter(true);
    $routed = [$rules('en_gb')];
    $languagesAre('el_gr', 'el_gr');
    $routed[] = $rules('en_gb');
    $routed[] = $rules('el_gr');
    $filter(false);
    $languagesAre('en_gb', 'en_gb');
    $routed[] = $rules('el_gr');
    $check('AL3 ★ the language filter on, or a row other than the default language\'s: the row\'s own rules', $routed, ['en-GB', 'en-GB', 'el-GR', 'el-GR']);
    $languagesAre('el_gr', 'en_gb');

    if ($greek) {
        $filter(true);
        $languagesAre('el_gr', 'el_gr');
        $check('AL3 ★ language filter on: the en_gb row by en-GB, the el_gr row by el-GR', [MultilingualHelper::aliasOf(text: $name, langCode: 'en_gb'), MultilingualHelper::aliasOf(text: $name, langCode: 'el_gr')], [$enGb, $elGr]);
        $languagesAre('el_gr', 'en_gb');
        $check('AL3 ★ language filter on, the site language kept in another row: still each row by its own', MultilingualHelper::aliasOf(text: $name, langCode: 'en_gb'), $enGb);
        $filter(false);
        $languagesAre('en_gb', 'en_gb');
        $check('AL3 ★ a site of one language: a row other than the default language\'s by its own language', [MultilingualHelper::aliasOf(text: $name, langCode: 'el_gr'), MultilingualHelper::aliasOf(text: $name, langCode: 'en_gb')], [$elGr, $enGb]);
    } else {
        $skip('AL3 each row by its own language', $noGreek);
    }

    // ── AL4 ───────────────────────────────────────────────────────────────────
    echo "AL4 Unicode Aliases\n";
    $unicode(true);
    $kept = [];

    foreach ([[false, 'el_gr', 'en_gb'], [true, 'el_gr', 'el_gr'], [false, 'en_gb', 'en_gb']] as [$on, $site, $default]) {
        $filter($on);
        $languagesAre($site, $default);
        $kept[] = MultilingualHelper::aliasOf(text: $name, langCode: 'en_gb');
        $kept[] = MultilingualHelper::aliasOf(text: $name, langCode: 'el_gr');
    }

    $check('AL4 ★ the text keeps its script, in lowercase, in every row', array_unique($kept), ['σάκος-μηχανής']);
    $unicode(false);
    $filter(false);

    // ── AL5 ───────────────────────────────────────────────────────────────────
    echo "AL5 the SEO preview\n";
    $verdicts = ['GOOD', 'SPECIAL', 'LONG', 'AUTO'];
    $read = static function (string $title, string $alias, string $language) use ($controller, $verdicts): array {
        $data = $controller->getResultObject(itemId: 0, title: $title, alias: $alias, itemType: 'item', language: $language);
        $said = 'none';

        foreach ((array) $data->analysis as $check) {
            foreach ($verdicts as $kind) {
                if ((string) ($check['message'] ?? '') === Text::_('COM_ALFA_SEO_CHECK_ALIAS_' . $kind)) {
                    $said = $kind;
                }
            }
        }

        return [(string) $data->alias, $said];
    };

    $languagesAre('el_gr', 'en_gb');
    $check(
        'AL5 ★ an empty alias shows the alias the save makes in the tab\'s row, in each row, and by the default language\'s row with none given',
        [$read($name, '', 'en_gb')[0], $read($name, '', 'el_gr')[0], $read($name, '', '')[0], $read('Leather Jacket', '', 'el_gr')],
        [MultilingualHelper::aliasOf(text: $name, langCode: 'en_gb'), MultilingualHelper::aliasOf(text: $name, langCode: 'el_gr'), MultilingualHelper::aliasOf(text: $name, langCode: 'en_gb'), ['leather-jacket', 'GOOD']],
    );

    if ($greek) {
        $check('AL5 ★ an empty alias shows the alias the save makes in the tab\'s row, not one by the administrator\'s language (' . $app->getLanguage()->getTag() . ')', [$read($name, '', 'en_gb'), OutputFilter::stringURLSafe($name) !== $elGr || $app->getLanguage()->getTag() === 'el-GR'], [['sakos-mixanis', 'GOOD'], true]);
        $check('AL5 ★ no language given: the default content language\'s row', $read($name, '', ''), ['sakos-mixanis', 'GOOD']);
    } else {
        $skip('AL5 the alias of an empty alias box', $noGreek);
    }

    $unicode(true);
    $check(
        'AL5 ★ Unicode Aliases on: Greek letters and digits are clean, a capital letter or a comma is not',
        [$read($name, 'σάκος-μηχανής-2', 'el_gr')[1], $read($name, 'Σάκος-μηχανής', 'el_gr')[1], $read($name, 'σάκος,-μηχανής', 'el_gr')[1], $read($name, 'sakos-mixanis', 'el_gr')[1]],
        ['GOOD', 'SPECIAL', 'SPECIAL', 'GOOD'],
    );
    $unicode(false);
    $check(
        'AL5 ★ Unicode Aliases off: only a to z and digits are clean',
        [$read($name, 'σάκος-μηχανής', 'el_gr')[1], $read($name, 'Sakos-mixanis', 'el_gr')[1], $read($name, 'sakos-mixanis-2', 'el_gr')[1]],
        ['SPECIAL', 'SPECIAL', 'GOOD'],
    );

    // ── AL6 ───────────────────────────────────────────────────────────────────
    echo "AL6 the preview's request names the tab's language\n";
    $layout = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/layouts/seo/preview.php');
    $tabs = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/layouts/seo/multilingual.php');
    $script = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/js/admin/seo.js');
    $check(
        'AL6 ★ each tab gives its language to its preview and its script, the script sends it, the controller reads it',
        [
            preg_match('~language:\s+\$tag,~', $tabs) === 1,
            str_contains($layout, "'language' => \$lang,"),
            str_contains($script, "this.language = options.language || '';"),
            str_contains($script, 'language: this.language'),
            str_contains($seoSource, "RequestScalar::cmd(\$input, 'language')"),
        ],
        [true, true, true, true, true],
    );
} catch (\Throwable $e) {
    $check('the arms ran to their end', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no error');
} finally {
    $state->setValue(null, $keptState);
    Multilanguage::$enabled = $keptFilter;
    $app->set('unicodeslugs', $keptUnicode);
}

echo "\nalias language: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
