<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Other;

/** Read-only audit of published pages in one store and one language. */
class Diagnostics extends \Opencart\System\Engine\Model {
	private const TYPES = ['product', 'category', 'manufacturer', 'article', 'topic', 'information'];
	private const BATCH = 500;

	/**
	 * Count affected pages, not groups. A page can have several distinct issues.
	 * Keep only fingerprints in the first pass and hydrate the requested page in the second.
	 */
	public function scan(int $store_id, int $language_id, int $limit = 100, string $filter = '', int $offset = 0): array {
		$limit = max(1, min(500, $limit));
		$offset = max(0, $offset);
		$has_fields = (bool)$this->db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->db->escape(DB_PREFIX . 'ocn_seo_description') . "'")->num_rows;
		$use_h1 = $has_fields && $this->config->get('other_seo_status') && $this->config->get('other_seo_fields');
		$frequency = ['url' => [], 'title' => [], 'description' => [], 'h1' => []];
		$counts = [];
		$issues = [];
		$scanned = 0;
		foreach ($frequency as $field => $_) {
			$counts['missing_' . $field] = $counts['duplicate_' . $field] = 0;
		}

		// Built-in routes and language prefixes also reserve keywords in the router.
		$reserved = $this->db->query("SELECT keyword FROM `" . DB_PREFIX . "seo_url` WHERE store_id = $store_id AND language_id = $language_id AND `key` IN ('route', 'language')")->rows;
		foreach ($reserved as $row) {
			$key = $this->fingerprint((string)$row['keyword'], true);
			if ($key !== '') {
				$frequency['url'][$key] = 1;
			}
		}

		foreach ($this->pages($store_id, $language_id, $has_fields, $use_h1) as $page) {
			$scanned++;
			foreach ($page['fields'] as $field => $values) {
				foreach ($values as $key => $value) {
					$frequency[$field][$key] = ($frequency[$field][$key] ?? 0) + 1;
				}
			}
		}
		foreach ($this->pages($store_id, $language_id, $has_fields, $use_h1) as $page) {
			foreach ($page['fields'] as $field => $values) {
				// A missing custom H1 can also duplicate another page through its fallback.
				$problems = [];
				if ($field === 'h1' ? $page['missing_h1'] : !$values) {
					$problems['missing_' . $field] = ['', 1];
				}
				$count = 1;
				foreach ($values as $key => $candidate) {
					$matches = $frequency[$field][$key] ?? 1;
					if ($matches > $count) {
						$count = $matches;
						$problems['duplicate_' . $field] = [$candidate, $count];
					}
				}
				foreach ($problems as $issue => [$value, $count]) {
					$counts[$issue]++;
					if (($filter === '' || $filter === $issue) && count($issues) < $limit && $offset-- <= 0) {
						$issues[] = [
							'issue' => $issue, 'type' => $page['type'], 'id' => $page['id'],
							'name' => $page['name'], 'value' => mb_substr($value, 0, 255), 'count' => $count
						] + ($field === 'h1' ? ['fallback' => $page['fallback']] : []);
					}
				}
			}
		}
		$all = array_sum($counts);
		return ['scanned' => $scanned, 'total' => $filter === '' ? $all : ($counts[$filter] ?? 0), 'all_total' => $all, 'counts' => $counts, 'issues' => $issues];
	}

	private function fingerprint(string $value, bool $url): string {
		$value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$value = trim((string)preg_replace('/\s+/u', ' ', $value));
		if ($url) {
			$value = trim($value, '/');
		}
		return $value === '' ? '' : hash('sha256', mb_strtolower($value, 'UTF-8'), true);
	}

	private function pages(int $store, int $language, bool $has_fields, bool $use_h1): \Generator {
		$p = DB_PREFIX;
		foreach (self::TYPES as $type) {
			$route = (in_array($type, ['article', 'topic'], true) ? 'cms/' : 'catalog/') . $type;
			if (!$this->user->hasPermission('access', $route)) {
				continue;
			}
			$id = $type . '_id';
			$key = $type === 'category' ? 'path' : $id;
			$label = $type === 'information' ? 'd.title' : 'd.name';
			$metadata = 'd.meta_title, d.meta_description';
			$description = "INNER JOIN `{$p}{$type}_description` d ON d.$id = i.$id AND d.language_id = $language";
			$where = ' AND i.status = 1';
			if ($type === 'manufacturer') {
				$label = 'i.name';
				$where = '';
				$description = '';
				$metadata = $has_fields ? 'e.meta_title, e.meta_description' : "'' AS meta_title, '' AS meta_description";
			} elseif ($type === 'product') {
				$where .= ' AND i.date_available <= NOW()';
			}
			if ($has_fields) {
				$description .= " LEFT JOIN `{$p}ocn_seo_description` e ON e.type = '$type' AND e.item_id = i.$id AND e.language_id = $language";
				$metadata .= ', e.meta_h1';
			} else {
				$metadata .= ", '' AS meta_h1";
			}
			$cursor = 0;
			do {
				$rows = $this->db->query("SELECT i.$id AS id, $label AS name, $metadata FROM `{$p}{$type}` i
					INNER JOIN `{$p}{$type}_to_store` s ON s.$id = i.$id AND s.store_id = $store
					$description WHERE i.$id > $cursor $where ORDER BY i.$id LIMIT " . self::BATCH)->rows;
				if (!$rows) {
					break;
				}
				$ids = array_map('intval', array_column($rows, 'id'));
				$paths = array_combine($ids, $ids);
				if ($type === 'category') {
					$paths = [];
					$parts = $this->db->query("SELECT category_id, path_id FROM `{$p}category_path` WHERE category_id IN (" . implode(',', $ids) . ") ORDER BY category_id, `level`")->rows;
					foreach ($parts as $part) {
						$paths[(int)$part['category_id']][] = (int)$part['path_id'];
					}
					$paths = array_map(static fn(array $parts): string => implode('_', $parts), $paths);
				}
				$urls = [];
				if ($paths) {
					$keywords = $this->db->query("SELECT `value`, keyword FROM `{$p}seo_url` WHERE store_id = $store AND language_id = $language
						AND `key` = '$key' AND `value` IN ('" . implode("','", $paths) . "') ORDER BY seo_url_id")->rows;
					foreach ($keywords as $url) {
						$fingerprint = $this->fingerprint((string)$url['keyword'], true);
						if ($fingerprint !== '') {
							$urls[$url['value']][$fingerprint] = $url['keyword'];
						}
					}
				}
				foreach ($rows as $row) {
					$cursor = (int)$row['id'];
					$fields = ['url' => $urls[$paths[$cursor] ?? ''] ?? []];
					foreach (['title', 'description'] as $field) {
						$value = (string)$row['meta_' . $field];
						$fingerprint = $this->fingerprint($value, false);
						$fields[$field] = $fingerprint === '' ? [] : [$fingerprint => $value];
					}
					$h1 = (string)$row['meta_h1'];
					$fingerprint = $this->fingerprint($h1, false);
					$missing = $fingerprint === '';
					$fallback = !$use_h1 || $missing;
					if ($fallback) {
						$h1 = (string)$row['name'];
						$fingerprint = $this->fingerprint($h1, false);
					}
					$fields['h1'] = $fingerprint === '' ? [] : [$fingerprint => $h1];
					yield [
						'type' => $type, 'id' => $cursor, 'name' => (string)$row['name'], 'fields' => $fields,
						'missing_h1' => $missing, 'fallback' => $fallback
					];
				}
			} while (count($rows) === self::BATCH);
		}
	}
}
