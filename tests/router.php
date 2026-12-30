<?php
// php ocn/seo/tests/router.php
use Opencart\Catalog\Controller\Extension\OcnSeo\Startup\Router;
use Opencart\System\Engine;

const DIR_EXTENSION = __DIR__ . '/fixtures/';
foreach (['registry','controller','config','action'] as $file) {
	require dirname(__DIR__, 3) . '/upload/system/engine/' . $file . '.php';
}
require dirname(__DIR__, 3) . '/upload/system/library/url.php';
require __DIR__ . '/../ocn_seo.ocmod/catalog/controller/startup/router.php';

function visit(string $address, string $expected, string $method = 'GET'): void {
	$r = new Engine\Registry();
	$config = new Engine\Config();
	$r->set('config', $config);
	foreach (['config_seo_url','other_seo_status','other_seo_router','other_seo_url_redirect','other_seo_url_language'] as $key) {
		$config->set($key, true);
	}
	$config->set('other_seo_url_history', str_starts_with($address, '/former'));
	$config->set('config_url', 'https://example.org/shop/');
	$config->set('config_language', 'ru-ru');
	$config->set('config_language_catalog', 'ru-ru');
	$config->set('config_language_id', 2);
	$config->set('action_error', 'error/not_found');
	$config->set('action_default', 'common/home');

	$stub = new class($config) {
		public array $get = [], $server = [];
		public string $location = '';
		public function __construct(private Engine\Config $config) {}
		public function clean(mixed $data): mixed { return $data; }
		public function register(): void {}
		public function model(): void {}
		public function getHooks(): array { return []; }
		public function controller(string $route): void {
			if ($route === 'startup/language') {
				$this->config->set('config_language', $this->get['language']);
			}
		}
		public function redirect(string $url, int $status): void {
			$this->location = $status . ' ' . str_replace('https://example.org/shop/', '/', $url);
		}
		public function getLanguages(): array {
			return [['code'=>'ru-ru','language_id'=>2],['code'=>'en-gb','language_id'=>1]];
		}
		public function getUrlsByKeywords(array $keywords): array {
			$rows = [];
			foreach ([[2,'path','20','desktops'],[2,'product_id','40','phone'],[1,'product_id','43','phone'],
				[1,'language','en-gb','en'],[2,'route','information/contact','contact']] as [$language_id,$key,$value,$keyword]) {
				if (in_array($keyword, array_map('strtolower', $keywords), true)) $rows[] = compact('language_id','key','value','keyword');
			}
			return $rows;
		}
		public function getKeywords(array $excluded, int $id): array {
			return ['language=en-gb'=>['keyword'=>'en'],'route=product/category'=>['keyword'=>'catalog']];
		}
		public function getKeyword(string $key, string $value, int $id): array {
			return $value === ($id === 1 ? '43' : '40') ? ['keyword'=>'phone'] : [];
		}
		public function getHistoryByKeywords(array $keywords): array {
			return [['key'=>'path','value'=>'20','keyword'=>'former','language_id'=>2]];
		}
		public function getCategoryPaths(): array { return [20=>'20']; }
		public function getItemKeywords(): array { return ['20'=>['keyword'=>'desktops']]; }
	};
	foreach (['event','request','response','load','model_extension_ocn_seo_other_url','model_localisation_language'] as $name) $r->set($name, $stub);
	if ($config->get('other_seo_url_history')) {
		require_once dirname(__DIR__, 3) . '/upload/system/library/db.php';
		require_once dirname(__DIR__, 3) . '/upload/system/library/cache.php';
		$r->set('db', new class extends \Opencart\System\Library\DB {public function __construct() {}});
		$r->set('cache', new class extends \Opencart\System\Library\Cache {
			public function __construct() {}
			public function get(string $key) {return true;}
		});
	}
	$stub->server = ['REQUEST_URI'=>'/shop'.$address,'REQUEST_METHOD'=>$method];
	parse_str(parse_url($address, PHP_URL_QUERY) ?? '', $_GET);
	$path = trim(parse_url($address, PHP_URL_PATH), '/');
	if ($path !== '' && $path !== 'index.php') $_GET['_route_'] = $path;
	if ($method === 'ADMIN') {
		$r->set('request', (object)['get' => [], 'server' => $stub->server]);
	}
	(new Router($r))->index();
	if (in_array($method, ['ADMIN', 'CLI'], true)) {
		if ($stub->location || $r->get('request')->get || !$r->has('url')) throw new RuntimeException('Synthetic request decoded or lost URL builder');
		return;
	}
	$actual = $stub->location ?: $stub->get['route'] . (isset($stub->get['product_id']) ? ':' . $stub->get['product_id'] : '');
	if ($actual !== $expected) throw new RuntimeException("$address got $actual instead of $expected");
}

visit('/index.php?route=extension/ocn_admin/other/admin.service', '', 'ADMIN');
visit('/phone', '', 'CLI');
visit('/phone', 'product/product:40');
visit('/en/phone', 'product/product:43');
visit('/phone?language=en-gb', '301 /en/phone');
visit('/phone?language=zz', '301 /phone');
visit('/phone?route=common/home', '301 /phone');
visit('/phone/phone', 'error/not_found');
visit('/phone/contact', 'error/not_found');
visit('/phone/en', 'error/not_found');
visit('/desktops/phone', '301 /phone');
visit('/desktops?product_id=40', '301 /desktops');
visit('/desktops?page=01&filter=4', '301 /desktops?filter=4');
visit('/desktops?page=bad', '301 /desktops');
visit('/index.php?route=product/category&path=999', 'product/category');
visit('/PHONE/', 'product/product:40', 'POST');
visit('/PHONE/', '301 /phone', 'HEAD');
visit('/former?page=2&filter=4', '301 /desktops?filter=4&page=2');
echo "Router tests passed\n";
