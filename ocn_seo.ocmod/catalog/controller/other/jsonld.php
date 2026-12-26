<?php
namespace Opencart\Catalog\Controller\Extension\OcnSeo\Other;
/**
 * Class Jsonld
 *
 * schema.org markup in JSON-LD before </body>: Product with Offer and AggregateRating on the
 * product page, BreadcrumbList from the breadcrumbs the page shows, Organization on the home page.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnSeo\Other
 */
class Jsonld extends \Opencart\System\Engine\Controller {
	/**
	 * Event after a page view.
	 *
	 * catalog/view/product/product/after and the other pages in ocn_seo_jsonld_views
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $output
	 *
	 * @return void
	 */
	public function page(string &$route, array &$data, string &$output): void {
		if (!$this->config->get('other_seo_status') || !$this->config->get('other_seo_jsonld')) {
			return;
		}

		// A theme can return page data instead of a rendered document, even on a product route.
		$requested = $this->request->server['HTTP_X_OCN_DATA'] ?? $this->request->server['REDIRECT_HTTP_X_OCN_DATA'] ?? '';
		if (trim((string)$requested) === '1' || !preg_match('/^(?:\xEF\xBB\xBF)?\s*</', $output)) {
			return;
		}

		$pos = strripos($output, '</body>');
		if ($pos === false) {
			return;
		}

		$items = [];

		if (str_ends_with($route, 'common/home')) {
			$items[] = $this->getOrganization();
		}

		if (str_ends_with($route, 'product/product')) {
			$product = $this->getProduct((int)($this->request->get['product_id'] ?? ($data['product_id'] ?? 0)));

			if ($product) {
				$items[] = $product;
			}
		}

		$breadcrumbs = $this->getBreadcrumbs((array)($data['breadcrumbs'] ?? []));

		if ($breadcrumbs) {
			$items[] = $breadcrumbs;
		}

		if (!$items) {
			return;
		}

		$html = '';

		foreach ($items as $item) {
			$html .= '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org'] + $item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
		}

