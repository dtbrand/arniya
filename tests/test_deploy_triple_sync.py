from __future__ import annotations

import importlib.util
import tempfile
import unittest
from pathlib import Path


REPOSITORY = Path(__file__).resolve().parents[1]
SCRIPT = REPOSITORY / 'scripts' / 'deploy_triple_sync.py'
SPEC = importlib.util.spec_from_file_location('deploy_triple_sync', SCRIPT)
if SPEC is None or SPEC.loader is None:
    raise RuntimeError('Could not load the deployment helper for testing.')
DEPLOY = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(DEPLOY)


class DeploymentManifestTest(unittest.TestCase):
    def test_manifest_includes_only_tracked_in_project_regular_files(self) -> None:
        with tempfile.TemporaryDirectory() as temporary_directory:
            project = Path(temporary_directory) / 'project'
            admin = project / 'admin'
            admin.mkdir(parents=True)
            outside_secret = Path(temporary_directory) / 'secret.env'
            outside_secret.write_text('local-only-secret', encoding='utf-8')

            (admin / 'tracked.php').write_text('<?php', encoding='utf-8')
            (admin / 'untracked.php').write_text('<?php', encoding='utf-8')
            (admin / 'linked-secret.php').symlink_to(outside_secret)
            (project / 'index.php').write_text('<?php', encoding='utf-8')
            (project / 'linked-root.php').symlink_to(outside_secret)

            DEPLOY.BASE_DIR = project
            DEPLOY.SYNC_DIRECTORIES = ('admin',)
            DEPLOY.SYNC_ROOT_FILES = ('index.php', 'linked-root.php')
            DEPLOY.tracked_files = lambda: {
                'admin/tracked.php',
                'admin/linked-secret.php',
                'index.php',
                'linked-root.php',
            }

            self.assertEqual(['admin/tracked.php', 'index.php'], DEPLOY.gather_files())


if __name__ == '__main__':
    unittest.main()
