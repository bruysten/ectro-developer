"""Public diagnostics exercise real storage without modifying Academy records."""
import base64
import http.cookiejar
import json
import os
from pathlib import Path
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='ectro-diagnostic-') as private:
    env = dict(os.environ, APP_ENV='development', APP_KEY=base64.b64encode(os.urandom(32)).decode(), APP_DATA_DIR=private)
    subprocess.run(['php','-r','require "app/bootstrap.php"; db();'], cwd=ROOT, env=env, check=True)
    database = Path(private)/'app.sqlite'
    with sqlite3.connect(database) as db:
        before = db.execute('SELECT count(*) FROM users').fetchone()
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        port = sock.getsockname()[1]
    server = subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','public','scripts/router.php'],cwd=ROOT,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    base = f'http://127.0.0.1:{port}'
    def client():
        return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def call(opener,path='/test/probe.php',data=None,method=None):
        body=json.dumps(data).encode() if data is not None else None
        req=urllib.request.Request(base+path,data=body,headers={'Content-Type':'application/json'},method=method)
        try:
            response=opener.open(req,timeout=10)
        except urllib.error.HTTPError as error:
            response=error
        return response.status,response.read(),response.headers
    try:
        browser=client()
        for _ in range(50):
            try:
                status,page,headers=call(browser,'/test/')
                break
            except OSError:
                time.sleep(.1)
        assert status==200 and b'noindex' in headers['X-Robots-Tag'].encode()
        assert b'/assets/diagnostics/check.js' in page
        status,body,_=call(browser)
        assert status==200
        probe=json.loads(body)
        assert len(probe['nonce'])==48 and len(probe['assets'])==5
        for asset in probe['assets']:
            import hashlib
            status,content,_=call(browser,asset['url'])
            assert status==200 and hashlib.sha256(content).hexdigest()==asset['sha256']
        assert call(client(),data={'nonce':probe['nonce']})[0]==403, 'Cookie must survive'
        assert call(browser,data={'nonce':'invalid'})[0]==403
        status,body,_=call(browser,data={'nonce':probe['nonce']})
        outcome=json.loads(body)
        assert status==200 and outcome['session'] is True and outcome['server'] is True and outcome['durationMs']>=0, body
        assert not list(Path(private).glob('.diagnostic-*')), 'Disposable database removed'
        assert call(browser,data={'nonce':probe['nonce']})[0]==403, 'Challenge cannot be replayed'
        for _ in range(11):
            _,body,_=call(browser)
            assert call(browser,data={'nonce':json.loads(body)['nonce']})[0]==200
        _,body,_=call(browser)
        assert call(browser,data={'nonce':json.loads(body)['nonce']})[0]==429, 'Repeated work limited'
        assert call(browser,method='DELETE')[0]==405
        assert call(browser,data={'nonce':'x'*600})[0]==413
        with sqlite3.connect(database) as db:
            assert db.execute('SELECT count(*) FROM users').fetchone()==before
        # A missing application database is reported without exposing paths or errors.
        database.rename(Path(private)/'saved.sqlite')
        clean=client()
        _,body,_=call(clean)
        status,body,_=call(clean,data={'nonce':json.loads(body)['nonce']})
        assert status==200 and json.loads(body)['server'] is False
        assert private.encode() not in body
        print('Public check, cookies, replay protection, throttling, asset hashes, temporary storage and failure reporting verified.')
    finally:
        server.terminate()
        server.wait(timeout=10)
