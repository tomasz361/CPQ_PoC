const app = document.getElementById('app'), $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
const config = $('#config'), save = $('#save'), ask = $('#ask');
const money = (p) => new Intl.NumberFormat('en-GB', { style: 'currency', currency: 'GBP' }).format(p / 100);
const el = (tag, props = {}, ...kids) => { const e = Object.assign(document.createElement(tag), props); e.append(...kids); return e; };
const legend = (g) => $(`[data-group="${g}"] legend`).textContent;

async function post(url, body) {
  let r;
  try { r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': app.dataset.csrf }, body: JSON.stringify(body) }); }
  catch { throw new Error("The server can't be reached. Check your connection and try again."); }
  const data = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(data.error || (r.redirected ? 'Your session has expired. Sign in again.' : 'Something went wrong. Try again.'));
  return data;
}
function state() {
  const selections = {};
  for (const i of $$('input[type=radio]:checked', config)) selections[i.name] = i.value;
  return { selections, ral_code: config.ral_code.value, quantity: save.quantity.valueAsNumber, discount_bp: Math.round(save.discount.valueAsNumber * 100) };
}

let turn = 0;
async function refresh() {
  const mine = ++turn, s = state();
  draw();
  $('.ral').hidden = s.selections.finish !== 'RAL';
  $('button', save).disabled = true; // until the server has checked exactly what is on screen
  try {
    const r = await post('/api/evaluate', s);
    if (mine === turn) show(r);
  } catch (e) {
    if (mine === turn) show({ valid: false, violations: [{ message: e.message }], missing: [], conflicts: {}, price: null, bom: null });
  }
}
function show(r) {
  const status = $('#status');
  status.className = 'status ' + (r.valid ? 'ok' : r.violations.length ? 'bad' : '');
  status.textContent = r.valid ? 'Valid: ' + r.product_code : r.violations.length ? "This can't be quoted" : 'Still to choose: ' + r.missing.map((g) => legend(g).toLowerCase()).join(', ');
  $('#problems').replaceChildren(...r.violations.map((v) => el('li', { textContent: v.message })));
  for (const f of $$('fieldset', config)) {
    const clash = r.conflicts[f.dataset.group] || {};
    for (const o of $$('.option', f)) o.classList.toggle('clash', $('input', o).value in clash);
    const why = $('.why', f), text = [...new Set(Object.values(clash))].join(' ');
    why.textContent = text; why.hidden = !text;
  }
  $('button', save).disabled = !r.valid;
  $('#money').hidden = $('#bom').hidden = !r.valid;
  if (!r.valid) return;
  const p = r.price, line = (k, v, c = '') => { const d = el('div', { className: c }, el('dt', { textContent: k }), el('dd', { textContent: v })); return d; };
  $('#price').replaceChildren(
    line('Cost each', money(p.unit_cost)), line('List price each', money(p.list_price)),
    ...(p.quantity_break_bp ? [line('Quantity saving', p.quantity_break_bp / 100 + '%')] : []),
    line('Price each', money(p.unit_price)), line('Total ex VAT', money(p.net), 'sum'), line(`VAT ${p.vat_bp / 100}%`, money(p.vat)), line('Total inc VAT', money(p.gross)),
    line('Gross margin', `${money(p.margin)} (${(p.margin_bp / 100).toFixed(1)}%)`));
  const w = $('#margin-warning'); w.hidden = !p.below_minimum; w.textContent = `Margin is below the ${p.minimum_margin_bp / 100}% minimum.`;
  $('#bom tbody').replaceChildren(...r.bom.map((l) => el('tr', {}, el('td', { className: 'code', textContent: l.part }), el('td', { textContent: l.name }),
    ...[l.per_unit, l.total.toLocaleString('en-GB'), money(l.unit_cost)].map((t) => el('td', { className: 'n', textContent: t })))));
}
function draw() {
  const on = (g) => $(`input[name=${g}]:checked`, config)?.dataset || {};
  const w = (Number(on('size').cutoutMm) || 95) * 0.42, half = w / 2;
  const spread = half + Math.tan((Number(on('optic').degrees) || 36) * Math.PI / 360) * 146;
  $('#cone').setAttribute('d', `M${160 - half} 24H${160 + half}L${160 + spread} 170H${160 - spread}Z`);
  const ring = $('#ring'); ring.setAttribute('x', 160 - half - 5); ring.setAttribute('width', w + 10); ring.setAttribute('fill', on('finish').swatch || '#8a9794');
  const lm = Number(on('flux').lumens) || 0;
  $('#cone').setAttribute('opacity', lm ? 0.55 + lm / 6500 : 0.3);
  app.style.setProperty('--light', { K27: '#ffc98a', K30: '#ffdcae', K40: '#f3f1ea' }[$('input[name=cct]:checked', config)?.value] || '#ffe2b0');
}
function apply(c) {
  for (const [g, o] of Object.entries(c.selections || {})) { const i = $(`input[name=${g}][value=${o}]`, config); if (i) i.checked = true; }
  if (c.quantity) save.quantity.value = c.quantity;
  if (c.discount_bp) save.discount.value = c.discount_bp / 100;
  if (c.ral_code) config.ral_code.value = c.ral_code;
  if (c.customer) save.customer.value = c.customer;
  if (c.project) save.project.value = c.project;
  refresh();
}

ask.addEventListener('submit', async (e) => {
  e.preventDefault();
  const box = $('#suggestions'), button = $('button', ask);
  button.disabled = true; button.textContent = 'Reading…'; box.replaceChildren();
  try {
    const r = await post('/api/interpret', { request: $('#request').value });
    const items = r.choices.map((c) => ({ text: `${c.group_label}: ${c.label}`, quote: c.quote, set: { selections: { [c.group]: c.option } } }));
    if (r.quantity) items.push({ text: `Quantity: ${r.quantity.toLocaleString('en-GB')}`, set: { quantity: r.quantity } });
    if (r.ral_code) items.push({ text: `RAL number: ${r.ral_code}`, set: { ral_code: r.ral_code } });
    if (!items.length) { box.append(el('p', { textContent: 'Nothing in that text matches an option. Mention things like light output, cut-out, beam angle or finish.' })); return; }
    for (const i of items) {
      i.box = el('input', { type: 'checkbox', checked: true });
      box.append(el('label', {}, i.box, ' ' + i.text + ' ', ...(i.quote ? [el('q', { textContent: i.quote })] : [])));
    }
    if (r.conflicts.length) box.append(el('p', { className: 'alert', textContent: "These don't work together: " + r.conflicts.join(' ') }));
    if (r.unmatched.length) box.append(el('p', { textContent: 'Not offered in this range: ' + r.unmatched.join(', ') + '.' }));
    if (r.missing.length) box.append(el('p', { textContent: 'Ask the customer about: ' + r.missing.join(', ').toLowerCase() + '.' }));
    const use = el('button', { type: 'button', textContent: 'Apply ticked options' });
    use.addEventListener('click', () => {
      const all = { selections: {} };
      for (const i of items) if (i.box.checked) { Object.assign(all.selections, i.set.selections); if (i.set.quantity) all.quantity = i.set.quantity; if (i.set.ral_code) all.ral_code = i.set.ral_code; }
      box.replaceChildren(); apply(all);
    });
    box.append(use);
  } catch (err) { box.append(el('p', { className: 'alert', textContent: err.message })); }
  finally { button.disabled = false; button.textContent = 'Suggest options'; }
});
config.addEventListener('submit', (e) => e.preventDefault());
config.addEventListener('change', refresh);
let wait; const soon = () => { $('button', save).disabled = true; turn++; clearTimeout(wait); wait = setTimeout(refresh, 200); };
config.ral_code.addEventListener('input', soon); save.quantity.addEventListener('input', soon); save.discount.addEventListener('input', soon);
save.addEventListener('submit', async (e) => {
  e.preventDefault();
  const button = $('button', save), error = $('#save-error'); button.disabled = true; error.hidden = true;
  try { location.href = (await post('/api/quotes', { ...state(), customer: save.customer.value, project: save.project.value })).url; }
  catch (err) { error.textContent = err.message; error.hidden = false; button.disabled = false; }
});
apply(JSON.parse(app.dataset.start) || {});
