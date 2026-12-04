const form = document.querySelector('#magic-form');
const word = document.querySelector('#magic-word');
const message = document.querySelector('#gate-message');
const show = document.querySelector('#show-word');
show.addEventListener('click', () => {
  const visible = word.type === 'password';
  word.type = visible ? 'text' : 'password';
  show.textContent = visible ? 'Verbergen' : 'Zeigen';
  show.setAttribute('aria-pressed', String(visible));
  show.setAttribute('aria-label', visible ? 'Passwort verbergen' : 'Passwort anzeigen');
});
form.addEventListener('submit', async event => {
  event.preventDefault();
  const submit = form.querySelector('[type=submit]');
  submit.disabled = true;
  message.textContent = '';
  word.removeAttribute('aria-invalid');
  try {
    const response = await fetch('/api/backstage/login', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({password:word.value,next:new URLSearchParams(location.search).get('next')})});
    const result = await response.json();
    if (!response.ok) {
      message.textContent = result.message;
      word.setAttribute('aria-invalid','true');
      word.focus();
      return;
    }
    document.querySelector('.gate-welcome').hidden = false;
    word.value = '';
    setTimeout(() => location.replace(result.next), matchMedia('(prefers-reduced-motion: reduce)').matches ? 150 : 1350);
  } catch {
    message.textContent = 'Der Zugang ist gerade nicht erreichbar. Bitte versuch es noch einmal.';
  } finally { submit.disabled = false; }
});
