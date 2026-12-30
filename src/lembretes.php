<?php
// Regras dos lembretes. Quem chama é o bin/lembretes.php, de hora em hora.
declare(strict_types=1);

const MAX_TENTATIVAS_ENVIO = 5;

function tituloDoLembrete(string $nome, int $dias): string
{
    $conta = "Sua conta referente ao: $nome";
    if ($dias > 0) {
        return "$conta vence em " . plural($dias, 'dia', 'dias');
    }
    return $dias === 0 ? "$conta vence hoje" : "$conta está atrasada em " . plural(-$dias, 'dia', 'dias');
}

function tituloDaFatura(string $nome, int $dias): string
{
    if ($dias > 0) {
        return 'Você tem ' . plural($dias, 'dia', 'dias') . " para o vencimento da $nome";
    }
    return $dias === 0 ? "Sua $nome vence hoje" : "Sua $nome está atrasada em " . plural(-$dias, 'dia', 'dias');
}

/** Último horário de resumo que já passou, segundo o dia e a hora escolhidos. */
function ultimoResumoPrevisto(int $diaSemana, int $hora): DateTimeImmutable
{
    $voltar = ((int) agora()->format('w') - $diaSemana + 7) % 7;
    $previsto = hoje()->modify("-$voltar days")->setTime($hora, 0);
    return $previsto > agora() ? $previsto->modify('-7 days') : $previsto;
}

/**
 * Envia uma única vez por chave. Se falhou antes, tenta de novo na próxima execução.
 * Devolve 'enviado', 'falha' ou null quando não há o que fazer.
 */
function enviarUmaVez(array $usuario, string $chave, string $assunto, callable $enviar): ?string
{
    $anterior = buscarUm('SELECT * FROM envios_email WHERE chave = ?', [$chave]);
    if ($anterior && ($anterior['situacao'] !== 'falha' || $anterior['tentativas'] >= MAX_TENTATIVAS_ENVIO)) {
        return null;
    }
    $agora = agora()->format('Y-m-d H:i:s');
    if ($anterior) {
        executar("UPDATE envios_email SET situacao = 'enviando', tentativas = tentativas + 1, atualizado_em = ? WHERE id = ?", [$agora, $anterior['id']]);
        $id = $anterior['id'];
    } else {
        executar("INSERT INTO envios_email (usuario_id, chave, assunto, situacao, atualizado_em) VALUES (?, ?, ?, 'enviando', ?)",
            [$usuario['id'], $chave, mb_substr($assunto, 0, 190), $agora]);
        $id = ultimoId();
    }
    try {
        $enviar();
        executar("UPDATE envios_email SET situacao = 'enviado', erro = NULL WHERE id = ?", [$id]);
        return 'enviado';
    } catch (Throwable $erro) {
        registrarErro($erro);
        executar("UPDATE envios_email SET situacao = 'falha', erro = ? WHERE id = ?", [mb_substr($erro->getMessage(), 0, 255), $id]);
        return 'falha';
    }
}

