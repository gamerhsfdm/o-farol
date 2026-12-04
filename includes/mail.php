<?php
/**
 * O FAROL - Envio de e-mails transacionais via PHPMailer 6.x (sem Composer)
 */
declare(strict_types=1);

/**
 * Retorna a URL pública fixa configurada em APP_URL (sem barra no final).
 * Nunca usa $_SERVER['HTTP_HOST'] para evitar envenenamento de link de redefinição.
 */
function farol_app_url(): string
{
    $url = trim((string)(getenv('APP_URL') ?: ''));
    return rtrim($url, '/');
}

/**
 * Verifica se o envio de e-mail (APP_URL + SMTP) está configurado.
 */
function farol_email_configurado(): bool
{
    $appUrl = farol_app_url();
    $host   = trim((string)(getenv('MAIL_HOST') ?: ''));
    $from   = trim((string)(getenv('MAIL_FROM') ?: ''));
    $phpMailerPath = __DIR__ . '/vendor/PHPMailer/PHPMailer.php';
    return $appUrl !== '' && $host !== '' && $from !== '' && is_file($phpMailerPath);
}

/**
 * Envia um e-mail HTML + texto usando PHPMailer 6.x.
 * Nunca registra senhas, tokens ou segredos em log.
 */
function farol_enviar_email(string $para, string $assunto, string $html, string $texto = ''): bool
{
    if (!farol_email_configurado() || !filter_var($para, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $vendorDir = __DIR__ . '/vendor/PHPMailer';
    require_once $vendorDir . '/Exception.php';
    require_once $vendorDir . '/PHPMailer.php';
    require_once $vendorDir . '/SMTP.php';

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 10;
        $mail->isSMTP();
        $mail->Host = trim((string)getenv('MAIL_HOST'));
        $mail->Port = (int)(getenv('MAIL_PORT') ?: 587);

        $secure = strtolower(trim((string)(getenv('MAIL_SECURE') ?: 'tls')));
        if ($secure === 'ssl') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($secure === 'tls') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }

        $user = trim((string)(getenv('MAIL_USER') ?: ''));
        $pass = (string)(getenv('MAIL_PASS') ?: '');
        if ($user !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $user;
            $mail->Password = $pass;
        } else {
            $mail->SMTPAuth = false;
        }

        $from     = trim((string)getenv('MAIL_FROM'));
        $fromNome = trim((string)(getenv('MAIL_FROM_NOME') ?: 'O Farol — Jornal Escolar'));
        $mail->setFrom($from, $fromNome);
        $mail->addAddress($para);

        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body    = $html;
        $mail->AltBody = $texto !== '' ? $texto : trim(strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $html)));

        return $mail->send();
    } catch (Throwable $e) {
        if (function_exists('farol_erro_seguro')) {
            farol_erro_seguro($e, 'Falha ao enviar e-mail.');
        } else {
            error_log('[O Farol] Falha ao enviar e-mail: ' . $e->getMessage());
        }
        return false;
    }
}
