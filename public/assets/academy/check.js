const { lang: defaultLang, csrf, delivery, catalogues, example } = JSON.parse(document.querySelector('#check-data').textContent);
const main = document.querySelector('#main');
const responses = ['yes', 'partial', 'no', 'unknown'];
const answers = {};
const openExamples = new Set();

let lang = defaultLang;
let step = 0;
let view = 'intro';
let returnView = 'intro';
let email = '';
let consent = false;
let contact = false;
let busy = false;
let result;
let preview;
let errorCode = 0;
let confirmation = new URLSearchParams(location.hash.slice(1)).get('confirm') || '';

const language = {
  de: {
    privacy: 'Datenschutz', contactLink: 'Kontakt',
    title: 'Selbstcheck',
    subtitle: 'Wo steht Ihre Organisation bei Digitalisierung und KI?',
    intro: 'Schätzen Sie in zehn Themen ein, wie Ihre Teams digital arbeiten und wo KI bereits zum Einsatz kommt. Ihr Ergebnis zeigt Stärken und konkrete nächste Schritte.',
    duration: 'Ca. 5 Minuten', length: '10 Themen', account: 'Ohne Anmeldung',
    start: 'Selbstcheck starten', resume: 'Selbstcheck fortsetzen', sample: 'Beispielauswertung ansehen', sampleTag: 'Beispielauswertung', profile: 'Reifeprofil für Digitalisierung und KI',
    mailNote: 'Eine erste Einschätzung sehen Sie sofort. Den vollständigen Bericht erhalten Sie auf Wunsch per E-Mail.',
    anonymousNote: 'Ihre Vorschau erscheint sofort. Der Versand ist momentan nicht verfügbar.',
    sampleIntro: 'So könnte die Auswertung einer Organisation aussehen, die bereits digital arbeitet und erste KI-Anwendungen erprobt.',
    example: 'Praxisbeispiel', choose: 'Wählen Sie für jede Aussage die Antwort, die heute am ehesten zutrifft.',
    statuses: ['Etabliert', 'Teilweise / Pilot', 'Noch nicht', 'Weiß ich nicht'],
    legend: ['Etabliert', 'Teilweise / Pilot', 'Noch nicht', 'Offen'],
    previous: 'Zurück', next: 'Weiter', review: 'Vorschau ansehen', overview: 'Zur Übersicht',
    step: (n, total) => `Schritt ${n} von ${total}`, answered: n => `${n} von 30 beantwortet`,
    requireAnswer: 'Bitte beantworten Sie die markierte Aussage. „Weiß ich nicht“ ist eine gültige Antwort.',
    finishTitle: 'Ihr Ergebnis', more: 'Wollen Sie mehr erfahren?',
    mailLead: 'Ihr persönlicher Bericht zeigt, wie Sie in allen zehn Themen abschneiden und welche Schritte Ihrem Team jetzt weiterhelfen.',
    complete: '30 von 30 Aussagen eingeschätzt', openPoints: n => n === 1 ? '1 Aussage noch offen' : n + ' von 30 Aussagen noch offen',
    possible: 'Mögliche Spanne', unclear: 'Noch offen',
    strength: topic => 'Im Bereich „' + topic + '“ haben Sie bereits alle drei Praktiken im Alltag verankert.',
    allYes: 'Alle zehn Bereiche sind in Ihrer Organisation etabliert. Wie schätzt ein zweites Team dieselben Abläufe ein?',
    allOpen: 'Für eine erste Einordnung fehlen noch Angaben. Gehen Sie die Fragen gemeinsam an einem konkreten Fall durch.',
    foundation: 'Beginnen Sie mit einem wiederkehrenden Vorgang. Wie läuft er heute ab und wer übernimmt welchen Schritt?',
    pilots: n => (n === 1 ? 'Eine Praxis ist' : n + ' Praktiken sind') + ' teilweise umgesetzt. Was braucht Ihr Team, um daraus Routine zu machen?',
    established: n => (n === 1 ? 'Eine von 30 Praktiken ist' : n + ' von 30 Praktiken sind') + ' bereits etabliert. Wo könnte ein zweites Team davon profitieren?',
    email: 'Ihre E-Mail-Adresse', consent: 'Ich willige ein, dass die intelligence GmbH meine E-Mail-Adresse und Auswertung über Mailjet verarbeitet, um mir den Bericht zu senden.',
    contact: 'Ich möchte zusätzlich per E-Mail zu passenden Angeboten beraten werden. Das bestätige ich separat per Link (optional).',
    mailButton: 'Bericht per E-Mail erhalten', sending: 'Einen Moment …', edit: 'Antworten ändern',
    offline: 'Der Versand ist momentan nicht verfügbar. Einen Beispielbericht können Sie sich schon jetzt ansehen.',
    sent: 'Ihre Auswertung wurde versendet.',
    sentNote: 'Schauen Sie in Ihrem Posteingang nach. Falls die E-Mail dort nicht erscheint, prüfen Sie bitte auch Ihren Spam-Ordner.',
    sentContact: 'In der E-Mail finden Sie einen Link, mit dem Sie Ihre Anfrage für eine persönliche Kontaktaufnahme innerhalb von 24 Stunden bestätigen können.',
    range: 'Reifegrad', actions: 'Nächste Schritte', offer: 'Passendes Academy-Format',
    disclaimer: 'Die Selbsteinschätzung dient zur Orientierung.',
    confirm: 'Kontaktanfrage bestätigen', confirmNote: 'Mit Ihrer Bestätigung bitten Sie die ECTRO Academy, Sie persönlich per E-Mail zu passenden Angeboten zu kontaktieren.',
    confirmed: 'Ihre Kontaktanfrage ist bestätigt.', confirmedNote: 'Die ECTRO Academy meldet sich per E-Mail bei Ihnen.',
    limited: 'Zu viele Versuche. Bitte versuchen Sie es später erneut.',
    expired: 'Der Bestätigungslink ist ungültig, abgelaufen oder wurde bereits verwendet.',
    invalid: 'Bitte prüfen Sie Ihre Angaben und versuchen Sie es erneut.',
    sessionExpired: 'Ihre Sitzung ist abgelaufen. Laden Sie die Seite neu, um den Selbstcheck erneut zu öffnen.',
    unavailable: 'Das hat gerade nicht geklappt. Bitte versuchen Sie es erneut.',
  },
  en: {
    privacy: 'Privacy', contactLink: 'Contact',
    title: 'Self-assessment',
    subtitle: 'Where does your organisation stand on digital practices and AI?',
    intro: 'Explore ten topics covering how your teams work digitally and where they already use AI. Your results identify strengths and practical next steps.',
    duration: 'About 5 minutes', length: '10 topics', account: 'No sign-in',
    start: 'Start self-assessment', resume: 'Resume self-assessment', sample: 'View a sample report', sampleTag: 'Sample report', profile: 'Digital and AI readiness profile',
    mailNote: 'See your preview immediately. Request the full report by email if you wish.',
    anonymousNote: 'See your preview immediately. Email delivery is currently unavailable.',
    sampleIntro: 'This example shows an organisation that already works digitally and is piloting its first AI applications.',
    example: 'Practical example', choose: 'For each statement, choose the answer that best describes where you are today.',
    statuses: ['Established', 'Partial / pilot', 'Not yet', 'I don’t know'],
    legend: ['Established', 'Partial / pilot', 'Not yet', 'Unknown'],
    previous: 'Back', next: 'Continue', review: 'View preview', overview: 'Back to overview',
    step: (n, total) => `Step ${n} of ${total}`, answered: n => `${n} of 30 answered`,
    requireAnswer: 'Please answer the highlighted statement. “I don’t know” is a valid answer.',
    finishTitle: 'Your result', more: 'Want to see more?',
    mailLead: 'Your personal report shows how you did across all ten topics and suggests practical next steps for your team.',
    complete: '30 of 30 statements assessed', openPoints: n => n === 1 ? '1 statement still open' : n + ' of 30 statements still open',
    possible: 'Possible range', unclear: 'Still open',
    strength: topic => 'One of your strengths is “' + topic + '”. All three practices are already established.',
    allYes: 'All ten areas are established. How would a second team assess the same workflows?',
    allOpen: 'There is too little information for an assessment yet. Try answering together using a real example.',
    foundation: 'Start with one recurring task. How does it work today, and who handles each step?',
    pilots: n => (n === 1 ? 'One practice is' : n + ' practices are') + ' partly in place. What would help your team make them routine?',
    established: n => (n === 1 ? 'One of 30 practices is' : n + ' of 30 practices are') + ' established. Where could another team benefit?',
    email: 'Your email address', consent: 'I agree that intelligence GmbH may process my email address and assessment through Mailjet to send me my report.',
    contact: 'I’d also like advice about relevant programmes by email. I’ll confirm via a separate link (optional).',
    mailButton: 'Email me my report', sending: 'Please wait …', edit: 'Edit answers',
    offline: 'Email delivery is currently unavailable. You can still explore a sample report.',
    sent: 'We’ve sent your report.',
    sentNote: 'Check your inbox. If you don’t see the email, please check your spam folder too.',
    sentContact: 'The email contains a link to confirm your request for a personal follow-up within 24 hours.',
    range: 'Readiness', actions: 'Next steps', offer: 'Suggested Academy programme',
    disclaimer: 'Use this self-assessment as a guide.',
    confirm: 'Confirm your contact request', confirmNote: 'By confirming, you’re asking ECTRO Academy to email you personally about relevant programmes.',
    confirmed: 'Your contact request is confirmed.', confirmedNote: 'ECTRO Academy will get in touch by email.',
    limited: 'Too many attempts. Please try again later.',
    expired: 'This confirmation link is invalid, has expired, or has already been used.',
    invalid: 'Please check your details and try again.',
    sessionExpired: 'Your session has expired. Reload the page to reopen the self-assessment.',
    unavailable: 'Something went wrong. Please try again.',
  },
};

