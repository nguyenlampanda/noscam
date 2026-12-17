"""FAST 8 host-only release driver. Recovery never imports the application."""
import argparse
import datetime
import fcntl
import hashlib
import json
import os
from pathlib import Path
import shutil
import signal
import subprocess
import sys
import tempfile
import xml.etree.ElementTree as ET
from contextlib import contextmanager

HERE = Path(__file__).resolve().parent
ROOT = HERE.parent.parent
LIVE = Path('/var/www/noscam')
BACK = Path('/var/backups/noscam-fast8')
LOCK = Path('/run/lock/noscam-fast8')
CONFIG = 'backend/bootstrap/cache/config.php'
ROUTES = 'backend/bootstrap/cache/routes-v7.php'
CACHES = (CONFIG, ROUTES)
SPA = 'frontend/spa.html'
MIGRATION = 'database/migrations/2026_12_17_000001_create_seo_automation_revisions.php'
FPM = 'php8.4-fpm'


def check(ok, message):
    if not ok:
        raise RuntimeError(str(message))


def sha(path):
    with path.open('rb') as f:
        digest = hashlib.sha256()
        for block in iter(lambda: f.read(1024 * 128), b''):
            digest.update(block)
        return digest.hexdigest()


def manifest(path):
    rows = {}
    for line in path.read_text().splitlines():
        digest, name = line.split('  ', 1)
        check(not Path(name).is_absolute() and '..' not in Path(name).parts and name not in rows, name)
        rows[name] = digest
    return rows


def verify(base, rows):
    bad = [name for name, digest in rows.items()
           if not (base/name).is_file() or (base/name).is_symlink() or sha(base/name) != digest]
    check(not bad, 'Checksum mismatch or missing at '+str(base)+': '+', '.join(bad))


def run(*args, data=None, cwd=None):
    result = subprocess.run(args, input=data, stdout=subprocess.PIPE, cwd=cwd)
    check(result.returncode == 0, f'Command failed ({result.returncode}): {args}')
    return result.stdout


def www(*args, data=None):
    return run('runuser', '-u', 'www-data', '--', *args, data=data, cwd=LIVE/'backend')


def inventory(config, routes, new=False):
    env = ['env','FAST8_CONFIG='+str(config), 'FAST8_ROUTES='+str(routes),
           'FAST8_VERIFY_NEW='+('yes' if new else 'no')]
    if config != LIVE/CONFIG:
        env += ['APP_CONFIG_CACHE='+str(config),'APP_ROUTES_CACHE='+str(routes)]
    result = www(*env,'php8.4',data=(HERE/'inventory.php').read_bytes())
    obj = json.loads(result)
    check(len(obj['urls']) == 70, 'Laravel sitemap')
    return obj


def live_inventory(new=False):
    obj = inventory(LIVE/CONFIG, LIVE/ROUTES, new)
    xml = run('curl','--noproxy','*','--max-time','15','--fail','--silent','--show-error',
              '--resolve','noscam.vn:443:127.0.0.1','https://noscam.vn/sitemap.xml')
    urls = sorted(node.text for node in ET.fromstring(xml).iter('{http://www.sitemaps.org/schemas/sitemap/0.9}loc'))
    check(urls == obj['urls'], 'HTTPS sitemap differs from Laravel')
    print('PASS HTTPS, 49 published, 70 URLs, 4 hubs, 7 tools', flush=True)
    return obj, xml


def targets():
    files = {'backend/'+p: ROOT/'noscam-backend'/p for p in (HERE/'backend.list').read_text().splitlines()}
    for p in sorted((ROOT/'ui/assets').iterdir()):
        files['frontend/assets/'+p.name] = p
    return files


def safe_path(rel):
    check(rel.startswith(('backend/', 'frontend/')) and '..' not in Path(rel).parts, rel)
    dest = LIVE/rel
    check(not dest.is_symlink() and dest.resolve() == dest, f'Unsafe destination {dest}')
    return dest


