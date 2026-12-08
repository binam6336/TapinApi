const root = document.getElementById('assistant');
const byId = id => document.getElementById('assistant-' + id);
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const storageKey = 'tapin-assistant:' + new URL(root.dataset.chat).pathname + ':' + csrf;
const chatForm = byId('form');
const message = byId('message');
const thread = byId('thread');
const welcome = byId('welcome');
const send = byId('send');
const fileInput = byId('file');
const attachButton = byId('attach');
const fileChip = byId('file-chip');
const fileName = byId('file-name');
const clearFile = byId('clear-file');
const newChat = byId('new');
const chatStatus = byId('status');
const search = byId('search');
const entries = byId('entries');
const more = byId('more');
const libraryStatus = byId('library-status');
const libraryDialog = byId('library-dialog');
const entryDialog = byId('entry-dialog');
const entryForm = byId('entry-form');
const entryStatus = byId('entry-status');
const rulesDialog = byId('rules-dialog');
const rulesForm = byId('rules-form');
const rulesStatus = byId('rules-status');
const number = new Intl.NumberFormat('fa-IR');
let history = [];
let attachment = null;
let before = null;
let searchTimer;
let listing;
let openedEntry;
let opening;

function element(tag, text = '', className = '') {
  const item = document.createElement(tag);
  item.textContent = text;
  if (className) item.className = className;
  return item;
}

function status(target, text = '', error = false) {
  target.textContent = text;
  target.classList.toggle('error', error);
}

async function request(url, { method = 'GET', body, signal } = {}) {
  const headers = { Accept: 'application/json' };
  const options = { method, headers, signal };
  if (method !== 'GET') headers['X-CSRF-TOKEN'] = csrf;
  if (body instanceof FormData) {
    options.body = body;
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(body);
  }
  const response = await fetch(url, options);
  const data = await response.json().catch(() => null);
  if (!response.ok || !data) {
    throw new Error(data?.error || (response.status === 413 ? 'حجم فایل از حد مجاز بیشتر است.' : response.status === 419
      ? 'نشست به پایان رسید. صفحه را دوباره بارگذاری کنید.'
      : 'درخواست انجام نشد. دوباره تلاش کنید.'));
  }
  return data;
}

function drawTurn(role, content, sources = []) {
  const turn = element('article', '', 'assistant-turn');
  turn.dataset.role = role;
  turn.setAttribute('aria-label', role === 'user' ? 'پیام شما' : 'پاسخ دستیار');
  if (content.length > 2400) {
    const details = element('details');
    details.append(element('summary', 'نمایش متن کامل'), element('p', content));
    turn.append(details);
  } else {
    turn.append(element('p', content));
  }
  if (sources.length) {
    const list = element('div', '', 'assistant-source-list');
    for (const source of sources) {
      const button = element('button', source.title);
      button.type = 'button';
      button.addEventListener('click', () => void openEntry(source.id));
      list.append(button);
    }
    turn.append(list);
  }
  thread.append(turn);
  welcome.hidden = true;
  thread.scrollTop = thread.scrollHeight;
  return turn;
}

function persist() {
  try { sessionStorage.setItem(storageKey, JSON.stringify({ history, attachment })); }
  catch { /* The current conversation stays available in memory. */ }
}

try {
  const saved = JSON.parse(sessionStorage.getItem(storageKey) || '[]');
  history = (Array.isArray(saved) ? saved : saved.history ?? []).slice(-8);
  attachment = saved.attachment ?? null;
  for (const turn of history) drawTurn(turn.role, turn.content, turn.sources);
} catch { history = []; }

function renderFile() {
  const file = fileInput.files[0];
  fileChip.hidden = !file && !attachment;
  fileName.textContent = file?.name ?? (attachment ? 'پیوست گفتگو: ' + attachment.name : '');
}
renderFile();
attachButton.addEventListener('click', () => fileInput.click());
fileInput.addEventListener('change', () => {
  if (fileInput.files[0]?.size > 2 * 1024 * 1024) {
    fileInput.value = '';
    status(chatStatus, 'حداکثر حجم فایل ۲ مگابایت است.', true);
  } else {
    status(chatStatus);
  }
  renderFile();
});
clearFile.addEventListener('click', () => {
  fileInput.value = '';
  attachment = null;
  persist();
  renderFile();
});

newChat.addEventListener('click', () => {
  history = [];
  attachment = null;
  fileInput.value = '';
  persist();
  renderFile();
  thread.replaceChildren();
  welcome.hidden = false;
  status(chatStatus);
  message.value = '';
  message.focus();
});

message.addEventListener('keydown', event => {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault();
    if (!send.disabled) chatForm.requestSubmit();
  }
});

