<?php
declare(strict_types=1);

require __DIR__.'/../app/academy-leads.php';
require __DIR__.'/../app/readiness-report-mail.php';
require __DIR__.'/../app/readiness-radar.php';

function expectReport(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$privacy = 'https://ectro-academy.de/privacy.php';
$answerKeys = ['yes', 'partial', 'no', 'unknown'];
$topics = [];
foreach (range(0, 9) as $index) {
    $topic = array_fill_keys($answerKeys, 0);
    $topic[$answerKeys[$index % 4]] = 1;
    $topics[] = ['name'=>'Topic <'.($index + 1).'>', ...$topic];
}
$report = [
    'bounds'=>['score'=>3.7, 'upperScore'=>4.9],
    'range'=>'3.7–4.9',
    'summary'=>'Based on eight answers.',
    'topics'=>$topics,
    'actions'=>['Try this next.'],
    'offer'=>'A practice format',
    'method'=>'Your assessment is based on your own experience.',
    'strengths'=>['Strength <one>', 'Strength & two'],
    'insight'=>'Insight <one>',
    'week'=>'Week <one>',
    'month'=>'Month <one>',
];

foreach (['personal', 'team', 'organization'] as $scope) {
    foreach (['de', 'en'] as $lang) {
        $en = $lang === 'en';
        $scopedReport = [...$report, 'scope'=>$scope];
        if ($scope === 'team') {
            $scopedReport += ['context'=>'R&D <West>', 'role'=>$en ? 'lead' : 'member'];
        }
        if ($scope === 'organization') {
            foreach ($scopedReport['topics'] as &$topic) {
                foreach ($answerKeys as $key) $topic[$key] *= 3;
            }
            unset($topic);
        }
        $html = readinessMailHtml($scopedReport, $en, $privacy, null, true);
        expectReport(str_contains($html, '<html lang="'.$lang.'">')
            && str_contains($html, 'src="cid:'.READINESS_CHART_ID.'"'), 'The HTML is localized and the chart is embedded');
        expectReport(str_contains($html, 'href="https://ectro-academy.de/readiness/?scope='.$scope.'&amp;lang='.$lang.(($scopedReport['role']??'')==='lead'?'&amp;role=lead':'').'"')
            && str_contains($html, $en ? 'Repeat the self-assessment in 30 days' : 'Selbstcheck in 30 Tagen wiederholen'),
            'The repeat link preserves scope and language');
        foreach (['Strength &lt;one&gt;', 'Strength &amp; two', 'Insight &lt;one&gt;', 'Week &lt;one&gt;', 'Month &lt;one&gt;'] as $escaped) {
            expectReport(str_contains($html, $escaped), 'The practice content and interpretation are HTML escaped');
        }
        if ($scope === 'team') {
            expectReport(str_contains($html, ($en ? 'Team lead' : 'Teammitglied').' · R&amp;D &lt;West&gt;'),
                'The team role is localized and the context is escaped');
        }
        if ($scope === 'organization') {
            expectReport(substr_count($html, 'scope="rowgroup"') === 10
                && str_contains($html, $en ? 'Established' : 'Etabliert') && str_contains($html, 'Pilot'),
                'Organisational reports retain three-statement counts and labels');
        } else {
            expectReport(substr_count($html, 'scope="row"') === 10, 'Short reports give each topic one status');
            foreach ($en ? ['Yes', 'Partly', 'Not yet', 'Unknown'] : ['Trifft zu', 'Teilweise', 'Noch nicht', 'Offen'] as $label) {
                expectReport(str_contains($html, '</span> '.$label.'</td>'), 'Short reports render a localized answer label');
            }
        }
    }
}

$legacy = readinessMailHtml(array_diff_key($report, array_fill_keys(['strengths', 'insight', 'week', 'month'], true)), true, $privacy, null);
expectReport(str_contains($legacy, '<title>Your self-assessment</title>')
    && !str_contains($legacy, 'Your practice plan') && !str_contains($legacy, 'scope=organization'),
    'Existing reports work without the new fields');
expectReport(readinessRepeatUrl('personal&malicious=true', true) === 'https://ectro-academy.de/readiness/?scope=organization&lang=en',
    'Invalid scope cannot alter the repeat URL');

$allYes = ['name'=>'Topic', 'yes'=>1, 'partial'=>0, 'no'=>0, 'unknown'=>0];
$yesTopics = array_fill(0, 10, $allYes);
$allKnown = readinessMailHtml([...$report, 'scope'=>'personal', 'topics'=>$yesTopics,
    'range'=>'7.0', 'bounds'=>['score'=>7.0, 'upperScore'=>7.0]], true, $privacy, null, true);
expectReport(!str_contains($allKnown, 'dashed line'), 'Ten known short-check answers leave no unknown range');

$allUnknown = [...$allYes, 'yes'=>0, 'unknown'=>1];
$unknownTopics = array_fill(0, 10, $allUnknown);
$unknownHtml = readinessMailHtml([...$report, 'scope'=>'team', 'topics'=>$unknownTopics,
    'range'=>'1.0–7.0', 'bounds'=>['score'=>1.0, 'upperScore'=>7.0]], true, $privacy, null, true);
expectReport(str_contains($unknownHtml, 'Possible range') && str_contains($unknownHtml, 'All statements are open.'),
    'Ten unknown short-check answers display the full range');

function reportPixels(array $topics): string {
    $png = readinessRadarPng($topics);
    $data = '';
    for ($position = 8; $position < strlen($png); $position += 12 + $length) {
        $length = unpack('N', $png, $position)[1];
        if (substr($png, $position + 4, 4) === 'IDAT') $data .= substr($png, $position + 8, $length);
    }
    return gzuncompress($data);
}

function reportPixel(string $pixels, int $x, int $y): string {
    return substr($pixels, $y * (1 + 640 * 3) + 1 + $x * 3, 3);
}

$accent = "\xb2\x02\x6c";
$partial = reportPixels(array_fill(0, 10, [...$allYes, 'yes'=>0, 'partial'=>1]));
$yes = reportPixels($yesTopics);
$no = reportPixels(array_fill(0, 10, [...$allYes, 'yes'=>0, 'no'=>1]));
$unknown = reportPixels($unknownTopics);
expectReport(reportPixel($yes, 320, 88) === $accent, 'A Yes reaches the outer ring');
expectReport(reportPixel($partial, 320, 204) === $accent, 'A Partly reaches the half ring');
expectReport(reportPixel($no, 320, 320) === $accent, 'A known negative is marked at the center');
expectReport(!str_contains($unknown, $accent)
    && reportPixel($unknown, 323, 89) !== reportPixel($no, 323, 89)
    && reportPixel($unknown, 331, 91) === reportPixel($no, 331, 91),
    'Unknown answers have no marker and draw a dashed upper bound at the outer ring');

echo "Bilingual readiness mail and single-statement radar checks passed.\n";
