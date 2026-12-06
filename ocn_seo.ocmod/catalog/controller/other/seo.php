<?php
namespace Opencart\Catalog\Controller\Extension\OcnSeo\Other;
/**
 * Class Seo
 *
 * Addresses without a file in the store root: /sitemap.xml, its parts and /robots.txt.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnSeo\Other
 */
class Seo extends \Opencart\System\Engine\Controller {
	/**
	 * Event before error/not_found and common/home: the server passed /sitemap.xml or /robots.txt
	 * to index.php as _route_, OpenCart found no SEO URL for it. The route is changed to the
	 * sitemap or robots.txt.
	 *
	 * catalog/controller/error/not_found/before, catalog/controller/common/home/before
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function route(string &$route, array &$args): void {
		if (!$this->config->get('other_seo_status') || !isset($this->request->get['_route_'])) {
			return;
		}

		$path = (string)$this->request->get['_route_'];

		if ($path == 'robots.txt' && $this->config->get('other_seo_robots_status')) {
			$route = 'extension/ocn_seo/other/robots';
		} elseif (preg_match('/^sitemap(?:-([a-z]+)-([1-9][0-9]{0,5}))?\.xml$/', $path, $match) && $this->config->get('other_seo_sitemap_status')) {
			$this->request->get['type'] = $match[1] ?? '';
			$this->request->get['page'] = $match[2] ?? '1';

			$route = 'extension/ocn_seo/other/sitemap';
		}
	}
}
