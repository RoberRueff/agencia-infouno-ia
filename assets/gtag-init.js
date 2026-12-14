/* Infouno — Google: Consent Mode v2 + carga de GTM/Ads SOLO tras aceptar las cookies.
   Va en <head> SIN async/defer: el consentimiento por defecto (todo denegado) debe quedar declarado
   antes que cualquier tag de Google. Acá NO se pide nada a Google: site.js llama a
   infounoLoadGoogle() únicamente cuando el usuario acepta el banner (o ya había aceptado).
   Quien rechaza o no responde no genera ninguna request a Google. Archivo propio (no inline) por la CSP. */
window.dataLayer = window.dataLayer || [];
function gtag() { dataLayer.push(arguments); }
gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied', wait_for_update: 500 });

var infounoGoogleLoaded = false;
function infounoLoadGoogle() {
  if (infounoGoogleLoaded) return; infounoGoogleLoaded = true;

  // Google Tag Manager
  (function (w, d, s, l, i) {
    w[l] = w[l] || []; w[l].push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });
    var f = d.getElementsByTagName(s)[0], j = d.createElement(s), dl = l != 'dataLayer' ? '&l=' + l : '';
    j.async = true; j.src = 'https://www.googletagmanager.com/gtm.js?id=' + i + dl;
    f.parentNode.insertBefore(j, f);
  })(window, document, 'script', 'dataLayer', 'GTM-PWQFQZWJ');

  // Google Ads (gtag.js). El gtag('js') y el config de GA4 los hace site.js (loadGA).
  var g = document.createElement('script');
  g.async = true; g.src = 'https://www.googletagmanager.com/gtag/js?id=AW-18453126520';
  document.head.appendChild(g);
  gtag('config', 'AW-18453126520');
}
