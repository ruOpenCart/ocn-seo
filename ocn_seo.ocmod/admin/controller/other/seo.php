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
	/**
	 * Items filled by one bulk request.
	 */
	private const CHUNK = 100;

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/ocn_seo/other/seo');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=other')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/ocn_seo/other/seo', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('extension/ocn_seo/other/seo.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=other');
		$data['missing'] = $this->url->link('extension/ocn_seo/other/seo.missing', 'user_token=' . $this->session->data['user_token']);
		$data['generate'] = $this->url->link('extension/ocn_seo/other/seo.generate', 'user_token=' . $this->session->data['user_token']);

		$data['other_seo_status'] = $this->config->get('other_seo_status');
		$data['other_seo_autofill'] = $this->config->get('other_seo_autofill');
		$data['other_seo_translit'] = $this->config->get('other_seo_translit') == 'gost' ? 'gost' : 'simple';

		$example = $this->language->get('text_example_name');

		$data['schemes'] = [];

		foreach (['simple', 'gost'] as $scheme) {
			$data['schemes'][] = [
				'value' => $scheme,
				'text'  => sprintf($this->language->get('text_translit_' . $scheme), Translit::slug($example, $scheme))
			];
		}

		$data['seo_url'] = $this->config->get('config_seo_url');
		$data['setting'] = $this->url->link('setting/setting', 'user_token=' . $this->session->data['user_token']);

		$data['missing_list'] = $this->getMissingList();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/ocn_seo/other/seo', $data));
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
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('other_seo', [
				'other_seo_status'   => !empty($this->request->post['other_seo_status']) ? '1' : '0',
				'other_seo_autofill' => !empty($this->request->post['other_seo_autofill']) ? '1' : '0',
				'other_seo_translit' => ($this->request->post['other_seo_translit'] ?? '') == 'gost' ? 'gost' : 'simple'
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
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
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/other')) {
			return;
		}

		$config = $this->getPackageConfig();

		$this->load->model('setting/event');

		foreach ($config['ocn_seo_events'] as $event) {
			$this->model_setting_event->deleteEventByCode($event['code']);
			$this->model_setting_event->addEvent($event);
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

		$this->load->model('setting/event');

		foreach ($this->getPackageConfig()['ocn_seo_events'] as $event) {
			$this->model_setting_event->deleteEventByCode($event['code']);
		}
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
		if (!$this->config->get('other_seo_status') || !$this->config->get('other_seo_autofill')) {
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
	 * Get Scheme
	 *
	 * @return string
	 */
	private function getScheme(): string {
		return $this->config->get('other_seo_translit') == 'gost' ? 'gost' : 'simple';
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
