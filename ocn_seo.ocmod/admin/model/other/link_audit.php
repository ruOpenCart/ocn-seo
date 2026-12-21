<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Other;

/** Read-only check of content links. No HTTP requests, uploads or filesystem probes. */
class LinkAudit extends \Opencart\System\Engine\Model {
	private const TYPES = [
		'product_id' => ['product', 'product/product'],
		'path' => ['category', 'product/category'],
		'information_id' => ['information', 'information/information'],
		'manufacturer_id' => ['manufacturer', 'product/manufacturer.info'],
		'article_id' => ['article', 'cms/blog.info'],
		'topic_id' => ['topic', 'cms/blog']
	];

	private int $store;
	private array $base;
	private array $languages = [];
	private array $tables = [];
	private array $rules = [];
	private string $suffix;
	private int $defaultLanguage;

	public function scan(int $store_id, int $language_id, int $limit = 100, int $offset = 0): array {
		$p = DB_PREFIX;
		$this->store = $store_id;
		$url = $store_id ? ($this->db->query("SELECT url FROM `{$p}store` WHERE store_id=$store_id")->row['url'] ?? '') : HTTP_CATALOG;
		$this->base = parse_url($url) ?: [];
		$this->languages = array_column($this->db->query("SELECT code, language_id FROM `{$p}language` WHERE status=1")->rows, 'language_id', 'code');
		$this->defaultLanguage = (int)($this->languages[$this->config->get('config_language_catalog')] ?? $language_id);
		$this->tables = array_column($this->db->query("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('{$p}ocn_seo_description','{$p}ocn_seo_url_history','{$p}ocn_seo_redirect')")->rows, 't');
		$this->suffix = (string)$this->config->get('other_seo_url_suffix');
		$this->rules = [];
		if ($this->config->get('other_seo_redirect') && in_array($p . 'ocn_seo_redirect', $this->tables, true)) {
			foreach ($this->db->query("SELECT from_url FROM `{$p}ocn_seo_redirect` WHERE status=1")->rows as $rule) {
				$this->rules[mb_strtolower($rule['from_url'])] = true;
			}
		}

		$result = ['issues' => [], 'checked' => 0, 'total' => 0, 'truncated' => false];
		$batch = [];
		foreach (self::TYPES as [$type]) {
			$route = (in_array($type, ['article', 'topic'], true) ? 'cms/' : 'catalog/') . $type;
			if (!$this->user->hasPermission('access', $route)) {
				continue;
			}
			foreach ($this->sources($type, $language_id) as $source) {
				foreach ($this->links($source['description']) as $link) {
					$batch[] = ['type'=>$type, 'id'=>(int)$source['id'], 'name'=>$source['name']] + $link;
					if (count($batch) >= 100) {
						$this->inspect($batch, $this->defaultLanguage, $result, $offset, $limit);
						$batch = [];
					}
				}
			}
		}
		if ($batch) {
			$this->inspect($batch, $this->defaultLanguage, $result, $offset, $limit);
		}
		$result['truncated'] = $result['total'] > $offset + count($result['issues']);
		return $result;
	}

