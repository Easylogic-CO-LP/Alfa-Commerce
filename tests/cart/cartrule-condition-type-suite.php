<?php

/**
 * A CART RULE'S CONDITION MATCHES BY ONE OF THE THREE MATCH TYPES, NAMED LETTER FOR LETTER.
 *
 * A condition's type (items, categories, manufacturers) was stored as posted. The save's check of a newly named
 * category reads the conditions of the exact word categories, so a condition sent as "Categories" with a category in
 * the trash passed it by; the rule's stored categories are then read through the database, which finds the word in
 * any letter case, so a later save with the right word kept the trashed category as one the rule already held. The
 * engine matches by the exact word, so the rule with the other word matched no line. The save now refuses a stored
 * condition whose type is none of the three, at the condition's type, before anything is written.
 *
 *   [CT1] ★ the cart rule screen's save with a condition whose type is in another letter case, has a space after it,
 *         is a number or is no match type, in the first group or in a later one: refused with the sentence that names
 *         the group and the type, and no rule, group or condition is written.
 *   [CT2] ★ a category in the trash under the word in another letter case is refused for its type; under the right
 *         word it is refused as a category that cannot be newly chosen, as before.
 *   [CT3] ★ REST: POST v1/alfa/cartrules with such a type, and PATCH of a rule to one: 422 at the condition's type
 *         with the sentence, nothing is written and the rule's conditions are as they were.
 *   [CT4] kept: the three types are saved and stored letter for letter; a condition that leaves its type out is
 *         stored as categories; a row with no values is dropped whatever its type, as an empty row is.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it. The categories and
 * the manufacturer are the run's own (harness OwnCatalogue); the product a condition names is an id only, since a
 * rule's save reads no product. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/cartrule-condition-type-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

$k = new DisputeKit('cartrule condition type', run: 'zcondtype');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$p = $k->p;
$run = 'CT' . $k->run;

$shelf = OwnCatalogue::category($db, name: 'condition type shelf ' . $k->run);
$gone = OwnCatalogue::category($db, name: 'condition type gone ' . $k->run);
$maker = OwnCatalogue::manufacturer($db, name: 'condition type maker ' . $k->run);
$db->setQuery("UPDATE `{$p}alfa_categories` SET state = -2 WHERE id = " . $gone)->execute();
$product = 990001;

$count = static fn (string $table): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$table}`")->loadResult();
$written = static fn (): array => [
    $count('alfa_cart_rules'), $count('alfa_cart_rule_groups'), $count('alfa_cart_rule_conditions'), $count('alfa_cart_rule_condition_values'),
];
/** A rule's stored conditions: [type, exclude, its values] by group and row. */
$conditionsOf = static function (int $ruleId) use ($db, $p): array {
    $rows = $db->setQuery(
        "SELECT c.id, c.type, c.exclude FROM `{$p}alfa_cart_rule_conditions` c INNER JOIN `{$p}alfa_cart_rule_groups` g ON g.id = c.id_group"
        . ' WHERE g.id_cart_rule = ' . $ruleId . ' ORDER BY g.id, c.id',
    )->loadRowList() ?: [];

    return array_map(static fn (array $row): array => [
        (string) $row[1],
        (int) $row[2],
        array_map('intval', $db->setQuery("SELECT id_value FROM `{$p}alfa_cart_rule_condition_values` WHERE id_condition = " . (int) $row[0] . ' ORDER BY id_value')->loadColumn() ?: []),
    ], $rows);
};
$sentence = static fn (int $group, string $type): string => Text::sprintf('COM_ALFA_CARTRULE_ERR_CONDITION_TYPE', $group, $type);

/** One condition row as the form posts it. */
$row = static fn (mixed $type, array $values, int $exclude = 0): array => ['type' => $type, 'exclude' => $exclude, 'values' => $values];
/** A rule as its form posts it, with its condition groups. */
$posted = static fn (string $name, array $groups, int $id = 0): array => [
    'id' => $id, 'name' => $run . ' ' . $name, 'discount_class' => 'order', 'action_value' => 5, 'state' => 0, 'groups' => $groups,
];

/** One save of the cart rule screen's: [saved, what staff read]. */
$save = static function (array $data) use ($app): array {
    $app->getInput()->post->set('jform', $data);
    $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Cartrule', 'Administrator', ['ignore_request' => true]);
    $saved = (bool) $model->save($data);
    $app->getInput()->post->set('jform', []);

    return [$saved, $saved ? '' : ModelError::shown($model)];
};

// [CT1] The cart rule screen's save.
$before = $written();
$got = [];

foreach (['another letter case' => 'Categories', 'a space after it' => 'categories ', 'a number' => 1, 'no match type' => 'zebras'] as $what => $type) {
    $got[$what] = $save($posted('CT1 ' . $what, [['min_quantity' => 1, 'conditions' => [$row($type, [$shelf])]]]));
}

$got['in the second row of the second group'] = $save($posted('CT1 later', [
    ['min_quantity' => 1, 'conditions' => [$row('categories', [$shelf])]],
    ['min_quantity' => 1, 'conditions' => [$row('manufacturers', [$maker]), $row('ITEMS', [$product])]],
]));

