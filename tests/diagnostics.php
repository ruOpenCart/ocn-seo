<?php
// php ocn/seo/tests/diagnostics.php (pdo_sqlite)
use Opencart\Admin\Model\Extension\OcnSeo\Other\Diagnostics;
use Opencart\System\Engine\Registry;

const DB_PREFIX = 'oc_';
require dirname(__DIR__, 3) . '/upload/system/engine/registry.php';
require dirname(__DIR__, 3) . '/upload/system/engine/model.php';
require __DIR__ . '/../ocn_seo.ocmod/admin/model/other/diagnostics.php';

function check(bool $ok, string $message): void {
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

$db = new class {
	public PDO $pdo;
	public function __construct() {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->sqliteCreateFunction('NOW', static fn() => '2026-01-01');
		$this->pdo->sqliteCreateFunction('DATABASE', static fn() => 'test');
	}
	public function query(string $sql): object {
		check(str_starts_with($sql, 'SELECT'), 'Audit must be read-only');
		$rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
		return (object)['rows' => $rows, 'num_rows' => count($rows)];
	}
	public function escape(string $value): string { return $value; }
};
$user = new class {
	public array $denied = [];
	public function hasPermission(string $permission, string $route): bool {
		return $permission === 'access' && !in_array($route, $this->denied, true);
	}
};
$r = new Registry();
$r->set('db', $db);
$r->set('user', $user);
$config = new class {
	public array $settings = ['other_seo_status'=>1, 'other_seo_fields'=>1];
	public function get(string $key): int { return $this->settings[$key]; }
};
$r->set('config', $config);
$model = new Diagnostics($r);
$pdo = $db->pdo;
$pdo->exec("ATTACH DATABASE ':memory:' AS information_schema;
	CREATE TABLE information_schema.TABLES(TABLE_SCHEMA, TABLE_NAME);
	CREATE TABLE oc_seo_url(seo_url_id INTEGER PRIMARY KEY, store_id INTEGER, language_id INTEGER, `key` TEXT, value TEXT, keyword TEXT);
	CREATE TABLE oc_category_path(category_id, path_id, level);
	CREATE TABLE oc_manufacturer(manufacturer_id, name);
	CREATE TABLE oc_manufacturer_to_store(manufacturer_id, store_id);
	INSERT INTO oc_manufacturer VALUES(2,'Brand');
	INSERT INTO oc_manufacturer_to_store VALUES(2,0);");
foreach (['category', 'product', 'information', 'article', 'topic'] as $type) {
	$id = $type . '_id';
	$name = $type === 'information' ? 'title' : 'name';
	$pdo->exec("CREATE TABLE oc_{$type}($id INTEGER PRIMARY KEY, status INTEGER, date_available TEXT DEFAULT '2020-01-01');
		CREATE TABLE oc_{$type}_to_store($id, store_id);
		CREATE TABLE oc_{$type}_description($id, language_id, $name, meta_title, meta_description);");
}
$pdo->exec("INSERT INTO oc_product VALUES(1,1,'2020-01-01'),(2,0,'2020-01-01'),(3,1,'2099-01-01'),(4,1,'2020-01-01');
	INSERT INTO oc_product_to_store VALUES(1,0),(2,0),(3,0),(4,1);
	INSERT INTO oc_product_description VALUES(1,2,'A','Test   Title','Hi &amp; bye'),(2,2,'Off','',''),(3,2,'Future','',''),(4,2,'Store','',''),(1,1,'EN','','');
	INSERT INTO oc_category(category_id,status) VALUES(27,1);
	INSERT INTO oc_category_to_store VALUES(27,0);
	INSERT INTO oc_category_path VALUES(27,27,1),(27,20,0);
	INSERT INTO oc_category_description VALUES(27,2,'B','test title','Hi & bye');
	INSERT INTO oc_seo_url(store_id,language_id,`key`,value,keyword) VALUES
	(0,2,'product_id','1','a/b'),(0,2,'path','20_27','A/B'),(0,1,'product_id','1','a/b'),(1,2,'product_id','4','a/b');");
$result = $model->scan(0,2);
check($result['scanned'] === 3 && $result['total'] === 12, 'Store, language, status and missing manufacturer fields');
foreach (['title','description','url'] as $field) {
	check($result['counts']['duplicate_' . $field] === 2 && $result['counts']['missing_' . $field] === 1, $field);
}
check($result['counts']['missing_h1'] === 3 && !$result['counts']['duplicate_h1'], 'No extension table');
$pdo->exec("UPDATE oc_category_description SET name='a'");
$dupes = $model->scan(0,2,100,'duplicate_h1');
check($dupes['total'] === 2 && array_column($dupes['issues'],'fallback') === [true,true], 'No table uses native headings');
$pdo->exec("UPDATE oc_category_description SET name='B'");
$page = $model->scan(0,2,1,'duplicate_url',1);
check($page['all_total'] === 12 && $page['total'] === 2 && count($page['issues']) === 1 && $page['issues'][0]['id'] === 27, 'Filter and offset');
$user->denied = ['catalog/product'];
check($model->scan(0,2)['total'] === 5, 'ACL exclusions must not contribute duplicates');
$pdo->exec("INSERT INTO information_schema.TABLES VALUES('test','oc_ocn_seo_description');
	CREATE TABLE oc_ocn_seo_description(type,item_id,language_id,meta_title,meta_description,meta_h1);
	INSERT INTO oc_ocn_seo_description VALUES('manufacturer',2,2,'Brand','Description','Custom'),
	('product',1,2,'','','A'),('category',27,2,'','','B');
	INSERT INTO oc_seo_url(store_id,language_id,`key`,value,keyword) VALUES (0,2,'manufacturer_id','2','login'),(0,2,'route','account/login','login');");
$result = $model->scan(0,2);
check($result['total'] === 1 && $result['issues'][0]['issue'] === 'duplicate_url', 'Brand metadata and reserved route');
check(!array_key_exists('fallback',$result['issues'][0]), 'No source flag on other issues');
$user->denied = [];
foreach (['article','information','topic'] as $type) {
	$pdo->exec("INSERT INTO oc_{$type}({$type}_id,status) VALUES(1,1);
		INSERT INTO oc_{$type}_to_store VALUES(1,0);
		INSERT INTO oc_{$type}_description VALUES(1,2,'Brand','$type','$type')");
}
$pdo->exec("INSERT INTO oc_ocn_seo_description VALUES('article',1,2,'','',' custom '),
	('topic',1,2,'','','&nbsp;'),('information',1,1,'','','Custom'),('product',1,1,'','','Brand');
	UPDATE oc_ocn_seo_description SET meta_h1='BRAND' WHERE type='category'");
$missing = $model->scan(0,2,100,'missing_h1');
check(array_column($missing['issues'],'type') === ['topic','information'] && array_column($missing['issues'],'fallback') === [true,true], 'Blank, foreign language and missing H1');
$dupes = $model->scan(0,2,100,'duplicate_h1');
check($dupes['total'] === 5 && array_column($dupes['issues'],'count') === [3,2,2,3,3], 'Mixed custom and default headings');
check(array_column($dupes['issues'],'fallback') === [false,false,false,true,true], 'Per-page source');
$page = $model->scan(0,2,1,'duplicate_h1',4);
check($page['issues'][0]['value'] === 'Brand' && $page['issues'][0]['type'] === 'information', 'Fallback title and pagination');
check($model->scan(1,2,100,'missing_h1')['total'] === 1 && $model->scan(0,1,100,'duplicate_h1')['total'] === 2, 'Store and language isolation');
$user->denied = ['cms/article','catalog/category'];
check($model->scan(0,2,100,'duplicate_h1')['total'] === 2, 'Ignore inaccessible custom H1s');
$user->denied = [];
foreach (['other_seo_status','other_seo_fields'] as $setting) {
	$config->settings[$setting] = 0;
	$dupes = $model->scan(0,2,100,'duplicate_h1');
	check($dupes['total'] === 4 && array_column($dupes['issues'],'fallback') === [true,true,true,true], 'Disabled: ' . $setting);
	check($dupes['counts']['missing_h1'] === 2, 'Missing remains independent of fallback');
	$config->settings[$setting] = 1;
}
echo "SEO diagnostics OK\n";
