import {ui} from './address.js';
import {renderAcademyCrmDelivery} from './academy-crm-delivery.js';

const statuses = {
  new: 'Neu',
  working: 'In Bearbeitung',
  contacted: 'Kontaktiert',
  won: 'Gewonnen',
  closed: 'Abgeschlossen',
  withdrawn: 'Widerrufen',
};
const sources = {contact: 'Kontaktformular', readiness: 'Selbstcheck'};
const confirmations = {
  'contact-request-v1': 'Kontaktanfrage im Formular bestätigt',
  'readiness-result-v1': 'Kontakt und Freigabe des Gesamtwerts per E-Mail bestätigt',
  'readiness-contact-v1': 'Kontaktanfrage per E-Mail bestätigt',
};
const notifications = {
  sent: 'Von Mailjet zum Versand angenommen',
  disabled: 'Versand deaktiviert',
  failed: 'Versand fehlgeschlagen',
  uncertain: 'Versand nicht eindeutig bestätigt',
  pending: 'Ausstehend',
};
const dateFormat = new Intl.DateTimeFormat('de-DE', {dateStyle: 'medium', timeStyle: 'short'});
const pageSize = 25;
const date = value => value && !Number.isNaN(Date.parse(value)) ? dateFormat.format(new Date(value)) : '—';
const smallButton = 'es-btn es-btn--sm es-btn--secondary';

