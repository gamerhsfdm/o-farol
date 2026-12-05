<?php
/**
 * O FAROL - Biblioteca de mídia: upload validado, mapa de uso, conversão para WebP e exclusão segura.
 */
declare(strict_types=1);

const FAROL_MIDIA_MAX_BYTES = 8 * 1024 * 1024;

/** Colunas que guardam o caminho de uma imagem: [tabela, coluna, rótulo, coluna de título]. */
function farol_midia_referencias(): array
{
    return [
        ['noticias', 'imagem_capa', 'Capa de matéria', 'titulo'],
        ['autores', 'foto', 'Foto de autor', 'nome'],
        ['edicoes', 'capa_url', 'Capa de edição', 'titulo'],
        ['clube_livro', 'capa_url', 'Clube do Livro', 'titulo_livro'],
        ['flagrantes_semana', 'foto_url', 'Flagrante da semana', 'titulo'],
    ];
}

/** Normaliza caminhos ("/o-farol/uploads/media/x.jpg", "uploads/media/x.jpg?v=1" → "uploads/media/x.jpg"). */
function farol_midia_norm(?string $p): string
{
    $p = trim((string)$p);
    if ($p === '') {
        return '';
    }
    $p = (string)preg_replace('/[?#].*$/', '', $p);
    $pos = strpos($p, 'uploads/');
    return $pos === false ? ltrim($p, '/') : substr($p, $pos);
}

/**
 * Quantas vezes cada imagem é usada no site.
 *
 * @return array<string,int> caminho normalizado => nº de usos
 */
function farol_midia_mapa_uso(PDO $pdo): array
{
    $mapa = [];
    $soma = static function (string $caminho) use (&$mapa): void {
        $n = farol_midia_norm($caminho);
        if ($n !== '') {
            $mapa[$n] = ($mapa[$n] ?? 0) + 1;
        }
    };
    foreach (farol_midia_referencias() as [$tabela, $coluna]) {
        try {
            foreach ($pdo->query("SELECT `{$coluna}` FROM `{$tabela}` WHERE `{$coluna}` IS NOT NULL AND `{$coluna}` <> ''")->fetchAll(PDO::FETCH_COLUMN) as $v) {
                $soma((string)$v);
            }
        } catch (Throwable $e) {
            // tabela/coluna ausente: ignora
        }
    }
    $varrer = static function (string $texto) use ($soma): void {
        if (preg_match_all('#uploads/[A-Za-z0-9_./-]+\.(?:jpe?g|png|webp|gif)#i', $texto, $m)) {
            foreach ($m[0] as $c) {
                $soma($c);
            }
        }
    };
    try {
        foreach ($pdo->query("SELECT conteudo FROM noticias")->fetchAll(PDO::FETCH_COLUMN) as $c) {
            $varrer((string)$c);
        }
        foreach ($pdo->query("SELECT valor FROM configuracoes WHERE valor LIKE '%uploads/%'")->fetchAll(PDO::FETCH_COLUMN) as $c) {
            $varrer((string)$c);
        }
    } catch (Throwable $e) {
    }
    return $mapa;
}

/**
 * Onde uma imagem é usada (para exibir na tela de detalhes).
 *
 * @return array<int, array{tipo:string,id:int,titulo:string}>
 */
function farol_midia_usos(PDO $pdo, string $caminho): array
{
    $norm = farol_midia_norm($caminho);
    $usos = [];
    foreach (farol_midia_referencias() as [$tabela, $coluna, $rotulo, $titulo]) {
        try {
            $st = $pdo->prepare("SELECT id, `{$titulo}` AS t FROM `{$tabela}` WHERE `{$coluna}` LIKE ? LIMIT 5");
            $st->execute(['%' . $norm]);
            foreach ($st->fetchAll() as $r) {
                $usos[] = ['tipo' => $rotulo, 'id' => (int)$r['id'], 'titulo' => (string)$r['t'], 'tabela' => $tabela];
            }
        } catch (Throwable $e) {
        }
    }
    try {
        $st = $pdo->prepare("SELECT id, titulo FROM noticias WHERE conteudo LIKE ? LIMIT 5");
        $st->execute(['%' . $norm . '%']);
        foreach ($st->fetchAll() as $r) {
            $usos[] = ['tipo' => 'Dentro do texto', 'id' => (int)$r['id'], 'titulo' => (string)$r['titulo'], 'tabela' => 'noticias'];
        }
    } catch (Throwable $e) {
    }
    return $usos;
}

