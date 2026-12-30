// No celular, "Mais" abre as outras páginas do menu.
const abrirMenu = document.querySelector('.menu-abrir');
if (abrirMenu) {
    const painel = document.getElementById('menu-mais');
    const mudar = (aberto) => {
        painel.classList.toggle('aberto', aberto);
        abrirMenu.setAttribute('aria-expanded', aberto);
    };
    document.addEventListener('click', (evento) => {
        if (abrirMenu.contains(evento.target)) mudar(!painel.classList.contains('aberto'));
        else if (!painel.contains(evento.target)) mudar(false);
    });
    document.addEventListener('keydown', (evento) => {
        if (evento.key === 'Escape' && painel.classList.contains('aberto')) { mudar(false); abrirMenu.focus(); }
    });
}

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

// Mostra os campos de banco ou de cartão conforme a escolha em "Sai de".
document.querySelectorAll('form[data-meio]').forEach((form) => {
    const c = form.elements;
    if (!c.meio) return;
    const dica = form.querySelector('[data-parcelas]');
    const textoInicial = dica ? dica.textContent : '';
    const atualizar = () => {
        const cartao = c.meio.value.startsWith('c');
        form.querySelectorAll('[data-so]').forEach((campo) => { campo.hidden = (campo.dataset.so === 'cartao') !== cartao; });
        if (!dica) return;
        const valor = Number(c.valor.value.replace(/[R$\s.]/g, '').replace(',', '.'));
        const parcelas = Number(c.parcelas.value);
        dica.textContent = valor > 0 && parcelas > 1
            ? `${parcelas} parcelas de ${(valor / parcelas).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}. Se já pagou parte delas, lance só as que faltam.`
            : textoInicial;
    };
    form.addEventListener('input', atualizar);
    form.addEventListener('change', atualizar);
    atualizar();
});

// Mostra quanto a taxa digitada equivale por dia, por mês e por ano.
document.querySelectorAll('form[data-taxa]').forEach((form) => {
    const c = form.elements;
    const dica = form.querySelector('[data-equivale]');
    const textoInicial = dica.textContent;
    const dias = { dia: 1, mes: 365 / 12, ano: 365 };
    const nomes = { dia: 'ao dia', mes: 'ao mês', ano: 'ao ano' };
    const atualizar = () => {
        const taxa = Number(c.taxa.value.replace(/[%\s]/g, '').replace(',', '.'));
        if (!(taxa > 0)) {
            dica.textContent = textoInicial;
            return;
        }
        const diaria = (1 + taxa / 100) ** (1 / dias[c.unidade.value]);
        const outras = Object.keys(dias).filter((u) => u !== c.unidade.value).map((u) =>
            `${((diaria ** dias[u] - 1) * 100).toLocaleString('pt-BR', { maximumFractionDigits: u === 'dia' ? 4 : 2 })}% ${nomes[u]}`);
        dica.textContent = `Equivale a ${outras.join(' e ')}.`;
    };
    form.addEventListener('input', atualizar);
    form.addEventListener('change', atualizar);
    atualizar();
});

// Gráficos de linha: mostram os valores do ponto mais próximo do ponteiro.
document.querySelectorAll('.linhas').forEach((grafico) => {
    const pontos = JSON.parse(grafico.dataset.pontos);
    const area = grafico.querySelector('.area');
    const cursor = grafico.querySelector('.cursor');
    const dica = grafico.querySelector('.dica');
    const reais = (valor) => valor.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const mostrar = (evento) => {
        const caixa = area.getBoundingClientRect();
        const parte = Math.min(1, Math.max(0, (evento.clientX - caixa.left) / caixa.width));
        const i = Math.round(parte * (pontos.length - 1));
        const x = i / (pontos.length - 1);
        dica.querySelector('b').textContent = pontos[i][0];
        dica.querySelectorAll('[data-valor]').forEach((campo, serie) => { campo.textContent = reais(pontos[i][serie + 1]); });
        cursor.hidden = dica.hidden = false;
        cursor.style.left = `${x * 100}%`;
        dica.style.left = `${Math.min(Math.max(0, x * caixa.width - dica.offsetWidth / 2), caixa.width - dica.offsetWidth)}px`;
    };
    area.addEventListener('pointermove', mostrar);
    area.addEventListener('pointerdown', mostrar);
    area.addEventListener('pointerleave', () => { cursor.hidden = dica.hidden = true; });
});

// No bloco do dashboard, mostra só as categorias do dado escolhido.
const formBloco = document.getElementById('form-bloco');
if (formBloco) {
    const atualizar = () => formBloco.querySelectorAll('[data-dado]').forEach((grupo) => {
        grupo.hidden = grupo.dataset.dado !== formBloco.elements.dado.value;
    });
    formBloco.addEventListener('change', atualizar);
    atualizar();
}

// Atalhos de garantia: somam os meses à data da compra.
const formItem = document.getElementById('form-item');
if (formItem) {
    const c = formItem.elements;
    const atalhos = formItem.querySelector('.atalho-garantia');
    const atualizar = () => { atalhos.hidden = !c.comprado_em.value; };
    atalhos.addEventListener('click', (evento) => {
        const meses = Number(evento.target.dataset.meses);
        if (!meses) return;
        const [ano, mes, dia] = c.comprado_em.value.split('-').map(Number);
        const ultimoDia = new Date(Date.UTC(ano, mes - 1 + meses + 1, 0)).getUTCDate();
        const fim = new Date(Date.UTC(ano, mes - 1 + meses, Math.min(dia, ultimoDia)));
        c.garantia_ate.value = fim.toISOString().slice(0, 10);
    });
    c.comprado_em.addEventListener('input', atualizar);
    atualizar();
}

// Reduz fotos grandes antes de enviar: chega mais rápido e sem a localização gravada pelo celular.
document.querySelectorAll('form[data-arquivo]').forEach((form) => {
    const campo = form.elements.arquivo;
    const botao = form.querySelector('.botao');
    campo.addEventListener('change', async () => {
        const arquivo = campo.files[0];
        if (!arquivo || !/^image\/(jpeg|png|webp)$/.test(arquivo.type)) return;
        botao.disabled = true;
        try {
            const imagem = await createImageBitmap(arquivo);
            const escala = Math.min(1, 2000 / Math.max(imagem.width, imagem.height));
            const tela = document.createElement('canvas');
            tela.width = Math.round(imagem.width * escala);
            tela.height = Math.round(imagem.height * escala);
            const ctx = tela.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, tela.width, tela.height);
            ctx.drawImage(imagem, 0, 0, tela.width, tela.height);
            const menor = await new Promise((pronto) => { tela.toBlob(pronto, 'image/jpeg', 0.85); });
            if (menor && campo.files[0] === arquivo) {
                const lista = new DataTransfer();
                lista.items.add(new File([menor], arquivo.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
                campo.files = lista.files;
            }
        } catch (erro) {
            // Se não der para reduzir, o arquivo original é enviado e o servidor confere.
        } finally {
            botao.disabled = false;
        }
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
