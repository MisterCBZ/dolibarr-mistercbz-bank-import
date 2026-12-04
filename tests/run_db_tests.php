<?php
/* Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
 * License: GPL-3.0-or-later
 *
 * Tests of BankImportMCProcessor against an in-memory SQLite database with minimal Dolibarr stubs.
 * Run: php tests/run_db_tests.php   (needs pdo_sqlite)
 */

define('DOL_DOCUMENT_ROOT', __DIR__.'/stubs');
define('MAIN_DB_PREFIX', 'llx_');

$conf = new stdClass();
$conf->entity = 1;
$conf->global = new stdClass();

function getDolGlobalString($k, $d = '')
{
	global $conf;
	return isset($conf->global->$k) ? (string) $conf->global->$k : $d;
}
function getEntity($e)
{
	return '1';
}
function dol_now()
{
	return time();
}
function dol_substr($s, $start, $len)
{
	return mb_substr((string) $s, $start, $len);
}
function dol_mktime($h, $i, $s, $m, $d, $y)
{
	return mktime($h, $i, $s, $m, $d, $y);
}
function price2num($a)
{
	return round((float) $a, 2);
}
function dol_getIdFromCode($db, $code, $t, $f, $i, $e = 0)
{
	return in_array($code, array('VIR', 'PRE', 'CB', 'LIQ', 'CHQ')) ? 1 : -1;
}

class StubDB
{
	public $pdo;
	public function __construct()
	{
		$this->pdo = new PDO('sqlite::memory:');
		$this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	}
	public function query($sql)
	{
		try {
			return $this->pdo->query($sql);
		} catch (Exception $e) {
			echo "SQL ERROR: ".$e->getMessage()."\n$sql\n";
			return false;
		}
	}
	public function fetch_object($r)
	{
		return $r->fetch(PDO::FETCH_OBJ);
	}
	public function num_rows($r)
	{
		return count($r->fetchAll());
	}
	public function free($r)
	{
	}
	public function escape($s)
	{
		return str_replace("'", "''", (string) $s);
	}
	public function idate($t)
	{
		return date('Y-m-d H:i:s', $t);
	}
	public function jdate($s)
	{
		return strtotime($s);
	}
	public function plimit($n)
	{
		return " LIMIT ".((int) $n);
	}
	public function lasterror()
	{
		return 'err';
	}
	public function last_insert_id($t)
	{
		return $this->pdo->lastInsertId();
	}
}

require __DIR__.'/../class/bankimportmccamtparser.class.php';
require __DIR__.'/../class/bankimportmcprocessor.class.php';

$db = new StubDB();
$db->pdo->exec("CREATE TABLE llx_bank_account (rowid INTEGER PRIMARY KEY, entity INT, ref TEXT, label TEXT, iban_prefix TEXT, currency_code TEXT, courant INT, clos INT)");
$db->pdo->exec("CREATE TABLE llx_bank (rowid INTEGER PRIMARY KEY AUTOINCREMENT, fk_account INT, dateo TEXT, datev TEXT, amount REAL, label TEXT, fk_type TEXT, emetteur TEXT, num_releve TEXT)");
foreach (glob(__DIR__.'/../sql/llx_*.sql') as $f) {
	if (strpos($f, '.key.') !== false) {
		continue;
	}
	$sql = file_get_contents($f);
	$sql = preg_replace('/^--.*$/m', '', $sql);
	$sql = str_replace(array('integer AUTO_INCREMENT PRIMARY KEY', 'ENGINE=innodb', 'ON UPDATE CURRENT_TIMESTAMP', 'double(24,8)'), array('INTEGER PRIMARY KEY AUTOINCREMENT', '', '', 'REAL'), $sql);
	$db->pdo->exec($sql);
}
$db->pdo->exec("INSERT INTO llx_bank_account VALUES (1, 1, 'GIRO', 'Girokonto', 'DE02 1203 0000 0000 2020 51', 'EUR', 1, 0)");
$db->pdo->exec("INSERT INTO llx_bank_account VALUES (2, 1, 'PP', 'PayPal', '', 'EUR', 1, 0)");

$user = new stdClass();
$user->id = 1;

$fails = 0;
function check($c, $m)
{
	global $fails;
	echo ($c ? "  ok   " : "  FAIL ").$m."\n";
	if (!$c) {
		$fails++;
	}
}

