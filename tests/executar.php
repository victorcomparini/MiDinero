<?php
// Roda todos os testes: php tests/executar.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
putenv('MIDINERO_CONFIG=' . __DIR__ . '/config.php');
require __DIR__ . '/../src/inicio.php';

$falhas = 0;

function conferir(string $nome, $esperado, $obtido): void
{
    global $falhas;
    if ($esperado === $obtido) {
        echo "ok     $nome\n";
        return;
    }
    $falhas++;
    echo "FALHA  $nome\n       esperado: " . var_export($esperado, true) . "\n       obtido:   " . var_export($obtido, true) . "\n";
}

function recusado(callable $acao): bool
{
    try {
        $acao();
        return false;
    } catch (PDOException $erro) {
        return true;
    }
}

// Banco novo, criado pelo mesmo instalador que o usuário roda.
conexao(true)->exec('DROP DATABASE IF EXISTS midinero_teste');
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(RAIZ . '/bin/instalar.php'), $saida, $codigo);
conferir('instalador cria o banco', 0, $codigo);
$emailsAntes = glob(RAIZ . '/armazenamento/emails/*.json') ?: [];

// Valores em dinheiro
foreach (['1.234,56' => '1234.56', '1234.56' => '1234.56', '1.234' => '1234.00', 'R$ 50' => '50.00', '0,5' => '0.50',
    'abc' => null, '1,234.56' => null, '-5' => null] as $texto => $esperado) {
    conferir("lê o valor $texto", $esperado, lerDinheiro((string) $texto));
}
conferir('aceita saldo negativo', '-10.00', lerDinheiro('-10', true));

// Datas
conferir('dia 31 vence dia 28 em fevereiro', '2027-02-28', vencimentoNoMes(new DateTimeImmutable('2027-02-01'), 31)->format('Y-m-d'));
conferir('dia 31 vence dia 29 em ano bissexto', '2028-02-29', vencimentoNoMes(new DateTimeImmutable('2028-02-01'), 31)->format('Y-m-d'));

// Títulos
conferir('título antes', 'Sua conta referente ao: aluguel vence em 3 dias', tituloDoLembrete('aluguel', 3));
conferir('título na véspera', 'Sua conta referente ao: internet vence em 1 dia', tituloDoLembrete('internet', 1));
conferir('título no dia', 'Sua conta referente ao: aluguel vence hoje', tituloDoLembrete('aluguel', 0));
conferir('título em atraso', 'Sua conta referente ao: internet está atrasada em 2 dias', tituloDoLembrete('internet', -2));
conferir('título da fatura', 'Você tem 3 dias para o vencimento da fatura do Nubank', tituloDaFatura('fatura do Nubank', 3));

// Dois usuários
agora(new DateTimeImmutable('2026-12-24 00:00'));
$ana = (int) criarUsuario('Ana', 'ana@example.com', 'senha-de-teste');
$beto = (int) criarUsuario('Beto', 'beto@example.com', 'senha-de-teste');
conferir('e-mail repetido é recusado', null, criarUsuario('Outra', 'ana@example.com', 'senha-de-teste'));
$categoriaAna = (int) categoriasDe($ana, 'despesa')[0]['id'];
executar("INSERT INTO contas_bancarias (usuario_id, nome, saldo_inicial) VALUES (?, 'Corrente', 3000)", [$ana]);
$bancoAna = ultimoId();
$aluguel = ['nome' => 'aluguel', 'valor' => '1850.00', 'valor_variavel' => 0, 'dia_vencimento' => 31,
    'categoria_id' => $categoriaAna, 'lembrete_ativo' => 1, 'dias_antecedencia' => 2, 'primeiro_mes' => '2026-12-01', 'intervalo_meses' => 1, 'vezes' => null];
salvarContaMensal($ana, 0, $aluguel);
gerarCobrancas($ana);
gerarCobrancas($ana);
$cobrancas = buscarTodos('SELECT * FROM cobrancas WHERE usuario_id = ? ORDER BY vencimento', [$ana]);
conferir('uma cobrança por mês, sem repetir', ['2026-12-31', '2027-01-31'], array_column($cobrancas, 'vencimento'));
$dezembro = (int) $cobrancas[0]['id'];

// Isolamento
conferir('outro usuário não vê a cobrança', null, buscarCobranca($beto, $dezembro));
conferir('outro usuário não paga a cobrança', false, pagarCobranca($beto, $dezembro, $bancoAna, agora(), '1.00'));
conferir('o banco de dados recusa categoria de outro usuário', true,
    recusado(fn () => salvarContaMensal($beto, 0, $aluguel)));

// Ciclo do aluguel, hora a hora
$usuarioAna = buscarUm('SELECT * FROM usuarios WHERE id = ?', [$ana]);
$linha = [];
for ($d = agora(); $d < new DateTimeImmutable('2027-01-31'); $d = $d->modify('+1 hour')) {
    agora($d);
    if ($d->format('Y-m-d H') === '2027-01-02 12') {
        pagarCobranca($ana, $dezembro, $bancoAna, $d, '1850.00');
    }
    foreach (processarLembretes($usuarioAna) as [$situacao, $assunto]) {
        $linha[] = $d->format('d/m H\h') . " $assunto";
    }
}
conferir('avisa, cobra o atraso, para ao pagar e volta no mês seguinte', [
    '27/12 18h Você tem contas não pagas que irão vencer essa semana',
    '29/12 08h Sua conta referente ao: aluguel vence em 2 dias',
    '30/12 08h Sua conta referente ao: aluguel vence em 1 dia',
    '31/12 08h Sua conta referente ao: aluguel vence hoje',
    '01/01 08h Sua conta referente ao: aluguel está atrasada em 1 dia',
    '02/01 08h Sua conta referente ao: aluguel está atrasada em 2 dias',
    '24/01 18h Você tem contas não pagas que irão vencer essa semana',
    '29/01 08h Sua conta referente ao: aluguel vence em 2 dias',
    '30/01 08h Sua conta referente ao: aluguel vence em 1 dia',
], $linha);

