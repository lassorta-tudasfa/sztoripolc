  // --- Mesék a szerverről (WordPress-változat) ---
  // A mesék szövege nincs benne az oldalban: a WordPress szakaszonként adja ki
  // (regelo/v1/mese/<id>?szakasz=<node>), és csak annak, aki jogosult rá
  // (ingyenes mese vagy előfizető). A readerStories csak a már letöltött
  // szakaszokat tartalmazza.
  var REGELO_API_CFG = window.REGELO_API || {};
  var regeloApiUrl = REGELO_API_CFG.url || '/wp-json/regelo/v1/';
  var regeloNonce = REGELO_API_CFG.nonce || '';
  var regeloState = { zarolas: false, elofizeto: false, pdf: true, ingyenes: [], ingyenes_db: 2 };
  var regeloRenderSeq = 0;

  function regeloApi(path, retried){
    var headers = { 'Accept': 'application/json' };
    if(regeloNonce){ headers['X-WP-Nonce'] = regeloNonce; }
    return fetch(regeloApiUrl + path, { credentials: 'same-origin', headers: headers, cache: 'no-store' }).then(function(resp){
      return resp.json().catch(function(){ return {}; }).then(function(body){
        var state = (body && body.allapot) || (body && body.data && body.data.allapot);
        if(state){ regeloState = state; }
        if(resp.ok){ return body; }
        // Lejárt vagy más felhasználóhoz tartozó biztonsági kód: újat kérünk.
        if(body && body.code === 'rest_cookie_invalid_nonce' && !retried){
          var ajax = REGELO_API_CFG.ajax || '/wp-admin/admin-ajax.php';
          return fetch(ajax + '?action=rest-nonce', { credentials: 'same-origin', cache: 'no-store' })
            .then(function(r){ return r.ok ? r.text() : ''; })
            .catch(function(){ return ''; })
            .then(function(n){
              n = (n || '').trim();
              regeloNonce = (n && n !== '0' && n !== '-1') ? n : '';
              return regeloApi(path, true);
            });
        }
        var err = new Error((body && body.code) || 'hiba');
        err.code = body && body.code;
        err.status = resp.status;
        throw err;
      });
    });
  }

  function regeloBook(storyId){
    if(!readerStories[storyId]){ readerStories[storyId] = { start: null, nodes: {} }; }
    return readerStories[storyId];
  }

  function regeloFetchNode(storyId, nodeId){
    var q = 'mese/' + encodeURIComponent(storyId) + (nodeId ? '?szakasz=' + encodeURIComponent(nodeId) : '');
    return regeloApi(q).then(function(body){
      var book = regeloBook(storyId);
      book.start = body.start;
      book.nodes[body.szakasz] = body.node;
    });
  }

  function regeloPdfAllowed(){
    return !!(regeloState && regeloState.pdf);
  }

  function regeloStoryTitle(id){
    var s = storyData.filter(function(x){ return x.id === id; })[0];
    return s ? s.title : id;
  }

  // Elfogyott az ingyenes keret: a mese helyén egy tájékoztató jelenik meg.
  // (Az előfizetés ablakát a következő lépésben kötjük be.)
  function regeloShowLocked(storyId){
    var el = document.getElementById('readerContent');
    var story = storyData.filter(function(s){ return s.id === storyId; })[0];
    var html = '';
    if(story){
      applyCategoryAccent(el, story.cat);
      var bg = story.img
        ? 'background-image:url(' + story.img + ');background-size:cover;background-position:center 35%;'
        : 'background:' + categoryColor(story.cat) + ';';
      html += '<div class="reader-header" style="' + bg + '"><span class="genre">' + categoryLabel(story.cat) + '</span></div>';
      html += '<h1>' + story.title + '</h1>';
      if(story.hook){ html += '<p>' + story.hook + '</p>'; }
    }
    var free = (regeloState && regeloState.ingyenes) || [];
    var db = (regeloState && regeloState.ingyenes_db) || 2;
    html += '<div class="decision-card regelo-zarolt">' +
      '<div class="decision-label">Előfizetőknek</div>' +
      '<p class="decision-prompt">Elolvastad a ' + db + ' ingyenes mesédet. Előfizetéssel minden mese a tiéd, havi 990 Ft-ért.</p>';
    if(free.length){
      html += '<p class="decision-prompt">Az ingyenes meséidet bármikor folytathatod:</p><div class="decision-choices">' +
        free.map(function(id, i){
          return '<a href="#/olvas/' + id + '" class="decision-choice"><span class="choice-letter">' + String.fromCharCode(65 + i) + '</span><span>' + regeloStoryTitle(id) + '</span></a>';
        }).join('') + '</div>';
    }
    html += '<p class="decision-prompt"><a href="#/sztoripolc" class="reader-ending-link">Vissza a Sztoripolcra</a></p></div>';
    el.innerHTML = html;
  }

  function renderReader(storyId, nodeId){
    var seq = ++regeloRenderSeq;
    var book = readerStories[storyId];
    if(book && book.start && book.nodes[nodeId || book.start]){
      renderReaderNow(storyId, nodeId);
      return;
    }
    if(readerTypewriterTimer){ clearTimeout(readerTypewriterTimer); readerTypewriterTimer = null; }
    var el = document.getElementById('readerContent');
    el.innerHTML = '<p class="regelo-betoltes">Betöltés…</p>';
    regeloFetchNode(storyId, nodeId).then(function(){
      if(seq === regeloRenderSeq){ renderReaderNow(storyId, nodeId); }
    }).catch(function(err){
      if(seq !== regeloRenderSeq){ return; }
      if(err && err.code === 'regelo_zarolt'){
        regeloShowLocked(storyId);
      } else if(err && err.status === 404){
        el.innerHTML = '<p>Ez a mese még nincs feltöltve az olvasóba.</p>';
      } else {
        el.innerHTML = '<p>Nem sikerült betölteni a mesét. Ellenőrizd az internetkapcsolatot, és próbáld újra.</p>' +
          '<p><button type="button" class="reader-pdf-btn" id="regeloUjra">Újrapróbálom</button></p>';
        var again = document.getElementById('regeloUjra');
        if(again){ again.addEventListener('click', function(){ renderReader(storyId, nodeId); }); }
      }
    });
  }

  // A PDF-hez a teljes megtett út kell: a hiányzó szakaszokat egyben kérjük le.
  function buildReaderPdfBlob(storyId, story){
    var entry = loadReaderProgress()[storyId];
    var path = (entry && entry.path) || [];
    var book = regeloBook(storyId);
    var missing = path.filter(function(id, i){ return !book.nodes[id] && path.indexOf(id) === i; });
    var ready = missing.length
      ? regeloApi('mese/' + encodeURIComponent(storyId) + '?szakaszok=' + encodeURIComponent(missing.join(','))).then(function(body){
          book.start = body.start;
          Object.keys(body.nodes || {}).forEach(function(k){ book.nodes[k] = body.nodes[k]; });
        })
      : Promise.resolve();
    return ready.then(function(){
      return buildReaderPdfBlobNow(storyId, story);
    }, function(err){
      throw { userMessage: (err && err.code === 'regelo_zarolt')
        ? 'A történet PDF-ben mentése az előfizetők extrája.'
        : 'Nem sikerült betölteni a történetet, próbáld újra.' };
    });
  }

  // Vízjel a PDF minden oldalán: halvány „Sztoripolc” felirat középen, alul
  // kis betűkkel a letöltő e-mail-címe és a letöltés dátuma.
  function regeloPdfWatermark(doc, fontName, pageWidth, pageHeight){
    function pad(n){ return (n < 10 ? '0' : '') + n; }
    var d = new Date();
    var date = d.getFullYear() + '.' + pad(d.getMonth() + 1) + '.' + pad(d.getDate()) + '.';
    var email = regeloState && regeloState.email;
    var line = (email ? 'Letöltötte: ' + email : 'Letöltve') + ' · ' + date + ' · sztoripolc.hu';
    var pages = doc.internal.getNumberOfPages();
    for(var i = 1; i <= pages; i++){
      doc.setPage(i);
      if(doc.GState && doc.setGState){
        doc.saveGraphicsState();
        doc.setGState(new doc.GState({ opacity: 0.07 }));
        doc.setFont(fontName, 'bold');
        doc.setFontSize(78);
        doc.setTextColor(102, 64, 140);
        var a = 35 * Math.PI / 180;
        var tw = doc.getTextWidth('Sztoripolc');
        doc.text('Sztoripolc', pageWidth / 2 - Math.cos(a) * tw / 2, pageHeight / 2 + Math.sin(a) * tw / 2, { angle: 35 });
        doc.restoreGraphicsState();
      }
      doc.setFont(fontName, 'normal');
      doc.setFontSize(7.5);
      doc.setTextColor(150, 140, 125);
      doc.text(line, pageWidth / 2, pageHeight - 22, { align: 'center' });
    }
  }

  // Másolásvédelem: a mese szövege nem jelölhető ki, nem másolható, és nem
  // nyomtatható (képernyőfotó ellen nincs védelem).
  (function(){
    function inReader(t){
      return t && t.closest && t.closest('#readerView') && !t.closest('input, textarea');
    }
    ['copy', 'cut', 'contextmenu', 'dragstart', 'selectstart'].forEach(function(type){
      document.addEventListener(type, function(e){ if(inReader(e.target)){ e.preventDefault(); } }, true);
    });
    document.addEventListener('keydown', function(e){
      if(!(e.ctrlKey || e.metaKey) || readerView.hidden){ return; }
      var k = (e.key || '').toLowerCase();
      var inInput = e.target && e.target.closest && e.target.closest('input, textarea');
      if(k === 'p' || (!inInput && (k === 'c' || k === 'x' || k === 'a' || k === 's'))){ e.preventDefault(); }
    }, true);
  })();

