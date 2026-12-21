<?php
// php ocn/seo/tests/link_audit.php
use Opencart\System\Engine\Registry;
use Opencart\Admin\Model\Extension\OcnSeo\Other\LinkAudit;

const DB_PREFIX = 'test_';
const HTTP_CATALOG = 'https://test.invalid/shop/';
require dirname(__DIR__, 3) . '/upload/system/engine/registry.php';
require dirname(__DIR__, 3) . '/upload/system/engine/model.php';
require __DIR__ . '/../ocn_seo.ocmod/admin/model/other/link_audit.php';

$mock = new class {
	public bool $allowed = true, $history = true;
	public function get(string $key): mixed { return $key === 'other_seo_url_suffix' ? '.html' : true; }
	public function hasPermission(string $action, string $route): bool { return $this->allowed && $route === 'catalog/product'; }
	public function escape(string $value): string { return addslashes($value); }
	public function query(string $sql): object {
		$description = <<<'HTML'
<a href="https://test.invalid/shop/phone.html">on</a>
<a href="/shop/old">old</a>
<a href="index.php?route=product/product&amp;product_id=42&amp;token=secret">off</a>
<a href="./no-such?email=secret">missing</a>
<a href="/shop/en-gb/phone.html">English</a>
<a href="/shop/en-gb/old">Only Russian history exists</a>
<a href="https://example.org/shop/external">external</a>
<a href="//test.invalid/outside">outside</a>
<a href="mailto:example@example.org">mail</a>
<a href="#anchor">anchor</a>
HTML;
		$rows = match (true) {
			str_contains($sql,'test_language') => [['code'=>'ru-ru','language_id'=>2],['code'=>'en-gb','language_id'=>1]],
			str_contains($sql,'information_schema') => $this->history ? [['t'=>'test_ocn_seo_url_history']] : [],
			str_contains($sql,'d.description FROM') => [['id'=>8,'name'=>'Example','description'=>htmlspecialchars($description)]],
			str_contains($sql,'test_seo_url') => [
				['key'=>'product_id','value'=>'40','keyword'=>'phone','language_id'=>2],
				['key'=>'product_id','value'=>'41','keyword'=>'phone','language_id'=>1]
			],
			str_contains($sql,'test_ocn_seo_url_history') && $this->history => [['key'=>'product_id','value'=>'40','keyword'=>'old','language_id'=>2]],
			str_contains($sql,'AS enabled') && str_contains($sql,'language_id=2') => [['id'=>40,'enabled'=>1],['id'=>42,'enabled'=>0]],
			str_contains($sql,'AS enabled') && str_contains($sql,'language_id=1') => [['id'=>41,'enabled'=>1]],
			default => throw new RuntimeException($sql)
		};
		return (object)['rows'=>$rows];
	}
};
$r = new Registry();
foreach (['db','config','user'] as $key) $r->set($key,$mock);
$audit = new LinkAudit($r);
$report = $audit->scan(0,2);
if ($report['checked'] !== 6 || $report['total'] !== 4 || str_contains(json_encode($report),'secret') ||
	array_column($report['issues'],'reason') !== ['redirect','inactive','missing','missing']) {
	throw new RuntimeException(json_encode($report));
}
$page = $audit->scan(0,2,1,1);
if (!$page['truncated'] || $page['issues'] !== [$report['issues'][1]]) throw new RuntimeException('Pagination');
$mock->history = false;
if ($audit->scan(0,2)['issues'][0]['reason'] !== 'missing') throw new RuntimeException('No history table');
$mock->allowed = false;
if ($audit->scan(0,2)['checked']) throw new RuntimeException('Access control');
echo "Link audit checks passed\n";
