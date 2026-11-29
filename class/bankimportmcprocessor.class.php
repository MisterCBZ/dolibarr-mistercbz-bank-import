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
 * \file    class/bankimportmcprocessor.class.php
 * \ingroup bankimportmc
 * \brief   Database related processing: account detection, classification, import.
 */

require_once __DIR__.'/bankimportmclogic.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';

/**
 * Processor
 */
class BankImportMCProcessor
{
	/** @var DoliDB */
	public $db;

	/** @var string Last error */
	public $error = '';

	/** @var array|null Cache of bank accounts */
	protected $accounts = null;

	/** @var array Cache of valid payment type codes */
	protected $validTypes = array();

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Settings from constants
	 *
	 * @return array
	 */
	public function getSettings()
	{
		$map = BankImportMCLogic::parseGvcMap(getDolGlobalString('BANKIMPORTMC_GVC_MAP', BankImportMCLogic::DEFAULT_GVC_MAP));
		$batch = getDolGlobalString('BANKIMPORTMC_BATCH_MODE', 'single');
		return array(
			'batch_mode' => ($batch === 'split' ? 'split' : 'single'),
			'gvc_map' => $map['map'],
			'type_credit' => getDolGlobalString('BANKIMPORTMC_DEFAULT_TYPE_CREDIT', 'VIR'),
			'type_debit' => getDolGlobalString('BANKIMPORTMC_DEFAULT_TYPE_DEBIT', 'VIR'),
			'purpose_len' => (int) getDolGlobalString('BANKIMPORTMC_PURPOSE_KEY_LEN', '0'),
			'similar_mode' => $this->getSimilarMode(),
			'similar_diff_iban_new' => (getDolGlobalString('BANKIMPORTMC_SIMILAR_DIFF_IBAN_NEW', '1') === '1'),
			'similar_diff_name_new' => (getDolGlobalString('BANKIMPORTMC_SIMILAR_DIFF_NAME_NEW', '0') === '1'),
			'similar_date_tol' => max(0, min(2, (int) getDolGlobalString('BANKIMPORTMC_SIMILAR_DATE_TOL', '0'))),
			'set_num_releve' => (getDolGlobalString('BANKIMPORTMC_SET_NUM_RELEVE', '0') === '1'),
			'max_mb' => max(1, (int) getDolGlobalString('BANKIMPORTMC_MAX_FILESIZE_MB', '20')),
		);
	}

	/**
	 * Mode of the similarity check. Falls back to the 1.0.1 checkbox BANKIMPORTMC_CHECK_SIMILAR.
	 *
	 * @return string 'off' | 'graded' | 'strict'
	 */
	public function getSimilarMode()
	{
		$mode = getDolGlobalString('BANKIMPORTMC_SIMILAR_MODE', '');
		if (in_array($mode, array('off', 'graded', 'strict'))) {
			return $mode;
		}
		return (getDolGlobalString('BANKIMPORTMC_CHECK_SIMILAR', '1') === '1') ? 'graded' : 'off';
	}

