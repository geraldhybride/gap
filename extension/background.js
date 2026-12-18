// GAP — Chronos (0.8.0) : service worker de l'extension.
// Seul endroit qui parle à GAP : connexion OAuth (PKCE, chrome.identity), jetons, appels à l'API /api/extension et
// pastille de l'icône. La fenêtre de l'extension (popup.js) passe par lui, ce qui évite deux renouvellements de jeton
// en même temps (GAP en délivre un nouveau à chaque fois et invalide l'ancien).

const CLIENT_ID = '5abb6b46-4f73-4da8-a9d0-f1ea8ba36690';
const DEFAULT_SERVER = 'https://g.hybride.app';
const SCOPE = 'chrono';
const ALARM = 'gap-chronos';

// ---------------------------------------------------------------- réglages et jetons

async function server() {
  const { server } = await chrome.storage.local.get('server');
  return (server || DEFAULT_SERVER).replace(/\/+$/, '');
}

async function tokens() {
  const { tokens } = await chrome.storage.local.get('tokens');
  return tokens || null;
}

async function saveTokens(json) {
  const value = {
    access: json.access_token,
    refresh: json.refresh_token,
    expiresAt: Date.now() + (Number(json.expires_in) || 3600) * 1000,
  };
  await chrome.storage.local.set({ tokens: value });
  return value;
}

async function forget() {
  await chrome.storage.local.remove(['tokens', 'last']);
  await badge([]);
}

// ---------------------------------------------------------------- OAuth (code + PKCE)

function base64url(bytes) {
  return btoa(String.fromCharCode(...new Uint8Array(bytes))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function randomString(length = 64) {
  return base64url(crypto.getRandomValues(new Uint8Array(length))).slice(0, length);
}

async function tokenRequest(params) {
  const response = await fetch((await server()) + '/oauth/token', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
    body: new URLSearchParams({ client_id: CLIENT_ID, ...params }),
  });
  const json = await response.json().catch(() => ({}));
  if (!response.ok) {
    const error = new Error(json.error_description || json.message || 'GAP a refusé la connexion (' + response.status + ').');
    error.status = response.status;
    throw error;
  }
  return json;
}

async function login() {
  const redirectUri = chrome.identity.getRedirectURL();
  const verifier = randomString(64);
  const challenge = base64url(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(verifier)));
  const state = randomString(24);
  const url = (await server()) + '/oauth/authorize?' + new URLSearchParams({
    response_type: 'code', client_id: CLIENT_ID, redirect_uri: redirectUri, scope: SCOPE, state,
    code_challenge: challenge, code_challenge_method: 'S256',
  });

  const result = await chrome.identity.launchWebAuthFlow({ url, interactive: true });
  const params = new URL(result).searchParams;
  if (params.get('error')) {
    throw new Error(params.get('error') === 'access_denied' ? 'Connexion refusée.' : (params.get('error_description') || params.get('error')));
  }
  if (params.get('state') !== state || !params.get('code')) {
    throw new Error('Réponse de GAP inattendue : recommencez.');
  }

  await saveTokens(await tokenRequest({ grant_type: 'authorization_code', redirect_uri: redirectUri, code: params.get('code'), code_verifier: verifier }));
}

let renewing = null;

/** Jeton d'accès valable, renouvelé si besoin (un seul renouvellement à la fois). */
async function accessToken(force = false) {
  const current = await tokens();
  if (!current) return null;
  if (!force && current.expiresAt - Date.now() > 60_000) return current.access;

  renewing ??= tokenRequest({ grant_type: 'refresh_token', refresh_token: current.refresh, scope: SCOPE })
    .then(saveTokens)
    .then((t) => t.access)
    .catch(async (error) => {
      if (error.status === 400 || error.status === 401) {
        await forget(); // renouvellement expiré (30 jours sans usage) ou connexion coupée dans GAP
        return null;
      }
      throw error;
    })
    .finally(() => { renewing = null; });

  return renewing;
}

// ---------------------------------------------------------------- API

