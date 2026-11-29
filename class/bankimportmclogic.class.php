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
 * \file    class/bankimportmclogic.class.php
 * \ingroup bankimportmc
 * \brief   Pure logic (no database access): line building, duplicate keys, counting, type mapping.
 */

/**
 * Pure helper functions
 */
class BankImportMCLogic
{
	/** Version of the duplicate key algorithm. Stored with each imported line. */
	const KEY_VERSION = 1;

	/** Line classification values */
	const ST_NEW = 'new';
	const ST_DUPLICATE = 'duplicate';
	const ST_PENDING = 'pending';
	const ST_CUTOFF = 'cutoff';
	const ST_UNCERTAIN = 'uncertain';
	const ST_PROBABLE = 'probable';

	/** Results of the comparison with one similar bank entry */
	const SIM_PROBABLE = 'probable';
	const SIM_UNCERTAIN = 'uncertain';
	const SIM_DIFF_IBAN = 'diff_iban';
	const SIM_DIFF_NAME = 'diff_name';

	/** Words ignored when comparing names (legal forms, filler words), already normalized */
	const NAME_STOPWORDS = array('gmbh', 'mbh', 'ag', 'kg', 'kgaa', 'co', 'ug', 'ohg', 'gbr', 'ev', 'eg', 'se', 'inh', 'inhaber', 'und', 'haftungsbeschrankt', 'ltd', 'limited', 'inc', 'llc', 'sarl', 'sa', 'sca', 'bv', 'nv', 'the', 'der', 'die', 'das', 'fa', 'firma');

	/** Default mapping of German GVC (Geschäftsvorfallcode) to Dolibarr payment type codes */
	const DEFAULT_GVC_MAP = "082=LIQ\n083=LIQ\n105=PRE\n106=CB\n107=CB\n108=PRE\n109=PRE\n116=VIR\n117=VIR\n152=VIR\n153=VIR\n159=VIR\n166=VIR\n169=VIR\n177=VIR";

	/**
	 * Normalize a text for the duplicate key: transliterate umlauts like camt v08 does
	 * (ä->a, ö->o, ü->u, ß->s), lower case, keep only letters and digits.
	 *
	 * @param  string $s Text
	 * @return string
	 */
	public static function normalizeText($s)
	{
		$s = (string) $s;
		$map = array(
			'ä' => 'a', 'Ä' => 'a', 'ö' => 'o', 'Ö' => 'o', 'ü' => 'u', 'Ü' => 'u', 'ß' => 's',
			'é' => 'e', 'è' => 'e', 'ê' => 'e', 'É' => 'e', 'à' => 'a', 'á' => 'a', 'â' => 'a',
			'ç' => 'c', 'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'í' => 'i', 'ì' => 'i', 'ú' => 'u', 'ù' => 'u',
		);
		$s = strtr($s, $map);
		$s = strtolower($s);
		return (string) preg_replace('/[^a-z0-9]+/', '', $s);
	}

	/**
	 * Split a name into normalized words for the name comparison.
	 * Umlauts and case are normalized like normalizeText(), word boundaries are kept,
	 * legal forms / filler words and words shorter than 3 characters are removed.
	 *
	 * @param  string   $s Name or text
	 * @return string[]    Unique words
	 */
	public static function nameTokens($s)
	{
		$s = (string) $s;
		$map = array(
			'ä' => 'a', 'Ä' => 'a', 'ö' => 'o', 'Ö' => 'o', 'ü' => 'u', 'Ü' => 'u', 'ß' => 's',
			'é' => 'e', 'è' => 'e', 'ê' => 'e', 'É' => 'e', 'à' => 'a', 'á' => 'a', 'â' => 'a',
			'ç' => 'c', 'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'í' => 'i', 'ì' => 'i', 'ú' => 'u', 'ù' => 'u',
		);
		$s = strtolower(strtr($s, $map));
		// "e.V." -> "ev", "S.a.r.l." -> "sarl": remove dots between single letters first
		$s = preg_replace('/\b([a-z])\.(?=[a-z]\b)/', '$1', $s);
		$s = str_replace('.', '', $s);
		$words = preg_split('/[^a-z0-9]+/', $s, -1, PREG_SPLIT_NO_EMPTY);
		$res = array();
		foreach ($words as $w) {
			if (strlen($w) < 3 && !in_array($w, self::NAME_STOPWORDS)) {
				continue;
			}
			if (in_array($w, self::NAME_STOPWORDS)) {
				continue;
			}
			$res[$w] = true;
		}
		return array_keys($res);
	}

