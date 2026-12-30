<?php
// php ocn/seo/tests/listing.php
use Opencart\Catalog\Controller\Extension\OcnSeo\Other\Meta;
use Opencart\System\Engine;

const DB_PREFIX = 'test_';
const DIR_EXTENSION = __DIR__ . '/fixtures/';
foreach (['registry', 'controller', 'config'] as $file) {
	require dirname(__DIR__, 3) . '/upload/system/engine/' . $file . '.php';
}
require dirname(__DIR__, 3) . '/upload/system/library/url.php';
require __DIR__ . '/../ocn_seo.ocmod/catalog/controller/other/meta.php';

function check(bool $condition, string $message): void {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$registry = new Engine\Registry();
$config = new Engine\Config();
$config->set('config_language', 'en-gb');
$config->set('config_language_catalog', 'en-gb');
$config->set('config_url', 'https://example.org/shop/');
foreach (['status', 'pagination', 'canonical', 'noindex'] as $feature) {
	$config->set('other_seo_' . $feature, true);
}
$config->set('other_seo_noindex_params', 'sort, order, limit, filter*, search, tag');
$registry->set('config', $config);
$registry->set('url', new Opencart\System\Library\Url('https://example.org/shop/'));
$stub = new class {
	public array $get = [], $server = ['REQUEST_URI' => '/shop/desktops?page=2'], $headers = [], $calls = [];
	public function language(string $route, string $prefix): void {}
	public function controller(string $route): void { $this->calls[] = $route; }
	public function get(string $key): string { return ' - page %d'; }
	public function addHeader(string $header): void { $this->headers[] = $header; }
	public function query(string $sql): object { return (object)['row' => ['path' => '20_27']]; }
};
foreach (['request', 'load', 'language', 'response', 'db'] as $key) {
	$registry->set($key, $stub);
}
$meta = new Meta($registry);
$page = static function (array $get) use ($meta, $stub): array {
	$stub->get = $get;
	$code = $output = '';
	$route = 'common/header';
	$data = ['title' => 'Shop', 'links' => [['rel' => 'prev', 'href' => 'first'], ['rel' => 'canonical', 'href' => 'old']]];
	$meta->before($route, $data, $code, $output);
	return $data;
};
$get = ['route' => 'product/category', 'path' => '27', 'page' => '2'];
$route = 'common/pagination';
$stub->get = $get;
$args = [['page' => 2, 'limit' => 5, 'total' => 5, 'url' => 'https://example.org/shop/other?page={page}']];
$meta->pagination($route, $args);
check(!$config->get('ocn_seo_missing_page'), 'ignored unrelated pagination');
$args[0]['url'] = 'https://example.org/shop/desktops?page=%7Bpage%7D';
$args[0]['total'] = 6;
$meta->pagination($route, $args);
$data = $page($get);
check($data['title'] === 'Shop - page 2' && !$data['ocn_seo_noindex'], 'valid page');
check(str_ends_with($data['ocn_seo_canonical'], 'language=en-gb&amp;path=20_27&amp;page=2'), 'localized canonical');
foreach (['filter', 'ocf_stock', 'ocf_brand', 'sort', 'limit'] as $key) {
	$data = $page($get + [$key => '1']);
	check($data['ocn_seo_noindex'] && count($data['links']) === 1, $key);
	check(str_ends_with($data['ocn_seo_canonical'], 'path=20_27'), 'base canonical');
}
$config->set('config_store_id', 7);
$config->set('config_url', 'https://second.test/shop/');
$registry->set('url', new Opencart\System\Library\Url('https://second.test/shop/'));
check(str_starts_with($page($get)['ocn_seo_canonical'], 'https://second.test/shop/'), 'second shop canonical');
check(str_ends_with($page($get)['ocn_seo_canonical'], 'page=2'), 'second shop pagination');
check($page($get + ['filter'=>'1'])['ocn_seo_noindex'], 'second shop filter');
$config->set('config_store_id', 0);
$config->set('config_url', 'https://example.org/shop/');
$registry->set('url', new Opencart\System\Library\Url('https://example.org/shop/'));
check($page(['route' => 'common/home', 'page' => 3])['title'] === 'Shop', 'ignore non-listing');
$config->set('config_name', 'Demo Store');
$data = ['title' => '', 'links' => []];
$header = 'common/header';
$code = $output = '';
$meta->before($header, $data, $code, $output);
check($data['title'] === 'Demo Store', 'home title without translation');
$stub->get = $get;
$args[0]['total'] = 5;
$meta->pagination($route, $args);
$data = $page($get);
check(!$data['links'] && $data['ocn_seo_noindex'], 'no canonical on missing page');
check(in_array('HTTP/1.1 404 Not Found', $stub->headers, true), 'missing page status');
check($stub->calls === ['extension/ocn_seo/other/redirect.missing'], 'one log call');
echo "Listing pagination, filters, canonical and 404 OK\n";
