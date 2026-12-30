<?php
// Despesas, entradas e transferências entre bancos.
// O pagamento de fatura também aparece na lista, mas não soma como gasto: as compras já somaram.
declare(strict_types=1);

const FORMAS = ['pix' => 'Pix', 'debito' => 'Débito', 'boleto' => 'Boleto', 'dinheiro' => 'Dinheiro', 'transferencia' => 'Transferência', 'credito' => 'Crédito'];
// Crédito não se escolhe: vem de pagar com um cartão.
const FORMAS_BANCO = ['pix' => 'Pix', 'debito' => 'Débito', 'boleto' => 'Boleto', 'dinheiro' => 'Dinheiro', 'transferencia' => 'Transferência'];
const TIPOS_LANCAMENTO = ['despesa' => 'Despesa', 'entrada' => 'Entrada', 'transferencia' => 'Transferência'];
const TABELAS_LANCAMENTO = ['despesa' => 'despesas', 'entrada' => 'entradas', 'transferencia' => 'transferencias'];

function buscarLancamento(int $usuarioId, string $tipo, int $id): ?array
{
    return buscarUm('SELECT * FROM ' . TABELAS_LANCAMENTO[$tipo] . ' WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
}

/** Lê e confere o formulário. Devolve [valores para gravar, erros]. */
function lerLancamento(string $tipo, array $bancos, array $categorias, array $meios = []): array
{
    $erros = [];
    $data = lerData(campo('data'));
    $d = ['valor' => lerDinheiro(campo('valor')), 'data' => $data ? $data->format('Y-m-d') : ''];
    if ($d['valor'] === null || (float) $d['valor'] <= 0) {
        $erros[] = 'Informe o valor, como 5,00.';
    }
    if ($tipo === 'entrada' ? !$data || $data > limiteFuturo()->modify('last day of this month') : !$data || $data > hoje()) {
        $erros[] = 'Informe a data. ' . ($tipo === 'entrada' ? 'Ela pode ser de até ' . MESES_A_FRENTE . ' meses à frente.' : 'Ela não pode ser futura.');
    }
    if ($tipo === 'transferencia') {
        $d += ['origem_id' => idDe($_POST, 'origem_id'), 'destino_id' => idDe($_POST, 'destino_id'), 'descricao' => campo('descricao')];
        if (!isset($bancos[$d['origem_id']], $bancos[$d['destino_id']])) {
            $erros[] = 'Escolha de qual banco o dinheiro sai e em qual entra.';
        } elseif ($d['origem_id'] === $d['destino_id']) {
            $erros[] = 'O dinheiro precisa sair de um banco e entrar em outro.';
        }
        if (!tamanhoEntre($d['descricao'], 0, 120)) {
            $erros[] = 'A descrição pode ter até 120 letras.';
        }
        return [$d, $erros];
    }
    $d['categoria_id'] = idDe($_POST, 'categoria_id');
    if (!isset($categorias[$d['categoria_id']])) {
        $erros[] = 'Escolha uma categoria.';
    }
    if ($tipo === 'despesa') {
        [$d['conta_bancaria_id'], $d['cartao_id']] = lerMeio(campo('meio'), $meios) ?? [null, null];
        if (!$d['conta_bancaria_id'] && !$d['cartao_id']) {
            $erros[] = 'Escolha de onde o dinheiro sai.';
        }
        // Sem descrição, a despesa leva o nome da categoria: assim dá para lançar só com valor e categoria.
        $d['descricao'] = campo('descricao') ?: ($categorias[$d['categoria_id']] ?? '');
        $d['forma'] = $d['cartao_id'] ? 'credito' : (isset(FORMAS_BANCO[campo('forma')]) ? campo('forma') : null);
        $d['parcelas'] = $d['cartao_id'] && campo('parcelas') !== '' ? idDe($_POST, 'parcelas') : 1;
        $primeira = $d['cartao_id'] ? lerData(campo('primeira_fatura')) : null;
        $d['primeira_fatura'] = $primeira ? $primeira->modify('first day of this month')->format('Y-m-d') : null;
        if ($d['parcelas'] < 1 || $d['parcelas'] > MAX_PARCELAS) {
            $erros[] = 'As parcelas vão de 1 a ' . MAX_PARCELAS . '.';
        } elseif ($d['valor'] !== null && (float) $d['valor'] > 0 && (float) $d['valor'] * 100 < $d['parcelas']) {
            $erros[] = 'O valor é pequeno demais para tantas parcelas.';
        }
        if (!tamanhoEntre($d['descricao'], 0, 120)) {
            $erros[] = 'A descrição pode ter até 120 letras.';
        }
    } else {
        $d['conta_bancaria_id'] = idDe($_POST, 'conta_bancaria_id');
        if (!isset($bancos[$d['conta_bancaria_id']])) {
            $erros[] = 'Escolha um banco.';
        }
        $d['origem'] = campo('origem');
        $d['motivo'] = campo('motivo');
        if (!tamanhoEntre($d['origem'], 1, 80)) {
            $erros[] = 'Informe de quem veio o dinheiro, com até 80 letras.';
        }
        if (!tamanhoEntre($d['motivo'], 0, 120)) {
            $erros[] = 'O motivo pode ter até 120 letras.';
        }
    }
    return [$d, $erros];
}

/** Insere ou altera e devolve o id. Os nomes das colunas vêm sempre do código, nunca do navegador. */
function gravarLinha(string $tabela, int $usuarioId, int $id, array $d): int
{
    $colunas = array_keys($d);
    if ($id) {
        executar("UPDATE $tabela SET " . implode(' = ?, ', $colunas) . ' = ? WHERE id = ? AND usuario_id = ?',
            array_merge(array_values($d), [$id, $usuarioId]));
        return $id;
    }
    executar("INSERT INTO $tabela (" . implode(', ', $colunas) . ', usuario_id) VALUES (' . str_repeat('?, ', count($d)) . '?)',
        array_merge(array_values($d), [$usuarioId]));
    return ultimoId();
}

/** Grava a despesa e, se for no cartão, as parcelas. Chame dentro de uma transação. */
function gravarDespesa(int $usuarioId, int $id, array $d): int
{
    $id = gravarLinha('despesas', $usuarioId, $id, $d);
    distribuirParcelas($usuarioId, $id, $d);
    return $id;
}

/** Lança FaturaPaga se a compra mexer em fatura já paga. */
function salvarLancamento(int $usuarioId, string $tipo, int $id, array $d): int
{
    return transacao(fn (): int => $tipo === 'despesa'
        ? gravarDespesa($usuarioId, $id, $d)
        : gravarLinha(TABELAS_LANCAMENTO[$tipo], $usuarioId, $id, $d));
}

function excluirLancamento(int $usuarioId, string $tipo, int $id): void
{
    if ($tipo === 'despesa' && compraTemFaturaPaga($usuarioId, $id)) {
        throw new FaturaPaga('Esta compra tem parcela em fatura já paga. Desfaça primeiro o pagamento da fatura.');
    }
    transacao(function () use ($usuarioId, $tipo, $id): void {
        if ($tipo === 'despesa') {
            // Se era a compra de um projeto, ele volta a ficar em aberto.
            executar('UPDATE projetos SET despesa_id = NULL WHERE despesa_id = ? AND usuario_id = ?', [$id, $usuarioId]);
        }
        executar('DELETE FROM ' . TABELAS_LANCAMENTO[$tipo] . ' WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
        if ($tipo === 'entrada') {
            // Se era a última de uma repetição, a repetição acaba.
            executar('DELETE FROM entradas_recorrentes WHERE usuario_id = ? AND id NOT IN (SELECT recorrente_id FROM entradas WHERE usuario_id = ? AND recorrente_id IS NOT NULL)', [$usuarioId, $usuarioId]);
        }
    });
}

/** Banco da última despesa paga por banco, para já vir escolhido. */
function ultimoBanco(int $usuarioId): string
{
    $ultima = buscarUm('SELECT conta_bancaria_id FROM despesas WHERE usuario_id = ? AND conta_bancaria_id IS NOT NULL ORDER BY id DESC LIMIT 1', [$usuarioId]);
    return (string) ($ultima['conta_bancaria_id'] ?? '');
}

/**
 * Monta a consulta que junta os lançamentos conforme o filtro.
 * Filtro: de, ate, tipo, categoria, banco, cartao, forma (vazios são ignorados).
 */
function sqlLancamentos(int $usuarioId, array $f): array
{
    $partes = [];
    $valores = [];
    $periodo = 'x.usuario_id = ? AND x.data BETWEEN ? AND ?';
    $quer = fn (string $tipo): bool => !$f['tipo'] || $f['tipo'] === $tipo;

    if ($quer('despesa')) {
        $sql = "SELECT 'despesa' AS tipo, x.id, x.data, x.descricao AS texto, x.valor, x.forma, x.cobranca_id, k.nome AS categoria, k.cor, COALESCE(b.nome, c.nome) AS banco, NULL AS destino, x.parcelas
            FROM despesas x JOIN categorias k ON k.id = x.categoria_id LEFT JOIN contas_bancarias b ON b.id = x.conta_bancaria_id
            LEFT JOIN cartoes c ON c.id = x.cartao_id WHERE $periodo";
        array_push($valores, $usuarioId, $f['de'], $f['ate']);
        foreach (['categoria' => 'x.categoria_id', 'banco' => 'x.conta_bancaria_id', 'cartao' => 'x.cartao_id', 'forma' => 'x.forma'] as $chave => $coluna) {
            if ($f[$chave]) {
                $sql .= " AND $coluna = ?";
                $valores[] = $f[$chave];
            }
        }
        $partes[] = $sql;
    }
    if ($quer('entrada') && !$f['forma'] && !$f['cartao']) {
        $sql = "SELECT 'entrada' AS tipo, x.id, x.data, IF(x.motivo = '', x.origem, CONCAT(x.origem, ', ', x.motivo)) AS texto, x.valor, NULL AS forma, NULL AS cobranca_id,
            k.nome AS categoria, k.cor, b.nome AS banco, IF(x.recorrente_id IS NULL, NULL, 'mensal') AS destino, 1 AS parcelas
            FROM entradas x JOIN categorias k ON k.id = x.categoria_id JOIN contas_bancarias b ON b.id = x.conta_bancaria_id WHERE $periodo";
        array_push($valores, $usuarioId, $f['de'], $f['ate']);
        foreach (['categoria' => 'x.categoria_id', 'banco' => 'x.conta_bancaria_id'] as $chave => $coluna) {
            if ($f[$chave]) {
                $sql .= " AND $coluna = ?";
                $valores[] = $f[$chave];
            }
        }
        $partes[] = $sql;
    }
    if ($quer('transferencia') && !$f['forma'] && !$f['categoria'] && !$f['cartao']) {
        $sql = "SELECT 'transferencia' AS tipo, x.id, x.data, x.descricao AS texto, x.valor, NULL AS forma, NULL AS cobranca_id, NULL AS categoria, NULL AS cor, b.nome AS banco, t.nome AS destino, 1 AS parcelas
            FROM transferencias x JOIN contas_bancarias b ON b.id = x.origem_id JOIN contas_bancarias t ON t.id = x.destino_id WHERE $periodo";
        array_push($valores, $usuarioId, $f['de'], $f['ate']);
        if ($f['banco']) {
            $sql .= ' AND ? IN (x.origem_id, x.destino_id)';
            $valores[] = $f['banco'];
        }
        $partes[] = $sql;
    }
    if ($quer('fatura') && !$f['forma'] && !$f['categoria']) {
        $sql = "SELECT 'fatura' AS tipo, x.id, x.pago_em AS data, CONCAT('Fatura do ', c.nome) AS texto, x.valor_pago AS valor, NULL AS forma, NULL AS cobranca_id,
            NULL AS categoria, NULL AS cor, b.nome AS banco, NULL AS destino, 1 AS parcelas
            FROM faturas x JOIN cartoes c ON c.id = x.cartao_id JOIN contas_bancarias b ON b.id = x.conta_bancaria_id
            WHERE x.usuario_id = ? AND x.pago_em BETWEEN ? AND ?";
        array_push($valores, $usuarioId, $f['de'], $f['ate']);
        foreach (['banco' => 'x.conta_bancaria_id', 'cartao' => 'x.cartao_id'] as $chave => $coluna) {
            if ($f[$chave]) {
                $sql .= " AND $coluna = ?";
                $valores[] = $f[$chave];
            }
        }
        $partes[] = $sql;
    }
    if ($quer('poupanca') && !$f['forma'] && !$f['categoria'] && !$f['cartao']) {
        $sql = "SELECT 'poupanca' AS tipo, x.poupanca_id AS id, x.data, CONCAT(IF(x.tipo = 'deposito', 'Guardado em ', 'Resgatado de '), p.nome) AS texto, x.valor,
            NULL AS forma, NULL AS cobranca_id, NULL AS categoria, NULL AS cor, b.nome AS banco, x.tipo AS destino, 1 AS parcelas
            FROM poupanca_movimentos x JOIN poupancas p ON p.id = x.poupanca_id JOIN contas_bancarias b ON b.id = x.conta_bancaria_id WHERE $periodo";
        array_push($valores, $usuarioId, $f['de'], $f['ate']);
        if ($f['banco']) {
            $sql .= ' AND x.conta_bancaria_id = ?';
            $valores[] = $f['banco'];
        }
        $partes[] = $sql;
    }
    return [implode(' UNION ALL ', $partes), $valores];
}

function listarLancamentos(int $usuarioId, array $filtro, int $pagina, int $porPagina): array
{
    [$sql, $valores] = sqlLancamentos($usuarioId, $filtro);
    if ($sql === '') {
        return [];
    }
    return buscarTodos("$sql ORDER BY data DESC, tipo, id DESC LIMIT " . $porPagina . ' OFFSET ' . ($pagina - 1) * $porPagina, $valores);
}

/** Quantos lançamentos o filtro acha e quanto somam. Transferência, poupança e pagamento de fatura não são gasto nem ganho. Entrada futura fica à parte. */
function resumirLancamentos(int $usuarioId, array $filtro): array
{
    [$sql, $valores] = sqlLancamentos($usuarioId, $filtro);
    $resumo = $sql === '' ? [] : buscarUm("SELECT COUNT(*) AS quantos, SUM(IF(tipo = 'entrada' AND data <= ?, valor, 0)) AS entrou, SUM(IF(tipo = 'entrada' AND data > ?, valor, 0)) AS vai_entrar,
        SUM(IF(tipo = 'despesa', valor, 0)) AS saiu FROM ($sql) AS todos", array_merge([hoje()->format('Y-m-d'), hoje()->format('Y-m-d')], $valores));
    return ['quantos' => (int) ($resumo['quantos'] ?? 0), 'entrou' => $resumo['entrou'] ?? 0, 'vai_entrar' => $resumo['vai_entrar'] ?? 0, 'saiu' => $resumo['saiu'] ?? 0];
}

/** Gastos do mês por categoria, do maior para o menor. */
function gastosPorCategoria(int $usuarioId, DateTimeImmutable $mes): array
{
    return buscarTodos('SELECT k.id, k.nome, k.cor, SUM(d.valor) AS total FROM despesas d JOIN categorias k ON k.id = d.categoria_id
        WHERE d.usuario_id = ? AND d.data BETWEEN ? AND ? GROUP BY k.id, k.nome, k.cor ORDER BY total DESC, k.nome',
        [$usuarioId, $mes->format('Y-m-d'), $mes->modify('last day of this month')->format('Y-m-d')]);
}

/** Quanto entrou e quanto saiu em cada um dos últimos meses, incluindo o atual. */
function movimentoPorMes(int $usuarioId, int $quantos): array
{
    $meses = [];
    for ($i = $quantos - 1; $i >= 0; $i--) {
        $mes = mesAtual()->modify("-$i months");
        $meses[$mes->format('Y-m')] = ['mes' => $mes, 'entrou' => 0.0, 'saiu' => 0.0];
    }
    $desde = array_key_first($meses) . '-01';
    foreach (['entradas' => 'entrou', 'despesas' => 'saiu'] as $tabela => $campo) {
        $linhas = buscarTodos("SELECT DATE_FORMAT(data, '%Y-%m') AS mes, SUM(valor) AS total FROM $tabela
            WHERE usuario_id = ? AND data BETWEEN ? AND ? GROUP BY mes", [$usuarioId, $desde, hoje()->format('Y-m-d')]);
        foreach ($linhas as $linha) {
            if (isset($meses[$linha['mes']])) {
                $meses[$linha['mes']][$campo] = (float) $linha['total'];
            }
        }
    }
    return array_values($meses);
}
