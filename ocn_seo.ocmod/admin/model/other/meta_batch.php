<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Other;

use Opencart\Extension\OcnSeo\System\Library\Fields;
use RuntimeException;

require_once dirname(__DIR__, 3) . '/system/library/fields.php';

class MetaBatch extends \Opencart\System\Engine\Model {
	private const ROUTE = 'extension/ocn_seo/other/seo';
	private const TYPES = ['product', 'category', 'manufacturer', 'article', 'topic', 'information'];
	private const LIMIT = 1000;
	private const PAGE = 30;
	private const HISTORY = 'ocn_seo_meta_batch';

	public function preview(array $options): array {
		return $this->run($options, null);
	}

	public function apply(array $options, string $ticket): array {
		return $this->run($options, $ticket);
	}

	private function allowed(string $route): bool {
		return $this->user->hasPermission('access', $route) && $this->user->hasPermission('modify', $route);
	}

	private function types(string $type): array {
		if (!$this->allowed(self::ROUTE)) {
			throw new RuntimeException('error_meta_permission');
		}
		if ($type !== 'all' && !in_array($type, self::TYPES, true)) {
			throw new RuntimeException('error_meta_filter');
		}
		$types = [];
		foreach (self::TYPES as $key) {
			$route = (in_array($key, ['article', 'topic'], true) ? 'cms/' : 'catalog/') . $key;
			if (($type === 'all' || $type === $key) && $this->allowed($route)) {
				$types[] = $key;
			}
		}
		if (!$types) {
			throw new RuntimeException('error_meta_permission');
		}
		return $types;
	}

	private function templates(array $options, string $type): array {
		$field = $options['field'] ?? '';
		if (!in_array($field, ['title', 'description', 'both'], true)) {
			throw new RuntimeException('error_meta_filter');
		}
		$tags = ['{name}', '{id}', '{store}'];
		if ($type === 'product') {
			$tags[] = '{model}';
		}
		$result = [];
		foreach (['title', 'description'] as $key) {
			if ($field === 'both' || $field === $key) {
				$value = $options[$key . '_template'] ?? '';
				$template = is_string($value) ? $this->plain($value) : '';
				if (!preg_match('/\{(?:name|id)\}/', $template) || mb_strlen($template) > 255
					|| preg_match('/[{}<>\x00-\x1f]/', str_replace($tags, '', $template))) {
					throw new RuntimeException('error_meta_template');
				}
				$result[$key] = $template;
			}
		}
		return $result;
	}

	private function plain(string $value): string {
		return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	}

	private function quote(string $value): string {
		return "'" . $this->db->escape($value) . "'";
	}