class GapError extends Error {}

async function api(method, path, body) {
  let token = await accessToken();
  if (!token) return { connected: false };

  const call = async (bearer) => fetch((await server()) + '/api/extension/' + path, {
    method,
    headers: { Authorization: 'Bearer ' + bearer, Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });

  let response = await call(token);
  if (response.status === 401) {
    token = await accessToken(true);
    if (!token) return { connected: false };
    response = await call(token);
  }

  const json = await response.json().catch(() => ({}));
  if (response.status === 401) {
    await forget();
    return { connected: false };
  }
  if (!response.ok) {
    const first = json.errors ? Object.values(json.errors)[0]?.[0] : null;
    throw new GapError(first || json.message || messageFor(response.status));
  }
  if (Array.isArray(json.chronos)) {
    await chrome.storage.local.set({ last: { chronos: json.chronos, at: Date.now() } });
    await badge(json.chronos);
  }

  return { connected: true, ...json };
}

function messageFor(status) {
  if (status === 403) return 'Accès refusé par GAP (compte, connexion coupée, ou connexion hors de France).';
  if (status === 404) return 'Introuvable : ce chrono est peut-être déjà arrêté.';
  if (status === 429) return 'Trop d\'appels : réessayez dans une minute.';
  if (status >= 500) return 'GAP ne répond pas correctement (' + status + ').';
  return 'Erreur ' + status + '.';
}

// ---------------------------------------------------------------- pastille de l'icône

async function badge(chronos) {
  const running = chronos.filter((c) => !c.en_pause).length;
  const forgotten = chronos.some((c) => c.oublie);
  const text = running ? String(running) : (chronos.length ? '❚❚' : '');
  await chrome.action.setBadgeText({ text });
  await chrome.action.setBadgeBackgroundColor({ color: forgotten ? '#dc2626' : (running ? '#a21968' : '#6b7280') });
  if (chrome.action.setBadgeTextColor) await chrome.action.setBadgeTextColor({ color: '#ffffff' });
  await chrome.action.setTitle({
    title: chronos.length
      ? 'GAP — ' + running + ' en marche' + (chronos.length - running ? ', ' + (chronos.length - running) + ' en pause' : '') + (forgotten ? ' (chrono oublié ?)' : '')
      : 'GAP — Chronos',
  });
}

async function poll() {
  try {
    await api('GET', 'chronos');
  } catch {
    // hors ligne ou GAP indisponible : la pastille garde son dernier état
  }
}

// ---------------------------------------------------------------- événements

chrome.runtime.onInstalled.addListener(() => { chrome.alarms.create(ALARM, { periodInMinutes: 1 }); poll(); });
chrome.runtime.onStartup.addListener(() => { chrome.alarms.create(ALARM, { periodInMinutes: 1 }); poll(); });
chrome.alarms.onAlarm.addListener((alarm) => { if (alarm.name === ALARM) poll(); });

chrome.runtime.onMessage.addListener((message, sender, reply) => {
  if (sender.id !== chrome.runtime.id) return false;

  const run = async () => {
    switch (message?.type) {
      case 'status': return { connected: !!(await tokens()), server: await server() };
      case 'login': await login(); return api('GET', 'chronos');
      case 'logout': await forget(); return { connected: false };
      case 'api': return api(message.method || 'GET', message.path, message.body);
      case 'server': {
        const value = String(message.server || '').trim().replace(/\/+$/, '');
        if (value && !/^https:\/\/|^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/.test(value)) {
          throw new Error('Adresse en https:// (ou http://localhost pour un essai).');
        }
        await chrome.storage.local.set({ server: value || DEFAULT_SERVER });
        await forget(); // autre serveur : autre connexion
        return { connected: false, server: await server() };
      }
      default: throw new Error('Demande inconnue.');
    }
  };

  run().then(
    (result) => reply({ ok: true, ...result }),
    (error) => reply({ ok: false, error: error?.message || String(error) }),
  );
  return true; // réponse asynchrone
});
