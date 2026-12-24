-- Fase 1: acesso, bancos, categorias, contas mensais e lembretes.
-- As chaves estrangeiras incluem usuario_id: o próprio banco de dados
-- impede ligar um registro de um usuário ao de outro.

CREATE TABLE usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL,
    email VARCHAR(190) NOT NULL,
    senha_hash VARCHAR(255) NOT NULL,
    email_confirmado_em DATETIME NULL,
    lembrete_hora TINYINT UNSIGNED NOT NULL DEFAULT 8,
    resumo_ativo TINYINT(1) NOT NULL DEFAULT 1,
    resumo_dia TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = domingo, 6 = sábado',
    resumo_hora TINYINT UNSIGNED NOT NULL DEFAULT 18,
    resumo_desde DATETIME NOT NULL COMMENT 'Resumos com horário anterior a este não são enviados',
    criado_em DATETIME NOT NULL,
    UNIQUE KEY uk_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    tipo ENUM('confirmacao','senha') NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expira_em DATETIME NOT NULL,
    UNIQUE KEY uk_tokens_hash (token_hash),
    CONSTRAINT fk_tokens_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tentativas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(20) NOT NULL,
    chave CHAR(64) NOT NULL,
    criado_em DATETIME NOT NULL,
    KEY ix_tentativas (tipo, chave, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categorias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome VARCHAR(60) NOT NULL,
    tipo ENUM('despesa','entrada') NOT NULL,
    cor CHAR(7) NOT NULL DEFAULT '#0d5c63',
    UNIQUE KEY uk_categorias_nome (usuario_id, tipo, nome),
    UNIQUE KEY uk_categorias_dono (id, usuario_id),
    CONSTRAINT fk_categorias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contas_bancarias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome VARCHAR(60) NOT NULL,
    banco VARCHAR(60) NOT NULL DEFAULT '',
    saldo_inicial DECIMAL(12,2) NOT NULL DEFAULT 0,
    UNIQUE KEY uk_bancarias_nome (usuario_id, nome),
    UNIQUE KEY uk_bancarias_dono (id, usuario_id),
    CONSTRAINT fk_bancarias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contas_mensais (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    categoria_id INT UNSIGNED NOT NULL,
    nome VARCHAR(60) NOT NULL,
    genero ENUM('m','f') NOT NULL DEFAULT 'm' COMMENT 'Seu aluguel / Sua internet',
    valor DECIMAL(12,2) NOT NULL,
    valor_variavel TINYINT(1) NOT NULL DEFAULT 0,
    dia_vencimento TINYINT UNSIGNED NOT NULL,
    primeiro_mes DATE NOT NULL COMMENT 'Dia 1 do mês da primeira cobrança',
    lembrete_ativo TINYINT(1) NOT NULL DEFAULT 1,
    dias_antecedencia TINYINT UNSIGNED NOT NULL DEFAULT 3,
    excluida_em DATETIME NULL COMMENT 'Excluída, mas mantida pelo histórico de pagamentos',
    UNIQUE KEY uk_mensais_dono (id, usuario_id),
    CONSTRAINT fk_mensais_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
    CONSTRAINT fk_mensais_categoria FOREIGN KEY (categoria_id, usuario_id) REFERENCES categorias (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cobrancas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    conta_mensal_id INT UNSIGNED NOT NULL,
    competencia DATE NOT NULL COMMENT 'Dia 1 do mês da cobrança',
    vencimento DATE NOT NULL,
    valor DECIMAL(12,2) NOT NULL,
    pago_em DATE NULL,
    UNIQUE KEY uk_cobrancas_mes (conta_mensal_id, competencia),
    UNIQUE KEY uk_cobrancas_dono (id, usuario_id),
    KEY ix_cobrancas_vencimento (usuario_id, vencimento),
    CONSTRAINT fk_cobrancas_mensal FOREIGN KEY (conta_mensal_id, usuario_id) REFERENCES contas_mensais (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE despesas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    categoria_id INT UNSIGNED NOT NULL,
    conta_bancaria_id INT UNSIGNED NOT NULL,
    cobranca_id INT UNSIGNED NULL COMMENT 'Preenchido quando a despesa veio de uma conta mensal paga',
    descricao VARCHAR(120) NOT NULL,
    valor DECIMAL(12,2) NOT NULL,
    data DATE NOT NULL,
    UNIQUE KEY uk_despesas_cobranca (cobranca_id),
    KEY ix_despesas_data (usuario_id, data),
    CONSTRAINT fk_despesas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
    CONSTRAINT fk_despesas_categoria FOREIGN KEY (categoria_id, usuario_id) REFERENCES categorias (id, usuario_id),
    CONSTRAINT fk_despesas_bancaria FOREIGN KEY (conta_bancaria_id, usuario_id) REFERENCES contas_bancarias (id, usuario_id),
    CONSTRAINT fk_despesas_cobranca FOREIGN KEY (cobranca_id, usuario_id) REFERENCES cobrancas (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE envios_email (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    chave VARCHAR(60) NOT NULL COMMENT 'Impede enviar o mesmo aviso duas vezes',
    assunto VARCHAR(190) NOT NULL,
    situacao ENUM('enviando','enviado','falha') NOT NULL,
    tentativas TINYINT UNSIGNED NOT NULL DEFAULT 1,
    erro VARCHAR(255) NULL,
    atualizado_em DATETIME NOT NULL,
    UNIQUE KEY uk_envios_chave (chave),
    KEY ix_envios_usuario (usuario_id, atualizado_em),
    CONSTRAINT fk_envios_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
