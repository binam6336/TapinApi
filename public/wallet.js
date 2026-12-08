const byId = name => document.getElementById('wallet-' + name);
const form = byId('form');
const profiles = byId('profile');
const editor = byId('body');
const submit = byId('submit');
const newId = byId('new-id');
const reset = byId('reset');
const status = byId('status');
const resultPanel = byId('result');
const creditFailurePanel = byId('credit-failure');
const template = editor.value;
const number = new Intl.NumberFormat('fa-IR');
const timeoutKey = 'tapin-timeout:' + new URL('.', import.meta.url).pathname;
const csrf = document.querySelector('meta[name="csrf-token"]').content;
let loadingDraft = false;
let running = false;
let draftRequest;

function report(element, text, tone = 'muted') {
  element.textContent = text;
  element.className = 'status ' + tone;
}

function refreshControls() {
  const available = Boolean(profiles.value) && !loadingDraft && !running;
  submit.disabled = newId.disabled = reset.disabled = editor.disabled = !available;
  if (profiles.options.length) profiles.disabled = running || !profiles.value;
}

async function request(url, input, signal) {
  const headers = { Accept: 'application/json' };
  const options = { headers, signal };
  if (input !== undefined) {
    Object.assign(headers, { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf });
    Object.assign(options, { method: 'POST', body: JSON.stringify(input) });
  }
  const response = await fetch(url, options);
  const data = await response.json().catch(() => null);
  if (!response.ok || !data) {
    const error = new Error(data?.error ?? (response.status === 419
      ? 'نشست به پایان رسید. صفحه را تازه کنید.' : 'درخواست انجام نشد. HTTP ' + response.status));
    error.balanceFailure = data?.balanceFailure;
    throw error;
  }
  return data;
}

function payload() {
  let fields;
  try { fields = JSON.parse(editor.value); } catch { throw new Error('بدنهٔ درخواست باید JSON معتبر باشد.'); }
  if (!fields || typeof fields !== 'object' || Array.isArray(fields)) {
    throw new Error('بدنهٔ درخواست باید یک شیء JSON باشد.');
  }
  return fields;
}

function assignId(fields) {
  fields.manual_id = Array.from(crypto.getRandomValues(new Uint8Array(16)),
    byte => byte.toString(16).padStart(2, '0')).join('');
  editor.value = JSON.stringify(fields, null, 2);
}

function timeoutSeconds() {
  try {
    const saved = Number(localStorage.getItem(timeoutKey));
    if (Number.isInteger(saved) && saved >= 1 && saved <= 60) return saved;
  } catch {
    // Use the default when browser storage is unavailable.
  }
  return 18;
}

async function loadDraft() {
  draftRequest?.abort();
  const controller = new AbortController();
  draftRequest = controller;
  loadingDraft = true;
  refreshControls();
  report(status, 'در حال خواندن پیش‌نویس ثبت سفارش…');
  editor.value = template;
  resultPanel.hidden = creditFailurePanel.hidden = true;
  try {
    const drafts = await request(new URL('./api/post/drafts', import.meta.url),
      { operation: 'load', profileId: Number(profiles.value) },
      AbortSignal.any([controller.signal, AbortSignal.timeout(10000)]));
    if (!controller.signal.aborted && typeof drafts.register === 'string') editor.value = drafts.register;
    if (!controller.signal.aborted) report(status, '');
  } catch {
    if (!controller.signal.aborted) report(status, 'پیش‌نویس خوانده نشد. نمونهٔ پیش‌فرض آماده است.', 'error');
  } finally {
    if (draftRequest === controller) {
      loadingDraft = false;
      refreshControls();
    }
  }
}

function formatResponse(body) {
  if (!body) return '';
  try { return JSON.stringify(JSON.parse(body), null, 2); } catch { return body; }
}