	private function engine(string $table): string {
		return $this->db->query('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $this->quote(DB_PREFIX . $table))->row['engine'] ?? '';
	}

	private function table(string $type): string {
		return $type === 'manufacturer' ? 'ocn_seo_description' : $type . '_description';
	}

	// Run DDL before START TRANSACTION. An implicit commit would defeat atomic history and rollback.
	private function prepare(array $types, bool $create): void {
		if ($create && !$this->engine(self::HISTORY)) {
			$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . self::HISTORY . "` (
				batch_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				store_id INT NOT NULL, language_id INT NOT NULL, `type` VARCHAR(16) NOT NULL,
				targets VARCHAR(128) NOT NULL, changed INT NOT NULL, date_added DATETIME NOT NULL,
				rolled_back TINYINT NOT NULL DEFAULT 0, skipped INT NOT NULL DEFAULT 0,
				payload MEDIUMTEXT NOT NULL
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		}
		if ($create && in_array('manufacturer', $types, true) && !$this->engine('ocn_seo_description')) {
			new Fields($this->db);
		}
		foreach ([self::HISTORY, ...array_map([$this, 'table'], $types)] as $table) {
			if (strcasecmp($this->engine($table), 'InnoDB') !== 0) {
				throw new RuntimeException('error_meta_database');
			}
		}
	}

	private function run(array $o, ?string $ticket): array {
		$type = is_string($o['type'] ?? null) ? $o['type'] : '';
		$types = $this->types($type);
		$templates = $this->templates($o, $type);
		$store = filter_var($o['store_id'] ?? '', FILTER_VALIDATE_INT);
		$language = filter_var($o['language_id'] ?? '', FILTER_VALIDATE_INT);
		$page = filter_var($o['page'] ?? 1, FILTER_VALIDATE_INT);
		if ($store === false || $store < 0 || $language < 1 || $page < 1 || $page > ceil(self::LIMIT / self::PAGE)) {
			throw new RuntimeException('error_meta_filter');
		}
		$apply = $ticket !== null;
		if ($apply && !preg_match('/^[a-f0-9]{64}$/D', $ticket)) {
			throw new RuntimeException('error_meta_stale');
		}
		$p = DB_PREFIX;
		$transaction = false;
		try {
			if ($apply) {
				$this->prepare($types, true);
				$this->db->query('START TRANSACTION');
				$transaction = true;
			}
			$lock = $apply ? ' FOR UPDATE' : '';
			$shop = $store ? ($this->db->query("SELECT name FROM `{$p}store` WHERE store_id = $store" . $lock)->row['name'] ?? null) : $this->config->get('config_name');
			if ($shop === null || !$this->db->query("SELECT language_id FROM `{$p}language` WHERE language_id = $language AND status = 1" . $lock)->num_rows) {
				throw new RuntimeException('error_meta_filter');
			}

			$items = $changes = [];
			$hash = hash_init('sha256');
			hash_update($hash, serialize([$store, $language, $type, $types, $templates, $shop, $this->user->getId()]));
			foreach ($types as $key) {
				foreach ($this->rows($key, $store, $language, $lock) as $row) {
					$id = (int)$row['id'];
					$name = $this->plain($row['name']);
					$vars = ['{id}' => (string)$id, '{store}' => $this->plain($shop), '{name}' => $name, '{model}' => $this->plain($row['model'])];
					$fields = [];
					$item = ['type' => $key, 'id' => $id, 'name' => $name];
					foreach (['title', 'description'] as $field) {
						$old = $row['meta_' . $field] ?? '';
						$value = $this->plain($old);
						$item['change_' . $field] = isset($templates[$field]) && $value === '';
						if ($item['change_' . $field]) {
							$value = trim(strtr($templates[$field], $vars));
							$new = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
							if ($value === '' || mb_strlen($new) > 255) {
								throw new RuntimeException('error_meta_template');
							}
							$fields[$field] = [$old, $new];
						}
						$item[$field] = $value;
					}
					if (!$fields) {
						continue;
					}
					if (count($changes) >= self::LIMIT) {
						throw new RuntimeException('error_meta_limit');
					}
					$insert = $key === 'manufacturer' && $row['existing'] === null;
					$changes[] = [$key, $id, $insert, $fields];
					hash_update($hash, serialize([$key, $row, $fields]));
					if (count($changes) > ($page - 1) * self::PAGE && count($items) < self::PAGE) {
						$items[] = $item;
					}
				}
			}

			$digest = hash_final($hash);
			$changed = count($changes);
			if (!$apply) {
				return ['total' => $changed, 'changed' => $changed, 'page' => $page, 'limit' => self::PAGE, 'ticket' => $digest, 'items' => $items];
			}
			if (!$changed || !hash_equals($digest, $ticket)) {
				throw new RuntimeException('error_meta_stale');
			}

			$payload = json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
			if (strlen($payload) > 3000000) {
				throw new RuntimeException('error_meta_limit');
			}
			$targets = '|' . implode('|', array_unique(array_column($changes, 0))) . '|';
			$this->db->query("INSERT INTO `{$p}" . self::HISTORY . "` (store_id, language_id, `type`, targets, changed, date_added, payload)
				VALUES ($store, $language, '$type', '$targets', $changed, NOW(), " . $this->quote($payload) . ')');
			$batch_id = $this->db->getLastId();
			foreach ($changes as [$key, $id, $insert, $fields]) {
				$this->write($key, $id, $language, $insert, $fields, false);
			}
			$this->db->query('COMMIT');
		} catch (\Throwable $e) {
			$this->failure($e, $transaction);
		}
		return compact('batch_id', 'changed');
	}

	/** Use the same visibility rules as Diagnostics and bound the size of each source query. */
	private function rows(string $type, int $store, int $language, string $lock): \Generator {
		$p = DB_PREFIX;
		$id = $type . '_id';
		$name = $type === 'information' ? 'd.title' : 'd.name';
		$model = $type === 'product' ? 'i.model' : "''";
		$filter = ' AND i.status = 1' . ($type === 'product' ? ' AND i.date_available <= NOW()' : '');
		$columns = "d.$id AS existing, d.meta_title, d.meta_description";
		$join = "JOIN `{$p}{$type}_description` d ON d.$id = i.$id AND d.language_id = $language";
		if ($type === 'manufacturer') {
			$name = 'i.name';
			$filter = '';
			$columns = 'NULL AS existing, NULL AS meta_title, NULL AS meta_description';
			$join = '';
			if ($this->engine('ocn_seo_description')) {
				$columns = 'd.item_id AS existing, d.meta_title, d.meta_description';
				$join = "LEFT JOIN `{$p}ocn_seo_description` d ON d.type = 'manufacturer' AND d.item_id = i.$id AND d.language_id = $language";
			}
		}
		$cursor = 0;
		do {
			$rows = $this->db->query("SELECT i.$id AS id, $name AS name, $model AS model, $columns FROM `{$p}{$type}` i
				JOIN `{$p}{$type}_to_store` s ON s.$id = i.$id AND s.store_id = $store
				$join WHERE i.$id > $cursor $filter ORDER BY i.$id LIMIT 300" . $lock)->rows;
			foreach ($rows as $row) {
				$cursor = (int)$row['id'];
				yield $row;
			}
		} while (count($rows) === 300);
	}

	/** Compare only the fields this batch changed. Skip a whole page on any conflict. */
	private function write(string $type, int $id, int $language, bool $insert, array $fields, bool $undo): bool {
		$table = '`' . DB_PREFIX . $this->table($type) . '`';
		$where = ($type === 'manufacturer' ? "`type` = 'manufacturer' AND item_id" : $type . '_id') . " = $id AND language_id = $language";
		if ($undo) {
			$extra = $insert ? ', meta_h1, description, meta_keyword' : '';
			$row = $this->db->query("SELECT meta_title, meta_description$extra FROM $table WHERE $where FOR UPDATE")->row;
			if (!$row) {
				return false;
			}
		}

		$assignments = [];
		foreach ($fields as $key => [$old, $new]) {
			if (!in_array($key, ['title', 'description'], true)) {
				throw new RuntimeException('error_meta_database');
			}
			$column = 'meta_' . $key;
			if ($undo && $row[$column] !== $new) {
				return false;
			}
			$assignments[] = $column . ' = ' . $this->quote($undo ? $old : $new);
			if ($undo) {
				unset($row[$column]);
			}
		}

		if ($insert && !$undo) {
			$title = $this->quote($fields['title'][1] ?? '');
			$description = $this->quote($fields['description'][1] ?? '');
			$sql = "INSERT INTO $table (`type`, item_id, language_id, meta_h1, description, meta_title, meta_description, meta_keyword)
				VALUES ('manufacturer', $id, $language, '', '', $title, $description, '')";
		} elseif ($insert && !array_filter($row, static fn($value) => $value !== '')) {
			// Remove a newly created row only if no other fields have since been populated.
			$sql = "DELETE FROM $table WHERE $where";
		} else {
			$sql = "UPDATE $table SET " . implode(', ', $assignments) . " WHERE $where";
		}
		$this->db->query($sql);
		if ($this->db->countAffected() !== 1) {
			throw new RuntimeException('error_meta_stale');
		}
		return true;
	}

	public function history(int $store_id, int $language_id): array {
		$types = $this->types('all');
		$scope = '';
		foreach (array_diff(self::TYPES, $types) as $excluded) {
			$scope .= " AND targets NOT LIKE '%|$excluded|%'";
		}
		$table = DB_PREFIX . self::HISTORY;
		try {
			if (!$this->engine(self::HISTORY)) {
				return [];
			}
			$rows = $this->db->query("SELECT batch_id, store_id, language_id, `type`, changed, date_added, rolled_back, skipped FROM `$table`
				WHERE store_id = $store_id AND language_id = $language_id $scope ORDER BY batch_id DESC LIMIT 20")->rows;
			foreach ($rows as &$row) {
				$row['rolled_back'] = (bool)$row['rolled_back'];
				foreach (['batch_id', 'store_id', 'language_id', 'changed', 'skipped'] as $key) {
					$row[$key] = (int)$row[$key];
				}
			}
			return $rows;
		} catch (\Throwable $e) {
			$this->failure($e, false);
		}
	}

	public function rollback(int $batch_id, int $store_id, int $language_id): array {
		$types = $this->types('all');
		$table = DB_PREFIX . self::HISTORY;
		$transaction = false;
		try {
			$this->db->query('START TRANSACTION');
			$transaction = true;
			$batch = $this->db->query("SELECT payload, changed FROM `$table` WHERE batch_id = $batch_id AND store_id = $store_id AND language_id = $language_id AND rolled_back = 0 FOR UPDATE")->row;
			if (!$batch) {
				throw new RuntimeException('error_meta_stale');
			}
			$rows = json_decode($batch['payload'], true, 16, JSON_THROW_ON_ERROR);
			if (!$rows || count($rows) !== (int)$batch['changed']) {
				throw new RuntimeException('error_meta_database');
			}
			$used = array_unique(array_column($rows, 0));
			if (array_diff($used, $types)) {
				throw new RuntimeException('error_meta_permission');
			}
			$this->prepare($used, false);
			$changed = $skipped = 0;
			foreach ($rows as [$type, $id, $insert, $fields]) {
				if ($this->write($type, $id, $language_id, $insert, $fields, true)) {
					$changed++;
				} else {
					$skipped++;
				}
			}
			$this->db->query("UPDATE `$table` SET rolled_back = 1, skipped = $skipped WHERE batch_id = $batch_id");
			$this->db->query('COMMIT');
		} catch (\Throwable $e) {
			$this->failure($e, $transaction);
		}
		return compact('batch_id', 'changed', 'skipped');
	}

	private function failure(\Throwable $e, bool $transaction): never {
		if ($transaction) {
			$this->db->query('ROLLBACK');
		}
		if ($e instanceof RuntimeException && str_starts_with($e->getMessage(), 'error_meta_')) {
			throw $e;
		}
		throw new RuntimeException('error_meta_database', 0, $e);
	}
}