// Repetição, com outro usuário para não mexer nas contas acima
$relogio = agora();
agora(new DateTimeImmutable('2026-12-24 09:00'));
$rui = (int) criarUsuario('Rui', 'rui@example.com', 'senha-de-teste');
executar("INSERT INTO contas_bancarias (usuario_id, nome, saldo_inicial) VALUES (?, 'Corrente', 3000)", [$rui]);
$bancoRui = ultimoId();
$nova = function (string $nome, string $inicio, int $intervalo, ?int $vezes) use ($rui, $aluguel): int {
    return salvarContaMensal($rui, 0, ['nome' => $nome, 'categoria_id' => (int) categoriasDe($rui, 'despesa')[0]['id'], 'primeiro_mes' => $inicio, 'intervalo_meses' => $intervalo, 'vezes' => $vezes] + $aluguel);
};
$datas = fn (int $conta): array => array_column(buscarTodos('SELECT vencimento FROM cobrancas WHERE conta_mensal_id = ? ORDER BY vencimento', [$conta]), 'vencimento');
$trimestral = $nova('condomínio', '2026-12-01', 3, null);
$anual = $nova('IPVA', '2027-02-01', 12, null);
$curta = $nova('curso', '2026-12-01', 1, 3);
gerarCobrancas($rui);
conferir('a cada 3 meses não cobra no mês seguinte', ['2026-12-31'], $datas($trimestral));
conferir('anual só aparece perto do mês', [], $datas($anual));
agora(new DateTimeImmutable('2028-03-10 09:00'));
gerarCobrancas($rui);
gerarCobrancas($rui);
conferir('a cada 3 meses, sem repetir', ['2026-12-31', '2027-03-31', '2027-06-30', '2027-09-30', '2027-12-31', '2028-03-31'], $datas($trimestral));
conferir('todo ano', ['2027-02-28', '2028-02-29'], $datas($anual));
conferir('por 3 meses, e para', ['2026-12-31', '2027-01-31', '2027-02-28'], $datas($curta));
conferir('conta terminada não tem próxima', null, proximoMesDaConta(buscarContaMensal($rui, $curta), []));
conferir('próxima da anual', '2029-02-01', proximoMesDaConta(buscarContaMensal($rui, $anual), [])->format('Y-m-d'));

// Mudar a repetição de uma conta que já tem histórico
agora(new DateTimeImmutable('2026-12-24 09:00'));
$luz = $nova('luz', '2026-12-01', 1, null);
gerarCobrancas($rui);
$antes = buscarTodos('SELECT id FROM cobrancas WHERE conta_mensal_id = ? ORDER BY vencimento', [$luz]);
$mudar = function (string $inicio, int $intervalo, ?int $vezes) use ($rui, $luz): void {
    salvarContaMensal($rui, $luz, ['primeiro_mes' => $inicio, 'intervalo_meses' => $intervalo, 'vezes' => $vezes]);
    gerarCobrancas($rui);
};
$mudar('2026-12-01', 2, null);
conferir('passar para 2 em 2 meses tira janeiro', ['2026-12-31'], $datas($luz));
conferir('e mantém a cobrança que continua valendo', (int) $antes[0]['id'], (int) buscarUm('SELECT id FROM cobrancas WHERE conta_mensal_id = ?', [$luz])['id']);
$mudar('2027-01-01', 1, 1);
conferir('adiar a próxima troca o mês', ['2027-01-31'], $datas($luz));
$mudar('2026-12-01', 1, null);
conferir('voltar para todo mês recria', ['2026-12-31', '2027-01-31'], $datas($luz));
pagarCobranca($rui, (int) buscarUm('SELECT id FROM cobrancas WHERE conta_mensal_id = ? ORDER BY vencimento', [$luz])['id'], $bancoRui, agora(), '100.00');
conferir('mês pago não é a próxima cobrança', '2027-01-01', proximoMesDaConta(buscarContaMensal($rui, $luz), mesesPagos($rui)[$luz])->format('Y-m-d'));
$mudar('2027-02-01', 12, null);
conferir('mudar a repetição não apaga o que foi pago', ['2026-12-31'], $datas($luz));
excluirUsuario($rui);
agora($relogio);

