<?php
/**
 * O FAROL - Logout do Painel CMS
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    log_audit('logout', 'usuarios', user_id(), 'Usuário encerrou a sessão');
}

farol_encerrar_sessao();

header("Location: " . BASE_URL . "/admin/index.php?motivo=saiu");
exit;
