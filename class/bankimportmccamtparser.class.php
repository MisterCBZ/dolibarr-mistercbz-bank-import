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
 * \file    class/bankimportmccamtparser.class.php
 * \ingroup bankimportmc
 * \brief   Parser for ISO 20022 camt.052 / camt.053 files (and ZIP containers).
 *
 * This class has no dependency on Dolibarr so it can be tested standalone.
 */

/**
 * camt parser
 */
class BankImportMCCamtParser
{
	/** Formats that are officially supported */
	const SUPPORTED = array('camt.052.001.02', 'camt.052.001.08', 'camt.053.001.02', 'camt.053.001.08');

	/** Format recommended by the module */
	const RECOMMENDED = 'camt.053.001.08';

	/** @var int Maximum size of a single XML document in bytes */
	public $maxXmlSize = 52428800;

	/** @var int Maximum number of XML files inside a ZIP container */
	public $maxZipEntries = 500;

	/** @var string[] Error messages (untranslated keys with optional parameters as "KEY|param") */
	public $errors = array();

	/** @var string[] Warning messages */
	public $warnings = array();

	/**
	 * Parse a file from disk (XML or ZIP)
	 *
	 * @param  string $path     Path of file
	 * @param  string $origname Original file name (for messages)
	 * @return array            List of parsed documents (may be empty on error)
	 */
	public function parseFile($path, $origname = '')
	{
		$this->errors = array();
		$this->warnings = array();
		if ($origname === '') {
			$origname = basename($path);
		}

		if (!is_readable($path)) {
			$this->errors[] = 'BankImportMCErrorFileNotReadable|'.$origname;
			return array();
		}

		$fh = fopen($path, 'rb');
		$magic = $fh ? fread($fh, 4) : '';
		if ($fh) {
			fclose($fh);
		}

		if ($magic === "PK\x03\x04") {
			return $this->parseZip($path, $origname);
		}

		if (filesize($path) > $this->maxXmlSize) {
			$this->errors[] = 'BankImportMCErrorFileTooLarge|'.$origname;
			return array();
		}

		$doc = $this->parseContent((string) file_get_contents($path), $origname);
		return $doc ? array($doc) : array();
	}

	/**
	 * Parse all XML files of a ZIP container
	 *
	 * @param  string $path     Path of zip file
	 * @param  string $origname Original name
	 * @return array            Documents
	 */
	public function parseZip($path, $origname)
	{
		if (!class_exists('ZipArchive')) {
			$this->errors[] = 'BankImportMCErrorZipNotAvailable';
			return array();
		}
		$zip = new ZipArchive();
		if ($zip->open($path) !== true) {
			$this->errors[] = 'BankImportMCErrorZipOpen|'.$origname;
			return array();
		}

		$docs = array();
		$count = 0;
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$stat = $zip->statIndex($i);
			if (!$stat) {
				continue;
			}
			$name = $stat['name'];
			if (substr($name, -1) === '/' || strpos($name, '__MACOSX/') === 0) {
				continue;
			}
			if (!preg_match('/\.xml$/i', $name)) {
				$this->warnings[] = 'BankImportMCWarningZipEntrySkipped|'.$name;
				continue;
			}
			$count++;
			if ($count > $this->maxZipEntries) {
				$this->errors[] = 'BankImportMCErrorZipTooManyEntries|'.$this->maxZipEntries;
				break;
			}
			if ($stat['size'] > $this->maxXmlSize) {
				$this->errors[] = 'BankImportMCErrorFileTooLarge|'.$name;
				continue;
			}
			$content = $zip->getFromIndex($i);
			if ($content === false) {
				$this->errors[] = 'BankImportMCErrorZipRead|'.$name;
				continue;
			}
			$doc = $this->parseContent($content, $origname.' / '.$name);
			if ($doc) {
				$docs[] = $doc;
			}
		}
		$zip->close();

