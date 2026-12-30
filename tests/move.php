<?php
// php ocn/seo/tests/move.php (pdo_sqlite)
use Opencart\Admin\Controller\Extension\OcnSeo\Event\History;
use Opencart\Admin\Model\Extension\OcnSeo\Other\{CategoryMap, ConsentAudit, LinkAudit};
use Opencart\Extension\OcnSeo\System\Library\LinkProbe;
use Opencart\System\Engine\Registry;
use Opencart\System\Library\DB;

const DB_PREFIX = 'oc_';
const DIR_EXTENSION = __DIR__ . '/fixtures/';
const HTTP_CATALOG = 'https://store.test/shop/';
$core = dirname(__DIR__, 3) . '/upload/system/';
foreach (['engine/registry', 'engine/model', 'engine/controller', 'library/db', 'library/cache'] as $file) require $core . $file . '.php';
foreach (['category_map','consent_audit','link_audit'] as $file) require __DIR__ . '/../ocn_seo.ocmod/admin/model/other/' . $file . '.php';
require __DIR__ . '/../ocn_seo.ocmod/admin/controller/event/history.php';
function check(bool $ok, string $message): void {
	if (!$ok) throw new RuntimeException($message);
}

$db = new class extends DB {
	public PDO $pdo;
	private int $count = 0;
	public function __construct() {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->sqliteCreateFunction('DATABASE', static fn() => 'test');
		$this->pdo->sqliteCreateFunction('NOW', static fn() => '2026-01-01 00:00:01');
	}
	public function countAffected(): int { return $this->count; }
	public function query(string $sql): object {
		$sql = str_replace(['START TRANSACTION',' FOR UPDATE','BINARY '], ['BEGIN','',''], $sql);
		$sql = preg_replace("/GROUP_CONCAT\(`path_id` ORDER BY `level` SEPARATOR '_'\)/", "GROUP_CONCAT(path_id,'_')", $sql);
		if (str_contains($sql, ' LIKE ')) $sql = preg_replace("/LIKE ('[^']+')/", "LIKE $1 ESCAPE '\\\\'", $sql);
		$query = $this->pdo->query($sql);
		$this->count = $query->rowCount();
		$rows = $query->fetchAll(PDO::FETCH_ASSOC);
		return (object)['rows'=>$rows, 'row'=>$rows[0] ?? [], 'num_rows'=>count($rows)];
	}
	public function escape(string $value): string { return substr($this->pdo->quote($value), 1, -1); }
};
$registry = new Registry();
$registry->set('db', $db);
$registry->set('cache', new class extends \Opencart\System\Library\Cache {
	public function __construct() {}
	public function get(string $key) { return true; }
});
$stub = new class {
	public array $post = ['category_id'=>8], $data = [];
	public function get(string $key): mixed { return match ($key) {
		'config_language_catalog'=>'ru-ru', 'other_seo_url_suffix'=>'', default=>true
	}; }
	public function getOutput(): string { return '{"success":"ok"}'; }
	public function hasPermission(string $action, string $route): bool { return $route !== 'catalog/category' || $action === 'modify'; }
};
foreach (['session','request','response','user','config'] as $key) $registry->set($key, $stub);
$db->pdo->exec("CREATE TABLE oc_category (category_id, status);
	CREATE TABLE oc_category_to_store (category_id, store_id);
	CREATE TABLE oc_category_description (category_id, language_id, name);
	CREATE TABLE oc_category_path (category_id, path_id, level);
	CREATE TABLE oc_seo_url(store_id, language_id, `key`, value TEXT, keyword TEXT COLLATE NOCASE);
	CREATE TABLE oc_ocn_seo_url_history(store_id, language_id, `key`, value TEXT, keyword TEXT COLLATE NOCASE, date_added, PRIMARY KEY (store_id,language_id,keyword));
	INSERT INTO oc_category VALUES(8,1),(9,1);
	INSERT INTO oc_category_to_store VALUES(8,0),(9,0),(8,1);
	INSERT INTO oc_category_description VALUES(8,2,'A'),(9,2,'B');
	INSERT INTO oc_category_path VALUES(8,8,0),(9,8,0),(9,9,1);
	INSERT INTO oc_seo_url VALUES(0,2,'path','8','old'),(0,2,'path','8_9','old/child'),(1,2,'path','8','other-store');");
$map = new CategoryMap($registry);
$history = new History($registry);
$route = 'catalog/category.save';
$args = [];
$output = null;
$map->run('map_start',0,2,8,'');
$history->before($route,$args);
$db->pdo->exec("UPDATE oc_category_path SET level=level+1;
	INSERT INTO oc_category_path VALUES(8,5,0),(9,5,0);
	UPDATE oc_seo_url SET value='5_' || value, keyword='new/' || keyword WHERE store_id=0;");
$history->after($route,$args,$output);
$preview = $map->run('map_show',0,2,0,'');
check(!$preview['blocked'] && count($preview['rows']) === 2, 'Parent and child preview');
check($map->run('map_show',1,2,0,'')['state']==='empty','Shop isolation');
check(!$db->query('SELECT * FROM oc_ocn_seo_url_history')->num_rows,'No writes before preview');
$loop = $preview['rows'][0];
$loop['from'] = $loop['to'];
check(!$map->validate(0,2,[$loop])[0]['valid'],'Self-loop');
$db->pdo->exec("INSERT INTO oc_seo_url VALUES(0,2,'path','10','old')");
try {
	$map->run('map_apply',0,2,0,$preview['ticket']);
	throw new RuntimeException('Allowed occupied source');
} catch (InvalidArgumentException) {}
$db->pdo->exec("DELETE FROM oc_seo_url WHERE value='10'; INSERT INTO oc_seo_url VALUES(1,2,'path','10','old')");
$done = $map->run('map_apply',0,2,0,$preview['ticket']);
check($db->query("SELECT * FROM oc_ocn_seo_url_history WHERE value IN ('5_8','5_8_9')")->num_rows===2,'Applied correct paths');
$db->pdo->exec("UPDATE oc_ocn_seo_url_history SET value='changed' WHERE keyword='old'");
$undo = $map->run('map_undo',0,2,0,$done['ticket']);
check($undo['skipped']===1 && $db->query('SELECT value FROM oc_ocn_seo_url_history')->row['value']==='changed','Undo preserves edits');
$db->pdo->exec("CREATE TABLE oc_setting(setting_id INTEGER PRIMARY KEY, store_id, `key`, value);
	CREATE TABLE oc_information(information_id, status);
	CREATE TABLE oc_information_to_store(information_id, store_id);
	CREATE TABLE oc_information_description(information_id, language_id, title, description);
	INSERT INTO oc_setting(store_id,`key`,value) VALUES(0,'config_checkout_id',6),(0,'config_account_id',7),(0,'module_quick_order_status',1),(0,'module_quick_order_information_id',8);
	INSERT INTO oc_information VALUES(6,1),(7,1),(8,1);
	INSERT INTO oc_information_to_store VALUES(6,0),(7,0),(8,0),(6,1);
	INSERT INTO oc_information_description VALUES(6,2,'A','B'),(6,1,'EN','<p>&nbsp;</p>'),(7,1,'A','B');");
$audit = new ConsentAudit($registry);
check(array_column($audit->scan(0,1)['rows'],'state')===['available','untranslated','untranslated'],'Consent translations');
check(array_column($audit->scan(1,2)['rows'],'state')===['inactive','available'],'No Quick Order inheritance or foreign article');
$db->pdo->exec("CREATE TABLE oc_module(module_id, name, setting, code);
	CREATE TABLE oc_language(language_id,code,status);
	INSERT INTO oc_language VALUES(1,'en-gb',1),(2,'ru-ru',1);
	ATTACH DATABASE ':memory:' AS information_schema;
	CREATE TABLE information_schema.TABLES(TABLE_SCHEMA,TABLE_NAME);");
$menu = $db->pdo->prepare("INSERT INTO oc_module VALUES(1,'Nav',?,'ocn_menu_builder.menu_builder')");
foreach ([0,1] as $store) $menu->execute([json_encode(['store_id'=>$store, 'status'=>1,'nodes'=>[['status'=>1,'type'=>'link','name'=>[2=>'Test'],'href'=>'/shop/missing-'.$store]]])]);
$registry->set('user', new class {
	public function hasPermission(string $action, string $route): bool { return str_contains($route, 'menu_builder'); }
});
$links = (new LinkAudit($registry))->scan(0,2);
check($links['checked']===1 && $links['issues'][0]['url']==='/missing-0','Local menu only');
$probe = new LinkProbe(HTTP_CATALOG);
$loop = $probe->trace('/first', static fn($url)=>[301,HTTP_CATALOG . (str_ends_with($url,'first') ? 'second' : 'first')]);
check($loop['reason']==='page_redirect_loop' && substr_count($loop['chain'],'301')===2,'HTTP loop');
foreach (['https://store.test.example/shop/', HTTP_CATALOG.'%2e%2e/admin', HTTP_CATALOG.'?token=x','https://store.test/other/'] as $target) {
	check($probe->trace('/a',static fn()=>[302,$target])['reason']==='http_blocked','HTTP scope');
}
$hop = 0;
check($probe->trace('/start',static function () use (&$hop) { return [301, HTTP_CATALOG . ++$hop]; })['reason']==='http_limit' && $hop===4,'Hop cap');
check($probe->trace('/x?page=2&filter=3',static fn()=>[404,''])['chain']==='404 /shop/x?page=2&filter=3','Page and filter');
echo "Category map, stores, translations, menu and HTTP checks passed\n";
