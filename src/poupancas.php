<?php
// Poupanças: o saldo é calculado a partir dos movimentos e da taxa, com juros compostos por dia corrido.
declare(strict_types=1);

const TIPOS_MOVIMENTO = ['deposito' => 'Guardar dinheiro', 'resgate' => 'Resgatar dinheiro', 'acerto' => 'Acertar saldo', 'inicial' => 'Saldo inicial'];
const TAXA_MAXIMA = 5.0; // % ao dia
const DIAS_NO_MES = 365 / 12;

/** O movimento deixaria a poupança com saldo negativo em algum dia. */
class SaldoInsuficiente extends RuntimeException
{
}

/** Converte uma taxa por mês ou por ano, em %, para a taxa diária equivalente. */
function taxaDiaria(float $taxa, string $unidade): float
{
    $dias = ['dia' => 1, 'mes' => DIAS_NO_MES, 'ano' => 365][$unidade];
    return ((1 + $taxa / 100) ** (1 / $dias) - 1) * 100;
}

/** Quanto a taxa diária rende em tantos dias, em %. */
function taxaEm(float $diaria, float $dias): float
{
    return ((1 + $diaria / 100) ** $dias - 1) * 100;
}

/** Lê "0,04" ou "0.04" na unidade dada e devolve a taxa diária em %. Null se inválida ou alta demais. */
function lerTaxa(string $texto, string $unidade): ?float
{
    $texto = str_replace([' ', '%'], '', $texto);
    if (!preg_match('/^\d{1,4}([.,]\d{1,8})?$/', $texto) || !in_array($unidade, ['dia', 'mes', 'ano'], true)) {
        return null;
    }
    $diaria = taxaDiaria((float) str_replace(',', '.', $texto), $unidade);
    return $diaria <= TAXA_MAXIMA ? round($diaria, 8) : null;
}

function mostrarTaxa(float $taxa, int $casas = 2): string
{
    $texto = number_format($taxa, $casas, ',', '.');
    return ($casas > 2 ? rtrim(rtrim($texto, '0'), ',') : $texto) . '%';
}

/**
 * Calcula a poupança até o fim do dia dado.
 * $movimentos: [tipo, valor, data]. $taxas: [desde, taxa]. Os dois em qualquer ordem.
 * No mesmo dia, o acerto vale por último: ele é o saldo que o banco mostra.
 */
function calcularPoupanca(array $movimentos, array $taxas, DateTimeImmutable $ate): array
{
    $limite = $ate->format('Y-m-d');
    $movimentos = array_filter($movimentos, fn (array $m): bool => $m['data'] <= $limite);
    $ordem = ['inicial' => 0, 'deposito' => 1, 'resgate' => 2, 'acerto' => 3];
    usort($movimentos, fn (array $a, array $b): int => [$a['data'], $ordem[$a['tipo']]] <=> [$b['data'], $ordem[$b['tipo']]]);
    usort($taxas, fn (array $a, array $b): int => $a['desde'] <=> $b['desde']);

    $saldo = $guardado = $minimo = 0.0;
    $dia = $movimentos ? $movimentos[0]['data'] : $limite;
    $render = function (string $ateDia) use (&$saldo, &$dia, $taxas): void {
        // Passa por cada mudança de taxa entre o último dia calculado e o novo.
        $paradas = array_filter(array_column($taxas, 'desde'), fn (string $d): bool => $d > $dia && $d < $ateDia);
        foreach (array_merge($paradas, [$ateDia]) as $parada) {
            $taxa = 0.0;
            foreach ($taxas as $t) {
                if ($t['desde'] <= $dia) {
                    $taxa = (float) $t['taxa'];
                }
            }
            $dias = (int) (new DateTimeImmutable($dia))->diff(new DateTimeImmutable($parada))->days;
            $saldo *= (1 + $taxa / 100) ** $dias;
            $dia = $parada;
        }
    };
    foreach ($movimentos as $m) {
        $render($m['data']);
        $valor = (float) $m['valor'];
        if ($m['tipo'] === 'acerto') {
            $saldo = $valor;
            continue;
        }
        $saldo += $m['tipo'] === 'resgate' ? -$valor : $valor;
        $guardado += $m['tipo'] === 'resgate' ? -$valor : $valor;
        $minimo = min($minimo, $saldo);
        // Resgate do saldo inteiro: a fração de centavo que sobra ou falta não conta.
        $saldo = abs($saldo) < 0.01 ? 0.0 : $saldo;
    }
    $render($limite);
    return ['saldo' => round($saldo, 2), 'guardado' => round($guardado, 2), 'rendeu' => round(round($saldo, 2) - $guardado, 2), 'minimo' => $minimo];
}

