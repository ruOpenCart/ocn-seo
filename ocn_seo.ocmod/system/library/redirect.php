<?php
namespace Opencart\Extension\OcnSeo\System\Library;
/**
 * Class Redirect
 *
 * Tables of old addresses, made on first use (the OpenCart installer runs only INSERT statements):
 * - oc_ocn_seo_redirect: an old address of the store and where it leads, looked into when a page
 *   is not found;
 * - oc_ocn_seo_not_found: addresses that were not found, with hits and the last referrer;
 * - oc_ocn_seo_url_history: SEO URL keywords an item had before, the router reads them and leads
 *   to the current address.
 *
 * Old addresses are kept relative to the store root, decoded, with the parameters sorted:
 * /catalog/товар.html?id=5&b=1 becomes /catalog/товар.html?b=1&id=5. A * at the end
 * matches every address that starts so; the * of the new address takes the rest.
 *
 * @package Opencart\Extension\OcnSeo\System\Library
 */
final class Redirect {
	/**
	 * @var bool
	 */
	private static bool $ready = false;

	/**
	 * Makes the table if it is not there.
	 *
	 * @param \Opencart\System\Library\DB     $db
	 * @param ?\Opencart\System\Library\Cache $cache remembers that the table exists
	 *
	 * @return void
	 */
	public static function install(\Opencart\System\Library\DB $db, ?\Opencart\System\Library\Cache $cache = null): void {
		if (self::$ready) {
			return;
		}

		if (!$cache || !$cache->get('ocn_seo.redirect.2')) {
			$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_seo_redirect` (
				`redirect_id` int(11) NOT NULL AUTO_INCREMENT,
				`from_url` varchar(1000) NOT NULL,
				`to_url` varchar(1000) NOT NULL,
				`code` smallint(3) NOT NULL DEFAULT '301',
				`status` tinyint(1) NOT NULL DEFAULT '1',
				`hits` int(11) NOT NULL DEFAULT '0',
				`date_used` datetime DEFAULT NULL,
				`date_added` datetime NOT NULL,
				PRIMARY KEY (`redirect_id`),
				KEY `from_url` (`from_url`(191))
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

			$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_seo_not_found` (
				`not_found_id` int(11) NOT NULL AUTO_INCREMENT,
				`url` varchar(1000) NOT NULL,
				`url_hash` char(40) NOT NULL,
				`hits` int(11) NOT NULL DEFAULT '1',
				`referer` varchar(1000) NOT NULL DEFAULT '',
				`date_added` datetime NOT NULL,
				`date_last` datetime NOT NULL,
				PRIMARY KEY (`not_found_id`),
				UNIQUE KEY `url_hash` (`url_hash`),
				KEY `date_last` (`date_last`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

			$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ocn_seo_url_history` (
				`store_id` int(11) NOT NULL,
				`keyword` varchar(255) NOT NULL,
				`language_id` int(11) NOT NULL,
				`key` varchar(64) NOT NULL,
				`value` varchar(255) NOT NULL,
				`date_added` datetime NOT NULL,
				PRIMARY KEY (`store_id`, `language_id`, `keyword`),
				KEY `key_value` (`key`, `value`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

			$cache?->set('ocn_seo.redirect.2', 1);
		}

		self::$ready = true;
	}

	/** A legacy two-column key must never overwrite a different language's history. */
	public static function remember(object $db, int $store, int $language, string $key, string $value, string $keyword): void {
		$table = DB_PREFIX . 'ocn_seo_url_history';
		$key = $db->escape($key);
		$value = $db->escape($value);
		$keyword = $db->escape($keyword);
		$db->query("INSERT INTO `$table` (store_id, language_id, `key`, `value`, keyword, date_added)
			VALUES ($store, $language, '$key', '$value', '$keyword', NOW())
			ON DUPLICATE KEY UPDATE `key` = IF(language_id = $language, '$key', `key`),
			`value` = IF(language_id = $language, '$value', `value`), date_added = IF(language_id = $language, NOW(), date_added)");
	}

	/**
	 * An old address as it is kept: from a full URL or a path, relative to the store root.
	 *
	 * @param string $url
	 * @param string $base path of the store root, / or /shop/
	 *
	 * @return string empty if there is no path
	 */
	public static function normalize(string $url, string $base = '/'): string {
		$url = trim(html_entity_decode($url, ENT_QUOTES, 'UTF-8'));

		if ($url === '') {
			return '';
		}

		// A full URL: only its path and query count, the domain may be of the old site.
		if (preg_match('#^[a-z][a-z0-9+.-]*://[^/?\#]*#i', $url, $match)) {
			$url = substr($url, strlen($match[0]));
		}

		$url = (string)preg_replace('/#.*$/', '', $url);

		$query = '';

		if (str_contains($url, '?')) {
			[$url, $query] = explode('?', $url, 2);
		}

		$path = '/' . ltrim(rawurldecode($url), '/');

		if ($base !== '/' && str_starts_with(mb_strtolower($path), mb_strtolower(rtrim($base, '/') . '/'))) {
			$path = '/' . substr($path, strlen(rtrim($base, '/') . '/'));
		}

		if (str_ends_with($path, '*')) {
			return $path;
		}

		$query = self::query($query);

		return $path . ($query !== '' ? '?' . $query : '');
	}

	/**
	 * Query with the parameters sorted, to compare two of them.
	 *
	 * @param array<string, mixed>|string $query
	 *
	 * @return string
	 */
	public static function query(array|string $query): string {
		if (is_string($query)) {
			parse_str($query, $params);
		} else {
			$params = $query;
		}

		self::sort($params);

		return http_build_query($params);
	}

	/**
	 * Sort
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private static function sort(array &$data): void {
		ksort($data);

		foreach ($data as &$value) {
			if (is_array($value)) {
				self::sort($value);
			}
		}
	}
}
