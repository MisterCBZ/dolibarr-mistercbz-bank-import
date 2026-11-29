-- Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
-- License: GPL-3.0-or-later
--
-- Per account settings: cut-off date ("Import ab Buchungsdatum") and last import source

CREATE TABLE llx_bankimportmc_accountcfg
(
	rowid             integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity            integer DEFAULT 1 NOT NULL,
	fk_account        integer NOT NULL,
	import_from_date  date,
	last_source       varchar(128),
	date_last_import  datetime,
	tms               timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
