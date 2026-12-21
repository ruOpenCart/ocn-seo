<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Other;

require_once DIR_EXTENSION . 'ocn_seo/system/library/redirect.php';

use Opencart\Extension\OcnSeo\System\Library\Redirect as Table;

/**
 * Class Redirect
 *
 * Redirect table of the store: old address, new address, code, hits.
 *
 * @package Opencart\Admin\Model\Extension\OcnSeo\Other
 */
class Redirect extends \Opencart\System\Engine\Model {
	/**
	 * Constructor
	 *
	 * @param \Opencart\System\Engine\Registry $registry
	 */
	public function __construct(\Opencart\System\Engine\Registry $registry) {
		parent::__construct($registry);

		Table::install($this->db, $this->cache);
	}

	/**
	 * Add Redirect
	 *
	 * @param array<string, mixed> $data from_url, to_url, code, status
	 *
	 * @return int
	 */
	public function addRedirect(array $data): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "ocn_seo_redirect` SET " . $this->getFields($data) . ", `date_added` = NOW()");

		return $this->db->getLastId();
	}

	/**
	 * Edit Redirect
	 *
	 * @param int                  $redirect_id
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	public function editRedirect(int $redirect_id, array $data): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "ocn_seo_redirect` SET " . $this->getFields($data) . " WHERE `redirect_id` = '" . (int)$redirect_id . "'");
	}

	/**
	 * Delete Redirect
	 *
	 * @param int $redirect_id
	 *
	 * @return void
	 */
	public function deleteRedirect(int $redirect_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_redirect` WHERE `redirect_id` = '" . (int)$redirect_id . "'");
	}

	/**
	 * Get Redirect
	 *
	 * @param int $redirect_id
	 *
	 * @return array<string, mixed>
	 */
	public function getRedirect(int $redirect_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "ocn_seo_redirect` WHERE `redirect_id` = '" . (int)$redirect_id . "'")->row;
	}

	/**
	 * Redirect of an old address, letter case aside.
	 *
	 * @param string $from_url
	 *
	 * @return array<string, mixed>
	 */
	public function getRedirectByFrom(string $from_url): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "ocn_seo_redirect` WHERE `from_url` = '" . $this->db->escape($from_url) . "' LIMIT 1")->row;
	}

	/**
	 * Get Redirects
	 *
	 * @param array<string, mixed> $data filter, start, limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getRedirects(array $data = []): array {
		$sql = "SELECT * FROM `" . DB_PREFIX . "ocn_seo_redirect`" . $this->getWhere($data) . " ORDER BY `redirect_id` DESC";

		if (isset($data['start']) || isset($data['limit'])) {
			$sql .= " LIMIT " . max(0, (int)($data['start'] ?? 0)) . "," . max(1, (int)($data['limit'] ?? 20));
		}

		return $this->db->query($sql)->rows;
	}

	/**
	 * Get Total Redirects
	 *
	 * @param array<string, mixed> $data filter
	 *
	 * @return int
	 */
	public function getTotalRedirects(array $data = []): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "ocn_seo_redirect`" . $this->getWhere($data))->row['total'];
	}

	/**
	 * Addresses of the 404 log.
	 *
	 * @param array<string, mixed> $data filter, sort (hits or date_last), start, limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getNotFounds(array $data = []): array {
		$sort = ($data['sort'] ?? '') == 'date_last' ? "`date_last` DESC, `hits` DESC" : "`hits` DESC, `date_last` DESC";

		$sql = "SELECT * FROM `" . DB_PREFIX . "ocn_seo_not_found`" . $this->getNotFoundWhere($data) . " ORDER BY " . $sort;

		if (isset($data['start']) || isset($data['limit'])) {
			$sql .= " LIMIT " . max(0, (int)($data['start'] ?? 0)) . "," . max(1, (int)($data['limit'] ?? 20));
		}

		return $this->db->query($sql)->rows;
	}

	/**
	 * Get Total Not Founds
	 *
	 * @param array<string, mixed> $data filter
	 *
	 * @return int
	 */
	public function getTotalNotFounds(array $data = []): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "ocn_seo_not_found`" . $this->getNotFoundWhere($data))->row['total'];
	}

	/**
	 * Delete Not Found
	 *
	 * @param int $not_found_id
	 *
	 * @return void
	 */
	public function deleteNotFound(int $not_found_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_not_found` WHERE `not_found_id` = '" . (int)$not_found_id . "'");
	}

	/**
	 * Clear Not Found
	 *
	 * @return void
	 */
	public function clearNotFound(): void {
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "ocn_seo_not_found`");
	}

	/**
	 * Addresses of the log a redirect now takes: its path, or all that start so for a * rule.
	 *
	 * @param string $from_url
	 *
	 * @return void
	 */
	public function deleteNotFoundByFrom(string $from_url): void {
		if (str_ends_with($from_url, '*')) {
			$prefix = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_substr($from_url, 0, -1));

			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_not_found` WHERE `url` LIKE '" . $this->db->escape($prefix) . "%'");
		} elseif (str_contains($from_url, '?')) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_not_found` WHERE `url` = '" . $this->db->escape($from_url) . "'");
		} else {
			$path = rtrim($from_url, '/');
			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocn_seo_not_found` WHERE SUBSTRING_INDEX(`url`, '?', 1) IN ('" . $this->db->escape($path) . "', '" . $this->db->escape($path . '/') . "')");
		}
	}

	/**
	 * Filter of the log by a part of the address.
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return string
	 */
	private function getNotFoundWhere(array $data): string {
		$filter = trim((string)($data['filter'] ?? ''));

		if ($filter === '') {
			return '';
		}

		return " WHERE `url` LIKE '" . $this->db->escape('%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $filter) . '%') . "'";
	}

	/**
	 * Filter by a part of the old or the new address.
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return string
	 */
	private function getWhere(array $data): string {
		$filter = trim((string)($data['filter'] ?? ''));

		if ($filter === '') {
			return '';
		}

		$like = $this->db->escape('%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $filter) . '%');

		return " WHERE `from_url` LIKE '" . $like . "' OR `to_url` LIKE '" . $like . "'";
	}

	/**
	 * Get Fields
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return string
	 */
	private function getFields(array $data): string {
		return "`from_url` = '" . $this->db->escape((string)$data['from_url']) . "', `to_url` = '" . $this->db->escape((string)$data['to_url']) . "', `code` = '" . ((int)$data['code'] == 302 ? 302 : 301) . "', `status` = '" . (!empty($data['status']) ? 1 : 0) . "'";
	}
}
