<?php
declare(strict_types=1);
require_once __DIR__.'/../app/public-readiness.php';

set_error_handler(static function (int $level, string $message, string $path, int $line): never {
    throw new ErrorException($message, 0, $level, $path, $line);
});

$checks = 0;
function expectModel(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
}

function rejectsModel(callable $run): void {
    try {
        $run();
    } catch (ApiError $error) {
        expectModel($error->status === 422, 'Invalid model responses must return HTTP 422');
        return;
    }
    throw new RuntimeException('Invalid model response accepted');
}

foreach (['personal', 'team'] as $scope) {
    $de = perspectiveCatalogue(false, $scope);
    $en = perspectiveCatalogue(true, $scope);
    $ids = array_keys($en['criteria']);
    expectModel($de['scope'] === $scope && $en['scope'] === $scope && count($ids) === 10 && array_keys($de['criteria']) === $ids,
        'A perspective has ten criteria with language-independent IDs');
    $seen = [];
    foreach ($en['questions'] as $i => $question) {
        $id = $question['id'];
        $seen[] = $id;
        expectModel($question['criteria'] === [$id] && isset($en['criteria'][$id]), 'Every question rates one criterion');
        expectModel($de['questions'][$i]['id'] === $id && $de['questions'][$i]['title'] !== $question['title'] &&
            $de['questions'][$i]['example'] !== $question['example'] && $de['criteria'][$id] !== $en['criteria'][$id],
            'Questions, examples and statements are translated');
    }
    expectModel($seen === $ids, 'Each criterion appears once in the questionnaire');
    foreach (['yes' => 7.0, 'partial' => 4.0, 'no' => 1.0, 'unknown' => 1.0] as $answer => $value) {
        $answers = array_fill_keys($ids, $answer);
        $upper = $answer === 'unknown' ? 7.0 : $value;
        $unknown = $answer === 'unknown' ? 10 : 0;
        $bounds = ['score' => $value, 'upperScore' => $upper, 'unknown' => $unknown];
        expectModel(perspectiveAssessment($answers, $en) === $bounds, 'Uniform answers yield the correct bounds');
        foreach ([false, true] as $english) {
            $report = perspectiveReport($answers, $english, $scope);
            expectModel($report['bounds'] === $bounds && $report['scope'] === $scope && count($report['topics']) === 10,
                'The localized report uses the same bounds and includes all topics');
            expectModel((bool)$report['strengths'] === ($answer === 'yes') && $report['insight'] && $report['week'] && $report['month'],
                'Each response pattern supplies evidence-based strengths and a development plan');
            foreach ($report['topics'] as $topic) {
                expectModel($topic[$answer] === 1 && array_sum(array_diff_key($topic, ['name' => true])) === 1,
                    'Each topic has one real observation and no padded counts');
            }
        }
    }

    $half = array_fill_keys($ids, 'partial');
    $first = $ids[0];
    rejectsModel(fn() => perspectiveAssessment(array_diff_key($half, [$first => true]), $en));
    rejectsModel(fn() => perspectiveAssessment([...$half, 'outside' => 'yes'], $en));
    rejectsModel(fn() => perspectiveAssessment([...array_diff_key($half, [$first => true]), 'outside' => 'yes'], $en));
    rejectsModel(fn() => perspectiveAssessment([...$half, $first => 'somewhat'], $en));
    rejectsModel(fn() => perspectiveAssessment([...$half, $first => ['yes']], $en));

    $last = $ids[9];
    $focusOne = perspectiveReport([...$half, $first => 'no', $last => 'unknown'], true, $scope);
    $focusTwo = perspectiveReport([...$half, $first => 'unknown', $last => 'no'], true, $scope);
    expectModel($focusOne['week'] !== $focusTwo['week'] && $focusOne['month'] !== $focusTwo['month'] && $focusOne['insight'] !== $focusTwo['insight'],
        'A different area of need changes the exercise, month plan and insight');
    expectModel($focusOne['actions'][0] === $focusOne['week'], 'The main action and immediate exercise use the same response');
    expectModel(perspectiveReport(array_reverse($half, true), true, $scope) === perspectiveReport($half, true, $scope),
        'Priorities are stable regardless of submitted answer order');
    expectModel($focusOne['bounds']['score'] < $focusOne['bounds']['upperScore'] && $focusOne['bounds']['unknown'] === 1,
        'An open statement widens the score range');
}

$personal = perspectiveCatalogue(true, 'personal');
$team = perspectiveCatalogue(true, 'team');
expectModel(!array_intersect_key($personal['criteria'], $team['criteria']), 'Personal and team criteria have distinct answers');
$teamYes = array_fill_keys(array_keys($team['criteria']), 'yes');
$unbalanced = [...$teamYes, 'team_experiment' => 'no', 'team_safety' => 'no', 'team_adaptability' => 'no'];
$balanced = [...$teamYes, 'team_decisions' => 'no', 'team_ai' => 'no', 'team_safety' => 'no'];
expectModel(perspectiveAssessment($unbalanced, $team)['score'] === 3.9 && perspectiveAssessment($balanced, $team)['score'] === 5.1,
    'Team scoring accounts for balance between clusters as well as overall coverage');
$teamReport = perspectiveReport([...$teamYes, 'team_safety' => 'partial'], true, 'team');
expectModel(str_contains($teamReport['summary'], 'your perspective on the team') && $teamReport['offer'] === 'AI Culture Camp',
    'Team report states whose view is reflected and offers the relevant Academy format');

$org = checkCatalogue(true);
$orgAnswers = array_fill_keys(array_keys($org['criteria']), 'yes');
$orgAnswers['workflows'] = 'no';
$organisation = checkReport($orgAnswers, true);
expectModel($organisation['scope'] === 'organization' && $organisation['bounds'] === checkAssessment($orgAnswers, $org),
    'Organization enrichment keeps the existing stage calculation');
expectModel($organisation['topics'][0]['no'] === 1 && $organisation['topics'][0]['yes'] === 2 &&
    str_contains($organisation['insight'], 'Digital tools') && $organisation['week'] === $org['criteria']['workflows'][1],
    'Organization enrichment uses the real topic counts and relates an early gap to a strength');
expectModel(str_contains($organisation['month'], 'day 30'), 'Organization report includes the 30-day plan');

foreach (['personal', 'team', 'organization'] as $scope) {
    $de = checkScenarios(false, $scope);
    $en = checkScenarios(true, $scope);
    expectModel(count($de) === 2 && count($en) === 2, 'Each perspective offers two mini scenarios');
    foreach ($de as $i => $case) {
        expectModel(count($case['options']) === 3 && count($case['feedback']) === 3 && isset($case['feedback'][$case['correct']]),
            'Every scenario has three choices, each with feedback');
        expectModel($case['correct'] === $en[$i]['correct'] && $case['options'] !== $en[$i]['options'] && $case['feedback'] !== $en[$i]['feedback'],
            'Scenario interpretation stays consistent across languages');
    }
}
rejectsModel(fn() => perspectiveCatalogue(true, 'organization'));
rejectsModel(fn() => checkScenarios(true, 'invalid'));

echo "$checks assessment model checks passed.\n";
