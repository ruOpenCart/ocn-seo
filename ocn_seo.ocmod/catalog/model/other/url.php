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
