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
 * \file    history.php
 * \ingroup bankimportmc
 * \brief   List of imported files and their lines
 */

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

require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
dol_include_once('/bankimportmc/lib/bankimportmc.lib.php');

$langs->loadLangs(array('banks', 'bankimportmc@bankimportmc'));

if (!isModEnabled('bankimportmc') || !$user->hasRight('bankimportmc', 'read')) {
	accessforbidden();
}

$id = GETPOST('id', 'int');
$limit = 200;

$title = $langs->trans('BankImportMCHistoryTitle');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-bankimportmc page-history');
print load_fiche_titre($title, bankimportmcHelpLink(), 'bank');
bankimportmcPrintBetaNotice();

$accountCache = array();
$getAccountLink = function ($fk) use ($db, &$accountCache) {
	if (!isset($accountCache[$fk])) {
		$a = new Account($db);
		$accountCache[$fk] = ($a->fetch($fk) > 0) ? $a->getNomUrl(1) : '#'.((int) $fk);
	}
	return $accountCache[$fk];
};

if ($id > 0) {
	$sql = "SELECT f.rowid, f.filename, f.format, f.source_label, f.date_import, f.fk_user, f.nb_total, f.nb_new, f.nb_duplicate, f.nb_pending, f.nb_cutoff, f.nb_uncertain, f.nb_probable, f.nb_uncertain_imported, f.note";
	$sql .= " FROM ".MAIN_DB_PREFIX."bankimportmc_file as f WHERE f.rowid = ".((int) $id)." AND f.entity = ".((int) $conf->entity);
	$resql = $db->query($sql);
	$file = $resql ? $db->fetch_object($resql) : null;
	if (!$file) {
		print '<div class="error">'.$langs->trans('ErrorRecordNotFound').'</div>';
	} else {
		print '<table class="border centpercent tableforfield">';
		print '<tr><td class="titlefield">'.$langs->trans('BankImportMCFile').'</td><td>'.dol_escape_htmltag($file->filename).'</td></tr>';
		print '<tr><td>'.$langs->trans('BankImportMCFormat').'</td><td>'.dol_escape_htmltag($file->format).'</td></tr>';
		print '<tr><td>'.$langs->trans('BankImportMCSourceLabel').'</td><td>'.dol_escape_htmltag($file->source_label).'</td></tr>';
		print '<tr><td>'.$langs->trans('Date').'</td><td>'.dol_print_date($db->jdate($file->date_import), 'dayhour').'</td></tr>';
		print '<tr><td>'.$langs->trans('BankImportMCResult').'</td><td>'.dol_escape_htmltag(sprintf($langs->transnoentitiesnoconv('BankImportMCCountsImported'), (int) $file->nb_total, (int) $file->nb_new + (int) $file->nb_uncertain_imported, (int) $file->nb_duplicate, (int) $file->nb_pending, (int) $file->nb_cutoff, (int) $file->nb_uncertain, (int) $file->nb_probable)).'</td></tr>';
		if ($file->note) {
			print '<tr><td>'.$langs->trans('Note').'</td><td>'.dol_nl2br(dol_escape_htmltag($file->note)).'</td></tr>';
		}
		print '</table><br>';

		$sql = "SELECT l.rowid, l.fk_account, l.fk_bank, l.booking_date, l.value_date, l.amount, l.currency, l.cp_name, l.cp_iban, l.purpose, l.gvc, b.rowid as bankexists";
		$sql .= " FROM ".MAIN_DB_PREFIX."bankimportmc_line as l LEFT JOIN ".MAIN_DB_PREFIX."bank as b ON b.rowid = l.fk_bank";
		$sql .= " WHERE l.fk_file = ".((int) $id)." ORDER BY l.booking_date, l.rowid";
		$resql = $db->query($sql);
		print '<div class="div-table-responsive"><table class="noborder centpercent">';
		print '<tr class="liste_titre"><td>'.$langs->trans('BankAccount').'</td><td>'.$langs->trans('DateOperationShort').'</td><td>'.$langs->trans('DateValueShort').'</td>';
		print '<td class="right">'.$langs->trans('Amount').'</td><td>'.$langs->trans('BankImportMCCounterparty').'</td><td>'.$langs->trans('BankImportMCPurpose').'</td><td>'.$langs->trans('BankImportMCBankLine').'</td></tr>';
		$n = 0;
		if ($resql) {
			while ($obj = $db->fetch_object($resql)) {
				$n++;
				print '<tr class="oddeven">';
				print '<td class="nowraponall">'.$getAccountLink((int) $obj->fk_account).'</td>';
				print '<td class="nowraponall">'.bankimportmcFormatDate($obj->booking_date).'</td>';
				print '<td class="nowraponall">'.bankimportmcFormatDate($obj->value_date).'</td>';
				print '<td class="right nowraponall amount">'.price($obj->amount, 0, $langs, 1, -1, 2, $obj->currency).'</td>';
				print '<td class="tdoverflowmax200">'.dol_escape_htmltag($obj->cp_name).'</td>';
				print '<td class="tdoverflowmax400" title="'.dol_escape_htmltag($obj->purpose).'">'.dol_escape_htmltag(dol_trunc($obj->purpose, 120)).'</td>';
				print '<td class="nowraponall">';
				if ($obj->bankexists) {
					print '<a href="'.DOL_URL_ROOT.'/compta/bank/line.php?rowid='.((int) $obj->fk_bank).'">'.img_picto('', 'bank', 'class="pictofixedwidth"').((int) $obj->fk_bank).'</a>';
				} else {
					print '<span class="opacitymedium">'.$langs->trans('BankImportMCBankLineDeleted').'</span>';
				}
				print '</td></tr>';
			}
		}
		if (!$n) {
			print '<tr><td colspan="7" class="opacitymedium">'.$langs->trans('BankImportMCNoLinesImported').'</td></tr>';
		}
		print '</table></div>';
	}
	print '<br><a class="button" href="'.$_SERVER['PHP_SELF'].'">'.$langs->trans('BankImportMCBackToHistory').'</a>';
} else {
	$sql = "SELECT f.rowid, f.filename, f.format, f.source_label, f.date_import, f.fk_user, f.nb_total, f.nb_new, f.nb_duplicate, f.nb_pending, f.nb_cutoff, f.nb_uncertain, f.nb_probable, f.nb_uncertain_imported,";
	$sql .= " u.login";
	$sql .= " FROM ".MAIN_DB_PREFIX."bankimportmc_file as f LEFT JOIN ".MAIN_DB_PREFIX."user as u ON u.rowid = f.fk_user";
	$sql .= " WHERE f.entity = ".((int) $conf->entity);
	$sql .= " ORDER BY f.date_import DESC, f.rowid DESC";
	$sql .= $db->plimit($limit);
	$resql = $db->query($sql);

	if ($user->hasRight('bankimportmc', 'import')) {
		print '<div class="right"><a class="button" href="'.dol_buildpath('/bankimportmc/import.php', 1).'">'.$langs->trans('BankImportMCNewImport').'</a></div>';
	}
	print '<div class="div-table-responsive"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('Date').'</td><td>'.$langs->trans('BankImportMCFile').'</td><td>'.$langs->trans('BankImportMCFormat').'</td><td>'.$langs->trans('BankImportMCSourceLabel').'</td><td>'.$langs->trans('User').'</td>';
	print '<td class="right">'.$langs->trans('BankImportMCColTotal').'</td><td class="right">'.$langs->trans('BankImportMCColImported').'</td><td class="right">'.$langs->trans('BankImportMCColDuplicate').'</td>';
	print '<td class="right">'.$langs->trans('BankImportMCColPending').'</td><td class="right">'.$langs->trans('BankImportMCColCutoff').'</td><td class="right">'.$langs->trans('BankImportMCColUncertain').'</td><td class="right">'.$langs->trans('BankImportMCColProbable').'</td></tr>';
	$n = 0;
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$n++;
			print '<tr class="oddeven">';
			print '<td class="nowraponall"><a href="'.$_SERVER['PHP_SELF'].'?id='.((int) $obj->rowid).'">'.dol_print_date($db->jdate($obj->date_import), 'dayhour').'</a></td>';
			print '<td class="tdoverflowmax300">'.dol_escape_htmltag($obj->filename).'</td>';
			print '<td>'.dol_escape_htmltag($obj->format).'</td>';
			print '<td>'.dol_escape_htmltag($obj->source_label).'</td>';
			print '<td>'.dol_escape_htmltag($obj->login).'</td>';
			print '<td class="right">'.((int) $obj->nb_total).'</td>';
			print '<td class="right">'.((int) $obj->nb_new + (int) $obj->nb_uncertain_imported).'</td>';
			print '<td class="right">'.((int) $obj->nb_duplicate).'</td>';
			print '<td class="right">'.((int) $obj->nb_pending).'</td>';
			print '<td class="right">'.((int) $obj->nb_cutoff).'</td>';
			print '<td class="right">'.((int) $obj->nb_uncertain).'</td>';
			print '<td class="right">'.((int) $obj->nb_probable).'</td>';
			print '</tr>';
		}
	}
	if (!$n) {
		print '<tr><td colspan="12" class="opacitymedium">'.$langs->trans('BankImportMCNoImportYet').'</td></tr>';
	}
	print '</table></div>';
}

llxFooter();
$db->close();
