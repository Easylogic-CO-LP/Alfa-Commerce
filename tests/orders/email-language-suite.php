<?php

/**
 * AN E-MAIL NAMES THE LANGUAGE IT IS WRITTEN IN.
 *
 * The order e-mail's layout wrote <html lang="en"> whatever language its words were in: a Greek e-mail (an order
 * placed in Greek, or Preview email with Greek chosen) was read as English by mail programs and screen readers. The
 * staff message about an order (a card dispute) was a bare piece of HTML with no language at all. Now each e-mail
 * names the language its words are loaded in, as the documents name theirs.
 *
 *   [M1] ★ an e-mail rendered in Greek, in an administrator working in English, is lang="el-GR", and its words are
 *        the Greek ones: the e-mail's language, never the administrator's.
 *   [M2] ★ an e-mail rendered in English, in an administrator working in Greek, is lang="en-GB" with English words.
 *   [M3] an e-mail that names no language is in the application's language, its words and its lang alike.
 *   [M4] a language that is no tag (a path, markup, el_GR) is never loaded: the e-mail is in the application's
 *        language and its lang is that language's tag, nothing else.
 *   [M5] ★ the staff message is a whole document whose lang is the language its text is written in; its text, title
 *        and link escaped; the application's language when it is given no tag.
 *   [M6] the text of a staff message names its language: the shop's administrator language that says it, else English.
 *   [M7] ★ no layout or page builder of the component writes a language of its own: every <html> it draws (the
 *        e-mail and document layouts, the templates, the plugins' layouts, the pages built in code) has a lang taken
 *        from a value, never a fixed one, never none; an e-mail layout takes the e-mail's ($langTag), a document
 *        layout the document's.
 *
 * Joomla's libraries and a stand-in application whose language records each language the component's words are
 * loaded in: nothing reaches a database, nothing is sent. The arms that write Greek (M1, M3, the first of M5, M6) need
 * Joomla's Greek administrator pack (el-GR) installed on the docroot, known by its metadata (harness Languages): Joomla
 * loads no language it has not installed, and the e-mail falls back to the application's; the folder alone, which the
 * package's own Greek files make, is no sign of it. On a docroot without the pack they are skipped, with the reason.
 *
 *   php tests/orders/email-language-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/email-language-suite.php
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

// The site's configuration as this run names it: a database no one listens on, so nothing reaches one.
final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'email_language_suite';
    public $password = '';
    public $db = 'email_language_suite';
    public $dbprefix = 'x_';
    public $secret = 'email-language-suite';
    public $live_site = '';
    public $debug = false;
}

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

use Alfa\Component\Alfa\Administrator\Helper\EmailLayouts;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;

/**
 * The application's language, recording each language the component's words are loaded in. A pack's words are marked
 * with their language on top of what the pack holds, so the e-mail shows whose words it printed, whatever the packs
 * on this docroot hold.
 */
final class EmailLanguageSuiteLanguage extends Language
{
    /** @var list<string> */
    public array $loaded = [];

    public function load($extension = 'joomla', $basePath = JPATH_BASE, $lang = null, $reload = false, $default = true)
    {
        $lang = $lang ?: $this->lang;
        $result = parent::load($extension, $basePath, $lang, $reload, $default);

        if ($extension === 'com_alfa') {
            $this->loaded[] = $lang;
            $this->strings['COM_ALFA_ORDEREMAIL_VIEW_ORDER'] = 'View your order [' . $lang . ']';
        }

        return $result;
    }
}

/**
 * The administrator application, as a layout and the e-mail ask it: its language, its template, its settings' defaults.
 */
final class EmailLanguageSuiteApplication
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
$skipped = 0;
// Joomla's Greek administrator pack on this docroot, known by its metadata, not by its folder (harness Languages): the
// arms that write Greek need it (the header).
require_once \dirname(__DIR__) . '/harness/Languages.php';
$greekPack = Languages::packInstalled('el-GR');
/** An arm that writes Greek, run when the Greek administrator language is installed, else skipped with the reason. */
$greekArm = static function (string $label, callable $arm) use ($greekPack, &$skipped): void {
    if ($greekPack) {
        $arm();

        return;
    }

    $skipped++;
    echo "  SKIP  {$label}: Joomla's Greek administrator pack (el-GR) is not installed on this docroot (its metadata is not there), so no e-mail can be written in Greek here\n";
};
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
$method = static fn (string $class, string $name): ?ReflectionMethod => method_exists($class, $name) ? new ReflectionMethod($class, $name) : null;

echo "An e-mail names the language it is written in\n" . str_repeat('=', 70) . "\n";

