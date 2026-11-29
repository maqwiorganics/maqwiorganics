"""Replace only the two reviewed readiness files after an exact FTPS comparison."""
import ftplib
import io
import os
from pathlib import Path
import ssl
import sys

from deploy_plugin import BASE, digest, read_remote

FILES = ('business-setup.php', 'mail-transport.php')
CORE_HASH = '443ae784fc2b789730f51a6ba34872ed825c5c77cfd9eb11474c878130f777d2'


def replace(ftp, name, content):
    temporary = '.readiness-' + os.environ['GITHUB_RUN_ID'] + '-' + name + '.tmp'
    ftp.storbinary('STOR ' + BASE + '/' + temporary, io.BytesIO(content))
    try:
        if read_remote(ftp, temporary) != content:
            raise RuntimeError('Temporary upload differs: ' + name)
        ftp.rename(BASE + '/' + temporary, BASE + '/' + name)
    finally:
        try:
            ftp.delete(BASE + '/' + temporary)
        except ftplib.error_perm:
            pass
    if read_remote(ftp, name) != content:
        raise RuntimeError('Live read-back differs: ' + name)


def deploy(ftp, originals, updates):
    attempted = []
    try:
        for name in FILES:
            attempted.append(name)
            replace(ftp, name, updates[name])
    except Exception as error:
        recovery = []
        for name in reversed(attempted):
            try:
                if read_remote(ftp, name) != originals[name]:
                    replace(ftp, name, originals[name])
            except Exception:
                recovery.append(name)
        if recovery:
            raise RuntimeError('Source recovery required for ' + ', '.join(recovery)) from error
        raise


def main(phase):
    if phase not in ('verify', 'apply'):
        raise ValueError('Expected verify or apply')
    originals = {name: (Path('readiness-original') / name).read_bytes() for name in FILES}
    updates = {name: (Path('readiness-release') / name).read_bytes() for name in FILES}
    with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=30) as ftp:
        ftp.connect('ftpupload.net', 21)
        ftp.login('if0_43106867', os.environ['FTP_PASSWORD'])
        ftp.prot_p()
        if digest(read_remote(ftp, 'maqwi-store-core.php')) != CORE_HASH:
            raise RuntimeError('Live Store Core bootstrap changed')
        live = {name: read_remote(ftp, name) for name in FILES}
        if live == updates:
            print('Readiness source already deployed and verified.')
            return
        for name in FILES:
            if live[name] != originals[name]:
                raise RuntimeError('Live source differs from the reviewed baseline: ' + name)
        if phase == 'apply':
            deploy(ftp, originals, updates)
        print('Readiness source verified against the expected files.')


if __name__ == '__main__':
    main(sys.argv[1])
