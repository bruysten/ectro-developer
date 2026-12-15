const en=document.documentElement.lang==='en',t=(de,english)=>en?english:de,$=s=>document.querySelector(s);
const definitions=[
 ['browser',t('Browser & Sicherheit','Browser & security'),t('HTTPS, WebAssembly, Web Crypto und Grafik.','HTTPS, WebAssembly, Web Crypto and graphics.')],
 ['api',t('Academy-Verbindung','Academy connection'),t('Die originale Academy-API antwortet.','The actual Academy API responds.')],
 ['session',t('Sitzung & Cookies','Session & cookies'),t('Ein einmaliger Prüfcode kommt über dieselbe Sitzung zurück.','A one-time challenge returns through the same session.')],
 ['server',t('Server & Datenspeicher','Server & data storage'),t('Datenbank lesen, Testdaten schreiben, lesen und löschen. Verschlüsselung prüfen.','Read the database. Write, read and delete test data. Verify encryption.')],
 ['assets',t('Academy-Dateien','Academy files'),t('Programmcode und Styles vollständig geladen und mit SHA-256 abgeglichen.','Application code and styles loaded in full and verified with SHA-256.')],
 ['storage',t('Speichern auf diesem Gerät','Storage on this device'),t('Lokaler Speicher, IndexedDB und Datei-Export.','Local storage, IndexedDB and file export.')],
 ['javascript','JavaScript Lab',t('Ein Programm läuft im isolierten Lab und liefert 42.','A programme runs in the isolated lab and returns 42.')],
 ['python','Python Lab',t('Python lädt und führt ein Programm mit Dateizugriff aus.','Python loads and runs a programme with file access.')],
 ['php','PHP Lab',t('PHP lädt und führt ein Programm mit Dateizugriff aus.','PHP loads and runs a programme with file access.')]
];
let results=[],running=false,started,finished;
const assert=condition=>{if(!condition)throw Error('check_failed')};
const request=async(url,options={})=>{const r=await fetch(url,{cache:'no-store',credentials:'same-origin',...options,signal:AbortSignal.timeout(20000)});assert(r.ok);return r};
const json=async(url,options)=>{const r=await request(url,options);assert(r.headers.get('content-type')?.includes('application/json'));return r.json()};
function render(){
 const done=results.filter(r=>r.state==='pass'||r.state==='fail').length,passed=results.filter(r=>r.state==='pass').length;
 $('.progress').style.strokeDashoffset=String(326.73*(1-done/definitions.length));
 $('#meter').textContent=running?t(done+' von '+definitions.length+' geprüft',done+' of '+definitions.length+' checked'):t(passed+' von '+definitions.length+' bestanden',passed+' of '+definitions.length+' passed');
 $('#detail-count').textContent=done+'/'+definitions.length;
 for(const r of results){const row=document.getElementById('check-'+r.id);row.dataset.state=r.state;row.querySelector('time').textContent=r.ms===undefined?'':Math.round(r.ms)+' ms';row.querySelector('p').textContent=r.state==='fail'?r.help:r.detail}
}
async function check(id,fn,help){
 const result=results.find(r=>r.id===id);result.state='running';render();const at=performance.now();
 let measured;
 try{measured=await fn();result.state='pass'}catch{result.state='fail';result.help=help||t('Prüfung fehlgeschlagen. Bericht an die IT weitergeben.','Check failed. Share the report with your IT team.')}
 result.ms=typeof measured==='number'?measured:performance.now()-at;render();return result.state==='pass';
}
function storage(){
 return new Promise((resolve,reject)=>{
  const name='ectro-diagnostic-'+crypto.randomUUID();let database,open;
  const cleanup=()=>{database?.close();indexedDB.deleteDatabase(name)};
  try{
   localStorage.setItem(name,'42');assert(localStorage.getItem(name)==='42');localStorage.removeItem(name);
   const blob=new Blob(['42'],{type:'text/plain'}),url=URL.createObjectURL(blob);assert('download' in document.createElement('a'));URL.revokeObjectURL(url);
   open=indexedDB.open(name,1);open.onupgradeneeded=()=>open.result.createObjectStore('test');
   open.onerror=()=>{cleanup();reject(Error('idb'))};open.onblocked=()=>{cleanup();reject(Error('blocked'))};
   open.onsuccess=()=>{database=open.result;const tx=database.transaction('test','readwrite'),store=tx.objectStore('test');store.put('42','value');const read=store.get('value');tx.oncomplete=()=>{const ok=read.result==='42';cleanup();ok?resolve():reject(Error('read'))};tx.onerror=()=>{cleanup();reject(Error('write'))}};
  }catch(e){cleanup();reject(e)}
 });
}
function lab(language){
 return new Promise((resolve,reject)=>{
  const frame=document.createElement('iframe');frame.title='Academy diagnostic sandbox';frame.sandbox='allow-scripts';frame.src='/sandbox/';
  const channel=new MessageChannel();let timer;
  const finish=error=>{clearTimeout(timer);removeEventListener('message',connect);channel.port1.close();channel.port2.close();frame.remove();error?reject(error):resolve()};
  const connect=e=>{if(e.source===frame.contentWindow&&e.data?.type==='sandbox-loaded'){frame.contentWindow.postMessage({type:'connect'},'*',[channel.port2]);removeEventListener('message',connect)}};
  channel.port1.onmessage=({data})=>{
   if(data.type==='connected'){
    const code=language==='python'?"from pathlib import Path\np = Path('/workspace/probe.txt')\np.write_text('42')\nprint(p.read_text())":language==='php'?'<?php file_put_contents("/workspace/probe.txt", "42"); echo file_get_contents("/workspace/probe.txt");':'console.log(6 * 7)';
    const path='test.'+({python:'py',php:'php',javascript:'js'}[language]);
    channel.port1.postMessage({type:'run',language,path,files:[{path,content:code},{path:'academy.php',content:'<?php // Diagnostic has no Academy API calls.'}],academy:'()=>({})',pythonAcademy:''});
   }else if(data.type==='result')finish(String(data.output).trim()==='42'?null:Error('result'));
   else if(data.type==='error')finish(Error('runtime'));
  };
  timer=setTimeout(()=>finish(Error('timeout')),90000);
  addEventListener('message',connect);channel.port1.start();document.body.append(frame);
 });
}
async function run(){
 if(running)return;running=true;started=new Date();finished=null;$('#retry').hidden=true;$('#enter').hidden=true;$('#copy').disabled=true;$('#copied').textContent='';
 $('.signal').dataset.state='running';$('#headline').textContent=t('Ein kurzer Systemcheck.','A quick system check.');$('#subtitle').textContent=t('Browser, Verbindung und Labs werden geprüft.','Checking your browser, connection and labs.');
 results=definitions.map(([id,label,detail])=>({id,label,detail,state:'pending'}));
 $('#checks').replaceChildren(...results.map(r=>{const li=document.createElement('li');li.id='check-'+r.id;const strong=document.createElement('strong');strong.textContent=r.label;li.append(strong,document.createElement('time'),document.createElement('p'));return li}));
 await check('browser',async()=>{assert(isSecureContext&&typeof WebAssembly==='object'&&crypto?.subtle);const canvas=document.createElement('canvas'),ctx=canvas.getContext('2d');assert(ctx);ctx.fillRect(0,0,1,1);assert(ctx.getImageData(0,0,1,1).data[3]===255)},t('Aktuellen Browser verwenden und diese Seite über HTTPS öffnen.','Use a current browser and open this page over HTTPS.'));
 await check('api',async()=>{const data=await json('/api/?action=bootstrap');assert(typeof data.csrf==='string'&&data.csrf.length>=32&&!data.setup_required)},t('Die Academy antwortet nicht betriebsbereit. Die IT sollte den Server prüfen.','The Academy is not responding as ready. Ask IT to check the server.'));
 let probe,server;
 await check('session',async()=>{probe=await json('/test/probe.php');assert(typeof probe.nonce==='string');server=await json('/test/probe.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({nonce:probe.nonce})});assert(server.session===true)},t('Cookies für diese Website erlauben. Bei erneutem Fehler die IT kontaktieren.','Allow cookies for this website. Contact IT if the check fails again.'));
 await check('server',async()=>{assert(server?.server===true);return server.durationMs},t('Der Server konnte den Daten- und Verschlüsselungstest nicht abschließen. Bericht an die IT weitergeben.','The server could not complete its storage and encryption test. Share the report with IT.'));
 await check('assets',async()=>{assert(probe?.assets?.length===5);await Promise.all(probe.assets.map(async a=>{const url=new URL(a.url,location.origin);assert(url.origin===location.origin);const bytes=await(await request(url)).arrayBuffer();const digest=await crypto.subtle.digest('SHA-256',bytes);assert(Array.from(new Uint8Array(digest),n=>n.toString(16).padStart(2,'0')).join('')===a.sha256)}))},t('Academy-Dateien fehlen, sind verändert oder werden im Netz blockiert. Bericht an die IT weitergeben.','Academy files are missing, changed or blocked on this network. Share the report with IT.'));
 await check('storage',()=>Promise.race([storage(),new Promise((_,reject)=>setTimeout(()=>reject(Error('timeout')),8000))]),t('Speicherzugriff für diese Website erlauben und erneut prüfen.','Allow storage access for this website and run again.'));
 for(const language of ['javascript','python','php']){
  $('#subtitle').textContent=t('Die Labs führen gerade echte Testprogramme aus.','The labs are running actual test programmes.');
  await check(language,()=>lab(language),t('Die Lab-Laufzeit konnte nicht starten. Die IT sollte WebAssembly, Worker und Academy-Downloads prüfen.','The lab runtime could not start. Ask IT to check WebAssembly, workers and Academy downloads.'));
 }
 running=false;finished=new Date();const passed=results.every(r=>r.state==='pass');$('.signal').dataset.state=passed?'pass':'fail';
 $('#headline').textContent=passed?t('Bereit für die Academy.','Ready for the Academy.'):t('Hier braucht es einen Blick.','Something needs a look.');
 $('#subtitle').textContent=passed?t('Alle Technikprüfungen auf diesem Gerät bestanden.','All technical checks passed on this device.'):t('Öffnen Sie die Prüfergebnisse. Dort steht, was zu tun ist.','Open the results to see what needs attention.');
 $('#enter').hidden=!passed;$('#retry').hidden=false;$('#copy').disabled=false;if(!passed)$('#details').open=true;render();
}
$('#retry').onclick=run;
$('#copy').onclick=async()=>{
 const report={test:'ECTRO Academy technical check',version:1,url:location.origin+'/test/',started:started?.toISOString(),finished:finished?.toISOString(),browser:navigator.userAgent,results:results.map(({id,state,ms,help})=>({id,state,durationMs:Math.round(ms??0),...(state==='fail'?{help}:{})})),scope:'Device and connection. Account permissions, external AI, mail, CRM and feature-specific business logic are not tested.'};
 try{await navigator.clipboard.writeText(JSON.stringify(report,null,2));$('#copied').textContent=t('Kopiert','Copied')}catch{$('#copied').textContent=t('Download gestartet','Download started');const url=URL.createObjectURL(new Blob([JSON.stringify(report,null,2)],{type:'application/json'})),a=document.createElement('a');a.href=url;a.download='ectro-technikcheck.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000)}
};
run().catch(()=>{running=false;$('.signal').dataset.state='fail';$('#headline').textContent=t('Check unterbrochen.','Check interrupted.');$('#subtitle').textContent=t('Bitte neu laden oder die IT kontaktieren.','Please reload or contact IT.');$('#retry').hidden=false;$('#details').open=true});
