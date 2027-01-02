import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';

/**
 * Menjalankan skrip Blade yang sebenarnya dengan DOM tiruan kecil:
 * Simpan Draf/autosave, pindah langkah wizard, dan nama berkas finalisasi.
 */
const read = (path) => readFileSync(new URL(`../../resources/views/${path}`, import.meta.url), 'utf8');
const scriptOf = (blade) => blade.slice(blade.lastIndexOf('<script>') + 8, blade.lastIndexOf('</script>'));
const wizards = {
  logbook: read('logbook/create.blade.php'),
  revisi: read('logbook/create-revisi.blade.php'),
};

class FakeFormData {
  constructor(form) { this.map = new Map(Object.entries(form.values()).filter(([, value]) => value !== undefined)); }
  forEach(fn) { this.map.forEach((value, key) => fn(value, key)); }
  set(key, value) { this.map.set(key, value); }
  delete(key) { this.map.delete(key); }
  get(key) { return this.map.get(key); }
  has(key) { return this.map.has(key); }
}

function setup({ state, onSaved, busy } = {}) {
  const calls = [];
  const events = [];
  const timers = [];
  const fields = { _token: 't', draft_id: '7', topik: 'Awal' };
  const file = { files: [], value: 'x' };
  const form = {
    values: () => ({ ...fields, lampiran: file.files[0] || { name: '', size: 0, lastModified: Math.random() } }),
    querySelector: (selector) => (selector.includes('lampiran') ? file : { value: 't' }),
    getAttribute: () => '/simpan',
    addEventListener: () => {},
  };
  let click = null;
  const button = { classList: { add() {}, remove() {} }, addEventListener: (_, fn) => { click = () => fn({ preventDefault() {} }); } };
  let reply = (n) => ({ ok: true, body: { entry_id: 7, content_version: n + 1, file_version: 1 } });
  const window = { dispatchEvent: (event) => events.push(event), location: { href: 'https://app.test/logbook/create?program=ta#x' } };
  const context = {
    window, FormData: FakeFormData, URL, Date, Object, Promise,
    CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init.detail; } },
    document: { hidden: false, querySelector: () => null },
    setInterval: (fn) => { timers.push(fn); return timers.length; },
    clearInterval: () => {},
    fetch: (url, options) => {
      calls.push(options.body);
      const out = reply(calls.length);
      return Promise.resolve({ ok: out.ok, json: () => Promise.resolve(out.body) });
    },
  };
  vm.runInNewContext(scriptOf(read('partials/draft-autosave-script.blade.php')), context);
  const box = { state };
  const saver = window.LbDraft.init({
    form, buttons: [button], url: '/simpan', busy,
    versions: () => window.LbDraft.versionsOf(box.state),
    onSaved: onSaved ? (data, sent) => onSaved(data, sent) : (data) => { box.state = window.LbDraft.adopt(box.state, data); return false; },
  });
  const settle = async () => { for (let i = 0; i < 12; i += 1) await Promise.resolve(); };
  return {
    window, saver, calls, events, fields, file, box,
    setReply: (fn) => { reply = fn; },
    click: async () => { click(); await settle(); },
    tick: async () => { timers.forEach((fn) => fn()); await settle(); },
  };
}

test('Simpan Draf kedua membawa versi dari simpanan pertama dan mengabari ruang kerja PDF', async () => {
  const t = setup({ state: { rows: [1], entry: { id: 7, content_version: 1, file_version: 1 } } });
  await t.click();
  await t.click();

  assert.deepEqual(t.calls.map((body) => body.get('content_version')), [1, 2]);
  assert.deepEqual(t.events.map((event) => [event.type, event.detail.content_version]), [['lb-draft-saved', 2], ['lb-draft-saved', 3]]);
  assert.equal(t.box.state.entry.content_version, 3);
  assert.deepEqual(t.box.state.rows, [1]);
});

test('versi mengikuti anotasi yang disimpan ruang kerja di antara dua Simpan Draf', async () => {
  const t = setup({ state: { entry: { content_version: 1, file_version: 1 } } });
  await t.click();
  t.box.state = { entry: { content_version: 9, file_version: 1 } };
  await t.click();
  assert.equal(t.calls[1].get('content_version'), 9);
});

test('draf yang belum ada di server dikirim tanpa versi', async () => {
  const t = setup({ state: null });
  await t.click();
  assert.equal(t.calls[0].has('content_version'), false);
});

test('autosave hanya mengirim bila isian berubah dan ruang kerja tidak sedang menyimpan', async () => {
  let busy = false;
  const t = setup({ state: { entry: { content_version: 1, file_version: 1 } }, busy: () => busy });
  t.saver.start();
  await t.tick();
  assert.equal(t.calls.length, 0, 'belum ada perubahan');

  t.fields.topik = 'Baru';
  busy = true;
  await t.tick();
  assert.equal(t.calls.length, 0, 'ruang kerja masih menyimpan');

  busy = false;
  await t.tick();
  await t.tick();
  assert.equal(t.calls.length, 1, 'terkirim sekali, tidak diulang tanpa perubahan');
});

test('simpanan gagal dicoba lagi pada tick berikutnya', async () => {
  const t = setup({ state: { entry: { content_version: 1, file_version: 1 } } });
  t.saver.start();
  t.fields.topik = 'Baru';
  t.setReply(() => ({ ok: false, body: { message: 'Koneksi terputus' } }));
  await t.tick();
  t.setReply(() => ({ ok: true, body: { entry_id: 7, content_version: 2, file_version: 1 } }));
  await t.tick();
  assert.equal(t.calls.length, 2);
});