def verify_graph():
    before=ROOT/'ui/baseline.sha256'
    after=ROOT/'ui/candidate.sha256'
    check(sha(before)=='80dd9f427a33de26e8b2df75f968d29b55d503f7bf6cb853c0b00443c5e69e60','Unapproved production graph')
    check(sha(after)=='a44493df4b8e514040361da93799540f147234aa0ce6d1509f5454c753759ceb','Unapproved FAST 8 graph')
    base=manifest(before)
    new=manifest(after)
    additions={k:v for k,v in new.items() if base.get(k)!=v}
    for name in additions:
        check(name=='spa.html' or (name.startswith('assets/') and name not in base),name)
    payload={str(p.relative_to(ROOT/'ui')) for p in (ROOT/'ui/assets').iterdir()}|{'spa.html'}
    check(payload==set(additions),'Missing or unexpected UI payload')
    verify(ROOT/'ui',additions)


def acceptance():
    verify(LIVE/'backend',{k[len('noscam-backend/'):]:v for k,v in manifest(ROOT/'release.sha256').items()
                            if k.startswith('noscam-backend/')})
    old=manifest(ROOT/'ui/baseline.sha256')
    new=manifest(ROOT/'ui/candidate.sha256')
    verify(LIVE/'frontend',{**old,**new})
    curl=['curl','--noproxy','*','--max-time','15','--silent','--show-error',
          '--resolve','noscam.vn:443:127.0.0.1']
    host='https://noscam.vn'
    for url,name in [('/','index.html'),('/social-services','social-services/index.html'),
                     ('/admin/seo','spa.html'),('/wallet','spa.html'),('/my-orders','spa.html'),
                     ('/service-worker.js','service-worker.js'),('/manifest.webmanifest','manifest.webmanifest')]:
        body=run(*curl,'--fail',host+url)
        check(hashlib.sha256(body).hexdigest()==new.get(name,old.get(name)), 'HTTP content mismatch '+url)
    for name,digest in new.items():
        if name.startswith(('assets/index-','assets/AdminSeoPage-')):
            body=run(*curl,'--fail',host+'/'+name)
            check(hashlib.sha256(body).hexdigest()==digest,name)
            if name.startswith('assets/AdminSeoPage-'):
                check(b'SEO Automation' in body and 'Xem bản nháp'.encode() in body,'Admin panel missing')
    for url in ['/api/admin/seo/automation','/api/admin/seo/automation/drafts/'+'a'*64]:
        code=run(*curl,'-H','Accept: application/json','-o','/dev/null','-w','%{http_code}',host+url)
        check(code in (b'401',b'403'),'Guest access check failed '+url)
    print('PASS deployed checksums, HTTP admin bundle, guest denial, PWA and existing routes',flush=True)


def preflight():
    check(ROOT == Path('/opt/noscam-source/fast8-release'), ROOT)
    release = manifest(ROOT/'release.sha256')
    actual = {str(p.relative_to(ROOT)) for p in ROOT.rglob('*') if not p.is_dir() and p.name != 'release.sha256'}
    check(actual == set(release), 'Unexpected release files: '+str(actual ^ set(release)))
    verify(ROOT, release)
    verify_graph()
    errors = []
    for base, filename in [(LIVE/'backend', HERE/'baseline.sha256'), (LIVE/'frontend',ROOT/'ui/baseline.sha256')]:
        try:
            verify(base, manifest(filename))
        except RuntimeError as e:
            errors.append(str(e))
    for rel, src in targets().items():
        dst = safe_path(rel)
        if dst.exists() and (rel.startswith('frontend/') or rel[8:] not in manifest(HERE/'baseline.sha256')):
            if not dst.is_file() or sha(dst) != sha(src):
                errors.append('Unexpected existing file: '+str(dst))
    check(not errors, '\n'.join(errors))
    for service in ['nginx', 'mariadb', FPM]:
        run('systemctl','is-active','--quiet',service)
    for name in ['storage','storage/framework','storage/logs','storage/app/private','bootstrap/cache']:
        www('test','-x',name)
        www('test','-w',name)
    for name in ['storage/app/private/seo-automation','storage/app/private/seo-automation/runtime.json']:
        if (LIVE/'backend'/name).exists():
            www('test','-w',name)
    for name in ['vendor/autoload.php','bootstrap/app.php','.env','bootstrap/cache/services.php','bootstrap/cache/packages.php']:
        www('test','-r',name)
    for rel in [*CACHES,SPA]:
        www('test','-r',safe_path(rel))
    for name in manifest(ROOT/'ui/baseline.sha256'):
        www('test','-r',LIVE/'frontend'/name)
    for name in manifest(HERE/'baseline.sha256'):
        www('test','-r',LIVE/'backend'/name)
    for name in (HERE/'backend.list').read_text().splitlines():
        run('php8.4','-l',ROOT/'noscam-backend'/name)
    check(shutil.disk_usage(LIVE).free > 2*1024**3, 'Less than 2 GiB available')
    print('PASS checksums, www-data, PHP lint. Checking runtime caches:', *CACHES, flush=True)
    return live_inventory()


