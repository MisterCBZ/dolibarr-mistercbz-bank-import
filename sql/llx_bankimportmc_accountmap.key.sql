-- Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
-- License: GPL-3.0-or-later

ALTER TABLE llx_bankimportmc_accountmap ADD UNIQUE INDEX uk_bankimportmc_accountmap (entity, identifier);
