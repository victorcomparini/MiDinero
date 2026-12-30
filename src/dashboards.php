<?php
// Dashboards montados pelo usuário. Cada bloco combina um dado, um período, categorias e um gráfico.
declare(strict_types=1);

const MAX_DASHBOARDS = 12;
const MAX_BLOCOS = 20;
const DADOS_BLOCO = ['gastos' => 'Quanto gastei', 'ganhos' => 'Quanto ganhei', 'comparacao' => 'Quanto entrou e quanto saiu'];
const PERIODOS_BLOCO = ['este_mes' => 'Este mês', 'mes_passado' => 'Mês passado', '3_meses' => 'Últimos 3 meses', '6_meses' => 'Últimos 6 meses',
    '12_meses' => 'Últimos 12 meses', 'este_ano' => 'Este ano', 'ano_passado' => 'Ano passado'];
const GRAFICOS_BLOCO = ['numero' => 'Só o total', 'categorias' => 'Barras por categoria', 'colunas' => 'Colunas por mês', 'linha' => 'Linha por mês'];
const PERIODOS_DE_UM_MES = ['este_mes', 'mes_passado'];
const SERIE_GASTOS = ['nome' => 'Saiu', 'classe' => 'saiu'];
const SERIE_GANHOS = ['nome' => 'Entrou', 'classe' => 'entrou'];

function dashboardsDe(int $usuarioId): array
{
    return buscarTodos('SELECT * FROM dashboards WHERE usuario_id = ? ORDER BY id', [$usuarioId]);
}

