import {guardField,formProof} from './form-guard.js';

const { lang: defaultLang, csrf, delivery, catalogues, example, scope, group, scenarios } = JSON.parse(document.querySelector('#check-data').textContent);
const main = document.querySelector('#main');
const responses = ['yes', 'partial', 'no', 'unknown'];
const answers = {};
let role = scope==='team'?'member':scope==='organization'?'whole':'';
const savedRole=new URLSearchParams(location.search).get('role');
if (!group && ((scope==='team' && savedRole==='lead') || (scope==='organization' && savedRole==='area'))) role=savedRole;
let stamp, tips, shareResult=false, historyOpen=false, storageFailed=false;
const practice=[];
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
    length: '10 Themen', account: 'Ohne Anmeldung',
    start: 'Selbstcheck starten', resume: 'Selbstcheck fortsetzen', sample: 'Beispielauswertung ansehen', sampleTag: 'Beispielauswertung',
    mailNote: 'Eine erste Einschätzung sehen Sie sofort. Den vollständigen Bericht erhalten Sie auf Wunsch per E-Mail.',
    anonymousNote: 'Ihre Vorschau erscheint sofort. Der Versand ist momentan nicht verfügbar.',
    example: 'Praxisbeispiel', choose: 'Wählen Sie für jede Aussage die Antwort, die heute am ehesten zutrifft.',
    statuses: ['Etabliert', 'Teilweise / Pilot', 'Noch nicht', 'Weiß ich nicht'],
    legend: ['Etabliert', 'Teilweise / Pilot', 'Noch nicht', 'Offen'],
    previous: 'Zurück', next: 'Weiter', review: 'Vorschau ansehen', overview: 'Zur Übersicht',
    step: (n, total) => `Schritt ${n} von ${total}`,
    requireAnswer: 'Bitte beantworten Sie die markierte Aussage. „Weiß ich nicht“ ist eine gültige Antwort.',
    finishTitle: 'Ihr Ergebnis', more: 'Wollen Sie mehr erfahren?',
    possible: 'Mögliche Spanne', unclear: 'Noch offen',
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
    length: '10 topics', account: 'No sign-in',
    start: 'Start self-assessment', resume: 'Resume self-assessment', sample: 'View a sample report', sampleTag: 'Sample report',
    mailNote: 'See your preview immediately. Request the full report by email if you wish.',
    anonymousNote: 'See your preview immediately. Email delivery is currently unavailable.',
    example: 'Practical example', choose: 'For each statement, choose the answer that best describes where you are today.',
    statuses: ['Established', 'Partial / pilot', 'Not yet', 'I don’t know'],
    legend: ['Established', 'Partial / pilot', 'Not yet', 'Unknown'],
    previous: 'Back', next: 'Continue', review: 'View preview', overview: 'Back to overview',
    step: (n, total) => `Step ${n} of ${total}`,
    requireAnswer: 'Please answer the highlighted statement. “I don’t know” is a valid answer.',
    finishTitle: 'Your result', more: 'Want to see more?',
    possible: 'Possible range', unclear: 'Still open',
    email: 'Your email address', consent: 'I agree that intelligence GmbH may process my email address and assessment through Mailjet to send me my report.',
    contact: 'I’d also like advice about relevant programmes by email. I’ll confirm via a separate link (optional).',
    mailButton: 'Email me my report', sending: 'Please wait …', edit: 'Edit answers',
    offline: 'Email delivery is currently unavailable. You can still explore a sample report.',
    sent: 'We’ve sent your report.',
    sentNote: 'Check your inbox. If you don’t see the email, please check your spam folder too.',
    sentContact: 'The email contains a link to confirm your request for a personal follow-up within 24 hours.',
    range: 'Assessment score', actions: 'Next steps', offer: 'Suggested Academy programme',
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
  const shape=example[lang].topics.map(({yes,partial,no,unknown},i)=>{
    const angle=Math.PI*i/5;
    const radius=124*(yes+.5*partial)/(yes+partial+no+unknown);
    return [180+radius*Math.sin(angle),155-radius*Math.cos(angle)].map(Math.round);
  });
  return `<figure class="hero-graphic" aria-hidden="true">
    <div class="graphic-heading"><span class="graphic-mark"><i></i><i></i><i></i></span><span>${heading(scope)}</span></div>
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
      <polygon class="profile-shape" points="${shape.join(' ')}" fill="url(#shape)" fill-opacity=".38" stroke="#b2026c" stroke-width="2.4" stroke-linejoin="round"/>
      <g fill="#b2026c" stroke="#fff" stroke-width="2">
        ${shape.map(([x,y])=>`<circle cx="${x}" cy="${y}" r="4"/>`).join('')}
      </g>
    </svg>
    <div class="graphic-footer"><span>${t.sampleTag}</span></div>
  </figure>`;
}

