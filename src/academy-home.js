import {guardField} from '../public/assets/academy/form-guard.js';
import {ui} from './address.js';
import {academyContent} from './academy-content.js';
import {mountDispatchLab} from './academy-dispatch.js';
import {orbit} from './academy-orbit.js';

export function academyHome(root,{api}){
  const en=new URLSearchParams(location.search).get('lang')==='en', lang=en?'en':'de';
  const t=(de,english)=>en?english:de;
  const {paths,labs,cycle}=academyContent(t);
  const selfCheck=t('Selbstcheck','Self-assessment');
  const check='/readiness/?lang='+lang, privacy='/privacy.php?lang='+lang;
  const offers=paths.flatMap(p=>p[2]);
  const names=['Prof. Tim Bruysten','Sabrina Nicke','Dr. Matthias Georgi'];
  const contact=t('Kontakt','Contact'), request=t('Gespräch vereinbaren','Request a conversation');
  const brand='<img src="/assets/brand/logo-icon.svg" alt=""><b>ECTRO</b> Academy';
  const link=(text,i='')=>`<button type="button" class="ac-link" data-request="${i}">${text} <span>↗</span></button>`;
  const num=i=>String(i+1).padStart(2,'0');
  const login=root.querySelector('.login-form');
  const $=q=>root.querySelector(q);
  document.documentElement.lang=lang;
  root.innerHTML=`<div class="ac">
    <header class="ac-top"><div class="ac-wrap">
      <a class="ac-brand" href="/?lang=${lang}">${brand}</a>
      <nav id="ac-nav"><a href="#offers">${t('Angebote','Programmes')}</a><a href="#labs">Labs</a><a href="#people">${t('Über uns','About us')}</a><a href="#contact">${contact}</a></nav>
      <a class="ac-lang" href="?lang=${en?'de':'en'}" lang="${en?'de':'en'}" aria-label="${en?'Deutsch':'English'}">${en?'DE':'EN'}</a>
      <div class="ac-access"><button type="button" class="ac-mobile-login" aria-expanded="false">Login</button></div>
      <button class="ac-menu" aria-label="${t('Menü','Menu')}" aria-controls="ac-nav" aria-expanded="false"><i></i><i></i></button>
    </div></header>
    <main>
      <div class="ac-opener">
        <div class="ac-wrap">
          <div class="ac-hero"><div>
            <div class="ac-kicker">Human learning. Organisational intelligence.</div>
            <h1>${t('Die Zukunft verstehen.<br>Indem wir sie <em>selbst bauen.</em>','Understand<br>the future.<br>By building it<br><em>ourselves.</em>')}</h1>
            <p>${t('KI-Trainings, Executive Bootcamps und Teamworkshops zum praktischen Einsatz von KI. In unseren Laboren arbeiten Sie an den Aufgaben Ihrer eigenen Organisation.','AI training, executive bootcamps and hands-on AI workshops for teams. In our labs you work on challenges from your own organisation.')}</p>
            <div class="ac-actions"><a class="ac-btn" href="#offers">${t('Angebote entdecken','Explore programmes')} <span>↓</span></a><a class="ac-link" href="${check}">${t('Selbstcheck starten','Start self-assessment')} <span>↗</span></a></div>
          </div><canvas aria-hidden="true"></canvas></div>
          <div class="ac-paths">${paths.map(([name,desc],i)=>`<a href="#offers" data-path="${i}"><small>${num(i)} / ${['People','Teams','Organisations'][i]}</small><h3>${name} <span>↗</span></h3><p>${desc}</p></a>`).join('')}</div>
        </div>
      </div>
      <section id="offers" class="ac-wrap ac-section ac-split">
        <div><small>01 / ${t('Angebote','Programmes')}</small><h2>${t('Wenn Menschen lernen, wachsen <em>Organisationen.</em>','When people learn, <em>organisations grow.</em>')}</h2>
          <p>${t('Im Bootcamp erproben Sie KI selbst. Im Team entwickeln Sie einen Prototyp. Im nächsten Workshop geben Sie das Gelernte an andere Teams weiter.','Explore AI in a bootcamp. Build a prototype with your team. In the next workshop, share what you learned with other teams.')}</p>
        </div>
        <div><div class="ac-tabs">${[t('Menschen','People'),'Teams',t('Organisation','Organisation')].map((x,i)=>`<button data-path="${i}">${x}</button>`).join('')}</div><div id="ac-programmes"></div></div>
      </section>
      <div class="ac-tint"><section id="labs" class="ac-wrap ac-section">
        <div class="ac-lab-nav">
          <small>02 / ${t('Zum Ausprobieren','Try it out')}</small>
          <a class="ac-link" href="#more-labs">${t('Weitere Labs','More labs')} <span aria-hidden="true">↓</span></a>
        </div>
        <h2>${t('Ein Beispiel aus den','An example from the')} <em>Academy Labs.</em></h2>
        <div id="ac-lab" role="group" aria-labelledby="ac-lab-name ac-trial-title"></div>
        <div class="ac-lab-list" id="more-labs">
          <div><h3>${t('Vom Experiment zur eigenen Organisation','From experiment to organisation')}</h3>
            <p>${t('In den Academy Labs arbeiten Sie mit Ihren eigenen Abläufen. Wählen Sie, was Sie mit Ihrem Team vertiefen möchten.','Use your own workflows in the Academy Labs. Choose what to explore with your team.')}</p>
          </div>
          <div>${labs.map(([name,body],i)=>`<details name="lab"><summary><small>${num(i)}</small> ${name}</summary><p>${body}</p>${link(request,[4,2,1,4,5,4,3][i])}</details>`).join('')}</div>
        </div>
      </section></div>
      <section class="ac-wrap ac-section"><small>03 / ${t('Transformation in der Praxis','Transformation in practice')}</small>
        <h2>${t('Ein Auftrag. Sechs Schritte. <em>Ein besserer Ablauf.</em>','One order. Six steps. <em>A better workflow.</em>')}</h2>
        <div class="ac-phases">${cycle.map(([name],i)=>`<button data-phase="${i}"><small>${num(i)}</small>${name}</button>`).join('')}</div>
        <div id="ac-phase" aria-live="polite"></div>
        <div class="ac-check"><div><h3>${t('Wo stehen Sie heute?','Where are you today?')}</h3><p>${t(ui('Für Sie, Ihr Team oder Ihre Organisation.'),'For you, your team or your organisation.')}</p></div><a class="ac-btn" href="${check}">${t('Selbstcheck starten','Start self-assessment')} <span>↗</span></a></div>
      </section>
      <div class="ac-tint"><section id="people" class="ac-wrap ac-section">
        <small>04 / ${t('Ihre Ansprechpartner','Your contacts')}</small>
        <h2>${t('Vom Vorstand bis zu den Teams <em>vor Ort.</em>','From the boardroom to <em>every location.</em>')}</h2>
        <p>${t('Wir entwickeln mit Ihnen das persönliche Bootcamp für Ihre Geschäftsführung ebenso wie das Trainingsprogramm für alle Standorte. Ihre Ansprechpartner begleiten Sie vom ersten Konzept bis zur Arbeit in den Laboren.','We design your executive bootcamp as well as training programmes for all your locations. Your contacts work with you from the first concept to hands-on practice in the labs.')}</p>
        <div class="ac-team">${names.map((name,i)=>`<article><img src="/assets/academy/${['tim','sabrina','matthias'][i]}.png" alt="${name}" width="640" height="512" loading="lazy"><h3>${name}</h3><p>${[t('Strategie, Lehre & KI-Transformation','Strategy, education & AI transformation'),t('Kultur, Teams & Lernerlebnisse','Culture, teams & learning experiences'),t('Wissen, Unternehmensgeschichte & Forschung','Knowledge, business history & research')][i]}</p></article>`).join('')}</div>
        <div class="ac-partners"><div>ECTRO Academy<p>${t('Trainings und interaktive Labore','Training and interactive labs')}</p></div><div><a href="https://bruystenpartners.com/">BRUYSTEN PARTNERS ↗</a><p>${t('Strategieberatung und kultureller Wandel','Strategy consulting and cultural change')}</p></div><div><a href="https://intelligence-gmbh.com/">intelligence GmbH ↗</a><p>${t('Konzeption und technische Planung','Design and technical planning')}</p></div></div>
      </section></div>
      <section id="contact" class="ac-wrap ac-section ac-split"><div><small>05 / ${contact}</small><h2>${t('Was möchten Sie <em>entwickeln?</em>','What would you like to <em>develop?</em>')}</h2><p>${t('Erzählen Sie uns kurz von Ihrem Vorhaben. Wir melden uns persönlich mit einem Vorschlag für das passende Format.','Tell us a little about your plans. We will get back to you personally with a suggested format.')}</p><a href="mailto:hello@intelligence-gmbh.com">hello@intelligence-gmbh.com</a></div>
        <form class="ac-enquiry">
          <label>${t('Ich interessiere mich für','I am interested in')}<select name="interest">${[t('Ein erstes Gespräch','An initial conversation'),...offers.map(x=>x[0]),selfCheck].map(x=>`<option>${x}</option>`).join('')}</select></label>
          <label>Name<input name="name" autocomplete="name" required maxlength="100"></label>
          <label>${t('E-Mail','Email')}<input name="email" type="email" required autocomplete="email" maxlength="254"></label>
          <label>${t('Organisation (optional)','Organisation (optional)')}<input name="company" autocomplete="organization" maxlength="140"></label>
          <label>${t('Ihr Vorhaben (optional)','Your plans (optional)')}<textarea name="message" rows="3" maxlength="2000"></textarea></label>
          <label class="ac-consent"><input type="checkbox" required name="consent"><span>${t('Die intelligence GmbH darf meine Angaben zur Bearbeitung meiner Anfrage nutzen und mich per E-Mail kontaktieren.','intelligence GmbH may use my details to process my enquiry and contact me by email.')} <a href="${privacy}" target="_blank" rel="noopener">${t('Datenschutz','Privacy')}</a></span></label>
          <button class="ac-btn">${t('Anfrage senden','Send enquiry')} ↗</button><div role="alert"></div>
        </form>
        <div class="ac-receipt" hidden>
          <svg viewBox="0 0 96 96" fill="none" aria-hidden="true">
            <circle cx="48" cy="48" r="46" stroke="currentColor" opacity=".14"/>
            <circle cx="48" cy="48" r="38" stroke="currentColor" opacity=".28"/>
            <circle cx="48" cy="48" r="30" fill="currentColor"/>
            <path d="m35 48 9 9 18-19" pathLength="1" stroke="white" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          <h2 tabindex="-1">${t('Vielen Dank.','Thank you.')}<br><em>${t('Ihre Anfrage ist eingegangen.','We’ve received your enquiry.')}</em></h2>
          <p>${t('Wir melden uns persönlich per E-Mail bei Ihnen.','We’ll get back to you personally by email.')}</p>
          <button type="button" class="ac-link" data-new-enquiry>${t('Weitere Anfrage stellen','Send another enquiry')} <span>↗</span></button>
        </div>
      </section>
    </main>
    <footer class="ac-wrap"><div>ECTRO Academy · ${t('Eine Marke der intelligence GmbH und BRUYSTEN PARTNERS','A brand of intelligence GmbH and BRUYSTEN PARTNERS')}<br>${t('Anbieter und Betreiber','Provider and operator')} · intelligence GmbH</div><a href="${privacy}#imprint">${t('Impressum','Legal notice')}</a><a href="${privacy}">${t('Datenschutz','Privacy')}</a><a href="/admin/">Admin ↗</a></footer>
  </div>`;
  const access=$('.ac-access'),toggle=$('.ac-mobile-login'),menu=$('.ac-menu');
  access.append(login);
  const reset=()=>{menu.setAttribute('aria-expanded','false');$('#ac-nav').classList.remove('open');};
  menu.onclick=()=>{const open=menu.getAttribute('aria-expanded')==='false';menu.setAttribute('aria-expanded',String(open));$('#ac-nav').classList.toggle('open',open);expand(false);};
  $('#ac-nav').onclick=reset;
  const email=$('#login-form [name=email]');
  email.placeholder=t('Login · E-Mail','Login · Email');
  email.setAttribute('aria-label',email.placeholder);
  const recovery=document.createElement('form');
  recovery.className='form ac-recovery';
  recovery.hidden=true;
  recovery.innerHTML=`<h3>${t('Passwort vergessen?','Forgot your password?')}</h3>
    <label class="field"><span>${t('E-Mail-Adresse','Email address')}</span><input type="email" name="email" required autocomplete="username"></label>
    <button class="ac-btn" type="submit">${t('Link anfordern','Request link')}</button>
    <div role="status"></div><button type="button" class="link">${t('Zur Anmeldung','Back to sign in')}</button>`;
  login.append(recovery);
  const credentials=$('#login-form');
  const recover=show=>{
    credentials.hidden=show;recovery.hidden=!show;
    if(show){recovery.elements.email.value=email.value;recovery.elements.email.focus();}
  };
  $('[data-action=password-forgot]').onclick=()=>recover(true);
  recovery.querySelector('.link').onclick=()=>{recover(false);email.focus();};
  guardField(recovery);
  recovery.onsubmit=async e=>{
    e.preventDefault();
    const status=recovery.querySelector('[role=status]'),send=recovery.querySelector('[type=submit]');
    send.disabled=true;
    try{
      await api('password.forgot',Object.fromEntries(new FormData(recovery)));
      status.textContent=t('Falls ein Zugang besteht, erhalten Sie einen Link per E-Mail.','If you have an account, you will receive a link by email.');
    }catch(error){status.textContent=en?'Unable to request a reset. Please try again later.':error.message;}
    finally{send.disabled=false;}
  };
  const expand=open=>{
    access.classList.toggle('open',open);toggle.setAttribute('aria-expanded',String(open));
    if(open)reset();else recover(false);
  };
  toggle.onclick=()=>{const open=!access.classList.contains('open');expand(open);if(open)email.focus();};
  access.addEventListener('focusin',e=>{if(e.target!==toggle)expand(true);});
  access.addEventListener('focusout',e=>{if(e.relatedTarget&&!access.contains(e.relatedTarget))expand(false);});
  $('.ac').addEventListener('pointerdown',e=>{if(!access.contains(e.target))expand(false);if(!menu.contains(e.target)&&!$('#ac-nav').contains(e.target))reset();});
  $('.ac').onkeydown=e=>{if(e.key==='Escape'){reset();expand(false);document.activeElement?.blur();}};
  if(en){
    $('#login-form [name=password]').parentElement.previousElementSibling.textContent='Password';
    $('#login-form [type=submit]').firstChild.textContent='Sign in ';
    $('[data-action=password-forgot]').textContent='Forgot password?';
  }
  function select(index){
    root.querySelectorAll('.ac-tabs button').forEach((b,i)=>b.setAttribute('aria-pressed',String(i===index)));
    $('#ac-programmes').innerHTML=paths[index][2].map((offer,i)=>`<details name="programme" ${index && !i?'open':''}><summary><span>${offer[3]?`<small>${offer[3]}</small>`:''}${offer[0]}</span></summary><small>${offer[1]}</small><p>${offer[2]}</p>${link(t('Format anfragen','Enquire'),offers.indexOf(offer))}</details>`).join('');
  }
  function phase(i){
    const [,title,desc]=cycle[i];
    root.querySelectorAll('[data-phase]').forEach((b,n)=>b.setAttribute('aria-pressed',String(i===n)));
    $('#ac-phase').innerHTML=`<h3>${title}</h3><div><p>${desc}</p>${link(request,5)}</div>`;
  }
  select(0);phase(0);
  mountDispatchLab($('#ac-lab'),t);
  $('.ac').addEventListener('click',e=>{
    const button=e.target.closest('button,a');if(!button)return;
    const d=button.dataset;
    if('path' in d)select(+d.path);
    if('phase' in d)phase(+d.phase);
    if('print' in d)window.print();
    if('request' in d || 'newEnquiry' in d){
      $('#contact').classList.remove('received');
      $('.ac-receipt').hidden=true;
      form.hidden=false;
      const choice=$('.ac-enquiry select');
      if(choice)choice.selectedIndex=d.request?Number(d.request)+1:0;
      $('#contact').scrollIntoView();choice?.focus({preventScroll:true});
    }
  });
  const form=$('.ac-enquiry');
  guardField(form);
  form.onsubmit=async e=>{
    e.preventDefault();const button=form.querySelector('button');
    if(button.disabled || form.hidden)return;
    const label=button.textContent;
    button.disabled=true;
    button.textContent=t('Wird gesendet …','Sending …');
    form.querySelector('[role=alert]').textContent='';
    try{
      await api('academy.contact',{...Object.fromEntries(new FormData(form)),lang,consent:form.elements.consent.checked});
      form.reset();
      form.hidden=true;
      $('#contact').classList.add('received');
      const receipt=$('.ac-receipt');
      receipt.hidden=false;
      receipt.querySelector('h2').focus({preventScroll:true});
      receipt.scrollIntoView({block:'center',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
    }catch(error){
      form.querySelector('[role=alert]').textContent=!en?error.message:
        error.status===429?'Please wait a few minutes before submitting again.':
        error.status===403?'Your session has expired. Reload the page and try again.':
        'Could not submit. Please try again or email us.';
    }
    finally{button.disabled=false;button.textContent=label;}
  };
  const interest=new URLSearchParams(location.search).get('interest');
  if(interest && [...form.elements.interest.options].some(o=>o.value===interest))form.elements.interest.value=interest;
  if(location.hash==='#login'){expand(true);email.focus();}
  if(['#contact','#people','#labs','#more-labs','#offers'].includes(location.hash))requestAnimationFrame(()=>$(location.hash)?.scrollIntoView());
  orbit($('canvas'));
}
