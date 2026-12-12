<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/mail.php';
require_once __DIR__.'/readiness-admin.php';
require_once __DIR__.'/academy-leads.php';
require_once __DIR__.'/readiness-report-mail.php';
require_once __DIR__.'/readiness-radar.php';

require_once __DIR__.'/check-models.php';

const CHECK_SCOPES = ['personal','team','organization'];

function checkCatalogue(bool $en, string $scope='organization'): array {
    if (!in_array($scope,CHECK_SCOPES,true)) fail(422,'Unknown perspective');
    if ($scope !== 'organization') return perspectiveCatalogue($en,$scope);
    $load = static fn($name) => json_decode(file_get_contents(__DIR__."/readiness-$name.json"), true, 32, JSON_THROW_ON_ERROR);
    $catalog = $load('catalog');
    $topics = $load('language');
    $translations = $en ? $load('en') : [];
    $criteria = [];
    foreach ($catalog['criteria'] as $k) {
        $criteria[$k['id']] = $en ? $translations[$k['id']] : [$k['prompt'], $k['action']];
    }
    $questions = [];
    foreach ($catalog['questions'] as $q) {
        [$label, $title, $exampleDE, $exampleEN] = $topics[$q['id']];
        if ($en) { $q['label'] = $label; $q['title'] = $title; }
        $q['example'] = $en ? $exampleEN : $exampleDE;
        $questions[] = $q;
    }
    return ['scope'=>$scope,'questions'=>$questions,'criteria'=>$criteria,'stages'=>$catalog['stages']];
}

// Public assessments never create a project, user or lab revision.
function checkAssessment(array $answers, array $catalog): array {
    if ($catalog['scope'] !== 'organization') return perspectiveAssessment($answers,$catalog);
    if (count($answers) !== count($catalog['criteria'])) fail(422,'Incomplete assessment');
    foreach ($catalog['criteria'] as $id => $_) {
        if (!in_array($answers[$id] ?? '', ['yes','partial','no','unknown'], true)) fail(422,'Invalid response');
    }
    $score = readinessScore(['answers'=>$answers,'screen'=>'result','completedAt'=>now()]);
    return array_intersect_key($score, array_flip(['score','upperScore','unknown']));
}

