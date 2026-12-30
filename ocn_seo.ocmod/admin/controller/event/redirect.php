<?php
namespace Opencart\Admin\Controller\Extension\OcnSeo\Event;

require_once DIR_EXTENSION . 'ocn_seo/system/library/redirect.php';

use Opencart\Extension\OcnSeo\System\Library\Redirect as Table;

/**
 * Class Redirect
 *
 * Redirect table on the Redirects tab of the SEO settings: list, add and edit, delete,
 * import and export as CSV. The 404 log on its tab: list, delete, clear. Called through extension/ocn_seo/other/seo.redirect, whose
 * permission the user group already has.
 *
 * @package Opencart\Admin\Controller\Extension\OcnSeo\Event
 */
class Redirect extends \Opencart\System\Engine\Controller {
	private function canModify(): bool {
		$token = $this->session->data['user_token'] ?? '';
		return $token && ($this->request->get['user_token'] ?? '') === $token
			&& ($this->request->server['REQUEST_METHOD'] ?? '') === 'POST'
			&& $this->user->hasPermission('modify', 'extension/ocn_seo/other/seo');
	}

	/**
	 * Rows of the list with pagination.
	 *
	 * @return void
	 */
	public function list(): void {
		$this->response->setOutput($this->getList());
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		$this->load->language('extension/ocn_seo/other/seo');

		$this->load->model('extension/ocn_seo/other/redirect');

		$filter = (string)($this->request->get['filter'] ?? '');
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = (int)$this->config->get('config_pagination_admin') ?: 10;

		$data['redirects'] = [];

		foreach ($this->model_extension_ocn_seo_other_redirect->getRedirects(['filter' => $filter, 'start' => ($page - 1) * $limit, 'limit' => $limit]) as $result) {
			$data['redirects'][] = [
				'redirect_id' => (int)$result['redirect_id'],
				'from_url'    => htmlspecialchars((string)$result['from_url'], ENT_QUOTES, 'UTF-8'),
				'to_url'      => htmlspecialchars((string)$result['to_url'], ENT_QUOTES, 'UTF-8'),
				'code'        => (int)$result['code'],
				'status'      => (int)$result['status'],
				'hits'        => (int)$result['hits'],
				'date_used'   => $result['date_used'] ? date($this->language->get('datetime_format'), strtotime((string)$result['date_used'])) : ''
			];
		}

		$total = $this->model_extension_ocn_seo_other_redirect->getTotalRedirects(['filter' => $filter]);

		$url = '&action=list';

		if ($filter !== '') {
			$url .= '&filter=' . urlencode(html_entity_decode($filter, ENT_QUOTES, 'UTF-8'));
		}

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('extension/ocn_seo/other/seo.redirect', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($total, $page * $limit), $total, (int)ceil($total / $limit));

		return $this->load->view('extension/ocn_seo/other/seo_redirect', $data);
	}

