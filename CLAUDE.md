# CLAUDE.md — Infouno · Agencia IA

Guía para Claude Code al trabajar en este repositorio. Idioma de trabajo: **español** (rioplatense, con voseo).

## ⚠️ Protocolo obligatorio (leer antes de cualquier tarea)

Este proyecto define un esqueleto de trabajo en `ai/`. Antes de tocar nada, ejecutar **en orden**:

1. **`ai/templates/execution.md`** — esqueleto de trabajo de la sesión (fases y reglas transversales).
2. **`ai/context-loader.md`** — protocolo de carga de contexto (dentro de la Fase 1).
3. **`ai/analysis.md`** — **leer primero dentro del contexto:** estado real vs objetivo y la brecha pendiente.
4. **`ai/brand.md`** — si la tarea toca diseño, CSS, textos visibles, copy o cifras.

Los documentos `ai/` son la **fuente de verdad**. Este archivo solo orienta y enlaza; si hay conflicto, mandan los `ai/`. Al cambiar el comportamiento del sistema, **actualizar el doc `ai/` correspondiente en el mismo commit** para no reintroducir deriva de documentación. Si el cambio afecta SEO (títulos, H1, estructura, enlaces internos), sumar una entrada con fecha en `seo/log.md`.

## Qué es

Sitio corporativo + chatbot "Uno" para **captar y cualificar leads** de PyMEs argentinas, manteniendo un sitio rápido e indexable. En el mismo repo vive `cartera/`, el portal de clientes (app aparte, ver el mapa).

## Stack

- **Actual:** HTML estático (8 páginas) + `assets/site.js` · backend PHP en DonWeb/cPanel (`chat.php`, `lead.php`, `db_lead.php`) · LLM vía API compatible con OpenAI, proveedor configurable por `api_base` (OpenAI `gpt-4o-mini` / Gemini `gemini-2.5-flash`, T=0.3) con fallback al guion · MySQL (`wp_infouno_leads`). Sin build system ni gestor de paquetes.
- **Objetivo (pendiente):** orquestación Make/Node.js (opcional). WordPress **descartado por el momento** (decisión 2026-12-12): el sitio sigue siendo HTML estático + PHP. Ya no se promete WordPress en el sitio ni en el bot. Ver `ai/architecture.md` y el roadmap en `ai/analysis.md`.

## Comandos

```bash
php -S localhost:8000                      # sitio + backend (necesita config.php; sin él el bot cae al guion)
python3 -m http.server 8000                # solo HTML/CSS/JS
php -l archivo.php                         # sintaxis (el hook .claude/hooks/php-lint.php ya lo corre al editar)
php metodo-dos/tests/IOIEngineTest.php     # tests del motor IOI® (incluye fromAnswers)
php tests/LeadTest.php                     # tests de la parte pura de leads (scoring/VIP, teléfono, email, avisos)
php scripts/sync-site.php                  # header/footer desde partials/ + ?v=<fecha> en CSS/JS (--check: solo verifica)
```

El resto (bot, calculadora, formulario, agenda, cookies, persistencia) se verifica en el navegador, en escritorio y a 390 px. Skills del repo (`.claude/skills/`):

- **`verificar-sitio`** — checklist completo antes de proponer un commit o un deploy.
- **`preparar-deploy`** — qué subir a DonWeb, versionado de caché y verificación posterior (el versionado ahora lo hace `php scripts/sync-site.php`).

## Mapa rápido

