'use strict';

/* ── Configuración de pasos ──────────────────────────────────────────────── */
const STEPS = ['', 'Inicio', 'Tu empresa', 'Fase A', 'Fase B', 'Fase C', 'Fase D'];
const PCTS  = [0, 0, 16, 33, 50, 66, 83];
let cur = 1;

/* ── Agenda: misma página de reservas que usa el home (window.INFOUNO.agenda) ──
   Reutiliza la agenda ya configurada del sitio (Cal.com → consultoría 15 min, con
   videollamada + confirmación por mail). Si se vacía, el botón "Turno para
   videollamada" no se muestra (solo queda el de WhatsApp). */
const AGENDA_URL = 'https://cal.com/infouno/consultoria-15-min';

/* ── Session ID ──────────────────────────────────────────────────────────── */
function getSessionId() {
  let sid = sessionStorage.getItem('metodo2Sid');
  if (!sid) {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
      sid = crypto.randomUUID();
    } else {
      sid = 'metodo2-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
    }
    sessionStorage.setItem('metodo2Sid', sid);
  }
  return sid;
}

/* ── UTM (trazabilidad del lead, espejo del home) ────────────────────────── */
function captureUTM() {
  try {
    var qs = new URLSearchParams(window.location.search);
    ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function (k) {
      var v = qs.get(k);
      if (v) sessionStorage.setItem('m2_' + k, v);
    });
  } catch (e) { /* sessionStorage/URL no disponibles: seguimos sin UTM */ }
}
function getUTM() {
  function g(k) { try { return sessionStorage.getItem('m2_' + k) || ''; } catch (e) { return ''; } }
  return { utm_source: g('utm_source'), utm_medium: g('utm_medium'), utm_campaign: g('utm_campaign') };
}
captureUTM(); // corre al cargar: retiene los UTM aunque el usuario recorra los pasos

/* ── Navegación ──────────────────────────────────────────────────────────── */
function updateHeader(n) {
  document.getElementById('pbar').style.width   = (PCTS[n] !== undefined ? PCTS[n] : 100) + '%';
  document.getElementById('plabel').textContent = STEPS[n] || 'Resultado';
}

function showPage(n) {
  document.querySelectorAll('.page').forEach(function(p) { p.classList.remove('active'); });
  var pg = document.getElementById('page-' + n);
  if (pg) pg.classList.add('active');
  cur = n;
  updateHeader(n);
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function goTo(n) {
  if (n > cur && !validate(cur)) return;
  showPage(n);
}

/* ── Validación ──────────────────────────────────────────────────────────── */
// Campos de texto requeridos por página
var REQUIRED_TEXT = {
  2: ['empresa', 'contacto', 'email'],
};

// Grupos de radio requeridos por página
var REQUIRED_RADIO = {
  3: ['a2', 'a3'],
  4: ['b1', 'b2', 'b3'],
  5: ['c1', 'c2', 'c3'],
  6: ['d1', 'd2', 'd3'],
};

// Validación especial para página 3: hours_per_week numérico > 0
function validatePage3Extra() {
  var el = document.getElementById('hours_per_week');
  var v = el ? parseFloat(el.value) : NaN;
  if (!el || isNaN(v) || v < 0) {
    el.classList.add('invalid');
    el.addEventListener('input', function() { el.classList.remove('invalid'); }, { once: true });
    el.focus();
    return false;
  }
  return true;
}

function highlightGroup(groupId) {
  var grp = document.getElementById('grp-' + groupId);
  if (!grp) return;
  grp.style.outline = '2px solid rgba(228,70,43,.5)';
  grp.style.borderRadius = '8px';
  grp.style.padding = '6px';
  setTimeout(function() {
    grp.style.outline = '';
    grp.style.padding = '';
  }, 2200);
}

function validate(n) {
  var ok = true;

  // Campos de texto
  (REQUIRED_TEXT[n] || []).forEach(function(id) {
    var el = document.getElementById(id);
    if (!el) return;
    var empty = el.value.trim() === '';
    if (id === 'email' && !empty) {
      // Validación básica de email
      empty = !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value.trim());
    }
    if (empty) {
      el.classList.add('invalid');
      el.addEventListener('input', function() { el.classList.remove('invalid'); }, { once: true });
      if (ok) el.focus();
      ok = false;
    }
  });

  // Validación especial horas (página 3)
  if (n === 3) {
    var hoursEl = document.getElementById('hours_per_week');
    var hv = hoursEl ? hoursEl.value.trim() : '';
    if (hv === '' || isNaN(parseFloat(hv)) || parseFloat(hv) < 0) {
      hoursEl.classList.add('invalid');
      hoursEl.addEventListener('input', function() { hoursEl.classList.remove('invalid'); }, { once: true });
      if (ok) hoursEl.focus();
      ok = false;
    }
  }

  // Grupos de radio
  (REQUIRED_RADIO[n] || []).forEach(function(name) {
    if (!document.querySelector('input[name="' + name + '"]:checked')) {
      highlightGroup(name);
      ok = false;
    }
  });

  return ok;
}