// Entradas futuras e que se repetem
$relogio = agora();
agora(new DateTimeImmutable('2027-01-10 09:00'));
$lia = (int) criarUsuario('Lia', 'lia@example.com', 'senha-de-teste');
executar("INSERT INTO contas_bancarias (usuario_id, nome, saldo_inicial) VALUES (?, 'Corrente', 100)", [$lia]);
$bancoLia = ultimoId();
$salario = ['valor' => '3000.00', 'data' => '2027-01-31', 'categoria_id' => (int) categoriasDe($lia, 'entrada')[0]['id'], 'conta_bancaria_id' => $bancoLia, 'origem' => 'Empresa', 'motivo' => ''];
$saldoLia = fn (): float => (float) bancosComSaldo($lia)[0]['saldo'];
$datasLia = fn (): array => array_column(buscarTodos('SELECT data FROM entradas WHERE usuario_id = ? ORDER BY data', [$lia]), 'data');
$filtroLia = fn (string $de, string $ate): array => resumirLancamentos($lia, ['de' => $de, 'ate' => $ate, 'tipo' => '', 'categoria' => '', 'banco' => '', 'cartao' => '', 'forma' => '']);
$primeira = salvarLancamento($lia, 'entrada', 0, $salario);
conferir('entrada futura não conta no saldo', 100.0, $saldoLia());
conferir('e aparece como "vai entrar"', [0.0, 3000.0], [(float) $filtroLia('2027-01-01', '2027-01-31')['entrou'], (float) $filtroLia('2027-01-01', '2027-01-31')['vai_entrar']]);
conferir('nem no gráfico por mês', 0.0, (float) array_sum(array_column(movimentoPorMes($lia, 6), 'entrou')));
repetirEntrada($lia, $primeira, null);
gerarEntradas($lia);
conferir('todo mês, até 24 meses à frente, sem repetir', [25, '2027-02-28', '2029-01-31'], [count($datasLia()), $datasLia()[1], $datasLia()[24]]);
agora(new DateTimeImmutable('2027-02-28 09:00'));
conferir('no dia, passa a contar no saldo', 6100.0, $saldoLia());
gerarEntradas($lia);
conferir('com o tempo, lança mais um mês', '2029-02-28', max($datasLia()));
$fevereiro = buscarUm("SELECT * FROM entradas WHERE usuario_id = ? AND data = '2027-02-28'", [$lia]);
alterarDaquiEmDiante($lia, $fevereiro, ['valor' => '3500.00', 'data' => '2027-02-28'] + $salario);
conferir('aumento vale daqui em diante e mantém o dia 31', [6600.0, '2027-03-31'], [$saldoLia(), $datasLia()[2]]);
alterarDaquiEmDiante($lia, $fevereiro, ['valor' => '3500.00', 'data' => '2027-02-05'] + $salario);
conferir('mudar o dia vale daqui em diante', ['2027-01-31', '2027-02-05', '2027-03-05'], array_slice($datasLia(), 0, 3));
excluirLancamento($lia, 'entrada', (int) buscarUm("SELECT id FROM entradas WHERE usuario_id = ? AND data = '2027-03-05'", [$lia])['id']);
gerarEntradas($lia);
conferir('mês excluído não volta', false, in_array('2027-03-05', $datasLia(), true));
conferir('outro usuário não vê a repetição', null, buscarRecorrente($ana, (int) $fevereiro['recorrente_id']));
pararDeRepetir($lia, buscarUm("SELECT * FROM entradas WHERE usuario_id = ? AND data = '2027-04-05'", [$lia]));
gerarEntradas($lia);
conferir('parar mantém as anteriores', ['2027-01-31', '2027-02-05'], $datasLia());
$curso = salvarLancamento($lia, 'entrada', 0, ['data' => '2027-02-10'] + $salario);
repetirEntrada($lia, $curso, 3);
conferir('por 3 meses, e para', ['2027-02-10', '2027-03-10', '2027-04-10'], array_slice($datasLia(), 2));
foreach (buscarTodos('SELECT id FROM entradas WHERE usuario_id = ?', [$lia]) as $e) {
    excluirLancamento($lia, 'entrada', (int) $e['id']);
}
conferir('excluir todas acaba com a repetição', 0, count(buscarTodos('SELECT id FROM entradas_recorrentes WHERE usuario_id = ?', [$lia])));
salvarContaMensal($lia, 0, ['categoria_id' => (int) categoriasDe($lia, 'despesa')[0]['id'], 'primeiro_mes' => '2027-02-01'] + $aluguel);
gerarCobrancas($lia, limiteFuturo());
conferir('contas de até 24 meses à frente', [1, '2029-02-28'], [count(cobrancasDoMes($lia, limiteFuturo())), cobrancasDoMes($lia, limiteFuturo())[0]['vencimento']]);
excluirUsuario($lia);
agora($relogio);

// Saldo
conferir('pagar desconta do banco', 1150.0, (float) bancosComSaldo($ana)[0]['saldo']);
desfazerPagamento($ana, $dezembro);
conferir('desfazer devolve o saldo', 3000.0, (float) bancosComSaldo($ana)[0]['saldo']);

// Lançamentos e transferências
executar("INSERT INTO contas_bancarias (usuario_id, nome, saldo_inicial) VALUES (?, 'Reserva', 0)", [$ana]);
$reserva = ultimoId();
$categoriaEntrada = (int) categoriasDe($ana, 'entrada')[0]['id'];
$agua = salvarLancamento($ana, 'despesa', 0, ['valor' => '5.00', 'data' => '2027-01-10', 'categoria_id' => $categoriaAna,
    'conta_bancaria_id' => $bancoAna, 'descricao' => 'Água', 'forma' => 'pix']);
salvarLancamento($ana, 'entrada', 0, ['valor' => '1000.00', 'data' => '2027-01-05', 'categoria_id' => $categoriaEntrada,
    'conta_bancaria_id' => $bancoAna, 'origem' => 'Empresa', 'motivo' => 'Salário']);
