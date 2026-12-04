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
 * \file    admin/accounts.php
 * \ingroup bankimportmc
 * \brief   Per account settings: cut-off date, saved account assignments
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
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
dol_include_once('/bankimportmc/lib/bankimportmc.lib.php');
dol_include_once('/bankimportmc/class/bankimportmcprocessor.class.php');

$langs->loadLangs(array('admin', 'banks', 'bankimportmc@bankimportmc'));

if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$processor = new BankImportMCProcessor($db);
$accounts = $processor->getAccounts();

if ($action === 'savecutoff') {
	$cutoffs = GETPOST('cutoff', 'array');
	$error = 0;
	if (is_array($cutoffs)) {
		foreach ($cutoffs as $fk => $date) {
			$fk = (int) $fk;
			$date = trim((string) $date);
			if (!isset($accounts[$fk])) {
				continue;
			}
			if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
				$error++;
				continue;
			}
			$cur = $processor->getAccountConfig($fk);
			if ($cur['import_from_date'] !== $date) {
				if ($processor->setAccountConfig($fk, $date) < 0) {
					$error++;
				}
			}
		}
	}
	if ($error) {
		setEventMessages($langs->trans('BankImportMCErrorDate'), null, 'errors');
	} else {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action === 'deletemap') {
	$processor->deleteAccountMap(GETPOST('mapid', 'int'));
	setEventMessages($langs->trans('RecordDeleted'), null, 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

/*
 * View
 */

llxHeader('', $langs->trans('BankImportMCSetup'), '', '', 0, 0, '', '', '', 'mod-bankimportmc page-admin-accounts');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('BankImportMCSetup'), $linkback, 'title_setup');

$head = bankimportmcAdminPrepareHead();
print dol_get_fiche_head($head, 'accounts', $langs->trans('Module230813Name'), -1, 'bank');

bankimportmcPrintBetaNotice();

// Cut-off dates
print load_fiche_titre($langs->trans('BankImportMCCutoffTitle'), '', '');
print '<p class="opacitymedium">'.$langs->trans('BankImportMCCutoffHelp').'</p>';
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="savecutoff">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('BankAccount').'</td><td>IBAN</td><td>'.$langs->trans('Currency').'</td><td>'.$langs->trans('BankImportMCCutoff').'</td><td>'.$langs->trans('BankImportMCLastSource').'</td><td>'.$langs->trans('BankImportMCLastImport').'</td></tr>';
$n = 0;
foreach ($accounts as $a) {
	if ($a['closed']) {
		continue;
	}
	$n++;
	$cfg = $processor->getAccountConfig($a['id']);
	$acc = new Account($db);
	$acc->fetch($a['id']);
	print '<tr class="oddeven">';
	print '<td>'.$acc->getNomUrl(1).'</td>';
	print '<td>'.($a['iban'] !== '' ? dol_escape_htmltag($a['iban']) : '<span class="warning">'.$langs->trans('BankImportMCNoIban').'</span>').'</td>';
	print '<td>'.dol_escape_htmltag($a['currency']).'</td>';
	print '<td><input type="date" name="cutoff['.((int) $a['id']).']" value="'.dol_escape_htmltag($cfg['import_from_date']).'"></td>';
	print '<td>'.dol_escape_htmltag($cfg['last_source']).'</td>';
	print '<td>'.($cfg['date_last_import'] ? dol_print_date($cfg['date_last_import'], 'dayhour') : '').'</td>';
	print '</tr>';
}
if (!$n) {
	print '<tr><td colspan="6" class="opacitymedium">'.$langs->trans('BankImportMCNoAccounts').'</td></tr>';
}
print '</table>';
print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
print '</form>';

// Saved assignments
print '<br>';
print load_fiche_titre($langs->trans('BankImportMCMapTitle'), '', '');
print '<p class="opacitymedium">'.$langs->trans('BankImportMCMapHelp').'</p>';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('BankImportMCAccountInFile').'</td><td>'.$langs->trans('BankAccount').'</td><td>'.$langs->trans('DateCreation').'</td><td></td></tr>';
$sql = "SELECT rowid, identifier, fk_account, date_creation FROM ".MAIN_DB_PREFIX."bankimportmc_accountmap WHERE entity = ".((int) $conf->entity)." ORDER BY identifier";
$resql = $db->query($sql);
$n = 0;
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$n++;
		$acc = new Account($db);
		$label = ($acc->fetch($obj->fk_account) > 0) ? $acc->getNomUrl(1) : '#'.((int) $obj->fk_account);
		print '<tr class="oddeven"><td>'.dol_escape_htmltag($obj->identifier).'</td><td>'.$label.'</td><td>'.dol_print_date($db->jdate($obj->date_creation), 'dayhour').'</td>';
		print '<td class="right"><a href="'.$_SERVER['PHP_SELF'].'?action=deletemap&mapid='.((int) $obj->rowid).'&token='.newToken().'">'.img_delete().'</a></td></tr>';
	}
}
if (!$n) {
	print '<tr><td colspan="4" class="opacitymedium">'.$langs->trans('BankImportMCNoMap').'</td></tr>';
}
print '</table>';

print dol_get_fiche_end();

llxFooter();
$db->close();
