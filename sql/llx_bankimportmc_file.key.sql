-- Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
-- License: GPL-3.0-or-later

ALTER TABLE llx_bankimportmc_file ADD INDEX idx_bankimportmc_file_hash (entity, filehash);
