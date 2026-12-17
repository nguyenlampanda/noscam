"""Run against the extracted recovery package and a copy of the V7 fixture only."""
import hashlib
import os
from pathlib import Path
import shutil
import tempfile
import unittest
from unittest.mock import patch
import release as r


class RecoveryGraph(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        folder = Path(tmp.name).resolve()
        for attr in ['ROOT', 'LIVE']:
            mock = patch.object(r, attr, folder/attr)
            mock.start()
            self.addCleanup(mock.stop)
        shutil.copytree(os.environ['FAST8_PACKAGE'], r.ROOT)
        shutil.copytree(os.environ['FAST8_FIXTURE'], r.LIVE/'frontend')
        patcher = patch.object(r, 'HERE', r.ROOT/'deploy/fast8')
        patcher.start()
        self.addCleanup(patcher.stop)
        self.before = r.manifest(r.ROOT/'ui/baseline.sha256')
        self.after = r.manifest(r.ROOT/'ui/candidate.sha256')
        self.guest = b'401'

    def http(self,*args):
        path = args[-1].split('noscam.vn')[1]
        if path.startswith('/api/'):
            return self.guest
        target = {'/':'index.html','/social-services':'social-services/index.html',
                  '/admin/seo':'spa.html','/my-orders':'spa.html','/wallet':'spa.html'}.get(path,path[1:])
        return (r.LIVE/'frontend'/target).read_bytes()

    def test_acceptance_and_guest(self):
        r.verify_graph()
        r.verify(r.ROOT, r.manifest(r.ROOT/'release.sha256'))
        r.verify(r.LIVE/'frontend',self.before)
        with patch.object(r,'www'), patch.object(r,'run',side_effect=self.http):
            r.install(r.targets())
            r.install({r.SPA:r.ROOT/'ui/spa.html'})
            r.acceptance()
            self.guest=b'200'
            with self.assertRaisesRegex(RuntimeError,'Guest'):
                r.acceptance()

    def test_stale_assets_ignored_missing_lazy_chunk_denied(self):
        assets=r.LIVE/'frontend/assets'
        for name in ['._apple','index-obsolete.js']:
            (assets/name).write_text('stale')
        r.verify(r.LIVE/'frontend',self.before)
        next(assets.glob('AdminSeoPage-*.js')).write_text('drift')
        with self.assertRaisesRegex(RuntimeError,'AdminSeoPage'):
            r.verify(r.LIVE/'frontend',self.before)

    def test_modified_baseline_refused(self):
        (r.ROOT/'ui/baseline.sha256').write_text('')
        with self.assertRaisesRegex(RuntimeError,'Unapproved production graph'):
            r.verify_graph()

    def test_missing_candidate_css(self):
        css=next((r.ROOT/'ui/assets').glob('index-*.css'))
        css.rename(css.with_suffix('.missing'))
        with self.assertRaisesRegex(RuntimeError,'payload'):
            r.verify_graph()


if __name__=='__main__':
    unittest.main(verbosity=2)
