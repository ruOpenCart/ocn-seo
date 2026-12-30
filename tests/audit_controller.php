<?php
// php ocn/seo/tests/audit_controller.php
use Opencart\Admin\Controller\Extension\OcnSeo\Other\Seo;
use Opencart\System\Engine\Registry;

const DIR_EXTENSION = __DIR__ . '/fixtures/';
foreach (['registry','controller'] as $file) require dirname(__DIR__, 3) . '/upload/system/engine/' . $file . '.php';
require __DIR__ . '/../ocn_seo.ocmod/admin/controller/other/seo.php';

$registry = new Registry();
$stub = new class {
	public array $data = ['user_token'=>'test'], $get = ['user_token'=>'test'], $server = ['REQUEST_METHOD'=>'POST'];
	public array $post = ['store_id'=>'0','page'=>'1','batch_id'=>'0','mode'=>'history'];
	public array $result = [];
	public function getLanguage(int $id): array { return $this->getLanguages()[$id] ?? []; }
	public function getLanguages(): array {
		return [1=>['language_id'=>1,'code'=>'en-gb','status'=>0],2=>['language_id'=>2,'code'=>'ru-ru','status'=>1]];
	}
	public function getExtensionByCode(string $type, string $code): array { return ['extension'=>'ocn_translate']; }
	public function get(string $name): string { return $name; }
	public function addHeader(string $header): void {}
	public function model(string $route): void {}
	public function language(string $route): void {}
	public function hasPermission(string $action, string $route): bool { return true; }
	public function scan(int $store, int $language, mixed ...$args): array {
		return ['rows'=>[], 'source'=>'ru-ru', 'total'=>0, 'issues'=>[]];
	}
	public function history(int $store, int $language): array { return []; }
	public function view(string $route, array $data): string { return $data['language_name'] ?? $route; }
	public function setOutput(string $json): void { $this->result = json_decode($json, true, 16, JSON_THROW_ON_ERROR); }
	public function write(string $error): void { throw new RuntimeException($error); }
};
foreach (['session','request','language','user','response','log','load','model_localisation_language','model_setting_extension',
	'model_extension_ocn_seo_other_consent_audit','model_extension_ocn_seo_other_link_audit','model_extension_ocn_seo_other_meta_batch'] as $key) {
	$registry->set($key, $stub);
}
$controller = new Seo($registry);
set_error_handler(static function ($code, $message) { throw new ErrorException($message); });
foreach (['consent','links','metaBatch'] as $mode) {
	foreach (['1','2','999'] as $id) {
		$stub->post['language_id'] = $id;
		$stub->post['filter'] = $mode;
		$stub->result = [];
		if ($mode === 'metaBatch') $controller->metaBatch();
		else $controller->audit();
		$ok = $id === '2' || ($mode === 'consent' && $id === '1');
		if (!$ok && !isset($stub->result['error'])) throw new RuntimeException("Unexpected access: $mode $id");
		if ($ok && empty($stub->result['html'])) throw new RuntimeException("Unexpected denial: $mode $id");
		if ($ok && $mode !== 'metaBatch' && $stub->result['html'] !== $stub->getLanguage((int)$id)['code']) {
			throw new RuntimeException("Missing language label: $mode $id");
		}
	}
}
restore_error_handler();
echo "SEO controller language labels and disabled-language access OK\n";
