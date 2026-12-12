<?php declare(strict_types=1); ?>
<div class="tc-layout">
  <div class="tc-stack">
    <?php if ($round): ?>
    <section class="tc-card tc-round-detail" aria-labelledby="round-heading">
      <div class="tc-section-heading"><div><p class="tc-meta"><?= $h($round['team_name']) ?></p><h2 id="round-heading"><?= $h($round['title']) ?></h2></div><span class="tc-status tc-<?= $h($round['state']) ?>"><?= $stateLabels[$round['state']] ?></span></div>
      <?php if ($round['state']==='open' && $mail): ?>
        <section class="tc-section" id="invitations" aria-labelledby="invite-heading">
          <h3 id="invite-heading"><?= $t('Einladungen per E-Mail','Invitations by email') ?></h3>
          <p><?= $t('Jedes eingeladene Mitglied der Lerngruppe erhält einen persönlichen Link. Die Einladung ist 14 Tage gültig.','Each invited member of the learning group receives a personal link. The invitation is valid for 14 days.') ?></p>
          <dl class="tc-delivery">
          <?php foreach (['queued'=>$t('Bereit','Queued'),'sent'=>$t('Von Mailjet angenommen','Accepted by Mailjet'),'failed'=>$t('Abgelehnt','Rejected'),'uncertain'=>$t('Unklar','Unconfirmed'),'sending'=>$t('Im Versand','Sending'),'unavailable'=>$t('Nicht mehr berechtigt','No longer eligible')] as $mailKey=>$label): ?>
            <div <?= $mail[$mailKey] || in_array($mailKey,['sent','queued'],true)?'':'hidden' ?>><dt><?= $label ?></dt><dd data-tc-count="<?= $h($mailKey) ?>"><?= $mail[$mailKey] ?></dd></div>
          <?php endforeach; ?>
          </dl>
          <?php if (!$mailReady): ?><p class="tc-notice"><?= $t('Der Mailversand ist noch nicht eingerichtet. Die Administration verwaltet die Mailjet-Verbindung.','Email is unavailable. An administrator manages the Mailjet connection.') ?></p><?php endif; ?>
          <?php if ($mail['uncertain']>0): ?><p class="tc-side-note"><?= $t('Bei unklarem Versandstatus hilft die Versandhistorie in Mailjet. Bereits zugestellte Links bleiben gültig.','For unconfirmed messages, check the sending history in Mailjet. Links already delivered remain valid.') ?></p><?php endif; ?>
          <div class="tc-actions">
            <?php if ($mail['queued'] || $mail['sending']): ?>
              <form method="post" action="<?= $h($here.'&round='.$requested) ?>" data-tc-send data-sending="<?= $h($t('Einladungen werden versandt …','Sending invitations…')) ?>" data-done="<?= $h($t('Der Versand ist abgeschlossen.','Sending is complete.')) ?>" data-error="<?= $h($t('Der Versand wurde unterbrochen. Versuchen Sie es erneut.','Sending was interrupted. Try again.')) ?>"><?= $formFields('send',$requested) ?><button class="button primary" <?= $mailReady?'':'disabled' ?>><?= $t('Einladungen versenden','Send invitations') ?> <span aria-hidden="true">↗</span></button></form>
            <?php endif; ?>
            <?php if ($mail['failed']): ?><form method="post" action="<?= $h($here.'&round='.$requested) ?>"><?= $formFields('retry',$requested) ?><button class="button secondary"><?= $t('Abgelehnte Mails erneut vormerken','Queue rejected emails again') ?></button></form><?php endif; ?>
          </div>
          <p class="tc-side-note" data-tc-send-status role="status"></p>
        </section>
        <section class="tc-section">
          <h3><?= $t('Runde abschließen','Close the round') ?></h3>
          <p><?= $t('Das Schließen beendet die Teilnahme. Ab fünf Beiträgen können Sie das gemeinsame Ergebnis anschließend veröffentlichen.','Closing ends participation. If there are at least five submissions, you can then publish the team result.') ?></p>
          <details class="tc-confirm"><summary><?= $t('Runde schließen','Close round') ?></summary>
            <p><?= $t('Das Schließen ist endgültig. Offene Einladungslinks verlieren ihre Gültigkeit.','Closing is final. Outstanding invitation links expire.') ?></p>
            <form method="post" action="<?= $h($here.'&round='.$requested) ?>"><?= $formFields('close',$requested) ?><button class="button secondary"><?= $t('Runde endgültig schließen','Close round permanently') ?></button></form>
          </details>
        </section>
      <?php elseif ($round['state']==='closed'): ?>
        <section class="tc-section">
          <?php if ($round['result']!==null): ?>
            <h3><?= $t('Ergebnis veröffentlichen','Publish the result') ?></h3>
            <p><?= $t('Nach der Veröffentlichung können die eingeladenen Mitglieder die geschützte Teamauswertung in der Academy öffnen.','After publication, invited members can open the protected team summary in the Academy.') ?></p>
            <form method="post" action="<?= $h($here.'&round='.$requested) ?>"><?= $formFields('publish',$requested) ?><button class="button primary"><?= $t('Ergebnis veröffentlichen','Publish result') ?> <span aria-hidden="true">→</span></button></form>
          <?php else: ?>
            <h3><?= $t('Ab fünf Beiträgen','At least five submissions') ?></h3>
            <p><?= $t('Für diese Runde sind weniger als fünf Beiträge eingegangen. Deshalb gibt es keine Auswertung.','This round received fewer than five submissions, so a report is unavailable.') ?></p>
          <?php endif; ?>
        </section>
      <?php else: ?>
        <p><?= $t('Die Auswertung ist für die eingeladenen Mitglieder freigegeben.','The report is available to invited members.') ?> <a class="quiet-link" href="#team-report"><?= $t('Ergebnis ansehen','View result') ?> ↓</a></p>
      <?php endif; ?>
    </section>
    <?php endif; ?>
    <section class="tc-card" aria-labelledby="rounds-heading">
      <h2 id="rounds-heading"><?= $t('Runden','Rounds') ?></h2>
      <?php if (!$rounds): ?><p class="muted"><?= $t('Hier sehen Sie die Runden, die Sie für Ihre Lerngruppen anlegen.','Rounds you create for your learning groups appear here.') ?></p><?php endif; ?>
      <?php if ($rounds): ?><ul class="tc-round-list">
        <?php foreach ($rounds as $entry): ?>
          <li><div><strong><?= $h($entry['title']) ?></strong><span><?= $h($entry['team_name']) ?></span></div><span class="tc-status tc-<?= $h($entry['state']) ?>"><?= $stateLabels[$entry['state']] ?></span>
            <a class="tc-round-link quiet-link" href="<?= $h($here.'&round='.$entry['id']) ?>" <?= $requested===$entry['id']?'aria-current="page"':'' ?> aria-label="<?= $h($t('Runde öffnen. ','Open round. ').$entry['title'].' · '.$entry['team_name']) ?>"><?= $t('Öffnen','Open') ?> →</a></li>
        <?php endforeach; ?>
      </ul><?php endif; ?>
    </section>
  </div>
  <aside class="tc-stack">
    <section class="tc-card tc-create" aria-labelledby="create-heading">
      <h2 id="create-heading"><?= $t('Neue Runde','New round') ?></h2>
      <?php if (!$groups): ?>
        <p><?= $t('Zum Start benötigen Sie eine aktive Lerngruppe.','An active learning group is required to start a round.') ?></p>
      <?php else: ?>
        <p><?= $t('Eine Runde lädt die aktiven Teilnehmenden einer Lerngruppe ein.','Each round invites the active participants in one learning group.') ?></p>
        <form class="tc-create-form" method="post" action="<?= $h($here) ?>">
          <?= $formFields('create') ?>
          <label><span><?= $t('Lerngruppe','Learning group') ?></span><select name="group" required>
            <option value=""><?= $t('Gruppe wählen','Choose a group') ?></option>
            <?php foreach ($groups as $group): ?><option value="<?= $h($group['id']) ?>" <?= $group['recipients']<TEAM_CHECK_MIN_RESPONSES?'disabled':'' ?>><?= $h($group['name'].' · '.$group['recipients'].' '.$t('aktive Teilnehmende','active participants')) ?></option><?php endforeach; ?>
          </select></label>
          <label><span><?= $t('Rundentitel','Round title') ?></span><input name="title" placeholder="<?= $h($t('z. B. Standortbestimmung im März','e.g. March check-in')) ?>" required maxlength="100"></label>
          <label><span><?= $t('Sprache der Einladung','Invitation language') ?></span><select name="language"><option value="de">Deutsch</option><option value="en" <?= $en?'selected':'' ?>>English</option></select></label>
          <button class="button primary"><?= $t('Runde anlegen','Create round') ?> <span aria-hidden="true">→</span></button>
          <p class="tc-side-note"><?= $t('Einladungen versenden Sie im nächsten Schritt.','You can send invitations in the next step.') ?></p>
        </form>
      <?php endif; ?>
    </section>
    <section class="tc-card tc-privacy"><h2><?= $t('Geschützte Auswertung','Protected results') ?></h2><p><?= $t('Die Auswertung zeigt ab fünf Beiträgen, wie häufig das Team einzelne Aussagen bestätigt hat. Kleine Antwortgruppen bleiben verdeckt. Teilnahme und Einzelantworten sind für die Kursleitung nicht sichtbar.','The report shows how often the team confirmed individual statements after at least five submissions. Small response groups stay concealed. Instructors cannot see participant activity or individual answers.') ?></p></section>
  </aside>
</div>
