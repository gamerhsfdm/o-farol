<?php
/**
 * O FAROL - Funções Utilitárias, Sessão e Segurança
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $farol_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $farol_https,
    ]);
    session_start();
}

require_once __DIR__ . '/../config/database.php';

/**
 * Sanitiza saída para evitar XSS
 */
function e(?string $string): string {
    return htmlspecialchars((string)$string, ENT_QUOTES, 'UTF-8');
}

/**
 * URL pública de uma mídia guardada no banco (caminho relativo como "uploads/media/x.jpg",
 * caminho absoluto ou URL completa). Nunca retorna caminho vazio.
 */
function media_url(?string $caminho): string {
    $caminho = trim((string)$caminho);
    if ($caminho === '') {
        return '';
    }
    if (preg_match('#^(https?:)?//#i', $caminho) || str_starts_with($caminho, 'data:')) {
        return $caminho;
    }
    return BASE_URL . '/' . ltrim($caminho, '/');
}

/**
 * Atributo style com o ponto focal da capa (ex.: "50% 20%"), já escapado.
 * Retorna '' quando o valor é vazio, padrão ou inválido.
 */
function capa_foco_style(?string $foco): string {
    $foco = trim((string)$foco);
    if ($foco === '' || $foco === '50% 50%' || !preg_match('/^\d{1,3}%\s+\d{1,3}%$/', $foco)) {
        return '';
    }
    return ' style="object-position: ' . e($foco) . '"';
}

/**
 * Gera ou recupera token CSRF para formulários
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Valida o token CSRF enviado
 */
function verify_csrf(?string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Formata data em português, sem depender de locale/intl do servidor.
 * Aceita os tokens de date(); "F" vira o mês por extenso e "M" a abreviação (jan, fev...).
 * Use "\\" para escapar caracteres literais, como em date().
 */
function format_date_ptbr(?string $date, string $format = 'd/m/Y'): ?string {
    if (empty($date)) return null;
    $ts = strtotime($date);
    if ($ts === false) return null;

    $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $abrev = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    $n = (int)date('n', $ts) - 1;

    $out = '';
    $len = strlen($format);
    for ($i = 0; $i < $len; $i++) {
        $ch = $format[$i];
        if ($ch === '\\' && $i + 1 < $len) { $out .= $format[++$i]; continue; }
        if ($ch === 'F') { $out .= $meses[$n]; continue; }
        if ($ch === 'M') { $out .= $abrev[$n]; continue; }
        $out .= date($ch, $ts);
    }
    return $out;
}

/**
 * Gera slug limpo para URLs amigáveis
 */
function slugify(string $text): string {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return empty($text) ? 'n-a-' . time() : $text;
}

/**
 * Obtém todas as configurações institucionais
 */
function get_site_settings(): array {
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }

    $pdo = getDBConnection();
    $settings = [];

    if ($pdo) {
        try {
            $stmt = $pdo->query("SELECT chave, valor FROM configuracoes");
            while ($row = $stmt->fetch()) {
                $settings[$row['chave']] = $row['valor'];
            }
        } catch (Exception $e) {
            // Em caso de tabela ainda não importada
        }
    }

    // Valores padrão caso o banco ainda esteja sendo importado
    $defaults = [
        'site_nome' => 'O FAROL',
        'site_subtitulo' => 'Jornal Escolar Sesc-Senac',
        'edicao_atual_numero' => '18',
        'edicao_atual_data' => 'Junho de 2026',
        'site_descricao' => 'Órgão informativo laboratorial do Centro Integrado de Ensino Médio e Técnico.',
        'banner_chamada_titulo' => 'Tem uma história, projeto científico ou evento na sua turma?',
        'banner_chamada_texto' => 'A redação de "O Farol" é feita por e para os estudantes. Envie sua sugestão de pauta, resenha de livro ou resultado esportivo para os nossos repórteres.',
        'banner_chamada_botao' => 'ENVIE SUA PAUTA / SUGESTÃO',
        'modulo_cabecalho' => '1',
        'modulo_manchete' => '1',
        'modulo_destaques' => '1',
        'modulo_ciencia' => '1',
        'modulo_jogos' => '1',
        'modulo_cultura' => '1',
        'modulo_opiniao' => '1',
        'modulo_flagrantes' => '1',
        'modulo_clube_livro' => '1',
        'modulo_processos' => '0',
        'modulo_enquete' => '1',
        'modulo_banner_pauta' => '1'
    ];

    $settings = array_merge($defaults, $settings);
    return $settings;
}

/**
 * Obtém categorias ativas para o menu
 */