	/**
	 * Load open bank accounts of current entity
	 *
	 * @return array id => array(id, ref, label, iban, currency, type)
	 */
	public function getAccounts()
	{
		if ($this->accounts !== null) {
			return $this->accounts;
		}
		$this->accounts = array();
		$sql = "SELECT rowid, ref, label, iban_prefix, currency_code, courant, clos";
		$sql .= " FROM ".MAIN_DB_PREFIX."bank_account";
		$sql .= " WHERE entity IN (".getEntity('bank_account').")";
		$sql .= " ORDER BY label";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$this->accounts[(int) $obj->rowid] = array(
					'id' => (int) $obj->rowid,
					'ref' => $obj->ref,
					'label' => $obj->label,
					'iban' => BankImportMCLogic::normalizeIban($obj->iban_prefix),
					'currency' => strtoupper((string) $obj->currency_code),
					'type' => (int) $obj->courant,
					'closed' => (int) $obj->clos,
				);
			}
			$this->db->free($resql);
		}
		return $this->accounts;
	}

	/**
	 * Saved identifier mappings
	 *
	 * @return array identifier => fk_account
	 */
	public function getAccountMaps()
	{
		global $conf;
		$maps = array();
		$sql = "SELECT identifier, fk_account FROM ".MAIN_DB_PREFIX."bankimportmc_accountmap";
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$maps[$obj->identifier] = (int) $obj->fk_account;
			}
		}
		return $maps;
	}

	/**
	 * Save (or replace) the mapping of an identifier
	 *
	 * @param  string $identifier Identifier from file
	 * @param  int    $fk_account Account
	 * @param  User   $user       User
	 * @return int                <0 if KO
	 */
	public function saveAccountMap($identifier, $fk_account, $user)
	{
		global $conf;
		$identifier = BankImportMCLogic::normalizeIban($identifier);
		if ($identifier === '' || $fk_account <= 0) {
			return 0;
		}
		$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."bankimportmc_accountmap WHERE entity = ".((int) $conf->entity)." AND identifier = '".$this->db->escape($identifier)."'");
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."bankimportmc_accountmap (entity, identifier, fk_account, date_creation, fk_user)";
		$sql .= " VALUES (".((int) $conf->entity).", '".$this->db->escape($identifier)."', ".((int) $fk_account).", '".$this->db->idate(dol_now())."', ".((int) $user->id).")";
		return $this->db->query($sql) ? 1 : -1;
	}

	/**
	 * Delete a mapping
	 *
	 * @param  int $id Row id
	 * @return int
	 */
	public function deleteAccountMap($id)
	{
		global $conf;
		return $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."bankimportmc_accountmap WHERE rowid = ".((int) $id)." AND entity = ".((int) $conf->entity)) ? 1 : -1;
	}

	/**
	 * Detect account of a statement
	 *
	 * @param  array $stmt Statement
	 * @return array       array('fk_account' => int, 'method' => 'iban'|'map'|'ambiguous'|'none')
	 */
	public function detectAccount($stmt)
	{
		$identifier = BankImportMCLogic::normalizeIban($stmt['identifier']);
		if ($identifier === '') {
			return array('fk_account' => 0, 'method' => 'none');
		}
		$maps = $this->getAccountMaps();
		$accounts = $this->getAccounts();

		$found = array();
		if ($stmt['iban'] !== '') {
			foreach ($accounts as $a) {
				if (!$a['closed'] && $a['iban'] !== '' && $a['iban'] === $identifier) {
					$found[] = $a['id'];
				}
			}
		}
		if (count($found) == 1) {
			return array('fk_account' => $found[0], 'method' => 'iban');
		}
		if (isset($maps[$identifier]) && isset($accounts[$maps[$identifier]]) && !$accounts[$maps[$identifier]]['closed']) {
			return array('fk_account' => $maps[$identifier], 'method' => 'map');
		}
		if (count($found) > 1) {
			return array('fk_account' => 0, 'method' => 'ambiguous');
		}
		return array('fk_account' => 0, 'method' => 'none');
	}

	/**
	 * Per account configuration
	 *
	 * @param  int   $fk_account Account
	 * @return array             array('import_from_date' => 'Y-m-d'|'', 'last_source' => '', 'date_last_import' => int|'')
	 */
	public function getAccountConfig($fk_account)
	{
		global $conf;
		$cfg = array('import_from_date' => '', 'last_source' => '', 'date_last_import' => '');
		$sql = "SELECT import_from_date, last_source, date_last_import FROM ".MAIN_DB_PREFIX."bankimportmc_accountcfg";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_account = ".((int) $fk_account);
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			$cfg['import_from_date'] = $obj->import_from_date ? substr($obj->import_from_date, 0, 10) : '';
			$cfg['last_source'] = (string) $obj->last_source;
			$cfg['date_last_import'] = $obj->date_last_import ? $this->db->jdate($obj->date_last_import) : '';
		}
		return $cfg;
	}

	/**
	 * Save per account configuration
	 *
	 * @param  int         $fk_account Account
	 * @param  string|null $fromDate   'Y-m-d', '' to clear, null to keep
	 * @param  string|null $source     Last source, null to keep
	 * @param  bool        $touch      Set date_last_import to now
	 * @return int
	 */
	public function setAccountConfig($fk_account, $fromDate = null, $source = null, $touch = false)
	{
		global $conf;
		$cur = $this->getAccountConfig($fk_account);
		$exists = false;
		$resql = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."bankimportmc_accountcfg WHERE entity = ".((int) $conf->entity)." AND fk_account = ".((int) $fk_account));
		if ($resql && $this->db->num_rows($resql)) {
			$exists = true;
		}
		$from = ($fromDate === null) ? $cur['import_from_date'] : $fromDate;
		$src = ($source === null) ? $cur['last_source'] : $source;
		$fromSql = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? "'".$this->db->escape($from)."'" : "NULL");
		$srcSql = "'".$this->db->escape(dol_substr($src, 0, 128))."'";
		$dateSql = $touch ? "'".$this->db->idate(dol_now())."'" : ($cur['date_last_import'] ? "'".$this->db->idate($cur['date_last_import'])."'" : "NULL");

		if ($exists) {
			$sql = "UPDATE ".MAIN_DB_PREFIX."bankimportmc_accountcfg SET import_from_date = ".$fromSql.", last_source = ".$srcSql.", date_last_import = ".$dateSql;
			$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_account = ".((int) $fk_account);
		} else {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."bankimportmc_accountcfg (entity, fk_account, import_from_date, last_source, date_last_import)";
			$sql .= " VALUES (".((int) $conf->entity).", ".((int) $fk_account).", ".$fromSql.", ".$srcSql.", ".$dateSql.")";
		}
		return $this->db->query($sql) ? 1 : -1;
	}

	/**
	 * Build and classify the lines of a statement for an account
	 *
	 * @param  array  $stmt        Statement
	 * @param  int    $fk_account  Account (0 = not chosen yet)
	 * @param  array  $extraCounts key => count of lines planned for import by previous statements of the same upload
	 * @return array               array('lines' => array, 'counts' => array, 'balance' => array, 'first_date' => '', 'last_date' => '')
	 */
	public function prepareStatement($stmt, $fk_account, $extraCounts = array())
	{
		$s = $this->getSettings();
		$lines = BankImportMCLogic::flattenStatement($stmt, $s['batch_mode']);

		$cutoff = '';
		if ($fk_account > 0) {
			$cfg = $this->getAccountConfig($fk_account);
			$cutoff = $cfg['import_from_date'];
		}

		$first = '';
		$last = '';
		$keys = array();
		foreach ($lines as $i => $l) {
			if ($l['booking_date'] !== '') {
				if ($first === '' || $l['booking_date'] < $first) {
					$first = $l['booking_date'];
				}
				if ($last === '' || $l['booking_date'] > $last) {
					$last = $l['booking_date'];
				}
			}
			if ($l['status'] !== 'BOOK') {
				$lines[$i]['class'] = BankImportMCLogic::ST_PENDING;
				continue;
			}
			if ($cutoff !== '' && $l['booking_date'] !== '' && $l['booking_date'] < $cutoff) {
				$lines[$i]['class'] = BankImportMCLogic::ST_CUTOFF;
				continue;
			}
			$lines[$i]['key'] = BankImportMCLogic::computeKey($fk_account, $l, $s['purpose_len']);
			$keys[$lines[$i]['key']] = true;
		}

		if ($fk_account > 0) {
			$existing = $this->getExistingCounts($fk_account, array_keys($keys));
			foreach ($extraCounts as $k => $n) {
				$existing[$k] = (isset($existing[$k]) ? $existing[$k] : 0) + $n;
			}
			BankImportMCLogic::classifyByCounts($lines, $existing);

			// Additional safety checks on new lines
			$refs = array();
			foreach ($lines as $l) {
				if ($l['class'] === BankImportMCLogic::ST_NEW && $l['acct_svcr_ref'] !== '') {
					$refs[] = $l['acct_svcr_ref'];
				}
			}
			$knownRefs = $this->getExistingRefs($fk_account, $refs);
			foreach ($lines as $i => $l) {
				if ($l['class'] !== BankImportMCLogic::ST_NEW) {
					continue;
				}
				if ($l['acct_svcr_ref'] !== '' && isset($knownRefs[$l['acct_svcr_ref']])) {
					$lines[$i]['class'] = BankImportMCLogic::ST_UNCERTAIN;
					$lines[$i]['class_reason'] = 'BankImportMCReasonSameRef';
				} elseif ($s['similar_mode'] !== 'off') {
					$results = array();
					foreach ($this->findSimilar($fk_account, $l, array_keys($keys), $s['similar_date_tol']) as $cand) {
						$r = BankImportMCLogic::evaluateSimilar($l, $cand);
						$r['fk_bank'] = $cand['fk_bank'];
						$results[] = $r;
					}
					$dec = BankImportMCLogic::decideSimilar($results, $s['similar_mode'], $s['similar_diff_iban_new'], $s['similar_diff_name_new']);
					$lines[$i]['class'] = $dec['class'];
					$lines[$i]['class_reason'] = $dec['reason'];
					$lines[$i]['selectable'] = $dec['selectable'];
					$lines[$i]['similar_bank'] = $dec['similar_bank'];
				}
			}
		}

		$counts = array('total' => count($lines), 'new' => 0, 'duplicate' => 0, 'pending' => 0, 'cutoff' => 0, 'uncertain' => 0, 'probable' => 0);
		foreach ($lines as $l) {
			if (isset($counts[$l['class']])) {
				$counts[$l['class']]++;
			}
		}

		return array(
			'lines' => $lines,
			'counts' => $counts,
			'balance' => BankImportMCLogic::balanceCheck($stmt, $lines),
			'first_date' => $first,
			'last_date' => $last,
		);
	}

	/**
	 * Count already imported lines per key (only lines whose bank line still exists)
	 *
	 * @param  int   $fk_account Account
	 * @param  array $keys       Keys
	 * @return array             key => count
	 */
	public function getExistingCounts($fk_account, $keys)
	{
		$res = array();
		foreach (array_chunk($keys, 300) as $chunk) {
			$in = array();
			foreach ($chunk as $k) {
				$in[] = "'".$this->db->escape($k)."'";
			}
			$sql = "SELECT l.dedup_key, COUNT(l.rowid) as nb FROM ".MAIN_DB_PREFIX."bankimportmc_line as l";
			$sql .= " INNER JOIN ".MAIN_DB_PREFIX."bank as b ON b.rowid = l.fk_bank";
			$sql .= " WHERE l.fk_account = ".((int) $fk_account)." AND l.dedup_key IN (".implode(',', $in).")";
			$sql .= " GROUP BY l.dedup_key";
			$resql = $this->db->query($sql);
			if ($resql) {
				while ($obj = $this->db->fetch_object($resql)) {
					$res[$obj->dedup_key] = (int) $obj->nb;
				}
			}
		}
		return $res;
	}

	/**
	 * Bank references already imported for the account
	 *
	 * @param  int   $fk_account Account
	 * @param  array $refs       References
	 * @return array             ref => true
	 */
	public function getExistingRefs($fk_account, $refs)
	{
		$res = array();
		foreach (array_chunk(array_unique($refs), 300) as $chunk) {
			$in = array();
			foreach ($chunk as $r) {
				$in[] = "'".$this->db->escape($r)."'";
			}
			$sql = "SELECT DISTINCT l.acct_svcr_ref FROM ".MAIN_DB_PREFIX."bankimportmc_line as l";
			$sql .= " INNER JOIN ".MAIN_DB_PREFIX."bank as b ON b.rowid = l.fk_bank";
			$sql .= " WHERE l.fk_account = ".((int) $fk_account)." AND l.acct_svcr_ref IN (".implode(',', $in).")";
			$resql = $this->db->query($sql);
			if ($resql) {
				while ($obj = $this->db->fetch_object($resql)) {
					$res[$obj->acct_svcr_ref] = true;
				}
			}
		}
		return $res;
	}

	/**
	 * Existing bank entries with same account and amount and a booking date within the tolerance,
	 * that are not lines of this statement (catches entries entered manually, imported by another
	 * module or by another source).
	 *
	 * @param  int   $fk_account Account
	 * @param  array $line       Line
	 * @param  array $fileKeys   All keys of the statement
	 * @param  int   $tolerance  Date tolerance in days (0-2)
	 * @return array             List of array('fk_bank', 'dateo', 'emetteur', 'label', 'cp_iban')
	 */
	public function findSimilar($fk_account, $line, $fileKeys, $tolerance = 0)
	{
		$res = array();
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $line['booking_date'])) {
			return $res;
		}
		$base = strtotime($line['booking_date'].' 12:00:00');
		$from = date('Y-m-d', $base - $tolerance * 86400);
		$to = date('Y-m-d', $base + $tolerance * 86400);

		$in = array();
		foreach ($fileKeys as $k) {
			$in[] = "'".$this->db->escape($k)."'";
		}
		$sql = "SELECT b.rowid, b.dateo, b.emetteur, b.label, l.cp_iban FROM ".MAIN_DB_PREFIX."bank as b";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."bankimportmc_line as l ON l.fk_bank = b.rowid";
		$sql .= " WHERE b.fk_account = ".((int) $fk_account);
		$sql .= " AND b.dateo >= '".$this->db->escape($from)."' AND b.dateo <= '".$this->db->escape($to)."'";
		$sql .= " AND ABS(b.amount - (".((float) $line['amount']).")) < 0.005";
		if (count($in)) {
			$sql .= " AND NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."bankimportmc_line as l2 WHERE l2.fk_bank = b.rowid AND l2.dedup_key IN (".implode(',', $in)."))";
		}
		$sql .= " ORDER BY b.rowid";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$res[] = array(
					'fk_bank' => (int) $obj->rowid,
					'dateo' => substr((string) $obj->dateo, 0, 10),
					'emetteur' => (string) $obj->emetteur,
					'label' => (string) $obj->label,
					'cp_iban' => (string) $obj->cp_iban,
				);
			}
		}
		return $res;
	}

	/**
	 * Balance of the Dolibarr account before a date (sum of all lines with dateo < date)
	 *
	 * @param  int    $fk_account Account
	 * @param  string $date       Y-m-d
	 * @return float|null
	 */
	public function getBalanceBefore($fk_account, $date)
	{
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
			return null;
		}
		$sql = "SELECT SUM(amount) as total FROM ".MAIN_DB_PREFIX."bank WHERE fk_account = ".((int) $fk_account)." AND dateo < '".$this->db->escape($date)."'";
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			return round((float) $obj->total, 2);
		}
		return null;
	}

	/**
	 * Are there already imported lines for the account in a period?
	 *
	 * @param  int    $fk_account Account
	 * @param  string $from       Y-m-d
	 * @param  string $to         Y-m-d
	 * @return int                Number of lines
	 */
	public function countImportedInPeriod($fk_account, $from, $to)
	{
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
			return 0;
		}
		$sql = "SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX."bank WHERE fk_account = ".((int) $fk_account);
		$sql .= " AND dateo >= '".$this->db->escape($from)."' AND dateo <= '".$this->db->escape($to)."'";
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			return (int) $obj->nb;
		}
		return 0;
	}

	/**
	 * Find a previous import of exactly the same file
	 *
	 * @param  string     $hash sha256
	 * @return array|null       array(rowid, date_import, filename)
	 */
	public function findFileByHash($hash)
	{
		global $conf;
		$sql = "SELECT rowid, date_import, filename FROM ".MAIN_DB_PREFIX."bankimportmc_file";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND filehash = '".$this->db->escape($hash)."' ORDER BY date_import DESC";
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			return array('rowid' => (int) $obj->rowid, 'date_import' => $this->db->jdate($obj->date_import), 'filename' => $obj->filename);
		}
		return null;
	}

	/**
	 * Last source label used (to prefill the upload form)
	 *
	 * @return string
	 */
	public function getLastSourceLabel()
	{
		global $conf;
		$sql = "SELECT source_label FROM ".MAIN_DB_PREFIX."bankimportmc_file WHERE entity = ".((int) $conf->entity)." ORDER BY rowid DESC";
		$sql .= $this->db->plimit(1);
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			return (string) $obj->source_label;
		}
		return '';
	}

	/**
	 * Create the file record
	 *
	 * @param  string $filename Original name
	 * @param  string $hash     sha256
	 * @param  string $format   Format(s)
	 * @param  string $source   Source label
	 * @param  User   $user     User
	 * @return int              Id or <0
	 */
	public function createFileRecord($filename, $hash, $format, $source, $user)
	{
		global $conf;
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."bankimportmc_file (entity, filename, filehash, format, source_label, date_import, fk_user)";
		$sql .= " VALUES (".((int) $conf->entity).", '".$this->db->escape(dol_substr($filename, 0, 255))."', '".$this->db->escape($hash)."',";
		$sql .= " '".$this->db->escape(dol_substr($format, 0, 32))."', '".$this->db->escape(dol_substr($source, 0, 128))."', '".$this->db->idate(dol_now())."', ".((int) $user->id).")";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return (int) $this->db->last_insert_id(MAIN_DB_PREFIX."bankimportmc_file");
	}

	/**
	 * Store counters of a file record
	 *
	 * @param  int   $fileid File id
	 * @param  array $c      Counters
	 * @param  string $note  Note
	 * @return int
	 */
	public function updateFileRecord($fileid, $c, $note = '')
	{
		$sql = "UPDATE ".MAIN_DB_PREFIX."bankimportmc_file SET";
		$sql .= " nb_total = ".((int) $c['total']).", nb_new = ".((int) $c['new']).", nb_duplicate = ".((int) $c['duplicate']);
		$sql .= ", nb_pending = ".((int) $c['pending']).", nb_cutoff = ".((int) $c['cutoff']).", nb_uncertain = ".((int) $c['uncertain']);
		$sql .= ", nb_uncertain_imported = ".((int) $c['uncertain_imported']).", nb_error = ".((int) $c['error']);
		$sql .= ", nb_probable = ".((int) (isset($c['probable']) ? $c['probable'] : 0));
		$sql .= ", note = '".$this->db->escape($note)."'";
		$sql .= " WHERE rowid = ".((int) $fileid);
		return $this->db->query($sql) ? 1 : -1;
	}

	/**
	 * Check if a payment type code exists in dictionary c_paiement
	 *
	 * @param  string $code Code
	 * @return bool
	 */
	public function isValidPaymentType($code)
	{
		if (!isset($this->validTypes[$code])) {
			$id = dol_getIdFromCode($this->db, $code, 'c_paiement', 'code', 'id', 1);
			$this->validTypes[$code] = ($id > 0);
		}
		return $this->validTypes[$code];
	}

	/**
	 * Import one line into llx_bank and record it
	 *
	 * @param  Account $account   Account object (fetched)
	 * @param  array   $line      Line
	 * @param  int     $fileid    File record
	 * @param  string  $numReleve Statement number or ''
	 * @param  User    $user      User
	 * @return int                fk_bank or <0
	 */
	public function importLine($account, $line, $fileid, $numReleve, $user)
	{
		global $conf;
		$s = $this->getSettings();

		$type = BankImportMCLogic::mapPaymentType($line, $s['gvc_map'], $s['type_credit'], $s['type_debit']);
		if ((int) $account->courant == Account::TYPE_CASH) {
			$type = 'LIQ';
		}
		if (!$this->isValidPaymentType($type)) {
			$type = ($line['amount'] < 0) ? $s['type_debit'] : $s['type_credit'];
			if (!$this->isValidPaymentType($type)) {
				$type = 'VIR';
			}
		}

		$y = (int) substr($line['booking_date'], 0, 4);
		$m = (int) substr($line['booking_date'], 5, 2);
		$d = (int) substr($line['booking_date'], 8, 2);
		$dateo = dol_mktime(12, 0, 0, $m, $d, $y);
		$vy = (int) substr($line['value_date'], 0, 4);
		$vm = (int) substr($line['value_date'], 5, 2);
		$vd = (int) substr($line['value_date'], 8, 2);
		$datev = ($vy > 0) ? dol_mktime(12, 0, 0, $vm, $vd, $vy) : $dateo;
		if (!$dateo) {
			$this->error = 'Invalid date';
			return -1;
		}

		$label = BankImportMCLogic::buildLabel($line, 255);
		$emetteur = dol_substr($line['cp_name'], 0, 255);

		$fk_bank = $account->addline($dateo, $type, $label, price2num($line['amount'], 'MT'), '', 0, $user, $emetteur, '', '', $datev, $numReleve);
		if ($fk_bank <= 0) {
			$this->error = $account->error ? $account->error : 'addline failed';
			return -1;
		}

		$btc = trim($line['btc_domain'].'/'.$line['btc_family'].'/'.$line['btc_subfamily'], '/');
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."bankimportmc_line (entity, fk_file, fk_account, fk_bank, dedup_key, key_version, booking_date, value_date, amount, currency, camt_status,";
		$sql .= " acct_svcr_ref, ntry_ref, end_to_end_id, mandate_id, creditor_id, gvc, btc, cp_name, cp_iban, cp_bic, purpose, is_batch)";
		$sql .= " VALUES (".((int) $conf->entity).", ".((int) $fileid).", ".((int) $account->id).", ".((int) $fk_bank).", '".$this->db->escape($line['key'])."', ".BankImportMCLogic::KEY_VERSION.",";
		$sql .= " '".$this->db->escape($line['booking_date'])."', ".($line['value_date'] !== '' ? "'".$this->db->escape($line['value_date'])."'" : "NULL").", ".((float) $line['amount']).",";
		$sql .= " '".$this->db->escape($line['currency'])."', '".$this->db->escape($line['status'])."',";
		$sql .= " '".$this->db->escape(dol_substr($line['acct_svcr_ref'], 0, 128))."', '".$this->db->escape(dol_substr($line['ntry_ref'], 0, 128))."',";
		$sql .= " '".$this->db->escape(dol_substr($line['end_to_end_id'], 0, 128))."', '".$this->db->escape(dol_substr($line['mandate_id'], 0, 128))."',";
		$sql .= " '".$this->db->escape(dol_substr($line['creditor_id'], 0, 64))."', '".$this->db->escape($line['gvc'])."', '".$this->db->escape(dol_substr($btc, 0, 64))."',";
		$sql .= " '".$this->db->escape(dol_substr($line['cp_name'], 0, 255))."', '".$this->db->escape(dol_substr($line['cp_iban'], 0, 64))."', '".$this->db->escape(dol_substr($line['cp_bic'], 0, 16))."',";
		$sql .= " '".$this->db->escape($line['purpose'])."', ".($line['is_batch'] ? 1 : 0).")";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -2;
		}
		return (int) $fk_bank;
	}
}
