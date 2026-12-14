# Auditoría de Seguridad — Infouno

Auditoría de especialista sobre el sitio realmente desplegado (`infouno.com.ar`):
revisión de código (PHP + `site.js`), análisis de secretos/configuración y pentest remoto
de solo-lectura (exposición de archivos, headers, CORS). Severidad estilo CVSS.

> _Auditoría: 2026-06-19._ · Fuente de verdad técnica: `ai/`. Stack: HTML estático + PHP
> (DonWeb/cPanel, proxy openresty) + MySQL + LLM (Gemini/OpenAI) + GA4.

---

## Veredicto general

**Postura buena para el stack y tamaño.** Código con criterio defensivo (prepared statements,
escape de XSS, secretos fuera del repo). Hallazgos **acotados y remediables**, no estructurales.
El riesgo más serio es **económico** (abuso del endpoint de IA), no de robo de datos.

---

## Fortalezas (verificadas)

- **Secretos:** `config.php` en `.gitignore`; cero claves en repo o frontend; API key solo en backend.
- **SQL Injection:** 100% prepared statements (`mysqli` + `bind_param`), sin concatenación de input.
- **XSS:** output del modelo vía `textContent` (regla G3), valores de usuario vía `escapeHtml()`.
- **Sin funciones peligrosas** (`eval`/`system`/`exec`/`unserialize`); sin dependencias/build.
- **`.git` NO expuesto** (403); carpetas internas (`/db/`, `/ai/`, `config.sample.php`) no servidas (404).
- **`config.php` no filtra fuente** (PHP lo ejecuta; body vacío).
- **Privacidad/consentimiento** (Ley 25.326) implementado.
- Capa **openresty (proxy/WAF)** del hosting con protección base (devolvió 415 a sondeo automatizado).

---

## Hallazgos

### 🔴 ALTO

**H1 — Sin rate-limiting en `chat.php` → abuso económico (DoS financiero).** ✅ `RESUELTO Y VERIFICADO EN PROD (429 confirmado)`
Endpoint público sin throttling que proxea un LLM **pago**. El tope de 16 turnos es por
conversación, no limita la cantidad de requests → un atacante puede quemar el presupuesto de API.
- **Fix aplicado:** módulo `ratelimit.php` (file-based, sin deps) llamado en el POST de
  `chat.php` antes de tocar el LLM. Capas: por IP (15/min, 60/hora) + **tope global diario**
  (1500, configurable en `config.php`). Detecta IP real tras openresty. 429 + fallback del bot.
  Fail-open si el temp dir no es escribible (no rompe el bot).
- **Verificar en server:** (1) que `infouno_client_ip()` devuelva la **IP real** del cliente y no
  la del proxy (si no, todos comparten cupo → falsos positivos); (2) que al pasar el umbral
  responda 429. **Complementar (operativo):** tope de gasto diario en el panel del proveedor
  (Google AI Studio / OpenAI) e idealmente **Cloudflare** delante.

### 🟠 MEDIO

**M1 — Email header injection en `db_lead.php` (`mail()`).** ✅ `RESUELTO (df857dc)`
`s()` no eliminaba `\r\n` internos → el `$subject` (con `$name`/`$rubro`) era inyectable.
- **Fix aplicado:** `s()` ahora hace `preg_replace('/[\r\n]+/', ' ', $v)`. Cierra el vector de
  raíz (s() se usa para todos los campos).

**M2 — Sin anti-automatización en `lead.php` → spam de leads / contaminación de DB.** ✅ `RESUELTO (en código)`
Endpoint abierto, sin captcha/honeypot/rate-limit.
- **Fix aplicado:** **honeypot** (campo trampa `website` oculto en el form; `lead.php` descarta
  silenciosamente si viene completo) + **rate-limit** por IP en `lead.php` (bucket `lead`,
  30/min · 200/hora · 5000/día — generoso para no romper el flujo del bot scripteado).
- **Residual / opcional:** Cloudflare Turnstile / hCaptcha para bots avanzados que ignoran el
  honeypot. El honeypot tiene fallback seguro: aunque un falso positivo descarte el guardado,
  el form igual abre WhatsApp, así que el contacto no se pierde.

