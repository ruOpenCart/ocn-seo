<?php
// CLI only. Existing stores opt in to changing their primary key outside HTTP requests.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
	return;
}
require dirname(__DIR__, 4) . '/config.php';
$mode = $argv[1] ?? 'status';
if (!in_array($mode, ['status','up','down'], true) || !preg_match('/^[a-zA-Z0-9_]*$/D', DB_PREFIX)) {
	exit(1);
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
	$db = new mysqli(DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, (int)DB_PORT);
	$table = DB_PREFIX . 'ocn_seo_url_history';
	$old = 'store_id,keyword';
	$new = 'store_id,language_id,keyword';
	$read = static function () use ($db, $table): string {
		return (string)$db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
			FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' AND INDEX_NAME='PRIMARY'")->fetch_row()[0];
	};
	$key = $read();
	if (!in_array($key, [$old, $new], true)) {
		fwrite(STDERR, "History table absent or unknown primary key. No changes.\n");
		exit(2);
	}
	echo "Primary key: $key\n";
	$target = $mode === 'up' ? $new : $old;
	if ($mode === 'status' || $key === $target) exit(0);
	if ($mode === 'down' && $db->query("SELECT 1 FROM $table GROUP BY store_id, keyword HAVING COUNT(*)>1 LIMIT 1")->num_rows) {
		fwrite(STDERR, "Rollback blocked: a keyword has multiple translations. No changes.\n");
		exit(3);
	}
	$db->query("SET SESSION lock_wait_timeout=10");
	$db->query("ALTER TABLE $table DROP PRIMARY KEY, ADD PRIMARY KEY ($target)");
	if ($read() !== $target) exit(4);
	echo "Primary key: $target\n";
} catch (Throwable $error) {
	fwrite(STDERR, "History migration error " . $error->getCode() . ". Check the current key before retrying.\n");
	exit(5);
}