salvarLancamento($ana, 'transferencia', 0, ['valor' => '300.00', 'data' => '2027-01-06', 'origem_id' => $bancoAna, 'destino_id' => $reserva, 'descricao' => '']);
conferir('saldo de cada banco', ['Corrente' => 3695.0, 'Reserva' => 300.0], array_map('floatval', array_column(bancosComSaldo($ana), 'saldo', 'nome')));
$janeiro = ['de' => '2027-01-01', 'ate' => '2027-01-31', 'tipo' => '', 'categoria' => '', 'banco' => '', 'cartao' => '', 'forma' => ''];
$resumo = resumirLancamentos($ana, $janeiro);
conferir('transferência não conta como gasto nem ganho', [3, 1000.0, 5.0], [$resumo['quantos'], (float) $resumo['entrou'], (float) $resumo['saiu']]);
$achados = fn (array $filtro): string => implode(' ', array_column(listarLancamentos($ana, array_merge($janeiro, $filtro), 1, 50), 'tipo'));
conferir('lista do mais novo para o mais antigo', 'despesa transferencia entrada', $achados([]));
conferir('filtro por banco inclui o destino da transferência', 'transferencia', $achados(['banco' => $reserva]));
conferir('filtro por forma', 'despesa', $achados(['forma' => 'pix']));
conferir('filtro por categoria', 'entrada', $achados(['categoria' => $categoriaEntrada]));
conferir('filtro sem resultado possível', '', $achados(['tipo' => 'transferencia', 'forma' => 'pix']));
conferir('outro usuário não vê lançamentos', 0, resumirLancamentos($beto, $janeiro)['quantos']);
excluirLancamento($beto, 'despesa', $agua);
conferir('outro usuário não exclui a despesa', true, buscarLancamento($ana, 'despesa', $agua) !== null);
conferir('o banco de dados recusa transferir para banco de outro usuário', true, recusado(fn () => salvarLancamento($beto, 'transferencia', 0,
    ['valor' => '1.00', 'data' => '2027-01-06', 'origem_id' => $bancoAna, 'destino_id' => $reserva, 'descricao' => ''])));
$meses = movimentoPorMes($ana, 2);
conferir('entrou e saiu por mês', [0.0, 0.0, 1000.0, 5.0], [$meses[0]['entrou'], $meses[0]['saiu'], $meses[1]['entrou'], $meses[1]['saiu']]);

// Cartão: em qual fatura cada compra entra (fecha dia 20, vence dia 28)
$dia = fn (string $d): DateTimeImmutable => new DateTimeImmutable($d);
$regra = ['dia_fechamento' => 20, 'dia_vencimento' => 28];
conferir('compra na véspera do fechamento', '2027-01', mesDaFatura($regra, $dia('2027-01-19'))->format('Y-m'));
conferir('compra no dia do fechamento vai para a seguinte', '2027-02', mesDaFatura($regra, $dia('2027-01-20'))->format('Y-m'));
$viraMes = ['dia_fechamento' => 28, 'dia_vencimento' => 5];
conferir('fatura que vence no mês seguinte ao fechamento', ['2027-01-28', '2027-02-05'],
    array_map(fn ($d) => $d->format('Y-m-d'), datasDaFatura($viraMes, $dia('2027-02-01'))));
conferir('compra perto do fim do mês', ['2027-02', '2027-03'],
    [mesDaFatura($viraMes, $dia('2027-01-27'))->format('Y-m'), mesDaFatura($viraMes, $dia('2027-01-28'))->format('Y-m')]);
conferir('fechamento dia 31 em fevereiro', '2027-03', mesDaFatura(['dia_fechamento' => 31, 'dia_vencimento' => 10], $dia('2027-02-27'))->format('Y-m'));
conferir('parcelas não perdem centavos', ['33.34', '33.33', '33.33'], dividirEmParcelas('100.00', 3));

// Cartão: compra, parcelas, pagamento
agora($dia('2027-01-15 07:00'));
salvarCartao($ana, 0, $regra + ['nome' => 'Nubank', 'lembrete_ativo' => 1, 'dias_antecedencia' => 1]);
$cartao = (int) cartoesDe($ana)[0]['id'];
$compra = ['valor' => '300.00', 'data' => '2027-01-15', 'categoria_id' => $categoriaAna, 'conta_bancaria_id' => null, 'cartao_id' => $cartao,
    'descricao' => 'Fone', 'forma' => 'credito', 'parcelas' => 3, 'primeira_fatura' => null];
$fone = salvarLancamento($ana, 'despesa', 0, $compra);
$totais = fn (): array => array_map('floatval', array_column(faturasDoCartao($ana, $cartao), 'total', 'competencia'));
conferir('uma parcela em cada fatura', ['2027-01-01' => 100.0, '2027-02-01' => 100.0, '2027-03-01' => 100.0], $totais());
conferir('compra no crédito não sai do saldo', 3695.0, (float) array_column(bancosComSaldo($ana), 'saldo', 'nome')['Corrente']);
conferir('compra conta inteira como gasto na data', 305.0, (float) resumirLancamentos($ana, $janeiro)['saiu']);
salvarLancamento($ana, 'despesa', $fone, array_merge($compra, ['parcelas' => 1, 'primeira_fatura' => '2027-02-01']));
conferir('trocar a fatura à mão', ['2027-01-01' => 0.0, '2027-02-01' => 300.0, '2027-03-01' => 0.0], $totais());
salvarLancamento($ana, 'despesa', $fone, $compra);
conferir('o banco de dados recusa compra no cartão de outro usuário', true, recusado(fn () => gravarLinha('despesas', $beto, 0,
    ['valor' => '1.00', 'data' => '2027-01-15', 'categoria_id' => (int) categoriasDe($beto, 'despesa')[0]['id'], 'cartao_id' => $cartao, 'descricao' => 'x'])));

