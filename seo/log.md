# Bitácora SEO — Infouno

Registro de lo implementado y lo pendiente. Espejo operativo de la Fase 1.5/1.6 de `ai/analysis.md`.

---

## ✅ Copy sin promesa de WordPress (2026-12-12)

- **`index.html`**: `meta description` ya no dice "estabilidad de WordPress" (el sitio es HTML estático); queda alineada con `og:description`.
- **`servicios.html`**: la bajada del hero deja de decir "Sitio en WordPress"; la FAQ "¿Trabajan con WordPress?" se actualizó después (ver abajo).
- `ai-kb/kb_infouno.md` (lo que le dice el bot a los clientes) también se reescribió sin WordPress + MySQL (2026-12-12).
- **WordPress descartado por el momento:** la FAQ "¿Trabajan con WordPress?" de `servicios.html` (visible y `FAQPage` JSON-LD, texto espejo) ahora responde que por el momento no, y se quitó "WordPress es una de nuestras capacidades" de la card de Desarrollo Web. La pregunta se mantiene (tiene intención de búsqueda). Docs `ai/` alineados.

---

## ✅ URLs limpias de los diagnósticos + footer común (2026-12-12)

- **`/metodo-uno/` y `/metodo-dos/`** son ahora las URLs públicas (antes `/metodo-uno/public/metodo-uno-nivel1.html`). El `.htaccess` redirige (301) la larga vieja a la limpia. `canonical`, `og:url`, `sitemap.xml` y el enlace del home apuntan a la limpia.
- **Footer común** (`partials/footer.html`): suma el enlace a **Nosotros** (antes solo lo tenía el footer de contacto) → mejor enlazado interno.
- Google Consent Mode/GTM/gtag pasaron a `assets/gtag-init.js` (misma lógica, un solo archivo); sin cambios en `title`/`description`/H1.

---

## ✅ Sprint 1 — Cimientos técnicos + on-page base (2026-06-17)

- **`robots.txt`** (raíz): permite páginas públicas, bloquea backend (`chat.php`, `lead.php`, `db_lead.php`, `config*.php`) e internos (`/ai/`, `/ai-kb/`, `/db/`, `/sin-publicar/`), referencia el sitemap.
- **`sitemap.xml`** (raíz): todas las URLs públicas con prioridades.
- **`canonical` + Open Graph + Twitter Card** en las 7 páginas originales.
- **Schema.org JSON-LD** `ProfessionalService` + `WebSite` en `index.html` (tel real, `areaServed: Argentina`).
- **Titles / meta descriptions** refinados con keywords nacionales por pilar.
- Verificado: JSON-LD válido, sitemap bien formado, 1 canonical/og/title por página, sin regresión de Core Web Vitals.

## ✅ Sprint 2 — Contenido on-page + datos estructurados (2026-06-17)

- **FAQ visible + `FAQPage` JSON-LD** en `servicios.html` (6 Q&A) y `soluciones-ia.html` (6 Q&A), texto espejo schema↔visible.
- **Interlinking bidireccional** entre pilares (CTA al pie de cada FAQ) → refuerza el silo.
- Contenido alineado a la narrativa de marca (Anthropic/Claude) y al guardrail G2 (sin precios).

## ✅ Landing Calculadora ROI (2026-06-17)

- Nueva página **`calculadora-roi.html`**: widget de calculadora reutilizado (`initCalc` en `site.js`, sin tocar JS), copy propio orientado a ahorro/ROI, explicador de 3 pasos, FAQ (3 Q&A) + `FAQPage`.
- Sumada al **`sitemap.xml`** (8 URLs) y enlazada desde el **footer** de las 7 páginas (columna Servicios).
- Cross-link interno con `soluciones-ia.html`.

## ✅ Medición — GA4 + consentimiento + eventos (2026-06-18)

