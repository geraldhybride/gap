// GAP — Chronos (0.8.0) : fenêtre de l'extension. Tous les appels passent par le service worker (background.js).

const $ = (selector) => document.querySelector(selector);

const state = {
  server: 'https://g.hybride.app',
  chronos: [],
  fetchedAt: Date.now(),
  gapVersion: null,
  openStop: null, // chrono dont le formulaire d'arrêt est ouvert
  mode: 'task', // ou 'client'
  clients: null, // liste lue une fois, filtrée sur place
  client: null, // client choisi en mode « Par client »
};

// ---------------------------------------------------------------- outils

async function send(message) {
  const reply = await chrome.runtime.sendMessage(message);
  if (!reply?.ok) throw new Error(reply?.error || 'L\'extension ne répond pas.');
  return reply;
}

async function call(method, path, body) {
  const reply = await send({ type: 'api', method, path, body });
  if (!reply.connected) {
    show('login');
    return null;
  }
  if (Array.isArray(reply.chronos)) {
    state.chronos = reply.chronos;
    state.fetchedAt = Date.now();
  }
  if (reply.gap?.version) state.gapVersion = reply.gap.version;
  footer();
  return reply;
}

function say(text, error = false) {
  const box = $('#message');
  box.textContent = text || '';
  box.classList.toggle('error', error);
  box.hidden = !text;
}

function show(view) {
  for (const name of ['login', 'list', 'add']) $('#view-' + name).hidden = name !== view;
  $('#logout').hidden = view === 'login';
}

function footer() {
  $('#version').textContent = 'Extension ' + chrome.runtime.getManifest().version + (state.gapVersion ? ' · GAP ' + state.gapVersion : '');
}

function seconds(chrono) {
  return chrono.secondes + (chrono.en_pause ? 0 : Math.max(0, Math.floor((Date.now() - state.fetchedAt) / 1000)));
}

function clock(total) {
  const h = Math.floor(total / 3600);
  const m = Math.floor((total % 3600) / 60);
  const s = total % 60;
  return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0');
}

function normalize(text) {
  return String(text || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
}

function localDateTime(date = new Date()) {
  const pad = (n) => String(n).padStart(2, '0');
  return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
}

async function busy(button, work) {
  if (button) button.disabled = true;
  try {
    await work();
  } catch (error) {
    say(error.message, true);
  } finally {
    if (button) button.disabled = false;
  }
}

// ---------------------------------------------------------------- liste des chronos

function renderList() {
  const list = $('#chronos');
  list.replaceChildren();
  $('#empty').hidden = state.chronos.length > 0;

  for (const chrono of state.chronos) {
    const item = $('#tpl-chrono').content.firstElementChild.cloneNode(true);
    item.dataset.id = chrono.id;
    item.classList.toggle('paused', chrono.en_pause);
    item.classList.toggle('forgotten', chrono.oublie);

    item.querySelector('.name strong').textContent = chrono.tache?.nom ?? chrono.libelle;
    item.querySelector('.name small').textContent = [
      chrono.tache ? chrono.client?.nom : 'Sans tâche',
      chrono.en_pause ? 'en pause' : null,
      chrono.oublie ? 'oublié ?' : null,
    ].filter(Boolean).join(' · ');
    item.querySelector('.name').title = chrono.tache ? chrono.tache.nom + (chrono.client ? ' · ' + chrono.client.nom : '') : chrono.libelle;
    item.querySelector('.time').textContent = clock(seconds(chrono));

    const toggle = item.querySelector('.toggle');
    toggle.textContent = chrono.en_pause ? '▶' : '❚❚';
    toggle.title = chrono.en_pause ? 'Reprendre' : 'Mettre en pause';
    toggle.setAttribute('aria-label', toggle.title);
    toggle.addEventListener('click', () => busy(toggle, async () => {
      const reply = await call('POST', 'chronos/' + chrono.id + (chrono.en_pause ? '/reprendre' : '/pause'));
      if (reply) { say(''); renderList(); }
    }));

    const form = item.querySelector('.stop-form');
    const askEnd = chrono.oublie && !chrono.en_pause;
    form.querySelector('.end-field').hidden = !askEnd;
    if (askEnd) {
      const end = form.elements.fin;
      end.max = localDateTime();
      end.min = localDateTime(new Date(chrono.debut));
      end.value = localDateTime();
    }
    form.hidden = state.openStop !== chrono.id;

    item.querySelector('.stop').addEventListener('click', () => {
      state.openStop = state.openStop === chrono.id ? null : chrono.id;
      renderList();
      if (state.openStop) list.querySelector('[data-id="' + chrono.id + '"] input[name="' + (askEnd ? 'fin' : 'note') + '"]')?.focus();
    });
    form.querySelector('.cancel').addEventListener('click', () => { state.openStop = null; renderList(); });
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      const submit = form.querySelector('[type="submit"]');
      busy(submit, async () => {
        const body = { note: form.elements.note.value.trim() || null };
        if (askEnd && form.elements.fin.value) body.fin = new Date(form.elements.fin.value).toISOString();
        const reply = await call('POST', 'chronos/' + chrono.id + '/arreter', body);
        if (reply) { state.openStop = null; say(reply.message); renderList(); }
      });
    });

    list.append(item);
  }
}

