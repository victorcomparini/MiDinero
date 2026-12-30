# MiDinero

[![Testes](https://github.com/victorcomparini/MiDinero/actions/workflows/testes.yml/badge.svg)](https://github.com/victorcomparini/MiDinero/actions/workflows/testes.yml)

[English](README.md) | **Português**

Sistema web de finanças pessoais que não deixa você esquecer de pagar uma conta: ele cobra por e-mail até a conta ser marcada como paga.

![Tela inicial, com saldos, lançamento rápido, contas da semana e gráficos do mês](docs/inicio.png)

## Como funciona

1. Você cadastra uma conta, como o aluguel, diz de quanto em quanto tempo ela se repete e quantos dias antes quer ser avisado.
2. Todo dia chega um e-mail só daquela conta, com o aviso no título: "Sua conta referente ao: aluguel vence em 3 dias".
3. Se passar do dia, a cobrança continua: "Sua conta referente ao: aluguel está atrasada em 2 dias".
4. Você marca como paga e os avisos param até a próxima cobrança.

Uma vez por semana, um resumo lista tudo o que vence nos 7 dias seguintes.

| Contas do mês | Fatura do cartão | Simulador | No celular |
| --- | --- | --- | --- |
| ![Contas atrasadas, a vencer e pagas](docs/mes.png) | ![Fatura com as compras e as parcelas](docs/fatura.png) | ![Simulador com gráfico comparando o guardado e o total](docs/simulador.png) | ![Tela inicial no celular](docs/celular.png) |

| Dashboards próprios | Projetos de compra | Inventário |
| --- | --- | --- |
| ![Dashboard montado pelo usuário com os gastos do carro](docs/dashboard.png) | ![Preços da geladeira em duas lojas, com o histórico em gráfico](docs/projeto.png) | ![Itens da casa por cômodo, com as garantias acabando](docs/inventario.png) |

## O que já faz

- Cadastro com confirmação de e-mail, login e recuperação de senha
- Contas que se repetem todo mês, a cada X meses ou todo ano, sem fim ou por um tempo, com valor fixo ou variável e lembrete individual
- Despesas e entradas, com lançamento rápido só com valor e categoria
- Entradas futuras e entradas que se repetem todo mês, que só contam no saldo quando chega o dia
- Contas dos próximos 24 meses
- Cartões de crédito: cada compra entra na fatura certa conforme o dia do fechamento, em até 48 parcelas
- Faturas com lembrete próprio por e-mail, que só saem do saldo quando pagas
- Poupanças com juros compostos por dia, mostrando quanto você guardou e quanto rendeu
- Simulador de rendimento com depósito mensal, gráfico e tabela mês a mês
- Transferências entre os próprios bancos, que não contam como gasto
- Lançamentos com filtro por período, tipo, categoria, banco ou cartão e forma de pagamento
- Tela inicial com saldos, contas da semana, gastos por categoria e quanto entrou e saiu por mês
- Dashboards montados por você: cada bloco combina um dado, categorias, um período e um gráfico, na ordem que quiser
- Projetos de compra: acompanhe o preço em várias lojas, defina um preço-alvo e gere a despesa ao comprar
- Inventário de móveis e eletrodomésticos por cômodo, com valor total, manutenções, foto, nota fiscal e manual, e e-mail antes de a garantia acabar
- Vários bancos, com saldo de cada um e a soma de todos
- Categorias personalizadas
- Exportação dos dados em CSV e exclusão completa da conta
- Telas para computador e celular, com modo escuro

## Fases

- [x] Fase 1: acesso, bancos, categorias, contas mensais e lembretes
- [x] Fase 2: despesas, entradas e transferências entre bancos
- [x] Fase 3: cartão de crédito e faturas
- [x] Fase 4: poupança e simulador de rendimento
- [x] Fase 5: dashboards montados pelo usuário
- [x] Fase 6: projetos de compra com acompanhamento de preço
- [x] Inventário de móveis e eletrodomésticos

## Tecnologia

PHP 8 sem framework, MySQL ou MariaDB, JavaScript e CSS puros. Os gráficos são feitos em HTML e SVG, sem biblioteca. A única dependência é o [PHPMailer](https://github.com/PHPMailer/PHPMailer), incluído no projeto.

## Instalar no XAMPP

Precisa do PHP 8.0 ou mais novo.

1. Dentro de `C:\xampp\htdocs`, baixe o projeto: `git clone https://github.com/victorcomparini/MiDinero.git`
2. Na pasta `config`, copie `config.exemplo.php` com o nome `config.php`.
3. No painel do XAMPP, ligue o Apache e o MySQL.
4. Abra http://localhost/MiDinero e crie sua conta. O sistema cria o banco `midinero` sozinho.
5. O link de confirmação aparece em http://localhost/MiDinero/emails-locais.php

Se o seu MySQL tem senha ou o Apache usa outra porta, ajuste `config/config.php`.

## Atualizar para uma versão nova

Na pasta do projeto, rode `git pull`. No seu computador, o banco se atualiza sozinho na próxima vez que você abrir o sistema. Na hospedagem, rode `php bin/instalar.php`. Nos dois casos, seus dados são mantidos.

## Testar os lembretes

Por padrão o sistema está em modo de teste: os e-mails ficam guardados em vez de serem enviados.
No Prompt de Comando, dentro da pasta do projeto, simule qualquer data:

    enviar-lembretes.bat "2027-01-07 09:00"

O teste não altera o banco de dados. Sem a data, a rotina roda valendo para agora.

## Enviar e-mails de verdade

Em `config/config.php`, preencha `remetente` e o bloco `smtp` com os dados do e-mail do seu domínio
e troque `'modo' => 'arquivo'` por `'modo' => 'smtp'`.

## Agendar a rotina, de hora em hora

No Windows, para usar enquanto o sistema está no seu computador (só envia com ele ligado e o MySQL aberto):

    schtasks /create /tn "MiDinero lembretes" /sc hourly /tr "C:\xampp\htdocs\MiDinero\enviar-lembretes.bat"

Na hospedagem, crie um cron de hora em hora:

    0 * * * * php /caminho/do/MiDinero/bin/lembretes.php

A tela Ajustes mostra quando a rotina rodou pela última vez e se algum envio falhou.

## Publicar na hospedagem

1. Aponte o domínio para a pasta `public`. Se não for possível, o `.htaccess` da raiz já faz esse papel no Apache.
2. Em `config/config.php`, use `'ambiente' => 'producao'`, o endereço com `https://`, os dados do banco e o SMTP.
3. Rode `php bin/instalar.php`.

## Segurança

- Toda consulta filtra pelo usuário da sessão, e as chaves estrangeiras incluem o usuário: o próprio banco recusa ligar um registro de uma pessoa ao de outra.
- Senhas e links de uso único ficam guardados somente como hash.
- Consultas preparadas, token CSRF em todos os formulários, saída escapada e Content Security Policy.
- Limite de tentativas de login, e trocar a senha encerra as outras sessões.
- Só a pasta `public` é servida pelo navegador.
- Arquivos enviados são conferidos pelo conteúdo, guardados fora da `public` com nome aleatório e entregues só ao dono.

## Rodar os testes

Os testes usam um banco separado, `midinero_teste`, que é apagado e recriado a cada execução:

    php tests/executar.php

## Pastas

| Pasta | Conteúdo |
| --- | --- |
| `public` | Páginas, estilo e JavaScript. É a única que o navegador acessa |
| `src` | Regras do sistema |
| `banco` | Mudanças no banco de dados, em ordem |
| `bin` | Instalador e rotina de lembretes |
| `config` | Configuração e senhas |
| `armazenamento` | Arquivos do inventário, e-mails de teste e registro de erros |
| `lib` | PHPMailer 6.10.0 |
| `tests` | Testes automáticos |

## Licença

[MIT](LICENSE). O PHPMailer, em `lib/PHPMailer`, segue a [LGPL 2.1](lib/PHPMailer/LICENSE).