const esc = value => String(value).replace(/[&<>"']/g, char => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'})[char]);
const icons = {
  arrow: '<path d="M3 8h10m-4-4 4 4-4 4"/>',
  back: '<path d="M13 8H3m4-4L3 8l4 4"/>',
  time: '<circle cx="8" cy="8" r="5.6"/><path d="M8 5v3l2 1"/>',
  grid: '<rect x="3" y="3" width="4" height="4" rx=".7"/><rect x="9" y="3" width="4" height="4" rx=".7"/><rect x="3" y="9" width="4" height="4" rx=".7"/><rect x="9" y="9" width="4" height="4" rx=".7"/>',
  lock: '<rect x="3.5" y="7" width="9" height="7" rx="1"/><path d="M5.5 7V5a2.5 2.5 0 0 1 5 0v2m-2.5 3v1"/>',
  mail: '<rect x="2.5" y="4" width="11" height="8" rx="1.3"/><path d="m3 5 5 4 5-4"/>',
  check: '<path d="m3.5 8 3 3 6-6"/>',
};
const icon = name => `<svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">${icons[name]}</svg>`;
const eyebrow = label => `<p class="eyebrow"><span aria-hidden="true"></span>${label}</p>`;
const startLabel = t => !result && Object.keys(answers).length ? t.resume : t.start;
const button = (label, action, style = 'primary', arrow = '') => `<button class="button ${style}" type="button" data-action="${action}">${arrow === 'back' ? icon('back') : ''}${label}${arrow === 'arrow' ? icon('arrow') : ''}</button>`;

function privacyURL() {
  return '/privacy.php?lang='+lang;
}

function illustration(t) {
  return `<figure class="hero-graphic" aria-hidden="true">
    <div class="graphic-heading"><span class="graphic-mark"><i></i><i></i><i></i></span><span>${t.profile}</span></div>
    <svg class="profile-svg" viewBox="0 0 360 310" fill="none">
      <defs>
        <linearGradient id="shape" x1="52" y1="20" x2="263" y2="264" gradientUnits="userSpaceOnUse"><stop stop-color="#f8a5cf"/><stop offset="1" stop-color="#b2026c"/></linearGradient>
        <linearGradient id="circle" x1="180" y1="17" x2="180" y2="294" gradientUnits="userSpaceOnUse"><stop stop-color="#fffcfd"/><stop offset="1" stop-color="#f2dce9"/></linearGradient>
      </defs>
      <circle cx="180" cy="155" r="140" fill="url(#circle)" fill-opacity=".72"/>
      <circle cx="180" cy="155" r="139" stroke="#fff" stroke-width="1.5"/>
      <g stroke="#c681a9" stroke-opacity=".34" stroke-width="1">
        <path d="M180 31l73 24 45 62v76l-45 62-73 24-73-24-45-62v-76l45-62 73-24Z"/>
        <path d="M180 62l55 18 34 47v56l-34 47-55 18-55-18-34-47v-56l34-47 55-18Z"/>
        <path d="M180 93l36 12 23 31v38l-23 31-36 12-36-12-23-31v-38l23-31 36-12Z"/>
        <path d="M180 124l18 6 12 16v18l-12 16-18 6-18-6-12-16v-18l12-16 18-6Z"/>
        <path d="M180 31v248M107 55l146 200M62 117l236 76M62 193l236-76M107 255 253 55"/>
      </g>
      <path d="m180 91 61-20 33 53-34 50-16 42-44-31-59 51-6-60-30-52 57-21Z" stroke="#b2026c" stroke-width="1.3" stroke-opacity=".43" stroke-dasharray="4 4"/>
      <path class="profile-shape" d="m180 53 53 30 55 37-54 52-13 39-41 22-35-30-59-18 17-55 43-22Z" fill="url(#shape)" fill-opacity=".38" stroke="#b2026c" stroke-width="2.4" stroke-linejoin="round"/>
      <g fill="#b2026c" stroke="#fff" stroke-width="2">
        <circle cx="180" cy="53" r="5"/><circle cx="233" cy="83" r="4"/><circle cx="288" cy="120" r="4"/><circle cx="234" cy="172" r="4"/><circle cx="221" cy="211" r="4"/><circle cx="180" cy="233" r="4"/><circle cx="145" cy="203" r="4"/><circle cx="86" cy="185" r="4"/><circle cx="103" cy="130" r="4"/><circle cx="146" cy="108" r="4"/>
      </g>
    </svg>
    <div class="graphic-footer"><span>${t.sampleTag}</span></div>
  </figure>`;
}

function intro(t) {
  return `<section class="hero page-enter">
    <div class="hero-copy">
      ${eyebrow('ECTRO Academy')}
      <h1 tabindex="-1">${t.title}<span class="accent">.</span></h1>
      <p class="hero-subtitle">${t.subtitle}</p>
      <p class="hero-description">${t.intro}</p>
      <ul class="facts"><li>${icon('time')}${t.duration}</li><li>${icon('grid')}${t.length}</li><li>${icon('lock')}${t.account}</li></ul>
      <div class="hero-actions">${button(startLabel(t), 'start', 'primary', 'arrow')}${button(t.sample, 'sample', 'text-button')}</div>
      <p class="delivery-note">${icon(delivery.mail ? 'mail' : 'lock')}${delivery.mail ? t.mailNote : t.anonymousNote}</p>
    </div>
    ${illustration(t)}
  </section>`;
}

function question(t) {
  const { questions, criteria } = catalogues[lang];
  const q = questions[step];
  return `<section class="work-area page-enter">
    <div class="progress-label"><span>${t.step(step + 1, questions.length)}</span><span id="answered" aria-live="polite">${t.answered(Object.keys(answers).length)}</span></div>
    <progress id="progress" max="30" value="${Object.keys(answers).length}" aria-labelledby="answered"></progress>
    ${eyebrow(esc(q.label))}
    <h1 tabindex="-1">${esc(q.title)}</h1>
    <p class="muted">${t.choose}</p>
    <details class="example" data-example="${q.id}" ${openExamples.has(q.id) ? 'open' : ''}>
      <summary>${t.example}</summary><p>${esc(q.example)}</p>
    </details>
    <form id="question-form">
      <div class="statements">${q.criteria.map(id => `<fieldset class="statement">
        <legend>${esc(criteria[id])}</legend>
        <div class="answers">${responses.map((value, i) => `<label class="answer">
          <input type="radio" name="${id}" value="${value}" ${answers[id] === value ? 'checked' : ''}>
          <span>${t.statuses[i]}</span>
        </label>`).join('')}</div>
      </fieldset>`).join('')}</div>
      ${requestError(t)}
      <p class="form-error" id="question-error" role="alert" hidden></p>
      <div class="work-actions">${button(t.previous, 'previous', 'secondary', 'back')}<button class="button primary" type="submit">${step === questions.length - 1 ? t.review : t.next}${icon('arrow')}</button></div>
    </form>
  </section>`;
}

function dial(t, { score, upperScore, unknown }) {
  const format = n => n.toFixed(1).replace('.', lang === 'de' ? ',' : '.');
  const open = unknown === 30;
  const interval = upperScore > score;
  const value = open ? '–' : format(score) + (interval ? '–' + format(upperScore) : '');
  const point = (n, radius) => {
    const a = (140 + (n - 1) * 260 / 6) * Math.PI / 180;
    return [180 + radius * Math.cos(a), 169 + radius * Math.sin(a)].map(x => x.toFixed(2));
  };
  const arc = (a,b) => `M${point(a,120)} A120 120 0 ${b-a > 180*6/260 ? 1 : 0} 1 ${point(b,120)}`;
  const marker = (n, fill) => {
    const [x,y] = point(n,120);
    return `<circle cx="${x}" cy="${y}" r="9" stroke="#fff" stroke-width="3.5" fill="${fill}"/>`;
  };
  const label = open ? t.unclear : interval ? t.possible : t.range;
  return `<svg class="dial" viewBox="0 0 360 278" role="img" aria-label="${label} ${open ? '' : value + ' / 7'}">
    <defs>
      <linearGradient id="dial-ink" x1="0%" x2="95%" y1="0%" y2="30%" gradientUnits="userSpaceOnUse">
        <stop stop-color="#f991b5"/><stop offset=".48" stop-color="#c40573"/><stop offset="1" stop-color="#681048"/>
      </linearGradient>
    </defs>
    <g fill="none" stroke-width="14" stroke-linecap="round">
      <path d="${arc(1,7)}" stroke="#e9d8e3"/>
      ${!open && score > 1 ? `<path class="dial-fill" d="${arc(1,score)}" stroke="url(#dial-ink)" pathLength="1"/>` : ''}
      ${!open && interval ? `<path d="${arc(score,upperScore)}" stroke="#a8427d" stroke-linecap="butt" stroke-dasharray="2 5"/>` : ''}
    </g>
    ${Array.from({length:61},(_,i) => {
      const n = 1 + i/10, major = i%10 === 0;
      const [x,y] = point(n,151);
      return `<path d="M${point(n,102)} L${point(n,major ? 91 : 98)}" stroke="${major ? '#92637e' : '#cdb6c5'}" stroke-width="${major ? 1.6 : 1}"/>${major ? `<text x="${x}" y="${y}" dy=".35em">${n}</text>` : ''}`;
    }).join('')}
    ${!open && interval ? marker(upperScore,'#af6690') : ''}${open ? '' : marker(score,'#ae0067')}
    <text class="dial-value${interval && !open ? ' interval' : ''}" x="180" y="185">${value}</text>
    <text class="dial-label" x="180" y="214">${label}</text>
  </svg>`;
}

function insight(t) {
  const topics = catalogues[lang].questions;
  const count = status => Object.values(answers).filter(x => x === status).length;
  const complete = topics.filter(q => q.criteria.every(id => answers[id] === 'yes'));
  if (preview.unknown === 30) return t.allOpen;
  if (complete.length === topics.length) return t.allYes;
  if (complete.length) return t.strength(esc(complete[0].label));
  if (count('partial')) return t.pilots(count('partial'));
  if (count('yes')) return t.established(count('yes'));
  return t.foundation;
}

function finish(t) {
  return `<section class="preview page-enter">
    <div class="preview-art">
      ${eyebrow(t.title)}
      <h1 tabindex="-1">${t.finishTitle}</h1>
      ${dial(t, preview)}
      <p class="dial-caption">${preview.unknown ? t.openPoints(preview.unknown) : t.complete}</p>
      <p class="insight">${insight(t)}</p>
    </div>
    <div class="report-request">
      <h2>${t.more}</h2>
      <p class="muted">${t.mailLead}</p>
      ${delivery.mail ? `<form id="finish-form" class="finish-form">
        <label class="email-label" for="email">${t.email}</label>
        <div class="email-field">${icon('mail')}<input class="email" type="email" id="email" name="email" autocomplete="email" maxlength="254" value="${esc(email)}" required></div>
        <label class="checkbox"><input type="checkbox" name="consent" ${consent ? 'checked' : ''} required><span>${t.consent} <a class="quiet-link" href="${privacyURL()}" target="_blank" rel="noopener">${t.privacy} ↗</a></span></label>
        ${delivery.contact ? `<label class="checkbox"><input type="checkbox" name="contact" ${contact ? 'checked' : ''}><span>${t.contact}</span></label>` : ''}
        ${requestError(t)}
        <button class="button primary" type="submit">${t.mailButton}${icon('arrow')}</button>
      </form>` : `<p class="offline">${t.offline}</p>${button(t.sample, 'sample', 'secondary','arrow')}`}
      ${button(t.edit, 'previous', 'text-button', 'back')}
    </div>
  </section>`;
}

function requestError(t) {
  if (!errorCode) return '';
  const message = errorCode === 429 ? t.limited : errorCode === 403 ? t.sessionExpired
    : errorCode === 422 ? (view === 'confirm' ? t.expired : t.invalid) : t.unavailable;
  return `<p class="form-error" role="alert">${message}</p>`;
}

function report(t, data) {
  const scales = ['yes', 'partial', 'no', 'unknown'];
  return `<section class="report work-area page-enter">
    ${eyebrow(t.sampleTag)}
    <h1 tabindex="-1">${t.profile}</h1>
    <p class="muted">${t.sampleIntro}</p>
    <div class="report-grid">
      <div class="report-panel">
        ${dial(t, data.bounds)}
        <p class="muted">${esc(data.summary)}</p>
        <ul class="scale-legend">${scales.map((scale, i) => `<li><i class="scale-${scale}"></i>${t.legend[i]}</li>`).join('')}</ul>
        <ul class="profile-list">${data.topics.map(topic => `<li><span>${esc(topic.name)}</span><div class="scale" role="img" aria-label="${esc(scales.map((scale,i) => `${t.legend[i]} ${topic[scale]}`).join(', '))}">${scales.map(scale => `<i class="scale-${scale}"></i>`.repeat(topic[scale])).join('')}</div></li>`).join('')}</ul>
      </div>
      <div class="report-panel">
        <h2>${t.actions}</h2>
        <ol class="action-list">${data.actions.map(action => `<li>${esc(action)}</li>`).join('')}</ol>
        <div class="offer"><span class="eyebrow">${t.offer}</span><p>${esc(data.offer)}</p></div>
        <details class="example"><summary>${lang==='de'?'Wie wird der Wert berechnet?':'How is the score calculated?'}</summary><p>${esc(data.method)}</p></details>
        <p class="muted report-disclaimer">${t.disclaimer}</p>
      </div>
    </div>
    <div class="work-actions">${preview && !result ? button(t.previous, 'back-preview', 'secondary','back') : button(t.overview, 'overview', 'secondary','back') + button(startLabel(t), 'start', 'primary','arrow')}</div>
  </section>`;
}

function confirmationView(t) {
  return `<section class="work-area compact page-enter">
    ${eyebrow(t.contactLink)}<h1 tabindex="-1">${t.confirm}</h1><p class="muted">${t.confirmNote}</p>
    <a class="quiet-link" href="${privacyURL()}" target="_blank" rel="noopener">${t.privacy} ↗</a>
    <form id="confirm-form">
      ${requestError(t)}<div class="work-actions"><button class="button primary" type="submit">${t.confirm}${icon('arrow')}</button></div>
    </form>
  </section>`;
}

function done(t) {
  const confirmed = view === 'confirmed';
  return `<section class="work-area compact page-enter">
    <div class="done-icon">${icon('check')}</div>
    <h1 tabindex="-1">${confirmed ? t.confirmed : t.sent}</h1>
    <p class="muted">${confirmed ? t.confirmedNote : t.sentNote}</p>
    ${!confirmed && result.contact ? `<p class="muted">${t.sentContact}</p>` : ''}
    <div class="work-actions">${button(t.overview, 'overview', 'secondary', 'back')}</div>
  </section>`;
}

function render(focus = false) {
  const t = language[lang];
  document.documentElement.lang = lang;
  document.title = `${t.title} – ECTRO Academy`;
  document.querySelector('#brand').href = `/?lang=${lang}`;
  document.querySelectorAll('[data-language]').forEach(link => {
    if (link.dataset.language === lang) link.setAttribute('aria-current', 'true');
    else link.removeAttribute('aria-current');
  });
  document.querySelector('#footer-links').innerHTML = `<a href="/?lang=${lang}#contact">${t.contactLink}</a><a href="${privacyURL()}" target="_blank" rel="noopener">${t.privacy}</a>`;
  switch (view) {
    case 'question': main.innerHTML = question(t); break;
    case 'finish': main.innerHTML = finish(t); break;
    case 'sample': main.innerHTML = report(t, example[lang]); break;
    case 'confirm': main.innerHTML = confirmationView(t); break;
    case 'sent':
    case 'confirmed': main.innerHTML = done(t); break;
    default: main.innerHTML = intro(t);
  }
  if (focus) {
    window.scrollTo(0, 0);
    main.querySelector('h1').focus({ preventScroll: true });
  }
}

function show(next) {
  view = next;
  errorCode = 0;
  render(true);
}

function handleHash() {
  const token = new URLSearchParams(location.hash.slice(1)).get('confirm') || '';
  if (token) {
    if (view !== 'confirm') returnView = view;
    confirmation = token;
    show('confirm');
  } else if (view === 'confirm') {
    confirmation = '';
    show(returnView);
  }
}

function clearHash() {
  history.replaceState(null, '', location.pathname + location.search);
  confirmation = '';
}

function selectLanguage(next) {
  lang = next;
  history.replaceState(null, '', `?lang=${lang}${location.hash}`);
  render();
}

document.addEventListener('click', event => {
  const languageLink = event.target.closest('[data-language]');
  if (languageLink) {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (!busy && lang !== languageLink.dataset.language) selectLanguage(languageLink.dataset.language);
    return;
  }
  const action = event.target.closest('[data-action]')?.dataset.action;
  if (!action || busy) return;
  if (action === 'start') {
    if (result) {
      Object.keys(answers).forEach(id => delete answers[id]);
      openExamples.clear();
      email = '';
      consent = contact = false;
      result = preview = undefined;
      step = 0;
    }
    show('question');
  }
  if (action === 'back-preview') show('finish');
  if (action === 'sample') show('sample');
  if (action === 'overview') show('intro');
  if (action === 'previous') {
    if (view === 'finish') show('question');
    else if (step === 0) show('intro');
    else {
      step--;
      show('question');
    }
  }
});

main.addEventListener('toggle', event => {
  const id = event.target.dataset.example;
  if (!id) return;
  if (event.target.open) openExamples.add(id);
  else openExamples.delete(id);
}, true);

main.addEventListener('input', event => {
  const { name, value, checked } = event.target;
  if (event.target.type === 'radio') {
    answers[name] = value;
    event.target.closest('fieldset').classList.remove('invalid');
    if (!main.querySelector('.invalid')) document.querySelector('#question-error').hidden = true;
    const count = Object.keys(answers).length;
    document.querySelector('#answered').textContent = language[lang].answered(count);
    document.querySelector('#progress').value = count;
  }
  if (name === 'email') email = value;
  if (name === 'consent') consent = checked;
  if (name === 'contact') contact = checked;
});

async function submit(data, form) {
  busy = true;
  const submitButton = form.querySelector('button[type="submit"]');
  form.querySelectorAll('button, input').forEach(element => { element.disabled = true; });
  form.setAttribute('aria-busy', 'true');
  submitButton.textContent = language[lang].sending;
  try {
    const response = await fetch('/readiness/', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ ...data, lang }),
    });
    if (!response.ok) {
      errorCode = response.status;
      render();
      main.querySelector('button[type="submit"]').focus();
      return;
    }
    const payload = await response.json();
    if (data.preview && payload.preview) {
      Object.assign(delivery, payload.delivery);
      preview = payload.preview;
      show('finish');
      return;
    }
    if (!payload.sent && !payload.confirmed) throw new Error('Unconfirmed delivery');
    result = payload;
    if (result.confirmed) {
      clearHash();
      show('confirmed');
    } else {
      email = '';
      consent = contact = false;
      show('sent');
    }
  } catch {
    errorCode = 503;
    render();
    main.querySelector('button[type="submit"]')?.focus();
  } finally {
    busy = false;
  }
}

main.addEventListener('submit', event => {
  event.preventDefault();
  if (busy) return;
  if (event.target.id === 'question-form') {
    const { questions } = catalogues[lang];
    const missing = questions[step].criteria.filter(id => !answers[id]);
    if (missing.length) {
      missing.forEach(id => event.target.elements.namedItem(id)[0].closest('fieldset').classList.add('invalid'));
      const error = document.querySelector('#question-error');
      error.hidden = false;
      error.textContent = language[lang].requireAnswer;
      event.target.elements.namedItem(missing[0])[0].focus();
    } else if (step === questions.length - 1) submit({ preview: true, answers }, event.target);
    else {
      step++;
      show('question');
    }
  }
  if (event.target.id === 'finish-form') {
    const fields = new FormData(event.target);
    submit({ answers, email: fields.get('email'), delivery: fields.has('consent'), contact: fields.has('contact') }, event.target);
  }
  if (event.target.id === 'confirm-form') submit({ confirm: confirmation }, event.target);
});

window.addEventListener('hashchange', handleHash);
if (confirmation) handleHash();
else render();
