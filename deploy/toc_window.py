"""One-off WHM read audit. Only encrypted classifications and ephemeral joins leave memory."""
import base64
import hashlib
import hmac
import json
import re
import subprocess
import tempfile
import zlib

START = 1794953880  # 2026-11-17 22:18 UTC
END = START + 3600
EXPIRES = 1798977600  # 2027-01-03 12:00 UTC
CERT = b"""-----BEGIN CERTIFICATE-----
MIIEHzCCAoegAwIBAgIUCWDmo0fXyumRuzoZIddjVBwqSR4wDQYJKoZIhvcNAQEL
BQAwHzEdMBsGA1UEAwwUVGVtcG9yYXJ5IHJlYWQgYXVkaXQwHhcNMjcwMTAxMjAx
MTU4WhcNMjcwMTA4MjAxMTU4WjAfMR0wGwYDVQQDDBRUZW1wb3JhcnkgcmVhZCBh
dWRpdDCCAaIwDQYJKoZIhvcNAQEBBQADggGPADCCAYoCggGBANWldCEr50VMqlIU
ETA/ri30yE2WqD9m0c1qgOJcpXuOFt9iK27n4MvFtna0gv6Mo2uWfBJhsDIRN4P7
WJJtf7M27xiDZ7X3l78bHJUIyj7NcVBtzYlR8YWo9ZGVkkFGI6Qt3st4i1U2Ev36
cGbjWvdXek06d9gwlgv6AHfIy3ojOHsUJ1XZyH7N9PtasiYxlCpzJrgNylVdc4xn
STAiie+O4yysHoPlTK6tUuqYiCc+m2DUHjo9bJLQVr2TAe+1Mttl5e/BC5LTozj4
fCleOqCkVrV61Mxg88MJQWmdP//LbnGKEGUpFfnUvC8npAmkvWtMj4f+2Qf1DHpN
jUOepY0WS/iABS0hbitKYv6NY2jxOnRRZkAk+VWB3Uwq7o3MrIrBharjvngsB/J+
HmVuBAV9fmTHvq8ZW/lk7Wbd6HX0c3VOqtScGSg6gie8dHtk5/WdsP6BNond4vtA
HpL7P7sybNVrk8Gg9jysLOs8zPuzzq2JMdTEshF+25c9eXD9lwIDAQABo1MwUTAd
BgNVHQ4EFgQUm7yOnKTTVU4/3UekAUoUUO2l1+swHwYDVR0jBBgwFoAUm7yOnKTT
VU4/3UekAUoUUO2l1+swDwYDVR0TAQH/BAUwAwEB/zANBgkqhkiG9w0BAQsFAAOC
AYEAzmgPv9Xl2IvXFAeKlp0pjL1UZKhXWrUaVuOyP6F3onR4es8dKuorx9x7LaBX
xVPjpwewsHjSNhpywOy9cVRLOeKQ41rCXNeLRRGvIGGqbnSW47DigCiJM7e/vwbr
s49UsYg/nsKwNjiGlkI/oLeKSehpbHjlVuM37fwNyNrBhTC6COVh4UG97WhGruDn
rKAn6n7GRoNyT/WG97gEho6/5Md8euZ0rVXfAw0J+p0z7RrTaZv/cvtdcjUH9BEQ
ZH6UqV40FCmnxDDCKza/Q+ifxPWJMMnc1Gv+vXhTJLwSiiO4Rzg5qPxPn75xvS88
JBtDaSDJZqa2mYPvGk0lRIW59smFcglFHWT1coUHQ5jpRyNctKc/YUGspG6PVMiW
vdtmFwOrXRq4rDsTyJXDiPByrYU39b6kyNBKZjDnNPjmjaBjI0KlHclZQlFnSFUg
fk9U5sY1BG1XoEFPuOre9euHzszofzYHN4TH7p88ttWuxqZndlkw1LYGr7aygbVC
zE/p
-----END CERTIFICATE-----
"""


def tag(key, value):
    return hmac.new(key, re.sub(r'\s+', '', value.upper()).encode(), hashlib.sha256).hexdigest()[:32]


def transport(records):
    events = []
    for row in records:
        if not isinstance(row, dict):
            continue
        stamp = str(row.get('actionunixtime', ''))
        if not stamp.isdigit() or not START <= int(stamp) < END:
            continue
        if not re.fullmatch(r'[0-9]{9}@my\.toconline\.pt', str(row.get('recipient', '')), re.I):
            continue
        state = row.get('type')
        events.append([int(stamp), state if state in ('success','failure','defer','inprogress') else 'unknown'])
    return sorted(events)


REASON = 'Foram recusados os seguintes ficheiros por não pertencerem à sua empresa:'


