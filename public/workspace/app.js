const $ = (selector) => document.querySelector(selector);
const date = new Intl.DateTimeFormat('nl-NL', { dateStyle: 'medium', timeStyle: 'short' });
const price = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' });
const sessionKey = 'nostium-session';

let session = JSON.parse(sessionStorage.getItem(sessionKey) ?? 'null');
let currentView = 'reservations';
let navigation = 0;
let activities = [];
let guests = [];

function employee() {
  return session?.role === 'employee';
}

function message(element, text, error = false) {
  element.textContent = text;
  element.hidden = !text;
  element.dataset.error = error;
}

async function request(path, { method = 'GET', body } = {}) {
  const headers = { Accept: 'application/json' };
  if (session?.token) headers.Authorization = `Bearer ${session.token}`;
  if (body) headers['Content-Type'] = 'application/json';

  const response = await fetch(`/api/${path}`, { method, headers, body: body && JSON.stringify(body) });
  const result = await response.json().catch(() => null);
  if (!response.ok) {
    if (response.status === 401 && session) logout('Je sessie is verlopen. Log opnieuw in.');
    if (response.status === 401 && path === 'login') throw new Error('Controleer je e-mailadres en wachtwoord.');
    if (response.status === 409) throw new Error('Er is al een reservering in dit tijdvak.');
    throw new Error(Object.values(result?.errors ?? {}).flat().join(' ') || result?.message || 'De aanvraag is mislukt.');
  }
  if (!result) throw new Error('De server gaf geen geldig antwoord.');
  return result;
}

async function list(path) {
  const results = [];
  let page = 1;
  let response;
  do {
    response = await request(`${path}?page=${page}`);
    results.push(...response.data);
    page++;
  } while (response.current_page < response.last_page);
  return results;
}

function node(tag, text, className) {
  const element = document.createElement(tag);
  element.textContent = text;
  if (className) element.className = className;
  return element;
}

function renderReservations(reservations) {
  const names = new Map(guests.map((guest) => [guest.uuid, guest.name]));
  const rows = reservations.map((reservation) => {
    const row = document.createElement('tr');
    row.append(node('td', reservation.activity_name));
    if (employee()) row.append(node('td', names.get(reservation.guest_id) ?? 'Onbekende gast'));
    row.append(
      node('td', date.format(new Date(reservation.starts_at))),
      node('td', date.format(new Date(reservation.ends_at))),
      node('td', reservation.people),
    );
    return row;
  });
  $('#guest-heading').hidden = !employee();
  $('#reservation-rows').replaceChildren(...rows);
  $('#reservation-empty').hidden = rows.length > 0;
}

function renderActivities() {
  const cards = activities.map((activity) => {
    const card = node('article', '', 'activity');
    const edit = node('button', 'Bewerken', 'secondary');
    edit.type = 'button';
    edit.addEventListener('click', () => openActivity(activity));
    card.append(
      node('span', activity.active ? 'Actief' : 'Inactief', activity.active ? 'badge' : 'badge inactive'),
      node('h2', activity.name),
    );
    if (activity.description) card.append(node('p', activity.description));
    card.append(
      node('p', `${price.format(activity.price)} · ${activity.duration_minutes} min`),
      node('p', `${activity.min_people}–${activity.max_people} personen`),
      edit,
    );
    return card;
  });
  $('#activity-grid').replaceChildren(...cards);
  $('#activity-empty').hidden = cards.length > 0;
}

async function show(view, notice = '') {
  const visit = ++navigation;
  currentView = view;
  $('#page-title').textContent = view === 'activities' ? 'Activiteiten' : 'Reserveringen';
  $('#add').textContent = view === 'activities' ? 'Nieuwe activiteit' : 'Nieuwe reservering';
  $('#add').hidden = !employee();
  $('#add').disabled = true;
  $('#reservations').hidden = true;
  $('#activities').hidden = true;
  for (const button of document.querySelectorAll('[data-view]')) {
    if (button.dataset.view === view) button.setAttribute('aria-current', 'page');
    else button.removeAttribute('aria-current');
  }
  message($('#status'), 'Bezig met laden…');

  try {
    if (view === 'activities') {
      const loaded = await list('activities');
      if (visit !== navigation) return;
      activities = loaded;
      renderActivities();
    } else {
      const [reservations, loadedActivities, loadedGuests] = await Promise.all([
        list('reservations'),
        employee() ? list('activities') : [],
        employee() ? list('guests') : [],
      ]);
      if (visit !== navigation) return;
      activities = loadedActivities;
      guests = loadedGuests;
      renderReservations(reservations);
    }
    $(`#${view}`).hidden = false;
    $('#add').disabled = view === 'reservations' && (!activities.some(({ active }) => active) || !guests.length);
    message($('#status'), notice);
  } catch (error) {
    if (visit === navigation) message($('#status'), error.message, true);
  }
}

