<?php
require __DIR__ . '/../src/inicio.php';

$codigo = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$token = buscarToken($codigo, 'senha');
if (!$token) {
    paginaDeErro(410, 'Link vencido', 'Este link já foi usado ou passou do prazo. Peça outro em "Esqueci a senha".');
}
$erros = [];
if (recebeuPost()) {
    $senha = (string) ($_POST['senha'] ?? '');
    if (!tamanhoEntre($senha, SENHA_MINIMA, 72)) {
        $erros[] = 'A senha precisa ter de ' . SENHA_MINIMA . ' a 72 caracteres.';
    } else {
        trocarSenha((int) $token['usuario_id'], $senha);
        confirmarEmail((int) $token['usuario_id']); // Quem abriu o link é dono do e-mail.
        // Libera o login neste aparelho, caso as tentativas erradas o tenham bloqueado.
        $dono = buscarUm('SELECT email FROM usuarios WHERE id = ?', [$token['usuario_id']]);
        executar("DELETE FROM tentativas WHERE tipo = 'login' AND chave = ?", [hash('sha256', $dono['email'] . '|' . ipDoVisitante())]);
        avisar('Senha trocada. Entre com a nova senha.');
        redirecionar('login.php');
    }
}
cabecalho('Nova senha');
?>
<h1>Nova senha</h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>Nova senha <input type="password" name="senha" autocomplete="new-password" minlength="<?= SENHA_MINIMA ?>" maxlength="72" required autofocus>
        <small>Pelo menos <?= SENHA_MINIMA ?> caracteres.</small></label>
    <button class="botao">Trocar senha</button>
</form>
<?php rodape();
