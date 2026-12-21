<?php
// php ocn/seo/tests/generator.php — isolated in-memory SQL, no running shop required.
use Opencart\Admin\Model\Extension\OcnSeo\Other\Generator as SeoGenerator;
use Opencart\System\Engine;

const DB_PREFIX = 'test_';
foreach (['registry', 'model', 'config'] as $file) {
	require dirname(__DIR__, 3) . '/upload/system/engine/' . $file . '.php';
}
require __DIR__ . '/../ocn_seo.ocmod/admin/model/other/generator.php';

function check(bool $condition, string $message): void {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function rejects(callable $operation, string $message): void {
	try {
		$operation();
	} catch (RuntimeException $e) {
		check($e->getMessage() === $message, 'Expected ' . $message . ', got ' . $e->getMessage());
		return;
	}
	throw new RuntimeException('Expected ' . $message);
}

$registry = new Engine\Registry();
$registry->config = new Engine\Config();
$registry->config->set('other_seo_status', '1');
$registry->config->set('other_seo_url_history', '1');
$registry->db = new class {
	public PDO $pdo;
	public int $locks = 0;
	private int $affected = 0;

	public function __construct() {
		$now = static fn() => '2025-01-01';
		if (class_exists(\Pdo\Sqlite::class)) {
			$this->pdo = new \Pdo\Sqlite('sqlite::memory:');
			$this->pdo->createFunction('NOW', $now, 0);
		} else {
			$this->pdo = new PDO('sqlite::memory:');
			$this->pdo->sqliteCreateFunction('NOW', $now, 0);
		}
	}

	public function escape(string $value): string {
		return str_replace("'", "''", $value);
	}

	public function countAffected(): int {
		return $this->affected;
	}

	public function query(string $sql): object {
		if (str_contains($sql, 'ON DUPLICATE KEY UPDATE')) {
			$sql = explode('ON DUPLICATE KEY UPDATE', $sql)[0] . ' ON CONFLICT DO UPDATE SET value=excluded.value, `key`=excluded.`key`, date_added=excluded.date_added WHERE language_id=excluded.language_id';
		}
		if (str_contains($sql, 'information_schema.TABLES')) {
			return (object)['num_rows' => 1];
		}
		if (str_contains($sql, ' FOR UPDATE')) {
			$this->locks++;
			$sql = str_replace(' FOR UPDATE', '', $sql);
		}
		if (str_starts_with($sql, 'SELECT')) {
			$rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
			return (object)['rows' => $rows, 'num_rows' => count($rows), 'row' => $rows[0] ?? []];
		}
		$this->affected = $this->pdo->exec($sql === 'START TRANSACTION' ? 'BEGIN' : $sql);
		return (object)[];
	}
};

$generator = new SeoGenerator($registry);
$db = $registry->db->pdo;
$db->exec("
	CREATE TABLE test_language(language_id INTEGER PRIMARY KEY);
	INSERT INTO test_language VALUES (1),(2);
	CREATE TABLE test_store(store_id INTEGER PRIMARY KEY);
	INSERT INTO test_store VALUES (1);
	CREATE TABLE test_product(product_id INTEGER PRIMARY KEY, model TEXT);
	CREATE TABLE test_product_description(product_id INT, language_id INT, name TEXT);
	CREATE TABLE test_product_to_store(product_id INT, store_id INT);
	CREATE TABLE test_product_to_category(product_id INT, category_id INT);
	CREATE TABLE test_category(category_id INTEGER PRIMARY KEY, parent_id INT);
	INSERT INTO test_category VALUES (20,0),(27,20),(34,27),(40,0);
	CREATE TABLE test_category_description(category_id INT, language_id INT, name TEXT);
	INSERT INTO test_category_description VALUES (20,1,'Каталог'),(27,1,'Телефоны'),(34,1,'Смартфоны'),(40,1,'Шкафы'),(20,2,'Catalog');
	CREATE TABLE test_category_to_store(category_id INT, store_id INT);
	INSERT INTO test_category_to_store VALUES (20,0),(27,0),(34,0),(40,0),(20,1);
	CREATE TABLE test_category_path(category_id INT, path_id INT, level INT);
	INSERT INTO test_category_path VALUES (20,20,0),(27,20,0),(27,27,1),(34,20,0),(34,27,1),(34,34,2),(40,40,0);
	CREATE TABLE test_seo_url(seo_url_id INTEGER PRIMARY KEY, store_id INT, language_id INT, `key` TEXT, value TEXT, keyword TEXT, sort_order INT);
	INSERT INTO test_seo_url VALUES
		(1,0,1,'path','20','old',3),(2,0,1,'path','20_27','old/handset',4),(3,0,1,'path','20_27_34','old/handset/mobile',0),
		(4,0,2,'path','20','other',0),(5,1,1,'path','20','katalog',0),(6,0,1,'product_id','1','lamp-old',7),
		(7,0,1,'product_id','3','',0),(8,0,2,'manufacturer_id','42','lampa',0);
	CREATE TABLE test_ocn_seo_url_history(store_id INT, language_id INT, `key` TEXT, value TEXT, keyword TEXT, date_added TEXT, PRIMARY KEY(store_id, keyword));
	INSERT INTO test_ocn_seo_url_history VALUES (0,1,'product_id','99','lampa-2','2025-01-01');
	INSERT INTO test_product_to_category VALUES (1,20),(1,27),(2,27),(3,34),(4,40);
");
for ($id = 1; $id <= 35; $id++) {
	$db->exec("INSERT INTO test_product VALUES ($id,'SKU_$id');
		INSERT INTO test_product_description VALUES ($id,1,'Лампа');
		INSERT INTO test_product_to_store VALUES ($id,0)");
}
$db->exec("INSERT INTO test_product_description VALUES (1,2,'Lamp');
	INSERT INTO test_product_to_store VALUES (1,1)");
$options = ['store_id' => 0, 'language_id' => 1];
$categories = ['code' => 'category'] + $options;
$products = ['code' => 'product'] + $options;

check($generator->keyword('product', 0, 'Лампа', 0, 1, 'simple') === 'lampa-3', 'Current and history collisions');
check($generator->keyword('product', 0, 'Лампа', 1, 1, 'simple') === 'lampa', 'Store scope');
check($generator->keyword('category', 27, 'Handset', 0, 1, 'simple') === 'handset', 'Own segment');
check($generator->keyword('product', 2, 'Handset', 0, 1, 'simple') === 'handset-2', 'Nested segment collision');
check($generator->keyword('category', 0, 'Щука', 0, 1, 'gost') === 'shhuka', 'Transliteration scheme');
check($generator->keyword('category', 0, 'Щука', 0, 1, 'compact') === 'schuka', 'Compact transliteration');
check($generator->keyword('product', 6, '東京', 0, 1, 'simple') === 'product-6', 'Fallback');
check(strlen($generator->keyword('product', 0, str_repeat('A', 100), 0, 1, 'simple')) === 64, 'Segment length');

$filter = $categories + ['ids' => [20]];
$db->exec("INSERT INTO test_seo_url VALUES (9,0,1,'path','27','alternative',0)");
check($generator->plan($filter, 'simple')['changed'] === 3, 'Short alias is distinct from the canonical category path');
$db->exec("DELETE FROM test_seo_url WHERE seo_url_id=9");
$db->exec("UPDATE test_seo_url SET keyword='' WHERE seo_url_id=2");
$gap = $generator->plan($filter, 'simple');
check($gap['total'] === 2 && $gap['items'][1]['keyword'] === 'katalog/handset/mobile', 'Missing parent must not hide the grandchild');
$db->exec("UPDATE test_seo_url SET keyword='old/handset' WHERE seo_url_id=2");
$db->exec("UPDATE test_seo_url SET keyword='lampa-3' WHERE seo_url_id=7");
$duplicates = $generator->plan($products + ['ids' => [2,3]], 'simple');
check(array_column($duplicates['items'], 'keyword') === ['lampa-4', 'lampa-3'], 'Keep suffixes owned by later rows');
$db->exec("UPDATE test_seo_url SET keyword='' WHERE seo_url_id=7");
$preview = $generator->plan($filter, 'simple');
check($preview['total'] === 3 && $preview['changed'] === 3, 'Dependent categories');
check(array_column($preview['items'], 'keyword') === ['katalog', 'katalog/handset', 'katalog/handset/mobile'], 'Preserve child segments');
check(array_column($preview['items'], 'dependent') === [false,true,true], 'Dependent markers');
check(!$registry->db->locks && $db->query('SELECT keyword FROM test_seo_url WHERE seo_url_id = 1')->fetchColumn() === 'old', 'Read-only preview');
rejects(fn() => $generator->plan($filter, 'simple', true), 'error_generator_stale');
rejects(fn() => $generator->plan($categories, 'simple', true, $preview['fingerprint']), 'error_generator_stale');
$db->exec("UPDATE test_seo_url SET keyword = 'old/handset/modified' WHERE seo_url_id = 3");
rejects(fn() => $generator->plan($filter, 'simple', true, $preview['fingerprint']), 'error_generator_stale');
$db->exec("UPDATE test_seo_url SET keyword = 'old/handset/mobile' WHERE seo_url_id = 3");
$generator->plan($filter, 'simple', true, $preview['fingerprint']);
check($registry->db->locks && $db->query('SELECT keyword FROM test_seo_url WHERE seo_url_id = 3')->fetchColumn() === 'katalog/handset/mobile', 'Apply');
check($db->query('SELECT keyword FROM test_seo_url WHERE seo_url_id = 4')->fetchColumn() === 'other', 'Language isolation');
check($db->query('SELECT sort_order FROM test_seo_url WHERE seo_url_id = 2')->fetchColumn() === 4, 'Keep sort order');
check($db->query("SELECT value FROM test_ocn_seo_url_history WHERE keyword = 'old/handset/mobile'")->fetchColumn() === '20_27_34', 'Dependent history');
check($generator->plan($filter, 'simple')['changed'] === 0, 'Stable second pass');
check($generator->plan($categories + ['category_id' => 27], 'simple')['total'] === 2, 'Category subtree');
check($generator->plan($categories + ['missing' => true], 'simple')['total'] === 1, 'Missing categories');
check($generator->plan($categories + ['search' => 'Шкафы'], 'compact')['items'][0]['keyword'] === 'shkafy', 'Localized category search');
check($generator->plan($products + ['missing' => true], 'simple')['total'] === 34, 'Missing or empty');
check($generator->plan($products + ['category_id' => 20], 'simple')['total'] === 3, 'Category descendants and deduplication');
check($generator->plan($products + ['search' => 'SKU_2'], 'simple')['total'] === 11, 'Model search');
check($generator->plan($products + ['search' => '%'], 'simple')['total'] === 0, 'Literal wildcard');
check($generator->plan(['language_id' => 2] + $products, 'simple')['total'] === 1, 'Localized filter');

$first = $generator->plan($products, 'simple');
$second = $generator->plan($products + ['page' => 2], 'simple');
check($first['changed'] === 35 && count($first['items']) === 30 && count($second['items']) === 5, 'Whole selection');
check($first['fingerprint'] === $second['fingerprint'] && $second['items'][4]['keyword'] === 'lampa-37', 'Global uniqueness and pagination');
$db->exec("CREATE TRIGGER test_failure BEFORE INSERT ON test_seo_url WHEN NEW.value='32' BEGIN SELECT RAISE(ABORT,'stop'); END");
rejects(fn() => $generator->plan($products, 'simple', true, $first['fingerprint']), 'error_generator_save');
check($db->query('SELECT COUNT(*) FROM test_seo_url')->fetchColumn() === 8, 'Rollback inserts');
check($db->query('SELECT keyword FROM test_seo_url WHERE seo_url_id = 6')->fetchColumn() === 'lamp-old', 'Rollback updates');
check(!$db->query("SELECT COUNT(*) FROM test_ocn_seo_url_history WHERE keyword='lamp-old'")->fetchColumn(), 'Rollback history');
$db->exec('DROP TRIGGER test_failure');
$generator->plan($products + ['page' => 2], 'simple', true, $first['fingerprint']);
check($generator->plan($products, 'simple')['changed'] === 0, 'Stable duplicate names');
check($db->query("SELECT COUNT(*) FROM test_ocn_seo_url_history WHERE keyword='lamp-old'")->fetchColumn() === 1, 'History enabled');

$registry->config->set('other_seo_url_history', 0);
$db->exec("UPDATE test_product_description SET name='Новинка' WHERE product_id=1 AND language_id=1");
$one = $products + ['ids' => [1]];
$generator->plan($one, 'simple', true, $generator->plan($one, 'simple')['fingerprint']);
check(!$db->query("SELECT COUNT(*) FROM test_ocn_seo_url_history WHERE keyword='lampa-3'")->fetchColumn(), 'History disabled');
rejects(fn() => $generator->plan($products + ['ids' => [0]], 'simple'), 'error_generator_filter');
rejects(fn() => $generator->plan($products + ['ids' => range(1, 5001)], 'simple'), 'error_generator_limit');
$registry->config->set('other_seo_url_history', 1);
$db->exec("UPDATE test_seo_url SET keyword='" . str_repeat('x', 252) . "' WHERE seo_url_id=1");
rejects(fn() => $generator->plan($categories + ['ids' => [27]], 'simple'), 'error_generator_path');
$db->exec('DELETE FROM test_category_path WHERE category_id=27 AND level=0');
rejects(fn() => $generator->plan($categories, 'simple'), 'error_generator_path');
echo "OK: SEO generator, filters, history, stale previews, pagination, rollback and child paths\n";