function showBalanceFailure(failure) {
  creditFailurePanel.hidden = !failure;
  if (!failure) return;
  byId('credit-title').textContent = failure.stage === 'before'
    ? 'پاسخ اندپوینت موجودی قبل از ثبت' : 'پاسخ اندپوینت موجودی بعد از ثبت';
  const http = byId('credit-http');
  http.hidden = !failure.response;
  if (failure.response) http.textContent = 'HTTP ' + failure.response.status;
  byId('credit-response').textContent = formatResponse(failure.response?.body)
    || (failure.response ? 'پاسخ اندپوینت بدنه‌ای نداشت.' : 'پاسخ HTTP از اندپوینت موجودی دریافت نشد.');
}

function showResult(data) {
  for (const field of ['before', 'cost', 'after', 'deducted']) {
    byId(field).textContent = Number.isSafeInteger(data[field]) ? number.format(data[field]) + ' ریال' : 'در دسترس نیست';
  }
  const balanceMessage = data.balanceError ?? (data.deducted < 0 ? 'موجودی پس از درخواست افزایش یافته است.' : '');
  report(byId('balance-status'), balanceMessage, data.balanceError ? 'error' : 'muted');
  byId('manual-id').textContent = data.manualId;
  const http = byId('http');
  http.hidden = !data.order;
  if (data.order) http.textContent = 'HTTP ' + data.order.status + ' · ' + number.format(data.order.ms) + ' ms';
  byId('response').textContent = formatResponse(data.order?.body) || 'متن پاسخی از ثبت سفارش دریافت نشد.';
  showBalanceFailure(data.balanceFailure);
  report(status, data.orderError ?? 'پاسخ موفق ثبت سفارش دریافت شد.', data.orderError ? 'error' : 'ok');
  resultPanel.hidden = false;
}

form.addEventListener('submit', async event => {
  event.preventDefault();
  if (submit.disabled) return;
  let fields;
  try { fields = payload(); } catch (error) {
    report(status, error.message, 'error');
    return;
  }
  if (!window.confirm('این درخواست یک سفارش واقعی در تاپین ثبت می‌کند. ادامه می‌دهید؟')) return;
  if (fields.manual_id == null || fields.manual_id === '') assignId(fields);
  running = true;
  refreshControls();
  resultPanel.hidden = creditFailurePanel.hidden = true;
  report(status, 'در حال خواندن موجودی، ثبت سفارش و دریافت موجودی جدید…');
  const timeout = timeoutSeconds();
  try {
    showResult(await request(form.dataset.run, {
      profileId: Number(profiles.value), body: editor.value, timeout,
    }, AbortSignal.timeout((timeout * 3 + 8) * 1000)));
  } catch (error) {
    const text = error.name === 'TimeoutError' || error instanceof TypeError
      ? 'پاسخ کامل از سرور نرسید. پیش از ارسال دوباره، سفارش را با همان شناسهٔ دستی بررسی کنید.'
      : error.message;
    report(status, text, 'error');
    showBalanceFailure(error.balanceFailure);
  } finally {
    running = false;
    refreshControls();
  }
});

profiles.addEventListener('change', () => void loadDraft());
reset.addEventListener('click', () => {
  editor.value = template;
  report(status, '');
});
newId.addEventListener('click', () => {
  try {
    assignId(payload());
    resultPanel.hidden = creditFailurePanel.hidden = true;
    report(status, 'شناسهٔ جدید در JSON قرار گرفت.');
  } catch (error) {
    report(status, error.message, 'error');
  }
});

async function loadProfiles() {
  try {
    const list = await request(new URL('./api/post/profiles', import.meta.url), undefined, AbortSignal.timeout(10000));
    profiles.replaceChildren(...list.map(profile => new Option(profile.name, profile.id)));
    if (list.length) {
      await loadDraft();
    } else {
      profiles.add(new Option('اتصال ذخیره‌شده‌ای برای پست وجود ندارد.', ''));
      report(status, 'ابتدا در صفحهٔ تست پست یک اتصال ذخیره کنید.');
    }
  } catch (error) {
    profiles.replaceChildren(new Option('فهرست اتصال‌ها در دسترس نیست.', ''));
    report(status, error.message, 'error');
  } finally {
    refreshControls();
  }
}
refreshControls();
void loadProfiles();