function tick() {
  for (const chrono of state.chronos) {
    const time = document.querySelector('.chrono[data-id="' + chrono.id + '"] .time');
    if (time) time.textContent = clock(seconds(chrono));
  }
}

// ---------------------------------------------------------------- nouveau chrono

let searchTimer = null;

function openAdd() {
  state.client = null;
  say('');
  show('add');
  setMode(state.mode);
}

function setMode(mode) {
  state.mode = mode;
  state.client = null;
  for (const tab of document.querySelectorAll('.segmented button')) tab.setAttribute('aria-selected', String(tab.dataset.mode === mode));
  const search = $('#search');
  search.value = '';
  search.placeholder = mode === 'task' ? 'Rechercher une tâche (ou son client)' : 'Rechercher un client';
  search.hidden = false;
  $('#crumb').hidden = true;
  search.focus();
  refreshResults();
}

function refreshResults() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => busy(null, loadResults), 200);
}

async function loadResults() {
  const q = $('#search').value.trim();

  if (state.mode === 'task' || state.client) {
    const params = new URLSearchParams();
    if (state.client) params.set('client_id', state.client.id);
    else if (q) params.set('q', q);
    const reply = await call('GET', 'taches?' + params);
    if (!reply) return;
    renderTasks(reply.taches);
    return;
  }

  if (!state.clients) {
    const reply = await call('GET', 'clients');
    if (!reply) return;
    state.clients = reply.clients;
  }
  const needle = normalize(q);
  renderClients(state.clients.filter((c) => !needle || normalize(c.nom).includes(needle)));
}

function resultButton(title, detail, onClick, className = '') {
  const li = document.createElement('li');
  const button = document.createElement('button');
  button.type = 'button';
  button.className = className;
  const strong = document.createElement('span');
  strong.textContent = title;
  button.append(strong);
  if (detail) {
    const small = document.createElement('small');
    small.textContent = detail;
    button.append(small);
  }
  button.addEventListener('click', () => busy(button, onClick));
  li.append(button);
  return li;
}

function renderTasks(tasks) {
  const list = $('#results');
  list.replaceChildren();
  if (state.client) {
    list.append(resultButton('Sans tâche', 'Temps pour ' + state.client.nom, () => start({ client_id: state.client.id }), 'no-task'));
  }
  for (const task of tasks) {
    const open = state.chronos.find((c) => c.tache?.id === task.id);
    const detail = [state.client ? null : (task.client?.nom ?? 'Sans client'), task.echeance ? 'échéance ' + task.echeance : null,
      open ? (open.en_pause ? 'chrono en pause : le reprendre' : 'chrono déjà en marche') : null].filter(Boolean).join(' · ');
    list.append(resultButton(task.nom, detail, () => start({ tache_id: task.id }), open ? 'running' : ''));
  }
  $('#results-empty').hidden = tasks.length > 0 || !!state.client;
}

function renderClients(clients) {
  const list = $('#results');
  list.replaceChildren();
  for (const client of clients) {
    const detail = (client.interne ? 'interne · ' : '') + (client.taches_ouvertes === 1 ? '1 tâche ouverte' : client.taches_ouvertes + ' tâches ouvertes');
    list.append(resultButton(client.nom, detail, async () => {
      state.client = client;
      $('#search').hidden = true;
      $('#crumb').hidden = false;
      $('#crumb-name').textContent = client.nom;
      await loadResults();
    }));
  }
  $('#results-empty').hidden = clients.length > 0;
}

async function start(body) {
  const reply = await call('POST', 'chronos', body);
  if (!reply) return;
  say(reply.message);
  show('list');
  renderList();
}

// ---------------------------------------------------------------- démarrage

async function init() {
  footer();
  const status = await send({ type: 'status' });
  state.server = status.server;
  if (!status.connected) {
    show('login');
    return;
  }

  // Affichage immédiat du dernier état connu, puis relecture.
  const { last } = await chrome.storage.local.get('last');
  if (last?.chronos) {
    state.chronos = last.chronos;
    state.fetchedAt = last.at;
  }
  show('list');
  renderList();
  await busy(null, async () => { if (await call('GET', 'chronos')) renderList(); });
}

$('#login').addEventListener('click', (event) => busy(event.currentTarget, async () => {
  say('Connexion dans la fenêtre de GAP…');
  const reply = await send({ type: 'login' });
  if (!reply.connected) throw new Error('Connexion non aboutie.');
  state.chronos = reply.chronos || [];
  state.fetchedAt = Date.now();
  state.gapVersion = reply.gap?.version ?? null;
  footer();
  say('Extension connectée à GAP.');
  show('list');
  renderList();
}));

$('#logout').addEventListener('click', () => busy(null, async () => {
  await send({ type: 'logout' });
  state.chronos = [];
  say('Extension déconnectée. Pour couper aussi l\'accès côté GAP : Réglages › Connexions.');
  show('login');
}));

$('#open-gap').addEventListener('click', (event) => {
  event.preventDefault();
  chrome.tabs.create({ url: state.server });
});

$('#add').addEventListener('click', openAdd);
$('#back').addEventListener('click', () => { say(''); show('list'); renderList(); });
$('#crumb-back').addEventListener('click', () => setMode('client'));
$('#search').addEventListener('input', refreshResults);
for (const tab of document.querySelectorAll('.segmented button')) tab.addEventListener('click', () => setMode(tab.dataset.mode));

setInterval(tick, 1000);
init().catch((error) => say(error.message, true));
