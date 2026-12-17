/**
 * The browser's half of tests/item/field-new-value-suite.php: the rule by which media/js/admin/field-new-value.js draws
 * a field's values again after its window (Alfa.fieldValues.merge), run on the cases the suite gives.
 *
 * Reads one JSON object on stdin:
 *
 *   {"script": "<path>", "cases": {"<name>": [<before>, <after>], ...}}
 *
 * where before is {"order": [...], "ticked": [...], "moved": bool} and after is {"order": [...], "enabled": [...]}.
 * The script is run once with no document, as a page's script before its document exists, so only its rule is set.
 * Writes one JSON object on stdout: {"<name>": {"order": [...], "ticked": [...]}, ...}.
 *
 *   node tests/item/field-new-value-browser.js < cases.json
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
'use strict';

const fs = require('fs');
const vm = require('vm');

const input = JSON.parse(fs.readFileSync(0, 'utf8'));
const window = {};
vm.runInNewContext(fs.readFileSync(input.script, 'utf8'), { window }, { filename: input.script });

const merge = window.Alfa && window.Alfa.fieldValues && window.Alfa.fieldValues.merge;

if (typeof merge !== 'function') {
    process.stderr.write('The script sets no Alfa.fieldValues.merge.\n');
    process.exit(1);
}

const answer = {};

for (const [name, [before, after]] of Object.entries(input.cases)) {
    answer[name] = merge(before, after);
}

process.stdout.write(JSON.stringify(answer));