$faturaJaneiro = (int) faturasDoCartao($ana, $cartao)[0]['id'];
$linha = [];
for ($d = agora(); $d < new DateTimeImmutable('2027-01-31'); $d = $d->modify('+1 hour')) {
    agora($d);
    if ($d->format('Y-m-d H') === '2027-01-29 12') {
        pagarFatura($ana, $faturaJaneiro, $bancoAna, $d, '100.00');
    }
    foreach (processarLembretes($usuarioAna) as [, $assunto]) {
        if (strpos($assunto, 'fatura') !== false) {
            $linha[] = $d->format('d/m H\h') . " $assunto";
        }
    }
}
conferir('lembrete da fatura até o pagamento', [
    '27/01 08h Você tem 1 dia para o vencimento da fatura do Nubank',
    '28/01 08h Sua fatura do Nubank vence hoje',
    '29/01 08h Sua fatura do Nubank está atrasada em 1 dia',
], $linha);
conferir('pagar a fatura desconta do banco', 3595.0, (float) array_column(bancosComSaldo($ana), 'saldo', 'nome')['Corrente']);
conferir('pagar a fatura não conta o gasto de novo', 305.0, (float) resumirLancamentos($ana, $janeiro)['saiu']);
conferir('fatura paga aparece nos lançamentos', 'fatura despesa', $achados(['cartao' => $cartao]));
$travou = function (callable $acao): bool {
    try {
        $acao();
        return false;
    } catch (FaturaPaga $erro) {
        return true;
    }
};
conferir('compra em fatura paga não muda', true, $travou(fn () => salvarLancamento($ana, 'despesa', $fone, array_merge($compra, ['valor' => '1.00']))));
conferir('compra em fatura paga não é excluída', true, $travou(fn () => excluirLancamento($ana, 'despesa', $fone)));
conferir('fatura paga não recebe compra nova', true, $travou(fn () => salvarLancamento($ana, 'despesa', 0, array_merge($compra, ['parcelas' => 1]))));
conferir('a recusa não deixa nada pela metade', 305.0, (float) resumirLancamentos($ana, $janeiro)['saiu']);
conferir('cartão com fatura a pagar não é excluído', false, excluirCartao($ana, $cartao));
conferir('outro usuário não vê a fatura', null, buscarFatura($beto, $faturaJaneiro));
conferir('outro usuário não paga a fatura', false, pagarFatura($beto, (int) faturasDoCartao($ana, $cartao)[1]['id'], $bancoAna, agora(), '1.00'));
desfazerPagamentoFatura($ana, $faturaJaneiro);
conferir('desfazer devolve o saldo do banco', 3695.0, (float) array_column(bancosComSaldo($ana), 'saldo', 'nome')['Corrente']);
gerarCobrancas($ana);
pagarCobranca($ana, $dezembro, null, $dia('2027-01-25'), '1850.00', null, $cartao);
conferir('conta mensal paga no cartão entra na fatura', 1950.0, $totais()['2027-02-01']);
desfazerPagamento($ana, $dezembro);
conferir('desfazer tira da fatura', 100.0, $totais()['2027-02-01']);

// Poupança: contas de rendimento
$mov = fn (string $tipo, string $valor, string $data): array => ['tipo' => $tipo, 'valor' => $valor, 'data' => $data];
$taxa = [['desde' => '2000-01-01', 'taxa' => '0.04']];
conferir('R$ 1.000 a 0,04% por 30 dias', 1012.07, calcularPoupanca([$mov('deposito', '1000', '2027-01-01')], $taxa, $dia('2027-01-31'))['saldo']);
conferir('cada depósito rende desde a própria data', round(1000 * 1.0004 ** 30 + 500 * 1.0004 ** 10, 2),
    calcularPoupanca([$mov('deposito', '500', '2027-01-21'), $mov('deposito', '1000', '2027-01-01')], $taxa, $dia('2027-01-31'))['saldo']);
conferir('mudar a taxa não mexe no que já rendeu', round(1000 * 1.0004 ** 10 * 1.0005 ** 20, 2), calcularPoupanca([$mov('deposito', '1000', '2027-01-01')],
    array_merge($taxa, [['desde' => '2027-01-11', 'taxa' => '0.05']]), $dia('2027-01-31'))['saldo']);
$acertada = calcularPoupanca([$mov('acerto', '1010', '2027-01-21'), $mov('deposito', '1000', '2027-01-01')], $taxa, $dia('2027-01-31'));
conferir('o acerto vira o novo ponto de partida', [round(1010 * 1.0004 ** 10, 2), 1000.0], [$acertada['saldo'], $acertada['guardado']]);
conferir('resgatar tudo deixa zero', 0.0, calcularPoupanca([$mov('deposito', '1000', '2027-01-01'), $mov('resgate', '1012.07', '2027-01-31')], $taxa, $dia('2027-02-28'))['saldo']);
conferir('taxa por ano vira diária', 12.0, round(taxaEm(taxaDiaria(12, 'ano'), 365), 6));
conferir('lê taxa com vírgula', 0.04, lerTaxa('0,04', 'dia'));
conferir('recusa taxa absurda', null, lerTaxa('40', 'dia'));
agora($dia('2027-01-31 09:00'));
$simulacao = simularRendimento(1000, 100, taxaDiaria(12, 'ano'), 12);
conferir('simulador usa o último dia dos meses curtos', '2027-02-28', $simulacao[1]['data']->format('Y-m-d'));
conferir('simulador sem depósito mensal', 1120.0, simularRendimento(1000, 0, taxaDiaria(12, 'ano'), 12)[12]['total']);
conferir('simulador soma os depósitos', 2200.0, $simulacao[12]['guardado']);