		$output = substr_replace($output, $html, $pos, 0);
	}

	/**
	 * Product with its offer. The price is the one the page shows: with the special, with tax
	 * if prices are shown with tax, in the currency of the visitor. No offer while prices are
	 * hidden from guests.
	 *
	 * @param int $product_id
	 *
	 * @return array<string, mixed>
	 */
	private function getProduct(int $product_id): array {
		$this->load->model('catalog/product');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if (!$product_info) {
			return [];
		}

		$url = $this->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_id);

		$item = [
			'@type' => 'Product',
			'name'  => $this->text((string)$product_info['name']),
			'url'   => $url
		];

		$description = $this->text((string)$product_info['description']);

		if ($description === '') {
			$description = $this->text((string)$product_info['meta_description']);
		}

		if ($description !== '') {
			$item['description'] = mb_strlen($description) > 1000 ? rtrim(mb_substr($description, 0, 997)) . '...' : $description;
		}

		$images = [];

		if ($product_info['image'] && is_file(DIR_IMAGE . $product_info['image'])) {
			$images[] = $this->getImageUrl($product_info['image']);
		}

		foreach ($this->model_catalog_product->getImages($product_id) as $image) {
			if ($image['image'] && is_file(DIR_IMAGE . $image['image'])) {
				$images[] = $this->getImageUrl($image['image']);
			}
		}

		if ($images) {
			$item['image'] = array_values(array_unique($images));
		}

		if ($product_info['model'] !== '') {
			$item['sku'] = $this->text((string)$product_info['model']);
		}

		if ($product_info['manufacturer_id']) {
			$this->load->model('catalog/manufacturer');

			$manufacturer_info = $this->model_catalog_manufacturer->getManufacturer((int)$product_info['manufacturer_id']);

			if ($manufacturer_info) {
				$item['brand'] = ['@type' => 'Brand', 'name' => $this->text((string)$manufacturer_info['name'])];
			}
		}

		if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
			$price = (float)$product_info['special'] ? (float)$product_info['special'] : (float)$product_info['price'];

			$currency = (string)($this->session->data['currency'] ?? $this->config->get('config_currency'));

			$value = $this->currency->format($this->tax->calculate($price, (int)$product_info['tax_class_id'], $this->config->get('config_tax')), $currency, 0, false);

			$item['offers'] = [
				'@type'         => 'Offer',
				'url'           => $url,
				'price'         => number_format((float)$value, (int)$this->currency->getDecimalPlace($currency), '.', ''),
				'priceCurrency' => $currency,
				'availability'  => 'https://schema.org/' . $this->getAvailability($product_info),
				'itemCondition' => 'https://schema.org/NewCondition'
			];
		}

		// The rating column of the product is refreshed by the admin, the reviews themselves are exact.
		$review = $this->config->get('config_review_status') ? $this->db->query("SELECT AVG(`rating`) AS `rating`, COUNT(*) AS `total` FROM `" . DB_PREFIX . "review` WHERE `product_id` = '" . (int)$product_id . "' AND `status` = '1'")->row : [];

		if (!empty($review['total']) && (float)$review['rating'] > 0) {
			$item['aggregateRating'] = [
				'@type'       => 'AggregateRating',
				'ratingValue' => round((float)$review['rating'], 1),
				'reviewCount' => (int)$review['total'],
				'bestRating'  => 5,
				'worstRating' => 1
			];
		}

		// Search engines take a Product only with an offer or a rating.
		if (!isset($item['offers']) && !isset($item['aggregateRating'])) {
			return [];
		}

		return $item;
	}

	/**
	 * Availability by the quantity, then by the stock status of OpenCart data:
	 * 7 In Stock, 8 Pre-Order, 6 2-3 Days.
	 *
	 * @param array<string, mixed> $product_info
	 *
	 * @return string
	 */
	private function getAvailability(array $product_info): string {
		if ((int)$product_info['quantity'] > 0) {
			return 'InStock';
		}

		return match ((int)$product_info['stock_status_id']) {
			7       => 'InStock',
			8       => 'PreOrder',
			6       => 'BackOrder',
			default => 'OutOfStock'
		};
	}

	/**
	 * BreadcrumbList of the breadcrumbs the page shows. The first one is an icon: the store name.
	 *
	 * @param array<int, array<string, string>> $breadcrumbs
	 *
	 * @return array<string, mixed>
	 */
	private function getBreadcrumbs(array $breadcrumbs): array {
		$elements = [];

		foreach (array_values($breadcrumbs) as $i => $breadcrumb) {
			$name = $this->text((string)($breadcrumb['text'] ?? ''));

			if ($name === '' && $i == 0) {
				$name = $this->text((string)$this->config->get('config_name'));
			}

			if ($name === '' || empty($breadcrumb['href'])) {
				continue;
			}

			$href = str_replace('&amp;', '&', (string)$breadcrumb['href']);

			// The home page is linked as /ru-ru?route=common/home: the same address as its canonical.
			if (preg_match('/[?&]route=common\/home(&|$)/', $href)) {
				$href = $this->getHomeUrl();
			}

			$elements[] = [
				'@type'    => 'ListItem',
				'position' => count($elements) + 1,
				'name'     => $name,
				'item'     => $href
			];
		}

		if (count($elements) < 2) {
			return [];
		}

		return ['@type' => 'BreadcrumbList', 'itemListElement' => $elements];
	}

	/**
	 * The store from Settings > Store: name, address, telephone, e-mail, logo.
	 *
	 * @return array<string, mixed>
	 */
	private function getOrganization(): array {
		$item = [
			'@type' => 'Organization',
			'name'  => $this->text((string)$this->config->get('config_name')),
			'url'   => (string)$this->config->get('config_url')
		];

		if ($this->config->get('config_logo') && is_file(DIR_IMAGE . $this->config->get('config_logo'))) {
			$item['logo'] = $this->getImageUrl((string)$this->config->get('config_logo'));
		}

		foreach (['telephone' => 'config_telephone', 'email' => 'config_email', 'address' => 'config_address'] as $property => $key) {
			$value = $this->text((string)$this->config->get($key));

			if ($value !== '') {
				$item[$property] = $value;
			}
		}

		return $item;
	}

	/**
	 * Home page: the store root for the default language, the language address for the others.
	 *
	 * @return string
	 */
	private function getHomeUrl(): string {
		$code = (string)$this->config->get('config_language');

		if ($code == $this->config->get('config_language_catalog')) {
			return (string)$this->config->get('config_url');
		}

		$url = (string)preg_replace('/([?&])route=common\/home(&|$)/', '$1', $this->link('common/home', 'language=' . $code));

		return rtrim(str_replace('?&', '?', $url), '?&');
	}

	/**
	 * Get Image Url
	 *
	 * @param string $image
	 *
	 * @return string
	 */
	private function getImageUrl(string $image): string {
		return $this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', $image)));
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
		$value = html_entity_decode($value, ENT_QUOTES, 'UTF-8');

		// Block ends become spaces, so words of neighbouring paragraphs do not stick together.
		$value = (string)preg_replace('#<(br|/p|/div|/li|/h[1-6])\b[^>]*>#i', ' ', $value);

		return trim((string)preg_replace('/\s+/u', ' ', strip_tags($value)));
	}
}