/**
 * Valida e salva uma imagem enviada, registrando-a na biblioteca.
 *
 * @return array{ok:bool,caminho?:string,erro?:string}
 */
function farol_upload_imagem(array $file, PDO $pdo, string $alt = '', string $credito = ''): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'erro' => 'Não foi possível enviar o arquivo (código ' . (int)($file['error'] ?? -1) . '). Verifique o tamanho e tente de novo.'];
    }
    if ((int)$file['size'] > FAROL_MIDIA_MAX_BYTES) {
        return ['ok' => false, 'erro' => 'A imagem excede o limite de 8 MB.'];
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = (string)finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($exts[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'erro' => 'Formato não suportado. Envie JPG, PNG, WebP ou GIF.'];
    }
    $dir = __DIR__ . '/../uploads/media/';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $nome = 'farol_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $exts[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . $nome)) {
        return ['ok' => false, 'erro' => 'Falha ao gravar o arquivo no servidor.'];
    }
    $caminho = 'uploads/media/' . $nome;
    $original = mb_substr((string)($file['name'] ?? $nome), 0, 200);
    try {
        $st = $pdo->prepare("INSERT INTO media_library (nome_arquivo, caminho, tipo_mime, tamanho_bytes, alt_text, credito, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $st->execute([$original, $caminho, $mime, (int)$file['size'], $alt !== '' ? mb_substr($alt, 0, 255) : pathinfo($original, PATHINFO_FILENAME), $credito !== '' ? mb_substr($credito, 0, 150) : null, user_id() ?: null]);
        log_audit('upload_media', 'media_library', (int)$pdo->lastInsertId(), "Arquivo '{$original}' enviado");
    } catch (Throwable $e) {
        error_log('[O Farol] Falha ao registrar mídia: ' . $e->getMessage());
    }
    return ['ok' => true, 'caminho' => $caminho];
}

/** Atualiza referências de um caminho antigo para o novo em todo o site. */
function farol_midia_trocar_referencias(PDO $pdo, string $antigo, string $novo): void
{
    foreach (array_merge(farol_midia_referencias(), [['noticia_versoes', 'imagem_capa', '', '']]) as [$tabela, $coluna]) {
        try {
            $pdo->prepare("UPDATE `{$tabela}` SET `{$coluna}` = REPLACE(`{$coluna}`, ?, ?) WHERE `{$coluna}` LIKE ?")->execute([$antigo, $novo, '%' . $antigo . '%']);
        } catch (Throwable $e) {
        }
    }
    foreach ([['noticias', 'conteudo'], ['noticia_versoes', 'conteudo'], ['configuracoes', 'valor']] as [$tabela, $coluna]) {
        try {
            $pdo->prepare("UPDATE `{$tabela}` SET `{$coluna}` = REPLACE(`{$coluna}`, ?, ?) WHERE `{$coluna}` LIKE ?")->execute([$antigo, $novo, '%' . $antigo . '%']);
        } catch (Throwable $e) {
        }
    }
}

function farol_midia_pode_webp(): bool
{
    return function_exists('imagewebp') && function_exists('imagecreatefromjpeg') && function_exists('imagecreatefrompng');
}

/**
 * Converte uma imagem JPG/PNG da biblioteca para WebP (máx. 1920 px de largura), atualiza todas as
 * referências e remove o arquivo antigo. Só mantém a conversão se o arquivo ficar menor.
 *
 * @return array{ok:bool,erro?:string,antes?:int,depois?:int,caminho?:string}
 */