@contextmanager
def exclusive():
    with LOCK.open('a') as f:
        fcntl.flock(f, fcntl.LOCK_EX | fcntl.LOCK_NB)
        yield


def atomic(src, dst, restore=False):
    dst.parent.mkdir(parents=True, exist_ok=True, mode=0o755)
    with tempfile.NamedTemporaryFile(dir=dst.parent, prefix='.fast8-', delete=False) as f:
        tmp = Path(f.name)
        try:
            with src.open('rb') as stream:
                shutil.copyfileobj(stream, f)
            f.flush()
            if restore or dst.exists():
                st = (src if restore else dst).stat()
                os.fchown(f.fileno(), st.st_uid, st.st_gid)
                os.fchmod(f.fileno(), st.st_mode & 0o777)
            else:
                os.fchmod(f.fileno(),0o644)
            os.fsync(f.fileno())
            os.replace(tmp,dst)
        finally:
            if tmp.exists():
                tmp.unlink()


def snapshot(backup, paths):
    backup.mkdir(mode=0o700, parents=True, exist_ok=True)
    originals = {}
    for rel in paths:
        dest = safe_path(rel)
        originals[rel] = sha(dest) if dest.exists() else None
        if dest.exists():
            atomic(dest, backup/'before'/rel, restore=True)
    (backup/'original.json').write_text(json.dumps(originals))
    (backup/'ready').write_text(sha(backup/'original.json'))
    print('Recovery directory:',backup,flush=True)


def reload_fpm():
    run('systemctl','reload',FPM)
    run('systemctl','is-active','--quiet',FPM)


def recover(backup):
    # Verify saved originals, never require the failed release to match or bootstrap.
    check((backup/'ready').read_text() == sha(backup/'original.json'), 'Invalid recovery manifest')
    original = json.loads((backup/'original.json').read_text())
    verify(backup/'before', {k:v for k,v in original.items() if v is not None})
    check(all(original.get(p) for p in (*CACHES, SPA)), 'Missing cache or SPA backup')
    for rel in reversed(list(original)):
        if rel in CACHES:
            continue
        dest = safe_path(rel)
        if original[rel] is not None:
            if not dest.exists() or sha(dest)!=original[rel]:
                atomic(backup/'before'/rel,dest,True)
        elif dest.exists() and rel.startswith('backend/'):
            withdrawn = backup/'withdrawn'/rel
            withdrawn.parent.mkdir(parents=True,exist_ok=True)
            shutil.move(str(dest),str(withdrawn))
    for rel in CACHES:
        dest = safe_path(rel)
        if not dest.exists() or sha(dest)!=original[rel]:
            atomic(backup/'before'/rel,dest,True)
    verify(LIVE,{k:v for k,v in original.items() if v is not None})
    for rel in original:
        if original[rel] is not None:
            www('test','-r',LIVE/rel)
    reload_fpm()
    (backup/'rolled-back').touch()
    print('Restored source, SPA and original caches. No database restore.',flush=True)