const tr = (de,en) => lang === 'de' ? de : en;
const scopes = ['personal','team','organization'];
const heading = key => ({
  personal: tr('Für mich','For me'),
  team: tr('Für mein Team','For my team'),
  organization: tr('Für meine Organisation','For my organisation'),
})[key];
const minutes = key => key==='organization' ? 6 : 3;
const perspective = () => ({
  lead: tr('Teamleitung','Team lead'), member: tr('Teammitglied','Team member'),
  area: tr('Organisationsbereich','Division'), whole: tr('Gesamte Organisation','Whole organisation'),
})[role] || heading(scope);
const overviewLink = () => `<a class="quiet-link" href="?lang=${lang}">← ${language[lang].overview}</a>`;

// A single orbit grows into an ensemble and then a network.
function motif(index) {
  const ring=(x,y,r,turns)=>`<g transform="translate(${x} ${y})"><g class="spin">${
    Array.from({length:turns},(_,i)=>`<ellipse rx="${r}" ry="${r*.52}" transform="rotate(${180*i/turns}) translate(${r*.12} 0)" stroke="hsl(${319+20*i/turns} 86% ${36+29*i/turns}%)" stroke-width=".8" fill="none"/>`).join('')
  }</g></g>`;
  const points=Array.from({length:6},(_,i)=>[120+65*Math.cos(i*Math.PI/3),88+65*Math.sin(i*Math.PI/3)]);
  const mesh=points.map(([x,y],i)=>points.slice(i+1).map(([a,b])=>`<path d="M${x} ${y}L${a} ${b}" stroke="#be2872" opacity=".34"/>`).join('')).join('');
  return `<svg aria-hidden="true" class="motif" viewBox="0 0 240 176">${index===0 ? ring(120,88,64,32) :
    index===1 ? ring(120,58,43,21)+ring(82,114,43,21)+ring(158,114,43,21) :
    mesh+points.map(([x,y])=>ring(x,y,21,11)).join('')+ring(120,88,31,17)}</svg>`;
}

function hub(t) {
  const descriptions = [
    tr('Wie sicher nutze ich KI und was kann ich als Nächstes lernen?','How confidently do I use AI and what can I learn next?'),
    tr('Wie teilen wir Wissen und wie treffen wir Entscheidungen mit KI?','How do we share knowledge and make decisions with AI?'),
    tr('Wo helfen Daten und KI schon heute, Abläufe zu verbessern?','Where are data and AI already improving the way we work?'),
  ];
  return `<section class="hub page-enter">
    ${eyebrow('ECTRO Academy')}
    <h1 tabindex="-1">${t.title}<span class="accent">.</span></h1>
    <p>${tr('Wo stehen Sie heute? Wählen Sie Ihre Perspektive.','Where are you today? Choose a perspective.')}</p>
    <div class="scope-grid">${scopes.map((key,i)=>`<a href="?scope=${key}&amp;lang=${lang}" class="scope-card">
      ${motif(i)}<div><h2>${heading(key)}</h2><p>${descriptions[i]}</p></div>
      <span class="card-foot">${icon('time')} ${minutes(key)} min <b>${icon('arrow')}</b></span>
    </a>`).join('')}</div>
    <p class="hub-note">${tr('Ohne Anmeldung · Zwei Praxisübungen · Sofortige Vorschau','No sign-in · Two practical exercises · Instant preview')}</p>
  </section>`;
}

