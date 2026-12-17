"""File-only tests. No Laravel, database, system service or network required."""
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import release as r


class Recovery(unittest.TestCase):
    def setUp(self):
        tmp=tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root=Path(tmp.name).resolve()
        for key,path in [('LIVE','live'),('BACK','backups'),('LOCK','lock')]:
            mock=patch.object(r,key,self.root/path)
            mock.start()
            self.addCleanup(mock.stop)
        self.backup=r.BACK/'20261217000000'
        self.paths=['backend/app/new.php','backend/routes/api.php',*r.CACHES,r.SPA]
        for rel in self.paths[1:]+['backend/storage/orders.keep']:
            p=r.LIVE/rel
            p.parent.mkdir(parents=True,exist_ok=True)
            p.write_text('old:'+rel)
            p.chmod(0o640)
        self.bad=self.root/'cannot-bootstrap.php'
        self.bad.write_text('<?php exit(71);')
        for name in ['www','reload_fpm']:
            mocked=patch.object(r,name)
            mocked.start()
            self.addCleanup(mocked.stop)

    def restored(self):
        self.assertFalse((r.LIVE/self.paths[0]).exists())
        for rel in self.paths[1:]+['backend/storage/orders.keep']:
            p=r.LIVE/rel
            self.assertEqual(p.read_text(),'old:'+rel)
            self.assertEqual(p.stat().st_mode & 0o777,0o640)
        self.assertTrue((self.backup/'rolled-back').exists())

    def inject(self,count,error):
        def activate(*args):
            for rel in self.paths[:count]:
                r.atomic(self.bad,r.LIVE/rel)
            raise error
        with patch.object(r,'activate',activate),patch.object(r.signal,'signal'),r.exclusive():
            with self.assertRaises(type(error)):
                r.transaction(self.backup,self.paths,{})
        self.restored()

    def test_partial_files(self):
        self.inject(2,InterruptedError())

    def test_between_cache_swaps(self):
        self.inject(3,RuntimeError('second move'))

    def test_command_failed(self):
        self.inject(5,subprocess.CalledProcessError(1,'candidate'))

    def test_manual_recovery_after_broken_php(self):
        r.snapshot(self.backup,self.paths)
        for rel in self.paths:
            r.atomic(self.bad,r.LIVE/rel)
        self.assertEqual(subprocess.run(['php',str(r.LIVE/self.paths[1])]).returncode,71)
        (r.BACK/'latest').write_text(self.backup.name)
        with patch.object(r.os,'geteuid',return_value=0),patch.object(r.os,'umask'),patch.object(sys,'argv',['release.py','rollback',str(self.backup),'--confirm']),patch.object(r,'run',side_effect=AssertionError('unexpected command')):
            r.main()
        self.restored()

    def test_lock_contention(self):
        with r.exclusive(),self.assertRaises(BlockingIOError),r.exclusive():
            self.fail()

    def test_candidate_failure_before_live_cache_swap(self):
        r.snapshot(self.backup,self.paths)
        def failing_www(*argv,**kw):
            if argv[-1]=='config:cache':
                config=Path(argv[1].split('=',1)[1])
                self.assertNotEqual(config,r.LIVE/r.CONFIG)
                config.write_text('candidate')
            if argv[-1]=='route:cache':
                raise RuntimeError('route cache candidate failed')
        with patch.object(r,'targets',return_value={}),patch.object(r,'www',side_effect=failing_www),patch.object(r.shutil,'chown'):
            with self.assertRaisesRegex(RuntimeError,'candidate failed'):
                r.activate(self.backup,{})
        for rel in r.CACHES:
            self.assertEqual((r.LIVE/rel).read_text(),'old:'+rel)

    def test_interrupted_manual_recovery_uses_pending(self):
        r.snapshot(self.backup,self.paths)
        (r.BACK/'pending').write_text(self.backup.name)
        r.atomic(self.bad,r.LIVE/r.CONFIG)
        with patch.object(r.os,'geteuid',return_value=0),patch.object(r.os,'umask'),patch.object(sys,'argv',['release.py','rollback',str(self.backup),'--confirm']):
            r.main()
        self.assertFalse((r.BACK/'pending').exists())
        self.restored()

    def test_corrupt_backup_refused(self):
        r.snapshot(self.backup,self.paths)
        (self.backup/'before'/r.ROUTES).write_text('corrupt')
        with self.assertRaisesRegex(RuntimeError,'routes-v7'):
            r.recover(self.backup)

    def test_mismatch_reports_all_files(self):
        with self.assertRaisesRegex(RuntimeError,'config.php.*routes-v7.php'):
            r.verify(r.LIVE,dict.fromkeys(r.CACHES,'bad'))


if __name__=='__main__':
    unittest.main(verbosity=2)