/* ── Manejo de selección visual de radios ────────────────────────────────── */
document.querySelectorAll('.ri input[type="radio"]').forEach(function(inp) {
  inp.addEventListener('change', function() {
    var name = inp.name;
    document.querySelectorAll('.ri input[name="' + name + '"]').forEach(function(r) {
      r.closest('.ri').classList.toggle('on', r.checked);
    });
  });
});

/* ── Helpers de lectura ──────────────────────────────────────────────────── */
function val(id) {
  var el = document.getElementById(id);
  return el ? el.value.trim() : '';
}

function radioVal(name) {
  var el = document.querySelector('input[name="' + name + '"]:checked');
  return el ? el.value : null;
}

/* ── Construcción del payload ────────────────────────────────────────────── */
/*
  Se mandan solo las RESPUESTAS (id de pregunta → opción elegida). El puntaje, el IOI® y los
  puntos críticos los calcula el servidor (ScoringConfig::QUESTIONS + IOIEngine::fromAnswers):
  el navegador no decide ningún número del diagnóstico.
*/
var PREGUNTAS = ['a2', 'a3', 'b1', 'b2', 'b3', 'c1', 'c2', 'c3', 'd1', 'd2', 'd3'];

function buildPayload() {
  var answers = {};
  PREGUNTAS.forEach(function(id) { answers[id] = radioVal(id); });

  return {
    empresa:        val('empresa'),
    contacto:       val('contacto'),
    email:          val('email'),
    telefono:       val('telefono'),
    rubro:          val('rubro'),
    hours_per_week: parseFloat(val('hours_per_week')) || 0,
    answers:        answers,
    session_id: getSessionId(),
    hp: val('hp-website'),
    utm_source:   getUTM().utm_source,
    utm_medium:   getUTM().utm_medium,
    utm_campaign: getUTM().utm_campaign,
  };
}

/* ── Formato ARS ─────────────────────────────────────────────────────────── */
function formatARS(n) {
  // Ej: 4032000 → "$4.032.000"
  var str = Math.round(n).toString();
  var result = '';
  var count = 0;
  for (var i = str.length - 1; i >= 0; i--) {
    if (count > 0 && count % 3 === 0) result = '.' + result;
    result = str[i] + result;
    count++;
  }
  return '$' + result;
}