// Poupança e bancos
$corrente = fn (): float => (float) array_column(bancosComSaldo($ana), 'saldo', 'nome')['Corrente'];
$antes = $corrente();
$viagem = criarPoupanca($ana, 'Viagem', 'Nubank', 0.04, '200.00', '2027-01-01');
conferir('o que já estava guardado não sai do banco', $antes, $corrente());
salvarMovimento($ana, $viagem, 0, ['tipo' => 'deposito', 'valor' => '500.00', 'data' => '2027-01-31', 'conta_bancaria_id' => $bancoAna]);
conferir('guardar tira do banco', $antes - 500, $corrente());
conferir('guardar não conta como gasto', 305.0, (float) resumirLancamentos($ana, $janeiro)['saiu']);
conferir('guardar aparece nos lançamentos', 'poupanca', $achados(['tipo' => 'poupanca']));
$semSaldo = function (callable $acao): bool {
    try {
        $acao();
        return false;
    } catch (SaldoInsuficiente $erro) {
        return true;
    }
};
conferir('não resgata mais do que tem', true, $semSaldo(fn () => salvarMovimento($ana, $viagem, 0,
    ['tipo' => 'resgate', 'valor' => '900.00', 'data' => '2027-01-31', 'conta_bancaria_id' => $bancoAna])));
conferir('não resgata antes de ter guardado', true, $semSaldo(fn () => salvarMovimento($ana, $viagem, 0,
    ['tipo' => 'resgate', 'valor' => '600.00', 'data' => '2027-01-15', 'conta_bancaria_id' => $bancoAna])));
conferir('o resgate recusado não mexe no banco', $antes - 500, $corrente());
salvarMovimento($ana, $viagem, 0, ['tipo' => 'resgate', 'valor' => '100.00', 'data' => '2027-01-31', 'conta_bancaria_id' => $bancoAna]);
conferir('resgatar devolve para o banco', $antes - 400, $corrente());
$p = buscarPoupanca($ana, $viagem);
conferir('mostra quanto guardou e quanto rendeu', [600.0, round(200 * 1.0004 ** 30 - 200, 2)], [$p['guardado'], $p['rendeu']]);
conferir('poupança com saldo não é excluída', false, excluirPoupanca($ana, $p));
conferir('outro usuário não vê a poupança', null, buscarPoupanca($beto, $viagem));
conferir('o banco de dados recusa movimento em poupança de outro usuário', true, recusado(fn () => salvarMovimento($beto, $viagem, 0,
    ['tipo' => 'acerto', 'valor' => '1.00', 'data' => '2027-01-31', 'conta_bancaria_id' => null])));

// Dashboards
agora($dia('2027-01-31 09:00'));
conferir('períodos dos blocos', ['2027-01 1', '2026-12 1', '2026-08 6', '2027-01 1', '2026-01 12'], array_map(function (string $p): string {
    [$de, $quantos] = mesesDoPeriodo($p);
    return $de->format('Y-m') . " $quantos";
}, ['este_mes', 'mes_passado', '6_meses', 'este_ano', 'ano_passado']));
$painel = criarDashboard($ana, 'Casa', $categoriaAna);
$blocos = blocosDe($ana, $painel);
conferir('modelo cria três blocos da categoria', [3, [$categoriaAna]], [count($blocos), array_keys($blocos[0]['categorias'])]);
conferir('bloco soma os gastos da categoria', 305.0, calcularBloco($ana, $blocos[0])['totais'][0]);
$mercado = (int) array_column(categoriasDe($ana, 'despesa'), 'id', 'nome')['Mercado'];
conferir('bloco de outra categoria não soma', 0.0, calcularBloco($ana, array_merge($blocos[0], ['categorias' => [$mercado => 'Mercado']]))['totais'][0]);
$entrouSaiu = calcularBloco($ana, ['dado' => 'comparacao', 'periodo' => '3_meses', 'categorias' => []]);
conferir('comparação junta entradas e saídas', [[1000.0, 305.0], 3, [1000.0, 305.0]], [$entrouSaiu['totais'], count($entrouSaiu['pontos']), $entrouSaiu['pontos'][2]['valores']]);
conferir('título automático', 'Gastos com A, B e C', assuntoDoBloco(['dado' => 'gastos', 'categorias' => ['A', 'B', 'C']]));
moverBloco($ana, $painel, (int) $blocos[2]['id'], -1);
conferir('mover troca com o vizinho', [$blocos[0]['id'], $blocos[2]['id'], $blocos[1]['id']], array_column(blocosDe($ana, $painel), 'id'));
moverBloco($ana, $painel, (int) $blocos[0]['id'], -1);
conferir('o primeiro não sobe', $blocos[0]['id'], blocosDe($ana, $painel)[0]['id']);
conferir('outro usuário não vê o dashboard', [null, []], [buscarDashboard($beto, $painel), blocosDe($beto, $painel)]);
conferir('o banco de dados recusa bloco em dashboard de outro usuário', true, recusado(fn () => gravarBloco($beto, $painel, 0,
    ['titulo' => '', 'dado' => 'gastos', 'periodo' => 'este_mes', 'grafico' => 'numero'], [])));

