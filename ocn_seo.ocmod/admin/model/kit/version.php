<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Kit;

use Opencart\System\Library\Extension\OcnSeo\Kit\Package;
use Opencart\System\Library\Extension\OcnSeo\Kit\Release;
use Opencart\System\Library\Extension\OcnSeo\Kit\Risk;
use Opencart\System\Library\Extension\OcnSeo\Kit\Version as SemVer;

require_once DIR_EXTENSION . 'ocn_seo/system/library/kit/package.php';
require_once DIR_EXTENSION . 'ocn_seo/system/library/kit/release.php';
require_once DIR_EXTENSION . 'ocn_seo/system/library/kit/risk.php';

/**
 * "Version" tab of a package editor: product version, compatibility, GitHub releases and in-place update.
 */
class Version extends \Opencart\System\Engine\Model {
	/**
	 * HTML of the version panel. $route is the package editor; its controller exposes
	 * a "release" method that calls endpoint().
	 */
	public function panel(string $route): string {
		$package = Package::current();
		$prefix = 'ocn_seo_version_';
		$this->load->language('extension/ocn_seo/kit/version', rtrim($prefix, '_'));
		$data = [];
		$data['notice_archive'] = (require DIR_EXTENSION . 'ocn_seo/system/library/kit/notice.php')(
			(string)$this->config->get('config_language_admin'), null, '', true
		);

		foreach ($this->language->all() as $key => $value) {
			if (str_starts_with($key, $prefix)) {
				$data[substr($key, strlen($prefix))] = $value;
			}
		}

		$kit = json_decode((string)@file_get_contents(DIR_EXTENSION . 'ocn_seo/system/library/kit/kit.json'), true);
		$data['name'] = $package->name();
		$data['version'] = $package->version() ?: $package->rawVersion();
		$data['prerelease'] = SemVer::valid($data['version']) && SemVer::prerelease($data['version']);
		$data['kit_version'] = is_string($kit['version'] ?? null) ? $kit['version'] : '';
		// Read the installer record only. The editor does not need any theme files.
		$this->load->model('setting/extension');
		$theme = $this->model_setting_extension->getExtensionByCode('theme', 'ai_simple');
		$data['theme_version'] = '';

		if (!empty($theme['extension'])) {
			$install = $this->model_setting_extension->getInstallByCode($theme['extension']);
			$data['theme_version'] = !empty($install['status']) ? (string)$install['version'] : '';
		}

		$data['check'] = $package->check();
		$data['release'] = $package->release();
		// A private repository may exist before releases are enabled.
		$data['repository'] = $data['release']['repository'] ?? ($package->code() ? 'ruOpenCart/' . str_replace('_', '-', $package->code()) : '');
		$data['url'] = $this->url->link($route . '.release', 'user_token=' . $this->session->data['user_token']);
		$data['documentation'] = 'https://opencart.name' . match ($package->code()) {
			'ocn_backup' => '/projects/ocn/backup/',
			'ocn_admin' => '/build/admin',
			'ocn_exchange' => '/build/exchange',
			default => '/projects/ai-simple/modules/' . str_replace('_', '-', substr($package->code(), 4))
		};
		$data['module_help'] = $package->code() === 'ocn_backup' ? $data['help_backup'] : sprintf($data['help_module'], $data['name']);
		$data['revision'] = (int)@filemtime(DIR_EXTENSION . 'ocn_seo/admin/view/javascript/kit/version.js');

		if ($data['release']) {
			$data['check_actions'] = $this->load->view('extension/ocn_seo/kit/ui_actions', [
				'leading' => '<div role="status" data-ocn-version-status>' . htmlspecialchars($data['text_unchecked'], ENT_QUOTES, 'UTF-8') . '</div>',
				'actions' => '<button type="button" class="btn btn-outline-primary btn-sm" data-ocn-version-check><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> ' . htmlspecialchars($data['button_check'], ENT_QUOTES, 'UTF-8') . '</button>'
			]);
			$data['update_dialog'] = $this->load->view('extension/ocn_seo/kit/ui_dialog', [
				'id' => 'ocn_seo-update-' . bin2hex(random_bytes(5)),
				'title' => $data['button_install'] . ' · ' . $data['name'],
				'close_label' => $data['ui_close'], 'cancel_label' => $data['ui_cancel'],
				'acknowledge' => $data['ui_agree'], 'confirm' => $data['ui_ok'] . ' · ' . $data['button_install']
			]);
		}
		return $this->load->view('extension/ocn_seo/kit/ui_assets') . $this->load->view('extension/ocn_seo/kit/version', $data);
	}

