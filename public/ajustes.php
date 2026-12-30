<?php
require __DIR__ . '/../src/inicio.php';

$usuario = exigirLogin();
$uid = (int) $usuario['id'];
$erros = [];
$acao = '';

if (recebeuPost()) {
    $acao = campo('acao');
    if ($acao === 'lembretes') {
        $lembreteHora = idDe($_POST, 'lembrete_hora');
        $dia = idDe($_POST, 'resumo_dia');
        $hora = idDe($_POST, 'resumo_hora');
        if ($lembreteHora > 23 || $dia > 6 || $hora > 23) {
            $erros[] = 'Escolha dias e horas da lista.';
        } else {
            // Se o horário do resumo mudou, só valem os próximos.
            $mudou = $dia !== (int) $usuario['resumo_dia'] || $hora !== (int) $usuario['resumo_hora'];
            executar('UPDATE usuarios SET lembrete_hora = ?, resumo_ativo = ?, resumo_dia = ?, resumo_hora = ?, resumo_desde = ? WHERE id = ?',
                [$lembreteHora, isset($_POST['resumo_ativo']) ? 1 : 0, $dia, $hora, $mudou ? agora()->format('Y-m-d H:i:s') : $usuario['resumo_desde'], $uid]);
            avisar('Horários salvos.');
            redirecionar('ajustes.php');
        }
    } elseif ($acao === 'nome') {
        if (!tamanhoEntre(campo('nome'), 1, 80)) {
            $erros[] = 'Informe seu nome, com até 80 letras.';
        } else {
            executar('UPDATE usuarios SET nome = ? WHERE id = ?', [campo('nome'), $uid]);
            avisar('Nome salvo.');
            redirecionar('ajustes.php');
        }
    } elseif ($acao === 'senha' || $acao === 'excluir') {
        $chave = 'conta-' . $uid;
        if (excedeuLimite('senha', $chave, 5, 15)) {
            $erros[] = 'Muitas tentativas. Espere 15 minutos.';
        } elseif (!password_verify((string) ($_POST['senha_atual'] ?? ''), $usuario['senha_hash'])) {
            registrarTentativa('senha', $chave);
            $erros[] = 'A senha atual não confere.';
        } elseif ($acao === 'excluir') {
            excluirUsuario($uid);
            sair();
            avisar('Sua conta e todos os seus dados foram excluídos.');
            redirecionar('login.php');
        } elseif (!tamanhoEntre((string) ($_POST['senha_nova'] ?? ''), SENHA_MINIMA, 72)) {
            $erros[] = 'A nova senha precisa ter de ' . SENHA_MINIMA . ' a 72 caracteres.';
        } else {
            $usuario['senha_hash'] = trocarSenha($uid, (string) $_POST['senha_nova']);
            entrar($usuario);
            avisar('Senha trocada. Outros aparelhos foram desconectados.');
            redirecionar('ajustes.php');
        }
    }
}

$horas = [];
for ($h = 0; $h < 24; $h++) {
    $horas[$h] = sprintf('%02d:00', $h);
}
$envios = buscarTodos('SELECT * FROM envios_email WHERE usuario_id = ? ORDER BY atualizado_em DESC, id DESC LIMIT 10', [$uid]);
$arquivoExecucao = RAIZ . '/armazenamento/ultima-execucao.txt';
$ultima = is_file($arquivoExecucao) ? lerDataHora((string) file_get_contents($arquivoExecucao)) : null;

function lerDataHora(string $texto): ?DateTimeImmutable
{
    return DateTimeImmutable::createFromFormat('Y-m-d H:i:s', trim($texto)) ?: null;
}

cabecalho('Ajustes', $usuario, 'ajustes.php');
?>
<h1>Ajustes</h1>
<p class="atalhos"><a href="categorias.php">Editar categorias</a></p>
<?php mostrarErros($erros) ?>

