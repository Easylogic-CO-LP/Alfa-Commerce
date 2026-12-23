<?php

/**
 * A DOCUMENT SERIES NUMBERS ONE OF THE SHOP'S DOCUMENT TYPES, NAMED LETTER FOR LETTER.
 *
 * The series form's type field took any posted text, and so did the REST API (POST and PATCH
 * v1/alfa/documentseries). A series saved as "CORE.INVOICE", default and published, took the default from the real
 * series: the save clears the default of the type's other series through the database, which finds core.invoice in any
 * letter case, and the default series of core.invoice was then the new one, which every issue refuses, since its type is
 * not the document's letter for letter. So every invoice issued without a chosen series was refused until staff set
 * the default back. The series table's check() now refuses a type that is none of the shop's document types, letter
 * for letter, at doc_type, before anything is written.
 *
 *   [ST1] ★ the series screen's save of a new series whose type is a document type in another letter case, one with
 *         a space after it, and a word that is no type of the shop: refused with the sentence, no series is written,
 *         and the type's default series is the one it was.
 *   [ST2] ★ REST: POST v1/alfa/documentseries with such a type, and PATCH of a series to one: 422 at /doc_type with
 *         the sentence, no series is written and the series is as it was.
 *   [ST3] kept: a default series of a document type is saved and is then its type's default; a series whose type is
 *         switched off in the registry is saved again.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it, the document types
 * and the series laid with the shop's rows. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/documents/series-type-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ModelError.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

$k = new DisputeKit('series type', run: 'zseriestype');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$p = $k->p;
$type = 'core.invoice';
$code = 'ST' . strtoupper(substr($k->run, -6));

$series = static fn (): array => $db->setQuery("SELECT id, doc_type, code, is_default FROM `{$p}alfa_document_series` ORDER BY id")->loadRowList() ?: [];
$seriesOf = static fn (int $id): ?array => $db->setQuery("SELECT doc_type, code, title, is_default FROM `{$p}alfa_document_series` WHERE id = " . $id)->loadRow();
$sentence = static fn (string $named): string => sprintf(Text::_('COM_ALFA_ERROR_SERIES_TYPE_UNKNOWN'), $named);

/** A series as its form posts it. */
$posted = static fn (string $docType, string $itsCode, int $default = 0, int $id = 0): array => [
    'id' => $id,
    'doc_type' => $docType,
    'code' => $itsCode,
    'title' => 'Series type suite ' . $k->run,
    'prefix' => $itsCode . '-',
    'padding' => 4,
    'next_number' => 1,
    'year_scoped' => 0,
    'branch_code' => '',
    'seller_name' => 'Series type suite seller',
    'is_default' => $default,
    'state' => 1,
];

/** One save of the series screen's: [saved, what staff read]. */
$save = static function (array $data) use ($app): array {
    $app->getInput()->post->set('jform', $data);
    $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Series', 'Administrator', ['ignore_request' => true]);
    $saved = (bool) $model->save($data);
    $app->getInput()->post->set('jform', []);

    return [$saved, $saved ? '' : ModelError::shown($model)];
};

// The type's own default series, before anything of the suite: one of the run's, made here when the shop has none.
$own = $save($posted($type, $code . 'A', default: 1));
$default = (int) DocumentHelper::defaultSeriesId($type);
$k->check('the run has a default series of ' . $type . ', the suite\'s own', [$own, $default > 0, $seriesOf($default)[1] ?? null], [[true, ''], true, $code . 'A']);

// [ST1] The series screen's save.
$before = $series();
$got = [];

foreach (['another letter case' => 'CORE.INVOICE', 'a space after it' => $type . ' ', 'no type of the shop' => 'zseriestype.none'] as $what => $named) {
    $got[$what] = $save($posted($named, $code . 'B', default: 1));
}

$k->check('[ST1] ★ (changelog: a document series is saved only with one of the shop\'s document types) the series screen\'s save with a type in another letter case, with a space after it, or that is no type of the shop is refused with the sentence', $got, [
    'another letter case' => [false, $sentence('CORE.INVOICE')],
    'a space after it' => [false, $sentence($type . ' ')],
    'no type of the shop' => [false, $sentence('zseriestype.none')],
]);
$k->check('[ST1] ★ no series is written, and the type\'s default series is the one it was', [$series(), (int) DocumentHelper::defaultSeriesId($type)], [$before, $default]);

// [ST2] REST.
$api = ApiCall::open($db, (string) $app->get('secret'));

/** One REST call's refusal: [status, pointer, title]. */
$refusal = static fn (array $answer): array => [
    (int) $answer['status'],
    (string) ($answer['json']['errors'][0]['source']['pointer'] ?? ''),
    ApiCall::errorTitle($answer),
];
$got = [
    'POST in another letter case' => $refusal($api->request('POST', 'v1/alfa/documentseries', array_diff_key($posted('Core.Invoice', $code . 'C', default: 1), ['id' => 0]), raw: true)),
    'PATCH to another letter case' => $refusal($api->request('PATCH', 'v1/alfa/documentseries/' . $default, ['doc_type' => 'CORE.INVOICE'], raw: true)),
    'PATCH to no type of the shop' => $refusal($api->request('PATCH', 'v1/alfa/documentseries/' . $default, ['doc_type' => 'zseriestype.none', 'title' => 'ST2 not written'], raw: true)),
];

$k->check('[ST2] ★ POST and PATCH v1/alfa/documentseries with such a type: 422 at /doc_type with the sentence', $got, [
    'POST in another letter case' => [422, '/doc_type', 'doc_type: ' . $sentence('Core.Invoice')],
    'PATCH to another letter case' => [422, '/doc_type', 'doc_type: ' . $sentence('CORE.INVOICE')],
    'PATCH to no type of the shop' => [422, '/doc_type', 'doc_type: ' . $sentence('zseriestype.none')],
]);
$k->check('[ST2] ★ no series is written and the series is as it was', [$series(), (int) DocumentHelper::defaultSeriesId($type)], [$before, $default]);

// [ST3] Kept.
$got = [];
$got['a default series of a document type'] = $save($posted($type, $code . 'D', default: 1));
$newDefault = (int) DocumentHelper::defaultSeriesId($type);
$got['it is then its type\'s default, alone'] = [
    $seriesOf($newDefault)[1] ?? null,
    (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_document_series` WHERE doc_type = " . $db->quote($type) . ' AND is_default = 1')->loadResult(),
];
$db->setQuery("UPDATE `{$p}alfa_document_types` SET state = 0 WHERE alias = " . $db->quote($type))->execute();
$again = $posted($type, $code . 'D', id: $newDefault);
$again['title'] = 'ST3 saved again';
$got['a series whose type is switched off, saved again'] = [$save($again), $seriesOf($newDefault)[2] ?? null];

$k->check('[ST3] kept: a default series of a document type is saved and is its type\'s default, and a series whose type is switched off is saved again', $got, [
    'a default series of a document type' => [true, ''],
    'it is then its type\'s default, alone' => [$code . 'D', 1],
    'a series whose type is switched off, saved again' => [[true, ''], 'ST3 saved again'],
]);

$k->finish();
