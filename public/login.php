<?php
require __DIR__ . '/../src/inicio.php';

if (usuarioAtual()) {
    redirecionar('index.php');
}
$erros = [];
if (recebeuPost()) {
    $email = normalizarEmail(campo('email'));
    $senha = (string) ($_POST['senha'] ?? '');
    $daqui = $email . '|' . ipDoVisitante();
    if (excedeuLimite('login', $daqui, 5, 15) || excedeuLimite('login-ip', ipDoVisitante(), 30, 15)) {
        $erros[] = 'Muitas tentativas. Espere 15 minutos ou crie uma senha nova.';
    } else {
        $usuario = buscarUm('SELECT * FROM usuarios WHERE email = ?', [$email]);
        // Sem usuário, compara com um hash qualquer para a resposta levar o mesmo tempo.
        $hash = $usuario['senha_hash'] ?? password_hash('sem-usuario', PASSWORD_DEFAULT);
        $certa = password_verify($senha, $hash) && $usuario;
        if (!$certa) {
            registrarTentativa('login', $daqui);
            registrarTentativa('login-ip', ipDoVisitante());
            $erros[] = 'E-mail ou senha incorretos.';
        } elseif (!$usuario['email_confirmado_em']) {
            try {
                if (!excedeuLimite('email', $email, 5, 60)) {
                    registrarTentativa('email', $email);
                    enviarConfirmacao((int) $usuario['id'], $usuario['nome'], $email);
                }
                $erros[] = 'Falta confirmar seu e-mail. Enviamos um novo link para ' . $email . '.';
            } catch (Throwable $erro) {
                registrarErro($erro);
                $erros[] = 'Falta confirmar seu e-mail, mas o novo link não pôde ser enviado. Tente mais tarde.';
            }
        } else {
            $destino = $_SESSION['voltar_para'] ?? 'index.php';
            unset($_SESSION['voltar_para']);
            entrar($usuario);
            redirecionar($destino);
        }
    }
}
cabecalho('Entrar');
?>
<h1>Entrar</h1>
<?php mostrarErros($erros) ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>E-mail <input type="email" name="email" value="<?= e(campo('email')) ?>" autocomplete="email" required autofocus></label>
    <label>Senha <input type="password" name="senha" autocomplete="current-password" required></label>
    <button class="botao">Entrar</button>
</form>
<p><a href="esqueci.php">Esqueci a senha</a></p>
<p>Ainda não tem conta? <a href="cadastro.php">Criar conta</a></p>
<?php rodape();
