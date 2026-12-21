<?php
namespace Opencart\Admin\Controller\Extension\OcnSeo\Event;

require_once DIR_EXTENSION . 'ocn_seo/system/library/fields.php';

use Opencart\Extension\OcnSeo\System\Library\Fields as Store;

/**
 * Class Fields
 *
 * SEO fields in the admin forms of products, categories, manufacturers, information pages,
 * blog articles and topics: H1 next to the meta title, "close from indexing" on the SEO tab,
 * the main category of a product on the Links tab, the description of a manufacturer.
 * The fields are added to the form HTML and saved after the form is saved.
 *
 * @package Opencart\Admin\Controller\Extension\OcnSeo\Event
 */
class Fields extends \Opencart\System\Engine\Controller {
	/**
	 * Event after a form view: adds the fields.
	 *
	 * admin/view/catalog/product_form/after and the like
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $output
	 *
	 * @return void
	 */
	public function form(string &$route, array &$data, string &$output): void {
		if (!$this->config->get('other_seo_status')) {
			return;
		}

		[$type, $entity] = $this->getEntity((string)preg_replace('/_form$/', '', $route));

		if (!$type) {
			return;
		}

		if (($type !== 'manufacturer' || $this->config->get('other_seo_fields')) && ($end = strpos($output, '</head>')) !== false) {
			$this->load->model('extension/ocn_seo/other/meta_batch');
			$rules = $this->model_extension_ocn_seo_other_meta_batch->activeTemplates($type);
			if ($rules) {
				$path = 'ocn_seo/admin/view/javascript/metadata.js';
				$html = '<script defer src="../extension/' . $path . '?v=' . filemtime(DIR_EXTENSION . $path)
					. '" data-type="' . $type . '" data-rules="' . htmlspecialchars(json_encode($rules), ENT_QUOTES, 'UTF-8') . '"></script>';
				$output = substr_replace($output, $html, $end, 0);
			}
		}

		if (in_array($type, ['product', 'category'], true) && $this->user->hasPermission('modify', $entity['route'])
			&& $this->user->hasPermission('modify', 'extension/ocn_seo/other/seo')
			&& $this->user->hasPermission('access', 'extension/ocn_seo/other/seo')) {
			$this->keyword($type, $output);
		}

		if (!$this->config->get('other_seo_fields')) {
			return;
		}

		$this->load->language('extension/ocn_seo/other/seo', 'ocn_seo');

		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		$item_id = (int)($this->request->get[$entity['table'] . '_id'] ?? 0);

		$fields = new Store($this->db, $this->cache);

		$item = $item_id ? $fields->getItem($type, $item_id) : ['noindex' => 0, 'main_category_id' => 0];
		$descriptions = $item_id ? $fields->getDescriptions($type, $item_id) : [];

		$view = [
			'languages'    => $languages,
			'descriptions' => $descriptions,
			'noindex'      => $item['noindex'],
			'ckeditor'     => $data['ckeditor'] ?? $this->language->get('ckeditor')
		];

		foreach (['entry_h1', 'help_h1', 'entry_noindex_item', 'help_noindex_item', 'entry_main_category', 'help_main_category', 'text_main_category_auto', 'text_manufacturer_description', 'entry_description', 'entry_meta_title', 'entry_meta_description', 'entry_meta_keyword', 'help_manufacturer_meta'] as $key) {
			$view[$key] = $this->language->get('ocn_seo_' . $key);
		}

		// The marker tells the save event that the form had the fields.
		$marker = '<input type="hidden" name="ocn_seo_form" value="1"/>';

		// H1 in every language tab, before the meta title. A manufacturer has no language tabs:
		// its H1 is in the description block.
		if ($type != 'manufacturer') {
			foreach ($languages as $language) {
				$view['language'] = $language;

				$output = $this->insertBefore($output, 'for="input-meta-title-' . $language['language_id'] . '"', $this->load->view('extension/ocn_seo/other/fields_h1', $view));
			}
		}

		// Close from indexing, at the top of the SEO tab.
		if (preg_match('/<div[^>]*id="tab-seo"[^>]*>/', $output, $match, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $marker . $this->load->view('extension/ocn_seo/other/fields_noindex', $view), $match[0][1] + strlen($match[0][0]), 0);
		}

		if ($type == 'product') {
			$this->load->model('catalog/category');

			$view['main_category_id'] = $item['main_category_id'];
			$view['categories'] = [];

			foreach ((array)($data['product_categories'] ?? []) as $category) {
				$view['categories'][] = ['category_id' => $category['category_id'], 'name' => $category['name']];
			}

			$pos = strpos($output, 'id="product-category"');
			$next = $pos !== false ? strpos($output, '<div class="row mb-3', $pos) : false;

			if ($next !== false) {
				$output = substr_replace($output, $this->load->view('extension/ocn_seo/other/fields_category', $view), $next, 0);
			}
		}

		if ($type == 'manufacturer') {
			$pos = strpos($output, 'id="tab-seo"');
			$end = $pos !== false ? strrpos(substr($output, 0, $pos), '</div>') : false;

			if ($end !== false) {
				$output = substr_replace($output, $this->load->view('extension/ocn_seo/other/fields_manufacturer', $view), $end, 0);
			}
		}
	}