	/**
	 * Compare the counterparty name of a new line with an existing bank entry.
	 *
	 * @param  string $newName       Name of the new line
	 * @param  string $existingName  "emetteur" of the existing entry
	 * @param  string $existingLabel Label of the existing entry (used if existingName is empty)
	 * @return string                'match' | 'similar' | 'diff' | 'unknown'
	 */
	public static function compareNames($newName, $existingName, $existingLabel)
	{
		$new = self::nameTokens($newName);
		if (empty($new)) {
			return 'unknown';
		}
		$old = self::nameTokens($existingName);
		if (!empty($old)) {
			$missingInOld = array_diff($new, $old);
			$missingInNew = array_diff($old, $new);
			if (empty($missingInOld) && empty($missingInNew)) {
				return 'match';
			}
			if (empty($missingInOld) || empty($missingInNew)) {
				return 'similar';
			}
			return 'diff';
		}
		$label = self::nameTokens($existingLabel);
		if (empty($label)) {
			return 'unknown';
		}
		// The label also contains the purpose: at most "similar"
		return empty(array_diff($new, $label)) ? 'similar' : 'diff';
	}

	/**
	 * Compare a new line with one similar existing bank entry (same account and amount, date within tolerance)
	 *
	 * @param  array $line Line (cp_iban, cp_name, booking_date)
	 * @param  array $cand Candidate: array('cp_iban' => '', 'emetteur' => '', 'label' => '', 'dateo' => 'Y-m-d')
	 * @return array       array('result' => SIM_*, 'reason' => lang key)
	 */
	public static function evaluateSimilar($line, $cand)
	{
		$sameDate = ($cand['dateo'] === $line['booking_date']);
		$newIban = self::normalizeIban($line['cp_iban']);
		$oldIban = self::normalizeIban($cand['cp_iban']);

		if ($newIban !== '' && $oldIban !== '') {
			if ($newIban === $oldIban) {
				return $sameDate
					? array('result' => self::SIM_PROBABLE, 'reason' => 'BankImportMCReasonSameIban')
					: array('result' => self::SIM_UNCERTAIN, 'reason' => 'BankImportMCReasonSameIbanOtherDate');
			}
			return array('result' => self::SIM_DIFF_IBAN, 'reason' => 'BankImportMCReasonDiffIban');
		}

		$cmp = self::compareNames($line['cp_name'], $cand['emetteur'], $cand['label']);
		if ($cmp === 'match') {
			return $sameDate
				? array('result' => self::SIM_PROBABLE, 'reason' => 'BankImportMCReasonSameName')
				: array('result' => self::SIM_UNCERTAIN, 'reason' => 'BankImportMCReasonSameNameOtherDate');
		}
		if ($cmp === 'similar') {
			return array('result' => self::SIM_UNCERTAIN, 'reason' => 'BankImportMCReasonSimilarName');
		}
		if ($cmp === 'diff') {
			return array('result' => self::SIM_DIFF_NAME, 'reason' => 'BankImportMCReasonDiffName');
		}
		return array('result' => self::SIM_UNCERTAIN, 'reason' => 'BankImportMCReasonNoName');
	}

	/**
	 * Decide the class of a new line from the comparisons with all similar existing entries.
	 *
	 * @param  array  $results     List of evaluateSimilar() results
	 * @param  string $mode        'graded' or 'strict'
	 * @param  bool   $diffIbanNew Treat entries with different IBAN as new
	 * @param  bool   $diffNameNew Treat entries with clearly different name as new
	 * @return array               array('class' => ST_NEW|ST_UNCERTAIN|ST_PROBABLE, 'reason' => key, 'selectable' => bool, 'similar_bank' => int)
	 *                             selectable = new line that is imported by default but can be deselected,
	 *                             similar_bank = id of the most relevant existing bank entry (if results contain 'fk_bank')
	 */
	public static function decideSimilar($results, $mode, $diffIbanNew, $diffNameNew)
	{
		if (empty($results)) {
			return array('class' => self::ST_NEW, 'reason' => '', 'selectable' => false, 'similar_bank' => 0);
		}
		$best = null;
		$rank = array(self::SIM_PROBABLE => 4, self::SIM_UNCERTAIN => 3, self::SIM_DIFF_NAME => 2, self::SIM_DIFF_IBAN => 1);
		foreach ($results as $r) {
			if ($best === null || $rank[$r['result']] > $rank[$best['result']]) {
				$best = $r;
			}
		}
		$sim = isset($best['fk_bank']) ? (int) $best['fk_bank'] : 0;
		$res = self::decideFromBest($best, $mode, $diffIbanNew, $diffNameNew);
		$res['similar_bank'] = ($res['class'] === self::ST_NEW && !$res['selectable']) ? 0 : $sim;
		return $res;
	}

