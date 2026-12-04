<?php

/**
 * A PAGE SECTION'S TRY ON A PRODUCT ASKS THE LANGUAGE IN ITS POPUP, AS THE OWNER RULED: A LIST BESIDE THE PRODUCT AND THE
 * VISITOR, STARTING ON THE EDITOR TAB OPEN WHEN THE POPUP OPENED.
 *
 * The popup had no language of its own: the trial read the page in the language of the editor tab open when the
 * button was pressed, and its help said so; to try another language the editor had to close the popup, open another
 * tab and open it again.
 *
 *   [L1] ★ a list only where there is a choice: a shop of one content language draws nothing (and so posts nothing); a
 *         shop of two draws a Language list, jform[trial_language], of its languages in Joomla's order, by their
 *         editor tab's code, each named as the answer names it, the shop's main language chosen at first.
 *   [L2] ★ the list is the trial's: the codes it offers are the published content languages the trial takes, an
 *         unpublished language not among them.
 *   [L3] ★ the language tried: the one posted when the site has it (el_gr, or Joomla's el-GR); one it has not, or
 *         none, is the shop's main language.
 *   [L4] ★ the popup: the list after the product and the visitor; opening it chooses the editor tab open then, when
 *         the list has it; Try it posts the popup's fields, no language of the script's own; the task reads the
 *         popup's.
 *   [L5] ★ the words: the trial's help no longer speaks of the editor tab; the list's description is plain and
 *         general, with no example case.
 *
 * Joomla's libraries and the component's classes and words, the content languages in a SQLite table in memory; nothing
 * else is read or written.
 *
 *   php tests/admin/section-trial-language-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/section-trial-language-suite.php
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
$component = is_dir(\dirname(__DIR__, 2) . '/administrator/src') ? \dirname(__DIR__, 2) : $docroot . '/administrator/components/com_alfa';
$admin = is_dir($component . '/administrator/src') ? $component . '/administrator' : $component;
$media = is_dir($component . '/media/js') ? $component . '/media' : $docroot . '/media/com_alfa';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($admin . '/forms/pagesection.xml')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

$_SERVER['HTTP_HOST'] ??= 'localhost';
$_SERVER['REQUEST_URI'] ??= '/administrator/index.php';
define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $admin . '/src');

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Registry\Registry;

$language = new Language('en-GB');
$language->load('joomla', JPATH_ADMINISTRATOR, 'en-GB', true, false);
// The component's words: the repository keeps them in languages/, an installed site in administrator/language/.
$wordsFile = is_file($admin . '/languages/en-GB/com_alfa.ini') ? $admin . '/languages/en-GB/com_alfa.ini' : JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini';
(new \ReflectionMethod($language, 'loadLanguage'))->invoke($language, $wordsFile, 'com_alfa');
Factory::$language = $language;

// The content languages, in a table of their own: English (the main one), Greek, French (unpublished).
$db = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'jos_']);
$db->connect();
$db->setQuery('CREATE TABLE jos_languages (lang_id INTEGER PRIMARY KEY, lang_code TEXT, title TEXT, title_native TEXT, sef TEXT, image TEXT, published INT, access INT, ordering INT)')->execute();
$db->setQuery("INSERT INTO jos_languages VALUES (1, 'en-GB', 'English (en-GB)', 'English (United Kingdom)', 'en', 'en_gb', 1, 1, 1), (3, 'fr-FR', 'French (fr-FR)', 'Français (France)', 'fr', 'fr_fr', 0, 1, 3)")->execute();
$container = new Container(Factory::getContainer());
$container->share(DatabaseInterface::class, $db);
$container->share('DatabaseDriver', $db);
Factory::$container = $container;
Factory::$database = $db;
(new \ReflectionProperty(MultilingualHelper::class, 'defaultLanguage'))->setValue(null, ['used' => 'en_gb', 'configured' => 'en-GB', 'published' => ['en-GB'], 'read' => true]);

// The administrator, for the field's layouts and the languages' names.
Factory::$application = new class (new \Joomla\Input\Input([]), new Registry(['secret' => 'suite', 'session_handler' => 'none', 'caching' => 0]), null, $container) extends AdministratorApplication {
    public function getTemplate($params = false)
    {
        return $params ? (object) ['template' => 'atum', 'params' => new Registry(), 'inheritable' => 0, 'parent' => ''] : 'atum';
    }

    public function getLanguage()
    {
        return Factory::$language;
    }

    public function getSession()
    {
        return new \Joomla\CMS\Session\Session(new \Joomla\Session\Storage\RuntimeStorage());
    }

    public function getIdentity()
    {
        return new \Joomla\CMS\User\User();
    }
};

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

echo "A page section's Try on a product: the language in the popup, starting on the editor tab\n" . str_repeat('=', 70) . "\n";

FormHelper::addFieldPrefix('Alfa\\Component\\Alfa\\Administrator\\Field');

/** The popup's Language as the edit screen draws it: '' when nothing is drawn. */
$drawn = static function () use ($admin): string {
    $form = new Form('com_alfa.pagesection.' . uniqid(), ['control' => 'jform']);
    $form->loadFile($admin . '/forms/pagesection.xml');

    try {
        return trim((string) $form->renderField('trial_language'));
    } catch (\Throwable $e) {
        return 'error: ' . $e->getMessage();
    }
};
/** A drawn list's options, value => text, and the one chosen. */
$options = static function (string $html): array {
    preg_match_all('/<option value="([^"]*)"( selected="selected")?>([^<]*)<\/option>/', $html, $found, PREG_SET_ORDER);

    return [
        'options' => array_combine(array_column($found, 1), array_map(static fn (string $text): string => html_entity_decode($text, ENT_QUOTES), array_column($found, 3))) ?: [],
        'chosen' => array_values(array_map(static fn (array $option): string => $option[1], array_filter($found, static fn (array $option): bool => $option[2] !== ''))),
    ];
};
$trialHas = method_exists(SectionTrial::class, 'languages');