**M3 — Faltan headers de seguridad.** ✅ `RESUELTO (df857dc)` (verificar en server)
No había HSTS/CSP/X-Frame-Options/X-Content-Type-Options/Referrer-Policy.
- **Fix aplicado:** `.htaccess` con X-Frame-Options, X-Content-Type-Options, Referrer-Policy,
  Permissions-Policy, HSTS y **CSP en Report-Only** (GA4/fonts/agenda whitelisted).
- **Verificar tras deploy:** `curl -I https://infouno.com.ar/` debe mostrar los headers. Si el
  proxy openresty los ignora, setearlos a nivel proxy o vía `header()` en los `.php`. Cuando el
  CSP Report-Only no reporte violaciones legítimas, pasarlo a enforce (`Content-Security-Policy`).

### 🟡 BAJO / Hardening

- **L1 — `session_id` controlado por el cliente:** upsert por session_id provisto por el cliente
  → posible sobrescritura/contaminación. Bajo (IDs random); se mitiga con rate-limit (H1/M2). `PENDIENTE`
- **L2 — Server banner:** ya no se expone la versión (hoy responde `Server: Apache`, verificado 2026-10-07). `RESUELTO`
- **L3 — HTTPS forzado:** `http://` → 301 `https` y HSTS presentes (verificado en prod 2026-10-07). `RESUELTO`
- **L4 — Email spoofing/deliverability:** configurar **SPF + DKIM + DMARC** del dominio (clave
  también para la auto-respuesta al lead de la Fase E). `PENDIENTE`
- **L5 — Prompt injection del bot:** guardrails G1/G2 en el system prompt; blast radius acotado
  (function-calling solo `guardar_lead`/`listo_para_agendar`, sin tools peligrosas). Monitorear. `ACEPTADO`
- **L6 — Patrón de scripts de diagnóstico:** durante el deploy se usaron `diag_*.php` que exponían
  config/DB; ya borrados (404). **Proceso:** nunca dejar scripts de diag en prod. `MITIGADO`
- **L7 — `sin-publicar/` (backup .zip):** gitignored y 404 en server. No desplegar a `public_html`. `OK`

---

## Roadmap de remediación

| Prioridad | Acción | Estado |
|---|---|---|
| 1 | M1 — fix `s()` anti email-injection | ✅ hecho (`df857dc`) |
| 2 | M3 — headers de seguridad (`.htaccess`) | ✅ hecho (`df857dc`), **verificar en server** |
| 3 | H1 — rate-limit en `chat.php` | ✅ hecho + **verificado en prod (429 OK)**. Falta: tope de gasto del proveedor (operativo) |
| 4 | M2 — honeypot + rate-limit en `lead.php` | ✅ hecho (código); Turnstile opcional |
| 5 | L4 — SPF/DKIM/DMARC del dominio | ⏳ pendiente (DNS) |
| 6 | L2/L3 — server_tokens off + forzar HTTPS/HSTS | ✅ verificado en prod (2026-10-07) |
| 7 | Consent Mode v2 antes de los tags de Google + política de privacidad (cookies/terceros) | ✅ hecho en código; **verificar banner en navegador tras deploy** |
| 8 | Topes de entrada (`infouno_read_json`/`infouno_clamp`) en chat, lead y diagnósticos + `CONNECTTIMEOUT` (el `infouno_dos_clean` del IOI® se reemplazó por el punto 13) | ✅ hecho y probado en local |
| 9 | `.htaccess`: deny de includes/internos/`.bak`, `www`→apex, caché | ✅ probado contra Apache local; **verificar en prod tras deploy** |
| 10 | Webhook WhatsApp (cartera): rechazar `app_secret`/`verify_token` vacío o placeholder | ✅ hecho (2026-12-12): responde 503 y loguea si falta alguno real |
| 11 | CSP en enforce | 🟡 scripts inline sacados (`assets/gtag-init.js`, `metodo-*/public/*.js`) y `report-uri /csp-report.php` activo; **sigue Report-Only**: mirar el log unos días y pasar a enforce (ver 2026-12-12) |
| 12 | Cartera: cookie `path` propio / subdominio, límite por IP en login de clientes, `noindex` en admin | 🟡 login: bloqueo por email + IP (hecho, 2026-12-12); falta cookie `path`/subdominio y `noindex` en admin |
| 13 | IOI®: calcular puntos en el server a partir de las respuestas | ✅ hecho (2026-12-12): `IOIEngine::fromAnswers()` + `ScoringConfig::QUESTIONS` |
| 14 | Tope global diario agotable por rotación de IP (chat 1.500 / lead 5.000) → Turnstile o Cloudflare | 🟡 `lead.php` ya no pierde el lead (sale por email con tope propio de 300/día); falta Turnstile/Cloudflare |

