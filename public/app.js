const section = document.body.dataset.section;
const catalog = section !== 'postal' ? null
  : await fetch(new URL('./catalog.json', import.meta.url)).then(response => response.json());

const services = {
  mixin: { title: 'میکسین', description: 'سفارش‌های فروشگاه را دریافت، بررسی و ثبت کنید.', icon: 'M', color: 'var(--mixin-brand)', foreground: 'var(--mixin-foreground)', fields: ['site', 'token'] },
  woo: { title: 'ووکامرس', description: 'سطح دسترسی کلید فروشگاه را بررسی کنید و آخرین سفارش‌ها را ببینید.', icon: 'W', color: '#bda9ff', fields: ['site', 'key', 'secret'] },
  post: { title: 'پست', description: 'درخواست‌های فروشگاه، سفارش، رهگیری و چاپ را بررسی کنید.', graphic: 'post.svg', color: '#f2c879', fields: ['auth', 'shop_id', 'order_id', 'order_uuid', 'task_id'] },
  tipax: { title: 'تیپاکس', description: 'استعلام قیمت، سفارش‌ها و وضعیت مرسوله‌های تیپاکس را بررسی کنید.', graphic: 'tipax.svg', color: '#f5a99e', fields: ['auth', 'shop_id', 'order_uuid', 'hash'] },
  rail: { title: 'قطاربار', description: 'وب‌سرویس‌های سفارش و رهگیری قطاربار را بررسی کنید.', graphic: 'rail.svg', color: '#89ddcd', fields: ['auth', 'shop_id', 'order_uuid', 'hash'] }
};
const labels = { token: 'توکن میکسین', site: 'آدرس فروشگاه', key: 'کلید دسترسی', secret: 'رمز کلید', auth: 'توکن Authorization',
  shop_id: 'شناسه فروشگاه · shop_id', order_id: 'شناسه سفارش · order_id', order_uuid: 'شناسه سفارش · order_uuid',
  task_id: 'شناسه کار · task_id', hash: 'شناسه چاپ · hash' };
const placeholders = { site: 'https://shop.example.com', key: 'ck_…', secret: 'cs_…', auth: 'jwt …' };
const number = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 8 });
const byId = id => document.getElementById(id);

const servicePermissions = JSON.parse((byId('nav') ?? byId('settings-connections'))?.dataset.services ?? '{}');

function node(tag, text = '', className = '') {
  const element = document.createElement(tag);
  element.textContent = text;
  element.className = className;
  return element;
}
function serviceIcon(config, className = '') {
  const icon = node('span', config.icon ?? '', className);
  icon.setAttribute('aria-hidden', 'true');
  if (config.graphic) {
    const graphic = node('img', '', 'service-graphic');
    graphic.alt = '';
    graphic.src = new URL(config.graphic, import.meta.url).href;
    icon.append(graphic);
  }
  return icon;
}
function button(text, callback, className = '') {
  const element = node('button', text, className);
  element.type = 'button';
  element.addEventListener('click', callback);
  return element;
}
function field(text, control) {
  const label = node('label', text);
  label.append(control);
  return label;
}
function status(text = '') {
  const element = node('p', text, 'status muted');
  element.role = 'status';
  return element;
}
function report(element, text, state = 'muted') {
  element.textContent = text;
  element.className = 'status ' + state;
}
function facts(pairs) {
  const list = node('dl');
  for (const [name, value] of pairs) {
    const group = node('div');
    const description = node('dd');
    description.append(node('bdi', value ?? '—'));
    group.append(node('dt', name), description);
    list.append(group);
  }
  return list;
}
const timeoutKey = 'tapin-timeout:' + new URL('.', import.meta.url).pathname;
let requestTimeout = 18;
let configuredRequestTimeout;
try {
  const saved = Number(localStorage.getItem(timeoutKey));
  if (Number.isInteger(saved) && saved >= 1 && saved <= 60) {
    configuredRequestTimeout = requestTimeout = saved;
  }
} catch {
  // Settings can still be used until the page closes when storage is unavailable.
}

async function api(service, action, input, signal) {
  const response = await fetch(new URL('./api/' + service + '/' + action, import.meta.url), input == null ? {} : {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(input), signal
  });
  let result;
  try {
    result = await response.json();
  } catch (error) {
    if (response.ok || error.name === 'TimeoutError' || error.name === 'AbortError') throw error;
  }
  if (!response.ok) {
    const error = new Error(result?.error ?? 'درخواست ناموفق بود. HTTP ' + response.status);
    error.status = response.status;
    error.responseBody = result?.upstream?.body ?? (result ? JSON.stringify(result, null, 2) : null);
    throw error;
  }
  return result;
}

async function sendTest(service, action, input, timeout) {
  // Allow the server time to return its timeout response and any partial results.
  const signal = AbortSignal.timeout((timeout + 2) * 1000);
  try {
    return await api(service, action, { ...input, timeout }, signal);
  } catch (error) {
    if (signal.aborted) {
      const timeoutError = new Error('زمان پاسخ سرویس تمام شد.');
      timeoutError.status = 504;
      throw timeoutError;
    }
    throw error;
  }
}

