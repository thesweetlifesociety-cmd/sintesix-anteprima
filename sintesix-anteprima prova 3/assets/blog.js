/* SINTESIX · gli articoli pubblicati dallo Studio su WordPress
   La Bacheca e la pagina articolo.html leggono i post da /wp-json/ (stesso dominio).
   Su GitHub Pages o aprendo i file dal computer non fa nulla. */
(function () {
  var d = document;
  var api = '/wp-json/wp/v2/';
  var loc = window.location;
  if (!/^https?:$/.test(loc.protocol) || /github\.io$/.test(loc.hostname)) return;

  var MESI = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
  function data(iso) {
    var p = String(iso || '').slice(0, 10).split('-');
    if (p.length < 3) return '';
    return parseInt(p[2], 10) + ' ' + MESI[parseInt(p[1], 10) - 1] + ' ' + p[0];
  }
  // qTranslate-X: se arrivano i marcatori di lingua, teniamo solo l'italiano
  function qt(s) {
    s = String(s || '');
    var m = s.match(/\[:it\]([\s\S]*?)(?=\[:[a-z]{0,2}\]|$)/) || s.match(/<!--:it-->([\s\S]*?)<!--:-->/);
    if (m) return m[1];
    return s.replace(/\[:[a-z]{0,2}\]/g, '').replace(/<!--:[a-z]{0,2}-->/g, '');
  }
  function testo(html) {
    var t = d.createElement('div');
    t.innerHTML = qt(html);
    return (t.textContent || '').replace(/\s+/g, ' ').trim();
  }
  function chiave(s) { return String(s || '').toLowerCase().replace(/[^a-z0-9àèéìòù]+/g, ''); }
  function corto(s, n) {
    if (s.length <= n) return s;
    s = s.slice(0, n);
    return s.slice(0, s.lastIndexOf(' ')).replace(/[,;:.\s]+$/, '') + '…';
  }
  function el(tag, cls, txt) {
    var e = d.createElement(tag);
    if (cls) e.className = cls;
    if (txt != null) e.textContent = txt;
    return e;
  }
  function termini(p) {
    var t = (p._embedded && p._embedded['wp:term']) || [];
    var cat = [];
    t.forEach(function (gruppo) {
      (gruppo || []).forEach(function (x) { if (x && x.taxonomy === 'category') cat.push(x); });
    });
    return cat;
  }
  // in quale colonna della Bacheca va il post, e con che etichetta
  function sezione(p) {
    if (p.type === 'riflessioni') return { col: 'articoli', etichetta: 'Articoli' };
    if (p.type === 'curiosita') return { col: 'curiosita', etichetta: 'Curiosità' };
    var cat = termini(p);
    var slug = cat.map(function (c) { return (c.slug || '').toLowerCase(); }).join(' ');
    if (/auguri/.test(slug)) return { col: 'auguri', etichetta: 'Auguri annuali' };
    if (/curiosit/.test(slug)) return { col: 'curiosita', etichetta: 'Curiosità' };
    var nome = '';
    cat.forEach(function (c) {
      if (!nome && !/^(uncategorized|senza-categoria)$/.test(c.slug || '')) nome = testo(c.name);
    });
    return { col: 'articoli', etichetta: nome || 'Articoli' };
  }
  function immagine(p, misura) {
    var m = p._embedded && p._embedded['wp:featuredmedia'] && p._embedded['wp:featuredmedia'][0];
    if (!m || !m.source_url) return null;
    var s = m.media_details && m.media_details.sizes;
    var scelta = (s && misura && s[misura]) || null;
    return {
      src: scelta ? scelta.source_url : m.source_url,
      w: scelta ? scelta.width : (m.media_details && m.media_details.width),
      h: scelta ? scelta.height : (m.media_details && m.media_details.height),
      alt: m.alt_text || ''
    };
  }
  function carica(q) {
    return fetch(api + q, { credentials: 'omit', headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
  }
  // il contenuto arriva dallo Studio, ma per sicurezza togliamo script e attributi on*
  function pulisci(html) {
    var doc = new DOMParser().parseFromString('<div>' + qt(html) + '</div>', 'text/html');
    var box = doc.body.firstChild;
    [].forEach.call(box.querySelectorAll('script, style, iframe:not([src*="youtube-nocookie.com"]), object, embed, form'), function (x) { x.remove(); });
    [].forEach.call(box.querySelectorAll('*'), function (x) {
      [].slice.call(x.attributes).forEach(function (a) {
        if (/^on/i.test(a.name) || (/^(href|src)$/i.test(a.name) && /^\s*javascript:/i.test(a.value))) x.removeAttribute(a.name);
      });
      if (x.tagName === 'IMG') { x.setAttribute('loading', 'lazy'); x.removeAttribute('srcset'); x.removeAttribute('sizes'); }
      if (x.tagName === 'A' && /^https?:/i.test(x.getAttribute('href') || '') && x.hostname !== loc.hostname) x.setAttribute('rel', 'noopener');
    });
    return box.innerHTML;
  }

  // ---- Bacheca: i post si aggiungono in cima alla colonna giusta
  var colonne = d.querySelector('.colonne-bacheca');
  if (colonne) {
    // i pezzi fino a febbraio 2026 sono già nella pagina: da WordPress prendiamo solo i nuovi
    var DAL = '2026-03-01T00:00:00';
    var gia = {};
    [].forEach.call(colonne.querySelectorAll('.sp-risorsa-titolo'), function (h) { gia[chiave(h.textContent)] = 1; });
    var q = '?per_page=50&after=' + DAL + '&_embed=wp:term,wp:featuredmedia';
    var prendi = function (tipo) { return carica(tipo + q).catch(function () { return []; }); };
    Promise.all([prendi('riflessioni'), prendi('curiosita'), prendi('posts')]).then(function (liste) {
      var posts = [].concat(liste[0] || [], liste[1] || [], liste[2] || []).filter(function (p) {
        return !gia[chiave(testo(p.title && p.title.rendered))];
      }).sort(function (a, b) { return a.date < b.date ? 1 : -1; });
      if (!posts.length) return;
      var nuovi = { articoli: [], curiosita: [], auguri: [] };
      posts.forEach(function (p) {
        var s = sezione(p);
        var li = el('li'); li.setAttribute('data-categoria', s.col);
        var a = el('a', 'sp-risorsa' + (s.col === 'auguri' ? ' sp-risorsa-augurio' : ''));
        a.href = 'articolo.html?t=' + (p.type === 'post' ? 'posts' : p.type) + '&a=' + encodeURIComponent(p.slug);
        var alto = el('span', 'sp-risorsa-alto');
        alto.appendChild(el('span', 'sp-risorsa-data', data(p.date)));
        alto.appendChild(el('span', 'sp-risorsa-cat', s.etichetta));
        var basso = el('span', 'sp-risorsa-basso');
        var titolo = el('h3', 'sp-risorsa-titolo', testo(p.title && p.title.rendered));
        var riga = corto(testo(p.excerpt && p.excerpt.rendered), 140);
        var img = s.col === 'auguri' ? immagine(p, 'medium_large') : null;
        if (img) {
          var i = el('img', 'sp-risorsa-img'); i.src = img.src; i.alt = ''; i.loading = 'lazy';
          if (img.w) i.width = img.w; if (img.h) i.height = img.h;
          basso.appendChild(i);
          var testi = el('span', 'sp-risorsa-testi'); testi.appendChild(titolo);
          if (riga) testi.appendChild(el('span', 'sp-risorsa-riga', riga));
          basso.appendChild(testi);
        } else {
          basso.appendChild(titolo);
          if (riga) basso.appendChild(el('span', 'sp-risorsa-riga', riga));
        }
        basso.appendChild(el('span', 'sp-freccia', '→')).setAttribute('aria-hidden', 'true');
        a.appendChild(alto); a.appendChild(basso); li.appendChild(a);
        nuovi[s.col].push(li);
      });
      Object.keys(nuovi).forEach(function (k) {
        var col = d.getElementById('col-' + k);
        if (!col || !nuovi[k].length) return;
        var ul = col.querySelector('ul');
        for (var n = nuovi[k].length - 1; n >= 0; n--) ul.insertBefore(nuovi[k][n], ul.firstChild);
        var tot = ul.children.length;
        var conta = col.querySelector('.colonna-conta');
        if (conta) conta.textContent = tot;
        var link = d.querySelector('.filtri a[href="#col-' + k + '"]');
        if (link) link.textContent = link.textContent.replace(/\(\d+\)/, '(' + tot + ')');
      });
    }).catch(function () {});
  }

  // ---- Pagina del singolo articolo
  var pagina = d.querySelector('[data-articolo-wp]');
  if (pagina) {
    var slug = new URLSearchParams(loc.search).get('a') || '';
    var occhiello = pagina.querySelector('.occhiello');
    var h1 = pagina.querySelector('h1');
    var corpo = pagina.querySelector('.articolo');
    var manca = function () {
      h1.textContent = 'Articolo non trovato';
      corpo.innerHTML = '<p>L’articolo che cercate non è disponibile. Trovate tutti gli altri nella <a href="bacheca.html">Bacheca</a>.</p>';
      var r = d.createElement('meta'); r.name = 'robots'; r.content = 'noindex'; d.head.appendChild(r);
    };
    var tipo = new URLSearchParams(loc.search).get('t') || 'posts';
    if (['posts', 'riflessioni', 'curiosita'].indexOf(tipo) < 0 || !/^[^\/?#&\s]+$/.test(slug)) { manca(); return; }
    carica(tipo + '?slug=' + encodeURIComponent(slug) + '&_embed=wp:term,wp:featuredmedia').then(function (r) {
      var p = r && r[0];
      if (!p) { manca(); return; }
      var s = sezione(p);
      var titolo = testo(p.title && p.title.rendered);
      var riassunto = testo(p.excerpt && p.excerpt.rendered);
      d.title = titolo + ' · SINTESIX';
      var md = d.querySelector('meta[name="description"]');
      if (md) md.setAttribute('content', corto(riassunto, 155) || ('Dalla Bacheca dello Studio SINTESIX, ' + data(p.date) + '.'));
      var can = d.createElement('link'); can.rel = 'canonical';
      can.href = loc.origin + loc.pathname + '?t=' + tipo + '&a=' + encodeURIComponent(p.slug); d.head.appendChild(can);
      occhiello.innerHTML = '';
      var b = el('a', null, 'Bacheca'); b.href = 'bacheca.html';
      occhiello.appendChild(b);
      occhiello.appendChild(d.createTextNode(' · ' + s.etichetta + ' · ' + data(p.date)));
      h1.textContent = titolo;
      var html = '';
      var img = immagine(p, 'large');
      if (img && !/<img/i.test(qt(p.content && p.content.rendered))) {
        html += '<figure class="foto articolo-copertina"><img src="' + img.src.replace(/"/g, '&quot;') + '" alt="' + img.alt.replace(/"/g, '&quot;') + '"' +
          (img.w ? ' width="' + img.w + '" height="' + img.h + '"' : '') + '></figure>';
      }
      corpo.innerHTML = html + pulisci(p.content && p.content.rendered);
      pagina.classList.add('caricato');
    }).catch(manca);
  }
})();
