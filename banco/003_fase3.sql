-- Fase 3: cartões de crédito, faturas e compras parceladas.
-- A compra fica em despesas com o valor total e a data em que foi feita.
-- As parcelas dizem quanto dela cai em cada fatura.

CREATE TABLE cartoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome VARCHAR(60) NOT NULL,
    dia_fechamento TINYINT UNSIGNED NOT NULL,
    dia_vencimento TINYINT UNSIGNED NOT NULL,
    lembrete_ativo TINYINT(1) NOT NULL DEFAULT 1,
    dias_antecedencia TINYINT UNSIGNED NOT NULL DEFAULT 3,
    excluido_em DATETIME NULL COMMENT 'Excluído, mas mantido pelo histórico de compras',
    UNIQUE KEY uk_cartoes_dono (id, usuario_id),
    CONSTRAINT fk_cartoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE faturas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    cartao_id INT UNSIGNED NOT NULL,
    competencia DATE NOT NULL COMMENT 'Dia 1 do mês em que a fatura vence',
    fechamento DATE NOT NULL,
    vencimento DATE NOT NULL,
    pago_em DATE NULL,
    valor_pago DECIMAL(12,2) NULL,
    conta_bancaria_id INT UNSIGNED NULL COMMENT 'Banco de onde saiu o pagamento',
    UNIQUE KEY uk_faturas_mes (cartao_id, competencia),
    UNIQUE KEY uk_faturas_dono (id, usuario_id),
    KEY ix_faturas_vencimento (usuario_id, vencimento),
    CONSTRAINT fk_faturas_cartao FOREIGN KEY (cartao_id, usuario_id) REFERENCES cartoes (id, usuario_id),
    CONSTRAINT fk_faturas_bancaria FOREIGN KEY (conta_bancaria_id, usuario_id) REFERENCES contas_bancarias (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE despesas
    MODIFY conta_bancaria_id INT UNSIGNED NULL COMMENT 'Vazia quando a compra foi no cartão',
    MODIFY forma ENUM('pix','debito','boleto','dinheiro','transferencia','credito') NULL,
    ADD COLUMN cartao_id INT UNSIGNED NULL AFTER conta_bancaria_id,
    ADD COLUMN parcelas TINYINT UNSIGNED NOT NULL DEFAULT 1,
    ADD COLUMN primeira_fatura DATE NULL COMMENT 'Mês escolhido à mão. Vazio: calculado pela data da compra',
    ADD UNIQUE KEY uk_despesas_dono (id, usuario_id),
    ADD CONSTRAINT fk_despesas_cartao FOREIGN KEY (cartao_id, usuario_id) REFERENCES cartoes (id, usuario_id),
    ADD CONSTRAINT ck_despesas_meio CHECK ((conta_bancaria_id IS NULL) <> (cartao_id IS NULL));

CREATE TABLE parcelas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    despesa_id INT UNSIGNED NOT NULL,
    fatura_id INT UNSIGNED NOT NULL,
    numero TINYINT UNSIGNED NOT NULL,
    valor DECIMAL(12,2) NOT NULL,
    UNIQUE KEY uk_parcelas_numero (despesa_id, numero),
    CONSTRAINT fk_parcelas_despesa FOREIGN KEY (despesa_id, usuario_id) REFERENCES despesas (id, usuario_id) ON DELETE CASCADE,
    CONSTRAINT fk_parcelas_fatura FOREIGN KEY (fatura_id, usuario_id) REFERENCES faturas (id, usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
