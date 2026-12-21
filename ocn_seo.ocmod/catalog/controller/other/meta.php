<?php
namespace Opencart\Catalog\Controller\Extension\OcnSeo\Other;

require_once DIR_EXTENSION . 'ocn_seo/system/library/fields.php';

use Opencart\Extension\OcnSeo\System\Library\Fields;
/**
 * Class Meta
 *
 * Tags in the page head: canonical, the page number in the title and description of a listing,
 * noindex with X-Robots-Tag, Open Graph and Twitter Card.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnSeo\Other
 */
class Meta extends \Opencart\System\Engine\Controller {
	private const LISTINGS = ['product/category', 'product/manufacturer.info', 'product/special', 'product/search', 'cms/blog'];

	/** Observe the main listing's count, without querying products a second time. */
	public function pagination(string &$route, array &$args): void {
		$setting = $args[0] ?? [];
		$page = (int)($this->request->get['page'] ?? 1);
		$listing = $this->getRoute();
		if ($page < 2 || !in_array($listing, self::LISTINGS, true)
			|| !isset($setting['total'], $setting['limit'], $setting['page'], $setting['url'])
			|| (int)$setting['page'] !== $page || (int)$setting['limit'] < 1 || !is_numeric($setting['total'])) {
			return;
		}

		$url = str_replace('&amp;', '&', $setting['url']);
		$path = parse_url($url, PHP_URL_PATH);
		$current = parse_url($this->request->server['REQUEST_URI'] ?? '', PHP_URL_PATH);
		parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
		if (!$path || !$current || rawurldecode($path) !== rawurldecode($current)
			|| ($query['page'] ?? '') !== '{page}' || ($query['route'] ?? $listing) !== $listing) {
			return;
		}
		foreach (['path', 'manufacturer_id', 'topic_id', 'search', 'tag'] as $key) {
			if (isset($query[$key]) && $query[$key] !== ($this->request->get[$key] ?? '')) {
				return;
			}
		}
		if ($page > ceil((int)$setting['total'] / (int)$setting['limit'])) {
			$this->config->set('ocn_seo_missing_page', true);
		}
	}