function openWorkspace() {
  $('#login').hidden = true;
  $('#workspace').hidden = false;
  $('#role').textContent = employee() ? 'Medewerker' : 'Gast';
  $('[data-view="activities"]').hidden = !employee();
  show('reservations');
}

function logout(notice = '') {
  navigation++;
  session = null;
  sessionStorage.removeItem(sessionKey);
  for (const dialog of document.querySelectorAll('dialog[open]')) dialog.close();
  $('#workspace').hidden = true;
  $('#login').hidden = false;
  $('#login-form').reset();
  message($('#login-form .error'), notice);
  $('#login-form input').focus();
}

function submit(form, handler) {
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = form.querySelector('button:not([type]), button[type="submit"]');
    const errorBox = form.querySelector('.error');
    button.disabled = true;
    message(errorBox, '');
    try {
      await handler(Object.fromEntries(new FormData(form)));
    } catch (error) {
      message(errorBox, error.message, true);
    } finally {
      button.disabled = false;
    }
  });
}

function fillSelect(select, items) {
  const placeholder = node('option', 'Maak een keuze');
  placeholder.value = '';
  select.replaceChildren(placeholder, ...items.map(({ uuid, name }) => new Option(name, uuid)));
}

function openReservation() {
  const form = $('#reservation-form');
  form.reset();
  fillSelect(form.elements.activity_id, activities.filter(({ active }) => active));
  fillSelect(form.elements.guest_id, guests);
  message(form.querySelector('.error'), '');
  $('#reservation-dialog').showModal();
}

function openActivity(activity = null) {
  const form = $('#activity-form');
  form.reset();
  form.dataset.uuid = activity?.uuid ?? '';
  $('#activity-form-title').textContent = activity ? 'Activiteit bewerken' : 'Nieuwe activiteit';
  if (activity) {
    for (const key of ['name', 'description', 'price', 'duration_minutes', 'min_people', 'max_people']) {
      form.elements[key].value = activity[key] ?? '';
    }
    form.elements.active.checked = activity.active;
  }
  message(form.querySelector('.error'), '');
  $('#activity-dialog').showModal();
}

submit($('#login-form'), async (data) => {
  session = await request('login', { method: 'POST', body: data });
  sessionStorage.setItem(sessionKey, JSON.stringify(session));
  $('#login-form').reset();
  openWorkspace();
});

submit($('#reservation-form'), async (data) => {
  const time = (value) => new Date(value).toISOString().replace(/\.\d{3}Z$/, 'Z');
  await request('reservations', {
    method: 'POST',
    body: { ...data, people: Number(data.people), starts_at: time(data.starts_at), ends_at: time(data.ends_at) },
  });
  $('#reservation-dialog').close();
  await show('reservations', 'De reservering is aangemaakt.');
});

submit($('#activity-form'), async (data) => {
  const uuid = $('#activity-form').dataset.uuid;
  await request(uuid ? `activities/${encodeURIComponent(uuid)}` : 'activities', {
    method: uuid ? 'PATCH' : 'POST',
    body: { ...data, active: $('#activity-form').elements.active.checked },
  });
  $('#activity-dialog').close();
  await show('activities', 'De activiteit is opgeslagen.');
});

for (const button of document.querySelectorAll('[data-view]')) {
  button.addEventListener('click', () => show(button.dataset.view));
}
for (const button of document.querySelectorAll('[data-close]')) {
  button.addEventListener('click', () => button.closest('dialog').close());
}
$('#add').addEventListener('click', () => currentView === 'activities' ? openActivity() : openReservation());
$('#logout').addEventListener('click', () => logout());

if (session) openWorkspace();
