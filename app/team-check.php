<?php
declare(strict_types=1);
require_once __DIR__.'/public-readiness.php';
require_once __DIR__.'/password-recovery.php';

const TEAM_CHECK_MIN_RESPONSES = 5;
const TEAM_CHECK_INVITE_DAYS = 14;
const TEAM_CHECK_MAIL_BATCH = 40;

function teamCheckLanguage(): bool {
    return ($_GET['lang'] ?? '') === 'en';
}

function teamCheckText(string $de, string $en): string {
    return teamCheckLanguage() ? $en : $de;
}

function teamCheckManageAllowed(array $user): bool {
    return $user['role'] === 'teacher' && !$user['must_change_password'] && features($user)['readiness_lab'];
}

function teamCheckGroups(array $teacher): array {
    return all("SELECT g.id,g.name,
        (SELECT COUNT(*) FROM group_members m JOIN users u ON u.id=m.user_id
         WHERE m.group_id=g.id AND u.id<>? AND u.active=1 AND u.role='user') AS recipients
        FROM groups g JOIN group_members leader ON leader.group_id=g.id
        WHERE leader.user_id=? AND ".groupOpenSql('g.id').' ORDER BY g.name,g.id', [$teacher['id'],$teacher['id']]);
}

function teamCheckManagedRound(array $teacher, string $roundId): array {
    if (!teamCheckManageAllowed($teacher)) fail(403,teamCheckText('Dieser Bereich ist für Lehrkräfte freigegeben.','This area is available to instructors.'));
    $round = one('SELECT r.*,g.name AS team_name FROM team_check_rounds r JOIN groups g ON g.id=r.group_id
        JOIN group_members leader ON leader.group_id=g.id AND leader.user_id=r.owner_id
        WHERE r.owner_id=? AND r.id=?', [$teacher['id'],$roundId]);
    if (!$round) fail(404,teamCheckText('Runde nicht gefunden.','Round not found.'));
    return $round;
}

function teamCheckCreate(array $teacher, string $groupId, string $title, string $language): string {
    if (!teamCheckManageAllowed($teacher)) fail(403,teamCheckText('Dieser Bereich ist für Lehrkräfte freigegeben.','This area is available to instructors.'));
    if (!in_array($language,['de','en'],true)) fail(422,teamCheckText('Wählen Sie Deutsch oder Englisch.','Choose German or English.'));
    return transaction(function () use ($teacher,$groupId,$title,$language) {
        $group = one('SELECT g.id FROM groups g JOIN group_members leader ON leader.group_id=g.id
            WHERE g.id=? AND leader.user_id=? AND '.groupOpenSql('g.id'), [$groupId,$teacher['id']]);
        if (!$group) fail(404,teamCheckText('Aktive Lerngruppe nicht gefunden.','Active learning group not found.'));
        if (one("SELECT 1 FROM team_check_rounds WHERE group_id=? AND state='open'", [$groupId])) {
            fail(409,teamCheckText('Für dieses Team läuft bereits eine Runde.','This team already has an open round.'));
        }
        $members = all("SELECT u.id,u.email FROM group_members m JOIN users u ON u.id=m.user_id
            WHERE m.group_id=? AND u.active=1 AND u.role='user' ORDER BY u.id", [$groupId]);
        if (count($members) < TEAM_CHECK_MIN_RESPONSES) {
            fail(422,teamCheckText('Diese Lerngruppe benötigt mindestens fünf aktive Teilnehmende.','This learning group needs at least five active participants.'));
        }
        $roundId = id();
        $tally = encryptSecret(json_encode(['responses'=>0,'confirmed'=>[]],JSON_THROW_ON_ERROR));
        query('INSERT INTO team_check_rounds(id,group_id,owner_id,title,language,created_at,tally) VALUES(?,?,?,?,?,?,?)',
            [$roundId,$groupId,$teacher['id'],$title,$language,now(),$tally]);
        $insert = db()->prepare('INSERT INTO team_check_invitations(round_id,user_id,address_hash) VALUES(?,?,?)');
        foreach ($members as $member) $insert->execute([$roundId,$member['id'],teamCheckAddressHash($member['email'])]);
        return $roundId;
    });
}

function teamCheckAddressHash(string $email): string {
    return hash_hmac('sha256','team-check:'.strtolower(trim($email)),keyBytes());
}

function teamCheckRecipient(array $user, string $condition, string $value): ?array {
    if ($user['role'] !== 'user' || $user['must_change_password'] || !features($user)['readiness_lab']) return null;
    // The column is selected by callers from these fixed conditions.
    $where = match ($condition) {
        'id' => 'r.id=? AND i.accepted=1 AND i.used=0',
        'token' => 'i.token_hash=? AND i.expires_at>? AND i.accepted=0',
    };
    $params = [$user['id'],teamCheckAddressHash($user['email']),$value];
    if ($condition === 'token') $params[] = time();
    return one("SELECT r.id,r.title,r.tally,g.name AS team_name FROM team_check_invitations i
        JOIN team_check_rounds r ON r.id=i.round_id JOIN groups g ON g.id=r.group_id
        JOIN group_members member ON member.group_id=r.group_id AND member.user_id=i.user_id
        JOIN group_members leader ON leader.group_id=r.group_id AND leader.user_id=r.owner_id
        JOIN users owner ON owner.id=r.owner_id AND owner.active=1 AND owner.role='teacher'
        WHERE i.user_id=? AND i.address_hash=? AND r.state='open' AND $where AND ".groupOpenSql('r.group_id'), $params);
}

function teamCheckAccept(array $user, string $hash): string {
    return transaction(function () use ($user,$hash) {
        $round = teamCheckRecipient($user,'token',$hash);
        if (!$round) fail(403,teamCheckText('Diese Einladung ist für dieses Konto nicht verfügbar oder bereits abgelaufen.','This invitation is unavailable for this account or has expired.'));
        query('UPDATE team_check_invitations SET token_hash=NULL,expires_at=NULL,accepted=1 WHERE round_id=? AND user_id=?', [$round['id'],$user['id']]);
        return $round['id'];
    });
}

function teamCheckContext(): ?array {
    $roundId = $_GET['round'] ?? $_SESSION['team_check_round'] ?? null;
    if (!is_string($roundId) || !preg_match('/\A[a-f0-9]{32}\z/', $roundId)) return null;
    $user = currentUser();
    if (!$user) return null;
    $round = teamCheckRecipient($user,'id',$roundId);
    if (!$round) return null;
    return ['roundId'=>$round['id'],'teamName'=>$round['team_name'],'roundTitle'=>$round['title']];
}

function teamCheckSubmit(array $answers, string $roundId): void {
    $user = currentUser();
    if (!$user) fail(401,teamCheckText('Melden Sie sich bitte an.','Please sign in.'));
    $catalogue = checkCatalogue(false,'team');
    checkAssessment($answers,$catalogue);
    transaction(function () use ($user,$answers,$roundId) {
        $round = teamCheckRecipient($user,'id',$roundId);
        if (!$round) fail(409,teamCheckText('Die Teilnahme ist nicht mehr verfügbar.','This submission is no longer available.'));
        $tally = json_decode(decryptSecret($round['tally']),true,16,JSON_THROW_ON_ERROR);
        $tally['responses']++;
        foreach ($answers as $criterion=>$answer) {
            if ($answer === 'yes') $tally['confirmed'][$criterion] = ($tally['confirmed'][$criterion] ?? 0) + 1;
        }
        query('UPDATE team_check_rounds SET tally=? WHERE id=?', [encryptSecret(json_encode($tally,JSON_THROW_ON_ERROR)),$roundId]);
        query('UPDATE team_check_invitations SET used=1 WHERE round_id=? AND user_id=?', [$roundId,$user['id']]);
    });
}

function teamCheckFreeze(array $tally, array $catalogue): ?array {
    $total = $tally['responses'];
    if ($total < TEAM_CHECK_MIN_RESPONSES) return null;
    $topics = [];
    foreach ($catalogue['criteria'] as $criterion=>$_) {
        $yes = $tally['confirmed'][$criterion] ?? 0;
        // Both sides need multiple contributions. Suppress extremes and publish only a broad band.
        $topics[$criterion] = match (true) {
            $yes < 2, $total-$yes < 2 => 'withheld',
            $yes*20 < $total*9 => 'few',
            $yes*20 > $total*11 => 'many',
            default => 'mixed',
        };
    }
    return $topics;
}

function teamCheckClose(array $teacher, string $roundId): void {
    transaction(function () use ($teacher,$roundId) {
        $round = teamCheckManagedRound($teacher,$roundId);
        if ($round['state'] !== 'open') return;
        $tally = json_decode(decryptSecret($round['tally']),true,16,JSON_THROW_ON_ERROR);
        $report = teamCheckFreeze($tally,checkCatalogue(false,'team'));
        query("UPDATE team_check_rounds SET state='closed',closed_at=?,tally=NULL,result=? WHERE id=?",
            [now(),$report===null?null:json_encode($report,JSON_THROW_ON_ERROR),$roundId]);
        query("DELETE FROM team_check_invitations WHERE round_id=? AND accepted=0 AND mail_state IN ('queued','failed','unavailable')",[$roundId]);
        query("UPDATE team_check_invitations SET token_hash=NULL,expires_at=NULL,accepted=0,used=0,mail_attempt=NULL,
            mail_state=CASE WHEN mail_state='sending' THEN 'uncertain' ELSE mail_state END WHERE round_id=?", [$roundId]);
    });
}

function teamCheckPublish(array $teacher, string $roundId): void {
    transaction(function () use ($teacher,$roundId) {
        $round = teamCheckManagedRound($teacher,$roundId);
        if ($round['state'] === 'published') return;
        if ($round['state'] !== 'closed' || $round['result'] === null) {
            fail(409,teamCheckText('Die geschlossene Runde benötigt mindestens fünf Beiträge.','The closed round needs at least five submissions.'));
        }
        query("UPDATE team_check_rounds SET state='published',published_at=? WHERE id=?", [now(),$roundId]);
    });
}

function teamCheckParticipantRounds(array $user): array {
    if ($user['role'] !== 'user' || $user['must_change_password'] || !features($user)['readiness_lab']) return [];
    return all("SELECT r.id,r.title,r.state,g.name AS team_name FROM team_check_invitations i
        JOIN team_check_rounds r ON r.id=i.round_id JOIN groups g ON g.id=r.group_id
        JOIN group_members member ON member.group_id=r.group_id AND member.user_id=i.user_id
        JOIN group_members leader ON leader.group_id=r.group_id AND leader.user_id=r.owner_id
        JOIN users owner ON owner.id=r.owner_id AND owner.active=1 AND owner.role='teacher'
        WHERE i.user_id=? AND i.address_hash=? AND (r.state='published' OR (r.state='open' AND i.accepted=1 AND i.used=0))
        AND ".groupOpenSql('r.group_id').' ORDER BY r.created_at DESC,r.id', [$user['id'],teamCheckAddressHash($user['email'])]);
}

function teamCheckReport(string $roundId): ?array {
    $round = one("SELECT result FROM team_check_rounds WHERE id=? AND state='published'", [$roundId]);
    return $round ? json_decode($round['result'],true,16,JSON_THROW_ON_ERROR) : null;
}

function teamCheckMailReady(array $mail, bool $simulated=false): bool {
    return !empty($mail['enabled']) && !empty($mail['api_key']) && !empty($mail['api_secret'])
        && (bool)filter_var($mail['sender_email'] ?? '',FILTER_VALIDATE_EMAIL)
        && passwordRecoveryOrigin($mail['app_url'] ?? '') !== null && ($simulated || extension_loaded('curl'));
}

function teamCheckMailStatus(string $roundId): array {
    $counts = ['queued'=>0,'sending'=>0,'sent'=>0,'failed'=>0,'uncertain'=>0,'unavailable'=>0];
    foreach (all('SELECT mail_state,COUNT(*) AS total FROM team_check_invitations WHERE round_id=? GROUP BY mail_state',[$roundId]) as $row) {
        $counts[$row['mail_state']] = (int)$row['total'];
    }
    return $counts;
}

function teamCheckRetryMail(array $teacher, string $roundId): void {
    transaction(function () use ($teacher,$roundId) {
        if (teamCheckManagedRound($teacher,$roundId)['state'] !== 'open') return;
        query("UPDATE team_check_invitations SET mail_state='queued' WHERE round_id=? AND mail_state='failed'",[$roundId]);
    });
}

function teamCheckInviteMessage(array $member,array $round,string $origin,string $token): array {
    $en = $round['language']==='en';
    $choose = static fn(string $de,string $english): string => $en ? $english : $de;
    $escape = static fn(string $text): string => htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $team = $round['team_name'];
    $title = $round['title'];
    $url = $origin.'/teamcheck/?join=1&lang='.$round['language'].'#invite='.$token;
    $subject = $choose('Einladung zum Team-Selbstcheck','Invitation to the team self-assessment');
    $hi = $choose('Guten Tag '.$member['name'].',','Hello '.$member['name'].',');
    $intro = $choose("Ihr Team „{$team}“ startet den Selbstcheck „{$title}“.","Your team “{$team}” is starting the self-assessment “{$title}”.");
    $description = $choose('Nehmen Sie sich ein paar Minuten Zeit, um zehn Aussagen selbstständig einzuschätzen. Sie entscheiden am Ende, ob Sie Ihre Antworten zum gemeinsamen Ergebnis beitragen möchten.',
        'Take a few minutes to assess ten statements independently. At the end, you decide whether to contribute your answers to the team result.');
    $private = $choose('Das Team erhält nach Abschluss eine zusammengefasste Auswertung ab fünf Beiträgen. Ihre einzelnen Antworten bleiben privat.',
        'After the round closes, the team can receive a summary based on at least five submissions. Your individual answers stay private.');
    $expiry = $choose('Der persönliche Link ist 14 Tage gültig. Melden Sie sich mit dem Academy-Konto an, das zu dieser E-Mail-Adresse gehört.',
        'This personal link is valid for 14 days. Sign in with the Academy account associated with this email address.');
    $cta = $choose('Zum Team-Selbstcheck','Open the team self-assessment');
    $text = implode("\n\n",[$hi,$intro,$description,$private,$cta."\n".$url,$expiry,'ECTRO Academy']);
    $html = '<!doctype html><html lang="'.$round['language'].'"><body style="margin:0;background:#faf9f7;color:#211b21;font:16px/1.6 Arial,sans-serif">'
        .'<div style="max-width:560px;margin:0 auto;padding:32px 20px"><div style="padding:28px;background:#fff;border:1px solid #e7e0e4;border-radius:20px">'
        .'<p style="margin-top:0;font-size:13px;font-weight:bold;color:#870851">ECTRO ACADEMY</p><h1 style="font-size:26px;line-height:1.2">'.$escape($title).'</h1>'
        .'<p>'.$escape($hi).'</p><p>'.$escape($intro).'</p><p>'.$escape($description).'</p><p>'.$escape($private).'</p>'
        .'<p style="margin:24px 0"><a href="'.$escape($url).'" style="background:#b2026c;color:white;text-decoration:none;padding:12px 18px;border-radius:999px;display:inline-block;font-weight:bold">'.$escape($cta).'</a></p>'
        .'<p style="color:#625962;font-size:14px">'.$escape($expiry).'</p></div></div></body></html>';
    return ['To'=>[['Email'=>$member['email']]],'Subject'=>$subject,'TextPart'=>$text,'HTMLPart'=>$html,'TrackOpens'=>'disabled','TrackClicks'=>'disabled'];
}

function teamCheckMailBatch(array $teacher,string $roundId,array $mail,?callable $transport=null): array {
    if (!teamCheckMailReady($mail,$transport!==null)) fail(503,teamCheckText('Mailjet ist noch nicht versandbereit.','Mailjet is not ready to send.'));
    $attempt = id();
    $origin = passwordRecoveryOrigin($mail['app_url']);
    $messages = transaction(function () use ($teacher,$roundId,$attempt,$origin) {
        $round = teamCheckManagedRound($teacher,$roundId);
        if ($round['state'] !== 'open' || !one('SELECT 1 FROM groups g WHERE g.id=? AND '.groupOpenSql('g.id'),[$round['group_id']])) {
            fail(409,teamCheckText('Diese Runde nimmt keine Teilnehmenden mehr auf.','This round is no longer accepting participants.'));
        }
        $at = time();
        query("UPDATE team_check_invitations SET mail_state='uncertain',mail_attempt=NULL WHERE round_id=? AND mail_state='sending' AND mail_updated<?",[$roundId,$at-120]);
        $members = all("SELECT i.user_id,i.address_hash,u.email,u.name,u.active,u.role,m.user_id AS member_id
            FROM team_check_invitations i JOIN users u ON u.id=i.user_id
            LEFT JOIN group_members m ON m.group_id=? AND m.user_id=i.user_id
            WHERE i.round_id=? AND i.mail_state='queued' ORDER BY i.user_id LIMIT ?", [$round['group_id'],$roundId,TEAM_CHECK_MAIL_BATCH]);
        $messages = [];
        foreach ($members as $member) {
            if (!$member['active'] || $member['role']!=='user' || !$member['member_id'] || !hash_equals($member['address_hash'],teamCheckAddressHash($member['email']))) {
                query("UPDATE team_check_invitations SET mail_state='unavailable' WHERE round_id=? AND user_id=?",[$roundId,$member['user_id']]);
                continue;
            }
            $token = bin2hex(random_bytes(32));
            query("UPDATE team_check_invitations SET mail_state='sending',mail_attempt=?,mail_updated=?,token_hash=?,expires_at=? WHERE round_id=? AND user_id=?",
                [$attempt,$at,hash('sha256',$token),$at+TEAM_CHECK_INVITE_DAYS*86400,$roundId,$member['user_id']]);
            $messages[$member['user_id']] = teamCheckInviteMessage($member,$round,$origin,$token);
        }
        return $messages;
    });
    if (!$messages) return teamCheckMailStatus($roundId);

    try {
        [$status,$reply] = mailjetRequest($mail,[
            'Globals'=>['From'=>['Email'=>$mail['sender_email'],'Name'=>$mail['sender_name']]],
            'Messages'=>array_values($messages),
        ],$transport);
    } catch (Throwable) {
        [$status,$reply] = [0,[]];
    }
    $responses = $reply['Messages'] ?? [];
    if (!is_array($responses) || !array_is_list($responses)) $responses = [];
    $confirmed = [];
    foreach ($responses as $entry) {
        $address = $entry['To'][0]['Email'] ?? null;
        if (($entry['Status'] ?? null)==='success' && is_string($address)) $confirmed[strtolower($address)] = true;
    }
    transaction(function () use ($attempt,$messages,$responses,$confirmed,$roundId,$status) {
        $i = 0;
        foreach ($messages as $uid=>$message) {
            $address = strtolower($message['To'][0]['Email']);
            $result = match (true) {
                isset($confirmed[$address]) => 'sent',
                !$responses && $status>=400 && $status<500 => 'failed',
                count($responses)===count($messages) && ($responses[$i]['Status'] ?? '')==='error' => 'failed',
                default => 'uncertain',
            };
            query("UPDATE team_check_invitations SET mail_state=?,mail_attempt=NULL,
                token_hash=CASE WHEN ?='failed' THEN NULL ELSE token_hash END,
                expires_at=CASE WHEN ?='failed' THEN NULL ELSE expires_at END
                WHERE round_id=? AND user_id=? AND mail_attempt=?",
                [$result,$result,$result,$roundId,$uid,$attempt]);
            $i++;
        }
    });
    return teamCheckMailStatus($roundId);
}