// Projetos de compra
foreach (['www.loja.com.br/x?a=1&b=2' => 'https://www.loja.com.br/x?a=1&b=2', 'http://loja.com' => 'http://loja.com', '' => '',
    'javascript:alert(1)' => null, 'data:text/html,x' => null, 'geladeira' => null, 'https://loja.com/a b' => null] as $texto => $esperado) {
    conferir("lê o link \"$texto\"", $esperado, lerLink($texto));
}
conferir('nome da loja pelo link', 'loja.com.br', lojaDoLink('https://www.loja.com.br/geladeira'));
$projeto = gravarLinha('projetos', $ana, 0, ['nome' => 'Geladeira', 'preco_alvo' => '2500.00']);
$lojaA = salvarLoja($ana, $projeto, 0, 'Loja A', '', null);
$lojaB = salvarLoja($ana, $projeto, 0, 'Loja B', '', null);
registrarPreco($ana, $lojaA, '2900.00', $dia('2027-01-10'));
registrarPreco($ana, $lojaB, '2800.00', $dia('2027-01-12'));
registrarPreco($ana, $lojaA, '2999.00', $dia('2027-01-14'));
registrarPreco($ana, $lojaA, '2700.00', $dia('2027-01-14'));
registrarPreco($ana, $lojaB, '2400.00', $dia('2027-01-15'));
registrarPreco($ana, $lojaB, '3000.00', $dia('2027-01-16'));
$g = buscarProjeto($ana, $projeto);
conferir('melhor preço usa o último de cada loja', [2700.0, 'Loja A', 2400.0, 200.0], [$g['melhor'], $g['melhor_loja'], $g['menor_visto'], $g['falta']]);
conferir('segundo preço no mesmo dia corrige o primeiro', 2, count($g['lojas'][0]['precos']));
conferir('menor preço de cada dia', [2900.0, 2900.0, 2800.0, 2800.0, 2700.0, 2400.0, 2700.0], array_values(menorPrecoPorDia($g['lojas'], $dia('2027-01-16'))));
conferir('escala perto dos preços cobre todos', true, (function (): bool {
    foreach ([[2400, 2900], [2500, 2500], [9.9, 10.05], [100, 100000]] as [$menor, $maior]) {
        [$piso, $topo] = faixaDaEscala($menor, $maior);
        if ($piso > $menor || $topo < $maior || $piso < 0) {
            return false;
        }
    }
    return true;
})());
$antes = $corrente();
$compraGeladeira = ['valor' => '2650.00', 'data' => '2027-01-31', 'categoria_id' => $categoriaAna, 'conta_bancaria_id' => $bancoAna, 'cartao_id' => null,
    'descricao' => 'Geladeira', 'forma' => 'pix', 'parcelas' => 1, 'primeira_fatura' => null];
$despesaGeladeira = comprarProjeto($ana, $projeto, $compraGeladeira);
conferir('comprar gera a despesa', [$antes - 2650, '2650.00'], [$corrente(), buscarProjeto($ana, $projeto)['pago']]);
$jaComprado = false;
try {
    comprarProjeto($ana, $projeto, $compraGeladeira);
} catch (ProjetoJaComprado $erro) {
    $jaComprado = true;
}
conferir('não compra duas vezes nem desconta de novo', [true, $antes - 2650], [$jaComprado, $corrente()]);
excluirLancamento($ana, 'despesa', $despesaGeladeira);
conferir('excluir a despesa reabre o projeto', [null, $antes], [buscarProjeto($ana, $projeto)['despesa_id'], $corrente()]);
conferir('outro usuário não vê o projeto', null, buscarProjeto($beto, $projeto));
conferir('o banco de dados recusa loja em projeto de outro usuário', true, recusado(fn () => salvarLoja($beto, $projeto, 0, 'x', '', null)));

// Inventário
agora($dia('2027-01-31 09:00'));
$geladeira = gravarLinha('itens', $ana, 0, ['nome' => 'Geladeira', 'tipo' => 'eletrodomestico', 'comodo' => 'Cozinha', 'valor_pago' => '2650.00',
    'garantia_ate' => '2027-03-02', 'garantia_aviso' => 10, 'projeto_id' => $projeto]);