function requestTelemetry() {
  const element = node('span', '', 'request-telemetry');
  const state = node('span', '', 'request-state');
  state.role = 'status';
  const timing = node('span', '', 'request-time');
  const track = node('span', '', 'request-track');
  track.setAttribute('aria-hidden', 'true');
  timing.title = 'زمان پاسخ درخواست HTTP';
  element.append(state, timing, track);
  element.hidden = true;
  let started;
  let timer;

  return {
    element,
    start(timeout) {
      clearInterval(timer);
      started = performance.now();
      element.hidden = false;
      element.dataset.state = 'pending';
      state.textContent = 'در حال ارسال';
      const seconds = new Intl.NumberFormat('fa-IR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
      const tick = () => {
        timing.textContent = seconds.format((performance.now() - started) / 1000) + ' / ' + number.format(timeout) + ' ث';
      };
      tick();
      timer = setInterval(tick, 100);
    },
    finish(label, kind, ms = performance.now() - started) {
      clearInterval(timer);
      element.dataset.state = kind;
      state.textContent = label;
      timing.textContent = number.format(Math.round(ms)) + ' میلی‌ثانیه';
    },
    fail(error) {
      this.finish(error.status === 504 ? 'پایان زمان انتظار' : 'خطا', 'error');
    },
    clear() {
      clearInterval(timer);
      element.hidden = true;
    }
  };
}

function sortableProfiles(choices, move) {
  let drag;
  let highlighted;

  function highlight(target) {
    highlighted?.classList.remove('profile-drop-target');
    highlighted = target;
    highlighted?.classList.add('profile-drop-target');
  }
  function stop() {
    drag?.card.classList.remove('profile-dragging');
    highlight(null);
    drag = undefined;
  }
  function targetAt(element) {
    const target = element?.closest('[data-profile-id]');
    return target && choices.contains(target) && target !== drag?.card ? target : null;
  }
  function commit(target, focus = false) {
    const source = drag?.card;
    stop();
    if (source && target) void move(Number(source.dataset.profileId), Number(target.dataset.profileId), focus);
  }

  choices.addEventListener('dragover', event => {
    if (!drag || drag.pointer != null) return;
    const target = targetAt(event.target);
    if (target) {
      event.preventDefault();
      event.dataTransfer.dropEffect = 'move';
    }
    highlight(target);
  });
  choices.addEventListener('drop', event => {
    if (!drag || drag.pointer != null) return;
    event.preventDefault();
    commit(targetAt(event.target));
  });

  return function sortable(card, handle, id) {
    card.draggable = true;
    card.addEventListener('dragstart', event => {
      if (drag || handle.disabled || handle.matches(':disabled')) {
        event.preventDefault();
        return;
      }
      drag = { card };
      event.dataTransfer.setData('text/plain', String(id));
      event.dataTransfer.effectAllowed = 'move';
      card.classList.add('profile-dragging');
    });
    card.addEventListener('dragend', stop);

    handle.addEventListener('pointerdown', event => {
      if (event.button !== 0 || !event.isPrimary || drag) return;
      event.preventDefault();
      handle.setPointerCapture(event.pointerId);
      drag = { card, pointer: event.pointerId };
      card.classList.add('profile-dragging');
    });
    handle.addEventListener('pointermove', event => {
      if (drag?.pointer !== event.pointerId) return;
      highlight(targetAt(document.elementFromPoint(event.clientX, event.clientY)));
    });
    handle.addEventListener('pointerup', event => {
      if (drag?.pointer !== event.pointerId) return;
      commit(targetAt(document.elementFromPoint(event.clientX, event.clientY)));
    });
    handle.addEventListener('lostpointercapture', event => {
      if (drag?.pointer === event.pointerId) stop();
    });

    handle.addEventListener('keydown', event => {
      const directions = { ArrowUp: -1, ArrowRight: -1, ArrowDown: 1, ArrowLeft: 1 };
      const delta = directions[event.key];
      if (!delta) return;
      event.preventDefault();
      const target = delta < 0 ? card.previousElementSibling : card.nextElementSibling;
      if (target?.dataset.profileId) void move(id, Number(target.dataset.profileId), true);
    });
  };
}

function connectionEditor(service, onSave, onTemporary, onRemove) {
  const access = servicePermissions[service];
  const dialog = node('dialog', '', 'connection-dialog');
  const title = node('h2');
  title.id = 'connection-editor-title-' + service;
  dialog.setAttribute('aria-labelledby', title.id);
  const close = button('بستن', () => dialog.close());
  const header = node('div', '', 'topline');
  header.append(title, close);
  const form = node('form');
  form.autocomplete = 'off';
  const group = node('fieldset');
  const fields = node('div', '', 'fields');
  const help = status();
  const message = status();
  const name = node('input');
  Object.assign(name, { maxLength: 80, placeholder: 'برای نمونه، فروشگاه اصلی' });
  const nameField = field('نام اتصال برای ذخیره', name);
  fields.append(nameField);
  const secrets = new Set(['auth', 'key', 'secret', 'hash', 'token']);
  const inputs = {};
  for (const key of services[service].fields) {
    const input = node('input');
    input.type = secrets.has(key) ? 'password' : key === 'site' ? 'url' : 'text';
    input.autocomplete = secrets.has(key) ? 'new-password' : 'off';
    input.dir = 'ltr';
    input.maxLength = 4096;
    input.placeholder = placeholders[key] ?? '';
    inputs[key] = input;
    const control = field(labels[key], input);
    if (key === 'site') control.className = 'full';
    fields.append(control);
  }
  let profile;
  let original = {};
  let loaded = false;
  function values() {
    const changed = {};
    for (const [key, input] of Object.entries(inputs)) {
      const value = input.value.trim();
      if (profile && secrets.has(key) && !value) continue;
      if (value !== (original[key] ?? '')) changed[key] = value;
    }
    return changed;
  }
  async function save() {
    if (saveButton.hidden || !loaded || group.disabled || !form.reportValidity()) return;
    if (!name.value.trim()) {
      report(message, 'نام اتصال را وارد کنید.', 'error');
      name.focus();
      return;
    }
    await work(async () => {
      await onSave({ profileId: profile?.id ?? null, name: name.value, values: values() });
      dialog.close();
    });
  }
  async function work(operation) {
    group.disabled = true;
    close.disabled = true;
    report(message, '');
    try { await operation(); }
    catch (error) { report(message, error.message, 'error'); }
    finally { group.disabled = false; close.disabled = false; }
  }
  const saveButton = button('ذخیره اتصال', () => void save(), 'primary');
  const temporary = button('تست بدون ذخیره', () => {
    if (!form.reportValidity()) return;
    onTemporary(values());
    dialog.close();
  });
  const remove = button('حذف اتصال', () => {
    if (!profile || !window.confirm('این اتصال از دیتابیس حذف شود؟')) return;
    void work(async () => {
      await onRemove(profile.id);
      dialog.close();
    });
  }, 'danger');
  const actions = node('div', '', 'actions');
  actions.append(saveButton, temporary, remove);
  group.append(fields, actions);
  form.append(group);
  dialog.append(header, help, form, message);
  form.addEventListener('submit', event => {
    event.preventDefault();
    void save();
  });
  dialog.addEventListener('cancel', event => { if (group.disabled) event.preventDefault(); });
  dialog.addEventListener('close', () => { if (!dialog.open) form.reset(); });

  return {
    dialog,
    async open(selected, temporaryValues) {
      profile = selected;
      original = {};
      loaded = !profile;
      saveButton.disabled = !loaded;
      form.reset();
      title.textContent = profile ? 'ویرایش اتصال' : access.create ? 'افزودن اتصال' : 'اتصال موقت';
      saveButton.textContent = profile ? 'به‌روزرسانی اتصال' : 'ذخیره اتصال';
      saveButton.hidden = nameField.hidden = !(profile ? access.edit : access.create);
      remove.hidden = !profile || !access.delete;
      temporary.hidden = Boolean(profile);
      report(help, profile ? 'برای حفظ رمز، کلید یا توکن فعلی، فیلد مربوط به آن را خالی بگذارید.' : '');
      report(message, '');
      for (const key of secrets) {
        if (inputs[key]) inputs[key].placeholder = profile ? 'بدون تغییر' : (placeholders[key] ?? '');
      }
      if (!profile) {
        for (const [key, input] of Object.entries(inputs)) input.value = temporaryValues[key] ?? '';
        dialog.showModal();
        return;
      }
      dialog.showModal();
      await work(async () => {
        const result = await api(service, 'profile-details', { profileId: profile.id });
        original = result.values;
        name.value = result.name;
        for (const [key, input] of Object.entries(inputs)) input.value = original[key] ?? '';
        loaded = true;
        saveButton.disabled = false;
      });
    }
  };
}

function connectionPanel(service, onChange) {
  const access = servicePermissions[service];
  const config = services[service];
  const panel = node('section', '', 'panel connection-panel');
  const form = node('form');
  form.autocomplete = 'off';
  const heading = node('h2', 'اطلاعات اتصال');
  const picker = node('fieldset', '', 'profile-picker');
  const choices = node('div', '', 'profile-choices');
  const profileCount = node('span', '', 'badge');
  const legend = node('legend', 'اتصال‌ها ');
  legend.append(profileCount);
  picker.append(legend, choices);
  let profiles = [];
  let selectedId = null;
  let temporaryValues = {};
  const message = status();
  const actions = node('div', '', 'actions');
  const payload = () => selectedId === null
    ? { profileId: null, values: { ...temporaryValues } }
    : { profileId: selectedId };
  let savingOrder = false;
  const sortable = sortableProfiles(choices, moveProfile);

  function renderProfiles() {
    profileCount.textContent = number.format(profiles.length);
    const options = [...profiles, { id: null, name: access.create ? 'افزودن اتصال' : 'اتصال موقت' }];
    choices.replaceChildren(...options.map((profile, index) => {
      const choice = button('', () => {
        if (profile.id == null) void editor.open(null, temporaryValues);
        else select(profile.id);
      }, 'profile-choice');
      const icon = serviceIcon(profile.id == null ? { icon: '+' } : config, 'profile-choice-icon');
      const label = node('span', '', 'profile-label');
      label.append(node('bdi', profile.name, 'profile-name'));
      choice.append(icon, label);
      choice.setAttribute('aria-pressed', String(selectedId === profile.id));
      if (profile.id == null) {
        choice.classList.add('profile-new');
        choice.setAttribute('aria-haspopup', 'dialog');
        return choice;
      }

      const card = node('div', '', 'profile-card');
      card.dataset.profileId = String(profile.id);
      if (index === 0) choice.setAttribute('aria-description', 'اتصال پیش‌فرض');
      label.append(node('span', config.title, 'profile-service'));
      const face = node('div', '', 'profile-card-face');
      card.append(face);
      const footer = node('div', '', 'profile-footer');
      const state = node('div', '', 'profile-state');
      if (selectedId === profile.id) state.append(node('span', 'انتخاب‌شده', 'profile-selected'));
      if (index === 0) state.append(node('span', 'پیش‌فرض', 'profile-default'));
      state.setAttribute('aria-hidden', 'true');
      const controls = node('div', '', 'profile-controls');
      footer.append(state, controls);
      face.append(choice, footer);
      if (access.edit) {
        const edit = button('ویرایش', () => void editor.open(profile), 'profile-edit');
        edit.setAttribute('aria-label', 'ویرایش اتصال ' + profile.name);
        edit.setAttribute('aria-haspopup', 'dialog');
        controls.append(edit);
      } else if (access.delete) {
        const remove = button('حذف', () => {
          if (window.confirm('این اتصال از دیتابیس حذف شود؟')) void busy(() => removeProfile(profile.id));
        }, 'danger profile-edit');
        remove.setAttribute('aria-label', 'حذف اتصال ' + profile.name);
        controls.append(remove);
      }
      if (access.edit && profiles.length > 1) {
        const handle = node('button', '⠿', 'profile-grip');
        handle.type = 'button';
        handle.setAttribute('aria-label', 'جابه‌جایی ' + profile.name);
        handle.setAttribute('aria-description', 'برای تغییر ترتیب بکشید یا از کلیدهای جهت استفاده کنید.');
        handle.title = 'برای جابه‌جایی بکشید';
        controls.append(handle);
        sortable(card, handle, profile.id);
      }
      return card;
    }));
  }

  async function moveProfile(source, target, focus) {
    if (savingOrder || picker.disabled || source === target) return;
    const from = profiles.findIndex(profile => profile.id === source);
    const to = profiles.findIndex(profile => profile.id === target);
    if (from < 0 || to < 0) return;
    const previous = profiles;
    const ordered = [...profiles];
    ordered.splice(to, 0, ordered.splice(from, 1)[0]);
    savingOrder = true;
    await busy(async () => {
      profiles = ordered;
      renderProfiles();
      try {
        profiles = await api(service, 'profile-order', { ids: ordered.map(profile => profile.id) });
        report(message, 'ترتیب اتصال‌ها ذخیره شد.', 'ok');
      } catch (error) {
        profiles = previous;
        throw error;
      } finally {
        renderProfiles();
      }
    });
    savingOrder = false;
    if (focus) choices.querySelector('[data-profile-id="' + source + '"] .profile-grip')?.focus();
  }
  function select(id) {
    if (picker.disabled || selectedId === id || !profiles.some(profile => profile.id === id)) return;
    selectedId = id;
    temporaryValues = {};
    report(message, '');
    renderProfiles();
    choices.querySelector('[aria-pressed="true"]')?.focus();
    onChange();
  }
  async function refresh(selected) {
    profiles = await api(service, 'profiles');
    selectedId = selected === undefined ? (profiles[0]?.id ?? null) : selected;
    renderProfiles();
  }
  async function busy(operation) {
    const controls = [...form.querySelectorAll('button, input')].filter(control => !picker.contains(control));
    controls.push(picker);
    const enabled = controls.filter(control => !control.disabled);
    for (const control of enabled) control.disabled = true;
    try { await operation(); }
    catch (error) { report(message, error.message, 'error'); }
    finally { for (const control of enabled) control.disabled = false; }
  }
  async function removeProfile(id) {
    await api(service, 'remove', { profileId: id });
    await refresh(selectedId === id ? undefined : selectedId);
    onChange();
    report(message, 'اتصال حذف شد.', 'ok');
  }
  const editor = connectionEditor(service, async input => {
    const saved = await api(service, 'profiles', input);
    await refresh(input.profileId === null ? saved.id : selectedId);
    if (input.profileId === null) temporaryValues = {};
    onChange();
    report(message, 'اتصال ذخیره شد.', 'ok');
  }, values => {
    temporaryValues = values;
    selectedId = null;
    renderProfiles();
    onChange();
    report(message, 'اتصال موقت آماده تست است.', 'ok');
  }, removeProfile);
  form.addEventListener('submit', event => event.preventDefault());
  form.append(heading, picker, actions, message);
  panel.append(form, editor.dialog);
  renderProfiles();
  picker.disabled = true;
  const ready = refresh()
    .then(() => onChange())
    .catch(error => report(message, error.message, 'error'))
    .finally(() => { picker.disabled = false; });
  return {
    panel, form, actions, payload, busy, ready,
    async openProfile(profile) {
      await ready;
      if (!profiles.some(item => item.id === profile.id)) await refresh(selectedId);
      if (picker.disabled || !profiles.some(item => item.id === profile.id)) {
        throw new Error('اتصال در دسترس نیست. دوباره تلاش کنید.');
      }
      select(profile.id);
      panel.scrollIntoView({ block: 'nearest' });
    }
  };
}

const orderStatuses = {
  processing: 'در حال انجام', completed: 'تکمیل‌شده', pending: 'در انتظار پرداخت', cancelled: 'لغوشده',
  'on-hold': 'در انتظار بررسی', refunded: 'مستردشده', failed: 'ناموفق'
};
function orderFilters(orders) {
  const panel = node('fieldset', '', 'order-filters');
  panel.append(node('legend', 'فیلتر سفارش‌های دریافت‌شده'));
  const search = node('input');
  search.type = 'search';
  search.placeholder = 'شماره، مشتری، تلفن، ایمیل یا محصول';
  const state = node('select');
  const location = node('select');
  const payment = node('select');
  const count = status();
  const controls = node('div', '', 'fields');
  const rows = new Map();
  const normalize = value => String(value ?? '').toLowerCase()
    .replace(/[۰-۹٠-٩]/g, digit => String('۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩'.indexOf(digit) % 10))
    .replace(/ي/g, 'ی').replace(/ك/g, 'ک').trim();

  function apply() {
    const terms = normalize(search.value).split(/\s+/).filter(Boolean);
    let shown = 0;
    for (const [row, data] of rows) {
      row.hidden = !(terms.every(term => data.text.includes(term))
        && (!state.value || data.state === state.value)
        && (!location.value || data.locations.includes(location.value))
        && (!payment.value || data.payment === payment.value));
      if (!row.hidden) shown++;
    }
    report(count, rows.size ? (shown ? number.format(shown) + ' از ' + number.format(rows.size) + ' سفارش'
      : 'هیچ سفارشی با این فیلترها مطابقت ندارد.') : '');
  }

  function buildOptions(select, values, placeholder) {
    const previous = select.value;
    select.replaceChildren(new Option(placeholder, ''), ...[...new Set(values.filter(Boolean))]
      .sort((a, b) => a.localeCompare(b, 'fa')).map(value => new Option(value, value)));
    select.value = [...select.options].some(option => option.value === previous) ? previous : '';
  }

  controls.append(field('جست‌وجو', search), field('وضعیت سفارش', state),
    field('شهر یا استان', location), field('روش پرداخت', payment));
  const clear = button('پاک کردن فیلترها', () => {
    search.value = state.value = location.value = payment.value = '';
    apply();
  }, 'secondary');
  panel.append(controls, clear, count);
  panel.addEventListener('input', apply);
  panel.hidden = true;

  return {
    panel,
    append(row, order) {
      const locations = [order.billing_city, order.billing_state, order.shipping_city, order.shipping_state].filter(Boolean);
      rows.set(row, {
        state: orderStatuses[order.status] ?? order.status,
        locations,
        payment: order.payment,
        text: normalize([order.number, order.name, order.shipping_name, order.phone, order.email,
          order.tracking_code, order.billing_address, order.shipping_address,
          ...locations, ...(order.items ?? []).flatMap(item => [item.name, item.sku])].join(' '))
      });
      orders.append(row);
    },
    refresh() {
      const data = [...rows.values()];
      buildOptions(state, data.map(order => order.state), 'همه وضعیت‌ها');
      buildOptions(location, data.flatMap(order => order.locations), 'همه شهرها و استان‌ها');
      buildOptions(payment, data.map(order => order.payment), 'همه روش‌ها');
      panel.hidden = !rows.size;
      apply();
    },
    reset() {
      rows.clear();
      orders.replaceChildren();
      search.value = state.value = location.value = payment.value = '';
      panel.hidden = true;
    }
  };
}

function orderRow(order, showBilling = true) {
  const entry = node('details');
  const summary = node('summary', 'سفارش ' + order.number + ' ');
  summary.append(node('span', orderStatuses[order.status] ?? order.status ?? '—', 'badge'));
  const date = new Date(order.date ?? '');
  const locations = [
    ['شهر ارسال', order.shipping_city || null], ['استان ارسال', order.shipping_state || null]
  ];
  if (showBilling) locations.unshift(
    ['شهر صورتحساب', order.billing_city || null], ['استان صورتحساب', order.billing_state || null]
  );
  entry.append(summary, facts([
    ['مشتری', order.name || '—'],
    ['مبلغ', order.total == null ? null : number.format(Number(order.total)) + ' ' + (order.currency ?? '')],
    ['تاریخ', Number.isNaN(+date) ? null : date.toLocaleString('fa-IR')],
    ['ایمیل', order.email], ['تلفن', order.phone], ['روش پرداخت', order.payment], ...locations
  ]));
  return entry;
}

const wooFormLookupTimeout = () => configuredRequestTimeout ?? 60;

function wooCatalogPicker(label, placeholder, onChange) {
  const panel = node('div', '', 'woo-catalog-picker full');
  const select = node('select');
  select.required = true;
  const feedback = status();
  const more = button('محصولات بیشتر', () => void loadPage());
  panel.append(field(label, select), feedback, more);
  let state;

  function render() {
    select.disabled = !state || state.items.length === 0;
    more.disabled = Boolean(state?.pending);
    more.hidden = !state || (!state.hasMore && !state.failed);
    more.textContent = state?.failed ? 'تلاش دوباره' : 'نمایش موارد بیشتر';
  }
  async function loadPage() {
    const current = state;
    if (!current || current.pending) return;
    current.pending = true;
    render();
    report(feedback, 'در حال دریافت از ووکامرس…');
    try {
      const result = await sendTest('woo', current.action, {
        ...current.target, ...current.params, page: current.page
      }, wooFormLookupTimeout());
      if (state !== current) return;
      for (const item of result.items) {
        if (current.items.some(existing => existing.id === item.id)) continue;
        current.items.push(item);
        select.add(new Option(
          (item.name || 'بدون نام') + ' · قیمت: ' + (item.price || '—') + ' · وزن: ' + (item.weight || '—'),
          String(item.id)
        ));
      }
      current.page++;
      current.hasMore = result.hasMore;
      current.failed = false;
      report(feedback, current.items.length ? '' : 'موردی در فروشگاه پیدا نشد.');
    } catch (error) {
      if (state !== current) return;
      current.failed = true;
      report(feedback, error.message, 'error');
    } finally {
      if (state === current) {
        current.pending = false;
        render();
        onChange?.();
      }
    }
  }

  select.addEventListener('change', () => onChange?.());
  return {
    panel,
    get selected() {
      return state?.items.find(item => String(item.id) === select.value);
    },
    reset(target, action, params = {}) {
      state = target ? { target, action, params, items: [], page: 1, hasMore: false, pending: false, failed: false } : null;
      select.replaceChildren(new Option(placeholder, ''));
      report(feedback, '');
      render();
      if (state) void loadPage();
    }
  };
}

function wooOrderForm(connection) {
  const dialog = node('dialog', '', 'woo-create');
  dialog.setAttribute('aria-label', 'افزودن سفارش');
  const header = node('div', '', 'topline');
  const close = button('بستن', () => dialog.close());
  header.append(node('h2', 'افزودن سفارش'), close);
  const notice = status();
  const timing = requestTelemetry();
  const results = node('ol', '', 'woo-create-results');
  const form = node('form');
  const fields = node('fieldset', '', 'woo-create-fields fields');
  const integer = (initial, max) => {
    const input = node('input');
    Object.assign(input, { type: 'number', min: '1', max: String(max), step: '1', defaultValue: initial, required: true, dir: 'ltr' });
    return input;
  };
  const count = integer('1', 20);
  const quantity = integer('1', 2147483647);
  const product = wooCatalogPicker('محصول', 'یک محصول انتخاب کنید', updateProduct);
  const variation = wooCatalogPicker('تنوع محصول', 'یک تنوع انتخاب کنید', updateControls);
  variation.panel.hidden = true;
  fields.append(field('تعداد سفارش (حداکثر ۲۰)', count), field('تعداد محصول در هر سفارش', quantity),
    product.panel, variation.panel);
  const billing = {};
  const billingFields = node('div', '', 'fields');
  for (const [key, label, type] of [
    ['first_name', 'نام', 'text'], ['last_name', 'نام خانوادگی', 'text'],
    ['email', 'ایمیل', 'email'], ['phone', 'تلفن', 'tel'],
    ['address_1', 'آدرس', 'text'], ['city', 'شهر', 'text'],
    ['postcode', 'کد پستی', 'text'], ['country', 'کد کشور مثل IR', 'text']
  ]) {
    const input = node('input');
    input.type = type;
    input.maxLength = key === 'country' ? 2 : 200;
    if (key === 'country') input.pattern = '[A-Za-z]{2}';
    billing[key] = input;
    billingFields.append(field(label, input));
  }
  const billingDetails = node('details', '', 'full');
  billingDetails.append(node('summary', 'اطلاعات مشتری (اختیاری)'), billingFields);
  fields.append(billingDetails);
  const select = node('select');
  select.required = true;
  const statusFeedback = status();
  const load = button('دریافت دوباره وضعیت‌ها', () => void loadStatuses());
  load.hidden = true;
  const statusField = node('div', '', 'full woo-status-field');
  statusField.append(field('وضعیت سفارش', select), statusFeedback, load);
  const submit = node('button', 'ثبت سفارش‌ها', 'primary');
  submit.type = 'submit';
  const actions = node('div', '', 'actions');
  actions.append(submit);
  fields.append(statusField);
  form.append(fields, actions);
  const custom = node('details');
  const customForm = node('form', '', 'fields');
  const label = node('input');
  Object.assign(label, { required: true, maxLength: 80 });
  const slug = node('input');
  Object.assign(slug, { required: true, maxLength: 17, pattern: '[a-z][a-z0-9\x2d]{0,16}', dir: 'ltr' });
  slug.placeholder = 'ready-to-pack';
  const create = node('button', 'ساخت وضعیت در فروشگاه');
  create.type = 'submit';
  customForm.append(field('عنوان وضعیت', label), field('شناسه لاتین وضعیت', slug), create);
  custom.append(node('summary', 'ساخت وضعیت جدید'), customForm);
  dialog.append(header, form, custom, timing.element, notice, results);

  let target;
  let host = '';
  let options = [];
  let busy = false;
  let loadingStatuses = false;
  let variationFor;

  function renderOptions(selected = '') {
    select.replaceChildren(new Option('یک وضعیت انتخاب کنید', ''), ...options.map(item =>
      new Option(Object.hasOwn(orderStatuses, item.name) ? orderStatuses[item.name] : item.name, item.slug)));
    select.value = selected;
    updateControls();
  }
  function updateControls() {
    fields.disabled = busy;
    close.disabled = busy;
    load.disabled = create.disabled = busy || loadingStatuses;
    submit.disabled = busy || loadingStatuses || !select.value || !product.selected ||
      (product.selected.hasVariations && !variation.selected);
    label.disabled = slug.disabled = busy;
    select.disabled = busy || loadingStatuses || !options.length;
  }
  function updateProduct() {
    const id = product.selected?.hasVariations ? product.selected.id : null;
    if (id !== variationFor) {
      variationFor = id;
      variation.panel.hidden = id === null;
      variation.reset(id === null ? null : target, 'order-variations', { productId: id });
    }
    updateControls();
  }
  select.addEventListener('change', updateControls);
  dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });

  async function execute(action, data, onSuccess) {
    if (busy) return;
    busy = true;
    updateControls();
    report(notice, '');
    const timeout = requestTimeout;
    timing.start(timeout);
    try {
      const result = await sendTest('woo', action, { ...target, ...data }, timeout);
      timing.finish('پاسخ دریافت شد', 'ok');
      onSuccess(result);
    } catch (error) {
      timing.fail(error);
      const unknown = action === 'create-orders' && (error.status === 504 || !error.status);
      report(notice, unknown ? error.message + ' پیش از ارسال دوباره، سفارش‌های فروشگاه را بررسی کنید.' : error.message, 'error');
    } finally {
      busy = false;
      updateControls();
    }
  }
  async function loadStatuses() {
    if (busy || loadingStatuses) return;
    const current = target;
    loadingStatuses = true;
    load.hidden = true;
    updateControls();
    report(statusFeedback, 'در حال دریافت وضعیت‌ها از فروشگاه…');
    try {
      const result = await sendTest('woo', 'order-options', current, wooFormLookupTimeout());
      if (current !== target || !dialog.open) return;
      const selected = select.value;
      host = result.host;
      options = result.statuses;
      renderOptions(selected);
      report(statusFeedback, '');
    } catch (error) {
      if (current !== target || !dialog.open) return;
      report(statusFeedback, error.message, 'error');
      load.hidden = false;
    } finally {
      if (current === target) {
        loadingStatuses = false;
        updateControls();
      }
    }
  }
  customForm.addEventListener('submit', event => {
    event.preventDefault();
    if (loadingStatuses || !customForm.reportValidity()) return;
    void execute('create-status', { name: label.value.trim(), slug: slug.value.trim() }, result => {
      host = result.host ?? host;
      options = options.filter(item => item.slug !== result.slug);
      options.push({ slug: result.slug, name: result.name });
      renderOptions(result.slug);
      customForm.reset();
      custom.open = false;
      report(notice, 'وضعیت در فروشگاه ساخته و انتخاب شد.', 'ok');
    });
  });
  form.addEventListener('submit', event => {
    event.preventDefault();
    if (submit.disabled || !form.reportValidity()) return;
    const total = count.valueAsNumber;
    if (!window.confirm('ثبت ' + number.format(total) + ' سفارش با وضعیت «' +
        select.selectedOptions[0].text + '»' + (host ? ' در ' + host : '') + ' تأیید می‌شود؟')) return;
    results.replaceChildren();
    void execute('create-orders', {
      count: total, productId: product.selected.id, quantity: quantity.valueAsNumber,
      variationId: variation.selected?.id ?? null, status: select.value,
      billing: Object.fromEntries(Object.entries(billing).map(([key, input]) => [key, input.value]))
    }, result => {
      const added = result.orders.filter(order => order.id).length;
      report(notice, number.format(added) + ' از ' + number.format(total) + ' سفارش در ' +
        result.host + ' ثبت شد.', added === total ? 'ok' : 'error');
      for (const order of result.orders) {
        results.append(node('li', order.id ? 'سفارش #' + order.id + ' · ' +
          (options.find(item => item.slug === order.status)?.name ?? order.status ?? '—') : order.error,
        order.id ? '' : 'error'));
      }
    });
  });

  const open = button('افزودن سفارش', () => {
    if (!connection.form.reportValidity()) return;
    target = connection.payload();
    options = [];
    host = '';
    loadingStatuses = false;
    variationFor = null;
    form.reset();
    variation.reset(null);
    variation.panel.hidden = true;
    product.reset(target, 'order-products');
    customForm.reset();
    custom.open = false;
    results.replaceChildren();
    report(notice, '');
    timing.clear();
    renderOptions();
    dialog.showModal();
    void loadStatuses();
  });
  return { dialog, open };
}

