<?php
namespace Opencart\Catalog\Controller\Extension\OcnSeo\Other;

require_once DIR_EXTENSION . 'ocn_seo/system/library/fields.php';

use Opencart\Extension\OcnSeo\System\Library\Fields as Store;

/**
 * Class Fields
 *
 * SEO fields on the storefront: H1 of the item instead of its name in the page heading, the
 * description of a manufacturer on its page, breadcrumbs of a product opened not from a
 * category by its main category. Meta tags and noindex are in Meta, the sitemap leaves out
 * closed items in its model.
 *
 * @package Opencart\Catalog\Controller\Extension\OcnSeo\Other
 */
class Fields extends \Opencart\System\Engine\Controller {
	/**
	 * Event after an item page view: H1 and the manufacturer description.
	 *
	 * catalog/view/product/product/after and the other pages in ocn_seo_fields_views
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $output
	 *
	 * @return void
	 */
	public function page(string &$route, array &$data, string &$output): void {
		if (!$this->config->get('other_seo_status') || !$this->config->get('other_seo_fields')) {
			return;
		}

		[$type, $item_id] = Store::getPage($this->getRoute(), $this->request->get);

		if (!$type || !$item_id) {
			return;
		}

		$description = (new Store($this->db, $this->cache))->getDescription($type, $item_id, (int)$this->config->get('config_language_id'));

		// Names and H1 are kept with HTML entities, the template prints them as they are.
		if ($description['meta_h1'] !== '' && isset($data['heading_title']) && $data['heading_title'] !== '') {
			$output = (string)preg_replace_callback('/(<h1\b[^>]*>)\s*' . preg_quote((string)$data['heading_title'], '/') . '\s*(<\/h1>)/', fn(array $match): string => $match[1] . $description['meta_h1'] . $match[2], $output, 1);
		}

		// The manufacturer description goes under the heading, on the first page of the list.
		if ($type == 'manufacturer' && $description['description'] !== '' && (int)($this->request->get['page'] ?? 1) <= 1) {
			$pos = stripos($output, '</h1>');

			if ($pos !== false) {
				$output = substr_replace($output, "\n" . '<div class="ocn-seo-description mb-3">' . html_entity_decode($description['description'], ENT_QUOTES, 'UTF-8') . '</div>', $pos + 5, 0);
			}
		}
	}

	/**
	 * Event before the product view: breadcrumbs by the main category, or by the deepest of the
	 * product categories, when the product is opened not from a category, a manufacturer or a
	 * search.
	 *
	 * catalog/view/product/product/before
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $code
	 * @param string               $output
	 *
	 * @return void
	 */
	public function breadcrumbs(string &$route, array &$data, string &$code, string &$output): void {
		if (!$this->config->get('other_seo_status') || !$this->config->get('other_seo_fields') || !$this->config->get('other_seo_product_breadcrumbs')) {
			return;
		}

		foreach (['path', 'manufacturer_id', 'search', 'tag'] as $key) {
			if (isset($this->request->get[$key])) {
				return;
			}
		}

		$product_id = (int)($this->request->get['product_id'] ?? 0);

		if (!$product_id || empty($data['breadcrumbs']) || !is_array($data['breadcrumbs'])) {
			return;
		}

		$category_id = $this->getCategoryId($product_id);

		if (!$category_id) {
			return;
		}

		$this->load->model('catalog/category');

		$crumbs = [];
		$path = '';

		$query = $this->db->query("SELECT `path_id` FROM `" . DB_PREFIX . "category_path` WHERE `category_id` = '" . (int)$category_id . "' ORDER BY `level`");

		foreach ($query->rows as $row) {
			$category_info = $this->model_catalog_category->getCategory((int)$row['path_id']);

			// A disabled parent breaks the path: no breadcrumbs rather than a broken chain.
			if (!$category_info) {
				return;
			}

			$path .= ($path !== '' ? '_' : '') . (int)$row['path_id'];

			$crumbs[] = [
				'text' => $category_info['name'],
				'href' => $this->url->link('product/category', 'language=' . $this->config->get('config_language') . '&path=' . $path)
			];
		}

		array_splice($data['breadcrumbs'], 1, 0, $crumbs);
	}

	/**
	 * The main category of a product if it is one of its categories shown in this store,
	 * otherwise the deepest of them.
	 *
	 * @param int $product_id
	 *
	 * @return int
	 */
	private function getCategoryId(int $product_id): int {
		$query = $this->db->query("SELECT `p2c`.`category_id`, MAX(`cp`.`level`) AS `level` FROM `" . DB_PREFIX . "product_to_category` `p2c` INNER JOIN `" . DB_PREFIX . "category` `c` ON (`c`.`category_id` = `p2c`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_to_store` `c2s` ON (`c2s`.`category_id` = `p2c`.`category_id`) INNER JOIN `" . DB_PREFIX . "category_path` `cp` ON (`cp`.`category_id` = `p2c`.`category_id`) WHERE `p2c`.`product_id` = '" . (int)$product_id . "' AND `c`.`status` = '1' AND `c2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' GROUP BY `p2c`.`category_id` ORDER BY `level` DESC, `p2c`.`category_id`");

		if (!$query->num_rows) {
			return 0;
		}

		$main_category_id = (new Store($this->db, $this->cache))->getItem('product', $product_id)['main_category_id'];

		if ($main_category_id && in_array($main_category_id, array_map('intval', array_column($query->rows, 'category_id')), true)) {
			return $main_category_id;
		}

		return (int)$query->row['category_id'];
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
}
