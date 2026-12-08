<?php
namespace Opencart\Extension\OcnSeo\System\Library;
/**
 * Class Fields
 *
 * SEO fields of the items in two tables of their own, not in the tables of OpenCart:
 * - oc_ocn_seo_item: noindex and, for a product, the main category;
 * - oc_ocn_seo_description: H1 in each language and, for a manufacturer, its description,
 *   meta title, meta description and meta keywords.
 * The OpenCart installer runs only INSERT statements, so the tables are made on first use.
 * Item types: product, category, manufacturer, information, article, topic.
 *
 * @package Opencart\Extension\OcnSeo\System\Library
 */
final class Fields {
	/**
	 * @var \Opencart\System\Library\DB
	 */
	private \Opencart\System\Library\DB $db;

	/**
	 * @var bool
	 */
	private static bool $ready = false;

	/**
	 * Constructor
	 *
	 * @param \Opencart\System\Library\DB    $db
	 * @param ?\Opencart\System\Library\Cache $cache remembers that the tables exist
	 */
	public function __construct(\Opencart\System\Library\DB $db, ?\Opencart\System\Library\Cache $cache = null) {
		$this->db = $db;

		if (!self::$ready) {
			if (!$cache || !$cache->get('ocn_seo.fields')) {
				$this->install();

				$cache?->set('ocn_seo.fields', 1);
			}

			self::$ready = true;
		}
	}

	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_seo_item` (
			`type` varchar(16) NOT NULL,
			`item_id` int(11) NOT NULL,
			`noindex` tinyint(1) NOT NULL DEFAULT '0',
			`main_category_id` int(11) NOT NULL DEFAULT '0',
			PRIMARY KEY (`type`, `item_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_seo_description` (
			`type` varchar(16) NOT NULL,
			`item_id` int(11) NOT NULL,
			`language_id` int(11) NOT NULL,
			`meta_h1` varchar(255) NOT NULL DEFAULT '',
			`description` mediumtext NOT NULL,
			`meta_title` varchar(255) NOT NULL DEFAULT '',
			`meta_description` text NOT NULL,
			`meta_keyword` text NOT NULL,
			PRIMARY KEY (`type`, `item_id`, `language_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	/**
	 * noindex and main category of an item.
	 *
	 * @param string $type
	 * @param int    $item_id
	 *
	 * @return array{noindex: int, main_category_id: int}
	 */
	public function getItem(string $type, int $item_id): array {
		$query = $this->db->query("SELECT `noindex`, `main_category_id` FROM `" . DB_PREFIX . "ocn_seo_item` WHERE `type` = '" . $this->db->escape($type) . "' AND `item_id` = '" . (int)$item_id . "'");

		return ['noindex' => (int)($query->row['noindex'] ?? 0), 'main_category_id' => (int)($query->row['main_category_id'] ?? 0)];
	}

	/**
	 * Edit Item
	 *
	 * @param string $type
	 * @param int    $item_id
	 * @param int    $noindex
	 * @param int    $main_category_id
	 *
	 * @return void
	 */
	public function editItem(string $type, int $item_id, int $noindex, int $main_category_id = 0): void {
		if (!$noindex && !$main_category_id) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_item` WHERE `type` = '" . $this->db->escape($type) . "' AND `item_id` = '" . (int)$item_id . "'");

			return;
		}

		$this->db->query("REPLACE INTO `" . DB_PREFIX . "ocn_seo_item` SET `type` = '" . $this->db->escape($type) . "', `item_id` = '" . (int)$item_id . "', `noindex` = '" . ($noindex ? 1 : 0) . "', `main_category_id` = '" . (int)$main_category_id . "'");
	}

	/**
	 * Descriptions of an item by language.
	 *
	 * @param string $type
	 * @param int    $item_id
	 *
	 * @return array<int, array<string, string>>
	 */
	public function getDescriptions(string $type, int $item_id): array {
		$descriptions = [];

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "ocn_seo_description` WHERE `type` = '" . $this->db->escape($type) . "' AND `item_id` = '" . (int)$item_id . "'");

		foreach ($query->rows as $row) {
			$descriptions[(int)$row['language_id']] = $row;
		}

		return $descriptions;
	}

	/**
	 * Description of an item in a language, empty values if there is none.
	 *
	 * @param string $type
	 * @param int    $item_id
	 * @param int    $language_id
	 *
	 * @return array<string, string>
	 */
	public function getDescription(string $type, int $item_id, int $language_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "ocn_seo_description` WHERE `type` = '" . $this->db->escape($type) . "' AND `item_id` = '" . (int)$item_id . "' AND `language_id` = '" . (int)$language_id . "'");

