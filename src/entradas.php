<?php
// Entradas futuras e entradas que se repetem todo mês.
declare(strict_types=1);

const MESES_A_FRENTE = 24;

function limiteFuturo(): DateTimeImmutable
{
    return mesAtual()->modify('+' . MESES_A_FRENTE . ' months');
}

function buscarRecorrente(int $usuarioId, int $id): ?array
{
    return buscarUm('SELECT * FROM entradas_recorrentes WHERE id = ? AND usuario_id = ?', [$id, $usuarioId]);
}

/** Faz uma entrada já gravada se repetir todo mês. $meses conta com ela; null é sem data para acabar. */
function repetirEntrada(int $usuarioId, int $entradaId, ?int $meses): void
{
    transacao(function () use ($usuarioId, $entradaId, $meses): void {
        $e = buscarLancamento($usuarioId, 'entrada', $entradaId);
        $data = new DateTimeImmutable($e['data']);
        $mes = $data->modify('first day of this month');
        $id = gravarLinha('entradas_recorrentes', $usuarioId, 0, [
            'categoria_id' => $e['categoria_id'], 'conta_bancaria_id' => $e['conta_bancaria_id'], 'origem' => $e['origem'], 'motivo' => $e['motivo'],
            'valor' => $e['valor'], 'dia' => (int) $data->format('j'), 'gerada_ate' => $mes->format('Y-m-d'),
            'ultimo_mes' => $meses ? $mes->modify('+' . ($meses - 1) . ' months')->format('Y-m-d') : null,
        ]);
        gravarLinha('entradas', $usuarioId, $entradaId, ['recorrente_id' => $id]);
    });
    gerarEntradas($usuarioId);
}

/** Lança as entradas que se repetem até 24 meses à frente. O que o usuário excluiu não volta. */
function gerarEntradas(int $usuarioId): void
{
    $pendentes = buscarTodos('SELECT id FROM entradas_recorrentes WHERE usuario_id = ? AND gerada_ate < ? AND (ultimo_mes IS NULL OR gerada_ate < ultimo_mes)',
        [$usuarioId, limiteFuturo()->format('Y-m-d')]);
    foreach ($pendentes as $p) {
        transacao(function () use ($usuarioId, $p): void {
            // A trava evita lançar em dobro quando duas páginas abrem juntas.
            $r = buscarUm('SELECT * FROM entradas_recorrentes WHERE id = ? FOR UPDATE', [$p['id']]);
            if (!$r) {
                return;
            }
            $ate = $r['ultimo_mes'] ? min(limiteFuturo(), new DateTimeImmutable($r['ultimo_mes'])) : limiteFuturo();
            $ultimo = new DateTimeImmutable($r['gerada_ate']);
            for ($mes = $ultimo->modify('+1 month'); $mes <= $ate; $mes = $mes->modify('+1 month')) {
                gravarLinha('entradas', $usuarioId, 0, ['recorrente_id' => $r['id'], 'data' => vencimentoNoMes($mes, (int) $r['dia'])->format('Y-m-d')]
                    + array_intersect_key($r, array_flip(['categoria_id', 'conta_bancaria_id', 'origem', 'motivo', 'valor'])));
                $ultimo = $mes;
            }
            gravarLinha('entradas_recorrentes', $usuarioId, (int) $r['id'], ['gerada_ate' => $ultimo->format('Y-m-d')]);
        });
    }
}

/** Altera esta entrada e todas as seguintes. A nova data precisa ser do mesmo mês. */
function alterarDaquiEmDiante(int $usuarioId, array $entrada, array $d): void
{
    transacao(function () use ($usuarioId, $entrada, $d): void {
        $dados = array_intersect_key($d, array_flip(['categoria_id', 'conta_bancaria_id', 'origem', 'motivo', 'valor']));
        // Sem mudar a data, o dia combinado continua: a entrada do dia 31 cai no dia 28 em fevereiro.
        $dia = $d['data'] === $entrada['data'] ? null : (int) substr($d['data'], 8);
        $seguintes = buscarTodos('SELECT id, data FROM entradas WHERE recorrente_id = ? AND usuario_id = ? AND data >= ?',
            [$entrada['recorrente_id'], $usuarioId, $entrada['data']]);
        foreach ($seguintes as $e) {
            $mes = (new DateTimeImmutable($e['data']))->modify('first day of this month');
            gravarLinha('entradas', $usuarioId, (int) $e['id'], $dados + ($dia ? ['data' => vencimentoNoMes($mes, $dia)->format('Y-m-d')] : []));
        }
        gravarLinha('entradas_recorrentes', $usuarioId, (int) $entrada['recorrente_id'], $dados + ($dia ? ['dia' => $dia] : []));
    });
}

/** Exclui esta entrada e as seguintes. As anteriores continuam, sem se repetir. */
function pararDeRepetir(int $usuarioId, array $entrada): void
{
    transacao(function () use ($usuarioId, $entrada): void {
        $serie = [$entrada['recorrente_id'], $usuarioId];
        executar('DELETE FROM entradas WHERE recorrente_id = ? AND usuario_id = ? AND data >= ?', array_merge($serie, [$entrada['data']]));
        executar('UPDATE entradas SET recorrente_id = NULL WHERE recorrente_id = ? AND usuario_id = ?', $serie);
        executar('DELETE FROM entradas_recorrentes WHERE id = ? AND usuario_id = ?', $serie);
    });
}
