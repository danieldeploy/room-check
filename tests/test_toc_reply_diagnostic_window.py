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

    def test_partial_report_on_listing_failure(self):
        from unittest.mock import patch
        import toc_reply_diagnostic as diagnostic
        with patch.dict(os.environ, {'WHM_API_TOKEN':'synthetic-test-only'}), \
             patch('time.time',return_value=audit.START), \
             patch.object(diagnostic,'request_api',return_value={'data':[]}), \
             patch.object(diagnostic.TocMailAPI,'listing',side_effect=ValueError('PRIVATE')), \
             patch.object(audit,'seal',return_value='test') as seal:
            self.assertEqual(1,audit.main())
            report=seal.call_args.args[0][-1]
            self.assertEqual('listing',report['failures'][0][0])
            self.assertNotIn('PRIVATE',str(report))