| Recurso | Propósito |
|---|---|
| `*.html` (raíz) | 8 páginas públicas. El bot vive solo en `index.html`; la calculadora ROI, en `calculadora-roi.html` (y en `index.html` mientras no se aplique el rediseño de la home). |
| `assets/site.js` | Toda la lógica frontend: WhatsApp, calculadora ROI, bot "Uno" (IA + guion), agenda, leads, cookies, Tweaks. |
| `assets/styles.css` | Estilos y tokens de diseño (`--acc*`, `--bg*`, `--ff-*`). Ver `ai/brand.md`. |
| `chat.php` | Proxy del bot al LLM vía API compatible con OpenAI (OpenAI/Gemini según `api_base`); function calling + fallback. La API key vive solo aquí (vía `config.php`). |
| `lead.php` / `db_lead.php` | Recepción y persistencia de leads (upsert por `session_id`, scoring/VIP, email). Si MySQL no responde, el lead **no se pierde**: se envía por email como `[LEAD SIN GUARDAR]` (deduplicado por sesión con un archivo en el temp dir). |
| `llm.php` | Única llamada al LLM (`infouno_llm` / `infouno_llm_text`), usada por `chat.php` y los dos diagnósticos. Proveedor, modelo y key salen de `config.php`. |
| `csp-report.php` | Receptor de reportes de la CSP (hoy Report-Only): loguea una línea por violación, con rate-limit. |
| `partials/` · `scripts/` | `partials/header.html` y `footer.html` + `scripts/sync-site.php`: las partes comunes se editan una vez y se propagan (index.html no las usa). El script también versiona los assets (`?v=`). |
| `tests/` | `LeadTest.php` (CLI). Bloqueada por `.htaccess`. |
| `ratelimit.php` | Rate-limit anti-abuso (file-based, sin deps) para `chat.php`/`lead.php`/`diagnostico.php`/`diagnostico2.php`. Topes de entrada (`infouno_read_json`/`infouno_clamp`) y anti-spam de leads (honeypot + throttling). |
| `metodo-uno/` | Landing del **Método UNO® — Diagnóstico Nivel 1** (wizard; URL pública `/metodo-uno/`, el `.htaccess` redirige la larga) + `public/diagnostico.php`: proxea al LLM (reusa `config.php`) y persiste el lead vía `db_lead.php` (`source=metodo-uno`). PHP, sin Node. Enlazada desde el nav/CTA del home. |
| `metodo-dos/` | **Método DOS® — Diagnóstico Inteligente Nivel 2 (IOI®)** (URL pública `/metodo-dos/`; el navegador manda solo las respuestas y el server puntúa): wizard de 4 fases + `public/diagnostico2.php`. Motor de scoring **modular y puro** en `src/Scoring/` (`IOIEngine` + `ScoringConfig`), con tests en `tests/`. Calcula el IOI® (0–100) determinístico, costo de inacción y 3 puntos críticos; persiste el lead (`source=metodo-dos`) y pide el narrativo al LLM. Enlazada desde el CTA del home. |
| `cartera/` | **Portal de clientes** (app PHP aparte, con login): dashboard, admin, cola y webhook de WhatsApp, clientes de Google Ads y Meta Ads, crons (`cron/`) y migraciones SQL (`database/migrations/`). Raíz pública: `cartera/public/`; config propia en `cartera/config/`. **No se sube con el sitio**. Pendiente de seguridad: punto 10 de `ai/security-audit.md`. |
| `.htaccess` | Headers de seguridad, deny de includes/internos/`.bak`, `www`→apex, caché (CSS/JS 1 día). Detalle en `ai/security-audit.md`. |
| `config.php` | Credenciales MySQL + LLM (`api_base`/key) + emails. **No se versiona** (`.gitignore`); plantilla en `config.sample.php`. |
| `ai-kb/kb_infouno.md` | Base de conocimiento inyectada en el system prompt de `chat.php`. |
| `db/schema.sql` | DDL de `wp_infouno_leads`. |
| `ai/` | Documentación: protocolo, análisis, arquitectura, marca, taxonomía, reglas, guardrails, checks, deploy, seguridad. |
| `seo/` | Documentación y seguimiento SEO: keyword map, bitácora (`log.md`), checklist manual (solo docs). |
| `docs/superpowers/` | Specs (`specs/`) y planes (`plans/`) de features grandes, con fecha en el nombre. Una feature nueva y grande arranca con su spec ahí. |
| `.claude/` | Hook de `php -l` y skills del repo. |

Detalle completo del mapa de archivos en `ai/context-loader.md` (Paso 3).

## Marca y textos (resumen — detalle en `ai/brand.md`)

- **Colores y tipografía:** siempre vía variables CSS (`var(--acc)`, `var(--acc-soft)`…), nunca hex sueltos. Fondos oscuros azulados; texto principal nunca `#ffffff` puro. WhatsApp siempre verde `#24d265`.
- **Tono:** directo, con voseo ("hacé", "contanos"), orientado a resultados, sin tecnicismos ni promesas infladas.
- **Cifras, clientes, casos y precios:** solo los que figuran como aprobados en `ai/brand.md`. Nunca inventar ni "redondear".
- **WhatsApp:** `+54 9 11 5939-7079` → `https://wa.me/5491159397079`.