async function downloadOrders(service, orders) {
  const response = await fetch(new URL('./' + service + '/export', import.meta.url), {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json', Accept: 'application/json',
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
    },
    body: JSON.stringify({ orders })
  });
  if (!response.ok) {
    const error = await response.json().catch(() => null);
    throw new Error(error?.error || error?.message || 'آماده‌سازی فایل اکسل انجام نشد.');
  }
  const url = URL.createObjectURL(await response.blob());
  const link = node('a');
  link.href = url;
  link.download = service + '-orders.xlsx';
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function wooView(view) {
  const idle = 'پس از اتصال، سفارش‌ها اینجا نمایش داده می‌شوند.';
  const scopePanel = node('section', '', 'panel scope-panel');
  const scope = node('strong', 'بررسی نشده', 'scope');
  const note = status('نتیجه بررسی دسترسی اینجا نمایش داده می‌شود.');
  const orderPanel = node('section', '', 'panel full');
  const orderHead = node('div', '', 'topline');
  const count = node('span', '—', 'badge');
  const orderStatus = status(idle);
  const orders = node('div', '', 'orders');
  const filters = orderFilters(orders);
  const ordersResponse = responseViewer('پاسخ ووکامرس (JSON)');
  ordersResponse.panel.hidden = true;
  let receivedOrders = [];
  const exportOrders = button('دانلود اکسل سفارش‌ها', async () => {
    if (!receivedOrders.length) return;
    exportOrders.disabled = true;
    try {
      await downloadOrders('woocommerce', receivedOrders);
    } catch (error) {
      report(orderStatus, error.message, 'error');
    } finally {
      exportOrders.disabled = false;
    }
  }, 'secondary');
  exportOrders.hidden = true;
  orderHead.append(node('h2', 'آخرین سفارش‌ها'), count);
  orderPanel.append(orderHead, orderStatus, filters.panel, orders, ordersResponse.panel);
  const dialog = node('dialog');
  dialog.setAttribute('aria-label', 'جزئیات فروشگاه');
  const detailsStatus = status();
  const detailsTiming = requestTelemetry();
  const detailFacts = node('div');
  const detailsResponse = responseViewer('پاسخ جزئیات فروشگاه (JSON)');
  detailsResponse.panel.hidden = true;
  const close = button('بستن', () => dialog.close());
  const dialogHead = node('div', '', 'topline');
  dialogHead.append(node('h2', 'جزئیات فروشگاه'), close);
  dialog.append(dialogHead, detailsTiming.element, detailsStatus, detailFacts, detailsResponse.panel);
  let successfulInput;
  const details = button('جزئیات بیشتر', async () => {
    if (!successfulInput) return;
    details.disabled = true;
    detailFacts.replaceChildren();
    detailsResponse.update('');
    detailsResponse.panel.hidden = true;
    report(detailsStatus, 'در حال دریافت…');
    dialog.showModal();
    const timeout = requestTimeout;
    detailsTiming.start(timeout);
    try {
      const values = await sendTest('woo', 'details', successfulInput, timeout);
      detailsTiming.finish('پاسخ دریافت شد', 'ok');
      detailsResponse.update(JSON.stringify(values, null, 2));
      detailsResponse.panel.hidden = false;
      report(detailsStatus, '');
      detailFacts.append(facts([
        ['نسخه ووکامرس', values.version], ['نسخه وردپرس', values.wp_version],
        ['نسخه PHP', values.php_version],
        ['حافظه وردپرس', typeof values.wp_memory_limit === 'number'
          ? number.format(values.wp_memory_limit / 1048576) + ' مگابایت'
          : values.wp_memory_limit],
        ['HTTPS فروشگاه', values.https == null ? null : values.https ? 'فعال' : 'غیرفعال']
      ]));
    } catch (error) {
      detailsTiming.fail(error);
      if (error.responseBody) {
        detailsResponse.update(error.responseBody);
        detailsResponse.panel.hidden = false;
      }
      report(detailsStatus, error.message, 'error');
    } finally { details.disabled = false; }
  });
  details.hidden = true;
  const ordersTiming = requestTelemetry();
  scopePanel.append(node('h2', 'نوع کلید'), scope, note, ordersTiming.element, node('div', '', 'actions'));
  scopePanel.lastChild.append(details);
  function reset() {
    successfulInput = undefined;
    receivedOrders = [];
    exportOrders.hidden = true;
    details.hidden = true;
    scope.textContent = 'بررسی نشده';
    ordersTiming.clear();
    report(note, 'نتیجه بررسی دسترسی اینجا نمایش داده می‌شود.');
    count.textContent = '—';
    report(orderStatus, idle);
    filters.reset();
    ordersResponse.update('');
    ordersResponse.panel.hidden = true;
  }
  const connection = connectionPanel('woo', reset);
  const limit = node('input');
  Object.assign(limit, { type: 'number', min: '1', max: '100', value: '10', required: true, dir: 'ltr' });
  limit.addEventListener('input', reset);
  const run = button('تست و دریافت سفارش‌ها', () => {
    if (!connection.form.reportValidity()) return;
    const input = { ...connection.payload(), limit: limit.value };
    void connection.busy(async () => {
      reset();
      report(orderStatus, 'در حال دریافت سفارش‌ها…');
      const timeout = requestTimeout;
      ordersTiming.start(timeout);
      try {
        const result = await sendTest('woo', 'run', input, timeout);
        ordersTiming.finish('پاسخ دریافت شد', 'ok');
        scope.textContent = { write: 'خواندن / نوشتن', read: 'فقط خواندن', unknown: 'نامشخص' }[result.scope];
        report(note, result.scope === 'unknown'
          ? 'خواندن تأیید شد. پاسخ فروشگاه برای تشخیص دسترسی نوشتن کافی نبود.'
          : 'دسترسی کلید برای ' + result.host + ' بررسی شد.');
        count.textContent = number.format(result.orders.length) + ' سفارش';
        report(orderStatus, result.orders.length ? 'برای دیدن جزئیات، سفارش را باز کنید.' : 'سفارشی پیدا نشد.');
        for (const order of result.orders) filters.append(orderRow(order), order);
        filters.refresh();
        receivedOrders = result.orders;
        exportOrders.hidden = !receivedOrders.length;
        ordersResponse.update(JSON.stringify(result, null, 2));
        ordersResponse.panel.hidden = false;
        successfulInput = input;
        details.hidden = false;
      } catch (error) {
        ordersTiming.fail(error);
        if (error.responseBody) {
          ordersResponse.update(error.responseBody);
          ordersResponse.panel.hidden = false;
        }
        scope.textContent = 'نامشخص';
        report(note, 'دسترسی خواندن تأیید نشد.');
        report(orderStatus, error.message, 'error');
      }
    });
  }, 'primary');
  const orderCreation = wooOrderForm(connection);
  run.disabled = orderCreation.open.disabled = true;
  void connection.ready.then(() => {
    run.disabled = orderCreation.open.disabled = false;
  });
  const orderActions = node('div', '', 'actions');
  orderActions.append(orderCreation.open, exportOrders);
  orderHead.append(orderActions);
  const limitField = field('تعداد سفارش', limit);
  limitField.className = 'connection-test-limit';
  connection.actions.prepend(limitField, run);
  connection.form.addEventListener('submit', () => run.click());
  view.append(connection.panel, scopePanel, orderPanel, dialog, orderCreation.dialog);
  return connection;
}