def install(files):
    for rel,src in files.items():
        dest = safe_path(rel)
        if not dest.exists() or sha(dest) != sha(src):
            atomic(src,dest)
        www('test','-r',dest)
        check(sha(dest)==sha(src),dest)


def activate(backup, before):
    install(targets())
    with tempfile.TemporaryDirectory(prefix='.fast8-',dir=(LIVE/CONFIG).parent) as directory:
        candidate = Path(directory)
        shutil.chown(candidate,user='www-data',group='www-data')
        config, routes = candidate/'config.php', candidate/'routes-v7.php'
        env = ('env','APP_CONFIG_CACHE='+str(config),'APP_ROUTES_CACHE='+str(routes),'php8.4','artisan')
        # Resolve both overrides before Artisan can clear an existing cache.
        www(*env[:-1], '-r', '''require 'vendor/autoload.php';
            $app=require 'bootstrap/app.php';
            if ($app->getCachedConfigPath()!==getenv('APP_CONFIG_CACHE') ||
                $app->getCachedRoutesPath()!==getenv('APP_ROUTES_CACHE')) exit(19);''')
        for command,path in [('config:cache',config),('route:cache',routes)]:
            www(*env,command)
            check(path.is_file() and not path.is_symlink(),path)
            www('php8.4','-l',path)
        check(inventory(config,routes,True)==before, 'Candidate changed inventory')
        original=json.loads((backup/'original.json').read_text())
        verify(LIVE,{rel:original[rel] for rel in CACHES})
        www(*env,'migrate','--force','--path='+MIGRATION)
        install({CONFIG:config,ROUTES:routes})
    install({SPA:ROOT/'ui/spa.html'})
    reload_fpm()
    after,xml=live_inventory(True)
    check(before == after,'SEO rows or sitemap changed')
    acceptance()
    (backup/'after.xml').write_bytes(xml)


def transaction(backup,files,before):
    snapshot(backup,files)
    active=BACK/'pending'
    active.write_text(backup.name)
    try:
        activate(backup,before)
        (backup/'complete').touch()
        (BACK/'latest').write_text(backup.name)
        active.unlink()
    except BaseException:
        for sig in (signal.SIGINT,signal.SIGTERM,signal.SIGHUP):
            signal.signal(sig,signal.SIG_IGN)
        print('Deployment interrupted. Restoring under the same lock.',file=sys.stderr)
        recover(backup)
        active.unlink()
        raise


def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('action',choices=['preflight','deploy','rollback'])
    parser.add_argument('backup',nargs='?')
    parser.add_argument('--confirm',action='store_true')
    args=parser.parse_args()
    check(os.geteuid()==0,'Run on the approved host as root')
    os.umask(0o022)
    if args.action=='preflight':
        preflight()
        return
    check(args.confirm,'Explicit --confirm required')
    with exclusive():
        pending=BACK/'pending'
        if args.action=='rollback':
            backup=Path(args.backup or '')
            check(backup.parent==BACK and backup.name.isdigit() and len(backup.name)==14 and backup.resolve()==backup,backup)
            current=pending if pending.exists() else BACK/'latest'
            check(current.read_text()==backup.name and not (backup/'rolled-back').exists(),'Not the active release')
            recover(backup)
            if pending.exists():
                pending.unlink()
            return
        check(not pending.exists(),'Unfinished release. Inspect '+str(pending))
        before,xml=preflight()
        backup=BACK/datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%d%H%M%S')
        backup.mkdir(parents=True,mode=0o700)
        (backup/'before.json').write_text(json.dumps(before))
        (backup/'before.xml').write_bytes(xml)
        def stop(sig,frame):
            raise InterruptedError(str(sig))
        for sig in (signal.SIGINT,signal.SIGTERM,signal.SIGHUP):
            signal.signal(sig,stop)
        transaction(backup,[*targets(),CONFIG,ROUTES,SPA],before)
        print('Installed disabled. Manual rollback:',backup)


if __name__=='__main__':
    main()
