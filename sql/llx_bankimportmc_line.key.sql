-- Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
-- License: GPL-3.0-or-later

ALTER TABLE llx_bankimportmc_line ADD INDEX idx_bankimportmc_line_key (fk_account, dedup_key);
ALTER TABLE llx_bankimportmc_line ADD INDEX idx_bankimportmc_line_ref (fk_account, acct_svcr_ref);
ALTER TABLE llx_bankimportmc_line ADD INDEX idx_bankimportmc_line_file (fk_file);
ALTER TABLE llx_bankimportmc_line ADD INDEX idx_bankimportmc_line_bank (fk_bank);