function intro(t) {
  if(!scope) return hub(t);
  const title = group ? esc(group.teamName) : heading(scope);
  const copy = {
    personal: tr('Denken Sie an Ihre letzte Aufgabe mit KI. Was gelingt schon gut? Wo möchten Sie sicherer werden?', 'Think of the last task you tried with AI. What went well? Where would you like more confidence?'),
    team: tr('Schätzen Sie die Zusammenarbeit in einem Team ein. Für weitere Teams können Sie den Check wiederholen.', 'Reflect on how one team works together. You can repeat the assessment for each of your teams.'),
    organization: tr('Betrachten Sie die ganze Organisation oder einen Bereich mit mehreren Teams. Denken Sie an die letzten vier Wochen.', 'Consider your whole organisation or a division with several teams. Think back over the last four weeks.'),
  }[scope];
  const options = scope==='team' ? [['member',tr('Ich arbeite im Team','I’m a team member')],['lead',tr('Ich leite das Team','I lead this team')]]
    : [['whole',tr('Gesamte Organisation','Whole organisation')],['area',tr('Ein Bereich','A division')]];
  return `<section class="hero page-enter">
    <div class="hero-copy">
      ${group?'':overviewLink()}
      ${eyebrow(group ? esc(group.roundTitle) : t.title)}
      <h1 tabindex="-1">${title}<span class="accent">.</span></h1>
      <p class="hero-description">${group?tr('Antworten Sie aus Ihrer Sicht. Erst am Ende entscheiden Sie, ob Ihre Einschätzung in das gemeinsame Teamprofil einfließt.','Answer from your perspective. At the end you decide whether to contribute to the shared team profile.'):copy}</p>
      <ul class="facts"><li>${icon('time')}${minutes(scope)} min</li><li>${icon('grid')}${t.length}</li><li>${icon('lock')}${group?'Team Lab':t.account}</li></ul>
      ${!group && scope!=='personal'?`<fieldset class="role-options"><legend>${scope==='team'?tr('Ihre Perspektive','Your perspective'):tr('Ihr Fokus','Your focus')}</legend>
        ${options.map(([id,text])=>`<label class="answer"><input type="radio" name="role" value="${id}" ${role===id?'checked':''}><span>${text}</span></label>`).join('')}</fieldset>`:''}
      <div class="hero-actions">${button(startLabel(t),'start','primary','arrow')}${group?'':button(t.sample,'sample','text-button')}</div>
      ${group?`<p class="delivery-note">${icon('lock')}${tr('Ab fünf Beiträgen kann die Kursleitung ein zusammengefasstes Ergebnis freigeben. Einzelantworten bleiben verborgen.','With at least five responses the instructor can publish a combined result. Individual answers stay private.')}</p>`:
        `<p class="delivery-note">${icon(delivery.mail ? 'mail':'lock')}${delivery.mail?t.mailNote:t.anonymousNote}</p>`}
      ${scope==='team' && !group?`<a class="lab-entry quiet-link" href="/teamcheck/?lang=${lang}">${tr('Alle einzeln befragen · Team-Lab mit Anmeldung','Invite everyone to respond · Sign in to the team lab')} ↗</a>`:''}
      ${group?'':historyPanel(false)}
    </div>
    ${group?motif(1):illustration(t)}
  </section>`;
}

