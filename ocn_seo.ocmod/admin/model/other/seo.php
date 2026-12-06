<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Other;

require_once DIR_EXTENSION . 'ocn_seo/system/library/translit.php';

use Opencart\Extension\OcnSeo\System\Library\Translit;

/**
 * Class Seo
 *
 * SEO URL keywords made from names: free keywords, items without a keyword, bulk filling.
 *
 * @package Opencart\Admin\Model\Extension\OcnSeo\Other
 */
class Seo extends \Opencart\System\Engine\Model {
	/**
	 * Keyword free in the store: no other item has it, as a whole or as the last part of a
	 * category path. A taken keyword gets -2, -3 and so on.
	 *
	 * @param string $keyword  keyword without the parent categories
	 * @param int    $store_id
	 * @param string $key      seo_url key of the item, path for a category
	 * @param int    $item_id  the item itself may have it, 0 for a new item
	 *
	 * @return string
	 */
	public function getFreeKeyword(string $keyword, int $store_id, string $key, int $item_id): string {
		$candidate = $keyword;
		$i = 2;

		while ($this->isTaken($candidate, $store_id, $key, $item_id)) {
			$suffix = '-' . $i++;

			$candidate = rtrim(substr($keyword, 0, 64 - strlen($suffix)), '-') . $suffix;
		}

		return $candidate;
	}

	/**
	 * Is Taken
	 *
	 * @param string $keyword
	 * @param int    $store_id
	 * @param string $key
	 * @param int    $item_id
	 *
	 * @return bool
	 */
	private function isTaken(string $keyword, int $store_id, string $key, int $item_id): bool {
		$sql = "SELECT 1 FROM `" . DB_PREFIX . "seo_url` WHERE (`keyword` = '" . $this->db->escape($keyword) . "' OR `keyword` LIKE '" . $this->db->escape('%/' . $this->escapeLike($keyword)) . "') AND `store_id` = '" . (int)$store_id . "'";

		if ($item_id) {
			if ($key == 'path') {
				$sql .= " AND NOT (`key` = 'path' AND (`value` = '" . (int)$item_id . "' OR `value` LIKE '%\\_" . (int)$item_id . "'))";
			} else {
				$sql .= " AND NOT (`key` = '" . $this->db->escape($key) . "' AND `value` = '" . (int)$item_id . "')";
			}
		}

		return (bool)$this->db->query($sql . " LIMIT 1")->num_rows;
	}

	/**
	 * Store, language and item combinations without a keyword.
	 *
	 * @param array<string, string> $entity entity from system/config/seo.php
	 *
	 * @return int
	 */
	public function getTotalMissing(array $entity): int {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM " . $this->getItemsSql($entity) . " CROSS JOIN `" . DB_PREFIX . "language` `l` LEFT JOIN `" . DB_PREFIX . "seo_url` `u` ON (`u`.`key` = '" . $this->db->escape($entity['key']) . "' AND `u`.`value` = BINARY `i`.`value` AND `u`.`store_id` = `s`.`store_id` AND `u`.`language_id` = `l`.`language_id`) WHERE `u`.`seo_url_id` IS NULL");

		return (int)$query->row['total'];
	}

	/**
	 * Fills the empty keywords of a part of the items. Categories go from the top level down,
	 * so a parent has its keyword before its children.
	 *
	 * @param array<string, string> $entity entity from system/config/seo.php
	 * @param string                $code   product, category, ...
	 * @param string                $scheme transliteration scheme
	 * @param int                   $start
	 * @param int                   $limit
	 *
	 * @return array{items: int, added: int}
	 */
	public function fillKeywords(array $entity, string $code, string $scheme, int $start, int $limit): array {
		$id = $entity['table'] . '_id';

		if ($entity['key'] == 'path') {
			$sql = "SELECT `c`.`category_id` AS `item_id`, `p`.`value`, `p`.`depth` FROM `" . DB_PREFIX . "category` `c` INNER JOIN " . $this->getPathSql() . " ON (`p`.`category_id` = `c`.`category_id`) ORDER BY `p`.`depth`, `c`.`category_id`";
		} else {
			$sql = "SELECT `" . $id . "` AS `item_id`, CAST(`" . $id . "` AS CHAR) AS `value` FROM `" . DB_PREFIX . $entity['table'] . "` ORDER BY `" . $id . "`";
		}

		$items = $this->db->query($sql . " LIMIT " . (int)$start . "," . (int)$limit)->rows;

		$languages = $this->db->query("SELECT `language_id` FROM `" . DB_PREFIX . "language` ORDER BY `sort_order`, `language_id`")->rows;

		$added = 0;

		foreach ($items as $item) {
			$item_id = (int)$item['item_id'];

			$names = $this->getNames($entity, $item_id);

			$stores = $this->db->query("SELECT `store_id` FROM `" . DB_PREFIX . $entity['store'] . "` WHERE `" . $id . "` = '" . $item_id . "'")->rows;

			$existing = [];

			foreach ($this->db->query("SELECT `store_id`, `language_id` FROM `" . DB_PREFIX . "seo_url` WHERE `key` = '" . $this->db->escape($entity['key']) . "' AND `value` = '" . $this->db->escape($item['value']) . "'")->rows as $row) {
				$existing[$row['store_id']][$row['language_id']] = true;
			}

			foreach ($stores as $store) {
				$store_id = (int)$store['store_id'];

				foreach ($languages as $language) {
					$language_id = (int)$language['language_id'];

					if (isset($existing[$store_id][$language_id])) {
						continue;
					}

					$slug = Translit::slug($this->getName($names, $language_id), $scheme);

					// A name of other letters, Chinese for one, gives nothing: product-42.
					if ($slug === '') {
						$slug = $code . '-' . $item_id;
					}

					$keyword = $this->getFreeKeyword($slug, $store_id, $entity['key'], $item_id);

					if ($entity['key'] == 'path') {
						$parent = $this->getParentKeyword($item['value'], $store_id, $language_id);

						if ($parent !== '') {
							$keyword = $parent . '/' . $keyword;
						}
					}

					$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET `store_id` = '" . $store_id . "', `language_id` = '" . $language_id . "', `key` = '" . $this->db->escape($entity['key']) . "', `value` = '" . $this->db->escape($item['value']) . "', `keyword` = '" . $this->db->escape($keyword) . "', `sort_order` = '0'");

					$added++;
				}
			}
		}

		return ['items' => count($items), 'added' => $added];
	}

