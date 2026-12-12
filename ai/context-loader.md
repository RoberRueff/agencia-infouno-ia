# Context Loader — Protocolo de Carga de Contexto

> Ejecutar este protocolo **completo y en orden** antes de arrancar cualquier tarea. Se invoca dentro de la Fase 1 (Contexto) definida en `ai/templates/execution.md`.

---

## Paso 1 — Identidad del Proyecto

- **Nombre:** Infouno — Agencia IA.
- **Tipo:** Sitio web corporativo + chatbot conversacional con IA para captación de leads.
- **Objetivo de negocio:** Generar y cualificar leads comerciales mediante un agente de IA, manteniendo un sitio rápido e indexable.

## Paso 2 — Arquitectura

> **IMPORTANTE — leer primero `ai/analysis.md`.** Hay una brecha grande entre la arquitectura objetivo y el estado real.

**Estado actual (lo que hay en el repo):** sitio **HTML estático** (8 páginas) + `assets/styles.css` + `assets/site.js`, **más una capa backend en PHP** sobre DonWeb/cPanel. El frontend (calculadora ROI, bot "Uno", formulario, agenda) vive en `site.js`. El bot "Uno" corre en **dos modos**: IA real vía `chat.php` (LLM compatible con OpenAI — OpenAI `gpt-4o-mini` o Gemini `gemini-2.5-flash` según `api_base`, T=0.3, con *function calling*) y, si la IA no está disponible, degrada al **guion scripteado**. Los leads se **persisten paso a paso** en MySQL (`wp_infouno_leads`) vía `lead.php`/`db_lead.php`, con scoring/VIP y aviso por email; el cierre ofrece agenda embebida y/o WhatsApp. **Todavía NO hay** WordPress/Elementor ni orquestación (Make/Node.js): esas dos capas siguen siendo objetivo.

**Arquitectura objetivo (`ai/architecture.md`) — ojo: WordPress/Elementor quedó descartado por el momento (2026-12-12); las capas 1 y 5 de abajo son del plan original, no el rumbo actual:**

1. **Presentación (Frontend):** WordPress v6+ + Elementor. Foco SEO y Core Web Vitals (LCP < 2.5s).
2. **Edge / Agent:** Script de Voiceflow / Typebot inyectado de forma asíncrona.
3. **Middleware / Orquestación:** Make / Node.js. Recibe webhooks HTTPS POST.
4. **Cognitiva (IA Engine):** OpenAI API (GPT-4o+), temperatura `T = 0.3`, con RAG de contexto local.
5. **Datos (Persistencia):** MySQL nativo de WordPress + tabla `wp_infouno_leads`. CRM / Google Calendar.

## Paso 3 — Mapa de Archivos