def refusal_fields(text, key):
    # Return only typed evidence, never arbitrary mail text or a complete filename.
    normalized = ' '.join(text.split())
    _, matched, tail = normalized.partition(REASON)
    if not matched:
        return None
    section = re.split(r'(?:Ficheiros |Foram recusados |Com os melhores |Cumprimentos|Esta mensagem )', tail, 1)[0][:1200]
    return {
        'heading': matched,
        'receipt_ids': [tag(key, x) for x in re.findall(r'(?i)receipt[-_]([a-f0-9]{64})\.pdf', section)],
        'pdf_count': section.lower().count('.pdf'),
        'labels': [x for x in ('Ficheiro:', 'Fornecedor NIF:', 'Fornecedor:', 'e-Fatura:', 'Fatura de compra:') if x in section],
        'identifiers': [tag(key,x) for x in re.findall(r'[\w./-]+',section) if any(c.isdigit() for c in x)],
        'only_file': bool(re.fullmatch(r'(?i)[\s•→-]*(?:Ficheiro:\s*)?receipt[-_][a-f0-9]{64}\.pdf\s*',section)),
        'layout': re.sub(r'[\w.Á-ÿ/-]+', 'x',section)[:130],
    }


def classify(raw, key):
    program = """require 'src/Invoices/InvoiceTocPipe.php';
    $raw=stream_get_contents(STDIN);
    $p=InvoiceTocPipe::parseMessage($raw);
    echo $p['text'];"""
    text = subprocess.run(['php','-d','display_errors=0','-r',program], input=raw,
                          stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, timeout=15, check=True).stdout.decode()
    return refusal_fields(text, key)


def seal(report):
    with tempfile.NamedTemporaryFile() as cert:
        cert.write(CERT)
        cert.flush()
        result = subprocess.run(['openssl','cms','-encrypt','-binary','-outform','DER',
                                 '-aes-256-gcm',cert.name], check=True, stderr=subprocess.DEVNULL,
                                input=zlib.compress(json.dumps(report).encode()),stdout=subprocess.PIPE)
    return base64.b64encode(result.stdout).decode('ascii')


def main():
    """Observe the existing read-only inspection, never install a filter or invoke a worker."""
    import os
    import time
    import email.utils
    from unittest.mock import patch
    import toc_reply_diagnostic as diagnostic

    if not START <= time.time() < EXPIRES:
        return 0
    key = os.urandom(32)
    events = []
    original = diagnostic.message_shape

    def observe(raw):
        try:
            shape = original(raw)
            if not shape:
                return None
            headers = diagnostic.BytesParser(policy=diagnostic.email.policy.default).parsebytes(raw, headersonly=True)
            stamp = int(email.utils.parsedate_to_datetime(headers['Date']).timestamp())
            if START <= stamp < END:
                detail = None
                if len(raw) <= diagnostic.MAX_BYTES and shape.get('kind') != 'delivery_failure':
                    detail = classify(raw, key)
                if detail:
                    events.append([stamp,shape,detail])
        except Exception:
            events.append([0,'unparsed'])
        return None

    failures = []
    def failed(stage, exc):
        code = str(exc)
        if code not in {'directory_required','response_size','whm_read_failed','mail_read_failed',
                        'invalid_listing','listing_size','invalid_content','invalid_name',
                        'folder_limit','api_request_failed','legacy_api_failed'}:
            code = type(exc).__name__
        failures.append([stage,code,getattr(exc,'code',None) if isinstance(getattr(exc,'code',None),int) else None])

    class WindowMail(diagnostic.TocMailAPI):
        def listing(self, directory):
            try:
                result = super().listing(directory)
                if directory.endswith(('/cur','/new')):
                    return [r for r in result if r.get('type')=='file'
                            and START <= float(r.get('mtime',0)) < END]
                return [r for r in result if r.get('type')=='dir']
            except Exception as exc:
                failed('listing',exc)
                return []

        def call(self, function, **params):
            if function != 'get_file_content':
                return super().call(function,**params)
            try:
                value = super().call(function,**params)
                if isinstance(value,list) and len(value)==1:
                    value=value[0]
                if not isinstance(value,dict) or not isinstance(value.get('content'),str):
                    raise ValueError()
                value['content'].encode('latin-1')
                return value
            except Exception as exc:
                failed('message',exc)
                return {'content':''}

    report = {}
    try:
        # Adjust only the inspector's relative three-day cutoff. Keep real TLS and DKIM clocks.
        from types import SimpleNamespace
        clock = SimpleNamespace(time=lambda: START + 3*86400)
        with patch.object(diagnostic, 'time', clock), patch.object(diagnostic, 'message_shape', observe):
            report = WindowMail().inspect_replies()
    except Exception as exc:
        failed('mailbox',exc)
    report['failures'] = failures[:20]
    sealed = seal([key.hex(),events,report])
    for i in range(0,len(sealed),900):
        print('SEALED-AUDIT',i,sealed[i:i+900],flush=True)
    return 1 if failures else 0


if __name__ == '__main__':
    raise SystemExit(main())
