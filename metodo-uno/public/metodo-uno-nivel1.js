'use strict';

const STEPS = ['','Inicio','Su empresa','Su negocio','Recursos'];
const PCTS  = [0, 0, 33, 66, 90];
let cur = 1;

function updateHeader(n) {
  document.getElementById('pbar').style.width   = (PCTS[n] ?? 100) + '%';
  document.getElementById('plabel').textContent = STEPS[n] ?? 'Listo';
}

function showPage(n) {
  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  const pg = document.getElementById('page-' + n);
  if (pg) pg.classList.add('active');
  cur = n;
  updateHeader(n);
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function goTo(n) {
  if (n > cur && !validate(cur)) return;
  showPage(n);
}

const REQUIRED = {
  2: ['empresa','contacto','cargo','telefono','email','rubro'],
  3: ['productos','mas-rentable','vender-mas'],
  4: ['sitios-ref','competencia','exito','pregunta-clientes'],
};

function validate(n) {
  let ok = true;
  (REQUIRED[n] || []).forEach(id => {
    const el = document.getElementById(id);
    if (!el || el.value.trim()) return;
    el.classList.add('invalid');
    el.addEventListener('input', () => el.classList.remove('invalid'), { once: true });
    if (ok) el.focus();
    ok = false;
  });
  if (n === 2 && !document.querySelector('input[name="antiguedad"]:checked')) {
    const grp = document.getElementById('grp-antiguedad');
    grp.style.outline = '2px solid rgba(228,70,43,.5)';
    grp.style.borderRadius = '8px';
    setTimeout(() => { grp.style.outline = ''; }, 2000);
    ok = false;
  }
  return ok;
}

// Selección de chips vía evento `change` del input nativo (fuente de verdad).
// Antes el onclick en un <label> que envuelve al input disparaba doble toggle
// (label + click reenviado al input que vuelve a burbujear) y nada quedaba marcado.
const MAXES = { objetivos: 3 };
document.querySelectorAll('.ci input[type="checkbox"]').forEach(inp => {
  inp.addEventListener('change', () => {
    const max = MAXES[inp.name];
    if (inp.checked && max && document.querySelectorAll(`input[name="${inp.name}"]:checked`).length > max) {
      inp.checked = false;   // no superar el máximo permitido
    }
    inp.closest('.ci').classList.toggle('on', inp.checked);
  });
});
document.querySelectorAll('.ri input[type="radio"]').forEach(inp => {
  inp.addEventListener('change', () => {
    document.querySelectorAll(`.ri input[name="${inp.name}"]`).forEach(r =>
      r.closest('.ri').classList.toggle('on', r.checked));
  });
});

function checked(name) {
  return [...document.querySelectorAll(`input[name="${name}"]:checked`)].map(i => i.value);
}
function val(id) { const el = document.getElementById(id); return el ? el.value.trim() : ''; }

function leadSid() {
  let s = sessionStorage.getItem('metodoSid');
  if (!s) { s = 'metodo-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8); sessionStorage.setItem('metodoSid', s); }
  return s;
}

function collect() {
  return {
    session_id: leadSid(),
    hp: val('hp-website'),               // honeypot anti-spam (debe quedar vacío)
    empresa: val('empresa'), contacto: val('contacto'), cargo: val('cargo'),
    telefono: val('telefono'), email: val('email'), sitio: val('sitio'), redes: val('redes'),
    rubro: val('rubro'),
    antiguedad: document.querySelector('input[name="antiguedad"]:checked')?.value ?? '',
    productos: val('productos'),
    clientes: checked('clientes'), objetivos: checked('objetivos'),
    masRentable: val('mas-rentable'), venderMas: val('vender-mas'),
    recursos: checked('recursos'),
    sitiosRef: val('sitios-ref'), competencia: val('competencia'),
    exito: val('exito'), preguntaClientes: val('pregunta-clientes'), infoExtra: val('info-extra'),
  };
}

async function submitForm() {
  if (!validate(4)) return;
  const data = collect();

  // Loading full-page
  document.body.innerHTML = `
    ${document.querySelector('.top-bar').outerHTML.replace('</div></div>','').replace(/<div class="prog-bar"[^>]*>/, '<div class="prog-bar" style="width:95%">') + '</div></div>'}
    <div class="loading-page">
      <div class="spinner"></div>
      <div class="loading-title">Analizando tu diagnóstico...</div>
      <div class="loading-sub">Preparando un resumen personalizado para tu empresa</div>
    </div>
    <div class="glow glow--a"></div>
    <div class="glow glow--b"></div>`;

  try {
    const res  = await fetch('/metodo-uno/public/diagnostico.php', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
    });
    const json = await res.json();
    renderThankYou(json.diagnostico ?? null, json.error ?? null, data);
  } catch (e) {
    renderThankYou(null, 'Error de conexión. El equipo de Infouno se comunicará con vos a la brevedad.', data);
  }
}

const PASOS = [['①','Descubrir'],['②','Diagnosticar'],['③','Diseñar'],['④','Construir'],['⑤','Potenciar']];

function renderThankYou(diagnostico, error, data) {
  const stepsHTML = PASOS.map(([num, name], i) => `
    <div class="step-row ${i === 1 ? 'step-active' : ''}">
      <div class="step-num">${num}</div>
      <div class="step-name">${name}</div>
    </div>
    ${i < PASOS.length - 1 ? `<div class="step-connector"><div class="step-line-dot"><div class="step-line-inner"></div></div><div></div></div>` : ''}
  `).join('');

  const empresa = (data && data.empresa) ? data.empresa : '';
  const fecha   = new Date().toLocaleDateString('es-AR', { day: '2-digit', month: 'long', year: 'numeric' });

  // El navegador usa el <title> como nombre sugerido del PDF.
  if (diagnostico) document.title = 'Diagnostico Metodo UNO' + (empresa ? ' - ' + empresa : '');

  // Portada: oculta en pantalla, visible solo en el PDF (ver @media print).
  const headHTML = diagnostico ? `
    <div class="pdf-head">
      <div class="pdf-brand"><img src="/assets/logo-transparente-512.png" alt="" width="30" height="30">infouno<b>.ia</b></div>
      <div class="pdf-right"><div class="pdf-doc">Diagnóstico Método UNO® — Nivel 1</div>
      <div class="pdf-meta">${empresa ? esc(empresa) + ' · ' : ''}${fecha}</div></div>
    </div>` : '';

  const diagHTML = diagnostico ? `
    <div class="diag-card">
      <h3>Resumen de diagnóstico preliminar</h3>
      <div class="diag-content">${esc(diagnostico)}</div>
    </div>
    <div class="pdf-actions">
      <button class="btn btn-primary" id="btn-pdf" type="button">Descargar diagnóstico en PDF</button>
    </div>` : '';

  const errHTML = error ? `<div class="err-box" style="display:block">${esc(error)}</div>` : '';

  document.body.innerHTML = `
    <div class="glow glow--a"></div>
    <div class="glow glow--b"></div>
    <div class="top-bar">
      <div class="top-bar__inner">
        <a class="brand" href="/index.html">infouno<b>.ia</b></a>
        <div class="prog-wrap"><div class="prog-bar" style="width:100%"></div></div>
        <div class="prog-label">Listo</div>
      </div>
    </div>
    <div class="proceso-section">
      <div class="wrap">
        ${headHTML}
        <div class="no-print" style="text-align:center;margin-bottom:36px">
          <div class="success-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="#7AB317" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
          </div>
          <h2 style="font-size:clamp(1.5rem,3.5vw,2rem);font-weight:600;margin-bottom:10px">¡Diagnóstico enviado!</h2>
          <p style="color:var(--muted);font-size:.95rem">Nuestro equipo lo revisará y te contactará a la brevedad.</p>
        </div>

        <div class="proceso-title">Método UNO®</div>
        <div class="steps-track">${stepsHTML}</div>

        <div class="thankyou-card">
          <h2>Gracias por completar este diagnóstico.</h2>
          <p>Con esta información prepararemos una propuesta personalizada y coordinaremos una reunión para definir la estrategia digital de su empresa.</p>
        </div>

        ${diagHTML}
        ${errHTML}
      </div>
    </div>`;

  // Listener (no inline onclick: la CSP del sitio solo admite scripts propios).
  const btnPdf = document.getElementById('btn-pdf');
  if (btnPdf) btnPdf.addEventListener('click', () => window.print());
}

function esc(s) {
  return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

/* ── Botones del wizard ──────────────────────────────────────────────────── */
// Delegado en document: sin onclick inline (la CSP solo admite scripts propios) y sigue
// funcionando después de que document.body.innerHTML reemplaza el contenido.
document.addEventListener('click', function (e) {
  var go = e.target.closest('[data-goto]');
  if (go) { goTo(parseInt(go.getAttribute('data-goto'), 10)); return; }
  if (e.target.closest('[data-submit]')) submitForm();
});
