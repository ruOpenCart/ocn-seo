<?php
namespace Opencart\Catalog\Controller\Extension\OcnSeo\Other;

require_once DIR_EXTENSION . 'ocn_seo/system/library/redirect.php';

use Opencart\Extension\OcnSeo\System\Library\Redirect as Table;

/**
 * Class Redirect
 *
 * Redirect table on the storefront: an address that is not found leads to its new address.
 * Pages that exist are not covered. An address with no redirect goes to the 404 log.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnSeo\Other
 */
class Redirect extends \Opencart\System\Engine\Controller {
	/**
	 * Event before the not found page.
	 *
	 * catalog/controller/error/not_found/before
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function index(string &$route, array &$args): void {
		if (!$this->config->get('other_seo_status') || (!$this->config->get('other_seo_redirect') && !$this->config->get('other_seo_not_found'))) {
			return;
		}

		// Another event (the sitemap, robots.txt) has given the address a page.
		if (!str_starts_with($route, 'error/not_found')) {
			return;
		}

		if (!in_array($this->request->server['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'])) {
			return;
		}

		Table::install($this->db, $this->cache);

		$base = (string)(parse_url((string)$this->config->get('config_url'), PHP_URL_PATH) ?: '/');

		$path = Table::normalize((string)parse_url(html_entity_decode((string)($this->request->server['REQUEST_URI'] ?? '/'), ENT_QUOTES, 'UTF-8'), PHP_URL_PATH), $base);

		$params = $_GET;

		unset($params['_route_']);

		$query = Table::query($params);

		$redirect = $this->config->get('other_seo_redirect') ? $this->find($path, $query) : [];

		if (!$redirect) {
			if ($this->config->get('other_seo_not_found')) {
				$this->log($path);
			}

			return;
		}

		$target = $redirect['target'];

		// The query of the request goes on, unless the rule names its own.
		if ($query !== '' && !str_contains((string)$redirect['from_url'], '?')) {
			$target .= (str_contains($target, '?') ? '&' : '?') . $query;
		}

		if (!preg_match('#^https?://#i', $target)) {
			$target = rtrim((string)$this->config->get('config_url'), '/') . '/' . ltrim($target, '/');
		}

		// Letters other than ASCII and spaces are encoded, the rest of the address stays.
		$target = (string)preg_replace_callback('/[^\x21-\x7E]+/', fn(array $match): string => rawurlencode($match[0]), $target);

		$target_path = Table::normalize($target, $base);

		if (str_starts_with($target, rtrim((string)$this->config->get('config_url'), '/')) && $target_path === $path . ($query !== '' ? '?' . $query : '')) {
			return;
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "ocn_seo_redirect` SET `hits` = `hits` + 1, `date_used` = NOW() WHERE `redirect_id` = '" . (int)$redirect['redirect_id'] . "'");

		$this->response->redirect($target, (int)$redirect['code'] == 302 ? 302 : 301);
	}

	/**
	 * Writes the address to the 404 log: the path without the query (a redirect of the path
	 * takes any query), hits, the last referrer. Old rows go now and then: the log keeps
	 * 90 days and at most 10 000 addresses.
	 *
	 * @param string $path
	 *
	 * @return void
	 */
	private function log(string $path): void {
		$path = mb_substr($path, 0, 1000);
		// The admin token of a link from the admin is not kept.
		$referer = mb_substr((string)preg_replace(['/([?&])user_token=[^&#]*&?/', '/[?&]$/'], ['$1', ''], trim(html_entity_decode((string)($this->request->server['HTTP_REFERER'] ?? ''), ENT_QUOTES, 'UTF-8'))), 0, 1000);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "ocn_seo_not_found` SET `url` = '" . $this->db->escape($path) . "', `url_hash` = '" . sha1(mb_strtolower($path)) . "', `hits` = '1', `referer` = '" . $this->db->escape($referer) . "', `date_added` = NOW(), `date_last` = NOW() ON DUPLICATE KEY UPDATE `hits` = `hits` + 1, `referer` = IF(VALUES(`referer`) != '', VALUES(`referer`), `referer`), `date_last` = NOW()");

		if (mt_rand(1, 100) == 1) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_not_found` WHERE `date_last` < DATE_SUB(NOW(), INTERVAL 90 DAY)");

			$total = (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "ocn_seo_not_found`")->row['total'];

			if ($total > 10000) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_not_found` ORDER BY `date_last` LIMIT " . ($total - 10000));
			}
		}
	}

	/**
	 * The rule of an address: the one with its query, then the one with its path (with or
	 * without the slash at the end), then the longest * rule.
	 *
	 * @param string $path
	 * @param string $query
	 *
	 * @return array<string, mixed> the rule and its target, empty if there is none
	 */
	private function find(string $path, string $query): array {
		$paths = [$path];

		if ($path !== '/') {
			$paths[] = str_ends_with($path, '/') ? rtrim($path, '/') : $path . '/';
		}

		$candidates = $query !== '' ? [$path . '?' . $query] : [];

		$candidates = array_merge($candidates, $paths);

		$query_info = $this->db->query("SELECT * FROM `" . DB_PREFIX . "ocn_seo_redirect` WHERE `status` = '1' AND `from_url` IN ('" . implode("', '", array_map([$this->db, 'escape'], $candidates)) . "') ORDER BY (`from_url` = '" . $this->db->escape($candidates[0]) . "') DESC, `redirect_id` LIMIT 1");

		if ($query_info->num_rows) {
			return $query_info->row + ['target' => (string)$query_info->row['to_url']];
		}

		$found = [];
		$length = 0;

		$query_info = $this->db->query("SELECT * FROM `" . DB_PREFIX . "ocn_seo_redirect` WHERE `status` = '1' AND `from_url` LIKE '%*'");

		foreach ($query_info->rows as $row) {
			$prefix = mb_substr((string)$row['from_url'], 0, -1);

			if (mb_strlen($prefix) > $length && mb_strtolower(mb_substr($path, 0, mb_strlen($prefix))) === mb_strtolower($prefix)) {
				$found = $row;
				$length = mb_strlen($prefix);
			}
		}

		if (!$found) {
			return [];
		}

		$rest = mb_substr($path, $length);

		return $found + ['target' => str_replace('*', $rest, (string)$found['to_url'])];
	}
}
