<?php
/**
 * O FAROL - Backup do banco (dump SQL em PHP puro, sem depender do mysqldump) e dos uploads.
 * Os arquivos ficam em storage/backups/ (bloqueado para acesso web pelo .htaccess).
 */
declare(strict_types=1);

const FAROL_BACKUP_PADRAO = '/^farol-(db|completo)-\d{8}-\d{6}\.(sql\.gz|sql|zip)$/';

function farol_dir_backups(): string
{
    $dir = __DIR__ . '/../storage/backups';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

/** Escreve o dump SQL completo (estrutura + dados) usando a função $escreve(string). Retorna o nº de tabelas. */
function farol_escrever_dump(PDO $pdo, callable $escreve): int
{
    $banco = (string)$pdo->query("SELECT DATABASE()")->fetchColumn();
    $escreve("-- O FAROL — backup do banco `{$banco}`\n-- Gerado em " . date('Y-m-d H:i:s') . "\n\n");
    $escreve("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

    $tabelas = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
    $n = 0;
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    try {
        foreach ($tabelas as $linha) {
            $t = (string)$linha[0];
            $n++;
            $cr = $pdo->query("SHOW CREATE TABLE `{$t}`")->fetch(PDO::FETCH_ASSOC);
            $ddl = (string)($cr['Create Table'] ?? array_values($cr)[1] ?? '');
            $escreve("-- Tabela `{$t}`\nDROP TABLE IF EXISTS `{$t}`;\n{$ddl};\n\n");

            $rs = $pdo->query("SELECT * FROM `{$t}`", PDO::FETCH_NUM);
            $lote = [];
            $cols = null;
            foreach ($rs as $row) {
                if ($cols === null) {
                    $cols = count($row);
                }
                $vals = [];
                foreach ($row as $v) {
                    $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
                }
                $lote[] = '(' . implode(',', $vals) . ')';
                if (count($lote) >= 100) {
                    $escreve("INSERT INTO `{$t}` VALUES\n" . implode(",\n", $lote) . ";\n");
                    $lote = [];
                }
            }
            if ($lote) {
                $escreve("INSERT INTO `{$t}` VALUES\n" . implode(",\n", $lote) . ";\n");
            }
            $escreve("\n");
        }
    } finally {
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    }
    $escreve("SET FOREIGN_KEY_CHECKS = 1;\n");
    return $n;
}

/**
 * Gera um backup. $tipo: 'db' (somente banco) ou 'completo' (banco + uploads em .zip).
 *
 * @return array{ok:bool,arquivo?:string,tamanho?:int,erro?:string,tabelas?:int}
 */
function farol_gerar_backup(PDO $pdo, string $tipo = 'db'): array
{
    @set_time_limit(300);
    $dir = farol_dir_backups();
    if (!is_dir($dir) || !is_writable($dir)) {
        return ['ok' => false, 'erro' => 'A pasta storage/backups não existe ou não tem permissão de escrita.'];
    }
    $stamp = date('Ymd-His');
    try {
        if ($tipo === 'completo') {
            if (!class_exists('ZipArchive')) {
                return ['ok' => false, 'erro' => 'A extensão PHP "zip" não está ativa. Gere o backup somente do banco ou ative a extensão.'];
            }
            $tmp = $dir . "/.tmp-{$stamp}.sql";
            $fh = fopen($tmp, 'wb');
            $tabelas = farol_escrever_dump($pdo, static function (string $s) use ($fh): void { fwrite($fh, $s); });
            fclose($fh);

            $nome = "farol-completo-{$stamp}.zip";
            $zip = new ZipArchive();
            if ($zip->open($dir . '/' . $nome, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                @unlink($tmp);
                return ['ok' => false, 'erro' => 'Não foi possível criar o arquivo .zip.'];
            }
            $zip->addFile($tmp, 'banco.sql');
            $uploads = realpath(__DIR__ . '/../uploads');
            if ($uploads && is_dir($uploads)) {
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploads, FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if ($f->isFile() && $f->getFilename() !== '.htaccess') {
                        $zip->addFile($f->getPathname(), 'uploads/' . str_replace('\\', '/', substr($f->getPathname(), strlen($uploads) + 1)));
                    }
                }
            }
            $zip->close();
            @unlink($tmp);
        } else {
            $usa_gz = function_exists('gzopen');
            $nome = "farol-db-{$stamp}." . ($usa_gz ? 'sql.gz' : 'sql');
            $destino = $dir . '/' . $nome;
            if ($usa_gz) {
                $gz = gzopen($destino, 'wb6');
                $tabelas = farol_escrever_dump($pdo, static function (string $s) use ($gz): void { gzwrite($gz, $s); });
                gzclose($gz);
            } else {
                $fh = fopen($destino, 'wb');
                $tabelas = farol_escrever_dump($pdo, static function (string $s) use ($fh): void { fwrite($fh, $s); });
                fclose($fh);
            }
        }
    } catch (Throwable $e) {
        error_log('[O Farol] Falha no backup: ' . $e->getMessage());
        return ['ok' => false, 'erro' => farol_erro_seguro($e, 'Não foi possível gerar o backup.')];
    }

    $tamanho = (int)@filesize($dir . '/' . $nome);
    farol_config_salvar($pdo, 'backup_ultimo', date('Y-m-d H:i:s'));
    log_audit('backup_gerado', null, null, "Backup {$tipo} gerado: {$nome} (" . round($tamanho / 1024) . ' KB, ' . $tabelas . ' tabelas)');
    return ['ok' => true, 'arquivo' => $nome, 'tamanho' => $tamanho, 'tabelas' => $tabelas];
}

/** @return array<int, array{nome:string,tamanho:int,data:int,tipo:string}> mais recentes primeiro */
function farol_listar_backups(): array
{
    $dir = farol_dir_backups();
    $itens = [];
    foreach (glob($dir . '/farol-*') ?: [] as $f) {
        $nome = basename($f);
        if (is_file($f) && preg_match(FAROL_BACKUP_PADRAO, $nome, $m)) {
            $itens[] = ['nome' => $nome, 'tamanho' => (int)filesize($f), 'data' => (int)filemtime($f), 'tipo' => $m[1]];
        }
    }
    usort($itens, static fn($a, $b) => $b['data'] <=> $a['data']);
    return $itens;
}

function farol_caminho_backup(string $nome): ?string
{
    if (!preg_match(FAROL_BACKUP_PADRAO, $nome)) {
        return null;
    }
    $f = farol_dir_backups() . '/' . $nome;
    return is_file($f) ? $f : null;
}

/** Mantém apenas os $manter backups mais recentes. Retorna quantos foram removidos. */
function farol_limpar_backups_antigos(int $manter): int
{
    $manter = max(1, $manter);
    $removidos = 0;
    foreach (array_slice(farol_listar_backups(), $manter) as $b) {
        if (@unlink(farol_dir_backups() . '/' . $b['nome'])) {
            $removidos++;
        }
    }
    return $removidos;
}

function farol_formatar_bytes(int $b): string
{
    if ($b >= 1073741824) { return number_format($b / 1073741824, 2, ',', '.') . ' GB'; }
    if ($b >= 1048576) { return number_format($b / 1048576, 1, ',', '.') . ' MB'; }
    if ($b >= 1024) { return number_format($b / 1024, 0, ',', '.') . ' KB'; }
    return $b . ' B';
}