> **Nota de deploy:** `.htaccess` va a `public_html`. `db_lead.php` (fix M1) hay que **subirlo**
> a DonWeb para que tome efecto. Verificar headers con `curl -I` post-deploy.

---

## Actualización 2026-10-07 — Consent Mode y carga de fuentes

- **Consent Mode v2:** el `gtag('consent','default',{...denied})` va en el `<head>` de TODAS las páginas (incluidos Método UNO/DOS), antes de cualquier tag de Google (ver la actualización 2026-12-12 (2): hoy vive en `assets/gtag-init.js`). Google Ads (`INFOUNO.ads`) y GA4 se cargan solo tras aceptar el banner (`site.js`). Se quitó el `gtag.js` de AW incondicional. GTM (GTM-WWBJW7F) se eliminó del home: el contenedor publicado no tenía ningún tag (verificado en gtm.js).
- **Privacidad:** `privacidad.html` suma secciones de cookies/medición y terceros (proveedor de IA, Google, Cal.com).
- **Rendimiento:** se quitó el `@import` de Google Fonts de `styles.css` (cadena bloqueante) → `preconnect` + `<link>` en el `<head>`; `site.js` con `defer`.

## Actualización 2026-10-07 (2) — Topes de entrada y .htaccess

- **Topes de entrada (anti-abuso económico del LLM):** `ratelimit.php` suma `infouno_read_json()` (tope de bytes → 413) e `infouno_clamp()` (largo de strings, cantidad de ítems, profundidad). Los usan `chat.php` y `lead.php` (20 KB), `metodo-uno/diagnostico.php` y `metodo-dos/diagnostico2.php` (40 KB). `chat.php` además corta con >40 mensajes de historial, descarta ítems mal formados y limita `session_id` a 64 chars.
- **Método DOS®:** `infouno_dos_clean()` fuerza la forma y los rangos del input del motor IOI® (puntos 0–`max`, `max` ≤ 10, horas 0–168). El IOI® ya no puede salir de 0–100 ni lanzar excepciones antes de guardar el lead. Limitación conocida: el puntaje sigue calculándose con valores del cliente (ver nota `ponytail:` en el código).
- **Timeouts:** `CURLOPT_CONNECTTIMEOUT` en las llamadas al LLM (5 s) y al webhook de Make (2 s).
- **.htaccess:** deniega `db_lead.php`, `ratelimit.php`, `*.md|sql|bak*|log|ini|sh` y los directorios `ai-kb/ ai/ db/ docs/ seo/ sin-publicar/` (robots.txt no protege nada); redirige `www` → apex (301); caché de 1 día para JS/CSS y 7 días para PNG/SVG. Probado contra Apache local.

## Actualización 2026-12-12 — Hallazgos de la auditoría del repo

