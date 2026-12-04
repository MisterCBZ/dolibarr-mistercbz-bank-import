-- Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
-- License: GPL-3.0-or-later
--
-- Saved assignment "account identifier in file" -> Dolibarr bank account

CREATE TABLE llx_bankimportmc_accountmap
(
	rowid          integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity         integer DEFAULT 1 NOT NULL,
	identifier     varchar(64) NOT NULL,
	fk_account     integer NOT NULL,
	date_creation  datetime,
	fk_user        integer,
	tms            timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