<section>
<h2>E-mails</h2>
<?php if (!$ultima): ?>
<p class="aviso aviso-erro">A rotina de envio ainda não rodou. Veja no arquivo LEIA-ME.md como agendá-la.</p>
<?php elseif ($ultima < new DateTimeImmutable('-2 hours')): ?>
<p class="aviso aviso-erro">A rotina de envio está parada desde <?= $ultima->format('d/m/Y \à\s H:i') ?>. Enquanto isso, nenhum lembrete sai.</p>
<?php else: ?>
<p>Última verificação em <?= $ultima->format('d/m/Y \à\s H:i') ?>.</p>
<?php endif ?>
<form method="post" class="formulario">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="lembretes">
    <label>Hora dos lembretes de cada conta <select name="lembrete_hora"><?= opcoes($horas, $usuario['lembrete_hora']) ?></select></label>
    <label class="marcar"><input type="checkbox" name="resumo_ativo"<?= $usuario['resumo_ativo'] ? ' checked' : '' ?>>
        <span>Receber o resumo semanal <small>Um e-mail com as contas não pagas dos 7 dias seguintes.</small></span></label>
    <div class="lado-a-lado">
        <label>Dia do resumo <select name="resumo_dia"><?= opcoes(array_map('primeiraMaiuscula', DIAS_SEMANA), $usuario['resumo_dia']) ?></select></label>
        <label>Hora do resumo <select name="resumo_hora"><?= opcoes($horas, $usuario['resumo_hora']) ?></select></label>
    </div>
    <button class="botao">Salvar horários</button>
</form>
<?php if ($envios): ?>
<h3>Últimos envios</h3>
<ul class="envios">
<?php foreach ($envios as $envio): ?>
    <li><b><?= e($envio['assunto']) ?></b>
        <span><?= (new DateTimeImmutable($envio['atualizado_em']))->format('d/m/Y H:i') ?>,
        <?= ['enviado' => 'enviado', 'falha' => 'falhou', 'enviando' => 'interrompido'][$envio['situacao']] ?></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
</section>

<section>
<h2>Seus dados</h2>
<form method="post" class="formulario">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="nome">
    <label>Nome <input name="nome" value="<?= e($usuario['nome']) ?>" maxlength="80" autocomplete="name" required>
        <small>E-mail: <?= e($usuario['email']) ?></small></label>
    <button class="botao secundario">Salvar nome</button>
</form>
<p>Baixar em CSV:
    <a href="exportar.php?dados=contas">contas recorrentes</a>, <a href="exportar.php?dados=cobrancas">cobranças</a>,
    <a href="exportar.php?dados=despesas">despesas</a>, <a href="exportar.php?dados=entradas">entradas</a>,
    <a href="exportar.php?dados=transferencias">transferências</a>, <a href="exportar.php?dados=faturas">faturas</a>, <a href="exportar.php?dados=poupancas">poupanças</a>, <a href="exportar.php?dados=projetos">projetos</a>, <a href="exportar.php?dados=inventario">inventário</a>, <a href="exportar.php?dados=manutencoes">manutenções</a>, <a href="exportar.php?dados=bancos">bancos</a>,
    <a href="exportar.php?dados=categorias">categorias</a>.</p>
</section>

<section>
<h2>Trocar senha</h2>
<form method="post" class="formulario">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="senha">
    <label>Senha atual <input type="password" name="senha_atual" autocomplete="current-password" required></label>
    <label>Nova senha <input type="password" name="senha_nova" autocomplete="new-password" minlength="<?= SENHA_MINIMA ?>" maxlength="72" required></label>
    <button class="botao secundario">Trocar senha</button>
</form>
</section>

<section>
<h2>Excluir minha conta</h2>
<p>Apaga seu cadastro e todos os seus dados. Não dá para desfazer.</p>
<form method="post" class="formulario">
    <?= campoCsrf() ?><input type="hidden" name="acao" value="excluir">
    <label>Senha atual <input type="password" name="senha_atual" autocomplete="current-password" required></label>
    <button class="botao perigo" data-confirmar="Excluir sua conta e todos os seus dados? Não dá para desfazer.">Excluir minha conta</button>
</form>
</section>
<?php rodape();