	/** JSON endpoint: POST action=check lists releases, action=apply installs the chosen version. */
	public function endpoint(string $route): void {
		$this->load->language('extension/ocn_seo/kit/version', 'ocn_seo_version');
		$json = ['error' => $this->language->get('ocn_seo_version_error_request')];
		$action = $this->request->post['action'] ?? '';

		if ($this->request->server['REQUEST_METHOD'] === 'POST' && in_array($action, ['check', 'apply'], true) && $this->user->hasPermission('access', $route) && ($action === 'check' || $this->user->hasPermission('modify', $route))) {
			try {
				$json = $this->result($route, $action === 'apply');
			} catch (\Throwable $error) {
				$this->log->write(Package::current()->name() . ' update: ' . $error->getMessage());
				$json = ['error' => $this->language->get($action === 'apply' ? 'ocn_seo_version_error_install' : 'ocn_seo_version_error_check')];
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}

	private function result(string $route, bool $install): array {
		if ($install && !Risk::acknowledged($this->request)) {
			return ['error' => $this->language->get('ocn_seo_version_error_risk')];
		}

		$package = Package::current();
		$config = $package->release();

		if (!$config) {
			return ['error' => $this->language->get('ocn_seo_version_error_source')];
		}

		$current = $package->version();
		$release = new Release($config['repository'], $config['asset']);
		$catalog = $release->catalog();
		$modify = $this->user->hasPermission('modify', $route);
		$writable = false;
		$this->load->model('extension/ocn_seo/kit/update');

		if ($modify && !$catalog['limited']) {
			$writable = $this->model_extension_ocn_seo_kit_update->canUpdate($route);
		}

		$key = 'ocn_seo_releases_' . $package->code();
		$pending = $this->session->data[$key] ?? [];
		unset($this->session->data[$key]);
		$rows = [];
		$allowed = [];

		foreach ($catalog['releases'] as $version => $item) {
			$version = (string)$version;
			$reason = Release::reason($item, $current, $catalog['limited'], $modify, $writable);

			if ($reason === '') {
				$allowed[$version] = [$current, $item['digest']];
			}

			$rows[] = [
				'version' => $version,
				'url' => $item['url'],
				'beta' => $item['beta'],
				'downgrade' => $current !== '' && SemVer::compare($version, $current) < 0,
				'can_update' => $reason === '',
				'reason' => $reason === '' ? '' : $this->language->get('ocn_seo_version_reason_' . $reason)
			];
		}

		if (!$install) {
			$this->session->data[$key] = $allowed;

			// The catalog is sorted by SemVer, newest first. Availability is separate from install permissions.
			$latest = $rows[0]['version'] ?? '';
			$status = match (true) {
				$catalog['limited'], $current === '' => 'text_unavailable',
				$latest === '' => 'text_no_releases',
				SemVer::compare($latest, $current) > 0 => 'text_new',
				default => 'text_latest'
			};
			$summary = sprintf($this->language->get('ocn_seo_version_' . $status), $latest);

			return ['releases' => $rows, 'limited' => $catalog['limited'], 'current' => $current, 'summary' => $summary];
		}

		// Only a version offered by the previous check for the same installed version and digest.
		$version = $this->request->post['version'] ?? '';

		if (!is_string($version) || !isset($allowed[$version]) || ($pending[$version] ?? null) !== $allowed[$version]) {
			return ['error' => $this->language->get('ocn_seo_version_error_stale')];
		}

		$downgrade = SemVer::compare($version, $current) < 0;

		if ($downgrade && ($this->request->post['downgrade'] ?? '') !== '1') {
			return ['error' => $this->language->get('ocn_seo_version_error_request')];
		}

		$file = $release->download($catalog['releases'][$version]);

		try {
			$this->model_extension_ocn_seo_kit_update->apply($route, $file, $version, $current);
		} finally {
			if (is_file($file)) {
				unlink($file);
			}
		}

		return ['version' => $version, 'success' => $this->language->get('ocn_seo_version_text_installed')];
	}
}