function checkReport(array $answers, bool $en, string $scope='organization'): array {
    if (!in_array($scope,CHECK_SCOPES,true)) fail(422,'Unknown perspective');
    if ($scope !== 'organization') return perspectiveReport($answers,$en,$scope);
    $catalog = checkCatalogue($en);
    $r = checkAssessment($answers, $catalog);
    $num = static fn($n) => number_format($n,1,$en ? '.' : ',','');
    $score = $num($r['score']);
    $range = $r['upperScore'] > $r['score'] ? $score.'–'.$num($r['upperScore']) : $score;
    $known = count($answers)-$r['unknown'];
    $summary = $en ? "Based on $known of 30 statements." : "Die Einschätzung beruht auf $known von 30 Aussagen.";
    if (!$known) $summary = $en ? 'All answers are open. Your current position is still unclear.' : 'Alle Aussagen sind offen. Ihr Standort lässt sich noch nicht eingrenzen.';
    elseif ($r['unknown']) $summary .= $en ? ' The lower value counts only known progress. Clarifying open questions may change the result.' : ' Der untere Wert berücksichtigt nur bekannte Fortschritte. Offene Punkte können die Einordnung verändern.';
    $gaps = [];
    foreach ($catalog['stages'] as $stage) {
        foreach ($stage['criterionOrder'] as $id) {
            if ($answers[$id] !== 'yes') $gaps[] = $id;
        }
        if ($gaps) break;
    }
    usort($gaps,static fn($a,$b)=>($answers[$b]==='unknown') <=> ($answers[$a]==='unknown'));
    $actions = [];
    foreach (array_slice($gaps,0,3) as $id) {
        [$prompt,$action] = $catalog['criteria'][$id];
        $actions[] = $answers[$id] === 'unknown'
            ? ($en ? 'Check this statement with the team using a recent example. ' : 'Prüfen Sie diese Aussage im Team an einem aktuellen Beispiel. ').'“'.$prompt.'”'
            : $action;
    }
    if (!$gaps) $actions[] = $en ? 'Have a second team assess the same workflows independently and compare results.' : 'Lassen Sie ein zweites Team dieselben Abläufe unabhängig einschätzen und vergleichen Sie die Ergebnisse.';
    $topics = [];
    foreach ($catalog['questions'] as $q) {
        $values = array_intersect_key($answers,array_flip($q['criteria']));
        $counts = array_count_values($values);
        $topics[] = ['name'=>$q['label'],'yes'=>$counts['yes']??0,'partial'=>$counts['partial']??0,'unknown'=>$counts['unknown']??0,'no'=>$counts['no']??0];
    }
    $offer = match (true) {
        !$known => 'Executive AI Bootcamp',
        in_array($gaps[0]??'', ['innovation','values','networked_teams'],true) => 'AI Culture Camp',
        in_array($gaps[0]??'', ['training','knowledge','acceptance','collaboration','solutions'],true) => $en ? 'AI training & seminars' : 'KI-Schulungen & Seminare',
        in_array($gaps[0]??'', ['quality','analysis','data_decisions','reporting','realtime'],true) => 'Data & AI Masterclass',
        default => 'AI Leadership Hackathon',
    };
    $method=$en
        ? 'This self-assessment starts at 1. Established practices count in full, pilots count half. Each of five digital stages adds up to one point, capped by earlier stages. AI contributes the final point once the digital foundations are complete. Unknowns define the possible range.'
        : 'Diese Orientierungsskala beginnt bei 1. Etabliertes zählt voll, ein Pilot zur Hälfte. Jede der fünf digitalen Stufen bringt bis zu einen Punkt, begrenzt durch die vorherigen Stufen. KI zählt als letzter Punkt, sobald die digitalen Grundlagen vollständig sind. Offene Angaben bestimmen die mögliche Spanne.';
    $report = ['bounds'=>$r] + compact('score','range','summary','actions','topics','offer','method');
    return enrichOrganisationReport($report,$answers,$en);
}

// Personalise next steps without changing scores across respondents.
function checkRoleReport(array $answers, bool $en, string $scope, string $role): array {
    $report = checkReport($answers,$en,$scope);
    $report['role'] = $role;
    if ($role==='area') $report['context'] = $en?'Division':'Organisationsbereich';
    $prompt = match ($role) {
        'member' => $en?'Try this with a colleague.':'Probieren Sie das zu zweit aus.',
        'lead' => $en?'Give your team 20 minutes for this in your next meeting.':'Reservieren Sie dafür 20 Minuten im nächsten Teammeeting.',
        'area' => $en?'Choose a handover between two teams in your division.':'Wählen Sie eine Übergabe zwischen zwei Teams aus Ihrem Bereich.',
        default => '',
    };
    if ($prompt) $report['week'] = $prompt.' '.$report['week'];

    if ($role==='member' && $report['offer']==='AI Leadership Hackathon') $report['offer']=$en?'Applied AI workshop':'KI-Praxisworkshop';
    return $report;
}

function checkDelivery(array $mail, array $cfg): array {
    $privacy = $cfg['readiness_privacy_url'] ?? '';
    $recipient = $cfg['readiness_contact'] ?? '';
    $valid = static fn($url) => filter_var($url,FILTER_VALIDATE_URL) && str_starts_with($url,'https://');
    $enabled = $mail['enabled'] && !empty($mail['api_key']) && !empty($mail['api_secret']) && $valid($privacy) && extension_loaded('curl');
    return ['mail'=>$enabled,'privacy'=>$valid($privacy)?$privacy:'','contact'=>$enabled && $valid($mail['app_url']) && (bool)filter_var($recipient,FILTER_VALIDATE_EMAIL)];
}

