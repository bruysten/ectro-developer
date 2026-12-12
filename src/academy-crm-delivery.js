const time = new Intl.DateTimeFormat('de-DE', {dateStyle: 'medium', timeStyle: 'short'});
const date = value => value ? time.format(new Date(value)) : '—';
const smallButton = 'es-btn es-btn--sm es-btn--secondary';

export function renderAcademyCrmDelivery(root, {api, esc, confirm, onRetire}, initial) {
  const title = 'CRM-Lead-Quelle';

  function draw(state, message = '') {
    const wasOpen = root.querySelector('details')?.open;
    root.innerHTML = `
      <details class="panel academy-crm-delivery">
        <summary><strong>${title}</strong><span>${state.lastTest ? 'Verbindung bestätigt' : (state.configured ? 'Verbindung noch zu testen' : 'Einrichtung ausstehend')}</span></summary>
        <p>Lege im CRM unter <b>System → Integrations → Lead sources</b> eine API-Quelle für intelligence GmbH an. Übertrage ihre URL und den erzeugten Token hierher.</p>
        <form class="academy-crm-delivery__form" method="post">
          <label class="field"><span>URL der CRM-Quelle</span>
            <input name="endpoint" type="url" required maxlength="180" value="${esc(state.endpoint)}" ${state.endpointLocked ? 'readonly' : ''}>
          </label>
          <label class="field"><span>${state.configured ? 'Quelltoken ersetzen' : 'Quelltoken'}</span>
            <input name="token" type="password" maxlength="64" pattern="[0-9a-f]{64}" autocomplete="new-password" spellcheck="false" ${state.configured ? '' : 'required'}>
          </label>
          <div class="academy-crm-delivery__actions">
            <button type="submit" class="${smallButton}">Speichern</button>
            <button type="button" class="${smallButton}" data-crm-test ${state.configured ? '' : 'disabled'}>Verbindung testen</button>
          </div>
        </form>
        <dl class="academy-crm-delivery__status">
          <div><dt>Letzter Verbindungstest</dt><dd>${esc(date(state.lastTest))}</dd></div>
          <div><dt>Letzte Zustellung</dt><dd>${esc(date(state.lastDelivery))}</dd></div>
          <div><dt>Offene Zustellungen</dt><dd>${state.pending} · ${state.withdrawals} Widerrufe</dd></div>
        </dl>
        ${state.lastError ? `<p class="notice error">${esc(state.lastError)}</p>` : ''}
        ${state.configured && !state.legacyRetired ? `
          <div class="academy-crm-delivery__actions">
            <button type="button" class="${smallButton}" data-crm-retire>Alten Abruf abschalten</button>
            <span>Erst nach erfolgreicher Übernahme im CRM.</span>
          </div>` : ''}
        <p data-crm-message role="status">${esc(message)}</p>
      </details>`;
    const card = root.querySelector('details');
    const form = root.querySelector('form');
    const feedback = root.querySelector('[data-crm-message]');
    card.open = Boolean(wasOpen || message);

    async function send(action, data, success) {
      const buttons = Array.from(root.querySelectorAll('button:not(:disabled)'));
      buttons.forEach(button => { button.disabled = true; });
      feedback.textContent = 'Wird geprüft …';
      try {
        const updated = await api('admin.crm.delivery.' + action, data);
        if (!card.isConnected) return;
        draw(updated, success);
        if (action === 'retire') onRetire?.();
        root.querySelector('summary').focus();
      } catch (error) {
        feedback.textContent = error.message;
      } finally {
        buttons.forEach(button => { button.disabled = false; });
      }
    }

    form.addEventListener('submit', event => {
      event.preventDefault();
      send('save', {endpoint: form.elements.endpoint.value, token: form.elements.token.value}, 'CRM-Quelle gespeichert.');
    });
    root.querySelector('[data-crm-test]').addEventListener('click', () => {
      if (form.elements.token.value || form.elements.endpoint.value !== state.endpoint) {
        feedback.textContent = 'Speichere zuerst die geänderten Zugangsdaten.';
        return;
      }
      send('test', {}, 'Die CRM-Quelle für intelligence GmbH hat den Test bestätigt.');
    });
    root.querySelector('[data-crm-retire]')?.addEventListener('click', async () => {
      const accepted = await confirm('Alten CRM-Abruf abschalten?', 'Vergewissere dich, dass die Übernahme im CRM abgeschlossen ist.', 'Abschalten');
      if (accepted) send('retire', {}, 'Der alte Abruf ist abgeschaltet. Die Academy liefert über die CRM-API-Quelle.');
    });
  }

  draw(initial);
}
