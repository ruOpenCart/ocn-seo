<?php
namespace Opencart\Catalog\Controller\Extension\OcnSeo\Other;
/**
 * Class Sitemap
 *
 * XML sitemap of the store: /sitemap.xml is the index, /sitemap-<type>-<page>.xml its parts.
 * Every address is made by the storefront URL class, so it is the same as the links on the pages.
 * A part holds other_seo_sitemap_limit addresses: each item in each enabled language.
 * Ready files are kept in the cache folder for other_seo_sitemap_cache hours.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnSeo\Other
 */
class Sitemap extends \Opencart\System\Engine\Controller {
	/**
	 * Items read from the database at once.
	 */
	private const BATCH = 1000;

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$types = $this->getPackageConfig()['ocn_seo_sitemap_types'];

		$type = $this->request->get['type'] ?? '';
		$number = $this->request->get['page'] ?? '1';

		if (!$this->config->get('other_seo_status') || !$this->config->get('other_seo_sitemap_status')
			|| !is_string($type) || ($type !== '' && !isset($types[$type]))
			|| (!is_string($number) && !is_int($number)) || !preg_match('/^[0-9]{1,9}$/D', (string)$number) || (int)$number < 1) {
			$this->notFound();

			return;
		}

		$page = (int)$number;
		$file = DIR_CACHE . 'ocn_seo/sitemap.' . (int)$this->config->get('config_store_id') . '.' . ($type !== '' ? $type . '.' . $page : 'index') . '.xml';

		$hours = (int)$this->config->get('other_seo_sitemap_cache');

		if ($hours > 0 && is_file($file) && filemtime($file) > time() - $hours * 3600) {
			$xml = (string)file_get_contents($file);
		} else {
			if (function_exists('set_time_limit')) {
				@set_time_limit(0);
			}

			$xml = $type !== '' ? $this->getPart($types[$type], $type, $page) : $this->getIndex($types);

			if ($xml !== '' && $hours > 0) {
				if (!is_dir(dirname($file))) {
					@mkdir(dirname($file), 0777, true);
				}

				@file_put_contents($file, $xml, LOCK_EX);
			}
		}

		if ($xml === '') {
			$this->notFound();

			return;
		}