function stepsFor(language) {
  if (!scope) return [];
  const questions=catalogues[language].questions;
  const result=[];
  const stride=scope==='organization'?1:2;
  for(let i=0;i<questions.length;i+=stride) {
    result.push({items:questions.slice(i,i+stride)});
    if(i+stride===4 || i+stride===8) result.push({exercise:i+stride===4?0:1});
  }
  return result;
}
const currentStep = () => stepsFor(lang)[step];
const totalAnswers = () => scope==='organization'?30:10;
const answerProgress = () => {
  const n=Object.keys(answers).length+practice.filter(Number.isInteger).length;
  return {n,total:totalAnswers()+2};
};
function question(t) {
  const steps=stepsFor(lang), {items,exercise}=steps[step], {n,total}=answerProgress();
  const scenario=items?null:scenarios[lang][exercise];
  const picked=practice[exercise];
  const titles = scope==='personal' ? tr(['Digitaler Alltag','KI verstehen','Gemeinsam gestalten','Neues lernen','Verantwortung übernehmen'],['Everyday tools','Understanding AI','Creating together','Learning and change','Taking responsibility'])
    : tr(['Gemeinsame Ziele','Wissen teilen','Mit KI arbeiten','Entscheidungen treffen','Aus Erfahrung lernen'],['Shared goals','Sharing knowledge','Working with AI','Making decisions','Learning from experience']);
  const title=scenario?scenario.title:items.length===1?items[0].title:titles[steps.slice(0,step).filter(s=>s.items).length];
  const labels=scope==='organization'?t.statuses:tr(['Trifft zu','Teilweise','Noch nicht','Weiß ich nicht'],['Yes','Partly','Not yet','I don’t know']);
  return `<section class="work-area page-enter">
    <div class="progress-label"><span>${t.step(step+1,steps.length)}</span><span id="answered" aria-live="polite">${Math.round(100*n/total)} %</span></div>
    <progress id="progress" max="${total}" value="${n}" aria-labelledby="answered"></progress>
    ${eyebrow(scenario?tr('Praxisübung','Practice')+' · '+(exercise+1)+' / 2':esc(group?group.teamName:perspective()))}
    <h1 tabindex="-1">${esc(title)}</h1>
    <p class="muted">${scenario?esc(scenario.prompt):t.choose}</p>
    <form id="question-form">
      ${scenario?`<div class="situations">${scenario.options.map((option,i)=>`<button type="button" class="decision" data-decision="${i}" aria-pressed="${i===picked}"><b>${'ABC'[i]}</b><span>${esc(option)}</span></button>`).join('')}</div>
      <div class="feedback" aria-live="polite">${Number.isInteger(picked)?esc(scenario.feedback[picked]):tr('Probieren Sie eine Option aus. Die Übung zählt nicht zum Ergebnis.','Try an option. Practice does not affect your score.')}</div>`:
      `<div class="statements">${items.map(q=>q.criteria.map(id=>`<fieldset class="statement">
        <legend>${esc(catalogues[lang].criteria[id])}</legend>
        <div class="answers">${responses.map((value,i)=>`<label class="answer"><input type="radio" name="${id}" value="${value}" ${answers[id]===value?'checked':''}><span>${labels[i]}</span></label>`).join('')}</div>
      </fieldset>`).join('')).join('')}</div>
      <details class="example" data-example="${items[0].id}" ${openExamples.has(items[0].id)?'open':''}><summary>${t.example}</summary>${items.map(q=>`<p>${esc(q.example)}</p>`).join('')}</details>`}
      ${requestError(t)}<p class="form-error" id="question-error" role="alert" hidden></p>
      <div class="work-actions">${button(t.previous,'previous','secondary','back')}<button class="button primary" type="submit">${step===steps.length-1?(group?tr('Antworten prüfen','Review answers'):t.review):t.next}${icon('arrow')}</button></div>
    </form>
  </section>`;
}

