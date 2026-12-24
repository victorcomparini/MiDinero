<?php
require __DIR__ . '/../src/inicio.php';

const POR_PAGINA = 50;

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$bancos = array_column(bancosComSaldo($uid), 'nome', 'id');
$categorias = [];
foreach (categoriasDe($uid) as $k) {
    $categorias[$k['id']] = $k['nome'];
}

$texto = fn (string $nome): string => is_string($_GET[$nome] ?? null) ? $_GET[$nome] : '';
$mes = lerData($texto('mes') . '-01') ?? mesAtual();
$de = lerData($texto('de')) ?? $mes;
$ate = lerData($texto('ate')) ?? ($texto('de') !== '' ? hoje() : $mes->modify('last day of this month'));
if ($ate < $de) {
    [$de, $ate] = [$ate, $de];
}
$filtro = [
    'de' => $de->format('Y-m-d'),
    'ate' => $ate->format('Y-m-d'),
    'tipo' => isset(TIPOS_LANCAMENTO[$texto('tipo')]) ? $texto('tipo') : '',
    'categoria' => isset($categorias[idDe($_GET, 'categoria')]) ? idDe($_GET, 'categoria') : '',
    'banco' => isset($bancos[idDe($_GET, 'banco')]) ? idDe($_GET, 'banco') : '',
    'forma' => isset(FORMAS[$texto('forma')]) ? $texto('forma') : '',
];
$filtrado = $filtro['tipo'] || $filtro['categoria'] || $filtro['banco'] || $filtro['forma'];
$mesInteiro = $de->format('j') === '1' && $ate == $de->modify('last day of this month');

$resumo = resumirLancamentos($uid, $filtro);
$paginas = max(1, (int) ceil($resumo['quantos'] / POR_PAGINA));
$pagina = min($paginas, max(1, idDe($_GET, 'pagina')));
$linhas = listarLancamentos($uid, $filtro, $pagina, POR_PAGINA);
$endereco = fn (array $troca): string => '?' . http_build_query(array_filter(array_merge($filtro, $troca), fn ($x) => $x !== ''));
$outroMes = fn (string $passo): string => $endereco([
    'de' => $de->modify("first day of $passo month")->format('Y-m-d'),
    'ate' => $de->modify("last day of $passo month")->format('Y-m-d'),
]);

cabecalho('Lançamentos', $usuario, 'lancamentos.php');
?>
<h1>Lançamentos</h1>
<p class="acoes">
    <a class="botao" href="lancamento.php?tipo=despesa">Registrar despesa</a>
    <a class="botao secundario" href="lancamento.php?tipo=entrada">Registrar entrada</a>
    <?php if (count($bancos) > 1): ?><a class="botao secundario" href="lancamento.php?tipo=transferencia">Transferir</a><?php endif ?>
</p>

<?php if ($mesInteiro): ?>
<nav class="meses" aria-label="Trocar de mês">
    <a href="<?= e($outroMes('previous')) ?>"><?= primeiraMaiuscula(MESES[(int) $de->modify('-1 month')->format('n')]) ?></a>
    <span aria-current="date"><?= primeiraMaiuscula(mesPorExtenso($de)) ?></span>
    <?php if ($de < mesAtual()): ?><a href="<?= e($outroMes('next')) ?>"><?= primeiraMaiuscula(MESES[(int) $de->modify('+1 month')->format('n')]) ?></a><?php else: ?><span></span><?php endif ?>
</nav>
<?php else: ?>
<p>De <?= $de->format('d/m/Y') ?> a <?= $ate->format('d/m/Y') ?>.</p>
<?php endif ?>

<details class="filtros"<?= $filtrado || !$mesInteiro ? ' open' : '' ?>>
    <summary>Filtrar</summary>
    <form method="get" class="formulario">
        <div class="lado-a-lado">
            <label>De <input type="date" name="de" value="<?= e($filtro['de']) ?>"></label>
            <label>Até <input type="date" name="ate" value="<?= e($filtro['ate']) ?>"></label>
            <label>Tipo <select name="tipo"><?= opcoes(['' => 'Todos'] + TIPOS_LANCAMENTO, $filtro['tipo']) ?></select></label>
            <label>Categoria <select name="categoria"><?= opcoes(['' => 'Todas'] + $categorias, $filtro['categoria']) ?></select></label>
            <label>Banco <select name="banco"><?= opcoes(['' => 'Todos'] + $bancos, $filtro['banco']) ?></select></label>
            <label>Pago com <select name="forma"><?= opcoes(['' => 'Qualquer forma'] + FORMAS, $filtro['forma']) ?></select></label>
        </div>
        <div class="acoes"><button class="botao">Filtrar</button> <a class="link" href="lancamentos.php">Limpar filtro</a></div>
    </form>
</details>

<?php if (!$linhas): ?>
<p><?= $filtrado ? 'Nenhum lançamento com esse filtro.' : 'Nenhum lançamento neste período.' ?></p>
<?php else: ?>
<dl class="dados">
    <div><dt>Entrou</dt><dd><?= dinheiro($resumo['entrou']) ?></dd></div>
    <div><dt>Saiu</dt><dd><?= dinheiro($resumo['saiu']) ?></dd></div>
    <div><dt>Diferença</dt><dd><?= dinheiro($resumo['entrou'] - $resumo['saiu']) ?></dd></div>
</dl>
<?php $dia = null; foreach ($linhas as $l):
    if ($l['data'] !== $dia):
        echo $dia ? '</ul>' : '';
        $dia = $l['data'];
        $d = new DateTimeImmutable($dia); ?>
<h2 class="dia-lista"><?= primeiraMaiuscula(DIAS_SEMANA[(int) $d->format('w')]) ?>, <?= $d->format('d/m') ?></h2>
<ul class="lista">
    <?php endif;
    $detalhe = $l['tipo'] === 'transferencia' ? 'De ' . $l['banco'] . ' para ' . $l['destino']
        : implode(', ', array_filter([$l['categoria'], $l['banco'], FORMAS[$l['forma'] ?? ''] ?? ''])); ?>
    <li><a href="<?= $l['cobranca_id'] ? 'cobranca.php?id=' . (int) $l['cobranca_id'] : 'lancamento.php?tipo=' . e($l['tipo']) . '&amp;id=' . (int) $l['id'] ?>">
        <span class="cor" style="background:<?= e($l['cor'] ?? 'transparent') ?>"></span>
        <span class="lista-texto"><b><?= e($l['texto'] ?: 'Transferência') ?></b><span><?= e($detalhe) ?></span></span>
        <span class="lista-valor <?= $l['tipo'] ?>"><?= ['despesa' => '−', 'entrada' => '+', 'transferencia' => ''][$l['tipo']] . dinheiro($l['valor']) ?></span>
    </a></li>
<?php endforeach ?>
</ul>
<?php if ($paginas > 1): ?>
<nav class="meses paginas" aria-label="Páginas">
    <?php if ($pagina > 1): ?><a href="<?= e($endereco(['pagina' => $pagina - 1])) ?>">Mais recentes</a><?php else: ?><span></span><?php endif ?>
    <span>Página <?= $pagina ?> de <?= $paginas ?></span>
    <?php if ($pagina < $paginas): ?><a href="<?= e($endereco(['pagina' => $pagina + 1])) ?>">Mais antigos</a><?php else: ?><span></span><?php endif ?>
</nav>
<?php endif ?>
<?php endif ?>
<?php rodape();