// The e-mail's layouts from this copy (the default administrator template's overrides are read from the database
// otherwise), the component enabled as Joomla's layouts ask, the shop's default content language as English.
$setStatic(EmailLayouts::class, 'paths', [$layouts]);
$setStatic(ComponentHelper::class, 'components', ['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);
$setStatic(MultilingualHelper::class, 'defaultLanguage', ['configured' => 'en-GB', 'used' => 'en-GB', 'valid' => true, 'read' => true, 'published' => true]);

/**
 * The order e-mail as a send renders it, in an administrator working in $appTag: the lang of its <html>, the words it
 * printed (marked with their pack's language) and the languages the component's words were loaded in.
 *
 * @return array{lang: string|null, words: string|null, loaded: list<string>}
 */
$render = static function (string $appTag, string $emailTag) use ($setStatic): array {
    $language = new EmailLanguageSuiteLanguage($appTag);
    Factory::$language = $language;
    // The stand-in application, which is no CMSApplicationInterface: only what a layout and the e-mail ask.
    $setStatic(Factory::class, 'application', new EmailLanguageSuiteApplication($language));
    $html = (string) (new ReflectionMethod(EmailService::class, 'renderEmailHtml'))->invoke(
        null,
        ['intro' => $emailTag === 'el-GR' ? '<p>Η παραγγελία σας άλλαξε κατάσταση.</p>' : '<p>Your order changed its status.</p>'],
        [],
        'emails.order.default',
        ['langTag' => $emailTag, 'recipient' => 'customer', 'orderUrl' => 'https://shop.example/order/12', 'items' => [], 'payments' => [], 'shipments' => [], 'downloads' => []],
    );
    preg_match('~<html\b[^>]*\blang="([^"]*)"~', $html, $lang);
    preg_match('~View your order \[([^\]]+)\]~', $html, $words);

    return ['lang' => $lang[1] ?? null, 'words' => $words[1] ?? null, 'loaded' => array_values(array_unique($language->loaded))];
};

// ── M1 to M4 ────────────────────────────────────────────────────────────────
echo "M1 to M4 the order e-mail\n";
$greekArm('[M1] an e-mail rendered in Greek', static function () use ($render, $check): void {
    $greek = $render('en-GB', 'el-GR');
    $check('[M1] ★ an e-mail rendered in Greek, the administrator working in English: lang el-GR, the Greek words', [$greek['lang'], $greek['words']], ['el-GR', 'el-GR']);
});
$english = $render('el-GR', 'en-GB');
$check('[M2] ★ an e-mail rendered in English, the administrator working in Greek: lang en-GB, the English words', [$english['lang'], $english['words']], ['en-GB', 'en-GB']);
$greekArm('[M3] an e-mail naming no language, the administrator working in Greek', static function () use ($render, $check): void {
    $none = $render('el-GR', '');
    $check('[M3] an e-mail naming no language: the application\'s, its words and its lang', [$none['lang'], $none['words']], ['el-GR', 'el-GR']);
});
$notTags = [];

foreach (['../../tmp', 'el-GR"><b>x</b>', 'el_GR'] as $notTag) {
    $odd = $render('en-GB', $notTag);
    $notTags[$notTag] = [$odd['lang'], \in_array($notTag, $odd['loaded'], true)];
}

$check('[M4] a language that is no tag is never loaded: the e-mail is in the application\'s language, named by its tag', $notTags, [
    '../../tmp' => ['en-GB', false],
    'el-GR"><b>x</b>' => ['en-GB', false],
    'el_GR' => ['en-GB', false],
]);

// ── M5, M6 ──────────────────────────────────────────────────────────────────
echo "M5, M6 the staff message\n";
$language = new EmailLanguageSuiteLanguage('en-GB');
Factory::$language = $language;
$setStatic(Factory::class, 'application', new EmailLanguageSuiteApplication($language));
$staffHtml = $method(EmailService::class, 'staffMessageHtml');
$staff = static fn (string $tag): string => (string) $staffHtml?->invoke(null, 'Αμφισβήτηση <πληρωμής>', "Η τράπεζα άνοιξε αμφισβήτηση.\nΔείτε την παραγγελία.", 'https://shop.example/administrator/index.php?option=com_alfa&task=order.edit&id=12', $tag);
$greekArm('[M5] the staff message written in Greek', static function () use ($check, $staffHtml, $staff): void {
    $check('[M5] ★ the staff message is a whole document whose lang is its text\'s language; text, title and link escaped', [
        $staffHtml !== null,
        str_starts_with($staff('el-GR'), '<!DOCTYPE html><html lang="el-GR"><head><meta charset="UTF-8"><title>Αμφισβήτηση &lt;πληρωμής&gt;</title>'),
        str_contains($staff('el-GR'), '<p>Η τράπεζα άνοιξε αμφισβήτηση.<br />' . "\n" . 'Δείτε την παραγγελία.</p>'),
        str_contains($staff('el-GR'), 'href="https://shop.example/administrator/index.php?option=com_alfa&amp;task=order.edit&amp;id=12"'),
        str_ends_with($staff('el-GR'), '</body></html>'),
    ], [true, true, true, true, true]);
});
$check('[M5] given no tag, or one that is no tag, it is in the application\'s language', [
    str_starts_with($staff(''), '<!DOCTYPE html><html lang="en-GB">'),
    str_starts_with($staff('el-GR"><b>'), '<!DOCTYPE html><html lang="en-GB">'),
], [true, true]);

$withLanguage = $method(NotificationText::class, 'snapshotWithLanguage');
// The language a text is said in, the shop's administrator language being that one, and whether its text is the
// snapshot a notice keeps.
$said = static function (string $administrator) use ($withLanguage, $setStatic): array {
    $setStatic(NotificationText::class, 'administrator', $administrator);
    $text = NotificationText::of('COM_ALFA_TITLE_ORDERS');
    $with = $withLanguage?->invoke(null, $text);

    return [$with[1] ?? null, $with !== null && $with[0] === NotificationText::snapshot(text: $text)];
};
$greekArm('[M6] a staff message\'s text in the Greek administrator language', static function () use ($check, $said): void {
    $check('[M6] the text of a staff message names its language: the administrator language that says it, else English', [
        $said('el-GR'),
        $said('xx-XX'),
    ], [['el-GR', true], ['en-GB', true]]);
});

// ── M7 ──────────────────────────────────────────────────────────────────────
echo "M7 no language of their own\n";

/**
 * A file without its comments (PHP's, or a script's block and line comments), so a comment naming <html> is not read.
 */
$code = static function (string $file, string $source): string {
    if (str_ends_with($file, '.js')) {
        return (string) preg_replace(['#/\*.*?\*/#s', '#(?<![:\'"\w\\\\])//[^\n]*#'], '', $source);
    }

    $kept = '';

    foreach (token_get_all($source) as $token) {
        if (!\is_array($token) || !\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $kept .= \is_array($token) ? $token[1] : $token;
        }
    }

    return $kept;
};
$folders = $installed
    ? [$component . '/layouts', $component . '/tmpl', $component . '/src', $docroot . '/components/com_alfa', $docroot . '/media/com_alfa/js']
    : [$component . '/administrator', $component . '/site', $component . '/api', $component . '/plugins', $component . '/media/js'];
$drawn = [];
$wrong = [];

foreach ($folders as $folder) {
    if (!is_dir($folder)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = $file->getPathname();

        if (!preg_match('/\.(php|js)$/', $path) || str_ends_with($path, '.min.js') || str_contains($path, '/tests/') || str_contains($path, '/vendor/')) {
            continue;
        }

        $source = $code($path, (string) file_get_contents($path));
        $name = substr($path, \strlen($folder) - \strlen(basename($folder)));

        // The element and the rest of its line (a lang written by PHP holds a ->); a heredoc's <<<HTML is no element.
        if (preg_match_all('~(?<!<)<html\b(?![\w-])([^\n]*)~i', $source, $elements) === 0) {
            continue;
        }

        foreach ($elements[1] as $attributes) {
            $drawn[] = $name;

            if (!preg_match('~\blang=(["\'])(.*)~s', $attributes, $lang)) {
                $wrong[] = "{$name}: no lang";
            } elseif (preg_match('~^[A-Za-z]~', $lang[2]) || str_starts_with($lang[2], $lang[1])) {
                $wrong[] = "{$name}: lang written as " . substr($lang[2], 0, 12);
            } elseif (str_contains($name, '/emails/') && !str_contains($lang[2], '$langTag')) {
                $wrong[] = "{$name}: an e-mail layout whose lang is not the e-mail's (\$langTag)";
            } elseif (str_contains($name, '/documents/') && !str_contains($lang[2], "['document']->language")) {
                $wrong[] = "{$name}: a document layout whose lang is not the document's";
            }
        }
    }
}

$drawn = array_values(array_unique($drawn));
$check('[M7] ★ every <html> the component draws has a lang taken from a value (' . \count($drawn) . ' files): none fixed, none missing', $wrong, []);
$check('[M7] the e-mail layout, the document layouts and the staff message are among them', [
    \count(array_filter($drawn, static fn (string $name): bool => str_ends_with($name, 'emails/order/default.php'))),
    \count(array_filter($drawn, static fn (string $name): bool => str_contains($name, '/documents/'))) >= 6,
    \count(array_filter($drawn, static fn (string $name): bool => str_ends_with($name, 'Order/EmailService.php'))),
], [1, true, 1]);

echo "\nemail language: {$pass} passed, {$fail} failed, {$skipped} skipped\n";
exit($fail === 0 ? 0 : 1);