/* ── Envío ───────────────────────────────────────────────────────────────── */
async function submitForm() {
  if (!validate(6)) return;

  var btn = document.getElementById('btn-enviar');
  if (btn) { btn.disabled = true; btn.textContent = 'Procesando…'; }

  var data = buildPayload();

  // Loading full-page
  var topBarHTML = document.querySelector('.top-bar').outerHTML;
  document.body.innerHTML =
    topBarHTML +
    '<div class="loading-page">' +
      '<div class="spinner"></div>' +
      '<div class="loading-title">Calculando tu IOI®...</div>' +
      '<div class="loading-sub">Estamos analizando tu operación y preparando el diagnóstico</div>' +
    '</div>' +
    '<div class="glow glow--a"></div>' +
    '<div class="glow glow--b"></div>';

  // Actualizar barra a 95%
  var pb = document.getElementById('pbar');
  if (pb) pb.style.width = '95%';

  try {
    var res = await fetch('/metodo-dos/public/diagnostico2.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
    });

    var json;
    try {
      json = await res.json();
    } catch(parseErr) {
      renderError('No pudimos leer la respuesta del servidor. Nuestro equipo se comunicará con vos a la brevedad.');
      return;
    }

    if (!res.ok || json.error) {
      var msg = (json && json.error && typeof json.error === 'string')
        ? json.error
        : 'Ocurrió un error al procesar el diagnóstico. Recibimos tus datos igual y te contactaremos pronto.';
      renderError(msg);
      return;
    }

    renderResult(json, data);

  } catch(networkErr) {
    renderError('Error de conexión. Verificá tu internet y volvé a intentarlo, o escribinos por WhatsApp.');
  }
}

/* ── Render de error ─────────────────────────────────────────────────────── */
function renderError(msg) {
  document.body.innerHTML =
    '<div class="glow glow--a"></div>' +
    '<div class="glow glow--b"></div>' +
    '<div class="top-bar">' +
      '<div class="top-bar__inner">' +
        '<a class="brand" href="/index.html">infouno<b>.ia</b></a>' +
        '<div class="prog-wrap"><div class="prog-bar" style="width:100%"></div></div>' +
        '<div class="prog-label">Error</div>' +
      '</div>' +
    '</div>' +
    '<div class="result-section">' +
      '<div class="wrap">' +
        '<div class="err-box" id="err-msg"></div>' +
        '<div style="margin-top:24px;text-align:center">' +
          '<a class="btn btn-ghost" href="/metodo-dos/">Volver a intentarlo</a>' +
        '</div>' +
      '</div>' +
    '</div>';

  // textContent para datos del backend — regla de seguridad XSS
  var errEl = document.getElementById('err-msg');
  if (errEl) errEl.textContent = msg;
}

