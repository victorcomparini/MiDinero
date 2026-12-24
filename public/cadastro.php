<?php
require __DIR__ . '/../src/inicio.php';

if (usuarioAtual()) {
    redirecionar('index.php');
}
$erros = [];
if (recebeuPost()) {
    $nome = campo('nome');
    $email = normalizarEmail(campo('email'));
    $senha = (string) ($_POST['senha'] ?? '');
    if (!tamanhoEntre($nome, 1, 80)) {
        $erros[] = 'Informe seu nome, com até 80 letras.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $erros[] = 'Informe um e-mail válido.';
    }
    if (!tamanhoEntre($senha, SENHA_MINIMA, 72)) {
        $erros[] = 'A senha precisa ter de ' . SENHA_MINIMA . ' a 72 caracteres.';
    }
    if (!$erros && excedeuLimite('cadastro', ipDoVisitante(), 10, 60)) {
        $erros[] = 'Muitos cadastros seguidos. Tente de novo em 1 hora.';
    }
    if (!$erros) {
        registrarTentativa('cadastro', ipDoVisitante());
        $id = criarUsuario($nome, $email, $senha);
        try {
            if ($id) {
                enviarConfirmacao($id, $nome, $email);
            } else {
                // A tela responde igual nos dois casos, para não revelar quem já tem cadastro.
                $existente = buscarUm('SELECT * FROM usuarios WHERE email = ?', [$email]);
                if ($existente['email_confirmado_em']) {
                    enviarEmail($email, $existente['nome'], 'Você já tem cadastro no MiDinero',
                        ['Alguém tentou criar uma conta com este e-mail, que já está cadastrado. Se foi você, entre com sua senha ou crie uma nova.'],
                        'Ir para o login', config('url_base') . '/login.php');
                } else {
                    enviarConfirmacao((int) $existente['id'], $existente['nome'], $email);
                }
            }
            avisar('Enviamos um link para ' . $email . '. Abra o e-mail e confirme para entrar.');
        } catch (Throwable $erro) {
            registrarErro($erro);
            avisar('O cadastro foi recebido, mas o e-mail de confirmação não saiu. Peça um novo link em "Esqueci a senha".', 'erro');
        }
        redirecionar('login.php');
    }
}
cabecalho('Criar conta');
?>
<h1>Criar conta</h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>Nome <input name="nome" value="<?= e(campo('nome')) ?>" autocomplete="name" maxlength="80" required></label>
    <label>E-mail <input type="email" name="email" value="<?= e(campo('email')) ?>" autocomplete="email" maxlength="190" required>
        <small>Os lembretes serão enviados para este endereço.</small></label>
    <label>Senha <input type="password" name="senha" autocomplete="new-password" minlength="<?= SENHA_MINIMA ?>" maxlength="72" required>
        <small>Pelo menos <?= SENHA_MINIMA ?> caracteres.</small></label>
    <button class="botao">Criar conta</button>
</form>
<p>Já tem conta? <a href="login.php">Entrar</a></p>
<?php rodape();
