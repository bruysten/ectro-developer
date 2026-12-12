<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';

function checkModelCopy(string $scope): array {
    static $models = null;
    $models ??= require __DIR__.'/check-model-catalogue.php';
    return $models[$scope] ?? fail(422, 'Invalid assessment scope');
}

function perspectiveCatalogue(bool $en, string $scope): array {
    if (!in_array($scope, ['personal', 'team'], true)) fail(422, 'Invalid assessment scope');
    $questions = [];
    $criteria = [];
    foreach (checkModelCopy($scope) as $id => $entry) {
        $copy = $entry[$en ? 'en' : 'de'];
        $questions[] = [
            'id' => $id,
            'label' => $copy['label'],
            'title' => $copy['title'],
            'example' => $copy['example'],
            'criteria' => [$id],
        ];
        $criteria[$id] = [$copy['statement'], $copy['action']];
    }
    return compact('scope', 'questions', 'criteria');
}

function perspectiveAssessment(array $answers, array $catalog): array {
    if (count($answers) !== count($catalog['criteria'])) fail(422, 'Incomplete assessment');
    $lower = [];
    $upper = [];
    $unknown = 0;
    foreach ($catalog['criteria'] as $id => $_) {
        $answer = $answers[$id] ?? null;
        $lower[$id] = match ($answer) {
            'yes' => 1.0,
            'partial' => 0.5,
            'no', 'unknown' => 0.0,
            default => fail(422, 'Invalid response'),
        };
        $upper[$id] = $answer === 'unknown' ? 1.0 : $lower[$id];
        $unknown += (int)($answer === 'unknown');
    }

    $clusters = [];
    if ($catalog['scope'] === 'team') {
        foreach (checkModelCopy('team') as $id => $entry) {
            $clusters[$entry['cluster']][] = $id;
        }
    }
    $scoreFor = static function (array $values) use ($clusters): float {
        $mean = array_sum($values) / count($values);
        if ($clusters) {
            $clusterMeans = [];
            foreach ($clusters as $ids) {
                $clusterMeans[] = array_sum(array_intersect_key($values, array_flip($ids))) / count($ids);
            }
            $mean = 0.7 * $mean + 0.3 * min($clusterMeans);
        }
        return round(1 + 6 * $mean, 1);
    };
    return ['score' => $scoreFor($lower), 'upperScore' => $scoreFor($upper), 'unknown' => $unknown];
}

function perspectiveReport(array $answers, bool $en, string $scope): array {
    $catalog = perspectiveCatalogue($en, $scope);
    $bounds = perspectiveAssessment($answers, $catalog);
    $num = static fn(float $value): string => number_format($value, 1, $en ? '.' : ',', '');
    $score = $num($bounds['score']);
    $range = $bounds['upperScore'] > $bounds['score'] ? $score.'–'.$num($bounds['upperScore']) : $score;
    $total = count($answers);
    $known = $total - $bounds['unknown'];
    $summary = $en ? "Based on $known of $total statements." : "Die Einschätzung beruht auf $known von $total Aussagen.";
    if (!$known) {
        $summary = $en ? 'All answers are open. Your current position is still unclear.' : 'Alle Aussagen sind offen. Ihr Standort lässt sich noch nicht eingrenzen.';
    } elseif ($bounds['unknown']) {
        $summary .= $en ? ' Checking the open statements will narrow the range.' : 'Wenn Sie die offenen Aussagen prüfen, wird die Spanne genauer.';
    }
    if ($scope === 'team') {
        $summary .= $en ? ' This reflects your perspective on the team.' : ' Die Einschätzung gibt Ihre persönliche Sicht auf das Team wieder.';
    }

    $topics = [];
    $priorities = checkPracticePriorities($answers, array_keys($catalog['criteria']));
    $gaps = array_values(array_filter($priorities, static fn(string $id): bool => $answers[$id] !== 'yes'));
    $focus = $priorities[0];
    $profile = checkDevelopmentProfile($catalog, $answers, $focus, $en, $scope);
    $actions = [];
    foreach (array_slice($gaps, 0, 3) as $id) {
        $actions[] = checkPracticeExercise($catalog['criteria'][$id], $answers[$id], $en, $scope);
    }
    if (!$actions) $actions[] = $profile['week'];
    foreach ($catalog['questions'] as $question) {
        $counts = ['yes' => 0, 'partial' => 0, 'unknown' => 0, 'no' => 0];
        $counts[$answers[$question['criteria'][0]]] = 1;
        $topics[] = ['name' => $question['label']] + $counts;
    }

    $offer = match ($focus) {
        'personal_data', 'personal_ai', 'team_data' => 'Data & AI Masterclass',
        'team_safety', 'team_communication', 'team_knowledge', 'team_decisions' => 'AI Culture Camp',
        'team_ai', 'team_experiment', 'team_adaptability' => 'AI Leadership Hackathon',
        default => $en ? 'AI training & seminars' : 'KI-Schulungen & Seminare',
    };
    $method = $en
        ? 'Yes earns one point, partly earns half, and no earns zero. The lower bound gives open answers zero and the upper bound gives them one.'
        : 'Ja zählt einen Punkt, teilweise einen halben und nein null Punkte. Offene Antworten zählen für die Untergrenze null und für die Obergrenze einen Punkt.';
    $method .= match ([$scope, $en]) {
        ['personal', true] => ' All ten practices count equally. Their average is mapped to the 1–7 scale.',
        ['personal', false] => ' Alle zehn Verhaltensweisen zählen gleich. Ihr Durchschnitt wird auf die Skala von 1 bis 7 übertragen.',
        ['team', true] => ' The score combines the average of all ten practices (70%) with the lowest average across coordination, workflows, and learning (30%). The result is mapped to the 1–7 scale.',
        ['team', false] => ' Der Wert kombiniert den Durchschnitt aller zehn Praktiken (70 %) mit dem niedrigsten Durchschnitt aus Abstimmung, Arbeitsabläufen und Lernen (30 %). Das Ergebnis wird auf die Skala von 1 bis 7 übertragen.',
    };
    return compact('scope', 'bounds', 'score', 'range', 'summary', 'actions', 'topics', 'offer', 'method') + $profile;
}

