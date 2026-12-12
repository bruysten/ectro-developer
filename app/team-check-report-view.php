<?php
declare(strict_types=1);
$catalogue = checkCatalogue($en,'team');
?>
<section class="tc-card tc-report" id="team-report" aria-labelledby="report-heading">
  <div class="tc-section-heading"><div><p class="tc-meta"><?= $h($round['team_name'].' · '.$round['title']) ?></p><h2 id="report-heading"><?= $t('Teamauswertung','Team report') ?></h2></div></div>
  <p><?= $t('Die Auswertung zeigt in groben Abstufungen, wie häufig das Team die Aussagen bestätigt hat. Bei kleinen Antwortgruppen bleibt das Thema geschützt.','The report uses broad bands to show how often the team confirmed each statement. A topic stays protected when a response group is small.') ?></p>
  <?php if ($otherRounds): ?>
    <form method="get" action="/teamcheck/#team-report" class="tc-compare">
      <input type="hidden" name="lang" value="<?= $lang ?>"><input type="hidden" name="round" value="<?= $h($requested) ?>">
      <label><?= $t('Mit einer freigegebenen Runde vergleichen','Compare with a published round') ?>
        <select name="compare"><option value=""><?= $t('Ohne Vergleich','No comparison') ?></option>
          <?php foreach ($otherRounds as $entry): ?>
            <option value="<?= $h($entry['id']) ?>" <?= $entry['id']===($comparison['id']??null)?'selected':'' ?>><?= $h($entry['team_name'].' · '.$entry['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="button secondary"><?= $t('Anzeigen','Show') ?></button>
    </form>
  <?php endif; ?>
  <ul class="tc-topics">
  <?php foreach ($catalogue['questions'] as $question):
      $criterion = $question['criteria'][0];
      $band = $report[$criterion] ?? 'withheld';
  ?>
    <li><div class="tc-topic-heading"><h3><?= $h($question['label']) ?></h3><span class="tc-band tc-band-<?= $h($band) ?>"><?= $statusDetails[$band] ?></span></div>
      <?php if ($comparison):
        $other = $comparison['bands'][$criterion] ?? 'withheld'; ?>
        <div class="tc-topic-heading tc-other"><span><?= $h($comparison['team_name'].' · '.$comparison['title']) ?></span><span class="tc-band tc-band-<?= $h($other) ?>"><?= $statusDetails[$other] ?></span></div>
      <?php endif; ?>
      <p class="tc-side-note"><?= $h($catalogue['criteria'][$criterion][1]) ?></p></li>
  <?php endforeach; ?>
  </ul>
  <p class="tc-side-note"><?= $t('Nutzen Sie die sichtbaren Themen für ein gemeinsames Gespräch und sammeln Sie konkrete Beispiele aus dem Arbeitsalltag.','Use the visible topics to guide a team discussion and bring examples from your day-to-day work.') ?></p>
</section>
