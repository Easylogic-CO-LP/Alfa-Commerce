-- This file may run on a shop that has run it, and changes nothing there (scripts/schema-drift/run-twice-gate.php
-- proves it): a table is made where it is not there; an added or a dropped column or key carries Joomla's CAN FAIL
-- marker; a MODIFY writes the install SQL's own definition; a statement over rows takes only the rows no run has taken.

-- Related products
--
-- The products a product's page shows as related, in the order staff set on the product's Related tab. A link goes
-- one way: a row from A to B shows B on A's page and nothing on B's. link_type names the kind of link: related is the
-- one kind core writes and reads; the column is there so that a further kind needs no schema change. The table is empty
-- on an updated site; the install SQL creates the same table, and this runs again harmlessly over
-- it (an update run again, a table an uninstall kept).

CREATE TABLE IF NOT EXISTS `#__alfa_items_links` (
  `item_id` int(11) UNSIGNED NOT NULL COMMENT 'The product whose page shows the link',
  `linked_item_id` int(11) UNSIGNED NOT NULL COMMENT 'The product linked to it, shown on its page; one direction only',
  `link_type` varchar(16) NOT NULL DEFAULT 'related' COMMENT 'The kind of link: related, the one kind core writes and reads; the column holds further kinds without a schema change',
  `linked_combination_id` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The combination of the linked product its card opens on; 0 for none',
  `ordering` int(11) NOT NULL DEFAULT 0 COMMENT 'Position on the page, from 1, in the order staff set',
  PRIMARY KEY (`item_id`, `linked_item_id`, `link_type`),
  KEY `idx_linked_item_id` (`linked_item_id`),
  KEY `idx_item_ordering` (`item_id`, `link_type`, `ordering`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Product links by kind (related: the products a product page shows), in order';

--
-- The values a link opens the linked product's card with, one a field: a value of a dimension of the linked product's
-- combinations or the value of an option it offers. A link with values and no combination is a preselection; a
-- combination link may carry option values. A link whose combination or value is no longer the product's is removed
-- with its values by the save that removed it (RelatedItems::forgetVanished()).
--

CREATE TABLE IF NOT EXISTS `#__alfa_items_link_values` (
  `item_id` int(11) UNSIGNED NOT NULL COMMENT 'The link''s product',
  `linked_item_id` int(11) UNSIGNED NOT NULL COMMENT 'The link''s linked product',
  `link_type` varchar(16) NOT NULL DEFAULT 'related' COMMENT 'The link''s kind',
  `field_id` int(11) UNSIGNED NOT NULL COMMENT 'The item field of the value: a dimension of the linked product or the field of an option it offers',
  `value_id` int(11) UNSIGNED NOT NULL COMMENT 'The value chosen for that field on the card',
  PRIMARY KEY (`item_id`, `linked_item_id`, `link_type`, `field_id`),
  KEY `idx_value_id` (`value_id`),
  KEY `idx_linked_item_id` (`linked_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The values a link preselects on the linked product''s card, one per field';

-- Card disputes
--
-- One record per dispute (a case), tied to the disputed payment; the money moves only through the chargeback and
-- reversal rows the dispute ledger books at a decision, each naming its case in id_dispute. The install SQL creates the
-- same table and column; on an updated site the statements below make one record for every chargeback row written
-- before the table existed, so no chargeback stands without its case. Each statement runs again harmlessly: the table
-- and the column exist, and a row already joined to its record is never read again. A site that ran an earlier copy of
-- this file gets the column from script.php.

CREATE TABLE IF NOT EXISTS `#__alfa_order_disputes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_order` int(11) NOT NULL COMMENT 'The order of the disputed payment',
  `id_payment` int(11) NOT NULL COMMENT 'The disputed payment: #__alfa_order_payments.id, a row of type payment',
  `payment_method_type` varchar(50) NOT NULL DEFAULT '' COMMENT 'The plugin element of the disputed payment, copied when the record is made: the one gateway that may write it',
  `source` enum('staff','provider','migrated') NOT NULL COMMENT 'Who made the record: staff by hand, a gateway from its provider, or the update from an older chargeback row',
  `joined` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 once the record follows a provider word',
  `state` enum('inquiry','open','under_review','won','lost','closed') NOT NULL,
  `outcome` enum('won','lost') DEFAULT NULL COMMENT 'The bank''s last decision; kept by a reopen; NULL when none was made or a record by hand was closed in error. The money follows it, never the state',
  `closed_reason` enum('inquiry_ended','merged','in_error') DEFAULT NULL COMMENT 'Only for state closed',
  `merged_into` int(11) DEFAULT NULL COMMENT 'closed as merged: the record this one is the same case as',
  `stage` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT 'The round: 1, then one more each time a won or lost case opens again',
  `reference` mediumtext DEFAULT NULL COMMENT 'The provider''s dispute id or the bank''s case number, complete; NULL when none is known',
  `reference_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (IF(OCTET_LENGTH(`reference`) > 0, SHA2(`reference`, 256), NULL)) STORED COMMENT 'Lowercase hex SHA-256 of reference; the lookup key, never the identity',
  `id_currency` int(10) UNSIGNED NOT NULL COMMENT 'The order''s currency',
  `currency_scale` tinyint(1) UNSIGNED NOT NULL COMMENT 'The order''s frozen scale; amount is read at it',
  `amount` decimal(24,8) DEFAULT NULL COMMENT 'The disputed amount in the order''s currency; NULL while only another currency''s figure is known',
  `stated_amount` decimal(24,8) NOT NULL COMMENT 'The disputed amount as the provider or the bank states it',
  `stated_currency` char(3) NOT NULL COMMENT 'ISO 4217 code of stated_amount',
  `reason_code` enum('fraud','not_received','not_as_described','duplicate','credit_not_processed','cancelled','unrecognised','other') NOT NULL DEFAULT 'other',
  `reason_text` varchar(255) NOT NULL DEFAULT '' COMMENT 'The provider''s own reason, as given',
  `evidence_due_by` datetime DEFAULT NULL COMMENT 'UTC',
  `evidence_sent_at` datetime DEFAULT NULL COMMENT 'UTC',
  `fee_amount` decimal(24,8) DEFAULT NULL COMMENT 'The provider''s fee, in fee_currency',
  `fee_currency` char(3) DEFAULT NULL,
  `fee_returned` decimal(24,8) DEFAULT NULL COMMENT 'The part of the fee given back, in fee_currency',
  `provider_link` varchar(2048) NOT NULL DEFAULT '' COMMENT 'https address of the case at the provider',
  `waits_for` enum('same_payment','amount_unknown') DEFAULT NULL COMMENT 'What staff must decide before the record books money',
  `bookings` smallint(5) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Money rows booked so far; numbers the core references dispute:<id>:<n>',
  `provider_as_of` datetime(6) DEFAULT NULL COMMENT 'UTC time of the last provider word applied; an older word is not applied',
  `gateway_response` mediumtext DEFAULT NULL COMMENT 'The last provider payload, for staff and support',
  `note` varchar(255) NOT NULL DEFAULT '',
  `decided_at` datetime DEFAULT NULL COMMENT 'UTC of the last outcome',
  `created` datetime NOT NULL,
  `created_by` int(11) NOT NULL DEFAULT 0 COMMENT '0 for a provider word',
  `modified` datetime NOT NULL,
  `modified_by` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_payment_reference` (`id_payment`, `reference_hash`),
  KEY `idx_order` (`id_order`),
  KEY `idx_state_due` (`state`, `evidence_due_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Card disputes: one case a row, tied to the disputed payment; money moves only through the payment rows it books';

ALTER TABLE `#__alfa_order_payments` ADD COLUMN `id_dispute` int(11) DEFAULT NULL COMMENT 'Chargeback or reversal: the dispute that booked this row; written once, by the ledger' AFTER `id_reversed_payment` /** CAN FAIL **/;

ALTER TABLE `#__alfa_order_payments` ADD KEY `idx_id_dispute` (`id_dispute`) /** CAN FAIL **/;

-- A record for each chargeback row with none, holding what stands: the row's amount less its completed reversals.
-- Lost while any of it stands; won when it was reversed in full, the record then naming the whole amount, which books
-- nothing. The round is 1; the record's first save compares what it books with what its rows book, so it writes no new
-- money row. Joined to its chargeback row by payment and reference (a chargeback's reference is unique per payment, the
-- rule the ledger keeps). A chargeback is booked only on an order with a frozen scale, so every such row has one; and
-- only with its reference, so a row with none was written past the ledger: it cannot be joined, and gets no record.

INSERT INTO `#__alfa_order_disputes`
  (`id_order`, `id_payment`, `payment_method_type`, `source`, `joined`, `state`, `outcome`, `stage`, `reference`,
   `id_currency`, `currency_scale`, `amount`, `stated_amount`, `stated_currency`, `reason_code`, `reason_text`,
   `provider_link`, `bookings`, `note`, `decided_at`, `created`, `created_by`, `modified`, `modified_by`)
SELECT cb.`id_order`, cb.`id_refunded_payment`, p.`payment_method_type`, 'migrated', 0,
       IF(ABS(cb.`amount`) - COALESCE(rv.`reversed`, 0) > 0, 'lost', 'won'),
       IF(ABS(cb.`amount`) - COALESCE(rv.`reversed`, 0) > 0, 'lost', 'won'),
       1, cb.`transaction_id`, o.`id_currency`, o.`currency_scale`,
       IF(ABS(cb.`amount`) - COALESCE(rv.`reversed`, 0) > 0, ABS(cb.`amount`) - COALESCE(rv.`reversed`, 0), ABS(cb.`amount`)),
       IF(ABS(cb.`amount`) - COALESCE(rv.`reversed`, 0) > 0, ABS(cb.`amount`) - COALESCE(rv.`reversed`, 0), ABS(cb.`amount`)),
       c.`code`, 'other', '', '', 1 + COALESCE(rv.`n`, 0), '',
       IF(ABS(cb.`amount`) - COALESCE(rv.`reversed`, 0) > 0, COALESCE(cb.`processed_at`, cb.`added`), COALESCE(rv.`last_at`, cb.`processed_at`, cb.`added`)),
       cb.`added`, COALESCE(cb.`id_employee`, 0), cb.`added`, 0
  FROM `#__alfa_order_payments` cb
  JOIN `#__alfa_order_payments` p ON p.`id` = cb.`id_refunded_payment`
  JOIN `#__alfa_orders` o ON o.`id` = cb.`id_order`
  JOIN `#__alfa_currencies` c ON c.`id` = o.`id_currency`
  LEFT JOIN (SELECT `id_reversed_payment`, SUM(ABS(`amount`)) AS `reversed`, COUNT(*) AS `n`,
                    MAX(COALESCE(`processed_at`, `added`)) AS `last_at`
               FROM `#__alfa_order_payments`
              WHERE `payment_type` = 'reversal' AND `transaction_status` = 'completed'
              GROUP BY `id_reversed_payment`) rv ON rv.`id_reversed_payment` = cb.`id`
 WHERE cb.`payment_type` = 'chargeback'
   AND cb.`transaction_status` = 'completed'
   AND cb.`id_dispute` IS NULL
   AND cb.`transaction_id_hash` IS NOT NULL
   AND o.`currency_scale` IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM `#__alfa_order_disputes` d
                    WHERE d.`id_payment` = cb.`id_refunded_payment` AND d.`reference_hash` = cb.`transaction_id_hash`);

-- The chargeback row names its record, joined by payment and reference.

UPDATE `#__alfa_order_payments` cb
  JOIN `#__alfa_order_disputes` d
    ON d.`id_payment` = cb.`id_refunded_payment` AND d.`reference_hash` = cb.`transaction_id_hash` AND d.`source` = 'migrated'
   SET cb.`id_dispute` = d.`id`
 WHERE cb.`payment_type` = 'chargeback' AND cb.`id_dispute` IS NULL;

-- Its reversals name the same record, joined by the row they reverse (a reversal carries its own event's reference,
-- never the chargeback's).

UPDATE `#__alfa_order_payments` rv
  JOIN `#__alfa_order_payments` cb ON cb.`id` = rv.`id_reversed_payment`
   SET rv.`id_dispute` = cb.`id_dispute`
 WHERE rv.`payment_type` = 'reversal' AND rv.`id_dispute` IS NULL
   AND cb.`payment_type` = 'chargeback' AND cb.`id_dispute` IS NOT NULL;

-- A record made from a partly reversed chargeback says so on the order's timeline, once. A record saved since it was
-- made is left out: its amount is then what staff or the provider gave it, not what the reversals left.

INSERT INTO `#__alfa_order_activity_log` (`id_order`, `id_employee`, `employee_name`, `event`, `entity_id`, `summary`, `context`, `created`)
SELECT d.`id_order`, 0, '', 'dispute.migrated', d.`id`,
       CONCAT('Dispute #', d.`id`, ' made from chargeback #', cb.`id`, ', partly reversed before: ',
              FORMAT(ABS(cb.`amount`) - d.`amount`, d.`currency_scale`), ' reversed, ', FORMAT(d.`amount`, d.`currency_scale`), ' stands'),
       JSON_OBJECT('dispute', d.`id`, 'chargeback', cb.`id`, 'payment', d.`id_payment`,
                   'reversed', CAST(ABS(cb.`amount`) - d.`amount` AS CHAR), 'stands', CAST(d.`amount` AS CHAR)),
       UTC_TIMESTAMP()
  FROM `#__alfa_order_disputes` d
  JOIN `#__alfa_order_payments` cb ON cb.`id_dispute` = d.`id` AND cb.`payment_type` = 'chargeback'
 WHERE d.`source` = 'migrated' AND d.`modified` = d.`created` AND d.`outcome` = 'lost' AND d.`amount` < ABS(cb.`amount`)
   AND NOT EXISTS (SELECT 1 FROM `#__alfa_order_activity_log` a WHERE a.`event` = 'dispute.migrated' AND a.`entity_id` = d.`id`);

-- The other system id of an order
--
-- An order created by another system (a marketplace, an ERP, a connector) carries that system name in external_source
-- and its id of the order in external_reference, both or neither, written once. The pair is unique, so a connector that
-- sends the same order again after a lost answer is answered with the order it made and never makes a second one. A
-- row with neither column set holds no place in the unique key, so every existing order keeps NULL in both. Additions
-- only; each statement carries the CAN FAIL marker, so an update run again finds the column or the key and goes on.
-- A site that ran an earlier copy of this file gets the columns from script.php. The install SQL creates the same
-- columns and key.

ALTER TABLE `#__alfa_orders` ADD COLUMN `external_source` varchar(32) DEFAULT NULL COMMENT 'The other system the order came from: lower-case letters, digits, _ and -; NULL = none. Written with external_reference, once' AFTER `source` /** CAN FAIL **/;
ALTER TABLE `#__alfa_orders` ADD COLUMN `external_reference` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'The order id in the system external_source names, compared exactly; NULL = none. Unique with external_source' AFTER `external_source` /** CAN FAIL **/;
ALTER TABLE `#__alfa_orders` ADD UNIQUE KEY `idx_external_reference` (`external_source`, `external_reference`) /** CAN FAIL **/;

-- The source of an order a REST API client creates
--
-- A client of the REST API names the channel an order comes from (for example base for a marketplace connector), up to
-- 32 characters, where every such order read api before. The column is widened from 16 to 32 characters; the values
-- stored are kept, and the statement can run again. The install SQL has the same width.

ALTER TABLE `#__alfa_orders` MODIFY `source` varchar(32) NOT NULL DEFAULT 'storefront' COMMENT 'Order origin: storefront | admin | renewal | api, or the channel a REST API client names (lower-case letters, digits, _ and -)';

-- When a product stock or prices last changed
--
-- A stock move or a price row written does not touch a product modified time, so an integrator that keeps stock and
-- prices in step had to read every product. commerce_changed_at records, in UTC to the microsecond, when the product
-- stock, its price rows, a price period that began, or the product itself last changed, written in the same
-- transaction as the change; the REST API filter[changed_since] reads it on its key. The two additions carry the CAN
-- FAIL marker, so an update run again finds them and goes on. The products already in the shop are then marked changed
-- at the moment of the update, once: a client that reads the changes since a time before the update reads every
-- product once, and none is missed. A site that ran an earlier copy of this file gets the column from script.php. The
-- install SQL creates the same column and key.

ALTER TABLE `#__alfa_items` ADD COLUMN `commerce_changed_at` datetime(6) NULL DEFAULT NULL COMMENT 'UTC: when the product stock, prices, a price period that began, or the product itself last changed; the REST API filter[changed_since]' AFTER `modified` /** CAN FAIL **/;
ALTER TABLE `#__alfa_items` ADD KEY `idx_commerce_changed` (`commerce_changed_at`) /** CAN FAIL **/;
UPDATE `#__alfa_items` SET `commerce_changed_at` = UTC_TIMESTAMP(6) WHERE `commerce_changed_at` IS NULL;

-- Featured products, categories and manufacturers
--
-- A product, a category or a manufacturer is featured by the star of its list or the switch of its form: a menu item
-- or a module set to featured ones only shows those, and the catalogue may list the featured products first. Every
-- record an update finds is not featured. The key reads the featured ones among the published. Additions only; each
-- statement carries the CAN FAIL marker, so an update run again finds the column or the key and goes on. A site that
-- ran an earlier copy of this file gets them from script.php. The install SQL creates the same columns and keys.

ALTER TABLE `#__alfa_items` ADD COLUMN `featured` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = featured (the star of the Products list): shown where a menu item or a module asks for featured products only, and first under the Featured first order; 0 = not featured' AFTER `state` /** CAN FAIL **/;
ALTER TABLE `#__alfa_items` ADD KEY `idx_featured_state` (`featured`, `state`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_categories` ADD COLUMN `featured` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = featured (the star of the Categories list): shown where a module tab asks for featured categories only; 0 = not featured' AFTER `state` /** CAN FAIL **/;
ALTER TABLE `#__alfa_categories` ADD KEY `idx_featured_state` (`featured`, `state`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_manufacturers` ADD COLUMN `featured` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = featured (the star of the Manufacturers list): shown where a module tab asks for featured manufacturers only; 0 = not featured' AFTER `state` /** CAN FAIL **/;
ALTER TABLE `#__alfa_manufacturers` ADD KEY `idx_featured_state` (`featured`, `state`) /** CAN FAIL **/;

-- The address an image was fetched from
--
-- A REST API client may give an image as an address ({"type": "image", "url": "https://..."}): the shop fetches it and
-- stores it as an upload. The media row keeps the address (source_url, for the integrator) and its sha256
-- (source_url_hash), so the same address is not fetched twice for one record. Additions only, NULL on every row an
-- upload or a pick made; each carries the CAN FAIL marker, so an update run again goes on. A site that ran an earlier
-- copy of this file gets the columns from script.php. The install SQL has them.

ALTER TABLE `#__alfa_media` ADD COLUMN `source_url` varchar(2048) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'The address the image was fetched from, as the REST API client gave it; NULL for an image uploaded or picked' /** CAN FAIL **/;
ALTER TABLE `#__alfa_media` ADD COLUMN `source_url_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL COMMENT 'sha256 of source_url: the same address is not fetched twice for one record' AFTER `source_url` /** CAN FAIL **/;
ALTER TABLE `#__alfa_media` ADD KEY `idx_alfa_media_source` (`origin`, `item_id`, `source_url_hash`) /** CAN FAIL **/;

-- Outgoing notifications: who the shop tells of its changes (a webhook address, or an alfa plugin that delivers
-- through its own client), and what it owes each of them. A delivery row is written in the transaction of the change
-- it tells, so a rolled back change owes nothing; the outbound.deliver job of the task runner sends it, retries a
-- failure on its backoff and gives up after the sixth retry (state dead, shown in Tools, Tasks). A stock or price row
-- waits once per unit and topic (pending 1); its values are read when it is sent, so the newest figure goes out.
CREATE TABLE IF NOT EXISTS `#__alfa_outbound_consumers` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `kind` varchar(16) NOT NULL COMMENT 'webhook: core posts signed JSON to url; plugin: an alfa plugin delivers through its own client',
  `plugin` varchar(100) NULL DEFAULT NULL COMMENT 'kind plugin: the delivering plugin as group.element; NULL for a webhook',
  `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'What staff read on the Webhooks screen and in Tools, Tasks',
  `url` varchar(2048) NOT NULL DEFAULT '' COMMENT 'kind webhook: the https address the changes are posted to',
  `secret` varchar(255) NOT NULL DEFAULT '' COMMENT 'kind webhook: the signing key; shown once when made, never read back or written to a log',
  `topics` varchar(255) NOT NULL DEFAULT '' COMMENT 'Comma list of stock, price, order.created, order.status',
  `state` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 delivering; 0 paused: nothing new is queued and nothing waiting is sent or lost',
  `last_attempt_at` datetime(6) NULL DEFAULT NULL COMMENT 'UTC, the last delivery attempt or test',
  `last_ok` tinyint(1) NULL DEFAULT NULL COMMENT '1 when the last attempt was taken, 0 when it failed, NULL before the first',
  `last_result` varchar(500) NOT NULL DEFAULT '' COMMENT 'What the last attempt answered: the HTTP status, or why it failed',
  `created` datetime NOT NULL,
  `created_by` int(11) UNSIGNED NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int(11) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_plugin` (`plugin`),
  KEY `idx_kind_state` (`kind`, `state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Who the shop tells of its changes: a webhook address or an alfa plugin';

CREATE TABLE IF NOT EXISTS `#__alfa_outbound_deliveries` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `consumer_id` int(11) UNSIGNED NOT NULL COMMENT 'The consumer told',
  `topic` varchar(32) NOT NULL COMMENT 'stock, price, order.created or order.status',
  `subject_id` int(11) UNSIGNED NOT NULL COMMENT 'The product (stock, price) or the order (order.created, order.status)',
  `unit_id` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The combination for stock and price; 0 for a product without combinations, and for an order',
  `payload` varchar(255) NOT NULL DEFAULT '' COMMENT 'order.status: the status left and the status entered as from:to; empty otherwise, values are read when sent',
  `pending` tinyint(1) NULL DEFAULT NULL COMMENT '1 while a stock or price row waits, NULL otherwise: one waiting row a consumer, topic and unit',
  `state` varchar(12) NOT NULL DEFAULT 'pending' COMMENT 'pending, sent, no_consumer (its plugin takes none), dead or discarded',
  `attempts` smallint(5) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Delivery attempts that failed',
  `next_attempt_at` datetime(6) NULL DEFAULT NULL COMMENT 'UTC, not before this; NULL: due now',
  `last_error` varchar(500) NOT NULL DEFAULT '' COMMENT 'Why the last attempt failed, for staff',
  `created` datetime(6) NOT NULL COMMENT 'UTC, written with the change it tells',
  `sent_at` datetime(6) NULL DEFAULT NULL COMMENT 'UTC, when the consumer took it',
  `dead_at` datetime(6) NULL DEFAULT NULL COMMENT 'UTC, when the shop gave up on it or staff discarded it',
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_waiting` (`consumer_id`, `topic`, `subject_id`, `unit_id`, `pending`),
  KEY `idx_due` (`consumer_id`, `state`, `next_attempt_at`, `id`),
  KEY `idx_state_due` (`state`, `next_attempt_at`),
  KEY `idx_subject` (`consumer_id`, `subject_id`, `state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='What the shop owes each consumer, written in the transaction of the change';
-- One SKU, one unit

-- Every SKU in use is kept once in a registry: a product's own SKU and each combination's, archived ones included,
-- compared without regard to letter case. A save that gives a product or a variant a SKU another one holds is refused,
-- and the REST API finds a unit by its SKU. The update fills the registry after this file runs (script.php); a SKU held
-- by more than one unit is left out and named, until each has its own. The install SQL creates the same table.

CREATE TABLE IF NOT EXISTS `#__alfa_skus` (
  `sku` varchar(255) NOT NULL COMMENT 'A SKU in use, trimmed; compared without regard to letter case',
  `item_id` int(11) UNSIGNED NOT NULL COMMENT 'The product',
  `combination_id` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The combination; 0 for the product itself',
  PRIMARY KEY (`sku`),
  UNIQUE KEY `uq_unit` (`item_id`, `combination_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Every SKU in use, once: products and combinations, archived ones included';

-- A write sent twice is applied once

-- The REST API's writes that move stock take an Idempotency-Key: the same request sent again with the same key is
-- answered with what the first one stored and applies nothing, and the same key with another body is refused. The keys
-- are kept 30 days. The install SQL creates the same table.

CREATE TABLE IF NOT EXISTS `#__alfa_api_keys` (
  `created_by` int(11) NOT NULL COMMENT 'The API user whose key it is',
  `scope` varchar(32) NOT NULL COMMENT 'The write the key names, such as inventory.adjustments',
  `key_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'sha256 hex of the key the client sent',
  `request_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'sha256 hex of the request body in its canonical form',
  `result` text DEFAULT NULL COMMENT 'JSON: what the write answered (the ids and operation ids it wrote), to answer a replay',
  `created` datetime NOT NULL,
  PRIMARY KEY (`created_by`, `scope`, `key_hash`),
  KEY `idx_created` (`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Idempotency keys of REST API writes, kept 30 days';

-- A value's code

-- An item field's value gets a machine key of its own, unique in its field: an ERP names a value by its field's id and
-- the value's code instead of the value's id. Codes start empty; staff (the field's Values tab) or the REST API set
-- them. A site that ran an earlier copy of this file gets the column and the key from script.php. The install SQL has
-- the same column and key.

ALTER TABLE `#__alfa_item_field_values` ADD COLUMN `code` varchar(64) DEFAULT NULL COMMENT 'The value''s machine key, unique in its field (a to z, 0 to 9, - and _); NULL = none' AFTER `item_field_id` /** CAN FAIL **/;
ALTER TABLE `#__alfa_item_field_values` ADD UNIQUE KEY `uq_field_code` (`item_field_id`, `code`) /** CAN FAIL **/;

-- Background work of extensions: every task and job names its owner (com_alfa, or the alfa plugin that declared it as
-- group.element), and one waiting or running job per owner and scope; an extension's task or job keeps its result,
-- written with its done settle; a job cancelled while it runs is marked and settled cancelled once its step has
-- ended. The rows written before this update are core's: only core's handlers could write them. The new unique key is
-- added before the old one is dropped, so the table always has one. Each statement carries the CAN FAIL marker or is
-- harmless when run again. A site that ran an earlier copy of this file gets the columns from script.php. The install
-- SQL creates the same columns and keys.
ALTER TABLE `#__alfa_tasks` ADD COLUMN `owner` varchar(100) NOT NULL DEFAULT '' COMMENT 'Whose work it is: com_alfa, or the plugin that declared it as group.element; never empty once written' /** CAN FAIL **/;
UPDATE `#__alfa_tasks` SET `owner` = 'com_alfa' WHERE `owner` = '';
ALTER TABLE `#__alfa_tasks` ADD COLUMN `result` mediumtext DEFAULT NULL COMMENT 'JSON written with the done settle of an extension task or job, at most 16 KiB; NULL otherwise' /** CAN FAIL **/;
ALTER TABLE `#__alfa_tasks` ADD COLUMN `cancel_requested` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'job: cancelled while running; the row stays running until its step has ended, then cancelled' /** CAN FAIL **/;
ALTER TABLE `#__alfa_tasks` ADD UNIQUE KEY `idx_owner_active_key` (`owner`, `active_key`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_tasks` DROP INDEX `idx_active_key` /** CAN FAIL **/;
ALTER TABLE `#__alfa_tasks` ADD KEY `idx_owner_state` (`owner`, `state`) /** CAN FAIL **/;

-- The background work each owner declares, as core last read it: core's own rows from its handler classes, written
-- by the installer and every update, and each alfa plugin's from its onAlfaDeclareWork answer, read when the plugin is
-- installed, updated, saved or enabled. The runner's due read, its schedules and Tools > Tasks read this copy and never
-- boot a plugin for it.
CREATE TABLE IF NOT EXISTS `#__alfa_work_declarations` (
  `owner` varchar(100) NOT NULL COMMENT 'com_alfa, or a plugin as group.element',
  `name` varchar(64) NOT NULL COMMENT 'The work, unique within its owner',
  `kind` varchar(8) NOT NULL COMMENT 'single or job',
  `label` varchar(255) NOT NULL COMMENT 'A language key of the owner',
  `covers` varchar(255) NOT NULL DEFAULT '' COMMENT 'job: a language key, %s the scope; empty: the scope as given',
  `heavy` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'job: shares the one heavy slot',
  `calls_out` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'job: steps outside the runner transaction, the long ladder',
  `repeatable` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'single: a second run duplicates nothing',
  `urgent` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'a failure shows as danger',
  `every_minutes` int UNSIGNED NOT NULL DEFAULT 0 COMMENT 'job: owed when none is active and none was created within; 0 none',
  `tells_settled` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'the plugin has onAlfaWorkSettled',
  `enabled` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0 while the owner is disabled: its work waits; corrected at a refused boot and hourly against the extensions',
  `declared_at` datetime(6) NOT NULL COMMENT 'UTC, when core last read the declaration',
  PRIMARY KEY (`owner`, `name`),
  KEY `idx_every` (`enabled`, `every_minutes`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The work each owner declares, as core last read it';

-- The extension job is gone: a plugin declares its own tasks and jobs. Its rows, which no handler runs any more, are
-- deleted; they are core's, so a plugin's own work of the same name is not.
DELETE FROM `#__alfa_tasks` WHERE `owner` = 'com_alfa' AND `handler` = 'extension.job';

-- The transfer headers
--
-- No command moves stock between locations, and Alfa Commerce itself never made a transfer: nothing writes or reads
-- #__alfa_inventory_transfers. It is dropped; the install SQL no longer creates it.

DROP TABLE IF EXISTS `#__alfa_inventory_transfers` /** CAN FAIL **/;

-- Each cart rule's share of each order line, frozen at placement or when staff add a coupon (the install SQL creates the
-- same table and says what it holds). An updated site starts with no rows: orders placed before keep their documents'
-- sharing of a rule over the goods, and none is filled in by guess. This runs again harmlessly over it.

CREATE TABLE IF NOT EXISTS `#__alfa_order_item_cart_rule` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_order` int(11) NOT NULL COMMENT 'Its order (#__alfa_orders.id)',
  `id_order_item` int(11) NOT NULL COMMENT 'The order line (#__alfa_order_items.id); the share is removed with it',
  `id_order_cart_rule` int(10) UNSIGNED NOT NULL COMMENT 'The order''s rule row (#__alfa_order_cart_rule.id_order_cart_rule) the share belongs to',
  `value_tax_excl` decimal(24,8) NOT NULL DEFAULT 0.00000000 COMMENT 'The share net of tax',
  `value_tax_incl` decimal(24,8) NOT NULL DEFAULT 0.00000000 COMMENT 'The share as it came off the line, tax included',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_line_rule` (`id_order_item`, `id_order_cart_rule`),
  KEY `idx_order` (`id_order`),
  KEY `idx_order_cart_rule` (`id_order_cart_rule`),
  CONSTRAINT `fk_rule_share_order_item` FOREIGN KEY (`id_order_item`) REFERENCES `#__alfa_order_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Each cart rule''s share of each order line, frozen at placement and when staff add a coupon to the order (OrderCoupons)';

-- Customers may cancel their orders in a status
--
-- customer_can_cancel marks the statuses in which a customer may cancel their own order from their account, and
-- is_customer_cancel marks the status a cancelled order moves to: a role of a status of the cancelled family, held by
-- one status at most. Every status a shop already has gets 0 in both, so no shop offers its customers the cancel after
-- the update until it marks a status that allows it and gives the role to a cancellation status (Order statuses, the
-- Roles tab of the status). A new shop has its Pending status marked and its Cancelled status in the role by the install
-- SQL. Additions only; each statement carries the CAN FAIL marker, so an update run again finds the column and goes on.
-- A site that ran an earlier copy of this file gets the columns from script.php. The install SQL creates the same
-- columns.

ALTER TABLE `#__alfa_orders_statuses` ADD COLUMN `customer_can_cancel` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'When 1, a customer may cancel their own order in this status from their account; the order moves to the status that holds is_customer_cancel. Never inferred from the name or the role flags.' AFTER `is_completed` /** CAN FAIL **/;

ALTER TABLE `#__alfa_orders_statuses` ADD COLUMN `is_customer_cancel` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Singleton: the status an order moves to when its customer cancels it from their account (CustomerCancel::target()). At most one row holds it, and only a row of the cancelled family; OrderstatusModel enforces both. No row holds it: customers cannot cancel their orders.' AFTER `is_completed` /** CAN FAIL **/;

-- A payment method's fee: the tax rules it is taxed with (the fee's three columns on #__alfa_payments are added by the
-- installation's new-columns step). No row = an untaxed fee. The install SQL creates the same table.

CREATE TABLE IF NOT EXISTS `#__alfa_payment_fee_taxes` (
  `payment_id` int(11) NOT NULL,
  `tax_id` int(11) NOT NULL,
  PRIMARY KEY (`payment_id`, `tax_id`),
  KEY `idx_tax_id` (`tax_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The categories a shipping method does not deliver. No row = none; an updated shop starts with none, so every method
-- serves what it served. The install SQL creates the same table.

CREATE TABLE IF NOT EXISTS `#__alfa_shipment_excluded_categories` (
  `shipment_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  PRIMARY KEY (`shipment_id`, `category_id`),
  KEY `idx_category_id` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The shipping tax of a shipping method

-- Each method says how its charge is taxed (shipping_tax_mode): fixed, by its own tax rules as before; proportional,
-- split by the value of the order's shipped goods at each tax rate; highest, at the highest rate of those goods. The
-- column is added at fixed, so every method of an updated shop keeps taxing its charges, and the invoices of its orders,
-- as before until the shop chooses otherwise; the default then becomes proportional, which a method made after the
-- update starts at, as on a new shop. Each parcel freezes how its charge was taxed (shipping_tax_mode) and, for a charge
-- split over several rates, its parts (shipping_tax_parts); a parcel recorded before is fixed with no parts, and no
-- placed order or document changes. The ADD statements carry the CAN FAIL marker and the MODIFY statements change only
-- the default and the comments, so the section runs again harmlessly. The install SQL has the same columns.

ALTER TABLE `#__alfa_shipments` ADD COLUMN `shipping_tax_mode` enum('fixed','proportional','highest') NOT NULL DEFAULT 'fixed' COMMENT 'How the method''s charge is taxed: fixed (its own tax rules, #__alfa_shipment_taxes), proportional (split by the value of the order''s shipped goods at each tax rate, each part taxed at its rate) or highest (the highest rate of those goods). Set on each method; there is no shop default. A parcel freezes how its charge was taxed' AFTER `price_entry_mode` /** CAN FAIL **/;
ALTER TABLE `#__alfa_shipments` MODIFY `shipping_tax_mode` enum('fixed','proportional','highest') NOT NULL DEFAULT 'proportional' COMMENT 'How the method''s charge is taxed: fixed (its own tax rules, #__alfa_shipment_taxes), proportional (split by the value of the order''s shipped goods at each tax rate, each part taxed at its rate) or highest (the highest rate of those goods). Set on each method; there is no shop default. A parcel freezes how its charge was taxed';
ALTER TABLE `#__alfa_order_shipments` MODIFY `shipping_tax_rate` decimal(10,3) NOT NULL DEFAULT 0.000 COMMENT 'VAT rate the shipping charge was taxed at (24.000 = 24%); 0.000 = untaxed. Frozen with the amounts: a rate cannot be recovered from rounded amounts. For a charge split over several rates (shipping_tax_parts), the parts'' rates weighted by the goods'' net each part was split by (21.000 for goods of 10.00 at 6% and 50.00 at 24%), for display and reconciliation only.';
ALTER TABLE `#__alfa_order_shipments` ADD COLUMN `shipping_tax_mode` varchar(16) NOT NULL DEFAULT 'fixed' COMMENT 'How the charge''s tax was decided, frozen with it: fixed (one chain: the method''s own tax rules, or the one rate a carrier stated), proportional (the value of the order''s shipped goods at each tax rate) or highest (the highest rate of those goods). A later change of the method''s setting changes no parcel' AFTER `shipping_tax_chain` /** CAN FAIL **/;
ALTER TABLE `#__alfa_order_shipments` ADD COLUMN `shipping_tax_parts` text NOT NULL DEFAULT ('[]') COMMENT 'The charge at each rate when it is split over several (proportional, goods at more than one rate), frozen with it: a JSON list, each entry {"rate":"6","name":"VAT 6%","items_net":"10.00","net":"0.83","tax":"0.05"}, items_net the goods'' net the charge was split by. The nets add up to shipping_cost_tax_excl and the taxes to its tax; shipping_tax_chain is then []. A change of the charge is split again by items_net. [] = the charge is at one rate (shipping_tax_chain) or untaxed' AFTER `shipping_tax_mode` /** CAN FAIL **/;

-- The movements' link to a transfer

-- With no transfer headers, a movement links to none: the movements lose transfer_id and its key, and the movements'
-- type and the stock commands' log no longer name the transfer types in their comments. A site with the column or the
-- key already gone goes on: both drops carry the CAN FAIL marker. The install SQL makes the same tables.

ALTER TABLE `#__alfa_inventory_movements` DROP KEY `idx_transfer` /** CAN FAIL **/;
ALTER TABLE `#__alfa_inventory_movements` DROP COLUMN `transfer_id` /** CAN FAIL **/;
ALTER TABLE `#__alfa_inventory_movements` MODIFY `movement_type` varchar(30) NOT NULL DEFAULT '' COMMENT 'receive | deduct | restore | adjust | migration';
ALTER TABLE `#__alfa_inventory_operations` MODIFY `command` varchar(20) NOT NULL COMMENT 'reserve | release | commit | restore | reverse_restore | receive | adjust | expire | reconcile | retire | location_state | unit_state | track_open | track_close | write_off | resolve_line | archive | unarchive | sale_rules | prioritise';

-- Column comments without version numbers

-- Five column comments named the version a shape of their data dates from; they say what the data is instead. A
-- comment changes no data and no type. The install SQL has the same comments.

ALTER TABLE `#__alfa_media` MODIFY `thumbnail_origin` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'What the thumbnail was made from: image (the row image) or chosen (a picture chosen on the tile); NULL on a row written before the column was kept';
ALTER TABLE `#__alfa_order_items` MODIFY `tax_name` text NOT NULL DEFAULT ('') COMMENT 'Applied tax name snapshot, whole: the name of combined rules joined with + can pass 255 characters; a line frozen before the name was kept whole holds what it was given';
ALTER TABLE `#__alfa_order_shipments` MODIFY `shipping_tax_chain` text NOT NULL DEFAULT ('[]') COMMENT 'The tax rates the charge was calculated with, in the order they apply, each an exact decimal text with the name of the tax rule that applied it, whole (a JSON list, e.g. [{"rate":"10","name":"VAT"},{"rate":"5","name":"Eco levy"}]; a chain frozen before rule names were kept holds the rates alone, e.g. ["10","5"]); [] = untaxed, or split over several rates (shipping_tax_parts). shipping_tax_rate is their combined rate, for display and reconciliation only.';
ALTER TABLE `#__alfa_document_items` MODIFY `tax_name` text NOT NULL DEFAULT ('') COMMENT 'The applied tax rule name frozen at issue, whole: from the order line or the shipping tax chain, on a credit from the corrected document line; empty on a document issued before names were frozen';
ALTER TABLE `#__alfa_task_slots` MODIFY `name` varchar(32) NOT NULL COMMENT 'heavy, and any later concurrency class';

-- Shipping methods per product and per variant

-- The shipping methods a product, or one of its combinations, is shipped with (ItemMethods, the one reader).
-- A product with no row ships with every method; one with rows ships with those only. A combination with no row
-- ships as its product does; its wildcard row (shipment 0) means every method, whatever the product says; its
-- method rows mean those only. A cart is offered the methods every line allows. The item delete removes the rows
-- of a deleted product and the combination delete those of a deleted combination. The install SQL creates the same
-- table; this runs again harmlessly over it.

CREATE TABLE IF NOT EXISTS `#__alfa_items_shipments` (
  `item_id` int(11) UNSIGNED NOT NULL COMMENT 'The product',
  `combination_id` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The product''s combination the row is for; 0 for the product itself',
  `shipment_id` int(11) UNSIGNED NOT NULL COMMENT 'A shipping method the unit ships with; 0 on a combination row: every method, whatever the product says',
  PRIMARY KEY (`item_id`, `combination_id`, `shipment_id`),
  KEY `idx_shipment_id` (`shipment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The shipping methods a product or one of its combinations ships with only; no row = every method (a combination: as its product)';

-- The payment methods a product, or one of its combinations, is paid with (ItemMethods, the one reader of both
-- kinds): the shipping lists' rows and meanings. A product with no row is paid with every method; one with rows with
-- those only. A combination with no row is paid as its product is; its wildcard row (payment 0) means every method,
-- whatever the product says; its method rows mean those only. A cart is offered the methods every line allows. The
-- item delete removes the rows of a deleted product and the combination delete those of a deleted combination. The
-- install SQL creates the same table; this runs again harmlessly over it.

CREATE TABLE IF NOT EXISTS `#__alfa_items_payments` (
  `item_id` int(11) UNSIGNED NOT NULL COMMENT 'The product',
  `combination_id` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The product''s combination the row is for; 0 for the product itself',
  `payment_id` int(11) UNSIGNED NOT NULL COMMENT 'A payment method the unit is paid with; 0 on a combination row: every method, whatever the product says',
  PRIMARY KEY (`item_id`, `combination_id`, `payment_id`),
  KEY `idx_payment_id` (`payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The payment methods a product or one of its combinations is paid with only; no row = every method (a combination: as its product)';

-- A discount rule's products

-- The products a discount rule names, each whole (combination_id NULL) or one of its variants: the rule reaches these
-- alone, within its categories and manufacturers; no row is every product the other parts take in. The install SQL
-- creates the same table; this runs again harmlessly.

CREATE TABLE IF NOT EXISTS `#__alfa_discount_items` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `discount_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `combination_id` int(11) UNSIGNED DEFAULT NULL COMMENT 'The product''s combination the rule names; NULL for the whole product',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rule_unit` (`discount_id`, `item_id`, `combination_id`),
  KEY `idx_item_id` (`item_id`),
  KEY `idx_combination_id` (`combination_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A discount rule's exclusions, and the product's own switch

-- The products (each whole or one of its variants) and the categories a rule never reaches, whatever its scope takes
-- in; and on the product the switch that takes it out of every rule (its variants follow it unless they say
-- otherwise). The install SQL has the same tables and columns; each statement runs again harmlessly.

CREATE TABLE IF NOT EXISTS `#__alfa_discount_excluded_items` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `discount_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `combination_id` int(11) UNSIGNED DEFAULT NULL COMMENT 'The product''s combination the rule leaves out; NULL for the whole product',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rule_unit` (`discount_id`, `item_id`, `combination_id`),
  KEY `idx_item_id` (`item_id`),
  KEY `idx_combination_id` (`combination_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__alfa_discount_excluded_categories` (
  `discount_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  PRIMARY KEY (`discount_id`, `category_id`),
  KEY `idx_category_id` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `#__alfa_items` ADD COLUMN `discount_rules` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = the discount rules apply; 0 = excluded from every discount rule, whatever the rules say' AFTER `is_virtual` /** CAN FAIL **/;
ALTER TABLE `#__alfa_item_combinations` ADD COLUMN `discount_rules` tinyint(1) DEFAULT NULL COMMENT 'NULL = as the product; 1 = the discount rules apply; 0 = excluded from every discount rule' AFTER `min_qty` /** CAN FAIL **/;

-- New products: the rule's choice, and when a product was made

-- A rule may leave out products new within the shop's days (Options > General > Products) or within days of its own;
-- a product is counted from the day it was made, kept from now on, or from its publish-up date by the shop's setting.
-- A product made before the date was kept has none and is never new. The install SQL has the same columns.

ALTER TABLE `#__alfa_discounts` ADD COLUMN `new_products` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0 = reaches new products; 1 = leaves out products new within the shop''s days (Options > General > Products); 2 = leaves out products new within new_days' AFTER `apply_before_tax` /** CAN FAIL **/;
ALTER TABLE `#__alfa_discounts` ADD COLUMN `new_days` int(11) NOT NULL DEFAULT 0 COMMENT 'The rule''s own days a product counts as new for, when new_products is 2; else 0' AFTER `new_products` /** CAN FAIL **/;
ALTER TABLE `#__alfa_items` ADD COLUMN `created` datetime DEFAULT NULL COMMENT 'UTC: when the product was made; NULL on a product made before the date was kept, which is then never new' AFTER `created_by` /** CAN FAIL **/;

-- Labels

-- The shop's labels are records (the Labels screen): a product ticks them, each in the corner and at the places of the
-- card and the product page the product chose or the label's own; the product's own labels and the New label's corner are kept on
-- the product (label_settings), its choice for the automatic New label in a column of its own (new_label); a discount's
-- sale tag gets the same corner. The install SQL has the same tables and columns; each
-- statement runs again harmlessly. A shop that ran a build of this version before the labels became records holds
-- #__alfa_item_labels in that build's shape (a label_key column): script.php drops it and this file's CREATE, run by
-- the installation (createMissingTables()), makes it again.

CREATE TABLE IF NOT EXISTS `#__alfa_labels` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  -- Translatable field (name) lives ONLY in the per-language tables #__alfa_labels_<langtag>. No main-table copy.
  `bg` varchar(30) NOT NULL DEFAULT '' COMMENT 'Background colour (CSS colour); empty = the storefront''s label token',
  `color` varchar(30) NOT NULL DEFAULT '' COMMENT 'Text colour (CSS colour); empty = the storefront''s label token',
  `class` varchar(190) NOT NULL DEFAULT '' COMMENT 'Extra CSS class(es) on the badge',
  `list_slot` varchar(50) NOT NULL DEFAULT 'image' COMMENT 'ItemListSurface slot on the card; empty = not shown on cards',
  `item_slot` varchar(50) NOT NULL DEFAULT 'image' COMMENT 'ItemSurface slot on the product page; empty = not shown on the product page',
  `corner` varchar(12) NOT NULL DEFAULT 'top-left' COMMENT 'The corner of the image the label sits in when its slot is the image: top-left, top-right, bottom-left or bottom-right',
  `filterable` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = the storefront filters offer it (the filter panel of a products page, a module that shows the filters, a menu item''s preset filters, the REST API''s filter[label])',
  `with_subcategories` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = its categories reach the products of every category below them too; 0 = the products of those categories only',
  `state` tinyint(1) DEFAULT 1,
  `publish_up` datetime DEFAULT NULL,
  `publish_down` datetime DEFAULT NULL,
  `checked_out` int(11) UNSIGNED DEFAULT NULL,
  `checked_out_time` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int(11) DEFAULT 0,
  `ordering` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_state` (`state`),
  KEY `idx_checked_out` (`checked_out`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_modified_by` (`modified_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The shop''s labels: a badge a product ticks, its look, where it shows and whether the filters offer it';

CREATE TABLE IF NOT EXISTS `#__alfa_item_labels` (
  `item_id` int(11) UNSIGNED NOT NULL COMMENT 'The product',
  `label_id` int(11) UNSIGNED NOT NULL COMMENT 'The label (#__alfa_labels) the product ticks',
  `corner` varchar(12) DEFAULT NULL COMMENT 'The corner of the image this product shows the label in: top-left, top-right, bottom-left or bottom-right; NULL = the label''s own corner',
  `list_slot` varchar(50) DEFAULT NULL COMMENT 'The place of the catalogue card this product shows the label at: image, title, buy-form or specifications; NULL = the label''s own place',
  `item_slot` varchar(50) DEFAULT NULL COMMENT 'The place of the product page this product shows the label at: image, title, buy-form, short-description, full-description, near-add-to-cart or specifications; NULL = the label''s own place',
  `hidden` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = the product does not show the label its categories would show it; 0 = the product is given the label one by one',
  PRIMARY KEY (`item_id`, `label_id`),
  KEY `idx_label_id` (`label_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The labels a product ticks, each in a corner and at places of the card and the product page of its own when chosen';

ALTER TABLE `#__alfa_item_labels` ADD COLUMN `list_slot` varchar(50) DEFAULT NULL COMMENT 'The place of the catalogue card this product shows the label at: image, title, buy-form or specifications; NULL = the label''s own place' AFTER `corner` /** CAN FAIL **/;
ALTER TABLE `#__alfa_item_labels` ADD COLUMN `item_slot` varchar(50) DEFAULT NULL COMMENT 'The place of the product page this product shows the label at: image, title, buy-form, short-description, full-description, near-add-to-cart or specifications; NULL = the label''s own place' AFTER `list_slot` /** CAN FAIL **/;

-- Labels by category: a label's categories, whether they reach their subcategories and the categories it is not shown
-- in, as a page section's; a product turns off a label its categories would show it with a row marked hidden. On the
-- tables an earlier build of this version created, the columns are added with the values of a new label (the
-- subcategories too) and of a label given one by one.
ALTER TABLE `#__alfa_labels` ADD COLUMN `with_subcategories` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = its categories reach the products of every category below them too; 0 = the products of those categories only' AFTER `filterable` /** CAN FAIL **/;
ALTER TABLE `#__alfa_item_labels` ADD COLUMN `hidden` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = the product does not show the label its categories would show it; 0 = the product is given the label one by one' AFTER `item_slot` /** CAN FAIL **/;

CREATE TABLE IF NOT EXISTS `#__alfa_label_categories` (
  `label_id` int(11) UNSIGNED NOT NULL COMMENT 'The label (#__alfa_labels)',
  `category_id` int(11) NOT NULL COMMENT 'A category whose products show it',
  PRIMARY KEY (`label_id`, `category_id`),
  KEY `idx_category_id` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The categories whose products show a label by themselves; none = only the products given it';

CREATE TABLE IF NOT EXISTS `#__alfa_label_excluded_categories` (
  `label_id` int(11) UNSIGNED NOT NULL COMMENT 'The label (#__alfa_labels)',
  `category_id` int(11) NOT NULL COMMENT 'A category whose products, and those of the categories below it, do not show it by its categories',
  PRIMARY KEY (`label_id`, `category_id`),
  KEY `idx_category_id` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The categories a label is not shown in by its categories, with the categories below them';

ALTER TABLE `#__alfa_items` ADD COLUMN `label_settings` text DEFAULT NULL COMMENT 'JSON: the product''s own labels (own: a list, each with its name by language, colours, class, where it shows, its corner and its period) and the corner of the automatic New label on it (new: corner); NULL = no own label and the New label in its own corner' AFTER `discount_rules` /** CAN FAIL **/;
ALTER TABLE `#__alfa_items` ADD COLUMN `new_label` tinyint(1) DEFAULT NULL COMMENT 'The automatic New label on this product: NULL = as the shop (while the product is new: until new_until, else for the shop''s days, Options), 1 = always, 0 = never' AFTER `label_settings` /** CAN FAIL **/;

-- How long a product counts as new: a date of its own (new_until), else the shop's days. Every product an update
-- finds has none: the shop's days, as before.
ALTER TABLE `#__alfa_items` ADD COLUMN `new_until` datetime DEFAULT NULL COMMENT 'UTC: the product counts as new until this moment, whatever the shop''s days, while its New label is as the shop; NULL = for the shop''s days (Options)' AFTER `new_label` /** CAN FAIL **/;

ALTER TABLE `#__alfa_discounts` ADD COLUMN `tag_corner` varchar(12) NOT NULL DEFAULT 'top-left' COMMENT 'The corner of the image the badge sits in when its position is the image: top-left, top-right, bottom-left or bottom-right' AFTER `tag_class` /** CAN FAIL **/;

ALTER TABLE `#__alfa_meta` MODIFY `value` mediumtext NOT NULL COMMENT 'Its value, e.g. 2.0.0, the download store path, the store protection result or the price check''s stored findings as JSON' /** CAN FAIL **/;

-- The Background screen's order of the tasks and the deliveries, stored and indexed, so the list reads an index instead of sorting the table.
ALTER TABLE `#__alfa_tasks` ADD COLUMN `rank` tinyint UNSIGNED GENERATED ALWAYS AS (CASE `state` WHEN 'running' THEN 0 WHEN 'pending' THEN 1 WHEN 'failed' THEN 2 WHEN 'held' THEN 2 ELSE 3 END) STORED COMMENT 'The Background screen''s order: running, waiting, needs attention, finished; indexed with id' /** CAN FAIL **/;
ALTER TABLE `#__alfa_tasks` ADD KEY `idx_rank_id` (`rank`, `id`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_outbound_deliveries` ADD COLUMN `rank` tinyint UNSIGNED GENERATED ALWAYS AS (CASE `state` WHEN 'pending' THEN 0 WHEN 'dead' THEN 1 ELSE 2 END) STORED COMMENT 'The Background screen''s order: waiting (running while its job runs), given up, finished; indexed with id' /** CAN FAIL **/;
ALTER TABLE `#__alfa_outbound_deliveries` ADD KEY `idx_rank_id` (`rank`, `id`) /** CAN FAIL **/;

ALTER TABLE `#__alfa_item_fields` ADD COLUMN `placement` varchar(32) NOT NULL DEFAULT 'specifications' COMMENT 'Where the product page shows an informational field (FieldPlacement): title, price, short-description, full-description, near-add-to-cart, specifications (the buy box), specifications-section, manual (a template override prints it). Not read for a field the customer chooses, which is in the buy box while the shop sells online and in the Specifications section in catalogue-only mode' AFTER `show_on_listing` /** CAN FAIL **/;

-- An item field's filterable column, its comment as the install SQL writes it: what the column means, and no module's
-- name. Its definition is the install SQL's, byte for byte, so the column is otherwise unchanged; the statement can run
-- again.
ALTER TABLE `#__alfa_item_fields` MODIFY `filterable` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Offered as a filter on the storefront';

-- Page sections

-- The shop's page sections are records (the Page sections screen), in the order the product page shows them, each
-- applying to the categories it names (none = every product) and, as it says, the categories below them, but those it
-- leaves out; a product's own section replaces one by its id, or is a section of its own. The install SQL has the same
-- tables; each statement runs again harmlessly.

CREATE TABLE IF NOT EXISTS `#__alfa_page_sections` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  -- Translatable fields (title, body) live ONLY in the per-language tables #__alfa_page_sections_<langtag>. No main-table copy.
  `section_key` varchar(64) NOT NULL COMMENT 'The section''s key, unique: a label for the Sections screen in lower-case letters, digits and hyphens, never digits alone, which the shop may change; a text''s code may name the section by it, {asection delivery}, as by its number, {asection 164} (the product page''s element id is section-<id>)',
  `placement` varchar(32) NOT NULL DEFAULT 'sections' COMMENT 'Where the product page shows the section (PageSectionPlacement): sections (with the sections under the product, as the menu item presents them), or title, price, short-description, full-description, near-add-to-cart or specifications (the buy box), where it is a small block of its title and its content, or manual (nowhere by itself: where a product''s text writes its code, {asection 164}, or a template override prints it)',
  `state` tinyint(1) DEFAULT 1,
  `publish_up` datetime DEFAULT NULL COMMENT 'UTC: the section is shown from this moment; NULL = no start',
  `publish_down` datetime DEFAULT NULL COMMENT 'UTC: the section is shown until this moment and not after it; NULL = no end',
  `access` int(11) UNSIGNED NOT NULL DEFAULT 1 COMMENT 'The Joomla viewing access level (#__viewlevels) a visitor needs to be shown the section; 1 = Public',
  `with_subcategories` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = its categories reach the products of every category below them too; 0 = the products of those categories only',
  `checked_out` int(11) UNSIGNED DEFAULT NULL,
  `checked_out_time` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int(11) DEFAULT 0,
  `ordering` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_section_key` (`section_key`),
  KEY `idx_state_ordering` (`state`, `ordering`),
  KEY `idx_checked_out` (`checked_out`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_modified_by` (`modified_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The shop''s page sections, in the order the product page shows them; title and body in #__alfa_page_sections_<langtag>';

-- A section's placement on the product page, its publishing dates, the access level a visitor needs and whether its
-- categories reach their subcategories: on a table an earlier build of this version created, the columns are added
-- with the values of a new section (with the sections under the product, no dates, Public, the subcategories too).
-- The columns that build had for a section's type and field are dropped by script.php (LEFTOVER_COLUMNS): a section
-- is a text with variables, {ashipping} or {afield 3}.
ALTER TABLE `#__alfa_page_sections` ADD COLUMN `placement` varchar(32) NOT NULL DEFAULT 'sections' COMMENT 'Where the product page shows the section (PageSectionPlacement): sections (with the sections under the product, as the menu item presents them), or title, price, short-description, full-description, near-add-to-cart or specifications (the buy box), where it is a small block of its title and its content, or manual (nowhere by itself: where a product''s text writes its code, {asection 164}, or a template override prints it)' AFTER `section_key` /** CAN FAIL **/;
ALTER TABLE `#__alfa_page_sections` ADD COLUMN `publish_up` datetime DEFAULT NULL COMMENT 'UTC: the section is shown from this moment; NULL = no start' AFTER `state` /** CAN FAIL **/;
ALTER TABLE `#__alfa_page_sections` ADD COLUMN `publish_down` datetime DEFAULT NULL COMMENT 'UTC: the section is shown until this moment and not after it; NULL = no end' AFTER `publish_up` /** CAN FAIL **/;
ALTER TABLE `#__alfa_page_sections` ADD COLUMN `access` int(11) UNSIGNED NOT NULL DEFAULT 1 COMMENT 'The Joomla viewing access level (#__viewlevels) a visitor needs to be shown the section; 1 = Public' AFTER `publish_down` /** CAN FAIL **/;
ALTER TABLE `#__alfa_page_sections` ADD COLUMN `with_subcategories` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = its categories reach the products of every category below them too; 0 = the products of those categories only' AFTER `access` /** CAN FAIL **/;

CREATE TABLE IF NOT EXISTS `#__alfa_page_section_categories` (
  `page_section_id` int(11) UNSIGNED NOT NULL COMMENT 'The page section (#__alfa_page_sections)',
  `category_id` int(11) NOT NULL COMMENT 'A category whose products show it',
  PRIMARY KEY (`page_section_id`, `category_id`),
  KEY `idx_category_id` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The categories a page section applies to; none = every product';

CREATE TABLE IF NOT EXISTS `#__alfa_page_section_excluded_categories` (
  `page_section_id` int(11) UNSIGNED NOT NULL COMMENT 'The page section (#__alfa_page_sections)',
  `category_id` int(11) NOT NULL COMMENT 'A category whose products, and those of the categories below it, do not show it',
  PRIMARY KEY (`page_section_id`, `category_id`),
  KEY `idx_category_id` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='The categories a page section is not shown in, with the categories below them';

CREATE TABLE IF NOT EXISTS `#__alfa_item_sections` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id` int(11) UNSIGNED NOT NULL COMMENT 'FK #__alfa_items.id',
  `page_section_id` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The page section (#__alfa_page_sections) this one replaces on the product page, in its place; 0 for a section of its own',
  `ordering` int(11) NOT NULL DEFAULT 0 COMMENT 'Its row on the product''s Sections tab: the product''s sections of their own follow the page sections in this order',
  `hidden` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = the page section this row replaces is not shown on the product''s page; 0 = it is, with the row''s title and body where they are written, else the page section''s own',
  `placement` varchar(32) NOT NULL DEFAULT 'sections' COMMENT 'Where the product page shows a section of its own (PageSectionPlacement): sections (with the sections under the product, after the page sections there), or title, price, short-description, full-description, near-add-to-cart or specifications (the buy box), as a small block after the page sections placed there, or manual (nowhere by itself: where a product''s text writes its code, {asection own-5}); a row that replaces a page section is shown in that section''s place and keeps sections',
  PRIMARY KEY (`id`),
  KEY `idx_item_ordering` (`item_id`, `ordering`),
  KEY `idx_page_section_id` (`page_section_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='A product page''s own sections; title and body in #__alfa_item_sections_<langtag>';

-- An order's e-mails at its placement: the request a customer waits for leaves them to the background, due for the
-- runner at once.
ALTER TABLE `#__alfa_tasks` ADD COLUMN `background` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'single: 1 = the request that wrote it left it to the background instead of running it (an order''s e-mails at its placement): due for the runner at once, not after the grace' AFTER `cancel_requested` /** CAN FAIL **/;

-- A webhook's batch size (a 413 answer halves it), and each attempt's moment, length and the change as it was told.
ALTER TABLE `#__alfa_outbound_consumers` ADD COLUMN `batch_size` smallint(5) UNSIGNED NOT NULL DEFAULT 100 COMMENT 'The most changes one batch carries, 1 to 100: set on the webhook''s screen, halved by a webhook''s 413 answer' AFTER `topics` /** CAN FAIL **/;
ALTER TABLE `#__alfa_outbound_consumers` ADD COLUMN `last_duration_ms` int(11) UNSIGNED NULL DEFAULT NULL COMMENT 'Milliseconds the last attempt or test took; NULL before the first, or when nothing was sent' AFTER `last_result` /** CAN FAIL **/;
ALTER TABLE `#__alfa_outbound_deliveries` ADD COLUMN `last_attempt_at` datetime(6) NULL DEFAULT NULL COMMENT 'UTC, when the change was last handed to its consumer; NULL before the first' AFTER `last_error` /** CAN FAIL **/;
ALTER TABLE `#__alfa_outbound_deliveries` ADD COLUMN `last_duration_ms` int(11) UNSIGNED NULL DEFAULT NULL COMMENT 'Milliseconds that hand-over took: the request of its whole batch' AFTER `last_attempt_at` /** CAN FAIL **/;
ALTER TABLE `#__alfa_outbound_deliveries` ADD COLUMN `sent_json` text NULL DEFAULT NULL COMMENT 'The change as it was told on that hand-over, JSON: what staff read as sent' AFTER `last_duration_ms` /** CAN FAIL **/;

-- A webhook's replaced secret that still signs alongside the new one for the rotation's overlap, and the redirect its
-- address answered, which holds its deliveries until staff mend it.
ALTER TABLE `#__alfa_outbound_consumers` ADD COLUMN `previous_secret` varchar(255) NOT NULL DEFAULT '' COMMENT 'kind webhook: the secret it replaced, sealed, while it still signs alongside it; empty when none' AFTER `secret` /** CAN FAIL **/;
ALTER TABLE `#__alfa_outbound_consumers` ADD COLUMN `previous_until` datetime(6) NULL DEFAULT NULL COMMENT 'UTC, when the replaced secret stops signing: the rotation''s overlap; NULL when none' AFTER `previous_secret` /** CAN FAIL **/;
ALTER TABLE `#__alfa_outbound_consumers` ADD COLUMN `fault_status` smallint(5) UNSIGNED NULL DEFAULT NULL COMMENT 'kind webhook: the 3xx its address answered; nothing is sent until staff save it or a test is taken; NULL when none' AFTER `last_duration_ms` /** CAN FAIL **/;
ALTER TABLE `#__alfa_outbound_consumers` ADD COLUMN `fault_location` varchar(2048) NOT NULL DEFAULT '' COMMENT 'The Location that 3xx named, shown to staff and never followed' AFTER `fault_status` /** CAN FAIL **/;

-- A tax rule's products

-- The products a tax rule names: the rule reaches these alone, within its categories and manufacturers; no row is
-- every product the other parts take in. The install SQL creates the same table; this runs again harmlessly.

CREATE TABLE IF NOT EXISTS `#__alfa_tax_items` (
  `tax_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  PRIMARY KEY (`tax_id`, `item_id`),
  KEY `idx_item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The shop's own search index

-- One row per word of a product in a content language: a search reads it by language and by the beginning of a word,
-- never scanning the product texts. Each product carries the build of the index its words were written in, 0 until
-- written (every product of an updated shop, which the index's job then writes in the background) and again when the
-- product changes and its words are owed. The install SQL has the same table, column and keys; each statement runs again
-- harmlessly, and script.php adds what a site still lacks.

CREATE TABLE IF NOT EXISTS `#__alfa_search_words` (
  `lang` varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'The content language, storage form (el_gr)',
  `word` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'The word, folded; compared exactly and by its beginning',
  `item_id` int(11) UNSIGNED NOT NULL COMMENT 'The product (#__alfa_items)',
  `fields` smallint(5) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The parts of the product the word comes from, as bits',
  `weight` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The weight of the best of those parts: a search lists the best first',
  PRIMARY KEY (`lang`, `word`, `item_id`),
  KEY `idx_item` (`item_id`, `lang`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin COMMENT='The shop''s search index: the words of every product in every content language';

ALTER TABLE `#__alfa_items` ADD COLUMN `search_build` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The build of the shop''s search index (#__alfa_search_words) this product''s search words were written in; 0 = none written yet, or the product changed and its words are owed' /** CAN FAIL **/;
ALTER TABLE `#__alfa_items` ADD KEY `idx_search_build` (`search_build`) /** CAN FAIL **/;

-- The admin lists' searches read keys

-- The orders list finds an order by its number, by the beginning of its reference, of the customer's e-mail or name, or
-- of a later word of the name (kept by the database in customer_name_rest); the documents list by the number, as
-- counted and as printed, the buyer's VAT number and the beginning of the buyer's name. Additions only, each with the
-- CAN FAIL marker; script.php adds what a site still lacks. The install SQL has the same column and keys.

ALTER TABLE `#__alfa_orders` ADD COLUMN `customer_name_rest` varchar(400) GENERATED ALWAYS AS (TRIM(SUBSTRING(TRIM(`customer_name`), LOCATE(' ', TRIM(`customer_name`)) + 1))) STORED COMMENT 'The customer''s name from its second word on, kept by the database: the orders list finds an order by the beginning of a later word of the name too (a surname written second)' /** CAN FAIL **/;
ALTER TABLE `#__alfa_orders` ADD KEY `idx_customer_name` (`customer_name`(100)) /** CAN FAIL **/;
ALTER TABLE `#__alfa_orders` ADD KEY `idx_customer_name_rest` (`customer_name_rest`(100)) /** CAN FAIL **/;
ALTER TABLE `#__alfa_documents` ADD KEY `idx_number` (`number`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_documents` ADD KEY `idx_number_formatted` (`number_formatted`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_documents` ADD KEY `idx_buyer_vat` (`buyer_vat_number`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_documents` ADD KEY `idx_buyer_name` (`buyer_name`(100)) /** CAN FAIL **/;

-- A discount rule in the shop's filters

-- Whether the shop's filters offer a discount rule: every rule a shop already has is offered, as before. The install
-- SQL has the same column; script.php adds it where a site still lacks it.

ALTER TABLE `#__alfa_discounts` ADD COLUMN `filterable` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = the shop''s filters offer the rule (the Discount section of a filters panel, the listing''s bar); 0 = not offered there, though a menu item''s preset or the REST API''s filter[discount] may still name it' AFTER `new_days` /** CAN FAIL **/;

-- Countries and regions from one list

-- A place of the list carries its key, the day the list dropped it and what the list last gave it, so an update keeps
-- every id and never writes over a name or a code the shop changed. The names move into the places' language tables
-- in the installation (PlaceImport), which links the shop's places to the list by their codes and then drops the name
-- column. The parent and state key serves the reads that walk down from the countries; the parent key alone is its
-- prefix and goes. Additions only, each with the CAN FAIL marker; script.php adds what a site still lacks. The install
-- SQL has the same columns and keys.

ALTER TABLE `#__alfa_places` ADD COLUMN `source_key` varchar(40) DEFAULT NULL COMMENT 'The place''s key in the countries and regions list (GR, GR-I), never changed; NULL for a place the shop made' AFTER `modified_by` /** CAN FAIL **/;
ALTER TABLE `#__alfa_places` ADD COLUMN `source_retired` date DEFAULT NULL COMMENT 'The day the shop learned the list no longer has the place; NULL while the list has it' AFTER `source_key` /** CAN FAIL **/;
ALTER TABLE `#__alfa_places` ADD COLUMN `source_record` mediumtext DEFAULT NULL COMMENT 'JSON: what the list last gave the place (its English and Greek names, its codes, the name written in each content language), so a name or a code the shop changed is never written over' AFTER `source_retired` /** CAN FAIL **/;
ALTER TABLE `#__alfa_places` ADD UNIQUE KEY `uq_source_key` (`source_key`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_places` ADD KEY `idx_parent_state` (`parent_id`, `state`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_places` DROP KEY `idx_parent_id` /** CAN FAIL **/;

-- The order of the places in each content language (PlaceOrder): the Countries/Regions list pages through it, and the
-- background job of each content language fills it. The install SQL creates the same table.

CREATE TABLE IF NOT EXISTS `#__alfa_places_tree` (
  `language` varchar(20) NOT NULL COMMENT 'The content language''s table suffix (el_gr)',
  `id_place` int(11) UNSIGNED NOT NULL COMMENT 'FK to #__alfa_places.id',
  `path` varbinary(1024) NOT NULL COMMENT 'The sort key: the parent''s path, a zero byte, then the place''s ordering, the sort key of its name in this language and its id',
  `depth` tinyint(3) UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 for a country, 1 for a place inside one, and so on',
  PRIMARY KEY (`language`, `id_place`),
  KEY `idx_language_path` (`language`, `path`),
  KEY `idx_place` (`id_place`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The edit lock of a checkout field and of a checkout field group
--
-- Their forms lock a record while it is open, as an article's: Joomla keeps the lock in checked_out and
-- checked_out_time together and locks nothing without both, and System > Global Check-in lists and releases every
-- table that has both. Additions only; each statement carries the CAN FAIL marker, so an update run again finds the
-- column and goes on. A site that ran an earlier copy of this file gets them from script.php. The install SQL
-- creates the same columns.

ALTER TABLE `#__alfa_form_field_groups` ADD COLUMN `checked_out_time` datetime DEFAULT NULL COMMENT 'When the user in checked_out opened the record in its form; NULL while nobody holds it' AFTER `checked_out` /** CAN FAIL **/;
ALTER TABLE `#__alfa_form_fields` ADD COLUMN `checked_out_time` datetime DEFAULT NULL COMMENT 'When the user in checked_out opened the record in its form; NULL while nobody holds it' AFTER `checked_out` /** CAN FAIL **/;

-- An image's path and thumbnail hold 2048 characters

-- An outside image (type url) keeps its address whole in path, and an address may be as long as the address an image
-- was fetched from (source_url, 2048); a file's path is its folder and its name, and its thumbnail's the same. Neither
-- column is keyed. Widening changes no value, so the statements run again harmlessly; a site that ran an earlier copy
-- of this file gets them from script.php. The install SQL has the same columns.

ALTER TABLE `#__alfa_media` MODIFY `path` varchar(2048) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'The image: its file from the site''s root (images/commerce/photo.jpg), or for type url the outside address whole';
ALTER TABLE `#__alfa_media` MODIFY `thumbnail` varchar(2048) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'The thumbnail file from the site''s root; empty or NULL for none';

-- A credit account whose holder's account was deleted

-- The account and its entries stay for the books when the holder's Joomla account is deleted; the account keeps who it
-- was, as an order keeps its customer, and when. Additions only; each statement carries the CAN FAIL marker, so an
-- update run again finds the column and goes on. A site that ran an earlier copy of this file gets them from
-- script.php. The install SQL creates the same columns.

ALTER TABLE `#__alfa_customer_credit_accounts` ADD COLUMN `customer_name` varchar(400) NOT NULL DEFAULT '' COMMENT 'The holder''s name when the holder''s account was deleted, as an order keeps its customer; empty while the account exists' AFTER `modified` /** CAN FAIL **/;
ALTER TABLE `#__alfa_customer_credit_accounts` ADD COLUMN `customer_email` varchar(254) NOT NULL DEFAULT '' COMMENT 'The holder''s e-mail address when the holder''s account was deleted; empty while the account exists' AFTER `customer_name` /** CAN FAIL **/;
ALTER TABLE `#__alfa_customer_credit_accounts` ADD COLUMN `holder_deleted` datetime DEFAULT NULL COMMENT 'When the holder''s Joomla account was deleted (UTC); NULL while it exists. The account and its entries stay for the books' AFTER `customer_email` /** CAN FAIL **/;

-- What a discount's apply_before_tax means

-- 1 takes the discount from the price before tax and 0 from the price after it, as the discount form and the price
-- calculation read it; the column's comment said the reverse. Only the comment changes, so the statement runs again
-- harmlessly. The install SQL has the same column.

ALTER TABLE `#__alfa_discounts` MODIFY `apply_before_tax` tinyint(4) NOT NULL COMMENT '1 = the discount is taken from the price before tax, 0 = from the price after tax';

-- The stored price an order line's piece prints as

-- A line keeps the stored price its final unit is, net and gross, so the piece prints as the price staff typed.
-- Additions only; each statement carries the CAN FAIL marker. The document lines' columns of the same names are added
-- by script.php, which adds these too where a site still lacks them. The install SQL creates the same columns.

ALTER TABLE `#__alfa_order_items` ADD COLUMN `stated_unit_tax_excl` decimal(24,8) DEFAULT NULL COMMENT 'The stored price (a price row''s own value or a sale''s own price) the line''s final net unit is, frozen at placement: the unit prints as it by the stored-price rule. NULL when that unit was computed, on a line whose quantity or money changed since, and on a line placed before this column' AFTER `payable_unit` /** CAN FAIL **/;
ALTER TABLE `#__alfa_order_items` ADD COLUMN `stated_unit_tax_incl` decimal(24,8) DEFAULT NULL COMMENT 'The stored price the line''s final gross unit is, frozen at placement; NULL as stated_unit_tax_excl' AFTER `stated_unit_tax_excl` /** CAN FAIL **/;

-- The exact figures of an order line's piece

-- An order line keeps, beside the cents its money is rounded to, the exact gross of one piece before any discount,
-- the one the ordinary pricing charges and the one charged after every discount, so its saving percent is measured on
-- them and never on the cents: a rule of 10% on 25.338 with 24% tax reads 10, and still does after a manual discount
-- on the line is cleared. Additions only; each statement carries the CAN FAIL marker, so an update run again finds the
-- column and goes on. The installation fills them on every line that has whole-line money from that money over the
-- line's quantity, all such a line has (script.php). The install SQL creates the same columns.

ALTER TABLE `#__alfa_order_items` ADD COLUMN `exact_base_unit_tax_incl` decimal(24,8) DEFAULT NULL COMMENT 'The undiscounted gross of one piece, exact to 8 decimals, that base_total_tax_incl is rounded from: what the saving percent is measured against. NULL on a line without whole-line money; a line written before this column holds base_total_tax_incl over its quantity' AFTER `stated_unit_tax_incl` /** CAN FAIL **/;
ALTER TABLE `#__alfa_order_items` ADD COLUMN `exact_reference_unit_tax_incl` decimal(24,8) DEFAULT NULL COMMENT 'The gross of one piece the ordinary pricing charges, exact to 8 decimals: what a manual discount is taken off and cleared back to on a line without a custom price. NULL and filled as exact_base_unit_tax_incl, from reference_total_tax_incl' AFTER `exact_base_unit_tax_incl` /** CAN FAIL **/;
ALTER TABLE `#__alfa_order_items` ADD COLUMN `exact_final_unit_tax_incl` decimal(24,8) DEFAULT NULL COMMENT 'The gross charged for one piece after every discount, exact to 8 decimals (a custom price of 0.125 is 0.125, where 3 pieces are charged 0.38): what the saving percent measures. NULL and filled as exact_base_unit_tax_incl, from total_price_tax_incl' AFTER `exact_reference_unit_tax_incl` /** CAN FAIL **/;

-- A variant's weight and sizes inherit the product's: script.php makes it (inheritVariantSizes()), on a shop already
-- at 2.3.0 too, which never runs this file again, and only where the columns still hold the default of 0 of a shop made
-- before 2.0.0.

-- Back-in-stock alerts

-- A visitor asks to be told by e-mail when a product, or a variant of it, can be bought again. The table is new and
-- empty; the install SQL creates the same table, and this runs again harmlessly over it.

CREATE TABLE IF NOT EXISTS `#__alfa_stock_alerts` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_item` int(11) UNSIGNED NOT NULL COMMENT 'The product (#__alfa_items)',
  `id_combination` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The variant (#__alfa_item_combinations); 0 for a product without variants',
  `email` varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'The address to tell, in lower case, compared letter by letter: an accent makes it another person''s',
  `id_user` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The customer''s Joomla account when the request was made signed in; 0 for a guest',
  `id_place` int(11) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'The place (#__alfa_places) the product page was priced for; 0 when none was known',
  `language` varchar(20) NOT NULL DEFAULT '' COMMENT 'The language the request was made in (el-GR): the e-mail is written in it',
  `ip_hash` char(64) NOT NULL DEFAULT '' COMMENT 'A keyed hash of the address the request came from, for the limit per address; never the address itself',
  `created` datetime NOT NULL COMMENT 'When it was asked (UTC)',
  `notified` datetime DEFAULT NULL COMMENT 'When the e-mail was sent (UTC); NULL until then',
  `waiting` tinyint(1) UNSIGNED DEFAULT 1 COMMENT '1 while it waits, NULL once its e-mail is written (one with no notified is one that did not go): one waiting request per address and product or variant',
  `token` char(64) DEFAULT NULL COMMENT 'The SHA-256 of the secret in the e-mail''s unsubscribe link, written with the e-mail; NULL before',
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_waiting` (`id_item`, `id_combination`, `email`, `waiting`),
  UNIQUE KEY `idx_token` (`token`),
  KEY `idx_email_created` (`email`, `created`),
  KEY `idx_ip_created` (`ip_hash`, `created`),
  KEY `idx_notified` (`notified`),
  KEY `idx_user` (`id_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Back-in-stock alerts: a request to be told by e-mail when a product, or a variant of it, can be bought again';

-- On a shop that already holds the table its addresses were compared as the database compares names.

ALTER TABLE `#__alfa_stock_alerts` MODIFY `email` varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'The address to tell, in lower case, compared letter by letter: an accent makes it another person''s';

-- What a customer typed or composed for a plugin's field, in the words that plugin says for it: kept with the cart's
-- line, and frozen in the order's value_text, which an order line always had.

ALTER TABLE `#__alfa_cart_item_fields` ADD COLUMN `value_text` longtext DEFAULT NULL COMMENT 'What the field''s plugin says was typed or composed, {lang:text} map; NULL = a plain selection, or it said nothing' AFTER `payload` /** CAN FAIL **/;
ALTER TABLE `#__alfa_order_item_fields` MODIFY `value_text` longtext DEFAULT NULL COMMENT 'Frozen value name, {lang:text} map across all content languages; for a plugin''s field the words it said for the choice';

-- The details a visitor without an account typed go with their cart once no order and no other cart names them: each
-- cart column that names details gets its key.

ALTER TABLE `#__alfa_cart` ADD KEY `idx_user_info_delivery` (`id_user_info_delivery`) /** CAN FAIL **/;
ALTER TABLE `#__alfa_cart` ADD KEY `idx_user_info_invoice` (`id_user_info_invoice`) /** CAN FAIL **/;