// Opt in per result. Only the score interval, date, and an optional local label persist.
const historyKey=()=>`ectro.check.v1.${scope}.${role}`;
const formatDate=ms=>new Date(ms).toLocaleDateString(lang==='de'?'de-DE':'en-GB');
function savedResults(){
  try {
    const rows=JSON.parse(localStorage.getItem(historyKey())||'[]');
    return rows.filter(r=>Number.isSafeInteger(r?.at) && typeof r.label==='string' && Number.isFinite(r.score) && Number.isFinite(r.upperScore) && r.score>=1 && r.upperScore<=7 && r.score<=r.upperScore);
  } catch {return [];}
}
function historyPanel(canSave){
  const rows=savedResults();
  const scoreText=r=>[...new Set([r.score,r.upperScore])].map(v=>v.toFixed(1).replace('.',lang==='de'?',':'.')).join('–');
  const current=canSave && rows.find(row=>row.at===stamp);
  return `<details class="history" ${historyOpen?'open':''}><summary>${tr('Meine Entwicklung','My progress')}${rows.length?' · '+rows.length:''}</summary>
    <p>${tr('Für den Vergleich in 30 Tagen können Sie Datum und Gesamtwert in diesem Browser speichern. Wer das Gerät mit Ihnen teilt, kann sie sehen.','Save the date and overall score in this browser to compare in 30 days. Others using this device may see them.')}</p>
    <p><b>${esc(perspective())}</b>${canSave?' · '+tr('Heute','Today')+' '+scoreText(preview):''}</p>
    ${canSave && !current?`<form id="remember"><label>${tr('Kurzname (optional)','Short label (optional)')}<input class="email" name="label" maxlength="36" placeholder="${tr('z. B. Projekt A','e.g. Project A')}"></label><button class="button secondary" type="submit">${tr('Hier speichern','Save here')}</button></form>`:''}
    <div role="status">${storageFailed?tr('Speichern ist hier nicht möglich.','Storage is unavailable here.'):current?tr('In diesem Browser gespeichert.','Saved in this browser.'):''}</div>
    ${rows.map(r=>`<div class="history-row"><span>${esc(r.label)} ${formatDate(r.at)}</span><meter min="1" max="7" value="${r.score}" aria-label="${tr('Gesicherter Mindestwert','Lower bound')}"></meter><strong>${scoreText(r)}</strong><button type="button" class="button text-button" data-forget="${r.at}">${tr('Löschen','Delete')}</button></div>`).join('')}
  </details>`;
}
function storeResults(rows) {
  try {
    if(rows.length) localStorage.setItem(historyKey(),JSON.stringify(rows));
    else localStorage.removeItem(historyKey());
    storageFailed=false;
  } catch {storageFailed=true;}
  historyOpen=true;
  const container=main.querySelector('.history');
  container.outerHTML=historyPanel(view==='finish'||view==='sent');
  main.querySelector('.history summary').focus({preventScroll:true});
}

function groupReview(t) {
  const values=tr(['Trifft zu','Teilweise','Noch nicht','Weiß ich nicht'],['Yes','Partly','Not yet','I don’t know']);
  return `<section class="work-area compact page-enter">${eyebrow(esc(group.teamName))}
    <h1 tabindex="-1">${tr('Ihre Sicht aufs Team','Your view of the team')}</h1>
    <p class="muted">${tr('Das Teamprofil zeigt pro Thema, wie oft „Trifft zu“ gewählt wurde. Die Praxisübungen bleiben privat.','Each topic shows how many people selected “Yes”. Practice decisions stay private.')}</p>
    <ul class="profile-list">${catalogues[lang].questions.map(q=>`<li>${esc(q.label)}<strong>${values[responses.indexOf(answers[q.criteria[0]])]}</strong></li>`).join('')}</ul>
    <form id="share-form">
      <label class="checkbox"><input type="checkbox" required><span>${tr('Ich möchte meine Einschätzung einmalig zum Teamprofil beitragen. Die Kursleitung sieht nur das gemeinsame Ergebnis ab fünf Beiträgen.','I want to contribute once to the team profile. The instructor can only see the combined result after at least five responses.')} <a href="${privacyURL()}" target="_blank" rel="noopener">${t.privacy} ↗</a></span></label>
      ${requestError(t)}<div class="work-actions">${button(t.edit,'previous','secondary','back')}<button class="button primary" type="submit">${tr('Zum Teamprofil beitragen','Contribute to team profile')} ${icon('arrow')}</button></div>
    </form></section>`;
}
function groupDone(){
  return `<section class="work-area compact page-enter"><div class="done-icon">${icon('check')}</div><h1 tabindex="-1">${tr('Vielen Dank.','Thank you.')}</h1>
    <p>${tr('Ihre Einschätzung ist eingeflossen. Sobald die Kursleitung das Teamprofil freigibt, finden Sie es im Team-Lab.','Your contribution is in. You can view the team profile in the lab once your instructor publishes it.')}</p>
    <a class="quiet-link" href="/teamcheck/?lang=${lang}">${tr('Zum Team-Lab','Open team lab')} ↗</a></section>`;
}


