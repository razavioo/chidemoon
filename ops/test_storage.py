import os
import tempfile
import time
import unittest
from pathlib import Path
from storage import targets


class StorageTest(unittest.TestCase):
    def test_only_superseded_unmounted_code(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp).resolve()
            (root / 'incoming').mkdir()
            releases = root / 'releases'
            paths = [releases / ('chidemoon-release-' + str(i)) for i in range(5)]
            for i, p in enumerate(paths):
                p.mkdir(parents=True)
                (p / 'compose.yml').touch()
                os.utime(p, (i, i))
            (root / 'current').symlink_to(paths[3])
            (releases / 'chidemoon-release-link').symlink_to(paths[0])
            self.assertEqual(list(targets(root, [paths[0] / 'plugins'], time.time()+1)), [paths[1]])
            self.assertFalse(list(targets(root, [], 0)))
            (root / 'current').unlink()
            with self.assertRaises(FileNotFoundError):
                list(targets(root, [], time.time()))
