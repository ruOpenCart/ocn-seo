<?php
// php ocn/seo/tests/meta_batch.php (PDO SQLite; no shop or HTTP required)
declare(strict_types=1);

use Opencart\Admin\Model\Extension\OcnSeo\Other\MetaBatch;
use Opencart\System\Engine\Registry;
use Opencart\System\Library\DB;

const DB_PREFIX = 'oc_';
$root = dirname(__DIR__, 3) . '/upload/system/';
require $root . 'engine/registry.php';
require $root . 'engine/model.php';
require $root . 'library/db.php';
require __DIR__ . '/../ocn_seo.ocmod/admin/model/other/meta_batch.php';

function verify(bool $ok, string $test): void {
	if (!$ok) throw new LogicException($test);
}

function expectError(string $code, callable $action): void {
	try {
		$action();
	} catch (RuntimeException $e) {
		verify($e->getMessage() === 'error_meta_' . $code, $code . ': ' . ($e->getPrevious() ?? $e)->getMessage());
		return;
	}
	throw new LogicException('Expected error ' . $code);
}

$db = new class extends DB {
	public PDO $pdo;
	public int $changed = 0;
	public string $nontransactional = '';
	public function __construct() {
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->sqliteCreateFunction('NOW', static fn() => '2026-01-01');
	}
	public function query(string $sql): object {
		if (str_contains($sql, 'information_schema.TABLES')) {
			preg_match("/TABLE_NAME = '([a-z_]+)'/", $sql, $match);
			$engine = $match[1] === $this->nontransactional ? 'MyISAM' : 'InnoDB';
			$sql = "SELECT '$engine' AS engine FROM sqlite_master WHERE type='table' AND name='{$match[1]}'";
		}
		$sql = str_replace(['START TRANSACTION', ' FOR UPDATE', 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'], ['BEGIN', '', 'INTEGER PRIMARY KEY AUTOINCREMENT', ''], $sql);
		$sql = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT(store_id, language_id, type) DO UPDATE SET', $sql);
		$q = $this->pdo->query($sql);
		$this->changed = $q->rowCount();
		$rows = $q->columnCount() ? $q->fetchAll(PDO::FETCH_ASSOC) : [];
		return (object)['rows' => $rows, 'row' => $rows[0] ?? [], 'num_rows' => count($rows)];
	}
	public function escape(string $value): string { return str_replace("'", "''", $value); }
	public function countAffected(): int { return $this->changed; }
	public function getLastId(): int { return (int)$this->pdo->lastInsertId(); }
};
$user = new class {
	public array $deny = [];
	public function getId(): int { return 17; }
	public function hasPermission(string $kind, string $route): bool { return !in_array($kind . ':' . $route, $this->deny, true); }
};
$r = new Registry();
$r->set('db', $db);
$r->set('config', new class { public function get(string $key): string { return 'Demo &amp; Co'; } });
$r->set('user', $user);
$model = new MetaBatch($r);
$pdo = $db->pdo;
$pdo->exec("CREATE TABLE oc_language(language_id, status); INSERT INTO oc_language VALUES(1,1),(2,1),(3,0);
	CREATE TABLE oc_store(store_id,name); INSERT INTO oc_store VALUES(1,'Shop');
	CREATE TABLE oc_manufacturer(manufacturer_id INTEGER PRIMARY KEY, name);
	CREATE TABLE oc_manufacturer_to_store(manufacturer_id, store_id);
	INSERT INTO oc_manufacturer VALUES(7, 'Brand');
	INSERT INTO oc_manufacturer_to_store VALUES(7,0)");
foreach (['product', 'category', 'information', 'article', 'topic'] as $kind) {
	$id = $kind . '_id';
	$label = $kind === 'information' ? 'title' : 'name';
	$pdo->exec("CREATE TABLE oc_{$kind}($id INTEGER PRIMARY KEY, status, date_available, model);
		CREATE TABLE oc_{$kind}_to_store($id, store_id);
		CREATE TABLE oc_{$kind}_description($id, language_id, $label, meta_title, meta_description, PRIMARY KEY ($id,language_id));
		INSERT INTO oc_{$kind} VALUES(1,1,'2020-01-01','M1');
		INSERT INTO oc_{$kind}_to_store VALUES(1,0);
		INSERT INTO oc_{$kind}_description VALUES(1,1,'A &amp; B','Manual','&nbsp;'),(1,2,'Second','','')");
}
$pdo->exec("INSERT INTO oc_product VALUES(2,0,'2020-01-01','M2'), (3,1,'2099-01-01','M3'),(4,1,'2021-02-03','M4'),(5,1,'2020-01-01','M5');
	INSERT INTO oc_product_to_store VALUES(2,0),(3,0),(4,1),(5,0);
	INSERT INTO oc_product_description VALUES(2,1,'Hidden','',''),(3,1,'Future','',''),(4,1,'Elsewhere','',''),(5,1,'Fifth','','Existing')");
$o = ['store_id' => 0, 'language_id' => 1, 'type' => 'all', 'field' => 'both', 'title_template' => '{name} — {store}', 'description_template' => "Page '{id}' {name}"];
$read = static fn($sql) => $pdo->query($sql)->fetchColumn();
$first = $model->preview($o);
verify(count($first['items']) === 7 && $first['total'] === 7, 'Only published in store and language, all types');
verify($first['items'][0]['description'] === "Page '1' A & B" && !$first['items'][0]['change_title'], 'Preview handles entities and existing text');
verify(!$model->history(0,1) && !$read("SELECT COUNT(*) FROM sqlite_master WHERE name LIKE 'oc_ocn_%'"), 'Preview and history read only');
verify($model->preview(['store_id'=>1, 'type'=>'product', 'title_template'=>'{name} {model} {store}'] + $o)['items'][0]['title'] === 'Elsewhere M4 Shop', 'Store and model');
expectError('filter', fn() => $model->preview(['language_id'=>3] + $o));
expectError('filter', fn() => $model->preview(['type'=>'bogus'] + $o));
foreach (['plain', '{unknown} {id}', '{model} {id}', '<a>{id}', str_repeat('x', 252) . '{id}'] as $bad) {
	expectError('template', fn() => $model->preview(['title_template'=>$bad] + $o));
}
$user->deny = ['modify:cms/topic', 'access:catalog/category'];
verify($model->preview($o)['changed'] === 5, 'All respects per-type rights');
expectError('permission', fn() => $model->preview(['type'=>'topic'] + $o));
$user->deny = [];
$pdo->exec("UPDATE oc_product_description SET name='Renamed' WHERE product_id=1 AND language_id=1");
expectError('stale', fn() => $model->apply($o, $first['ticket']));
$next = $model->preview($o);
$db->nontransactional = 'oc_product_description';
expectError('database', fn() => $model->apply($o, $next['ticket']));
$db->nontransactional = '';
$pdo->exec("CREATE TRIGGER abort_last BEFORE UPDATE ON oc_information_description BEGIN SELECT RAISE(ABORT,'test'); END");
expectError('database', fn() => $model->apply($o, $next['ticket']));
verify(!$model->history(0,1) && !$read('SELECT COUNT(*) FROM oc_ocn_seo_description') && $read('SELECT meta_title FROM oc_product_description WHERE product_id=5') === '', 'Rollback all writes and journal on failure');
$pdo->exec('DROP TRIGGER abort_last');
$result = $model->apply($o, $next['ticket']);
$id = $result['batch_id'];
verify($result['changed'] === 7 && $model->preview($o)['changed'] === 0, 'All missing fields filled');
verify($read('SELECT meta_title FROM oc_product_description WHERE product_id=1 AND language_id=1') === 'Manual', 'Existing title untouched');
verify($read('SELECT meta_title FROM oc_product_description WHERE product_id=1 AND language_id=2') === '', 'Other language untouched');
verify($read('SELECT meta_title FROM oc_ocn_seo_description') === 'Brand — Demo &amp; Co', 'Manufacturer created');
verify(!$model->history(1,1) && !$model->history(0,2), 'Scoped history');
expectError('stale', fn() => $model->apply($o, $next['ticket']));
expectError('stale', fn() => $model->rollback($id, 1, 1));
$user->deny = ['modify:catalog/category'];
verify(!$model->history(0,1), 'Restricted history');
expectError('permission', fn() => $model->rollback($id, 0, 1));
$user->deny = [];
$pdo->exec("UPDATE oc_product_description SET meta_title='Later' WHERE product_id=5;
	UPDATE oc_ocn_seo_description SET meta_h1='Keep'");
$rollback = $model->rollback($id,0,1);
verify($rollback['changed'] === 6 && $rollback['skipped'] === 1 && $model->history(0,1)[0]['rolled_back'], 'Selective rollback');
verify($read('SELECT meta_title FROM oc_product_description WHERE product_id=5') === 'Later' && $read('SELECT meta_h1 FROM oc_ocn_seo_description') === 'Keep', 'Preserve newer manual edits');
verify($read('SELECT meta_description FROM oc_product_description WHERE product_id=1 AND language_id=1') === '&nbsp;', 'Exact original restored');
expectError('stale', fn() => $model->rollback($id,0,1));
$pdo->exec('DELETE FROM oc_ocn_seo_description');
$brand = ['type'=>'manufacturer', 'field'=>'title'] + $o;
$id = $model->apply($brand, $model->preview($brand)['ticket'])['batch_id'];
$model->rollback($id,0,1);
verify(!$read('SELECT COUNT(*) FROM oc_ocn_seo_description'), 'Remove only unchanged newly created manufacturer description');
for ($i=6; $i<=1006; $i++) {
	$pdo->exec("INSERT INTO oc_product VALUES($i,1,'2020-01-01','M');
		INSERT INTO oc_product_to_store VALUES($i,0);
		INSERT INTO oc_product_description VALUES($i,1,'Test','','')");
	if ($i===36) {
		$second = $model->preview(['page'=>2] + $o);
		verify($second['ticket'] === $model->preview($o)['ticket'] && $second['items'], 'Same selection ticket across pages');
	}
}
expectError('limit', fn() => $model->preview($o));
$product = ['type'=>'product', 'auto'=>1, 'title_template'=>'{name} {model} {store}', 'description_template'=>"Page '{name}'"] + $o;
$row = ['name'=>'A &amp; B', 'meta_title'=>'&nbsp;', 'meta_description'=>''];
verify(!$model->getTemplate(0,1,'product')['saved'] && !$model->activeTemplates('product'), 'No saved rules initially');
verify($model->fillMissing($product, $row) === $row, 'No rule leaves input untouched');
expectError('filter', fn() => $model->saveTemplate(['auto'=>1] + $o));
expectError('id', fn() => $model->saveTemplate(['type'=>'manufacturer','auto'=>1] + $o));
expectError('id', fn() => $model->saveTemplate(['type'=>'category','auto'=>1] + $o));
expectError('template', fn() => $model->saveTemplate(['type'=>'category'] + $product));
verify($model->saveTemplate($o)['saved'] && !$model->activeTemplates('all'), 'Batch-only rule');
$rule = $model->saveTemplate($product);
verify($rule['auto'] && $rule === $model->getTemplate(0,1,'product'), 'Persisted automatic rule');
verify(!$model->getTemplate(1,1,'product')['saved'] && !$model->getTemplate(0,2,'product')['saved'], 'Separate stores and languages');
$category = ['type'=>'category', 'field'=>'title', 'auto'=>1] + $o;
verify($model->saveTemplate($category)['description_template'] === $o['description_template'], 'Keep inactive template with ID');
verify($model->fillMissing($category, $row) == ['meta_title'=>'A &amp; B — Demo &amp; Co'] + $row, 'New category without ID');
$model->saveTemplate(['store_id'=>1,'language_id'=>2] + $product);
$alternate = ['store_id'=>1,'language_id'=>2,'model'=>'M4'] + $product;
verify($model->fillMissing($alternate, ['name'=>'Elsewhere'])['meta_title'] === 'Elsewhere M4 Shop', 'Same output as batch');
$pdo->exec('UPDATE oc_language SET status=0 WHERE language_id=2');
verify(!isset($model->activeTemplates('product')[1]) && $model->fillMissing($alternate, $row) === $row, 'Ignore disabled language');
$pdo->exec('UPDATE oc_language SET status=1 WHERE language_id=2');
$user->deny = ['modify:extension/ocn_seo/other/seo'];
expectError('permission', fn() => $model->saveTemplate($product));
verify($model->activeTemplates('product')[0][1]['store_name'] === 'Demo & Co', 'Plain store name for catalogue editors');
$filled = $model->fillMissing(['title_template'=>'Ignored {name}', 'model'=>'X &amp; Y'] + $product, $row);
verify($filled['meta_title'] === 'A &amp; B X &amp; Y Demo &amp; Co' && $filled['meta_description'] === 'Page &#039;A &amp; B&#039;', 'Saved template only, escape once');
verify($model->fillMissing($product, ['meta_title'=>' Manual '] + $row)['meta_title'] === ' Manual ', 'Keep manual title');
expectError('template', fn() => $model->fillMissing($product, ['name'=>str_repeat('a', 255)]));
$user->deny = ['modify:catalog/product'];
verify(!$model->activeTemplates('product') && $model->fillMissing($product, $row) === $row, 'Product rights required');
$user->deny = [];
$model->saveTemplate(['auto'=>0] + $product);
verify($model->fillMissing($product, $row) === $row && $model->getTemplate(1,2,'product')['auto'], 'Disable one rule only');

foreach (['manufacturer'=>'catalog/manufacturer', 'article'=>'cms/article', 'topic'=>'cms/topic', 'information'=>'catalog/information'] as $type => $route) {
	$settings = ['type'=>$type, 'language_id'=>2, 'auto'=>1, 'title_template'=>'Title {name}', 'description_template'=>'About {name}'] + $o;
	$model->saveTemplate($settings);
	$options = ['type'=>$type, 'language_id'=>2, 'store_id'=>0];
	$input = ['meta_description'=>'Manual', 'description'=>'Keep'];
	if ($type === 'manufacturer') {
		$options['name'] = 'A &amp; B';
	} else {
		$input[$type === 'information' ? 'title' : 'name'] = 'A &amp; B';
	}
	$user->deny = ['access:extension/ocn_seo/other/seo', 'modify:extension/ocn_seo/other/seo'];
	verify($model->activeTemplates($type)[0][2]['field'] === 'both', "$type rules for editors");
	verify($model->fillMissing($options, $input) === $input + ['meta_title'=>'Title A &amp; B'], "$type title only, preserve other fields");
	$input['meta_title'] = 'Manual';
	$input['meta_description'] = '';
	verify($model->fillMissing($options, $input) === ['meta_description'=>'About A &amp; B'] + $input, "$type manual title");
	verify($model->fillMissing(['language_id'=>1] + $options, $input) === $input, "$type language without rule");
	verify($model->fillMissing(['store_id'=>1] + $options, $input) === $input, "$type store without rule");
	foreach (['access', 'modify'] as $permission) {
		$user->deny = ["$permission:$route"];
		verify(!$model->activeTemplates($type) && $model->fillMissing($options, $input) === $input, "$type missing $permission");
		expectError('permission', fn() => $model->saveTemplate($settings));
	}
	$user->deny = [];
}
echo "Meta batch checks passed\n";
