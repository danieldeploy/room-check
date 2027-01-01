import os
import pathlib
import sys
import unittest

sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]/'deploy'))
import toc_window as audit


class Window(unittest.TestCase):
    def test_isolation(self):
        row=dict(recipient='123456789@my.toconline.pt',type='success',actionunixtime=audit.START)
        self.assertEqual([[audit.START,'success']],audit.transport([
            row,dict(row,recipient='unrelated'),dict(row,actionunixtime=audit.END)]))
        self.assertNotEqual(audit.tag(os.urandom(32),'private'),audit.tag(os.urandom(32),'private'))
        self.assertNotIn('private',audit.seal(['private']))