	/**
	 * Helper of decideSimilar()
	 *
	 * @param  array  $best        Most relevant result
	 * @param  string $mode        Mode
	 * @param  bool   $diffIbanNew Option
	 * @param  bool   $diffNameNew Option
	 * @return array
	 */
	protected static function decideFromBest($best, $mode, $diffIbanNew, $diffNameNew)
	{

		if ($best['result'] === self::SIM_PROBABLE) {
			return array('class' => self::ST_PROBABLE, 'reason' => $best['reason'], 'selectable' => false);
		}
		if ($mode === 'strict') {
			return array('class' => self::ST_NEW, 'reason' => '', 'selectable' => false);
		}
		if ($best['result'] === self::SIM_UNCERTAIN) {
			return array('class' => self::ST_UNCERTAIN, 'reason' => $best['reason'], 'selectable' => false);
		}
		if ($best['result'] === self::SIM_DIFF_NAME) {
			return $diffNameNew
				? array('class' => self::ST_NEW, 'reason' => 'BankImportMCReasonDiffNameNew', 'selectable' => true)
				: array('class' => self::ST_UNCERTAIN, 'reason' => $best['reason'], 'selectable' => false);
		}
		return $diffIbanNew
			? array('class' => self::ST_NEW, 'reason' => 'BankImportMCReasonDiffIbanNew', 'selectable' => true)
			: array('class' => self::ST_UNCERTAIN, 'reason' => $best['reason'], 'selectable' => false);
	}