- **Banner de consentimiento + Google Consent Mode v2** en `assets/site.js` (+ estilos en `styles.css`). GA4 (`G-54V1PR8K7V`) **opt-in**: no carga `gtag.js` ni setea cookies hasta aceptar (Ley 25.326 / G4). Decisión recordada en `localStorage`.
- **5 eventos de conversión** vía `window.infoTrack()`: `generate_lead` (form), `click_whatsapp` (delegado), `click_phone` (delegado; sin `tel:` aún), `open_agenda`, `bot_lead_captured` (cierre del bot, una vez por sesión).
- Verificado en Chrome headless: banner aparece/recuerda decisión, Aceptar carga GA4, Rechazar no, y 4/5 eventos disparan (falta `tel:` para el quinto).
- Base para el dashboard Looker: ver [dashboard-reporting.md](dashboard-reporting.md).

## ✅ Consentimiento + rendimiento (2026-10-07)

- **Consent Mode v2 antes de cualquier tag de Google** (inline en el `<head>` de las 10 páginas, incl. Método UNO/DOS). Google Ads (`AW-18453126520`, `INFOUNO.ads`) y GA4 se cargan solo tras aceptar el banner. Se quitó el `gtag.js` de AW incondicional.
- **GTM (`GTM-WWBJW7F`) eliminado del home:** el contenedor publicado no tenía tags (verificado en `gtm.js`).
- **Fuentes:** se quitó el `@import` de Google Fonts de `styles.css` → `preconnect` + `<link>` en el `<head>`; `site.js` con `defer`.
- **`.htaccess`:** redirección `www` → apex (301), caché 1 día JS/CSS y 7 días PNG/SVG.
- **`privacidad.html`:** secciones de cookies/medición y terceros.
- Pendiente de verificar en prod: banner, Aceptar/Rechazar y que las conversiones de Ads sigan registrándose con consentimiento.

---

## 🔄 Rediseño de la home (2026-12-11)

- **H1 nuevo:** "Tu web contesta. Tu WhatsApp también." (antes: "Tu web y tu WhatsApp vendiendo por vos…"). `<head>` de SEO sin cambios (title, description, canonical, OG, JSON-LD).
- **Estructura:** hero → casos de éxito (Balanzas SIP, Tresxtresd, Ichinen Dojo, con fotos lazy) → servicios → cómo trabajamos (enlace al diagnóstico Método UNO) → CTA → footer mínimo.
- **Sale de la home:** dolores, calculadora ROI (sigue en `calculadora-roi.html`), franja de cifras y footer de 4 columnas → la home **ya no enlaza** a `nosotros.html` ni `calculadora-roi.html`. Vigilar en Search Console.
- Fuente Inter (se deja de cargar Space Grotesk + Manrope en la home) + `assets/home.css`.
- **`contacto.html`** pasa al mismo diseño (header/footer de la home). `<head>` SEO sin cambios; H1 igual en contenido. El footer de contacto enlaza `nosotros.html` y `calculadora-roi.html`.
- **`nosotros.html`** pasa al mismo diseño (mismo contenido y H1). **Método UNO/DOS:** solo cambia paleta (navy + naranja) y fuente (Inter) en sus estilos inline; wizard, header con progreso y `<head>` sin cambios. Los acentos llevan `!important` porque el panel Tweaks de `site.js` los pisa en línea. Además se corrige un desborde horizontal en celular que ya existía (glows + header del wizard).

## 2026-12-31 — FAQ en el home e imagen OG

- **`index.html`:** 4 preguntas visibles antes del CTA final + `FAQPage` en el JSON-LD (distintas de las de los pilares).
- **Todas las páginas:** `og:image`/`twitter:image` pasan a `assets/og.png` (1200×630), `twitter:card` `summary_large_image`.

## ⏳ Pendiente

| Prioridad | Tarea | Tipo |
|---|---|---|
| Baja | Migración a silos `/soluciones/…`, `/casos-exito/…` + redirects 301 | Depende de WordPress |
| Baja | Expandir cuerpo de cada pilar con más contenido keyword-driven | Contenido |
| Continuo | SEO off-page: directorios AR, cámaras pyme, guest posts | Marketing |
| Continuo | Bucle mensual GA4 + Search Console (revisar keywords/errores) | Análisis |

> Decisiones de copy abiertas (a criterio del negocio): mención de "WordPress" en la meta del home y de "Anthropic/Claude" en el cuerpo de `soluciones-ia.html` (el bot real corre con OpenAI `gpt-4o-mini`). Es posicionamiento de marca, no bug técnico.