function mixinOrderForm(connection, onCreated) {
  const dialog = node('dialog', '', 'woo-create');
  dialog.setAttribute('aria-label', 'ثبت سفارش میکسین');
  const header = node('div', '', 'topline');
  const close = button('بستن', () => dialog.close());
  header.append(node('h2', 'ثبت سفارش میکسین'), close);
  const form = node('form');
  const controls = node('fieldset', '', 'fields');
  const values = {};
  const message = status();
  const response = responseViewer('پاسخ ثبت سفارش میکسین (JSON)');
  response.panel.hidden = true;

  function input(label, type = 'text', required = true) {
    const element = node('input');
    Object.assign(element, {type, required});
    if (type === 'number') Object.assign(element, { min: '0', step: '1', dir: 'ltr' });
    return [field(label, element), element];
  }

  for (const [key, label] of Object.entries({
    first_name:'نام', last_name:'نام خانوادگی', province:'استان', city:'شهر', address:'آدرس',
    postcode:'کد پستی', phone:'تلفن', shipping_title:'روش ارسال', shipping_price:'هزینه ارسال (تومان)', note:'یادداشت'
  })) {
    const [wrapper, element] = input(label, key === 'shipping_price' ? 'number' : 'text', key !== 'note');
    if (key === 'shipping_price') element.defaultValue = '0';
    controls.append(wrapper);
    values[key] = element;
  }

  const items = node('div', '', 'full');
  const itemControls = new Map();
  function addItem() {
    const row = node('fieldset', '', 'fields');
    const inputs = {};
    row.append(node('legend', 'قلم سفارش'));
    for (const [key, label, type, required] of [
      ['product_id','شناسه محصول','text',true], ['variation_id','شناسه تنوع','text',false],
      ['quantity','تعداد','number',true], ['price','قیمت واحد (تومان)','number',true],
      ['discounted_price','قیمت با تخفیف (تومان)','number',false]
    ]) {
      const [wrapper, element] = input(label, type, required);
      if (key === 'quantity') Object.assign(element, {min:'1', defaultValue:'1'});
      row.append(wrapper);
      inputs[key] = element;
    }
    row.append(button('حذف قلم', () => {
      if (itemControls.size === 1) return;
      itemControls.delete(row);
      row.remove();
    }));
    items.append(row);
    itemControls.set(row, inputs);
  }
  addItem();
  const actions = node('div', '', 'actions full');
  const save = node('button', 'ثبت سفارش', 'primary');
  save.type = 'submit';
  actions.append(button('افزودن قلم', addItem), save);
  controls.append(items, actions);
  form.append(controls);
  dialog.append(header, form, message, response.panel);
  let target;
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (controls.disabled || !window.confirm('سفارش در فروشگاه میکسین ثبت شود؟')) return;
    const read = inputs => Object.fromEntries(Object.entries(inputs)
      .filter(([, element]) => element.value !== '')
      .map(([key, element]) => [key, element.type === 'number' ? element.valueAsNumber : element.value.trim()]));
    const order = { ...read(values), items: Array.from(itemControls.values(), read) };
    controls.disabled = close.disabled = true;
    response.panel.hidden = true;
    report(message, 'در حال ثبت سفارش…');
    try {
      const result = await sendTest('mixin', 'create-orders', { ...target, order }, requestTimeout);
      response.update(JSON.stringify(result, null, 2));
      response.panel.hidden = false;
      report(message, 'سفارش ' + result.data.id + ' ثبت شد.', 'ok');
      form.reset();
      items.replaceChildren();
      itemControls.clear();
      addItem();
      onCreated();
    } catch (error) {
      if (error.responseBody) {
        response.update(error.responseBody);
        response.panel.hidden = false;
      }
      report(message, error.status === 504 ? error.message + ' پیش از ارسال مجدد، سفارش‌های فروشگاه را بررسی کنید.' : error.message, 'error');
    } finally { controls.disabled = close.disabled = false; }
  });
  const open = button('افزودن سفارش', () => {
    if (!connection.form.reportValidity()) return;
    target = connection.payload();
    response.panel.hidden = true;
    report(message, '');
    dialog.showModal();
  }, 'secondary');
  return {dialog, open};
}

