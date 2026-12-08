<?php
namespace Opencart\Catalog\Controller\Extension\OcnSeo\Startup;

require_once DIR_EXTENSION . 'ocn_seo/system/library/fields.php';
require_once DIR_EXTENSION . 'ocn_seo/system/library/redirect.php';

use Opencart\Extension\OcnSeo\System\Library\Fields;

/**
 * Class Router
 *
 * SEO URL router instead of the one of startup/seo_url. Runs from the startup table of
 * OpenCart, after the core has read the address, the language and the session; reads the
 * address once more and builds the links of the storefront:
 * - item addresses without service words: /desktops/mac, /apple-cinema-30, /about-us;
 * - a product by itself, under its main category or under its manufacturer;
 * - the default language without a prefix, the others with theirs: /en-gb/desktops;
 * - .html at the end of products, information pages and articles, / at the end of the rest;
 * - one address for a page: page=1, the category of a product, the topic of an article are
 *   left out; a GET request to another address of the page gets 301 to it;
 * - an SEO URL an item had before (it was changed in the form) still opens it, and the
 *   301 leads to the current one.
 * Keys and routes it does not know (service pages, other extensions) are made into the
 * address as the core does it, from their keywords.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnSeo\Startup
 */
class Router extends \Opencart\System\Engine\Controller {
	/**
	 * Keys of the items, each with the route of its page.
	 */
	private const ITEMS = [
		'product_id'      => 'product/product',
		'article_id'      => 'cms/blog.info',
		'information_id'  => 'information/information',
		'manufacturer_id' => 'product/manufacturer.info',
		'path'            => 'product/category',
		'topic_id'        => 'cms/blog'
	];

	/**
	 * @var array<string, array<string, mixed>> enabled languages by code
	 */
	private array $languages = [];

	/**
	 * @var array<int, array<string, array<string, mixed>>> keywords of routes and other keys by language
	 */
	private array $keywords = [];

	/**
	 * @var array<string, array<string, mixed>> keywords of items by language, key and value
	 */
	private array $items = [];

	/**
	 * @var array<int, string> full paths of categories
	 */
	private array $paths = [];

	/**
	 * @var array<string, string> keywords before a product by language and product
	 */
	private array $prefixes = [];

	/**
	 * @var array<string, string> values read from the address path, as they are
	 */
	private array $decoded = [];

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		if (!$this->config->get('config_seo_url') || !$this->config->get('other_seo_status') || !$this->config->get('other_seo_router')) {
			return;
		}