	/**
	 * Event before the header view: title, description, canonical and the X-Robots-Tag header.
	 *
	 * catalog/view/common/header/before
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $code
	 * @param string               $output
	 *
	 * @return void
	 */
	public function before(string &$route, array &$data, string &$code, string &$output): void {
		if (!$this->config->get('other_seo_status')) {
			return;
		}

		$this->load->language('extension/ocn_seo/other/seo', 'ocn_seo');

		$page_route = $this->getRoute();
		$listing = in_array($page_route, self::LISTINGS, true);
		$page = $listing ? max(1, (int)($this->request->get['page'] ?? 1)) : 1;
		if ($page > 1 && $this->config->get('ocn_seo_missing_page') && !$this->config->get('ocn_seo_not_found_page')) {
			$this->load->controller('extension/ocn_seo/other/redirect.missing');
			$this->config->set('ocn_seo_not_found_page', true);
			$this->response->addHeader(($this->request->server['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' 404 Not Found');
		}

		if ($this->config->get('ocn_seo_not_found_page')) {
			$data['links'] = array_filter((array)($data['links'] ?? []), fn(array $link): bool => !in_array($link['rel'] ?? '', ['canonical', 'prev', 'next'], true));
			$data['ocn_seo_noindex'] = true;
			$this->response->addHeader('X-Robots-Tag: noindex, follow');
			return;
		}

		if ($page_route === 'common/home' && trim((string)($data['title'] ?? '')) === '') {
			$data['title'] = (string)$this->config->get('config_name');
		}

		// SEO fields of the item the page shows: its noindex, the meta tags of a manufacturer.
		$item_noindex = false;

		if ($this->config->get('other_seo_fields')) {
			[$type, $item_id] = Fields::getPage($page_route, $this->request->get);

			if ($type && $item_id) {
				$fields = new Fields($this->db, $this->cache);

				$item_noindex = (bool)$fields->getItem($type, $item_id)['noindex'];

				if ($type == 'manufacturer') {
					$description = $fields->getDescription($type, $item_id, (int)$this->config->get('config_language_id'));

					foreach (['meta_title' => 'title', 'meta_description' => 'description', 'meta_keyword' => 'keywords'] as $key => $field) {
						if ($description[$key] !== '') {
							$data[$field] = $description[$key];
						}
					}
				}
			}
		}

		// Second and further pages of a listing differ from the first one in title and description.
		if ($this->config->get('other_seo_pagination') && $page > 1) {
			$format = $this->language->get('ocn_seo_text_page');

			$suffix = sprintf($format != 'ocn_seo_text_page' ? $format : ' — %s', $page);

			if (isset($data['title']) && !str_contains((string)$data['title'], $suffix)) {
				$data['title'] .= $suffix;
			}

			if (!empty($data['description']) && !str_contains((string)$data['description'], $suffix)) {
				$data['description'] .= $suffix;
			}
		}

		if ($this->config->get('other_seo_canonical')) {
			// Filtered or reordered page N need not even exist in the default listing.
			$variant = $listing && (bool)preg_grep('/^(?:sort$|order$|limit$|filter|ocf_)/', array_keys($this->request->get));
			$links = $this->getLinks($page_route, $variant ? 1 : $page);

			if ($variant && $links) {
				unset($links['prev'], $links['next']);
				$data['links'] = array_filter((array)($data['links'] ?? []), fn(array $link): bool => !in_array($link['rel'] ?? '', ['prev', 'next'], true));
			}

			if ($links) {
				$data['links'] = array_filter((array)($data['links'] ?? []), fn(array $link): bool => !isset($links[$link['rel'] ?? '']));

				// Links of the document come with &amp;, the header prints them as they are.
				foreach ($links as $rel => $href) {
					$href = str_replace('&', '&amp;', $href);

					$data['links'][$href] = ['href' => $href, 'rel' => $rel];
				}
			}
		}

		$data['ocn_seo_canonical'] = '';

		foreach ((array)($data['links'] ?? []) as $link) {
			if (($link['rel'] ?? '') == 'canonical') {
				$data['ocn_seo_canonical'] = (string)$link['href'];
			}
		}

		$data['ocn_seo_noindex'] = $item_noindex || ($this->config->get('other_seo_noindex') && $this->isNoindex($page_route));

		if ($data['ocn_seo_noindex']) {
			$this->response->addHeader('X-Robots-Tag: noindex, follow');
		}
	}

	/**
	 * Event after the header view: meta robots, Open Graph and Twitter Card after the base tag.
	 *
	 * catalog/view/common/header/after
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $output
	 *
	 * @return void
	 */
	public function after(string &$route, array &$data, string &$output): void {
		if (!$this->config->get('other_seo_status')) {
			return;
		}

		$tags = [];

		if (!empty($data['ocn_seo_noindex'])) {
			$tags[] = '<meta name="robots" content="noindex, follow"/>';
		} elseif ($this->config->get('other_seo_canonical') && !empty($data['ocn_seo_canonical'])
			&& !$this->config->get('ocn_seo_not_found_page') && !preg_match('/<link\b[^>]*\bhreflang\s*=/i', $output)) {
			foreach ($this->alternates((string)$data['ocn_seo_canonical']) as $language => $url) {
				$tags[] = '<link rel="alternate" hreflang="' . $this->escape($language) . '" href="' . $this->escape($url) . '"/>';
			}
		}

		if ($this->config->get('other_seo_og') && !$this->config->get('ocn_seo_not_found_page')) {
			$tags = array_merge($tags, $this->getOpenGraph($data));
		}

		if (!$tags) {
			return;
		}

		$html = "\n  " . implode("\n  ", $tags);

		if (preg_match('/<base [^>]*>/i', $output, $match, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $html, $match[0][1] + strlen($match[0][0]), 0);
		} elseif (stripos($output, '</head>') !== false) {
			$output = substr_replace($output, $html . "\n", (int)stripos($output, '</head>'), 0);
		}
	}

	/** A reciprocal set of translated, canonical pages. No guessed pagination in other languages. */
	private function alternates(string $canonical): array {
		$get = $this->request->get;
		$route = $this->getRoute();
		[$type, $id] = Fields::getPage($route, $get);

		// The stock SEO rewriter looks up every slug using the current language only.
		if (($this->config->get('config_seo_url') && !$this->config->get('other_seo_router'))
			|| ($route !== 'common/home' && (!$type || !$id))
			|| preg_grep('/^(?:page$|sort$|order$|limit$|filter|ocf_)/', array_keys($get))) {
			return [];
		}

		$canonical = str_replace('&amp;', '&', $canonical);
		$uri = (string)parse_url($canonical, PHP_URL_PATH);
		$query = parse_url($canonical, PHP_URL_QUERY);
		if ($uri . ($query !== null ? '?' . $query : '') !== ($this->request->server['REQUEST_URI'] ?? '')) {
			return [];
		}

		$this->load->model('localisation/language');
		$languages = $this->model_localisation_language->getLanguages();
		if (count($languages) < 2) {
			return [];
		}

		$this->load->model('extension/ocn_seo/other/alternates');
		$translated = $this->model_extension_ocn_seo_other_alternates->getLanguageIds($type, $id);
		$args = $type === 'category' ? '&path=' . $this->getCategoryPath((string)$id) : ($type ? '&' . $type . '_id=' . $id : '');
		$urls = [];
		foreach ($languages as $language) {
			$code = $language['code'];
			if (!in_array((int)$language['language_id'], $translated, true) || !preg_match('/^[a-z]{2,3}(?:-[a-z]{2})?$/iD', $code)) {
				continue;
			}
			$url = $route === 'common/home' ? $this->getHomeUrl($code) : $this->link($route, 'language=' . $code . $args);
			if (in_array($url, $urls, true)) {
				return [];
			}
			$urls[$code] = $url;
		}

		if (count($urls) < 2 || ($urls[$this->config->get('config_language')] ?? '') !== $canonical) {
			return [];
		}
		$default = $this->config->get('config_language_catalog');
		if (isset($urls[$default])) {
			$urls['x-default'] = $urls[$default];
		}
		return $urls;
	}

	/**
	 * Canonical (and for a blog topic prev and next) of the pages OpenCart misses or gets wrong:
	 * the home page, information pages and articles have none, a category may be opened by a
	 * part of its path, a blog topic loses its topic_id.
	 *
	 * @param string $route
	 * @param int    $page
	 *
	 * @return array<string, string> href by rel
	 */
	private function getLinks(string $route, int $page): array {
		$language = 'language=' . $this->config->get('config_language');
		$paged = $page > 1 ? '&page=' . $page : '';

		switch ($route) {
			case 'common/home':
				return ['canonical' => $this->getHomeUrl()];
			case 'information/information':
				$information_id = (int)($this->request->get['information_id'] ?? 0);

				return $information_id ? ['canonical' => $this->link('information/information', $language . '&information_id=' . $information_id)] : [];
			case 'cms/blog.info':
				$article_id = (int)($this->request->get['article_id'] ?? 0);

				return $article_id ? ['canonical' => $this->link('cms/blog.info', $language . '&article_id=' . $article_id)] : [];
			case 'product/category':
				$path = $this->getCategoryPath((string)($this->request->get['path'] ?? ''));

				return $path ? ['canonical' => $this->link('product/category', $language . '&path=' . $path . $paged)] : [];
			case 'product/manufacturer.info':
				$id = (int)($this->request->get['manufacturer_id'] ?? 0);

				return $id ? ['canonical' => $this->link($route, $language . '&manufacturer_id=' . $id . $paged)] : [];
			case 'product/special':
				return ['canonical' => $this->link($route, $language . $paged)];
			case 'cms/blog':
				$topic_id = (int)($this->request->get['topic_id'] ?? 0);

				if (!$topic_id) {
					return ['canonical' => $this->link($route, $language . $paged)];
				}

				$links = ['canonical' => $this->link('cms/blog', $language . '&topic_id=' . $topic_id . $paged)];

				// OpenCart gives prev and next without the topic: keep them, with the topic.
				foreach ($this->document->getLinks() as $link) {
					if (in_array($link['rel'], ['prev', 'next'])) {
						parse_str((string)parse_url(str_replace('&amp;', '&', $link['href']), PHP_URL_QUERY), $query);

						$number = (int)($query['page'] ?? ($link['rel'] == 'prev' ? $page - 1 : $page + 1));

						$links[$link['rel']] = $this->link('cms/blog', $language . '&topic_id=' . $topic_id . ($number > 1 ? '&page=' . $number : ''));
					}
				}

				return $links;
		}

		return [];
	}

	/**
	 * Full path of the category of the last id in the path: 27 and 20_27 both give 20_27.
	 *
	 * @param string $path
	 *
	 * @return string
	 */
	private function getCategoryPath(string $path): string {
		$parts = explode('_', $path);
		$category_id = (int)end($parts);

		if (!$category_id) {
			return '';
		}

		$query = $this->db->query("SELECT GROUP_CONCAT(`path_id` ORDER BY `level` SEPARATOR '_') AS `path` FROM `" . DB_PREFIX . "category_path` WHERE `category_id` = '" . $category_id . "'");

		return (string)($query->row['path'] ?? '');
	}

	/**
	 * Home page: the store root for the default language, the language address for the others.
	 *
	 * @return string
	 */
	private function getHomeUrl(?string $code = null): string {
		$code ??= (string)$this->config->get('config_language');

		if ($code == $this->config->get('config_language_catalog') &&
			(!$this->config->get('config_seo_url') || !$this->config->get('other_seo_router') || $this->config->get('other_seo_url_language'))) {
			return (string)$this->config->get('config_url');
		}

		$url = (string)preg_replace('/([?&])route=common\/home(&|$)/', '$1', $this->link('common/home', 'language=' . $code));

		return rtrim(str_replace('?&', '?', $url), '?&');
	}

	/**
	 * Does the page close itself from indexing: by its route or by a parameter in the address.
	 *
	 * @param string $route
	 *
	 * @return bool
	 */
	private function isNoindex(string $route): bool {
		foreach ($this->getList('other_seo_noindex_routes') as $pattern) {
			if ($this->match($pattern, $route)) {
				return true;
			}
		}

		$params = array_diff(array_keys($this->request->get), ['route', '_route_', 'language']);

		foreach ($this->getList('other_seo_noindex_params') as $pattern) {
			foreach ($params as $param) {
				// Existing stores use filter* for all filter parameters, including OCN Filters.
				if ($this->match($pattern, (string)$param) || ($pattern === 'filter*' && str_starts_with((string)$param, 'ocf_'))) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Open Graph and Twitter Card tags.
	 *
	 * @param array<string, mixed> $data header data
	 *
	 * @return array<int, string>
	 */
	private function getOpenGraph(array $data): array {
		$route = $this->getRoute();

		$type = 'website';
		$image = '';

		switch ($route) {
			case 'product/product':
				$this->load->model('catalog/product');

				$info = $this->model_catalog_product->getProduct((int)($this->request->get['product_id'] ?? 0));

				$type = 'product';
				$image = (string)($info['image'] ?? '');
				break;
			case 'product/category':
				$this->load->model('catalog/category');

				$parts = explode('_', (string)($this->request->get['path'] ?? ''));
				$info = $this->model_catalog_category->getCategory((int)end($parts));

				$image = (string)($info['image'] ?? '');
				break;
			case 'product/manufacturer.info':
				$this->load->model('catalog/manufacturer');

				$info = $this->model_catalog_manufacturer->getManufacturer((int)($this->request->get['manufacturer_id'] ?? 0));

				$image = (string)($info['image'] ?? '');
				break;
			case 'cms/blog.info':
				$this->load->model('cms/article');

				$info = $this->model_cms_article->getArticle((int)($this->request->get['article_id'] ?? 0));

				$type = 'article';
				$image = (string)($info['image'] ?? '');
				break;
		}

		if ($image === '' || !is_file(DIR_IMAGE . $image)) {
			$image = is_file(DIR_IMAGE . $this->config->get('config_logo')) ? (string)$this->config->get('config_logo') : '';
		}

		$image_url = $image !== '' ? $this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', $image))) : '';

		$title = $this->text((string)($data['title'] ?? ''));
		$description = $this->text((string)($data['description'] ?? ''));

		$tags = [];

		$tags[] = $this->property('og:type', $type);
		$tags[] = $this->property('og:site_name', $this->text((string)$this->config->get('config_name')));
		$tags[] = $this->property('og:title', $title);

		if ($description !== '') {
			$tags[] = $this->property('og:description', $description);
		}

		if (!empty($data['ocn_seo_canonical'])) {
			$tags[] = $this->property('og:url', str_replace('&amp;', '&', (string)$data['ocn_seo_canonical']));
		}

		if ($image_url) {
			$tags[] = $this->property('og:image', $image_url);
		}

		$locale = $this->getLocale();

		if ($locale) {
			$tags[] = $this->property('og:locale', $locale);
		}

		$tags[] = '<meta name="twitter:card" content="' . ($image_url && $type != 'website' ? 'summary_large_image' : 'summary') . '"/>';
		$tags[] = '<meta name="twitter:title" content="' . $this->escape($title) . '"/>';

		if ($description !== '') {
			$tags[] = '<meta name="twitter:description" content="' . $this->escape($description) . '"/>';
		}

		if ($image_url) {
			$tags[] = '<meta name="twitter:image" content="' . $this->escape($image_url) . '"/>';
		}

		return $tags;
	}

	/**
	 * og:locale from the locale of the language: ru_RU.
	 *
	 * @return string
	 */
	private function getLocale(): string {
		$this->load->model('localisation/language');

		$language_info = $this->model_localisation_language->getLanguage((int)$this->config->get('config_language_id'));

		// The locale is ru-ru,ru in OpenCart data, ru_RU.UTF-8 on some stores; the code is ru-ru.
		$candidates = array_merge(explode(',', (string)($language_info['locale'] ?? '')), [(string)$this->config->get('config_language')]);

		foreach ($candidates as $locale) {
			if (preg_match('/^([a-z]{2})[-_]([a-z]{2})\b/i', trim($locale), $match)) {
				return strtolower($match[1]) . '_' . strtoupper($match[2]);
			}
		}

		return '';
	}

	/**
	 * Current route, common/home when the address has none.
	 *
	 * @return string
	 */
	private function getRoute(): string {
		$route = (string)($this->request->get['route'] ?? '');

		return $route !== '' ? str_replace('|', '.', $route) : 'common/home';
	}

	/**
	 * Comma separated setting as a list.
	 *
	 * @param string $key
	 *
	 * @return array<int, string>
	 */
	private function getList(string $key): array {
		return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string)$this->config->get($key)) ?: [])));
	}

	/**
	 * Pattern with * at the end: a prefix, otherwise the whole value.
	 *
	 * @param string $pattern
	 * @param string $value
	 *
	 * @return bool
	 */
	private function match(string $pattern, string $value): bool {
		if (str_ends_with($pattern, '*')) {
			return str_starts_with($value, substr($pattern, 0, -1));
		}

		return $value === $pattern;
	}

	/**
	 * Link
	 *
	 * @param string $route
	 * @param string $args
	 *
	 * @return string
	 */
	private function link(string $route, string $args): string {
		return str_replace('&amp;', '&', $this->url->link($route, $args));
	}

	/**
	 * Plain text of a value stored with HTML entities, on one line.
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	private function text(string $value): string {
		return trim((string)preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($value, ENT_QUOTES, 'UTF-8'))));
	}

	/**
	 * Property
	 *
	 * @param string $property
	 * @param string $content
	 *
	 * @return string
	 */
	private function property(string $property, string $content): string {
		return '<meta property="' . $property . '" content="' . $this->escape($content) . '"/>';
	}

	/**
	 * Escape
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	private function escape(string $value): string {
		return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
	}
}
