<?php
namespace Opencart\Catalog\Controller\Extension\OcnSeo\Other;
/**
 * Class Robots
 *
 * /robots.txt of the store from the template in the settings. Works while there is no robots.txt
 * file in the store root: the server gives a file without asking OpenCart.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnSeo\Other
 */
class Robots extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		if (!$this->config->get('other_seo_status') || !$this->config->get('other_seo_robots_status')) {
			$this->response->addHeader(($this->request->server['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' 404 Not Found');
			$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
			$this->response->setOutput('Not Found');

			return;
		}

		$_ = [];

		require(DIR_EXTENSION . 'ocn_seo/system/config/seo.php');

		$template = trim((string)$this->config->get('other_seo_robots')) !== '' ? (string)$this->config->get('other_seo_robots') : $_['ocn_seo_robots_default'];

		$url = (string)$this->config->get('config_url');

		$sitemap = $this->config->get('config_seo_url') ? $url . 'sitemap.xml' : $url . 'index.php?route=extension/ocn_seo/other/sitemap';

		$text = str_replace(["\r\n", "\r"], "\n", $template);

		// {service} on a line of its own gives as many lines as there are pages, or none.
		$service = $this->getServiceLines($_['ocn_seo_robots_routes']);

		$text = (string)preg_replace('/^[ \t]*\{service\}[ \t]*\n?/m', $service ? implode("\n", $service) . "\n" : '', $text);

		$text = str_replace(['{sitemap}', '{host}', '{service}'], [$sitemap, (string)parse_url($url, PHP_URL_HOST), ''], $text);

		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
		$this->response->setOutput(rtrim($text) . "\n");
	}

	/**
	 * Disallow lines for the SEO URLs of the service pages in every enabled language.
	 * Without SEO URLs the template lines for route= are enough.
	 *
	 * @param array<int, string> $routes
	 *
	 * @return array<int, string>
	 */
	private function getServiceLines(array $routes): array {
		if (!$this->config->get('config_seo_url')) {
			return [];
		}

		$this->load->model('localisation/language');

		$lines = [];

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			foreach ($routes as $route) {
				$link = $this->url->link($route, 'language=' . $language['code'], true);

				if (str_contains($link, 'index.php') || str_contains($link, '?')) {
					continue;
				}

				$path = (string)parse_url($link, PHP_URL_PATH);

				if ($path !== '' && $path !== '/') {
					$lines[] = 'Disallow: ' . $path . '$';
				}
			}
		}

		return array_values(array_unique($lines));
	}
}
