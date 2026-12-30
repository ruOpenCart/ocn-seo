<?php
// php ocn/seo/tests/page_audit.php (dom, pdo_sqlite)
use Opencart\Admin\Controller\Extension\OcnSeo\Event\History;
use Opencart\Admin\Model\Extension\OcnSeo\Other\PageAudit;
use Opencart\Extension\OcnSeo\System\Library\Redirect;
use Opencart\System\Engine\Registry;
use Opencart\System\Library\DB;

const DB_PREFIX = 'oc_';
const DIR_EXTENSION = __DIR__ . '/fixtures/';
$core = dirname(__DIR__, 3) . '/upload/system/';
foreach (['engine/registry', 'engine/model', 'engine/controller', 'library/db'] as $file) {
	require $core . $file . '.php';
}
require __DIR__ . '/../ocn_seo.ocmod/admin/model/other/page_audit.php';
require __DIR__ . '/../ocn_seo.ocmod/admin/controller/event/history.php';

function check(bool $ok, string $message): void {
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

$db = new class extends DB {
	public PDO $pdo;
	public array $writes = [];
	public function __construct() {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->sqliteCreateFunction('DATABASE', static fn() => 'test');
	}
	public function query(string $sql): object {
		if (!str_starts_with($sql, 'SELECT')) {
			$this->writes[] = $sql;
			return (object)['rows' => [], 'num_rows' => 0];
		}
		$rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
		return (object)['rows' => $rows, 'row' => $rows[0] ?? [], 'num_rows' => count($rows)];
	}
	public function escape(string $value): string {
		return substr($this->pdo->quote($value), 1, -1);
	}
};

$registry = new Registry();
$registry->set('db', $db);
$model = new PageAudit($registry);
$html = '<head><link rel="canonical" href="https://EXAMPLE.org:443/shop/?a=1&amp;b=2">'
	. '<link rel="alternate" hreflang="en-GB" href="https://example.org/shop/?a=1&amp;b=2">'
	. '<link rel="alternate" hreflang="ru-RU" href="https://example.org/shop/ru">'
	. '<link rel="alternate" hreflang="x-default" href="https://example.org/shop/?a=1&amp;b=2"></head>';
$url = 'https://example.org/shop/?a=1&b=2';
check(array_column($model->markup($url, $html), 'status') === ['canonical_self', 'hreflang_self', 'noindex_absent'], 'Escaped queries, host case and x-default');
$addTag = static fn(string $tag): string => str_replace('</head>', $tag . '</head>', $html);
check($model->markup($url, $addTag('<meta name="googlebot" content="none">'))[1]['status'] === 'hreflang_noindex', 'Crawler-specific none');
check($model->markup($url, $addTag('<meta name="viewport" content="noindex">'))[2]['status'] === 'noindex_absent', 'Ignore unrelated metadata');
check($model->markup($url, $addTag('<link rel="canonical" href="/">'))[0]['status'] === 'canonical_multiple', 'Multiple tags');
check($model->markup($url, $addTag('<link rel="alternate" hreflang="EN-gb" href="https://example.org/shop/2">'))[1]['status'] === 'hreflang_invalid', 'Duplicate language');
check($model->markup('https://example.org/shop/other', $html)[1]['status'] === 'hreflang_no_self', 'Missing reference to original page');
check($model->markup($url, '<head><link rel="canonical" href="/shop/"></head>')[0]['status'] === 'canonical_invalid', 'Relative canonical');
check($model->markup($url, '<head></head><body><link rel="canonical" href="/shop/"></body>')[0]['status'] === 'canonical_missing', 'Head only');

$db->pdo->exec("ATTACH DATABASE ':memory:' AS information_schema;
	CREATE TABLE information_schema.TABLES(TABLE_SCHEMA, TABLE_NAME);
	CREATE TABLE oc_ocn_seo_redirect(redirect_id INTEGER PRIMARY KEY, from_url TEXT COLLATE NOCASE, to_url TEXT, status INTEGER, code INTEGER);");
$root = 'https://example.org/shop/';
check($model->redirects('/first', $root)['status'] === 'redirect_absent', 'Missing tables do not mutate schema');
$db->pdo->exec("INSERT INTO information_schema.TABLES VALUES('test','oc_ocn_seo_redirect');
	INSERT INTO oc_ocn_seo_redirect VALUES
	(1,'/first','/second',1,301),(2,'/second/','https://example.org:443/shop/third',1,302),
	(3,'/third','https://example.org/other/outside',1,301),(4,'/third','/first',0,301),
	(5,'/old/*','/new/*',1,301),(6,'/new/p?q=4','/old/p?q=4',1,302),
	(7,'/first?param=1','https://other.test/end',1,302),
	(8,'/new/','/wrong',1,301);");
$trace = $model->redirects($root . 'First', $root);
check($trace['status'] === 'redirect_chain' && array_column($trace['steps'], 'code') === [301,302,301], 'Exact, slash fallback and subdirectory boundary');
check($model->redirects('/old/p?q=4', $root)['status'] === 'redirect_loop', 'Wildcard, preserved query and cycle');
check($model->redirects('/first?param=1', $root)['status'] === 'redirect_single', 'Query-specific rule takes precedence');
try {
	$model->redirects('https://example.org/shop-elsewhere/first', $root);
	throw new RuntimeException('Outside the selected store');
} catch (InvalidArgumentException) {
}
check(!$db->writes, 'Diagnostics do not write data');
check(Redirect::refererOrigin('https://example.org/account/token?email=person@example.org') === 'https://example.org', 'Keep origin, omit personal data');
check(Redirect::refererOrigin('https://person:password@example.org/account') === '', 'Omit user information');
$db->pdo->exec("INSERT INTO oc_ocn_seo_redirect VALUES (99,'/long/*','/long/next/*',1,301)");
check($model->redirects('/long/a', $root)['status'] === 'redirect_limit', 'Bound the chain');

$stub = new class {
	public array $post = ['seo_url_id' => '1'];
	public array $row = ['store_id' => 0, 'language_id' => 2, 'key' => 'product_id', 'value' => '123', 'keyword' => 'old'];
	public string $output = '{"success":"ok"}';
	public bool $canModify = true;
	public function get(string $key): bool { return true; }
	public function getOutput(): string { return $this->output; }
	public function model(string $route): void {}
	public function getSeoUrl(int $id): array { return $this->row; }
	public function hasPermission(string $type, string $route): bool { return $this->canModify; }
};
foreach (['cache', 'config', 'response', 'request', 'user', 'load', 'model_design_seo_url'] as $name) {
	$registry->set($name, $stub);
}

require $core . 'library/cache.php';
$registry->set('cache', new class extends \Opencart\System\Library\Cache {
	public function __construct() {}
	public function get(string $key) { return true; }
});
$history = new History($registry);
$route = 'design/seo_url.save';
$args = [];
$output = null;
$history->before($route, $args);
$stub->row['keyword'] = 'new';
$history->after($route, $args, $output);
check(count($db->writes) === 2 && str_contains($db->writes[1], "'product_id', '123', 'old'"), 'A successful rename records old keyword');
$db->writes = [];
$history->before($route, $args);
$stub->row['language_id'] = 1;
$stub->row['keyword'] = 'different-language';
$history->after($route, $args, $output);
check(count($db->writes) === 1 && str_starts_with($db->writes[0], 'DELETE'), 'Changing a language must not create a redirect');
$db->writes = [];
$history->before($route, $args);
$stub->output = '{"error":"failed"}';
$history->after($route, $args, $output);
check(!$db->writes, 'Failed saves do not change redirect history');
$stub->canModify = false;
$history->before($route, $args);
$stub->output = '{"success":"ok"}';
$history->after($route, $args, $output);
check(!$db->writes, 'Denied design permission');
echo "SEO page audit and design history OK\n";
