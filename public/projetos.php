<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$abertos = projetosDe($uid);
$comprados = projetosDe($uid, true);

cabecalho('Projetos de compra', $usuario, 'index.php');
?>
<div class="titulo-acao">
    <h1>Projetos de compra</h1>
    <a class="botao" href="projeto-editar.php">Criar projeto</a>
</div>
<?php if (!$abertos): ?>
<p>Quer comprar algo e está esperando o preço baixar? Crie um projeto, coloque o link da loja e anote o preço de vez em quando.</p>
<?php else: ?>
<?php listaDeProjetos($abertos) ?>
<?php endif ?>
<?php if ($comprados): ?>
<section>
<h2>Comprados</h2>
<?php listaDeProjetos($comprados) ?>
</section>
<?php endif ?>
<p><a href="index.php">Voltar para o início</a></p>
<?php rodape();
