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
	private const TEMPLATES = 'ocn_seo_meta_template';
	private const H1_TEMPLATES = 'ocn_seo_meta_template_h1';
	private const FIELDS = [
		'title' => ['title'], 'description' => ['description'], 'h1' => ['h1'],
		'both' => ['title', 'description'], 'title_h1' => ['title', 'h1'],
		'description_h1' => ['description', 'h1'], 'all' => ['title', 'description', 'h1']
	];

	public function getTemplate(int $store, int $language, string $type): array {
		$this->types($type);
		$this->shop($store, $language);
		$values = $this->readTemplate($store, $language, $type);
		return [
			'store_id' => $store, 'language_id' => $language, 'type' => $type,
			'saved' => (bool)$values, 'auto' => !empty($values['auto']),
			'field' => $values['field'] ?? 'both',
			'title_template' => $values['title_template'] ?? '',
			'description_template' => $values['description_template'] ?? '',
			'h1_template' => $values['h1_template'] ?? ''
		];
	}

	private function readTemplate(int $store, int $language, string $type): array {
		if (!$this->engine(self::TEMPLATES)) {
			return [];
		}
		return $this->db->query($this->templateSource() . "
			WHERE t.store_id = $store AND t.language_id = $language AND t.`type` = '$type'")->row;
	}

	private function templateSource(bool $store_name = false): string {
		$select = $store_name ? 't.*, s.name' : 't.*';
		$from = "`" . DB_PREFIX . self::TEMPLATES . "` t";
		if ($this->engine(self::H1_TEMPLATES)) {
			$select .= ', h.h1_template';
			$from .= " LEFT JOIN `" . DB_PREFIX . self::H1_TEMPLATES . "` h
				ON h.store_id = t.store_id AND h.language_id = t.language_id AND h.`type` = t.`type`";
		}
		return "SELECT $select FROM $from";
	}

	public function saveTemplate(array $options): array {
		$type = is_string($options['type'] ?? null) ? $options['type'] : '';
		$this->types($type);
		$store = filter_var($options['store_id'] ?? '', FILTER_VALIDATE_INT);
		$language = filter_var($options['language_id'] ?? '', FILTER_VALIDATE_INT);
		$auto = $options['auto'] ?? 0;
		if ($store === false || $language === false || !in_array($auto, ['0', '1', 0, 1, false, true], true)
			|| ($auto && $type === 'all')) {
			throw new RuntimeException('error_meta_filter');
		}
		$this->shop($store, $language);
		$templates = $this->templates($options, $type);
		if ($auto && str_contains(implode('', $templates), '{id}')) {
			throw new RuntimeException('error_meta_id');
		}

		// Retain the unused template when only one field is enabled.
		$values = [];
		foreach (['title_template', 'description_template', 'h1_template'] as $key) {
			$value = $options[$key] ?? '';
			if (!is_string($value) || mb_strlen($value) > 255 || str_contains($value, "\0")) {
				throw new RuntimeException('error_meta_template');
			}
			$values[$key] = $this->quote($value);
		}

		$table = DB_PREFIX . self::TEMPLATES;
		if (!$this->engine(self::TEMPLATES)) {
			$this->db->query("CREATE TABLE IF NOT EXISTS `$table` (
				store_id INT NOT NULL, language_id INT NOT NULL, `type` VARCHAR(16) NOT NULL,
				`field` VARCHAR(16) NOT NULL, title_template VARCHAR(255) NOT NULL,
				description_template VARCHAR(255) NOT NULL, `auto` TINYINT NOT NULL DEFAULT 0,
				PRIMARY KEY (store_id, language_id, `type`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		}
		$with_h1 = array_key_exists('h1_template', $options);
		$h1_table = DB_PREFIX . self::H1_TEMPLATES;
		if ($with_h1 && !$this->engine(self::H1_TEMPLATES)) {
			$this->db->query("CREATE TABLE IF NOT EXISTS `$h1_table` (
				store_id INT NOT NULL, language_id INT NOT NULL, `type` VARCHAR(16) NOT NULL,
				h1_template VARCHAR(255) NOT NULL, PRIMARY KEY (store_id, language_id, `type`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		}
		if (strcasecmp($this->engine(self::TEMPLATES), 'InnoDB') !== 0
			|| ($with_h1 && strcasecmp($this->engine(self::H1_TEMPLATES), 'InnoDB') !== 0)) {
			throw new RuntimeException('error_meta_database');
		}
		$field = $options['field'];
		$auto = (int)$auto;
		$this->db->query('START TRANSACTION');
		try {
			$this->db->query("INSERT INTO `$table` (store_id, language_id, `type`, `field`, title_template, description_template, `auto`)
				VALUES ($store, $language, '$type', '$field', {$values['title_template']}, {$values['description_template']}, $auto)
				ON DUPLICATE KEY UPDATE `field` = '$field', title_template = {$values['title_template']},
				description_template = {$values['description_template']}, `auto` = $auto");
			if ($with_h1) {
				$this->db->query("INSERT INTO `$h1_table` (store_id, language_id, `type`, h1_template)
					VALUES ($store, $language, '$type', {$values['h1_template']})
					ON DUPLICATE KEY UPDATE h1_template = {$values['h1_template']}");
			}
			$this->db->query('COMMIT');
		} catch (\Throwable $e) {
			$this->failure($e, true);
		}
		return $this->getTemplate($store, $language, $type);
	}

	public function activeTemplates(string $type): array {
		if (!$this->canEdit($type) || !$this->engine(self::TEMPLATES)) {
			return [];
		}

		$p = DB_PREFIX;
		$rows = $this->db->query($this->templateSource(true) . "
			JOIN `{$p}language` l ON l.language_id = t.language_id AND l.status = 1
			LEFT JOIN `{$p}store` s ON s.store_id = t.store_id
			WHERE t.`type` = '$type' AND t.`auto` = 1 AND (t.store_id = 0 OR s.store_id IS NOT NULL)")->rows;

		$rules = [];
		foreach ($rows as $row) {
			$store = (int)$row['store_id'];
			$templates = $this->templates($row, $type);
			$rules[$store][(int)$row['language_id']] = [
				'field' => $row['field'],
				'title_template' => $templates['title'] ?? '',
				'description_template' => $templates['description'] ?? '',
				'h1_template' => $templates['h1'] ?? '',
				'store_name' => $this->plain($store ? $row['name'] : (string)$this->config->get('config_name'))
			];
		}
		return $rules;
	}

	/** Use the saved rule before catalogue validation. Never trust template text from the catalogue form. */
	public function fillMissing(array $options, array $row): array {
		$type = $options['type'] ?? '';
		$store = filter_var($options['store_id'] ?? '', FILTER_VALIDATE_INT);
		$language = filter_var($options['language_id'] ?? '', FILTER_VALIDATE_INT);
		$name = match ($type) {
			'manufacturer' => $options['name'] ?? '',
			'information' => $row['title'] ?? '',
			default => $row['name'] ?? ''
		};
		if (!is_string($type) || $store === false || $store < 0 || $language < 1
			|| !is_string($name) || $this->plain($name) === '') {
			return $row;
		}
		$rule = $this->activeTemplates($type)[$store][$language] ?? null;
		if (!$rule) {
			return $row;
		}
		$templates = [];
		foreach (self::FIELDS[$rule['field']] as $key) {
			if ($key !== 'h1' || array_key_exists('meta_h1', $row)) {
				$templates[$key] = $rule[$key . '_template'];
			}
		}
		$shop = $rule['store_name'];
		$model = $options['model'] ?? '';
		$changes = $this->generate($templates, ['name' => $name] + $row, $shop, 0, is_string($model) ? $model : '');
		foreach ($changes as $key => [, $new]) {
			$row['meta_' . $key] = $new;
		}
		return $row;
	}

	private function shop(int $store, int $language, string $lock = ''): string {
		$p = DB_PREFIX;
		if ($store < 0 || $language < 1 || !$this->db->query("SELECT language_id FROM `{$p}language` WHERE language_id = $language AND status = 1" . $lock)->num_rows) {
			throw new RuntimeException('error_meta_filter');
		}
		if (!$store) {
			return (string)$this->config->get('config_name');
		}
		return $this->db->query("SELECT name FROM `{$p}store` WHERE store_id = $store" . $lock)->row['name'] ?? throw new RuntimeException('error_meta_filter');
	}

	private function generate(array $templates, array $row, string $shop, int $id, string $model): array {
		$vars = ['{id}' => (string)$id, '{store}' => $shop, '{name}' => $this->plain($row['name']), '{model}' => $this->plain($model)];
		$changes = [];
		foreach ($templates as $key => $template) {
			$old = $row['meta_' . $key] ?? '';
			if (!is_string($old) || $this->plain($old) !== '') {
				continue;
			}
			if (!$id && str_contains($template, '{id}')) {
				throw new RuntimeException('error_meta_id');
			}
			$new = htmlspecialchars(trim(strtr($template, $vars)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			if ($new === '' || mb_strlen($new) > 255) {
				throw new RuntimeException('error_meta_template');
			}
			$changes[$key] = [$old, $new];
		}
		return $changes;
	}

	public function preview(array $options): array {
		return $this->run($options, null);
	}

	public function apply(array $options, string $ticket): array {
		return $this->run($options, $ticket);
	}

	private function allowed(string $route): bool {
		return $this->user->hasPermission('access', $route) && $this->user->hasPermission('modify', $route);
	}

	private function canEdit(string $type): bool {
		$prefix = in_array($type, ['article', 'topic'], true) ? 'cms/' : 'catalog/';
		return in_array($type, self::TYPES, true) && $this->allowed($prefix . $type);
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
			if (($type === 'all' || $type === $key) && $this->canEdit($key)) {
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
		if (!is_string($field) || !isset(self::FIELDS[$field])) {
			throw new RuntimeException('error_meta_filter');
		}
		$tags = ['{name}', '{id}', '{store}'];
		if ($type === 'product') {
			$tags[] = '{model}';
		}
		$result = [];
		foreach (self::FIELDS[$field] as $key) {
			$value = $options[$key . '_template'] ?? '';
			$template = is_string($value) ? $this->plain($value) : '';
			if (!preg_match('/\{(?:name|id)\}/', $template) || mb_strlen($template) > 255
				|| preg_match('/[{}<>\x00-\x1f]/', str_replace($tags, '', $template))) {
				throw new RuntimeException('error_meta_template');
			}
			$result[$key] = $template;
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
	private function prepare(array $types, bool $create, bool $h1): void {
		if ($create && !$this->engine(self::HISTORY)) {
			$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . self::HISTORY . "` (
				batch_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				store_id INT NOT NULL, language_id INT NOT NULL, `type` VARCHAR(16) NOT NULL,
				targets VARCHAR(128) NOT NULL, changed INT NOT NULL, date_added DATETIME NOT NULL,
				rolled_back TINYINT NOT NULL DEFAULT 0, skipped INT NOT NULL DEFAULT 0,
				payload MEDIUMTEXT NOT NULL
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		}
		$tables = [self::HISTORY, ...array_map([$this, 'table'], $types)];
		if ($h1) {
			$tables[] = 'ocn_seo_description';
		}
		if ($create && in_array('ocn_seo_description', $tables, true) && !$this->engine('ocn_seo_description')) {
			new Fields($this->db);
		}
		foreach (array_unique($tables) as $table) {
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
				$this->prepare($types, true, isset($templates['h1']));
				$this->db->query('START TRANSACTION');
				$transaction = true;
			}
			$lock = $apply ? ' FOR UPDATE' : '';
			$shop = $this->plain($this->shop($store, $language, $lock));

			$items = $changes = [];
			$hash = hash_init('sha256');
			hash_update($hash, serialize([$store, $language, $type, $types, $templates, $shop, $this->user->getId()]));
			foreach ($types as $key) {
				foreach ($this->rows($key, $store, $language, $lock) as $row) {
					$id = (int)$row['id'];
					$fields = $this->generate($templates, $row, $shop, $id, $row['model']);
					if (!$fields) {
						continue;
					}
					if (count($changes) >= self::LIMIT) {
						throw new RuntimeException('error_meta_limit');
					}
					// The insertion bit always refers to the extension row, as in pre-H1 manufacturer history.
					$insert = ($key === 'manufacturer' || isset($fields['h1'])) && $row['existing'] === null;
					$changes[] = [$key, $id, $insert, $fields];
					hash_update($hash, serialize([$key, $row, $fields]));
					if (count($changes) > ($page - 1) * self::PAGE && count($items) < self::PAGE) {
						$item = ['type' => $key, 'id' => $id, 'name' => $this->plain($row['name'])];
						foreach (self::FIELDS['all'] as $field) {
							$item['change_' . $field] = isset($fields[$field]);
							$item[$field] = $this->plain($fields[$field][1] ?? $row['meta_' . $field] ?? '');
						}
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
		$extra = $this->engine('ocn_seo_description');
		$columns = $extra ? 'e.item_id AS existing, e.meta_h1' : 'NULL AS existing, NULL AS meta_h1';
		$join = $extra ? "LEFT JOIN `{$p}ocn_seo_description` e ON e.type = '$type' AND e.item_id = i.$id AND e.language_id = $language" : '';
		if ($type === 'manufacturer') {
			$name = 'i.name';
			$filter = '';
			$columns .= $extra ? ', e.meta_title, e.meta_description' : ', NULL AS meta_title, NULL AS meta_description';
		} else {
			$columns .= ', d.meta_title, d.meta_description';
			$join .= " JOIN `{$p}{$type}_description` d ON d.$id = i.$id AND d.language_id = $language";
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
		$groups = [];
		foreach ($fields as $key => $pair) {
			if (!in_array($key, self::FIELDS['all'], true)) {
				throw new RuntimeException('error_meta_database');
			}
			$groups[$key === 'h1' ? 'ocn_seo_description' : $this->table($type)][$key] = $pair;
		}

		// Check both tables before the first write, so a conflict never restores half a page.
		$queries = [];
		foreach ($groups as $name => $group) {
			$extra = $name === 'ocn_seo_description';
			$table = '`' . DB_PREFIX . $name . '`';
			$where = ($extra ? "`type` = '$type' AND item_id" : $type . '_id') . " = $id AND language_id = $language";
			if ($undo) {
				$columns = $extra ? 'meta_h1, description, meta_keyword, meta_title, meta_description' : 'meta_title, meta_description';
				$row = $this->db->query("SELECT $columns FROM $table WHERE $where FOR UPDATE")->row;
				if (!$row) {
					return false;
				}
			}

			$assignments = [];
			foreach ($group as $key => [$old, $new]) {
				$column = 'meta_' . $key;
				if ($undo) {
					if ($row[$column] !== $new) {
						return false;
					}
					unset($row[$column]);
				}
				$assignments[] = $column . ' = ' . $this->quote($undo ? $old : $new);
			}

			if ($extra && $insert && !$undo) {
				$title = $this->quote($group['title'][1] ?? '');
				$description = $this->quote($group['description'][1] ?? '');
				$h1 = $this->quote($group['h1'][1] ?? '');
				$queries[] = "INSERT INTO $table (`type`, item_id, language_id, meta_h1, description, meta_title, meta_description, meta_keyword)
					VALUES ('$type', $id, $language, $h1, '', $title, $description, '')";
			} elseif ($extra && $insert && !array_filter($row, static fn($value) => $value !== '')) {
				$queries[] = "DELETE FROM $table WHERE $where";
			} else {
				$queries[] = "UPDATE $table SET " . implode(', ', $assignments) . " WHERE $where";
			}
		}
		foreach ($queries as $sql) {
			$this->db->query($sql);
			if ($this->db->countAffected() !== 1) {
				throw new RuntimeException('error_meta_stale');
			}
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
			$this->prepare($used, false, (bool)array_column(array_column($rows, 3), 'h1'));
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