test('PDF yang sudah tersimpan tidak terkirim dua kali: halaman dibuka ulang dari server', async () => {
  const t = setup({
    state: { entry: { content_version: 1, file_version: 1 } },
    onSaved: (data, sent) => { if (!sent.file) return false; t.window.LbDraft.open({ draft_id: data.entry_id, step: 2 }, t.file); return true; },
  });
  t.file.files = [{ name: 'baru.pdf', size: 10, lastModified: 1 }];
  await t.click();
  await t.click();

  assert.equal(t.calls.length, 1);
  assert.equal(t.calls[0].get('lampiran').name, 'baru.pdf');
  assert.equal(t.saver.isSaving(), true);
  assert.equal(t.file.value, '');
  assert.equal(t.window.location.href, 'https://app.test/logbook/create?program=ta&draft_id=7&step=2');
});

function fn(blade, name) {
  const start = blade.indexOf(`function ${name}(`);
  assert.ok(start >= 0, `${name} tidak ditemukan`);
  let depth = 0;
  for (let i = blade.indexOf('{', start); i < blade.length; i += 1) {
    if (blade[i] === '{') depth += 1;
    if (blade[i] === '}') { depth -= 1; if (depth === 0) return blade.slice(start, i + 1); }
  }
  throw new Error(`${name} tidak tertutup`);
}

for (const [name, blade] of Object.entries(wizards)) {
  test(`wizard ${name}: PDF yang baru dipilih disimpan dulu sebelum langkah 3 dan 4`, () => {
    const run = (target, { file, valid = true }) => {
      const log = [];
      const context = {
        hasFile: () => file, fileValid: () => valid,
        saveDraftAndOpenWorkspace: () => log.push('simpan'), showStep: (n) => log.push(n), target,
      };
      vm.runInNewContext(`${fn(blade, 'openStep')}; openStep(target);`, context);
      return log;
    };
    assert.deepEqual(run(3, { file: true }), ['simpan']);
    assert.deepEqual(run(4, { file: true }), ['simpan']);
    assert.deepEqual(run(3, { file: false }), [3]);
    assert.deepEqual(run(1, { file: true }), [1]);
  });

  test(`wizard ${name}: semua jalan ke langkah berikutnya melewati penjaga PDF`, () => {
    assert.match(fn(blade, 'tryAdvance'), /openStep\(currentStep \+ 1\);/);
    assert.match(blade, /openStep\(parseInt\(btn\.dataset\.gotoStep\)\)/);
    assert.match(blade, /if \(draftEntryId && fileValid\(\) && !hasFile\(\)\) \{ showStep\(3\); return; \}/);
    assert.match(fn(blade, 'updateUploadGate'), /draftEntryId && hasFile\(\)\) reasons\.push\(\{ section: 'draft', message: 'simpan dulu PDF pengganti di langkah 2' \}\)/);
  });

  test(`wizard ${name}: Lanjut mengirim versi terkini dan kunci operasi per halaman`, () => {
    const body = fn(blade, 'saveDraftAndOpenWorkspace');
    assert.match(body, /fd\.set\('operation_id', 'lb-(logbook|revisi)-draft-' \+ draftOperationKey\)/);
    assert.match(body, /fd\.set\('content_version', versions\.content_version\)/);
    assert.match(body, /fd\.set\('file_version', versions\.file_version\)/);
    assert.match(blade, /var draftOperationKey = @json\(\(string\) \\Illuminate\\Support\\Str::uuid\(\)\);/);
  });
}

test('ruang kerja PDF memakai versi hasil Simpan Draf', () => {
  const source = readFileSync(new URL('../../resources/js/student-workspace.jsx', import.meta.url), 'utf8');
  assert.match(source, /onDraftSaved = \(event\) => \{ adoptVersions\(event\.detail\); \}/);
  assert.match(source, /addEventListener\('lb-draft-saved', onDraftSaved\)/);
});

test('finalisasi menulis nama, ukuran, dan masalah berkas yang baru dipilih', () => {
  const element = () => {
    const classes = new Set(['hidden']);
    return { textContent: '', classes, classList: { toggle: (c, on) => (on ? classes.add(c) : classes.delete(c)) } };
  };
  const parts = { name: element(), size: element(), note: element() };
  const label = element();
  const input = { files: [], addEventListener: (_, handler) => { input.change = handler; } };
  const box = Object.assign(element(), {
    dataset: { finalPicked: 'full_file', maxMb: '75' },
    querySelector: (selector) => parts[selector.match(/picked-(\w+)/)[1]],
  });
  vm.runInNewContext(scriptOf(read('finalization/index.blade.php')), {
    window: { addEventListener() {} },
    document: {
      querySelectorAll: (selector) => (selector === '[data-final-picked]' ? [box] : []),
      getElementById: (id) => (id === 'finalisasi-input-full_file' ? input : null),
      querySelector: () => label,
    },
  });
  const pick = (file) => { input.files = file ? [file] : []; input.change(); };

  assert.equal(box.classes.has('hidden'), true);
  pick({ name: 'laporan jilid.pdf', size: 17156480 });
  assert.equal(box.classes.has('hidden'), false);
  assert.deepEqual([parts.name.textContent, parts.size.textContent, parts.note.textContent, label.textContent],
    ['laporan jilid.pdf', '16,4 MB', 'Berkas baru, belum dikirim.', 'Ganti pilihan']);

  pick({ name: 'besar.pdf', size: 80 * 1048576 });
  assert.equal(parts.note.textContent, 'Ukuran melebihi batas 75 MB. Pilih berkas lain.');
  pick({ name: 'laporan.docx', size: 1000 });
  assert.equal(parts.note.textContent, 'Berkas harus PDF. Pilih berkas lain.');

  pick(null);
  assert.equal(box.classes.has('hidden'), true);
  assert.equal(label.textContent, 'Pilih file');
});