function mixinView(view) {
  const panel = node('section', '', 'panel full');
  const title = node('div', '', 'topline');
  const message = status('برای مشاهدهٔ سفارش‌ها، اتصال میکسین را انتخاب کنید.');
  const orders = node('div', '', 'orders');
  const filters = orderFilters(orders);
  const response = responseViewer('پاسخ میکسین (JSON)');
  const received = new Map();
  let nextPage = 1;
  let loading = false;
  let requestedAll = false;
  const connection = connectionPanel('mixin', reset);
  const create = mixinOrderForm(connection, () => { reset(); void load(); });
  const loadButton = button('دریافت سفارش‌ها', () => { reset(); void load(); }, 'primary');
  const all = button('دریافت همهٔ سفارش‌ها', () => {
    if (loading) {
      requestedAll = false;
      all.disabled = true;
      return;
    }
    reset();
    void load(true);
  });
  const more = button('دریافت سفارش‌های بیشتر', () => void load());
  const exportButton = button('دانلود اکسل سفارش‌ها', async () => {
    exportButton.disabled = true;
    try {
      await downloadOrders('mixin', Array.from(received.values(), exportRow));
    } catch (error) {
      report(message, error.message, 'error');
    } finally { exportButton.disabled = false; }
  }, 'secondary');

  function reset() {
    received.clear();
    nextPage = 1;
    filters.reset();
    response.panel.hidden = more.hidden = exportButton.hidden = true;
    report(message, '');
  }
  function exportRow(order) {
    return {
      number: order.order_id ?? order.id, status: order.status_display ?? order.status, date: order.creation_date,
      payment: order.payment_method_display, payment_status: order.payment_status_display, name: order.customer_name,
      phone: order.customer_phone, shipping_name: [order.shipping_first_name, order.shipping_last_name].filter(Boolean).join(' '),
      shipping_city: order.shipping_city, shipping_state: order.shipping_province,
      shipping_address: [order.shipping_province, order.shipping_city, order.shipping_address, order.shipping_zip_code].filter(Boolean).join('، '),
      shipping_method: order.shipping_method_name, tracking_code: order.shipping_tracking_code, total: order.final_price, currency: 'IRR',
      items: (order.items ?? []).map(item => ({ name:item.product_name, product_id:item.product_id, variation_id:item.variant_id,
        quantity:item.quantity, total:item.total_price }))
    };
  }
  function entry(order, target) {
    const row = orderRow(exportRow(order), false);
    const details = responseViewer('جزئیات سفارش میکسین (JSON)');
    details.update(JSON.stringify(order, null, 2));
    const notice = status();
    const id = order.order_id ?? order.id;
    const loadDetails = button('دریافت جزئیات کامل', async () => {
      loadDetails.disabled = true;
      report(notice, 'در حال دریافت جزئیات…');
      try {
        const data = await sendTest('mixin', 'order-detail', { ...target, orderId: id }, requestTimeout);
        const info = facts([
          ['وضعیت', data.header?.status_display], ['پرداخت', data.payment?.payment_status_display],
          ['مشتری', data.customer?.full_name], ['تلفن', data.customer?.phone_number], ['ایمیل', data.customer?.email],
          ['روش ارسال', data.shipping?.method_name], ['آدرس', data.shipping?.address],
          ['شهر ارسال', data.shipping?.city], ['استان ارسال', data.shipping?.province],
          ['کد رهگیری', data.shipping?.tracking_code], ['مبلغ نهایی (ریال)', data.cart?.final_price],
          ['تعداد اقلام', data.cart?.total_quantity]
        ]);
        notice.after(info);
        details.update(JSON.stringify(data, null, 2));
        report(notice, '');
        loadDetails.hidden = true;
      } catch (error) {
        if (error.responseBody) details.update(error.responseBody);
        report(notice, error.message, 'error');
        loadDetails.disabled = false;
      }
    });
    loadDetails.hidden = !Number.isSafeInteger(id) || id < 1;
    row.append(loadDetails, notice, details.panel);
    return row;
  }

  async function load(allPages = false) {
    if (loading || !connection.form.reportValidity()) return;
    loading = true;
    requestedAll = allPages;
    all.disabled = !allPages;
    if (allPages) all.textContent = 'توقف دریافت';
    loadButton.disabled = more.disabled = true;
    await connection.busy(async () => {
      const target = connection.payload();
      report(message, 'در حال دریافت سفارش‌ها…');
      try {
        do {
          const result = await sendTest('mixin', 'run', { ...target, page: nextPage }, requestTimeout);
          const countBefore = received.size;
          for (const order of result.data) {
            if (received.has(order.id)) continue;
            received.set(order.id, order);
            filters.append(entry(order, target), exportRow(order));
          }
          filters.refresh();
          nextPage++;
          more.hidden = !result.pagination.has_next;
          exportButton.hidden = !received.size;
          response.update(JSON.stringify(result, null, 2));
          response.panel.hidden = false;
          report(message, received.size ? number.format(received.size) + ' سفارش دریافت شد.' : 'سفارشی پیدا نشد.');
          if (requestedAll && !more.hidden && received.size === countBefore) {
            report(message, 'میکسین سفارش تازه‌ای در صفحهٔ بعد برنگرداند. دریافت متوقف شد.', 'error');
            break;
          }
        } while (requestedAll && !more.hidden);
      } catch (error) {
        if (error.responseBody) {
          response.update(error.responseBody);
          response.panel.hidden = false;
        }
        report(message, error.message, 'error');
      }
    });
    loading = requestedAll = loadButton.disabled = more.disabled = all.disabled = false;
    all.textContent = 'دریافت همهٔ سفارش‌ها';
  }

  response.panel.hidden = more.hidden = exportButton.hidden = true;
  title.append(node('h2', 'سفارش‌های میکسین'), all, create.open, exportButton);
  panel.append(title, message, filters.panel, orders, more, response.panel);
  loadButton.disabled = all.disabled = create.open.disabled = true;
  void connection.ready.then(() => { loadButton.disabled = all.disabled = create.open.disabled = false; });
  connection.actions.prepend(loadButton);
  connection.form.addEventListener('submit', () => loadButton.click());
  view.append(connection.panel, panel, create.dialog);
  return connection;
}