$sofa = gravarLinha('itens', $ana, 0, ['nome' => 'Sofá', 'tipo' => 'movel', 'comodo' => 'Sala', 'valor_pago' => '1800.00', 'valor_atual' => '900.00', 'garantia_aviso' => null]);
conferir('valor atual substitui o valor pago', 3550.0, (float) array_sum(array_column(itensDe($ana), 'valor')));
$linha = [];
$garantia = fn (string $data): array => situacaoDaGarantia(['garantia_ate' => $data, 'garantia_aviso' => 10]);
conferir('situação da garantia', ['fora', 'perto', 'perto', 'dentro'], array_column([$garantia('2027-01-30'), $garantia('2027-01-31'), $garantia('2027-02-10'), $garantia('2027-02-11')], 0));
for ($d = $dia('2027-02-18 00:00'); $d < new DateTimeImmutable('2027-03-06'); $d = $d->modify('+1 hour')) {
    agora($d);
    foreach (processarLembretes($usuarioAna) as [, $assunto]) {
        if (strpos($assunto, 'garantia') !== false) {
            $linha[] = $d->format('d/m H\h') . " $assunto";
        }
    }
}
conferir('avisa da garantia uma vez só', ['20/02 08h A garantia acaba em 10 dias: Geladeira'], $linha);
$temporario = tempnam(sys_get_temp_dir(), 'mid');
$enviar = function (string $conteudo, string $tipo, string $nome = 'arquivo.jpg') use ($ana, $geladeira, $temporario): ?string {
    file_put_contents($temporario, $conteudo);
    return guardarArquivo($ana, $geladeira, $tipo, ['error' => UPLOAD_ERR_OK, 'size' => strlen($conteudo), 'tmp_name' => $temporario, 'name' => $nome]);
};
conferir('guarda foto e nota em PDF', [null, null], [$enviar("\xFF\xD8\xFF\xE0 foto", 'foto'), $enviar('%PDF-1.4 nota', 'nota', '../../nota fiscal.pdf')]);
conferir('recusa PHP com nome de imagem', true, $enviar('<?php echo 1;', 'foto', 'foto.jpg') !== null);
conferir('recusa HTML como nota', true, $enviar('<html><script>', 'nota', 'nota.pdf') !== null);
conferir('recusa PDF como foto', true, $enviar('%PDF-1.4', 'foto') !== null);
$arquivos = arquivosDoItem($ana, $geladeira);
conferir('nome mostrado não tem caminho', 'nota fiscal.pdf', $arquivos[1]['nome']);
conferir('os arquivos estão no disco', [true, true], array_map(fn (array $a): bool => is_file(caminhoDoArquivo($a)), $arquivos));
excluirArquivo($beto, $geladeira, (int) $arquivos[0]['id']);
conferir('outro usuário não vê o item nem apaga arquivos', [null, 2], [buscarItem($beto, $geladeira), count(arquivosDoItem($ana, $geladeira))]);
conferir('o banco de dados recusa manutenção em item de outro usuário', true, recusado(fn () => gravarLinha('item_manutencoes', $beto, 0,
    ['item_id' => $geladeira, 'data' => '2027-01-31', 'descricao' => 'x'])));
gravarLinha('item_manutencoes', $ana, 0, ['item_id' => $geladeira, 'data' => '2027-01-31', 'descricao' => 'Limpeza', 'custo' => '150.00']);
excluirArquivo($ana, $geladeira, (int) $arquivos[0]['id']);
conferir('excluir arquivo apaga do disco', false, is_file(caminhoDoArquivo($arquivos[0])));
$avulso = gravarLinha('itens', $ana, 0, ['nome' => 'Mesa', 'tipo' => 'movel']);
file_put_contents($temporario, '%PDF-1.4');
guardarArquivo($ana, $avulso, 'manual', ['error' => UPLOAD_ERR_OK, 'size' => 8, 'tmp_name' => $temporario, 'name' => 'm.pdf']);
$doAvulso = arquivosDoItem($ana, $avulso)[0];
excluirItem($ana, $avulso);
conferir('excluir item apaga os arquivos dele', false, is_file(caminhoDoArquivo($doAvulso)));
unlink($temporario);

// Falha no envio: tenta de novo, sem duplicar o que já saiu
$quebrar = function (): void {
    throw new RuntimeException('Falha proposital do teste');
};
$nada = function (): void {
};
conferir('registra a falha', 'falha', enviarUmaVez($usuarioAna, 'teste:1', 'Teste', $quebrar));
conferir('tenta de novo depois da falha', 'enviado', enviarUmaVez($usuarioAna, 'teste:1', 'Teste', $nada));
conferir('não envia duas vezes', null, enviarUmaVez($usuarioAna, 'teste:1', 'Teste', $nada));

// Exclusão
excluirUsuario($ana);
conferir('excluir apaga tudo do usuário', 0, (int) buscarUm('SELECT (SELECT COUNT(*) FROM despesas) + (SELECT COUNT(*) FROM cobrancas)
    + (SELECT COUNT(*) FROM contas_mensais) + (SELECT COUNT(*) FROM contas_bancarias)
    + (SELECT COUNT(*) FROM entradas) + (SELECT COUNT(*) FROM transferencias)
    + (SELECT COUNT(*) FROM parcelas) + (SELECT COUNT(*) FROM faturas) + (SELECT COUNT(*) FROM cartoes)
    + (SELECT COUNT(*) FROM poupancas) + (SELECT COUNT(*) FROM poupanca_movimentos) + (SELECT COUNT(*) FROM poupanca_taxas)
    + (SELECT COUNT(*) FROM dashboards) + (SELECT COUNT(*) FROM dashboard_blocos) + (SELECT COUNT(*) FROM dashboard_bloco_categorias)
    + (SELECT COUNT(*) FROM projetos) + (SELECT COUNT(*) FROM projeto_links) + (SELECT COUNT(*) FROM projeto_precos)
    + (SELECT COUNT(*) FROM itens) + (SELECT COUNT(*) FROM item_manutencoes) + (SELECT COUNT(*) FROM item_arquivos) AS n')['n']);
conferir('excluir a conta apaga os arquivos do disco', false, is_dir(pastaDeArquivos($ana)));
conferir('excluir não afeta os outros', count(CATEGORIAS_INICIAIS), count(categoriasDe($beto)));

// Limpa o que os testes criaram
array_map('unlink', array_diff(glob(RAIZ . '/armazenamento/emails/*.json') ?: [], $emailsAntes));
conexao()->exec('DROP DATABASE midinero_teste');
echo $falhas ? "\n$falhas falhas.\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
