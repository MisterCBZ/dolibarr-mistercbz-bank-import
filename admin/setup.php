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
 * \file    admin/setup.php
 * \ingroup bankimportmc
 * \brief   General settings
 */

$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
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

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/bankimportmc/lib/bankimportmc.lib.php');
dol_include_once('/bankimportmc/class/bankimportmclogic.class.php');
dol_include_once('/bankimportmc/class/bankimportmcprocessor.class.php');

$langs->loadLangs(array('admin', 'banks', 'bankimportmc@bankimportmc'));

if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$processor = new BankImportMCProcessor($db);

if ($action === 'update') {
	$error = 0;

	$batch = GETPOST('BANKIMPORTMC_BATCH_MODE', 'aZ09');
	$batch = ($batch === 'split') ? 'split' : 'single';

	$gvc = (string) GETPOST('BANKIMPORTMC_GVC_MAP', 'nohtml');
	$parsed = BankImportMCLogic::parseGvcMap($gvc);
	if (!empty($parsed['invalid'])) {
		setEventMessages($langs->trans('BankImportMCErrorGvcMapSyntax', dol_escape_htmltag(implode(', ', $parsed['invalid']))), null, 'errors');
		$error++;
	}
	$unknown = array();
	foreach ($parsed['map'] as $code => $type) {
		if (!$processor->isValidPaymentType($type)) {
			$unknown[] = $code.'='.$type;
		}
	}

	$typeCredit = strtoupper(GETPOST('BANKIMPORTMC_DEFAULT_TYPE_CREDIT', 'aZ09'));
	$typeDebit = strtoupper(GETPOST('BANKIMPORTMC_DEFAULT_TYPE_DEBIT', 'aZ09'));
	foreach (array($typeCredit, $typeDebit) as $t) {
		if (!$processor->isValidPaymentType($t)) {
			$unknown[] = $t;
		}
	}
	if (!empty($unknown)) {
		setEventMessages($langs->trans('BankImportMCErrorUnknownPaymentType', dol_escape_htmltag(implode(', ', $unknown))), null, 'errors');
		$error++;
	}

	$purposeLen = (int) GETPOST('BANKIMPORTMC_PURPOSE_KEY_LEN', 'int');
	if ($purposeLen < -1) {
		$purposeLen = -1;
	}
	$maxMb = max(1, min(200, (int) GETPOST('BANKIMPORTMC_MAX_FILESIZE_MB', 'int')));

	if (!$error) {
		$normalizedMap = array();
		foreach ($parsed['map'] as $code => $type) {
			$normalizedMap[] = $code.'='.$type;
		}
		dolibarr_set_const($db, 'BANKIMPORTMC_BATCH_MODE', $batch, 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'BANKIMPORTMC_GVC_MAP', implode("\n", $normalizedMap), 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'BANKIMPORTMC_DEFAULT_TYPE_CREDIT', $typeCredit, 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'BANKIMPORTMC_DEFAULT_TYPE_DEBIT', $typeDebit, 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'BANKIMPORTMC_PURPOSE_KEY_LEN', (string) $purposeLen, 'chaine', 0, '', $conf->entity);
		$simMode = GETPOST('BANKIMPORTMC_SIMILAR_MODE', 'aZ09');
		if (!in_array($simMode, array('off', 'graded', 'strict'))) {
			$simMode = 'graded';
		}
		dolibarr_set_const($db, 'BANKIMPORTMC_SIMILAR_MODE', $simMode, 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'BANKIMPORTMC_SIMILAR_DIFF_IBAN_NEW', GETPOST('BANKIMPORTMC_SIMILAR_DIFF_IBAN_NEW', 'alpha') ? '1' : '0', 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'BANKIMPORTMC_SIMILAR_DIFF_NAME_NEW', GETPOST('BANKIMPORTMC_SIMILAR_DIFF_NAME_NEW', 'alpha') ? '1' : '0', 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'BANKIMPORTMC_SIMILAR_DATE_TOL', (string) max(0, min(2, (int) GETPOST('BANKIMPORTMC_SIMILAR_DATE_TOL', 'int'))), 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'BANKIMPORTMC_SET_NUM_RELEVE', GETPOST('BANKIMPORTMC_SET_NUM_RELEVE', 'alpha') ? '1' : '0', 'chaine', 0, '', $conf->entity);
		dolibarr_set_const($db, 'BANKIMPORTMC_MAX_FILESIZE_MB', (string) $maxMb, 'chaine', 0, '', $conf->entity);
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
		header('Location: '.$_SERVER['PHP_SELF']);
		exit;
	}
}

if ($action === 'resetgvc') {
	dolibarr_set_const($db, 'BANKIMPORTMC_GVC_MAP', BankImportMCLogic::DEFAULT_GVC_MAP, 'chaine', 0, '', $conf->entity);
	setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

/*
 * View
 */

$s = $processor->getSettings();

llxHeader('', $langs->trans('BankImportMCSetup'), '', '', 0, 0, '', '', '', 'mod-bankimportmc page-admin');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('BankImportMCSetup'), $linkback, 'title_setup');

