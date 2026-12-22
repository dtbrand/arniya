#!/usr/bin/env python3
"""Reviewable, FTPS-only deployment helper for one explicitly selected target.

Dry-run is the default. Uploads require --apply, verified FTPS, and an exact
HTTPS URL confirmation. Credentials are read only from environment variables.
"""
from __future__ import annotations

import ftplib
import os
import ssl
import subprocess
import sys
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent.parent
SYNC_DIRECTORIES = (
    'api', 'src', 'config', 'database/migrations', 'admin', 'assets',
    'includes', 'Shared',
)
SYNC_ROOT_FILES = (
    '.htaccess', 'index.php', 'shop.php', 'product.php', 'wholesale.php',
    'retailer.php', 'reseller.php', 'account.php', 'cart.php', 'checkout.php',
    'wishlist.php', 'about-us.php', 'adminlogin.php', 'admin.php', 'sitemap.php',
    'track.php', 'manifest.json', 'robots.txt', 'health.php',
)
EXCLUDE_FILES = {
    '.env', '.installed', 'install.php', 'dt_install_direct.php',
    'db_reset_migrations.php', 'test_master_spec.php',
}
EXCLUDE_EXTENSIONS = {'.pyc', '.log', '.tmp', '.zip', '.sqlite'}


def tracked_files() -> set[str]:
    """Return repository paths eligible for deployment; fail closed outside Git."""
    try:
        result = subprocess.run(
            ['git', 'ls-files', '-z'],
            cwd=BASE_DIR,
            check=True,
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
        )
    except (OSError, subprocess.CalledProcessError) as error:
        raise SystemExit('Deployment manifest stopped: Git-tracked files could not be listed.') from error
    return {item.decode('utf-8') for item in result.stdout.split(b'\0') if item}


def is_safe_regular_file(path: Path) -> bool:
    """Reject symlinks and paths whose resolved target escapes the project."""
    if path.is_symlink() or not path.is_file():
        return False
    try:
        path.resolve(strict=True).relative_to(BASE_DIR.resolve())
    except (OSError, ValueError):
        return False
    return True


def gather_files() -> list[str]:
    files: set[str] = set()
    tracked = tracked_files()
    for relative_dir in SYNC_DIRECTORIES:
        root = BASE_DIR / relative_dir
        if not root.is_dir():
            continue
        for path in root.rglob('*'):
            if not is_safe_regular_file(path):
                continue
            if path.name in EXCLUDE_FILES or path.suffix.lower() in EXCLUDE_EXTENSIONS:
                continue
            if path.name.startswith('.env.'):
                continue
            relative_path = path.relative_to(BASE_DIR).as_posix()
            if relative_path not in tracked:
                continue
            files.add(relative_path)

    for relative_file in SYNC_ROOT_FILES:
        path = BASE_DIR / relative_file
        if is_safe_regular_file(path) and relative_file in tracked:
            files.add(relative_file)
    return sorted(files)


def required_env(name: str) -> str:
    value = os.environ.get(name, '').strip()
    if not value:
        raise SystemExit(f'Missing required environment variable: {name}')
    return value


def ensure_remote_dir(ftp: ftplib.FTP_TLS, relative_dir: str) -> None:
    current = ftp.pwd()
    for part in relative_dir.split('/'):
        if not part:
            continue
        try:
            ftp.cwd(part)
        except ftplib.error_perm:
            ftp.mkd(part)
            ftp.cwd(part)
    ftp.cwd(current)


def deploy(files: list[str]) -> None:
    host = required_env('FTP_HOST')
    port = int(os.environ.get('FTP_PORT', '21'))
    user = required_env('FTP_USER')
    password = required_env('FTP_PASS')
    remote_root = required_env('FTP_REMOTE_DIR')
    app_url = required_env('APP_URL')
    confirmation = required_env('DEPLOY_CONFIRM_URL')
    site_name = os.environ.get('FTP_SITE_NAME', 'Explicitly selected site').strip()

    if not app_url.startswith('https://') or confirmation != app_url:
        raise SystemExit('Deployment stopped: DEPLOY_CONFIRM_URL must exactly match the HTTPS APP_URL.')
    if not remote_root.startswith('/') or remote_root == '/':
        raise SystemExit('Deployment stopped: FTP_REMOTE_DIR must be an absolute, non-root path.')

    context = ssl.create_default_context()
    ftp = ftplib.FTP_TLS(context=context)
    try:
        ftp.connect(host, port, timeout=30)
        ftp.login(user, password)
        ftp.prot_p()
        ftp.set_pasv(True)
        ftp.cwd(remote_root)
        print(f'Connected to selected target: {site_name}')
        for index, relative_path in enumerate(files, 1):
            local_path = BASE_DIR / relative_path
            remote_dir = str(Path(relative_path).parent).replace('\\', '/')
            if remote_dir != '.':
                ensure_remote_dir(ftp, remote_dir)
            with local_path.open('rb') as source:
                ftp.storbinary(f'STOR {relative_path}', source)
            print(f'Uploaded {index}/{len(files)}: {relative_path}')
    finally:
        try:
            ftp.quit()
        except Exception:
            ftp.close()


def main() -> None:
    files = gather_files()
    print(f'Deployment manifest: {len(files)} files')
    if '--apply' not in sys.argv:
        print('Dry run only. Review the manifest; use --apply with explicit target confirmation to upload.')
        for relative_path in files:
            print(relative_path)
        return
    deploy(files)


if __name__ == '__main__':
    main()
