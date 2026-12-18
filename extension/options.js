// GAP — Chronos (0.8.0) : réglage de l'adresse de GAP (essais en local seulement).
const input = document.getElementById('server');
const message = document.getElementById('message');

chrome.runtime.sendMessage({ type: 'status' }).then((reply) => { input.value = reply?.server || 'https://g.hybride.app'; });

document.getElementById('form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const reply = await chrome.runtime.sendMessage({ type: 'server', server: input.value });
  message.hidden = false;
  message.classList.toggle('error', !reply?.ok);
  message.textContent = reply?.ok ? 'Adresse enregistrée : ' + reply.server + '. Reconnectez l\'extension.' : reply?.error;
  if (reply?.ok) input.value = reply.server;
});