function requestEditor(service, endpoint, request) {
  const template = JSON.stringify(endpoint.body, null, 2);
  const message = status();
  let active;
  const states = new Map();
  const retry = button('تلاش دوباره', () => void flush(active));
  const reset = button('بازنشانی JSON', () => schedule(null));
  request.value = template;

  function stateFor(scope) {
    if (states.has(scope)) return states.get(scope);
    const state = { scope, body: template, loaded: false, text: 'در حال بارگیری پیش‌نویس…', tone: 'muted' };
    states.set(scope, state);
    state.ready = scope.ready.then(result => {
      state.body = result.values?.[endpoint.id] ?? template;
      state.loaded = true;
      state.text = result.error ?? '';
      state.tone = result.error ? 'error' : 'muted';
      if (active === state) {
        request.value = state.body;
        render(state);
      }
    });
    return state;
  }
  function render(state) {
    if (active !== state) return;
    request.disabled = reset.disabled = !state.loaded || state.scope.resetting;
    retry.hidden = !(state.tone === 'error' && state.pending !== undefined);
    retry.disabled = state.scope.resetting;
    report(message, state.text, state.tone);
  }
  function update(state, text, tone = 'muted') {
    state.text = text;
    state.tone = tone;
    render(state);
  }
  function flush(state) {
    if (!state || state.scope.resetting) return;
    clearTimeout(state.timer);
    if (state.saving || state.pending === undefined) return;
    const body = state.pending;
    state.pending = undefined;
    update(state, 'در حال ذخیره…');
    state.saving = api(service, 'drafts', { profileId: state.scope.id, endpoint: endpoint.id, body })
      .then(() => {
        if (state.pending === undefined) update(state, body === null ? 'نمونه پیش‌فرض بازیابی شد.' : 'پیش‌نویس ذخیره شد.', 'ok');
        return true;
      }, error => {
        if (state.pending === undefined) state.pending = body;
        update(state, error.message, 'error');
        return false;
      }).then(saved => {
        state.saving = undefined;
        if (saved && state.pending !== undefined) flush(state);
      });
  }
  function schedule(body) {
    const state = active;
    if (!state?.loaded || state.scope.resetting) return;
    state.body = request.value = body ?? template;
    if (!servicePermissions[service].edit) {
      update(state, body === null ? 'نمونه پیش‌فرض بازیابی شد.' : 'تغییر موقت برای همین صفحه', 'muted');
      return;
    }
    state.pending = body;
    clearTimeout(state.timer);
    update(state, 'در انتظار ذخیره…');
    if (body === null) flush(state);
    else state.timer = setTimeout(() => flush(state), 400);
  }
  request.addEventListener('input', () => schedule(request.value));
  request.addEventListener('blur', () => { if (retry.hidden) flush(active); });
  return {
    message, reset, retry,
    activate(scope) {
      if (active?.scope === scope) return;
      if (active?.tone !== 'error') flush(active);
      active = stateFor(scope);
      request.value = active.body;
      render(active);
    },
    async bodyFor(scope) {
      const state = stateFor(scope);
      await state.ready;
      return state.body;
    },
    async pause(scope) {
      const state = stateFor(scope);
      clearTimeout(state.timer);
      render(state);
      await state.ready;
      await state.saving;
    },
    resume(scope, resetApplied) {
      const state = stateFor(scope);
      if (resetApplied) {
        state.pending = undefined;
        state.body = template;
        if (active === state) request.value = template;
        update(state, '');
      } else {
        render(state);
        flush(state);
      }
    }
  };
}

