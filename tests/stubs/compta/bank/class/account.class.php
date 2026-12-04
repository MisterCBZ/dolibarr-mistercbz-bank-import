<?php
/* Test stub of Dolibarr's Account class (only what BankImport-MC uses). License: GPL-3.0-or-later */
class Account
{
	const TYPE_CURRENT = 1;
	const TYPE_CASH = 2;
	public $db;
	public $id;
	public $courant = 1;
	public $error = '';
	public function __construct($db)
	{
		$this->db = $db;
	}
	public function fetch($id)
	{
		$this->id = (int) $id;
		return 1;
	}
	public function addline($date, $oper, $label, $amount, $num_chq, $categorie, $user, $emetteur = '', $banque = '', $accountancycode = '', $datev = null, $num_releve = '')
	{
		$this->db->pdo->prepare("INSERT INTO llx_bank (fk_account, dateo, datev, amount, label, fk_type, emetteur, num_releve) VALUES (?,?,?,?,?,?,?,?)")
			->execute(array($this->id, date('Y-m-d', $date), date('Y-m-d', $datev), $amount, $label, $oper, $emetteur, $num_releve));
		return (int) $this->db->pdo->lastInsertId();
	}
}