$head = bankimportmcAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans('Module230813Name'), -1, 'bank');

bankimportmcPrintBetaNotice();
print '<p>'.bankimportmcHelpLink().'</p>';

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td class="titlefield">'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';

// Batch mode
print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetBatchMode').'<br><span class="opacitymedium small">'.$langs->trans('BankImportMCSetBatchModeHelp').'</span></td><td>';
print '<select name="BANKIMPORTMC_BATCH_MODE" class="flat minwidth300">';
print '<option value="single"'.($s['batch_mode'] === 'single' ? ' selected' : '').'>'.$langs->trans('BankImportMCBatchSingle').'</option>';
print '<option value="split"'.($s['batch_mode'] === 'split' ? ' selected' : '').'>'.$langs->trans('BankImportMCBatchSplit').'</option>';
print '</select></td></tr>';

// Payment types
print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetTypeCredit').'</td><td><input type="text" class="flat width75" name="BANKIMPORTMC_DEFAULT_TYPE_CREDIT" value="'.dol_escape_htmltag($s['type_credit']).'"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetTypeDebit').'</td><td><input type="text" class="flat width75" name="BANKIMPORTMC_DEFAULT_TYPE_DEBIT" value="'.dol_escape_htmltag($s['type_debit']).'"></td></tr>';

// GVC map
$mapText = getDolGlobalString('BANKIMPORTMC_GVC_MAP', BankImportMCLogic::DEFAULT_GVC_MAP);
print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetGvcMap').'<br><span class="opacitymedium small">'.$langs->trans('BankImportMCSetGvcMapHelp').'</span>';
print '<br><a class="small" href="'.$_SERVER['PHP_SELF'].'?action=resetgvc&token='.newToken().'">'.$langs->trans('BankImportMCResetGvcMap').'</a></td><td>';
print '<textarea name="BANKIMPORTMC_GVC_MAP" rows="10" class="flat minwidth300 quatrevingtpercent">'.dol_escape_htmltag($mapText).'</textarea></td></tr>';

// Duplicate key
print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetPurposeLen').'<br><span class="opacitymedium small">'.$langs->trans('BankImportMCSetPurposeLenHelp').'</span></td><td>';
print '<input type="number" min="-1" class="flat width75" name="BANKIMPORTMC_PURPOSE_KEY_LEN" value="'.((int) $s['purpose_len']).'"></td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetSimilarMode').'<br><span class="opacitymedium small">'.$langs->trans('BankImportMCSetSimilarModeHelp').'</span></td><td>';
print '<select name="BANKIMPORTMC_SIMILAR_MODE" class="flat minwidth300">';
foreach (array('off' => 'BankImportMCSimilarOff', 'graded' => 'BankImportMCSimilarGraded', 'strict' => 'BankImportMCSimilarStrict') as $k => $lbl) {
	print '<option value="'.$k.'"'.($s['similar_mode'] === $k ? ' selected' : '').'>'.$langs->trans($lbl).'</option>';
}
print '</select></td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetDiffIbanNew').'<br><span class="opacitymedium small">'.$langs->trans('BankImportMCSetDiffIbanNewHelp').'</span></td><td>';
print '<input type="checkbox" name="BANKIMPORTMC_SIMILAR_DIFF_IBAN_NEW" value="1"'.($s['similar_diff_iban_new'] ? ' checked' : '').'></td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetDiffNameNew').'<br><span class="opacitymedium small">'.$langs->trans('BankImportMCSetDiffNameNewHelp').'</span></td><td>';
print '<input type="checkbox" name="BANKIMPORTMC_SIMILAR_DIFF_NAME_NEW" value="1"'.($s['similar_diff_name_new'] ? ' checked' : '').'></td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetDateTol').'<br><span class="opacitymedium small">'.$langs->trans('BankImportMCSetDateTolHelp').'</span></td><td>';
print '<select name="BANKIMPORTMC_SIMILAR_DATE_TOL" class="flat">';
foreach (array(0, 1, 2) as $t) {
	print '<option value="'.$t.'"'.($s['similar_date_tol'] == $t ? ' selected' : '').'>'.($t ? '± '.$t.' '.$langs->trans($t == 1 ? 'Day' : 'Days') : $langs->trans('BankImportMCDateTolNone')).'</option>';
}
print '</select></td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetNumReleve').'<br><span class="opacitymedium small">'.$langs->trans('BankImportMCSetNumReleveHelp').'</span></td><td>';
print '<input type="checkbox" name="BANKIMPORTMC_SET_NUM_RELEVE" value="1"'.($s['set_num_releve'] ? ' checked' : '').'></td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('BankImportMCSetMaxSize').'</td><td>';
print '<input type="number" min="1" max="200" class="flat width75" name="BANKIMPORTMC_MAX_FILESIZE_MB" value="'.((int) $s['max_mb']).'"> MB</td></tr>';

print '</table>';

print '<div class="warning">'.$langs->trans('BankImportMCSetKeyWarning').'</div>';

print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
print '</form>';

print dol_get_fiche_end();

llxFooter();
$db->close();
