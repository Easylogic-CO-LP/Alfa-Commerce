<?php

/**
 * AN IMAGE DROPPED IN A VARIANT'S CELL OF THE VARIANTS GRID IS STORED WITH THE PRODUCT'S SAVE, AND ONLY THEN.
 *
 * The cell of a variant without an image keeps a dropped or chosen file in its own file input, which the product's form
 * posts with its Save (jform[combination_images][<variant id>]). The product's save stores it as that variant's next
 * image through the store the variant's own gallery is written by (ItemModel::saveCombinationImages(),
 * MediaHelper::saveMedia(), origin combination). Nothing is sent before the Save, so a form closed without saving
 * leaves no file and no row.
 *
 *   [VI1] the cell of a variant without an image draws a file input the product's form posts, named for the variant,
 *         and the preview, the note and the remove button, hidden until a file is chosen; the cell of a variant with
 *         an image draws its thumbnail and no input.
 *   [VI2] ★ nothing is stored before the Save: the item screen's controller has no task that stores a variant's image
 *         on its own, and the grid's script posts no file of its own (it puts a dropped file in the cell's input).
 *   [VI3] ★ a product save that carries an image for one of its variants is made and stores it as that variant's
 *         image: one media row (origin combination, the variant), its first place, its file and its thumbnail on disk.
 *   [VI4] ★ a variant that has images takes the new one after them.
 *   [VI5] ★ a save that carries no image writes no media row and no file.
 *   [VI6] ★ an image posted for another product's variant is stored on neither: the save stands and says so.
 *   [VI7] a file that did not arrive whole is stored nowhere: the save stands and names the variant.
 *   [VI8] ★ an image whose name ends in a number, sent with two saves (photo-2026.png): the first is stored as
 *         photo-2026, the second as photo-2026-2, the counter after the name and before the extension, never
 *         photo-2027.
 *   [VI9] ★ an image of a Greek name of 200 letters (ψάρι fifty times), with Unicode aliases switched on for the run:
 *         the file name is spelled in Latin letters whatever the setting, and the stem, which runs past the room, is
 *         cut so the file name stays within a file name's 255 bytes and the folder and file name within the path
 *         the media table keeps (MediaHelper::PATH_LENGTH), with room for any image extension: both saves are made, the
 *         first file and the second (-2 after the cut) are stored, on disk and in the variant's gallery. Each one's
 *         thumbnail keeps -thumb whole, the name cut before it, so a thumbnail never takes the next image's -2.
 *   [VI10] ★ an outside image kept by its address (type url) of 600 characters is saved and read back whole; an address
 *         past the path the shop keeps (MediaHelper::PATH_LENGTH) is refused in words, on the screen or by its pointer
 *         over the REST API (kept as an address or to be fetched), and writes no row.
 *   [VI11] ★ an image larger than Joomla's Media limit (its Media Options, Maximum Size, set to 10 KB in memory for
 *         this check and put back after) is stored nowhere: the save stands and says so in the words the variant's
 *         cell uses before a save, the file's size and the limit (MediaLimits::upload(), decision 8 of 11 Dec).
 *   [T1]  every table holds exactly the rows it held, read on a second connection, and the media folders hold the
 *         files they held, as they were (the census's media files, BackgroundTables::FILES); the sealed work ended
 *         clean: no row of the shop's changed and nothing was written outside this process's copies
 *         (InventoryFixtures::end()).
 *
 * Fixtures: two products of this run's own (not tracking stock) with variants, written with every media row the saves
 * wrote in this process's copies, the work sealed (InventoryFixtures, ProcessSeam::seal()): a statement that would
 * reach a table no copy holds is refused and named; the images are small PNG files the run makes, named after the run,
 * saved in the upload folder of this process's own (harness OwnFolders), which is removed with the images when the
 * process ends, whatever happened.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/variant-image-on-save-suite.php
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
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Controller\ItemController;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryUnitException;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaLimits;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaUrls;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

// The site's default template style, which the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);

$app->loadDocument();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
};

echo "An image dropped in a variant's cell is stored with the product's save, and only then\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();
$run = strtolower(bin2hex(random_bytes(3)));
$stem = 'vi-' . $run;
$made = [];

// Whatever happens, the images the run made go when the process ends (harness ProcessEnd); every file the saves write
// is in the upload folder of this process's own, which goes with it (harness OwnFolders).
ProcessEnd::last(what: 'the images the run made', work: static function () use (&$made): void {
    array_map([ProcessEnd::class, 'removeTree'], $made);
});

/**
 * A PNG of the run's own, as a dropped file arrives: its name, type, temporary file, error and size. Small and of one
 * colour by default; of a side of its own, its pixels of every colour, so it does not compress below its size.
 */
