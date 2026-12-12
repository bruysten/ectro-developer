<?php
declare(strict_types=1);

const READINESS_CHART_ID = 'self-assessment-profile';

function readinessRepeatUrl(string $scope, bool $en, string $role=''): string {
    $scope = in_array($scope, ['personal', 'team', 'organization'], true) ? $scope : 'organization';
    return 'https://ectro-academy.de/readiness/?scope='.$scope .'&lang='.($en ? 'en' : 'de')
        .(in_array($role,['lead','area'],true)?'&role='.$role:'');
}

function readinessMailHtml(array $report, bool $en, string $privacy, ?string $confirm, bool $withRadar=false): string {
    $escape = static fn(string $text) => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $t = static fn(string $de, string $english) => $en ? $english : $de;
    $link = static fn(string $url, string $label) => '<a href="'.$escape($url).'" style="color:#9e005e;font-weight:bold">'.$escape($label).'</a>';
    $accent = '#b2026c';
    $plum = '#331d2d';
    $muted = '#635360';
    $line = '#eadfe3';
    $table = '<table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="border-collapse:collapse;table-layout:fixed">';
    $bar = static function (array $segments, int $height) use ($table): string {
        $total = array_sum(array_column($segments, 0));
        $html = $table.'<tr aria-hidden="true">';
        foreach ($segments as [$value, $color]) {
            if ($value <= 0) continue;
            $width = round(100 * $value / $total, 4).'%';
            $html .= '<td width="'.$width.'" height="'.$height.'" bgcolor="'.$color.'" style="width:'.$width.';height:'.$height.'px;background-color:'.$color.';font-size:0;line-height:0">&nbsp;</td>';
        }
        return $html.'</tr></table>';
    };
    $scope = $report['scope'] ?? 'organization';
    $shortCheck = $scope === 'personal' || $scope === 'team';
    $statuses = [
        'yes' => [$shortCheck ? $t('Trifft zu', 'Yes') : $t('Etabliert', 'Established'), $accent],
        'partial' => [$shortCheck ? $t('Teilweise', 'Partly') : 'Pilot', '#e5a0be'],
        'no' => [$t('Noch nicht', 'Not yet'), '#765868'],
        'unknown' => [$t('Offen', 'Unknown'), '#e5dde1'],
    ];
    $legend = '<thead><tr>';
    foreach ($statuses as $key => [$label, $color]) {
        $legend .= '<th scope="col" id="status-'.$key.'" width="25%" align="left" valign="top" style="padding:0 0 12px;color:'.$muted.';font-size:11px;line-height:1.35;font-weight:bold">'
            .'<span aria-hidden="true" style="color:'.$color.';font-size:16px;line-height:1">&#9632;</span><br>'.$escape($label).'</th>';
    }
    $profile = '<table aria-label="'.$t('Antworten nach Themen', 'Answers by topic').'" width="100%" border="0" cellspacing="0" cellpadding="0" style="border-collapse:collapse;table-layout:fixed">';
    if (!$shortCheck) $profile .= $legend.'</tr></thead>';
    $known = $unknown = 0;
    foreach ($report['topics'] as $index => $row) {
        $topic = 'topic-'.$index;
        $name = sprintf('%02d', $index+1).' · '.$escape($row['name']);
        $known += $row['yes'] + $row['partial'] + $row['no'];
        $unknown += $row['unknown'];
        if ($shortCheck) {
            $profile .= '<tr><th scope="row" width="70%" align="left" style="padding:11px 6px 11px 0;border-top:1px solid '.$line.';color:'.$plum.';font-size:15px;line-height:1.35">'.$name.'</th>';
            foreach ($statuses as $key => [$label, $color]) {
                if (!$row[$key]) continue;
                $profile .= '<td align="right" style="padding:11px 0;border-top:1px solid '.$line.';color:'.$plum.';font-size:13px;line-height:1.35">'
                    .'<span aria-hidden="true" style="color:'.$color.'">&#9632;</span> '.$escape($label).'</td>';
            }
            $profile .= '</tr>';
            continue;
        }
        $segments = [];
        foreach ($statuses as $key => [, $color]) {
            $segments[] = [$row[$key], $color];
        }
        $profile .= '<tbody><tr><th id="'.$topic.'" scope="rowgroup" colspan="4" align="left" style="padding:13px 0 7px;border-top:1px solid '.$line.';color:'.$plum.';font-size:15px;line-height:1.35">'
            .$name.'</th></tr><tr><td colspan="4">'.$bar($segments, 8).'</td></tr><tr>';
        foreach ($statuses as $key => $_) {
            $value = $row[$key];
            $profile .= '<td headers="'.$topic.' status-'.$key.'" style="padding:5px 6px 10px 0;color:'.($value ? $plum : $muted).';font-size:13px;line-height:1.2;font-weight:'.($value ? 'bold' : 'normal').'">'.$value.'</td>';
        }
        $profile .= '</tr></tbody>';
    }
    $profile .= '</table>';
    $radar = '';
    if ($withRadar) {
        $explanation=$shortCheck
            ? $t('Je weiter außen ein Punkt liegt, desto stärker trifft die Aussage zum jeweiligen Thema zu. „Teilweise“ zählt zur Hälfte.',
                'The further out a point lies, the more the statement applies. “Partly” counts half.')
            : $t('Je weiter außen ein Punkt liegt, desto mehr ist im jeweiligen Bereich bereits umgesetzt. Eine Erprobung zählt zur Hälfte.',
                'The further out a point lies, the more is in place in that area. Pilots count half.');
        if ($unknown) $explanation.=$t(' Die gestrichelte Linie zeigt den Spielraum durch offene Antworten.',
            ' The dashed line shows the upper bound for unanswered statements.');
        if (!$known) $explanation=$t('Alle Angaben sind offen. Die gestrichelte Linie zeigt den gesamten möglichen Bereich.',
            'All statements are open. The dashed line shows the full possible range.');
        $radar='<img alt="'.$t('Profil der zehn Themen. Alle Antworten stehen in der Tabelle.','Ten-topic profile. All answers are listed in the table.').'" src="cid:'.READINESS_CHART_ID.'" width="320" style="display:block;margin:10px auto 16px;width:100%;max-width:320px;height:auto">'
            .'<p style="font-size:14px;line-height:1.55;color:'.$muted.';margin:0 0 24px">'.$explanation.'</p>';
    }

    $lower = ($report['bounds']['score'] - 1) * 10;
    $upper = ($report['bounds']['upperScore'] - 1) * 10;
    $hasRange = $upper > $lower;
    $scale = $bar([[$lower, $accent], [$upper - $lower, '#e5a0be'], [60 - $upper, '#ecdae2']], 12);
    $scale .= $table.'<tr aria-hidden="true">';
    for ($tick = 1; $tick <= 7; $tick++) {
        $align = $tick === 1 ? 'left' : ($tick === 7 ? 'right' : 'center');
        $width = $tick === 1 || $tick === 7 ? '8.3333%' : '16.6667%';
        $scale .= '<td align="'.$align.'" width="'.$width.'" style="width:'.$width.';padding-top:6px;color:'.$muted.';font-size:12px;line-height:1.3">'.$tick.'</td>';
    }
    $scale .= '</tr></table>';
    $scoreLabel = $known === 0 ? $t('Mögliche Spanne', 'Possible range') : $t($shortCheck ? 'Orientierungswert' : 'Reifegrad', 'Assessment score');
    $score = $known === 0 ? '1–7' : $escape($report['range']).' <span style="font-size:19px;color:'.$muted.'">/ 7</span>';
    $scaleLegend = '';
    if ($hasRange && $known > 0) {
        $scaleLegend = '<p style="margin:9px 0 0;color:'.$muted.';font-size:12px;line-height:1.4">'
            .$t('Hellrosa zeigt den Spielraum durch offene Antworten.', 'Light pink shows how far unknown answers could raise the score.').'</p>';
    }

    $actions = '<ol style="margin:0;padding:0 0 0 24px;color:'.$plum.';font-size:15px;line-height:1.55">';
    foreach ($report['actions'] as $action) {
        $actions .= '<li style="padding-left:4px;margin:0 0 10px">'.$escape($action).'</li>';
    }
    $actions .= '</ol>';

    $insights = '';
    if (!empty($report['strengths'])) {
        $strengths = implode(' · ', array_map($escape, $report['strengths']));
        $insights .= '<h2 style="margin:15px 0 3px;color:'.$plum.';font-size:13px;line-height:1.4">'.$t('Was schon gelingt', 'What is working').'</h2>'
            .'<p style="margin:0;color:'.$plum.';font-size:15px;line-height:1.5">'.$strengths.'</p>';
    }
    if (!empty($report['insight'])) {
        $insights .= '<h2 style="margin:15px 0 3px;color:'.$plum.';font-size:13px;line-height:1.4">'.$t('Was auffällt', 'What stands out').'</h2>'
            .'<p style="margin:0;color:'.$plum.';font-size:15px;line-height:1.5">'.$escape($report['insight']).'</p>';
    }

    $practice = '';
    if (!empty($report['week']) || !empty($report['month'])) {
        $practice = '<h2 style="margin:7px 0 10px;color:'.$plum.';font-family:Georgia,\'Times New Roman\',serif;font-size:21px;line-height:1.2;font-weight:normal">'
            .$t('Ihr Übungsplan', 'Your practice plan').'</h2>';
        $periods = ['week' => $t('In den nächsten 7 Tagen', 'In the next 7 days'), 'month' => $t('In den nächsten 30 Tagen', 'In the next 30 days')];
        foreach ($periods as $key => $label) {
            if (empty($report[$key])) continue;
            $practice .= '<h3 style="margin:0 0 3px;color:'.$plum.';font-size:13px;line-height:1.4">'.$label.'</h3>'
                .'<p style="margin:0 0 11px;color:'.$plum.';font-size:15px;line-height:1.5">'.$escape($report[$key]).'</p>';
        }
    }
    if (isset($report['scope'])) {
        $practice .= '<p style="margin:9px 0 11px;font-size:14px;line-height:1.45">'
            .$link(readinessRepeatUrl($scope, $en, $report['role']??''), $t('Selbstcheck in 30 Tagen wiederholen', 'Repeat the self-assessment in 30 days')).'</p>';
    }

    $offer = $escape($report['offer']);
    $contact = '';
    if ($confirm) {
        $message = $t('Bestätigen Sie Ihre Anfrage innerhalb von 24 Stunden, damit wir Sie zu passenden Angeboten kontaktieren können.',
            'Confirm your request within 24 hours so we can contact you to discuss suitable programmes.');
        if (!empty($report['shareResult'])) $message .= $t(' Damit bestätigen Sie auch, dass wir Ihren Gesamtwert für die Beratung im CRM speichern dürfen.', ' This also confirms that we may save your overall score in our CRM for the consultation.');
        $confirmLabel = $t('Kontaktanfrage bestätigen', 'Confirm contact request');
        $contact = <<<HTML
<p style="margin:13px 0 15px;color:$plum;font-size:15px;line-height:1.5">$message</p>
<table role="presentation" border="0" cellspacing="0" cellpadding="0" style="border-collapse:separate">
    <tr><td align="center" bgcolor="$accent" style="background-color:$accent;border-radius:6px">
        <a href="{$escape($confirm)}" style="display:inline-block;padding:12px 15px;border:1px solid $accent;border-radius:6px;color:#ffffff;font-size:14px;line-height:1.3;font-weight:bold;text-decoration:none">$confirmLabel</a>
    </td></tr>
</table>
HTML;
    }

    $lang = $en ? 'en' : 'de';
    $title = match ($report['scope'] ?? null) {
        'personal' => $t('Ihr persönlicher Selbstcheck', 'Your personal self-assessment'),
        'team' => $t('Ihr Team-Selbstcheck', 'Your team self-assessment'),
        'organization' => $t('Ihr Organisations-Selbstcheck', 'Your organisation self-assessment'),
        default => $t('Ihr Selbstcheck', 'Your self-assessment'),
    };
    $role = match ($report['role'] ?? null) {
        'lead' => $t('Teamleitung', 'Team lead'),
        'member' => $t('Teammitglied', 'Team member'),
        default => '',
    };
    $details = array_filter([$role, $escape($report['context'] ?? '')], static fn(string $value): bool => $value !== '');
    $context = $details ? '<p style="margin:0 0 13px;color:'.$muted.';font-size:13px;line-height:1.4">'.implode(' · ', $details).'</p>' : '';
    $summary = $escape($report['summary']);
    $method = $escape($report['method']);
    $privacyLink = $link($privacy, $t('Datenschutz', 'Privacy'));
    $contactLink = $link('mailto:'.ACADEMY_CONTACT, ACADEMY_CONTACT);

    return <<<HTML
<!doctype html>
<html lang="$lang">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>$title</title>
</head>
<body style="margin:0;padding:0;background-color:#f8f4f1;color:$plum;font-family:Arial,Helvetica,sans-serif;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%">
<table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" bgcolor="#f8f4f1" style="background-color:#f8f4f1">
<tr><td align="center" style="padding:20px 10px">
    <!--[if mso]><table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0"><tr><td><![endif]-->
    <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" bgcolor="#fffdfb" style="max-width:600px;background-color:#fffdfb;border:1px solid $line;font-family:Arial,Helvetica,sans-serif;color:$plum;text-align:left">
        <tr><td style="padding:20px 22px 18px;border-top:4px solid $accent">
            <p style="margin:0;color:$plum;font-size:20px;line-height:1.2;font-weight:bold">ECTRO Academy</p>
            <p style="margin:5px 0 0;color:$muted;font-size:12px;line-height:1.4" lang="en">Human learning. Organisational intelligence.</p>
        </td></tr>
        <tr><td bgcolor="#f8e9f0" style="padding:24px 22px 23px;background-color:#f8e9f0">
            <h1 style="margin:0 0 15px;color:$plum;font-family:Georgia,'Times New Roman',serif;font-size:30px;line-height:1.12;font-weight:normal">$title</h1>
            $context
            <p style="margin:0;color:$muted;font-size:13px;line-height:1.4;font-weight:bold">$scoreLabel</p>
            <p style="margin:0 0 13px;color:$accent;font-size:42px;line-height:1.1;font-weight:bold;letter-spacing:-1px">$score</p>
            $scale
            $scaleLegend
            <p style="margin:14px 0 0;color:$plum;font-size:15px;line-height:1.5">$summary</p>
            $insights
        </td></tr>
        <tr><td style="padding:24px 22px 15px">
            <h2 style="margin:0 0 12px;color:$plum;font-family:Georgia,'Times New Roman',serif;font-size:24px;line-height:1.2;font-weight:normal">{$t('Ihr Profil', 'Your profile')}</h2>
            $radar
            $profile
        </td></tr>
        <tr><td style="padding:22px 22px 10px;border-top:1px solid $line">
            <h2 style="margin:0 0 12px;color:$plum;font-family:Georgia,'Times New Roman',serif;font-size:24px;line-height:1.2;font-weight:normal">{$t('Ihre nächsten Schritte', 'Next steps')}</h2>
            $actions
            $practice
        </td></tr>
        <tr><td style="padding:5px 22px 22px">
            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" bgcolor="#f8e9f0" style="background-color:#f8e9f0;border-left:3px solid $accent">
            <tr><td style="padding:15px 15px 16px">
                <h2 style="margin:0 0 4px;color:$plum;font-size:13px;line-height:1.4">{$t('Passendes Format', 'Suggested format')}</h2>
                <p style="margin:0;color:#9e005e;font-family:Georgia,'Times New Roman',serif;font-size:20px;line-height:1.3">$offer</p>
                $contact
            </td></tr>
            </table>
        </td></tr>
        <tr><td style="padding:0 22px 20px;color:$muted">
            <h2 style="margin:0 0 4px;font-size:13px;line-height:1.4">{$t('Zur Einordnung', 'How to read your result')}</h2>
            <p style="margin:0;font-size:13px;line-height:1.5">$method</p>
        </td></tr>
        <tr><td bgcolor="#f8f4f1" style="padding:16px 22px;border-top:1px solid $line;background-color:#f8f4f1;color:$muted;font-size:12px;line-height:1.6">
            intelligence GmbH · Grafenberger Allee 128 · 40237 Düsseldorf<br>
            $privacyLink · $contactLink
        </td></tr>
    </table>
    <!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</body>
</html>
HTML;
}
