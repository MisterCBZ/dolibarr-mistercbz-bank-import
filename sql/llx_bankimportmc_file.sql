-- Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
-- License: GPL-3.0-or-later
--
-- One row per imported file

CREATE TABLE llx_bankimportmc_file
(
	rowid                 integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity                integer DEFAULT 1 NOT NULL,
	filename              varchar(255) NOT NULL,
	filehash              varchar(64) NOT NULL,
	format                varchar(32),
	source_label          varchar(128),
	date_import           datetime NOT NULL,
	fk_user               integer,
	nb_total              integer DEFAULT 0 NOT NULL,
	nb_new                integer DEFAULT 0 NOT NULL,
	nb_duplicate          integer DEFAULT 0 NOT NULL,
	nb_pending            integer DEFAULT 0 NOT NULL,
	nb_cutoff             integer DEFAULT 0 NOT NULL,
	nb_uncertain          integer DEFAULT 0 NOT NULL,
	nb_uncertain_imported integer DEFAULT 0 NOT NULL,
	nb_probable           integer DEFAULT 0 NOT NULL,
	nb_error              integer DEFAULT 0 NOT NULL,
	note                  text,
	tms                   timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
