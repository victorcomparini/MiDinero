<?php
require __DIR__ . '/../src/inicio.php';

if (recebeuPost()) {
    $email = normalizarEmail(campo('email'));
    if (!excedeuLimite('email', $email, 5, 60) && !excedeuLimite('email-ip', ipDoVisitante(), 20, 60)) {
        registrarTentativa('email', $email);
        registrarTentativa('email-ip', ipDoVisitante());
        $usuario = buscarUm('SELECT * FROM usuarios WHERE email = ?', [$email]);
        if ($usuario) {
            try {
                $link = config('url_base') . '/redefinir.php?token=' . criarToken((int) $usuario['id'], 'senha', '+1 hour');
                enviarEmail($email, $usuario['nome'], 'Crie uma nova senha no MiDinero',
                    ['Recebemos um pedido para trocar sua senha. O link vale por 1 hora.', 'Se não foi você, ignore este e-mail: a senha atual continua valendo.'],
                    'Criar nova senha', $link);
            } catch (Throwable $erro) {
                registrarErro($erro);
            }
        }
    }
    avisar('Se este e-mail tiver cadastro, o link para criar uma nova senha chega em instantes.');
    redirecionar('login.php');
}
cabecalho('Esqueci a senha');
?>
<h1>Criar nova senha</h1>
<p>Informe seu e-mail para receber o link.</p>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <label>E-mail <input type="email" name="email" autocomplete="email" required autofocus></label>
    <button class="botao">Enviar link</button>
</form>
<p><a href="login.php">Voltar para o login</a></p>
<?php rodape();
