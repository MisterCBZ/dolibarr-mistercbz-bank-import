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
 * \file    lib/bankimportmc.lib.php
 * \ingroup bankimportmc
 * \brief   Common functions
 */

/**
 * Tabs of the admin pages
 *
 * @return array
 */
function bankimportmcAdminPrepareHead()
{
	global $langs, $conf;

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath('/bankimportmc/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('Settings');
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath('/bankimportmc/admin/accounts.php', 1);
	$head[$h][1] = $langs->trans('BankImportMCTabAccounts');
	$head[$h][2] = 'accounts';
	$h++;

	$head[$h][0] = dol_buildpath('/bankimportmc/help.php', 1).'?from=setup';
	$head[$h][1] = $langs->trans('BankImportMCTabHelp');
	$head[$h][2] = 'help';
	$h++;

	$head[$h][0] = dol_buildpath('/bankimportmc/admin/about.php', 1);
	$head[$h][1] = $langs->trans('About');
	$head[$h][2] = 'about';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'bankimportmc@bankimportmc');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'bankimportmc@bankimportmc', 'remove');

	return $head;
}

/**
 * Print the beta notice
 *
 * @return void
 */
function bankimportmcPrintBetaNotice()
{
	global $langs;
	print '<div class="warning">'.img_warning('', '', 'pictofixedwidth').'<strong>'.$langs->trans('BankImportMCBetaTitle').'</strong> ';
	print $langs->trans('BankImportMCBetaNotice').'</div>';
}

/**
 * Link to the help page
 *
 * @param  string $anchor Optional anchor in the manual
 * @return string         HTML
 */
function bankimportmcHelpLink($anchor = '')
{
	global $langs;
	$url = dol_buildpath('/bankimportmc/help.php', 1);
	if ($anchor !== '') {
		$url .= '#'.urlencode($anchor);
	}
	return '<a href="'.$url.'" target="_blank" rel="noopener">'.img_picto('', 'question', 'class="pictofixedwidth"').$langs->trans('BankImportMCOpenHelp').'</a>';
}

/**
 * Translate parser message "KEY|param1|param2"
 *
 * @param  string $msg Message
 * @return string
 */
function bankimportmcTransMsg($msg)
{
	global $langs;
	$parts = explode('|', $msg);
	$key = array_shift($parts);
	$p = array_pad($parts, 3, '');
	return $langs->trans($key, $p[0], $p[1], $p[2]);
}

/**
 * Temp directory for uploaded files
 *
 * @return string
 */
function bankimportmcTempDir()
{
	global $conf;
	if (!empty($conf->bankimportmc->dir_temp)) {
		return $conf->bankimportmc->dir_temp;
	}
	return DOL_DATA_ROOT.($conf->entity > 1 ? '/'.$conf->entity : '').'/bankimportmc/temp';
}

/**
 * Badge for a line class
 *
 * @param  string $class Class
 * @return string        HTML
 */
function bankimportmcClassBadge($class)
{
	global $langs;
	$map = array(
		'new' => array('BankImportMCStatusNew', 'status4'),
		'duplicate' => array('BankImportMCStatusDuplicate', 'status9'),
		'pending' => array('BankImportMCStatusPending', 'status0'),
		'cutoff' => array('BankImportMCStatusCutoff', 'status5'),
		'uncertain' => array('BankImportMCStatusUncertain', 'status1'),
		'probable' => array('BankImportMCStatusProbable', 'status8'),
		'imported' => array('BankImportMCStatusImported', 'status4'),
		'error' => array('BankImportMCStatusError', 'status8'),
	);
	if (!isset($map[$class])) {
		return dol_escape_htmltag($class);
	}
	return dolGetBadge($langs->trans($map[$class][0]), '', $map[$class][1]);
}

/**
 * Format a Y-m-d date for display (midday timestamp to avoid timezone shifts)
 *
 * @param  string $ymd Date Y-m-d
 * @return string
 */
function bankimportmcFormatDate($ymd)
{
	if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $ymd, $m)) {
		return '';
	}
	return dol_print_date(dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]), 'day');
}