$p = new BankImportMCParserWrapper();
class BankImportMCParserWrapper
{
	public function stmt($file)
	{
		$parser = new BankImportMCCamtParser();
		$docs = $parser->parseFile(__DIR__.'/fixtures/'.$file);
		return $docs[0]['statements'][0];
	}
}

$proc = new BankImportMCProcessor($db);

/**
 * Import all new lines of a statement
 */
function importStmt($proc, $stmt, $fk, $db, $user)
{
	$prep = $proc->prepareStatement($stmt, $fk);
	$fileid = $proc->createFileRecord('x.xml', 'h', 'camt', 'Test', $user);
	$acc = new Account($db);
	$acc->fetch($fk);
	$n = 0;
	foreach ($prep['lines'] as $l) {
		if ($l['class'] === 'new') {
			if ($proc->importLine($acc, $l, $fileid, '', $user) > 0) {
				$n++;
			}
		}
	}
	return array($prep, $n);
}

echo "Account detection\n";
$sA = $p->stmt('camt053_08_a.xml');
$det = $proc->detectAccount($sA);
check($det['fk_account'] == 1 && $det['method'] === 'iban', 'IBAN detection');
$s02 = $p->stmt('camt053_02.xml');
$det = $proc->detectAccount($s02);
check($det['fk_account'] == 0 && $det['method'] === 'none', 'no IBAN -> manual selection required');
$proc->saveAccountMap('PAYPAL-4711', 2, $user);
$det = $proc->detectAccount($s02);
check($det['fk_account'] == 2 && $det['method'] === 'map', 'saved assignment used');

echo "\nImport and overlapping export\n";
list($prep, $n) = importStmt($proc, $sA, 1, $db, $user);
check($n == 4 && $prep['counts']['pending'] == 1, 'file A: 4 booked imported, pending skipped');
$type = $db->query("SELECT fk_type FROM llx_bank WHERE amount = 250")->fetchColumn();
check($type === 'VIR', 'GVC 166 -> VIR');
$type = $db->query("SELECT fk_type FROM llx_bank WHERE amount = -4.99")->fetchColumn();
check($type === 'PRE', 'GVC 105 -> PRE');

list($prep, $n) = importStmt($proc, $sA, 1, $db, $user);
check($n == 0 && $prep['counts']['duplicate'] == 4, 're-import of A: all duplicates');

$sB = $p->stmt('camt053_08_b_overlap.xml');
list($prep, $n) = importStmt($proc, $sB, 1, $db, $user);
check($prep['counts']['duplicate'] == 2 && $n == 2, 'overlap B: 2 duplicates, 2 new (3rd identical booking + former pending)');
check((int) $db->query("SELECT COUNT(*) FROM llx_bank WHERE amount = -4.99")->fetchColumn() == 3, 'three identical bookings in Dolibarr');

echo "\nDeleted bank line can be re-imported\n";
$db->pdo->exec("DELETE FROM llx_bank WHERE amount = 250");
$prep = $proc->prepareStatement($sA, 1);
check($prep['counts']['new'] == 1, 'deleted line counts as new again');

echo "\nCut-off date\n";
$proc->setAccountConfig(1, '2026-11-02');
$prep = $proc->prepareStatement($sA, 1);
check($prep['counts']['cutoff'] == 1 && $prep['counts']['new'] == 0, 'line before cut-off skipped');
$proc->setAccountConfig(1, '');
$cfg = $proc->getAccountConfig(1);
check($cfg['import_from_date'] === '', 'cut-off cleared');

echo "\nSimilar entry (manually entered) -> uncertain\n";
$db->pdo->exec("INSERT INTO llx_bank (fk_account, dateo, datev, amount, label) VALUES (2, '2026-11-01', '2026-11-01', -99.90, 'manuell')");
$prep = $proc->prepareStatement($s02, 2);
check($prep['counts']['uncertain'] == 1 && $prep['lines'][0]['class_reason'] === 'BankImportMCReasonSimilar', 'manual entry with same date/amount detected');

echo "\nPlanned lines of earlier statements (overlapping files in one ZIP)\n";
$prep1 = $proc->prepareStatement($sB, 1);
$planned = array();
foreach ($prep1['lines'] as $l) {
	if ($l['class'] === 'new') {
		$planned[$l['key']] = 1;
	}
}
check(count($planned) == 0, 'B now completely present');

echo "\n".($fails ? "$fails FAILED" : "all ok")."\n";
exit($fails ? 1 : 0);
