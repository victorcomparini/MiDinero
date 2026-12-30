<?php
declare(strict_types=1);

const SENHA_MINIMA = 8;

const CATEGORIAS_INICIAIS = [
    ['Moradia', 'despesa', '#0d5c63'], ['Internet e telefone', 'despesa', '#3b6fb6'],
    ['Água, luz e gás', 'despesa', '#c98a00'], ['Mercado', 'despesa', '#2f7d4f'],
    ['Carro e transporte', 'despesa', '#7a4fa3'], ['Saúde', 'despesa', '#c0444b'],
    ['Lazer', 'despesa', '#d0662b'], ['Outras despesas', 'despesa', '#5f6b76'],
    ['Salário', 'entrada', '#2f7d4f'], ['Outras entradas', 'entrada', '#5f6b76'],
];

function normalizarEmail(string $email): string
{
    return mb_strtolower(trim($email));
}

/** Muda quando a senha muda: assim as sessões antigas são encerradas. */
function marcaDaSenha(string $senhaHash): string
{
    return substr(hash('sha256', $senhaHash), 0, 16);
}

function usuarioAtual(): ?array
{
    static $usuario = false;
    if ($usuario === false) {
        $usuario = null;
        if (!empty($_SESSION['usuario_id'])) {
            $achado = buscarUm('SELECT * FROM usuarios WHERE id = ?', [$_SESSION['usuario_id']]);
            if ($achado && hash_equals(marcaDaSenha($achado['senha_hash']), (string) ($_SESSION['marca'] ?? ''))) {
                $usuario = $achado;
            }
        }
    }
    return $usuario;
}

function exigirLogin(): array
{
    $usuario = usuarioAtual();
    if (!$usuario) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            // Depois do login, volta para a página pedida (o botão do e-mail depende disso).
            $consulta = $_SERVER['QUERY_STRING'] ?? '';
            $_SESSION['voltar_para'] = basename($_SERVER['SCRIPT_NAME']) . ($consulta !== '' ? '?' . $consulta : '');
        }
        redirecionar('login.php');
    }
    return $usuario;
}

function entrar(array $usuario): void
{
    session_regenerate_id(true);
    unset($_SESSION['csrf']);
    $_SESSION['usuario_id'] = (int) $usuario['id'];
    $_SESSION['marca'] = marcaDaSenha($usuario['senha_hash']);
}

function sair(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/** Cria o usuário e as categorias iniciais. Devolve null se o e-mail já existe. */
function criarUsuario(string $nome, string $email, string $senha): ?int
{
    try {
        return transacao(function () use ($nome, $email, $senha): int {
            $agora = agora()->format('Y-m-d H:i:s');
            executar('INSERT INTO usuarios (nome, email, senha_hash, resumo_desde, criado_em) VALUES (?, ?, ?, ?, ?)',
                [$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $agora, $agora]);
            $id = ultimoId();
            foreach (CATEGORIAS_INICIAIS as [$categoria, $tipo, $cor]) {
                executar('INSERT INTO categorias (usuario_id, nome, tipo, cor) VALUES (?, ?, ?, ?)', [$id, $categoria, $tipo, $cor]);
            }
            return $id;
        });
    } catch (PDOException $erro) {
        if (nomeRepetido($erro)) {
            return null;
        }
        throw $erro;
    }
}

/** Gera um link de uso único. O banco guarda só o hash do token. */
function criarToken(int $usuarioId, string $tipo, string $validade): string
{
    $token = bin2hex(random_bytes(32));
    executar('DELETE FROM tokens WHERE usuario_id = ? AND tipo = ?', [$usuarioId, $tipo]);
    executar('INSERT INTO tokens (usuario_id, tipo, token_hash, expira_em) VALUES (?, ?, ?, ?)',
        [$usuarioId, $tipo, hash('sha256', $token), agora()->modify($validade)->format('Y-m-d H:i:s')]);
    return $token;
}

function buscarToken(string $token, string $tipo): ?array
{
    return buscarUm('SELECT * FROM tokens WHERE token_hash = ? AND tipo = ? AND expira_em > ?',
        [hash('sha256', $token), $tipo, agora()->format('Y-m-d H:i:s')]);
}

function confirmarEmail(int $usuarioId): void
{
    executar('UPDATE usuarios SET email_confirmado_em = COALESCE(email_confirmado_em, ?) WHERE id = ?',
        [agora()->format('Y-m-d H:i:s'), $usuarioId]);
    executar("DELETE FROM tokens WHERE usuario_id = ? AND tipo = 'confirmacao'", [$usuarioId]);
}

function enviarConfirmacao(int $usuarioId, string $nome, string $email): void
{
    $link = config('url_base') . '/confirmar.php?token=' . criarToken($usuarioId, 'confirmacao', '+2 days');
    enviarEmail($email, $nome, 'Confirme seu e-mail no MiDinero',
        ["Olá, $nome.", 'Confirme este e-mail para entrar no MiDinero e receber os lembretes das suas contas. O link vale por 2 dias.'],
        'Confirmar e-mail', $link);
}

function trocarSenha(int $usuarioId, string $senha): string
{
    $hash = password_hash($senha, PASSWORD_DEFAULT);
    executar('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [$hash, $usuarioId]);
    executar("DELETE FROM tokens WHERE usuario_id = ? AND tipo = 'senha'", [$usuarioId]);
    return $hash;
}

function excluirUsuario(int $usuarioId): void
{
    transacao(function () use ($usuarioId): void {
        foreach (['itens', 'projetos', 'dashboards', 'poupanca_movimentos', 'poupanca_taxas', 'poupancas', 'parcelas', 'despesas', 'entradas', 'entradas_recorrentes', 'transferencias', 'faturas', 'cartoes', 'cobrancas', 'contas_mensais', 'contas_bancarias', 'categorias', 'envios_email', 'tokens'] as $tabela) {
            executar("DELETE FROM $tabela WHERE usuario_id = ?", [$usuarioId]);
        }
        executar('DELETE FROM usuarios WHERE id = ?', [$usuarioId]);
    });
    apagarPastaDeArquivos($usuarioId);
}
