<?php
/**
 * O FAROL - Motor de CRUD para telas simples do painel (jogos, clube do livro, flagrantes, fontes…).
 * Cada tela descreve a tabela, os campos e as colunas; o motor cuida de permissões, CSRF, validação,
 * upload de imagem, auditoria, busca, ativar/desativar e do formulário em modal.
 *
 * Deve ser chamado depois de admin/header.php e antes de admin/footer.php.
 */
declare(strict_types=1);

/**
 * @param array{
 *   tabela:string, arquivo:string, titulo:string, subtitulo:string, singular:string, modulo:string, icone:string,
 *   campos:array<int,array<string,mixed>>, colunas:array<int,array<string,mixed>>,
 *   titulo_registro:callable, ordem_sql?:string, busca?:array<int,string>, ativo_col?:?string,
 *   perm_editar?:?string, perm_excluir?:?string, select_extra?:string, criado_por_col?:?string,
 *   antes_salvar?:callable, ajuda_topo?:string, pode_editar_linha?:callable
 * } $cfg
 */
function farol_crud(array $cfg): void
{
    $pdo = getDBConnection();
    $tabela = $cfg['tabela'];
    $arquivo = $cfg['arquivo'];
    $campos = $cfg['campos'];
    $ativo_col = $cfg['ativo_col'] ?? null;
    $perm_editar = $cfg['perm_editar'] ?? null;
    $perm_excluir = array_key_exists('perm_excluir', $cfg) ? $cfg['perm_excluir'] : $perm_editar;
    $pode_editar = $perm_editar === null || can($perm_editar);
    $pode_excluir = $perm_excluir === null || can($perm_excluir);
    $titulo_reg = $cfg['titulo_registro'];
    $mensagem = (string)($_GET['msg'] ?? '');
    $erro = '';
    $tem_imagem = (bool)array_filter($campos, static fn($c) => ($c['tipo'] ?? '') === 'image');

    // ---------- Ações (POST) ----------
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
        $acao = (string)($_POST['acao'] ?? '');
        if (!verify_csrf($_POST['csrf_token'] ?? '')) {
            $erro = 'Sessão inválida ou expirada. Tente novamente.';
        } elseif (!$pode_editar) {
            negar_acesso();
        } else {
            try {
                if ($acao === 'salvar') {
                    $id = (int)($_POST['id'] ?? 0);
                    if ($id > 0 && isset($cfg['pode_editar_linha'])) {
                        $stL = $pdo->prepare("SELECT * FROM `{$tabela}` WHERE id = ?");
                        $stL->execute([$id]);
                        $linhaAtual = $stL->fetch();
                        if (!$linhaAtual || !$cfg['pode_editar_linha']($linhaAtual)) {
                            negar_acesso(false, 'Você não pode alterar este registro.');
                        }
                    }
                    $valores = [];
                    $erros = [];
                    foreach ($campos as $c) {
                        $n = $c['nome'];
                        $t = $c['tipo'] ?? 'text';
                        $bruto = $_POST[$n] ?? '';
                        $v = null;
                        switch ($t) {
                            case 'checkbox':
                                $v = isset($_POST[$n]) ? 1 : 0;
                                break;
                            case 'number':
                                $v = $bruto === '' ? (int)($c['padrao'] ?? 0) : (int)$bruto;
                                if (isset($c['min'])) { $v = max((int)$c['min'], $v); }
                                if (isset($c['maxval'])) { $v = min((int)$c['maxval'], $v); }
                                break;
                            case 'date':
                                $v = (is_string($bruto) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $bruto) && strtotime($bruto) !== false) ? $bruto : null;
                                break;
                            case 'select':
                                $v = array_key_exists((string)$bruto, $c['opcoes']) ? (string)$bruto : ($c['padrao'] ?? (string)array_key_first($c['opcoes']));
                                break;
                            case 'url':
                                $v = mb_substr(trim((string)$bruto), 0, (int)($c['max'] ?? 255));
                                if ($v !== '' && !preg_match('#^https?://#i', $v)) {
                                    $erros[] = "{$c['rotulo']} precisa começar com http:// ou https://.";
                                }
                                break;
                            case 'email':
                                $v = mb_strtolower(mb_substr(trim((string)$bruto), 0, 150));
                                if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                                    $erros[] = "{$c['rotulo']} não parece um e-mail válido.";
                                }
                                break;
                            case 'image':
                                $atual = farol_midia_norm((string)($_POST[$n] ?? ''));
                                $lib = farol_midia_norm((string)($_POST[$n . '_lib'] ?? ''));
                                if (!empty($_POST[$n . '_remover'])) {
                                    $v = null;
                                } elseif (!empty($_FILES[$n . '_file']['name'])) {
                                    $up = farol_upload_imagem($_FILES[$n . '_file'], $pdo, (string)($c['alt_padrao'] ?? ''), (string)($c['credito_padrao'] ?? ''));
                                    if ($up['ok']) {
                                        $v = $up['caminho'];
                                    } else {
                                        $erros[] = "{$c['rotulo']}: " . ($up['erro'] ?? 'falha no envio.');
                                    }
                                } elseif ($lib !== '') {
                                    $chk = $pdo->prepare("SELECT caminho FROM media_library WHERE caminho = ? LIMIT 1");
                                    $chk->execute([$lib]);
                                    $v = $chk->fetchColumn() ?: null;
                                } else {
                                    $v = ($atual !== '' && str_starts_with($atual, 'uploads/')) ? $atual : null;
                                }
                                break;
                            case 'textarea':
                                $v = mb_substr(trim((string)$bruto), 0, (int)($c['max'] ?? 5000));
                                break;
                            default:
                                $v = mb_substr(trim((string)$bruto), 0, (int)($c['max'] ?? 255));
                        }
                        if (!empty($c['obrigatorio']) && ($v === '' || $v === null)) {
                            $erros[] = "{$c['rotulo']} é obrigatório.";
                        }
                        // Campos opcionais vazios viram NULL (texto) para manter o banco limpo
                        if (in_array($t, ['text', 'textarea', 'url', 'email'], true) && $v === '' && empty($c['obrigatorio'])) {
                            $v = null;
                        }
                        $valores[$n] = $v;
                    }
                    if (!$erros && isset($cfg['antes_salvar'])) {
                        $msg = $cfg['antes_salvar']($valores, $id);
                        if ($msg) {
                            $erros[] = $msg;
                        }
                    }
                    if ($erros) {
                        $erro = implode(' ', $erros);
                    } else {
                        if ($id > 0) {
                            $sets = implode(', ', array_map(static fn($k) => "`{$k}` = ?", array_keys($valores)));
                            $pdo->prepare("UPDATE `{$tabela}` SET {$sets} WHERE id = ?")->execute([...array_values($valores), $id]);
                        } else {
                            $cols = array_keys($valores);
                            $vals = array_values($valores);
                            if (!empty($cfg['criado_por_col'])) {
                                $cols[] = $cfg['criado_por_col'];
                                $vals[] = user_id() ?: null;
                            }
                            $lista = implode(', ', array_map(static fn($k) => "`{$k}`", $cols));
                            $marcas = implode(', ', array_fill(0, count($cols), '?'));
                            $pdo->prepare("INSERT INTO `{$tabela}` ({$lista}) VALUES ({$marcas})")->execute($vals);
                            $id = (int)$pdo->lastInsertId();
                        }
                        log_audit('conteudo_salvar', $tabela, $id, $cfg['modulo'] . ': ' . mb_substr((string)$titulo_reg($valores), 0, 120));
                        header('Location: ' . BASE_URL . '/admin/' . $arquivo . '?msg=' . urlencode(ucfirst($cfg['singular']) . ' salvo com sucesso.'));
                        exit;
                    }
                } elseif ($acao === 'excluir') {
                    if (!$pode_excluir) {
                        negar_acesso();
                    }
                    $id = (int)($_POST['id'] ?? 0);
                    $st = $pdo->prepare("SELECT * FROM `{$tabela}` WHERE id = ?");
                    $st->execute([$id]);
                    $linha = $st->fetch();
                    if ($linha) {
                        $pdo->prepare("DELETE FROM `{$tabela}` WHERE id = ?")->execute([$id]);
                        log_audit('conteudo_excluir', $tabela, $id, $cfg['modulo'] . ': ' . mb_substr((string)$titulo_reg($linha), 0, 120));
                        header('Location: ' . BASE_URL . '/admin/' . $arquivo . '?msg=' . urlencode(ucfirst($cfg['singular']) . ' excluído.'));
                        exit;
                    }
                    $erro = 'Registro não encontrado.';
                } elseif ($acao === 'toggle' && $ativo_col) {
                    $id = (int)($_POST['id'] ?? 0);
                    if (isset($cfg['pode_editar_linha'])) {
                        $stL = $pdo->prepare("SELECT * FROM `{$tabela}` WHERE id = ?");
                        $stL->execute([$id]);
                        $linhaAtual = $stL->fetch();
                        if (!$linhaAtual || !$cfg['pode_editar_linha']($linhaAtual)) {
                            negar_acesso(false, 'Você não pode alterar este registro.');
                        }
                    }
                    $pdo->prepare("UPDATE `{$tabela}` SET `{$ativo_col}` = NOT `{$ativo_col}` WHERE id = ?")->execute([$id]);
                    log_audit('conteudo_salvar', $tabela, $id, $cfg['modulo'] . ': visibilidade alterada (#' . $id . ')');
                    header('Location: ' . BASE_URL . '/admin/' . $arquivo . '?msg=' . urlencode('Visibilidade atualizada.'));
                    exit;
                }
            } catch (Throwable $e) {
                $erro = farol_erro_seguro($e, 'Não foi possível concluir a operação. O registro pode estar em uso em outra parte do sistema.');
            }
        }
    }

    // ---------- Listagem ----------
    $q = trim((string)($_GET['q'] ?? ''));
    $linhas = [];
    $erro_carga = '';
    $biblioteca = [];
    if ($pdo) {
        try {
            $where = '1=1';
            $params = [];
            if ($q !== '' && !empty($cfg['busca'])) {
                $like = [];
                foreach ($cfg['busca'] as $col) {
                    $like[] = "t.`{$col}` LIKE ?";
                    $params[] = '%' . $q . '%';
                }
                $where .= ' AND (' . implode(' OR ', $like) . ')';
            }
            $ordem = $cfg['ordem_sql'] ?? 't.id DESC';
            $st = $pdo->prepare("SELECT t.*" . ($cfg['select_extra'] ?? '') . " FROM `{$tabela}` t WHERE {$where} ORDER BY {$ordem} LIMIT 300");
            $st->execute($params);
            $linhas = $st->fetchAll();
            if ($tem_imagem) {
                $biblioteca = $pdo->query("SELECT caminho, nome_arquivo, alt_text FROM media_library WHERE tipo_mime LIKE 'image/%' ORDER BY id DESC LIMIT 300")->fetchAll();
            }
        } catch (Throwable $e) {
            $erro_carga = farol_erro_seguro($e, 'Falha ao consultar o banco de dados.');
        }
    }

    // ---------- Página ----------
    $acoes_topo = $pode_editar
        ? '<button type="button" class="btn btn--primary" data-crud-novo>' . ui_icon('plus') . ' Novo ' . e($cfg['singular']) . '</button>'
        : '';
    echo ui_page_header($cfg['titulo'], $cfg['subtitulo'], $acoes_topo);
    echo ui_alerts($mensagem, $erro);
    if ($erro_carga !== '') {
        echo ui_load_error($erro_carga);
    }
    if (!empty($cfg['ajuda_topo'])) {
        echo '<div class="alert alert--info" style="margin-bottom:16px"><div class="alert__text">' . $cfg['ajuda_topo'] . '</div></div>';
    }
    if (!empty($cfg['busca'])) {
        echo '<form method="GET" class="row" style="gap:8px;margin-bottom:16px"><input type="search" name="q" value="' . e($q) . '" class="input" style="max-width:320px" placeholder="Buscar…" aria-label="Buscar">'
            . '<button class="btn" type="submit">' . ui_icon('search', 'ic--sm') . ' Buscar</button>'
            . ($q !== '' ? '<a class="btn btn--ghost" href="' . e(BASE_URL . '/admin/' . $arquivo) . '">Limpar</a>' : '') . '</form>';
    }

    echo '<div class="card card--flush">';
    if (!$linhas) {
        echo ui_empty($cfg['icone'], $q !== '' ? 'Nada encontrado' : 'Nada cadastrado ainda', $q !== '' ? 'Tente outro termo de busca.' : 'Use o botão acima para cadastrar o primeiro registro.');
    } else {
        echo '<div class="tbl-wrap"><table class="tbl" style="min-width:640px"><thead><tr>';
        foreach ($cfg['colunas'] as $col) {
            echo '<th>' . e($col['rotulo']) . '</th>';
        }
        if ($ativo_col) {
            echo '<th>Situação</th>';
        }
        echo '<th class="t-right">Ações</th></tr></thead><tbody>';
        foreach ($linhas as $linha) {
            $dados = [];
            foreach ($campos as $c) {
                $dados[$c['nome']] = $linha[$c['nome']] ?? null;
            }
            $dados['id'] = (int)$linha['id'];
            echo '<tr>';
            foreach ($cfg['colunas'] as $col) {
                echo '<td' . (!empty($col['classe']) ? ' class="' . e($col['classe']) . '"' : '') . '>' . $col['render']($linha) . '</td>';
            }
            if ($ativo_col) {
                $on = !empty($linha[$ativo_col]);
                echo '<td>' . ui_badge($on ? 'Visível' : 'Oculto', $on ? 'ok' : 'neutral') . '</td>';
            }
            echo '<td class="t-right t-nowrap">';
            $pode_linha = $pode_editar && (!isset($cfg['pode_editar_linha']) || $cfg['pode_editar_linha']($linha));
            if ($pode_linha) {
                echo '<button type="button" class="btn btn--sm btn--ghost" data-crud-edit="' . e((string)json_encode($dados, JSON_UNESCAPED_UNICODE)) . '">' . ui_icon('pen', 'ic--sm') . ' Editar</button> ';
                if ($ativo_col) {
                    echo '<form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '"><input type="hidden" name="acao" value="toggle"><input type="hidden" name="id" value="' . (int)$linha['id'] . '">'
                        . '<button type="submit" class="btn btn--sm btn--ghost">' . (!empty($linha[$ativo_col]) ? 'Ocultar' : 'Exibir') . '</button></form> ';
                }
            }
            if ($pode_excluir && $pode_linha) {
                echo '<form method="POST" style="display:inline" onsubmit="return confirm(\'Excluir este registro definitivamente?\');"><input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '"><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="' . (int)$linha['id'] . '">'
                    . '<button type="submit" class="icon-btn icon-btn--sm icon-btn--danger" title="Excluir" aria-label="Excluir">' . ui_icon('trash') . '</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    if (!$pode_editar) {
        return;
    }

    // ---------- Modal de cadastro/edição ----------
    echo '<div id="modal-crud" class="modal" role="dialog" aria-modal="true" aria-labelledby="crud-titulo">';
    echo '<form method="POST" enctype="multipart/form-data" class="modal__panel" style="max-width:720px">';
    echo '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '"><input type="hidden" name="acao" value="salvar"><input type="hidden" name="id" id="crud-id" value="0">';
    echo '<div class="modal__head"><h3 class="modal__title" id="crud-titulo">Novo ' . e($cfg['singular']) . '</h3><button type="button" class="icon-btn icon-btn--sm" data-modal-close aria-label="Fechar">' . ui_icon('x') . '</button></div>';
    echo '<div class="modal__body">';
    $grupo_aberto = false;
    foreach ($campos as $c) {
        $n = $c['nome'];
        $t = $c['tipo'] ?? 'text';
        $cheio = ($c['largura'] ?? 'half') === 'full' || in_array($t, ['textarea', 'image'], true);
        if ($cheio && $grupo_aberto) { echo '</div>'; $grupo_aberto = false; }
        if (!$cheio && !$grupo_aberto) { echo '<div class="form-grid">'; $grupo_aberto = true; }
        $req = !empty($c['obrigatorio']) ? ' *' : '';
        $fid = 'crud-' . $n;
        echo '<div class="field">';
        if ($t === 'checkbox') {
            echo '<span class="label">' . e($c['rotulo']) . '</span><label class="check" style="min-height:40px"><input type="checkbox" name="' . e($n) . '" id="' . e($fid) . '" value="1"' . (!empty($c['padrao']) ? ' checked' : '') . '> ' . e($c['texto'] ?? 'Sim') . '</label>';
        } else {
            echo '<label class="label" for="' . e($fid) . '">' . e($c['rotulo']) . e($req) . '</label>';
            $ph = isset($c['placeholder']) ? ' placeholder="' . e($c['placeholder']) . '"' : '';
            $rq = !empty($c['obrigatorio']) ? ' required' : '';
            $ml = isset($c['max']) ? ' maxlength="' . (int)$c['max'] . '"' : '';
            if ($t === 'textarea') {
                echo '<textarea name="' . e($n) . '" id="' . e($fid) . '" rows="' . (int)($c['linhas'] ?? 3) . '" class="textarea"' . $ph . $rq . $ml . '></textarea>';
            } elseif ($t === 'select') {
                echo '<select name="' . e($n) . '" id="' . e($fid) . '" class="select">';
                foreach ($c['opcoes'] as $val => $rot) {
                    echo '<option value="' . e((string)$val) . '">' . e($rot) . '</option>';
                }
                echo '</select>';
            } elseif ($t === 'image') {
                echo '<input type="hidden" name="' . e($n) . '" id="' . e($fid) . '" value="">';
                echo '<div class="row" style="gap:12px;align-items:flex-start;flex-wrap:wrap"><img id="' . e($fid) . '-prev" alt="" style="width:96px;height:96px;object-fit:cover;border-radius:8px;border:1px solid var(--line);background:#f1f0ec;display:none">';
                echo '<div style="flex:1;min-width:220px;display:grid;gap:8px"><input type="file" name="' . e($n) . '_file" accept="image/jpeg,image/png,image/webp,image/gif" class="input">';
                echo '<select name="' . e($n) . '_lib" class="select" aria-label="Escolher da biblioteca"><option value="">…ou escolher da biblioteca de mídia</option>';
                foreach ($biblioteca as $b) {
                    echo '<option value="' . e($b['caminho']) . '">' . e(mb_substr((string)($b['alt_text'] ?: $b['nome_arquivo']), 0, 60)) . '</option>';
                }
                echo '</select><label class="check"><input type="checkbox" name="' . e($n) . '_remover" value="1"> Remover imagem atual</label></div></div>';
            } else {
                $tipo_input = ['number' => 'number', 'date' => 'date', 'email' => 'email', 'url' => 'url'][$t] ?? 'text';
                $extra = ($t === 'number' && isset($c['min']) ? ' min="' . (int)$c['min'] . '"' : '') . ($t === 'number' && isset($c['maxval']) ? ' max="' . (int)$c['maxval'] . '"' : '');
                echo '<input type="' . $tipo_input . '" name="' . e($n) . '" id="' . e($fid) . '" class="input"' . $ph . $rq . $ml . $extra . '>';
            }
            if (!empty($c['ajuda'])) {
                echo '<span class="hint">' . e($c['ajuda']) . '</span>';
            }
        }
        echo '</div>';
    }
    if ($grupo_aberto) { echo '</div>'; }
    echo '</div><div class="modal__foot"><button type="button" class="btn" data-modal-close>Cancelar</button><button type="submit" class="btn btn--primary">Salvar</button></div></form></div>';

    $defs = array_map(static fn($c) => ['n' => $c['nome'], 't' => $c['tipo'] ?? 'text', 'p' => $c['padrao'] ?? ''], $campos);
    ?>
<script>
(function () {
  var defs = <?= json_encode($defs, JSON_UNESCAPED_UNICODE) ?>;
  var base = <?= json_encode(BASE_URL . '/') ?>;
  var singular = <?= json_encode($cfg['singular']) ?>;
  var modal = document.getElementById('modal-crud');
  var form = modal.querySelector('form');
  function el(n) { return document.getElementById('crud-' + n); }
  function limpar() {
    form.reset();
    document.getElementById('crud-id').value = '0';
    document.getElementById('crud-titulo').textContent = 'Novo ' + singular;
    defs.forEach(function (d) {
      var f = el(d.n); if (!f) { return; }
      if (d.t === 'checkbox') { f.checked = !!d.p; }
      else if (d.t === 'image') { f.value = ''; var im = document.getElementById('crud-' + d.n + '-prev'); im.style.display = 'none'; im.removeAttribute('src'); }
      else if (d.p !== '' && d.p !== null) { f.value = d.p; }
    });
  }
  function preencher(r) {
    limpar();
    document.getElementById('crud-id').value = r.id;
    document.getElementById('crud-titulo').textContent = 'Editar ' + singular;
    defs.forEach(function (d) {
      var f = el(d.n); if (!f) { return; }
      var v = r[d.n];
      if (d.t === 'checkbox') { f.checked = (String(v) === '1'); }
      else if (d.t === 'image') {
        f.value = v || '';
        var im = document.getElementById('crud-' + d.n + '-prev');
        if (v) { im.src = base + v; im.style.display = 'block'; }
      } else { f.value = (v === null || v === undefined) ? '' : v; }
    });
  }
  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-crud-novo]')) { limpar(); window.farolModal.open('modal-crud'); return; }
    var b = ev.target.closest('[data-crud-edit]');
    if (b) { preencher(JSON.parse(b.getAttribute('data-crud-edit'))); window.farolModal.open('modal-crud'); }
  });
  modal.addEventListener('modal:close', limpar);
  <?php if ($erro !== '' && ($_POST['acao'] ?? '') === 'salvar'): ?>
  // Reabre o formulário com o que foi digitado quando há erro de validação
  (function () {
    var post = <?= json_encode(array_map(static fn($v) => is_array($v) ? '' : (string)$v, $_POST), JSON_UNESCAPED_UNICODE) ?>;
    var r = { id: post.id || 0 };
    defs.forEach(function (d) { r[d.n] = d.t === 'checkbox' ? (post[d.n] ? '1' : '0') : (post[d.n] !== undefined ? post[d.n] : ''); });
    if (parseInt(r.id, 10) > 0) { preencher(r); } else { limpar(); defs.forEach(function (d) { var f = el(d.n); if (f && d.t !== 'checkbox' && d.t !== 'image') { f.value = r[d.n]; } if (f && d.t === 'checkbox') { f.checked = r[d.n] === '1'; } }); }
    window.farolModal.open('modal-crud');
  })();
  <?php endif; ?>
})();
</script>
    <?php
}
