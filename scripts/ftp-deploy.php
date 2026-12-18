<?php
/**
 * Legacy plaintext FTP deployer disabled for safety.
 * Use scripts/deploy_triple_sync.py in dry-run mode and configure verified FTPS
 * credentials only through the private environment after reviewing its manifest.
 */
fwrite(STDERR, "Disabled: plaintext FTP deployment is not supported.\n");
exit(2);
