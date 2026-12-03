</main>
  </div> <!-- /.main -->

  <div class="toasts" id="toasts" aria-live="polite"></div>

  <div class="global-search" id="global-search-modal" role="dialog" aria-modal="true" aria-labelledby="global-search-title" hidden>
    <div class="global-search__panel">
      <div class="global-search__head">
        <?= ui_icon('search') ?>
        <input type="search" id="global-search-input" role="combobox" aria-expanded="true"
               aria-controls="global-search-list" aria-activedescendant=""
               placeholder="Buscar notícias, mídias, páginas…" autocomplete="off">
        <button type="button" class="global-search__esc" data-global-search-close>Esc</button>
      </div>

      <div class="global-search__list" id="global-search-list" role="listbox" aria-label="Resultados e atalhos">
        <span id="global-search-title" class="sr-only-x">Busca global no painel</span>

        <!-- Grupo dinâmico ao digitar -->
        <div class="global-search__group" id="gs-group-query" hidden>
          <div class="global-search__gtitle">Pesquisar</div>
          <a class="global-search__opt" role="option" id="gs-q-noticias" data-gs-query="noticias.php" href="<?= BASE_URL ?>/admin/noticias.php">
            <?= ui_icon('news') ?>
            <span class="global-search__label"><span>Buscar “<strong data-gs-term></strong>” em Notícias</span></span>
            <kbd class="global-search__enter">↵</kbd>
          </a>
          <a class="global-search__opt" role="option" id="gs-q-media" data-gs-query="media.php" href="<?= BASE_URL ?>/admin/media.php">
            <?= ui_icon('image') ?>
            <span class="global-search__label"><span>Buscar “<strong data-gs-term></strong>” em Biblioteca de mídia</span></span>
            <kbd class="global-search__enter">↵</kbd>
          </a>
          <?php if (function_exists('can') && can('autores.gerir') && is_file(__DIR__ . '/autores.php')): ?>
          <a class="global-search__opt" role="option" id="gs-q-autores" data-gs-query="autores.php" href="<?= BASE_URL ?>/admin/autores.php">
            <?= ui_icon('users') ?>
            <span class="global-search__label"><span>Buscar “<strong data-gs-term></strong>” em Autores e equipe</span></span>
            <kbd class="global-search__enter">↵</kbd>
          </a>
          <?php endif; ?>
        </div>

        <?php
        $gs_quick = [
            ['editor.php',                 'Nova reportagem',     'pen',   null, false, 'Começar uma nova matéria'],
            ['noticias.php?status=revisao','Notícias em revisão', 'news',  null, false, 'Aguardando aprovação editorial'],
            ['pautas.php?filtro=atrasadas','Pautas atrasadas',    'inbox', null, false, 'Sugestões com prazo vencido'],
            ['perfil.php',                 'Meu perfil',          'user',  null, false, 'Dados de acesso e senha'],
            ['../index.php',               'Visualizar jornal',   'eye',   null, true,  'Abrir portal público em nova aba'],
        ];
        $gs_quick_vis = array_filter($gs_quick, static function ($item) {
            [$file, , , $perm] = $item;
            $base_file = strtok($file, '?');
            if (!is_file(__DIR__ . '/' . $base_file)) return false;
            return !$perm || (function_exists('can') && can($perm));
        });
        if (!empty($gs_quick_vis)):
        ?>
        <div class="global-search__group" data-gs-group="Ações rápidas">
          <div class="global-search__gtitle">Ações rápidas</div>
          <?php foreach ($gs_quick_vis as $idx => [$file, $label, $icon, $perm, $blank, $desc]): ?>
            <a class="global-search__opt" role="option" id="gs-quick-<?= $idx ?>"
               href="<?= $blank ? BASE_URL . '/index.php' : BASE_URL . '/admin/' . e($file) ?>"
               <?= $blank ? 'target="_blank" rel="noopener"' : '' ?>
               data-gs-text="<?= e($label . ' ' . $desc . ' Ações rápidas') ?>">
              <?= ui_icon($icon) ?>
              <span class="global-search__label">
                <span><?= e($label) ?></span>
                <small><?= e($desc) ?></small>
              </span>
              <kbd class="global-search__enter">↵</kbd>
            </a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($nav_groups) && is_array($nav_groups)):
          $gs_pages = [];
          foreach ($nav_groups as $group_title => $items) {
            foreach ($items as $it) {
              $file = $it[0] ?? '';
              $perm = $it[3] ?? null;
              if (!is_file(__DIR__ . '/' . $file)) continue;
              if ($perm && (!function_exists('can') || !can($perm))) continue;
              $gs_pages[] = [$file, $it[1], $it[2], $group_title];
            }
          }
          if (!empty($gs_pages)):
        ?>
        <div class="global-search__group" data-gs-group="Ir para">
          <div class="global-search__gtitle">Ir para</div>
          <div class="global-search__grid">
            <?php foreach ($gs_pages as $p_idx => [$file, $label, $icon, $g_title]): ?>
              <a class="global-search__opt" role="option" id="gs-nav-<?= $p_idx ?>"
                 href="<?= BASE_URL ?>/admin/<?= e($file) ?>"
                 data-gs-text="<?= e($label . ' ' . $g_title . ' Ir para') ?>">
                <?= ui_icon($icon) ?>
                <span class="global-search__label"><span><?= e($label) ?></span></span>
                <kbd class="global-search__enter">↵</kbd>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; endif; ?>
      </div>

      <div class="global-search__foot">
        <span><kbd>↑</kbd><kbd>↓</kbd> navegar</span>
        <span><kbd>↵</kbd> abrir</span>
        <span><kbd>Esc</kbd> fechar</span>
      </div>
    </div>
  </div>

  <?php
  // Modal do Assistente Editorial com IA (incluído globalmente)
  if (function_exists('ui_icon') && file_exists(__DIR__ . '/includes/modal-ai-assistant.php')) {
      require_once __DIR__ . '/includes/modal-ai-assistant.php';
  }
  ?>
  <script src="<?= BASE_URL ?>/assets/js/ai-assistant.js" defer></script>

  <script>
  (function () {
    'use strict';
    var doc = document, body = doc.body;
    function $(s, r) { return (r || doc).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || doc).querySelectorAll(s)); }

    /* ---- Menu lateral (drawer em telas menores) ---- */
    function setMenu(open) { body.classList.toggle('menu-open', open); }
    doc.addEventListener('click', function (e) {
      if (e.target.closest('[data-menu-open]')) { setMenu(true); return; }
      if (e.target.closest('[data-menu-close]')) { setMenu(false); return; }
      if (e.target.closest('.sidebar .nav-item') && window.innerWidth < 1024) { setMenu(false); }
    });

    /* ---- Dropdowns ---- */
    function closeDropdowns(except) {
      $$('[data-dropdown].is-open').forEach(function (d) {
        if (d !== except) {
          d.classList.remove('is-open');
          var t = $('[data-dropdown-toggle]', d);
          if (t) { t.setAttribute('aria-expanded', 'false'); }
        }
      });
    }
    doc.addEventListener('click', function (e) {
      var toggle = e.target.closest('[data-dropdown-toggle]');
      if (toggle) {
        var dd = toggle.closest('[data-dropdown]');
        var willOpen = !dd.classList.contains('is-open');
        closeDropdowns(dd);
        dd.classList.toggle('is-open', willOpen);
        toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        return;
      }
      if (!e.target.closest('[data-dropdown]')) { closeDropdowns(null); }
    });

    /* ---- Avisos dispensáveis ---- */
    doc.addEventListener('click', function (e) {
      var b = e.target.closest('[data-dismiss]');
      if (b) {
        var a = b.closest('.alert');
        if (a) { a.remove(); }
      }
    });

    /* ---- Modais ---- */
    var lastFocus = null;
    function openModal(id) {
      var m = doc.getElementById(id);
      if (!m) { return; }
      lastFocus = doc.activeElement;
      m.classList.add('is-open');
      body.classList.add('is-locked');
      var f = $('input:not([type=hidden]):not([type=file]), select, textarea, button[data-modal-primary]', m);
      if (f) { setTimeout(function () { f.focus(); }, 30); }
    }
    function closeModal(m) {
      if (!m) { return; }
      m.classList.remove('is-open');
      if (!$('.modal.is-open')) { body.classList.remove('is-locked'); }
      if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
      m.dispatchEvent(new CustomEvent('modal:close'));
    }
    window.farolModal = { open: openModal, close: function (id) { closeModal(doc.getElementById(id)); } };
    doc.addEventListener('click', function (e) {
      var o = e.target.closest('[data-modal-open]');
      if (o) { e.preventDefault(); openModal(o.getAttribute('data-modal-open')); return; }
      if (e.target.closest('[data-modal-close]')) { closeModal(e.target.closest('.modal')); return; }
      if (e.target.classList && e.target.classList.contains('modal')) { closeModal(e.target); }
    });

    /* ---- Toasts ---- */
    window.farolToast = function (msg) {
      var box = doc.getElementById('toasts');
      var t = doc.createElement('div');
      t.className = 'toast';
      t.setAttribute('role', 'status');
      t.textContent = msg;
      box.appendChild(t);
      setTimeout(function () { t.remove(); }, 3500);
    };

    /* ---- Copiar para a área de transferência ---- */
    doc.addEventListener('click', function (e) {
      var b = e.target.closest('[data-copy]');
      if (!b) { return; }
      var text = b.getAttribute('data-copy');
      var done = function () { window.farolToast('Link copiado para a área de transferência'); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () { window.prompt('Copie o link:', text); });
      } else { window.prompt('Copie o link:', text); }
    });

    /* ---- Diálogo de confirmação (links e formulários com data-confirm) ---- */
    var confirmEl = null, confirmAction = null;
    function buildConfirm() {
      confirmEl = doc.createElement('div');
      confirmEl.className = 'modal';
      confirmEl.id = 'modal-confirmacao';
      confirmEl.setAttribute('role', 'alertdialog');
      confirmEl.setAttribute('aria-modal', 'true');
      confirmEl.innerHTML =
        '<div class="modal__panel modal__panel--sm">' +
          '<div class="modal__body" style="padding-top:24px">' +
            '<h3 class="modal__title" data-c-title></h3>' +
            '<p class="muted" data-c-text></p>' +
          '</div>' +
          '<div class="modal__foot">' +
            '<button type="button" class="btn" data-modal-close>Cancelar</button>' +
            '<button type="button" class="btn btn--danger" data-c-ok data-modal-primary></button>' +
          '</div>' +
        '</div>';
      body.appendChild(confirmEl);
      $('[data-c-ok]', confirmEl).addEventListener('click', function () {
        var fn = confirmAction; confirmAction = null;
        closeModal(confirmEl);
        if (fn) { fn(); }
      });
    }
    function askConfirm(el, action) {
      if (!confirmEl) { buildConfirm(); }
      $('[data-c-title]', confirmEl).textContent = el.getAttribute('data-confirm-title') || 'Confirmar ação';
      $('[data-c-text]', confirmEl).textContent = el.getAttribute('data-confirm');
      var ok = $('[data-c-ok]', confirmEl);
      ok.textContent = el.getAttribute('data-confirm-ok') || 'Confirmar';
      ok.className = 'btn ' + (el.getAttribute('data-confirm-tone') === 'primary' ? 'btn--primary' : 'btn--danger');
      confirmAction = action;
      openModal('modal-confirmacao');
    }
    doc.addEventListener('click', function (e) {
      var a = e.target.closest('a[data-confirm]');
      if (!a) { return; }
      e.preventDefault();
      askConfirm(a, function () { window.location.href = a.href; });
    });
    doc.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-confirm]');
      if (!b || !b.form) { return; }
      e.preventDefault();
      askConfirm(b, function () { if (b.form.requestSubmit) { b.form.requestSubmit(b); } else { b.form.submit(); } });
    });
    doc.addEventListener('submit', function (e) {
      var f = e.target;
      if (f.hasAttribute('data-confirm') && !f.__confirmed) {
        e.preventDefault();
        e.stopImmediatePropagation();
        askConfirm(f, function () { f.__confirmed = true; if (f.requestSubmit) { f.requestSubmit(); } else { f.submit(); } f.__confirmed = false; });
      }
    }, true);

    /* ---- Estado de carregamento nos envios + proteção contra clique duplo ---- */
    doc.addEventListener('submit', function (e) {
      var f = e.target;
      if (e.defaultPrevented || f.getAttribute('data-no-loading') !== null) { return; }
      if (f.__sending) { e.preventDefault(); return; }
      f.__sending = true;
      var btn = e.submitter || $('button[type=submit]', f);
      setTimeout(function () { if (btn) { btn.classList.add('is-loading'); } }, 0);
      setTimeout(function () { f.__sending = false; if (btn) { btn.classList.remove('is-loading'); } }, 15000);
    });
    window.addEventListener('pageshow', function (e) {
      if (e.persisted) { $$('.is-loading').forEach(function (b) { b.classList.remove('is-loading'); }); $$('form').forEach(function (f) { f.__sending = false; }); }
    });

    /* ---- Busca global (modal acessível, sem conflito com #modal-cmdk do editor) ---- */
    var gsModal = doc.getElementById('global-search-modal');
    var gsInput = doc.getElementById('global-search-input');
    var gsList  = doc.getElementById('global-search-list');
    var gsQueryGroup = doc.getElementById('gs-group-query');
    var gsPrevFocus = null;
    var gsActiveIdx = -1;

    function normText(s) {
      return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }
    function visibleOpts() {
      if (!gsList) return [];
      return $$('.global-search__opt', gsList).filter(function (el) {
        var grp = el.closest('.global-search__group');
        return !el.hidden && (!grp || !grp.hidden);
      });
    }
    function setActiveOpt(idx) {
      var opts = visibleOpts();
      opts.forEach(function (o) {
        o.classList.remove('is-active');
        o.setAttribute('aria-selected', 'false');
      });
      if (!opts.length) {
        gsActiveIdx = -1;
        if (gsInput) gsInput.setAttribute('aria-activedescendant', '');
        return;
      }
      gsActiveIdx = ((idx % opts.length) + opts.length) % opts.length;
      var cur = opts[gsActiveIdx];
      cur.classList.add('is-active');
      cur.setAttribute('aria-selected', 'true');
      if (gsInput) gsInput.setAttribute('aria-activedescendant', cur.id || '');
      cur.scrollIntoView({ block: 'nearest' });
    }
    function filterGlobalSearch() {
      if (!gsInput || !gsList) return;
      var raw = gsInput.value.trim();
      var words = normText(raw).split(/\s+/).filter(Boolean);

      if (gsQueryGroup) {
        gsQueryGroup.hidden = !raw;
        if (raw) {
          $$('[data-gs-term]', gsQueryGroup).forEach(function (el) { el.textContent = raw; });
          $$('[data-gs-query]', gsQueryGroup).forEach(function (a) {
            a.href = '<?= BASE_URL ?>/admin/' + a.getAttribute('data-gs-query') + '?q=' + encodeURIComponent(raw);
          });
        }
      }

      $$('[data-gs-group]', gsList).forEach(function (grp) {
        var any = false;
        $$('.global-search__opt', grp).forEach(function (opt) {
          var hay = normText(opt.getAttribute('data-gs-text'));
          var match = words.every(function (w) { return hay.indexOf(w) !== -1; });
          opt.hidden = !match;
          if (match) any = true;
        });
        grp.hidden = !any;
      });
      setActiveOpt(0);
    }
    function openGlobalSearch() {
      if (!gsModal) return;
      gsPrevFocus = doc.activeElement;
      setMenu(false);
      closeDropdowns(null);
      gsModal.hidden = false;
      body.classList.add('is-locked');
      if (gsInput) { gsInput.value = ''; filterGlobalSearch(); gsInput.focus(); }
    }
    function closeGlobalSearch() {
      if (!gsModal || gsModal.hidden) return;
      gsModal.hidden = true;
      if (!$('.modal.is-open')) body.classList.remove('is-locked');
      if (gsPrevFocus && gsPrevFocus.focus) gsPrevFocus.focus();
    }

    doc.addEventListener('click', function (e) {
      if (e.target.closest('[data-global-search-open]')) { e.preventDefault(); openGlobalSearch(); return; }
      if (e.target.closest('[data-global-search-close]')) { closeGlobalSearch(); return; }
      if (e.target === gsModal) { closeGlobalSearch(); }
    });
    if (gsModal) {
      gsModal.addEventListener('mousedown', function (e) {
        if (e.target !== gsInput && !e.target.closest('a')) e.preventDefault();
      });
    }
    if (gsList) {
      gsList.addEventListener('mouseover', function (e) {
        var opt = e.target.closest('.global-search__opt');
        if (!opt) return;
        var idx = visibleOpts().indexOf(opt);
        if (idx !== -1) setActiveOpt(idx);
      });
    }
    if (gsInput) {
      gsInput.addEventListener('input', filterGlobalSearch);
      gsInput.addEventListener('keydown', function (e) {
        if (e.isComposing || e.keyCode === 229) return;
        if (e.key === 'ArrowDown' || (e.key === 'Tab' && !e.shiftKey)) {
          e.preventDefault(); setActiveOpt(gsActiveIdx + 1);
        } else if (e.key === 'ArrowUp' || (e.key === 'Tab' && e.shiftKey)) {
          e.preventDefault(); setActiveOpt(gsActiveIdx - 1);
        } else if (e.key === 'Enter') {
          var opts = visibleOpts();
          if (opts[gsActiveIdx]) { e.preventDefault(); opts[gsActiveIdx].click(); }
        }
      });
    }
    window.addEventListener('pageshow', function (e) {
      if (e.persisted) closeGlobalSearch();
    });

    /* ---- Atalhos globais: "/" e Ctrl/⌘+K (sem conflitar com #modal-cmdk do editor) ---- */
    doc.addEventListener('keydown', function (e) {
      var tag = (e.target.tagName || '').toLowerCase();
      var typing = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable;
      var hasEditorCmdk = !!doc.getElementById('modal-cmdk');

      if (e.key === '/' && !typing) {
        e.preventDefault(); openGlobalSearch(); return;
      }
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k' && !hasEditorCmdk) {
        e.preventDefault();
        if (gsModal && !gsModal.hidden) closeGlobalSearch();
        else openGlobalSearch();
        return;
      }
      if (e.key === 'Escape') {
        if (gsModal && !gsModal.hidden) { closeGlobalSearch(); return; }
        setMenu(false); closeDropdowns(null);
        var open = $$('.modal.is-open'); if (open.length) { closeModal(open[open.length - 1]); }
      }
    });

    /* ---- Campos que crescem com o texto ---- */
    function grow(t) { t.style.height = 'auto'; t.style.height = t.scrollHeight + 'px'; }
    $$('textarea[data-autogrow]').forEach(function (t) { grow(t); t.addEventListener('input', function () { grow(t); }); });
    window.addEventListener('load', function () { $$('textarea[data-autogrow]').forEach(grow); });

    /* ---- Aviso de alterações não salvas ---- */
    $$('form[data-dirty-guard]').forEach(function (f) {
      var dirty = false, flag = $('[data-dirty-flag]');
      f.addEventListener('input', function () {
        if (!dirty) { dirty = true; if (flag) { flag.textContent = 'Alterações não salvas'; flag.className = 'badge badge--warn'; } }
      });
      f.addEventListener('submit', function () { dirty = false; });
      window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    });

    /* ---- Pré-visualização do site em moldura reduzida ---- */
    function fitDevices() {
      $$('[data-device]').forEach(function (v) {
        var fr = $('iframe', v);
        if (fr) { fr.style.transform = 'scale(' + (v.clientWidth / 1440) + ')'; }
      });
    }
    window.addEventListener('resize', fitDevices);
    window.addEventListener('load', fitDevices);
    fitDevices();
  })();
  </script>

</body>
</html>