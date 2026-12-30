<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Other;

use Opencart\Extension\OcnSeo\System\Library\Redirect;
require_once dirname(__DIR__, 3) . '/system/library/redirect.php';

/** One pending operation per shop/language in this administrator's session. */
class CategoryMap extends \Opencart\System\Engine\Model {
	public function run(string $mode, int $store, int $language, int $category, string $ticket): array {
		$key = "$store:$language";
		$group = $this->session->data['ocn_seo_maps'][$key] ?? [];
		if ($mode === 'map_start') {
			if ($group || $category <= 0) throw new \InvalidArgumentException();
			foreach (['config_seo_url','other_seo_status','other_seo_router','other_seo_url_history','other_seo_url_redirect'] as $flag) {
				if (!$this->config->get($flag)) return ['state'=>'disabled'];
			}
			$p = DB_PREFIX;
			if (!$this->db->query("SELECT 1 FROM `{$p}category_to_store` WHERE category_id=$category AND store_id=$store")->num_rows) {
				throw new \InvalidArgumentException();
			}
			Redirect::install($this->db, $this->cache);
			$group = ['category'=>$category, 'state'=>'waiting', 'ticket'=>bin2hex(random_bytes(16))];
		} elseif ($mode !== 'map_show') {
			if (!$group || !hash_equals($group['ticket'], $ticket)) throw new \InvalidArgumentException();
			if ($mode === 'map_cancel') {
				unset($this->session->data['ocn_seo_maps'][$key]);
				return ['state'=>'empty'];
			}
			if ($mode === 'map_apply' && $group['state'] === 'preview') {
				$group['rows'] = $this->apply($store, $language, $group['rows']);
				$group['state'] = 'applied';
				$group['ticket'] = bin2hex(random_bytes(16));
			} elseif ($mode === 'map_undo' && $group['state'] === 'applied') {
				$skipped = $this->undo($store, $language, $group['rows']);
				unset($this->session->data['ocn_seo_maps'][$key]);
				return ['state'=>'undone', 'skipped'=>$skipped];
			} else {
				throw new \InvalidArgumentException();
			}
		}
		if (!$group) return ['state'=>'empty'];
		$this->session->data['ocn_seo_maps'][$key] = $group;
		if ($group['state'] === 'preview') {
			$group['rows'] = $this->validate($store, $language, $group['rows']);
			$group['blocked'] = in_array(false, array_column($group['rows'], 'valid'), true);
		}
		return $group;
	}

	/** Direct links to live, unique category paths only. No history-to-history edges. */
	public function validate(int $store, int $language, array $rows, bool $lock = false): array {
		$p = DB_PREFIX;
		$scope = "store_id=$store AND language_id=$language";
		$suffix = $lock ? ' FOR UPDATE' : '';
		$seen = [];
		foreach ($rows as &$row) {
			$old = $this->db->escape($row['from']);
			$new = $this->db->escape($row['to']);
			$path = $this->db->escape($row['path']);
			$id = (int)$row['id'];
			$fold = mb_strtolower($row['from']);
			$row['valid'] = false;
			if (!$id || !$old || !$new || $fold === mb_strtolower($row['to']) || isset($seen[$fold])) continue;
			$seen[$fold] = true;
			$live = $this->db->query("SELECT `key`, value, keyword FROM `{$p}seo_url` WHERE $scope
				AND (keyword IN ('$old','$new') OR (`key`='path' AND value='$path'))$suffix")->rows;
			if (count($live) !== 1 || $live[0]['keyword'] !== $row['to'] || $live[0]['key'] !== 'path' || $live[0]['value'] !== $row['path']) continue;
			if ($this->db->query("SELECT 1 FROM `{$p}ocn_seo_url_history` WHERE $scope AND keyword='$old'$suffix")->num_rows) continue;
			$target = $this->db->query("SELECT c.category_id FROM `{$p}category` c JOIN `{$p}category_to_store` s ON s.category_id=c.category_id AND s.store_id=$store
				JOIN `{$p}category_description` d ON d.category_id=c.category_id AND d.language_id=$language
				WHERE c.category_id=$id AND c.status=1 AND TRIM(d.name)<>''$suffix")->num_rows;
			$parts = $this->db->query("SELECT path_id FROM `{$p}category_path` WHERE category_id=$id ORDER BY level$suffix")->rows;
			$row['valid'] = $target && implode('_', array_column($parts, 'path_id')) === $row['path'];
		}
		unset($row);
		return $rows;
	}

	private function apply(int $store, int $language, array $rows): array {
		$table = DB_PREFIX . 'ocn_seo_url_history';
		$this->db->query('START TRANSACTION');
		try {
			$rows = $this->validate($store, $language, $rows, true);
			if (!$rows || in_array(false, array_column($rows, 'valid'), true)) throw new \InvalidArgumentException();
			$date = $this->db->query('SELECT NOW() AS stamp')->row['stamp'];
			foreach ($rows as &$row) {
				$old = $this->db->escape($row['from']);
				$path = $this->db->escape($row['path']);
				$this->db->query("INSERT INTO `$table` (store_id,language_id,keyword,`key`,value,date_added) VALUES ($store,$language,'$old','path','$path','$date')");
				$row['date'] = $date;
			}
			unset($row);
			$this->db->query('COMMIT');
			return $rows;
		} catch (\Throwable $e) {
			$this->db->query('ROLLBACK');
			throw $e;
		}
	}

	private function undo(int $store, int $language, array $rows): int {
		$table = DB_PREFIX . 'ocn_seo_url_history';
		$skipped = 0;
		$this->db->query('START TRANSACTION');
		try {
			foreach ($rows as $row) {
				$old = $this->db->escape($row['from']);
				$path = $this->db->escape($row['path']);
				$date = $this->db->escape($row['date']);
				$this->db->query("DELETE FROM `$table` WHERE store_id=$store AND language_id=$language AND BINARY keyword='$old' AND `key`='path' AND value='$path' AND date_added='$date'");
				if (!$this->db->countAffected()) $skipped++;
			}
			$this->db->query('COMMIT');
			return $skipped;
		} catch (\Throwable $e) {
			$this->db->query('ROLLBACK');
			throw $e;
		}
	}
}
