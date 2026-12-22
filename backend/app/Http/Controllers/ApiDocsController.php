<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Dokumentasi API interaktif (Scalar, bisa Try It langsung dari browser).
 */
class ApiDocsController extends Controller
{
    public function index(): Response
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="id" class="dark-mode">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MejaKu API Docs — Testing Interaktif</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@scalar/api-client@3.33.1/dist/style.css">
<style>
  html, body { margin: 0; width: 100%; max-width: 100%; height: 100%; overflow: hidden; background: #0f0f0f; color: #e2e8f0; }
  body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
  .toolbar {
    position: relative; z-index: 40;
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    min-height: 44px; padding: 6px 12px;
    background: #0f172a; border-bottom: 1px solid #1e293b;
    font-size: 13px;
  }
  .toolbar button, .scenario-panel button {
    color: #e2e8f0; border: 1px solid #334155; border-radius: 999px;
    padding: 3px 10px; background: #1e293b; font: inherit; cursor: pointer;
  }
  .toolbar button:hover, .scenario-panel button:hover, .scenario-panel button.active {
    border-color: #fcd34d; color: #fcd34d;
  }
  .toolbar code { color: #fcd34d; }
  #status { color: #94a3b8; }
  .scenario-panel {
    display: none; position: absolute; top: 100%; left: 0; right: 0;
    max-height: min(46vh, 360px); overflow: auto;
    padding: 10px 12px 14px; background: #0f172a;
    border-bottom: 1px solid #334155; box-shadow: 0 12px 30px rgba(0,0,0,.35);
  }
  .scenario-panel.open { display: block; }
  .scenario-group { margin-top: 8px; }
  .scenario-group b { display: block; margin-bottom: 6px; color: #fff; font-size: 12px; }
  .scenario-group div { display: flex; flex-wrap: wrap; gap: 6px; }
  #scalar-client { height: calc(100% - 45px); }
  #boot-error { display: none; padding: 24px; }
  dialog.scalar-dialog:not([open]) {
    display: none !important;
  }
  dialog.scalar-client--open[open] {
    position: fixed !important;
    inset: 0 !important;
    display: flex !important; flex-direction: column !important;
    width: 100% !important; height: 100% !important;
    max-width: 100% !important; max-height: 100% !important;
    margin: 0 !important; border: 0 !important; border-radius: 0 !important;
  }
  dialog.scalar-client--open[open]::backdrop { background: transparent; }
  dialog.scalar-client--open[open] > .toolbar { flex: 0 0 auto; }
  dialog.scalar-client--open[open] > main {
    flex: 1 1 0 !important; min-height: 0 !important;
    height: auto !important; overflow: hidden !important;
  }
  .app-exit-button { display: none !important; }
  button.scalar-sidebar-toggle--overlay {
    top: calc(var(--docs-toolbar-height, 52px) + 8px) !important;
  }
  @media (max-width: 1023px) {
    dialog.scalar-client--open[open] .scalar-sidebar-items {
      width: 100% !important;
      max-width: 100% !important;
      box-sizing: border-box;
    }
  }
</style>
</head>
<body>
<div class="toolbar">
  <button type="button" id="toggle-scenarios">Tes cepat</button>
  <button type="button" id="use-admin-token">Pakai token admin</button>
  <button type="button" id="make-order">Buat order pending</button>
  <span>Order tes: <code id="test-order">belum ada</code></span>
  <span id="status">Memuat client...</span>
  <div class="scenario-panel" id="scenario-panel"></div>
</div>
<div id="scalar-client"></div>
<p id="boot-error">Client dokumentasi gagal dimuat. Muat ulang halaman.</p>
<script type="module">
import { createWorkspaceStore } from 'https://esm.sh/@scalar/workspace-store@0.81.2/client';
import { createApiClientModal } from 'https://esm.sh/@scalar/api-client@3.33.1/modal';

const scenarios = [
  ['Login', 'Login admin', '/api/admin/auth/login', 'post', 'admin', ''],
  ['Login', 'Login karyawan', '/api/admin/auth/login', 'post', 'karyawan', ''],
  ['Login', 'Password salah', '/api/admin/auth/login', 'post', 'salah', ''],
  ['Meja', 'Daftar meja', '/api/tables', 'get', '', ''],
  ['Meja', 'Meja A12', '/api/tables/{code}', 'get', 'meja', ''],
  ['Meja', 'Meja B05', '/api/tables/{code}', 'get', 'mejaLain', ''],
  ['Meja', 'Take Away', '/api/tables/{code}', 'get', 'takeAway', ''],
  ['Meja', 'Meja salah', '/api/tables/{code}', 'get', 'salah', ''],
  ['Menu', 'Menu', '/api/menu', 'get', '', ''],
  ['Menu', 'Detail menu', '/api/menu/{slug}', 'get', 'ada', ''],
  ['Menu', 'Menu salah', '/api/menu/{slug}', 'get', 'tidakAda', ''],
  ['Order', 'Order dine-in', '/api/orders', 'post', 'dineIn', ''],
  ['Order', 'Order Take Away', '/api/orders', 'post', 'takeAway', ''],
  ['Order', 'Order promo', '/api/orders', 'post', 'promo', ''],
  ['Order', 'Promo valid', '/api/promo/validate', 'post', 'valid', ''],
  ['Order', 'Promo kurang', '/api/promo/validate', 'post', 'kurang', ''],
  ['Bayar', 'QRIS', '/api/payments/{orderNumber}', 'post', 'qrisLangsung', 'ORDER'],
  ['Bayar', 'VA BCA', '/api/payments/{orderNumber}', 'post', 'vaBca', 'ORDER'],
  ['Bayar', 'Bayar kasir', '/api/payments/{orderNumber}', 'post', 'kasir', 'ORDER'],
  ['Bayar', 'Simulasi bayar', '/api/payments/{orderNumber}/simulate', 'post', 'pay', 'ORDER'],
  ['Bayar', 'Detail order', '/api/orders/{orderNumber}', 'get', '', 'ORDER_OR_PAID'],
  ['Shift', 'Buka shift', '/api/admin/shifts/open', 'post', 'pagi', ''],
  ['Shift', 'Tutup kas pas', '/api/admin/shifts/close', 'post', 'pas', ''],
  ['Shift', 'Tutup ada selisih', '/api/admin/shifts/close', 'post', 'selisih', ''],
  ['Shift', 'Kas keluar', '/api/admin/shifts/cash-movements', 'post', 'keluar', ''],
  ['Shift', 'Kas masuk', '/api/admin/shifts/cash-movements', 'post', 'masuk', ''],
  ['Toko', 'Buka toko', '/api/admin/store/status', 'put', 'buka', ''],
  ['Toko', 'Tutup toko', '/api/admin/store/status', 'put', 'tutup', ''],
  ['Toko', 'Tandai lunas', '/api/admin/orders/{orderNumber}/payment', 'patch', 'paid', 'ORDER'],
  ['Toko', 'Batal pesanan', '/api/admin/orders/{orderNumber}/cancel', 'post', 'denganAlasan', 'ORDER']
];

let modal = null;
let runId = 0;
let adminToken = sessionStorage.getItem('mejaku_docs_token') || '';
let pendingOrder = sessionStorage.getItem('mejaku_docs_order') || '';

function sleep(ms) { return new Promise(resolve => setTimeout(resolve, ms)); }
function labelOf(el) { return (el.getAttribute('aria-label') || el.textContent || '').replace(/\s+/g, ' ').trim(); }
function setStatus(text) { document.getElementById('status').textContent = text; }
function showOrder() { document.getElementById('test-order').textContent = pendingOrder || 'belum ada'; }
function clientDialog() {
  return document.querySelector('dialog.scalar-client--open[open]')
    || [...document.querySelectorAll('dialog')].find(el => el.open)
    || null;
}
function clientRoot() { return clientDialog() || document.body; }
function placeToolbar() {
  const toolbar = document.querySelector('.toolbar');
  const dialog = clientDialog();
  if (dialog && toolbar && toolbar.parentElement !== dialog) dialog.prepend(toolbar);
  if (toolbar) document.documentElement.style.setProperty('--docs-toolbar-height', toolbar.offsetHeight + 'px');
}

function renderScenarios() {
  const panel = document.getElementById('scenario-panel');
  const groups = [];
  scenarios.forEach((item, index) => {
    let group = groups.find(entry => entry.name === item[0]);
    if (!group) {
      group = { name: item[0], items: [] };
      groups.push(group);
    }
    group.items.push({ item, index });
  });
  panel.innerHTML = groups.map(group =>
    '<div class="scenario-group"><b>' + group.name + '</b><div>' +
    group.items.map(entry => '<button type="button" data-i="' + entry.index + '">' + entry.item[1] + '</button>').join('') +
    '</div></div>'
  ).join('');
}

function setNativeValue(el, value) {
  const proto = el instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
  const setter = Object.getOwnPropertyDescriptor(proto, 'value') && Object.getOwnPropertyDescriptor(proto, 'value').set;
  if (setter) setter.call(el, value); else el.value = value;
  el.dispatchEvent(new Event('input', { bubbles: true }));
  el.dispatchEvent(new Event('change', { bubbles: true }));
}

function pathRow(param) {
  const root = clientRoot();
  return [...root.querySelectorAll('tr, [role="row"]')].find(el => (el.innerText || '').includes(param));
}
function pathField(row) {
  return row && [...row.querySelectorAll('input[type="text"], textarea')]
    .find(el => (el.placeholder || '') === 'Value' || el.type === 'text');
}
function pathButton(row) {
  return row && [...row.querySelectorAll('button')].find(el => labelOf(el) && !/more information|enabled/i.test(labelOf(el)));
}
function currentPathValue(param) {
  const row = pathRow(param);
  const field = pathField(row);
  if (field && field.value) return field.value.trim();
  const button = pathButton(row);
  return button ? labelOf(button) : '';
}
function addValueItem() {
  return [...document.querySelectorAll('[role="menuitem"], button')]
    .filter(el => !el.closest('.toolbar'))
    .find(el => labelOf(el) === 'Add value' && el.getBoundingClientRect().height > 0);
}

async function fillClientValue(param, value, current) {
  if (!param || !value) return false;
  for (let i = 0; i < 16; i++) {
    if (current !== runId) return false;
    if (currentPathValue(param) === value) return true;
    const row = pathRow(param);
    const field = pathField(row);
    if (field) {
      setNativeValue(field, value);
      field.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
      field.blur();
      await sleep(120);
      if (currentPathValue(param) === value) return true;
    }
    const valueButton = pathButton(row);
    if (valueButton && !addValueItem()) {
      valueButton.click();
      for (let wait = 0; wait < 8 && !addValueItem() && !pathField(pathRow(param)); wait++) await sleep(80);
    }
    const add = addValueItem();
    if (add) add.click();
    await sleep(120);
  }
  return currentPathValue(param) === value;
}

async function holdClientValue(param, value, current) {
  let stable = 0;
  for (let i = 0; i < 18; i++) {
    if (current !== runId) return false;
    if (currentPathValue(param) === value) {
      stable += 1;
      if (stable >= 4) return true;
    } else {
      stable = 0;
      await fillClientValue(param, value, current);
    }
    await sleep(150);
  }
  return currentPathValue(param) === value;
}

async function createPendingOrder() {
  const response = await fetch('/api/orders', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-Idempotency-Key': crypto.randomUUID()
    },
    body: JSON.stringify({ table_code: 'A12', notes: 'Order tes dokumentasi', items: [{ menu_item_id: 1, quantity: 1 }] })
  });
  const json = await response.json();
  const number = json.data && json.data.order_number;
  if (!number) throw new Error(json.message || 'Gagal membuat order');
  pendingOrder = number;
  sessionStorage.setItem('mejaku_docs_order', number);
  showOrder();
  return number;
}

async function resolvePath(kind) {
  if (kind === 'ORDER') {
    if (pendingOrder) {
      const check = await fetch('/api/orders/' + pendingOrder, { headers: { Accept: 'application/json' } });
      const json = await check.json();
      if (check.ok && json.data && json.data.payment_status === 'pending') return pendingOrder;
    }
    return createPendingOrder();
  }
  if (kind === 'ORDER_OR_PAID') return pendingOrder || 'MJK-47300-FZ';
  return kind;
}

async function applyToken() {
  if (!adminToken) return false;
  const root = clientRoot();
  const authButton = [...root.querySelectorAll('button')].find(el => labelOf(el).startsWith('Authentication'));
  if (authButton && authButton.getAttribute('aria-expanded') === 'false') {
    authButton.click();
    await sleep(200);
  }
  const selected = (root.innerText || '').includes('bearerAuth');
  if (!selected) {
    const picker = [...root.querySelectorAll('button')].find(el => labelOf(el).includes('Select Auth Type') || labelOf(el).includes('bearerAuth'));
    if (picker && !labelOf(picker).includes('bearerAuth')) {
      picker.click();
      await sleep(200);
      const bearer = [...document.querySelectorAll('button, [role="option"], [role="menuitem"], div')]
        .find(el => (el.textContent || '').trim() === 'bearerAuth');
      if (bearer) bearer.click();
      await sleep(200);
    }
  }
  const input = [...root.querySelectorAll('input')].find(el => (el.placeholder || '') === 'Token' || (el.getAttribute('aria-label') || '') === 'Token');
  if (!input) return false;
  setNativeValue(input, adminToken);
  return true;
}

function narrowScreen() {
  return window.matchMedia('(max-width: 1023px)').matches;
}
async function closeSidebar() {
  for (let i = 0; i < 10; i++) {
    const hide = [...document.querySelectorAll('button')].find(el => labelOf(el) === 'Hide sidebar');
    if (hide) { hide.click(); return; }
    if ([...document.querySelectorAll('button')].some(el => labelOf(el) === 'Show sidebar')) return;
    await sleep(150);
  }
}
async function openSidebar() {
  if (narrowScreen()) {
    await closeSidebar();
    return;
  }
  for (let i = 0; i < 10; i++) {
    const show = [...document.querySelectorAll('button')].find(el => labelOf(el) === 'Show sidebar');
    if (show) { show.click(); return; }
    if ([...document.querySelectorAll('button')].some(el => labelOf(el) === 'Hide sidebar')) return;
    await sleep(150);
  }
}

async function runScenario(index) {
  const current = ++runId;
  const item = scenarios[index];
  document.querySelectorAll('#scenario-panel button').forEach(el => el.classList.remove('active'));
  const active = document.querySelector('#scenario-panel button[data-i="' + index + '"]');
  if (active) active.classList.add('active');
  document.getElementById('scenario-panel').classList.remove('open');
  setStatus('Membuka ' + item[1] + '...');
  try {
    const payload = { path: item[2], method: item[3] };
    if (item[4]) payload.example = item[4];
    modal.route(payload);
    await sleep(350);
    if (current !== runId) return;
    if (item[5]) {
      const pathValue = await resolvePath(item[5]);
      if (current !== runId) return;
      const filled = await holdClientValue('orderNumber', pathValue, current);
      if (current !== runId) return;
      if (!filled) throw new Error('Nomor order belum terpasang');
    }
    if (item[2].startsWith('/api/admin/') && !item[2].includes('/auth/login')) await applyToken();
    if (narrowScreen()) await closeSidebar();
    setStatus(item[1] + ' siap. Klik Send.');
  } catch (error) {
    setStatus(error.message || 'Gagal membuka skenario');
  }
}

renderScenarios();
showOrder();

document.getElementById('toggle-scenarios').addEventListener('click', () => {
  document.getElementById('scenario-panel').classList.toggle('open');
});
document.getElementById('scenario-panel').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  if (button) runScenario(Number(button.dataset.i));
});
document.addEventListener('click', (event) => {
  if (!narrowScreen()) return;
  const button = event.target.closest('button');
  if (!button || button.closest('.toolbar')) return;
  const label = labelOf(button);
  if (label === 'Hide sidebar' || label === 'Show sidebar' || label === 'Search') return;
  if (/Open Group|Close Group/.test(label)) return;
  const inSidebar = button.closest('.scalar-sidebar-items') || /HTTP Method:/.test(label);
  if (!inSidebar) return;
  setTimeout(() => { if (narrowScreen()) closeSidebar(); }, 80);
});
document.getElementById('make-order').addEventListener('click', async (event) => {
  const button = event.currentTarget;
  button.textContent = 'Membuat order...';
  try {
    await createPendingOrder();
    button.textContent = 'Order pending siap';
  } catch (error) {
    button.textContent = 'Gagal buat order';
  }
});
document.getElementById('use-admin-token').addEventListener('click', async (event) => {
  const button = event.currentTarget;
  button.textContent = 'Mengambil token...';
  try {
    const response = await fetch('/api/admin/auth/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify({ email: 'admin@mejaku.local', password: 'admin123' })
    });
    const json = await response.json();
    const token = json.data && json.data.token;
    if (!token) throw new Error('Login gagal');
    adminToken = token;
    sessionStorage.setItem('mejaku_docs_token', token);
    const applied = await applyToken();
    if (navigator.clipboard) navigator.clipboard.writeText(token).catch(() => {});
    button.textContent = applied ? 'Token admin terpasang' : 'Token siap';
  } catch (error) {
    button.textContent = 'Gagal ambil token';
  }
});