## Reglas y restricciones

- **SEO y rendimiento primero:** scripts asíncronos/no bloqueantes; no penalizar LCP (< 2.5s) ni el rastreo de Google. Un solo `<h1>` por página.
- **Botones y enlaces:** todo botón, card o píldora lleva el efecto de hover de la casa (suave, reusando los patrones de `assets/styles.css`). Especificación en `ai/brand.md` → "Botones y enlaces".
- **Accesibilidad:** `:focus-visible` en todo lo clickeable, `prefers-reduced-motion` respetado, `alt` en imágenes, contraste legible sobre fondo oscuro.
- **Seguridad:** nunca claves del LLM (OpenAI/Gemini) ni credenciales MySQL en el frontend; backend con prepared statements y sanitización; `escapeHtml` en el chat.
- **IA:** `T = 0.3`, tono comercial directo (voseo argentino). El bot **no da precios** (G2) y solo asesora sobre Infouno (G1). Reglas completas en `ai/guardrails.md` y `ai/rules.md`.
- **Trazabilidad:** todo lead relevante se persiste paso a paso en `wp_infouno_leads` (R4), con UTM.
- **Privacidad:** Ley 25.326 — consentimiento visible antes de capturar datos (`privacidad.html`). "Rechazar" en el banner de cookies no carga tags de Google.
- **Cambios mínimos y reversibles;** respetar el estilo del código existente.

## No tocar sin pedido explícito

- El `<head>` de SEO de cada página: `title`, `meta description`, `canonical`, Open Graph, JSON-LD.
- GTM, Google Ads, GA4 / Consent Mode (hoy en `assets/gtag-init.js`, una sola copia) y los `<script>` del final de cada página.
- El system prompt de `chat.php` y `ai-kb/kb_infouno.md` (cambian lo que el bot dice a clientes reales).
- `db/schema.sql` y las migraciones de `cartera/` (requieren correr SQL a mano en producción).
- El panel **Tweaks** de `site.js` (`apply(state)`): escribe en línea sobre `<html>` el acento y `--ff-head` en cada carga. Si un estilo nuevo "no agarra", la causa suele ser esta; no lo parchees con más `!important` sin avisar.

## Deploy

**Después de CADA modificación, correr `php scripts/preparar-subida.php`**: deja en `subir-donweb/` (ignorada por git) todo lo que hay que subir a producción, con sus rutas y un `LEEME.txt` (archivos, qué borrar en el server, SQL/config manual). Es acumulativa desde el último deploy (`.ultimo-deploy`); al subir, `php scripts/preparar-subida.php --listo`.

Manual a DonWeb/cPanel, sin CI. Procedimiento en `ai/deploy-checklist.md`; para armar la lista de archivos de un deploy usar la skill `preparar-deploy`. Ojo: `.htaccess` cachea CSS/JS 1 día, así que un `.css`/`.js` editado se versiona en sus `<link>`/`<script>`: correr `php scripts/sync-site.php` antes de subir.

## Git

- Una rama por tarea (`tipo/descripcion-corta`, por ejemplo `feat/casos-home`), nunca trabajar directo en `main`.
- Mensajes de commit con el formato `tipo(alcance): descripción` en español (`feat`, `fix`, `docs`, `chore`, `style`, `refactor`). Ejemplo: `chore(claude): hook PostToolUse que corre php -l`.
- Docs `ai/` y `seo/log.md` en el **mismo commit** que el cambio que describen.
- **No hacer commit ni push salvo que el usuario lo pida.** Proponer el mensaje y esperar.

## Decisiones abiertas (no "arreglar" por cuenta propia)

- **Identidad visual:** la home rediseñada (navy + naranja, secciones claras) está en revisión. Hasta que se decida, no extender el naranja ni las secciones claras al resto del sitio. Ver `ai/brand.md`.
- **Cifras públicas:** el sitio muestra +15 / +67 / +5 y la guía de marca aprueba +10 / +150 / +40. No publicar ninguna hasta que se confirme cuál es la real.
- **Tema claro del panel Tweaks** sobre la home nueva y casos faltantes en `casos.html`: pendientes del rediseño de la home.