function buscarDashboard(int $usuarioId, int $id): ?array
{
    return buscarUm('SELECT * FROM dashboards WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
}

/** Blocos na ordem da tela, cada um com a lista de categorias escolhidas (vazia = todas). */
function blocosDe(int $usuarioId, int $dashboardId): array
{
    $blocos = buscarTodos('SELECT * FROM dashboard_blocos WHERE dashboard_id = ? AND usuario_id = ? ORDER BY posicao, id', [$dashboardId, $usuarioId]);
    $escolhidas = buscarTodos('SELECT c.bloco_id, k.id, k.nome FROM dashboard_bloco_categorias c JOIN categorias k ON k.id = c.categoria_id
        JOIN dashboard_blocos b ON b.id = c.bloco_id WHERE b.dashboard_id = ? AND c.usuario_id = ? ORDER BY k.nome', [$dashboardId, $usuarioId]);
    foreach ($blocos as &$bloco) {
        $bloco['categorias'] = [];
        foreach ($escolhidas as $k) {
            if ($k['bloco_id'] === $bloco['id']) {
                $bloco['categorias'][(int) $k['id']] = $k['nome'];
            }
        }
    }
    return $blocos;
}

/**
 * Cria o dashboard. Com uma categoria de despesa, já vem com três blocos sobre ela.
 */
function criarDashboard(int $usuarioId, string $nome, ?int $categoriaId): int
{
    return transacao(function () use ($usuarioId, $nome, $categoriaId): int {
        $id = gravarLinha('dashboards', $usuarioId, 0, ['nome' => $nome]);
        if ($categoriaId) {
            foreach ([['este_mes', 'numero'], ['este_ano', 'numero'], ['6_meses', 'colunas']] as [$periodo, $grafico]) {
                gravarBloco($usuarioId, $id, 0, ['titulo' => '', 'dado' => 'gastos', 'periodo' => $periodo, 'grafico' => $grafico], [$categoriaId]);
            }
        }
        return $id;
    });
}

/** Grava o bloco e suas categorias. Chame dentro de uma transação. */
function gravarBloco(int $usuarioId, int $dashboardId, int $id, array $d, array $categorias): int
{
    if (!$id) {
        $ultima = buscarUm('SELECT COALESCE(MAX(posicao), 0) AS p FROM dashboard_blocos WHERE dashboard_id = ? AND usuario_id = ?', [$dashboardId, $usuarioId]);
        $d += ['dashboard_id' => $dashboardId, 'posicao' => (int) $ultima['p'] + 1];
    }
    $id = gravarLinha('dashboard_blocos', $usuarioId, $id, $d);
    executar('DELETE FROM dashboard_bloco_categorias WHERE bloco_id = ? AND usuario_id = ?', [$id, $usuarioId]);
    foreach ($categorias as $categoria) {
        executar('INSERT INTO dashboard_bloco_categorias (bloco_id, categoria_id, usuario_id) VALUES (?, ?, ?)', [$id, $categoria, $usuarioId]);
    }
    return $id;
}

/** Troca o bloco de lugar com o vizinho de cima (-1) ou de baixo (1). */
function moverBloco(int $usuarioId, int $dashboardId, int $id, int $passo): void
{
    transacao(function () use ($usuarioId, $dashboardId, $id, $passo): void {
        $ordem = array_column(blocosDe($usuarioId, $dashboardId), 'id');
        $de = array_search($id, array_map('intval', $ordem), true);
        if ($de === false || !isset($ordem[$de + $passo])) {
            return;
        }
        [$ordem[$de], $ordem[$de + $passo]] = [$ordem[$de + $passo], $ordem[$de]];
        foreach ($ordem as $posicao => $bloco) {
            executar('UPDATE dashboard_blocos SET posicao = ? WHERE id = ? AND usuario_id = ?', [$posicao + 1, $bloco, $usuarioId]);
        }
    });
}

/** Primeiro mês e quantidade de meses do período. */
function mesesDoPeriodo(string $periodo): array
{
    $mes = mesAtual();
    $janeiro = $mes->setDate((int) $mes->format('Y'), 1, 1);
    switch ($periodo) {
        case 'mes_passado':
            return [$mes->modify('-1 month'), 1];
        case '3_meses':
            return [$mes->modify('-2 months'), 3];
        case '6_meses':
            return [$mes->modify('-5 months'), 6];
        case '12_meses':
            return [$mes->modify('-11 months'), 12];
        case 'este_ano':
            return [$janeiro, (int) $mes->format('n')];
        case 'ano_passado':
            return [$janeiro->modify('-1 year'), 12];
        default:
            return [$mes, 1];
    }
}

/** Soma de despesas ou entradas por mês e categoria, já filtrada. */
function somasDoPeriodo(int $usuarioId, string $tabela, array $categorias, DateTimeImmutable $de, int $meses): array
{
    $ate = $de->modify('+' . ($meses - 1) . ' months')->modify('last day of this month');
    $ate = min($ate, hoje()); // Entrada futura ainda não é ganho.
    $sql = "SELECT DATE_FORMAT(x.data, '%Y-%m') AS mes, k.id, k.nome, SUM(x.valor) AS total FROM $tabela x JOIN categorias k ON k.id = x.categoria_id
        WHERE x.usuario_id = ? AND x.data BETWEEN ? AND ?";
    $valores = [$usuarioId, $de->format('Y-m-d'), $ate->format('Y-m-d')];
    if ($categorias) {
        $sql .= ' AND x.categoria_id IN (' . implode(', ', array_fill(0, count($categorias), '?')) . ')';
        $valores = array_merge($valores, $categorias);
    }
    return buscarTodos("$sql GROUP BY mes, k.id, k.nome", $valores);
}

/** Calcula tudo o que o bloco precisa mostrar. */
function calcularBloco(int $usuarioId, array $bloco): array
{
    [$de, $quantos] = mesesDoPeriodo($bloco['periodo']);
    $fontes = ['gastos' => ['despesas'], 'ganhos' => ['entradas'], 'comparacao' => ['entradas', 'despesas']][$bloco['dado']];
    $pontos = [];
    for ($i = 0; $i < $quantos; $i++) {
        $mes = $de->modify("+$i months");
        $pontos[$mes->format('Y-m')] = ['rotulo' => mb_substr(MESES[(int) $mes->format('n')], 0, 3),
            'titulo' => primeiraMaiuscula(mesPorExtenso($mes)), 'valores' => array_fill(0, count($fontes), 0.0)];
    }
    $totais = array_fill(0, count($fontes), 0.0);
    $porCategoria = [];
    foreach ($fontes as $s => $tabela) {
        $filtro = $bloco['dado'] === 'comparacao' ? [] : array_keys($bloco['categorias']);
        foreach (somasDoPeriodo($usuarioId, $tabela, $filtro, $de, $quantos) as $linha) {
            $pontos[$linha['mes']]['valores'][$s] += (float) $linha['total'];
            $totais[$s] += (float) $linha['total'];
            $porCategoria[$linha['id']] ??= ['id' => (int) $linha['id'], 'nome' => $linha['nome'], 'total' => 0.0];
            $porCategoria[$linha['id']]['total'] += (float) $linha['total'];
        }
    }
    usort($porCategoria, fn (array $a, array $b): int => $b['total'] <=> $a['total']);
    return ['de' => $de, 'ate' => $de->modify('+' . ($quantos - 1) . ' months')->modify('last day of this month'),
        'pontos' => array_values($pontos), 'totais' => $totais, 'categorias' => $porCategoria];
}

/** "Gastos com Mercado e Lazer" ou "Entrou e saiu". */
function assuntoDoBloco(array $bloco): string
{
    if ($bloco['dado'] === 'comparacao') {
        return 'Entrou e saiu';
    }
    $nomes = array_values($bloco['categorias']);
    $inicio = $bloco['dado'] === 'gastos' ? 'Gastos' : 'Ganhos';
    if (!$nomes) {
        return $inicio;
    }
    if (count($nomes) > 3) {
        return $inicio . ' em ' . count($nomes) . ' categorias';
    }
    $ultimo = array_pop($nomes);
    return $inicio . ' com ' . ($nomes ? implode(', ', $nomes) . ' e ' : '') . $ultimo;
}

function tituloDoBloco(array $bloco): string
{
    return $bloco['titulo'] !== '' ? $bloco['titulo'] : assuntoDoBloco($bloco);
}

/** Desenha o bloco inteiro, com título. */
function mostrarBloco(int $usuarioId, array $bloco): void
{
    $c = calcularBloco($usuarioId, $bloco);
    $periodo = PERIODOS_BLOCO[$bloco['periodo']];
    $nota = $bloco['titulo'] !== '' ? assuntoDoBloco($bloco) . ', ' . mb_strtolower($periodo) : $periodo;
    $series = ['gastos' => [SERIE_GASTOS], 'ganhos' => [SERIE_GANHOS], 'comparacao' => [SERIE_GANHOS, SERIE_GASTOS]][$bloco['dado']];
    echo '<section class="bloco' . ($bloco['grafico'] === 'numero' && $bloco['dado'] !== 'comparacao' ? ' meio' : '') . '">';
    echo '<h2>' . e(tituloDoBloco($bloco)) . '</h2><p class="nota">' . e($nota) . '</p>';
    if ($bloco['grafico'] === 'numero') {
        if ($bloco['dado'] === 'comparacao') {
            echo '<dl class="dados">';
            foreach (['Entrou' => $c['totais'][0], 'Saiu' => $c['totais'][1], 'Sobrou' => $c['totais'][0] - $c['totais'][1]] as $nome => $valor) {
                echo '<div><dt>' . $nome . '</dt><dd>' . dinheiro($valor) . '</dd></div>';
            }
            echo '</dl>';
        } else {
            echo '<p class="total">' . dinheiro($c['totais'][0]) . '</p>';
        }
    } elseif (array_sum($c['totais']) <= 0) {
        echo '<p>Nenhum valor neste período.</p>';
    } elseif ($bloco['grafico'] === 'categorias') {
        $link = fn (array $k): string => 'lancamentos.php?' . http_build_query(['de' => $c['de']->format('Y-m-d'), 'ate' => $c['ate']->format('Y-m-d'), 'categoria' => $k['id']]);
        graficoBarras(array_map(fn (array $k): array => $k + ['link' => $link($k)], $c['categorias']), $series[0]['classe']);
    } else {
        echo '<div class="grafico">';
        $bloco['grafico'] === 'linha' ? graficoLinhas($c['pontos'], $series) : graficoColunas($c['pontos'], $series);
        tabelaDeValores(array_merge(['Mês'], array_column($series, 'nome')),
            array_map(fn (array $p): array => array_merge([$p['titulo']], $p['valores']), array_reverse($c['pontos'])));
        echo '</div>';
    }
    echo '</section>';
}

/** Links para o início e para cada dashboard. */
function abasDeDashboards(int $usuarioId, int $ativo = 0): void
{
    $abas = dashboardsDe($usuarioId);
    echo '<nav class="abas" aria-label="Dashboards"><a href="index.php"' . ($ativo ? '' : ' aria-current="page"') . '>Resumo</a>';
    foreach ($abas as $d) {
        echo '<a href="dashboard.php?id=' . (int) $d['id'] . '"' . ((int) $d['id'] === $ativo ? ' aria-current="page"' : '') . '>' . e($d['nome']) . '</a>';
    }
    echo count($abas) < MAX_DASHBOARDS ? '<a class="nova" href="dashboard-editar.php">Criar dashboard</a></nav>' : '</nav>';
}
