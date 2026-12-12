const time = value => value ? new Date(value).toLocaleString('de-DE', {
  dateStyle:'medium', timeStyle:'medium',
}) : 'Noch kein Abruf';

export function mountCrm(root, initial, {api, button, icon, confirm}) {
  let state = initial;
  let timer, hideTimer, sequence = 0;
  const find = selector => root.querySelector(selector);
  const action = name => find(`[data-action="${name}"]`);
  const message = (text, error = false) => {
    const status = find('[data-feedback]');
    status.textContent = text;
    status.classList.toggle('error', error);
  };
  function stop(){
    ++sequence;
    clearTimeout(timer);
    const test = action('test');
    if(test) test.disabled = false;
  }
  function forget(){
    clearTimeout(hideTimer);
    find('[data-once]')?.remove();
  }
  const dispose = () => { stop(); forget(); };
  function draw(secret){
    dispose();
    const existing = !['none','revoked'].includes(state.source);
    const info = {
      none:'Ein gemeinsames Secret verbindet die Academy mit dem CRM.',
      server:state.configured ? 'Das Secret stammt aus der Serverkonfiguration.' : 'Das Secret auf dem Server ist zu kurz.',
      admin:'Das Secret ist verschlüsselt gespeichert.',
      revoked:'Der CRM-Zugriff ist widerrufen. Für einen neuen Zugang ist ein neues Secret erforderlich.',
      unreadable:'Das gespeicherte Secret lässt sich nicht entschlüsseln. Bitte den Anwendungsschlüssel prüfen.',
    };
    const label = state.configured ? (state.lastRead ? 'Abruf bestätigt' : 'Wartet auf ersten Abruf') :
      (existing ? 'Secret prüfen' : state.source==='revoked' ? 'Widerrufen' : 'Noch nicht eingerichtet');
    root.innerHTML = `
      <section class="panel crm-card" aria-labelledby="crm-title">
        <div class="crm-heading">
          <h2 id="crm-title">Signierter Abruf während der Umstellung</h2>
          <span class="crm-state" data-verified="${!!state.lastRead}">${icon(state.lastRead?'check_circle':state.configured?'schedule':'link_off')}${label}</span>
        </div>
        <dl class="crm-facts">
          <div><dt>Zugriff</dt><dd>Leads lesen</dd></div>
          <div><dt>Letzter erfolgreicher Abruf</dt><dd data-last>${time(state.lastRead)}</dd></div>
          <div><dt>Secret</dt><dd>${state.source==='server'?'Serverkonfiguration':state.source==='unreadable'?'Nicht lesbar':state.configured?'Gespeichert':'Kein aktives Secret'}</dd></div>
        </dl>
        ${secret ? `<section data-once class="crm-once" aria-labelledby="new-key">
          <h3 id="new-key" tabindex="-1">Secret jetzt kopieren</h3>
          <p>Nur hier für fünf Minuten sichtbar. Beim Verlassen dieser Seite wird es ausgeblendet.</p>
          <code tabindex="0" data-secret></code>
          <div class="crm-actions">${button('Secret kopieren','copy','primary','content_copy')}${button('Ausblenden','hide')}</div>
          <p data-copy-note role="status"></p>
        </section>`:''}
        <p>${info[state.source]}${state.configured && !secret ? ' Ein bestehendes Secret lässt sich nicht erneut anzeigen.':''}</p>
        <div class="crm-actions">
          ${state.configured ? button('Verbindung testen','test','primary','sync'):''}
          ${existing ? button('Secret erneuern','rotate','secondary','key')+button('Zugriff widerrufen','revoke') : button('Secret erstellen','create','primary','key')}
        </div>
        <p data-feedback role="status" aria-live="polite"></p>
      </section>
      <section class="panel crm-guide">
        <h2>Bestehenden Abruf prüfen</h2>
        <ol>
          <li>Im Hauptmandanten <strong>Admin → System → Integrations → Lead sources → ECTRO Academy</strong> öffnen.</li>
          <li><strong>intelligence GmbH</strong> auswählen, das Secret einfügen und speichern.</li>
          <li>Im CRM <strong>Test connection</strong> wählen. Nach erfolgreichem Test die Quelle aktivieren.</li>
        </ol>
        <a href="#leads">Zu den Academy-Leads →</a>
      </section>`;
    if(secret){
      find('[data-secret]').textContent = secret;
      find('#new-key').focus();
      action('copy').onclick = copySecret;
      action('hide').onclick = () => { forget(); action('test').focus(); };
      hideTimer = setTimeout(forget, 300000);
    }
    for(const op of ['create','rotate','revoke']){
      if(action(op)) action(op).onclick = () => change(op);
    }
    if(state.configured) action('test').onclick = testConnection;
  }
  async function copySecret(){
    const code = find('[data-secret]');
    const note = find('[data-copy-note]');
    try {
      await navigator.clipboard.writeText(code.textContent);
      note.textContent = 'Kopiert. Jetzt im CRM einfügen.';
    } catch {
      code.focus();
      window.getSelection().selectAllChildren(code);
      note.textContent = 'Bitte das markierte Secret manuell kopieren.';
    }
  }
  async function change(operation){
    const legacy = state.source==='server' ? ' Das bisherige Server-Secret bleibt auch danach gesperrt.' : '';
    if(operation==='rotate' && !await confirm('Secret erneuern?', 'Das aktuelle Secret wird sofort ungültig. Das CRM kann erst mit dem neuen Secret wieder Leads abrufen.'+legacy,'Secret erneuern')) return;
    if(operation==='revoke' && !await confirm('CRM-Zugriff widerrufen?', 'Das CRM kann ab sofort keine Leads mehr abrufen. Bereits erfasste Anfragen bleiben erhalten.'+legacy,'Zugriff widerrufen')) return;
    if(!root.isConnected) return;
    stop();
    const controls = root.querySelectorAll('button');
    controls.forEach(b=>b.disabled=true);
    try {
      const result = await api('admin.crm.change',{operation,version:state.version});
      if(!root.isConnected) return;
      state = result.status;
      draw(result.secret);
      if(operation==='revoke') message('Der Zugriff wurde widerrufen.');
    } catch(error){
      if(root.isConnected) message(error.message,true);
    } finally { controls.forEach(b=>b.disabled=false); }
  }
  function refreshStatus(update){
    if(update.version!==state.version){
      state=update;
      if (state.source==='retired') { dispose(); root.replaceChildren(); return false; }
      draw();
      message('Der Zugang wurde zwischenzeitlich geändert. Bitte erneut prüfen.',true);
      return false;
    }
    find('[data-last]').textContent = time(update.lastRead);
    if(update.lastRead) {
      const badge = find('.crm-state');
      badge.dataset.verified = 'true';
      badge.innerHTML = icon('check_circle')+'Abruf bestätigt';
    }
    return true;
  }
  async function refreshOnReturn(){
    if(document.hidden || !root.isConnected || root.querySelector('button:disabled')) return;
    const run = sequence;
    try {
      const update = await api('admin.crm');
      if(run===sequence && root.isConnected) refreshStatus(update);
    } catch(error){
      if(run===sequence && root.isConnected) message(error.message,true);
    }
  }
  async function testConnection(){
    stop();
    const run = sequence;
    const deadline = Date.now()+120000;
    action('test').disabled = true;
    message('Verbindungsstatus wird abgerufen …');
    let baseline;
    async function check(){
      if(run!==sequence || !root.isConnected) return;
      try {
        const update = await api('admin.crm');
        if(run!==sequence || !root.isConnected) return;
        if(!refreshStatus(update)) return;
        if(baseline===undefined){
          baseline=update.readId;
          message('Jetzt im CRM „Test connection“ wählen oder die Lead inbox aktualisieren. Die Academy wartet zwei Minuten auf einen neuen Abruf.');
        } else if(update.readId && update.readId!==baseline){
          stop();
          message('Verbindung bestätigt. Das CRM hat die Academy soeben erfolgreich abgefragt.');
          return;
        }
        if(Date.now()>=deadline){
          stop();
          message('Kein neuer Abruf innerhalb von zwei Minuten. Bitte die Quelle und das Secret im CRM prüfen.');
          return;
        }
        timer = setTimeout(check,3000);
      } catch(error){
        if(run===sequence && root.isConnected){ stop(); message(error.message,true); }
      }
    }
    await check();
  }
  draw();
  document.addEventListener('visibilitychange',refreshOnReturn);
  window.addEventListener('pagehide',forget);
  return () => {
    dispose();
    document.removeEventListener('visibilitychange',refreshOnReturn);
    window.removeEventListener('pagehide',forget);
  };
}