- **Leads (`db_lead.php`):** el aviso por email y la alerta VIP se "reclaman" con un `UPDATE … WHERE lead_notified = 0` atómico (dos requests en paralelo ya no duplican avisos); si el envío falla se libera la marca y el siguiente paso lo reintenta. El mapeo `web` ya no toma "no tengo web" como "tiene web" (falso VIP). La parte pura (`infouno_lead_prepare`) tiene tests en `tests/LeadTest.php`.
- **Tope global agotado:** `lead.php` manda el lead por email (`infouno_save_lead(..., $mailOnly = true)`) con su propio tope (bucket `leadmail`, 5/min, 30/h, 300/día) en vez de descartarlo.
- **Archivos de rate-limit:** `infouno_gc_dir()` borra los contadores y candados con más de 2 días (1 de cada 100 requests).
- **LLM:** una sola llamada (`llm.php`: `infouno_llm` / `infouno_llm_text`) para el bot y los dos diagnósticos. Siempre loguea el motivo del fallo.
- **IOI®:** el navegador manda solo las respuestas (`answers`); el server resuelve el puntaje. Una opción inexistente devuelve 400.
- **CSP:** sin scripts inline en ninguna página; `report-uri /csp-report.php` (log del server, con rate-limit). Sigue en Report-Only a propósito: el contenedor GTM puede cargar cosas que acá no vemos. **Para pasar a enforce:** revisar el log unos días, agregar al `.htaccess` lo legítimo que aparezca y cambiar `Content-Security-Policy-Report-Only` por `Content-Security-Policy`.
- **Cartera:** el bloqueo de login es por email + IP (5 intentos) más una red de seguridad por email (25 desde cualquier IP); un tercero ya no deja afuera a un cliente fallando desde su IP. El acceso de emergencia (break-glass) exige 2FA (`admin_totp_secret`) apenas existe un dueño nombrado; sin dueños nombrados sigue funcionando sin 2FA para poder arrancar.

## Actualización 2026-12-12 (2) — Google solo tras aceptar las cookies

- **Antes:** GTM y gtag (Ads) se cargaban siempre, y el `<noscript><iframe>` de GTM también; "Rechazar" no evitaba requests a Google, y la documentación decía lo contrario.
- **Ahora:** `assets/gtag-init.js` solo declara el consentimiento por defecto (todo denegado). `site.js` llama a `infounoLoadGoogle()` (GTM + Ads) únicamente al aceptar el banner o si ya había aceptado. Se quitó el `<noscript>` de GTM de las 10 páginas (sin JS no se puede pedir consentimiento). El texto del banner ahora nombra Google Analytics **y Google Ads**, igual que `privacidad.html`.
- **Verificado en navegador (local):** sin decisión solo sale `fonts.googleapis.com`; con "Rechazar" no se carga ningún script ni request de Google; con "Aceptar" se cargan GTM, gtag y Ads.
- **Costo:** quien rechaza o no responde ya no cuenta en GA4 ni en las conversiones de Ads.
- **Decisión (2026-12-12): la propiedad oficial de GA4 es `G-54V1PR8K7V`** (la de `window.INFOUNO.ga4` en `site.js`, con `anonymize_ip` y los eventos de conversión de `infoTrack`). La otra (`G-LVYB13N4RQ`) llega desde el contenedor GTM `GTM-PWQFQZWJ` y **hay que quitarla en GTM** (no se puede desde el repo): Tags → el tag "Google Analytics: configuración de GA4" / "Etiqueta de Google" con ID `G-LVYB13N4RQ` → pausar o borrar → Vista previa en la página → Enviar. Hasta hacerlo, cada visita que acepta cookies sigue enviando el `page_view` a las dos propiedades. Revisar de paso en la vista previa de GTM que el tag de Google Ads (`AW-18453126520`) no esté duplicado con el de `assets/gtag-init.js`.

## Actualización 2026-12-12 (3) — Email-bombing por leads falsos

- **Problema:** `lead.php` aceptaba el `source` que mandara el cliente y el formulario avisaba siempre; con `session_id` nuevos cada request disparaba un email (hasta 30/min por IP y 5000/día).
- **`source` fijado en el servidor:** `lead.php` solo admite `form` o `bot`; cualquier otro valor se pisa a `bot` (ya no se puede falsear `bot-ia`, `metodo-dos`, etc. en la base).
- **Formulario:** no trae teléfono ni email (coordina por WhatsApp), así que no se exige contacto; sí se exige **nombre** para avisar. Un POST vacío no genera email.
- **Tope de avisos (`infouno_notify_budget`):** 10/min y 40/h por IP, y un tope global diario `notify_daily_global` (default 300, configurable en `config.php`). Pasado el tope **el lead se guarda igual** en la base y solo se omite el email (queda una línea en el log del server). Aplica también al camino sin base de datos.
- **Costo:** durante un ataque, un lead legítimo puede quedar sin email (sigue en `wp_infouno_leads`). Revisar el log por `aviso de lead omitido por tope`.
- Tests: `tests/LeadTest.php` (formulario con nombre avisa; vacío o solo mensaje, no).
