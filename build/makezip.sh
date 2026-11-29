#!/bin/sh
# Copyright (C) 2026 Christoph Sareng (MisterCBZ) <doli@vssi.de>
# License: GPL-3.0-or-later
#
# Builds module_bankimportmc-<version>.zip for "Deploy/install external module" in Dolibarr.
# Usage: ./build/makezip.sh   (run inside the git repository)

set -e
cd "$(dirname "$0")/.."
VERSION=$(sed -n "s/.*\$this->version = '\([^']*\)'.*/\1/p" core/modules/modBankImportMC.class.php)
OUT="module_bankimportmc-${VERSION}.zip"
git archive --format=zip --prefix=bankimportmc/ -o "$OUT" HEAD
echo "Created $OUT"
