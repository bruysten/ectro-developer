const invitation = document.querySelector('[data-tc-invite]');
if (invitation) {
  const status = document.querySelector('[data-tc-invite-status]');
  const token = new URLSearchParams(location.hash.slice(1)).get('invite');
  history.replaceState(null, '', location.pathname + location.search);
  if (!token || !/^[a-f0-9]{64}$/.test(token)) {
    status.textContent = status.dataset.error;
  } else {
    // Same-origin requests can use an existing Academy session even after opening an email link.
    fetch('/api/?action=bootstrap', {credentials: 'same-origin'})
      .then(async response => {
        if (!response.ok) throw Error();
        const session = await response.json();
        if (!session.csrf) throw Error();
        invitation.elements.csrf.value = session.csrf;
        invitation.elements.invite.value = token;
        invitation.submit();
      })
      .catch(() => { status.textContent = status.dataset.error; });
  }
}

const sending = document.querySelector('[data-tc-send]');
if (sending) {
  const status = document.querySelector('[data-tc-send-status]');
  const button = sending.querySelector('button');
  sending.addEventListener('submit', async event => {
    event.preventDefault();
    button.disabled = true;
    status.textContent = sending.dataset.sending;
    const body = new URLSearchParams(new FormData(sending));
    try {
      let mail;
      do {
        const response = await fetch(sending.action, {
          method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'}, body,
        });
        const result = await response.json();
        if (!response.ok || !result.mail) throw Error(result.error);
        mail = result.mail;
        document.querySelectorAll('[data-tc-count]').forEach(node => {
          const key = node.dataset.tcCount;
          node.textContent = mail[key];
          node.parentElement.hidden = mail[key] === 0 && key !== 'queued' && key !== 'sent';
        });
      } while (mail.queued > 0);
      if (mail.sending === 0) {
        status.textContent = sending.dataset.done;
        const target = new URL(sending.action);
        target.hash = 'invitations';
        location.assign(target);
      }
    } catch (error) {
      status.textContent = error.message || sending.dataset.error;
    } finally {
      button.disabled = false;
    }
  });
}