		$this->load->model('extension/ocn_seo/other/url');
		$this->load->model('localisation/language');

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$this->languages[$language['code']] = $language;
		}

		$this->decode();

		// The links of the core rewrite go away with its URL object.
		$url = new \Opencart\System\Library\Url($this->config->get('config_url'));
		$url->addRewrite($this);

		$this->registry->set('url', $url);

		if ($this->config->get('other_seo_url_redirect')) {
			$this->redirect();
		}
	}

	/**
	 * Reads the address: the parameters from the path, the route of the page.
	 *
	 * @return void
	 */
	private function decode(): void {
		$get = $this->request->clean($_GET);

		$path = trim((string)($_GET['_route_'] ?? ''), '/');

		if ($path !== '') {
			$parts = array_values(array_filter(explode('/', $path), fn(string $part): bool => $part !== ''));

			$suffix = (string)$this->config->get('other_seo_url_suffix');

			if ($suffix !== '' && $parts && str_ends_with($parts[count($parts) - 1], $suffix) && $parts[count($parts) - 1] !== $suffix) {
				$parts[count($parts) - 1] = substr($parts[count($parts) - 1], 0, -strlen($suffix));
			}

			$params = count($parts) <= 20 ? $this->match($parts) : null;

			if ($params === null) {
				$get['route'] = $this->config->get('action_error');
			} else {
				foreach ($params as $key => $value) {
					$this->decoded[$key] = $value;

					$get[$key] = $this->request->clean($value);
				}
			}
		}

		if (!isset($get['route'])) {
			$get['route'] = $this->config->get('action_default');

			foreach (self::ITEMS as $key => $route) {
				if (isset($get[$key])) {
					$get['route'] = $route;

					break;
				}
			}
		}

		$this->request->get = $get;

		// The core took the language from its reading of the address.
		$code = (string)($get['language'] ?? $this->config->get('config_language_catalog'));

		if (isset($this->languages[$code]) && $code != $this->config->get('config_language')) {
			$this->load->controller('startup/language');
		}
	}

	/**
	 * Parameters of the parts of the path: the longest keyword from each place, as a category
	 * keyword holds the path of its parents (desktops/mac). The first part may be a language.
	 *
	 * @param array<int, string> $parts
	 *
	 * @return ?array<string, string> null if a part is no keyword
	 */
	private function match(array $parts): ?array {
		$count = count($parts);

		$candidates = [];

		for ($i = 0; $i < $count; $i++) {
			for ($j = $i; $j < $count; $j++) {
				$candidates[] = implode('/', array_slice($parts, $i, $j - $i + 1));
			}
		}

		$rows = [];

		foreach ($this->model_extension_ocn_seo_other_url->getUrlsByKeywords(array_unique($candidates), (int)$this->config->get('config_language_id')) as $row) {
			$keyword = mb_strtolower((string)$row['keyword']);

			// Rows of the current language come first.
			if (!isset($rows[$keyword])) {
				$rows[$keyword] = $row;
			}
		}

		// Keywords the items had before, where no item has them now.
		$missing = array_values(array_filter(array_unique($candidates), fn(string $candidate): bool => !isset($rows[mb_strtolower($candidate)])));

		if ($missing && $this->config->get('other_seo_url_history')) {
			\Opencart\Extension\OcnSeo\System\Library\Redirect::install($this->db, $this->cache);

			foreach ($this->model_extension_ocn_seo_other_url->getHistoryByKeywords($missing) as $row) {
				$keyword = mb_strtolower((string)$row['keyword']);

				if (!isset($rows[$keyword])) {
					$rows[$keyword] = $row;
				}
			}
		}

		$params = [];
		$position = 0;

		// The keyword of a language that is off gives no language.
		foreach ($rows as $keyword => $row) {
			if ($row['key'] == 'language' && !isset($this->languages[(string)$row['value']])) {
				unset($rows[$keyword]);
			}
		}

		while ($position < $count) {
			$found = false;

			for ($length = $count - $position; $length >= 1; $length--) {
				$keyword = mb_strtolower(implode('/', array_slice($parts, $position, $length)));

				if ($position == 0 && $length == 1 && isset($this->languages[$keyword])) {
					$params['language'] = $keyword;
				} elseif (isset($rows[$keyword])) {
					$params[(string)$rows[$keyword]['key']] = html_entity_decode((string)$rows[$keyword]['value'], ENT_QUOTES, 'UTF-8');
				} else {
					continue;
				}

				$position += $length;
				$found = true;

				break;
			}

			if (!$found) {
				return null;
			}
		}

		return $params;
	}

	/**
	 * 301 to the address of the page if it was opened by another one: index.php?route=…,
	 * an old address, other letter case, a path of another category, page=1. Only GET and HEAD
	 * requests that are not AJAX, only pages that have an SEO URL.
	 *
	 * @return void
	 */
	private function redirect(): void {
		if (!in_array($this->request->server['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'])) {
			return;
		}

		if (strtolower((string)($this->request->server['HTTP_X_REQUESTED_WITH'] ?? '')) == 'xmlhttprequest') {
			return;
		}

		$route = (string)$this->request->get['route'];

		if ($route == $this->config->get('action_error') || str_starts_with($route, 'api/') || str_starts_with($route, 'extension/')) {
			return;
		}

		$query = $_GET;

		unset($query['_route_'], $query['route']);

		$params = $this->decoded + $query;

		unset($params['route']);

		$target = $this->url->link($route, $params, true);

		$target_info = parse_url($target);

		if (!is_array($target_info)) {
			return;
		}

		parse_str($target_info['query'] ?? '', $target_query);

		// The page has no SEO URL: its address stays as it is.
		if (isset($target_query['route'])) {
			return;
		}

		$request_path = rawurldecode((string)parse_url((string)($this->request->server['REQUEST_URI'] ?? '/'), PHP_URL_PATH));

		$this->sort($query);
		$this->sort($target_query);

		if ($request_path !== rawurldecode((string)($target_info['path'] ?? '/')) || $query !== $target_query) {
			$this->response->redirect($target, 301);
		}
	}

	/**
	 * Link rewrite: the URL object calls it for every link.
	 *
	 * @param string $link
	 *
	 * @return string
	 */
	public function rewrite(string $link): string {
		$url_info = parse_url(str_replace('&amp;', '&', $link));

		if (!is_array($url_info) || !isset($url_info['host'])) {
			return $link;
		}

		$query = [];

		parse_str($url_info['query'] ?? '', $query);

		$base = ($url_info['scheme'] ?? 'http') . '://' . $url_info['host'] . (isset($url_info['port']) ? ':' . $url_info['port'] : '') . preg_replace('/index\.php$/', '', $url_info['path'] ?? '/');

		$route = str_replace('|', '.', (string)($query['route'] ?? ''));

		unset($query['route']);

		$code = (string)($query['language'] ?? $this->config->get('config_language'));
		$language_id = (int)($this->languages[$code]['language_id'] ?? $this->config->get('config_language_id'));

		unset($query['language']);

		if (isset($query['page']) && (string)$query['page'] === '1') {
			unset($query['page']);
		}

		$segments = [];

		if (!isset($this->languages[$code])) {
			$query['language'] = $code;
		} elseif ($code != $this->config->get('config_language_catalog') || !$this->config->get('other_seo_url_language')) {
			$segments[] = $this->getKeyword('language', $code, $language_id)['keyword'] ?? $code;
		}

		$leaf = false;
		$done = $route === '' || $route == 'common/home';

		switch ($route) {
			case 'product/product':
				$keyword = $this->getItemKeyword('product_id', (string)($query['product_id'] ?? ''), $language_id);

				if ($keyword !== '') {
					$prefix = $this->getProductPrefix((int)$query['product_id'], $language_id);

					if ($prefix !== '') {
						$segments[] = $prefix;

						if ($this->config->get('other_seo_url_product') == 'manufacturer') {
							unset($query['manufacturer_id']);
						}
					}

					$segments[] = $keyword;

					unset($query['product_id'], $query['path']);

					$leaf = $done = true;
				}
				break;
			case 'product/category':
				$parts = explode('_', (string)($query['path'] ?? ''));

				$keyword = $this->getItemKeyword('path', $this->getCategoryPath((int)end($parts)), $language_id);

				if ($keyword !== '') {
					$segments[] = $keyword;

					unset($query['path']);

					$done = true;
				}
				break;
			case 'product/manufacturer.info':
				$keyword = $this->getItemKeyword('manufacturer_id', (string)($query['manufacturer_id'] ?? ''), $language_id);

				if ($keyword !== '') {
					$segments[] = $keyword;

					unset($query['manufacturer_id']);

					$done = true;
				}
				break;
			case 'information/information':
				$keyword = $this->getItemKeyword('information_id', (string)($query['information_id'] ?? ''), $language_id);

				if ($keyword !== '') {
					$segments[] = $keyword;

					unset($query['information_id']);

					$leaf = $done = true;
				}
				break;
			case 'cms/blog':
				$keyword = isset($query['topic_id']) ? $this->getItemKeyword('topic_id', (string)$query['topic_id'], $language_id) : '';

				if ($keyword !== '') {
					$segments[] = $keyword;

					unset($query['topic_id']);

					$done = true;
				}
				break;
			case 'cms/blog.info':
				$keyword = $this->getItemKeyword('article_id', (string)($query['article_id'] ?? ''), $language_id);

				if ($keyword !== '') {
					$segments[] = $keyword;

					unset($query['article_id'], $query['topic_id']);

					$leaf = $done = true;
				}
				break;
		}

		// Routes and keys the router does not know: by their keywords, ordered as the core does.
		$others = [];

		if (!$done) {
			$keyword = $this->getKeyword('route', $route, $language_id);

			if ($keyword) {
				$others[] = $keyword;

				$done = true;
			}
		}

		if ($done) {
			foreach ($query as $key => $value) {
				if (is_scalar($value) && !isset(self::ITEMS[$key]) && $key != 'language') {
					$keyword = $this->getKeyword((string)$key, (string)$value, $language_id);

					if ($keyword) {
						$others[] = $keyword;

						unset($query[$key]);
					}
				}
			}
		}

		usort($others, fn(array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);

		foreach ($others as $keyword) {
			$segments[] = $keyword['keyword'];
		}

		if (!$done) {
			$query = ['route' => $route] + $query;
		}

		$url = $base . implode('/', $segments);

		if ($segments) {
			$suffix = (string)$this->config->get('other_seo_url_suffix');

			if ($leaf && $suffix !== '') {
				$url .= $suffix;
			} elseif ($this->config->get('other_seo_url_slash')) {
				$url .= '/';
			}
		}

		if ($query) {
			$url .= '?' . str_replace('%2F', '/', http_build_query($query));
		}

		return $url;
	}

	/**
	 * Keyword of a route, a language or a key of another extension.
	 *
	 * @param string $key
	 * @param string $value
	 * @param int    $language_id
	 *
	 * @return ?array<string, mixed> keyword and sort_order
	 */
	private function getKeyword(string $key, string $value, int $language_id): ?array {
		if (!isset($this->keywords[$language_id])) {
			$this->keywords[$language_id] = $this->model_extension_ocn_seo_other_url->getKeywords(array_keys(self::ITEMS), $language_id);
		}

		return $this->keywords[$language_id][$key . '=' . $value] ?? null;
	}

	/**
	 * Keyword of an item.
	 *
	 * @param string $key
	 * @param string $value
	 * @param int    $language_id
	 *
	 * @return string
	 */
	private function getItemKeyword(string $key, string $value, int $language_id): string {
		if ($value === '' || $value === '0') {
			return '';
		}

		$index = $language_id . ':' . $key . '=' . $value;

		if (!isset($this->items[$index])) {
			$this->items[$index] = $this->model_extension_ocn_seo_other_url->getKeyword($key, $value, $language_id);
		}

		return (string)($this->items[$index]['keyword'] ?? '');
	}

	/**
	 * Keyword before a product: of its main category or of its manufacturer, by the setting.
	 *
	 * @param int $product_id
	 * @param int $language_id
	 *
	 * @return string
	 */
	private function getProductPrefix(int $product_id, int $language_id): string {
		$mode = (string)$this->config->get('other_seo_url_product');

		if ($mode != 'category' && $mode != 'manufacturer') {
			return '';
		}

		$index = $language_id . ':' . $product_id;

		if (!isset($this->prefixes[$index])) {
			if ($mode == 'category') {
				$category_id = (new Fields($this->db, $this->cache))->getMainCategoryId($product_id, (int)$this->config->get('config_store_id'));

				$this->prefixes[$index] = $category_id ? $this->getItemKeyword('path', $this->getCategoryPath($category_id), $language_id) : '';
			} else {
				$manufacturer_id = $this->model_extension_ocn_seo_other_url->getManufacturerId($product_id);

				$this->prefixes[$index] = $this->getItemKeyword('manufacturer_id', (string)$manufacturer_id, $language_id);
			}
		}

		return $this->prefixes[$index];
	}

	/**
	 * Full path of a category.
	 *
	 * @param int $category_id
	 *
	 * @return string
	 */
	private function getCategoryPath(int $category_id): string {
		if (!$category_id) {
			return '';
		}

		if (!isset($this->paths[$category_id])) {
			$this->paths[$category_id] = $this->model_extension_ocn_seo_other_url->getCategoryPath($category_id);
		}

		return $this->paths[$category_id];
	}

	/**
	 * Sorts the parameters by key, nested ones too, to compare two queries.
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private function sort(array &$data): void {
		ksort($data);

		foreach ($data as &$value) {
			if (is_array($value)) {
				$this->sort($value);
			} else {
				$value = (string)$value;
			}
		}
	}
}