function enrichOrganisationReport(array $report, array $answers, bool $en): array {
    $catalog = checkCatalogue($en);
    $focus = $catalog['stages'][1]['criterionOrder'][0];
    foreach ($catalog['stages'] as $stage) {
        $priorities = checkPracticePriorities($answers, $stage['criterionOrder']);
        if ($priorities && $answers[$priorities[0]] !== 'yes') {
            $focus = $priorities[0];
            break;
        }
    }
    return ['scope' => 'organization'] + $report + checkDevelopmentProfile($catalog, $answers, $focus, $en, 'organization');
}

function checkPracticePriorities(array $answers, array $ids): array {
    $rank = ['no' => 0, 'partial' => 1, 'unknown' => 2, 'yes' => 3];
    usort($ids, static fn(string $a, string $b): int => $rank[$answers[$a]] <=> $rank[$answers[$b]]);
    return $ids;
}

function checkPracticeExercise(array $criterion, string $status, bool $en, string $scope): string {
    [$statement, $action] = $criterion;
    if ($status === 'no' || $status === 'partial') return $action;
    $prompt = match ([$status, $scope === 'personal', $en]) {
        ['unknown', true, true] => 'Use a recent task to check how well this fits your work.',
        ['unknown', true, false] => 'Prüfen Sie an einer aktuellen Aufgabe, wie gut diese Aussage auf Ihre Arbeit zutrifft.',
        ['unknown', false, true] => 'Use a recent case with colleagues to check how well this statement fits.',
        ['unknown', false, false] => 'Prüfen Sie mit Kolleginnen und Kollegen an einem aktuellen Fall, wie gut diese Aussage zutrifft.',
        ['yes', true, true] => 'Take a demanding recent task and check where this practice held up.',
        ['yes', true, false] => 'Prüfen Sie an einer anspruchsvollen aktuellen Aufgabe, wo sich diese Vorgehensweise bewährt hat.',
        ['yes', false, true] => 'Ask colleagues to review where this practice held up in a demanding recent case.',
        ['yes', false, false] => 'Prüfen Sie mit Kolleginnen und Kollegen an einem anspruchsvollen Fall, wo sich diese Vorgehensweise bewährt hat.',
    };
    return $prompt.' '.($en ? '“'.$statement.'”' : '„'.$statement.'“');
}

function checkDevelopmentProfile(array $catalog, array $answers, string $focus, bool $en, string $scope): array {
    $strengths = [];
    $established = [];
    $questions = array_column($catalog['questions'], null, 'id');
    foreach ($questions as $id => $question) {
        $otherStates = array_filter($question['criteria'], static fn(string $criterion): bool => $answers[$criterion] !== 'yes');
        $established[$id] = !$otherStates;
        if ($established[$id] && count($strengths) < 3) $strengths[] = $question['label'];
        if (in_array($focus, $question['criteria'], true)) $focusTopic = $id;
    }
    $model = checkModelCopy($scope)[$focusTopic];
    $copy = $model[$en ? 'en' : 'de'];
    $label = $questions[$focusTopic]['label'];
    $lever = $model['lever'];
    $leverLabel = $questions[$lever]['label'];
    $status = $answers[$focus];
    $context = match (true) {
        $status === 'yes' => $en ? 'You reported established practices throughout.' : 'Ihren Angaben zufolge sind alle abgefragten Praktiken etabliert.',
        $status === 'unknown' => $en ? "There is still an open question about “{$label}”." : "Bei „{$label}“ ist noch eine Antwort offen.",
        $established[$lever] => $en ? "“{$leverLabel}” is already a strength you can build on." : "„{$leverLabel}“ ist bereits etabliert. Darauf können Sie aufbauen.",
        default => $en ? "Your answers point to an opportunity to develop “{$label}”." : "Ihre Antworten zeigen Entwicklungsspielraum bei „{$label}“.",
    };
    $insight = $context.' '.$copy['insight'];
    $week = checkPracticeExercise($catalog['criteria'][$focus], $status, $en, $scope);
    $start = match ([$status, $en]) {
        ['unknown', true] => 'Use weeks 2 and 3 to collect two more examples and update your answer.',
        ['unknown', false] => 'Sammeln Sie in Woche 2 und 3 je ein weiteres Beispiel und aktualisieren Sie Ihre Antwort.',
        ['yes', true] => 'In weeks 2 and 3, test the practice on two more cases, including an exception.',
        ['yes', false] => 'Erproben Sie die Praxis in Woche 2 und 3 an zwei weiteren Fällen, darunter ein Ausnahmefall.',
        default => $en ? 'Repeat the exercise with a new case in weeks 2 and 3.' : 'Wiederholen Sie die Übung in Woche 2 und 3 mit je einem neuen Fall.',
    };
    $month = $start.($en ? ' By day 30, check ' : ' Prüfen Sie bis Tag 30, ').$copy['measure'];
    return compact('strengths', 'insight', 'week', 'month');
}

function checkScenarios(bool $en, string $scope): array {
    static $scenarios = null;
    $scenarios ??= require __DIR__.'/check-model-scenarios.php';
    $cases = $scenarios[$scope] ?? fail(422, 'Invalid assessment scope');
    return array_map(static fn(array $case): array => $case[$en ? 'en' : 'de'] + ['correct' => $case['correct']], $cases);
}
