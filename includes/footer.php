<?php
/**
 * O FAROL - Rodapé público
 */
declare(strict_types=1);
require_once __DIR__ . '/functions.php';

$settings = get_site_settings();

// Na capa a faixa de pauta já aparece antes do rodapé; não repetir.
$is_home = basename($_SERVER['PHP_SELF'] ?? '') === 'index.php';
$home_has_pitch = $is_home && !empty($settings['modulo_banner_pauta']);

$footer_categories = get_active_categories();
$js_version = (int)@filemtime(__DIR__ . '/../assets/js/portal.js');

/** Quebra um campo de várias linhas em linhas não vazias. */
$footer_lines = static fn(?string $text): array => array_values(array_filter(array_map('trim', explode("\n", (string)$text)), 'strlen'));
?>

  <?php if (!$home_has_pitch) require __DIR__ . '/components/banner-pauta.php'; ?>

  <footer class="footer">
    <div class="container-farol">

      <div class="footer__grid">
        <div class="footer__brand">
          <a class="footer__logo" href="<?= BASE_URL ?>/index.php" aria-label="<?= e($settings['site_nome']) ?> — página inicial">
            <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
              <path d="M24 57L28.5 24H35.5L40 57H24Z" fill="#a11d2b"/>
              <path d="M26.2 41H37.8L36.6 50H27.4L26.2 41Z" fill="#0f172a"/>
              <path d="M28 30.5H36L35.4 36H28.6L28 30.5Z" fill="#0f172a"/>
              <rect x="27" y="20" width="10" height="4" fill="#f8fafc"/>
              <rect x="29.5" y="12.5" width="5" height="7.5" fill="#0f172a" stroke="#f8fafc" stroke-width="1.6"/>
              <path d="M28 12.5L32 7.5L36 12.5H28Z" fill="#f8fafc"/>
              <path d="M25 15.5L8 11M25 17.5L5 18M39 15.5L56 11M39 17.5L59 18" stroke="#a11d2b" stroke-width="1.8" stroke-linecap="round"/>
              <path d="M16 57H48" stroke="#f8fafc" stroke-width="2" stroke-linecap="round"/>
            </svg>
            <span><?= e($settings['site_nome']) ?></span>
          </a>
          <p class="footer__about"><?= e($settings['site_descricao']) ?></p>
          <p class="footer__edition">
            <strong>Edição digital nº <?= e($settings['edicao_atual_numero']) ?></strong>
            <span><?= e($settings['site_subtitulo']) ?></span>
          </p>
        </div>

        <nav class="footer__col" aria-label="Navegação do site">
          <h5>Navegação</h5>
          <ul>
            <li><a href="<?= BASE_URL ?>/index.php">Capa</a></li>
            <li><a href="<?= BASE_URL ?>/edicoes.php">Edições e Dossiês</a></li>
            <li><a href="#" data-portal-search-open>Buscar no acervo</a></li>
            <li><a href="<?= BASE_URL ?>/enviar-pauta.php">Sugerir pauta</a></li>
          </ul>
        </nav>

        <?php if ($footer_categories): ?>
        <nav class="footer__col" aria-label="Editorias">
          <h5>Editorias</h5>
          <ul>
            <?php foreach ($footer_categories as $cat): ?>
              <li><a href="<?= BASE_URL ?>/categoria.php?slug=<?= urlencode($cat['slug']) ?>"><?= e(category_label($cat['nome'])) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </nav>
        <?php endif; ?>

        <?php $sede = $footer_lines($settings['sede_redacao'] ?? ''); if ($sede): ?>
        <div class="footer__col">
          <h5>Redação</h5>
          <address>
            <?php foreach ($sede as $linha): ?>
              <?php if (filter_var($linha, FILTER_VALIDATE_EMAIL)): ?>
                <div><a href="mailto:<?= e($linha) ?>"><?= e($linha) ?></a></div>
              <?php else: ?>
                <div><?= e($linha) ?></div>
              <?php endif; ?>
            <?php endforeach; ?>
          </address>
        </div>
        <?php endif; ?>

        <?php $equipe = $footer_lines($settings['corpo_editorial_discente'] ?? ''); $orient = $footer_lines($settings['orientacao_pedagogica'] ?? ''); if ($equipe || $orient): ?>
        <div class="footer__col">
          <?php if ($equipe): ?>
            <h5>Corpo editorial discente</h5>
            <div>
              <?php foreach ($equipe as $linha): ?><div><?= e($linha) ?></div><?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if ($orient): ?>
            <h5 class="footer__subhead">Orientação pedagógica</h5>
            <div>
              <?php foreach ($orient as $linha): ?><div><?= e($linha) ?></div><?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>

      <?php
        // Links oficiais cadastrados no painel; sem endereço real, aparecem só como texto.
        $oficiais = [];
        foreach ($footer_lines($settings['links_oficiais'] ?? '') as $link_str) {
            $parts = explode('|', $link_str);
            $label = trim($parts[0] ?? '');
            $url = trim($parts[1] ?? '');
            if ($label !== '') $oficiais[] = [$label, ($url === '' || $url === '#') ? null : $url];
        }
      ?>
      <?php if ($oficiais): ?>
        <ul class="footer__official" aria-label="Links oficiais">
          <?php foreach ($oficiais as [$label, $url]): ?>
            <li><?php if ($url): ?><a href="<?= e($url) ?>"><?= e($label) ?></a><?php else: ?><span><?= e($label) ?></span><?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <div class="footer__bottom">
        <p><?= e($settings['direitos_autorais']) ?></p>
        <nav aria-label="Rodapé">
          <a href="<?= BASE_URL ?>/admin/index.php">Painel CMS</a>
        </nav>
      </div>

    </div>
  </footer>

  <button type="button" id="btn-back-to-top" title="Voltar ao topo" aria-label="Voltar ao topo">
    <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg>
  </button>

  <!-- Lightbox de imagens -->
  <div id="image-lightbox" class="hidden fixed inset-0 z-50 bg-black bg-opacity-90 flex flex-col items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Imagem ampliada">
    <button type="button" id="lightbox-close" class="absolute top-6 right-6 text-white text-3xl font-bold hover:text-gray-300 focus:outline-none" aria-label="Fechar">&times;</button>
    <div class="max-w-4xl max-h-[85vh] flex flex-col items-center">
      <img id="lightbox-img" src="" alt="" class="max-h-[75vh] w-auto rounded shadow-2xl object-contain">
      <p id="lightbox-caption" class="text-xs sm:text-sm text-gray-300 font-sans mt-3 text-center max-w-xl"></p>
    </div>
  </div>

  <!-- Busca global do portal -->
  <div class="portal-search" id="portal-search-modal" role="dialog" aria-modal="true" aria-labelledby="portal-search-title" hidden>
    <div class="portal-search__panel">
      <div class="portal-search__head">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        <input type="search" id="portal-search-input" role="combobox" aria-expanded="true"
               aria-controls="portal-search-list" aria-activedescendant=""
               placeholder="Buscar reportagens, temas ou editorias…" autocomplete="off">
        <button type="button" class="portal-search__esc" data-portal-search-close>Esc</button>
      </div>

      <div class="portal-search__list" id="portal-search-list" role="listbox" aria-label="Resultados e editorias">
        <span id="portal-search-title" class="visually-hidden">Busca global no jornal</span>

        <div class="portal-search__group" id="ps-group-results" hidden>
          <div class="portal-search__gtitle">Reportagens e conteúdos</div>
          <div id="ps-results-list"></div>
        </div>
        <div class="portal-search__empty" id="ps-empty" hidden style="padding:20px 14px;text-align:center;color:var(--muted,#64748b);font-size:.875rem;">
          Nenhum resultado encontrado para “<strong data-ps-term></strong>”.
        </div>

        <div class="portal-search__group" data-ps-group="Ações rápidas">
          <div class="portal-search__gtitle">Ações rápidas</div>
          <a class="portal-search__opt" role="option" id="ps-quick-0" href="<?= BASE_URL ?>/index.php" data-ps-text="Capa do jornal início">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M3 12l9-9 9 9M5 10v10h14V10"/></svg>
            <span class="portal-search__label"><span>Capa do jornal</span><small>Voltar para a página principal</small></span>
            <kbd class="portal-search__enter">↵</kbd>
          </a>
          <a class="portal-search__opt" role="option" id="ps-quick-1" href="<?= BASE_URL ?>/edicoes.php" data-ps-text="Edições digitais dossiês especiais">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2"/></svg>
            <span class="portal-search__label"><span>Edições &amp; Dossiês</span><small>Cadernos especiais e números completos</small></span>
            <kbd class="portal-search__enter">↵</kbd>
          </a>
          <a class="portal-search__opt" role="option" id="ps-quick-2" href="<?= BASE_URL ?>/enviar-pauta.php" data-ps-text="Sugerir pauta enviar ideia">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M12 4v16m8-8H4"/></svg>
            <span class="portal-search__label"><span>Sugerir pauta</span><small>Envie uma ideia de reportagem para a redação</small></span>
            <kbd class="portal-search__enter">↵</kbd>
          </a>
        </div>

        <?php
        $ps_cats = $nav_cats ?? ($cats ?? []);
        if (!empty($ps_cats) && is_array($ps_cats)):
        ?>
        <div class="portal-search__group" data-ps-group="Editorias">
          <div class="portal-search__gtitle">Editorias</div>
          <div class="portal-search__grid">
            <?php foreach ($ps_cats as $c_idx => $cat): ?>
              <a class="portal-search__opt" role="option" id="ps-cat-<?= (int)$c_idx ?>"
                 href="<?= BASE_URL ?>/categoria.php?slug=<?= urlencode((string)$cat['slug']) ?>"
                 data-ps-text="<?= e((string)$cat['nome'] . ' editoria') ?>">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M4 6h16M4 12h16M4 18h10"/></svg>
                <span class="portal-search__label"><span><?= e(function_exists('category_label') ? category_label((string)$cat['nome']) : (string)$cat['nome']) ?></span></span>
                <kbd class="portal-search__enter">↵</kbd>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <div class="portal-search__foot">
        <span><kbd>↑</kbd><kbd>↓</kbd> navegar</span>
        <span><kbd>↵</kbd> abrir</span>
        <span><kbd>Esc</kbd> fechar</span>
      </div>
    </div>
  </div>

  <?php
  $ps_items = [];
  if (function_exists('getDBConnection')) {
      try {
          $ps_pdo = getDBConnection();
          $ps_stmt = $ps_pdo->query("
              SELECT n.titulo, n.slug, n.subtitulo, n.chapeu, c.nome AS categoria
              FROM noticias n
              LEFT JOIN categorias c ON c.id = n.categoria_id
              WHERE n.status = 'publicado'
              ORDER BY n.publicado_em DESC
              LIMIT 120
          ");
          foreach ($ps_stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
              $ps_items[] = [
                  't' => (string)$r['titulo'],
                  's' => (string)($r['subtitulo'] ?: ($r['categoria'] ?? '')),
                  'u' => BASE_URL . '/noticia.php?slug=' . urlencode((string)$r['slug']),
                  'k' => trim(($r['chapeu'] ?? '') . ' ' . ($r['categoria'] ?? '') . ' ' . ($r['subtitulo'] ?? '')),
              ];
          }
          try {
              $ps_proc = $ps_pdo->query("SELECT titulo, descricao FROM processos_seletivos ORDER BY id DESC LIMIT 30");
              foreach ($ps_proc->fetchAll(PDO::FETCH_ASSOC) as $p) {
                  $ps_items[] = [
                      't' => (string)$p['titulo'],
                      's' => 'Processo seletivo',
                      'u' => BASE_URL . '/processos-seletivos.php',
                      'k' => 'processo seletivo edital selecao ' . ($p['descricao'] ?? ''),
                  ];
              }
          } catch (Throwable $e) {}
      } catch (Throwable $e) {}
  }
  ?>
  <script type="application/json" id="ps-index-data"><?= json_encode($ps_items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  <script src="<?= BASE_URL ?>/assets/js/portal.js?v=<?= $js_version ?>"></script>
  <script>
  (function () {
    'use strict';
    var doc = document, body = doc.body;
    var modal = doc.getElementById('portal-search-modal');
    var input = doc.getElementById('portal-search-input');
    var list  = doc.getElementById('portal-search-list');
    var qGroup = doc.getElementById('ps-group-results');
    var qList  = doc.getElementById('ps-results-list');
    var emptyEl = doc.getElementById('ps-empty');
    var idxData = [];
    try { idxData = JSON.parse((doc.getElementById('ps-index-data') || {}).textContent || '[]'); } catch (e) {}
    if (!modal || !input || !list) return;

    var prevFocus = null, activeIdx = -1;
    function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    function visibleOpts() {
      return Array.prototype.filter.call(list.querySelectorAll('.portal-search__opt'), function (el) {
        var grp = el.closest('.portal-search__group');
        return !el.hidden && (!grp || !grp.hidden);
      });
    }
    function setActive(idx) {
      var opts = visibleOpts();
      opts.forEach(function (o) { o.classList.remove('is-active'); o.setAttribute('aria-selected', 'false'); });
      if (!opts.length) { activeIdx = -1; input.setAttribute('aria-activedescendant', ''); return; }
      activeIdx = ((idx % opts.length) + opts.length) % opts.length;
      var cur = opts[activeIdx];
      cur.classList.add('is-active');
      cur.setAttribute('aria-selected', 'true');
      input.setAttribute('aria-activedescendant', cur.id || '');
      cur.scrollIntoView({ block: 'nearest' });
    }
    function filter() {
      var raw = input.value.trim();
      var words = norm(raw).split(/\s+/).filter(Boolean);
      if (qList) qList.innerHTML = '';
      if (qGroup) qGroup.hidden = true;
      if (raw && words.length && qGroup && qList) {
        var matches = idxData.filter(function (item) {
          var hay = norm(item.t + ' ' + item.s + ' ' + item.k);
          return words.every(function (w) { return hay.indexOf(w) !== -1; });
        }).slice(0, 8);
        if (matches.length) {
          matches.forEach(function (item, idx) {
            var a = doc.createElement('a');
            a.className = 'portal-search__opt';
            a.setAttribute('role', 'option');
            a.id = 'ps-res-' + idx;
            a.href = item.u;
            a.innerHTML = '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2"/></svg>';
            var lbl = doc.createElement('span');
            lbl.className = 'portal-search__label';
            var sp = doc.createElement('span');
            sp.textContent = item.t;
            lbl.appendChild(sp);
            if (item.s) {
              var sm = doc.createElement('small');
              sm.textContent = item.s;
              lbl.appendChild(sm);
            }
            a.appendChild(lbl);
            var kbd = doc.createElement('kbd');
            kbd.className = 'portal-search__enter';
            kbd.textContent = '↵';
            a.appendChild(kbd);
            qList.appendChild(a);
          });
          qGroup.hidden = false;
        }
      }
      var anyGroupVisible = qGroup && !qGroup.hidden;
      list.querySelectorAll('[data-ps-group]').forEach(function (grp) {
        var any = false;
        grp.querySelectorAll('.portal-search__opt').forEach(function (opt) {
          var hay = norm(opt.getAttribute('data-ps-text'));
          var match = words.every(function (w) { return hay.indexOf(w) !== -1; });
          opt.hidden = !match;
          if (match) any = true;
        });
        grp.hidden = !any;
        if (any) anyGroupVisible = true;
      });
      if (emptyEl) {
        emptyEl.hidden = !raw || anyGroupVisible;
        if (!emptyEl.hidden) {
          emptyEl.querySelectorAll('[data-ps-term]').forEach(function (el) { el.textContent = raw; });
        }
      }
      setActive(0);
    }
    function open() {
      prevFocus = doc.activeElement;
      modal.hidden = false;
      body.style.overflow = 'hidden';
      input.value = '';
      filter();
      input.focus();
    }
    function close() {
      if (modal.hidden) return;
      modal.hidden = true;
      body.style.overflow = '';
      if (prevFocus && prevFocus.focus) prevFocus.focus();
    }

    doc.addEventListener('click', function (e) {
      if (e.target.closest('[data-portal-search-open]')) { e.preventDefault(); open(); return; }
      if (e.target.closest('[data-portal-search-close]') || e.target === modal) { close(); }
    });
    modal.addEventListener('mousedown', function (e) {
      if (e.target !== input && !e.target.closest('a')) e.preventDefault();
    });
    list.addEventListener('mouseover', function (e) {
      var opt = e.target.closest('.portal-search__opt');
      if (!opt) return;
      var idx = visibleOpts().indexOf(opt);
      if (idx !== -1) setActive(idx);
    });
    input.addEventListener('input', filter);
    input.addEventListener('keydown', function (e) {
      if (e.isComposing || e.keyCode === 229) return;
      if (e.key === 'ArrowDown' || (e.key === 'Tab' && !e.shiftKey)) { e.preventDefault(); setActive(activeIdx + 1); }
      else if (e.key === 'ArrowUp' || (e.key === 'Tab' && e.shiftKey)) { e.preventDefault(); setActive(activeIdx - 1); }
      else if (e.key === 'Enter') {
        var opts = visibleOpts();
        if (opts[activeIdx]) { e.preventDefault(); opts[activeIdx].click(); }
      }
    });
    doc.addEventListener('keydown', function (e) {
      var tag = (e.target.tagName || '').toLowerCase();
      var typing = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable;
      if (e.key === '/' && !typing) { e.preventDefault(); open(); return; }
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        if (modal.hidden) open(); else close();
        return;
      }
      if (e.key === 'Escape' && !modal.hidden) { close(); }
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) close(); });
  })();
  </script>

</body>
</html>
