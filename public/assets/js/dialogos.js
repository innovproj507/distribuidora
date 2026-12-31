/**
 * Ventanas de diálogo propias (reemplazan alert / confirm / prompt del navegador).
 *   alert(msg)                    → modal con "Entendido" (no bloquea; devuelve una promesa)
 *   Dialogo.confirmar(msg, opts)  → Promise<boolean>   (usar con await)
 *   Dialogo.pedir(msg, valor)     → Promise<string|null>
 *   Dialogo.enviar(ev, msg)       → para onsubmit/onclick="return Dialogo.enviar(event, '¿Seguro?')"
 * Sin dependencias: trae su propio CSS.
 */
(function () {
  if (window.Dialogo) return;

  var css = ''
    + '.dlg-fondo{position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:100000;display:flex;align-items:center;justify-content:center;padding:16px;animation:dlgf .15s ease-out}'
    + '.dlg{background:#fff;border-radius:16px;box-shadow:0 20px 50px rgba(0,0,0,.3);width:100%;max-width:420px;padding:22px 22px 18px;font-family:inherit;animation:dlgp .18s ease-out;box-sizing:border-box;display:flex;flex-direction:column;max-height:calc(100vh - 32px)}'
    + '@supports (height:100dvh){.dlg-fondo{height:100dvh;bottom:auto}.dlg{max-height:calc(100dvh - 32px)}}'
    + '.dlg-cab{display:flex;gap:12px;align-items:stretch;flex:0 1 auto;min-height:0}'
    + '.dlg-cuerpo{display:flex;flex-direction:column;min-width:0;min-height:0;flex:1 1 auto}'
    + '.dlg-ico{flex:none;align-self:flex-start;width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700}'
    + '.dlg-ico.info{background:#e0f2fe;color:#0369a1}.dlg-ico.ok{background:#dcfce7;color:#15803d}.dlg-ico.error{background:#fee2e2;color:#dc2626}.dlg-ico.pregunta{background:#fef3c7;color:#b45309}'
    + '.dlg-tit{font-weight:700;font-size:16px;color:#111827;margin:0 0 4px;flex:none}'
    + '.dlg-msg{font-size:14px;color:#4b5563;white-space:pre-line;word-break:break-word;line-height:1.45;overflow-y:auto;min-height:0;overscroll-behavior:contain}'
    + '.dlg-in{flex:none;width:100%;margin-top:14px;padding:10px 12px;border:1px solid #d1d5db;border-radius:10px;font-size:14px;box-sizing:border-box;outline:none}'
    + '.dlg-in:focus{border-color:#14532d;box-shadow:0 0 0 3px rgba(20,83,45,.15)}'
    + '.dlg-bot{flex:none;display:flex;justify-content:flex-end;gap:8px;margin-top:18px}'
    + '.dlg-bot button{padding:9px 18px;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;border:1px solid transparent}'
    + '.dlg-cancel{background:#fff;border-color:#d1d5db!important;color:#4b5563}.dlg-cancel:hover{background:#f3f4f6}'
    + '.dlg-ok{background:#14532d;color:#fff}.dlg-ok:hover{background:#166534}.dlg-ok.peligro{background:#dc2626}.dlg-ok.peligro:hover{background:#b91c1c}'
    + '@keyframes dlgf{from{opacity:0}to{opacity:1}}@keyframes dlgp{from{opacity:0;transform:translateY(8px) scale(.97)}to{opacity:1;transform:none}}';
  var st = document.createElement('style');
  st.textContent = css;
  (document.head || document.documentElement).appendChild(st);

  var ICONOS = { info: 'i', ok: '✓', error: '!', pregunta: '?' };

  function tipoDe(msg) {
    var m = String(msg).trim();
    if (/^(error|no se pudo|no se puede|ocurri|tu sesi|falt|seleccione|agregue|el nombre es|este navegador)/i.test(m)) return 'error';
    if (/^(listo|copiado|mensaje copiado|guardado)/i.test(m)) return 'ok';
    return 'info';
  }

  function abrir(o) {
    return new Promise(function (resolve) {
      var fondo = document.createElement('div');
      fondo.className = 'dlg-fondo';
      fondo.setAttribute('role', 'dialog');
      fondo.setAttribute('aria-modal', 'true');
      var caja = document.createElement('div');
      caja.className = 'dlg';
      var cab = document.createElement('div');
      cab.className = 'dlg-cab';
      var ico = document.createElement('div');
      ico.className = 'dlg-ico ' + o.tipo;
      ico.textContent = ICONOS[o.tipo] || 'i';
      var cuerpo = document.createElement('div');
      cuerpo.className = 'dlg-cuerpo';
      if (o.titulo) { var t = document.createElement('p'); t.className = 'dlg-tit'; t.textContent = o.titulo; cuerpo.appendChild(t); }
      var msg = document.createElement('div');
      msg.className = 'dlg-msg';
      msg.textContent = o.mensaje;
      cuerpo.appendChild(msg);
      cab.appendChild(ico); cab.appendChild(cuerpo);
      caja.appendChild(cab);

      var input = null;
      if (o.pedir) {
        input = document.createElement('input');
        input.type = 'text'; input.className = 'dlg-in'; input.value = o.valor || '';
        caja.appendChild(input);
      }

      var bot = document.createElement('div');
      bot.className = 'dlg-bot';
      var cancel = null;
      if (o.cancelar) {
        cancel = document.createElement('button');
        cancel.type = 'button'; cancel.className = 'dlg-cancel'; cancel.textContent = o.cancelar;
        bot.appendChild(cancel);
      }
      var ok = document.createElement('button');
      ok.type = 'button'; ok.className = 'dlg-ok' + (o.peligro ? ' peligro' : ''); ok.textContent = o.ok;
      bot.appendChild(ok);
      caja.appendChild(bot);
      fondo.appendChild(caja);

      var previo = document.activeElement;
      var largo = false; // el texto no cabe y se desplaza
      function cerrar(valor) {
        document.removeEventListener('keydown', tecla, true);
        fondo.remove();
        if (previo && previo.focus) { try { previo.focus(); } catch (e) {} }
        resolve(valor);
      }
      function aceptar() { cerrar(o.pedir ? input.value : true); }
      function rechazar() { cerrar(o.pedir ? null : (o.cancelar ? false : true)); }
      function tecla(e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); rechazar(); }
        else if (e.key === 'Enter') {
          e.preventDefault(); e.stopPropagation();
          var foco = document.activeElement;
          if (cancel && foco === cancel) rechazar();
          else if (foco === ok || foco === input) aceptar();
          // Con un texto largo y botón Cancelar, Enter sobre el texto no acepta nada sin querer
          else if (!(largo && cancel)) aceptar();
        }
      }
      ok.addEventListener('click', aceptar);
      if (cancel) cancel.addEventListener('click', rechazar);
      fondo.addEventListener('mousedown', function (e) { if (e.target === fondo && o.cancelar) rechazar(); });
      document.addEventListener('keydown', tecla, true);
      document.body.appendChild(fondo);
      largo = msg.scrollHeight > msg.clientHeight + 1;
      if (largo) msg.tabIndex = 0; // se puede enfocar y mover con las flechas
      if (input) { input.focus({ preventScroll: true }); input.select(); }
      else if (largo && cancel) msg.focus({ preventScroll: true });
      else ok.focus({ preventScroll: true });
      msg.scrollTop = 0;
    });
  }

  var PELIGRO = /eliminar|anular|borrar|desactivar|descartar|perder|cancelar|quitar|desinstalar|no se puede deshacer/i;

  var Dialogo = {
    aviso: function (msg, opts) {
      opts = opts || {};
      return abrir({ mensaje: String(msg == null ? '' : msg), tipo: opts.tipo || tipoDe(msg), titulo: opts.titulo || '', ok: opts.ok || 'Entendido' });
    },
    confirmar: function (msg, opts) {
      opts = opts || {};
      msg = String(msg == null ? '' : msg);
      var peligro = opts.peligro != null ? opts.peligro : PELIGRO.test(msg);
      return abrir({ mensaje: msg, tipo: 'pregunta', titulo: opts.titulo || '', ok: opts.ok || (peligro ? 'Sí, continuar' : 'Aceptar'), cancelar: opts.cancelar || 'Cancelar', peligro: peligro });
    },
    pedir: function (msg, valor, opts) {
      opts = opts || {};
      return abrir({ mensaje: String(msg == null ? '' : msg), tipo: 'pregunta', titulo: opts.titulo || '', ok: opts.ok || 'Aceptar', cancelar: opts.cancelar || 'Cancelar', pedir: true, valor: valor });
    },
    /** onsubmit / onclick="return Dialogo.enviar(event, 'msg')": pregunta y luego reenvía el formulario. */
    enviar: function (ev, msg, opts) {
      var el = ev.currentTarget || ev.target;
      if (el.dataset && el.dataset.dlgOk === '1') { el.dataset.dlgOk = ''; return true; }
      ev.preventDefault();
      Dialogo.confirmar(msg, opts).then(function (si) {
        if (!si) return;
        var form = el.tagName === 'FORM' ? el : el.form;
        if (el.tagName === 'FORM') {
          el.dataset.dlgOk = '1';
          if (form.requestSubmit) form.requestSubmit(); else form.submit();
        } else if (form && form.requestSubmit) {
          form.requestSubmit(el);
        } else { el.dataset.dlgOk = '1'; el.click(); }
      });
      return false;
    }
  };

  window.Dialogo = Dialogo;
  window.alert = function (msg) { return Dialogo.aviso(msg); };
})();
