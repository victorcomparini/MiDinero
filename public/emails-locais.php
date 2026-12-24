<?php
// Caixa de e-mails de teste. Só abre neste computador, em ambiente local.
require __DIR__ . '/../src/inicio.php';

if (!emailsLocaisDisponiveis()) {
    naoEncontrado();
}
$pasta = RAIZ . '/armazenamento/emails/';
$ver = is_string($_GET['ver'] ?? null) ? $_GET['ver'] : '';
$email = null;
if (preg_match('/^\d{20}-[0-9a-f]{6}$/', $ver) && is_file($pasta . $ver . '.json')) {
    $email = json_decode((string) file_get_contents($pasta . $ver . '.json'), true);
}
cabecalho('E-mails de teste', usuarioAtual());
if ($email): ?>
<h1><?= e($email['assunto']) ?></h1>
<p>Para <?= e($email['para']) ?>, em <?= e((new DateTimeImmutable($email['quando']))->format('d/m/Y H:i')) ?>.</p>
<iframe class="email" title="Conteúdo do e-mail" sandbox="allow-top-navigation-by-user-activation"
    srcdoc="<?= e(str_replace('<head>', '<head><base target="_top">', $email['html'])) ?>"></iframe>
<p><a href="emails-locais.php">Voltar para a lista</a></p>
<?php else:
$arquivos = array_slice(array_reverse(glob($pasta . '*.json') ?: []), 0, 50); ?>
<h1>E-mails de teste</h1>
<p>No modo de teste, cada e-mail fica guardado aqui em vez de ser enviado.</p>
<?php if (!$arquivos): ?><p>Nenhum e-mail ainda.</p><?php endif ?>
<ul class="lista">
<?php foreach ($arquivos as $arquivo): $m = json_decode((string) file_get_contents($arquivo), true); ?>
    <li><a href="?ver=<?= e(basename($arquivo, '.json')) ?>">
        <span class="lista-texto"><b><?= e($m['assunto']) ?></b><span><?= e($m['para']) ?></span></span>
        <span class="lista-valor"><small><?= e((new DateTimeImmutable($m['quando']))->format('d/m H:i')) ?></small></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php endif;
rodape();
