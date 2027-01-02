<?php
namespace Opencart\Admin\Controller\Extension\OcnSeo\Other;

require_once DIR_EXTENSION . 'ocn_seo/system/library/translit.php';

use Opencart\Extension\OcnSeo\System\Library\Translit;

/**
 * Class Seo
 *
 * SEO URL keywords from names. An empty keyword in the form of a product, category, manufacturer,
 * information page, article or blog topic is filled from the name before the form is saved;
 * the settings page fills the empty keywords of the whole catalogue.
 *
 * @package Opencart\Admin\Controller\Extension\OcnSeo\Other
 */
class Seo extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/ocn_seo/other/seo';
	private const HISTORY_KIND = 'seo';
	private const HISTORY_SOURCE = ['type' => 'setting', 'group' => 'other_seo', 'stores' => false];
	private const SETUP = ['legacy_kinds' => []];

	/**
	 * Items filled by one bulk request.
	 */
	private const CHUNK = 100;
	private const SCHEMES = ['simple', 'gost', 'compact'];

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/ocn_seo/other/seo');
		$this->load->language('extension/ocn_seo/kit/settings_history');

		$data['can_modify'] = $this->user->hasPermission('modify', self::ROUTE);
		$view = DIR_EXTENSION . 'ocn_seo/admin/view/';
		$this->document->addStyle('../extension/ocn_seo/admin/view/stylesheet/seo_settings.css?v=' . filemtime($view . 'stylesheet/seo_settings.css'));

		if ($data['can_modify']) {
			$this->load->model('extension/ocn_seo/kit/setup');
			$this->model_extension_ocn_seo_kit_setup->ensure(self::SETUP);
			$data['settings_history_url'] = $this->url->link(self::ROUTE . '.settingsHistory', 'user_token=' . $this->session->data['user_token']);
			$data['settings_history_revision'] = filemtime($view . 'javascript/kit/settings-history.js');
			$this->document->addStyle('../extension/ocn_seo/admin/view/stylesheet/kit/settings-history.css?v=' . filemtime($view . 'stylesheet/kit/settings-history.css'));
		}

		$this->load->model('extension/ocn_seo/kit/version');
		$data['version_panel'] = $this->model_extension_ocn_seo_kit_version->panel(self::ROUTE);

		$this->document->setTitle($this->language->get('heading_title'));

		$kit = 'extension/ocn_seo/kit/';
		$token = 'user_token=' . $this->session->data['user_token'];
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=other', true);
		$data['parents'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)],
			['text' => $this->language->get('text_extension'), 'href' => $data['back']]
		];
		$data['text_back'] = $this->language->get('button_back');
		$data['save'] = $this->url->link(self::ROUTE . '.save', $token);
		$data['storefront'] = HTTP_CATALOG;
		$data['missing'] = $this->url->link('extension/ocn_seo/other/seo.missing', 'user_token=' . $this->session->data['user_token']);
		$data['generate'] = $this->url->link('extension/ocn_seo/other/seo.generate', 'user_token=' . $this->session->data['user_token']);
		$data['clear'] = $this->url->link('extension/ocn_seo/other/seo.clear', 'user_token=' . $this->session->data['user_token']);
		$data['redirect'] = $this->url->link('extension/ocn_seo/other/seo.redirect', 'user_token=' . $this->session->data['user_token']);

		$data['other_seo_status'] = $this->config->get('other_seo_status');
		$data['other_seo_autofill'] = $this->config->get('other_seo_autofill');
		$data['other_seo_translit'] = $this->getScheme();

		$example = $this->language->get('text_example_name');

		$data['schemes'] = [];

		foreach (self::SCHEMES as $scheme) {
			$data['schemes'][] = [
				'value' => $scheme,
				'text'  => sprintf($this->language->get('text_translit_' . $scheme), Translit::slug($example, $scheme))
			];
		}

		$config = $this->getPackageConfig();

		$data['other_seo_sitemap_status'] = $this->config->get('other_seo_sitemap_status');
		$data['other_seo_sitemap_image'] = $this->config->get('other_seo_sitemap_image');
		$data['other_seo_sitemap_limit'] = (int)$this->config->get('other_seo_sitemap_limit') ?: 10000;
		$data['other_seo_sitemap_cache'] = (int)$this->config->get('other_seo_sitemap_cache');
		$data['other_seo_robots_status'] = $this->config->get('other_seo_robots_status');

		$data['other_seo_canonical'] = $this->config->get('other_seo_canonical');
		$data['other_seo_pagination'] = $this->config->get('other_seo_pagination');
		$data['other_seo_noindex'] = $this->config->get('other_seo_noindex');
		$data['other_seo_noindex_routes'] = (string)$this->config->get('other_seo_noindex_routes');
		$data['other_seo_noindex_params'] = (string)$this->config->get('other_seo_noindex_params');
		$data['other_seo_og'] = $this->config->get('other_seo_og');
		$data['other_seo_jsonld'] = $this->config->get('other_seo_jsonld');
		$data['other_seo_fields'] = $this->config->get('other_seo_fields');
		$data['other_seo_product_breadcrumbs'] = $this->config->get('other_seo_product_breadcrumbs');
		$data['other_seo_router'] = $this->config->get('other_seo_router');
		$data['other_seo_url_product'] = (string)$this->config->get('other_seo_url_product');
		$data['other_seo_url_language'] = $this->config->get('other_seo_url_language');
		$data['other_seo_url_suffix'] = (string)$this->config->get('other_seo_url_suffix');
		$data['other_seo_url_slash'] = $this->config->get('other_seo_url_slash');
		$data['other_seo_url_redirect'] = $this->config->get('other_seo_url_redirect');

		$data['url_products'] = [];

		foreach (['short', 'category', 'manufacturer'] as $mode) {
			$data['url_products'][] = ['value' => $mode, 'text' => $this->language->get('text_url_product_' . $mode)];
		}

		$robots = (string)$this->config->get('other_seo_robots');

		$data['other_seo_robots'] = trim($robots) !== '' ? $robots : $config['ocn_seo_robots_default'];
		$data['robots_default'] = $config['ocn_seo_robots_default'];

		// Addresses of every store. Without SEO URLs the server may not pass /sitemap.xml to OpenCart.
		$this->load->model('setting/store');

		$stores = [['name' => $this->config->get('config_name'), 'url' => HTTP_CATALOG]];

		foreach ($this->model_setting_store->getStores() as $store) {
			$stores[] = ['name' => $store['name'], 'url' => $store['url']];
		}

		$data['stores'] = [];

		foreach ($stores as $store) {
			$data['stores'][] = [
				'name'    => $store['name'],
				'sitemap' => $this->config->get('config_seo_url') ? $store['url'] . 'sitemap.xml' : $store['url'] . 'index.php?route=extension/ocn_seo/other/sitemap',
				'robots'  => $store['url'] . 'robots.txt'
			];
		}

		// A robots.txt file in the root is given by the server itself, the template is not used.
		$data['robots_file'] = is_file(DIR_OPENCART . 'robots.txt');

		$data['seo_url'] = $this->config->get('config_seo_url');
		$data['setting'] = $this->url->link('setting/setting', 'user_token=' . $this->session->data['user_token']);

		$data['missing_list'] = $this->getMissingList();
		$this->load->language('extension/ocn_seo/other/audit');
		$this->load->model('localisation/language');
		$data['audit_languages'] = array_filter($this->model_localisation_language->getLanguages(), static fn($row) => $row['status']);
		$data['consent_languages'] = $this->model_localisation_language->getLanguages();
		$data['audit_modify'] = $this->user->hasPermission('modify', self::ROUTE);
		$data['audit_map'] = $data['audit_modify'] && $this->user->hasPermission('modify', 'catalog/category') && $this->user->hasPermission('access', 'catalog/category');
		$data['audit_consent'] = $this->user->hasPermission('access', 'catalog/information');
		$data['audit_default'] = $this->config->get('config_language_catalog');
		if (count($data['audit_languages']) > 1 && $this->config->get('other_seo_url_history')) {
			$history = $this->db->escape(DB_PREFIX . 'ocn_seo_url_history');
			$key = $this->db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$history' AND INDEX_NAME='PRIMARY'")->row['cols'];
			$data['audit_legacy'] = $key === 'store_id,keyword';
		}
		$data['audit_stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());
		$data['audit_url'] = $this->url->link(self::ROUTE . '.audit', 'user_token=' . $this->session->data['user_token']);
		$data['meta_url'] = $this->url->link(self::ROUTE . '.metaBatch', 'user_token=' . $this->session->data['user_token']);
		$data['meta_types'] = ['all' => $this->language->get('meta_all')];
		foreach ($this->getPackageConfig()['ocn_seo_entities'] as $type => $entity) {
			if ($this->user->hasPermission('access', $entity['route']) && $this->user->hasPermission('modify', $entity['route'])) {
				$data['meta_types'][$type] = $this->language->get('audit_' . $type);
			}
		}
		$data['audit_revision'] = filemtime(DIR_EXTENSION . 'ocn_seo/admin/view/javascript/audit.js');
		if ($data['can_modify']) {
			$this->load->language('extension/ocn_seo/other/generator');
			$this->load->model('localisation/language');
			$this->load->model('catalog/category');
			$generator = $this->load->view('extension/ocn_seo/other/generator', [
				'generator_url' => $this->url->link(self::ROUTE . '.generator', 'user_token=' . $this->session->data['user_token']),
				'generator_stores' => array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores()),
				'generator_languages' => $this->model_localisation_language->getLanguages(),
				'generator_categories' => $this->user->hasPermission('access', 'catalog/category') ? $this->model_catalog_category->getCategories() : [],
				'generator_scheme' => $this->getScheme(),
				'generator_history' => $this->config->get('other_seo_status') && $this->config->get('other_seo_url_history'),
				'generator_revision' => max(filemtime($view . 'javascript/generator.js'), filemtime($view . 'stylesheet/generator.css'))
			]);
			$data['dialogs'] = $this->load->view($kit . 'ui_dialog', [
				'id' => 'seo-generator-dialog',
				'size' => 'full',
				'title' => $this->language->get('gen_title'),
				'close_label' => $this->language->get('button_seo_close'),
				'body' => $generator
			]);
		}
		$data['redirect_list'] = $this->load->controller('extension/ocn_seo/event/redirect.getList');
		$data['other_seo_redirect'] = $this->config->get('other_seo_redirect');
		$data['not_found_list'] = $this->load->controller('extension/ocn_seo/event/redirect.getLog');
		$data['other_seo_not_found'] = $this->config->get('other_seo_not_found');
		$data['other_seo_url_history'] = $this->config->get('other_seo_url_history');

		$render_notice = require DIR_EXTENSION . 'ocn_seo/system/library/kit/notice.php';
		$data['ocn_notice'] = $render_notice((string)$this->config->get('config_language_admin'), $this->registry, self::ROUTE);
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$data['card_actions'] = $this->load->view($kit . 'ui_actions', [
			'form' => 'form-seo',
			'leading' => $this->load->view('extension/ocn_seo/other/seo_status', $data),
			'actions' => $this->load->view('extension/ocn_seo/other/seo_actions', $data),
			'save' => $data['can_modify'] ? $this->language->get('button_save') : '',
			'save_close' => $data['can_modify'] ? $this->language->get('button_seo_save_close') : ''
		]);
		$data['panel'] = $this->load->view('extension/ocn_seo/other/seo', $data);
		$this->response->setOutput($this->load->view($kit . 'ui_page', $data));
	}

	public function noticePreference(): void {
		require_once DIR_EXTENSION . 'ocn_seo/system/library/kit/notice_preference.php';
		\Opencart\System\Library\Extension\OcnSeo\Kit\NoticePreference::respond($this->registry, self::ROUTE);
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/ocn_seo/other/seo');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/ocn_seo/other/seo')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json) {
			// The template as typed; the default one is kept as empty, so it follows the updates of the extension.
			$robots = str_replace(["\r\n", "\r"], "\n", html_entity_decode((string)($this->request->post['other_seo_robots'] ?? ''), ENT_QUOTES, 'UTF-8'));

			// The bundled config may use CRLF while the browser submits LF.
			$default = str_replace(["\r\n", "\r"], "\n", $this->getPackageConfig()['ocn_seo_robots_default']);

			if (trim($robots) === trim($default)) {
				$robots = '';
			}

			$this->load->model('setting/setting');

			$this->load->model('extension/ocn_seo/kit/settings_history');
			$before = $this->model_extension_ocn_seo_kit_settings_history->read(self::HISTORY_KIND, 0, self::HISTORY_SOURCE);

			$this->model_setting_setting->editSetting('other_seo', [
				'other_seo_status'         => !empty($this->request->post['other_seo_status']) ? '1' : '0',
				'other_seo_autofill'       => !empty($this->request->post['other_seo_autofill']) ? '1' : '0',
				'other_seo_translit'       => in_array($this->request->post['other_seo_translit'] ?? '', self::SCHEMES, true) ? $this->request->post['other_seo_translit'] : 'simple',
				'other_seo_sitemap_status' => !empty($this->request->post['other_seo_sitemap_status']) ? '1' : '0',
				'other_seo_sitemap_image'  => !empty($this->request->post['other_seo_sitemap_image']) ? '1' : '0',
				'other_seo_sitemap_limit'  => (string)min(50000, max(100, (int)($this->request->post['other_seo_sitemap_limit'] ?? 10000))),
				'other_seo_sitemap_cache'  => (string)max(0, (int)($this->request->post['other_seo_sitemap_cache'] ?? 24)),
				'other_seo_robots_status'  => !empty($this->request->post['other_seo_robots_status']) ? '1' : '0',
				'other_seo_robots'         => $robots,
				'other_seo_canonical'      => !empty($this->request->post['other_seo_canonical']) ? '1' : '0',
				'other_seo_pagination'     => !empty($this->request->post['other_seo_pagination']) ? '1' : '0',
				'other_seo_noindex'        => !empty($this->request->post['other_seo_noindex']) ? '1' : '0',
				'other_seo_noindex_routes' => $this->getList('other_seo_noindex_routes'),
				'other_seo_noindex_params' => $this->getList('other_seo_noindex_params'),
				'other_seo_og'             => !empty($this->request->post['other_seo_og']) ? '1' : '0',
				'other_seo_jsonld'         => !empty($this->request->post['other_seo_jsonld']) ? '1' : '0',
				'other_seo_fields'         => !empty($this->request->post['other_seo_fields']) ? '1' : '0',
				'other_seo_product_breadcrumbs' => !empty($this->request->post['other_seo_product_breadcrumbs']) ? '1' : '0',
				'other_seo_router'         => !empty($this->request->post['other_seo_router']) ? '1' : '0',
				'other_seo_url_product'    => in_array($this->request->post['other_seo_url_product'] ?? '', ['short', 'category', 'manufacturer'], true) ? $this->request->post['other_seo_url_product'] : 'short',
				'other_seo_url_language'   => !empty($this->request->post['other_seo_url_language']) ? '1' : '0',
				'other_seo_url_suffix'     => ($this->request->post['other_seo_url_suffix'] ?? '') == '.html' ? '.html' : '',
				'other_seo_url_slash'      => !empty($this->request->post['other_seo_url_slash']) ? '1' : '0',
				'other_seo_url_redirect'   => !empty($this->request->post['other_seo_url_redirect']) ? '1' : '0',
				'other_seo_redirect'       => !empty($this->request->post['other_seo_redirect']) ? '1' : '0',
				'other_seo_not_found'      => !empty($this->request->post['other_seo_not_found']) ? '1' : '0',
				'other_seo_url_history'    => !empty($this->request->post['other_seo_url_history']) ? '1' : '0'
			]);
			$this->model_extension_ocn_seo_kit_settings_history->record(self::HISTORY_KIND, 0, $before, self::HISTORY_SOURCE);

			$this->clearSitemap();

			$json['success'] = $this->language->get('text_success');
			if (($this->request->post['intent'] ?? '') === 'save_close') {
				$json['redirect'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=other', true);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function settingsHistory(): void {
		$this->load->model('extension/ocn_seo/kit/settings_history');
		$this->model_extension_ocn_seo_kit_settings_history->handle(self::HISTORY_KIND, self::HISTORY_SOURCE + [
			'write' => function (array $settings, int $id): void {
				$this->load->model('setting/setting');
				$this->model_setting_setting->editSetting('other_seo', $settings, $id);
				$this->clearSitemap();
			}
		]);
	}

	public function release(): void {
		$this->load->model('extension/ocn_seo/kit/version');
		$this->model_extension_ocn_seo_kit_version->endpoint(self::ROUTE);
	}

	/**
	 * Redirect table: list, save, delete, import, export by the action parameter. The table
	 * has its own controller; the requests come here, the route the user group may open.
	 *
	 * @return void
	 */
	public function redirect(): void {
		$action = $this->request->get['action'] ?? 'list';
		$token = $this->session->data['user_token'] ?? '';
		if (!$token || ($this->request->get['user_token'] ?? '') !== $token || !$this->user->hasPermission('access', self::ROUTE)) {
			return;
		}

		if (in_array($action, ['list', 'save', 'delete', 'import', 'export', 'log', 'logDelete'], true)) {
			$this->load->controller('extension/ocn_seo/event/redirect.' . $action);
		}
	}

	/**
	 * Items without a keyword, for AJAX.
	 *
	 * @return void
	 */
	public function missing(): void {
		$this->load->language('extension/ocn_seo/other/seo');

		$this->response->setOutput($this->getMissingList());
	}

	/**
	 * Get Missing List
	 *
	 * @return string
	 */
	private function getMissingList(): string {
		$this->load->model('extension/ocn_seo/other/seo');

		$data['entities'] = [];

		foreach ($this->getPackageConfig()['ocn_seo_entities'] as $code => $entity) {
			$data['entities'][] = [
				'code'    => $code,
				'name'    => $this->language->get('text_entity_' . $code),
				'missing' => $this->model_extension_ocn_seo_other_seo->getTotalMissing($entity)
			];
		}

		return $this->load->view('extension/ocn_seo/other/seo_missing', $data);
	}

	/**
	 * Fills the empty keywords of the next part of the items, for AJAX.
	 * Answers with next: the url of the next part, absent when all is done.
	 *
	 * @return void
	 */
	public function generate(): void {
		$this->load->language('extension/ocn_seo/other/seo');

		$json = [];

		$entities = $this->getPackageConfig()['ocn_seo_entities'];

		$code = (string)($this->request->get['entity'] ?? '');
		$start = max(0, (int)($this->request->get['start'] ?? 0));
		$added = max(0, (int)($this->request->get['added'] ?? 0));

		if (!$this->user->hasPermission('modify', 'extension/ocn_seo/other/seo')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (($this->request->post['ocn_risk_ack'] ?? '') !== '1') {
			$json['error'] = $this->language->get('error_generator_risk');
		} elseif (!isset($entities[$code])) {
			$json['error'] = $this->language->get('error_entity');
		}

		if (!$json) {
			$this->load->model('extension/ocn_seo/other/seo');

			$result = $this->model_extension_ocn_seo_other_seo->fillKeywords($entities[$code], $code, $this->getScheme(), $start, self::CHUNK);

			$added += $result['added'];

			if ($result['items'] == self::CHUNK) {
				$json['next'] = str_replace('&amp;', '&', $this->url->link('extension/ocn_seo/other/seo.generate', 'user_token=' . $this->session->data['user_token'] . '&entity=' . $code . '&start=' . ($start + self::CHUNK) . '&added=' . $added));
				$json['text'] = sprintf($this->language->get('text_progress'), $this->language->get('text_entity_' . $code), $start + $result['items'], $added);
			} else {
				$json['success'] = sprintf($this->language->get('text_generated'), $this->language->get('text_entity_' . $code), $added);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Clears the ready sitemap files, for AJAX: the next request makes them anew.
	 *
	 * @return void
	 */
	public function clear(): void {
		$this->load->language('extension/ocn_seo/other/seo');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/ocn_seo/other/seo')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->clearSitemap();

			$json['success'] = $this->language->get('text_cleared');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Clear Sitemap
	 *
	 * @return void
	 */
	private function clearSitemap(): void {
		foreach (glob(DIR_CACHE . 'ocn_seo/sitemap.*.xml') ?: [] as $file) {
			@unlink($file);
		}
	}

	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/other')) {
			return;
		}

		$this->load->model('extension/ocn_seo/kit/setup');
		$this->model_extension_ocn_seo_kit_setup->install(self::SETUP);

		$config = $this->getPackageConfig();

		$this->load->model('setting/event');

		foreach ($config['ocn_seo_events'] as $event) {
			$this->model_setting_event->deleteEventByCode($event['code']);
			$this->model_setting_event->addEvent($event);
		}

		$this->load->model('setting/startup');

		foreach ($config['ocn_seo_startups'] as $startup) {
			$this->model_setting_startup->deleteStartupByCode($startup['code']);
			$this->model_setting_startup->addStartup($startup);
		}

		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('other_seo', $config['ocn_seo_settings']);
	}

	/**
	 * Uninstall
	 *
	 * @return void
	 */
	public function uninstall(): void {
		if (!$this->user->hasPermission('modify', 'extension/other')) {
			return;
		}

		$this->load->model('extension/ocn_seo/kit/setup');
		$this->model_extension_ocn_seo_kit_setup->uninstall();

		$this->load->model('setting/event');

		$config = $this->getPackageConfig();

		foreach ($config['ocn_seo_events'] as $event) {
			$this->model_setting_event->deleteEventByCode($event['code']);
		}

		$this->load->model('setting/startup');

		foreach ($config['ocn_seo_startups'] as $startup) {
			$this->model_setting_startup->deleteStartupByCode($startup['code']);
		}

		$this->clearSitemap();
	}

	/**
	 * Event before the save action of an item form: fills the empty keywords from the name.
	 * The keyword is free in its store, the core check of the form then passes.
	 * A category gets only its own part, the parent keyword is added by the category model.
	 *
	 * admin/controller/catalog/product.save/before and the like
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function fill(string &$route, array &$args): void {
		if (!$this->config->get('other_seo_status')) {
			return;
		}

		$entities = $this->getPackageConfig()['ocn_seo_entities'];

		$code = '';

		foreach ($entities as $key => $entity) {
			if ($route == $entity['route'] . '.save') {
				$code = $key;

				break;
			}
		}

		if (!$code) {
			return;
		}

		$entity = $entities[$code];

		try {
			$this->fillMetadata($code, $entity);
		} catch (\Throwable $e) {
			// Dispatch a normal OpenCart validation response instead of saving partial data.
			$this->log->write('OCN SEO autofill: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine());
			$route = self::ROUTE . '.metaError';
			return;
		}
		if (!$this->config->get('other_seo_autofill')) {
			return;
		}

		$field = $code . '_seo_url';

		if (empty($this->request->post[$field]) || !is_array($this->request->post[$field])) {
			return;
		}

		// Names by language: a manufacturer has one name for all.
		$names = [];

		if ($entity['description']) {
			foreach ((array)($this->request->post[$code . '_description'] ?? []) as $language_id => $description) {
				$names[(int)$language_id] = (string)($description[$entity['name']] ?? '');
			}
		} else {
			$names[0] = (string)($this->request->post[$entity['name']] ?? '');
		}

		$item_id = (int)($this->request->post[$entity['table'] . '_id'] ?? 0);

		$scheme = $this->getScheme();

		$this->load->model('extension/ocn_seo/other/seo');

		foreach ($this->request->post[$field] as $store_id => $languages) {
			if (!is_array($languages)) {
				continue;
			}

			foreach ($languages as $language_id => $keyword) {
				if (trim((string)$keyword) !== '') {
					continue;
				}

				$slug = Translit::slug($this->model_extension_ocn_seo_other_seo->getName($names, (int)$language_id), $scheme);

				// No name or a name of other letters: the form asks for the keyword as before.
				if ($slug !== '') {
					$this->request->post[$field][$store_id][$language_id] = $this->model_extension_ocn_seo_other_seo->getFreeKeyword($slug, (int)$store_id, $entity['key'], $item_id);
				}
			}
		}
	}

	/**
	 * Routes or parameters typed with commas, spaces or on lines, kept comma separated.
	 *
	 * @param string $key post field
	 *
	 * @return string
	 */
	private function getList(string $key): string {
		$items = preg_split('/[\s,]+/', html_entity_decode((string)($this->request->post[$key] ?? ''), ENT_QUOTES, 'UTF-8')) ?: [];

		$items = array_filter($items, fn(string $item): bool => (bool)preg_match('/^[a-zA-Z0-9_\/.|-]+\*?$/', $item));

		return implode(', ', array_unique($items));
	}

	/**
	 * Generate a single segment or review and apply the requested catalog selection.
	 *
	 * @return void
	 */
	public function generator(): void {
		$this->load->language('extension/ocn_seo/other/seo');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$post = $this->request->post;
		$token = $this->session->data['user_token'] ?? '';
		$code = $post['code'] ?? '';
		$action = $post['action'] ?? '';
		try {
			if (!$token || $token !== ($this->request->get['user_token'] ?? null) || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST'
				|| !in_array($code, ['product', 'category'], true) || !$this->config->get('other_seo_status')
				|| !$this->user->hasPermission('access', self::ROUTE) || !$this->user->hasPermission('modify', self::ROUTE)
				|| !$this->user->hasPermission('access', 'catalog/' . $code) || !$this->user->hasPermission('modify', 'catalog/' . $code)) {
				throw new \RuntimeException('error_generator_permission');
			}
			$number = static function ($value): int {
				if (!is_string($value) || !ctype_digit($value) || strlen($value) > 10) {
					throw new \RuntimeException('error_generator_filter');
				}
				return (int)$value;
			};
			$store = $number($post['store_id'] ?? null);
			$language = $number($post['language_id'] ?? null);
			$this->load->model('extension/ocn_seo/other/generator');
			$model = $this->model_extension_ocn_seo_other_generator;
			$scheme = $this->getScheme();
			if ($action === 'keyword') {
				$name = $post['name'] ?? '';
				if (!is_string($name) || $name === '' || mb_strlen($name, 'UTF-8') > 1024) {
					throw new \RuntimeException('error_generator_filter');
				}
				$keyword = $model->keyword($code, $number($post['id'] ?? '0'), $name, $store, $language, $scheme);
				if ($keyword === '') {
					throw new \RuntimeException('error_generator_filter');
				}
				$json = ['keyword' => $keyword];
			} else {
				$ids = $post['ids'] ?? [];
				if (!in_array($action, ['preview', 'apply'], true) || !is_array($ids) || count($ids) > 500
					|| !in_array($post['missing'] ?? '', ['0', '1'], true) || !is_string($post['search'] ?? '')) {
					throw new \RuntimeException('error_generator_filter');
				}
				$category = $number($post['category_id'] ?? '0');
				if ($category && !$this->user->hasPermission('access', 'catalog/category')) {
					throw new \RuntimeException('error_generator_permission');
				}
				$options = ['code' => $code, 'store_id' => $store, 'language_id' => $language, 'category_id' => $category,
					'search' => html_entity_decode($post['search'] ?? '', ENT_QUOTES, 'UTF-8'), 'missing' => $post['missing'] === '1',
					'ids' => array_map($number, $ids), 'page' => $number($post['page'] ?? '1')];
				if ($action === 'apply') {
					if (($post['ocn_risk_ack'] ?? '') !== '1') {
						throw new \RuntimeException('error_generator_risk');
					}
					$review = $this->session->data['ocn_seo_review'] ?? [];
					unset($this->session->data['ocn_seo_review']);
					if (!$review || ($post['ticket'] ?? '') !== $review[0] || $review[1] < time() || $review[2] !== $this->user->getId()) {
						throw new \RuntimeException('error_generator_stale');
					}
					$result = $model->plan($options, $scheme, true, $review[3]);
					$this->clearSitemap();
					$this->cache->delete('seo_url');
					$json = ['success' => $this->language->get('text_generator_done'), 'changed' => $result['changed']];
				} else {
					$json = $model->plan($options, $scheme);
					$json['ticket'] = bin2hex(random_bytes(24));
					$this->session->data['ocn_seo_review'] = [$json['ticket'], time() + 600, $this->user->getId(), $json['fingerprint']];
					unset($json['fingerprint']);
				}
			}
		} catch (\Throwable $e) {
			$key = preg_match('/^error_generator_[a-z]+$/D', $e->getMessage()) ? $e->getMessage() : 'error_generator_save';
			$json = ['error' => $this->language->get($key)];
		}
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function getScheme(): string {
		$scheme = $this->config->get('other_seo_translit');
		return in_array($scheme, self::SCHEMES, true) ? $scheme : 'simple';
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

	private function fillMetadata(string $type, array $entity): void {
		$post = $this->request->post;
		$brand = $type === 'manufacturer';
		if ($brand && (!$this->config->get('other_seo_fields') || empty($post['ocn_seo_form']))) {
			return;
		}
		$key = $brand ? 'ocn_seo_description' : $entity['description'];
		if (empty($post[$key]) || !is_array($post[$key]) || empty($post[$type . '_store'])
			|| !is_array($post[$type . '_store']) || !$this->user->hasPermission('modify', $entity['route'])) {
			return;
		}
		$stores = array_filter($post[$type . '_store'], static fn($id) => is_scalar($id) && ctype_digit((string)$id));
		if (!$stores) {
			return;
		}
		$this->load->model('extension/ocn_seo/other/meta_batch');
		$options = ['type' => $type, 'store_id' => min(array_map('intval', $stores)), 'model' => $post['model'] ?? '', 'name' => $post['name'] ?? ''];
		foreach ($post[$key] as $language => $row) {
			if (!is_array($row) || !ctype_digit((string)$language)) {
				continue;
			}
			$options['language_id'] = (int)$language;
			// Only manufacturers store all three fields together. Other native models own title and description.
			$has_h1 = $this->config->get('other_seo_fields') && !empty($post['ocn_seo_form'])
				&& isset($post['ocn_seo_description'][$language]['meta_h1']);
			if ($has_h1) {
				$row['meta_h1'] = $post['ocn_seo_description'][$language]['meta_h1'];
			}
			$filled = $this->model_extension_ocn_seo_other_meta_batch->fillMissing($options, $row);
			if (!$brand) {
				if ($has_h1) {
					$this->request->post['ocn_seo_description'][$language]['meta_h1'] = $filled['meta_h1'];
				}
				unset($filled['meta_h1']);
			}
			$this->request->post[$key][$language] = $filled;
		}
	}

	public function metaError(): void {
		$this->load->language('extension/ocn_seo/other/audit');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('meta_too_long')]]));
	}

	public function metaBatch(): void {
		$this->load->language('extension/ocn_seo/other/audit');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$post = $this->request->post;
		$token = $this->session->data['user_token'] ?? '';
		try {
			if (!$token || ($this->request->get['user_token'] ?? '') !== $token || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST'
				|| !$this->user->hasPermission('access', self::ROUTE) || !$this->user->hasPermission('modify', self::ROUTE)) {
				throw new \RuntimeException('error_meta_permission');
			}

			$mode = $post['mode'] ?? '';
			if (in_array($mode, ['apply', 'rollback'], true) && ($post['ocn_risk_ack'] ?? '') !== '1') {
				throw new \RuntimeException('error_meta_risk');
			}
			if (!in_array($mode, ['preview', 'apply', 'history', 'rollback', 'loadTemplate', 'saveTemplate'], true)) {
				throw new \RuntimeException('error_meta_filter');
			}
			foreach (['store_id', 'language_id', 'page', 'batch_id'] as $key) {
				if (!is_string($post[$key] ?? null) || !preg_match('/^[0-9]{1,9}$/D', $post[$key])) {
					throw new \RuntimeException('error_meta_filter');
				}
			}
			$store = (int)$post['store_id'];
			$language = (int)$post['language_id'];
			$this->load->model('setting/store');
			$this->load->model('localisation/language');
			if (($store && !$this->model_setting_store->getStore($store)) || empty($this->model_localisation_language->getLanguage($language)['status'])) {
				throw new \RuntimeException('error_meta_filter');
			}
			$this->load->model('extension/ocn_seo/other/meta_batch');
			$model = $this->model_extension_ocn_seo_other_meta_batch;
			if ($mode === 'rollback') {
				$data = $model->rollback((int)$post['batch_id'], $store, $language);
			} elseif ($mode === 'history') {
				$data = ['batches' => $model->history($store, $language)];
			} else {
				$options = ['store_id' => $store, 'language_id' => $language, 'page' => max(1, (int)$post['page'])];
				foreach (['type', 'field', 'title_template', 'description_template'] as $key) {
					if (!is_string($post[$key] ?? null) || strlen($post[$key]) > 2048) {
						throw new \RuntimeException('error_meta_filter');
					}
					$options[$key] = html_entity_decode($post[$key], ENT_QUOTES, 'UTF-8');
				}
				if (isset($post['h1_template'])) {
					if (!is_string($post['h1_template']) || strlen($post['h1_template']) > 2048) {
						throw new \RuntimeException('error_meta_template');
					}
					$options['h1_template'] = html_entity_decode($post['h1_template'], ENT_QUOTES, 'UTF-8');
				}
				$h1 = in_array($options['field'], ['h1', 'title_h1', 'description_h1', 'all'], true);
				if ($h1 && $mode !== 'loadTemplate' && !$this->config->get('other_seo_fields')) {
					throw new \RuntimeException('error_meta_fields');
				}
				if ($mode === 'loadTemplate' || $mode === 'saveTemplate') {
					$options['auto'] = ($post['auto'] ?? '') === '1' ? 1 : 0;
					$template = $mode === 'loadTemplate' ? $model->getTemplate($store, $language, $options['type']) : $model->saveTemplate($options);
					$this->response->setOutput(json_encode(['template' => $template], JSON_INVALID_UTF8_SUBSTITUTE));
					return;
				}
				if ($mode === 'preview') {
					$data = $model->preview($options);
					$data['columns'] = [];
					foreach (['title' => 'Title', 'description' => 'Description', 'h1' => 'H1'] as $column => $label) {
						if ($options['field'] === 'all' || ($column !== 'h1' && $options['field'] === 'both')
							|| in_array($column, explode('_', $options['field']), true)) {
							$data['columns'][$column] = $label;
						}
					}
					$data['pages'] = (int)ceil($data['total'] / $data['limit']);
				} else {
					if (!is_string($post['ticket'] ?? null) || !$post['ticket']) {
						throw new \RuntimeException('error_meta_stale');
					}
					$data = $model->apply($options, $post['ticket']);
					$this->clearMetaCache();
				}
			}
			if ($mode === 'rollback') {
				$this->clearMetaCache();
			}
			foreach (['items', 'batches'] as $key) {
				foreach ($data[$key] ?? [] as $i => $row) {
					$data[$key][$i]['kind'] = $this->language->get($row['type'] === 'all' ? 'meta_all' : 'audit_' . $row['type']);
				}
			}
			$data['mode'] = $mode;
			$json = ['html' => $this->load->view('extension/ocn_seo/other/meta_batch', $data)];
		} catch (\Throwable $e) {
			$key = $e->getMessage();
			if (!in_array($key, ['error_meta_risk', 'error_meta_permission', 'error_meta_filter', 'error_meta_template', 'error_meta_stale', 'error_meta_limit', 'error_meta_id', 'error_meta_fields'], true)) {
				$key = 'error_meta_database';
				$this->log->write('OCN SEO batch: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine());
			}
			$json = ['error' => $this->language->get($key)];
		}
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}

	private function clearMetaCache(): void {
		foreach (['product', 'category', 'manufacturer', 'information', 'article', 'topic'] as $type) {
			$this->cache->delete($type);
		}
	}

	/** Explicit diagnostics and category map actions. Opening settings never scans the catalogue. */
	public function audit(): void {
		$this->load->language('extension/ocn_seo/other/audit');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$token = $this->session->data['user_token'] ?? '';
		$post = $this->request->post;
		$json = ['error' => $this->language->get('audit_error')];
		try {
			$filters = ['', 'missing_url', 'missing_title', 'missing_description', 'missing_h1', 'duplicate_url', 'duplicate_title', 'duplicate_description', 'duplicate_h1', 'links', 'links_http', 'consent', 'map_show', 'map_start', 'map_apply', 'map_undo', 'map_cancel', 'page_markup', 'redirect_trace'];
			$filter = $post['filter'] ?? '';
			if (!$token || ($this->request->get['user_token'] ?? '') !== $token || ($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST'
				|| !$this->user->hasPermission('access', self::ROUTE) || !in_array($filter, $filters, true)) {
				throw new \InvalidArgumentException();
			}
			foreach (['store_id', 'language_id', 'page'] as $field) {
				if (!is_string($post[$field] ?? null) || !preg_match('/^[0-9]{1,9}$/D', $post[$field])) {
					throw new \InvalidArgumentException();
				}
			}
			$store = (int)$post['store_id'];
			$language = (int)$post['language_id'];
			$page = max(1, (int)$post['page']);
			$limit = 25;
			$offset = ($page - 1) * $limit;
			$this->load->model('setting/store');
			$this->load->model('localisation/language');
			$lang = $this->model_localisation_language->getLanguage($language);
			if (($store && !$this->model_setting_store->getStore($store)) || !$lang || ($filter !== 'consent' && empty($lang['status']))) {
				throw new \InvalidArgumentException();
			}
			if (in_array($filter, ['page_markup', 'redirect_trace'], true)) {
				$this->response->setOutput(json_encode($this->pageAudit($filter, $store), JSON_INVALID_UTF8_SUBSTITUTE));
				return;
			}
			if ($filter === 'consent' || str_starts_with($filter, 'map_')) {
				$data = $this->auditTools($filter, $store, $language, $token);
				$data['language_name'] = $lang['code'];
				$this->response->setOutput(json_encode(['html'=>$this->load->view('extension/ocn_seo/other/audit_tools', $data)], JSON_INVALID_UTF8_SUBSTITUTE));
				return;
			}
			$http = $filter === 'links_http';
			if ($http && !$this->user->hasPermission('modify', self::ROUTE)) throw new \InvalidArgumentException();
			if ($http) {
				$limit = 5;
				$offset = ($page - 1) * $limit;
			}
			$links = $filter === 'links' || $http;
			if ($links) {
				$this->load->model('extension/ocn_seo/other/link_audit');
				try {
					$data = $this->model_extension_ocn_seo_other_link_audit->scan($store, $language, $limit, $offset, $http);
				} catch (\InvalidArgumentException $e) {
					if (!$http) throw $e;
					$this->response->setOutput(json_encode(['error'=>$this->language->get('audit_http_unavailable')]));
					return;
				}
			} else {
				$this->load->model('extension/ocn_seo/other/diagnostics');
				$data = $this->model_extension_ocn_seo_other_diagnostics->scan($store, $language, $limit, $filter, $offset);
			}
			$entities = $this->getPackageConfig()['ocn_seo_entities'];
			foreach ($data['issues'] as &$item) {
				$type = $item['type'];
				$route = $type === 'menu' ? 'extension/ocn_menu_builder/module/menu_builder' : $entities[$type]['route'];
				if ($http) $item['local_label'] = $this->language->get('audit_' . ($item['local'] ?: 'available'));
				$item['label'] = $this->language->get('audit_' . ($links ? $item['reason'] : $item['issue']));
				$item['kind'] = $this->language->get('audit_' . $type);
				$item['name'] = html_entity_decode($item['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				if (isset($item['fallback'])) {
					$item['value'] = html_entity_decode($item['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				}
				if ($this->user->hasPermission('access', $route)) {
					if ($type === 'menu') {
						$item['edit'] = $this->url->link($route, 'user_token=' . $token . ($item['id'] ? '&module_id=' . (int)$item['id'] : ''), true);
						continue;
					}
					$item['edit'] = $this->url->link($route . '.form', 'user_token=' . $token . '&' . $type . '_id=' . (int)$item['id'], true);
				}
			}
			unset($item);
			$data['language_name'] = $lang['code'];
			$data['links_mode'] = $links;
			$data['filter'] = $filter;
			$data['page'] = $page;
			$data['pages'] = max(1, (int)ceil($data['total'] / $limit));
			$data['labels'] = [];
			foreach ($data['counts'] ?? [] as $key => $count) {
				$data['labels'][$key] = $this->language->get('audit_' . $key);
			}
			$json = ['html' => $this->load->view('extension/ocn_seo/other/audit', $data)];
		} catch (\InvalidArgumentException) {
			// Invalid request or inaccessible selection.
		} catch (\Throwable $e) {
			$this->log->write('OCN SEO audit failed: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine());
		}
		$this->response->setOutput(json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE));
	}
	private function auditTools(string $filter, int $store, int $language, string $token): array {
		$post = $this->request->post;
		if ($filter === 'consent') {
			if (!$this->user->hasPermission('access', 'catalog/information')) throw new \InvalidArgumentException();
			$this->load->model('extension/ocn_seo/other/consent_audit');
			$data = $this->model_extension_ocn_seo_other_consent_audit->scan($store, $language);
			$route = 'extension/ocn_translate/other/translate';
			$source = 0;
			foreach ($this->model_localisation_language->getLanguages() as $entry) {
				if ((int)$entry['language_id'] !== $language && (!$source || $entry['code'] === $data['source'])) $source = (int)$entry['language_id'];
			}
			$this->load->model('setting/extension');
			$translate = $source && $this->user->hasPermission('access', $route)
				&& ($this->model_setting_extension->getExtensionByCode('other', 'translate')['extension'] ?? '') === 'ocn_translate';
			foreach ($data['rows'] as &$row) {
				$row['label'] = $this->language->get('audit_' . $row['key']);
				$row['status'] = $this->language->get('audit_' . $row['state']);
				if ($row['id']) {
					$row['edit'] = $this->url->link('catalog/information.form', "user_token=$token&information_id={$row['id']}", true);
					if ($translate && $row['state'] === 'untranslated') {
						$row['translate'] = $this->url->link($route, "user_token=$token&kind={$row['kind']}&source=$source&target=$language&store=$store&missing=0&q={$row['id']}", true);
					}
				}
			}
			unset($row);
			return ['consent'=>true] + $data;
		}
		if (!$this->user->hasPermission('modify', self::ROUTE) || !$this->user->hasPermission('modify', 'catalog/category')
			|| !$this->user->hasPermission('access', 'catalog/category') || ($filter !== 'map_show' && ($post['ocn_risk_ack'] ?? '') !== '1')
			|| !is_string($post['ticket'] ?? '') || !is_string($post['category'] ?? '')) throw new \InvalidArgumentException();
		$this->load->model('extension/ocn_seo/other/category_map');
		$data = $this->model_extension_ocn_seo_other_category_map->run($filter, $store, $language, (int)($post['category'] ?? 0), $post['ticket'] ?? '');
		$data['message'] = $this->language->get('audit_map_' . $data['state']);
		if ($data['state'] === 'waiting') $data['edit'] = $this->url->link('catalog/category.form', "user_token=$token&category_id={$data['category']}", true);
		return $data;
	}

	private function pageAudit(string $mode, int $store): array {
		$url = $this->request->post['url'] ?? '';
		$markup = $this->request->post['markup'] ?? '';
		if (!is_string($url) || !is_string($markup)) {
			throw new \InvalidArgumentException();
		}
		$url = htmlspecialchars_decode($url, ENT_COMPAT);
		$this->load->model('extension/ocn_seo/other/page_audit');
		$model = $this->model_extension_ocn_seo_other_page_audit;
		if ($mode === 'page_markup') {
			$data['checks'] = $model->markup($url, htmlspecialchars_decode($markup, ENT_COMPAT));
			foreach ($data['checks'] as &$check) {
				$check['label'] = $this->language->get('audit_page_' . $check['label']);
				$check['status'] = $this->language->get('audit_page_' . $check['status']);
			}
			unset($check);
		} else {
			$root = $store ? (string)$this->model_setting_store->getStore($store)['url'] : HTTP_CATALOG;
			$data = $model->redirects($url, $root);
			$data['status'] = $this->language->get('audit_page_' . $data['status']);
		}
		return ['html' => $this->load->view('extension/ocn_seo/other/page_audit', $data)];
	}
}