/** Processa um usuário e devolve a lista de [situação, assunto]. */
function processarLembretes(array $usuario): array
{
    gerarCobrancas((int) $usuario['id']);
    $feitos = [];
    $hora = (int) agora()->format('G');

    if ($hora >= (int) $usuario['lembrete_hora']) {
        $cobrancas = buscarTodos(SQL_COBRANCA . 'WHERE c.usuario_id = ? AND c.pago_em IS NULL AND m.lembrete_ativo = 1
            AND c.vencimento <= ? ORDER BY c.vencimento', [$usuario['id'], hoje()->modify('+30 days')->format('Y-m-d')]);
        foreach ($cobrancas as $c) {
            $dias = diasAteVencer($c['vencimento']);
            if ($dias > (int) $c['dias_antecedencia']) {
                continue;
            }
            $assunto = tituloDoLembrete($c['nome'], $dias);
            $situacao = enviarUmaVez($usuario, 'lembrete:' . $c['id'] . ':' . hoje()->format('Y-m-d'), $assunto,
                function () use ($usuario, $c, $assunto): void {
                    enviarEmail($usuario['email'], $usuario['nome'], $assunto,
                        ['Quando pagar, marque a conta como paga. Os avisos param na hora.'],
                        'Marcar como paga', config('url_base') . '/cobranca.php?id=' . $c['id'],
                        [['Vencimento', dataBr($c['vencimento'])], [$c['valor_variavel'] ? 'Valor estimado' : 'Valor', dinheiro($c['valor'])]]);
                });
            if ($situacao) {
                $feitos[] = [$situacao, $assunto];
            }
        }
        // Fatura do cartão: só depois de fechar, quando o valor já não muda.
        foreach (faturasEntre((int) $usuario['id'], '2000-01-01', hoje()->modify('+30 days')->format('Y-m-d'), true) as $f) {
            $dias = diasAteVencer($f['vencimento']);
            if (!$f['lembrete_ativo'] || $dias > (int) $f['dias_antecedencia'] || !faturaFechou($f)) {
                continue;
            }
            $assunto = tituloDaFatura(nomeDaFatura($f), $dias);
            $situacao = enviarUmaVez($usuario, 'fatura:' . $f['id'] . ':' . hoje()->format('Y-m-d'), $assunto,
                function () use ($usuario, $f, $assunto): void {
                    enviarEmail($usuario['email'], $usuario['nome'], $assunto,
                        ['Quando pagar, marque a fatura como paga. Os avisos param na hora.'],
                        'Marcar como paga', config('url_base') . '/fatura.php?id=' . $f['id'],
                        [['Vencimento', dataBr($f['vencimento'])], ['Valor', dinheiro($f['total'])]]);
                });
            if ($situacao) {
                $feitos[] = [$situacao, $assunto];
            }
        }
        // Garantias do inventário: um único e-mail por garantia. A data na chave faz avisar de novo se ela for estendida.
        $itens = buscarTodos(SQL_ITEM . 'WHERE i.usuario_id = ? AND i.garantia_aviso IS NOT NULL AND i.garantia_ate >= ? ORDER BY i.garantia_ate',
            [$usuario['id'], hoje()->format('Y-m-d')]);
        foreach ($itens as $i) {
            $dias = diasAteVencer($i['garantia_ate']);
            if ($dias > (int) $i['garantia_aviso']) {
                continue;
            }
            $assunto = 'A garantia acaba ' . ($dias === 0 ? 'hoje' : 'em ' . plural($dias, 'dia', 'dias')) . ': ' . $i['nome'];
            $situacao = enviarUmaVez($usuario, 'garantia:' . $i['id'] . ':' . $i['garantia_ate'], $assunto,
                function () use ($usuario, $i, $assunto): void {
                    $dados = [['Garantia até', dataBr($i['garantia_ate'])], ['Marca e modelo', $i['modelo']], ['Número de série', $i['numero_serie']], ['Loja', $i['loja']]];
                    enviarEmail($usuario['email'], $usuario['nome'], $assunto,
                        ['Se algo não funciona bem, este é o momento de acionar a garantia. A nota fiscal, se você enviou, está na página do item.'],
                        'Ver o item', config('url_base') . '/item.php?id=' . $i['id'], array_values(array_filter($dados, fn (array $l): bool => $l[1] !== '')));
                });
            if ($situacao) {
                $feitos[] = [$situacao, $assunto];
            }
        }
    }

    $previsto = ultimoResumoPrevisto((int) $usuario['resumo_dia'], (int) $usuario['resumo_hora']);
    $noPrazo = $previsto >= new DateTimeImmutable($usuario['resumo_desde']) && $previsto > agora()->modify('-48 hours');
    if ($usuario['resumo_ativo'] && $noPrazo) {
        [$de, $ate] = [$previsto->modify('+1 day')->format('Y-m-d'), $previsto->modify('+7 days')->format('Y-m-d')];
        $contas = juntarContas(
            buscarTodos(SQL_COBRANCA . 'WHERE c.usuario_id = ? AND c.pago_em IS NULL AND c.vencimento BETWEEN ? AND ?', [$usuario['id'], $de, $ate]),
            faturasEntre((int) $usuario['id'], $de, $ate, true)
        );
        if ($contas) {
            $assunto = 'Você tem contas não pagas que irão vencer essa semana';
            $situacao = enviarUmaVez($usuario, 'resumo:' . $usuario['id'] . ':' . $previsto->format('Y-m-d'), $assunto,
                function () use ($usuario, $contas, $assunto): void {
                    $tabela = [];
                    $total = 0.0;
                    foreach ($contas as $c) {
                        $dia = new DateTimeImmutable($c['vencimento']);
                        $tabela[] = [primeiraMaiuscula($c['nome']) . ', ' . DIAS_SEMANA[(int) $dia->format('w')] . ' ' . $dia->format('d/m'), dinheiro($c['valor'])];
                        $total += (float) $c['valor'];
                    }
                    $tabela[] = ['Total', dinheiro($total)];
                    enviarEmail($usuario['email'], $usuario['nome'], $assunto,
                        [count($contas) === 1 ? 'Falta pagar 1 conta nos próximos 7 dias.' : 'Faltam pagar ' . count($contas) . ' contas nos próximos 7 dias.'],
                        'Ver minhas contas', config('url_base') . '/contas-do-mes.php', $tabela);
                });
            if ($situacao) {
                $feitos[] = [$situacao, $assunto];
            }
        }
    }
    return $feitos;
}
