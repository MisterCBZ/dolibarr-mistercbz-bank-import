-- Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
-- License: GPL-3.0-or-later
--
-- One row per imported bank line (link to llx_bank), used for duplicate detection

CREATE TABLE llx_bankimportmc_line
(
	rowid          integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity         integer DEFAULT 1 NOT NULL,
	fk_file        integer NOT NULL,
	fk_account     integer NOT NULL,
	fk_bank        integer,
	dedup_key      varchar(64) NOT NULL,
	key_version    smallint DEFAULT 1 NOT NULL,
	booking_date   date,
	value_date     date,
	amount         double(24,8) DEFAULT 0 NOT NULL,
	currency       varchar(3),
	camt_status    varchar(8),
	acct_svcr_ref  varchar(128),
	ntry_ref       varchar(128),
	end_to_end_id  varchar(128),
	mandate_id     varchar(128),
	creditor_id    varchar(64),
	gvc            varchar(8),
	btc            varchar(64),
	cp_name        varchar(255),
	cp_iban        varchar(64),
	cp_bic         varchar(16),
	purpose        text,
	is_batch       smallint DEFAULT 0 NOT NULL,
	tms            timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