function responseViewer(label = 'پاسخ سرویس') {
  const panel = node('section', '', 'response-viewer');
  const toolbar = node('div', '', 'response-toolbar');
  const output = node('pre');
  output.dir = 'ltr';
  output.tabIndex = 0;
  output.setAttribute('aria-label', label);
  const copyStatus = status();
  let text = '';
  const copy = button('کپی پاسخ', async () => {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
      } else {
        const selection = window.getSelection();
        if (!selection) throw new Error();
        const ranges = Array.from({ length: selection.rangeCount }, (_, index) => selection.getRangeAt(index));
        let copied;
        try {
          selection.selectAllChildren(output);
          copied = document.execCommand('copy');
        } finally {
          selection.removeAllRanges();
          for (const range of ranges) selection.addRange(range);
        }
        if (!copied) throw new Error();
      }
      report(copyStatus, 'پاسخ کپی شد.', 'ok');
    } catch {
      report(copyStatus, 'کپی خودکار انجام نشد. متن پاسخ را انتخاب و کپی کنید.', 'error');
    }
  });

  const search = node('div', '', 'response-search');
  search.hidden = true;
  const input = node('input');
  input.type = 'search';
  input.dir = 'auto';
  input.maxLength = 256;
  input.placeholder = 'جست‌وجو در پاسخ';
  input.setAttribute('aria-label', 'جست‌وجو در پاسخ');
  const count = node('span', '', 'muted');
  count.role = 'status';
  let matches = [];
  let active = 0;

  function render() {
    previous.disabled = next.disabled = matches.length < 2;
    count.textContent = matches.length
      ? number.format(active + 1) + ' از ' + number.format(matches.length)
      : input.value && !search.hidden ? 'نتیجه‌ای پیدا نشد.' : '';
    if (!matches.length) {
      output.textContent = text;
      return;
    }
    const start = matches[active];
    const end = start + input.value.length;
    const mark = node('mark', text.slice(start, end));
    output.replaceChildren(text.slice(0, start), mark, text.slice(end));
    output.scrollTop = mark.offsetTop - output.clientHeight / 2 + mark.offsetHeight / 2;
  }
  function find() {
    matches = [];
    active = 0;
    if (input.value && !search.hidden) {
      const escaped = input.value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      for (const match of text.matchAll(new RegExp(escaped, 'giu'))) matches.push(match.index);
    }
    render();
  }
  function move(delta) {
    if (!matches.length) return;
    active = (active + delta + matches.length) % matches.length;
    render();
  }
  const previous = button('قبلی', () => move(-1));
  const next = button('بعدی', () => move(1));
  function toggleSearch(open) {
    search.hidden = !open;
    searchButton.setAttribute('aria-expanded', String(open));
    find();
    if (open) input.focus();
    else searchButton.focus();
  }
  const searchButton = button('جست‌وجو', () => toggleSearch(search.hidden));
  searchButton.setAttribute('aria-expanded', 'false');
  input.addEventListener('input', find);
  input.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
      event.preventDefault();
      move(event.shiftKey ? -1 : 1);
    } else if (event.key === 'Escape') {
      event.preventDefault();
      toggleSearch(false);
    }
  });
  search.append(input, previous, next, count);
  toolbar.append(copy, searchButton);
  copy.disabled = searchButton.disabled = true;
  const heading = node('div', '', 'response-heading');
  heading.append(node('div', label, 'response-label'), toolbar);
  panel.append(heading, search, output, copyStatus);

  return {
    panel,
    update(value) {
      text = value;
      copy.disabled = searchButton.disabled = !value;
      report(copyStatus, '');
      output.scrollTop = 0;
      find();
    }
  };
}