function checkMail(array $mail, string $to, string $subject, string $text, string $html, ?callable $transport, ?string $radar): void {
    $message = ['To'=>[['Email'=>$to]],'Subject'=>$subject,'TextPart'=>$text,'HTMLPart'=>$html,'TrackOpens'=>'disabled','TrackClicks'=>'disabled'];
    if ($radar !== null) {
        $message['InlinedAttachments'] = [[
            'ContentType'=>'image/png', 'Filename'=>'profile.png', 'ContentID'=>READINESS_CHART_ID,
            'Base64Content'=>base64_encode($radar),
        ]];
    }
    $result = mailjetSend($mail,$message,false,$transport);
    if ($result['status'] !== 'sent') fail(502,'Mail not confirmed');
}

// The same address limit applies across sessions and networks.
function checkLimit(string $key, int $max, int $seconds): void {
    $hash = hash_hmac('sha256','readiness:'.$key,keyBytes());
    $stmt = query('INSERT INTO rate_limits(key,hits,expires) VALUES(?,1,?)
        ON CONFLICT(key) DO UPDATE SET hits=hits+1 WHERE hits<?',[$hash,time()+$seconds,$max]);
    if (!$stmt->rowCount()) fail(429,'Limit reached');
}

function checkSubmit(array $data, array $mail, array $cfg, ?callable $transport=null): array {
    $en = ($data['lang']??'de') === 'en';
    $delivery = checkDelivery($mail,$cfg);
    if (isset($data['confirm'])) {
        if (!$delivery['contact']) fail(503,'Unavailable');
        $token = textField($data,'confirm',1500);
        try {
            $payload = json_decode(decryptSecret($token),true,8,JSON_THROW_ON_ERROR);
        } catch (Throwable) { fail(422,'Invalid link'); }
        if (($payload['purpose']??'') !== 'readiness-contact-v1' || $payload['expires'] <= time()
            || $payload['to'] !== $cfg['readiness_contact']) fail(422,'Expired link');
        $address = emailField($payload);
        if (!empty($payload['sharedResult']) && ($data['acceptResult']??false)!==true) fail(422,'Missing result confirmation');
        checkLimit('confirmation:'.$payload['nonce'],1,86400);
        saveAcademyLead(['email'=>$address,'interest'=>$payload['offer'],'sharedResult'=>$payload['sharedResult']??'','lang'=>$payload['lang'],'requested'=>$payload['requested']],'readiness',$mail,$transport);
        return ['confirmed'=>true];
    }
    $scope = $data['scope'] ?? 'organization';
    if (!in_array($scope,CHECK_SCOPES,true)) fail(422,'Invalid perspective');
    $role = $data['role'] ?? '';
    $roles = match ($scope) {
        'team' => ['lead','member'],
        'organization' => ['','whole','area'],
        'personal' => [''],
    };
    if (!in_array($role,$roles,true)) fail(422,'Invalid role');
    $answers = is_array($data['answers']??null) ? $data['answers'] : [];
    if (($data['preview']??false) === true) {
        if (!isset($data['scope'])) return ['preview'=>checkAssessment($answers, checkCatalogue(false))];
        $report = checkRoleReport($answers, $en, $scope,$role);
        $other = checkRoleReport($answers, !$en, $scope,$role);
        return ['preview'=>$report['bounds'], 'tips'=>[
            $en?'en':'de'=>array_intersect_key($report,array_flip(['insight','week'])),
            $en?'de':'en'=>array_intersect_key($other,array_flip(['insight','week'])),
        ]];
    }
    if (!$delivery['mail']) fail(503,'Unavailable');
    $report = checkRoleReport($answers, $en, $scope,$role);
    if (($data['delivery']??false)!==true) fail(422,'Consent required');
    $email = emailField($data);
    $contact = ($data['contact']??false)===true;
    if ($contact && !$delivery['contact']) fail(503,'Unavailable');
    checkLimit('address:'.$email,3,3600);
    $perspective = match($scope) {
        'team' => 'Team',
        'personal' => $en ? 'Personal' : 'Persönlich',
        'organization' => $role==='area' ? ($en?'Division':'Bereich') : 'Organisation',
    };
    $title = ($en ? 'Your self-assessment' : 'Ihr Selbstcheck').' · '.$perspective;
    $sharedResult = '';
    if ($contact && ($data['shareResult']??false)===true) {
        // Only a server-derived summary travels in the sealed double-opt-in link.
        $sharedResult = $title.' · '.$report['range'].' / 7';
    }
    $report['shareResult'] = $sharedResult!=='';
    $text = "ECTRO Academy\nHuman learning. Organisational intelligence.\n\n$title\n".$report['range']." / 7\n".$report['summary'];
    $text .= "\n\n".$report['insight'];
    if ($report['strengths']) $text .= ($en?"\nStrengths · ":"\nStärken · ").implode(', ',$report['strengths']);
    $text .= ($en?"\n\nThis week\n":"\n\nDiese Woche\n").$report['week'];
    $text .= ($en?"\n\nIn 30 days\n":"\n\nIn 30 Tagen\n").$report['month']."\n".readinessRepeatUrl($scope,$en,$role);
    $text .= $en ? "\n\nNext steps\n" : "\n\nIhre nächsten Schritte\n";
    foreach ($report['actions'] as $i=>$action) $text .= ($i+1).". $action\n";
    if ($scope!=='organization') $text .= $en ? "\nYour profile (yes / partly / not yet / unknown)\n" : "\nIhr Profil (trifft zu / teilweise / noch nicht / offen)\n";
    else $text .= $en ? "\nYour profile (established / pilot / not yet / unknown)\n" : "\nIhr Profil (etabliert / Pilot / noch nicht / unbekannt)\n";
    foreach ($report['topics'] as $t) $text .= $t['name']."  ".$t['yes']." / ".$t['partial']." / ".$t['no']." / ".$t['unknown']."\n";
    $text .= $en ? "\nThis self-assessment is a guide, not a certification.\nSuggested format · " : "\nDie Selbsteinschätzung dient zur Orientierung.\nPassendes Format · ";
    $text .= $report['offer'];
    $confirm=null;
    if ($contact) {
        $token = encryptSecret(json_encode(['purpose'=>'readiness-contact-v1','email'=>$email,'to'=>$cfg['readiness_contact'],
            'lang'=>$en?'en':'de','offer'=>(isset($data['scope'])?$perspective.' · ':'').$report['offer'],'sharedResult'=>$sharedResult,'requested'=>now(),'expires'=>time()+86400,'nonce'=>id()],JSON_THROW_ON_ERROR));
        $text .= $en ? "\n\nConfirm your request for a personal email within 24 hours.\n" : "\n\nBestätigen Sie Ihre Anfrage für eine persönliche Kontaktaufnahme innerhalb von 24 Stunden.\n";
        $confirm = rtrim($mail['app_url'],'/').'/readiness/?lang='.($en?'en':'de').'#confirm='.rawurlencode($token);
        if ($sharedResult!=='') {
            $confirm .= '&result=1';
            $text .= $en ? "Your request includes saving the overall score in our CRM.\n" : "Ihre Anfrage umfasst die Speicherung des Gesamtwerts in unserem CRM.\n";
        }
        $text .= $confirm;
    }
    $text .= "\n\n".$delivery['privacy'];
    $radar = function_exists('gzcompress') ? readinessRadarPng($report['topics']) : null;
    $html=readinessMailHtml($report,$en,$delivery['privacy'],$confirm,$radar!==null);
    checkMail($mail,$email,$title.' · ECTRO Academy',$text."\n\n".$report['method'],$html,$transport,$radar);
    return ['sent'=>true,'contact'=>$contact];
}
