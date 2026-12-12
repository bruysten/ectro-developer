"""Exercise the invitation handoff and published report using real Academy sessions."""
import base64
import http.cookiejar
import json
import os
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
SEED = r'''
require 'app/team-check.php';
$ids = [];
foreach (['teacher','outsider','learner0','learner1','learner2','learner3','learner4'] as $name) {
    $ids[$name] = id();
    query('INSERT INTO users(id,name,email,password,role,created_at) VALUES(?,?,?,?,?,?)',
        [$ids[$name],$name,$name.'@team.example.test',password_hash('synthetic-team-password',PASSWORD_DEFAULT),$name==='teacher'?'teacher':'user',now()]);
}
$group = id();
query('INSERT INTO groups(id,name,created_at) VALUES(?,?,?)',[$group,'Demo Team',now()]);
foreach (array_diff_key($ids,['outsider'=>true]) as $uid) query('INSERT INTO group_members VALUES(?,?)',[$group,$uid]);
$teacher = one('SELECT * FROM users WHERE id=?',[$ids['teacher']]);
$round = teamCheckCreate($teacher,$group,'HTTP Team Check','en');
$tokens = [];
$mail = ['enabled'=>true,'api_key'=>'fake','api_secret'=>'fake','sender_email'=>'academy@example.test','sender_name'=>'Academy','app_url'=>'https://academy.example.test'];
teamCheckMailBatch($teacher,$round,$mail,function (array $payload) use (&$tokens): array {
    $messages = [];
    foreach ($payload['Messages'] as $message) {
        $email = $message['To'][0]['Email'];
        preg_match('/#invite=([a-f0-9]{64})/', $message['TextPart'],$matches);
        $tokens[strstr($email,'@',true)] = $matches[1];
        $messages[] = ['Status'=>'success','To'=>[['Email'=>$email]]];
    }
    return [200,json_encode(['Messages'=>$messages])];
});
$prior=id();
query('INSERT INTO team_check_rounds(id,group_id,owner_id,title,language,state,created_at,result) VALUES(?,?,?,?,?,?,?,?)',
      [$prior,$group,$teacher['id'],'Prior group assessment','en','published',now(),json_encode(['team_direction'=>'many'])]);
echo json_encode(['round'=>$round,'prior'=>$prior,'tokens'=>$tokens,'criteria'=>array_keys(checkCatalogue(true,'team')['criteria'])]);
'''


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Client:
    def __init__(self, base):
        self.base = base
        self.csrf = ''
        self.opener = urllib.request.build_opener(NoRedirect(), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def request(self, path, *, fields=None, payload=None):
        data = headers = None
        if fields is not None:
            data = urllib.parse.urlencode(fields).encode()
            headers = {'Content-Type': 'application/x-www-form-urlencoded'}
        if payload is not None:
            data = json.dumps(payload).encode()
            headers = {'Content-Type': 'application/json', 'X-CSRF-Token': self.csrf}
        request = urllib.request.Request(self.base+path, data=data, headers=headers or {})
        try:
            reply = self.opener.open(request,timeout=10)
        except urllib.error.HTTPError as error:
            reply = error
        with reply:
            return reply.code, reply.headers, reply.read().decode()

    def bootstrap(self):
        status, _, text = self.request('/api/?action=bootstrap')
        assert status == 200, text
        self.csrf = json.loads(text)['csrf']

    def login(self, name, resume=False):
        self.bootstrap()
        status, _, text = self.request('/api/?action=login', payload={
            'email': f'{name}@team.example.test', 'password': 'synthetic-team-password',
            'portal': 'user', 'resume_team_check': resume,
        })
        assert status == 200, text
        self.csrf = json.loads(text)['csrf']

    def form(self, path, action, **fields):
        return self.request(path, fields={'csrf': self.csrf, 'action': action, **fields})


with tempfile.TemporaryDirectory(prefix='ectro-team-check-http-') as private:
    env = {**os.environ, 'APP_DATA_DIR': private, 'APP_ENV': 'development', 'APP_KEY': base64.b64encode(os.urandom(32)).decode()}
    fixture = json.loads(subprocess.check_output(['php','-r',SEED], cwd=ROOT, env=env))
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0))
        port = sock.getsockname()[1]
    base = f'http://127.0.0.1:{port}'
    join = '/teamcheck/?lang=en&join=1&resume=1'
    view = '/teamcheck/?lang=en&round='+fixture['round']
    check = '/readiness/?lang=en&group=1&round='+fixture['round']
    with open(Path(private)/'server.log','w') as log:
        server = subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t','public','scripts/router.php'], cwd=ROOT, env=env, stdout=log, stderr=log)
        try:
            teacher = Client(base)
            for _ in range(100):
                try:
                    teacher.bootstrap()
                    break
                except urllib.error.URLError:
                    time.sleep(.03)
            teacher.login('teacher')
            code, headers, body = teacher.request(view)
            assert code == 200 and 'no-store' in headers['Cache-Control'] and 'Invitations by email' in body
            assert 'learner0@team.example.test' not in body and 'Teamauswertung' not in body
            assert teacher.form(view,'publish',round=fixture['round'])[0] == 409

            outsider = Client(base)
            outsider.login('outsider')
            assert outsider.form(join,'stage',invite=fixture['tokens']['learner0'])[0] == 303
            assert outsider.form(join,'accept')[0] == 403
            assert outsider.request(view)[0] == 404
            assert outsider.form(view,'close',round=fixture['round'])[0] == 403

            for i, (name, token) in enumerate(fixture['tokens'].items()):
                participant = Client(base)
                code, headers, body = participant.request('/teamcheck/?lang=en&join=1')
                assert code == 200 and 'Set-Cookie' not in headers and 'data-tc-invite' in body
                participant.bootstrap()
                assert participant.request(join,fields={'action':'stage','csrf':'forged','invite':token})[0] == 403
                assert participant.form(join,'stage',invite=token)[0] == 303
                assert 'Sign in to the Academy' in participant.request(join)[2]
                participant.login(name,resume=True)
                assert f'{name}@team.example.test' in participant.request(join)[2]
                code, headers, _ = participant.form(join,'accept')
                assert code == 303 and fixture['round'] in headers['Location']
                code,_,body = participant.request(check)
                assert code == 200 and 'HTTP Team Check' in body
                answers = dict.fromkeys(fixture['criteria'],'unknown')
                answers[fixture['criteria'][0]] = 'yes' if i<2 else 'no'
                payload = {'round':fixture['round'], 'share':False, 'answers':answers}
                assert participant.request(check,payload=payload)[0] == 403
                payload['share'] = True
                assert participant.request('/readiness/?lang=en',payload=payload)[0] == 400
                code,_,body = participant.request(check,payload=payload)
                assert code == 200 and json.loads(body)['submitted'] is True
                assert participant.request(check,payload=payload)[0] == 403
                assert participant.request(view)[0] == 404

            assert teacher.form(view,'close',round=fixture['round'])[0] == 303
            assert 'Team report' not in teacher.request(view)[2]
            assert teacher.form(view,'publish',round=fixture['round'])[0] == 303
            code,_,body = participant.request(view)
            assert code == 200 and 'Team report' in body and 'Confirmed less often' in body and 'Protected' in body
            assert outsider.request(view)[0] == 404
            compare = view + '&compare=' + fixture['prior']
            assert 'tc-other' in teacher.request(compare)[2]
            assert 'Prior group assessment' not in participant.request(compare)[2]
            assert 'tc-other' not in participant.request(compare)[2]
            assert outsider.request(compare)[0] == 404
            print('Team Lab HTTP: invitation handoff, CSRF, account binding, explicit share, one submission, protected publication and outsider denial verified.')
        finally:
            server.terminate()
            server.wait(timeout=5)
