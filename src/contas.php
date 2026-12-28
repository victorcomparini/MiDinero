<?php
declare(strict_types=1);

/** Conta com dia 29, 30 ou 31 vence no último dia dos meses mais curtos. */
function vencimentoNoMes(DateTimeImmutable $mes, int $dia): DateTimeImmutable
{
    return $mes->setDate((int) $mes->format('Y'), (int) $mes->format('n'), min($dia, (int) $mes->format('t')));
}

function mesAtual(): DateTimeImmutable
{
    return hoje()->modify('first day of this month');
}

/** Cria as cobranças que faltam até o mês que vem, uma por conta e por mês. */
function gerarCobrancas(int $usuarioId): void
{
    $ate = mesAtual()->modify('+1 month');
    $contas = buscarTodos(
        'SELECT m.id, m.valor, m.dia_vencimento, m.primeiro_mes, MAX(c.competencia) AS ultima
         FROM contas_mensais m LEFT JOIN cobrancas c ON c.conta_mensal_id = m.id
         WHERE m.usuario_id = ? AND m.excluida_em IS NULL
         GROUP BY m.id, m.valor, m.dia_vencimento, m.primeiro_mes',
        [$usuarioId]
    );
    foreach ($contas as $conta) {
        $mes = $conta['ultima']
            ? (new DateTimeImmutable($conta['ultima']))->modify('+1 month')
            : new DateTimeImmutable($conta['primeiro_mes']);
        for (; $mes <= $ate; $mes = $mes->modify('+1 month')) {
            executar(
                'INSERT INTO cobrancas (usuario_id, conta_mensal_id, competencia, vencimento, valor)
                 VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id',
                [$usuarioId, $conta['id'], $mes->format('Y-m-d'),
                 vencimentoNoMes($mes, (int) $conta['dia_vencimento'])->format('Y-m-d'), $conta['valor']]
            );
        }
    }
}

function buscarContaMensal(int $usuarioId, int $id): ?array
{
    return buscarUm('SELECT * FROM contas_mensais WHERE id = ? AND usuario_id = ? AND excluida_em IS NULL', [$id, $usuarioId]);
}