function get_active_categories(): array {
    $pdo = getDBConnection();
    if (!$pdo) return [];

    try {
        $stmt = $pdo->query("SELECT * FROM categorias WHERE ativo = 1 AND no_menu = 1 ORDER BY ordem ASC");
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Nome de editoria para exibição.
 * Nomes gravados todo em maiúsculas (ex.: "CLUBE DO LIVRO") viram "Clube do Livro";
 * siglas de uma palavra curta (FECCI, SBPC) e nomes já digitados com minúsculas ficam como estão.
 */
function category_label(?string $name): string {
    $name = trim((string)$name);
    if ($name === '' || mb_strtoupper($name, 'UTF-8') !== $name) {
        return $name;
    }
    if (!str_contains($name, ' ') && mb_strlen($name, 'UTF-8') <= 5) {
        return $name;
    }
    $minor = ['de', 'da', 'do', 'das', 'dos', 'e', 'em', 'a', 'o'];
    $words = explode(' ', mb_strtolower($name, 'UTF-8'));
    foreach ($words as $i => $word) {
        if ($i > 0 && in_array($word, $minor, true)) {
            continue;
        }
        $words[$i] = mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($word, 1, null, 'UTF-8');
    }
    return implode(' ', $words);
}

/**
 * Autenticação e Verificação de Usuário
 */
function is_logged_in(): bool {
    return !empty($_SESSION['usuario_id']);
}

function get_logged_user(): ?array {
    if (!is_logged_in()) return null;
    return [
        'id' => $_SESSION['usuario_id'],
        'nome' => $_SESSION['usuario_nome'] ?? 'Usuário',
        'email' => $_SESSION['usuario_email'] ?? '',
        'papel' => $_SESSION['usuario_papel'] ?? 'colaborador'
    ];
}

function require_login(array $allowed_roles = []): void {
    if (!is_logged_in()) {
        header("Location: " . BASE_URL . "/admin/index.php");
        exit;
    }

    // Expira por inatividade e confere no banco se a conta segue ativa (e com o mesmo papel)
    farol_revalidar_sessao();

    if (!empty($allowed_roles)) {
        $role = user_role();
        if (!in_array($role, $allowed_roles, true) && $role !== 'admin') {
            negar_acesso();
        }
    }
}

/**
 * Registra ação no log de auditoria
 */
function log_audit(string $acao, ?string $tabela = null, ?int $registro_id = null, ?string $detalhes = null): void {
    $pdo = getDBConnection();
    if (!$pdo) return;

    try {
        $usuario_id = $_SESSION['usuario_id'] ?? null;
        $ip = client_ip();
        $stmt = $pdo->prepare("INSERT INTO logs_auditoria (usuario_id, acao, tabela_afetada, registro_id, detalhes, ip) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$usuario_id, $acao, $tabela, $registro_id, $detalhes !== null ? mb_substr($detalhes, 0, 1000) : null, $ip]);
    } catch (Exception $e) {
        // Silencioso
    }
}

/**
 * Sanitizador de HTML por allowlist estrita para o corpo das matérias.
 * Permite apenas tags e atributos editoriais seguros:
 * p, h2, h3, strong, em, a (href http/https/mailto, rel, target), ul, ol, li,
 * blockquote, img, video/source da biblioteca, figure, figcaption, br.
 * Remove scripts, styles, iframes, atributos on*, javascript:, etc.
 */
function sanitize_html_content(?string $html): string {
    if (empty($html)) {
        return '';
    }

    $trimmed = trim($html);
    if ($trimmed === '') {
        return '';
    }

    $dom = new DOMDocument();
    // Suprime warnings de parsing de trechos HTML incompletos
    $prev_err = libxml_use_internal_errors(true);
    // Adiciona meta para UTF-8 correto
    $dom->loadHTML('<?xml encoding="utf-8" ?><div>' . $trimmed . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev_err);

    $allowedTags = [
        'p', 'h2', 'h3', 'strong', 'b', 'em', 'i', 'a',
        'ul', 'ol', 'li', 'blockquote', 'img', 'video', 'source', 'figure', 'figcaption', 'br'
    ];

    $cleanNode = function (DOMNode $node) use (&$cleanNode, $allowedTags): void {
        if ($node->nodeType === XML_ELEMENT_NODE) {
            $tagName = strtolower($node->nodeName);

            // Se a tag não for permitida, remove ou desenvelopa
            if (!in_array($tagName, $allowedTags, true)) {
                $parent = $node->parentNode;
                if ($parent) {
                    if (in_array($tagName, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button'], true)) {
                        $parent->removeChild($node);
                        return;
                    }
                    // Para outras tags (ex: div, span), preserva o conteúdo movendo filhos para o pai
                    while ($node->firstChild) {
                        $parent->insertBefore($node->firstChild, $node);
                    }
                    $parent->removeChild($node);
                }
                return;
            }

            // Sanitiza atributos
            if ($node->hasAttributes()) {
                $attrsToRemove = [];
                foreach ($node->attributes as $attr) {
                    $attrName = strtolower($attr->nodeName);
                    $attrValue = trim($attr->nodeValue);

                    // Remove qualquer evento on* (onclick, onerror, onload...)
                    if (str_starts_with($attrName, 'on')) {
                        $attrsToRemove[] = $attrName;
                        continue;
                    }

                    // Validação de atributos específicos
                    if ($tagName === 'a') {
                        if ($attrName === 'href') {
                            $lowerHref = strtolower($attrValue);
                            if (str_starts_with($lowerHref, 'javascript:') || str_starts_with($lowerHref, 'data:') || str_starts_with($lowerHref, 'vbscript:')) {
                                $attrsToRemove[] = $attrName;
                            }
                        } elseif (!in_array($attrName, ['href', 'target', 'rel', 'title', 'class'], true)) {
                            $attrsToRemove[] = $attrName;
                        }
                    } elseif ($tagName === 'img' || $tagName === 'source') {
                        if ($attrName === 'src') {
                            $lowerSrc = strtolower($attrValue);
                            if (str_starts_with($lowerSrc, 'javascript:') || str_starts_with($lowerSrc, 'vbscript:')) {
                                $attrsToRemove[] = $attrName;
                            }
                        } elseif (!in_array($attrName, ['src', 'type', 'alt', 'title', 'class', 'loading', 'decoding'], true)) {
                            $attrsToRemove[] = $attrName;
                        }
                    } elseif ($tagName === 'video') {
                        if (!in_array($attrName, ['controls', 'preload', 'aria-label', 'title', 'class'], true)) {
                            $attrsToRemove[] = $attrName;
                        }
                    } else {
                        // Para tags gerais, permite apenas class ou title básico (remove style)
                        if (!in_array($attrName, ['class', 'title'], true)) {
                            $attrsToRemove[] = $attrName;
                        }
                    }
                }

                foreach ($attrsToRemove as $attrName) {
                    $node->removeAttribute($attrName);
                }

                // Garante rel seguro em links
                if ($tagName === 'a' && $node->hasAttribute('href')) {
                    $node->setAttribute('rel', 'noopener noreferrer');
                }
            }
        }

        // Processa filhos recursivamente
        $child = $node->firstChild;
        while ($child) {
            $next = $child->nextSibling;
            $cleanNode($child);
            $child = $next;
        }
    };

    // A raiz do DOM é o <div> encapsulado
    $body = $dom->getElementsByTagName('div')->item(0);
    if ($body) {
        $child = $body->firstChild;
        while ($child) {
            $next = $child->nextSibling;
            $cleanNode($child);
            $child = $next;
        }

        // Serializa apenas o conteúdo interno da div
        $output = '';
        foreach ($body->childNodes as $c) {
            $output .= $dom->saveHTML($c);
        }
        return $output;
    }

    return '';
}

// Módulos do sistema (permissões, segurança, estrutura do banco, checklist, workflow e analytics)
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/mail.php';

/** Verifica se um módulo da página inicial está ativo e dentro da janela de agendamento. */
function farol_modulo_ativo(string $chave): bool
{
    if (farol_config($chave, '1') !== '1') {
        return false;
    }
    $hoje = date('Y-m-d');
    $inicio = trim(farol_config($chave . '_inicio', ''));
    $fim    = trim(farol_config($chave . '_fim', ''));
    if ($inicio !== '' && $hoje < $inicio) {
        return false;
    }
    if ($fim !== '' && $hoje > $fim) {
        return false;
    }
    return true;
}

/** Otimiza imagem enviada (redimensiona até 1600px e gera versão .webp quando GD suportar). */
function farol_otimizar_imagem(string $caminhoArquivo, int $maxLargura = 1600, int $qualidade = 82): string
{
    if (!is_file($caminhoArquivo) || !function_exists('imagewebp')) {
        return $caminhoArquivo;
    }
    $info = @getimagesize($caminhoArquivo);
    if (!$info || empty($info[0]) || empty($info[1])) {
        return $caminhoArquivo;
    }
    [$w, $h, $tipo] = $info;
    $img = match ($tipo) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($caminhoArquivo),
        IMAGETYPE_PNG  => @imagecreatefrompng($caminhoArquivo),
        default        => null,
    };
    if (!$img) {
        return $caminhoArquivo;
    }
    if ($w > $maxLargura) {
        $nh = (int)round($h * ($maxLargura / $w));
        $dst = imagecreatetruecolor($maxLargura, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $maxLargura, $nh, $w, $h);
        imagedestroy($img);
        $img = $dst;
    }
    $webp = preg_replace('/\.(jpe?g|png)$/i', '.webp', $caminhoArquivo);
    if ($webp && $webp !== $caminhoArquivo && @imagewebp($img, $webp, $qualidade)) {
        imagedestroy($img);
        return $webp;
    }
    imagedestroy($img);
    return $caminhoArquivo;
}
require_once __DIR__ . '/checklist.php';
require_once __DIR__ . '/workflow.php';
require_once __DIR__ . '/analytics.php';
require_once __DIR__ . '/auditoria.php';
require_once __DIR__ . '/backup-lib.php';
require_once __DIR__ . '/midia.php';
require_once __DIR__ . '/crud.php';
require_once __DIR__ . '/qualidade.php';
require_once __DIR__ . '/ia.php';

farol_cabecalhos_seguranca();
