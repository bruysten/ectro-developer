// Keep the field out of both the focus order and the accessibility tree.
export function guardField(form) {
  if (!form || form.elements.website_url) return;
  const field = document.createElement('input');
  field.name = 'website_url';
  field.autocomplete = 'off';
  field.tabIndex = -1;
  field.hidden = true;
  field.inert = true;
  form.append(field);
}

// Only the action name leaves the browser during the check. Fetch a fresh challenge
// on submit so a long conversation or a second tab cannot expire an open form.
export async function formProof(purpose, csrf) {
  const response = await fetch('/api/?action=form.challenge', {
    method:'POST', credentials:'same-origin', cache:'no-store',
    headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
    body:JSON.stringify({purpose}),
  });
  const result = await response.json();
  if (!response.ok) throw Object.assign(new Error(result.error), {status:response.status});
  const {nonce,target} = result;
  const encoder = new TextEncoder();
  const expected = Uint8Array.from(target.match(/../g), hex => parseInt(hex,16));
  // Process small batches with Web Crypto, allowing rendering and input between batches.
  for(let start=0; start<4096; start+=64){
    const hashes = await Promise.all(Array.from({length:64},(_,i)=>
      crypto.subtle.digest('SHA-256',encoder.encode(`${nonce}.${start+i}`))));
    const match = hashes.findIndex(hash => new Uint8Array(hash).every((byte,i)=>byte===expected[i]));
    if(match>=0) return {nonce,answer:start+match};
  }
  throw new Error('Formularprüfung fehlgeschlagen. Bitte erneut versuchen.');
}
