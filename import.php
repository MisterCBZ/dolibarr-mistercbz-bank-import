<?php
/* Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    import.php
 * \ingroup bankimportmc
 * \brief   Import assistant: upload, preview, import
 */

// Load Dolibarr environment
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
dol_include_once('/bankimportmc/lib/bankimportmc.lib.php');
dol_include_once('/bankimportmc/class/bankimportmccamtparser.class.php');
dol_include_once('/bankimportmc/class/bankimportmclogic.class.php');
dol_include_once('/bankimportmc/class/bankimportmcprocessor.class.php');

$langs->loadLangs(array('banks', 'bankimportmc@bankimportmc'));

if (!isModEnabled('bankimportmc')) {
	accessforbidden();
}
if (!$user->hasRight('bankimportmc', 'import')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
if (GETPOST('doimport', 'alpha') !== '') {
	$action = 'import';
}
$tmpid = GETPOST('tmp', 'aZ09');
$sourceLabel = trim(GETPOST('source_label', 'alphanohtml'));

$processor = new BankImportMCProcessor($db);
$settings = $processor->getSettings();
$tempdir = bankimportmcTempDir();
$form = new Form($db);

/*
 * Helpers
 */

/**
 * Path of a temporary upload
 *
 * @param  string $tempdir Temp dir
 * @param  string $tmpid   Id
 * @return string          '' if invalid
 */
function bankimportmcTmpPath($tempdir, $tmpid)
{
	if (!preg_match('/^[a-f0-9]{32}$/', $tmpid)) {
		return '';
	}
	return $tempdir.'/bimc_'.$tmpid.'.dat';
}

/**
 * Remove temporary uploads older than one day
 *
 * @param  string $tempdir Temp dir
 * @return void
 */
function bankimportmcCleanTemp($tempdir)
{
	if (!is_dir($tempdir)) {
		return;
	}
	foreach ((array) glob($tempdir.'/bimc_*') as $f) {
		if (is_file($f) && filemtime($f) < time() - 86400) {
			@unlink($f);
		}
	}
}

/**
 * Remove a temporary upload
 *
 * @param  string $tempdir Temp dir
 * @param  string $tmpid   Id
 * @return void
 */
function bankimportmcRemoveTmp($tempdir, $tmpid)
{
	$p = bankimportmcTmpPath($tempdir, $tmpid);
	if ($p !== '') {
		@unlink($p);
		@unlink(preg_replace('/\.dat$/', '.json', $p));
	}
}

/**
 * Is a line selected for import?
 * - new lines: always, unless they are "selectable" (new because of a different IBAN/name) and were deselected
 * - uncertain / probable lines: only if ticked
 *
 * @param  array  $line     Line
 * @param  string $uid      Unique id d_s_idx
 * @param  array  $selected Ticked ids
 * @param  bool   $posted   Was the preview form submitted (otherwise defaults apply)
 * @return bool
 */
function bankimportmcIsSelected($line, $uid, $selected, $posted)
{
	if ($line['class'] === BankImportMCLogic::ST_NEW) {
		if (!empty($line['selectable'])) {
			return $posted ? in_array($uid, $selected, true) : true;
		}
		return true;
	}
	if (in_array($line['class'], array(BankImportMCLogic::ST_UNCERTAIN, BankImportMCLogic::ST_PROBABLE))) {
		return in_array($uid, $selected, true);
	}
	return false;
}

/**
 * Prepare all statements of the uploaded file
 *
 * @param  BankImportMCProcessor $processor Processor
 * @param  array                 $docs      Documents
 * @param  string                $source    Source label
 * @return array                            Blocks
 */
function bankimportmcPrepareBlocks($processor, $docs, $source)
{
	$accounts = $processor->getAccounts();
	$blocks = array();
	$selected = GETPOST('imp', 'array');
	if (!is_array($selected)) {
		$selected = array();
	}
	$posted = (GETPOST('selposted', 'int') == 1);
	// Lines that earlier statements of the same upload will import (e.g. overlapping files in one ZIP)
	$planned = array();
	foreach ($docs as $d => $doc) {
		foreach ($doc['statements'] as $s => $stmt) {
			$det = $processor->detectAccount($stmt);
			$field = 'acc_'.$d.'_'.$s;
			$fk = $det['fk_account'];
			if (GETPOSTISSET($field)) {
				$fk = (int) GETPOST($field, 'int');
				if ($fk < 0) {
					$fk = 0;
				}
			}
			if ($fk > 0 && (!isset($accounts[$fk]) || $accounts[$fk]['closed'])) {
				$fk = 0;
			}
			$prep = $processor->prepareStatement($stmt, $fk, $planned);

			$block = array(
				'd' => $d,
				's' => $s,
				'doc' => $doc,
				'stmt' => $stmt,
				'detect' => $det,
				'fk_account' => $fk,
				'prep' => $prep,
				'errors' => array(),
				'warnings' => array(),
				'source' => ($source !== '' ? $source.' ('.$doc['format'].')' : $doc['format']),
			);

			if ($fk > 0) {
				$acc = $accounts[$fk];
				if ($stmt['currency'] !== '' && $acc['currency'] !== '' && $stmt['currency'] !== $acc['currency']) {
					$block['errors'][] = array('BankImportMCErrorCurrency', $stmt['currency'], $acc['currency']);
				}
				if ($det['method'] === 'iban' && $det['fk_account'] != $fk) {
					$block['warnings'][] = array('BankImportMCWarningOtherAccount');
				}
				$cfg = $processor->getAccountConfig($fk);
				if ($cfg['last_source'] !== '' && $cfg['last_source'] !== $block['source'] && $prep['first_date'] !== '') {
					$n = $processor->countImportedInPeriod($fk, $prep['first_date'], $prep['last_date']);
					if ($n > 0) {
						$block['warnings'][] = array('BankImportMCWarningSourceChanged', $cfg['last_source'], $block['source'], $n);
					}
				}
				if ($cfg['import_from_date'] !== '') {
					$block['cutoff'] = $cfg['import_from_date'];
				}
				// Compare opening balance of the file with the balance in Dolibarr
				$bc = $prep['balance'];
				if ($bc['opening'] !== null && $prep['first_date'] !== '') {
					$dolBalance = $processor->getBalanceBefore($fk, $prep['first_date']);
					$block['dol_balance'] = $dolBalance;
				}
			}
			if ($fk > 0 && empty($block['errors'])) {
				foreach ($prep['lines'] as $l) {
					if (bankimportmcIsSelected($l, $d.'_'.$s.'_'.$l['idx'], $selected, $posted)) {
						$planned[$l['key']] = (isset($planned[$l['key']]) ? $planned[$l['key']] : 0) + 1;
					}
				}
			}
			$blocks[] = $block;
		}
	}
	return $blocks;
}

/*
 * Actions
 */

bankimportmcCleanTemp($tempdir);

if ($action === 'upload') {
	$error = 0;
	if (empty($_FILES['importfile']) || !is_array($_FILES['importfile']) || $_FILES['importfile']['error'] != UPLOAD_ERR_OK) {
		setEventMessages($langs->trans('BankImportMCErrorUpload'), null, 'errors');
		$error++;
	} elseif ($_FILES['importfile']['size'] > $settings['max_mb'] * 1024 * 1024) {
		setEventMessages($langs->trans('BankImportMCErrorFileTooLargeMb', $settings['max_mb']), null, 'errors');
		$error++;
	} elseif (!preg_match('/\.(xml|zip)$/i', $_FILES['importfile']['name'])) {
		setEventMessages($langs->trans('BankImportMCErrorExtension'), null, 'errors');
		$error++;
	}
	if (!$error) {
		if (!is_dir($tempdir)) {
			dol_mkdir($tempdir);
		}
		$tmpid = bin2hex(random_bytes(16));
		$dest = bankimportmcTmpPath($tempdir, $tmpid);
		$resmove = dol_move_uploaded_file($_FILES['importfile']['tmp_name'], $dest, 1, 0, $_FILES['importfile']['error']);
		if ($resmove !== 1 && $resmove !== true) {
			setEventMessages($langs->trans('BankImportMCErrorUpload').(is_string($resmove) ? ' ('.$langs->trans($resmove).')' : ''), null, 'errors');
			$error++;
		} else {
			$meta = array('name' => dol_sanitizeFileName($_FILES['importfile']['name']), 'source' => $sourceLabel, 'time' => dol_now());
			file_put_contents(preg_replace('/\.dat$/', '.json', $dest), json_encode($meta));
			header('Location: '.$_SERVER['PHP_SELF'].'?action=preview&tmp='.$tmpid.'&token='.newToken());
			exit;
		}
	}
	$action = '';
}

$docs = array();
$meta = array();
$filehash = '';
if (in_array($action, array('preview', 'import'))) {
	$path = bankimportmcTmpPath($tempdir, $tmpid);
	if ($path === '' || !is_file($path)) {
		setEventMessages($langs->trans('BankImportMCErrorTmpMissing'), null, 'errors');
		$action = '';
	} else {
		$metaFile = preg_replace('/\.dat$/', '.json', $path);
		$meta = is_file($metaFile) ? (array) json_decode((string) file_get_contents($metaFile), true) : array();
		if (empty($meta['name'])) {
			$meta['name'] = 'upload';
		}
		if (!GETPOSTISSET('source_label') && isset($meta['source'])) {
			$sourceLabel = (string) $meta['source'];
		}
		$filehash = hash_file('sha256', $path);
		$parser = new BankImportMCCamtParser();
		$parser->maxXmlSize = $settings['max_mb'] * 1024 * 1024 * 3;
		$docs = $parser->parseFile($path, $meta['name']);
		foreach ($parser->errors as $msg) {
			setEventMessages(bankimportmcTransMsg($msg), null, 'errors');
		}
		foreach ($parser->warnings as $msg) {
			setEventMessages(bankimportmcTransMsg($msg), null, 'warnings');
		}
		if (empty($docs)) {
			bankimportmcRemoveTmp($tempdir, $tmpid);
			$action = '';
		}
	}
}

if ($action === 'import' && !empty($docs)) {
	$blocks = bankimportmcPrepareBlocks($processor, $docs, $sourceLabel);
	$selectedUncertain = GETPOST('imp', 'array');
	if (!is_array($selectedUncertain)) {
		$selectedUncertain = array();
	}

	$formats = array();
	foreach ($docs as $doc) {
		$formats[$doc['format']] = true;
	}

	$db->begin();
	$fileid = $processor->createFileRecord($meta['name'], $filehash, implode(',', array_keys($formats)), $sourceLabel, $user);
	$error = ($fileid > 0) ? 0 : 1;
	$posted = (GETPOST('selposted', 'int') == 1);
	$total = array('total' => 0, 'new' => 0, 'duplicate' => 0, 'pending' => 0, 'cutoff' => 0, 'uncertain' => 0, 'probable' => 0, 'uncertain_imported' => 0, 'error' => 0, 'imported' => 0);
	$notes = array();

	foreach ($blocks as $b) {
		foreach ($b['prep']['counts'] as $k => $v) {
			if (isset($total[$k])) {
				$total[$k] += $v;
			}
		}
		if ($error) {
			break;
		}
		if ($b['fk_account'] <= 0) {
			$notes[] = $langs->trans('BankImportMCNoteSkippedNoAccount', $b['stmt']['identifier']);
			continue;
		}
		if (!empty($b['errors'])) {
			$notes[] = $langs->trans('BankImportMCNoteSkippedError', $b['stmt']['identifier']);
			continue;
		}
		$account = new Account($db);
		if ($account->fetch($b['fk_account']) <= 0) {
			$error++;
			break;
		}
		$numReleve = '';
		if ($settings['set_num_releve']) {
			$numReleve = dol_substr($b['stmt']['seqnb'] !== '' ? $b['stmt']['seqnb'] : $b['stmt']['legalseqnb'], 0, 50);
		}

		foreach ($b['prep']['lines'] as $line) {
			$uid = $b['d'].'_'.$b['s'].'_'.$line['idx'];
			if (!bankimportmcIsSelected($line, $uid, $selectedUncertain, $posted)) {
				if ($line['class'] === BankImportMCLogic::ST_NEW) {
					// deselected by the user
					$total['new']--;
				}
				continue;
			}
			if ($line['class'] !== BankImportMCLogic::ST_NEW) {
				$total['uncertain_imported']++;
			}
			$resimp = $processor->importLine($account, $line, $fileid, $numReleve, $user);
			if ($resimp <= 0) {
				$total['error']++;
				$error++;
				setEventMessages($langs->trans('BankImportMCErrorImportLine', bankimportmcFormatDate($line['booking_date']), price($line['amount']), $processor->error), null, 'errors');
				break 2;
			}
			$total['imported']++;
		}

		if (GETPOST('savemap_'.$b['d'].'_'.$b['s'], 'alpha') && $b['detect']['method'] !== 'iban' && $b['stmt']['identifier'] !== '') {
			$processor->saveAccountMap($b['stmt']['identifier'], $b['fk_account'], $user);
		}
		$processor->setAccountConfig($b['fk_account'], null, $b['source'], true);
	}

	if (!$error) {
		$processor->updateFileRecord($fileid, $total, implode("\n", $notes));
		$db->commit();
		bankimportmcRemoveTmp($tempdir, $tmpid);
		setEventMessages($langs->trans('BankImportMCImportDone', $total['imported'], $total['duplicate'], $total['pending']), $notes, 'mesgs');
		header('Location: '.dol_buildpath('/bankimportmc/history.php', 1).'?id='.$fileid);
		exit;
	} else {
		$db->rollback();
		setEventMessages($langs->trans('BankImportMCImportRolledBack'), null, 'errors');
		$action = 'preview';
	}
}

/*
 * View
 */

$title = $langs->trans('BankImportMCImportTitle');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-bankimportmc page-import');

print load_fiche_titre($title, bankimportmcHelpLink(), 'bank');

bankimportmcPrintBetaNotice();

if ($action === 'preview' && !empty($docs)) {
	$blocks = bankimportmcPrepareBlocks($processor, $docs, $sourceLabel);
	$accounts = $processor->getAccounts();
	$selectedUncertain = GETPOST('imp', 'array');
	if (!is_array($selectedUncertain)) {
		$selectedUncertain = array();
	}
	$posted = (GETPOST('selposted', 'int') == 1);

	$prev = $processor->findFileByHash($filehash);
	if ($prev) {
		print '<div class="warning">'.$langs->trans('BankImportMCWarningSameFile', dol_escape_htmltag($prev['filename']), dol_print_date($prev['date_import'], 'dayhour')).'</div>';
	}

	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" name="bankimportmcpreview">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="tmp" value="'.dol_escape_htmltag($tmpid).'">';
	print '<input type="hidden" name="action" value="preview">';
	print '<input type="hidden" name="selposted" value="1">';

	print '<div class="fichecenter"><table class="border centpercent tableforfield">';
	print '<tr><td class="titlefield">'.$langs->trans('BankImportMCFile').'</td><td>'.dol_escape_htmltag($meta['name']).'</td></tr>';
	print '<tr><td>'.$langs->trans('BankImportMCSourceLabel').'</td><td><input type="text" class="minwidth300" name="source_label" value="'.dol_escape_htmltag($sourceLabel).'"> ';
	print '<span class="opacitymedium">'.$langs->trans('BankImportMCSourceLabelHelp').'</span></td></tr>';
	print '</table></div><br>';

	$grand = array('new' => 0, 'check' => 0);
	$anyImportable = false;

	foreach ($blocks as $b) {
		$d = $b['d'];
		$s = $b['s'];
		$stmt = $b['stmt'];
		$doc = $b['doc'];
		$prep = $b['prep'];
		$c = $prep['counts'];

		print '<div class="div-table-responsive-no-min">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td colspan="8">';
		print '<strong>'.$langs->trans('BankImportMCStatement').' '.($d + 1).'.'.($s + 1).'</strong> &ndash; '.dol_escape_htmltag($doc['name']).' &ndash; '.dol_escape_htmltag($doc['format']).' ';
		if ($doc['format'] === BankImportMCCamtParser::RECOMMENDED) {
			print dolGetBadge($langs->trans('BankImportMCRecommended'), '', 'status4');
		} elseif (!in_array($doc['format'], BankImportMCCamtParser::SUPPORTED)) {
			print dolGetBadge($langs->trans('BankImportMCUntested'), '', 'status1');
		}
		print '</td></tr>';

		// Account
		print '<tr class="oddeven"><td colspan="8">';
		print $langs->trans('BankImportMCAccountInFile').': <strong>'.dol_escape_htmltag($stmt['identifier'] !== '' ? $stmt['identifier'] : '-').'</strong>';
		if ($stmt['currency'] !== '') {
			print ' ('.dol_escape_htmltag($stmt['currency']).')';
		}
		if ($stmt['owner'] !== '') {
			print ' &ndash; '.dol_escape_htmltag($stmt['owner']);
		}
		print ' &nbsp; &rarr; &nbsp; '.$langs->trans('BankImportMCTargetAccount').': ';
		$form->select_comptes($b['fk_account'], 'acc_'.$d.'_'.$s, 0, '', 1, '', 0, 'minwidth200');
		print ' <input type="submit" class="button smallpaddingimp" name="refresh" value="'.$langs->trans('BankImportMCRefresh').'">';
		print '<br>';
		if ($b['detect']['method'] === 'iban' && $b['detect']['fk_account'] == $b['fk_account']) {
			print '<span class="opacitymedium">'.$langs->trans('BankImportMCDetectedByIban').'</span>';
		} elseif ($b['detect']['method'] === 'map' && $b['detect']['fk_account'] == $b['fk_account']) {
			print '<span class="opacitymedium">'.$langs->trans('BankImportMCDetectedByMap').'</span>';
		} elseif ($b['fk_account'] <= 0) {
			print '<span class="error">'.$langs->trans($b['detect']['method'] === 'ambiguous' ? 'BankImportMCDetectAmbiguous' : 'BankImportMCDetectNone').'</span>';
		}
		if ($b['detect']['method'] !== 'iban' && $stmt['identifier'] !== '') {
			$checked = (GETPOSTISSET('savemap_'.$d.'_'.$s) ? GETPOST('savemap_'.$d.'_'.$s, 'alpha') : ($b['detect']['method'] !== 'map'));
			print ' &nbsp; <label><input type="checkbox" name="savemap_'.$d.'_'.$s.'" value="1"'.($checked ? ' checked' : '').'> '.$langs->trans('BankImportMCSaveMap').'</label>';
		}
		print '</td></tr>';

		// Messages
		foreach ($b['errors'] as $e) {
			print '<tr><td colspan="8"><div class="error">'.$langs->trans($e[0], dol_escape_htmltag(isset($e[1]) ? $e[1] : ''), dol_escape_htmltag(isset($e[2]) ? $e[2] : ''), dol_escape_htmltag(isset($e[3]) ? $e[3] : '')).'</div></td></tr>';
		}
		foreach ($b['warnings'] as $w) {
			print '<tr><td colspan="8"><div class="warning">'.$langs->trans($w[0], dol_escape_htmltag(isset($w[1]) ? $w[1] : ''), dol_escape_htmltag(isset($w[2]) ? $w[2] : ''), dol_escape_htmltag(isset($w[3]) ? $w[3] : '')).'</div></td></tr>';
		}

		// Period, balances, counters
		print '<tr class="oddeven"><td colspan="8">';
		if ($prep['first_date'] !== '') {
			print $langs->trans('BankImportMCPeriod').': '.bankimportmcFormatDate($prep['first_date']).' &ndash; '.bankimportmcFormatDate($prep['last_date']).' &nbsp; ';
		}
		if (!empty($b['cutoff'])) {
			print $langs->trans('BankImportMCCutoff').': '.bankimportmcFormatDate($b['cutoff']).' &nbsp; ';
		}
		$bc = $prep['balance'];
		if ($bc['opening'] !== null || $bc['closing'] !== null) {
			print '<br>'.$langs->trans('BankImportMCBalanceFile').': ';
			print ($bc['opening'] !== null ? price($bc['opening'], 0, $langs, 1, -1, 2, $stmt['currency']) : '?').' + '.price($bc['sum'], 0, $langs, 1, -1, 2, $stmt['currency']).' = ';
			print ($bc['closing'] !== null ? price($bc['closing'], 0, $langs, 1, -1, 2, $stmt['currency']) : '?').' ';
			if ($bc['ok'] === true) {
				print dolGetBadge($langs->trans('BankImportMCBalanceOk'), '', 'status4');
			} elseif ($bc['ok'] === false) {
				print dolGetBadge($langs->trans('BankImportMCBalanceMismatch'), '', 'status8');
			}
			if (isset($b['dol_balance']) && $b['dol_balance'] !== null && $bc['opening'] !== null) {
				print ' &nbsp; '.$langs->trans('BankImportMCBalanceDolibarr', bankimportmcFormatDate($prep['first_date'])).': '.price($b['dol_balance'], 0, $langs, 1, -1, 2, $stmt['currency']).' ';
				if (abs($b['dol_balance'] - $bc['opening']) < 0.005) {
					print dolGetBadge($langs->trans('BankImportMCBalanceOk'), '', 'status4');
				} else {
					print dolGetBadge($langs->trans('BankImportMCBalanceDiffers'), '', 'status1');
				}
			}
		}
		print '<br>'.dol_escape_htmltag(sprintf($langs->transnoentitiesnoconv('BankImportMCCounts'), $c['total'], $c['new'], $c['duplicate'], $c['pending'], $c['cutoff'], $c['uncertain'], $c['probable']));
		print '</td></tr>';

		// Lines
		print '<tr class="liste_titre">';
		print '<td class="center">'.$langs->trans('BankImportMCImportQ').'</td>';
		print '<td>'.$langs->trans('Status').'</td>';
		print '<td>'.$langs->trans('DateOperationShort').'</td>';
		print '<td>'.$langs->trans('DateValueShort').'</td>';
		print '<td class="right">'.$langs->trans('Amount').'</td>';
		print '<td>'.$langs->trans('BankImportMCCounterparty').'</td>';
		print '<td>'.$langs->trans('BankImportMCPurpose').'</td>';
		print '<td>'.$langs->trans('Type').'</td>';
		print '</tr>';

		$blockImportable = ($b['fk_account'] > 0 && empty($b['errors']));
		foreach ($prep['lines'] as $line) {
			$uid = $d.'_'.$s.'_'.$line['idx'];
			print '<tr class="oddeven">';
			print '<td class="center">';
			$isSel = bankimportmcIsSelected($line, $uid, $selectedUncertain, $posted);
			if ($line['class'] === BankImportMCLogic::ST_NEW && empty($line['selectable'])) {
				print $blockImportable ? img_picto($langs->trans('BankImportMCWillBeImported'), 'tick') : '';
				if ($blockImportable) {
					$grand['new']++;
					$anyImportable = true;
				}
			} elseif ($blockImportable && in_array($line['class'], array(BankImportMCLogic::ST_NEW, BankImportMCLogic::ST_UNCERTAIN, BankImportMCLogic::ST_PROBABLE))) {
				$tip = ($line['class'] === BankImportMCLogic::ST_NEW) ? $langs->trans('BankImportMCCanDeselect') : $langs->trans('BankImportMCTickToImport');
				print '<input type="checkbox" name="imp[]" value="'.dol_escape_htmltag($uid).'" title="'.dol_escape_htmltag($tip).'"'.($isSel ? ' checked' : '').'>';
				if ($isSel) {
					$grand['new']++;
				}
				$grand['check']++;
				$anyImportable = true;
			}
			print '</td>';
			print '<td class="nowraponall">'.bankimportmcClassBadge($b['fk_account'] > 0 || $line['class'] === 'pending' ? $line['class'] : '');
			if ($line['class_reason'] !== '') {
				print ' '.$form->textwithpicto('', $langs->trans($line['class_reason']));
			}
			if (!empty($line['similar_bank'])) {
				print '<br><a class="small" href="'.DOL_URL_ROOT.'/compta/bank/line.php?rowid='.((int) $line['similar_bank']).'" target="_blank" rel="noopener">'.img_picto('', 'bank', 'class="pictofixedwidth"').$langs->trans('BankImportMCSimilarEntry', (int) $line['similar_bank']).'</a>';
			}
			if ($line['status'] !== 'BOOK' && $line['status'] !== '') {
				print ' <span class="opacitymedium">('.dol_escape_htmltag($line['status']).')</span>';
			}
			print '</td>';
			print '<td class="nowraponall">'.bankimportmcFormatDate($line['booking_date']).'</td>';
			print '<td class="nowraponall">'.bankimportmcFormatDate($line['value_date']).'</td>';
			print '<td class="right nowraponall amount">'.price($line['amount'], 0, $langs, 1, -1, 2, $line['currency']).'</td>';
			print '<td class="tdoverflowmax200">'.dol_escape_htmltag($line['cp_name']);
			if ($line['cp_iban'] !== '') {
				print '<br><span class="opacitymedium small">'.dol_escape_htmltag($line['cp_iban']).'</span>';
			}
			print '</td>';
			print '<td class="tdoverflowmax400" title="'.dol_escape_htmltag($line['purpose']).'">'.dol_escape_htmltag(dol_trunc($line['purpose'], 120));
			if ($line['is_batch']) {
				print ' <span class="badge badge-secondary">'.$langs->trans('BankImportMCBatch', $line['batch_count']).'</span>';
			}
			print '</td>';
			print '<td class="nowraponall">'.dol_escape_htmltag(BankImportMCLogic::mapPaymentType($line, $settings['gvc_map'], $settings['type_credit'], $settings['type_debit']));
			if ($line['gvc'] !== '') {
				print ' <span class="opacitymedium small">GVC '.dol_escape_htmltag($line['gvc']).'</span>';
			}
			print '</td>';
			print '</tr>';
		}
		print '</table></div><br>';
	}

	print '<div class="center">';
	if ($anyImportable) {
		print '<p>'.$langs->trans('BankImportMCConfirmText', $grand['new'], $grand['check']).'</p>';
		print '<input type="submit" class="button button-save" name="doimport" value="'.$langs->trans('BankImportMCDoImport').'">';
	} else {
		print '<p class="opacitymedium">'.$langs->trans('BankImportMCNothingToImport').'</p>';
	}
	print ' <a class="button button-cancel" href="'.$_SERVER['PHP_SELF'].'">'.$langs->trans('Cancel').'</a>';
	print '</div>';
	print '</form>';
} else {
	// Upload form
	if ($sourceLabel === '') {
		$sourceLabel = $processor->getLastSourceLabel();
	}
	print '<p>'.$langs->trans('BankImportMCUploadIntro').'</p>';
	print '<div class="warning">'.$langs->trans('BankImportMCDoubleBookingNotice').'</div>';
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" enctype="multipart/form-data">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="upload">';
	print '<table class="border centpercent tableforfield">';
	print '<tr><td class="titlefield fieldrequired">'.$langs->trans('BankImportMCFile').'</td><td>';
	print '<input type="file" name="importfile" accept=".xml,.zip,application/xml,text/xml,application/zip" required> ';
	print '<span class="opacitymedium">'.$langs->trans('BankImportMCFileHelp', $settings['max_mb']).'</span>';
	print '</td></tr>';
	print '<tr><td>'.$langs->trans('BankImportMCSourceLabel').'</td><td><input type="text" class="minwidth300" name="source_label" value="'.dol_escape_htmltag($sourceLabel).'" placeholder="StarMoney Business"> ';
	print '<span class="opacitymedium">'.$langs->trans('BankImportMCSourceLabelHelp').'</span></td></tr>';
	print '</table>';
	print '<div class="center"><input type="submit" class="button" value="'.$langs->trans('BankImportMCUploadButton').'"></div>';
	print '</form>';

	print '<br><div class="info">'.$langs->trans('BankImportMCFormatsInfo', BankImportMCCamtParser::RECOMMENDED).'</div>';
}

llxFooter();
$db->close();
