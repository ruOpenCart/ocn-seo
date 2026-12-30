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
	 * @var array<string, array<string, mixed>> keywords before the save by store:language:key:item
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
			self::$before = $this->snapshot($item);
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

		$after = $this->snapshot($item);
		if (isset($item['seo_url_id']) && !$after) {
			return;
		}

		// A keyword in use again is no longer an old one.
		foreach ($after as $row) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_url_history` WHERE `store_id` = '" . (int)$row['store_id'] . "' AND language_id = " . (int)$row['language_id'] . " AND `keyword` = '" . $this->db->escape((string)$row['keyword']) . "'");
		}

		// Only explicitly armed category saves defer automatic history, and only in their own scope.
		$deferred = [];
		if (($item['key'] ?? '') === 'path' && $this->user->hasPermission('modify', 'extension/ocn_seo/other/seo')
			&& $this->user->hasPermission('modify', 'catalog/category')) {
			foreach ($this->session->data['ocn_seo_maps'] ?? [] as $scope=>$group) {
				if ($group['state'] !== 'waiting' || $group['category'] !== (int)$item['id']) continue;
				$rows = [];
				foreach (self::$before as $slot=>$old) {
					if ($scope !== $old['store_id'] . ':' . $old['language_id'] || !isset($after[$slot]) || $old['keyword'] === $after[$slot]['keyword']) continue;
					$parts = explode('_', $after[$slot]['value']);
					$rows[$slot] = ['id'=>(int)end($parts), 'from'=>$old['keyword'], 'to'=>$after[$slot]['keyword'], 'path'=>$after[$slot]['value']];
				}
				$current = &$this->session->data['ocn_seo_maps'][$scope];
				$current['state'] = !$rows ? 'unchanged' : (count($rows) > 200 ? 'large' : 'preview');
				if ($current['state'] === 'preview') {
					$current['rows'] = array_values($rows);
					$deferred += $rows;
				}
				unset($current);
			}
		}

		foreach (self::$before as $index => $row) {
			if (isset($deferred[$index])) continue;
			$keyword = $after[$index]['keyword'] ?? '';

			if ($keyword !== $row['keyword'] && (!isset($item['seo_url_id']) || isset($after[$index]))) {
				Table::remember($this->db, (int)$row['store_id'], (int)$row['language_id'], $row['key'], $row['value'], $row['keyword']);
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

		if ($route === 'design/seo_url.save') {
			$id = (int)($this->request->post['seo_url_id'] ?? 0);
			if (!$id || !$this->user->hasPermission('modify', 'design/seo_url')) {
				return [];
			}

			Table::install($this->db, $this->cache);
			return ['seo_url_id' => $id];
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

	/** Capture an entity's keywords or the single row edited by Design → SEO URL. */
	private function snapshot(array $item): array {
		if (!isset($item['seo_url_id'])) {
			return $this->getKeywords($item['key'], $item['value']);
		}

		$this->load->model('design/seo_url');
		$row = $this->model_design_seo_url->getSeoUrl($item['seo_url_id']);
		if (!$row || !in_array($row['key'], ['path', 'product_id', 'manufacturer_id', 'information_id', 'article_id', 'topic_id'], true)) {
			return [];
		}

		// A changed owner, store or language is a reassignment, not a URL rename.
		$slot = implode(':', [$row['store_id'], $row['language_id'], $row['key'], $row['value']]);
		return [$slot => $row];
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
