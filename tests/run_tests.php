<?php
/* Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
 * License: GPL-3.0-or-later
 *
 * Standalone tests for the parser and the pure logic (no Dolibarr needed).
 * Run: php tests/run_tests.php
 */

require __DIR__.'/../class/bankimportmccamtparser.class.php';
require __DIR__.'/../class/bankimportmclogic.class.php';

$fails = 0;
$count = 0;

/**
 * Assert helper
 *
 * @param bool   $cond Condition
 * @param string $msg  Message
 * @return void
 */
function check($cond, $msg)
{
	global $fails, $count;
	$count++;
	if ($cond) {
		echo "  ok   $msg\n";
	} else {
		$fails++;
		echo "  FAIL $msg\n";
	}
}

$fx = __DIR__.'/fixtures/';
$p = new BankImportMCCamtParser();

echo "camt.053.001.08\n";
$docs = $p->parseFile($fx.'camt053_08_a.xml');
check(count($docs) == 1 && empty($p->errors), 'parsed without errors');
$d = $docs[0];
check($d['format'] === 'camt.053.001.08', 'format detected');
$s = $d['statements'][0];
check($s['iban'] === 'DE02120300000000202051', 'IBAN normalized');
check($s['currency'] === 'EUR', 'currency');
check(count($s['entries']) == 5, '5 entries');
check($s['entries'][0]['status'] === 'BOOK' && $s['entries'][4]['status'] === 'PDNG', 'status v08');
check($s['entries'][1]['amount'] == -4.99, 'debit negative');
$tx = $s['entries'][0]['txs'][0];
check($tx['cp_name'] === 'Kunde Müller' && $tx['cp_iban'] === 'DE89370400440532013000' && $tx['cp_bic'] === 'COBADEFFXXX', 'counterparty v08 (Pty/Nm, BICFI)');
check($tx['purpose'] === array('Rechnung RE-2026-0815', 'vielen Dank'), 'purpose lines');
check($s['entries'][1]['txs'][0]['end_to_end_id'] === '', 'NOTPROVIDED removed');

$lines = BankImportMCLogic::flattenStatement($s, 'single');
check(count($lines) == 5, 'single mode: 5 lines');
check($lines[0]['gvc'] === '166' && $lines[1]['gvc'] === '105', 'GVC parsed');
check($lines[3]['is_batch'] && strpos($lines[3]['purpose'], 'RG 1') !== false, 'batch kept as one line');
$bc = BankImportMCLogic::balanceCheck($s, $lines);
check($bc['ok'] === true && $bc['closing'] == 1235.02, 'balance check ok (pending excluded)');

$split = BankImportMCLogic::flattenStatement($s, 'split');
check(count($split) == 6 && $split[3]['amount'] == -3.0 && $split[4]['cp_name'] === 'Lieferant B', 'split mode');

$gmap = BankImportMCLogic::parseGvcMap(BankImportMCLogic::DEFAULT_GVC_MAP);
check(empty($gmap['invalid']) && $gmap['map']['166'] === 'VIR', 'default GVC map');
check(BankImportMCLogic::mapPaymentType($lines[1], $gmap['map'], 'VIR', 'VIR') === 'PRE', 'type from GVC');
$l = $lines[4];
$l['btc_domain'] = 'PMNT';
$l['btc_family'] = 'CCRD';
$l['gvc'] = '';
check(BankImportMCLogic::mapPaymentType($l, array(), 'VIR', 'VIR') === 'CB', 'type from ISO domain/family');
$bad = BankImportMCLogic::parseGvcMap("105=PRE; xx=1, 116 : vir");
check(count($bad['invalid']) == 1 && $bad['map']['116'] === 'VIR', 'map parsing with separators');

echo "\nOverlapping exports (counting)\n";
$keysA = array();
foreach ($lines as $i => $ln) {
	if ($ln['status'] !== 'BOOK') {
		continue;
	}
	$lines[$i]['key'] = BankImportMCLogic::computeKey(7, $ln);
	$keysA[] = $lines[$i]['key'];
}
check($lines[1]['key'] === $lines[2]['key'], 'two identical bookings share the key');
// simulate import of file A: existing counts
$existing = array_count_values($keysA);