		$this->response->addHeader('Content-Type: application/xml; charset=utf-8');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($xml);
	}

	/**
	 * Sitemap index: the parts of every type with items.
	 *
	 * @param array<string, array<string, string>> $types
	 *
	 * @return string
	 */
	private function getIndex(array $types): string {
		$this->load->model('extension/ocn_seo/other/sitemap');

		$per_part = $this->getPerPart();

		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		foreach (array_keys($types) as $type) {
			$pages = (int)ceil($this->model_extension_ocn_seo_other_sitemap->getTotal($type) / $per_part);

			for ($page = 1; $page <= $pages; $page++) {
				$xml .= '  <sitemap><loc>' . $this->escape($this->getPartUrl($type, $page)) . '</loc></sitemap>' . "\n";
			}
		}

		$xml .= '</sitemapindex>' . "\n";

		return $xml;
	}

	/**
	 * Part of the sitemap, empty past the last page.
	 *
	 * @param array<string, string> $info  route and param of the type
	 * @param string                $type
	 * @param int                   $page
	 *
	 * @return string
	 */
	private function getPart(array $info, string $type, int $page): string {
		$this->load->model('extension/ocn_seo/other/sitemap');
		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		$per_part = $this->getPerPart();
		$total = $this->model_extension_ocn_seo_other_sitemap->getTotal($type);
		if ($page > (int)ceil($total / $per_part)) {
			return '';
		}

		$images = $type == 'product' && $this->config->get('other_seo_sitemap_image');

		$body = '';
		$count = 0;

		for ($start = ($page - 1) * $per_part, $end = $page * $per_part; $start < $end; $start += self::BATCH) {
			$items = $this->model_extension_ocn_seo_other_sitemap->getItems($type, $start, min(self::BATCH, $end - $start));

			if (!$items) {
				break;
			}

			$extra = $images ? $this->model_extension_ocn_seo_other_sitemap->getProductImages(array_column($items, 'id')) : [];

			foreach ($items as $item) {
				$lastmod = '';

				if (!empty($item['date_modified']) && substr((string)$item['date_modified'], 0, 4) > '1970') {
					$lastmod = date('Y-m-d', strtotime($item['date_modified']));
				}

				$image_xml = '';

				if ($images) {
					foreach (array_unique(array_filter(array_merge([(string)($item['image'] ?? '')], $extra[(int)$item['id']] ?? []))) as $image) {
						$image_xml .= '    <image:image><image:loc>' . $this->escape($this->getImageUrl($image)) . '</image:loc></image:image>' . "\n";
					}
				}

				foreach ($languages as $language) {
					$args = 'language=' . $language['code'] . ($info['param'] ? '&' . $info['param'] . '=' . $item['value'] : '');

					$body .= '  <url>' . "\n";
					$body .= '    <loc>' . $this->escape($type == 'home' ? $this->getHomeUrl($language['code']) : str_replace('&amp;', '&', $this->url->link($info['route'], $args))) . '</loc>' . "\n";

					if ($lastmod) {
						$body .= '    <lastmod>' . $lastmod . '</lastmod>' . "\n";
					}

					$body .= $image_xml;
					$body .= '  </url>' . "\n";
				}

				$count++;
			}
		}

		if (!$count) {
			return '';
		}

		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . ($images ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '') . '>' . "\n";
		$xml .= $body;
		$xml .= '</urlset>' . "\n";

		return $xml;
	}

	/**
	 * Items in one part: the limit of addresses shared by the enabled languages.
	 *
	 * @return int
	 */
	private function getPerPart(): int {
		$this->load->model('localisation/language');

		$limit = min(50000, max(100, (int)$this->config->get('other_seo_sitemap_limit') ?: 10000));

		return max(1, intdiv($limit, max(1, count($this->model_localisation_language->getLanguages()))));
	}

	/**
	 * Address of a part: sitemap-product-2.xml, or the route while SEO URLs are off.
	 *
	 * @param string $type
	 * @param int    $page
	 *
	 * @return string
	 */
	private function getPartUrl(string $type, int $page): string {
		if ($this->config->get('config_seo_url')) {
			return $this->config->get('config_url') . 'sitemap-' . $type . '-' . $page . '.xml';
		}

		return $this->config->get('config_url') . 'index.php?route=extension/ocn_seo/other/sitemap&type=' . $type . '&page=' . $page;
	}

	/**
	 * Home page: the store root for the default language. The storefront links it as
	 * /ru-ru?route=common/home, the sitemap leaves the route out: /en-gb opens the home page too.
	 *
	 * @param string $code language code
	 *
	 * @return string
	 */
	private function getHomeUrl(string $code): string {
		if ($code == $this->config->get('config_language_catalog') &&
			(!$this->config->get('config_seo_url') || !$this->config->get('other_seo_router') || $this->config->get('other_seo_url_language'))) {
			return (string)$this->config->get('config_url');
		}

		$url = str_replace('&amp;', '&', $this->url->link('common/home', 'language=' . $code));

		$url = (string)preg_replace('/([?&])route=common\/home(&|$)/', '$1', $url);

		return rtrim(str_replace('?&', '?', $url), '?&');
	}

	/**
	 * Get Image Url
	 *
	 * @param string $image path in the image folder
	 *
	 * @return string
	 */
	private function getImageUrl(string $image): string {
		return $this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', $image)));
	}

	/**
	 * Escape
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	private function escape(string $value): string {
		return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
	}

	/**
	 * A plain 404. error/not_found is not used: its event would bring the request here again.
	 *
	 * @return void
	 */
	private function notFound(): void {
		$this->response->addHeader(($this->request->server['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' 404 Not Found');
		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->setOutput('Not Found');
	}

	/**
	 * Get Package Config
	 *
	 * @return array<string, mixed>
	 */
	private function getPackageConfig(): array {
		$_ = [];

		require(DIR_EXTENSION . 'ocn_seo/system/config/seo.php');

		return $_;
	}
}
