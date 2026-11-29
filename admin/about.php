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
 * \file    admin/about.php
 * \ingroup bankimportmc
 * \brief   About page (README and change log)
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

$langs->loadLangs(array('admin', 'bankimportmc@bankimportmc'));

if (!$user->admin) {
	accessforbidden();
}

llxHeader('', $langs->trans('BankImportMCSetup'), '', '', 0, 0, '', '', '', 'mod-bankimportmc page-admin-about');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('BankImportMCSetup'), $linkback, 'title_setup');

$head = bankimportmcAdminPrepareHead();
print dol_get_fiche_head($head, 'about', $langs->trans('Module230813Name'), -1, 'bank');

bankimportmcPrintBetaNotice();

print '<table class="border centpercent tableforfield">';
print '<tr><td class="titlefield">'.$langs->trans('Module').'</td><td>BankImport-MC</td></tr>';
print '<tr><td>'.$langs->trans('Version').'</td><td>1.0.2 (Beta)</td></tr>';
print '<tr><td>'.$langs->trans('BankImportMCModuleId').'</td><td>230813</td></tr>';
print '<tr><td>'.$langs->trans('License').'</td><td>GNU General Public License v3.0 (GPL-3.0-or-later)</td></tr>';
print '<tr><td>'.$langs->trans('Author').'</td><td>Christoph Sareng (MisterCBZ)</td></tr>';
print '<tr><td>GitHub</td><td><a href="https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import" target="_blank" rel="noopener">github.com/MisterCBZ/dolibarr-mistercbz-bank-import</a></td></tr>';
print '</table><br>';

$path = dol_buildpath('/bankimportmc/ChangeLog.md', 0);
if (is_readable($path)) {
	$content = (string) file_get_contents($path);
	if (is_readable(DOL_DOCUMENT_ROOT.'/core/lib/parsemd.lib.php')) {
		require_once DOL_DOCUMENT_ROOT.'/core/lib/parsemd.lib.php';
		print dolMd2Html($content, 'parsedown');
	} else {
		print '<pre>'.dol_escape_htmltag($content).'</pre>';
	}
}

print dol_get_fiche_end();

llxFooter();
$db->close();
