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
 * \file    help.php
 * \ingroup bankimportmc
 * \brief   User manual, reachable from the menu, the import assistant and the setup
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

dol_include_once('/bankimportmc/lib/bankimportmc.lib.php');

$langs->loadLangs(array('admin', 'bankimportmc@bankimportmc'));

if (!isModEnabled('bankimportmc')) {
	accessforbidden();
}
if (!$user->admin && !$user->hasRight('bankimportmc', 'read') && !$user->hasRight('bankimportmc', 'import')) {
	accessforbidden();
}

$from = GETPOST('from', 'aZ09');
$doc = GETPOST('doc', 'aZ09');
$files = array(
	'manual' => 'docs/HANDBUCH.md',
	'install' => 'docs/INSTALLATION.md',
);
if (!isset($files[$doc])) {
	$doc = 'manual';
}

$title = $langs->trans('BankImportMCHelpTitle');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-bankimportmc page-help');

if ($from === 'setup' && $user->admin) {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
	print load_fiche_titre($langs->trans('BankImportMCSetup'), $linkback, 'title_setup');
	$head = bankimportmcAdminPrepareHead();
	print dol_get_fiche_head($head, 'help', $langs->trans('Module230813Name'), -1, 'bank');
} else {
	print load_fiche_titre($title, '', 'bank');
}

bankimportmcPrintBetaNotice();

$base = '?'.($from === 'setup' ? 'from=setup&' : '');
print '<div class="tabsAction" style="text-align: left">';
print '<a class="butAction'.($doc === 'manual' ? ' butActionRefused' : '').'" href="'.$base.'doc=manual">'.$langs->trans('BankImportMCManual').'</a>';
print '<a class="butAction'.($doc === 'install' ? ' butActionRefused' : '').'" href="'.$base.'doc=install">'.$langs->trans('BankImportMCInstallGuide').'</a>';
if ($user->hasRight('bankimportmc', 'import')) {
	print '<a class="butAction" href="'.dol_buildpath('/bankimportmc/import.php', 1).'">'.$langs->trans('BankImportMCMenuImport').'</a>';
}
print '</div>';

$path = dol_buildpath('/bankimportmc/'.$files[$doc], 0);
$content = is_readable($path) ? (string) file_get_contents($path) : '';

print '<div class="bankimportmc-help" style="max-width: 1000px">';
if ($content === '') {
	print '<div class="error">'.$langs->trans('BankImportMCHelpMissing', dol_escape_htmltag($files[$doc])).'</div>';
} elseif (is_readable(DOL_DOCUMENT_ROOT.'/core/lib/parsemd.lib.php')) {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/parsemd.lib.php';
	print dolMd2Html($content, 'parsedown');
} else {
	print '<pre style="white-space: pre-wrap">'.dol_escape_htmltag($content).'</pre>';
}
print '</div>';

if ($from === 'setup' && $user->admin) {
	print dol_get_fiche_end();
}

llxFooter();
$db->close();
