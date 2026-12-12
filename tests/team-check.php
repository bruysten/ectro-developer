<?php
declare(strict_types=1);

$dir = sys_get_temp_dir().'/ectro-team-check-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
putenv('APP_DATA_DIR='.$dir);
putenv('APP_ENV=development');
putenv('APP_KEY='.base64_encode(random_bytes(32)));
require __DIR__.'/../app/team-check.php';

$checks = 0;
function teamTest(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    $checks++;
}
function teamReject(callable $run, int $status): void {
    try { $run(); }
    catch (ApiError $e) { teamTest($e->status===$status,'Expected rejection '.$status.', got '.$e->status); return; }
    throw new RuntimeException('Request was accepted (expected '.$status.')');
}
function teamTestAccount(string $id,string $role='user'): array {
    query('INSERT INTO users(id,name,email,password,role,created_at) VALUES(?,?,?,?,?,?)',[$id,ucfirst($id),$id.'@example.test','unused',$role,now()]);
    return one('SELECT * FROM users WHERE id=?',[$id]);
}
function teamTestSignIn(array $user): void {
    sessionStart();
    $_SESSION['uid'] = $user['id'];
    $_SESSION['auth_version'] = (int)$user['auth_version'];
    $_SESSION['created'] = time();
}

try {
    $teacher = teamTestAccount('teacher','teacher');
    $other = teamTestAccount('other','teacher');
    $admin = teamTestAccount('admin','admin');
    $stranger = teamTestAccount('stranger');
    $new = teamTestAccount('new');
    $first = id(); $second = id(); $large = id();
    foreach ([$first=>'Studio <One>',$second=>'Studio Two',$large=>'Organisation'] as $group=>$name) {
        query('INSERT INTO groups(id,name,created_at) VALUES(?,?,?)',[$group,$name,now()]);
        query('INSERT INTO group_members VALUES(?,?)',[$group,$teacher['id']]);
    }
    query('INSERT INTO group_members VALUES(?,?)',[$first,$other['id']]);
    $firstMembers = [];
    for ($i=0;$i<7;$i++) {
        $member = teamTestAccount('first'.$i);
        $firstMembers[] = $member;
        query('INSERT INTO group_members VALUES(?,?)',[$first,$member['id']]);
        if ($i<5) query('INSERT INTO group_members VALUES(?,?)',[$second,$member['id']]);
    }
    for ($i=0;$i<TEAM_CHECK_MAIL_BATCH+3;$i++) {
        $member = teamTestAccount('large'.$i);
        query('INSERT INTO group_members VALUES(?,?)',[$large,$member['id']]);
    }
    teamReject(fn()=>teamCheckCreate($admin,$first,'No admin round','en'),403);
    teamReject(fn()=>teamCheckCreate($stranger,$first,'No participant round','en'),403);
    teamReject(fn()=>teamCheckCreate($other,$second,'Other team','en'),404);
    $smallRound = teamCheckCreate($teacher,$second,'Too few responses','de');
    $round = teamCheckCreate($teacher,$first,'<Team Review>','en');
    $largeRound = teamCheckCreate($teacher,$large,'Large Team','en');
    teamReject(fn()=>teamCheckCreate($other,$first,'Concurrent team round','en'),409);
    teamReject(fn()=>teamCheckManagedRound($other,$round),404);
    teamReject(fn()=>teamCheckPublish($teacher,$round),409);
    query('INSERT INTO group_members VALUES(?,?)',[$first,$new['id']]);
    teamTest((int)one('SELECT COUNT(*) AS n FROM team_check_invitations WHERE round_id=?',[$round])['n']===7,'Frozen cohort excludes new members and instructors');

    $mail = ['enabled'=>true,'api_key'=>'fake','api_secret'=>'fake','sender_email'=>'academy@example.test','sender_name'=>'Academy','app_url'=>'https://academy.example.test'];
    $tokens = [];
    $captured = [];
    $sender = static function (array $payload) use (&$tokens,&$captured): array {
        $captured = $payload['Messages'];
        $reply = [];
        foreach ($captured as $message) {
            $address = $message['To'][0]['Email'];
            preg_match('/#invite=([a-f0-9]{64})/', $message['TextPart'],$matches);
            $tokens[$address] = $matches[1];
            teamTest(count($message['To'])===1 && $message['TrackOpens']==='disabled' && $message['TrackClicks']==='disabled','One recipient without tracking');
            $reply[] = ['Status'=>'success','To'=>[['Email'=>$address]]];
        }
        return [200,json_encode(['Messages'=>array_reverse($reply)],JSON_THROW_ON_ERROR)];
    };
    $status = teamCheckMailBatch($teacher,$largeRound,$mail,$sender);
    teamTest($status['sent']===TEAM_CHECK_MAIL_BATCH && $status['queued']===3,'Large cohort dispatches in safe batch sizes');
    teamTest(teamCheckMailBatch($teacher,$largeRound,$mail,$sender)['sent']===TEAM_CHECK_MAIL_BATCH+3,'Next batch resumes the queue');
    $rejected = teamCheckMailBatch($teacher,$round,$mail,static fn()=>[401,'{}']);
    teamTest($rejected['failed']===7,'Rejected invitations require an explicit retry');
    teamCheckRetryMail($teacher,$round);
    teamTest(teamCheckMailBatch($teacher,$round,$mail,$sender)['sent']===7,'Explicit retry sends invitation cohort');
    teamTest(str_contains($captured[0]['HTMLPart'],'&lt;Team Review&gt;') && str_contains($captured[0]['TextPart'],'Studio <One>'),'Escaped bilingual invitation with personalized links');
    $token = $tokens[$firstMembers[0]['email']];
    $hash = hash('sha256',$token);
    teamTest(one('SELECT token_hash FROM team_check_invitations WHERE round_id=? AND user_id=?',[$round,$firstMembers[0]['id']])['token_hash']===$hash,'Only token digest persisted');
    teamReject(fn()=>teamCheckAccept($firstMembers[1],$hash),403);
    teamReject(fn()=>teamCheckAccept($new,$hash),403);
    teamReject(fn()=>teamCheckAccept($other,$hash),403);
    $last = $firstMembers[6];
    query('UPDATE team_check_invitations SET expires_at=? WHERE round_id=? AND user_id=?',[time()-1,$round,$last['id']]);
    teamReject(fn()=>teamCheckAccept($last,hash('sha256',$tokens[$last['email']])),403);

    $keys = array_keys(checkCatalogue(false,'team')['criteria']);
    foreach (array_slice($firstMembers,0,5) as $i=>$member) {
        $digest = hash('sha256',$tokens[$member['email']]);
        teamTest(teamCheckAccept($member,$digest)===$round,'Successful acceptance');
        teamReject(fn()=>teamCheckAccept($member,$digest),403);
        teamTestSignIn($member);
        $_GET['round'] = $round;
        teamTest(teamCheckContext()['roundId']===$round,'Correct round resumes in established session');
        $answers = array_fill_keys($keys,'unknown');
        if ($i<2) $answers[$keys[0]] = 'yes';
        if ($i<3) $answers[$keys[1]] = 'yes';
        $answers[$keys[2]] = 'yes';
        teamReject(fn()=>teamCheckSubmit($answers,$smallRound),409);
        teamReject(fn()=>teamCheckSubmit([$keys[0]=>'yes'],$round),422);
        teamCheckSubmit($answers,$round);
        teamReject(fn()=>teamCheckSubmit($answers,$round),409);
        teamTest(teamCheckContext()===null,'Submission no longer appears as counter credit');
    }
    unset($_GET['round']);
    teamTest(teamCheckReport($round)===null,'No interim result');
    teamCheckClose($teacher,$smallRound);
    teamReject(fn()=>teamCheckPublish($teacher,$smallRound),409);
    teamCheckClose($teacher,$round);
    teamTest(teamCheckReport($round)===null,'Result sealed until published');
    teamReject(fn()=>teamCheckAccept($firstMembers[5],hash('sha256',$tokens[$firstMembers[5]['email']])),403);
    teamTest(!one('SELECT 1 FROM team_check_invitations WHERE round_id=? AND (token_hash IS NOT NULL OR used<>0 OR accepted<>0)',[$round]),'Closing discards participation and invitation validity markers');
    teamTest(one('SELECT tally FROM team_check_rounds WHERE id=?',[$round])['tally']===null,'Closing discards the raw tally');
    teamCheckPublish($teacher,$round);
    $report = teamCheckReport($round);
    teamTest(count($report)===10 && $report[$keys[0]]==='few' && $report[$keys[1]]==='many' && $report[$keys[2]]==='withheld' && $report[$keys[3]]==='withheld','Minimum-size report is directional and withholds unanimous responses');
    teamTest(!array_filter($report,'is_int'),'No exact counts in the result');
    teamTest(teamCheckParticipantRounds($firstMembers[5])[0]['id']===$round,'Original invitee sees a published result without contributing');
    teamTest(teamCheckParticipantRounds($new)===[] && teamCheckParticipantRounds($stranger)===[],'Later members and strangers cannot view the report');
    query('DELETE FROM group_members WHERE group_id=? AND user_id=?',[$first,$firstMembers[0]['id']]);
    teamTest(teamCheckParticipantRounds($firstMembers[0])===[],'Membership removal revokes access');
    $next = teamCheckCreate($teacher,$first,'Follow-up','de');
    teamTest($next!==$round && teamCheckReport($round)===$report,'A repeat round has an independent tally; prior report stays immutable');
    teamTest(teamCheckMailBatch($teacher,$next,$mail,static fn()=>[503,'{}'])['uncertain']===7,'Unconfirmed sends do not retry automatically');
    echo "$checks Team-Selbstcheck checks passed.\n";
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    foreach (glob($dir.'/sessions/*') ?: [] as $file) unlink($file);
    if (is_dir($dir.'/sessions')) rmdir($dir.'/sessions');
    foreach (glob($dir.'/*') ?: [] as $file) unlink($file);
    rmdir($dir);
}