function movimentosDaPoupanca(int $usuarioId, int $id): array
{
    return buscarTodos("SELECT m.*, b.nome AS conta FROM poupanca_movimentos m LEFT JOIN contas_bancarias b ON b.id = m.conta_bancaria_id
        WHERE m.poupanca_id = ? AND m.usuario_id = ? ORDER BY m.data DESC, m.id DESC", [$id, $usuarioId]);
}

function taxasDaPoupanca(int $usuarioId, int $id): array
{
    return buscarTodos('SELECT desde, taxa FROM poupanca_taxas WHERE poupanca_id = ? AND usuario_id = ? ORDER BY desde', [$id, $usuarioId]);
}

/** Junta à poupança o saldo, o que foi guardado, o que rendeu e a taxa atual. */
function completarPoupanca(array $p): array
{
    $taxas = taxasDaPoupanca((int) $p['usuario_id'], (int) $p['id']);
    $p += calcularPoupanca(movimentosDaPoupanca((int) $p['usuario_id'], (int) $p['id']), $taxas, hoje());
    $p['taxa'] = 0.0;
    foreach ($taxas as $t) {
        if ($t['desde'] <= hoje()->format('Y-m-d')) {
            $p['taxa'] = (float) $t['taxa'];
        }
    }
    return $p;
}

function poupancasDe(int $usuarioId): array
{
    return array_map('completarPoupanca',
        buscarTodos('SELECT * FROM poupancas WHERE usuario_id = ? AND excluida_em IS NULL ORDER BY nome', [$usuarioId]));
}

function buscarPoupanca(int $usuarioId, int $id): ?array
{
    $p = buscarUm('SELECT * FROM poupancas WHERE id = ? AND usuario_id = ? AND excluida_em IS NULL', [$id, $usuarioId]);
    return $p ? completarPoupanca($p) : null;
}

/** Cria a poupança. A taxa vale desde sempre, para movimentos com data antiga também renderem. */
function criarPoupanca(int $usuarioId, string $nome, string $banco, float $taxa, string $jaTem, string $data): int
{
    return transacao(function () use ($usuarioId, $nome, $banco, $taxa, $jaTem, $data): int {
        $id = gravarLinha('poupancas', $usuarioId, 0, ['nome' => $nome, 'banco' => $banco]);
        gravarLinha('poupanca_taxas', $usuarioId, 0, ['poupanca_id' => $id, 'desde' => '2000-01-01', 'taxa' => sprintf('%.8F', $taxa)]);
        if ((float) $jaTem > 0) {
            gravarLinha('poupanca_movimentos', $usuarioId, 0, ['poupanca_id' => $id, 'tipo' => 'inicial', 'valor' => $jaTem, 'data' => $data]);
        }
        return $id;
    });
}

/** Muda a taxa a partir de um dia. O que rendeu antes continua igual. */
function mudarTaxa(int $usuarioId, int $id, float $taxa, string $desde): void
{
    transacao(function () use ($usuarioId, $id, $taxa, $desde): void {
        executar('DELETE FROM poupanca_taxas WHERE poupanca_id = ? AND usuario_id = ? AND desde >= ?', [$id, $usuarioId, $desde]);
        gravarLinha('poupanca_taxas', $usuarioId, 0, ['poupanca_id' => $id, 'desde' => $desde, 'taxa' => sprintf('%.8F', $taxa)]);
        conferirSaldo($usuarioId, $id);
    });
}

/** Desfaz a operação se a poupança ficar negativa em algum dia. Chame dentro de uma transação. */
function conferirSaldo(int $usuarioId, int $id): void
{
    if (calcularPoupanca(movimentosDaPoupanca($usuarioId, $id), taxasDaPoupanca($usuarioId, $id), hoje())['minimo'] <= -0.01) {
        throw new SaldoInsuficiente('A poupança ficaria com saldo negativo.');
    }
}

function salvarMovimento(int $usuarioId, int $poupancaId, int $id, array $d): void
{
    transacao(function () use ($usuarioId, $poupancaId, $id, $d): void {
        // Trava a poupança para dois resgates ao mesmo tempo não passarem do saldo.
        buscarUm('SELECT id FROM poupancas WHERE id = ? AND usuario_id = ? FOR UPDATE', [$poupancaId, $usuarioId]);
        gravarLinha('poupanca_movimentos', $usuarioId, $id, $d + ['poupanca_id' => $poupancaId]);
        conferirSaldo($usuarioId, $poupancaId);
    });
}

function excluirMovimento(int $usuarioId, int $poupancaId, int $id): void
{
    transacao(function () use ($usuarioId, $poupancaId, $id): void {
        executar('DELETE FROM poupanca_movimentos WHERE id = ? AND poupanca_id = ? AND usuario_id = ?', [$id, $poupancaId, $usuarioId]);
        conferirSaldo($usuarioId, $poupancaId);
    });
}

/**
 * Exclui a poupança. Se ela já trocou dinheiro com os bancos, o histórico fica guardado,
 * e só dá para excluir com saldo zero. Devolve false quando ainda há saldo.
 */
function excluirPoupanca(int $usuarioId, array $poupanca): bool
{
    $usouBanco = buscarUm('SELECT 1 FROM poupanca_movimentos WHERE poupanca_id = ? AND usuario_id = ? AND conta_bancaria_id IS NOT NULL LIMIT 1',
        [$poupanca['id'], $usuarioId]);
    if (!$usouBanco) {
        executar('DELETE FROM poupancas WHERE id = ? AND usuario_id = ?', [$poupanca['id'], $usuarioId]);
        return true;
    }
    if ($poupanca['saldo'] > 0) {
        return false;
    }
    executar('UPDATE poupancas SET excluida_em = ? WHERE id = ? AND usuario_id = ?', [agora()->format('Y-m-d H:i:s'), $poupanca['id'], $usuarioId]);
    return true;
}

/** Simula mês a mês. O primeiro depósito mensal é daqui a um mês e o último, no fim do prazo. */
function simularRendimento(float $inicial, float $mensal, float $taxaDiaria, int $meses): array
{
    $inicio = hoje();
    $saldo = $guardado = $inicial;
    $anterior = $inicio;
    $linhas = [['data' => $inicio, 'guardado' => $guardado, 'total' => $saldo]];
    for ($i = 1; $i <= $meses; $i++) {
        // Dia 31 cai no último dia dos meses mais curtos.
        $data = vencimentoNoMes($inicio->modify('first day of this month')->modify("+$i months"), (int) $inicio->format('j'));
        $saldo = $saldo * (1 + $taxaDiaria / 100) ** (int) $anterior->diff($data)->days + $mensal;
        $guardado += $mensal;
        $linhas[] = ['data' => $data, 'guardado' => round($guardado, 2), 'total' => round($saldo, 2)];
        $anterior = $data;
    }
    return $linhas;
}
