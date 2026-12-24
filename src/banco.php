<?php
declare(strict_types=1);

function conexao(bool $semBanco = false): PDO
{
    static $pdo = null;
    if ($pdo !== null && !$semBanco) {
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', config('banco.servidor'), config('banco.porta'));
    if (!$semBanco) {
        $dsn .= ';dbname=' . config('banco.nome');
    }
    $nova = new PDO($dsn, config('banco.usuario'), config('banco.senha'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // O XAMPP vem sem o modo estrito e cortaria valores inválidos em silêncio.
    $nova->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
    return $semBanco ? $nova : $pdo = $nova;
}

function executar(string $sql, array $valores = []): PDOStatement
{
    $comando = conexao()->prepare($sql);
    $comando->execute($valores);
    return $comando;
}

function buscarUm(string $sql, array $valores = []): ?array
{
    return executar($sql, $valores)->fetch() ?: null;
}

function buscarTodos(string $sql, array $valores = []): array
{
    return executar($sql, $valores)->fetchAll();
}

function ultimoId(): int
{
    return (int) conexao()->lastInsertId();
}

/** Executa tudo ou nada: se algo falhar no meio, desfaz. */
function transacao(callable $trabalho)
{
    $pdo = conexao();
    $pdo->beginTransaction();
    try {
        $resultado = $trabalho();
        $pdo->commit();
        return $resultado;
    } catch (Throwable $erro) {
        $pdo->rollBack();
        throw $erro;
    }
}

function nomeRepetido(PDOException $erro): bool
{
    return ($erro->errorInfo[1] ?? 0) === 1062;
}
