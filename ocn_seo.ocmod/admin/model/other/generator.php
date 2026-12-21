<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Other;

use Opencart\Extension\OcnSeo\System\Library\Redirect;
use Opencart\Extension\OcnSeo\System\Library\Translit;
use RuntimeException;

require_once dirname(__DIR__, 3) . '/system/library/translit.php';
require_once dirname(__DIR__, 3) . '/system/library/redirect.php';

class Generator extends \Opencart\System\Engine\Model {
	private const LIMIT = 5000;
	private const PAGE = 30;
	private const SCHEMES = ['simple', 'gost', 'compact'];
	private const KEYS = ['product' => 'product_id', 'category' => 'path'];

	/** The category form adds its own parent prefix. */
	public function keyword(string $code, int $id, string $name, int $store, int $language, string $scheme): string {
		if (!isset(self::KEYS[$code]) || $id < 0 || $store < 0 || $language < 1 || !in_array($scheme, self::SCHEMES, true)) {
			throw new RuntimeException('error_generator_filter');
		}
		$base = Translit::slug($name, $scheme);
		if ($base === '' && !$id) {
			return '';
		}
		if ($base === '') {
			$base = $code . '-' . $id;
		}
		$history = $this->history() && $this->hasHistory();
		[$taken] = $this->reservations($store, $language, $history, false, false, $base);
		$next = [];
		return $this->available($base, self::KEYS[$code] . ':' . $id, $taken, $next);
	}

	public function plan(array $options, string $scheme, bool $apply = false, string $expected = ''): array {
		$code = $options['code'] ?? '';
		$store = (int)($options['store_id'] ?? -1);
		$language = (int)($options['language_id'] ?? 0);
		$category = (int)($options['category_id'] ?? 0);
		$search = trim((string)($options['search'] ?? ''));
		$missing = !empty($options['missing']);
		$ids = $options['ids'] ?? [];
		if (!isset(self::KEYS[$code]) || !in_array($scheme, self::SCHEMES, true) || $store < 0
			|| $language < 1 || $category < 0 || !is_array($ids) || mb_strlen($search, 'UTF-8') > 255) {
			throw new RuntimeException('error_generator_filter');
		}
		if (count($ids) > self::LIMIT) {
			throw new RuntimeException('error_generator_limit');
		}
		$ids = array_unique(array_map('intval', $ids));
		sort($ids, SORT_NUMERIC);
		if ($ids && $ids[0] <= 0) {
			throw new RuntimeException('error_generator_filter');
		}
		if ($apply && !preg_match('~^[a-f0-9]{64}$~D', $expected)) {
			throw new RuntimeException('error_generator_stale');
		}

		$history = $this->history();
		$transaction = false;
		try {
			// The package creates history lazily. DDL must never implicitly commit our writes.
			$installed = $history && $this->hasHistory();
			if ($apply && $history && !$installed) {
				Redirect::install($this->db);
				$installed = true;
			}
			if ($apply) {
				$this->db->query('START TRANSACTION');
				$transaction = true;
			}
			$lock = $apply ? ' FOR UPDATE' : '';
			$p = DB_PREFIX;
			if (!$this->db->query("SELECT `language_id` FROM `{$p}language` WHERE `language_id` = $language" . $lock)->num_rows
				|| ($store && !$this->db->query("SELECT `store_id` FROM `{$p}store` WHERE `store_id` = $store" . $lock)->num_rows)) {
				throw new RuntimeException('error_generator_filter');
			}

			[$taken, $urls, $full] = $this->reservations($store, $language, $installed, $apply, $code === 'category');
			$rows = $code === 'product'
				? $this->products($store, $language, $category, $search, $ids, $missing, $lock)
				: $this->categories($store, $language, $category, $search, $ids, $missing, $urls, $lock);

			// Include the complete selection and source identities, independent of the visible page.
			$hash = hash_init('sha256');
			hash_update($hash, serialize([$code, $store, $language, $category, $search, $ids, $missing, $scheme, $history]));
			$changes = $items = $next = $updated = [];
			$key = self::KEYS[$code];
			foreach ($rows as $row) {
				$id = $row['id'];
				$name = $row['name'];
				$old = $row['old'];
				$value = $row['value'];
				$parent = $row['parent'];
				$dependent = !$row['selected'];
				if ($dependent && !isset($updated[$parent])) {
					continue;
				}
				if ($dependent && $old === '') {
					// A missing intermediate entry must not hide descendants with existing URLs.
					$updated[$value] = $updated[$parent];
					continue;
				}
				$owner = $key . ':' . $id;
				$prefix = $parent !== '' ? ($updated[$parent]['new'] ?? $urls[$parent]['keyword'] ?? '') : '';
				if ($dependent) {
					$previous = $updated[$parent]['old'];
					$segment = $previous !== '' && str_starts_with($old, $previous . '/')
						? substr($old, strlen($previous) + 1) : $this->last($old);
				} else {
					$base = Translit::slug($name, $scheme);
					$segment = $this->available($base !== '' ? $base : $code . '-' . $id, $owner, $taken, $next, $this->last($old));
				}
				$keyword = $prefix !== '' ? $prefix . '/' . $segment : $segment;
				$changed = $keyword !== $old;
				if ($dependent && !$changed) {
					continue;
				}
				if (count($items) >= self::LIMIT) {
					throw new RuntimeException('error_generator_limit');
				}
				if ($segment === '' || strlen($value) > 255 || mb_strlen($keyword, 'UTF-8') > ($history ? 255 : 768)
					|| ($changed && $history && mb_strlen($old, 'UTF-8') > 255)) {
					throw new RuntimeException('error_generator_path');
				}
				if ($changed) {
					$normalized = mb_strtolower($keyword, 'UTF-8');
					if (isset($full[$normalized]) && $full[$normalized] !== $owner) {
						throw new RuntimeException('error_generator_path');
					}
					$full[$normalized] = $owner;
					$updated[$value] = ['old' => $old, 'new' => $keyword];
					$changes[] = [$row['url_id'], $value, $old, $keyword];
				}
				$items[] = compact('id', 'name', 'old', 'keyword', 'changed', 'dependent');
				hash_update($hash, serialize([$row, $keyword]));
			}

			$fingerprint = hash_final($hash);
			if ($apply) {
				if (!hash_equals($fingerprint, $expected)) {
					throw new RuntimeException('error_generator_stale');
				}
				$this->write($changes, $store, $language, $key, $history);
				$this->db->query('COMMIT');
				$transaction = false;
			}
			$total = count($items);
			$changed = count($changes);
			$limit = self::PAGE;
			$page = max(1, min((int)($options['page'] ?? 1), (int)ceil($total / $limit)));
			$items = array_slice($items, ($page - 1) * $limit, $limit);
			return compact('total', 'page', 'limit', 'changed', 'fingerprint', 'items');
		} catch (\Throwable $e) {
			if ($transaction) {
				$this->db->query('ROLLBACK');
			}
			if ($e instanceof RuntimeException && str_starts_with($e->getMessage(), 'error_generator_')) {
				throw $e;
			}
			throw new RuntimeException('error_generator_save');
		}
	}

