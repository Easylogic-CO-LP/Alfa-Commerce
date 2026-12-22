<?php

/**
 * THE SETUP CHECKLIST ASKS FOR THE SITE LANGUAGE TO BE A PUBLISHED CONTENT LANGUAGE, BEFORE THE SHOP'S TEXTS ARE WRITTEN.
 *
 *   CL1  ★ the step is core's: recommended, never required (the shop works either way), leading to Content Languages,
 *        listed among the first steps, after the currency and before the tax, so before categories and products;
 *   CL2  ★ done when the site language is the default content language, and when the languages could not be read
 *        (nothing can be said); not done when the site language is not a published content language, when none is
 *        set and when no content language is published;
 *   CL3  ★ its reason names the site language and the language used in its place, as Content Languages names them,
 *        when a site language is set and another is used; otherwise the sentence that names none;
 *   CL4  ★ the words: its label, its reason with both languages, the sentence that names none; the bell of the same
 *        case says, as the step does, that the texts written before are not moved to the language published;
 *   CL5  ★ the checklist is read again when a content language is saved, published from the list, put in any other
 *        state or deleted (the alfasync plugin), as the step's answer follows the languages published.
 *
 * Reads only: the languages the helper uses are set in this process alone (its kept reading of them) and put back at
 * the end; nothing is written. The words are read from the component's own copy of its language file where it has one
 * (a build laid over a site), else from the installed one.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/content-language-step-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Setup\CoreSetupProvider;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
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

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got:  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n        want: " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

$state = new ReflectionProperty(MultilingualHelper::class, 'defaultLanguage');
$kept = $state->getValue();

/**
 * The languages as the helper reads them, as getDefaultLanguageTag() keeps them: the site language set ('' for none),
 * the content language used, whether they could be read, whether any is published; the site language is the one used
 * only when it is set and published (with none published, the one used is the site language, unpublished).
 */
$languagesAre = static function (string $site, string $used, bool $read = true, bool $published = true) use ($state): void {
    $state->setValue(null, ['configured' => $site, 'used' => $used, 'valid' => $published && $site !== '' && $site === $used, 'read' => $read, 'published' => $published]);
};
$name = static fn (string $tag): string => htmlspecialchars_decode(MultilingualHelper::languageLabel(langCode: $tag), ENT_QUOTES);

try {
    $steps = [];

    foreach ((new CoreSetupProvider())->checks() as $one) {
        $steps[$one->id] = $one;
    }

    $step = $steps['language.content'] ?? null;

    // ── CL1 ───────────────────────────────────────────────────────────────────
    echo "CL1 the step\n";
    $check(
        'CL1 ★ core\'s, recommended, its reason, leading to Content Languages',
        $step === null ? null : [$step->label, $step->tier, $step->reason, $step->cta, $step->isValid()],
        ['COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_LABEL', SetupCheck::TIER_RECOMMENDED, 'COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_REASON', 'index.php?option=com_languages&view=languages', true],
    );
    $check(
        'CL1 ★ after the currency and before the tax, so before the categories and the products',
        $step === null ? null : [
            $step->priority < $steps['store.currency']->priority,
            $step->priority > $steps['tax.configured']->priority,
            $step->priority > $steps['catalog.category']->priority,
        ],
        [true, true, true],
    );

    if ($step === null) {
        throw new RuntimeException('no step language.content');
    }

    // ── CL2 ───────────────────────────────────────────────────────────────────
    echo "CL2 its answer\n";
    $answers = [];

    foreach ([['en_gb', 'en_gb'], ['el_gr', 'en_gb'], ['', 'en_gb'], ['el_gr', 'el_gr', true, false], ['el_gr', 'en_gb', false]] as $case) {
        $languagesAre(...$case);
        $answers[] = $step->run();
    }

    $check(
        'CL2 ★ done with the site language the content language used, or unread; not done when it is another, none is set, none is published',
        $answers,
        [SetupCheck::STATE_PASS, SetupCheck::STATE_FAIL, SetupCheck::STATE_FAIL, SetupCheck::STATE_FAIL, SetupCheck::STATE_PASS],
    );

    // ── CL3 ───────────────────────────────────────────────────────────────────
    echo "CL3 its reason\n";
    $languagesAre('el_gr', 'en_gb');
    $named = $step->reasonArgumentsNow();
    $check(
        'CL3 ★ the site language and the one used in its place, by the names Content Languages gives them',
        [$named, $step->reasonFor($named)],
        [[$name('el_gr'), $name('en_gb')], 'COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_REASON'],
    );
    $unnamed = [];

    foreach ([['', 'en_gb'], ['el_gr', 'el_gr', true, false]] as $case) {
        $languagesAre(...$case);
        $none = $step->reasonArgumentsNow();
        $unnamed[] = [$none, $step->reasonFor($none)];
    }

    $check(
        'CL3 ★ no site language set, or no content language published: the sentence that names none',
        $unnamed,
        [[[], 'COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_UNNAMED'], [[], 'COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_UNNAMED']],
    );

    // ── CL4 ───────────────────────────────────────────────────────────────────
    echo "CL4 the words\n";
    $own = JPATH_ADMINISTRATOR . '/components/com_alfa/languages/en-GB/com_alfa.ini';
    $words = (array) (parse_ini_file(is_file($own) ? $own : JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini', false, INI_SCANNER_RAW) ?: []);
    $reason = (string) ($words['COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_REASON'] ?? '');
    $check(
        'CL4 ★ the label, the reason naming both languages, the sentence naming none',
        [
            (string) ($words['COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_LABEL'] ?? '') !== '',
            str_contains($reason, '%1$s') && str_contains($reason, '%2$s'),
            (string) ($words['COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_UNNAMED'] ?? '') !== '' && !str_contains((string) ($words['COM_ALFA_SETUP_CHECK_CONTENT_LANGUAGE_UNNAMED'] ?? ''), '%'),
        ],
        [true, true, true],
    );
    $check(
        'CL4 ★ the step and the bell of the same case both say the texts written before are not moved to the language published',
        [str_contains($reason, 'are not moved to it'), str_contains((string) ($words['COM_ALFA_NOTIFY_CONTENT_LANGUAGE_MSG'] ?? ''), 'are not moved to it')],
        [true, true],
    );

    // ── CL5 ───────────────────────────────────────────────────────────────────
    echo "CL5 the checklist follows the content languages\n";
    $plugin = (string) file_get_contents(JPATH_PLUGINS . '/system/alfasync/src/Extension/Alfasync.php');
    $check(
        'CL5 ★ a content language saved or published, put in another state, or deleted marks the checklist out of date',
        [
            str_contains($plugin, "\$this->invalidateSetup('content language saved');"),
            preg_match("~\\\$context === 'com_languages\\.language' && \\\$value === 1\\) \\{\\s+\\\$this->handleContentSave\\(\\\$context\\);\\s+\\} elseif \\(\\\$context === 'com_languages\\.language' && !\\\$this->paused\\(\\)\\) \\{~", $plugin) === 1,
            str_contains($plugin, "\$this->invalidateSetup('content language state changed');"),
            str_contains($plugin, "\$this->invalidateSetup('content language deleted');"),
        ],
        [true, true, true, true],
    );
} catch (\Throwable $e) {
    $check('the arms ran to their end', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no error');
} finally {
    $state->setValue(null, $kept);
}

echo "\ncontent language step: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