try {
  const workspaceStore = createWorkspaceStore();
  await workspaceStore.addDocument({ name: 'mejaku', url: '/api/docs.json' });
  modal = createApiClientModal({
    el: document.getElementById('scalar-client'),
    workspaceStore,
    options: { hideClientButton: true },
  });
  modal.open({ path: '/api/menu', method: 'get' });
  placeToolbar();
  setInterval(placeToolbar, 300);
  await openSidebar();
  setStatus(narrowScreen()
    ? 'Buka sidebar untuk memilih endpoint. Scroll hanya di halaman itu.'
    : 'Pilih endpoint di kiri. Scroll hanya di halaman itu.');
} catch (error) {
  document.getElementById('boot-error').style.display = 'block';
  setStatus(error.message || 'Gagal memuat client');
}
</script>
</body>
</html>
HTML;

        return response($html)->header('Content-Type', 'text/html; charset=utf-8');
    }

    public function yaml(): Response
    {
        $path = base_path('swagger.yaml');

        if (!file_exists($path)) {
            return response('swagger.yaml tidak ditemukan.', 404);
        }

        return response(file_get_contents($path))
            ->header('Content-Type', 'application/yaml; charset=utf-8')
            ->header('Cache-Control', 'no-cache, must-revalidate');
    }

    public function json(): JsonResponse
    {
        $path = base_path('swagger.yaml');

        if (!file_exists($path)) {
            return response()->json(['success' => false, 'message' => 'swagger.yaml tidak ditemukan.'], 404);
        }

        try {
            $spec = \Symfony\Component\Yaml\Yaml::parseFile($path);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Gagal parse swagger.yaml: '.$e->getMessage()], 500);
        }

        return response()->json($spec);
    }
}
