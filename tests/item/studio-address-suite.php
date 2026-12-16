<?php

/**
 * A VARIANT'S EDIT WINDOW COMES BACK FROM A SAVE TO THE ADDRESS IT WAS OPENED WITH, ON THE TAB IT SHOWED.
 *
 * Joomla's tab set remembers the tab shown by the page's address (joomla-tab's recall). The window's save came back to
 * its address with &alfasaved=1&close_after=N added, a new address the first time: the first Apply showed the General
 * tab again, the next ones kept theirs. The save now comes back to the very address the window was opened with, and its
 * outcome waits in the user state, read once.
 *
 *   [A1] ★ one address: the row's Edit button opens it, the window's form posts to it and the save comes back to it,
 *        each from HtmlView::studioUrl(); no other code writes the window's address.
 *   [A2] ★ the outcome of a save (saved, close) waits in the user state under the variant, is read once by the view and
 *        cleared, and is what the window reports to the product's page; nothing reads alfasaved or close_after.
 *   [A3] a refused Save & Close keeps the window open on its refusals: only a save closes it.
 *   [A4] ★ the tab the window shows is remembered for its address as it is drawn, also when the address's fragment
 *        chose it; the previous and next variant open on the tab the current one shows, by that fragment.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/studio-address-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';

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

echo "A variant's Edit window comes back from a save to its own address, on its tab\n" . str_repeat('=', 70) . "\n";

$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$view = $read($admin . '/src/View/Item/HtmlView.php');
$controller = $read($admin . '/src/Controller/ItemController.php');
$window = $read($admin . '/tmpl/item/edit_combination.php');
$grid = $read($admin . '/tmpl/item/edit_combinations.php');
$script = $read(JPATH_ROOT . '/media/com_alfa/js/admin/combinations.js');

if ($view === '' || $window === '' || $script === '') {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

echo "A1 one address\n";
$check('[A1] ★ the address is made in one place', str_contains($view, "public static function studioUrl(int \$itemId, int \$combinationId): string")
    && str_contains($view, "'index.php?option=com_alfa&view=item&layout=edit_combination&tmpl=component&id=' . \$itemId . '&combination_id=' . \$combinationId,"), true);
$check('[A1] ★ the row\'s Edit button opens it', str_contains($grid, '$studioSrc = fn (int $combinationId): string => $this::studioUrl(itemId: (int) $this->item->id, combinationId: $combinationId);'), true);
$check('[A1] ★ the window\'s form posts to it', str_contains($window, '$formAction = $this::studioUrl(itemId: $itemId, combinationId: $combinationId);'), true);
$check('[A1] ★ the save comes back to it, nothing added', str_contains($controller, '$this->setRedirect(ItemHtmlView::studioUrl(itemId: $itemId, combinationId: $combinationId));'), true);
$writers = [];

foreach ([$admin, JPATH_ROOT . '/media/com_alfa/js'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (\in_array($file->getExtension(), ['php', 'js'], true) && !str_contains($file->getPathname(), '/tests/') && !str_ends_with($file->getFilename(), '.min.js')
                && str_contains((string) file_get_contents($file->getPathname()), 'option=com_alfa&view=item&layout=edit_combination')) {
            $writers[] = substr($file->getPathname(), \strlen(JPATH_ROOT) + 1);
        }
    }
}

$check('[A1] no other code writes the window\'s address', $writers, ['administrator/components/com_alfa/src/View/Item/HtmlView.php']);

echo "\nA2 the outcome of a save\n";
$check('[A2] ★ it waits in the user state under the variant', str_contains($controller, "Factory::getApplication()->setUserState(ItemHtmlView::STUDIO_OUTCOME . '.' . \$combinationId, ['saved' => \$saved, 'close' => \$saved && \$closeAfter === 1]);"), true);
$check('[A2] ★ the view reads it once and clears it', str_contains($view, "\$outcomeKey = self::STUDIO_OUTCOME . '.' . RequestScalar::int(\$input, 'combination_id');")
    && str_contains($view, "Factory::getApplication()->setUserState(\$outcomeKey, null);"), true);
$check('[A2] ★ the window reports it to the product\'s page', str_contains($window, "<?php if (\$outcome !== null) : ?>")
    && str_contains($window, "shouldClose: <?php echo \$outcome['close'] ? 'true' : 'false'; ?>,") && str_contains($window, "saved: <?php echo \$outcome['saved'] ? 'true' : 'false'; ?>"), true);
$readers = [];

foreach ([$admin, JPATH_ROOT . '/media/com_alfa/js'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (\in_array($file->getExtension(), ['php', 'js'], true) && $file->getPathname() !== __FILE__ && preg_match('/alfasaved|close_after/i', (string) file_get_contents($file->getPathname())) === 1) {
            $readers[] = substr($file->getPathname(), \strlen(JPATH_ROOT) + 1);
        }
    }
}

$check('[A2] ★ nothing reads alfasaved or close_after', $readers, []);

echo "\nA3 a refused Save & Close\n";
$check('[A3] only a save closes the window', str_contains($controller, "'close' => \$saved && \$closeAfter === 1"), true);

echo "\nA4 the tab\n";
$check('[A4] ★ the tab shown is remembered for the address as the window is drawn', str_contains($window, "customElements.whenDefined('joomla-tab').then(() => {")
    && str_contains($window, "const shown = tabset ? tabset.querySelector(':scope > joomla-tab-element[active]') : null;") && str_contains($window, 'tabset.saveState(shown.id);'), true);
$check('[A4] ★ the next variant opens on the tab the current one shows, by the fragment', str_contains($script, "const wanted = tabId || (tab ? tab.id : '');")
    && str_contains($script, "view.src = trigger.dataset.src + (wanted ? '#' + wanted : '');"), true);

echo "\nstudio address: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
