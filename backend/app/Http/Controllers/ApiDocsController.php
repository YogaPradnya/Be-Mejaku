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
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MejaKu API Docs — Testing Interaktif</title>
<style>
  body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
  .topbar {
    position: sticky; top: 0; z-index: 2147483000;
    padding: 10px 16px; background: #0f172a; color: #e2e8f0;
    font-size: 13px; line-height: 1.6;
  }
  .topbar b { color: #fff; }
  .topbar code { background: #1e293b; padding: 1px 6px; border-radius: 6px; color: #fcd34d; }
  .cats { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
  .cats a {
    color: #e2e8f0; text-decoration: none; border: 1px solid #334155;
    border-radius: 999px; padding: 2px 10px; background: #1e293b;
  }
  .cats a:hover, .scenarios button:hover, .scenarios button.active { border-color: #fcd34d; color: #fcd34d; }
  .scenarios { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; max-height: 92px; overflow: auto; }
  .scenarios button, #use-admin-token, #make-order {
    color: #e2e8f0; border: 1px solid #334155; border-radius: 999px;
    padding: 2px 10px; background: #1e293b; font: inherit; cursor: pointer;
  }
  #test-order { color: #fcd34d; }
  .references-request-viewport {
    top: var(--docs-topbar, 150px) !important;
    height: calc(100% - var(--docs-topbar, 150px)) !important;
  }
</style>
</head>
<body>
<div class="topbar">
  <b>Tes cepat:</b> klik skenario, lalu <b>Send</b>. Nilai sudah terisi.
  Endpoint 🔒: klik <b>Pakai token admin</b> dulu.
  Order tes: <code id="test-order">belum ada</code>
  <div class="cats">
    <a href="#tag-group/pelanggan">Pelanggan</a>
    <a href="#tag-group/dashboard">Dashboard</a>
    <a href="#tag-group/khusus-admin">Khusus Admin</a>
    <a href="#tag-group/dokumentasi">Dokumentasi</a>
    <button type="button" id="use-admin-token">Pakai token admin</button>
    <button type="button" id="make-order">Buat order pending</button>
  </div>
  <div class="scenarios" id="scenarios"></div>
</div>
<script id="api-reference" data-url="/api/docs.yaml"></script>
<script src="https://cdn.jsdelivr.net/npm/@scalar/api-reference"></script>
<script>
const scenarios = [
  ['Login admin', '#tag/admin-auth/POST/api/admin/auth/login', 'post /api/admin/auth/login', 'Login admin', ''],
  ['Login karyawan', '#tag/admin-auth/POST/api/admin/auth/login', 'post /api/admin/auth/login', 'Login karyawan', ''],
  ['Password salah', '#tag/admin-auth/POST/api/admin/auth/login', 'post /api/admin/auth/login', 'Password salah', ''],
  ['Daftar meja', '#tag/meja/GET/api/tables', 'get /api/tables', '', ''],
  ['Meja A12', '#tag/meja/GET/api/tables/{code}', 'get /api/tables/{code}', '', 'A12'],
  ['Meja B05', '#tag/meja/GET/api/tables/{code}', 'get /api/tables/{code}', '', 'B05'],
  ['Take Away', '#tag/meja/GET/api/tables/{code}', 'get /api/tables/{code}', '', 'TAKEAWAY'],
  ['Meja salah', '#tag/meja/GET/api/tables/{code}', 'get /api/tables/{code}', '', 'ZZ99'],
  ['Menu', '#tag/menu-publik/GET/api/menu', 'get /api/menu', '', ''],
  ['Detail menu', '#tag/menu-publik/GET/api/menu/{slug}', 'get /api/menu/{slug}', '', 'nasi-campur-bali-agung'],
  ['Menu salah', '#tag/menu-publik/GET/api/menu/{slug}', 'get /api/menu/{slug}', '', 'menu-tidak-ada'],
  ['Order dine-in', '#tag/order/POST/api/orders', 'post /api/orders', 'Makan di tempat', ''],
  ['Order Take Away', '#tag/order/POST/api/orders', 'post /api/orders', 'Take Away', ''],
  ['Order promo', '#tag/order/POST/api/orders', 'post /api/orders', 'Pakai promo HEMAT5K', ''],
  ['Promo valid', '#tag/promo/POST/api/promo/validate', 'post /api/promo/validate', 'Promo valid', ''],
  ['Promo kurang', '#tag/promo/POST/api/promo/validate', 'post /api/promo/validate', 'Subtotal di bawah minimum', ''],
  ['QRIS', '#tag/payment/POST/api/payments/{orderNumber}', 'post /api/payments/{orderNumber}', 'QRIS langsung', 'ORDER'],
  ['VA BCA', '#tag/payment/POST/api/payments/{orderNumber}', 'post /api/payments/{orderNumber}', 'VA BCA', 'ORDER'],
  ['Bayar kasir', '#tag/payment/POST/api/payments/{orderNumber}', 'post /api/payments/{orderNumber}', 'Bayar di kasir', 'ORDER'],
  ['Simulasi bayar', '#tag/payment/POST/api/payments/{orderNumber}/simulate', 'post /api/payments/{orderNumber}/simulate', 'Simulasi bayar', 'ORDER'],
  ['Detail order', '#tag/order/GET/api/orders/{orderNumber}', 'get /api/orders/{orderNumber}', '', 'ORDER_OR_PAID'],
  ['Buka shift', '#tag/shift/POST/api/admin/shifts/open', 'post /api/admin/shifts/open', 'Modal 50.000', ''],
  ['Tutup kas pas', '#tag/shift/POST/api/admin/shifts/close', 'post /api/admin/shifts/close', 'Kas pas', ''],
  ['Tutup ada selisih', '#tag/shift/POST/api/admin/shifts/close', 'post /api/admin/shifts/close', 'Ada selisih', ''],
  ['Kas keluar', '#tag/shift/POST/api/admin/shifts/cash-movements', 'post /api/admin/shifts/cash-movements', 'Kas keluar', ''],
  ['Kas masuk', '#tag/shift/POST/api/admin/shifts/cash-movements', 'post /api/admin/shifts/cash-movements', 'Kas masuk', ''],
  ['Buka toko', '#tag/toko/PUT/api/admin/store/status', 'put /api/admin/store/status', 'Buka toko', ''],
  ['Tutup toko', '#tag/toko/PUT/api/admin/store/status', 'put /api/admin/store/status', 'Tutup toko', ''],
  ['Tandai lunas', '#tag/admin-order/PATCH/api/admin/orders/{orderNumber}/payment', 'patch /api/admin/orders/{orderNumber}/payment', 'Tandai lunas', 'ORDER'],
  ['Batal pesanan', '#tag/admin-order/POST/api/admin/orders/{orderNumber}/cancel', 'post /api/admin/orders/{orderNumber}/cancel', 'Batal dengan alasan', 'ORDER']
];
let runId = 0;
let adminToken = sessionStorage.getItem('mejaku_docs_token') || '';
let pendingOrder = sessionStorage.getItem('mejaku_docs_order') || '';
function sleep(ms) { return new Promise(resolve => setTimeout(resolve, ms)); }
function buttons() { return [...document.querySelectorAll('button')]; }
function labelOf(el) { return (el.getAttribute('aria-label') || el.textContent || '').replace(/\s+/g, ' ').trim(); }
function showOrder() {
  document.getElementById('test-order').textContent = pendingOrder || 'belum ada';
}
function syncTopbar() {
  document.documentElement.style.setProperty('--docs-topbar', document.querySelector('.topbar').offsetHeight + 'px');
}
function placeTopbar() {
  const topbar = document.querySelector('.topbar');
  const dialog = [...document.querySelectorAll('dialog')].find(el => el.open);
  if (dialog) {
    if (topbar.parentElement !== dialog) dialog.prepend(topbar);
  } else if (topbar.parentElement !== document.body) {
    document.body.prepend(topbar);
  }
  syncTopbar();
}
async function closeClient() {
  const topbar = document.querySelector('.topbar');
  if (topbar.parentElement !== document.body) document.body.prepend(topbar);
  const close = buttons().find(el => labelOf(el).includes('Close Client'));
  if (close) { close.click(); await sleep(250); }
}
async function revealOperation(hash, methodPath, current) {
  const tag = hash.split('/')[1];
  let link = [...document.querySelectorAll('a')].find(el => el.getAttribute('href') === hash);
  if (!link && tag) {
    const tagLink = [...document.querySelectorAll('a')].find(el => el.getAttribute('href') === '#tag/' + tag);
    if (tagLink) tagLink.click();
    else {
      const group = hash.includes('/admin/') || ['toko', 'shift', 'statistik', 'admin-auth', 'admin-order', 'admin-pembayaran', 'admin-meja', 'admin-menu', 'laporan-karyawan'].includes(tag)
        ? '#tag-group/dashboard'
        : '#tag-group/pelanggan';
      const groupLink = [...document.querySelectorAll('a')].find(el => el.getAttribute('href') === group);
      if (groupLink) groupLink.click();
      await sleep(200);
      const opened = [...document.querySelectorAll('a')].find(el => el.getAttribute('href') === '#tag/' + tag);
      if (opened) opened.click();
    }
    await sleep(200);
    link = [...document.querySelectorAll('a')].find(el => el.getAttribute('href') === hash);
  }
  if (link) link.click();
  for (let i = 0; i < 30; i++) {
    if (current !== runId) return false;
    const button = buttons().find(el => labelOf(el).includes('Test Request') && labelOf(el).includes(methodPath));
    if (button) {
      button.scrollIntoView({ block: 'center' });
      return true;
    }
    const id = hash.replace(/^#/, '');
    const node = [...document.querySelectorAll('[id]')].find(el => el.id.endsWith(id))
      || document.getElementById('api-1/tag/' + (hash.split('/')[1] || ''));
    if (node) node.scrollIntoView({ block: 'center' });
    else if (link) link.click();
    await sleep(150);
  }
  return false;
}
async function openTest(methodPath, current) {
  for (let i = 0; i < 24; i++) {
    if (current !== runId) return false;
    const button = buttons().find(el => labelOf(el).includes('Test Request') && labelOf(el).includes(methodPath));
    if (button) { button.click(); return true; }
    await sleep(200);
  }
  return false;
}
async function chooseExample(name, current) {
  if (!name) return;
  for (let i = 0; i < 12; i++) {
    if (current !== runId) return;
    const picker = buttons().find(el => labelOf(el).startsWith('Request example'));
    if (picker) {
      if (!labelOf(picker).includes(name)) {
        picker.click();
        await sleep(200);
        const option = [...document.querySelectorAll('button, [role="menuitem"], [role="option"], [role="menuitemradio"]')]
          .filter(el => !el.closest('.topbar'))
          .find(el => labelOf(el) === name || labelOf(el).endsWith(': ' + name) || labelOf(el).includes(name));
        if (option) option.click();
      }
      return;
    }
    await sleep(200);
  }
}
function setNativeValue(el, value) {
  const proto = el instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
  const setter = Object.getOwnPropertyDescriptor(proto, 'value') && Object.getOwnPropertyDescriptor(proto, 'value').set;
  if (setter) setter.call(el, value); else el.value = value;
  el.dispatchEvent(new Event('input', { bubbles: true }));
  el.dispatchEvent(new Event('change', { bubbles: true }));
}
async function fillClientValue(param, value, current) {
  if (!value) return;
  for (let i = 0; i < 12; i++) {
    if (current !== runId) return;
    const client = [...document.querySelectorAll('dialog')].find(el => el.open) || document.body;
    const row = [...client.querySelectorAll('tr, [role="row"]')].find(el => (el.innerText || '').includes(param));
    const field = row && [...row.querySelectorAll('input[type="text"], textarea')]
      .find(el => (el.placeholder || '') === 'Value' || el.type === 'text');
    if (field) {
      setNativeValue(field, value);
      field.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
      field.blur();
      return;
    }
    const valueButton = row && [...row.querySelectorAll('button')].find(el => labelOf(el) && !/more information|enabled/i.test(labelOf(el)));
    if (valueButton && labelOf(valueButton) === value) return;
    if (valueButton) {
      valueButton.click();
      await sleep(200);
      const add = [...document.querySelectorAll('[role="menuitem"], button')]
        .filter(el => !el.closest('.topbar'))
        .find(el => labelOf(el) === 'Add value');
      if (add) add.click();
    }
    await sleep(200);
  }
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
  const dialog = [...document.querySelectorAll('dialog')].find(el => el.open);
  if (!dialog) return false;
  const authButton = [...dialog.querySelectorAll('button')].find(el => labelOf(el).startsWith('Authentication'));
  if (authButton && authButton.getAttribute('aria-expanded') === 'false') {
    authButton.click();
    await sleep(200);
  }
  const selected = (dialog.innerText || '').includes('bearerAuth');
  if (!selected) {
    const picker = [...dialog.querySelectorAll('button')].find(el => labelOf(el).includes('Select Auth Type'));
    if (picker) {
      picker.click();
      await sleep(200);
      const bearer = [...document.querySelectorAll('button, [role="option"], [role="menuitem"], div')]
        .find(el => (el.textContent || '').trim() === 'bearerAuth');
      if (bearer) bearer.click();
      await sleep(200);
    }
  }
  const input = [...dialog.querySelectorAll('input')].find(el => (el.placeholder || '') === 'Token');
  if (!input) return false;
  setNativeValue(input, adminToken);
  return true;
}
document.getElementById('scenarios').innerHTML = scenarios.map((item, index) =>
  '<button type="button" data-i="' + index + '">' + item[0] + '</button>'
).join('');
document.getElementById('scenarios').addEventListener('click', async (event) => {
  const button = event.target.closest('button');
  if (!button) return;
  const current = ++runId;
  const item = scenarios[Number(button.dataset.i)];
  document.querySelectorAll('#scenarios button').forEach(el => el.classList.remove('active'));
  button.classList.add('active');
  try {
    await closeClient();
    if (current !== runId) return;
    location.hash = item[1];
    await revealOperation(item[1], item[2], current);
    await chooseExample(item[3], current);
    if (current !== runId) return;
    const pathValue = await resolvePath(item[4]);
    if (current !== runId) return;
    await openTest(item[2], current);
    if (current !== runId) return;
    const param = item[2].includes('{code}') ? 'code' : item[2].includes('{slug}') ? 'slug' : item[2].includes('{orderNumber}') ? 'orderNumber' : '';
    await fillClientValue(param, pathValue, current);
    await applyToken();
  } catch (error) {
    document.getElementById('test-order').textContent = error.message || 'gagal';
  }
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
    button.textContent = applied ? 'Token admin terpasang' : 'Token siap, buka Test Request lalu klik lagi';
  } catch (error) {
    button.textContent = 'Gagal ambil token';
  }
});
showOrder();
syncTopbar();
window.addEventListener('resize', syncTopbar);
setInterval(placeTopbar, 250);
</script>
</body>
</html>
HTML;

        return response($html)->header('Content-Type', 'text/html');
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