function farol_midia_converter_webp(PDO $pdo, int $id): array
{
    if (!farol_midia_pode_webp()) {
        return ['ok' => false, 'erro' => 'A extensão GD do PHP não tem suporte a WebP neste servidor.'];
    }
    $st = $pdo->prepare("SELECT * FROM media_library WHERE id = ?");
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m) {
        return ['ok' => false, 'erro' => 'Imagem não encontrada.'];
    }
    if (!in_array($m['tipo_mime'], ['image/jpeg', 'image/png'], true)) {
        return ['ok' => false, 'erro' => 'Somente JPG e PNG podem ser convertidos.'];
    }
    $antigoRel = (string)$m['caminho'];
    $antigoAbs = __DIR__ . '/../' . $antigoRel;
    if (!is_file($antigoAbs)) {
        return ['ok' => false, 'erro' => 'O arquivo físico não foi encontrado.'];
    }
    $img = $m['tipo_mime'] === 'image/png' ? @imagecreatefrompng($antigoAbs) : @imagecreatefromjpeg($antigoAbs);
    if (!$img) {
        return ['ok' => false, 'erro' => 'Não foi possível ler a imagem.'];
    }
    if ($m['tipo_mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($antigoAbs);
        $rot = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
        if ($rot !== 0 && function_exists('imagerotate')) {
            $r = imagerotate($img, $rot, 0);
            if ($r) {
                $img = $r;
            }
        }
    }
    if (function_exists('imagepalettetotruecolor')) {
        imagepalettetotruecolor($img);
    }
    imagealphablending($img, true);
    imagesavealpha($img, true);
    if (imagesx($img) > 1920) {
        $esc = imagescale($img, 1920);
        if ($esc) {
            $img = $esc;
            imagealphablending($img, true);
            imagesavealpha($img, true);
        }
    }
    $base = preg_replace('/\.[A-Za-z0-9]+$/', '', $antigoRel);
    $novoRel = $base . '.webp';
    if (is_file(__DIR__ . '/../' . $novoRel)) {
        $novoRel = $base . '_' . bin2hex(random_bytes(2)) . '.webp';
    }
    $novoAbs = __DIR__ . '/../' . $novoRel;
    $ok = @imagewebp($img, $novoAbs, 82);
    if (!$ok || !is_file($novoAbs)) {
        return ['ok' => false, 'erro' => 'Falha ao gerar o arquivo WebP.'];
    }
    $antes = (int)filesize($antigoAbs);
    $depois = (int)filesize($novoAbs);
    if ($depois >= $antes) {
        @unlink($novoAbs);
        return ['ok' => false, 'erro' => 'A versão WebP não ficou menor; a imagem original foi mantida.', 'antes' => $antes, 'depois' => $depois];
    }
    try {
        $pdo->beginTransaction();
        farol_midia_trocar_referencias($pdo, $antigoRel, $novoRel);
        $nomeNovo = preg_replace('/\.[A-Za-z0-9]+$/', '', (string)$m['nome_arquivo']) . '.webp';
        $pdo->prepare("UPDATE media_library SET caminho = ?, nome_arquivo = ?, tipo_mime = 'image/webp', tamanho_bytes = ? WHERE id = ?")->execute([$novoRel, $nomeNovo, $depois, $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        @unlink($novoAbs);
        return ['ok' => false, 'erro' => farol_erro_seguro($e, 'Não foi possível atualizar as referências da imagem.')];
    }
    @unlink($antigoAbs);
    farol_midia_thumb_limpar($antigoRel);
    log_audit('media_otimizada', 'media_library', $id, "Imagem #{$id} convertida para WebP (" . round($antes / 1024) . ' KB → ' . round($depois / 1024) . ' KB)');
    return ['ok' => true, 'antes' => $antes, 'depois' => $depois, 'caminho' => $novoRel];
}

/** Exclui uma imagem da biblioteca (arquivo + registro). Recusa se ainda estiver em uso, salvo $forcar. */
function farol_midia_excluir(PDO $pdo, int $id, bool $forcar = false): array
{
    $st = $pdo->prepare("SELECT * FROM media_library WHERE id = ?");
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m) {
        return ['ok' => false, 'erro' => 'Imagem não encontrada.'];
    }
    if (!$forcar) {
        $mapa = farol_midia_mapa_uso($pdo);
        if (($mapa[farol_midia_norm((string)$m['caminho'])] ?? 0) > 0) {
            return ['ok' => false, 'erro' => 'Esta imagem ainda está em uso no site.'];
        }
    }
    $pdo->prepare("DELETE FROM media_library WHERE id = ?")->execute([$id]);
    $abs = __DIR__ . '/../' . $m['caminho'];
    if (is_file($abs) && str_starts_with(farol_midia_norm((string)$m['caminho']), 'uploads/')) {
        @unlink($abs);
    }
    farol_midia_thumb_limpar((string)$m['caminho']);
    log_audit('media_excluida', 'media_library', $id, "Imagem '{$m['nome_arquivo']}' excluída da biblioteca");
    return ['ok' => true];
}

/** Pasta (fora da área pública) onde ficam as miniaturas geradas para a biblioteca. */
function farol_midia_thumb_dir(): string
{
    return __DIR__ . '/../storage/thumbs/';
}

/** Caminho absoluto da miniatura de uma imagem (ela pode ainda não existir). */
function farol_midia_thumb_abs(string $caminho, int $largura = 480): string
{
    return farol_midia_thumb_dir() . sha1(farol_midia_norm($caminho)) . '-' . $largura . '.jpg';
}

/**
 * Gera (e reaproveita) a miniatura em JPEG de uma imagem da biblioteca. Imagens de vários MB
 * não precisam ser baixadas inteiras só para aparecer num quadradinho da grade.
 *
 * @return string|null caminho absoluto da miniatura, ou null se não foi possível gerar
 */
function farol_midia_thumb(string $caminho, int $largura = 480): ?string
{
    $largura = max(120, min(1200, $largura));
    $origem = __DIR__ . '/../' . farol_midia_norm($caminho);
    if (!str_starts_with(farol_midia_norm($caminho), 'uploads/') || !is_file($origem)) {
        return null;
    }
    $destino = farol_midia_thumb_abs($caminho, $largura);
    if (is_file($destino) && filemtime($destino) >= filemtime($origem)) {
        return $destino;
    }
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        return null;
    }
    $info = @getimagesize($origem);
    if (!$info) {
        return null;
    }
    [$w, $h, $tipo] = $info;
    $criar = [
        IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng',
        IMAGETYPE_GIF => 'imagecreatefromgif', IMAGETYPE_WEBP => 'imagecreatefromwebp',
    ][$tipo] ?? null;
    if ($criar === null || !function_exists($criar) || $w < 1 || $h < 1) {
        return null;
    }
    // A decodificação ocupa ~4 bytes por pixel: sobe o limite quando preciso e desiste se não couber.
    $precisa = (int)($w * $h * 5) + 32 * 1024 * 1024;
    $limite = ini_get('memory_limit');
    $limiteBytes = $limite === '-1' ? PHP_INT_MAX : (int)$limite * (stripos((string)$limite, 'g') !== false ? 1073741824 : (stripos((string)$limite, 'k') !== false ? 1024 : 1048576));
    if ($limiteBytes < $precisa) {
        @ini_set('memory_limit', (string)(int)ceil($precisa / 1048576) . 'M');
        $limite2 = ini_get('memory_limit');
        if ($limite2 !== '-1' && (int)$limite2 * 1048576 < $precisa) {
            return null;
        }
    }
    $img = @$criar($origem);
    if (!$img) {
        return null;
    }
    if ($tipo === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($origem);
        $rot = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
        if ($rot !== 0 && function_exists('imagerotate') && ($r = imagerotate($img, $rot, 0))) {
            $img = $r;
        }
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $nw = min($largura, $w);
    $nh = max(1, (int)round($h * ($nw / $w)));
    $thumb = imagecreatetruecolor($nw, $nh);
    imagefill($thumb, 0, 0, imagecolorallocate($thumb, 255, 255, 255));
    imagecopyresampled($thumb, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($img);
    if (!is_dir(farol_midia_thumb_dir())) {
        @mkdir(farol_midia_thumb_dir(), 0755, true);
    }
    $ok = @imagejpeg($thumb, $destino, 78);
    imagedestroy($thumb);
    return $ok && is_file($destino) ? $destino : null;
}

/** Apaga as miniaturas de uma imagem (ao excluir ou trocar o arquivo). */
function farol_midia_thumb_limpar(string $caminho): void
{
    foreach (glob(farol_midia_thumb_dir() . sha1(farol_midia_norm($caminho)) . '-*.jpg') ?: [] as $t) {
        @unlink($t);
    }
}