		return $query->row + ['meta_h1' => '', 'description' => '', 'meta_title' => '', 'meta_description' => '', 'meta_keyword' => ''];
	}

	/**
	 * Saves the descriptions by language; a language with all values empty has no row.
	 * Values come as the admin posts them, with HTML entities, as OpenCart keeps its own.
	 *
	 * @param string                             $type
	 * @param int                                $item_id
	 * @param array<int, array<string, string>>  $descriptions
	 *
	 * @return void
	 */
	public function editDescriptions(string $type, int $item_id, array $descriptions): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_description` WHERE `type` = '" . $this->db->escape($type) . "' AND `item_id` = '" . (int)$item_id . "'");

		foreach ($descriptions as $language_id => $description) {
			$values = [];

			foreach (['meta_h1' => 255, 'description' => 0, 'meta_title' => 255, 'meta_description' => 0, 'meta_keyword' => 0] as $key => $max) {
				$value = trim((string)($description[$key] ?? ''));

				$values[$key] = $max ? mb_substr($value, 0, $max) : $value;
			}

			// An editor leaves <p><br></p> in an empty description.
			if (trim(strip_tags(html_entity_decode($values['description'], ENT_QUOTES, 'UTF-8'))) === '') {
				$values['description'] = '';
			}

			if (!array_filter($values, fn(string $value): bool => $value !== '')) {
				continue;
			}

			$sql = "INSERT INTO `" . DB_PREFIX . "ocn_seo_description` SET `type` = '" . $this->db->escape($type) . "', `item_id` = '" . (int)$item_id . "', `language_id` = '" . (int)$language_id . "'";

			foreach ($values as $key => $value) {
				$sql .= ", `" . $key . "` = '" . $this->db->escape($value) . "'";
			}

			$this->db->query($sql);
		}
	}

	/**
	 * The main category of a product if it is one of its categories enabled in the store,
	 * otherwise the deepest of them, 0 if there is none.
	 *
	 * @param int $product_id
	 * @param int $store_id
	 *
	 * @return int
	 */
	public function getMainCategoryId(int $product_id, int $store_id): int {
		return $this->getMainCategoryIds([$product_id], $store_id)[$product_id] ?? 0;
	}

	/**
	 * Main categories of products, two queries for all of them.
	 *
	 * @param array<int, int> $product_ids
	 * @param int             $store_id
	 *
	 * @return array<int, int> category by product, 0 for a product without an enabled category
	 */
	public function getMainCategoryIds(array $product_ids, int $store_id): array {
		$product_ids = array_values(array_unique(array_filter(array_map('intval', $product_ids))));

		if (!$product_ids) {
			return [];
		}

		$categories = [];

		// Deepest first.
		$query = $this->db->query("SELECT `p2c`.`product_id`, `p2c`.`category_id`, MAX(`cp`.`level`) AS `level` FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category` `c` ON (`c`.`category_id` = `p2c`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c2s`.`category_id` = `p2c`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `p2c`.`category_id`) WHERE `p2c`.`product_id` IN (" . implode(',', $product_ids) . ") AND `c`.`status` = '1' AND `c2s`.`store_id` = '" . (int)$store_id . "' GROUP BY `p2c`.`product_id`, `p2c`.`category_id` ORDER BY `p2c`.`product_id`, `level` DESC, `p2c`.`category_id`");

		foreach ($query->rows as $row) {
			$categories[(int)$row['product_id']][] = (int)$row['category_id'];
		}

		$main = [];

		if ($categories) {
			$query = $this->db->query("SELECT `item_id`, `main_category_id` FROM `" . DB_PREFIX . "ocn_seo_item` WHERE `type` = 'product' AND `item_id` IN (" . implode(',', array_keys($categories)) . ")");

			foreach ($query->rows as $row) {
				$main[(int)$row['item_id']] = (int)$row['main_category_id'];
			}
		}

		$result = [];

		foreach ($product_ids as $product_id) {
			if (!isset($categories[$product_id])) {
				$result[$product_id] = 0;
			} elseif (!empty($main[$product_id]) && in_array($main[$product_id], $categories[$product_id], true)) {
				$result[$product_id] = $main[$product_id];
			} else {
				$result[$product_id] = $categories[$product_id][0];
			}
		}

		return $result;
	}

	/**
	 * Type and id of the item a storefront page shows: product/product with product_id gives
	 * product, product/category with path 20_27 gives category 27.
	 *
	 * @param string               $route route with a dot before the method
	 * @param array<string, mixed> $get   parameters of the address
	 *
	 * @return array{0: string, 1: int}
	 */
	public static function getPage(string $route, array $get): array {
		switch ($route) {
			case 'product/product':
				return ['product', (int)($get['product_id'] ?? 0)];
			case 'product/category':
				$parts = explode('_', (string)($get['path'] ?? ''));

				return ['category', (int)end($parts)];
			case 'product/manufacturer.info':
				return ['manufacturer', (int)($get['manufacturer_id'] ?? 0)];
			case 'information/information':
				return ['information', (int)($get['information_id'] ?? 0)];
			case 'cms/blog':
				return ['topic', (int)($get['topic_id'] ?? 0)];
			case 'cms/blog.info':
				return ['article', (int)($get['article_id'] ?? 0)];
		}

		return ['', 0];
	}

	/**
	 * Delete
	 *
	 * @param string $type
	 * @param int    $item_id
	 *
	 * @return void
	 */
	public function delete(string $type, int $item_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_item` WHERE `type` = '" . $this->db->escape($type) . "' AND `item_id` = '" . (int)$item_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_description` WHERE `type` = '" . $this->db->escape($type) . "' AND `item_id` = '" . (int)$item_id . "'");
	}
}