export async function mountAcademyLeads(root, {api, get, esc, confirm, toast}) {
  let alive = true;
  let sequence = 0;
  let page = 1;
  let search = '';
  let status = '';
  let selected = null;
  let busy = false;
  const mounted = () => alive && root.isConnected;
  const statusOptions = (current, options = Object.keys(statuses)) =>
    options.map(key => `<option value="${key}" ${key === current ? 'selected' : ''}>${statuses[key]}</option>`).join('');

  root.innerHTML = `
    <div class="content academy-leads">
      <header class="page-head">
        <div>
          <div class="meta">ADMINISTRATION // ECTRO ACADEMY</div>
          <h1>Academy-Leads<span class="accent">.</span></h1>
          <p>Kontaktanfragen aus der Academy und dem Selbstcheck bearbeiten.</p>
        </div>
        <button type="button" class="${smallButton}" data-refresh>Aktualisieren</button>
      </header>
      <section data-list aria-label="Anfragen">
        <div data-crm-delivery></div>
        <div class="academy-leads-config" data-config></div>
        <form class="panel academy-leads-filters" role="search" aria-label="Academy-Leads filtern">
          <label class="field"><span>Suche</span><input type="search" name="search" maxlength="120" placeholder="Name, E-Mail, Unternehmen oder Angebot"></label>
          <label class="field"><span>Status</span><select name="status"><option value="">Alle Status</option>${statusOptions('')}</select></label>
          <button type="submit" class="es-btn es-btn--secondary">Suchen</button>
        </form>
        <p data-result-status class="academy-leads-count" role="status"></p>
        <div data-results></div>
      </section>
      <section data-detail aria-label="Anfrage bearbeiten" hidden></section>
    </div>`;

  const list = root.querySelector('[data-list]');
  const config = root.querySelector('[data-config]');
  const crmDelivery = root.querySelector('[data-crm-delivery]');
  const filters = list.querySelector('form');
  const results = root.querySelector('[data-results]');
  const resultStatus = root.querySelector('[data-result-status]');
  const detail = root.querySelector('[data-detail]');
  const refresh = root.querySelector('[data-refresh]');

  function showList(focus) {
    const id = selected?.id;
    selected = null;
    detail.hidden = true;
    detail.replaceChildren();
    list.hidden = false;
    if (focus) {
      const previous = Array.from(results.querySelectorAll('[data-id]')).find(button => button.dataset.id === id);
      (previous || filters.elements.search).focus();
    }
  }

  function draw(data) {
    if (!crmDelivery.querySelector('[name=token]')?.value && !crmDelivery.querySelector('form:focus-within')) {
      renderAcademyCrmDelivery(crmDelivery, {api, esc, confirm}, data.crmDelivery);
    }
    config.innerHTML = `<div><span>E-Mail-Benachrichtigungen</span><strong>${data.mailEnabled ? 'Aktiviert' : 'Deaktiviert'}</strong></div>`;
    resultStatus.textContent = data.total === 1 ? '1 Anfrage' : `${data.total} Anfragen`;
    if (!data.items.length) {
      results.innerHTML = '<p class="notice">Für diese Auswahl liegen keine Anfragen vor.</p>';
      return;
    }
    const pages = Math.ceil(data.total / pageSize);
    results.innerHTML = `
      <ul class="academy-leads-list">
        ${data.items.map((row, index) => `
          <li>
            <button type="button" class="academy-leads-row" data-open="${index}" data-id="${esc(row.id)}">
              <span class="academy-leads-contact"><strong>${esc(row.name || row.email)}</strong><small>${esc([row.company, row.name ? row.email : ''].filter(Boolean).join(' · '))}</small></span>
              <span><strong>${esc(row.interest)}</strong><small>${esc(sources[row.source] || 'Unbekannte Quelle')}</small></span>
              <span class="academy-leads-row-status"><span class="academy-leads-badge ${row.status === 'new' ? 'academy-leads-badge--new' : ''}">${esc(statuses[row.status] || 'Unbekannt')}</span><small>${esc(date(row.created_at))}</small></span>
              <span class="academy-leads-arrow" aria-hidden="true">→</span>
            </button>
          </li>`).join('')}
      </ul>
      ${pages > 1 ? `<nav class="academy-leads-pager" aria-label="Ergebnisseiten">
        <button type="button" class="${smallButton}" data-page="-1" ${page === 1 ? 'disabled' : ''}>← Zurück</button>
        <span>Seite ${page} von ${pages}</span>
        <button type="button" class="${smallButton}" data-page="1" ${page >= pages ? 'disabled' : ''}>Weiter →</button>
      </nav>` : ''}`;
    results.querySelectorAll('[data-open]').forEach(button => {
      button.onclick = () => open(data.items[Number(button.dataset.open)]);
    });
    results.querySelectorAll('[data-page]').forEach(button => {
      button.onclick = () => { page += Number(button.dataset.page); load({focus: true}); };
    });
  }

  async function load({reopen, focus = false} = {}) {
    const request = ++sequence;
    resultStatus.textContent = 'Anfragen werden geladen …';
    results.setAttribute('aria-busy', 'true');
    results.replaceChildren();
    try {
      const data = await get('admin.leads', {search, status, page});
      if (!mounted() || request !== sequence) return;
      const lastPage = Math.max(1, Math.ceil(data.total / pageSize));
      if (page > lastPage) {
        page = lastPage;
        return load({reopen, focus});
      }
      draw(data);
      const row = reopen && data.items.find(item => item.id === reopen);
      if (row) open(row);
      else if (focus) (results.querySelector('[data-open]') || filters.elements.search).focus();
    } catch (error) {
      if (!mounted() || request !== sequence) return;
      resultStatus.textContent = '';
      results.innerHTML = `<p class="notice error" role="alert">${esc(error.message)} Bitte erneut aktualisieren.</p>`;
      config.replaceChildren();
    } finally {
      if (mounted() && request === sequence) results.removeAttribute('aria-busy');
    }
  }

  function open(row) {
    const details = [
      ['E-Mail', `<a href="mailto:${esc(encodeURIComponent(row.email).replace(/%40/g, '@'))}">${esc(row.email)}</a>`],
      ['Unternehmen', esc(row.company || '—')],
      ['Quelle', esc(sources[row.source] || 'Unbekannt')],
      ['Sprache', row.lang === 'en' ? 'Englisch' : 'Deutsch'],
      ['Eingegangen', esc(date(row.created_at))],
      ['Kontaktanfrage gestellt', esc(date(row.requested_at))],
      ['Bestätigung', esc(confirmations[row.consent] || row.consent || '—')],
      ['Interne E-Mail-Benachrichtigung', esc(notifications[row.notification] || 'Unbekannt')],
    ];
    selected = row;
    list.hidden = true;
    detail.hidden = false;
    detail.innerHTML = `
      <button type="button" class="${smallButton} academy-leads-back" data-back>← Zur Übersicht</button>
      <div class="academy-leads-detail">
        <section class="panel academy-leads-info">
          <h2 tabindex="-1">${esc(row.name || row.email)}</h2>
          <p class="academy-leads-interest">${esc(row.interest)}</p>
          <dl>${details.map(([label, value]) => `<div><dt>${label}</dt><dd>${value}</dd></div>`).join('')}</dl>
          ${row.message ? `<h3>Nachricht</h3><p class="academy-leads-message">${esc(row.message)}</p>` : ''}
        </section>
        <form class="panel academy-leads-editor">
          <h2>Bearbeitung</h2>
          <fieldset>
            <label class="field">
              <span>Status</span>
              <select name="status" aria-describedby="academy-leads-withdrawal">${statusOptions(row.status, row.status === 'withdrawn' ? ['withdrawn'] : undefined)}</select>
              <small id="academy-leads-withdrawal">${row.status === 'withdrawn'
                ? 'Diese Anfrage ist dauerhaft vom CRM-Lesezugriff ausgeschlossen.'
                : 'Nach einem Widerruf ist diese Anfrage dauerhaft vom CRM-Lesezugriff ausgeschlossen.'}</small>
            </label>
            <label class="field">
              <span>Interne Notizen</span>
              <textarea name="notes" maxlength="3000" rows="6"></textarea>
            </label>
            <div class="academy-leads-actions">
              <button type="submit" class="es-btn es-btn--primary">Speichern</button>
              <button type="button" class="${smallButton} academy-leads-delete" data-delete>Anfrage löschen</button>
            </div>
          </fieldset>
          <p class="error" role="alert" data-problem hidden></p>
        </form>
      </div>`;
    const form = detail.querySelector('form');
    const notes = form.elements.notes;
    notes.value = row.notes;
    detail.querySelector('h2').focus();
    detail.querySelector('[data-back]').onclick = async () => {
      if (!busy && await discard() && mounted()) showList(true);
    };
    form.onsubmit = event => {
      event.preventDefault();
      mutate(row, form, false);
    };
    form.querySelector('[data-delete]').onclick = () => mutate(row, form, true);
  }

  function discard() {
    if (!selected) return true;
    const fields = detail.querySelector('form').elements;
    if (fields.status.value === selected.status && fields.notes.value === selected.notes) return true;
    return confirm('Ungespeicherte Änderungen', ui('Möchten Sie Ihre Änderungen an dieser Anfrage verwerfen?'), 'Änderungen verwerfen');
  }

  async function mutate(row, form, remove) {
    if (busy || form.elements.status.disabled) return;
    const problem = form.querySelector('[data-problem]');
    const fieldset = form.querySelector('fieldset');
    const payload = {id: row.id, version: Number(row.version)};
    const nextStatus = form.elements.status.value;
    const nextNotes = form.elements.notes.value;
    let stale = false;
    busy = true;
    refresh.disabled = true;
    try {
      if (remove) {
        if (!await confirm('Anfrage löschen', `Die Anfrage von ${row.name || row.email} samt internen Notizen wird dauerhaft aus der Academy gelöscht.`, 'Dauerhaft löschen')) return;
        payload.delete = true;
      } else {
        if (row.status !== 'withdrawn' && nextStatus === 'withdrawn' &&
            !await confirm('Widerruf erfassen', 'Die Anfrage wird dauerhaft vom CRM-Lesezugriff ausgeschlossen. Der Status kann anschließend nicht geändert werden.', 'Widerruf erfassen')) return;
        Object.assign(payload, {status: nextStatus, notes: nextNotes});
      }
      if (!mounted()) return;
      problem.hidden = true;
      fieldset.disabled = true;
      await api('admin.leads.update', payload);
      if (!mounted()) return;
      toast(remove ? 'Anfrage gelöscht.' : 'Anfrage gespeichert.');
      showList(false);
      await load({reopen: remove ? null : row.id, focus: true});
    } catch (error) {
      if (!mounted()) return;
      stale = error.status === 409;
      problem.textContent = stale
        ? 'Die Anfrage wurde zwischenzeitlich geändert oder gelöscht. Laden Sie den aktuellen Stand über „Aktualisieren“.'
        : error.message;
      problem.hidden = false;
    } finally {
      busy = false;
      refresh.disabled = false;
      fieldset.disabled = false;
      if (stale) {
        form.elements.status.disabled = true;
        form.elements.notes.readOnly = true;
        form.querySelectorAll('button').forEach(button => { button.disabled = true; });
      }
    }
  }

  function applyFilters() {
    search = filters.elements.search.value.trim();
    status = filters.elements.status.value;
    page = 1;
    load();
  }
  filters.onsubmit = event => { event.preventDefault(); applyFilters(); };
  filters.elements.status.onchange = applyFilters;
  refresh.onclick = async () => {
    if (busy || !await discard() || !mounted()) return;
    const reopen = selected?.id;
    showList(false);
    await load({reopen});
  };

  await load();
  return () => { alive = false; };
}
