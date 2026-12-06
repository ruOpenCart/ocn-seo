<?php
namespace Opencart\Catalog\Model\Extension\OcnSeo\Other;

require_once DIR_EXTENSION . 'ocn_seo/system/library/fields.php';
/**
 * Class Sitemap
 *
 * Items of the current store shown on the storefront, for the sitemap.
 *
 * @package Opencart\Catalog\Model\Extension\OcnSeo\Other
 */
class Sitemap extends \Opencart\System\Engine\Model {
	/**
	 * Get Total
	 *
	 * @param string $type home, information, category, product, manufacturer, topic or article
	 *
	 * @return int
	 */
	public function getTotal(string $type): int {
		if ($type == 'home') {
			return 1;
		}

		$sql = $this->getSql($type);

		if ($sql === '') {
			return 0;
		}

		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM (" . $sql . ") `t`" . $this->getNoindexSql($type))->row['total'];
	}

	/**
	 * Items: id, value (the URL parameter), date_modified, image for products.
	 *
	 * @param string $type
	 * @param int    $start
	 * @param int    $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getItems(string $type, int $start, int $limit): array {
		if ($type == 'home') {
			return $start ? [] : [['id' => 0, 'value' => '', 'date_modified' => '']];
		}

		$sql = $this->getSql($type);

		if ($sql === '') {
			return [];
		}

		return $this->db->query("SELECT * FROM (" . $sql . ") `t`" . $this->getNoindexSql($type) . " ORDER BY `id` LIMIT " . (int)$start . "," . (int)$limit)->rows;
	}

	/**
	 * Additional images of products.
	 *
	 * @param array<int, int> $product_ids
	 *
	 * @return array<int, array<int, string>> images by product
	 */
	public function getProductImages(array $product_ids): array {
		$images = [];

		$product_ids = array_filter(array_map('intval', $product_ids));

		if ($product_ids) {
			$query = $this->db->query("SELECT `product_id`, `image` FROM `" . DB_PREFIX . "product_image` WHERE `product_id` IN (" . implode(',', $product_ids) . ") AND `image` != '' ORDER BY `product_id`, `sort_order`");

			foreach ($query->rows as $row) {
				$images[(int)$row['product_id']][] = $row['image'];
			}
		}

		return $images;
	}

	/**
	 * Query of the items of a type in the current store.
	 *
	 * @param string $type
	 *
	 * @return string
	 */
	private function getSql(string $type): string {
		$store_id = (int)$this->config->get('config_store_id');

		switch ($type) {
			case 'information':
				return "SELECT `i`.`information_id` AS `id`, `i`.`information_id` AS `value`, '' AS `date_modified` FROM `" . DB_PREFIX . "information` `i` INNER JOIN `" . DB_PREFIX . "information_to_store` `s` ON (`s`.`information_id` = `i`.`information_id`) WHERE `i`.`status` = '1' AND `s`.`store_id` = '" . $store_id . "'";
			case 'category':
				return "SELECT `c`.`category_id` AS `id`, (SELECT GROUP_CONCAT(`cp`.`path_id` ORDER BY `cp`.`level` SEPARATOR '_') FROM `" . DB_PREFIX . "category_path` `cp` WHERE `cp`.`category_id` = `c`.`category_id`) AS `value`, '' AS `date_modified` FROM `" . DB_PREFIX . "category` `c` INNER JOIN `" . DB_PREFIX . "category_to_store` `s` ON (`s`.`category_id` = `c`.`category_id`) WHERE `c`.`status` = '1' AND `s`.`store_id` = '" . $store_id . "'";
			case 'product':
				return "SELECT `p`.`product_id` AS `id`, `p`.`product_id` AS `value`, `p`.`date_modified`, `p`.`image` FROM `" . DB_PREFIX . "product` `p` INNER JOIN `" . DB_PREFIX . "product_to_store` `s` ON (`s`.`product_id` = `p`.`product_id`) WHERE `p`.`status` = '1' AND `p`.`date_available` <= NOW() AND `s`.`store_id` = '" . $store_id . "'";
			case 'manufacturer':
				return "SELECT `m`.`manufacturer_id` AS `id`, `m`.`manufacturer_id` AS `value`, '' AS `date_modified` FROM `" . DB_PREFIX . "manufacturer` `m` INNER JOIN `" . DB_PREFIX . "manufacturer_to_store` `s` ON (`s`.`manufacturer_id` = `m`.`manufacturer_id`) WHERE `s`.`store_id` = '" . $store_id . "'";
			case 'topic':
				return "SELECT `t`.`topic_id` AS `id`, `t`.`topic_id` AS `value`, '' AS `date_modified` FROM `" . DB_PREFIX . "topic` `t` INNER JOIN `" . DB_PREFIX . "topic_to_store` `s` ON (`s`.`topic_id` = `t`.`topic_id`) WHERE `t`.`status` = '1' AND `s`.`store_id` = '" . $store_id . "'";
			case 'article':
				return "SELECT `a`.`article_id` AS `id`, `a`.`article_id` AS `value`, `a`.`date_modified` FROM `" . DB_PREFIX . "article` `a` INNER JOIN `" . DB_PREFIX . "article_to_store` `s` ON (`s`.`article_id` = `a`.`article_id`) WHERE `a`.`status` = '1' AND `s`.`store_id` = '" . $store_id . "'";
		}

		return '';
	}

	/**
	 * Condition on the items of getSql() that leaves out the ones closed from indexing.
	 *
	 * @param string $type
	 *
	 * @return string
	 */
	private function getNoindexSql(string $type): string {
		if (!$this->config->get('other_seo_fields')) {
			return '';
		}

		// The tables of the fields are made on first use.
		new \Opencart\Extension\OcnSeo\System\Library\Fields($this->db, $this->cache);

		return " WHERE `t`.`id` NOT IN (SELECT `item_id` FROM `" . DB_PREFIX . "ocn_seo_item` WHERE `type` = '" . $this->db->escape($type) . "' AND `noindex` = '1')";
	}
}
