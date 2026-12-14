# Marca y Textos (Brand)

> Fuente de verdad de identidad visual, tono y datos publicables de Infouno. Se lee antes de tocar diseño, CSS, textos visibles, copy o cifras. Resumen en `CLAUDE.md` → "Marca y textos". _Creado: 2026-12-11._

---

## 1. Estado actual (leer primero)

Hoy conviven **tres** versiones de la identidad. Hasta que se decida (ver §7), la regla es: **la guía oficial manda para piezas nuevas, el código existente no se migra sin pedido.**

| Fuente | Fondo | Acento | Tipografía |
|---|---|---|---|
| **Guía oficial** (este doc, §2) | `#0f1e2e` / `#080e13` | `#4894d6` | Inter |
| `assets/styles.css` (en producción) | `--bg:#080B11` | `--acc:#3E9BE6` | Space Grotesk (títulos) + Manrope (texto) |
| Rediseño de la home (`assets/home.css`, en revisión) | navy `#101c33` / `#0c162a` + secciones claras | naranja `#f26b1d` | Inter |

En código, **siempre usar las variables** (`var(--acc)`, `var(--acc-soft)`, `var(--bg)`, `var(--ff-head)`…) y no hex sueltos: así un cambio de identidad se hace en un solo lugar.

## 2. Guía oficial

- **Fondo:** siempre oscuro azulado. `#0f1e2e` (principal) o `#080e13` (header y zonas más oscuras). Nunca blanco.
- **Texto principal:** `#dae2eb`. Nunca blanco puro `#ffffff`.
- **Texto secundario:** `#a5afc1`.
- **Acento IA:** `#4894d6`, reservado para la palabra "IA", tecnología y highlights.
- **CTA primario:** botón `#4c96d6`, texto blanco, bordes redondeados.
- **CTA secundario:** outline `#30353a`, texto `#a5afc1`.
- **Badges / etiquetas:** `#5fafec`, 14px, peso medium.
- **WhatsApp / éxito:** siempre `#24d265`.
- **Tipografía:** Inter en todos los niveles. Nunca serifas ni fuentes decorativas. H1 48–64px bold · H2 32–40px bold · cuerpo 16–18px regular con interlineado amplio.
- **Titulares:** texto claro con la palabra clave (por ejemplo "IA") resaltada en el acento.
- **Logo:** el multicolor (azul `#006BB5`, verde `#86B81C`, rojo `#E4462B`, amarillo `#FBC900`) va solo en favicon y perfiles de redes. En la web se usa el wordmark "infouno.ia" en texto claro.
- **Imágenes:** fondos oscuros con gradientes azulados sutiles. Nada de fotos de stock genéricas. En casos de éxito, fotos reales del cliente.

## 3. Botones y enlaces (efecto de la casa)

Todo botón, card o píldora que se cree o enlace lleva un efecto de hover notorio pero **suave**, reusando los patrones de `assets/styles.css` (`.eyebrow--link`, `.pillar--link`, `.remate a`):

- Tinte de fondo `var(--acc-soft)`, borde `var(--acc)`, glow tenue (`box-shadow` con `var(--glow)`).
- Elevación de **máx. 1px** (`translateY(-1px)`).
- Destello leve: gradiente blanco a ≈.08 de opacidad que cruza en ~.9s.
- Flecha que se desplaza al hacer hover.
- Siempre con `:focus-visible` (mismo estilo que el hover) y `prefers-reduced-motion` (sin desplazamientos ni destello).
- Evitar rellenos de gradiente completos, glows fuertes o saltos bruscos en elementos secundarios.

> Nota: `.eyebrow--link` todavía tiene el tinte escrito como `rgba(62,155,230,.14)`. En piezas nuevas usar `var(--acc-soft)` (mismo valor hoy, pero sigue a la marca si cambia).

## 4. Tono de voz

- Directo, sin vueltas, orientado a resultados (más ventas, menos tiempo).
- Voseo y referencias que el emprendedor argentino conoce: inflación, stock, WhatsApp.
- Sin tecnicismos innecesarios; si hace falta uno, explicarlo en una línea.
- Nada de promesas infladas ni frases de relleno. Concreto, con números **aprobados** (§5).
- Frases de marca (con criterio, sin repetirlas): "No hacemos solo páginas lindas. Hacemos sistemas que resuelven." · "IA sobre bases sólidas, no experimentos." · "Tu negocio trabaja incluso mientras dormís." · "+ Ventas, − tiempo."
- Propuestas y casos siguen el Método UNO®: dolor → diagnóstico → solución → resultado.

## 5. Datos publicables

| Dato | Valor | Estado |
|---|---|---|
| Años en el mercado | +10 | Aprobado en la guía · `index.html` muestra **+15** → confirmar |
| Proyectos entregados | +150 | Aprobado en la guía · `index.html` muestra **+67** → confirmar |
| PyMEs automatizadas | +40 | Aprobado en la guía · `index.html` muestra **+5** → confirmar |
| WhatsApp | +54 9 11 5939-7079 · `https://wa.me/5491159397079` | Aprobado |
| Diagnóstico gratuito | Formulario de 3 pasos, unos 5 minutos, sin compromiso | Aprobado |
| Consultoría gratuita | 15 min por Google Meet | Aprobado |

- **No inventar** métricas, porcentajes de mejora, clientes, testimonios ni precios. Si un boceto o pedido trae un número que no está en esta tabla, reemplazarlo por un texto sin número y avisar.
- Clientes que se pueden nombrar como casos: Balanzas SIP (Sistemas Industriales de Pesaje), Tresxtresd e Ichinen Dojo (los del rediseño de la home). Uno nuevo se suma acá antes de publicarlo.
- El bot nunca da precios (G2, `ai/guardrails.md`).

## 6. CTAs

- **Primario:** "Probar Asistente IA en vivo".
- **Secundario:** "Solicitar presupuesto" (vía WhatsApp).
- **Otros:** "Iniciar diagnóstico", "Agendar consultoría gratuita" / "Agendar demo" (abre la agenda), calculadora de ahorro/ROI.
- Botón verde de WhatsApp en el header y flotante.

## 7. Decisiones pendientes

1. ¿El navy + naranja de la home rediseñada pasa a ser la identidad oficial (y se extiende al resto, moviendo los tokens de `home.css` a `styles.css`) o queda solo en la home? Mientras tanto: no extender el naranja ni las secciones claras.
2. ¿Cuáles son las cifras reales (§5)? Mientras tanto: no publicar cifras.
3. Nombre del cliente: ¿"Tresxtresd" o "Tres x tres d"?

Cuando se decida algo, actualizar este doc (y `CLAUDE.md` → "Decisiones abiertas") en el mismo commit.

---

> Referencias: reglas del bot en `ai/rules.md` y `ai/guardrails.md` · estructura de la home en `ai/analysis.md`.
