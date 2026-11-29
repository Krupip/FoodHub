'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const TOKEN = 'a'.repeat(64);
const MEMBER = { id: 7, name: 'Anggota API', email: 'anggota@foodhub.test', role: 'member' };

class Element {
  constructor(id = '', tagName = 'div') {
    this.id = id;
    this.tagName = tagName.toLowerCase();
    this.type = '';
    this.value = '';
    this.checked = false;
    this.disabled = false;
    this.hidden = false;
    this.dataset = {};
    this.className = '';
    this.textContent = '';
    this.children = [];
    this.listeners = {};
    this._innerHTML = '';
  }

  addEventListener(type, listener) {
    (this.listeners[type] ||= []).push(listener);
  }

  async emit(type) {
    const event = {
      defaultPrevented: false,
      preventDefault() { this.defaultPrevented = true; },
      stopPropagation() {}
    };
    for (const listener of this.listeners[type] || []) await listener(event);
    return event;
  }

  appendChild(child) {
    this.children.push(child);
    return child;
  }

  querySelector(selector) {
    return this.querySelectorAll(selector)[0] || null;
  }

  querySelectorAll(selector) {
    const selectors = selector.split(',').map(value => value.trim());
    const found = [];
    const visit = element => {
      for (const child of element.children) {
        if (selectors.some(item => matches(child, item))) found.push(child);
        visit(child);
      }
    };
    visit(this);
    return found;
  }

  set innerHTML(html) {
    this._innerHTML = String(html);
    this.children = [];
    const tags = /<([a-z][\w-]*)\b([^>]*)>/gi;
    let match;
    while ((match = tags.exec(this._innerHTML))) {
      const [, tagName, attributes] = match;
      const id = attributes.match(/\bid=["']([^"']+)["']/i)?.[1] || '';
      const element = new Element(id, tagName);
      element.type = attributes.match(/\btype=["']([^"']+)["']/i)?.[1] || '';
      this.appendChild(element);
    }
  }

  get innerHTML() {
    return this._innerHTML;
  }
}

function matches(element, selector) {
  if (selector.startsWith('#')) return element.id === selector.slice(1);
  const type = selector.match(/^\[type=["']([^"']+)["']\]$/i);
  if (type) return element.type === type[1];
  if (selector === 'input, select, textarea') return ['input', 'select', 'textarea'].includes(element.tagName);
  return element.tagName === selector.toLowerCase();
}

function makeResponse(data, status = 200, token = null) {
  return {
    ok: status >= 200 && status < 300,
    status,
    headers: {
      get(name) {
        return name.toLowerCase() === 'x-csrf-token' ? token : null;
      }
    },
    async json() { return data; }
  };
}

function makeHarness({ page = 'masuk', access = '', search = '', pathname, root = '', fetch } = {}) {
  const body = new Element('', 'body');
  body.dataset = { page, access, root };
  const elements = new Map();
  const add = (id, tagName = 'div', parent = body) => {
    const element = new Element(id, tagName);
    elements.set(id, element);
    parent.appendChild(element);
    return element;
  };

  add('nav', 'header');
  add('foot', 'footer');
  add('header-atas');
  add('menu-samping');
  add('main', 'main');
  add('er');
  add('em', 'input');
  add('pw', 'input');
  add('ing', 'input');
  add('dn', 'input');
  add('de', 'input');
  add('dp', 'input');
  add('dk', 'input');
  add('ds', 'input');

  const login = add('lf', 'form');
  for (const id of ['em', 'pw', 'ing']) login.appendChild(elements.get(id));
  const loginButton = Object.assign(new Element('login-submit', 'button'), { type: 'submit' });
  elements.set(loginButton.id, loginButton);
  login.appendChild(loginButton);
  const register = add('df', 'form');
  for (const id of ['dn', 'de', 'dp', 'dk', 'ds']) register.appendChild(elements.get(id));
  const registerButton = Object.assign(new Element('register-submit', 'button'), { type: 'submit' });
  elements.set(registerButton.id, registerButton);
  register.appendChild(registerButton);

  const documentListeners = {};
  const document = {
    body,
    querySelector(selector) {
      if (selector.startsWith('#')) return elements.get(selector.slice(1)) || findById(body, selector.slice(1));
      if (selector === 'main') return elements.get('main');
      return null;
    },
    querySelectorAll(selector) { return body.querySelectorAll(selector); },
    addEventListener(type, listener) {
      (documentListeners[type] ||= []).push(listener);
    },
    createElement(tagName) { return new Element('', tagName); }
  };
  const storage = () => ({
    reads: 0,
    writes: 0,
    getItem() { this.reads++; return null; },
    setItem() { this.writes++; },
    removeItem() { this.writes++; }
  });
  const localStorage = storage();
  const sessionStorage = storage();
  const requests = [];
  let fetchHandler = fetch || (async () => makeResponse({ user: null }));
  const location = {
    href: '',
    pathname: pathname || `/frontend/${page}.html`,
    search,
    replacements: [],
    replace(url) { this.replacements.push(url); }
  };

  const context = {
    document,
    location,
    localStorage,
    sessionStorage,
    URL,
    URLSearchParams,
    FormData: class FormData {},
    console: { error() {}, log() {} },
    setTimeout,
    clearTimeout,
    fetch: async (url, options = {}) => {
      const request = { url, ...options };
      requests.push(request);
      return fetchHandler(request, requests.length - 1);
    }
  };
  const sourceFiles = ['main.js', 'api.js', 'publik.js', 'navigasi.js'];
  const source = sourceFiles
    .map(file => fs.readFileSync(path.join(__dirname, '..', 'js', file), 'utf8'))
    .join('\n');
  const exposed = `${source}\nglobalThis.__test = {
    api, HALAMAN, mulai, mulaiNavigasi,
    get user() { return penggunaAktif; },
    get csrf() { return tokenCsrf; }
  };`;
  vm.runInNewContext(exposed, context, { filename: 'foodhub-frontend.js' });

  return {
    app: context.__test,
    elements,
    requests,
    location,
    localStorage,
    sessionStorage,
    setFetch(handler) { fetchHandler = handler; },
    get(id) { return elements.get(id); }
  };
}

