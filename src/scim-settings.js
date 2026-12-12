export async function mountScimSettings(root, {api, esc, confirm}) {
  if (!root) return;

  function draw(state, token = '') {
    root.innerHTML = `
      <section class="panel scim-settings" aria-labelledby="scim-settings-title">
        <h2 id="scim-settings-title">Kontenfreigaben über SCIM</h2>
        <p>Verbinde die Academy mit der Kontenverwaltung im CRM. Eingeladene Personen erhalten einen Einmal-Link zur Passwortvergabe.</p>
        <div class="field"><span>SCIM-Adresse</span><code>${esc(location.origin + '/scim/v2')}</code></div>
        <p class="muted">${state.configured ? 'Quelltoken eingerichtet' : 'Quelltoken fehlt'} · ${state.pending} Einladungen warten</p>
        ${!state.mailReady ? '<p class="notice">Richte den Academy-Mailversand ein, damit Einladungen zugestellt werden.</p>' : ''}
        ${state.uncertain ? '<p class="notice">Bei ausstehenden Versandbestätigungen können Empfänger über „Passwort vergessen“ einen neuen Link anfordern.</p>' : ''}
        ${token ? `
          <label class="field"><span>Neuer SCIM-Token · einmalige Anzeige</span><input readonly value="${esc(token)}" autocomplete="off"></label>
          <button type="button" class="es-btn es-btn--sm es-btn--secondary" data-scim-copy>Token kopieren</button>` : ''}
        <button type="button" class="es-btn es-btn--sm es-btn--secondary" data-scim-rotate>${state.configured ? 'Neuen Token erzeugen' : 'Token erzeugen'}</button>
        <p data-scim-feedback role="status"></p>
      </section>`;
    const rotate = root.querySelector('[data-scim-rotate]');
    const feedback = root.querySelector('[data-scim-feedback]');
    root.querySelector('[data-scim-copy]')?.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(token);
        feedback.textContent = 'Token kopiert.';
      } catch {
        root.querySelector('input').select();
        feedback.textContent = 'Kopiere den markierten Token.';
      }
    });
    rotate.addEventListener('click', async () => {
      if (state.configured && !await confirm('SCIM-Token ersetzen?', 'Trage den neuen Token anschließend in der CRM-Integration ein.', 'Ersetzen')) return;
      rotate.disabled = true;
      try {
        const updated = await api('admin.scim.rotate', {version: state.version});
        if (root.isConnected) draw(updated, updated.token);
      } catch (error) {
        feedback.textContent = error.message;
      } finally {
        rotate.disabled = false;
      }
    });
  }

  try {
    const state = await api('admin.scim');
    if (root.isConnected) draw(state);
  } catch (error) {
    if (root.isConnected) root.textContent = error.message;
  }
}
