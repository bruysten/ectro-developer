// The same 100 fictional orders are replayed for every rule. The CRM can be
// out of date, so a mismatch triggers review instead of replacing the address.
const errors={17:96,24:80,31:90,42:85,53:93,66:88,81:98,92:91};
const orders=Array.from({length:100},(_,i)=>{
  const id=i+1;
  const confidence=errors[id]??(80+((i*37)%20));
  const street=['Hafenstraße','Uferweg','Parkallee','Marktstraße'][i%4];
  const number=String(id+1);
  const read=errors[id] ? number.split('').reverse().join('') : number;
  const stored=id===31 ? read : id%11===0 ? String(id-1) : number;
  return {id,confidence,street,number,read,stored,correct:read===number,mismatch:read!==stored};
});

export function dispatchTrial(minimum,compare){
  const counts={sent:0,review:0,error:0};
  const routes=orders.map(({confidence,correct,mismatch})=>{
    const route=confidence<minimum || (compare && mismatch) ? 'review' : correct ? 'sent' : 'error';
    counts[route]++;
    return route;
  });
  return {routes,counts};
}

export function mountDispatchLab(root,t){
  const $=selector=>root.querySelector(selector);
  const title=t('Wann darf die KI den Versand freigeben?','When should AI release an order for dispatch?');
  const lead=t('In diesem Beispiel liest eine KI Lieferadressen aus 100 fiktiven Bestellmails. Welche Regel fängt alle Adressfehler mit möglichst wenigen manuellen Prüfungen ab?','In this example, AI reads delivery addresses from 100 sample order emails. Which rule catches every address error with the fewest manual checks?');
  const labels={sent:t('Richtig freigegeben','Correctly released'),review:t('Zur Prüfung im Team','Sent for review'),error:t('Falsch freigegeben','Incorrectly released')};
  const orderName=t('Auftrag','Order');
  const steps=[
    ['mail',t('Bestellmail','Order email')],
    ['auto_awesome',t('KI liest','AI reads')],
    ['database',t('CRM-Abgleich','CRM check')],
    ['local_shipping',t('Versand','Dispatch')]
  ];
  const checklist=[
    t('Welche Quelle belegt die richtige Lieferadresse?','Which source confirms the delivery address?'),
    t('Ab welcher Sicherheit darf die KI einen Auftrag freigeben?','At what confidence may AI release an order?'),
    t('Wer klärt Abweichungen zwischen Bestellung und CRM?','Who resolves discrepancies between orders and CRM records?'),
    t('Wie viele Fehlfreigaben und manuelle Prüfungen gibt es im Praxistest?','How many incorrect approvals and manual reviews occur in the pilot?')
  ];
  root.innerHTML=`
    <div class="ac-trial">
      <div class="ac-lab-intro">
        <div>
          <div id="ac-lab-name"><i class="icon" aria-hidden="true">science</i>${t('Datenfluss-Labor','Data Flow Lab')}</div>
          <h3 id="ac-trial-title">${title}</h3>
        </div>
        <div class="ac-lab-test">
          <div class="ac-lab-result"><strong></strong> <span></span></div>
          <button type="button" class="ac-link" data-try-crm aria-controls="ac-compare"><span></span></button>
        </div>
      </div>
      <div class="ac-trace">
        <div class="ac-trace-head"><small>${t('Digitale Landkarte','Digital map')}</small>
          <select aria-label="${t('Auftrag ansehen','Inspect order')}">${orders.map(({id})=>`<option value="${id}" ${id===17?'selected':''}>${orderName} ${id}</option>`).join('')}</select>
        </div>
        <ol>${steps.map(([icon,name],i)=>`<li data-step="${i}"><i class="icon" aria-hidden="true">${icon}</i><span>${name}</span><strong></strong></li>`).join('')}</ol>
      </div>
      <div class="ac-rules">
        <div class="ac-rules-head"><h3>${t('Ihre Freigaberegel','Your release rule')}</h3><button type="button" data-reset><i class="icon" aria-hidden="true">refresh</i>${t('Zurücksetzen','Reset')}</button></div>
        <label class="ac-threshold" for="ac-min">${t('Automatisch freigeben ab','Release automatically at')} <output for="ac-min"></output></label>
        <input type="range" min="80" max="100" step="1" value="90" id="ac-min" aria-describedby="ac-threshold-hint">
        <div id="ac-threshold-hint"><span>80 %</span>${t('Sicherheit der KI','AI confidence')}<span>100 %</span></div>
        <label class="ac-compare"><span>${t('Mit CRM abgleichen','Check against CRM')}<span>${t('Bei abweichender Adresse prüft ein Mensch.','A person checks any address mismatch.')}</span></span><input id="ac-compare" type="checkbox" role="switch" aria-label="${t('Mit CRM abgleichen','Check against CRM')}"></label>
      </div>
      <div class="ac-outcome">
        <small>${t('100 Aufträge · Punkt auswählen','100 orders · Select a dot')}</small>
        <div class="ac-stats"><div class="ac-dots" aria-hidden="true">${'<i></i>'.repeat(100)}</div>
          <div class="ac-totals">${Object.entries(labels).map(([route,label])=>`<div data-route="${route}"><strong></strong>${label}</div>`).join('')}</div>
        </div>
        <p id="ac-feedback"></p><span class="ac-sr" role="status"></span>
      </div>
    </div>
    <div class="ac-trial-tools"><button class="ac-link" data-print><i class="icon" aria-hidden="true">download</i>${t('Ergebnis & Checkliste als PDF speichern','Save results & checklist as PDF')}</button>
      <button class="ac-link" data-request="4">${t('Eigenen Prozess im Workshop testen','Test your workflow in a workshop')} <span>↗</span></button></div>
    <div class="ac-print"><small>ECTRO Academy Labs · ${t('Beispiel aus dem Datenfluss-Labor','Example from the Data Flow Lab')}</small><h1>${title}</h1><p>${lead}</p><h3>${t('Ihre Simulation','Your simulation')}</h3><p id="ac-trial-summary"></p><h3>${t('Checkliste für den Praxistest','Pilot checklist')}</h3>${checklist.map(q=>`<p>□ ${q}</p>`).join('')}</div>`;
  const threshold=$('#ac-min'),compare=$('.ac-compare input'),dots=root.querySelectorAll('.ac-dots i');
  const picker=$('.ac-trace select');
  const tryCrm=$('[data-try-crm]');
  const step=i=>$('[data-step="'+i+'"] strong');
  function update(){
    const min=threshold.valueAsNumber,check=compare.checked;
    const {routes,counts}=dispatchTrial(min,check);
    $('.ac-lab-result').classList.toggle('is-clear',counts.error===0);
    $('.ac-lab-result strong').textContent=counts.error;
    $('.ac-lab-result span').textContent=counts.error===1
      ? t('von 100 Paketen geht an die falsche Adresse.','out of 100 parcels goes to the wrong address.')
      : t('von 100 Paketen gehen an die falsche Adresse.','out of 100 parcels go to the wrong address.');
    tryCrm.querySelector('span').textContent=check?t('Ohne CRM vergleichen','Compare without CRM'):t('CRM-Abgleich testen','Try a CRM check');
    const index=picker.selectedIndex;
    const {id,street,number,read,stored,correct,confidence}=orders[index];
    const example=routes[index],review=example==='review';
    const result=labels[example];
    const crm=check?street+' '+stored:t('Aus','Off');
    step(0).textContent=street+' '+number;
    step(1).previousElementSibling.textContent=t('KI · '+confidence+' % sicher','AI · '+confidence+'% confident');
    step(1).innerHTML=street+' '+(correct?read:'<b>'+read+'</b>');
    $('output').textContent=min+' %';
    threshold.setAttribute('aria-valuetext',min+' %');
    threshold.style.setProperty('--ac-progress',(min-80)*5+'%');
    $('.ac-trace').dataset.route=example;
    step(2).textContent=crm;
    $('[data-step="2"]').classList.toggle('is-off',!check);
    step(3).textContent=review?t('Team prüft','Team review'):correct?t('Freigegeben','Released'):t('Falsche Adresse','Wrong address');
    dots.forEach((dot,i)=>{
      dot.dataset.route=routes[i];
      dot.classList.toggle('is-selected',index===i);
      dot.title=orderName+' '+(i+1)+' · '+labels[routes[i]];
    });
    for(const key in counts) $('.ac-totals [data-route="'+key+'"] strong').textContent=counts[key];
    const hint=counts.error===0
      ? !check
        ? t('Keine Fehlfreigabe. Sparen Sie mit CRM-Abgleich und niedrigerer Schwelle Prüfaufwand?', 'No incorrect releases. Could a CRM check and lower threshold reduce reviews?')
        : min>91
          ? t('Keine Fehlfreigabe. Senken Sie die Schwelle, bis der erste Fehler auftritt.','No incorrect releases. Lower the threshold until the first error appears.')
          : t('Ziel erreicht. Bei 91 % mit CRM-Abgleich prüft das Team in diesem Beispiel so wenige Aufträge wie möglich und fängt alle Fehler ab.','Goal reached. In this example, 91% plus a CRM check gives the fewest reviews without missing an error.')
      : check
        ? t('Bei Auftrag 31 liegen KI und CRM beide falsch. Welche Schwelle stoppt den Versand?','AI and CRM both get order 31 wrong. Which threshold stops dispatch?')
        : example==='error' && read!==stored
          ? t('Auftrag '+id+' geht an Hausnummer '+read+' statt '+number+'. Schalten Sie den CRM-Abgleich ein.','Order '+id+' goes to number '+read+' instead of '+number+'. Try enabling the CRM check.')
          : t('Wählen Sie einen rosa Punkt. Welchen Fehler könnte der CRM-Abgleich verhindern?','Select a pink dot to inspect an incorrect release. What happens with a CRM check?');
    $('#ac-feedback').textContent=hint;
    const totals=Object.entries(labels).map(([key,label])=>counts[key]+' '+label).join(' · ');
    $('.ac-sr').textContent=orderName+' '+id+' · '+result+'. '+totals+'. '+hint;
    $('#ac-trial-summary').textContent=min+' % · '+steps[2][1]+' '+(check?t('an','on'):crm)+' — '+totals+'. '+hint;
  }
  threshold.oninput=compare.onchange=picker.onchange=update;
  tryCrm.onclick=()=>compare.click();
  dots.forEach((dot,i)=>{dot.onclick=()=>{
    picker.selectedIndex=i;
    update();
    const trace=$('.ac-trace');
    if(trace.getBoundingClientRect().top<80)trace.scrollIntoView({block:'start'});
  }});
  $('[data-reset]').onclick=()=>{threshold.value='90';compare.checked=false;picker.value='17';update()};
  update();
}
