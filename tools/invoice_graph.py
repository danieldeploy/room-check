"""Rebuild a local Graphify index from tracked invoice sources, without runtime data."""
from pathlib import Path
import json
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
SOURCES = ['src/Invoices/*.php', 'src/I18n/Invoice*.php', 'admin/receipt*.php',
           'admin/partials/receipts/*.php', 'cron/invoices.php', 'cron/toconline-reply.php',
           'invoice-runner/receipt-tools/analyse.mjs', 'tests/invoice-receipt*.php', 'tests/invoice-toc*.php']


def main():
    files = subprocess.check_output(['git', 'ls-files', '--', *SOURCES], cwd=ROOT, text=True).splitlines()
    with tempfile.TemporaryDirectory() as work:
        for name in files:
            dest = Path(work, name)
            dest.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(ROOT / name, dest)
        subprocess.run(['graphify', 'update', '.'], cwd=work, check=True)
        graph = json.loads(Path(work, 'graphify-out/graph.json').read_text())
    # PHP templates with top-level calls have no method body for the AST extractor.
    nodes = {n['id']: n for n in graph['nodes']}
    def link(source, token, target, relation):
        path = nodes[source]['source_file']
        lines = (ROOT / path).read_text().splitlines()
        line = next(i for i, s in enumerate(lines, 1) if token in s)
        if target not in nodes:
            raise ValueError(target)
        if not any(e['source'] == source and e['target'] == target for e in graph['links']):
            graph['links'].append(dict(source=source, target=target, relation=relation, weight=1,
                                       confidence='EXTRACTED', source_file=path, source_location=f'L{line}'))
    link('admin_receipts', "'/receipt-history.php'", 'admin_receipt_history', 'includes')
    link('admin_receipt_history', "'/partials/receipts/batch.php'", 'admin_partials_receipts_batch', 'includes')
    for token, name in [('->receiptReviewBatches(', 'receiptReviewBatches'), ('::historyItems(', 'historyItems')]:
        target, = [k for k, n in nodes.items() if n['label'] == f'.{name}()']
        link('admin_receipts', token, target, 'calls')
    graph['graph']['revision'] = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT, text=True).strip()
    out = ROOT / 'graphify-out/invoices/graph.json'
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(json.dumps(graph, ensure_ascii=False))
    print(out, len(nodes), len(graph['links']))


if __name__ == '__main__':
    main()