function dial(t, { score, upperScore, unknown }) {
  const format = n => n.toFixed(1).replace('.', lang === 'de' ? ',' : '.');
  const open = unknown === totalAnswers();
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

function finish(t) {
  return `<section class="preview page-enter">
    <div class="preview-art">
      ${eyebrow(esc(perspective()))}
      <h1 tabindex="-1">${t.finishTitle}</h1>
      ${dial(t, preview)}
      <p class="dial-caption">${preview.unknown ? preview.unknown+tr(' offen',' unknown') : t.disclaimer}</p>
      <p class="insight">${esc(tips[lang].insight)}</p>
      <p class="week"><strong>${tr('Diese Woche','This week')}</strong>${esc(tips[lang].week)}</p>
    </div>
    <div class="report-request">
      <h2>${t.more}</h2>
      <p class="muted">${tr('Ihr Bericht zeigt alle zehn Themen im Profil und gibt Ihnen einen Plan für die nächsten 30 Tage.','Your report maps all ten topics and includes a plan for the next 30 days.')}</p>
      ${delivery.mail ? `<form id="finish-form" class="finish-form">
        <label class="email-label" for="email">${t.email}</label>
        <div class="email-field">${icon('mail')}<input class="email" type="email" id="email" name="email" autocomplete="email" maxlength="254" value="${esc(email)}" required></div>
        <label class="checkbox"><input type="checkbox" name="consent" ${consent ? 'checked' : ''} required><span>${t.consent} <a class="quiet-link" href="${privacyURL()}" target="_blank" rel="noopener">${t.privacy} ↗</a></span></label>
        ${delivery.contact ? `<label class="checkbox"><input type="checkbox" name="contact" ${contact ? 'checked' : ''}><span>${t.contact}</span></label>
        <label id="share-result" class="checkbox" ${contact?'':'hidden'}><input type="checkbox" name="shareResult" ${shareResult?'checked':''}><span>${tr('Die intelligence GmbH darf zusätzlich meinen Gesamtwert für die Beratung im CRM speichern (optional).','I also agree to intelligence GmbH saving my overall score in its CRM for this consultation (optional).')}</span></label>` : ''}
        ${requestError(t)}
        <button class="button primary" type="submit">${t.mailButton}${icon('arrow')}</button>
      </form>` : `<p class="offline">${t.offline}</p>${button(t.sample, 'sample', 'secondary','arrow')}`}
      ${button(t.edit, 'previous', 'text-button', 'back')}
      ${historyPanel(true)}
      ${overviewLink()}
    </div>
  </section>`;
}

function requestError(t) {
  if (!errorCode) return '';
  if (group && [401,403,409].includes(errorCode)) return `<p class="form-error" role="alert">${tr('Diese Runde oder Sitzung ist nicht mehr verfügbar.','This round or session is no longer available.')} <a href="/teamcheck/?lang=${lang}">Team Lab ↗</a></p>`;
  const message = errorCode === 409 ? tr('Bitte versuchen Sie es erneut.','Please try again.') :
    errorCode === 429 ? t.limited : errorCode === 403 ? t.sessionExpired
    : errorCode === 422 ? (view === 'confirm' ? t.expired : t.invalid) : t.unavailable;
  return `<p class="form-error" role="alert">${message}</p>`;
}

function report(t, data) {
  const legend=scope==='organization'?t.legend:tr(['Trifft zu','Teilweise','Noch nicht','Offen'],['Yes','Partly','Not yet','Unknown']);
  const scales = ['yes', 'partial', 'no', 'unknown'];
  return `<section class="report work-area page-enter">
    ${eyebrow(t.sampleTag)}
    <h1 tabindex="-1">${heading(scope)}</h1>
    <p class="muted">${esc(data.insight)}</p>
    <div class="report-grid">
      <div class="report-panel">
        ${dial(t, data.bounds)}
        <p class="muted">${esc(data.summary)}</p>
        <ul class="scale-legend">${scales.map((scale, i) => `<li><i class="scale-${scale}"></i>${legend[i]}</li>`).join('')}</ul>
        <ul class="profile-list">${data.topics.map(topic => `<li><span>${esc(topic.name)}</span><div class="scale" role="img" aria-label="${esc(scales.map((scale,i) => `${legend[i]} ${topic[scale]}`).join(', '))}">${scales.map(scale => `<i class="scale-${scale}"></i>`.repeat(topic[scale])).join('')}</div></li>`).join('')}</ul>
      </div>
      <div class="report-panel">
        <h2>${tr('Diese Woche','This week')}</h2><p>${esc(data.week)}</p><h2>${tr('In 30 Tagen','In 30 days')}</h2><p>${esc(data.month)}</p><details class="example"><summary>${t.actions}</summary>
        <ol class="action-list">${data.actions.map(action => `<li>${esc(action)}</li>`).join('')}</ol></details>
        <div class="offer"><span class="eyebrow">${t.offer}</span><p>${esc(data.offer)}</p></div>
        <details class="example"><summary>${lang==='de'?'Wie wird der Wert berechnet?':'How is the score calculated?'}</summary><p>${esc(data.method)}</p></details>
        <p class="muted report-disclaimer">${t.disclaimer}</p>
      </div>
    </div>
    <div class="work-actions">${preview && !result ? button(t.previous, 'back-preview', 'secondary','back') : button(t.overview, 'overview', 'secondary','back') + button(startLabel(t), 'start', 'primary','arrow')}</div>
  </section>`;
}

const confirmsScore=()=>new URLSearchParams(location.hash.slice(1)).get('result')==='1';
function confirmationView(t) {
  return `<section class="work-area compact page-enter">
    ${eyebrow(t.contactLink)}<h1 tabindex="-1">${t.confirm}</h1><p class="muted">${t.confirmNote}</p>
    ${confirmsScore()?`<p>${tr('Sie bestätigen auch, dass die intelligence GmbH Ihren Gesamtwert für diese Beratung im CRM speichern darf.','You also agree to intelligence GmbH saving your overall score in its CRM for this consultation.')}</p>`:''}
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
    ${!confirmed && preview ? historyPanel(true):''}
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
    case 'group-review': main.innerHTML=groupReview(t); break;
    case 'group-done': main.innerHTML=groupDone(); break;
    case 'question': main.innerHTML = question(t); break;
    case 'finish': main.innerHTML = finish(t); break;
    case 'sample': main.innerHTML = report(t, example[lang]); break;
    case 'confirm': main.innerHTML = confirmationView(t); break;
    case 'sent':
    case 'confirmed': main.innerHTML = done(t); break;
    default: main.innerHTML = intro(t);
  }
  if (!group) main.querySelectorAll('#question-form, #finish-form, #confirm-form').forEach(guardField);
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
  const url=new URL(location.href);
  url.searchParams.set('lang',lang);
  history.replaceState(null,'',url);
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
  if (busy) return;
  const forget=event.target.closest('[data-forget]');
  if (forget) return storeResults(savedResults().filter(r=>r.at!==Number(forget.dataset.forget)));
  const decision=event.target.closest('[data-decision]');
  if (decision) {
    const {exercise}=currentStep();
    const picked=Number(decision.dataset.decision);
    practice[exercise]=picked;
    document.querySelectorAll('[data-decision]').forEach(b=>b.setAttribute('aria-pressed',String(b===decision)));
    main.querySelector('.feedback').textContent=scenarios[lang][exercise].feedback[picked];
    main.querySelector('#question-error').hidden=true;
    updateProgress();
    return;
  }
  const action = event.target.closest('[data-action]')?.dataset.action;
  if (!action || busy) return;
  if (action === 'start') {
    if (result) {
      Object.keys(answers).forEach(id => delete answers[id]);
      openExamples.clear();
      practice.length=0;
      stamp=undefined;
      email = '';
      consent = contact = shareResult = false;
      result = preview = undefined;
      step = 0;
    }
    show('question');
  }
  if (action === 'back-preview') show('finish');
  if (action === 'sample') show('sample');
  if (action === 'overview') { if (view==='sent') location.assign('?lang='+lang); else show('intro'); }
  if (action === 'previous') {
    if (view === 'finish' || view==='group-review') { step=0; show('question'); }
    else if (step === 0) { preview=undefined; show('intro'); }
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

function updateProgress(){
  const {n,total}=answerProgress();
  document.querySelector('#answered').textContent=Math.round(100*n/total)+' %';
  document.querySelector('#progress').value=n;
}

main.addEventListener('input', event => {
  const { name, value, checked } = event.target;
  if (name==='role') {
    if (role!==value) {
      Object.keys(answers).forEach(id=>delete answers[id]);
      practice.length=0;
      step=0;
      preview=undefined;
      email='';
      contact=shareResult=consent=false;
      main.querySelector('[data-action=start]').innerHTML=language[lang].start+icon('arrow');
    }
    role=value;
    const url=new URL(location.href);
    url.searchParams.set('role',role);
    history.replaceState(null,'',url);
    historyOpen=false;
    main.querySelector('.history').outerHTML=historyPanel(false);
    return;
  }
  if (event.target.type === 'radio') {
    answers[name] = value;
    event.target.closest('fieldset').classList.remove('invalid');
    if (!main.querySelector('.invalid')) document.querySelector('#question-error').hidden = true;
    updateProgress();
  }
  if (name === 'email') email = value;
  if (name === 'consent') consent = checked;
  if (name==='shareResult') shareResult=checked;
  if (name==='contact') {
    contact=checked;
    document.querySelector('#share-result').hidden=!contact;
    if (!contact) document.querySelector('[name=shareResult]').checked=shareResult=false;
  }
});

async function submit(data, form) {
  busy = true;
  const submitButton = form.querySelector('button[type="submit"]');
  form.querySelectorAll('button, input').forEach(element => { element.disabled = true; });
  form.setAttribute('aria-busy', 'true');
  submitButton.textContent = language[lang].sending;
  try {
    if (!group) {
      const purpose = data.confirm ? 'readiness.confirm' : data.preview ? 'readiness.preview' : 'readiness.report';
      data = {...data, website_url:form.elements.website_url.value, proof:await formProof(purpose,csrf)};
    }
    const response = await fetch(group ? location.pathname+location.search : '/readiness/', {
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
    if (payload.submitted && group) {
      Object.keys(answers).forEach(id=>delete answers[id]);
      practice.length=0;
      show('group-done');
      return;
    }
    if (data.preview && payload.preview) {
      tips=payload.tips;
      stamp=Date.now();
      historyOpen=false;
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
      consent = contact = shareResult = false;
      show('sent');
    }
  } catch (error) {
    errorCode = error.status || 503;
    render();
    main.querySelector('button[type="submit"]')?.focus();
  } finally {
    busy = false;
  }
}

main.addEventListener('submit', event => {
  event.preventDefault();
  if (busy) return;
  if (event.target.id==='remember') {
    storeResults([{at:stamp,label:new FormData(event.target).get('label').trim().slice(0,36),score:preview.score,upperScore:preview.upperScore},...savedResults()]);
    return;
  }
  if (event.target.id==='share-form') return submit({answers,round:group.roundId,share:true},event.target);
  if (event.target.id === 'question-form') {
    const {items,exercise}=currentStep();
    if (!items && !Number.isInteger(practice[exercise])) {
      const error=main.querySelector('#question-error');
      error.hidden=false;
      error.textContent=tr('Bitte wählen Sie eine Option.','Select an option to continue.');
      main.querySelector('[data-decision]').focus();
      return;
    }
    const missing = (items||[]).flatMap(q=>q.criteria).filter(id=>!answers[id]);
    if (missing.length) {
      missing.forEach(id => event.target.elements.namedItem(id)[0].closest('fieldset').classList.add('invalid'));
      const error = document.querySelector('#question-error');
      error.hidden = false;
      error.textContent = language[lang].requireAnswer;
      event.target.elements.namedItem(missing[0])[0].focus();
    } else if (step === stepsFor(lang).length - 1) {
      if (group) show('group-review');
      else submit({ preview:true, answers, scope, role },event.target);
    }
    else {
      step++;
      show('question');
    }
  }
  if (event.target.id === 'finish-form') {
    const fields = new FormData(event.target);
    submit({ answers, scope, role, shareResult:contact && shareResult, email: fields.get('email'), delivery: fields.has('consent'), contact: fields.has('contact') }, event.target);
  }
  if (event.target.id === 'confirm-form') submit({ confirm: confirmation, acceptResult:confirmsScore() }, event.target);
});

if(!group) window.addEventListener('hashchange', handleHash);
if (confirmation && !group) handleHash();
else render();
