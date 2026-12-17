"""Check the exact reviewed scope. No index or worktree writes."""
import hashlib
from pathlib import Path
import re
import subprocess
import sys

base='f41f83b0859af2767103ad25e88154d56f7d84fa'
d=Path('deploy/fast8')
files=set((d/'stage.list').read_text().splitlines())
expected={s.split('  ',1)[1]:s[:64] for s in (d/'application.sha256').read_text().splitlines()}
def git(*args):
    return subprocess.check_output(['git',*args])
def require(ok, message):
    if not ok:
        raise SystemExit(message)
require(sys.argv[1:] in (['worktree'],['index']), 'Use worktree or index')
index=sys.argv[1]=='index'
require(git('rev-parse','HEAD').decode().strip()==base,'Unexpected HEAD')
require(git('branch','--show-current').strip()==b'main','Expected main')
changed=set(git('diff','--cached','--name-only','--no-renames','-z').decode().split('\0'))-{''}
want=files if index else set()
require(changed==want,'Unexpected index difference: '+str(changed ^ want))
require(files==set(expected)|{'deploy/fast8/'+s for s in [
    'backend.list','baseline.sha256','application.sha256','stage.list','check-git.py','package.sh',
    'deploy.sh','rollback.sh','preflight.sh','inventory.php','release.py','test_release.py','approved.sh']},'Unexpected scope')
secrets=re.compile(rb'(?i)(?:gsk_[a-z0-9_-]{20,}|sk-(?:proj-)?[a-z0-9_-]{24,}|AIza[\w-]{30,}|gh[pousr]_[a-z0-9]{24,}|-----BEGIN [A-Z ]*PRIVATE KEY-----|(?:api[_-]?key|password|access_token)[\x22\x27 ]*[:=]>?\s*[\x22\x27][a-z0-9_./+=-]{24,}|Bearer [a-z0-9_.-]{25,})')
for p in sorted(files):
    require(Path(p).is_file() and not Path(p).is_symlink(),p)
    require(not re.search(r'(?:^|/)\.env|backup|\.(?:tgz|zip|sql|db|sqlite|log|pem|bak)$',p,re.I),p)
    raw=Path(p).read_bytes()
    if index:
        require(git('show',':'+p)==raw,'Staged content differs: '+p)
    if p in expected:
        require(hashlib.sha256(raw).hexdigest()==expected[p],'Unreviewed application file: '+p)
    require(b'\0' not in raw and not secrets.search(raw),'Binary or possible secret: '+p)
if index:
    git('diff','--cached','--check')
print('PASS',sys.argv[1],len(files),'allowlisted files, no matching secret patterns')
