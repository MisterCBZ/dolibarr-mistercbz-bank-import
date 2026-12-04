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
 * \defgroup bankimportmc Module BankImport-MC
 * \brief    Import of bank transactions from camt.052 / camt.053 files.
 *
 * \file     core/modules/modBankImportMC.class.php
 * \ingroup  bankimportmc
 * \brief    Description and activation file for module BankImport-MC
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';
require_once __DIR__.'/../../class/bankimportmclogic.class.php';

/**
 * Description and activation class for module BankImport-MC
 */
class modBankImportMC extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;

		// Module id reserved in the Dolibarr wiki "List of modules id"
		$this->numero = 230813;
		$this->rights_class = 'bankimportmc';

		// Category in module list: "Financial modules"
		$this->family = 'financial';
		$this->module_position = '90';

		$this->name = preg_replace('/^mod/i', '', get_class($this));
		// Description / name are translated with keys Module230813Name / Module230813Desc
		$this->description = 'BankImport-MC (BETA): Import von Kontoumsätzen aus camt.052/camt.053-Dateien mit Dublettenprüfung';
		$this->descriptionlong = 'BankImport-MC (BETA)';

		$this->editor_name = 'Christoph Sareng (MisterCBZ)';
		$this->editor_url = 'https://github.com/MisterCBZ/dolibarr-mistercbz-bank-import';

		$this->version = '1.0.2';
		// Url to check for new versions (optional)
		$this->url_last_version = '';

		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'bank';

		$this->module_parts = array();

		// Data directories created on activation
		$this->dirs = array('/bankimportmc/temp');

		$this->config_page_url = array('setup.php@bankimportmc');

		$this->hidden = false;
		$this->depends = array('modBanque');
		$this->requiredby = array();
		$this->conflictwith = array();

		$this->langfiles = array('bankimportmc@bankimportmc');

		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(18, 0);

		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		// Constants: array(name, type, value, description, visible, entity, deleteonunactive)
		$this->const = array(
			array('BANKIMPORTMC_BATCH_MODE', 'chaine', 'single', 'Sammelbuchungen: single oder split', 0, 'current', 0),
			array('BANKIMPORTMC_GVC_MAP', 'chaine', BankImportMCLogic::DEFAULT_GVC_MAP, 'Zuordnung GVC zu Zahlungsart', 0, 'current', 0),
			array('BANKIMPORTMC_DEFAULT_TYPE_CREDIT', 'chaine', 'VIR', 'Standard-Zahlungsart Gutschrift', 0, 'current', 0),
			array('BANKIMPORTMC_DEFAULT_TYPE_DEBIT', 'chaine', 'VIR', 'Standard-Zahlungsart Belastung', 0, 'current', 0),
			array('BANKIMPORTMC_PURPOSE_KEY_LEN', 'chaine', '0', 'Zeichen des Verwendungszwecks im Dublettenschlüssel (0=alle, -1=keine)', 0, 'current', 0),
			array('BANKIMPORTMC_SIMILAR_DIFF_IBAN_NEW', 'chaine', '1', 'Ähnliche Buchungen mit verschiedener IBAN als neu behandeln', 0, 'current', 0),
			array('BANKIMPORTMC_SIMILAR_DIFF_NAME_NEW', 'chaine', '0', 'Ähnliche Buchungen mit eindeutig anderem Namen als neu behandeln', 0, 'current', 0),
			array('BANKIMPORTMC_SIMILAR_DATE_TOL', 'chaine', '0', 'Datumstoleranz der Ähnlichkeitsprüfung in Tagen (0-2)', 0, 'current', 0),
			array('BANKIMPORTMC_SET_NUM_RELEVE', 'chaine', '0', 'Auszugsnummer aus Datei übernehmen', 0, 'current', 0),
			array('BANKIMPORTMC_MAX_FILESIZE_MB', 'chaine', '20', 'Maximale Dateigröße in MB', 0, 'current', 0),
		);

		if (!isset($conf->bankimportmc) || !isset($conf->bankimportmc->enabled)) {
			$conf->bankimportmc = new stdClass();
			$conf->bankimportmc->enabled = 0;
		}

		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		// Permissions
		$this->rights = array();
		$r = 0;
		$this->rights[$r][0] = $this->numero * 100 + 1;
		$this->rights[$r][1] = 'Importverlauf und Hilfe ansehen';
		$this->rights[$r][4] = 'read';
		$this->rights[$r][5] = '';
		$r++;
		$this->rights[$r][0] = $this->numero * 100 + 2;
		$this->rights[$r][1] = 'Kontoumsätze importieren';
		$this->rights[$r][4] = 'import';
		$this->rights[$r][5] = '';
		$r++;

		// Menus: left menu below the main menu "Banks | Cash"
		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=bank',
			'type' => 'left',
			'titre' => 'BankImportMCMenu',
			'prefix' => img_picto('', 'bank', 'class="paddingright pictofixedwidth valignmiddle"'),
			'mainmenu' => 'bank',
			'leftmenu' => 'bankimportmc',
			'url' => '/bankimportmc/import.php?mainmenu=bank&leftmenu=bankimportmc',
			'langs' => 'bankimportmc@bankimportmc',
			'position' => 1100,
			'enabled' => 'isModEnabled("bankimportmc")',
			'perms' => '$user->hasRight("bankimportmc", "read") || $user->hasRight("bankimportmc", "import")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=bank,fk_leftmenu=bankimportmc',
			'type' => 'left',
			'titre' => 'BankImportMCMenuImport',
			'mainmenu' => 'bank',
			'leftmenu' => 'bankimportmc_import',
			'url' => '/bankimportmc/import.php?mainmenu=bank&leftmenu=bankimportmc',
			'langs' => 'bankimportmc@bankimportmc',
			'position' => 1101,
			'enabled' => 'isModEnabled("bankimportmc")',
			'perms' => '$user->hasRight("bankimportmc", "import")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=bank,fk_leftmenu=bankimportmc',
			'type' => 'left',
			'titre' => 'BankImportMCMenuHistory',
			'mainmenu' => 'bank',
			'leftmenu' => 'bankimportmc_history',
			'url' => '/bankimportmc/history.php?mainmenu=bank&leftmenu=bankimportmc',
			'langs' => 'bankimportmc@bankimportmc',
			'position' => 1102,
			'enabled' => 'isModEnabled("bankimportmc")',
			'perms' => '$user->hasRight("bankimportmc", "read")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=bank,fk_leftmenu=bankimportmc',
			'type' => 'left',
			'titre' => 'BankImportMCMenuHelp',
			'mainmenu' => 'bank',
			'leftmenu' => 'bankimportmc_help',
			'url' => '/bankimportmc/help.php?mainmenu=bank&leftmenu=bankimportmc',
			'langs' => 'bankimportmc@bankimportmc',
			'position' => 1103,
			'enabled' => 'isModEnabled("bankimportmc")',
			'perms' => '$user->hasRight("bankimportmc", "read") || $user->hasRight("bankimportmc", "import")',
			'target' => '',
			'user' => 0,
		);
	}

	/**
	 * Function called when module is enabled.
	 *
	 * @param  string $options Options when enabling module ('', 'noboxes')
	 * @return int             1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

		$result = $this->_load_tables('/bankimportmc/sql/');
		if ($result < 0) {
			return -1;
		}

		$this->remove($options);

		// Upgrade from 1.0.1: new counter column (error "column already exists" is ignored)
		$sql = array(
			array('sql' => "ALTER TABLE ".MAIN_DB_PREFIX."bankimportmc_file ADD COLUMN nb_probable integer DEFAULT 0 NOT NULL", 'ignoreerror' => 1),
		);

		// Upgrade from 1.0.1: derive the new similarity mode from the former checkbox (only once)
		if (getDolGlobalString('BANKIMPORTMC_SIMILAR_MODE', '') === '') {
			$mode = (getDolGlobalString('BANKIMPORTMC_CHECK_SIMILAR', '1') === '1') ? 'graded' : 'off';
			dolibarr_set_const($this->db, 'BANKIMPORTMC_SIMILAR_MODE', $mode, 'chaine', 0, 'Ähnlichkeitsprüfung: off, graded, strict', $conf->entity);
		}

		return $this->_init($sql, $options);
	}

	/**
	 * Function called when module is disabled. Data tables are kept.
	 *
	 * @param  string $options Options when disabling module
	 * @return int             1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}