// ── L1 ──────────────────────────────────────────────────────────────────────
echo "L1 a list only where there is a choice\n";
$check('[L1] ★ a shop of one content language: nothing drawn, so nothing posted', $drawn(), '');
$db->setQuery("INSERT INTO jos_languages VALUES (2, 'el-GR', 'Greek (el-GR)', 'Ελληνικά', 'el', 'el_gr', 1, 1, 2)")->execute();
$two = $drawn();
$names = $trialHas ? SectionTrial::languages() : [];
$check('[L1] ★ a shop of two: a Language list posted as jform[trial_language], its languages in Joomla\'s order by their editor tab\'s code, the main one chosen at first', [
    str_contains($two, '<select') && str_contains($two, 'name="jform[trial_language]"'),
    $options($two),
], [true, ['options' => ['en_gb' => $names['en_gb'] ?? 'English', 'el_gr' => $names['el_gr'] ?? 'Greek'], 'chosen' => ['en_gb']]]);
$check('[L1] each named as the answer names it (MultilingualHelper::languageName())', [
    $names['en_gb'] ?? null, $names['el_gr'] ?? null,
], [MultilingualHelper::languageName(langCode: 'en_gb'), MultilingualHelper::languageName(langCode: 'el_gr')]);
$check('[L1] labelled Language', (bool) preg_match('/<label[^>]*for="jform_trial_language"[^>]*>\s*Language\s*</', $two), true);

// ── L2 ──────────────────────────────────────────────────────────────────────
echo "L2 the list is the trial's\n";
$check('[L2] ★ the codes offered are the published content languages the trial takes; French, unpublished, is not one', [
    array_keys($names),
    array_values(MultilingualHelper::publishedLanguages()),
    isset($names['fr_fr']),
], [['en_gb', 'el_gr'], ['en_gb', 'el_gr'], false]);

// ── L3 ──────────────────────────────────────────────────────────────────────
echo "L3 the language tried\n";
$check('[L3] ★ posted el_gr or el-GR: Greek; posted fr_fr (not published), de_de (not a language of the site) or nothing: the main language', [
    SectionTrial::language(posted: 'el_gr'), SectionTrial::language(posted: 'el-GR'),
    SectionTrial::language(posted: 'fr_fr'), SectionTrial::language(posted: 'de_de'), SectionTrial::language(posted: ''),
], ['el_gr', 'el_gr', 'en_gb', 'en_gb', 'en_gb']);

// ── L4 ──────────────────────────────────────────────────────────────────────
echo "L4 the popup\n";
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$screen = $read($admin . '/tmpl/pagesection/edit.php');
$script = $read($media . '/js/admin/section-trial.js');
$minified = $read($media . '/js/admin/section-trial.min.js');
$controller = $read($admin . '/src/Controller/PagesectionController.php');
$check('[L4] ★ the list after the product and the visitor', str_contains($screen, "\$this->form->renderField('trial_item') . \$this->form->renderField('trial_visitor') . \$this->form->renderField('trial_language')"), true);
$check('[L4] ★ opening the popup chooses the editor tab open then, when the list has it', [
    str_contains($script, "const languages = trial.querySelector('select[name\$=\"[trial_language]\"]');"),
    (bool) preg_match("/opener\\.addEventListener\\('click', \\(\\) => \\{\\s*const open = openLanguage\\(\\);\\s*if \\(languages && Array\\.from\\(languages\\.options\\)\\.some\\(\\(option\\) => option\\.value === open\\)\\) \\{\\s*languages\\.value = open;/", $script),
], [true, true]);
$check('[L4] ★ Try it posts the popup\'s fields and no language of its own, so a shop of one language posts none', [
    str_contains($script, "new FormData(trial).forEach((value, name) => {"),
    str_contains($script, "data.set('trial_language'"),
    str_contains($minified, 'trial_language') && !str_contains($minified, 'data.set("trial_language"'),
], [true, false, true]);
$check('[L4] ★ the task reads the popup\'s language', str_contains($controller, "\$language = SectionTrial::language(posted: (string) (\$posted['trial_language'] ?? ''));"), true);

// ── L5 ──────────────────────────────────────────────────────────────────────
echo "L5 the words\n";
$words = (array) parse_ini_string($read($wordsFile), false, INI_SCANNER_RAW);
$help = (string) ($words['COM_ALFA_PAGESECTION_TRIAL_HELP'] ?? '');
$description = (string) ($words['COM_ALFA_FORM_DESC_PAGESECTION_TRIAL_LANGUAGE'] ?? '');
$check('[L5] ★ the trial\'s help no longer speaks of the editor tab, and holds no example case (the owner\'s ruling of 4 Dec)', [str_contains($help, 'editor tab'), preg_match('/for example|e\.g\./i', $help)], [false, 0]);
$check('[L5] ★ the list\'s description: plain, general, short', [
    $words['COM_ALFA_FORM_LBL_PAGESECTION_TRIAL_LANGUAGE'] ?? null,
    preg_match('/for example|e\.g\./i', $description),
    str_contains($description, 'It starts on the language of the editor tab you had open.'),
    \strlen($description) > 0 && \strlen($description) <= 330,
], ['Language', 0, true, true]);

echo "\nsection trial language: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