function findById(element, id) {
  if (element.id === id) return element;
  for (const child of element.children) {
    const found = findById(child, id);
    if (found) return found;
  }
  return null;
}

function fillLogin(harness, remember = false) {
  harness.get('em').value = '  ANGGOTA@FOODHUB.TEST ';
  harness.get('pw').value = 'kata-sandi';
  harness.get('ing').checked = remember;
}

function fillRegister(harness) {
  harness.get('dn').value = '  Anggota Baru  ';
  harness.get('de').value = '  BARU@FOODHUB.TEST ';
  harness.get('dp').value = 'kata-sandi-baru';
  harness.get('dk').value = 'kata-sandi-baru';
  harness.get('ds').checked = true;
}

function assertStorageUntouched(harness) {
  assert.equal(harness.localStorage.reads + harness.localStorage.writes, 0);
  assert.equal(harness.sessionStorage.reads + harness.sessionStorage.writes, 0);
}

test('halaman publik memeriksa sesi server dan menampilkan menu tamu tanpa memakai storage lokal', async () => {
  const h = makeHarness({
    page: 'index',
    fetch: async () => makeResponse({ user: null })
  });

  assert.equal(await h.app.mulaiNavigasi(), true);
  assert.equal(h.requests.length, 1);
  assert.equal(h.requests[0].url, '../backend/api/auth.php?action=me');
  assert.equal(h.requests[0].method, 'GET');
  assert.match(h.get('nav').innerHTML, /Masuk/);
  assert.match(h.get('nav').innerHTML, /Daftar/);
  assertStorageUntouched(h);
});

test('halaman terlindungi mengarahkan tamu ke login dan tidak memuat profil', async () => {
  const h = makeHarness({
    page: 'profil',
    access: 'member',
    fetch: async () => makeResponse({ user: null })
  });

  await h.app.mulai();

  assert.deepEqual(h.location.replacements, [
    'masuk.html?next=profil.html'
  ]);
  assert.equal(h.requests.length, 1);
  assert.equal(h.app.user, null);
  assertStorageUntouched(h);
});

test('login mengirim email yang dinormalisasi dan redirect memakai pengguna dari API', async () => {
  const h = makeHarness({ page: 'masuk', search: '?next=profil.html' });
  h.app.HALAMAN.masuk();
  fillLogin(h, true);
  h.setFetch(async () => makeResponse({ user: MEMBER }, 200, TOKEN));

  await h.get('lf').emit('submit');

  assert.equal(h.requests.length, 1);
  assert.equal(h.requests[0].url, '../backend/api/auth.php?action=login');
  assert.equal(h.requests[0].method, 'POST');
  assert.deepEqual(JSON.parse(h.requests[0].body), {
    email: 'anggota@foodhub.test',
    password: 'kata-sandi',
    remember: true
  });
  assert.deepEqual(h.app.user, MEMBER);
  assert.equal(h.location.href, 'profil.html');
  assertStorageUntouched(h);
});

test('login menolak tujuan eksternal dan memakai beranda sesuai role server', async () => {
  const h = makeHarness({ page: 'masuk', search: '?next=https%3A%2F%2Fevil.test' });
  h.app.HALAMAN.masuk();
  fillLogin(h);
  h.setFetch(async () => makeResponse({ user: { ...MEMBER, role: 'admin' } }, 200, TOKEN));

  await h.get('lf').emit('submit');

  assert.equal(h.location.href, 'admin/dasbor.html');
  assert.deepEqual(h.app.user, { ...MEMBER, role: 'admin' });
});

