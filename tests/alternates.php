<?php
// php ocn/seo/tests/alternates.php
use Opencart\Catalog\Controller\Extension\OcnSeo\Other\Meta;
use Opencart\Catalog\Model\Extension\OcnSeo\Other\Alternates;
use Opencart\System\Engine;

const DB_PREFIX = 'test_';
const DIR_EXTENSION = __DIR__ . '/fixtures/';
foreach (['registry', 'controller', 'model', 'config'] as $file) {
	require dirname(__DIR__, 3) . '/upload/system/engine/' . $file . '.php';
}
require dirname(__DIR__, 3) . '/upload/system/library/url.php';
require __DIR__ . '/../ocn_seo.ocmod/catalog/controller/other/meta.php';
require __DIR__ . '/../ocn_seo.ocmod/catalog/model/other/alternates.php';

$r = new Engine\Registry();
$config = new Engine\Config();
$config->set('config_language', 'ru-ru');
$config->set('config_language_catalog', 'ru-ru');
$config->set('config_url', 'https://example.org/shop/');
$config->set('config_seo_url', true);
foreach (['status', 'canonical', 'router', 'url_language'] as $key) {
	$config->set('other_seo_' . $key, true);
}
$stub = new class {
	public array $get = ['route'=>'product/product', 'product_id'=>'40'];
	public array $server = ['REQUEST_URI'=>'/shop/phone'];
	public array $languages = [['code'=>'ru-ru', 'language_id'=>2], ['code'=>'en-gb', 'language_id'=>1]];
	public array $ids = [1,2];
	public bool $collision = false;
	public string $origin = 'https://example.org';
	public function model(string $route): void {}
	public function getLanguages(): array { return $this->languages; }
	public function query(string $sql): object {
		return (object)['rows'=>array_map(static fn($id)=>['language_id'=>$id], $this->ids)];
	}
	public function rewrite(string $url): string {
		$english = str_contains($url,'language=en-gb') && !$this->collision;
		$home = str_contains($url,'common/home');
		return $this->origin . '/shop/' . ($home ? 'en-gb' : ($english ? 'en-gb/mobile' : 'phone'));
	}
};
foreach (['db','load','request','model_localisation_language'] as $name) $r->set($name, $stub);
$r->set('config', $config);
$r->set('model_extension_ocn_seo_other_alternates', new Alternates($r));
$url = new Opencart\System\Library\Url('https://example.org/shop/');
$url->addRewrite($stub);
$r->set('url', $url);
$meta = new Meta($r);
$render = static function (int $expected, bool $noindex = false, string $head = '') use ($stub, $meta): array {
	$route = 'common/header';
	$html = '<head><base href="https://example.org/shop/">' . $head . '</head>';
	$data = ['ocn_seo_canonical'=>$stub->origin . $stub->server['REQUEST_URI'], 'ocn_seo_noindex'=>$noindex];
	$meta->after($route, $data, $html);
	preg_match_all('/<link rel="alternate" hreflang="([^"]+)" href="([^"]+)"/', $html, $matches);
	if (count($matches[0]) !== $expected) throw new RuntimeException($html);
	return array_combine($matches[1], $matches[2]);
};
$set = $render(3);
if ($set !== ['ru-ru'=>'https://example.org/shop/phone', 'en-gb'=>'https://example.org/shop/en-gb/mobile', 'x-default'=>'https://example.org/shop/phone']) throw new RuntimeException('Wrong language links');
$config->set('config_language','en-gb');
$stub->server['REQUEST_URI'] = '/shop/en-gb/mobile';
if ($render(3) !== $set) throw new RuntimeException('Not reciprocal');
$stub->origin = 'https://second.test';
$config->set('config_store_id', 7);
$config->set('config_url', $stub->origin . '/shop/');
$second = new Opencart\System\Library\Url($stub->origin . '/shop/');
$second->addRewrite($stub);
$r->set('url', $second);
if ($render(3)['ru-ru'] !== 'https://second.test/shop/phone') throw new RuntimeException('Shop domain leak');
$stub->ids = [1];
$render(0);
$stub->ids = [1,2];
$stub->origin = 'https://example.org';
$config->set('config_store_id', 0);
$config->set('config_url', $stub->origin . '/shop/');
$r->set('url',$url);
$render(0, true);
$render(0, false, '<link hreflang="en-gb" rel="alternate" href="/">');
$stub->ids = [1];
$render(0);
$stub->ids = [1,2];
$stub->collision = true;
$render(0);
$stub->collision = false;
$stub->get['ocf_stock'] = 1;
$render(0);
$stub->get = ['route'=>'common/home'];
$stub->server['REQUEST_URI'] = '/shop/en-gb';
$config->set('config_description',[1=>['meta_title'=>'Shop'],2=>['meta_title'=>'']]);
$render(0);
$config->set('config_description',[1=>['meta_title'=>'Shop'],2=>['meta_title'=>'Магазин']]);
if ($render(3)['x-default'] !== 'https://example.org/shop/') throw new RuntimeException('Wrong home language');
$config->set('ocn_seo_not_found_page',true);
$render(0);
$config->set('ocn_seo_not_found_page',false);
array_pop($stub->languages);
$render(0);
echo "Reciprocal alternates, language coverage and exclusions OK\n";