function shippingView(service, view) {
  const endpoints = catalog[service];
  const cards = [];
  let running = false;
  const scopes = new Map();
  let currentScope;
  function draftScope(id) {
    if (!scopes.has(id)) {
      const input = id === null ? undefined : { operation: 'load', profileId: id };
      const ready = api(service, 'drafts', input).then(values => ({ values }), error => ({ error: error.message }));
      scopes.set(id, { id, ready, resetting: false });
    }
    return scopes.get(id);
  }
  function selectDraftScope() {
    const previous = currentScope;
    currentScope = draftScope(connection.payload().profileId);
    if (previous && previous !== currentScope) report(resetStatus, '');
    for (const card of cards) card.editor?.activate(currentScope);
    resetAll.disabled = currentScope.resetting;
  }
  const connection = connectionPanel(service, selectDraftScope);
  const tools = node('section', '', 'panel test-tools');
  const list = node('section', '', 'panel full endpoint-list');
  const heading = node('div', '', 'topline');
  const count = node('span', '', 'badge');
  heading.append(node('h2', 'مسیرهای API'), count);
  list.append(heading);
  const search = node('input');
  search.type = 'search';
  search.placeholder = 'نام یا آدرس مسیر';
  const queueStatus = status();
  const runSafe = button('اجرای گروهی مسیرهای بدون تغییر', () => runQueue(), 'secondary');
  tools.append(node('h2', 'ابزار تست'), field('جستجوی مسیر', search), node('div', '', 'actions'), queueStatus);
  const resetStatus = status();
  const resetAll = button('بازنشانی همه درخواست‌ها', async () => {
    const scope = currentScope;
    const shared = servicePermissions[service].edit;
    const prompt = shared ? 'همه پیش‌نویس‌های این اتصال به نمونه‌های پیش‌فرض برگردند؟' : 'همهٔ درخواست‌های این صفحه به نمونه‌های پیش‌فرض برگردند؟';
    if (scope.resetting || !window.confirm(prompt)) return;
    scope.resetting = true;
    resetAll.disabled = true;
    report(resetStatus, 'در حال بازنشانی…');
    let success = false;
    try {
      await Promise.all(cards.map(card => card.editor?.pause(scope)));
      if (shared) await api(service, 'drafts', { profileId: scope.id, operation: 'reset-all' });
      success = true;
      if (currentScope === scope) report(resetStatus, 'همهٔ درخواست‌ها بازنشانی شدند.', 'ok');
    } catch (error) {
      if (currentScope === scope) report(resetStatus, error.message, 'error');
    } finally {
      scope.resetting = false;
      for (const card of cards) card.editor?.resume(scope, success);
      resetAll.disabled = currentScope.resetting;
    }
  }, 'danger secondary');
  tools.querySelector('.actions').append(runSafe, resetAll);
  tools.append(resetStatus);

  async function runQueue() {
    if (running) return;
    const queue = cards.filter(card => !card.endpoint.danger && !card.entry.hidden);
    if (!queue.length) return;
    running = true;
    runSafe.disabled = true;
    const timeout = requestTimeout;
    let successful = 0;
    let skipped = 0;
    try {
      await connection.ready;
      const context = connection.payload();
      for (const [index, card] of queue.entries()) {
        report(queueStatus, number.format(index + 1) + ' / ' + number.format(queue.length) + ' · ' + card.endpoint.title);
        const result = await card.send(context, timeout);
        if (result === null) skipped++;
        else if (result) successful++;
      }
      const summary = number.format(successful) + ' پاسخ موفق از ' + number.format(queue.length) + ' مسیر';
      report(queueStatus, skipped ? summary + ' · ' + number.format(skipped) + ' مسیر در حال ارسال بود' : summary);
    } finally {
      running = false;
      runSafe.disabled = false;
    }
  }
  let group;
  for (const endpoint of endpoints) {
    if (endpoint.group) {
      group = node('h3', endpoint.group);
      list.append(group);
    }
    const entry = node('details', '', 'endpoint');
    const summary = node('summary');
    const title = node('span', '', 'endpoint-title');
    const method = node('span', endpoint.method, 'method');
    method.dataset.method = endpoint.method;
    title.append(method, node('strong', endpoint.title));
    if (endpoint.danger) title.append(node('small', 'تغییر داده', 'danger'));
    summary.append(title);
    const telemetry = requestTelemetry();
    summary.append(telemetry.element);
    const path = node('code', endpoint.url);
    path.dir = 'ltr';
    const actions = node('div', '', 'actions endpoint-actions');
    const response = responseViewer();
    const split = node('div', '', 'split');
    const request = node('textarea');
    request.dir = 'ltr';
    request.spellcheck = false;
    const editor = endpoint.method === 'POST' ? requestEditor(service, endpoint, request) : null;
    if (editor) {
      const body = node('div');
      body.append(field('بدنه درخواست (JSON)', request), editor.message);
      split.append(body);
      actions.append(editor.reset, editor.retry);
    }
    split.append(response.panel);
    const message = status();
    const open = node('a', 'باز کردن در تب جدید', 'badge');
    open.target = '_blank';
    open.rel = 'noreferrer noopener';
    open.hidden = true;
    async function send(context, timeout = requestTimeout) {
      if (sendButton.disabled) return null;
      sendButton.disabled = true;
      try {
        await connection.ready;
        context ??= connection.payload();
        const body = await editor?.bodyFor(draftScope(context.profileId));
        telemetry.start(timeout);
        report(message, '');
        response.update('');
        open.hidden = true;
        const result = await sendTest(service, 'run', {
          ...context, endpoint: endpoint.id, body
        }, timeout);
        const ok = result.status >= 200 && result.status < 300;
        telemetry.finish('HTTP ' + result.status, ok ? 'ok' : 'error', result.ms);
        try { response.update(JSON.stringify(JSON.parse(result.body), null, 2)); }
        catch { response.update(result.body); }
        if (context.profileId === null) Object.assign(context.values, result.captured);
        if (endpoint.html && ok) {
          open.href = result.url;
          open.hidden = false;
        }
        return ok;
      } catch (error) {
        telemetry.fail(error);
        report(message, error.message, 'error');
        return false;
      } finally {
        sendButton.disabled = false;
      }
    }
    const sendButton = button('ارسال درخواست', () => {
      if (!endpoint.danger || window.confirm('این عملیات می‌تواند داده‌ها یا اعتبار سرویس را تغییر دهد. ارسال شود؟')) {
        void send();
      }
    }, 'primary');
    actions.prepend(sendButton);
    actions.append(open);
    entry.append(summary, path);
    if (endpoint.note) entry.append(node('p', endpoint.note, 'muted'));
    entry.append(actions, message, split);
    list.append(entry);
    cards.push({ endpoint, entry, group, send, editor });
  }
  function filter() {
    const query = search.value.trim().toLowerCase();
    const visibleGroups = new Set();
    let shown = 0;
    for (const card of cards) {
      card.entry.hidden = ![card.endpoint.title, card.endpoint.id, card.endpoint.url].some(value => value.toLowerCase().includes(query));
      if (!card.entry.hidden) {
        shown++;
        visibleGroups.add(card.group);
      }
    }
    for (const card of cards) if (card.group) card.group.hidden = !visibleGroups.has(card.group);
    count.textContent = number.format(shown) + ' مسیر';
    runSafe.hidden = !cards.some(card => !card.entry.hidden && !card.endpoint.danger);
  }
  search.addEventListener('input', filter);
  selectDraftScope();
  filter();
  view.append(connection.panel, tools, list);
  return connection;
}

async function initializeSettings() {
  const form = byId('settings-form');
  if (!form) return;
  const input = byId('settings-timeout');
  const message = byId('settings-status');
  input.value = String(requestTimeout);
  form.addEventListener('submit', event => {
    event.preventDefault();
    try {
      localStorage.setItem(timeoutKey, String(input.valueAsNumber));
      report(message, 'زمان انتظار ذخیره شد.', 'ok');
    } catch {
      report(message, 'ذخیرهٔ تنظیمات در این مرورگر ممکن نیست.', 'error');
    }
  });

  const list = byId('settings-connections');
  const entries = Object.entries(services).filter(([service]) => Object.hasOwn(servicePermissions, service));
  const results = await Promise.allSettled(entries.map(([service]) => api(service, 'profiles')));
  list.replaceChildren(...entries.map(([service, config], index) => {
    const group = node('section', '', 'connection-group');
    group.style.setProperty('--connection-color', config.color);
    const heading = node('h3');
    const label = node('span', '', 'directory-service');
    label.append(serviceIcon(config, 'nav-icon'), node('span', config.title));
    heading.append(label);
    group.append(heading);
    const result = results[index];
    if (result.status === 'rejected') {
      group.append(node('p', result.reason.message, 'error'));
      return group;
    }
    heading.append(node('span', number.format(result.value.length), 'badge'));
    if (!result.value.length) group.append(node('p', 'اتصال ذخیره‌شده‌ای وجود ندارد.', 'muted'));
    for (const profile of result.value) {
      const destination = new URL(service === 'mixin' ? document.body.dataset.mixin
        : service === 'woo' ? document.body.dataset.woocommerce : document.body.dataset.postal);
      destination.searchParams.set('profile', String(profile.id));
      destination.hash = service;
      const link = node('a', profile.name, 'button secondary directory-profile');
      link.href = destination.href;
      group.append(link);
    }
    return group;
  }));
}

function initializeTester() {
  const views = new Map();
  const activeServices = (section === 'mixin' ? ['mixin'] : section === 'woocommerce' ? ['woo'] : ['post', 'tipax', 'rail'])
    .filter(service => Object.hasOwn(servicePermissions, service));
  const nav = byId('nav');
  function show(service) {
    const config = services[service];
    for (const tab of nav.children) {
      if (tab.dataset.service === service) tab.setAttribute('aria-current', 'page');
      else tab.removeAttribute('aria-current');
    }
    document.documentElement.style.setProperty('--service-accent', config.color);
    document.documentElement.style.setProperty('--service-foreground', config.foreground ?? config.color);
    byId('service-title').textContent = config.title;
    byId('service-description').textContent = config.description;
    byId('hero-icon').replaceChildren(serviceIcon(config, 'hero-service-icon'));
    if (!views.has(service)) {
      const content = node('div', '', 'workspace');
      const connection = service === 'mixin' ? mixinView(content) : service === 'woo' ? wooView(content) : shippingView(service, content);
      views.set(service, { content, connection });
    }
    const current = byId('workspace');
    const { content: next, connection } = views.get(service);
    if (current !== next) {
      current.removeAttribute('id');
      next.id = 'workspace';
      current.replaceWith(next);
    }
    return connection;
  }
  for (const service of activeServices) {
    const config = services[service];
    const tab = button(config.title, () => { location.hash = service; });
    tab.dataset.service = service;
    const icon = serviceIcon(config, 'nav-icon');
    icon.style.setProperty('--nav-color', config.foreground ?? config.color);
    tab.prepend(icon);
    nav.append(tab);
  }
  function selectService() {
    const service = location.hash.slice(1);
    return show(activeServices.includes(service) ? service : activeServices[0]);
  }
  window.addEventListener('hashchange', selectService);
  const connection = selectService();
  const profileId = Number(new URLSearchParams(location.search).get('profile'));
  if (Number.isSafeInteger(profileId) && profileId > 0) {
    connection.openProfile({ id: profileId }).catch(error => {
      const message = status();
      report(message, error.message, 'error');
      connection.panel.append(message);
    });
  }
}

if (section === 'settings') void initializeSettings();
else initializeTester();
