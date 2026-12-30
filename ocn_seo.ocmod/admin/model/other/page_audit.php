<?php
namespace Opencart\Admin\Model\Extension\OcnSeo\Other;

require_once DIR_EXTENSION . 'ocn_seo/system/library/redirect.php';

use Opencart\Extension\OcnSeo\System\Library\Redirect;

/** Inspect supplied markup and simulate configured redirects. Neither check fetches URLs. */
class PageAudit extends \Opencart\System\Engine\Model {
	public function markup(string $url, string $html): array {
		if ($html === '' || strlen($html) > 262144 || $this->identity($url) === '') {
			throw new \InvalidArgumentException();
		}

		$dom = new \DOMDocument('1.0', 'UTF-8');
		// Use the supplied head only, with no network access or entity expansion.
		if (!$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
			throw new \InvalidArgumentException();
		}

		$xpath = new \DOMXPath($dom);
		$canonical = [];
		$alternates = [];
		$seen = [];
		$badAlternate = false;
		foreach ($xpath->query('/html/head/link') as $link) {
			$rels = preg_split('/\s+/', strtolower(trim($link->getAttribute('rel'))));
			$href = trim($link->getAttribute('href'));
			if (in_array('canonical', $rels, true)) {
				$canonical[] = $href;
			}
			if (!in_array('alternate', $rels, true) || !$link->hasAttribute('hreflang')) {
				continue;
			}
			$code = strtolower(trim($link->getAttribute('hreflang')));
			$target = $this->identity($href);
			if ($target === '' || isset($alternates[$code]) || !preg_match('/^(?:[a-z]{2,3}(?:-[a-z0-9]{2,8})*|x-default)$/D', $code)) {
				$badAlternate = true;
				continue;
			}
			if ($code !== 'x-default') {
				$badAlternate = $badAlternate || isset($seen[$target]);
				$seen[$target] = true;
			}
			$alternates[$code] = $target;
		}
		$noindex = false;
		foreach ($xpath->query('/html/head/meta') as $meta) {
			if (in_array(strtolower(trim($meta->getAttribute('name'))), ['robots', 'googlebot', 'bingbot', 'yandex'], true)
				&& preg_match('/(?:^|[\s,])(?:noindex|none)(?:$|[\s,])/i', $meta->getAttribute('content'))) {
				$noindex = true;
				break;
			}
		}

		$page = $this->identity($url);
		$target = $this->identity($canonical[0] ?? '');
		$canonicalState = match (true) {
			count($canonical) > 1 => 'canonical_multiple',
			!$canonical => 'canonical_missing',
			$target === '' => 'canonical_invalid',
			$target !== $page => 'canonical_other',
			default => 'canonical_self'
		};
		$alternateState = match (true) {
			$badAlternate => 'hreflang_invalid',
			!$alternates => 'hreflang_absent',
			$noindex => 'hreflang_noindex',
			!isset($seen[$page]) => 'hreflang_no_self',
			default => 'hreflang_self'
		};

		return [
			['label' => 'canonical', 'status' => $canonicalState, 'value' => implode("\n", array_slice($canonical, 0, 5))],
			['label' => 'hreflang', 'status' => $alternateState, 'value' => implode(", ", array_slice(array_keys($alternates), 0, 20))],
			['label' => 'noindex', 'status' => $noindex ? 'noindex_present' : 'noindex_absent', 'value' => '']
		];
	}

	public function redirects(string $url, string $root): array {
		$local = Redirect::localAddress($url, $root);
		if (strlen($url) > 4096 || $local === '' || preg_match('/[\x00-\x20\x7F]/', $url)) {
			throw new \InvalidArgumentException();
		}
		$table = DB_PREFIX . 'ocn_seo_redirect';
		$exists = $this->db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $this->db->escape($table) . "'")->num_rows;
		if (!$exists) {
			return ['steps' => [], 'status' => 'redirect_absent'];
		}
		[$path, $query] = array_pad(explode('?', $local, 2), 2, '');
		$trace = Redirect::trace($this->db, $root, $path, $query, Redirect::find($this->db, $path, $query));
		$status = match (true) {
			$trace['limit'] => 'redirect_limit',
			$trace['loop'] => 'redirect_loop',
			count($trace['steps']) > 1 => 'redirect_chain',
			(bool)$trace['steps'] => 'redirect_single',
			default => 'redirect_absent'
		};
		return ['steps' => $trace['steps'], 'status' => $status];
	}

	private function identity(string $url): string {
		if (strlen($url) > 4096 || preg_match('/[\x00-\x20\x7F#]/', $url)) {
			return '';
		}
		$origin = Redirect::refererOrigin($url);
		if ($origin === '') {
			return '';
		}
		$query = parse_url($url, PHP_URL_QUERY);
		return $origin . (parse_url($url, PHP_URL_PATH) ?: '/') . ($query === null ? '' : '?' . $query);
	}
}
