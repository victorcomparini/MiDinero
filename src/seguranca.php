<?php
declare(strict_types=1);

function emHttps(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
        || strpos((string) config('url_base'), 'https://') === 0;
}

function enviarCabecalhosDeSeguranca(): void
{
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; base-uri 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
}

function iniciarSessao(): void
{
    session_name('midinero');
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => emHttps()]);
    session_start();
}

function tokenCsrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function campoCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . tokenCsrf() . '">';
}

/** Verdadeiro quando o formulário foi enviado e veio mesmo do nosso site. */
function recebeuPost(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return false;
    }
    // Quando o envio passa do limite do PHP, o formulário inteiro chega vazio.
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        paginaDeErro(413, 'Arquivo grande demais', 'O arquivo passou do limite do servidor. Volte e envie um menor.');
    }
    if (!hash_equals(tokenCsrf(), campo('csrf'))) {
        paginaDeErro(400, 'A página expirou', 'Volte, atualize a página e envie o formulário de novo.');
    }
    return true;
}

function redirecionar(string $destino): void
{
    header('Location: ' . $destino, true, 303);
    exit;
}

function avisar(string $texto, string $tipo = 'ok'): void
{
    $_SESSION['avisos'][] = [$tipo, $texto];
}

/** Limita tentativas repetidas. A chave é guardada como hash. */
function excedeuLimite(string $tipo, string $chave, int $maximo, int $minutos): bool
{
    $desde = agora()->modify("-$minutos minutes")->format('Y-m-d H:i:s');
    $total = buscarUm(
        'SELECT COUNT(*) AS n FROM tentativas WHERE tipo = ? AND chave = ? AND criado_em > ?',
        [$tipo, hash('sha256', $chave), $desde]
    );
    return (int) $total['n'] >= $maximo;
}

function registrarTentativa(string $tipo, string $chave): void
{
    executar('INSERT INTO tentativas (tipo, chave, criado_em) VALUES (?, ?, ?)',
        [$tipo, hash('sha256', $chave), agora()->format('Y-m-d H:i:s')]);
}

function ipDoVisitante(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

/** A caixa de e-mails de teste só abre no próprio computador, em ambiente local. */
function emailsLocaisDisponiveis(): bool
{
    return config('ambiente') === 'local'
        && config('email.modo') === 'arquivo'
        && in_array(ipDoVisitante(), ['127.0.0.1', '::1'], true);
}