	private function history(): bool {
		return $this->config->get('other_seo_status') && $this->config->get('other_seo_url_history');
	}

	private function hasHistory(): bool {
		return (bool)$this->db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->db->escape(DB_PREFIX . 'ocn_seo_url_history') . "'")->num_rows;
	}

	private function last(string $keyword): string {
		$pos = strrpos($keyword, '/');
		return $pos === false ? $keyword : substr($keyword, $pos + 1);
	}

	/** A segment is reserved across languages, except for another translation of the same entity. */
	private function reservations(int $store, int $language, bool $history, bool $apply, bool $categories, string $base = ''): array {
		$taken = $urls = $full = [];
		$remaining = 100000;
		foreach ($history ? ['seo_url', 'ocn_seo_url_history'] : ['seo_url'] as $table) {
			$live = $table === 'seo_url';
			$order = $live ? 'seo_url_id' : 'keyword';
			$ordering = $live ? 'seo_url_id' : 'keyword, language_id';
			$where = "`store_id` = $store";
			if ($base !== '') {
				// Suffixes may truncate the base. Every generated variant retains these first characters.
				$prefix = substr($base, 0, 48);
				$where .= " AND (`keyword` LIKE '$prefix%' OR `keyword` LIKE '%/$prefix%')";
			}
			$cursor = '';
			do {
				$sql = 'SELECT ' . ($live ? '`seo_url_id`, ' : '') . '`key`, `value`, `language_id`, `keyword` FROM `' . DB_PREFIX . $table . "` WHERE $where$cursor ORDER BY $ordering LIMIT 2000";
				$batch = $this->db->query($sql . ($apply ? ' FOR UPDATE' : ''))->rows;
				foreach ($batch as $url) {
					if (--$remaining < 0) {
						throw new RuntimeException('error_generator_limit');
					}
					$value = (string)$url['value'];
					$separator = strrpos($value, '_');
					$entity = $url['key'] === 'path' && $separator !== false ? substr($value, $separator + 1) : $value;
					$owner = $url['key'] . ':' . $entity;
					$keyword = (string)$url['keyword'];
					$last = mb_strtolower(trim($this->last($keyword)), 'UTF-8');
					if ($last !== '') {
						$taken[$last] = isset($taken[$last]) && $taken[$last] !== $owner ? '*' : $owner;
					}
					if ($categories && str_contains($keyword, '/')) {
						$name = mb_strtolower($keyword, 'UTF-8');
						$full[$name] = isset($full[$name]) && $full[$name] !== $owner ? '*' : $owner;
					}
					if ($categories && $live && $url['key'] === 'path' && (int)$url['language_id'] === $language) {
						// OpenCart's demo contains both 30 and 25_30. Only the exact path is canonical.
						if (isset($urls[$value])) {
							throw new RuntimeException('error_generator_path');
						}
						$urls[$value] = ['url_id' => (int)$url['seo_url_id'], 'keyword' => $keyword];
					}
				}
				if ($batch) {
					$lastKey = $this->db->escape((string)$url[$order]);
					$cursor = $live ? " AND seo_url_id > '$lastKey'" : " AND (keyword, language_id) > ('$lastKey', " . (int)$url['language_id'] . ")";
				}
			} while (count($batch) === 2000);
		}
		return [$taken, $urls, $full];
	}

	private function available(string $base, string $owner, array &$taken, array &$next, string $old = ''): string {
		$candidate = $base;
		// A previous item may have skipped a lower suffix owned by this item.
		if (isset($next[$base]) && ($taken[$old] ?? '') === $owner && preg_match('~-(\d+)$~D', $old, $match)
			&& (int)$match[1] >= 2 && (int)$match[1] < $next[$base]
			&& rtrim(substr($base, 0, 64 - strlen($match[0])), '-') . $match[0] === $old) {
			return $old;
		}
		while (isset($taken[$candidate]) && $taken[$candidate] !== $owner) {
			$number = $next[$base] ?? 2;
			$next[$base] = $number + 1;
			$suffix = '-' . $number;
			$candidate = rtrim(substr($base, 0, 64 - strlen($suffix)), '-') . $suffix;
		}
		$taken[$candidate] = $owner;
		return $candidate;
	}

	private function products(int $store, int $language, int $category, string $search, array $ids, bool $missing, string $lock): array {
		$p = DB_PREFIX;
		$sql = "SELECT p.product_id AS id, d.name, p.model, u.seo_url_id, u.keyword
			FROM `{$p}product` p INNER JOIN `{$p}product_to_store` s ON s.product_id = p.product_id AND s.store_id = $store
			INNER JOIN `{$p}product_description` d ON d.product_id = p.product_id AND d.language_id = $language
			LEFT JOIN `{$p}seo_url` u ON u.`key` = 'product_id' AND u.`value` = CAST(p.product_id AS BINARY)
				AND u.store_id = $store AND u.language_id = $language WHERE 1 = 1";
		if ($category) {
			$sql .= " AND EXISTS (SELECT 1 FROM `{$p}product_to_category` pc INNER JOIN `{$p}category_path` cp
				ON cp.category_id = pc.category_id WHERE pc.product_id = p.product_id AND cp.path_id = $category$lock)";
		}
		if ($search !== '') {
			$like = $this->db->escape(strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']));
			$sql .= " AND (d.name LIKE '%$like%' ESCAPE '!' OR p.model LIKE '%$like%' ESCAPE '!'";
			if (ctype_digit($search)) {
				$sql .= ' OR p.product_id = ' . (int)$search;
			}
			$sql .= ')';
		}
		if ($ids) {
			$sql .= ' AND p.product_id IN (' . implode(',', $ids) . ')';
		}
		if ($missing) {
			$sql .= " AND (u.keyword IS NULL OR TRIM(u.keyword) = '')";
		}
		$items = [];
		foreach ($this->db->query($sql . ' ORDER BY p.product_id LIMIT ' . (self::LIMIT + 1) . $lock)->rows as $row) {
			$id = (int)$row['id'];
			if (isset($items[$id])) {
				throw new RuntimeException('error_generator_path');
			}
			$items[$id] = [
				'id' => $id, 'name' => (string)$row['name'], 'model' => (string)$row['model'],
				'value' => (string)$id, 'parent' => '', 'selected' => true,
				'url_id' => (int)$row['seo_url_id'], 'old' => (string)$row['keyword']
			];
		}
		return $items;
	}

	/** Read the closure table in bounded pages and rebuild exact OpenCart paths in level order. */
	private function categories(int $store, int $language, int $category, string $search, array $ids, bool $missing, array $urls, string $lock): array {
		$p = DB_PREFIX;
		$sql = "SELECT c.category_id AS id, c.parent_id, d.name FROM `{$p}category` c
			INNER JOIN `{$p}category_to_store` s ON s.category_id = c.category_id AND s.store_id = $store
			LEFT JOIN `{$p}category_description` d ON d.category_id = c.category_id AND d.language_id = $language
			ORDER BY c.category_id LIMIT 20001";
		$rows = $this->db->query($sql . $lock)->rows;
		if (count($rows) > 20000) {
			throw new RuntimeException('error_generator_limit');
		}
		$chosen = array_fill_keys($ids, true);
		$items = [];
		foreach (array_chunk($rows, 250) as $batch) {
			$list = implode(',', array_map('intval', array_column($batch, 'id')));
			$paths = [];
			$sql = "SELECT category_id, path_id, `level` FROM `{$p}category_path` WHERE category_id IN ($list) ORDER BY category_id, `level` LIMIT 32001";
			$parts = $this->db->query($sql . $lock)->rows;
			if (count($parts) > 32000) {
				throw new RuntimeException('error_generator_path');
			}
			foreach ($parts as $part) {
				$paths[(int)$part['category_id']][(int)$part['level']] = (int)$part['path_id'];
			}
			foreach ($batch as $row) {
				$id = (int)$row['id'];
				$path = $paths[$id] ?? [];
				$value = implode('_', $path);
				if (!array_is_list($path) || array_pop($path) !== $id || (int)end($path) !== (int)$row['parent_id'] || strlen($value) > 255) {
					throw new RuntimeException('error_generator_path');
				}
				$parent = implode('_', $path);
				$old = $urls[$value]['keyword'] ?? '';
				$name = (string)$row['name'];
				$selected = $row['name'] !== null && (!$chosen || isset($chosen[$id]))
					&& (!$category || $id === $category || in_array($category, $path, true))
					&& (!$missing || trim($old) === '')
					&& ($search === '' || $search === (string)$id || mb_stripos($name, $search, 0, 'UTF-8') !== false);
				$items[] = compact('id', 'name', 'value', 'parent', 'old', 'selected')
					+ ['url_id' => $urls[$value]['url_id'] ?? 0, 'depth' => count($path)];
			}
		}
		usort($items, static fn(array $a, array $b): int => ($a['depth'] <=> $b['depth']) ?: ($a['id'] <=> $b['id']));
		return $items;
	}

	private function write(array $changes, int $store, int $language, string $key, bool $history): void {
		$p = DB_PREFIX;
		foreach ($changes as [$urlId, $value, $old, $keyword]) {
			$escaped = $this->db->escape($keyword);
			if ($urlId) {
				$this->db->query("UPDATE `{$p}seo_url` SET keyword = '$escaped' WHERE seo_url_id = $urlId AND store_id = $store
					AND language_id = $language AND `key` = '$key' AND `value` = '$value' AND keyword = '" . $this->db->escape($old) . "'");
			} else {
				$this->db->query("INSERT INTO `{$p}seo_url` (store_id, language_id, `key`, `value`, keyword, sort_order)
					VALUES ($store, $language, '$key', '$value', '$escaped', 0)");
			}
			if ($this->db->countAffected() !== 1) {
				throw new RuntimeException('error_generator_stale');
			}
			if ($history) {
				$this->db->query("DELETE FROM `{$p}ocn_seo_url_history` WHERE store_id = $store AND language_id = $language AND keyword = '$escaped'");
				if (trim($old) !== '') {
					Redirect::remember($this->db, $store, $language, $key, $value, $old);
				}
			}
		}
	}
}