	private function sources(string $type, int $language): \Generator {
		$p = DB_PREFIX;
		$id = $type . '_id';
		$join = "JOIN `{$p}{$type}_description` d ON d.$id=o.$id AND d.language_id=$language";
		$name = $type === 'information' ? 'd.title' : 'd.name';
		$active = 'o.status=1' . ($type === 'product' ? ' AND o.date_available<=NOW()' : '');
		if ($type === 'manufacturer') {
			if (!in_array($p . 'ocn_seo_description', $this->tables, true)) {
				return;
			}
			$join = "JOIN `{$p}ocn_seo_description` d ON d.item_id=o.$id AND d.language_id=$language AND d.type='manufacturer'";
			$name = 'o.name';
			$active = '1';
		}
		$cursor = 0;
		do {
			$rows = $this->db->query("SELECT o.$id AS id, $name AS name, d.description FROM `{$p}{$type}` o $join
				JOIN `{$p}{$type}_to_store` s ON s.$id=o.$id AND s.store_id={$this->store}
				WHERE $active AND o.$id>$cursor AND d.description LIKE '%href%' ORDER BY o.$id LIMIT 40")->rows;
			foreach ($rows as $row) {
				$cursor = (int)$row['id'];
				yield $row;
			}
		} while (count($rows) === 40);
	}

	private function links(string $body): \Generator {
		if (!preg_match('/<a\s/i', $body)) {
			$body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}
		$doc = new \DOMDocument();
		$doc->loadHTML('<?xml encoding="utf-8"?>' . $body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$seen = [];
		foreach ($doc->getElementsByTagName('a') as $node) {
			$href = trim($node->getAttribute('href'));
			if (!$href || $href[0] === '#' || isset($seen[$href])) {
				continue;
			}
			$seen[$href] = true;
			$info = parse_url($href);
			if (!$info || !in_array(strtolower($info['scheme'] ?? 'https'), ['http','https'], true) || isset($info['user'])) {
				continue;
			}
			if (isset($info['host']) && (strcasecmp($info['host'], $this->base['host'] ?? '') || ($info['port'] ?? null) !== ($this->base['port'] ?? null))) {
				continue;
			}
			$path = $info['path'] ?? '/';
			if (str_starts_with($path, '/')) {
				$base = rtrim($this->base['path'] ?? '', '/');
				if ($base && !str_starts_with($path, $base . '/')) {
					continue;
				}
				$path = substr($path, strlen($base));
			}
			$path = preg_replace('~^(?:\./)+~', '', trim(rawurldecode($path), '/'));
			if (str_starts_with($path, '../') || preg_match('/\.(?:pdf|jpe?g|png|webp|gif|svg|xml|txt|zip|mp4|docx?|xlsx?)$/i', $path)) {
				continue;
			}
			parse_str($info['query'] ?? '', $params);
			$params = array_filter(array_intersect_key($params, self::TYPES + ['language'=>1,'route'=>1]), 'is_string');
			$safe = array_filter($params, static fn(string $v): bool => (bool)preg_match('#^[a-zA-Z0-9_/.-]{1,120}$#D', $v));
			$display = '/' . $path . ($safe ? '?' . http_build_query($safe) : '');
			if ($path === 'index.php') {
				$path = '';
			}
			if ($this->suffix !== '' && str_ends_with($path, $this->suffix)) {
				$path = substr($path, 0, -strlen($this->suffix));
			}
			yield ['url'=>$display, 'parts'=>$path !== '' ? explode('/', mb_strtolower($path)) : [], 'params'=>$params];
		}
	}

	/** Resolve keywords in batches, then verify all selected objects in one query per type and language. */
	private function inspect(array $batch, int $language, array &$result, int $offset, int $limit): void {
		$p = DB_PREFIX;
		$keys = [];
		foreach ($batch as $link) {
			$parts = $link['parts'];
			$n = min(count($parts), 20);
			for ($i = 0; $i < $n; $i++) {
				for ($j = $i; $j < $n; $j++) {
					$key = implode('/', array_slice($parts, $i, $j - $i + 1));
					if (strlen($key) <= 1020) {
						$keys[$key] = "'" . $this->db->escape($key) . "'";
					}
				}
			}
		}
		$words = [];
		foreach (array_chunk($keys, 300) as $chunk) {
			$tables = ['seo_url'];
			if ($this->config->get('other_seo_url_history') && in_array($p . 'ocn_seo_url_history', $this->tables, true)) {
				$tables[] = 'ocn_seo_url_history';
			}
			foreach ($tables as $table) {
				$sql = "SELECT `key`, value, keyword, language_id FROM `{$p}{$table}` WHERE store_id={$this->store} AND keyword IN (" . implode(',', $chunk) . ')';
				foreach ($this->db->query($sql)->rows as $row) {
					$words[mb_strtolower($row['keyword'])][$row['language_id']] ??= $row + ['history'=>$table !== 'seo_url'];
				}
			}
		}
		$groups = [];
		foreach ($batch as $i => $link) {
			$resolved = $this->resolve($link, $words, $language);
			$batch[$i]['reason'] = $resolved['reason'];
			if (isset($resolved['target'])) {
				[$type,$id,$lang] = $resolved['target'];
				$groups[$type][$lang][$id][] = $i;
			}
		}
		foreach ($groups as $type=>$languages) {
			$key = $type . '_id';
			foreach ($languages as $lang=>$ids) {
				$join = $type === 'manufacturer' ? '' : " LEFT JOIN `{$p}{$type}_description` d ON d.$key=o.$key AND d.language_id=$lang";
				$active = $type === 'manufacturer' ? '1' : "o.status=1 AND d.$key IS NOT NULL" . ($type === 'product' ? ' AND o.date_available<=NOW()' : '');
				$rows = $this->db->query("SELECT o.$key AS id, ($active AND s.$key IS NOT NULL) AS enabled FROM `{$p}{$type}` o $join
					LEFT JOIN `{$p}{$type}_to_store` s ON s.$key=o.$key AND s.store_id={$this->store}
					WHERE o.$key IN (" . implode(',', array_keys($ids)) . ')')->rows;
				$states = array_column($rows, 'enabled', 'id');
				foreach ($ids as $id=>$indexes) {
					if (empty($states[$id])) {
						foreach ($indexes as $index) {
							$batch[$index]['reason'] = isset($states[$id]) ? 'inactive' : 'missing';
						}
					}
				}
			}
		}
		foreach ($batch as $link) {
			$result['checked']++;
			if ($link['reason'] === '') {
				continue;
			}
			if ($result['total']++ >= $offset && count($result['issues']) < $limit) {
				unset($link['parts'], $link['params']);
				$result['issues'][] = $link;
			}
		}
	}

	private function resolve(array $link, array $words, int $language): array {
		$params = $link['params'];
		$parts = $link['parts'];
		$lang = (int)($this->languages[$params['language'] ?? ''] ?? $language);
		$reason = '';
		$path = mb_strtolower(explode('?', $link['url'], 2)[0]);
		$missing = ['reason'=>'missing'];
		if (isset($this->rules[$path]) || isset($this->rules[$path . '/']) || isset($this->rules[mb_strtolower($link['url'])])) {
			$missing = ['reason'=>'redirect'];
		}
		if (count($parts) > 20) {
			return $missing;
		}
		$decoded = [];
		while ($parts) {
			$n = count($parts);
			for (; $n > 0; $n--) {
				$word = implode('/', array_slice($parts, 0, $n));
				if ($n === 1 && isset($this->languages[$word])) {
					$row = ['key'=>'language','value'=>$word];
					break;
				}
				if (isset($words[$word])) {
					// Only live URLs can fall back to another language, never its history.
					$row = $words[$word][$lang] ?? null;
					if (!$row) {
						foreach ($words[$word] as $candidate) {
							if (!$candidate['history']) {
								$row = $candidate;
								break;
							}
						}
						if (!$row) continue;
					}
					break;
				}
			}
			if (!$n) {
				foreach ($this->rules as $from=>$_) {
					if (str_ends_with($from, '*') && str_starts_with($path, substr($from, 0, -1))) {
						return ['reason'=>'redirect'];
					}
				}
				return $missing;
			}
			if (isset($decoded[$row['key']])) {
				return $missing;
			}
			if ($row['key'] === 'language') {
				if ($decoded || !isset($this->languages[$row['value']])) {
					return $missing;
				}
				$lang = (int)$this->languages[$row['value']];
			}
			if (!empty($row['history'])) {
				$reason = 'redirect';
			}
			$decoded[$row['key']] = $row['value'];
			$parts = array_slice($parts, $n);
		}
		$items = array_keys(array_intersect_key($decoded, self::TYPES));
		if (count($items) > 1 && !in_array($items, [['path','product_id'], ['manufacturer_id','product_id'], ['topic_id','article_id']], true)) {
			return $missing;
		}
		$route = $decoded['route'] ?? ($items ? self::TYPES[end($items)][1] : ($params['route'] ?? ''));
		if ($route === 'error/not_found' || ($items && $route !== self::TYPES[end($items)][1] && !str_starts_with($route, 'extension/'))) {
			return $missing;
		}
		$params = $decoded + $params;
		foreach (self::TYPES as $key=>[$type,$target]) {
			if (($route !== '' && $route !== $target) || ($route === '' && !isset($params[$key]))) {
				continue;
			}
			$value = $params[$key] ?? '';
			if ($type === 'topic' && !$value) {
				break;
			}
			$ids = explode('_', $value);
			$id = (int)end($ids);
			return $id > 0 ? ['reason'=>$reason, 'target'=>[$type,$id,$lang]] : $missing;
		}
		return ['reason'=>$reason];
	}
}
