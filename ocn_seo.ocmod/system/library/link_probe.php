<?php
namespace Opencart\Extension\OcnSeo\System\Library;

/** Isolated HEAD requests to one public storefront. Rebuild every URL before connecting. */
final class LinkProbe {
	private string $origin;
	private string $base;
	private string $host;
	private int $port;
	private string $ip = '';
	private float $deadline;
	private int $remaining = 12;

	public function __construct(string $root) {
		$parts = parse_url($root);
		$this->host = strtolower($parts['host'] ?? '');
		$scheme = $parts['scheme'] ?? '';
		$this->port = $scheme === 'https' ? 443 : 80;
		if (!in_array($scheme, ['https','http'], true) || !filter_var($this->host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
			|| !preg_match('/\.[a-z]{2,}$/D', $this->host) || ($parts['port'] ?? $this->port) !== $this->port
			|| isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
			throw new \InvalidArgumentException();
		}
		$this->origin = $scheme . '://' . $this->host;
		$this->base = rtrim($parts['path'] ?? '', '/') . '/';
		$this->deadline = microtime(true) + 12;
	}

	public function check(string $path): array {
		if (!function_exists('curl_init')) throw new \InvalidArgumentException();
		if (!$this->ip) {
			$ip = gethostbyname($this->host);
			if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
				|| preg_match('/^(?:100\.(?:6[4-9]|[78]\d|9\d|1[01]\d|12[0-7])\.|192\.0\.|192\.88\.99\.|198\.(?:18|19|51)\.|203\.0\.113\.|2(?:2[4-9]|3\d)\.)/', $ip)) {
				throw new \InvalidArgumentException();
			}
			$this->ip = $ip;
		}
		return $this->trace($path, function (string $url): array {
			$ch = curl_init($url);
			curl_setopt_array($ch, [
				CURLOPT_NOBODY=>true, CURLOPT_PROXY=>'', CURLOPT_FOLLOWLOCATION=>false,
				CURLOPT_RESOLVE=>["{$this->host}:{$this->port}:{$this->ip}"],
				CURLOPT_PROTOCOLS=>CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
				CURLOPT_CONNECTTIMEOUT_MS=>1000, CURLOPT_TIMEOUT_MS=>max(1, min(2500, (int)(1000 * ($this->deadline - microtime(true))))),
				CURLOPT_USERAGENT=>'OCN-SEO-Link-Check'
			]);
			if (!curl_exec($ch)) return [0, ''];
			return [curl_getinfo($ch, CURLINFO_HTTP_CODE), (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL)];
		});
	}

	public function trace(string $path, callable $head): array {
		$url = $this->origin . $this->base . ltrim($path, '/');
		$seen = [];
		$steps = [];
		$reason = 'http_limit';
		for ($i = 0; $i <= 3; $i++) {
			$url = $this->validate($url);
			if (!$url) {
				$reason = 'http_blocked';
				break;
			}
			if (isset($seen[$url])) {
				$reason = 'page_redirect_loop';
				break;
			}
			if ($this->remaining-- <= 0 || microtime(true) >= $this->deadline) break;
			$seen[$url] = true;
			[$code, $next] = $head($url);
			$steps[] = $code . ' ' . substr($url, strlen($this->origin));
			if (!$next || !in_array($code, [301,302,303,307,308], true)) {
				$reason = $code ? 'http_response' : 'http_error';
				break;
			}
			$url = $next;
		}
		return ['reason'=>$reason, 'chain'=>implode(' → ', $steps)];
	}

	private function validate(string $url): string {
		if (strlen($url) > 2048 || !str_starts_with($url, $this->origin . $this->base)) return '';
		[$path, $query] = array_pad(explode('?', substr($url, strlen($this->origin)), 2), 2, '');
		$path = rawurldecode($path);
		if (!preg_match('~^/[\pL\pN_./-]*$~uD', $path) || preg_match('~(?:^|/)\.{1,2}(/|$)~', $path)
			|| preg_match('~\.php(?:/|$)~i', $path) && $path !== $this->base . 'index.php') return '';
		foreach ($query === '' ? [] : explode('&', $query) as $pair) {
			if (!preg_match('~^(?:route=(?:product/(?:product|category|manufacturer(?:\.info)?|special|search)|information/(?:information|contact)|cms/blog(?:\.info)?|common/home)|language=[a-zA-Z0-9-]{2,12}|(?:path|page|filter|(?:product|information|manufacturer|article|topic)_id)=[0-9_,]{1,100})$~D', rawurldecode($pair))) return '';
		}
		return $this->origin . implode('/', array_map('rawurlencode', explode('/', $path))) . ($query === '' ? '' : '?' . $query);
	}
}