test('login gagal atau respons autentikasi tidak valid tidak dianggap sukses', async t => {
  for (const [label, reply] of [
    ['HTTP error', async () => makeResponse({ error: 'Email atau kata sandi salah.' }, 401)],
    ['jaringan', async () => { throw new Error('Backend tidak tersedia.'); }],
    ['user tidak valid', async () => makeResponse({ user: { ...MEMBER, role: 'superadmin' } }, 200, TOKEN)]
  ]) {
    await t.test(label, async () => {
      const h = makeHarness({ page: 'masuk' });
      h.app.HALAMAN.masuk();
      fillLogin(h);
      h.setFetch(reply);

      await h.get('lf').emit('submit');

      assert.equal(h.location.href, '');
      assert.equal(h.app.user, null);
      assert.equal(h.get('er').hidden, false);
      assert.ok(h.get('er').textContent);
      assert.equal(h.get('login-submit').disabled, false);
      assertStorageUntouched(h);
    });
  }
});

test('login dan registrasi menolak autentikasi tanpa token CSRF server', async t => {
  for (const page of ['masuk', 'daftar']) {
    await t.test(page, async () => {
      const h = makeHarness({ page });
      if (page === 'masuk') {
        h.app.HALAMAN.masuk();
        fillLogin(h);
      } else {
        h.app.HALAMAN.daftar();
        fillRegister(h);
      }
      h.setFetch(async () => makeResponse({ user: MEMBER }));

      await h.get(page === 'masuk' ? 'lf' : 'df').emit('submit');

      assert.equal(h.app.user, null);
      assert.equal(h.app.csrf, null);
      assert.equal(h.location.href, '');
      assert.match(h.get('er').textContent, /Token CSRF/);
      assertStorageUntouched(h);
    });
  }
});

test('validasi login lokal mencegah request ketika field wajib kosong', async () => {
  const h = makeHarness({ page: 'masuk' });
  h.app.HALAMAN.masuk();

  await h.get('lf').emit('submit');

  assert.equal(h.requests.length, 0);
  assert.equal(h.get('er').hidden, false);
  assert.match(h.get('er').textContent, /Email dan kata sandi wajib diisi/);
  assert.equal(h.get('login-submit').disabled, false);
});

test('registrasi mengirim data valid ke API tanpa menyimpan kredensial lokal', async () => {
  const h = makeHarness({ page: 'daftar' });
  h.app.HALAMAN.daftar();
  fillRegister(h);
  h.setFetch(async () => makeResponse({ user: MEMBER }, 201, TOKEN));

  await h.get('df').emit('submit');

  assert.equal(h.requests.length, 1);
  assert.equal(h.requests[0].url, '../backend/api/auth.php?action=register');
  assert.equal(h.requests[0].method, 'POST');
  assert.deepEqual(JSON.parse(h.requests[0].body), {
    name: 'Anggota Baru',
    email: 'baru@foodhub.test',
    password: 'kata-sandi-baru'
  });
  assert.deepEqual(h.app.user, MEMBER);
  assert.equal(h.location.href, 'index.html');
  assertStorageUntouched(h);
});

test('validasi registrasi mencegah request bila persetujuan syarat belum dicentang', async () => {
  const h = makeHarness({ page: 'daftar' });
  h.app.HALAMAN.daftar();
  fillRegister(h);
  h.get('ds').checked = false;

  await h.get('df').emit('submit');

  assert.equal(h.requests.length, 0);
  assert.equal(h.get('er').hidden, false);
  assert.match(h.get('er').textContent, /Centang persetujuan syarat/);
});

test('mutasi terlindungi memulihkan sesi terlebih dahulu lalu mengirim token CSRF', async () => {
  const h = makeHarness({
    page: 'profil',
    fetch: async request => request.url.includes('action=me')
      ? makeResponse({ user: MEMBER }, 200, TOKEN)
      : makeResponse({ user: MEMBER })
  });

  const result = await h.app.api('profile.php', { method: 'POST', body: { name: 'Nama Baru' } });

  assert.deepEqual(result, { user: MEMBER });
  assert.equal(h.requests.length, 2);
  assert.match(h.requests[0].url, /auth\.php\?action=me$/);
  assert.equal(h.requests[0].method, 'GET');
  assert.equal(h.requests[1].method, 'POST');
  assert.equal(h.requests[1].headers['X-CSRF-Token'], TOKEN);
  assert.equal(h.requests[1].credentials, 'same-origin');
  assert.equal(h.requests[1].body, JSON.stringify({ name: 'Nama Baru' }));
  assert.deepEqual(h.app.user, MEMBER);
});

test('GET tidak mengirim token CSRF dan logout berhasil menghapus sesi di memori', async () => {
  const h = makeHarness({
    fetch: async request => {
      if (request.url.includes('action=me')) return makeResponse({ user: MEMBER }, 200, TOKEN);
      if (request.url.includes('action=logout')) return makeResponse({ message: 'Berhasil keluar.' });
      return makeResponse({ recipes: [] });
    }
  });

  await h.app.api('auth.php?action=me');
  await h.app.api('recipes.php');
  await h.app.api('auth.php?action=logout', { method: 'POST' });

  assert.equal(h.requests.length, 3);
  assert.equal(h.requests[1].headers['X-CSRF-Token'], undefined);
  assert.equal(h.requests[2].headers['X-CSRF-Token'], TOKEN);
  assert.equal(h.app.user, null);
  assert.equal(h.app.csrf, null);
  assertStorageUntouched(h);
});
