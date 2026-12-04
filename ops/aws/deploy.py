#!/usr/bin/env python3
"""Apply an explicitly approved source-only release while AWS serves maintenance."""
import fcntl
import hashlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import re
import subprocess
import sys
import tempfile
import zipfile

ROOT = Path('/var/www/maqwi-production')
STATE = Path('/var/lib/maqwi-source-deploy')
APPROVAL = Path('/etc/maqwi/source-release.json')
PREFIXES = ('wp-content/themes/maqwi-organics/', 'wp-content/plugins/maqwi-store-core/')
SUFFIXES = {'.php', '.css', '.js', '.json', '.txt', '.webp', '.png', '.woff'}
LIMIT = 32 * 1024 * 1024


def digest(data):
    return hashlib.sha256(data).hexdigest()


def health(port, path, expected):
    status = subprocess.check_output([
        'curl', '--silent', '--show-error', '--insecure', '--max-time', '12',
        '--connect-to', f'maqwiorganics.com:443:127.0.0.1:{port}',
        '--output', '/dev/null', '--write-out', '%{http_code}',
        f'https://maqwiorganics.com{path}',
    ], text=True)
    if status != expected:
        raise RuntimeError(f'Unexpected HTTP {status} on loopback port {port} path {path}')


def target_for(name):
    path = PurePosixPath(name)
    if (not name.startswith(PREFIXES) or str(path) != name or
            any(part.startswith('.') for part in path.parts) or path.suffix not in SUFFIXES):
        raise ValueError(f'Path outside deployment scope: {name}')
    target = ROOT / name
    if target.resolve(strict=True) != target or not target.is_file():
        raise ValueError(f'Source path must be an existing regular file: {name}')
    return target


def atomic_write(target, data):
    with tempfile.NamedTemporaryFile(dir=target.parent, prefix='.' + target.name, delete=False) as staged:
        stage = Path(staged.name)
        try:
            staged.write(data)
            staged.flush()
            os.fsync(staged.fileno())
            os.fchmod(staged.fileno(), 0o644)
            if target.suffix == '.php':
                subprocess.run(['php', '-l', stage], check=True)
            os.replace(stage, target)
        finally:
            stage.unlink(missing_ok=True)


def apply():
    raw = sys.stdin.buffer.read(LIMIT + 1)
    if not raw or len(raw) > LIMIT:
        raise ValueError('Invalid release archive size')
    approval = json.loads(APPROVAL.read_text())
    commit = approval['commit']
    files = approval['files']
    if not re.fullmatch('[0-9a-f]{40}', commit) or not files:
        raise ValueError('Missing immutable release approval')

    with zipfile.ZipFile(io.BytesIO(raw)) as archive:
        entries = archive.infolist()
        if len(entries) != len(files) + 1 or set(archive.namelist()) != files.keys() | {'_commit'}:
            raise ValueError('Release entries differ from the approved path allowlist')
        if sum(info.file_size for info in entries) > LIMIT or any(info.is_dir() for info in entries):
            raise ValueError('Invalid expanded archive')
        if archive.read('_commit') != commit.encode():
            raise ValueError('Archive commit differs from the approved release')
        updates = {}
        for name, hashes in files.items():
            target = target_for(name)
            old = target.read_bytes()
            new = archive.read(name)
            if digest(old) != hashes['previous_sha256'] or digest(new) != hashes['release_sha256']:
                raise ValueError(f'Baseline or release SHA-256 mismatch: {name}')
            updates[target] = (old, new)

    health(443, '/', '503')
    health(8443, '/', '200')
    backup = Path(tempfile.mkdtemp(prefix=f'{commit}-', dir=STATE))
    for target, (old, _) in updates.items():
        path = backup / target.relative_to(ROOT)
        path.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
        path.write_bytes(old)
    changed = []
    try:
        for target, (_, new) in updates.items():
            atomic_write(target, new)
            changed.append(target)
        subprocess.run(['systemctl', 'reload', 'php8.3-fpm'], check=True)
        health(8443, '/', '200')
        health(8443, '/shop/', '200')
        health(8443, '/wp-cron.php?doing_wp_cron=1', '403')
        health(443, '/', '503')
    except Exception:
        for target in reversed(changed):
            atomic_write(target, updates[target][0])
        subprocess.run(['systemctl', 'reload', 'php8.3-fpm'], check=True)
        raise
    print(f'Applied {commit} with {len(updates)} approved source files')


if __name__ == '__main__':
    if os.geteuid() != 0 or len(sys.argv) != 1:
        raise SystemExit('Expected the restricted AWS deploy command')
    os.umask(0o077)
    STATE.mkdir(mode=0o700, exist_ok=True)
    with (STATE / 'lock').open('a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        apply()
