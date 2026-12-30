<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$consultas = [
    'contas' => 'SELECT m.nome AS Conta, k.nome AS Categoria, m.valor AS Valor, m.dia_vencimento AS Dia, m.intervalo_meses AS "Repete a cada (meses)",
            DATE_FORMAT(m.primeiro_mes + INTERVAL (m.vezes - 1) * m.intervalo_meses MONTH, "%m/%Y") AS "Última cobrança", m.dias_antecedencia AS "Dias de aviso"
        FROM contas_mensais m JOIN categorias k ON k.id = m.categoria_id WHERE m.usuario_id = ? AND m.excluida_em IS NULL ORDER BY m.nome',
    'cobrancas' => 'SELECT m.nome AS Conta, c.vencimento AS Vencimento, c.valor AS Valor, c.pago_em AS "Pago em"
        FROM cobrancas c JOIN contas_mensais m ON m.id = c.conta_mensal_id WHERE c.usuario_id = ? ORDER BY c.vencimento',
    'despesas' => 'SELECT d.data AS Data, d.descricao AS "Descrição", k.nome AS Categoria, COALESCE(b.nome, t.nome) AS "Banco ou cartão", d.forma AS Forma, d.parcelas AS Parcelas, d.valor AS Valor
        FROM despesas d JOIN categorias k ON k.id = d.categoria_id LEFT JOIN contas_bancarias b ON b.id = d.conta_bancaria_id
        LEFT JOIN cartoes t ON t.id = d.cartao_id WHERE d.usuario_id = ? ORDER BY d.data',
    'entradas' => 'SELECT n.data AS Data, n.origem AS "De quem", n.motivo AS Motivo, k.nome AS Categoria, b.nome AS Banco, IF(n.recorrente_id IS NULL, "", "Todo mês") AS Repete, n.valor AS Valor
        FROM entradas n JOIN categorias k ON k.id = n.categoria_id JOIN contas_bancarias b ON b.id = n.conta_bancaria_id WHERE n.usuario_id = ? ORDER BY n.data',
    'transferencias' => 'SELECT t.data AS Data, o.nome AS "Sai de", d.nome AS "Entra em", t.descricao AS "Descrição", t.valor AS Valor
        FROM transferencias t JOIN contas_bancarias o ON o.id = t.origem_id JOIN contas_bancarias d ON d.id = t.destino_id WHERE t.usuario_id = ? ORDER BY t.data',
    'faturas' => 'SELECT c.nome AS "Cartão", f.vencimento AS Vencimento, f.pago_em AS "Fatura paga em", d.data AS "Data da compra", d.descricao AS "Descrição",
            CONCAT(p.numero, " de ", d.parcelas) AS Parcela, p.valor AS Valor
        FROM parcelas p JOIN faturas f ON f.id = p.fatura_id JOIN cartoes c ON c.id = f.cartao_id JOIN despesas d ON d.id = p.despesa_id
        WHERE p.usuario_id = ? ORDER BY f.vencimento, c.nome, d.data',
    'poupancas' => 'SELECT p.nome AS "Poupança", m.data AS Data, m.tipo AS Tipo, b.nome AS Banco, m.valor AS Valor
        FROM poupanca_movimentos m JOIN poupancas p ON p.id = m.poupanca_id LEFT JOIN contas_bancarias b ON b.id = m.conta_bancaria_id
        WHERE m.usuario_id = ? ORDER BY p.nome, m.data, m.id',
    'projetos' => 'SELECT p.nome AS Projeto, p.preco_alvo AS "Preço-alvo", l.loja AS Loja, l.link AS Link, h.data AS Data, h.preco AS "Preço"
        FROM projetos p LEFT JOIN projeto_links l ON l.projeto_id = p.id LEFT JOIN projeto_precos h ON h.link_id = l.id
        WHERE p.usuario_id = ? ORDER BY p.nome, l.loja, h.data',
    'inventario' => 'SELECT nome AS Item, tipo AS Tipo, comodo AS "Cômodo", modelo AS "Marca e modelo", numero_serie AS "Número de série", comprado_em AS "Comprado em",
            loja AS Loja, valor_pago AS "Valor pago", valor_atual AS "Valor atual", garantia_ate AS "Garantia até", observacao AS "Observação"
        FROM itens WHERE usuario_id = ? ORDER BY comodo, nome',
    'manutencoes' => 'SELECT i.nome AS Item, m.data AS Data, m.descricao AS "O que foi feito", m.custo AS Custo
        FROM item_manutencoes m JOIN itens i ON i.id = m.item_id WHERE m.usuario_id = ? ORDER BY i.nome, m.data',
    'bancos' => 'SELECT nome AS Nome, banco AS Banco, saldo_inicial AS "Saldo inicial" FROM contas_bancarias WHERE usuario_id = ? ORDER BY nome',
    'categorias' => 'SELECT nome AS Nome, tipo AS Tipo, cor AS Cor FROM categorias WHERE usuario_id = ? ORDER BY tipo, nome',
];
$dados = is_string($_GET['dados'] ?? null) ? $_GET['dados'] : '';
if (!isset($consultas[$dados])) {
    naoEncontrado();
}
$linhas = buscarTodos($consultas[$dados], [$usuario['id']]);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="midinero-' . $dados . '.csv"');
$saida = fopen('php://output', 'w');
fwrite($saida, "\xEF\xBB\xBF"); // Para o Excel reconhecer os acentos.
if ($linhas) {
    fputcsv($saida, array_keys($linhas[0]), ';', '"', '');
}
foreach ($linhas as $linha) {
    fputcsv($saida, array_map(function ($valor): string {
        $valor = (string) $valor;
        if (preg_match('/^-?\d+\.\d{2}$/', $valor)) {
            return str_replace('.', ',', $valor);
        }
        // Impede que o Excel execute um texto como fórmula.
        return preg_match('/^[=+\-@\t\r]/', $valor) ? "'" . $valor : $valor;
    }, $linha), ';', '"', '');
}
