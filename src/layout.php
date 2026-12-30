<?php
declare(strict_types=1);

/** Páginas do menu. No celular, as do primeiro grupo ficam na barra e as outras abrem em "Mais". */
const MENU = [
    ['index.php' => 'Início', 'contas-do-mes.php' => 'Contas', 'lancamentos.php' => 'Lançamentos', 'cartoes.php' => 'Cartões'],
    ['bancos.php' => 'Bancos', 'poupancas.php' => 'Poupanças', 'simulador.php' => 'Simulador', 'dashboards.php' => 'Dashboards',
        'projetos.php' => 'Projetos de compra', 'inventario.php' => 'Inventário', 'categorias.php' => 'Categorias', 'ajustes.php' => 'Ajustes'],
];

function linksDoMenu(array $paginas, string $ativo): void
{
    foreach ($paginas as $pagina => $nome) {
        echo '<a href="' . $pagina . '"' . ($pagina === $ativo ? ' aria-current="page"' : '') . '>' . $nome . '</a>';
    }
}

function cabecalho(string $titulo, ?array $usuario = null, string $ativo = ''): void
{
    $versao = (string) max(@filemtime(RAIZ . '/public/assets/estilo.css'), @filemtime(RAIZ . '/public/assets/app.js'));
    ?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> | MiDinero</title>
<link rel="icon" href="assets/icone.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/estilo.css?v=<?= e($versao) ?>">
<script src="assets/app.js?v=<?= e($versao) ?>" defer></script>
</head>
<body class="<?= $usuario ? 'com-menu' : 'sem-menu' ?>">
<?php if ($usuario): ?>
<header class="topo">
    <a class="marca" href="index.php">MiDinero</a>
    <nav class="menu" aria-label="Principal">
        <?php linksDoMenu(MENU[0], $ativo) ?>
        <button type="button" class="menu-abrir<?= isset(MENU[1][$ativo]) ? ' atual' : '' ?>" aria-expanded="false" aria-controls="menu-mais">Mais</button>
        <div class="menu-mais" id="menu-mais"><?php linksDoMenu(MENU[1], $ativo) ?></div>
    </nav>
    <form method="post" action="sair.php"><?= campoCsrf() ?><button class="link">Sair</button></form>
</header>
<?php endif ?>
<main>
<?php if (!$usuario): ?><p class="marca marca-grande">MiDinero</p><?php endif ?>
<?php mostrarAvisos();
}

function mostrarAvisos(): void
{
    foreach ($_SESSION['avisos'] ?? [] as [$tipo, $texto]) {
        echo '<p class="aviso aviso-' . e($tipo) . '" role="' . ($tipo === 'erro' ? 'alert' : 'status') . '">' . e($texto) . '</p>';
    }
    unset($_SESSION['avisos']);
}

/** Erros de um formulário, mostrados no topo dele. */
function mostrarErros(array $erros): void
{
    if ($erros) {
        echo '<div class="aviso aviso-erro" role="alert"><ul>';
        foreach ($erros as $erro) {
            echo '<li>' . e($erro) . '</li>';
        }
        echo '</ul></div>';
    }
}

function rodape(): void
{
    if (emailsLocaisDisponiveis()) {
        echo '<p class="nota-local">Modo de teste: os e-mails não são enviados. <a href="emails-locais.php">Ver e-mails guardados</a></p>';
    }
    echo "</main>\n</body>\n</html>";
}

function paginaDeErro(int $codigo, string $titulo, string $texto): void
{
    http_response_code($codigo);
    cabecalho($titulo);
    echo '<h1>' . e($titulo) . '</h1><p>' . e($texto) . '</p><p><a href="index.php">Ir para o início</a></p>';
    rodape();
    exit;
}

function naoEncontrado(): void
{
    paginaDeErro(404, 'Não encontrado', 'Este registro não existe ou foi excluído.');
}

function opcoes(array $itens, $escolhido): string
{
    $html = '';
    foreach ($itens as $valor => $texto) {
        $html .= '<option value="' . e($valor) . '"' . ((string) $valor === (string) $escolhido ? ' selected' : '') . '>' . e($texto) . '</option>';
    }
    return $html;
}

function prazo(array $c): string
{
    if ($c['pago_em']) {
        return 'Paga em ' . dataBr($c['pago_em']) . ', ' . $c['banco_pago'];
    }
    $dias = diasAteVencer($c['vencimento']);
    if ($dias < 0) {
        return 'Atrasada em ' . plural(-$dias, 'dia', 'dias');
    }
    return $dias === 0 ? 'Vence hoje' : ($dias === 1 ? 'Vence amanhã' : "Vence em $dias dias");
}

/** Lista de cobranças em forma de boletos. */
function listaDeBoletos(array $cobrancas): void
{
    echo '<ul class="boletos">';
    foreach ($cobrancas as $c) {
        $venc = new DateTimeImmutable($c['vencimento']);
        $dias = diasAteVencer($c['vencimento']);
        $nota = $c['nota'] ?? ($c['valor_variavel'] ? 'estimado' : '');
        $estado = $c['pago_em'] ? 'paga' : ($dias < 0 ? 'atrasada' : ($dias <= 3 ? 'aberta perto' : 'aberta'));
        ?>
        <li class="boleto <?= $estado ?>">
            <a class="boleto-link" href="<?= e($c['link'] ?? 'cobranca.php?id=' . $c['id']) ?>">
                <span class="dia"><b><?= $venc->format('d') ?></b> <?= mb_substr(MESES[(int) $venc->format('n')], 0, 3) ?></span>
                <span class="quem"><b><?= e(primeiraMaiuscula($c['nome'])) ?></b>
                    <span><?= e(prazo($c)) ?></span></span>
                <span class="quanto"><?= dinheiro($c['valor_pago'] ?? $c['valor']) ?>
                    <?php if ($nota && !$c['pago_em']): ?><small><?= e($nota) ?></small><?php endif ?></span>
                <span class="acao"><?= $c['pago_em'] ? 'Pago' : e($c['acao'] ?? 'Pagar') ?></span>
            </a>
        </li>
        <?php
    }
    echo '</ul>';
}

/** Campo "Avisar em [5] dias". É de texto para a rolagem do mouse não mudar o número. */
function campoDiasDeAviso($dias): void
{
    ?>
        <label class="na-frase"><span>Avisar em</span> <input name="dias_antecedencia" inputmode="numeric" pattern="[0-9]{1,2}" maxlength="2" value="<?= e($dias) ?>" title="De 0 a 30" autocomplete="off"> <span>dias</span>
            <small>Contados antes do vencimento. Depois do primeiro aviso, chega um por dia até você pagar.</small></label>
    <?php
}

/** Lê o campo acima. Vazio usa a sugestão. Null se não for um número de 0 a 30. */
function lerDiasDeAviso(): ?int
{
    $dias = campo('dias_antecedencia') === '' ? (string) DIAS_DE_AVISO : campo('dias_antecedencia');
    return ctype_digit($dias) && (int) $dias <= 30 ? (int) $dias : null;
}

/** Opções separadas em grupos: ['Bancos' => ['b1' => 'Itaú'], ...] */
function opcoesEmGrupos(array $grupos, string $escolhido): string
{
    $html = '';
    foreach ($grupos as $nome => $itens) {
        $html .= count($grupos) > 1 ? '<optgroup label="' . e($nome) . '">' . opcoes($itens, $escolhido) . '</optgroup>' : opcoes($itens, $escolhido);
    }
    return $html;
}
