<?php
// Carregado por todas as páginas e scripts.
declare(strict_types=1);

const RAIZ = __DIR__ . '/..';

require __DIR__ . '/formato.php';
require __DIR__ . '/banco.php';
require __DIR__ . '/migracoes.php';
require __DIR__ . '/seguranca.php';
require __DIR__ . '/email.php';
require __DIR__ . '/usuarios.php';
require __DIR__ . '/contas.php';
require __DIR__ . '/cartoes.php';
require __DIR__ . '/lancamentos.php';
require __DIR__ . '/entradas.php';
require __DIR__ . '/poupancas.php';
require __DIR__ . '/projetos.php';
require __DIR__ . '/inventario.php';
require __DIR__ . '/lembretes.php';
require __DIR__ . '/graficos.php';
require __DIR__ . '/dashboards.php';
require __DIR__ . '/layout.php';

ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
error_reporting(E_ALL);
date_default_timezone_set(config('fuso'));

function config(string $caminho)
{
    static $config = null;
    if ($config === null) {
        // Os testes apontam para outra configuração por esta variável de ambiente.
        $arquivo = getenv('MIDINERO_CONFIG') ?: RAIZ . '/config/config.php';
        if (!is_file($arquivo)) {
            exit('Falta o arquivo config/config.php. Copie o config.exemplo.php com esse nome e ajuste os valores.');
        }
        $config = require $arquivo;
    }
    $valor = $config;
    foreach (explode('.', $caminho) as $parte) {
        $valor = $valor[$parte] ?? null;
    }
    return $valor;
}

/** Data e hora atuais. O teste de lembretes pode trocar por outra data. */
function agora(?DateTimeImmutable $trocar = null): DateTimeImmutable
{
    static $fixa = null;
    if ($trocar !== null) {
        $fixa = $trocar;
    }
    return $fixa ?? new DateTimeImmutable();
}

function hoje(): DateTimeImmutable
{
    return agora()->setTime(0, 0);
}

function registrarErro(Throwable $erro): void
{
    $linha = sprintf("[%s] %s em %s:%d\n", date('Y-m-d H:i:s'), $erro->getMessage(), $erro->getFile(), $erro->getLine());
    @file_put_contents(RAIZ . '/armazenamento/erros.log', $linha, FILE_APPEND);
}

if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $erro): void {
        registrarErro($erro);
        $texto = 'O erro foi registrado em armazenamento/erros.log. Volte e tente de novo.';
        if ($erro instanceof PDOException && in_array((string) $erro->getCode(), ['1049', '2002', '1045', '42S02'], true)) {
            $texto = 'Não foi possível usar o banco de dados. Confira se o MySQL está ligado no XAMPP e se os dados em config/config.php estão certos.';
        }
        paginaDeErro(500, 'Algo falhou', $texto);
    });
    enviarCabecalhosDeSeguranca();
    iniciarSessao();
    if (config('ambiente') === 'local') {
        atualizarBanco(); // Na hospedagem, quem atualiza é o bin/instalar.php.
    }
}
