<?php
namespace Opencart\Admin\Controller\Extension\OcnSeo\Event;

require_once DIR_EXTENSION . 'ocn_seo/system/library/redirect.php';

use Opencart\Extension\OcnSeo\System\Library\Redirect as Table;

/**
 * Class History
 *
 * SEO URL history: when the form of a product, category, manufacturer, information page, blog
 * article or topic changes its keyword, the old one is kept in oc_ocn_seo_url_history. The
 * router of the storefront opens the item by it and leads to the current address with 301.
 * A category takes its subcategories along: OpenCart rewrites their keywords too.
 *
 * @package Opencart\Admin\Controller\Extension\OcnSeo\Event
 */
class History extends \Opencart\System\Engine\Controller {
	/**
	 * @var array<string, string> keywords before the save by store:language:key:item
	 */
	private static array $before = [];

	/**
	 * Event before a save: the keywords of the item as they are.
	 *
	 * admin/controller/*.save/before
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function before(string &$route, array &$args): void {
		self::$before = [];

		$item = $this->getItem($route);

		if ($item) {
			self::$before = $this->getKeywords($item['key'], $item['value']);
		}
	}

	/**
	 * Event after a save: a keyword that changed is kept.
	 *
	 * admin/controller/*.save/after
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function after(string &$route, array &$args, &$output): void {
		if (!self::$before) {
			return;
		}

		$item = $this->getItem($route);

		$json = json_decode((string)$this->response->getOutput(), true);

		if (!$item || !is_array($json) || empty($json['success'])) {
			return;
		}

		$after = $this->getKeywords($item['key'], $item['value']);

		// A keyword in use again is no longer an old one.
		foreach ($after as $row) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_url_history` WHERE `store_id` = '" . (int)$row['store_id'] . "' AND `keyword` = '" . $this->db->escape((string)$row['keyword']) . "'");
		}

		foreach (self::$before as $index => $row) {
			$keyword = $after[$index]['keyword'] ?? '';

			if ($keyword !== $row['keyword']) {
				$this->db->query("REPLACE INTO `" . DB_PREFIX . "ocn_seo_url_history` SET `store_id` = '" . (int)$row['store_id'] . "', `keyword` = '" . $this->db->escape((string)$row['keyword']) . "', `language_id` = '" . (int)$row['language_id'] . "', `key` = '" . $this->db->escape((string)$row['key']) . "', `value` = '" . $this->db->escape((string)$row['value']) . "', `date_added` = NOW()");
			}
		}

		self::$before = [];
	}

	/**
	 * Event after a delete: the old keywords of the deleted items go, their addresses are
	 * not found from now on.
	 *
	 * admin/controller/*.delete/after
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function delete(string &$route, array &$args, &$output): void {
		$entity = $this->getEntity((string)preg_replace('/\.delete$/', '', $route));

		$json = json_decode((string)$this->response->getOutput(), true);

		if (!$entity || !is_array($json) || empty($json['success'])) {
			return;
		}

		Table::install($this->db, $this->cache);

		foreach ((array)($this->request->post['selected'] ?? []) as $item_id) {
			if ($entity['key'] == 'path') {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_url_history` WHERE `key` = 'path' AND (`value` = '" . (int)$item_id . "' OR `value` LIKE '%\_" . (int)$item_id . "')");
			} else {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_url_history` WHERE `key` = '" . $this->db->escape($entity['key']) . "' AND `value` = '" . (int)$item_id . "'");
			}
		}
	}

	/**
	 * The item a save is for: key and value of its keywords. A new item has no keywords yet.
	 *
	 * @param string $route
	 *
	 * @return array<string, string>
	 */
	private function getItem(string $route): array {
		if (!$this->config->get('other_seo_status') || !$this->config->get('other_seo_url_history')) {
			return [];
		}

		$entity = $this->getEntity((string)preg_replace('/\.save$/', '', $route));

		if (!$entity) {
			return [];
		}

		$item_id = (int)($this->request->post[$entity['table'] . '_id'] ?? 0);

		if (!$item_id) {
			return [];
		}

		Table::install($this->db, $this->cache);

		if ($entity['key'] == 'path') {
			$query = $this->db->query("SELECT GROUP_CONCAT(`path_id` ORDER BY `level` SEPARATOR '_') AS `path` FROM `" . DB_PREFIX . "category_path` WHERE `category_id` = '" . $item_id . "'");

			return ['key' => 'path', 'value' => (string)($query->row['path'] ?? $item_id), 'id' => (string)$item_id];
		}

		return ['key' => $entity['key'], 'value' => (string)$item_id, 'id' => (string)$item_id];
	}

	/**
	 * Keywords of an item by store, language and item; of a category with its subcategories,
	 * by the category id, as a moved category changes its path.
	 *
	 * @param string $key
	 * @param string $value
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function getKeywords(string $key, string $value): array {
		$keywords = [];

		if ($key == 'path') {
			// The category itself by its id in any path, its subcategories by the path.
			$parts = explode('_', $value);

			$sql = "`key` = 'path' AND (`value` = '" . $this->db->escape($value) . "' OR `value` LIKE '" . $this->db->escape(str_replace('_', '\_', $value)) . "\_%' OR `value` = '" . (int)end($parts) . "' OR `value` LIKE '%\_" . (int)end($parts) . "' OR `value` LIKE '%\_" . (int)end($parts) . "\_%' OR `value` LIKE '" . (int)end($parts) . "\_%')";
		} else {
			$sql = "`key` = '" . $this->db->escape($key) . "' AND `value` = '" . $this->db->escape($value) . "'";
		}

		$query = $this->db->query("SELECT `store_id`, `language_id`, `key`, `value`, `keyword` FROM `" . DB_PREFIX . "seo_url` WHERE " . $sql);

		foreach ($query->rows as $row) {
			$parts = explode('_', (string)$row['value']);

			$keywords[$row['store_id'] . ':' . $row['language_id'] . ':' . $row['key'] . ':' . end($parts)] = $row;
		}

		return $keywords;
	}

	/**
	 * Entity of a form route: catalog/product gives its key and table.
	 *
	 * @param string $route
	 *
	 * @return array<string, string>
	 */
	private function getEntity(string $route): array {
		$_ = [];

		require(DIR_EXTENSION . 'ocn_seo/system/config/seo.php');

		foreach ($_['ocn_seo_entities'] as $entity) {
			if ($entity['route'] == $route) {
				return $entity;
			}
		}

		return [];
	}
}
