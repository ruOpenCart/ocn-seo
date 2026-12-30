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

		$this->missing();
	}

	public function missing(): void {
		if (!$this->config->get('other_seo_status') || $this->config->get('ocn_seo_not_found_page')) {
			return;
		}
		$this->config->set('ocn_seo_not_found_page', true);

		if ((!$this->config->get('other_seo_redirect') && !$this->config->get('other_seo_not_found'))
			|| !in_array($this->request->server['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'])) {
			return;
		}

		Table::install($this->db, $this->cache);

		$root = (string)$this->config->get('config_url');
		$base = (string)(parse_url($root, PHP_URL_PATH) ?: '/');

		$path = Table::normalize((string)parse_url(html_entity_decode((string)($this->request->server['REQUEST_URI'] ?? '/'), ENT_QUOTES, 'UTF-8'), PHP_URL_PATH), $base);

		$params = $_GET;

		unset($params['_route_']);

		$query = Table::query($params);

		$redirect = $this->config->get('other_seo_redirect') ? Table::find($this->db, $path, $query) : [];

		if (!$redirect || Table::trace($this->db, $root, $path, $query, $redirect)['loop']) {
			if ($this->config->get('other_seo_not_found')) {
				// Keep a missing page distinct from the live listing. Never log free-form queries.
				$identity = [];
				if (isset($params['route']) && in_array($params['route'], ['product/product','product/category','product/manufacturer.info','information/information','cms/blog.info'], true)) {
					$identity['route'] = $params['route'];
				}
				foreach (['page','path','product_id','information_id','manufacturer_id','article_id','topic_id'] as $key) {
					if (isset($params[$key]) && is_string($params[$key]) && preg_match('/^[0-9_]{1,80}$/D', $params[$key])) {
						$identity[$key] = $params[$key];
					}
				}
				$this->log($path . ($identity ? '?' . Table::query($identity) : ''));
			}

			return;
		}

		$target = Table::destination($redirect, $query);

		if (!preg_match('#^https?://#i', $target)) {
			$target = rtrim($root, '/') . '/' . ltrim($target, '/');
		}

		// Letters other than ASCII and spaces are encoded, the rest of the address stays.
		$target = (string)preg_replace_callback('/[^\x21-\x7E]+/', fn(array $match): string => rawurlencode($match[0]), $target);

		$this->db->query("UPDATE `" . DB_PREFIX . "ocn_seo_redirect` SET `hits` = `hits` + 1, `date_used` = NOW() WHERE `redirect_id` = '" . (int)$redirect['redirect_id'] . "'");

		$this->response->redirect($target, (int)$redirect['code'] == 302 ? 302 : 301);
	}

	/**
	 * Writes the path with safe page identifiers, hits and the last referring origin. The log keeps
	 * 90 days and at most 10 000 addresses.
	 *
	 * @param string $path
	 *
	 * @return void
	 */
	private function log(string $path): void {
		$path = mb_substr($path, 0, 1000);
		$referer = mb_substr(Table::refererOrigin((string)($this->request->server['HTTP_REFERER'] ?? '')), 0, 1000);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "ocn_seo_not_found` SET `url` = '" . $this->db->escape($path) . "', `url_hash` = '" . sha1(mb_strtolower($path)) . "', `hits` = '1', `referer` = '" . $this->db->escape($referer) . "', `date_added` = NOW(), `date_last` = NOW() ON DUPLICATE KEY UPDATE `hits` = `hits` + 1, `referer` = IF(VALUES(`referer`) != '', VALUES(`referer`), `referer`), `date_last` = NOW()");

		if (mt_rand(1, 100) == 1) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_not_found` WHERE `date_last` < DATE_SUB(NOW(), INTERVAL 90 DAY)");

			$total = (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "ocn_seo_not_found`")->row['total'];

			if ($total > 10000) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_not_found` ORDER BY `date_last` LIMIT " . ($total - 10000));
			}
		}
	}
}