	/**
	 * Add or edit a redirect.
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/ocn_seo/other/seo');

		$json = [];

		if (!$this->canModify()) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$redirect_id = (int)($this->request->post['redirect_id'] ?? 0);

		$redirect = $this->getRedirect((string)($this->request->post['from_url'] ?? ''), (string)($this->request->post['to_url'] ?? ''), (int)($this->request->post['code'] ?? 301), !empty($this->request->post['status']));

		if (!$json) {
			$this->load->model('extension/ocn_seo/other/redirect');
			if (isset($redirect['error'])) {
				$json['error'][$redirect['field']] = $redirect['error'];
			} else {
				$redirect_info = $this->model_extension_ocn_seo_other_redirect->getRedirectByFrom($redirect['from_url']);

				if ($redirect_info && (int)$redirect_info['redirect_id'] != $redirect_id) {
					$json['error']['from_url'] = $this->language->get('error_redirect_exists');
				}
			}
		}

		if (!$json) {
			if ($redirect_id) {
				$this->model_extension_ocn_seo_other_redirect->editRedirect($redirect_id, $redirect);
			} else {
				$this->model_extension_ocn_seo_other_redirect->addRedirect($redirect);
			}

			if ($redirect['status']) {
				$this->model_extension_ocn_seo_other_redirect->deleteNotFoundByFrom($redirect['from_url']);
			}

			$json['success'] = $this->language->get('text_redirect_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Delete the selected redirects.
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('extension/ocn_seo/other/seo');

		$json = [];

		if (!$this->canModify()) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (($this->request->post['ocn_risk_ack'] ?? '') !== '1') {
			$json['error'] = $this->language->get('error_generator_risk');
		}

		if (!$json) {
			$this->load->model('extension/ocn_seo/other/redirect');

			foreach ((array)($this->request->post['selected'] ?? []) as $redirect_id) {
				$this->model_extension_ocn_seo_other_redirect->deleteRedirect((int)$redirect_id);
			}

			$json['success'] = $this->language->get('text_redirect_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Import lines "old address;new address;code": a CSV of a spreadsheet, a comma or a tab
	 * also separate. An old address already in the table gets the new one.
	 *
	 * @return void
	 */
	public function import(): void {
		$this->load->language('extension/ocn_seo/other/seo');

		$json = [];

		if (!$this->canModify()) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (($this->request->post['ocn_risk_ack'] ?? '') !== '1') {
			$json['error'] = $this->language->get('error_generator_risk');
		}

		$lines = preg_split('/\r\n|\r|\n/', html_entity_decode((string)($this->request->post['import'] ?? ''), ENT_QUOTES, 'UTF-8')) ?: [];

		if (!$json && !array_filter($lines, fn(string $line): bool => trim($line) !== '')) {
			$json['error'] = $this->language->get('error_import_empty');
		}

		if (!$json) {
			$this->load->model('extension/ocn_seo/other/redirect');

			$added = 0;
			$updated = 0;
			$skipped = [];

			foreach ($lines as $number => $line) {
				$line = trim($line);

				if ($line === '') {
					continue;
				}

				$columns = str_getcsv($line, $this->getSeparator($line), '"', '');

				// A header line of an exported file.
				if ($number == 0 && in_array(mb_strtolower(trim((string)$columns[0], " \xEF\xBB\xBF")), ['from', 'откуда'], true)) {
					continue;
				}

				$redirect = $this->getRedirect((string)$columns[0], (string)($columns[1] ?? ''), (int)($columns[2] ?? 301), true);

				if (isset($redirect['error'])) {
					$skipped[] = $number + 1;

					continue;
				}

				$redirect_info = $this->model_extension_ocn_seo_other_redirect->getRedirectByFrom($redirect['from_url']);

				if ($redirect_info) {
					$this->model_extension_ocn_seo_other_redirect->editRedirect((int)$redirect_info['redirect_id'], ['status' => $redirect_info['status']] + $redirect);

					$updated++;
				} else {
					$this->model_extension_ocn_seo_other_redirect->addRedirect($redirect);

					$added++;
				}

				$this->model_extension_ocn_seo_other_redirect->deleteNotFoundByFrom($redirect['from_url']);
			}

			$json['success'] = sprintf($this->language->get('text_imported'), $added, $updated);

			if ($skipped) {
				$json['success'] .= ' ' . sprintf($this->language->get('text_import_skipped'), implode(', ', array_slice($skipped, 0, 20)) . (count($skipped) > 20 ? '…' : ''));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The table as CSV for a spreadsheet: the old address, the new one, the code, the status,
	 * hits and the last use. Import takes the first three columns back.
	 *
	 * @return void
	 */
	public function export(): void {
		$this->load->model('extension/ocn_seo/other/redirect');

		$output = "\xEF\xBB\xBF" . 'from;to;code;status;hits;date_used' . "\r\n";

		foreach ($this->model_extension_ocn_seo_other_redirect->getRedirects() as $result) {
			$row = [$result['from_url'], $result['to_url'], $result['code'], $result['status'], $result['hits'], (string)$result['date_used']];

			$output .= implode(';', array_map(fn($value): string => preg_match('/[;"\r\n]/', (string)$value) ? '"' . str_replace('"', '""', (string)$value) . '"' : (string)$value, $row)) . "\r\n";
		}

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="redirects-' . date('Y-m-d') . '.csv"');
		$this->response->setOutput($output);
	}

	/**
	 * 404 log with pagination.
	 *
	 * @return void
	 */
	public function log(): void {
		$this->response->setOutput($this->getLog());
	}

	/**
	 * Get Log
	 *
	 * @return string
	 */
	public function getLog(): string {
		$this->load->language('extension/ocn_seo/other/seo');

		$this->load->model('extension/ocn_seo/other/redirect');

		$filter = (string)($this->request->get['filter'] ?? '');
		$sort = ($this->request->get['sort'] ?? '') == 'date_last' ? 'date_last' : 'hits';
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = (int)$this->config->get('config_pagination_admin') ?: 10;

		$data['not_founds'] = [];

		foreach ($this->model_extension_ocn_seo_other_redirect->getNotFounds(['filter' => $filter, 'sort' => $sort, 'start' => ($page - 1) * $limit, 'limit' => $limit]) as $result) {
			$referer = Table::refererOrigin((string)$result['referer']);
			[$path, $query] = array_pad(explode('?', (string)$result['url'], 2), 2, '');
			$href = rtrim(HTTP_CATALOG, '/') . '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));

			$data['not_founds'][] = [
				'not_found_id' => (int)$result['not_found_id'],
				'url'          => htmlspecialchars((string)$result['url'], ENT_QUOTES, 'UTF-8'),
				'href'         => htmlspecialchars($href . ($query !== '' ? '?' . $query : ''), ENT_QUOTES, 'UTF-8'),
				'hits'         => (int)$result['hits'],
				'referer'      => htmlspecialchars($referer, ENT_QUOTES, 'UTF-8'),
				'referer_text' => htmlspecialchars(mb_strlen($referer) > 60 ? mb_substr($referer, 0, 57) . '…' : $referer, ENT_QUOTES, 'UTF-8'),
				'referer_link' => (bool)preg_match('#^https?://#i', $referer),
				'date_last'    => date($this->language->get('datetime_format'), strtotime((string)$result['date_last']))
			];
		}

		$total = $this->model_extension_ocn_seo_other_redirect->getTotalNotFounds(['filter' => $filter]);

		$url = '&action=log';

		if ($filter !== '') {
			$url .= '&filter=' . urlencode(html_entity_decode($filter, ENT_QUOTES, 'UTF-8'));
		}

		$data['sort'] = $sort;
		$data['sort_hits'] = $this->url->link('extension/ocn_seo/other/seo.redirect', 'user_token=' . $this->session->data['user_token'] . $url . '&sort=hits');
		$data['sort_date_last'] = $this->url->link('extension/ocn_seo/other/seo.redirect', 'user_token=' . $this->session->data['user_token'] . $url . '&sort=date_last');

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('extension/ocn_seo/other/seo.redirect', 'user_token=' . $this->session->data['user_token'] . $url . '&sort=' . $sort . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($total, $page * $limit), $total, (int)ceil($total / $limit));

		return $this->load->view('extension/ocn_seo/other/seo_not_found', $data);
	}

	/**
	 * Delete the selected addresses of the log, or all of them.
	 *
	 * @return void
	 */
	public function logDelete(): void {
		$this->load->language('extension/ocn_seo/other/seo');

		$json = [];

		if (!$this->canModify()) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (($this->request->post['ocn_risk_ack'] ?? '') !== '1') {
			$json['error'] = $this->language->get('error_generator_risk');
		}

		if (!$json) {
			$this->load->model('extension/ocn_seo/other/redirect');

			if (!empty($this->request->get['all'])) {
				$this->model_extension_ocn_seo_other_redirect->clearNotFound();
			} else {
				foreach ((array)($this->request->post['selected'] ?? []) as $not_found_id) {
					$this->model_extension_ocn_seo_other_redirect->deleteNotFound((int)$not_found_id);
				}
			}

			$json['success'] = $this->language->get('text_not_found_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * A redirect checked and ready to save, or the error and its field.
	 *
	 * @param string $from_url
	 * @param string $to_url
	 * @param int    $code
	 * @param bool   $status
	 *
	 * @return array<string, mixed>
	 */
	private function getRedirect(string $from_url, string $to_url, int $code, bool $status): array {
		$base = (string)(parse_url(HTTP_CATALOG, PHP_URL_PATH) ?: '/');

		$from = Table::normalize($from_url, $base);
		$to = trim(html_entity_decode($to_url, ENT_QUOTES, 'UTF-8'));

		if ($from === '' || $from === '/' || $from === '/*' || mb_strlen($from) > 1000) {
			return ['field' => 'from_url', 'error' => $this->language->get('error_redirect_from')];
		}

		if ($to === '' || mb_strlen($to) > 1000 || preg_match('/[\s<>"]/u', $to)) {
			return ['field' => 'to_url', 'error' => $this->language->get('error_redirect_to')];
		}

		// A path of the store is kept from its root, a full URL as it is.
		if (!preg_match('#^https?://#i', $to)) {
			$to = '/' . ltrim($to, '/');
		}

		if (!str_ends_with($from, '*') && Table::normalize($to, $base) === $from && !preg_match('#^https?://#i', $to)) {
			return ['field' => 'to_url', 'error' => $this->language->get('error_redirect_loop')];
		}

		return ['from_url' => $from, 'to_url' => $to, 'code' => $code == 302 ? 302 : 301, 'status' => $status];
	}

	/**
	 * Separator of an import line: ; as a spreadsheet saves CSV, else a tab, else a comma.
	 *
	 * @param string $line
	 *
	 * @return string
	 */
	private function getSeparator(string $line): string {
		foreach ([';', "\t", ','] as $separator) {
			if (str_contains($line, $separator)) {
				return $separator;
			}
		}

		return ';';
	}
}