| Recurso | Propósito |
|---|---|
| `index.html` | Página principal (home). |
| `nosotros.html` | Página "Nosotros". |
| `servicios.html` | Catálogo de servicios. |
| `soluciones-ia.html` | Soluciones de IA. |
| `calculadora-roi.html` | Landing de la calculadora de ROI (widget reutilizado de `site.js`; imán de tráfico SEO). |
| `casos.html` | Casos de éxito. |
| `contacto.html` | Formulario / conversión. |
| `assets/site.js` | **Toda la lógica frontend**: WhatsApp, calculadora ROI, bot "Uno" (modo IA + guion), agenda embebida, panel Tweaks, persistencia de leads (`postLead`). |
| `chat.php` | Proxy del bot "Uno" al LLM vía API compatible con OpenAI (OpenAI `gpt-4o-mini` / Gemini `gemini-2.5-flash` según `api_base`, T=0.3) con *function calling* (`guardar_lead`, `listo_para_agendar`) y fallback al guion. La API key vive solo aquí (vía `config.php`). |
| `lead.php` | Receptor de leads (formulario + bot scripteado). Delega la persistencia en `db_lead.php`. |
| `db_lead.php` | Persistencia compartida (`lead.php` + `chat.php` + los dos diagnósticos): sanitización, validación tel/email, mapeo a taxonomía, scoring/VIP (R3), upsert por `session_id` (R4) y email. **Fallback sin DB:** si MySQL no responde (o falla el `prepare`/`INSERT`), el lead **no se pierde**: sale por email con asunto `[LEAD SIN GUARDAR]`. Sin DB no se puede leer `lead_notified`, así que el candado anti-duplicado es un archivo por sesión fuera del webroot (`sys_get_temp_dir()`, igual que `ratelimit.php`). |
| `llm.php` | Única llamada al LLM compatible con OpenAI (`infouno_llm`, `infouno_llm_text`): la usan `chat.php`, `diagnostico.php` y `diagnostico2.php`. Cambiar timeout/proveedor/logging se hace acá. |
| `csp-report.php` | Receptor de reportes de la CSP (Report-Only): una línea en el log por violación, con rate-limit. |
| `assets/gtag-init.js` | Consent Mode v2 (todo denegado) + GTM + gtag/Ads. Una sola copia, cargada en el `<head>` de las 10 páginas (sin scripts inline: CSP). |
| `partials/` + `scripts/sync-site.php` | Header/footer comunes y el script que los propaga a las páginas y pone `?v=` a CSS/JS. `index.html` no usa los partials. |
| `tests/LeadTest.php` | Tests de `infouno_lead_prepare()` (scoring/VIP, teléfono, email, accionable). `php tests/LeadTest.php`. |
| `ratelimit.php` | Rate-limit anti-abuso (file-based, sin deps) para `chat.php`, `lead.php`, `diagnostico.php` y `diagnostico2.php`; incluye `infouno_read_json()` (tope de bytes) e `infouno_clamp()` (recorte de strings/ítems) para todo input que llega al LLM; anti-spam de leads (honeypot + throttling). Ver `ai/security-audit.md` (H1/M2). |
| `metodo-uno/public/metodo-uno-nivel1.html` (+ `.js` propio) | Landing del **Método UNO® — Diagnóstico Nivel 1** (URL pública `/metodo-uno/`): wizard de 4 pasos. Postea a `diagnostico.php`. Enlazada desde el nav/CTA del home. El resultado se puede **descargar en PDF** (`window.print()` + `@media print`; sin librerías, texto seleccionable). |
| `metodo-uno/public/diagnostico.php` | Endpoint del diagnóstico: valida + honeypot + rate-limit, **persiste el lead** (`db_lead.php`, `source=metodo-uno`) y proxea al LLM reusando `config.php`. PHP, sin Node. |
| `metodo-dos/public/metodo-dos-nivel2.html` (+ `.js` propio) | Landing del **Método DOS® — Diagnóstico Inteligente Nivel 2 (IOI®)** (URL pública `/metodo-dos/`): wizard de 4 fases; manda solo las respuestas (`answers`). Postea a `diagnostico2.php`. Enlazada desde el CTA del home. El resultado se puede **descargar en PDF** (`window.print()` + `@media print`; sin librerías, texto seleccionable). |
| `metodo-dos/public/diagnostico2.php` | Endpoint del Nivel 2: rate-limit + honeypot, calcula el **IOI® determinístico** (`src/Scoring/IOIEngine.php`), **persiste el lead** (`db_lead.php`, `source=metodo-dos`) y pide el narrativo al LLM (`config.php`). |
| `metodo-dos/src/Scoring/IOIEngine.php` | Motor IOI® (lógica pura, testeable): normalización, fórmula ponderada, costo de inacción, veredicto, puntos críticos, `diagnose()`. |
| `metodo-dos/src/Scoring/ScoringConfig.php` | Configuración tuneable del scoring: pesos de fases, valor/hora, semanas, rangos de veredicto. |
| `metodo-dos/tests/IOIEngineTest.php` | Suite de tests del motor IOI® (PHP plano, `php metodo-dos/tests/IOIEngineTest.php`). |
| `.htaccess` | Headers de seguridad (CSP Report-Only), deny de `config.php`/includes/`*.md|sql|bak*`/carpetas internas, `www`→apex, caché de JS/CSS/PNG. Ver `ai/security-audit.md`. |
| `config.php` | Credenciales de MySQL, OpenAI y emails (completar en el server; **no se versiona**). |
| `privacidad.html` | Política de privacidad (Ley 25.326). Enlazada desde el footer de todas las páginas. |
| `config.sample.php` | Plantilla versionada de `config.php`, sin credenciales. |
| `robots.txt` | Reglas de rastreo (bloquea backend/internos) + referencia al `sitemap.xml`. |
| `sitemap.xml` | Mapa de las 10 URLs públicas (8 páginas + landings Método UNO y Método DOS) para Google Search Console. |
| `ai-kb/kb_infouno.md` | Base de conocimiento del bot "Uno" (se inyecta en el system prompt de `chat.php`). |
| `db/schema.sql` | DDL de la tabla `wp_infouno_leads` (pegar en phpMyAdmin). |
| `assets/styles.css` | Estilos (temas dark/light, acentos, tipografías). |
| `sin-publicar/uploads/blueprint_home_infouno.md` | Especificación funcional de la home (embudo). |
| `sin-publicar/` | Material no publicado: export viejo, zip, documentos fuente y capturas. |
| `ai/analysis.md` | **Análisis estado actual vs objetivo + roadmap (LEER PRIMERO).** |
| `ai/architecture.md` | Arquitectura técnica objetivo de referencia. |
| `ai/taxonomy.md` | Taxonomía de URLs (SEO Silo) y esquema de leads MySQL. |
| `ai/rules.md` | Reglas de negocio operativas (activación, captura, scoring, persistencia). |
| `ai/guardrails.md` | Barreras de seguridad y control de la IA (scope, precios, SQLi/XSS, Ley 25.326). |
| `ai/checks.md` | Verificaciones del embudo en tiempo real (teléfono, email, agenda, UTM). |
| `ai/templates/execution.md` | Esqueleto de trabajo de la sesión. |
| `ai/deploy-checklist.md` | Procedimiento de deploy en DonWeb/cPanel + troubleshooting (config.php, MySQL, Gemini). |
| `ai/security-audit.md` | Auditoría de seguridad (SQLi/XSS/secretos/rate-limit/headers) + roadmap de remediación. |
| `ai/brand.md` | Marca y textos: paleta, tipografía, efecto de botones, tono, cifras/clientes publicables, CTAs y decisiones de marca pendientes. |
| `cartera/` | Portal de clientes (app PHP aparte, con login): dashboard, admin, WhatsApp (cola + webhook), Google/Meta Ads, crons y migraciones SQL. Raíz pública `cartera/public/`. No se sube con el sitio. |
| `docs/superpowers/` | Specs y planes de features grandes (`specs/`, `plans/`), con fecha en el nombre. |
| `.claude/` | `hooks/php-lint.php` (corre `php -l` al editar) y skills del repo: `verificar-sitio`, `preparar-deploy`. |
| `seo/` | Documentación y seguimiento SEO (keyword map, bitácora, checklist manual). Solo docs; `robots.txt`/`sitemap.xml` y las páginas viven en la raíz. |
| `robots.txt` / `sitemap.xml` | Archivos funcionales SEO (raíz). Reglas de rastreo y mapa de URLs. |

## Paso 4 — Restricciones y Prioridades

- **No degradar SEO ni rendimiento.** Scripts asíncronos, no bloquear render.
- **Seguridad:** sin claves de API ni credenciales en el cliente; webhooks por HTTPS.
- **Coherencia comercial:** tono directo, orientado a conversión (T = 0.3).
- **Idioma:** todo en español.
- **Marca:** diseño, CSS, textos visibles y cifras siguen `ai/brand.md` (no inventar métricas, clientes ni precios).

## Paso 5 — Checklist de Salida del Loader

- [ ] Entiendo el objetivo de negocio del proyecto.
- [ ] Tengo presente la arquitectura y sus 5 capas.
- [ ] Sé qué archivos toca la tarea actual.
- [ ] Conozco las restricciones (SEO, rendimiento, seguridad, idioma).
- [ ] Listo para volver a la Fase 2 (Planificación) de `execution.md`.
