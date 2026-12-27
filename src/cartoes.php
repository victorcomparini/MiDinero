<?php
// Cartões de crédito, faturas e parcelas.
declare(strict_types=1);

const MAX_PARCELAS = 48;

/** A compra não pode entrar em (nem sair de) uma fatura que já foi paga. */
class FaturaPaga extends RuntimeException
{
}

/**
 * Fechamento e vencimento da fatura que vence no mês dado.
 * Vencendo num dia maior que o do fechamento, fecha no mesmo mês. Se não, fecha no mês anterior.
 */
function datasDaFatura(array $cartao, DateTimeImmutable $mes): array
{
    $fecha = (int) $cartao['dia_fechamento'];
    $vence = (int) $cartao['dia_vencimento'];
    $mesFechamento = $vence > $fecha ? $mes : $mes->modify('-1 month');
    return [vencimentoNoMes($mesFechamento, $fecha), vencimentoNoMes($mes, $vence)];
}

/** Mês da fatura em que a compra entra. No dia do fechamento já vai para a seguinte. */
function mesDaFatura(array $cartao, DateTimeImmutable $data): DateTimeImmutable
{
    $mes = $data->modify('first day of this month');
    while (datasDaFatura($cartao, $mes)[0] <= $data) {
        $mes = $mes->modify('+1 month');
    }
    return $mes;
}

function cartoesDe(int $usuarioId): array
{
    return buscarTodos('SELECT * FROM cartoes WHERE usuario_id = ? AND excluido_em IS NULL ORDER BY nome', [$usuarioId]);
}

function buscarCartao(int $usuarioId, int $id): ?array
{
    return buscarUm('SELECT * FROM cartoes WHERE id = ? AND usuario_id = ? AND excluido_em IS NULL', [$id, $usuarioId]);
}

/** Fatura do cartão naquele mês. Cria se ainda não existir. */
function garantirFatura(array $cartao, DateTimeImmutable $mes): array
{
    [$fechamento, $vencimento] = datasDaFatura($cartao, $mes);
    executar('INSERT INTO faturas (usuario_id, cartao_id, competencia, fechamento, vencimento) VALUES (?, ?, ?, ?, ?)
              ON DUPLICATE KEY UPDATE id = id',
        [$cartao['usuario_id'], $cartao['id'], $mes->format('Y-m-d'), $fechamento->format('Y-m-d'), $vencimento->format('Y-m-d')]);
    return buscarUm('SELECT * FROM faturas WHERE cartao_id = ? AND competencia = ? FOR UPDATE', [$cartao['id'], $mes->format('Y-m-d')]);
}