	/**
	 * Name of an item in each language.
	 *
	 * @param array<string, string> $entity
	 * @param int                   $item_id
	 *
	 * @return array<int, string>
	 */
	private function getNames(array $entity, int $item_id): array {
		$id = $entity['table'] . '_id';

		$names = [];

		if ($entity['description']) {
			$query = $this->db->query("SELECT `language_id`, `" . $entity['name'] . "` AS `name` FROM `" . DB_PREFIX . $entity['description'] . "` WHERE `" . $id . "` = '" . $item_id . "'");

			foreach ($query->rows as $row) {
				$names[(int)$row['language_id']] = (string)$row['name'];
			}
		} else {
			$query = $this->db->query("SELECT `" . $entity['name'] . "` AS `name` FROM `" . DB_PREFIX . $entity['table'] . "` WHERE `" . $id . "` = '" . $item_id . "'");

			$names[0] = (string)($query->row['name'] ?? '');
		}

		return $names;
	}

	/**
	 * Name in the language, else in the admin language, else any.
	 *
	 * @param array<int, string> $names
	 * @param int                $language_id
	 *
	 * @return string
	 */
	public function getName(array $names, int $language_id): string {
		foreach ([$language_id, (int)$this->config->get('config_language_id'), 0] as $id) {
			if (trim($names[$id] ?? '') !== '') {
				return $names[$id];
			}
		}

		foreach ($names as $name) {
			if (trim($name) !== '') {
				return $name;
			}
		}

		return '';
	}

	/**
	 * Get Parent Keyword
	 *
	 * @param string $path        category path, 20_27
	 * @param int    $store_id
	 * @param int    $language_id
	 *
	 * @return string empty for a top category or a parent without a keyword
	 */
	private function getParentKeyword(string $path, int $store_id, int $language_id): string {
		$pos = strrpos($path, '_');

		if ($pos === false) {
			return '';
		}

		$query = $this->db->query("SELECT `keyword` FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'path' AND `value` = '" . $this->db->escape(substr($path, 0, $pos)) . "' AND `store_id` = '" . (int)$store_id . "' AND `language_id` = '" . (int)$language_id . "'");

		return (string)($query->row['keyword'] ?? '');
	}

	/**
	 * Items with their seo_url value and stores, as `i` joined with `s`.
	 *
	 * @param array<string, string> $entity
	 *
	 * @return string
	 */
	private function getItemsSql(array $entity): string {
		$id = $entity['table'] . '_id';

		if ($entity['key'] == 'path') {
			$items = "(SELECT `c`.`category_id` AS `item_id`, `p`.`value` FROM `" . DB_PREFIX . "category` `c` INNER JOIN " . $this->getPathSql() . " ON (`p`.`category_id` = `c`.`category_id`))";
		} else {
			$items = "(SELECT `" . $id . "` AS `item_id`, CAST(`" . $id . "` AS CHAR) AS `value` FROM `" . DB_PREFIX . $entity['table'] . "`)";
		}

		return $items . " `i` INNER JOIN `" . DB_PREFIX . $entity['store'] . "` `s` ON (`s`.`" . $id . "` = `i`.`item_id`)";
	}

	/**
	 * Category paths as `p`: category_id, value (20_27) and depth.
	 *
	 * @return string
	 */
	private function getPathSql(): string {
		return "(SELECT `category_id`, GROUP_CONCAT(`path_id` ORDER BY `level` SEPARATOR '_') AS `value`, MAX(`level`) AS `depth` FROM `" . DB_PREFIX . "category_path` GROUP BY `category_id`) `p`";
	}

	/**
	 * Escape Like
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	private function escapeLike(string $value): string {
		return addcslashes($value, '\\%_');
	}
}
