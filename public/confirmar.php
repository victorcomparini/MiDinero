<?php
require __DIR__ . '/../src/inicio.php';

// Abrir o link não confirma nada: alguns provedores abrem links sozinhos. Quem confirma é o botão.
$codigo = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$token = buscarToken($codigo, 'confirmacao');
if (!$token) {
    paginaDeErro(410, 'Link vencido', 'Este link já foi usado ou passou do prazo. Se você já confirmou, basta entrar. Se não, entre com sua senha para receber outro.');
}
if (recebeuPost()) {
    confirmarEmail((int) $token['usuario_id']);
    avisar('E-mail confirmado. Agora é só entrar.');
    redirecionar('login.php');
}
cabecalho('Confirmar e-mail');
?>
<h1>Confirmar e-mail</h1>
<form method="post" class="formulario">
    <?= campoCsrf() ?>
    <button class="botao">Confirmar meu e-mail</button>
</form>
<?php rodape();