/* ── Render de resultado ─────────────────────────────────────────────────── */
function renderResult(json, data) {
  var ioi       = json.ioi_final || 0;
  var veredicto = json.veredicto || {};
  var costo     = json.costo_inaccion || {};
  var fases     = json.fases || {};
  var criticos  = json.puntos_criticos || [];
  var narrativo = json.narrativo || null;

  var empresa = (data && data.empresa) ? data.empresa : '';
  var fecha   = new Date().toLocaleDateString('es-AR', { day: '2-digit', month: 'long', year: 'numeric' });

  // El navegador usa el <title> como nombre sugerido del PDF.
  document.title = 'Diagnostico Metodo DOS - IOI' + (empresa ? ' - ' + empresa : '');

  // HTML estructural (sin datos del backend dentro del string)
  document.body.innerHTML =
    '<div class="glow glow--a"></div>' +
    '<div class="glow glow--b"></div>' +
    '<div class="top-bar">' +
      '<div class="top-bar__inner">' +
        '<a class="brand" href="/index.html">infouno<b>.ia</b></a>' +
        '<div class="prog-wrap"><div class="prog-bar" style="width:100%"></div></div>' +
        '<div class="prog-label">Resultado</div>' +
      '</div>' +
    '</div>' +
    '<div class="result-section">' +
      '<div class="wrap">' +

        // Portada: oculta en pantalla, visible solo en el PDF (ver @media print).
        '<div class="pdf-head">' +
          '<div class="pdf-brand"><img src="/assets/logo-transparente-512.png" alt="" width="30" height="30">infouno<b>.ia</b></div>' +
          '<div class="pdf-right"><div class="pdf-doc">Diagnóstico Método DOS® — Nivel 2 (IOI®)</div>' +
          '<div class="pdf-meta" id="pdf-meta"></div></div>' +
        '</div>' +

        '<!-- IOI® hero -->' +
        '<div class="ioi-hero">' +
          '<div class="ioi-score-wrap">' +
            '<div class="ioi-label">Tu Índice de Oportunidad Infouno (IOI®)</div>' +
            '<div class="ioi-number" id="ioi-num"></div>' +
            '<div class="ioi-verdict-title" id="ioi-titulo"></div>' +
            '<div class="ioi-verdict-msg" id="ioi-mensaje"></div>' +
          '</div>' +
        '</div>' +

        '<!-- Costo de inacción -->' +
        '<div class="result-card">' +
          '<div class="result-card-title">Costo estimado de la inacción</div>' +
          '<div class="costo-grid">' +
            '<div class="costo-item">' +
              '<div class="costo-item-label">Horas semanales perdidas</div>' +
              '<div class="costo-item-val" id="costo-horas"></div>' +
            '</div>' +
            '<div class="costo-item">' +
              '<div class="costo-item-label">Costo anual estimado</div>' +
              '<div class="costo-item-val" id="costo-anual"></div>' +
            '</div>' +
          '</div>' +
        '</div>' +

        '<!-- Fases -->' +
        '<div class="result-card">' +
          '<div class="result-card-title">Puntaje por dimensión</div>' +
          '<div class="fases-bar-wrap">' +
            '<div class="fase-row"><div class="fase-label">A · Tareas manuales e ineficiencia</div><div class="fase-track"><div class="fase-fill" id="fase-a" style="width:0%"></div></div><div class="fase-score" id="fase-a-n"></div></div>' +
            '<div class="fase-row"><div class="fase-label">B · Volumen de operación</div><div class="fase-track"><div class="fase-fill" id="fase-b" style="width:0%"></div></div><div class="fase-score" id="fase-b-n"></div></div>' +
            '<div class="fase-row"><div class="fase-label">C · Madurez digital</div><div class="fase-track"><div class="fase-fill" id="fase-c" style="width:0%"></div></div><div class="fase-score" id="fase-c-n"></div></div>' +
            '<div class="fase-row"><div class="fase-label">D · Intención / Acción</div><div class="fase-track"><div class="fase-fill" id="fase-d" style="width:0%"></div></div><div class="fase-score" id="fase-d-n"></div></div>' +
          '</div>' +
        '</div>' +

        '<!-- Puntos críticos -->' +
        '<div class="result-card">' +
          '<div class="result-card-title">Tus 3 puntos críticos</div>' +
          '<ul class="criticos-list" id="criticos-list"></ul>' +
        '</div>' +

        '<!-- Narrativo LLM (si existe) -->' +
        '<div class="result-card" id="narrativo-card" style="display:none">' +
          '<div class="result-card-title">Análisis personalizado</div>' +
          '<div class="narrativo-content" id="narrativo-text"></div>' +
        '</div>' +

        '<!-- CTA -->' +
        '<div class="cta-row">' +
          (AGENDA_URL ?
            '<a class="btn btn-cal" href="' + AGENDA_URL + '" target="_blank" rel="noopener">' +
              '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M23 7l-7 5 7 5V7z"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>' +
              'Turno para videollamada' +
            '</a>'
          : '') +
          '<a class="btn btn-wa" href="https://wa.me/5491159397079?text=Hice%20el%20diagn%C3%B3stico%20M%C3%A9todo%20DOS%C2%AE%20y%20quiero%20hablar%20sobre%20mi%20IOI%C2%AE" target="_blank" rel="noopener">' +
            '<svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>' +
            'Hablar con un consultor' +
          '</a>' +
        '</div>' +

        '<div class="pdf-actions">' +
          '<button class="btn btn-ghost" id="btn-pdf" type="button">Descargar diagnóstico en PDF</button>' +
        '</div>' +

      '</div>' +
    '</div>';

  // Empresa/fecha del encabezado del PDF: textContent, nunca innerHTML.
  var metaEl = document.getElementById('pdf-meta');
  if (metaEl) metaEl.textContent = (empresa ? empresa + ' · ' : '') + fecha;

  // Listener (no inline onclick: la CSP del sitio solo admite scripts propios).
  var btnPdf = document.getElementById('btn-pdf');
  if (btnPdf) btnPdf.addEventListener('click', function () { window.print(); });

  // ── Poblar datos con textContent (NUNCA innerHTML para datos del backend) ──

  // IOI® número
  var ioiNumEl = document.getElementById('ioi-num');
  if (ioiNumEl) {
    // Construimos: número grande + "/100" pequeño
    var span = document.createElement('span');
    span.textContent = String(ioi);
    var small = document.createElement('span');
    small.className = 'ioi-max';
    small.textContent = '/100';
    ioiNumEl.appendChild(span);
    ioiNumEl.appendChild(small);
  }

  // Veredicto
  var tituloEl  = document.getElementById('ioi-titulo');
  var mensajeEl = document.getElementById('ioi-mensaje');
  if (tituloEl)  tituloEl.textContent  = veredicto.titulo  || '';
  if (mensajeEl) mensajeEl.textContent = veredicto.mensaje || '';

  // Costo de inacción
  var horasEl  = document.getElementById('costo-horas');
  var anualEl  = document.getElementById('costo-anual');
  var horasVal = costo.horas_semanales !== undefined ? costo.horas_semanales : 0;
  var anualVal = costo.anual_ars !== undefined ? costo.anual_ars : 0;
  if (horasEl) horasEl.textContent = horasVal + ' h/sem';
  if (anualEl) anualEl.textContent = formatARS(anualVal) + ' ARS';

  // Fases — barras animadas (timeout para que el browser pinte el DOM primero)
  setTimeout(function() {
    var faseDefs = [
      { fill: 'fase-a', num: 'fase-a-n', key: 'A' },
      { fill: 'fase-b', num: 'fase-b-n', key: 'B' },
      { fill: 'fase-c', num: 'fase-c-n', key: 'C' },
      { fill: 'fase-d', num: 'fase-d-n', key: 'D' },
    ];
    faseDefs.forEach(function(fd) {
      var score = fases[fd.key] !== undefined ? fases[fd.key] : 0;
      var fillEl = document.getElementById(fd.fill);
      var numEl  = document.getElementById(fd.num);
      if (fillEl) fillEl.style.width = score + '%';
      if (numEl)  numEl.textContent  = score;
    });
  }, 80);

  // Puntos críticos
  var criticosList = document.getElementById('criticos-list');
  if (criticosList && Array.isArray(criticos) && criticos.length > 0) {
    criticos.forEach(function(item) {
      var li = document.createElement('li');
      li.textContent = typeof item === 'string' ? item : '';
      criticosList.appendChild(li);
    });
  } else if (criticosList) {
    var li = document.createElement('li');
    li.textContent = 'No se detectaron puntos críticos significativos.';
    criticosList.appendChild(li);
  }

  // Narrativo LLM (opcional, puede ser null)
  var narrativoCard = document.getElementById('narrativo-card');
  var narrativoText = document.getElementById('narrativo-text');
  if (narrativo && typeof narrativo === 'string' && narrativo.trim() !== '') {
    if (narrativoText) narrativoText.textContent = narrativo;
    if (narrativoCard) narrativoCard.style.display = 'block';
  }
  // Si narrativo es null simplemente no se muestra el card (display:none por defecto)
}

/* ── Botones del wizard ──────────────────────────────────────────────────── */
// Delegado en document: sin onclick inline (la CSP solo admite scripts propios) y sigue
// funcionando después de que document.body.innerHTML reemplaza el contenido.
document.addEventListener('click', function (e) {
  var go = e.target.closest('[data-goto]');
  if (go) { goTo(parseInt(go.getAttribute('data-goto'), 10)); return; }
  if (e.target.closest('[data-submit]')) submitForm();
});