function salvarContaMensal(int $usuarioId, int $id, array $d): void
{
    transacao(function () use ($usuarioId, $id, $d): void {
        $valores = [$d['categoria_id'], $d['nome'], $d['genero'], $d['valor'], $d['valor_variavel'],
            $d['dia_vencimento'], $d['lembrete_ativo'], $d['dias_antecedencia']];
        if ($id === 0) {
            executar('INSERT INTO contas_mensais (categoria_id, nome, genero, valor, valor_variavel, dia_vencimento,
                      lembrete_ativo, dias_antecedencia, usuario_id, primeiro_mes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array_merge($valores, [$usuarioId, $d['primeiro_mes']]));
            return;
        }
        executar('UPDATE contas_mensais SET categoria_id = ?, nome = ?, genero = ?, valor = ?, valor_variavel = ?,
                  dia_vencimento = ?, lembrete_ativo = ?, dias_antecedencia = ? WHERE id = ? AND usuario_id = ?',
            array_merge($valores, [$id, $usuarioId]));
        // Atualiza o que está em aberto a partir deste mês. Pagas e atrasadas de meses anteriores não mudam.
        $abertas = buscarTodos('SELECT id, competencia FROM cobrancas WHERE conta_mensal_id = ? AND usuario_id = ?
                                AND pago_em IS NULL AND competencia >= ?', [$id, $usuarioId, mesAtual()->format('Y-m-d')]);
        foreach ($abertas as $c) {
            $vencimento = vencimentoNoMes(new DateTimeImmutable($c['competencia']), $d['dia_vencimento']);
            executar('UPDATE cobrancas SET valor = ?, vencimento = ? WHERE id = ?', [$d['valor'], $vencimento->format('Y-m-d'), $c['id']]);
        }
    });
}

/** Remove a conta e o que está em aberto. O histórico já pago continua. */
function excluirContaMensal(int $usuarioId, int $id): void
{
    transacao(function () use ($usuarioId, $id): void {
        executar('DELETE FROM cobrancas WHERE conta_mensal_id = ? AND usuario_id = ? AND pago_em IS NULL', [$id, $usuarioId]);
        $pagas = buscarUm('SELECT COUNT(*) AS n FROM cobrancas WHERE conta_mensal_id = ? AND usuario_id = ?', [$id, $usuarioId]);
        if ((int) $pagas['n'] > 0) {
            executar('UPDATE contas_mensais SET excluida_em = ? WHERE id = ? AND usuario_id = ?',
                [agora()->format('Y-m-d H:i:s'), $id, $usuarioId]);
        } else {
            executar('DELETE FROM contas_mensais WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
        }
    });
}

const SQL_COBRANCA = 'SELECT c.*, m.nome, m.genero, m.valor_variavel, m.lembrete_ativo, m.dias_antecedencia,
        m.categoria_id, k.nome AS categoria, k.cor, d.valor AS valor_pago, COALESCE(b.nome, t.nome) AS banco_pago
    FROM cobrancas c
    JOIN contas_mensais m ON m.id = c.conta_mensal_id
    JOIN categorias k ON k.id = m.categoria_id
    LEFT JOIN despesas d ON d.cobranca_id = c.id
    LEFT JOIN contas_bancarias b ON b.id = d.conta_bancaria_id
    LEFT JOIN cartoes t ON t.id = d.cartao_id ';

function buscarCobranca(int $usuarioId, int $id): ?array
{
    return buscarUm(SQL_COBRANCA . 'WHERE c.id = ? AND c.usuario_id = ?', [$id, $usuarioId]);
}

/** Cobranças do mês. No mês atual, inclui as atrasadas de meses anteriores. */
function cobrancasDoMes(int $usuarioId, DateTimeImmutable $mes): array
{
    $inicio = $mes->format('Y-m-d');
    $fim = $mes->modify('last day of this month')->format('Y-m-d');
    $atrasadas = $mes == mesAtual() ? 1 : 0;
    return buscarTodos(SQL_COBRANCA . 'WHERE c.usuario_id = ? AND (c.vencimento BETWEEN ? AND ?
        OR (? = 1 AND c.pago_em IS NULL AND c.vencimento < ?)) ORDER BY c.vencimento, m.nome',
        [$usuarioId, $inicio, $fim, $atrasadas, $inicio]);
}

/** Junta cobranças e faturas, em ordem de vencimento. */
function juntarContas(array $cobrancas, array $faturas): array
{
    $todas = array_merge($cobrancas, array_map('faturaComoConta', $faturas));
    usort($todas, fn (array $a, array $b): int => [$a['vencimento'], $a['nome']] <=> [$b['vencimento'], $b['nome']]);
    return $todas;
}

/** Contas mensais e faturas do mês. No mês atual, inclui as atrasadas de antes. */
function contasDoMes(int $usuarioId, DateTimeImmutable $mes): array
{
    $faturas = faturasEntre($usuarioId, $mes->format('Y-m-d'), $mes->modify('last day of this month')->format('Y-m-d'), false);
    if ($mes == mesAtual()) {
        $faturas = array_merge($faturas, faturasEntre($usuarioId, '2000-01-01', $mes->modify('-1 day')->format('Y-m-d'), true));
    }
    return juntarContas(cobrancasDoMes($usuarioId, $mes), $faturas);
}

/** Contas e faturas não pagas que já venceram ou vencem nos próximos 7 dias. */
function contasDaSemana(int $usuarioId): array
{
    $ate = hoje()->modify('+7 days')->format('Y-m-d');
    return juntarContas(
        buscarTodos(SQL_COBRANCA . 'WHERE c.usuario_id = ? AND c.pago_em IS NULL AND c.vencimento <= ?', [$usuarioId, $ate]),
        faturasEntre($usuarioId, '2000-01-01', $ate, true)
    );
}

function diasAteVencer(string $vencimento): int
{
    return (int) hoje()->diff(new DateTimeImmutable($vencimento))->format('%r%a');
}

/**
 * Marca como paga e gera a despesa. Devolve false se a cobrança já estava paga.
 * Com $cartaoId, a despesa vai para a fatura e $bancoId fica vazio.
 */
function pagarCobranca(int $usuarioId, int $id, ?int $bancoId, DateTimeImmutable $data, string $valor, ?string $forma = null, ?int $cartaoId = null): bool
{
    return transacao(function () use ($usuarioId, $id, $bancoId, $data, $valor, $forma, $cartaoId): bool {
        $marcou = executar('UPDATE cobrancas SET pago_em = ? WHERE id = ? AND usuario_id = ? AND pago_em IS NULL',
            [$data->format('Y-m-d'), $id, $usuarioId])->rowCount();
        if ($marcou === 0) {
            return false;
        }
        $c = buscarCobranca($usuarioId, $id);
        gravarDespesa($usuarioId, 0, ['categoria_id' => $c['categoria_id'], 'conta_bancaria_id' => $bancoId, 'cartao_id' => $cartaoId,
            'cobranca_id' => $id, 'descricao' => primeiraMaiuscula($c['nome']), 'valor' => $valor,
            'forma' => $cartaoId ? 'credito' : $forma, 'data' => $data->format('Y-m-d')]);
        return true;
    });
}

function desfazerPagamento(int $usuarioId, int $id): void
{
    transacao(function () use ($usuarioId, $id): void {
        $despesa = buscarUm('SELECT id FROM despesas WHERE cobranca_id = ? AND usuario_id = ?', [$id, $usuarioId]);
        if ($despesa && compraTemFaturaPaga($usuarioId, (int) $despesa['id'])) {
            throw new FaturaPaga('Este pagamento está em uma fatura já paga. Desfaça primeiro o pagamento da fatura.');
        }
        executar('DELETE FROM despesas WHERE cobranca_id = ? AND usuario_id = ?', [$id, $usuarioId]);
        executar('UPDATE cobrancas SET pago_em = NULL WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
    });
}

/** Contas bancárias com o saldo de cada uma. */
function bancosComSaldo(int $usuarioId): array
{
    return buscarTodos('SELECT b.*, COALESCE(m.quantos, 0) AS movimentos, b.saldo_inicial + COALESCE(m.total, 0) AS saldo
        FROM contas_bancarias b LEFT JOIN (
            SELECT conta, COUNT(*) AS quantos, SUM(valor) AS total FROM (
                SELECT conta_bancaria_id AS conta, -valor AS valor FROM despesas WHERE usuario_id = ? AND conta_bancaria_id IS NOT NULL
                UNION ALL SELECT conta_bancaria_id, valor FROM entradas WHERE usuario_id = ?
                UNION ALL SELECT origem_id, -valor FROM transferencias WHERE usuario_id = ?
                UNION ALL SELECT destino_id, valor FROM transferencias WHERE usuario_id = ?
                UNION ALL SELECT conta_bancaria_id, -valor_pago FROM faturas WHERE usuario_id = ? AND pago_em IS NOT NULL
                UNION ALL SELECT conta_bancaria_id, IF(tipo = \'deposito\', -valor, valor) FROM poupanca_movimentos WHERE usuario_id = ? AND conta_bancaria_id IS NOT NULL
            ) AS movimentos GROUP BY conta
        ) AS m ON m.conta = b.id
        WHERE b.usuario_id = ? ORDER BY b.nome', array_fill(0, 7, $usuarioId));
}

function categoriasDe(int $usuarioId, ?string $tipo = null): array
{
    return buscarTodos('SELECT k.*,
            (SELECT COUNT(*) FROM contas_mensais m WHERE m.categoria_id = k.id) +
            (SELECT COUNT(*) FROM despesas d WHERE d.categoria_id = k.id) +
            (SELECT COUNT(*) FROM entradas n WHERE n.categoria_id = k.id) +
            (SELECT COUNT(*) FROM dashboard_bloco_categorias c WHERE c.categoria_id = k.id) AS usos
        FROM categorias k WHERE k.usuario_id = ?' . ($tipo ? ' AND k.tipo = ?' : '') . ' ORDER BY k.tipo, k.nome',
        $tipo ? [$usuarioId, $tipo] : [$usuarioId]);
}
