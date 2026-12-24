// Pede confirmação antes de ações que apagam algo.
document.addEventListener('click', (evento) => {
    const botao = evento.target.closest('[data-confirmar]');
    if (botao && !confirm(botao.dataset.confirmar)) evento.preventDefault();
});

// Ao sair do campo de valor, escreve no formato 1.234,56.
document.querySelectorAll('[data-dinheiro]').forEach((campo) => {
    campo.addEventListener('blur', () => {
        let texto = campo.value.replace(/[R$\s]/g, '');
        if (/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/.test(texto)) {
            texto = texto.replace(/\./g, '').replace(',', '.');
        } else if (!/^-?\d+\.\d{1,2}$/.test(texto)) {
            return; // Valor inválido: o servidor explica o erro.
        }
        campo.value = Number(texto).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
    });
});

const formConta = document.getElementById('form-conta');
if (formConta) {
    const c = formConta.elements;
    const previa = formConta.querySelector('.previa');
    let generoEscolhido = c.nome.value !== '';
    let inicioEscolhido = false;

    const atualizar = () => {
        const nome = c.nome.value.trim();
        if (!generoEscolhido && nome) {
            c.genero.value = /a$|^(internet|luz|net|tv)\b/i.test(nome.split(' ')[0]) ? 'f' : 'm';
        }
        const fem = c.genero.value === 'f';
        const dias = Number(c.dias_antecedencia.value);
        const seu = (fem ? 'Sua ' : 'Seu ') + nome;
        formConta.querySelector('[data-previa=antes]').textContent = dias > 0
            ? `Você tem ${dias} ${dias === 1 ? 'dia' : 'dias'} para o vencimento ${fem ? 'da' : 'do'} ${nome}`
            : `${seu} vence hoje`;
        formConta.querySelector('[data-previa=atraso]').textContent = `${seu} está ${fem ? 'atrasada' : 'atrasado'} em 2 dias`;
        previa.hidden = !nome;
        document.getElementById('opcoes-lembrete').hidden = !c.lembrete_ativo.checked;
    };
    c.genero.addEventListener('change', () => { generoEscolhido = true; });
    if (c.inicio) {
        // Se o dia já passou, sugere começar no mês que vem.
        c.inicio.addEventListener('change', () => { inicioEscolhido = true; });
        c.dia_vencimento.addEventListener('input', () => {
            if (!inicioEscolhido) c.inicio.value = Number(c.dia_vencimento.value) < Number(formConta.dataset.hoje) ? 'proximo' : 'atual';
        });
    }
    formConta.addEventListener('input', atualizar);
    formConta.addEventListener('change', atualizar);
    atualizar();
}