$docsB = $p->parseFile($fx.'camt053_08_b_overlap.xml');
$linesB = BankImportMCLogic::flattenStatement($docsB[0]['statements'][0], 'single');
foreach ($linesB as $i => $ln) {
	$linesB[$i]['key'] = BankImportMCLogic::computeKey(7, $ln);
}
check($linesB[0]['key'] === $lines[1]['key'], 'key stable against spaces/case/IBAN format');
BankImportMCLogic::classifyByCounts($linesB, $existing);
$cls = array_map(function ($x) {
	return $x['class'];
}, $linesB);
check($cls === array('duplicate', 'duplicate', 'new', 'new'), 'overlap: 2 duplicates, 3rd identical booking new, booked former pending new');
check(BankImportMCLogic::computeKey(8, $linesB[0]) !== $linesB[0]['key'], 'key depends on account');
check(BankImportMCLogic::computeKey(7, $linesB[0], -1) !== $linesB[0]['key'], 'purpose length option changes key');

// Re-import of the same file A: everything duplicate
$again = $lines;
foreach ($again as $i => $ln) {
	$again[$i]['class'] = ($ln['status'] === 'BOOK') ? '' : 'pending';
}
BankImportMCLogic::classifyByCounts($again, $existing);
$nnew = 0;
foreach ($again as $ln) {
	if ($ln['class'] === 'new') {
		$nnew++;
	}
}
check($nnew == 0, 're-import of the same file: nothing new');

echo "\ncamt.053.001.02\n";
$docs = $p->parseFile($fx.'camt053_02.xml');
$s = $docs[0]['statements'][0];
check($docs[0]['format'] === 'camt.053.001.02', 'format');
check($s['iban'] === '' && $s['identifier'] === 'PAYPAL-4711', 'Othr/Id as identifier');
check($s['entries'][0]['status'] === 'BOOK', 'status v02');
$tx = $s['entries'][0]['txs'][0];
check($tx['cp_name'] === 'Hosting KG' && $tx['cp_bic'] === 'SOGEDEFFXXX', 'counterparty v02 (Nm, BIC)');

echo "\ncamt.052.001.08\n";
$docs = $p->parseFile($fx.'camt052_08.xml');
$s = $docs[0]['statements'][0];
check($docs[0]['msgtype'] === '052', 'report detected');
$l = BankImportMCLogic::flattenStatement($s);
check($l[0]['status'] === 'BOOK' && $l[1]['status'] === 'PDNG' && $l[2]['status'] === '', 'missing status in 052 stays empty (=> skipped)');