	/** The form view already contains the rendered header when this event runs. */
	private function keyword(string $type, string &$output): void {
		$end = strpos($output, '</head>');
		if ($end === false || !str_contains($output, 'name="' . $type . '_seo_url[') || str_contains($output, 'data-ocn-keyword=')) {
			return;
		}

		$this->load->language('extension/ocn_seo/other/keyword', 'ocn_keyword');
		$view = DIR_EXTENSION . 'ocn_seo/admin/view/';
		$base = '../extension/ocn_seo/admin/view/';
		$url = $this->url->link('extension/ocn_seo/other/seo.generator', ['user_token' => $this->session->data['user_token']], true);
		$html = '<link rel="stylesheet" href="' . $base . 'stylesheet/keyword.css?v=' . filemtime($view . 'stylesheet/keyword.css') . '"/>';
		$html .= '<script defer src="' . $base . 'javascript/keyword.js?v=' . filemtime($view . 'javascript/keyword.js') . '"';
		$html .= ' data-ocn-keyword="' . $type . '" data-url="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"';

		foreach (['generate', 'confirm', 'missing', 'failed', 'changed', 'ready'] as $key) {
			$html .= ' data-' . $key . '="' . htmlspecialchars($this->language->get('ocn_keyword_' . $key), ENT_QUOTES, 'UTF-8') . '"';
		}

		$output = substr_replace($output, $html . '></script>', $end, 0);
	}

	/**
	 * Event before the manufacturer form: the description editor needs CKEditor, as the
	 * category form has it.
	 *
	 * admin/controller/catalog/manufacturer.form/before
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function editor(string &$route, array &$args): void {
		if ($this->config->get('other_seo_status') && $this->config->get('other_seo_fields')) {
			$this->document->addScript('view/javascript/ckeditor/ckeditor.js');
			$this->document->addScript('view/javascript/ckeditor/adapters/jquery.js');
		}
	}

	/**
	 * Event after the save action of a form: saves the fields when the item was saved.
	 *
	 * admin/controller/catalog/product.save/after and the like
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function save(string &$route, array &$args, &$output): void {
		if (empty($this->request->post['ocn_seo_form'])) {
			return;
		}

		[$type, $entity] = $this->getEntity((string)preg_replace('/\.save$/', '', $route));

		if (!$type) {
			return;
		}

		$json = json_decode((string)$this->response->getOutput(), true);

		if (!is_array($json) || empty($json['success']) || !empty($json['error'])) {
			return;
		}

		$key = $entity['table'] . '_id';

		$item_id = (int)($this->request->post[$key] ?? 0) ?: (int)($json[$key] ?? 0);

		if (!$item_id) {
			return;
		}

		$fields = new Store($this->db, $this->cache);

		$main_category_id = 0;

		if ($type == 'product') {
			$main_category_id = (int)($this->request->post['ocn_seo_main_category_id'] ?? 0);

			if (!in_array($main_category_id, array_map('intval', (array)($this->request->post['product_category'] ?? [])), true)) {
				$main_category_id = 0;
			}
		}

		$fields->editItem($type, $item_id, (int)!empty($this->request->post['ocn_seo_noindex']), $main_category_id);

		$this->load->model('localisation/language');

		$language_ids = array_map('intval', array_column($this->model_localisation_language->getLanguages(), 'language_id'));

		$descriptions = [];

		foreach ((array)($this->request->post['ocn_seo_description'] ?? []) as $language_id => $description) {
			if (in_array((int)$language_id, $language_ids, true)) {
				$descriptions[(int)$language_id] = array_map('strval', (array)$description);
			}
		}

		$fields->editDescriptions($type, $item_id, $descriptions);

		// noindex items are left out of the sitemap.
		foreach (glob(DIR_CACHE . 'ocn_seo/sitemap.*.xml') ?: [] as $file) {
			@unlink($file);
		}
	}

	/**
	 * Event after the delete action of a list: the fields of the deleted items go too.
	 *
	 * admin/controller/catalog/product.delete/after and the like
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function delete(string &$route, array &$args, &$output): void {
		[$type] = $this->getEntity((string)preg_replace('/\.delete$/', '', $route));

		if (!$type) {
			return;
		}

		$json = json_decode((string)$this->response->getOutput(), true);

		if (!is_array($json) || empty($json['success'])) {
			return;
		}

		$fields = new Store($this->db, $this->cache);

		foreach ((array)($this->request->post['selected'] ?? []) as $item_id) {
			$fields->delete($type, (int)$item_id);
		}
	}

	/**
	 * Type and entity of a form route: catalog/product gives product.
	 *
	 * @param string $route
	 *
	 * @return array{0: string, 1: array<string, string>}
	 */
	private function getEntity(string $route): array {
		$_ = [];

		require(DIR_EXTENSION . 'ocn_seo/system/config/seo.php');

		foreach ($_['ocn_seo_entities'] as $code => $entity) {
			if ($entity['route'] == $route) {
				return [$code, $entity];
			}
		}

		return ['', []];
	}

	/**
	 * Inserts HTML before the form row that holds the needle.
	 *
	 * @param string $output
	 * @param string $needle
	 * @param string $html
	 *
	 * @return string
	 */
	private function insertBefore(string $output, string $needle, string $html): string {
		$pos = strpos($output, $needle);

		if ($pos === false) {
			return $output;
		}

		$row = strrpos(substr($output, 0, $pos), '<div class="row');

		return $row === false ? $output : substr_replace($output, $html, $row, 0);
	}
}