function salvarCartao(int $usuarioId, int $id, array $d): void
{
    transacao(function () use ($usuarioId, $id, $d): void {
        $valores = [$d['nome'], $d['dia_fechamento'], $d['dia_vencimento'], $d['lembrete_ativo'], $d['dias_antecedencia']];
        if ($id === 0) {
            executar('INSERT INTO cartoes (nome, dia_fechamento, dia_vencimento, lembrete_ativo, dias_antecedencia, usuario_id)
                      VALUES (?, ?, ?, ?, ?, ?)', array_merge($valores, [$usuarioId]));
            return;
        }
        executar('UPDATE cartoes SET nome = ?, dia_fechamento = ?, dia_vencimento = ?, lembrete_ativo = ?, dias_antecedencia = ?
                  WHERE id = ? AND usuario_id = ?', array_merge($valores, [$id, $usuarioId]));
        // As faturas que ainda não fecharam seguem os novos dias. As compras ficam onde estão.
        $abertas = buscarTodos('SELECT id, competencia FROM faturas WHERE cartao_id = ? AND usuario_id = ? AND pago_em IS NULL AND fechamento > ?',
            [$id, $usuarioId, hoje()->format('Y-m-d')]);
        foreach ($abertas as $f) {
            [$fechamento, $vencimento] = datasDaFatura($d, new DateTimeImmutable($f['competencia']));
            executar('UPDATE faturas SET fechamento = ?, vencimento = ? WHERE id = ?',
                [$fechamento->format('Y-m-d'), $vencimento->format('Y-m-d'), $f['id']]);
        }
    });
}

/** Devolve false se ainda há fatura a pagar. O histórico de compras continua. */
function excluirCartao(int $usuarioId, int $id): bool
{
    return transacao(function () use ($usuarioId, $id): bool {
        $devendo = buscarUm('SELECT 1 FROM parcelas p JOIN faturas f ON f.id = p.fatura_id
            WHERE f.cartao_id = ? AND f.usuario_id = ? AND f.pago_em IS NULL LIMIT 1', [$id, $usuarioId]);
        if ($devendo) {
            return false;
        }
        executar('DELETE FROM faturas WHERE cartao_id = ? AND usuario_id = ? AND pago_em IS NULL', [$id, $usuarioId]);
        $usado = buscarUm('SELECT 1 FROM faturas WHERE cartao_id = ? AND usuario_id = ? LIMIT 1', [$id, $usuarioId]);
        if ($usado) {
            executar('UPDATE cartoes SET excluido_em = ? WHERE id = ? AND usuario_id = ?', [agora()->format('Y-m-d H:i:s'), $id, $usuarioId]);
        } else {
            executar('DELETE FROM cartoes WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
        }
        return true;
    });
}

/** Divide sem perder centavos: a sobra vai na primeira parcela. */
function dividirEmParcelas(string $valor, int $quantas): array
{
    $centavos = (int) str_replace('.', '', $valor);
    $cada = intdiv($centavos, $quantas);
    $parcelas = array_fill(0, $quantas, $cada);
    $parcelas[0] += $centavos - $cada * $quantas;
    return array_map(fn (int $c): string => sprintf('%d.%02d', intdiv($c, 100), $c % 100), $parcelas);
}

/** Verdadeiro se alguma parcela da compra está em fatura paga. */
function compraTemFaturaPaga(int $usuarioId, int $despesaId): bool
{
    return (bool) buscarUm('SELECT 1 FROM parcelas p JOIN faturas f ON f.id = p.fatura_id
        WHERE p.despesa_id = ? AND p.usuario_id = ? AND f.pago_em IS NOT NULL LIMIT 1', [$despesaId, $usuarioId]);
}

/** Coloca cada parcela da compra na sua fatura. Chame dentro de uma transação. */
function distribuirParcelas(int $usuarioId, int $despesaId, array $d): void
{
    if (compraTemFaturaPaga($usuarioId, $despesaId)) {
        throw new FaturaPaga('Esta compra tem parcela em fatura já paga.');
    }
    executar('DELETE FROM parcelas WHERE despesa_id = ? AND usuario_id = ?', [$despesaId, $usuarioId]);
    if (empty($d['cartao_id'])) {
        return;
    }
    $cartao = buscarCartao($usuarioId, (int) $d['cartao_id']);
    if (!$cartao) {
        throw new RuntimeException('Cartão não encontrado.');
    }
    $mes = empty($d['primeira_fatura']) ? mesDaFatura($cartao, new DateTimeImmutable($d['data'])) : new DateTimeImmutable($d['primeira_fatura']);
    foreach (dividirEmParcelas($d['valor'], (int) ($d['parcelas'] ?? 1)) as $i => $valor) {
        $fatura = garantirFatura($cartao, $mes);
        if ($fatura['pago_em']) {
            throw new FaturaPaga('A fatura de ' . mesPorExtenso($mes) . ' já foi paga. Escolha outra fatura ou desfaça o pagamento dela.');
        }
        executar('INSERT INTO parcelas (usuario_id, despesa_id, fatura_id, numero, valor) VALUES (?, ?, ?, ?, ?)',
            [$usuarioId, $despesaId, $fatura['id'], $i + 1, $valor]);
        $mes = $mes->modify('+1 month');
    }
}

const SQL_FATURA = 'SELECT f.*, c.nome AS cartao, c.lembrete_ativo, c.dias_antecedencia, b.nome AS banco_pago,
        COALESCE((SELECT SUM(p.valor) FROM parcelas p WHERE p.fatura_id = f.id), 0) AS total
    FROM faturas f JOIN cartoes c ON c.id = f.cartao_id
    LEFT JOIN contas_bancarias b ON b.id = f.conta_bancaria_id ';

function buscarFatura(int $usuarioId, int $id): ?array
{
    return buscarUm(SQL_FATURA . 'WHERE f.id = ? AND f.usuario_id = ?', [$id, $usuarioId]);
}

function faturasDoCartao(int $usuarioId, int $cartaoId): array
{
    return buscarTodos(SQL_FATURA . 'WHERE f.cartao_id = ? AND f.usuario_id = ? ORDER BY f.competencia', [$cartaoId, $usuarioId]);
}

/** Faturas com compras que vencem no período. Com $soAbertas, só as não pagas. */
function faturasEntre(int $usuarioId, string $de, string $ate, bool $soAbertas): array
{
    return buscarTodos(SQL_FATURA . 'WHERE f.usuario_id = ? AND f.vencimento BETWEEN ? AND ?'
        . ($soAbertas ? ' AND f.pago_em IS NULL' : '') . ' HAVING total > 0 ORDER BY f.vencimento', [$usuarioId, $de, $ate]);
}

function faturaFechou(array $fatura): bool
{
    return new DateTimeImmutable($fatura['fechamento']) <= hoje();
}

function nomeDaFatura(array $fatura): string
{
    return 'fatura do ' . $fatura['cartao'];
}

/** A fatura no mesmo formato de uma cobrança, para aparecer junto das contas mensais. */
function faturaComoConta(array $f): array
{
    $fechou = faturaFechou($f);
    return [
        'nome' => nomeDaFatura($f), 'vencimento' => $f['vencimento'], 'valor' => $f['total'], 'valor_pago' => $f['valor_pago'],
        'pago_em' => $f['pago_em'], 'banco_pago' => $f['banco_pago'], 'valor_variavel' => 0,
        'link' => 'fatura.php?id=' . $f['id'], 'nota' => $fechou ? '' : 'até agora', 'acao' => $fechou ? 'Pagar' : 'Ver',
    ];
}

/** Compras da fatura, com o número da parcela. */
function itensDaFatura(int $usuarioId, int $faturaId): array
{
    return buscarTodos('SELECT p.numero, p.valor, d.id, d.data, d.descricao, d.parcelas, d.cobranca_id, k.nome AS categoria, k.cor
        FROM parcelas p JOIN despesas d ON d.id = p.despesa_id JOIN categorias k ON k.id = d.categoria_id
        WHERE p.fatura_id = ? AND p.usuario_id = ? ORDER BY d.data DESC, d.id DESC', [$faturaId, $usuarioId]);
}

/** Paga a fatura e desconta do banco. Devolve false se já estava paga. */
function pagarFatura(int $usuarioId, int $id, int $bancoId, DateTimeImmutable $data, string $valor): bool
{
    return executar('UPDATE faturas SET pago_em = ?, valor_pago = ?, conta_bancaria_id = ? WHERE id = ? AND usuario_id = ? AND pago_em IS NULL',
        [$data->format('Y-m-d'), $valor, $bancoId, $id, $usuarioId])->rowCount() > 0;
}

function desfazerPagamentoFatura(int $usuarioId, int $id): void
{
    executar('UPDATE faturas SET pago_em = NULL, valor_pago = NULL, conta_bancaria_id = NULL WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
}

/** De onde o dinheiro sai: bancos (b1, b2) e cartões (c1, c2), em grupos para o campo de escolha. */
function meiosDePagamento(int $usuarioId): array
{
    $grupos = [];
    foreach (bancosComSaldo($usuarioId) as $b) {
        $grupos['Bancos']['b' . $b['id']] = $b['nome'];
    }
    foreach (cartoesDe($usuarioId) as $c) {
        $grupos['Cartões de crédito']['c' . $c['id']] = $c['nome'];
    }
    return $grupos;
}

/** Transforma "b1" ou "c2" em [conta_bancaria_id, cartao_id]. Null se não for do usuário. */
function lerMeio(string $texto, array $meios): ?array
{
    if ($texto === '' || !isset(array_merge(...array_values($meios ?: [[]]))[$texto])) {
        return null;
    }
    $id = (int) substr($texto, 1);
    return $texto[0] === 'c' ? [null, $id] : [$id, null];
}

/** Meio usado na última despesa, para já vir escolhido. Sem histórico, o primeiro da lista. */
function ultimoMeio(int $usuarioId, array $meios): string
{
    $ultima = buscarUm('SELECT conta_bancaria_id, cartao_id FROM despesas WHERE usuario_id = ? ORDER BY id DESC LIMIT 1', [$usuarioId]);
    $texto = $ultima ? ($ultima['cartao_id'] ? 'c' . $ultima['cartao_id'] : 'b' . $ultima['conta_bancaria_id']) : '';
    return lerMeio($texto, $meios) ? $texto : (string) array_key_first(array_merge(...array_values($meios ?: [[]])));
}
