<?php
// Mostra um dashboard montado pelo usuário.
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$d = buscarDashboard($uid, idDe($_GET, 'id')) ?? naoEncontrado();
$id = (int) $d['id'];
$blocos = blocosDe($uid, $id);

cabecalho($d['nome'], $usuario, 'dashboards.php');
abasDeDashboards($uid, $id);
?>
<div class="titulo-acao">
    <h1><?= e($d['nome']) ?></h1>
    <a class="botao secundario" href="dashboard-editar.php?id=<?= $id ?>">Editar dashboard</a>
</div>
<?php if (!$blocos): ?>
<p>Este dashboard ainda está vazio. Adicione um bloco para escolher o que acompanhar.</p>
<p><a class="botao" href="dashboard-bloco.php?dashboard=<?= $id ?>">Adicionar bloco</a></p>
<?php else: ?>
<div class="blocos">
<?php foreach ($blocos as $bloco) { mostrarBloco($uid, $bloco); } ?>
</div>
<?php endif ?>
<?php rodape();
