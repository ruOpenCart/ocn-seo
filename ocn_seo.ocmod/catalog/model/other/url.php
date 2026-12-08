<?php
namespace Opencart\Catalog\Model\Extension\OcnSeo\Other;
/**
 * Class Url
 *
 * SEO URL keywords of the current store for the router.
 *
 * @package Opencart\Catalog\Model\Extension\OcnSeo\Other
 */
class Url extends \Opencart\System\Engine\Model {
	/**
	 * Keyword of a key and value in a language.
	 *
	 * @param string $key
	 * @param string $value
	 * @param int    $language_id
	 *
	 * @return array<string, mixed> keyword and sort_order, empty if there is none
	 */
	public function getKeyword(string $key, string $value, int $language_id): array {
		$query = $this->db->query("SELECT `keyword`, `sort_order` FROM `" . DB_PREFIX . "seo_url` WHERE `key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `language_id` = '" . (int)$language_id . "' LIMIT 1");

		return $query->row;
	}

	/**
	 * Keywords of all keys but the given ones in a language: routes, languages and the keys
	 * of other extensions, a short list read once.
	 *
	 * @param array<int, string> $exclude
	 * @param int                $language_id
	 *
	 * @return array<string, array<string, mixed>> keyword and sort_order by key=value
	 */
	public function getKeywords(array $exclude, int $language_id): array {
		$keywords = [];

		$query = $this->db->query("SELECT `key`, `value`, `keyword`, `sort_order` FROM `" . DB_PREFIX . "seo_url` WHERE `key` NOT IN ('" . implode("', '", array_map([$this->db, 'escape'], $exclude)) . "') AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `language_id` = '" . (int)$language_id . "'");

		foreach ($query->rows as $row) {
			$keywords[$row['key'] . '=' . $row['value']] = ['keyword' => $row['keyword'], 'sort_order' => (int)$row['sort_order']];
		}

		return $keywords;
	}

	/**
	 * Keywords of many values of a key in a language, or of all of them.
	 *
	 * @param string                  $key
	 * @param ?array<int, string|int> $values null for all
	 * @param int                     $language_id
	 *
	 * @return array<string, array<string, mixed>> keyword and sort_order by value
	 */
	public function getItemKeywords(string $key, ?array $values, int $language_id): array {
		$sql = "SELECT `value`, `keyword`, `sort_order` FROM `" . DB_PREFIX . "seo_url` WHERE `key` = '" . $this->db->escape($key) . "' AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `language_id` = '" . (int)$language_id . "'";

		if ($values !== null) {
			if (!$values) {
				return [];
			}

			$sql .= " AND `value` IN ('" . implode("', '", array_map(fn($value): string => $this->db->escape((string)$value), $values)) . "')";
		}

		$keywords = [];

		foreach ($this->db->query($sql)->rows as $row) {
			$keywords[(string)$row['value']] = ['keyword' => $row['keyword'], 'sort_order' => (int)$row['sort_order']];
		}

		return $keywords;
	}

	/**
	 * Full paths of all categories: 27 gives 20_27.
	 *
	 * @return array<int, string>
	 */
	public function getCategoryPaths(): array {
		$paths = [];

		$query = $this->db->query("SELECT `category_id`, GROUP_CONCAT(`path_id` ORDER BY `level` SEPARATOR '_') AS `path` FROM `" . DB_PREFIX . "category_path` GROUP BY `category_id`");

		foreach ($query->rows as $row) {
			$paths[(int)$row['category_id']] = (string)$row['path'];
		}

		return $paths;
	}

	/**
	 * Rows of the given keywords in the store, those of the language first.
	 *
	 * @param array<int, string> $keywords
	 * @param int                $language_id
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getUrlsByKeywords(array $keywords, int $language_id): array {
		if (!$keywords) {
			return [];
		}

		$query = $this->db->query("SELECT `key`, `value`, `keyword`, `language_id` FROM `" . DB_PREFIX . "seo_url` WHERE `keyword` IN ('" . implode("', '", array_map([$this->db, 'escape'], $keywords)) . "') AND `store_id` = '" . (int)$this->config->get('config_store_id') . "' ORDER BY (`language_id` = '" . (int)$language_id . "') DESC");

		return $query->rows;
	}

	/**
	 * Keywords the items of the store had before.
	 *
	 * @param array<int, string> $keywords
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getHistoryByKeywords(array $keywords): array {
		$query = $this->db->query("SELECT `key`, `value`, `keyword`, `language_id` FROM `" . DB_PREFIX . "ocn_seo_url_history` WHERE `keyword` IN ('" . implode("', '", array_map([$this->db, 'escape'], $keywords)) . "') AND `store_id` = '" . (int)$this->config->get('config_store_id') . "'");

		return $query->rows;
	}

	/**
	 * Actions other extensions registered for the address rules of the router, by type
	 * (decode, rewrite), in their order.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function getHooks(): array {
		$hooks = ['decode' => [], 'rewrite' => []];

		$query = $this->db->query("SELECT `trigger`, `action` FROM `" . DB_PREFIX . "event` WHERE `trigger` IN ('catalog/ocn_seo/url/decode', 'catalog/ocn_seo/url/rewrite') AND `status` = '1' ORDER BY `sort_order`, `event_id`");

		foreach ($query->rows as $row) {
			$hooks[basename((string)$row['trigger'])][] = (string)$row['action'];
		}

		return $hooks;
	}

	/**
	 * Full path of a category: 27 gives 20_27.
	 *
	 * @param int $category_id
	 *
	 * @return string
	 */
	public function getCategoryPath(int $category_id): string {
		$query = $this->db->query("SELECT GROUP_CONCAT(`path_id` ORDER BY `level` SEPARATOR '_') AS `path` FROM `" . DB_PREFIX . "category_path` WHERE `category_id` = '" . (int)$category_id . "'");

		return (string)($query->row['path'] ?? '');
	}

	/**
	 * Manufacturer of a product.
	 *
	 * @param int $product_id
	 *
	 * @return int
	 */
	public function getManufacturerId(int $product_id): int {
		$query = $this->db->query("SELECT `manufacturer_id` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'");

		return (int)($query->row['manufacturer_id'] ?? 0);
	}
}