$dropped = static function (string $name, int $side = 16) use (&$made, $stem): array {
    $file = tempnam(sys_get_temp_dir(), 'alfa-vi-');
    $image = imagecreatetruecolor($side, $side);
    imagefill($image, 0, 0, imagecolorallocate($image, 180, 40, 40));

    for ($x = 0; $side > 16 && $x < $side; $x++) {
        for ($y = 0; $y < $side; $y++) {
            imagesetpixel($image, $x, $y, random_int(0, 0xFFFFFF));
        }
    }

    imagepng($image, $file);
    $made[] = $file;

    return ['name' => $stem . '-' . $name . '.png', 'type' => 'image/png', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($file)];
};

$fx = new InventoryFixtures(db: $db, token: 'VI' . $run);
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();
// The run's own Super User, made by begin() in this process's copies now that the work is sealed.
$runSuperUser = $fx->operator();
// The upload folder the saves write in: this process's own, which the copies' settings of the component name from the
// first copy on (harness OwnFolders), never the shop's images/commerce.
$folder = MediaHelper::getUploadRoot();

/** The run's files in the media folder: every name that starts with the run's stem. */
$runFiles = static fn (): array => array_map('basename', glob($folder . '/' . $stem . '*') ?: []);

try {
    $operatorId = $runSuperUser;
    $check('fixture: an operator to save as, GD to make the images', [$operatorId > 0, \function_exists('imagepng')], [true, true]);
    $app->loadIdentity(new User($operatorId));

    $product = $fx->item(columns: ['manage_stock' => 0]);
    $bare = $fx->combination(itemId: $product, columns: []);
    $pictured = $fx->combination(itemId: $product, columns: []);
    $other = $fx->item(columns: ['manage_stock' => 0]);
    $othersVariant = $fx->combination(itemId: $other, columns: []);

    // The pictured variant's image, as a row of its gallery.
    $held = (object) [
        'item_id' => $pictured, 'origin' => 'combination', 'path' => 'images/' . $stem . '-held.png', 'thumbnail' => '', 'alt' => '',
        'ordering' => 0, 'type' => 'image',
    ];
    $db->insertObject('#__alfa_media', $held);

    /** The variant's gallery: [ordering, path, thumbnail] in order. */
    $gallery = static fn (int $combinationId): array => array_map(
        static fn (object $row): array => [(int) $row->ordering, (string) $row->path, (string) $row->thumbnail],
        $db->setQuery(
            "SELECT ordering, path, thumbnail FROM `{$p}alfa_media` WHERE origin = 'combination' AND item_id = {$combinationId} ORDER BY ordering, id",
        )->loadObjectList() ?: [],
    );
    $mediaRows = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_media` WHERE path LIKE " . $db->quote('%' . $stem . '%'))->loadResult();
    $onDisk = static fn (string $relative): bool => $relative !== '' && is_file(JPATH_ROOT . '/' . ltrim($relative, '/'));

    /** The product's save through the one write, with the images its grid's cells post. */
    $save = static function (int $itemId, array $images) use ($app): array {
        $app->getMessageQueue(true);
        $result = ItemWriteService::change(id: $itemId)->combinationImages(files: $images)->save();

        return [
            'saved' => $result->saved, 'refusals' => $result->refusals,
            'warnings' => array_map(static fn (array $warning): string => $warning['message'], $result->warnings),
            'told' => array_column($app->getMessageQueue(true), 'message'),
        ];
    };

    // [VI1]
    $render = static fn (int $combinationId, int $count, ?object $first): string => LayoutHelper::render('combinations.image', [
        'combinationId' => $combinationId, 'mediaCount' => $count, 'first' => $first, 'label' => 'VI ' . $run,
    ], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
    $empty = $render($bare, 0, null);
    $full = $render($pictured, 1, (object) ['thumbnail_url' => '/images/' . $stem . '-held.png', 'alt' => '']);
    $check('[VI1] the cell of a variant without an image: a file input the product\'s form posts, named for the variant', [
        str_contains($empty, 'name="jform[combination_images][' . $bare . ']"'), str_contains($empty, 'data-variant-image-file'),
    ], [true, true]);
    $check('[VI1] and its preview, its note and its remove button, hidden until a file is chosen', [
        preg_match_all('/<[^>]*data-variant-image-picked[^>]*\shidden[\s>]/', $empty), str_contains($empty, Text::_('COM_ALFA_COMBINATION_IMAGE_ON_SAVE')),
        str_contains($empty, 'data-variant-image-clear'),
    ], [3, true, true]);
    $check('[VI1] the cell of a variant with an image draws its thumbnail and no input', [
        str_contains($full, 'data-studio-images'), str_contains($full, 'type="file"'),
    ], [true, false]);

    // [VI2]
    $script = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/js/admin/combinations.js');
    $check('[VI2] ★ nothing is stored before the Save: no task stores a variant\'s image on its own; the script puts a dropped file in the cell\'s input', [
        method_exists(ItemController::class, 'uploadCombinationImage'), str_contains($script, 'uploadCombinationImage'),
        str_contains($script, 'input.files = kept.files'),
    ], [false, false, true]);

    // [VI5] first, before any image of the run is stored.
    $none = $save($product, []);
    $check('[VI5] ★ a save that carries no image is made and writes no media row and no file of the run', [
        $none['saved'], $none['refusals'], $mediaRows(), $runFiles(), $gallery($bare),
    ], [true, [], 1, [], []]);

    // [VI3]
    $one = $save($product, [$bare => $dropped('one')]);
    $stored = $gallery($bare);
    $check('[VI3] ★ the save that carries an image for a variant is made, and says nothing of the image', [
        $one['saved'], $one['refusals'], array_values(array_filter($one['warnings'], static fn (string $message): bool => str_contains($message, $stem))),
    ], [true, [], []]);
    $check('[VI3] ★ the image is the variant\'s: one row of its gallery, its first place', [\count($stored), $stored[0][0] ?? null], [1, 0]);
    $check('[VI3] ★ its file and its thumbnail are in the media folder, named after it', [
        $onDisk($stored[0][1] ?? ''), $onDisk($stored[0][2] ?? ''), str_starts_with(basename($stored[0][1] ?? ''), $stem . '-one'),
    ], [true, true, true]);

    // [VI4]
    $later = $save($product, [$pictured => $dropped('two')]);
    $check('[VI4] ★ a variant that has images takes the new one after them', [
        $later['saved'], array_column($gallery($pictured), 0), str_starts_with(basename($gallery($pictured)[1][1] ?? ''), $stem . '-two'),
    ], [true, [0, 1], true]);

    // [VI6]
    $rowsBefore = $mediaRows();
    $foreign = $save($product, [$othersVariant => $dropped('three')]);
    $check('[VI6] ★ an image posted for another product\'s variant is stored on neither; the save stands and says so', [
        $foreign['saved'], $mediaRows() === $rowsBefore, $gallery($othersVariant),
        \in_array(Text::sprintf('COM_ALFA_COMBINATION_IMAGE_NOT_VARIANT', $othersVariant), $foreign['warnings'], true),
    ], [true, true, [], true]);

    // [VI7]
    $broken = $save($product, [$bare => ['name' => $stem . '-four.png', 'type' => 'image/png', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0]]);
    $check('[VI7] a file that did not arrive whole is stored nowhere; the save stands and names the variant', [
        $broken['saved'], \count($gallery($bare)),
        \in_array(Text::sprintf('COM_ALFA_COMBINATION_IMAGE_NOT_STORED', htmlspecialchars(InventoryUnitException::labelFor(itemId: $product, combinationId: $bare), ENT_QUOTES, 'UTF-8')), $broken['warnings'], true),
    ], [true, 1, true]);

    // [VI8]
    $firstPhoto = $save($product, [$bare => $dropped('photo-2026')]);
    $secondPhoto = $save($product, [$bare => $dropped('photo-2026')]);
    $photos = array_map(static fn (array $row): string => pathinfo($row[1], PATHINFO_FILENAME), \array_slice($gallery($bare), 1));
    $check('[VI8] ★ photo-2026.png sent with two saves: stored as photo-2026, then photo-2026-2 (the counter before the extension), never photo-2027', [
        $firstPhoto['saved'], $secondPhoto['saved'], $photos, \count(array_filter($runFiles(), static fn (string $file): bool => str_starts_with($file, $stem . '-photo-2027'))),
    ], [true, true, [$stem . '-photo-2026', $stem . '-photo-2026-2'], 0]);

    // [VI9] With Unicode aliases on for the run's saves, put back after. The stem's room: a file name's 255 bytes, and
    // the characters of the stored path (MediaHelper::PATH_LENGTH) less the folder and its slash, each less a dot and
    // webp or avif (4).
    $relativeFolder = ltrim(substr($folder, \strlen(JPATH_ROOT)), '/');
    $stemRoom = min(255, MediaHelper::PATH_LENGTH - mb_strlen($relativeFolder, 'UTF-8') - 1) - 1 - 4;
    $unicodeBefore = $app->get('unicodeslugs');
    $app->set('unicodeslugs', 1);

    try {
        $greek = $dropped(str_repeat('ψάρι', 50));
        $spelled = OutputFilter::stringURLSafe(pathinfo($greek['name'], PATHINFO_FILENAME));
        $firstGreek = $save($product, [$bare => $greek]);
        $secondGreek = $save($product, [$bare => $dropped(str_repeat('ψάρι', 50))]);
    } finally {
        $app->set('unicodeslugs', $unicodeBefore);
    }

    $greekFiles = array_map(static fn (array $row): string => basename($row[1]), \array_slice($gallery($bare), 3));
    $check('fixture: the name spelled in Latin letters runs past the room a stem has in ' . $relativeFolder . ' (' . $stemRoom . ')', [mb_strlen(str_repeat('ψάρι', 50), 'UTF-8'), \strlen($spelled) > $stemRoom, preg_match('/^[a-z0-9-]+$/', $spelled), $stemRoom > 2], [200, true, 1, true]);
    $check('[VI9] ★ a Greek name of 200 letters, Unicode aliases on: both saves made, stored in Latin letters, cut to the stem\'s room, the second -2 after a cut two shorter', [
        $firstGreek['saved'], $secondGreek['saved'], $firstGreek['refusals'], $secondGreek['refusals'], array_map(static fn (string $file): string => pathinfo($file, PATHINFO_FILENAME), $greekFiles),
    ], [true, true, [], [], [rtrim(substr($spelled, 0, $stemRoom), '-'), rtrim(substr($spelled, 0, $stemRoom - 2), '-') . '-2']]);
    $check('[VI9] ★ each file name is within 255 bytes, each stored path within the path the shop keeps, each file on disk', [
        array_map(static fn (string $file): bool => \strlen($file) <= 255, $greekFiles),
        array_map(static fn (array $row): bool => mb_strlen($row[1], 'UTF-8') <= MediaHelper::PATH_LENGTH, \array_slice($gallery($bare), 3)),
        array_map(static fn (array $row): bool => $onDisk($row[1]), \array_slice($gallery($bare), 3)),
    ], [[true, true], [true, true], [true, true]]);
    $check('[VI9] ★ each image\'s thumbnail keeps -thumb whole, cut before it, so it never takes the next image\'s -2', array_map(
        static fn (array $row): array => [pathinfo($row[2], PATHINFO_FILENAME), \strlen(basename($row[2])) <= 255, $onDisk($row[2])],
        \array_slice($gallery($bare), 3),
    ), [
        [rtrim(substr($spelled, 0, $stemRoom - 6), '-') . '-thumb', true, true],
        [rtrim(substr($spelled, 0, $stemRoom - 8), '-') . '-thumb-2', true, true],
    ]);

    // [VI10] An outside image kept by its address (type url), on a variant of its own.
    $linked = $fx->combination(itemId: $product, columns: []);
    $address = static fn (int $length, string $letter): string => 'https://images.example.com/' . $stem . '/'
        . str_repeat($letter, $length - \strlen('https://images.example.com/' . $stem . '/') - 4) . '.jpg';
    $urlRow = static fn (string $url, string $pointer = ''): array => ['source' => $url, 'thumbnail' => '', 'alt' => '', 'type' => 'url', 'delete' => 0, 'pointer' => $pointer];
    $longUrl = $address(600, 'a');
    $tooLong = $address(MediaHelper::PATH_LENGTH + 1, 'b');
    MediaUrls::refusals();
    $app->getMessageQueue(true);
    MediaHelper::saveMedia(mediaData: ['new-0' => $urlRow($longUrl)], droppedMedia: [], itemId: $linked, mediaOrigin: 'combination');
    $readBack = MediaHelper::getMediaData(origin: 'combination', itemIDs: $linked);
    $check('[VI10] ★ an outside image of a 600-character address is saved and read back whole', [
        \strlen($longUrl), array_column($gallery($linked), 1), (string) ($readBack[0]->path ?? ''), (string) ($readBack[0]->url ?? ''),
    ], [600, [$longUrl], $longUrl, $longUrl]);

    MediaHelper::saveMedia(mediaData: ['new-0' => $urlRow($tooLong)], droppedMedia: [], itemId: $linked, mediaOrigin: 'combination');
    $saidOnScreen = array_values(array_filter($app->getMessageQueue(true), static fn (array $message): bool => ($message['type'] ?? '') === 'error'
        && str_contains((string) $message['message'], (string) MediaHelper::PATH_LENGTH)));
    MediaHelper::saveMedia(mediaData: ['new-0' => $urlRow($tooLong, '/media/2/url')], droppedMedia: [], itemId: $linked, mediaOrigin: 'combination');
    $prepared = MediaUrls::prepare(rows: ['new-0' => ['source' => '', 'thumbnail' => '', 'alt' => '', 'type' => 'image', 'delete' => 0, 'fetch' => $tooLong, 'pointer' => '/media/3/url']], origin: 'combination', recordId: $linked);
    $check('[VI10] ★ an address past ' . MediaHelper::PATH_LENGTH . ' characters is refused in words, by its pointer over the REST API (kept or to be fetched), and writes no row', [
        \count($saidOnScreen), array_column(MediaUrls::refusals(), 'pointer'), $prepared, array_column($gallery($linked), 1),
    ], [1, ['/media/2/url', '/media/3/url'], [], [$longUrl]]);

    // [VI11] Joomla's Media limit at 10 KB for this check alone: its Media Options in memory, put back after.
    $mediaOptions = ComponentHelper::getParams('com_media');
    $limitBefore = $mediaOptions->get('upload_maxsize');
    $large = $dropped('five', 120);
    $rowsBefore = $mediaRows();
    $galleryBefore = $gallery($bare);

    try {
        $mediaOptions->set('upload_maxsize', '0.01');
        $limit = MediaLimits::upload();
        $tooLarge = $save($product, [$bare => $large]);
    } finally {
        $mediaOptions->set('upload_maxsize', $limitBefore);
    }

    $check('[VI11] ★ an image larger than Joomla\'s Media limit is stored nowhere; the save stands and says so, the file\'s size and the limit', [
        $limit, $large['size'] > $limit, $tooLarge['saved'], $mediaRows() === $rowsBefore, $gallery($bare) === $galleryBefore,
        \in_array(Text::sprintf('COM_ALFA_MEDIA_FILE_TOO_LARGE', htmlspecialchars($large['name'], ENT_QUOTES, 'UTF-8'), MediaLimits::megabytes($large['size']), MediaLimits::megabytes($limit)), $tooLarge['told'], true),
    ], [(int) (0.01 * 1048576), true, true, true, true, true]);
} finally {
    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

foreach (array_merge($made, glob($folder . '/' . $stem . '*') ?: []) as $file) {
    if (is_file($file)) {
        @unlink($file);
    }
}

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), no table of this run is left, and the media folders hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nvariant image on save: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);