$k->check('[CT1] ★ (changelog: a cart rule\'s condition matches by one of the three match types) the cart rule screen\'s save with a condition of a type in another letter case, with a space after it, that is a number or that is no match type is refused with the sentence naming the group and the type', $got, [
    'another letter case' => [false, $sentence(1, 'Categories')],
    'a space after it' => [false, $sentence(1, 'categories ')],
    'a number' => [false, $sentence(1, '1')],
    'no match type' => [false, $sentence(1, 'zebras')],
    'in the second row of the second group' => [false, $sentence(2, 'ITEMS')],
]);
$k->check('[CT1] ★ no rule, group, condition or value is written', $written(), $before);

// [CT2] A category in the trash.
$trashed = RecordPickerPolicy::categoryRefusal(refused: RecordPickerPolicy::refusedNewCategories(posted: [$gone], stored: []));
$got = [
    'under the word in another letter case' => $save($posted('CT2 other', [['min_quantity' => 1, 'conditions' => [$row('Categories', [$gone])]]])),
    'under the right word' => $save($posted('CT2 right', [['min_quantity' => 1, 'conditions' => [$row('categories', [$gone])]]])),
];

$k->check('[CT2] ★ a category in the trash under the word in another letter case is refused for its type, and under the right word as a category that cannot be newly chosen', [$got, $trashed !== '', $written()], [
    ['under the word in another letter case' => [false, $sentence(1, 'Categories')], 'under the right word' => [false, ModelError::shownOf($trashed)]],
    true,
    $before,
]);

// [CT4] Kept.
$kept = $save($posted('CT4 kept', [
    ['min_quantity' => 2, 'conditions' => [$row('items', [$product]), $row('categories', [$shelf], exclude: 1), $row('manufacturers', [$maker])]],
    ['min_quantity' => 1, 'conditions' => [['exclude' => 0, 'values' => [$shelf]], $row('Zebras', []), $row('categories', [])]],
]));
$ruleId = (int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_cart_rules`")->loadResult();
$stored = [['items', 0, [$product]], ['categories', 1, [$shelf]], ['manufacturers', 0, [$maker]], ['categories', 0, [$shelf]]];

$k->check('[CT4] kept: the three types are saved and stored letter for letter, a condition that leaves its type out is stored as categories, and a row with no values is dropped whatever its type', [$kept, $conditionsOf($ruleId)], [[true, ''], $stored]);

// [CT3] REST.
$api = ApiCall::open($db, (string) $app->get('secret'));
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());
$body = static fn (string $name, array $groups): array => [
    'translations' => array_fill_keys($languages, ['name' => $run . ' ' . $name]), 'discount_class' => 'order', 'action_value' => 5, 'state' => 0, 'groups' => $groups,
];

/** One REST call's refusal: [status, pointer, title]. */
$refusal = static fn (array $answer): array => [
    (int) $answer['status'],
    (string) ($answer['json']['errors'][0]['source']['pointer'] ?? ''),
    ApiCall::errorTitle($answer),
];
// A rule of the API's own, for the PATCH: made with the three types, which the API stores as the screen does.
$made = $api->request('POST', 'v1/alfa/cartrules', $body('CT3 made', [['min_quantity' => 1, 'conditions' => [$row('items', [$product]), $row('manufacturers', [$maker], exclude: 1)]]]), raw: true);
$apiRule = (int) ($made['json']['data']['id'] ?? 0);
$apiStored = [['items', 0, [$product]], ['manufacturers', 1, [$maker]]];
$k->check('the run has a rule made over REST with two of the types, stored letter for letter', [(int) $made['status'], $conditionsOf($apiRule)], [201, $apiStored]);

$before = $written();
$got = [
    'POST in another letter case' => $refusal($api->request('POST', 'v1/alfa/cartrules', $body('CT3 post', [['min_quantity' => 1, 'conditions' => [$row('Categories', [$gone])]]]), raw: true)),
    'POST with it in a later row' => $refusal($api->request('POST', 'v1/alfa/cartrules', $body('CT3 later', [
        ['min_quantity' => 1, 'conditions' => [$row('categories', [$shelf])]],
        ['min_quantity' => 1, 'conditions' => [$row('manufacturers', [$maker]), $row('ITEMS', [$product])]],
    ]), raw: true)),
    'PATCH to no match type' => $refusal($api->request('PATCH', 'v1/alfa/cartrules/' . $apiRule, ['groups' => [['min_quantity' => 1, 'conditions' => [$row('zebras', [$shelf])]]]], raw: true)),
];

$k->check('[CT3] ★ POST and PATCH v1/alfa/cartrules with such a type: 422 at the condition\'s type with the sentence', $got, [
    'POST in another letter case' => [422, '/groups/0/conditions/0/type', 'groups[0].conditions[0].type: ' . $sentence(1, 'Categories')],
    'POST with it in a later row' => [422, '/groups/1/conditions/1/type', 'groups[1].conditions[1].type: ' . $sentence(2, 'ITEMS')],
    'PATCH to no match type' => [422, '/groups/0/conditions/0/type', 'groups[0].conditions[0].type: ' . $sentence(1, 'zebras')],
]);
$k->check('[CT3] ★ nothing is written and the rule\'s conditions are as they were', [$written(), $conditionsOf($apiRule)], [$before, $apiStored]);

$k->finish();