	/**
	 * Normalize IBAN or account identifier
	 *
	 * @param  string $iban IBAN
	 * @return string
	 */
	public static function normalizeIban($iban)
	{
		return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $iban));
	}

	/**
	 * Format amount for the key
	 *
	 * @param  float  $amount Amount
	 * @return string
	 */
	public static function amountKey($amount)
	{
		return number_format(round((float) $amount, 2), 2, '.', '');
	}

	/**
	 * Build the duplicate key of a line
	 *
	 * @param  int    $fk_account Dolibarr bank account id
	 * @param  array  $line       Line (see flattenStatement)
	 * @param  int    $purposeLen Number of normalized purpose characters to use (0 = all, -1 = none)
	 * @return string             sha256 hex
	 */
	public static function computeKey($fk_account, $line, $purposeLen = 0)
	{
		$purpose = self::normalizeText($line['purpose']);
		if ($purposeLen < 0) {
			$purpose = '';
		} elseif ($purposeLen > 0) {
			$purpose = substr($purpose, 0, $purposeLen);
		}
		$parts = array(
			'v'.self::KEY_VERSION,
			(int) $fk_account,
			$line['booking_date'],
			$line['value_date'],
			self::amountKey($line['amount']),
			strtoupper($line['currency']),
			self::normalizeIban($line['cp_iban']),
			$purpose,
		);
		return hash('sha256', implode('|', $parts));
	}

	/**
	 * Extract the 3 digit GVC from a DK proprietary bank transaction code ("NTRF+166+9310+997")
	 *
	 * @param  string $code Proprietary code
	 * @return string       GVC or ''
	 */
	public static function parseGvc($code)
	{
		$code = trim((string) $code);
		if (preg_match('/^[A-Z]{4}\+(\d{3})(\+|$)/', $code, $m)) {
			return $m[1];
		}
		if (preg_match('/^\d{3}$/', $code)) {
			return $code;
		}
		return '';
	}

	/**
	 * Parse the GVC mapping text "105=PRE" (separated by new lines, commas or semicolons)
	 *
	 * @param  string $text Text
	 * @return array        array('map' => array(gvc => code), 'invalid' => array(parts))
	 */
	public static function parseGvcMap($text)
	{
		$map = array();
		$invalid = array();
		foreach (preg_split('/[\r\n,;]+/', (string) $text) as $part) {
			$part = trim($part);
			if ($part === '') {
				continue;
			}
			if (preg_match('/^(\d{3})\s*[=:]\s*([A-Za-z0-9_]{1,16})$/', $part, $m)) {
				$map[$m[1]] = strtoupper($m[2]);
			} else {
				$invalid[] = $part;
			}
		}
		return array('map' => $map, 'invalid' => $invalid);
	}

	/**
	 * Determine the Dolibarr payment type code of a line
	 *
	 * @param  array  $line          Line
	 * @param  array  $gvcMap        GVC map
	 * @param  string $defaultCredit Default for credits
	 * @param  string $defaultDebit  Default for debits
	 * @return string
	 */
	public static function mapPaymentType($line, $gvcMap, $defaultCredit, $defaultDebit)
	{
		if ($line['gvc'] !== '' && isset($gvcMap[$line['gvc']])) {
			return $gvcMap[$line['gvc']];
		}
		$dom = strtoupper($line['btc_domain']);
		$fam = strtoupper($line['btc_family']);
		if ($dom === 'PMNT') {
			if (in_array($fam, array('ICDT', 'RCDT'))) {
				return 'VIR';
			}
			if (in_array($fam, array('IDDT', 'RDDT'))) {
				return 'PRE';
			}
			if (in_array($fam, array('CCRD', 'RCCN', 'ICCN'))) {
				return 'CB';
			}
			if ($fam === 'CNTR') {
				return 'LIQ';
			}
		}
		return ($line['amount'] < 0) ? $defaultDebit : $defaultCredit;
	}

	/**
	 * Turn the entries of a statement into importable lines
	 *
	 * @param  array  $stmt      Statement from parser
	 * @param  string $batchMode 'single' (one line per entry) or 'split' (one line per transaction of a batch)
	 * @return array             Lines
	 */
	public static function flattenStatement($stmt, $batchMode = 'single')
	{
		$lines = array();
		$idx = 0;
		foreach ($stmt['entries'] as $e) {
			$status = $e['status'];
			if ($status === '') {
				// No status: a statement (053) only contains booked entries, a report (052) may contain anything
				$status = ($stmt['msgtype'] === '053') ? 'BOOK' : '';
			}
			$currency = ($e['currency'] !== '' ? $e['currency'] : $stmt['currency']);
			$base = array(
				'entry_idx' => $e['index'],
				'status' => $status,
				'booking_date' => $e['booking_date'],
				'value_date' => ($e['value_date'] !== '' ? $e['value_date'] : $e['booking_date']),
				'currency' => $currency,
				'ntry_ref' => $e['ntry_ref'],
				'btc_domain' => $e['btc_domain'],
				'btc_family' => $e['btc_family'],
				'btc_subfamily' => $e['btc_subfamily'],
				'prtry_code' => $e['prtry_code'],
				'reversal' => $e['reversal'],
			);

			$txs = $e['txs'];
			$ntx = count($txs);

			$split = false;
			if ($batchMode === 'split' && $ntx > 1) {
				$sum = 0;
				$allAmounts = true;
				foreach ($txs as $tx) {
					if ($tx['amount'] === null) {
						$allAmounts = false;
						break;
					}
					$sum += $tx['amount'];
				}
				if ($allAmounts && abs(round($sum, 2) - round($e['amount'], 2)) < 0.005) {
					$split = true;
				}
			}

			if ($split) {
				foreach ($txs as $tidx => $tx) {
					$lines[] = self::makeLine($idx++, $base, $e, $tx, $tidx, $tx['amount'], $ntx);
				}
			} else {
				$tx = ($ntx == 1) ? $txs[0] : null;
				$line = self::makeLine($idx++, $base, $e, $tx, ($ntx == 1 ? 0 : -1), $e['amount'], $ntx);
				if ($ntx > 1) {
					// Batch kept as one line: collect purposes of all transactions
					$p = array();
					foreach ($txs as $t) {
						if (!empty($t['purpose'])) {
							$p[] = implode(' ', $t['purpose']);
						}
					}
					$line['purpose'] = trim(($e['addtl_info'] !== '' ? $e['addtl_info'].' ' : '').implode(' / ', $p));
					$line['is_batch'] = true;
				}
				$lines[] = $line;
			}
		}
		return $lines;
	}

	/**
	 * Build one line
	 *
	 * @param  int        $idx    Line index
	 * @param  array      $base   Entry level data
	 * @param  array      $e      Entry
	 * @param  array|null $tx     Transaction or null
	 * @param  int        $tidx   Transaction index (-1 = whole entry)
	 * @param  float      $amount Amount
	 * @param  int        $ntx    Number of transactions of the entry
	 * @return array
	 */
	protected static function makeLine($idx, $base, $e, $tx, $tidx, $amount, $ntx)
	{
		$purpose = '';
		if ($tx && !empty($tx['purpose'])) {
			$purpose = implode(' ', $tx['purpose']);
		}
		if ($purpose === '' && $tx && $tx['addtl_info'] !== '') {
			$purpose = $tx['addtl_info'];
		}
		if ($purpose === '' && $e['addtl_info'] !== '') {
			$purpose = $e['addtl_info'];
		}
		$prtry = ($tx && $tx['prtry_code'] !== '') ? $tx['prtry_code'] : $base['prtry_code'];

		$acctRef = $e['acct_svcr_ref'];
		if ($tidx >= 0 && $ntx > 1 && $tx && $tx['acct_svcr_ref'] !== '') {
			$acctRef = $tx['acct_svcr_ref'];
		}

		return array_merge($base, array(
			'idx' => $idx,
			'tx_idx' => $tidx,
			'amount' => round((float) $amount, 2),
			'acct_svcr_ref' => (string) $acctRef,
			'end_to_end_id' => $tx ? $tx['end_to_end_id'] : '',
			'mandate_id' => $tx ? $tx['mandate_id'] : '',
			'creditor_id' => $tx ? $tx['creditor_id'] : '',
			'cp_name' => $tx ? ($tx['cp_name'] !== '' ? $tx['cp_name'] : $tx['cp_ultimate']) : '',
			'cp_iban' => $tx ? $tx['cp_iban'] : '',
			'cp_bic' => $tx ? $tx['cp_bic'] : '',
			'purpose' => trim(preg_replace('/\s+/', ' ', $purpose)),
			'prtry_code' => $prtry,
			'gvc' => self::parseGvc($prtry),
			'is_batch' => false,
			'batch_count' => $ntx,
			'key' => '',
			'class' => '',
			'class_reason' => '',
			'selectable' => false,
			'similar_bank' => 0,
		));
	}

	/**
	 * Classify lines by counting: for every key, as many lines as are already imported are duplicates,
	 * the rest is new. Only lines whose 'class' is still empty are considered.
	 *
	 * @param  array $lines          Lines (by reference), each with 'key'
	 * @param  array $existingCounts key => number of already imported lines
	 * @return void
	 */
	public static function classifyByCounts(&$lines, $existingCounts)
	{
		$seen = array();
		foreach ($lines as $i => $line) {
			if ($line['class'] !== '') {
				continue;
			}
			$k = $line['key'];
			$seen[$k] = isset($seen[$k]) ? $seen[$k] + 1 : 1;
			$existing = isset($existingCounts[$k]) ? (int) $existingCounts[$k] : 0;
			$lines[$i]['class'] = ($seen[$k] <= $existing) ? self::ST_DUPLICATE : self::ST_NEW;
		}
	}

	/**
	 * Check statement balances: opening + sum(booked) = closing
	 *
	 * @param  array $stmt  Statement
	 * @param  array $lines Lines of the statement
	 * @return array        array('opening'=>?float, 'closing'=>?float, 'sum'=>float, 'ok'=>?bool)
	 */
	public static function balanceCheck($stmt, $lines)
	{
		$opening = null;
		foreach (array('OPBD', 'PRCD') as $c) {
			if (isset($stmt['balances'][$c])) {
				$opening = $stmt['balances'][$c]['amount'];
				break;
			}
		}
		$closing = null;
		foreach (array('CLBD', 'ITBD') as $c) {
			if (isset($stmt['balances'][$c])) {
				$closing = $stmt['balances'][$c]['amount'];
				break;
			}
		}
		$sum = 0.0;
		foreach ($lines as $l) {
			if ($l['status'] === 'BOOK') {
				$sum += $l['amount'];
			}
		}
		$ok = null;
		if ($opening !== null && $closing !== null) {
			$ok = (abs(round($opening + $sum, 2) - round($closing, 2)) < 0.005);
		}
		return array('opening' => $opening, 'closing' => $closing, 'sum' => round($sum, 2), 'ok' => $ok);
	}

	/**
	 * Build the label for llx_bank
	 *
	 * @param  array $line   Line
	 * @param  int   $maxlen Max length
	 * @return string
	 */
	public static function buildLabel($line, $maxlen = 255)
	{
		$parts = array();
		if ($line['cp_name'] !== '') {
			$parts[] = $line['cp_name'];
		}
		if ($line['purpose'] !== '') {
			$parts[] = $line['purpose'];
		}
		$label = implode(' - ', $parts);
		if ($label === '') {
			$label = ($line['amount'] < 0) ? 'Belastung' : 'Gutschrift';
		}
		$label = trim(preg_replace('/\s+/', ' ', strip_tags($label)));
		if (function_exists('mb_substr')) {
			return mb_substr($label, 0, $maxlen, 'UTF-8');
		}
		return substr($label, 0, $maxlen);
	}
}
