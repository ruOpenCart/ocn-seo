<?php
namespace Opencart\Extension\OcnSeo\System\Library;
/**
 * Class Redirect
 *
 * Tables of old addresses, made on first use (the OpenCart installer runs only INSERT statements):
 * - oc_ocn_seo_redirect: an old address of the store and where it leads, looked into when a page
 *   is not found;
 * - oc_ocn_seo_not_found: addresses that were not found, with hits and the last referring origin;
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
	public static function destination(array $rule, string $query): string {
		$target = $rule['target'];
		if ($query !== '' && !str_contains($rule['from_url'], '?')) {
			[$url, $fragment] = array_pad(explode('#', $target, 2), 2, null);
			$target = $url . (str_contains($url, '?') ? '&' : '?') . $query . ($fragment === null ? '' : '#' . $fragment);
		}
		return $target;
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
	public static function find(object $db, string $path, string $query): array {
		$paths = [$path];

		if ($path !== '/') {
			$paths[] = str_ends_with($path, '/') ? rtrim($path, '/') : $path . '/';
		}

		$candidates = $query !== '' ? [$path . '?' . $query] : [];

		$candidates = array_merge($candidates, $paths);

		$query_info = $db->query("SELECT * FROM `" . DB_PREFIX . "ocn_seo_redirect` WHERE `status` = '1' AND `from_url` IN ('" . implode("', '", array_map([$db, 'escape'], $candidates)) . "') ORDER BY (`from_url` = '" . $db->escape($candidates[0]) . "') DESC, `redirect_id` LIMIT 1");

		if ($query_info->num_rows) {
			return $query_info->row + ['target' => (string)$query_info->row['to_url']];
		}

		$found = [];
		$length = 0;

		$query_info = $db->query("SELECT * FROM `" . DB_PREFIX . "ocn_seo_redirect` WHERE `status` = '1' AND `from_url` LIKE '%*'");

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
	/** Simulate a local chain without making HTTP requests or updating counters. */
	public static function trace(object $db, string $root, string $path, string $query, array $rule): array {
		$visited = [];
		$steps = [];
		for ($step = 0; $rule && $step < 12; $step++) {
			$key = mb_strtolower($path) . '?' . $query;
			if (isset($visited[$key])) {
				return ['steps' => $steps, 'loop' => true, 'limit' => false];
			}
			$visited[$key] = true;
			$target = self::destination($rule, $query);
			$steps[] = ['from' => $path . ($query !== '' ? '?' . $query : ''), 'to' => $target, 'code' => (int)$rule['code'] === 302 ? 302 : 301];

			$local = self::localAddress(preg_match('#^https?://#i', $target) ? $target : '/' . ltrim($target, '/'), $root);
			if ($local === '') {
				$rule = [];
				break;
			}
			[$path, $query] = array_pad(explode('?', $local, 2), 2, '');
			$rule = self::find($db, $path, $query);
		}
		// Keep the runtime stop condition separate from a confirmed cycle in the UI.
		return ['steps' => $steps, 'loop' => (bool)$rule, 'limit' => (bool)$rule];
	}

	/** Local store address. Relative paths follow the redirect table's store-root convention. */
	public static function localAddress(string $url, string $root): string {
		if (str_starts_with($url, '/')) {
			return str_starts_with($url, '//') ? '' : self::normalize($url);
		}

		$origin = self::refererOrigin($root);
		if ($origin === '' || self::refererOrigin($url) !== $origin) {
			return '';
		}

		$base = rtrim((string)parse_url($root, PHP_URL_PATH), '/');
		$path = (string)parse_url($url, PHP_URL_PATH);
		if ($base !== '' && $path !== $base && !str_starts_with($path, $base . '/')) {
			return '';
		}

		$query = parse_url($url, PHP_URL_QUERY);
		return self::normalize('/' . ltrim(substr($path, strlen($base)), '/') . ($query === null ? '' : '?' . $query));
	}

	/** Keep only the HTTP(S) origin. Referrer paths and queries can carry personal data. */
	public static function refererOrigin(string $url): string {
		$parts = parse_url($url);
		$scheme = strtolower($parts['scheme'] ?? '');
		$host = strtolower($parts['host'] ?? '');
		if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])
			|| preg_match('~[\s\x00-\x1F<>"/\\\\]~', $host)) {
			return '';
		}
		$port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
		return $scheme . '://' . $host . ($port === ($scheme === 'https' ? 443 : 80) ? '' : ':' . $port);
	}
}