chatForm.addEventListener('submit', async event => {
  event.preventDefault();
  const text = message.value.trim();
  const file = fileInput.files[0];
  if ((!text && !file) || send.disabled) return;
  const display = file ? [text, 'پیوست: ' + file.name].filter(Boolean).join('\n') : text;
  const userTurn = drawTurn('user', display);
  message.value = '';
  send.disabled = newChat.disabled = attachButton.disabled = clearFile.disabled = true;
  status(chatStatus, file ? 'در حال خواندن پیوست…' : 'در حال آماده‌کردن پاسخ…');
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), Number(root.dataset.chatTimeout) * 1000);
  try {
    const turns = history.map(({role, content}) => ({role, content}));
    let body;
    if (file) {
      body = new FormData();
      body.append('message', text);
      body.append('history', JSON.stringify(turns));
      body.append('attachment', file);
    } else {
      body = { message: text, history: turns };
      if (attachment) body.attachment_token = attachment.token;
    }
    const result = await request(root.dataset.chat, { method: 'POST', body, signal: controller.signal });
    if (result.attachment) {
      attachment = result.attachment;
      fileInput.value = '';
      renderFile();
    }
    drawTurn('assistant', result.answer, result.sources);
    history.push({role: 'user', content: display.slice(0, 3000)}, {
      role: 'assistant', content: result.answer.slice(0, 3000), sources: result.sources
    });
    history = history.slice(-8);
    persist();
    status(chatStatus, result.updated ? 'اصلاحیه در دانشنامه ثبت شد.'
      : result.saved ? number.format(result.saved) + ' رکورد ذخیره شد.' : '');
    if (libraryDialog.open && (result.saved || result.updated)) void loadEntries();
  } catch (error) {
    userTurn.remove();
    welcome.hidden = history.length !== 0;
    if (!message.value.trim()) message.value = text;
    status(chatStatus, controller.signal.aborted
      ? 'زمان انتظار برای پاسخ تمام شد. می‌توانید پیام را دوباره بفرستید.' : error.message, true);
  } finally {
    clearTimeout(timeout);
    send.disabled = newChat.disabled = attachButton.disabled = clearFile.disabled = false;
    message.focus();
  }
});

async function loadEntries(append = false) {
  listing?.abort();
  const controller = new AbortController();
  listing = controller;
  const url = new URL(root.dataset.knowledge);
  const query = search.value.trim();
  if (query) url.searchParams.set('q', query);
  if (append && before) url.searchParams.set('before', before);
  more.disabled = true;
  status(libraryStatus, 'در حال دریافت…');
  try {
    const response = await request(url, { signal: controller.signal });
    if (listing !== controller) return;
    if (!append) entries.replaceChildren();
    const fragment = document.createDocumentFragment();
    for (const entry of response.entries) {
      const button = element('button', '', 'assistant-entry-button');
      button.type = 'button';
      button.append(element('strong', entry.title), element('span', entry.preview));
      button.addEventListener('click', () => void openEntry(entry.id));
      fragment.append(button);
    }
    entries.append(fragment);
    before = response.before;
    more.hidden = !before;
    status(libraryStatus, entries.childElementCount ? '' : query ? 'رکوردی پیدا نشد.' : 'هنوز رکوردی ذخیره نشده است.');
  } catch (error) {
    if (error.name !== 'AbortError' && listing === controller) status(libraryStatus, error.message, true);
  } finally {
    if (listing === controller) more.disabled = false;
  }
}
search.addEventListener('input', () => {
  clearTimeout(searchTimer);
  more.hidden = true;
  searchTimer = setTimeout(() => void loadEntries(), 220);
});
more.addEventListener('click', () => void loadEntries(true));
byId('library').addEventListener('click', event => {
  event.currentTarget.closest('details').open = false;
  libraryDialog.showModal();
  void loadEntries();
});

async function openEntry(id) {
  opening?.abort();
  const controller = new AbortController();
  opening = controller;
  try {
    const result = await request(root.dataset.knowledge + '/' + id, { signal: controller.signal });
    if (opening !== controller) return;
    openedEntry = id;
    entryForm.elements.title.value = result.title;
    entryForm.elements.body.value = result.body;
    status(entryStatus);
    if (!entryDialog.open) entryDialog.showModal();
  } catch (error) {
    if (error.name !== 'AbortError') status(libraryDialog.open ? libraryStatus : chatStatus, error.message, true);
  }
}

async function changeEntry(method, body) {
  const controls = [...entryForm.querySelectorAll('button')];
  controls.forEach(button => { button.disabled = true; });
  try {
    await request(root.dataset.knowledge + '/' + openedEntry, { method, body });
    entryDialog.close();
    if (libraryDialog.open) void loadEntries();
  } catch (error) {
    status(entryStatus, error.message, true);
  } finally {
    controls.forEach(button => { button.disabled = false; });
  }
}
entryForm.addEventListener('submit', event => {
  event.preventDefault();
  void changeEntry('PATCH', Object.fromEntries(new FormData(entryForm)));
});
byId('delete').addEventListener('click', () => {
  if (window.confirm('این رکورد و پرسش‌وپاسخ‌های خودکار وابسته به آن حذف شوند؟')) void changeEntry('DELETE');
});

byId('rules').addEventListener('click', async event => {
  const button = event.currentTarget;
  button.closest('details').open = false;
  button.disabled = true;
  try {
    const rules = await request(root.dataset.rules);
    rulesForm.elements.instructions.value = rules.instructions;
    rulesForm.elements.auto_learn.checked = rules.auto_learn;
    rulesForm.elements.auto_correct.checked = rules.auto_correct;
    status(rulesStatus);
    rulesDialog.showModal();
  } catch (error) {
    status(chatStatus, error.message, true);
  } finally {
    button.disabled = false;
  }
});
rulesForm.addEventListener('submit', async event => {
  event.preventDefault();
  const button = event.submitter;
  button.disabled = true;
  try {
    const { instructions, auto_learn, auto_correct } = rulesForm.elements;
    await request(root.dataset.rules, { method: 'PUT', body: {
      instructions: instructions.value, auto_learn: auto_learn.checked, auto_correct: auto_correct.checked
    }});
    rulesDialog.close();
  } catch (error) {
    status(rulesStatus, error.message, true);
  } finally {
    button.disabled = false;
  }
});