echo "\nZIP container\n";
$zipfile = sys_get_temp_dir().'/bimc_test_'.getmypid().'.zip';
$z = new ZipArchive();
$z->open($zipfile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$z->addFile($fx.'camt053_08_a.xml', 'a.xml');
$z->addFile($fx.'camt052_08.xml', 'sub/b.XML');
$z->addFromString('readme.txt', 'x');
$z->close();
$docs = $p->parseFile($zipfile, 'test.zip');
check(count($docs) == 2, 'two XML documents from ZIP');
check(count($p->warnings) == 1, 'non XML entry skipped with warning');
unlink($zipfile);

echo "\nSecurity / errors\n";
$docs = $p->parseFile($fx.'xxe.xml');
check(count($docs) == 0 && strpos($p->errors[0], 'BankImportMCErrorDoctype') === 0, 'DOCTYPE refused');
$doc = $p->parseContent('<x>', 'broken');
check($doc === null && strpos(end($p->errors), 'BankImportMCErrorInvalidXml') === 0, 'invalid XML refused');
$doc = $p->parseContent('<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.054.001.08"><BkToCstmrDbtCdtNtfctn/></Document>', 'n');
check($doc === null, 'camt.054 refused');

echo "\nNormalization\n";
check(BankImportMCLogic::normalizeText('Größe Ärger, Übung!') === 'groseargerubung', 'umlauts like camt v08');
check(BankImportMCLogic::normalizeText('Grose Arger Ubung') === 'groseargerubung', 'same as transliterated text');
check(BankImportMCLogic::buildLabel(array('cp_name' => 'A', 'purpose' => 'B  <b>C</b>', 'amount' => 1), 255) === 'A - B C', 'label');

echo "\nName comparison (1.0.2)\n";
check(BankImportMCLogic::nameTokens('Mustermann Bau GmbH & Co. KG') === array('mustermann', 'bau'), 'legal forms removed');
check(BankImportMCLogic::nameTokens('PayPal Europe S.a.r.l. et Cie S.C.A') === array('paypal', 'europe', 'cie'), 'dotted legal forms removed');
check(BankImportMCLogic::compareNames('Mustermann Bau GmbH', 'MUSTERMANN BAU', '') === 'match', 'same words -> match');
check(BankImportMCLogic::compareNames('Mustermann', 'Mustermann Bau', '') === 'similar', 'subset -> similar');
check(BankImportMCLogic::compareNames('Mustermann Bau', 'Mustermann Metall', '') === 'diff', 'own words on both sides -> diff');
check(BankImportMCLogic::compareNames('Mustermann Metall', '', 'Mustermann Bau - RE 123') === 'diff', 'label: missing word -> diff');
check(BankImportMCLogic::compareNames('Mustermann Bau', '', 'Mustermann Bau - RE 123') === 'similar', 'label: all words present -> at most similar');
check(BankImportMCLogic::compareNames('GmbH & Co KG', 'Mustermann', '') === 'unknown', 'only legal forms -> unknown');
check(BankImportMCLogic::compareNames('Müller', 'Mueller', '') === 'diff' && BankImportMCLogic::compareNames('Müller', 'MULLER', '') === 'match', 'umlauts like camt v08');

echo "\nGraded similarity (1.0.2)\n";
$ln = array('cp_iban' => 'DE44500105175407324931', 'cp_name' => 'Mustermann Bau', 'booking_date' => '2026-11-02');
$ev = function ($cand) use ($ln) {
	return BankImportMCLogic::evaluateSimilar($ln, array_merge(array('cp_iban' => '', 'emetteur' => '', 'label' => '', 'dateo' => '2026-11-02'), $cand));
};
check($ev(array('cp_iban' => 'DE44 5001 0517 5407 3249 31'))['result'] === 'probable', 'same IBAN -> probable');
check($ev(array('cp_iban' => 'DE89370400440532013000', 'emetteur' => 'Mustermann Bau'))['result'] === 'diff_iban', 'different IBAN wins over same name');
check($ev(array('emetteur' => 'Mustermann Bau GmbH'))['result'] === 'probable', 'no IBAN, same name -> probable');
check($ev(array('emetteur' => 'Mustermann'))['result'] === 'uncertain', 'no IBAN, similar name -> uncertain');
check($ev(array('emetteur' => 'Mustermann Metall'))['result'] === 'diff_name', 'no IBAN, other name -> diff_name');
check($ev(array())['result'] === 'uncertain' && $ev(array())['reason'] === 'BankImportMCReasonNoName', 'no IBAN, no name -> uncertain');
check($ev(array('cp_iban' => 'DE44500105175407324931', 'dateo' => '2026-11-03'))['result'] === 'uncertain', 'other date never probable');

$P = array('result' => 'probable', 'reason' => 'x', 'fk_bank' => 5);
$U = array('result' => 'uncertain', 'reason' => 'y', 'fk_bank' => 6);
$DI = array('result' => 'diff_iban', 'reason' => 'z', 'fk_bank' => 7);
$DN = array('result' => 'diff_name', 'reason' => 'w', 'fk_bank' => 8);
$d = BankImportMCLogic::decideSimilar(array(), 'graded', true, false);
check($d['class'] === 'new' && !$d['selectable'], 'no candidate -> new');
$d = BankImportMCLogic::decideSimilar(array($DI, $P), 'graded', true, false);
check($d['class'] === 'probable' && $d['similar_bank'] == 5, 'strongest candidate wins, link to entry');
$d = BankImportMCLogic::decideSimilar(array($DI), 'graded', true, false);
check($d['class'] === 'new' && $d['selectable'] && $d['similar_bank'] == 7, 'different IBAN -> new, can be deselected');
$d = BankImportMCLogic::decideSimilar(array($DI), 'graded', false, false);
check($d['class'] === 'uncertain', 'different IBAN, option off -> uncertain');
$d = BankImportMCLogic::decideSimilar(array($DN), 'graded', true, false);
check($d['class'] === 'uncertain', 'different name, option off (default) -> uncertain');
$d = BankImportMCLogic::decideSimilar(array($DN), 'graded', true, true);
check($d['class'] === 'new' && $d['selectable'], 'different name, option on -> new, can be deselected');
$d = BankImportMCLogic::decideSimilar(array($U), 'strict', true, false);
check($d['class'] === 'new' && !$d['selectable'], 'strict: uncertain cases are new');
$d = BankImportMCLogic::decideSimilar(array($P), 'strict', true, false);
check($d['class'] === 'probable', 'strict: probable stays');

echo "\n$count checks, $fails failed\n";
exit($fails ? 1 : 0);
