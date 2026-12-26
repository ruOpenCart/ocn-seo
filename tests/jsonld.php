<?php
// php ocn/seo/tests/jsonld.php
use Opencart\Catalog\Controller\Extension\OcnSeo\Other\Jsonld;
use Opencart\System\Engine;

foreach (['registry', 'controller', 'config'] as $file) {
	require dirname(__DIR__, 3) . '/upload/system/engine/' . $file . '.php';
}
require __DIR__ . '/../ocn_seo.ocmod/catalog/controller/other/jsonld.php';

$registry = new Engine\Registry();
$config = new Engine\Config();
$config->set('other_seo_status', true);
$config->set('other_seo_jsonld', true);
$config->set('config_name', 'Demo');
$config->set('config_url', 'https://example.org/');
$registry->set('config', $config);
$request = (object)['server' => []];
$registry->set('request', $request);
$event = new Jsonld($registry);
$route = 'product/product';
$data = [];
$html = "\xEF\xBB\xBF\n<!DOCTYPE html><html><body>Demo</BODY></html>";

foreach ([
	[[], '{"price":10,"html":"</body>"}'],
	[[], '<div>Demo</div>'],
	[[], ''],
	[['HTTP_X_OCN_DATA' => '1'], $html],
	[['REDIRECT_HTTP_X_OCN_DATA' => '1'], $html]
] as [$server, $original]) {
	$request->server = $server;
	$output = $original;
	$event->page($route, $data, $output);
	if ($output !== $original) {
		throw new RuntimeException('Data response changed by JSON-LD');
	}
}

$request->server = [];
$route = 'common/home';
$output = $html;
$event->page($route, $data, $output);
if (!preg_match('~<script type="application/ld\+json">(.*?)</script>\s*</BODY>~', $output, $matches)
	|| json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR)['@type'] !== 'Organization') {
	throw new RuntimeException('Missing organization markup');
}

echo "JSON-LD OK\n";