		if ($count == 0) {
			$this->errors[] = 'BankImportMCErrorZipNoXml|'.$origname;
		}
		return $docs;
	}

	/**
	 * Parse one camt XML document
	 *
	 * @param  string     $content XML content
	 * @param  string     $name    Name for messages
	 * @return array|null          Parsed document or null on error
	 */
	public function parseContent($content, $name)
	{
		// Remove UTF-8 BOM
		if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
			$content = substr($content, 3);
		}
		if (trim($content) === '') {
			$this->errors[] = 'BankImportMCErrorEmptyFile|'.$name;
			return null;
		}
		// Security: DTDs are never needed in camt files. Refuse them to avoid XXE / entity expansion.
		if (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false) {
			$this->errors[] = 'BankImportMCErrorDoctype|'.$name;
			return null;
		}

		$prev = libxml_use_internal_errors(true);
		$dom = new DOMDocument();
		$ok = $dom->loadXML($content, LIBXML_NONET | LIBXML_COMPACT);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		if (!$ok || !$dom->documentElement) {
			$this->errors[] = 'BankImportMCErrorInvalidXml|'.$name;
			return null;
		}

		$root = $dom->documentElement;
		$ns = (string) $root->namespaceURI;
		$format = '';
		if (preg_match('/(camt\.05[234]\.001\.\d{2})/', $ns, $m)) {
			$format = $m[1];
		}

		$xp = new DOMXPath($dom);
		$prefix = '';
		if ($ns !== '') {
			$xp->registerNamespace('c', $ns);
			$prefix = 'c:';
		}

		$q = function ($expr) use ($prefix) {
			return str_replace('c:', $prefix, $expr);
		};

		// Detect message type
		$msgtype = '';
		if ($xp->query($q('/c:Document/c:BkToCstmrStmt'))->length) {
			$msgtype = '053';
		} elseif ($xp->query($q('/c:Document/c:BkToCstmrAcctRpt'))->length) {
			$msgtype = '052';
		} elseif ($xp->query($q('/c:Document/c:BkToCstmrDbtCdtNtfctn'))->length) {
			$this->errors[] = 'BankImportMCErrorCamt054NotSupported|'.$name;
			return null;
		} else {
			$this->errors[] = 'BankImportMCErrorNoCamt|'.$name;
			return null;
		}

		if ($format === '') {
			$format = 'camt.'.$msgtype.'.001.??';
			$this->warnings[] = 'BankImportMCWarningNoNamespace|'.$name;
		}
		$version = substr($format, -2);
		if (substr($format, 5, 3) !== $msgtype) {
			$this->warnings[] = 'BankImportMCWarningFormatMismatch|'.$name;
			$format = 'camt.'.$msgtype.'.001.'.$version;
		}
		if (!in_array($format, self::SUPPORTED)) {
			$this->warnings[] = 'BankImportMCWarningVersionUntested|'.$format.'|'.$name;
		}

		$rootPath = ($msgtype == '053') ? '/c:Document/c:BkToCstmrStmt' : '/c:Document/c:BkToCstmrAcctRpt';
		$stmtTag = ($msgtype == '053') ? 'c:Stmt' : 'c:Rpt';

		$doc = array(
			'name' => $name,
			'format' => $format,
			'msgtype' => $msgtype,
			'version' => $version,
			'msgid' => $this->val($xp, $q($rootPath.'/c:GrpHdr/c:MsgId')),
			'credttm' => $this->val($xp, $q($rootPath.'/c:GrpHdr/c:CreDtTm')),
			'statements' => array(),
		);

		$stmts = $xp->query($q($rootPath.'/'.$stmtTag));
		$sidx = 0;
		foreach ($stmts as $stmtNode) {
			$doc['statements'][] = $this->parseStatement($xp, $q, $stmtNode, $sidx++, $msgtype);
		}
		if ($sidx == 0) {
			$this->warnings[] = 'BankImportMCWarningNoStatement|'.$name;
		}

		return $doc;
	}

	/**
	 * Parse a Stmt / Rpt node
	 *
	 * @param  DOMXPath $xp      XPath
	 * @param  callable $q       Prefix helper
	 * @param  DOMNode  $node    Statement node
	 * @param  int      $index   Index
	 * @param  string   $msgtype 052 or 053
	 * @return array
	 */
	protected function parseStatement($xp, $q, $node, $index, $msgtype)
	{
		$iban = strtoupper(preg_replace('/\s+/', '', $this->val($xp, $q('c:Acct/c:Id/c:IBAN'), $node)));
		$other = trim($this->val($xp, $q('c:Acct/c:Id/c:Othr/c:Id'), $node));

		$stmt = array(
			'index' => $index,
			'msgtype' => $msgtype,
			'id' => $this->val($xp, $q('c:Id'), $node),
			'seqnb' => $this->val($xp, $q('c:ElctrncSeqNb'), $node),
			'legalseqnb' => $this->val($xp, $q('c:LglSeqNb'), $node),
			'iban' => $iban,
			'otherid' => $other,
			'identifier' => ($iban !== '' ? $iban : $other),
			'currency' => strtoupper($this->val($xp, $q('c:Acct/c:Ccy'), $node)),
			'owner' => $this->val($xp, $q('c:Acct/c:Ownr/c:Nm'), $node),
			'servicer_bic' => $this->first($xp, $q('c:Acct/c:Svcr/c:FinInstnId/c:BICFI|c:Acct/c:Svcr/c:FinInstnId/c:BIC'), $node),
			'from' => substr($this->val($xp, $q('c:FrToDt/c:FrDtTm'), $node), 0, 10),
			'to' => substr($this->val($xp, $q('c:FrToDt/c:ToDtTm'), $node), 0, 10),
			'balances' => array(),
			'entries' => array(),
		);

		foreach ($xp->query($q('c:Bal'), $node) as $bal) {
			$code = $this->first($xp, $q('c:Tp/c:CdOrPrtry/c:Cd|c:Tp/c:CdOrPrtry/c:Prtry'), $bal);
			$amount = $this->amount($this->val($xp, $q('c:Amt'), $bal));
			$ind = $this->val($xp, $q('c:CdtDbtInd'), $bal);
			if ($ind === 'DBIT') {
				$amount = -$amount;
			}
			$date = substr($this->first($xp, $q('c:Dt/c:Dt|c:Dt/c:DtTm'), $bal), 0, 10);
			if ($code !== '' && !isset($stmt['balances'][$code])) {
				$stmt['balances'][$code] = array('amount' => $amount, 'date' => $date);
			}
		}

		$eidx = 0;
		foreach ($xp->query($q('c:Ntry'), $node) as $ntry) {
			$stmt['entries'][] = $this->parseEntry($xp, $q, $ntry, $eidx++);
		}

		return $stmt;
	}

	/**
	 * Parse an Ntry node
	 *
	 * @param  DOMXPath $xp    XPath
	 * @param  callable $q     Prefix helper
	 * @param  DOMNode  $ntry  Entry node
	 * @param  int      $index Index
	 * @return array
	 */
	protected function parseEntry($xp, $q, $ntry, $index)
	{
		$amtNode = $xp->query($q('c:Amt'), $ntry)->item(0);
		$amount = $this->amount($amtNode ? $amtNode->textContent : '0');
		$currency = ($amtNode && $amtNode instanceof DOMElement) ? strtoupper($amtNode->getAttribute('Ccy')) : '';
		$ind = $this->val($xp, $q('c:CdtDbtInd'), $ntry);
		$sign = ($ind === 'DBIT') ? -1 : 1;

		// Status: camt.05x.001.02 -> <Sts>BOOK</Sts>, camt.05x.001.08 -> <Sts><Cd>BOOK</Cd></Sts>
		$status = $this->first($xp, $q('c:Sts/c:Cd|c:Sts/c:Prtry'), $ntry);
		if ($status === '') {
			$status = trim($this->val($xp, $q('c:Sts'), $ntry));
		}
		$status = strtoupper($status);

		$prtry = $this->val($xp, $q('c:BkTxCd/c:Prtry/c:Cd'), $ntry);

		$entry = array(
			'index' => $index,
			'status' => $status,
			'amount' => $sign * $amount,
			'currency' => $currency,
			'cdtdbt' => $ind,
			'reversal' => (strtolower($this->val($xp, $q('c:RvslInd'), $ntry)) === 'true'),
			'booking_date' => substr($this->first($xp, $q('c:BookgDt/c:Dt|c:BookgDt/c:DtTm'), $ntry), 0, 10),
			'value_date' => substr($this->first($xp, $q('c:ValDt/c:Dt|c:ValDt/c:DtTm'), $ntry), 0, 10),
			'acct_svcr_ref' => $this->val($xp, $q('c:AcctSvcrRef'), $ntry),
			'ntry_ref' => $this->val($xp, $q('c:NtryRef'), $ntry),
			'btc_domain' => $this->val($xp, $q('c:BkTxCd/c:Domn/c:Cd'), $ntry),
			'btc_family' => $this->val($xp, $q('c:BkTxCd/c:Domn/c:Fmly/c:Cd'), $ntry),
			'btc_subfamily' => $this->val($xp, $q('c:BkTxCd/c:Domn/c:Fmly/c:SubFmlyCd'), $ntry),
			'prtry_code' => $prtry,
			'addtl_info' => $this->val($xp, $q('c:AddtlNtryInf'), $ntry),
			'txs' => array(),
		);

		foreach ($xp->query($q('c:NtryDtls/c:TxDtls'), $ntry) as $tx) {
			$entry['txs'][] = $this->parseTx($xp, $q, $tx, $ind);
		}

		return $entry;
	}

	/**
	 * Parse a TxDtls node
	 *
	 * @param  DOMXPath $xp  XPath
	 * @param  callable $q   Prefix helper
	 * @param  DOMNode  $tx  Transaction node
	 * @param  string   $ind CRDT or DBIT of the entry
	 * @return array
	 */
	protected function parseTx($xp, $q, $tx, $ind)
	{
		// For a credit the counterparty is the debtor, for a debit the creditor
		$party = ($ind === 'DBIT') ? 'Cdtr' : 'Dbtr';

		$amountStr = $this->first($xp, $q('c:Amt|c:AmtDtls/c:TxAmt/c:Amt|c:AmtDtls/c:InstdAmt/c:Amt'), $tx);
		$txInd = $this->val($xp, $q('c:CdtDbtInd'), $tx);
		$amount = ($amountStr !== '') ? $this->amount($amountStr) : null;
		if ($amount !== null) {
			$amount = (($txInd !== '' ? $txInd : $ind) === 'DBIT') ? -$amount : $amount;
		}

		$purpose = array();
		foreach ($xp->query($q('c:RmtInf/c:Ustrd'), $tx) as $u) {
			$t = trim($u->textContent);
			if ($t !== '') {
				$purpose[] = $t;
			}
		}
		$strdRef = $this->val($xp, $q('c:RmtInf/c:Strd/c:CdtrRefInf/c:Ref'), $tx);
		if ($strdRef !== '') {
			$purpose[] = $strdRef;
		}
		$addtl = $this->val($xp, $q('c:AddtlTxInf'), $tx);

		$name = $this->first($xp, $q('c:RltdPties/c:'.$party.'/c:Pty/c:Nm|c:RltdPties/c:'.$party.'/c:Nm'), $tx);
		$ultimate = $this->first($xp, $q('c:RltdPties/c:Ultmt'.$party.'/c:Pty/c:Nm|c:RltdPties/c:Ultmt'.$party.'/c:Nm'), $tx);

		$e2e = $this->val($xp, $q('c:Refs/c:EndToEndId'), $tx);
		if (strtoupper($e2e) === 'NOTPROVIDED') {
			$e2e = '';
		}

		return array(
			'amount' => $amount,
			'acct_svcr_ref' => $this->val($xp, $q('c:Refs/c:AcctSvcrRef'), $tx),
			'end_to_end_id' => $e2e,
			'mandate_id' => $this->val($xp, $q('c:Refs/c:MndtId'), $tx),
			'creditor_id' => $this->first($xp, $q('c:RltdPties/c:Cdtr/c:Pty/c:Id/c:PrvtId/c:Othr/c:Id|c:RltdPties/c:Cdtr/c:Id/c:PrvtId/c:Othr/c:Id'), $tx),
			'cp_name' => $name,
			'cp_ultimate' => $ultimate,
			'cp_iban' => strtoupper(preg_replace('/\s+/', '', $this->val($xp, $q('c:RltdPties/c:'.$party.'Acct/c:Id/c:IBAN'), $tx))),
			'cp_bic' => $this->first($xp, $q('c:RltdAgts/c:'.$party.'Agt/c:FinInstnId/c:BICFI|c:RltdAgts/c:'.$party.'Agt/c:FinInstnId/c:BIC'), $tx),
			'purpose' => $purpose,
			'addtl_info' => $addtl,
			'prtry_code' => $this->val($xp, $q('c:BkTxCd/c:Prtry/c:Cd'), $tx),
		);
	}

	/**
	 * Return text of first node of an expression
	 *
	 * @param  DOMXPath     $xp      XPath
	 * @param  string       $expr    Expression
	 * @param  DOMNode|null $context Context
	 * @return string
	 */
	protected function val($xp, $expr, $context = null)
	{
		$nodes = $context ? $xp->query($expr, $context) : $xp->query($expr);
		if ($nodes && $nodes->length) {
			return trim($nodes->item(0)->textContent);
		}
		return '';
	}

	/**
	 * Return the first non empty value of a union expression in the given order of alternatives
	 *
	 * @param  DOMXPath $xp      XPath
	 * @param  string   $expr    Alternatives separated by |
	 * @param  DOMNode  $context Context
	 * @return string
	 */
	protected function first($xp, $expr, $context = null)
	{
		foreach (explode('|', $expr) as $alt) {
			$v = $this->val($xp, $alt, $context);
			if ($v !== '') {
				return $v;
			}
		}
		return '';
	}

	/**
	 * Convert camt amount string to float
	 *
	 * @param  string $s Amount
	 * @return float
	 */
	protected function amount($s)
	{
		$s = trim((string) $s);
		$s = str_replace(',', '.', $s);
		return round((float) $s, 2);
	}
}
